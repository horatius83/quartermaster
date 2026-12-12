<?php
declare(strict_types=1);

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = $GLOBALS['config'];
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];

    if (($cfg['driver'] ?? 'mysql') === 'sqlite') {
        $path = $cfg['sqlite']['path'];
        $isNew = !is_file($path);
        if ($isNew && !is_dir(dirname($path))) {
            mkdir(dirname($path), 0775, true);
        }
        $pdo = new PDO('sqlite:' . $path, null, null, $options);
        $pdo->exec('PRAGMA foreign_keys = ON');
        if ($isNew) {
            $pdo->exec(file_get_contents(APP_DIR . '/sql/schema.sqlite.sql'));
        }
    } else {
        $m = $cfg['mysql'];
        $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $m['host'], (int)($m['port'] ?? 3306), $m['database']);
        $pdo = new PDO($dsn, $m['username'], $m['password'], $options);
        $pdo->exec("SET time_zone = '+00:00'");
    }
    apply_upgrades($pdo);
    return $pdo;
}

/**
 * Upgrades in app/sql/upgrade-<name>.<driver>.sql, oldest first, each with a query that only
 * succeeds once that upgrade has been applied.
 */
const UPGRADES = [
    '001-inventory-log' => 'SELECT 1 FROM inventory_log LIMIT 1',
    '002-campaigns'     => 'SELECT campaign_id FROM inventory_log LIMIT 1',
    '003-admin'         => 'SELECT 1 FROM user_log LIMIT 1',
    '004-sign-in'       => 'SELECT 1 FROM login_attempts LIMIT 1',
    '005-item-tags'     => 'SELECT 1 FROM item_tags LIMIT 1',
    '006-rulesets'      => 'SELECT ruleset FROM campaigns LIMIT 1',
    '007-system-choice' => 'SELECT ruleset_open FROM campaigns LIMIT 1',
    '008-sales'         => 'SELECT 1 FROM sales LIMIT 1',
    '009-stock-notes'   => 'SELECT notes FROM store_stock LIMIT 1',
    '010-requests'      => 'SELECT 1 FROM requests LIMIT 1',
    '011-party-purse'   => 'SELECT 1 FROM party_items LIMIT 1',
    '012-haggled-prices' => 'SELECT list_price_cp FROM cart_items LIMIT 1',
    '013-store-bias'    => 'SELECT 1 FROM store_prices LIMIT 1',
    '014-services'      => "SELECT 1 FROM categories WHERE slug = 'service'",
];

/** Upgrades that add rows, not tables or columns: their probe has to find a row, since it runs either way. */
const ROW_UPGRADES = ['014-services'];

/**
 * Bring a database created by an older version up to date by running the upgrades it is missing.
 * Up-to-date databases cost one probe query per request.
 *
 * MySQL can't roll back schema changes, so an upgrade that stops partway is finished by the next
 * request: statements that fail only because their change is already there are skipped. A named
 * lock keeps two requests from upgrading at once. SQLite runs the upgrades in one transaction instead.
 */
function apply_upgrades(PDO $pdo): void
{
    $last = array_key_last(UPGRADES);
    if (upgrade_applied($pdo, UPGRADES[$last], in_array($last, ROW_UPGRADES, true))) {
        return;
    }
    $mysql = db_driver() === 'mysql';
    if ($mysql && (int)$pdo->query("SELECT GET_LOCK('quartermaster_upgrade', 60)")->fetchColumn() !== 1) {
        throw new RuntimeException('Timed out waiting for another request to finish upgrading the database.');
    }
    try {
        if (!$mysql) {
            $pdo->beginTransaction();
        }
        foreach (UPGRADES as $name => $probe) {
            if (upgrade_applied($pdo, $probe, in_array($name, ROW_UPGRADES, true))) {
                continue; // includes upgrades another request finished while we waited for the lock
            }
            $sql = preg_replace('/^\s*--.*$/m', '', file_get_contents(APP_DIR . "/sql/upgrade-{$name}." . db_driver() . '.sql'));
            foreach (array_filter(array_map('trim', explode(';', $sql))) as $statement) {
                try {
                    $pdo->exec($statement);
                } catch (PDOException $e) {
                    if (!already_applied($e)) {
                        throw $e;
                    }
                }
            }
            // The upgrade names the campaign holding the existing data "My Campaign"; use the name config.php used to show.
            if ($name === '002-campaigns' && is_string(config('campaign_name')) && config('campaign_name') !== '') {
                $pdo->prepare('UPDATE campaigns SET name = ? WHERE id = 1')->execute([mb_substr(config('campaign_name'), 0, 100)]);
            }
        }
        if (!$mysql) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    } finally {
        if ($mysql) {
            $pdo->query("SELECT RELEASE_LOCK('quartermaster_upgrade')");
        }
    }
}

/** True when an upgrade statement failed only because an earlier, interrupted run already made that change. */
function already_applied(PDOException $e): bool
{
    $code = (int)($e->errorInfo[1] ?? 0);
    // MySQL/MariaDB: duplicate column, duplicate index name, dropped index already gone, duplicate foreign key name.
    if (in_array($code, [1060, 1061, 1091, 1826], true)) {
        return true;
    }
    // MariaDB reports a duplicate foreign key name as "Can't create table (errno: 121 ...)".
    if ($code === 1005 && str_contains($e->getMessage(), 'errno: 121')) {
        return true;
    }
    return str_contains($e->getMessage(), 'duplicate column name'); // SQLite
}

/** Whether an upgrade's probe runs, and with $needsRow, finds a row. */
function upgrade_applied(PDO $pdo, string $probe, bool $needsRow = false): bool
{
    try {
        $found = $pdo->query($probe)->fetchColumn();
        return !$needsRow || $found !== false;
    } catch (PDOException) {
        return false;
    }
}

function db_driver(): string
{
    return $GLOBALS['config']['driver'] ?? 'mysql';
}

/** Row-locking suffix for SELECTs inside a transaction (SQLite locks the whole file instead). */
function for_update(): string
{
    return db_driver() === 'mysql' ? ' FOR UPDATE' : '';
}

/** Run a query and return the statement. */
function q(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);
    $stmt->execute($params);
    return $stmt;
}

function q_all(string $sql, array $params = []): array
{
    return q($sql, $params)->fetchAll();
}

function q_one(string $sql, array $params = []): ?array
{
    $row = q($sql, $params)->fetch();
    return $row === false ? null : $row;
}

function q_val(string $sql, array $params = []): mixed
{
    $val = q($sql, $params)->fetchColumn();
    return $val === false ? null : $val;
}

function insert(string $sql, array $params = []): int
{
    q($sql, $params);
    return (int)db()->lastInsertId();
}

/**
 * Run $fn holding a MySQL named lock, so only one request at a time runs it. For checks over a set of rows
 * that row locks can't cover (how many admins are left). SQLite, used only for local development, goes without.
 */
function with_lock(string $name, callable $fn): mixed
{
    if (db_driver() !== 'mysql') {
        return $fn();
    }
    $name = 'quartermaster_' . $name;
    if ((int)q_val('SELECT GET_LOCK(?, 10)', [$name]) !== 1) {
        throw new RuntimeException('The ledger is busy. Try again in a moment.');
    }
    try {
        return $fn();
    } finally {
        q('SELECT RELEASE_LOCK(?)', [$name]);
    }
}

/** Run $fn inside a transaction; rolls back and rethrows on any exception. */
function transaction(callable $fn): mixed
{
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }
}

function now(): string
{
    return gmdate('Y-m-d H:i:s');
}
