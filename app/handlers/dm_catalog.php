<?php
declare(strict_types=1);

/** The fields and buttons of the catalog's rows and its page buttons, locked while the table redraws. */
const CATALOG_ROW_FIELDS = '#catalog-body input, #catalog-body textarea, #catalog-body select, #catalog-body button, #catalog-pager button';

/** The filters a request sends so its redraw matches the page. Changing a filter or page sends only these. */
const CATALOG_FILTERS = '[name=q], #cat-filter, #tag-filter';

/** What a save sends, so its redraw also stays on the page being looked at. */
const CATALOG_SAVE_INCLUDES = CATALOG_FILTERS . ', #catalog-page';

/** Every row is a set of inputs, so this also keeps the page light enough to edit. */
const CATALOG_PAGE_SIZE = 50;

/** The FROM and WHERE for the current campaign's system's items matching the filters, and its parameters. */
function catalog_query(string $search, string $cat, array $tags, ?int $id = null): array
{
    $sql = ' FROM items i JOIN categories cat ON cat.id = i.category_id WHERE i.ruleset = ?';
    $params = [campaign_ruleset()];
    if ($search !== '') {
        $sql .= " AND i.name LIKE ? ESCAPE '!'";
        $params[] = like_contains($search);
    }
    if ($cat !== '') {
        $sql .= ' AND cat.slug = ?';
        $params[] = $cat;
    }
    if ($id !== null) {
        $sql .= ' AND i.id = ?';
        $params[] = $id;
    }
    foreach ($tags as $tag) {
        $sql .= ' AND EXISTS (SELECT 1 FROM item_tags t WHERE t.item_id = i.id AND t.tag = ?)';
        $params[] = $tag;
    }
    return [$sql, $params];
}

/** The columns a catalog row shows, with $query from catalog_query() and any LIMIT in $suffix. */
function catalog_select(array $query, string $suffix = ''): array
{
    [$sql, $params] = $query;
    return with_item_tags(q_all(
        'SELECT i.*, cat.name AS category, cat.slug AS category_slug,
                (SELECT COUNT(*) FROM inventory inv WHERE inv.item_id = i.id)
              + (SELECT COUNT(*) FROM party_items pi WHERE pi.item_id = i.id)
              + (SELECT COUNT(*) FROM store_stock st WHERE st.item_id = i.id)
              + (SELECT COUNT(*) FROM cart_items ci WHERE ci.item_id = i.id)
              + (SELECT COUNT(*) FROM sales sa WHERE sa.item_id = i.id AND sa.status IN ' . OPEN_SALE_STATUSES . ') AS uses'
        . $sql . ' ORDER BY cat.sort_order, i.name, i.id' . $suffix,
        $params
    ));
}

/** Catalog items matching the filters, with every one of $tags; with $id, only that item, if it matches. */
function catalog_rows(string $search, string $cat, array $tags, ?int $id = null): array
{
    return catalog_select(catalog_query($search, $cat, $tags, $id));
}

/**
 * One page of the catalog: what partials/catalog_body draws. A page past the end shows the last one, since
 * a delete or a filter can leave a page with nothing on it.
 */
function catalog_page(string $search, string $cat, array $tags, int $page): array
{
    $query = catalog_query($search, $cat, $tags);
    $total = (int)q_val('SELECT COUNT(*)' . $query[0], $query[1]);
    $pages = max(1, (int)ceil($total / CATALOG_PAGE_SIZE));
    $page = max(1, min($page, $pages));
    $offset = ($page - 1) * CATALOG_PAGE_SIZE;
    return [
        'items' => catalog_select($query, ' LIMIT ' . CATALOG_PAGE_SIZE . ' OFFSET ' . $offset),
        'page'  => $page,
        'pages' => $pages,
        'total' => $total,
        'first' => $offset + 1,
    ];
}

/** Redraw the table after a form or row save, staying on the page the DM was looking at. */
function catalog_redraw(): never
{
    fragment('partials/catalog_body', ['catalog' => catalog_page(...posted_filters(), page: post_int('page')), 'oob' => true]);
}

/** An item of the current campaign's system. Another system's reads as "not found", as a tab left open on another campaign might ask for one. */
function catalog_item(int $id): ?array
{
    return catalog_rows('', '', [], $id)[0] ?? null;
}

/** The page's filters as sent along with a catalog form or row save: search, category and tags, for catalog_rows(). */
function posted_filters(): array
{
    return [post_str('q', 100), post_str('cat', 30), filter_tags($_POST)];
}

/** The tags typed into a catalog form. A tag that's too long stops the save rather than being cut short. */
function posted_tags(): array
{
    $tags = parse_tags(post_str('tags'));
    foreach ($tags as $tag) {
        if (mb_strlen($tag) > MAX_TAG_LENGTH) {
            htmx_fail('Keep each tag to ' . MAX_TAG_LENGTH . ' characters. Separate tags with commas.');
        }
    }
    return $tags;
}

/** Have the page's tag filter fetch itself again once this response is swapped in, because the tags in use changed. */
function refresh_tag_filter(): void
{
    header('HX-Trigger-After-Swap: ' . json_encode(['qm-tags-changed' => true]));
}

function dm_catalog(): void
{
    require_dm();
    $search = get_str('q');
    $cat = get_str('cat', 30);
    $tags = filter_tags($_GET);
    if (htmx_target() === 'tag-filter') {
        fragment('partials/catalog_tag_filter', ['selected' => $tags]);
    }
    $catalog = catalog_page($search, $cat, $tags, (int)get_str('page', 9));
    if (htmx_target() === 'catalog-body') {
        fragment('partials/catalog_body', ['catalog' => $catalog, 'oob' => true]);
    }
    page('dm/catalog', [
        'active' => 'catalog',
        'catalog' => $catalog,
        'search' => $search,
        'cat'    => $cat,
        'tags'   => $tags,
    ], 'Item catalog');
}

function dm_catalog_create(): void
{
    require_dm();
    $name = post_str('name', 150);
    if ($name === '') {
        htmx_fail('Give the item a name.');
    }
    $ruleset = campaign_ruleset();
    $taken = "“{$name}” is already in the catalog for " . ruleset_label($ruleset) . '.';
    if (item_by_name($name, $ruleset)) {
        htmx_fail($taken);
    }
    $priceText = post_str('price', 40);
    $price = parse_price($priceText);
    if ($priceText !== '' && $price === null) {
        htmx_fail('Write prices like “15 gp”, “5 sp” or “1 gp 5 sp”.');
    }
    $tags = posted_tags();
    try {
        transaction(function () use ($name, $price, $tags, $ruleset) {
            $item = create_item($name, post_int('category_id'), post_float('weight'), $price ?? 0, post_str('description', 1000), $ruleset);
            set_item_tags((int)$item['id'], $tags);
        });
    } catch (PDOException $e) {
        // Someone added the name between the check above and the insert.
        if (!item_by_name($name, $ruleset)) {
            throw $e;
        }
        htmx_fail($taken);
    }
    toast("Added {$name} to the catalog.");
    $afterSwap = ['qm-reset' => ['form' => '#catalog-form']];
    if ($tags) {
        $afterSwap['qm-tags-changed'] = true;
    }
    header('HX-Trigger-After-Swap: ' . json_encode($afterSwap));
    catalog_redraw();
}

function dm_catalog_update(int $id): void
{
    require_dm();
    $item = catalog_item($id) ?? abort(404, 'No such item.');
    $name = post_str('name', 150) ?: $item['name'];
    $clash = item_by_name($name, $item['ruleset']);
    if ($clash && (int)$clash['id'] !== $id) {
        htmx_fail('Another ' . ruleset_label($item['ruleset']) . " item is already called “{$name}”.");
    }
    $price = parse_price(post_str('price', 40));
    if ($price === null) {
        htmx_fail('Write prices like “15 gp”, “5 sp” or “1 gp 5 sp”.');
    }
    $catId = category_by_id(post_int('category_id')) ? post_int('category_id') : (int)$item['category_id'];
    $toService = $catId !== (int)$item['category_id'] && is_service_category($catId);
    $description = post_str('description', 1000);
    // A row without the field (a tab opened before tags existed, say) leaves them alone.
    $tags = isset($_POST['tags']) ? posted_tags() : $item['tags'];
    $tagsChanged = $tags !== $item['tags'];
    try {
        transaction(function () use ($id, $item, $toService, $name, $catId, $price, $description, $tags, $tagsChanged) {
            if ($toService) {
                // Lock the item first, as lock_pack_item() does, so a give under way finishes before this looks, and
                // read the holdings with locks too, so they're the latest rather than this transaction's snapshot.
                q('SELECT id FROM items WHERE id = ?' . for_update(), [$id]);
                if (q_val('SELECT 1 FROM inventory WHERE item_id = ? LIMIT 1' . for_update(), [$id])
                    || q_val('SELECT 1 FROM party_items WHERE item_id = ? LIMIT 1' . for_update(), [$id])) {
                    throw new RuntimeException("{$item['name']} is in a pack or a party stash, so it can’t become a service.");
                }
            }
            q(
                'UPDATE items SET name = ?, category_id = ?, weight = ?, price_cp = ?, description = ? WHERE id = ?',
                [$name, $catId, max(0, post_float('weight')), $price, $description === '' ? null : $description, $id]
            );
            if ($tagsChanged) {
                set_item_tags($id, $tags);
            }
        });
    } catch (PDOException $e) {
        throw $e;
    } catch (RuntimeException $e) {
        htmx_fail($e->getMessage());
    }
    if ($tagsChanged) {
        refresh_tag_filter();
    }
    $row = catalog_rows(...posted_filters(), id: $id)[0] ?? null;
    if (!$row) {
        // The edit took it out of the filtered table, which may now be empty, so redraw the table.
        toast("Saved {$name}. It no longer matches the filters, so it’s hidden.");
        header('HX-Retarget: #catalog-body');
        catalog_redraw();
    }
    toast("Saved {$name}.");
    fragment('partials/catalog_row', ['i' => $row]);
}

function dm_catalog_delete(int $id): void
{
    require_dm();
    $item = catalog_item($id) ?? abort(404, 'No such item.');
    if ((int)$item['uses'] > 0) {
        htmx_fail("{$item['name']} is in a pack, a party stash, a store, a cart or an open offer to sell, so it can’t be deleted.");
    }
    // Settled offers to sell go with it; the pack history keeps what was sold.
    transaction(function () use ($id) {
        q('DELETE FROM sales WHERE item_id = ?', [$id]);
        q('DELETE FROM items WHERE id = ?', [$id]);
    });
    if ($item['tags']) {
        refresh_tag_filter();
    }
    toast("Deleted {$item['name']}.");
    // The next page's first item moves up and the count changes, so the whole table is drawn again.
    catalog_redraw();
}

/**
 * Most items one browse request lists. A bigger category ends with a "Show more" row that loads the next batch.
 * The 'suggest_browse_max' config setting changes it (the tests set it low to reach that row).
 */
function suggest_browse_max(): int
{
    return max(1, (int)config('suggest_browse_max', 300));
}

/**
 * Options for the item-name suggestion list on the give / stock forms (views/partials/item_suggest.php).
 * ?item=… searches every category for a name containing the text (the first 12, A–Z).
 * ?browse=1&category_id=… lists that category A–Z instead, for the ▾ button, suggest_browse_max() at a time from &offset=….
 * An X-QM-Pack-Only: 1 header (the give form's search) leaves out services, which can't go in a pack. A header rather
 * than a query value, so the search URL stays ?item=… alone. Its ▾ never asks for services: the give form's Category
 * has no Service to browse.
 */
function dm_catalog_suggest(): void
{
    require_dm();
    $select = 'SELECT i.name, i.weight, i.price_cp, i.category_id, cat.name AS category FROM items i
                 JOIN categories cat ON cat.id = i.category_id';
    if (get_str('browse', 1) === '1') {
        $category = category_by_id((int)get_str('category_id', 11));
        if (!$category) {
            exit;
        }
        $offset = max(0, (int)get_str('offset', 9));
        $batch = suggest_browse_max();
        $rows = q_all(
            $select . ' WHERE i.category_id = ? AND i.ruleset = ? ORDER BY i.name, i.id LIMIT ' . ($batch + 1) . ' OFFSET ' . $offset,
            [(int)$category['id'], campaign_ruleset()]
        );
        $more = count($rows) > $batch;
        $rows = array_slice($rows, 0, $batch);
        if ($offset === 0) {
            $head = $rows ? $category['name'] . ', A–Z' : 'No ' . $category['name'] . ' items in the catalog yet.';
            echo '<li class="suggest-head" role="presentation">' . e($head)
                . ' <span class="suggest-hint">Change Category to browse another.</span></li>';
        }
    } else {
        $search = get_str('item', 150);
        $packOnly = ($_SERVER['HTTP_X_QM_PACK_ONLY'] ?? '') === '1' ? ' AND cat.slug <> ?' : '';
        $rows = $search === ''
            ? []
            : q_all(
                $select . " WHERE i.name LIKE ? ESCAPE '!' AND i.ruleset = ?{$packOnly} ORDER BY i.name LIMIT 12",
                [like_contains($search), campaign_ruleset(), ...($packOnly ? [SERVICE_SLUG] : [])]
            );
        $more = false;
    }
    foreach ($rows as $r) {
        echo '<li role="option" class="suggest-opt" aria-selected="false" data-value="' . e($r['name']) . '"'
            . ' data-category-id="' . (int)$r['category_id'] . '">'
            . '<span class="suggest-name">' . e($r['name']) . '</span>'
            . '<span class="suggest-meta">' . e($r['category'] . ' · ' . coins((int)$r['price_cp']) . ' · ' . fmt_weight($r['weight'])) . '</span>'
            . '</li>';
    }
    if ($more) {
        // An option so the arrow keys reach it; its label says what choosing it does, not that it's an item.
        echo '<li role="option" class="suggest-opt suggest-more" aria-selected="false" data-more="' . ($offset + $batch) . '"'
            . ' aria-label="' . e('Show more ' . $category['name'] . ' items') . '">Show more…</li>';
    }
    exit;
}

/**
 * The catalog's details of the item named in ?item=…, for the give and stock forms (views/partials/item_details.php):
 * its description to read, and its price, weight and category, which app.js copies into the form's fields.
 */
function dm_catalog_details(): void
{
    require_dm();
    $name = get_str('item', 150);
    fragment('partials/item_details', [
        // The id prefix of the form's item field, so the description box keeps its ids (and its label) when redrawn.
        'id'   => preg_replace('/[^a-z0-9-]/', '', get_str('for', 40)) ?: 'item',
        'item' => $name === '' ? null : item_by_name($name, campaign_ruleset()),
        'name' => $name,
    ]);
}
