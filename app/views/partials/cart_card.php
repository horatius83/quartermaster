<?php
$pending = $cart['status'] === 'submitted';
// A pooled cart is paid by each pledge and the rest by its character, so each of their purses has to cover their part.
$pledged = array_values(array_filter($cart['pledges'], fn($p) => $p['status'] === 'pledged'));
$short = $cart['own_cp'] > (int)$cart['coin_cp'];
$labels = ['submitted' => 'Pending', 'approved' => 'Approved', 'declined' => 'Declined', 'open' => 'Open'];
$when = $pending ? 'sent ' . time_ago($cart['submitted_at']) : strtolower($labels[$cart['status']]) . ' ' . time_ago($cart['decided_at']);
?>
<article id="cart-<?= (int)$cart['id'] ?>" class="card card-stack">
  <div class="row-between" style="align-items:flex-start">
    <div>
      <h3 class="card-title" style="font-size:34px"><?= e($cart['character_name']) ?></h3>
      <div class="muted small">at <?= e($cart['store_name']) ?> · <?= e($when) ?></div>
      <?php // The share its prices were sent at, which the DM may have changed since (it doesn't change the cart). ?>
      <?php if ($cart['status'] !== 'open' && (int)$cart['price_pct'] !== 100): ?>
        <div class="small" style="color:var(--clay-dark)">Sent at <?= (int)$cart['price_pct'] ?>% of shelf prices</div>
      <?php endif; ?>
    </div>
    <span class="status status-<?= e($cart['status']) ?>"><?= e($labels[$cart['status']]) ?></span>
  </div>

  <ul class="list-plain" style="border-top:1px dashed var(--rule)">
    <?php foreach ($cart['lines'] as $l): ?>
      <li class="cart-line">
        <span class="name"><?= e($l['name']) ?><?= str_replace('class="tag ', 'class="tag tag-sm ', category_tag($l['category'], $l['category_slug'])) ?>
          <?php if ($l['notes'] !== ''): ?><br><span class="muted small"><?= e($l['notes']) ?></span><?php endif; ?>
          <?php if ($pending): $listed = $l['list_price_cp'] ?? $l['unit_price_cp']; ?>
            <br><span class="small">
              <label class="visually-hidden" for="cp-<?= (int)$l['id'] ?>">Price of one <?= e(named_with_notes($l['name'], $l['notes'])) ?>, in this cart</label>
              at <input class="input-sm" style="width:96px" id="cp-<?= (int)$l['id'] ?>" name="price" value="<?= e(coins((int)$l['unit_price_cp'])) ?>"
                placeholder="<?= e(coins((int)$listed)) ?>"
                hx-post="<?= e(url('/dm/cart-items/' . $l['id'] . '/price')) ?>" hx-trigger="change" hx-target="closest article" hx-swap="outerHTML">
              each<?php if ($l['list_price_cp'] !== null): ?> <span class="muted">· shelf price <?= e(coins((int)$l['list_price_cp'])) ?></span><?php endif; ?>
            </span>
          <?php endif; ?>
          <?php if ($pending && $l['stock_left'] !== null && (int)$l['stock_left'] < (int)$l['quantity']): ?>
            <br><span class="small" style="color:var(--clay-dark)">Only <?= (int)$l['stock_left'] ?> in stock</span>
          <?php endif; ?>
        </span>
        <?php if ($pending): ?>
          <label class="visually-hidden" for="cq-<?= (int)$l['id'] ?>">Quantity of <?= e(named_with_notes($l['name'], $l['notes'])) ?></label>
          <input class="input-sm" style="width:64px" id="cq-<?= (int)$l['id'] ?>" type="number" min="0" name="quantity" value="<?= (int)$l['quantity'] ?>"
            hx-post="<?= e(url('/dm/cart-items/' . $l['id'])) ?>" hx-trigger="change" hx-target="closest article" hx-swap="outerHTML">
        <?php else: ?>
          <span class="muted"><?= (int)$l['quantity'] ?> ×</span>
        <?php endif; ?>
        <span class="nowrap" style="min-width:70px;text-align:right"><?= e(coins((int)$l['quantity'] * (int)$l['unit_price_cp'])) ?></span>
      </li>
    <?php endforeach; ?>
    <?php if (!$cart['lines']): ?><li class="empty">Empty cart.</li><?php endif; ?>
  </ul>

  <div class="row-between" style="align-items:baseline">
    <span class="muted">Total</span>
    <span class="price price-lg"><?= e(coins($cart['total_cp'])) ?></span>
  </div>

  <?php if ($cart['player_note'] !== ''): ?>
    <p class="notice notice-warn" style="margin:0">“<?= e($cart['player_note']) ?>”</p>
  <?php endif; ?>

  <?php if ($pledged): ?>
    <section class="pool card-stack" aria-label="Who pays">
      <h4 class="pool-title"><?= $pending ? 'Pooled with the party' : 'Paid with the party' ?></h4>
      <ul class="list-plain pool-list">
        <?php foreach ($pledged as $p): $pays = $cart['payments'][(int)$p['character_id']]; ?>
          <li class="row-between">
            <span><?= e($p['character_name']) ?></span>
            <span class="nowrap"><?= e(coins($pays)) ?><?php if ($pending): ?>
              <?php if ($pays > (int)$p['coin_cp']): ?><span style="color:var(--clay-dark)"> · has only <?= e(coins((int)$p['coin_cp'])) ?></span>
              <?php else: ?><span class="muted small"> · holds <?= e(coins((int)$p['coin_cp'])) ?></span><?php endif; ?>
              <?php if ($pays < (int)$p['amount_cp']): ?><span class="muted small"> (pledged <?= e(coins((int)$p['amount_cp'])) ?>)</span><?php endif; ?>
            <?php endif; ?></span>
          </li>
        <?php endforeach; ?>
        <li class="row-between"><span><?= e($cart['character_name']) ?> <span class="muted small">(the rest)</span></span><span class="nowrap"><?= e(coins($cart['own_cp'])) ?></span></li>
      </ul>
    </section>
  <?php endif; ?>

  <?php if ($pending): ?>
    <?php foreach ($pledged as $p): if ($cart['payments'][(int)$p['character_id']] > (int)$p['coin_cp']): ?>
      <p class="notice notice-err" style="margin:0"><?= e($p['character_name']) ?> pledged <?= e(coins($cart['payments'][(int)$p['character_id']])) ?> but holds <?= e(coins((int)$p['coin_cp'])) ?>.</p>
    <?php endif; endforeach; ?>
    <p class="notice <?= $short ? 'notice-err' : 'notice-ok' ?>" style="margin:0">
      <?php $purseName = (int)$cart['shared_purse'] ? 'party purse' : 'purse'; ?>
      <?php if ($pledged) { $purseName = e($cart['character_name']) . '’s purse'; } ?>
      <?php if ($short): ?>
        Short on coin: <?= $purseName ?> holds <?= e(coins((int)$cart['coin_cp'])) ?>, needs <?= e(coins($cart['own_cp'] - (int)$cart['coin_cp'])) ?> more.
      <?php else: ?>
        <?= ucfirst($purseName) ?>: <?= e(coins((int)$cart['coin_cp'])) ?> → <?= e(coins((int)$cart['coin_cp'] - $cart['own_cp'])) ?> after purchase.
      <?php endif; ?>
    </p>
    <div class="actions">
      <button class="btn btn-go" type="button" style="flex:1 1 120px"
        hx-post="<?= e(url('/dm/carts/' . $cart['id'] . '/approve')) ?>" hx-vals='<?= e(json_encode(['seen' => $cart['signature']])) ?>' hx-target="closest article" hx-swap="outerHTML">Approve</button>
    </div>
    <form class="form-row" hx-post="<?= e(url('/dm/carts/' . $cart['id'] . '/decline')) ?>" hx-target="closest article" hx-swap="outerHTML">
      <label class="field grow">Reason <span class="small">(optional, shown to the player)</span>
        <input name="dm_note" maxlength="500" placeholder="The shopkeeper won’t haggle…">
      </label>
      <button class="btn btn-ghost" type="submit">Decline</button>
    </form>
  <?php elseif ($cart['dm_note'] !== ''): ?>
    <p class="muted small" style="margin:0">Your note: “<?= e($cart['dm_note']) ?>”</p>
  <?php endif; ?>
</article>
