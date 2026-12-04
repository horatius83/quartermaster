<?php
$coin = spendable_cp($char);
$shared = shares_purse();
$waiting = $cart && $cart['status'] === 'submitted';
$lines = $cart['lines'] ?? [];
$total = $cart['total_cp'] ?? 0;
// A cart asking the party to chip in can't change until the player stops asking, and checks for their answers.
$pooled = !empty($cart['pooled']);
$pooling = $pooled && !$waiting;
$canPool = !$shared && !$pooled && !$waiting && $lines && count(party_names()) > 1;
$own = $pooled ? $cart['own_cp'] : $total;
$covered = $own <= $coin;
$storeUrl = url('/shop/' . $store['id']);
?>
<aside id="cart" class="card cart-panel" aria-labelledby="cart-h"
  <?php if ($pooling): ?>hx-get="<?= e($storeUrl) ?>" hx-trigger="every 10s [qmCartIdle()]" hx-target="this" hx-swap="outerHTML"<?php endif; ?>>
  <h2 id="cart-h" class="card-title" style="font-size:38px">Your cart</h2>
  <div class="muted small" style="margin-top:-8px">for <?= e($store['name']) ?></div>

  <?php if ($waiting): ?>
    <p class="notice notice-warn" style="margin:0">Waiting on your DM. You’ll see the result in <a href="<?= e(url('/pack')) ?>">My pack</a>.</p>
  <?php elseif ($pooling): ?>
    <p class="notice notice-warn" style="margin:0">Asking your party to chip in. Your cart can’t change until you stop asking.</p>
  <?php endif; ?>

  <?php if (!$lines && $pooling): ?>
    <p class="muted" style="margin:8px 0">Everything that was in it has gone from the shelf. Stop asking your party to fill it again.</p>
  <?php elseif (!$lines): ?>
    <p class="muted" style="margin:8px 0">Nothing here yet. Browse the shelves and add what you need.</p>
  <?php else: ?>
    <ul class="list-plain">
      <?php foreach ($lines as $l): $u = url('/shop/line/' . $l['id']); $label = named_with_notes($l['name'], $l['notes']); ?>
        <li class="cart-line">
          <span class="name"><?= e($l['name']) ?><?php if ($l['notes'] !== ''): ?><br><span class="muted small"><?= e($l['notes']) ?></span><?php endif; ?>
            <?php if ($l['list_price_cp'] !== null): ?>
              <br><span class="muted small"><?= e(coins((int)$l['unit_price_cp'])) ?> each · shelf price <?= e(coins((int)$l['list_price_cp'])) ?></span>
            <?php endif; ?>
          </span>
          <?php if ($waiting || $pooling): ?>
            <span class="muted"><?= (int)$l['quantity'] ?> ×</span>
          <?php else: ?>
            <span class="stepper">
              <button class="round-btn" style="width:32px;height:32px" type="button" aria-label="One fewer <?= e($label) ?>"
                hx-post="<?= e($u) ?>" hx-vals='{"delta": -1}' hx-target="#cart" hx-swap="outerHTML">−</button>
              <output style="min-width:24px;font-size:18px"><?= (int)$l['quantity'] ?></output>
              <button class="round-btn" style="width:32px;height:32px" type="button" aria-label="One more <?= e($label) ?>"
                hx-post="<?= e($u) ?>" hx-vals='{"delta": 1}' hx-target="#cart" hx-swap="outerHTML">+</button>
            </span>
          <?php endif; ?>
          <span class="nowrap" style="min-width:64px;text-align:right"><?= e(coins((int)$l['quantity'] * (int)$l['unit_price_cp'])) ?></span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>

  <div class="row-between" style="align-items:baseline">
    <span class="muted">Total</span>
    <span class="price price-lg"><?= e(coins($total)) ?></span>
  </div>

  <?php if ($pooled && $lines): $share = pool_equal_share($cart); $sharing = 1 + count(array_filter($cart['pledges'], fn($p) => $p['status'] !== 'declined')); ?>
    <section class="pool card-stack" aria-labelledby="pool-h">
      <h3 id="pool-h" class="pool-title">Your party</h3>
      <ul class="list-plain pool-list">
        <?php foreach ($cart['pledges'] as $p): $pays = $cart['payments'][(int)$p['character_id']] ?? 0; ?>
          <li class="row-between">
            <span><?= e($p['character_name']) ?></span>
            <span class="pool-answer pool-<?= e($p['status']) ?>">
              <?= match ($p['status']) {
                  'pledged'  => 'pledged ' . e(coins((int)$p['amount_cp'])),
                  'declined' => 'won’t chip in',
                  default    => $waiting ? 'didn’t answer' : 'hasn’t answered',
              } ?>
            </span>
          </li>
          <?php if ($p['status'] === 'pledged' && $pays > (int)$p['coin_cp']): ?>
            <li class="small" style="color:var(--clay-dark)"><?= e($p['character_name']) ?> has only <?= e(coins((int)$p['coin_cp'])) ?> now.</li>
          <?php endif; ?>
        <?php endforeach; ?>
      </ul>
      <p class="muted small" style="margin:0">An equal share is <?= e(coins($share)) ?> each, between <?= $sharing ?> of you.</p>
      <div class="row-between"><span class="muted">The party pledged</span><span class="nowrap"><?= e(coins($cart['pledged_cp'])) ?></span></div>
      <div class="row-between"><span class="muted">You pay the rest</span><span class="nowrap"><?= e(coins($own)) ?></span></div>
    </section>
  <?php endif; ?>

  <?php if ($lines): ?>
    <p class="notice <?= $covered ? 'notice-ok' : 'notice-err' ?>" style="margin:0">
      <?php if (!$covered): ?>
        <?= $pooled ? 'With what your party pledged, that’s ' : 'That’s ' ?><?= e(coins($own - $coin)) ?><?= $shared ? ' more than the party purse holds.' : ' more than your purse holds.' ?>
      <?php else: ?>
        <?= ($shared ? 'The party purse will have ' : 'You’ll have ') . e(coins($coin - $own)) ?> left.
      <?php endif; ?>
    </p>
  <?php endif; ?>

  <?php if ($waiting): ?>
    <?php if ($cart['player_note'] !== ''): ?><p class="muted small" style="margin:0">Your note: “<?= e($cart['player_note']) ?>”</p><?php endif; ?>
    <button class="btn btn-ghost" type="button" hx-post="<?= e($storeUrl . '/withdraw') ?>" hx-target="#cart" hx-swap="outerHTML">Withdraw to make changes</button>
  <?php elseif ($lines): ?>
    <form class="card-stack" hx-post="<?= e($storeUrl . '/submit') ?>" hx-target="#cart" hx-swap="outerHTML">
      <label class="field">Note to the DM (optional)
        <textarea name="player_note" rows="2" maxlength="500" placeholder="<?= $pooling ? 'Who’s chipping in for what?' : 'Haggling? Trading something in?' ?>"></textarea>
      </label>
      <button class="btn btn-primary btn-big" type="submit"<?= $pooling && !$covered ? ' disabled' : '' ?>>Send to DM for approval</button>
      <p class="muted small" style="margin:0;text-align:center"><?= match (true) {
          $shared  => 'It’s paid from the party purse, once your DM approves.',
          $pooling => ($covered ? 'Your party pays what they pledged, and you the rest, once your DM approves.' : 'You can send it once your party’s pledges and your purse cover it.'),
          default  => 'Coin is only spent once your DM approves.',
      } ?></p>
    </form>
    <?php if ($canPool): ?>
      <div class="pool-offer card-stack">
        <button class="btn btn-ghost" type="button" hx-post="<?= e($storeUrl . '/pool') ?>" hx-target="#cart" hx-swap="outerHTML">Pool resources</button>
        <p class="muted small" style="margin:0;text-align:center">Ask the rest of your party to chip in. Nobody pays until your DM approves.</p>
      </div>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($pooling): // Even once the DM has taken everything in it off the shelf, so the cart can be filled again. ?>
    <button class="btn btn-ghost" type="button" hx-post="<?= e($storeUrl . '/unpool') ?>" hx-target="#cart" hx-swap="outerHTML"
      hx-confirm="Stop asking your party? Their pledges will be called off.">Stop asking the party</button>
  <?php endif; ?>
</aside>
