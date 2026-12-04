<?php $p = coin_parts($coin); ?>
<div class="player-main">
  <main class="main">
    <header class="page-head">
      <div>
        <p class="muted" style="margin:0"><?= e($char['class_label']) ?></p>
        <h1 class="page-title"><?= e($char['name']) ?>’s Pack</h1>
      </div>
      <div class="card coins" style="font-size:22px" id="pack-coins">
        <?php if ($shared): ?><span class="muted small">Party purse</span><?php endif; ?>
        <span><strong class="gp"><?= number_format($p['gp']) ?></strong> gp</span>
        <span><strong class="sp"><?= $p['sp'] ?></strong> sp</span>
        <span><strong class="cp"><?= $p['cp'] ?></strong> cp</span>
      </div>
    </header>
    <?php if ($shared): ?>
      <p class="muted" style="margin:0;max-width:680px">Your party shares one purse: purchases come out of it and sales go into it. Put things in the party stash for anyone in the party to take.</p>
    <?php endif; ?>

    <?php if ($asks): ?>
      <section aria-labelledby="asks-h">
        <h2 class="section-title" id="asks-h">Your party asks you to chip in</h2>
        <ul class="list-plain card" style="padding:0 18px" id="pool-asks">
          <?php foreach ($asks as $a):
            $mine = current(array_filter($a['pledges'], fn($p) => (int)$p['character_id'] === (int)$char['id']));
            $share = pool_equal_share($a);
            // An equal share, unless the others' pledges leave less, or this purse holds less: the most it can pledge.
            $room = pool_room($a, (int)$char['id']);
            $suggest = min($share, $room, max($coin, 1));
            $sharing = 1 + count(array_filter($a['pledges'], fn($p) => $p['status'] !== 'declined'));
            $aid = 'pool-' . (int)$a['id'];
            [$statusClass, $statusLabel] = match ($mine['status']) {
                'pledged'  => ['open', 'You pledged ' . coins((int)$mine['amount_cp'])],
                'declined' => ['declined', 'You said no'],
                default    => ['pending', 'Waiting on you'],
            }; ?>
            <li class="pool-ask card-stack" aria-labelledby="<?= $aid ?>-h">
              <div class="row-between" style="align-items:flex-start">
                <span id="<?= $aid ?>-h"><strong><?= e($a['character_name']) ?></strong> is buying at <?= e($a['store_name']) ?>, for <strong><?= e(coins($a['total_cp'])) ?></strong></span>
                <span class="status status-<?= $statusClass ?>"><?= e($statusLabel) ?></span>
              </div>
              <div class="muted small"><?= e(implode(', ', array_map(fn($l) => $l['quantity'] . ' × ' . named_with_notes($l['name'], $l['notes']), $a['lines']))) ?></div>
              <div class="small">The party has pledged <?= e(coins($a['pledged_cp'])) ?> so far. An equal share is <strong><?= e(coins($share)) ?></strong>, between the <?= $sharing ?> of you still in.<?php if ($room <= 0): ?> The others have pledged all of it.<?php elseif ($room < $share): ?> The others’ pledges leave only <?= e(coins($room)) ?> for you.<?php endif; ?></div>
              <form class="form-row" method="post" action="<?= e(url('/pack/pools/' . $a['id'] . '/pledge')) ?>">
                <?= csrf_field() ?>
                <label class="field mid" for="<?= $aid ?>-amount">Your pledge
                  <input id="<?= $aid ?>-amount" name="amount" maxlength="40" required
                    value="<?= e(coins($mine['status'] === 'pledged' ? (int)$mine['amount_cp'] : $suggest)) ?>">
                </label>
                <button class="btn btn-go" type="submit"><?= $mine['status'] === 'pledged' ? 'Change pledge' : 'Chip in' ?></button>
              </form>
              <?php if ($mine['status'] !== 'declined'): ?>
                <form method="post" action="<?= e(url('/pack/pools/' . $a['id'] . '/decline')) ?>">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost" type="submit"><?= $mine['status'] === 'pledged' ? 'Take back my pledge' : 'Not this time' ?></button>
                </form>
              <?php endif; ?>
              <p class="muted small" style="margin:0">You have <?= e(coins($coin)) ?>. A pledge only leaves your purse when the DM approves <?= e($a['character_name']) ?>’s cart.</p>
            </li>
          <?php endforeach; ?>
        </ul>
      </section>
    <?php endif; ?>

    <div class="table-wrap">
      <table class="ledger" style="min-width:640px">
        <thead><tr><th>Item</th><th>Category</th><th>Qty</th><th>Weight</th><th><span class="visually-hidden">Sell</span></th></tr></thead>
        <tbody>
          <?php foreach ($rows as $r): $sid = 'sell-' . (int)$r['id']; ?>
            <tr>
              <td><div class="item-name"><?= e($r['name']) ?></div><?php if ($r['notes'] !== ''): ?><div class="muted small"><?= e($r['notes']) ?></div><?php endif; ?>
                <?php if (($r['description'] ?? '') !== ''): ?>
                  <details class="item-desc">
                    <summary>About the <?= e($r['name']) ?></summary>
                    <p><?= e($r['description']) ?></p>
                  </details>
                <?php endif; ?>
              </td>
              <td><?= category_tag($r['category'], $r['category_slug']) ?></td>
              <td><?= (int)$r['quantity'] ?></td>
              <td class="nowrap"><?= e(fmt_weight((float)$r['weight'] * (int)$r['quantity'])) ?></td>
              <td class="right">
                <?php if ($r['sellable'] > 0): ?>
                  <details class="inline sell-details">
                    <summary aria-label="Sell <?= e($r['name']) ?>">Sell…</summary>
                    <form class="sell-form card-stack" method="post" action="<?= e(url('/pack/' . $r['id'] . '/sell')) ?>">
                      <?= csrf_field() ?>
                      <div class="form-row">
                        <label class="field tiny" for="<?= $sid ?>-qty">How many
                          <input id="<?= $sid ?>-qty" name="quantity" type="number" min="1" max="<?= (int)$r['sellable'] ?>" value="<?= (int)$r['sellable'] ?>" required>
                        </label>
                        <label class="field mid" for="<?= $sid ?>-price">Asking price, for all
                          <input id="<?= $sid ?>-price" name="price" maxlength="40" placeholder="e.g. 8 gp" required>
                        </label>
                      </div>
                      <?php if ((int)$r['price_cp'] > 0): ?>
                        <p class="muted small" style="margin:0">The catalog prices it at <?= e(coins((int)$r['price_cp'])) ?> each.</p>
                      <?php endif; ?>
                      <label class="field" for="<?= $sid ?>-note">Note to the DM (optional)
                        <input id="<?= $sid ?>-note" name="player_note" maxlength="500" placeholder="Who are you selling to?">
                      </label>
                      <button class="btn btn-primary" type="submit">Offer to the DM</button>
                    </form>
                  </details>
                  <?php if ($shared): ?>
                    <details class="inline sell-details">
                      <summary aria-label="Put <?= e($r['name']) ?> in the party stash">To party…</summary>
                      <form class="sell-form card-stack" method="post" action="<?= e(url('/pack/' . $r['id'] . '/stash')) ?>">
                        <?= csrf_field() ?>
                        <label class="field tiny" for="<?= $sid ?>-stash-qty">How many
                          <input id="<?= $sid ?>-stash-qty" name="quantity" type="number" min="1" max="<?= (int)$r['sellable'] ?>" value="<?= (int)$r['sellable'] ?>" required>
                        </label>
                        <button class="btn btn-primary" type="submit">Put in the party stash</button>
                      </form>
                    </details>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="muted small">On offer</span>
                <?php endif; ?>
              </td>
            </tr>
          <?php endforeach; ?>
          <?php if (!$rows): ?><tr><td colspan="5" class="empty">Your pack is empty.</td></tr><?php endif; ?>
        </tbody>
      </table>
    </div>
    <?= render('partials/carried_oob', ['char' => $char, 'carried' => $carried, 'inline' => true]) ?>

    <?php if ($shared): ?>
      <h2 class="section-title">Party stash</h2>
      <div class="table-wrap">
        <table class="ledger" id="party-stash" style="min-width:640px">
          <thead><tr><th>Item</th><th>Category</th><th>Qty</th><th>Weight</th><th><span class="visually-hidden">Take</span></th></tr></thead>
          <tbody>
            <?php foreach ($stash as $r): $tid = 'take-' . (int)$r['id']; ?>
              <tr>
                <td><div class="item-name"><?= e($r['name']) ?></div><?php if ($r['notes'] !== ''): ?><div class="muted small"><?= e($r['notes']) ?></div><?php endif; ?>
                  <?php if (($r['description'] ?? '') !== ''): ?>
                    <details class="item-desc">
                      <summary>About the <?= e($r['name']) ?></summary>
                      <p><?= e($r['description']) ?></p>
                    </details>
                  <?php endif; ?>
                </td>
                <td><?= category_tag($r['category'], $r['category_slug']) ?></td>
                <td><?= (int)$r['quantity'] ?></td>
                <td class="nowrap"><?= e(fmt_weight((float)$r['weight'] * (int)$r['quantity'])) ?></td>
                <td class="right">
                  <details class="inline sell-details">
                    <summary aria-label="Take <?= e($r['name']) ?>">Take…</summary>
                    <form class="sell-form card-stack" method="post" action="<?= e(url('/pack/stash/' . $r['id'] . '/take')) ?>">
                      <?= csrf_field() ?>
                      <label class="field tiny" for="<?= $tid ?>-qty">How many
                        <input id="<?= $tid ?>-qty" name="quantity" type="number" min="1" max="<?= (int)$r['quantity'] ?>" value="<?= (int)$r['quantity'] ?>" required>
                      </label>
                      <button class="btn btn-primary" type="submit">Take into my pack</button>
                    </form>
                  </details>
                </td>
              </tr>
            <?php endforeach; ?>
            <?php if (!$stash): ?><tr><td colspan="5" class="empty">The party stash is empty.</td></tr><?php endif; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($offers || $sold): ?>
      <h2 class="section-title">Your offers to sell</h2>
      <ul class="list-plain card" style="padding:0 18px" id="sales">
        <?php foreach (array_merge($offers, $sold) as $s):
          $label = ['pending' => 'Waiting on DM', 'countered' => 'Counter-offer', 'sold' => 'Sold', 'rejected' => 'Rejected', 'declined' => 'You declined'][$s['status']] ?? $s['status']; ?>
          <li class="sale-offer" style="padding:12px 0">
            <div class="row-between">
              <span><strong><?= (int)$s['quantity'] ?> × <?= e($s['name']) ?></strong><?php if ($s['notes'] !== ''): ?> <span class="muted small">(<?= e($s['notes']) ?>)</span><?php endif; ?>
                · you asked <?= e(coins((int)$s['asking_cp'])) ?><?php if ($s['status'] === 'sold'): ?> · sold for <?= e(coins($s['price_cp'])) ?><?php endif; ?></span>
              <span class="status status-<?= e($s['status']) ?>"><?= e($label) ?></span>
            </div>
            <?php if ($s['dm_note'] !== ''): ?><div class="muted small">DM: “<?= e($s['dm_note']) ?>”</div><?php endif; ?>
            <?php if ($s['status'] === 'countered'): ?>
              <p class="notice notice-warn" style="margin:8px 0">Your DM offers <strong><?= e(coins((int)$s['offer_cp'])) ?></strong> for the lot.</p>
              <div class="actions">
                <form method="post" action="<?= e(url('/pack/sales/' . $s['id'] . '/accept')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="offer_cp" value="<?= (int)$s['offer_cp'] ?>">
                  <button class="btn btn-go" type="submit">Accept <?= e(coins((int)$s['offer_cp'])) ?></button>
                </form>
                <form method="post" action="<?= e(url('/pack/sales/' . $s['id'] . '/decline')) ?>">
                  <?= csrf_field() ?>
                  <button class="btn btn-ghost" type="submit">Decline</button>
                </form>
              </div>
            <?php elseif ($s['status'] === 'pending'): ?>
              <form method="post" action="<?= e(url('/pack/sales/' . $s['id'] . '/withdraw')) ?>" style="margin-top:4px">
                <?= csrf_field() ?>
                <button class="link-btn" type="submit">Withdraw offer</button>
              </form>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <?php if ($orders): ?>
      <h2 class="section-title">Your orders</h2>
      <ul class="list-plain card" style="padding:0 18px">
        <?php foreach ($orders as $o):
          $label = ['submitted' => 'Waiting on DM', 'approved' => 'Approved', 'declined' => 'Declined'][$o['status']] ?? $o['status']; ?>
          <li style="padding:12px 0">
            <div class="row-between">
              <span><strong><?= e($o['store_name']) ?></strong> · <?= (int)$o['unit_count'] ?> items · <?= e(coins($o['total_cp'])) ?><?php if ($o['pledged_cp'] > 0): ?> · <?= $o['status'] === 'approved' ? 'the party chipped in' : 'the party pledged' ?> <?= e(coins($o['total_cp'] - $o['own_cp'])) ?><?php endif; ?></span>
              <span class="status status-<?= e($o['status']) ?>"><?= e($label) ?></span>
            </div>
            <?php if ($o['status'] === 'declined' && $o['dm_note'] !== ''): ?>
              <div class="muted small">DM: “<?= e($o['dm_note']) ?>”</div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </main>
</div>
