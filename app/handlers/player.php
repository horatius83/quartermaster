<?php
declare(strict_types=1);

/** The store, if this character may shop in it right now. */
function player_store(array $char, int $storeId): array
{
    foreach (stores_for_character((int)$char['id']) as $s) {
        if ((int)$s['id'] === $storeId) {
            return $s;
        }
    }
    abort(404, 'That shop is closed to you.');
}

/** The character's active cart for a store: a submitted one if waiting on the DM, else the open one. */
function active_cart(int $characterId, int $storeId, bool $create = false): ?array
{
    $cart = q_one(
        "SELECT * FROM carts WHERE character_id = ? AND store_id = ? AND status IN ('open','submitted')
          ORDER BY CASE status WHEN 'submitted' THEN 0 ELSE 1 END, id DESC LIMIT 1",
        [$characterId, $storeId]
    );
    if (!$cart && $create) {
        $id = insert(
            "INSERT INTO carts (character_id, store_id, status, created_at) VALUES (?, ?, 'open', ?)",
            [$characterId, $storeId, now()]
        );
        $cart = q_one('SELECT * FROM carts WHERE id = ?', [$id]);
    }
    return $cart;
}

function cart_panel(array $char, array $store): never
{
    $cart = active_cart((int)$char['id'], (int)$store['id']);
    fragment('partials/shop_cart', [
        'char'  => character((int)$char['id']),
        'store' => $store,
        'cart'  => $cart ? cart_detail((int)$cart['id']) : null,
    ]);
}

function shop_index(): void
{
    $char = require_player();
    $stores = stores_for_character((int)$char['id']);
    if (!$stores) {
        page('player/no_shops', ['active' => 'shop', 'char' => $char], 'Shops');
    }
    redirect('/shop/' . $stores[0]['id']);
}

function shop(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    if (htmx_target() === 'cart') {
        cart_panel($char, $store); // A pooling cart checks for its party's answers, before the shelf is gathered for nothing.
    }
    $cat = get_str('cat', 30);
    $tags = filter_tags($_GET);

    // Only the lines this character sees, at what they pay here.
    $stock = with_item_tags(store_stock_rows($storeId, (int)$char['id']), 'item_id');
    $inCategory = $cat === '' ? $stock : array_filter($stock, fn($w) => $w['category_slug'] === $cat);
    $shown = having_tags($inCategory, $tags);

    // So no pick leads nowhere, the categories on offer have wares with the picked tags, and the tags on offer are
    // on the wares showing. The current category and tags stay listed too, so they can be undone.
    $catsHere = [];
    foreach ($stock as $w) {
        if ($w['category_slug'] === $cat || !array_diff($tags, $w['tags'])) {
            $catsHere[$w['category_slug']] = $w['category'];
        }
    }

    $waresView = [
        'store' => $store, 'wares' => $shown,
        'catsHere' => $catsHere, 'cat' => $cat, 'tags' => $tags,
        'tagsHere' => merge_tags($tags, ...array_column($shown, 'tags')),
    ];
    if (htmx_target() === 'wares') {
        fragment('partials/shop_wares', $waresView);
    }

    $cart = active_cart((int)$char['id'], $storeId);

    page('player/shop', $waresView + [
        'active'   => 'shop',
        'char'     => $char,
        'stores'   => stores_for_character((int)$char['id']),
        'cart'     => $cart ? cart_detail((int)$cart['id']) : null,
    ], $store['name']);
}

function shop_add(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    try {
        // With the shelf line locked from the check to the add, so the DM can't hide it from this character between them.
        $label = transaction(function () use ($char, $storeId) {
            // At the price this character pays here; a line hidden from them is as good as gone.
            $stock = stock_row_for(post_int('stock_id'), (int)$char['id'], lock: true)
                ?? throw new RuntimeException('That item is no longer for sale.');
            if ((int)$stock['store_id'] !== $storeId) {
                throw new RuntimeException('That item is not sold here.');
            }
            $cart = active_cart((int)$char['id'], $storeId, true);
            if ($cart['status'] === 'submitted') {
                throw new RuntimeException('Your cart is with the DM. Withdraw it to make changes.');
            }
            if (pool_locks_cart($cart)) {
                throw new RuntimeException(POOL_LOCKED);
            }
            $label = named_with_notes($stock['name'], $stock['notes']);
            $line = q_one('SELECT * FROM cart_items WHERE cart_id = ? AND item_id = ? AND notes = ?', [$cart['id'], $stock['item_id'], $stock['notes']]);
            $newQty = ($line ? (int)$line['quantity'] : 0) + 1;
            if ($stock['quantity'] !== null && $newQty > (int)$stock['quantity']) {
                throw new RuntimeException("Only {$stock['quantity']} × {$label} in stock.");
            }
            if ($line) {
                // At today's price, which also ends any price the DM haggled for the lot they saw.
                q('UPDATE cart_items SET quantity = ?, unit_price_cp = ?, list_price_cp = NULL WHERE id = ?', [$newQty, $stock['price_cp'], $line['id']]);
            } else {
                q(
                    'INSERT INTO cart_items (cart_id, item_id, notes, quantity, unit_price_cp) VALUES (?, ?, ?, 1, ?)',
                    [$cart['id'], $stock['item_id'], $stock['notes'], $stock['price_cp']]
                );
            }
            return $label;
        });
    } catch (PDOException $e) {
        throw $e; // A database fault, not a refusal to show (it's a RuntimeException too).
    } catch (RuntimeException $e) {
        htmx_fail($e->getMessage());
    }
    toast("Added {$label} to your cart.");
    cart_panel($char, $store);
}

function shop_line_qty(int $lineId): void
{
    $char = require_player();
    $line = q_one(
        'SELECT ci.*, c.character_id, c.store_id, c.status, c.pool_started_at FROM cart_items ci JOIN carts c ON c.id = ci.cart_id WHERE ci.id = ?',
        [$lineId]
    );
    if (!$line || (int)$line['character_id'] !== (int)$char['id']) {
        abort(404, 'That line is gone.');
    }
    $store = player_store($char, (int)$line['store_id']);
    if ($line['status'] !== 'open') {
        htmx_fail('Your cart is with the DM. Withdraw it to make changes.');
    }
    if (pool_locks_cart($line)) {
        htmx_fail(POOL_LOCKED);
    }
    $newQty = (int)$line['quantity'] + (post_int('delta') >= 0 ? 1 : -1);
    if ($newQty <= 0) {
        q('DELETE FROM cart_items WHERE id = ?', [$lineId]);
    } else {
        // Only lines still on the shelf for this character can grow (a cart back from the DM may hold others).
        $stock = q_one(
            'SELECT st.quantity FROM store_stock st WHERE st.store_id = ? AND st.item_id = ? AND st.notes = ? AND ' . STOCK_SEEN_SQL,
            [$line['store_id'], $line['item_id'], $line['notes'], $char['id']]
        );
        if (!$stock && $newQty > (int)$line['quantity']) {
            htmx_fail('That item is no longer for sale.');
        }
        if ($stock && $stock['quantity'] !== null && $newQty > (int)$stock['quantity']) {
            htmx_fail("Only {$stock['quantity']} in stock.");
        }
        // A price the DM haggled was for the lot they saw, so a new quantity goes back to the price the line was added at.
        q('UPDATE cart_items SET quantity = ?, unit_price_cp = COALESCE(list_price_cp, unit_price_cp), list_price_cp = NULL WHERE id = ?', [$newQty, $lineId]);
    }
    cart_panel($char, $store);
}

function shop_submit(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    $cart = active_cart((int)$char['id'], $storeId);
    if (!$cart || $cart['status'] !== 'open' || !cart_detail((int)$cart['id'])['lines']) {
        htmx_fail('Add something to your cart first.');
    }
    $cartId = (int)$cart['id'];
    try {
        // With the cart locked, so no pledge changes between the check and the send.
        $pooled = transaction(function () use ($cartId, $char, $storeId) {
            $locked = q_one('SELECT * FROM carts WHERE id = ?' . for_update(), [$cartId]);
            if (!$locked || $locked['status'] !== 'open') {
                throw new RuntimeException('Your cart is already with the DM.');
            }
            $cart = cart_detail($cartId);
            if ($cart['pooled']) {
                pool_check_covered($cart, (int)q_val('SELECT coin_cp FROM characters WHERE id = ?', [$char['id']]));
            }
            // With the share of the prices the character pays here, which its lines are at, for the DM to see.
            q(
                "UPDATE carts SET status = 'submitted', player_note = ?, submitted_at = ?,
                        price_pct = COALESCE((SELECT p.price_pct FROM store_prices p WHERE p.store_id = ? AND p.character_id = ?), 100)
                  WHERE id = ?",
                [post_str('player_note', 500), now(), $storeId, $char['id'], $cartId]
            );
            return $cart['pooled'];
        });
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        htmx_fail($e->getMessage());
    }
    toast($pooled
        ? 'Sent to your DM. Nobody’s coin is spent until they approve, and then your party pays what they pledged.'
        : 'Sent to your DM. Coin is only spent once they approve.');
    cart_panel($char, $store);
}

/** Refused when a cart is changed while it asks the party to chip in. */
const POOL_LOCKED = 'You’re asking your party to chip in for this cart. Stop asking to change it.';

/** Whether a cart row ('pool_started_at') asks the party to chip in, so can't change. Never in a party sharing one purse. */
function pool_locks_cart(array $cart): bool
{
    return $cart['pool_started_at'] !== null && !shares_purse();
}

/**
 * Refuse a pooled cart (cart_detail()) that its pledges and its character's $coin don't cover, or that counts on a
 * pledge its pledger can no longer pay.
 */
function pool_check_covered(array $cart, int $coin): void
{
    foreach ($cart['pledges'] as $p) {
        $pays = $cart['payments'][(int)$p['character_id']] ?? 0;
        if ($pays > (int)$p['coin_cp']) {
            throw new RuntimeException("{$p['character_name']} pledged " . coins($pays) . ' but has only ' . coins((int)$p['coin_cp']) . ' now.');
        }
    }
    if ($cart['own_cp'] > $coin) {
        throw new RuntimeException('With what your party has pledged, you’re still ' . coins($cart['own_cp'] - $coin) . ' short.');
    }
}

/** Ask everyone else in the party to chip in for the open cart at a store. Nobody's coin moves until the DM approves. */
function shop_pool(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    if (shares_purse()) {
        htmx_fail('Your party shares one purse, which pays for your cart.');
    }
    $cart = active_cart((int)$char['id'], $storeId);
    if ($cart && $cart['status'] === 'submitted') {
        htmx_fail('Your cart is with the DM. Withdraw it to make changes.');
    }
    if (!$cart || !cart_detail((int)$cart['id'])['lines']) {
        htmx_fail('Add something to your cart first.');
    }
    $cartId = (int)$cart['id'];
    try {
        $asked = transaction(function () use ($cartId, $char) {
            // The campaign first, as approving a cart and starting to share a purse lock it, so the purse can't start
            // being shared between this check and the asking.
            if (shares_purse(lock_campaign((int)$char['campaign_id']))) {
                throw new RuntimeException('Your party shares one purse, which pays for your cart.');
            }
            $locked = q_one('SELECT * FROM carts WHERE id = ?' . for_update(), [$cartId]);
            if (!$locked || $locked['status'] !== 'open') {
                throw new RuntimeException('Your cart is already with the DM.');
            }
            if ($locked['pool_started_at'] !== null) {
                throw new RuntimeException('You’re already asking your party to chip in.');
            }
            $others = q_all('SELECT id FROM characters WHERE campaign_id = ? AND id <> ?', [$char['campaign_id'], $char['id']]);
            if (!$others) {
                throw new RuntimeException('There’s nobody else in your party to ask.');
            }
            $now = now();
            q('UPDATE carts SET pool_started_at = ? WHERE id = ?', [$now, $cartId]);
            foreach ($others as $o) {
                q("INSERT INTO cart_pledges (cart_id, character_id, status, amount_cp, asked_at) VALUES (?, ?, 'asked', 0, ?)", [$cartId, $o['id'], $now]);
            }
            return count($others);
        });
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        htmx_fail($e->getMessage());
    }
    toast($asked === 1
        ? 'Asked the rest of your party to chip in. They’ll see it in their pack.'
        : "Asked the {$asked} others in your party to chip in. They’ll see it in their packs.");
    cart_panel($char, $store);
}

/** Stop asking the party to chip in, dropping their pledges, so the cart can change again. */
function shop_unpool(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    $cart = active_cart((int)$char['id'], $storeId);
    $cartId = (int)($cart['id'] ?? 0);
    $stopped = transaction(function () use ($cartId) {
        if (!q("UPDATE carts SET pool_started_at = NULL WHERE id = ? AND status = 'open' AND pool_started_at IS NOT NULL", [$cartId])->rowCount()) {
            return false;
        }
        q('DELETE FROM cart_pledges WHERE cart_id = ?', [$cartId]);
        return true;
    });
    if (!$stopped) {
        htmx_fail($cart && $cart['status'] === 'submitted' ? 'Your cart is with the DM. Withdraw it first.' : 'You aren’t asking your party for anything.');
    }
    toast('Stopped asking your party. Their pledges are off, and you can change your cart again.');
    cart_panel($char, $store);
}

function shop_withdraw(int $storeId): void
{
    $char = require_player();
    $store = player_store($char, $storeId);
    $cart = active_cart((int)$char['id'], $storeId);
    if (!$cart || $cart['status'] !== 'submitted') {
        htmx_fail('There is nothing waiting on the DM.');
    }
    $cartId = (int)$cart['id'];
    $charId = (int)$char['id'];
    [$gone, $repriced] = transaction(function () use ($cartId, $charId, $storeId, $cart) {
        if (!q("UPDATE carts SET status = 'open', submitted_at = NULL WHERE id = ? AND status = 'submitted'", [$cartId])->rowCount()) {
            return [null, false]; // The DM got to it first.
        }
        // While it was with the DM, they may have pulled or hidden things in it, or changed what this character pays
        // here. It comes back as an open cart would be now.
        $gone = remove_unsold_from_cart($cartId);
        $repriced = (int)$cart['price_pct'] !== price_pct($storeId, $charId);
        if ($repriced) {
            reprice_open_cart($storeId, $charId);
        }
        return [$gone, $repriced];
    });
    if ($gone === null) {
        htmx_fail('There is nothing waiting on the DM.');
    }
    toast(($cart['pool_started_at'] !== null
            ? 'Cart withdrawn. It’s back with your party, who can change their pledges. Stop asking them to change the cart.'
            : 'Cart withdrawn. You can change it now.')
        . ($gone ? ' ' . ($gone === 1 ? 'One thing in it is no longer for sale, so it was' : "{$gone} things in it are no longer for sale, so they were") . ' taken out.' : '')
        . ($repriced ? ' Its prices have changed since you sent it.' : ''));
    cart_panel($char, $store);
}

function player_pack(): void
{
    $char = require_player();
    $orders = q_all(
        "SELECT c.id FROM carts c WHERE c.character_id = ? AND c.status IN ('submitted','approved','declined')
          ORDER BY COALESCE(c.decided_at, c.submitted_at) DESC LIMIT 8",
        [$char['id']]
    );
    $rows = inventory_rows((int)$char['id']);
    $offered = offered_quantities((int)$char['id']);
    foreach ($rows as &$r) {
        $r['sellable'] = max(0, (int)$r['quantity'] - ($offered[stack_key((int)$r['item_id'], $r['notes'])] ?? 0));
    }
    unset($r);
    $mine = 'sa.character_id = ? AND ';
    page('player/pack', [
        'active'  => 'pack',
        'char'    => $char,
        'rows'    => $rows,
        'carried' => carried_weight((int)$char['id']),
        'orders'  => array_map(fn($o) => cart_detail((int)$o['id']), $orders),
        'offers'  => sale_list($mine . "sa.status IN ('countered','pending')", [$char['id']], "CASE sa.status WHEN 'countered' THEN 0 ELSE 1 END, sa.created_at"),
        'sold'    => sale_list($mine . "sa.status IN ('sold','rejected','declined')", [$char['id']], 'sa.decided_at DESC', 8),
        'shared'  => shares_purse(),
        'coin'    => spendable_cp($char),
        'stash'   => shares_purse() ? party_stash_rows() : [],
        'asks'    => shares_purse() ? [] : pool_asks((int)$char['id']),
    ], 'My pack');
}

/**
 * Lock a cart asking this character to chip in, inside a transaction, and return it (cart_detail()) with their own
 * pledge ('mine'). Throws RuntimeException, with a message to show, once it's no longer asking them.
 */
function locked_pool_ask(array $char, int $cartId): array
{
    $locked = q_one('SELECT status, pool_started_at FROM carts WHERE id = ?' . for_update(), [$cartId]);
    $cart = $locked ? cart_detail($cartId) : null;
    $mine = null;
    foreach ($cart['pledges'] ?? [] as $p) {
        if ((int)$p['character_id'] === (int)$char['id']) {
            $mine = $p;
        }
    }
    if (!$cart || !$mine || $locked['status'] !== 'open' || !$cart['pooled']) {
        throw new RuntimeException($locked && $locked['status'] === 'submitted'
            ? 'That cart has gone to the DM, so pledges can’t change now.'
            : 'They’ve stopped asking the party for that cart.');
    }
    if (!$cart['lines']) {
        throw new RuntimeException('Everything in that cart has gone from the shelf.');
    }
    return $cart + ['mine' => $mine];
}

/** Pledge some coin towards a party member's pooled cart, or change a pledge. It leaves the purse only when the DM approves. */
function pack_pool_pledge(int $cartId): void
{
    $char = require_player();
    $amount = parse_price(post_str('amount', 40), whole: true);
    if ($amount === null || $amount <= 0) {
        back_to_pack('Name how much you’ll chip in, like “5 gp” or “2 gp 5 sp”.', 'error');
    }
    try {
        $cart = transaction(function () use ($char, $cartId, $amount) {
            $cart = locked_pool_ask($char, $cartId);
            $room = pool_room($cart, (int)$char['id']);
            if ($room <= 0) {
                throw new RuntimeException("The rest of the party has already pledged all {$cart['character_name']} needs.");
            }
            if ($amount > $room) {
                throw new RuntimeException("{$cart['character_name']}’s cart needs at most " . coins($room) . ' more from the party.');
            }
            $coin = (int)q_val('SELECT coin_cp FROM characters WHERE id = ?', [$char['id']]);
            if ($amount > $coin) {
                throw new RuntimeException('You have only ' . coins($coin) . '.');
            }
            q(
                "UPDATE cart_pledges SET status = 'pledged', amount_cp = ?, answered_at = ? WHERE cart_id = ? AND character_id = ?",
                [$amount, now(), $cartId, $char['id']]
            );
            return $cart;
        });
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        back_to_pack($e->getMessage(), 'error');
    }
    back_to_pack('You pledged ' . coins($amount) . " towards {$cart['character_name']}’s cart. It leaves your purse only when the DM approves it.");
}

/** Say no to chipping in for a party member's pooled cart, taking back any pledge. */
function pack_pool_decline(int $cartId): void
{
    $char = require_player();
    try {
        $cart = transaction(function () use ($char, $cartId) {
            $cart = locked_pool_ask($char, $cartId);
            q(
                "UPDATE cart_pledges SET status = 'declined', amount_cp = 0, answered_at = ? WHERE cart_id = ? AND character_id = ?",
                [now(), $cartId, $char['id']]
            );
            return $cart;
        });
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        back_to_pack($e->getMessage(), 'error');
    }
    back_to_pack("You won’t chip in for {$cart['character_name']}’s cart.");
}

/** Put some of a pack stack in the party stash, for anyone in the party to take. Items on offer to sell stay. */
function pack_to_party(int $rowId): void
{
    $char = require_player();
    if (!shares_purse()) {
        back_to_pack('Your party doesn’t share a stash.', 'error');
    }
    $row = inventory_row($rowId);
    if (!$row || (int)$row['character_id'] !== (int)$char['id']) {
        back_to_pack('That item is no longer in your pack.', 'error');
    }
    try {
        $qty = pack_to_stash($row, post_int('quantity', 1), keepOffered: true);
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        back_to_pack($e->getMessage(), 'error');
    }
    back_to_pack("Put {$qty} × {$row['name']} in the party stash.");
}

/** Take some of a party stash stack into the pack. */
function pack_take_from_party(int $rowId): void
{
    $char = require_player();
    if (!shares_purse()) {
        back_to_pack('Your party doesn’t share a stash.', 'error');
    }
    $row = party_stash_row($rowId) ?? back_to_pack('Someone has already taken that from the party stash.', 'error');
    try {
        $qty = stash_to_pack($row, $char, post_int('quantity', 1));
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        back_to_pack($e->getMessage(), 'error');
    }
    back_to_pack("Took {$qty} × {$row['name']} from the party stash.");
}

/** Back to the pack with a message; player sale forms are plain (boosted) forms, so the whole page redraws. */
function back_to_pack(string $message, string $kind = 'ok'): never
{
    flash($message, $kind);
    redirect('/pack');
}

/** One of the player's own sales, or back to the pack if it's someone else's or gone. */
function player_sale(array $char, int $saleId): array
{
    $sale = sale_detail($saleId);
    if (!$sale || (int)$sale['character_id'] !== (int)$char['id']) {
        back_to_pack('That offer is gone.', 'error');
    }
    return $sale;
}

/** Offer some of a stack in the pack to the DM, at a price for the lot. */
function pack_sell(int $rowId): void
{
    $char = require_player();
    $row = inventory_row($rowId);
    if (!$row || (int)$row['character_id'] !== (int)$char['id']) {
        back_to_pack('That item is no longer in your pack.', 'error');
    }
    $qty = post_int('quantity', 1);
    $price = parse_price(post_str('price', 40));
    if ($price === null || $price <= 0 || $price > MAX_SALE_CP) {
        back_to_pack('Name your price, like “8 gp” or “1 gp 5 sp”.', 'error');
    }
    try {
        transaction(function () use ($char, $row, $rowId, $qty, $price) {
            // Lock the stack first, so two offers sent at once can't both count the same items as free.
            $held = q_val('SELECT quantity FROM inventory WHERE id = ?' . for_update(), [$rowId]);
            if ($held === null) {
                throw new RuntimeException('That item is no longer in your pack.');
            }
            $free = (int)$held - (offered_quantities((int)$char['id'])[stack_key((int)$row['item_id'], $row['notes'])] ?? 0);
            if ($free <= 0) {
                throw new RuntimeException("All your {$row['name']} are already on offer.");
            }
            if ($qty < 1 || $qty > $free) {
                throw new RuntimeException($free === 1 ? "You can offer 1 {$row['name']}." : "You can offer 1 to {$free} × {$row['name']}.");
            }
            q(
                "INSERT INTO sales (character_id, item_id, notes, quantity, asking_cp, status, player_note, created_at)
                 VALUES (?, ?, ?, ?, ?, 'pending', ?, ?)",
                [$char['id'], $row['item_id'], $row['notes'], $qty, $price, post_str('player_note', 500), now()]
            );
        });
    } catch (RuntimeException $e) {
        back_to_pack($e->getMessage(), 'error');
    }
    back_to_pack("Offered {$qty} × {$row['name']} to your DM for " . coins($price) . '. Nothing leaves your pack until it’s sold.');
}

/** Take back an offer the DM hasn't answered yet. */
function pack_sale_withdraw(int $saleId): void
{
    $char = require_player();
    $sale = player_sale($char, $saleId);
    if (!q("DELETE FROM sales WHERE id = ? AND status = 'pending'", [$saleId])->rowCount()) {
        back_to_pack('Your DM has already answered that offer.', 'error');
    }
    back_to_pack("Withdrew your offer for the {$sale['name']}.");
}

/** Take the DM's counter-offer: the sale goes through at their price. */
function pack_sale_accept(int $saleId): void
{
    $char = require_player();
    $sale = player_sale($char, $saleId);
    try {
        settle_sale($saleId, byPlayer: true, seenPrice: post_int('offer_cp', -1));
    } catch (RuntimeException $e) {
        back_to_pack($sale['status'] === 'countered' ? $e->getMessage() : 'That counter-offer has been withdrawn or already settled.', 'error');
    }
    back_to_pack("Sold {$sale['quantity']} × {$sale['name']} for " . coins(post_int('offer_cp')) . '.');
}

/** Turn down the DM's counter-offer; the items stay in the pack. */
function pack_sale_decline(int $saleId): void
{
    $char = require_player();
    $sale = player_sale($char, $saleId);
    if (!q("UPDATE sales SET status = 'declined', decided_at = ? WHERE id = ? AND status = 'countered'", [now(), $saleId])->rowCount()) {
        back_to_pack('That counter-offer has been withdrawn or already settled.', 'error');
    }
    back_to_pack("Turned down the offer for the {$sale['name']}. It stays in your pack.");
}

/** The player's requests to the DM, and the box to write a new one. Seeing a reply clears the Requests badge. */
function player_requests(): void
{
    $char = require_player();
    // Unseen replies come first, so the page always shows them however many requests there are, then those still open.
    $requests = request_list(
        'r.character_id = ?',
        [$char['id']],
        "CASE WHEN r.status = 'closed' AND r.dm_reply <> '' AND r.reply_seen_at IS NULL THEN 0 WHEN r.status = 'open' THEN 1 ELSE 2 END,
         COALESCE(r.closed_at, r.created_at) DESC, r.id DESC",
        REQUESTS_SHOWN
    );
    // Only the replies on the page count as seen; any beyond it keep the badge until a later visit shows them.
    $shown = array_column(array_filter($requests, fn($r) => $r['status'] === 'closed' && $r['dm_reply'] !== '' && $r['reply_seen_at'] === null), 'id');
    if ($shown) {
        q(
            'UPDATE requests SET reply_seen_at = ? WHERE character_id = ? AND id IN (' . implode(',', array_fill(0, count($shown), '?')) . ')',
            [now(), $char['id'], ...$shown]
        );
    }
    page('player/requests', [
        'active'    => 'requests',
        'char'      => $char,
        'requests'  => $requests,
        'openCount' => open_request_count_of((int)$char['id']),
        'draft'     => (string)(take_old_input()['body'] ?? ''),
    ], 'Requests');
}

/** Send the DM a request or comment. */
function player_request_create(): void
{
    $char = require_player();
    $body = post_text('body', MAX_REQUEST_CHARS);
    if ($body === '') {
        back_with_error('/requests', 'Write your request first.', []);
    }
    $full = transaction(function () use ($char, $body): int {
        // Lock the character first, so two sends at once can't both count the same free slot.
        q('SELECT id FROM characters WHERE id = ?' . for_update(), [$char['id']]);
        $open = open_request_count_of((int)$char['id']);
        if ($open >= MAX_OPEN_REQUESTS) {
            return $open;
        }
        q(
            "INSERT INTO requests (character_id, body, status, created_at) VALUES (?, ?, 'open', ?)",
            [$char['id'], $body, now()]
        );
        return 0;
    });
    if ($full) {
        back_with_error('/requests', "You have {$full} requests waiting on your DM. Withdraw one, or wait for an answer, before sending more.", ['body'], MAX_REQUEST_CHARS);
    }
    flash('Sent to your DM.');
    redirect('/requests');
}

/** Take back a request the DM hasn't answered yet. */
function player_request_withdraw(int $requestId): void
{
    $char = require_player();
    $gone = q("DELETE FROM requests WHERE id = ? AND character_id = ? AND status = 'open'", [$requestId, $char['id']])->rowCount();
    flash($gone ? 'Request withdrawn.' : 'Your DM has already answered that request.', $gone ? 'ok' : 'error');
    redirect('/requests');
}
