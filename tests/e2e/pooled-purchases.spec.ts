import { test, expect, signIn, signInAsDm, toasts, TAMSIN, type OpenPage } from './fixtures';
import type { Page } from '@playwright/test';

// The seed's party keeps purses of their own: Bryn 412 gp, Tamsin 288 gp, Oskar 517 gp and Wren 67 gp.
// Chain mail at The Rusty Anvil costs 75 gp, more than Wren holds; a longsword there costs 15 gp.

const cart = (page: Page) => page.locator('#cart');
const purse = (page: Page) => page.locator('#purse');
const ask = (page: Page, buyer: string) => page.locator('#pool-asks li.pool-ask', { hasText: buyer });
const pledgeRow = (page: Page, name: string) => cart(page).locator('.pool-list li', { hasText: name });

/** As a player, fill a cart at The Rusty Anvil and ask the party to chip in. */
async function startPool(page: Page, player: string, add: Record<string, number>): Promise<void> {
  await signIn(page, player);
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  for (const [item, count] of Object.entries(add)) {
    await page.getByRole('button', { name: `Add ${item} to cart` }).click();
    for (let i = 1; i < count; i++) {
      await page.getByRole('button', { name: `One more ${item}` }).click();
    }
    await expect(cart(page).locator('.cart-line', { hasText: item }).locator('output')).toHaveText(String(count));
  }
  await cart(page).getByRole('button', { name: 'Pool resources' }).click();
  await expect(cart(page)).toContainText('Asking your party to chip in.');
}

/** As a player, answer a party member's ask from My pack: an amount to pledge, or null to say no. */
async function answer(page: Page, player: string, buyer: string, amount: string | null): Promise<void> {
  await signIn(page, player);
  await page.goto('/pack');
  const card = ask(page, buyer);
  if (amount === null) {
    await card.getByRole('button', { name: /Not this time|Take back my pledge/ }).click();
    await expect(toasts(page)).toContainText(`You won’t chip in for ${buyer}’s cart.`);
    return;
  }
  await card.getByLabel('Your pledge').fill(amount);
  await card.getByRole('button', { name: /Chip in|Change pledge/ }).click();
  await expect(toasts(page)).toContainText(`You pledged ${amount} towards ${buyer}’s cart.`);
}

test('a player pools the party’s coin for something they can’t afford, and the DM approves it', async ({ page }) => {
  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await page.getByRole('button', { name: 'Add Chain mail to cart' }).click();
  await expect(cart(page)).toContainText('That’s 8 gp more than your purse holds.');

  await cart(page).getByRole('button', { name: 'Pool resources' }).click();
  await expect(toasts(page)).toContainText('Asked the 3 others in your party to chip in.');
  // Everyone else is asked, and an equal share splits the cart four ways. The cart can't change meanwhile.
  for (const name of ['Bryn Ashvale', 'Oskar Vell', 'Tamsin Reed']) {
    await expect(pledgeRow(page, name)).toContainText('hasn’t answered');
  }
  await expect(cart(page)).toContainText('18 gp 7 sp 5 cp each, between 4 of you');
  await expect(cart(page).getByRole('button', { name: 'One more Chain mail' })).toHaveCount(0);
  await expect(cart(page).getByRole('button', { name: 'Send to DM for approval' })).toBeDisabled();

  // The others see a badge on My pack, and the ask there, suggesting an equal share.
  await signIn(page, 'bryn');
  await expect(page.locator('#offer-badge')).toContainText('1');
  await page.goto('/pack');
  await expect(ask(page, 'Wren Holloway')).toContainText('Wren Holloway is buying at The Rusty Anvil, for 75 gp');
  await expect(ask(page, 'Wren Holloway')).toContainText('1 × Chain mail');
  await expect(ask(page, 'Wren Holloway').getByLabel('Your pledge')).toHaveValue('18 gp 7 sp 5 cp');

  // When someone says no, the equal share is split between those still in.
  await answer(page, 'oskar', 'Wren Holloway', null);
  await expect(ask(page, 'Wren Holloway').locator('.status')).toHaveText('You said no');
  await expect(page.locator('#offer-badge')).toHaveText('');
  await signIn(page, 'tamsin');
  await page.goto('/pack');
  await expect(ask(page, 'Wren Holloway').getByLabel('Your pledge')).toHaveValue('25 gp');
  await answer(page, 'tamsin', 'Wren Holloway', '25 gp');
  await expect(ask(page, 'Wren Holloway').locator('.status')).toHaveText('You pledged 25 gp');
  await answer(page, 'bryn', 'Wren Holloway', '25 gp');

  // Their pledges and Wren's purse cover it now, so Wren can send it.
  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await expect(pledgeRow(page, 'Oskar Vell')).toContainText('won’t chip in');
  await expect(pledgeRow(page, 'Tamsin Reed')).toContainText('pledged 25 gp');
  await expect(cart(page).locator('.pool .row-between', { hasText: 'The party pledged' })).toContainText('50 gp');
  await expect(cart(page).locator('.pool .row-between', { hasText: 'You pay the rest' })).toContainText('25 gp');
  await expect(cart(page)).toContainText('You’ll have 42 gp left.');
  await cart(page).getByLabel('Note to the DM (optional)').fill('Bryn and Tamsin are helping');
  await cart(page).getByRole('button', { name: 'Send to DM for approval' }).click();
  await expect(cart(page)).toContainText('Waiting on your DM.');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 67 gp');

  // Once it's with the DM, the ask leaves the others' packs.
  await signIn(page, 'bryn');
  await page.goto('/pack');
  await expect(page.locator('#pool-asks')).toHaveCount(0);
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 412 gp');

  await signInAsDm(page);
  await page.goto('/dm/carts');
  const card = page.locator('article', { hasText: 'Wren Holloway' });
  await expect(card.locator('.pool-list li', { hasText: 'Bryn Ashvale' })).toContainText('25 gp');
  await expect(card.locator('.pool-list li', { hasText: 'Tamsin Reed' })).toContainText('25 gp');
  await expect(card.locator('.pool-list li', { hasText: 'the rest' })).toContainText('25 gp');
  await expect(card).toContainText('Wren Holloway’s purse: 67 gp → 42 gp after purchase.');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(page)).toContainText('Approved. Wren Holloway paid 25 gp and the party chipped in 50 gp.');

  // Each paid their part, and it's in their history.
  await signIn(page, 'wren');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 42 gp');
  await page.goto('/pack');
  await expect(page.locator('tbody tr', { hasText: 'Chain mail' })).toBeVisible();
  await expect(page.locator('li', { hasText: 'The Rusty Anvil' })).toContainText('the party chipped in 50 gp');
  await page.goto('/history');
  await expect(page.locator('tbody tr', { hasText: 'Paid at The Rusty Anvil, with 50 gp from the party' })).toContainText('25 gp');
  await signIn(page, 'tamsin');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 263 gp');
  await page.goto('/history');
  await expect(page.locator('tbody tr', { hasText: 'Chipped in for Wren Holloway’s cart at The Rusty Anvil' })).toContainText('25 gp');
  await signIn(page, 'bryn');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 387 gp');
  await signIn(page, 'oskar');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 517 gp');
});

test('pledges can’t be more than the cart needs or the pledger holds, and stopping calls them off', async ({ page }) => {
  await startPool(page, 'bryn', { 'Chain mail': 1 });
  // While it asks the party, the cart can't change.
  await page.getByRole('button', { name: 'Add Longsword to cart' }).click();
  await expect(toasts(page)).toContainText('You’re asking your party to chip in for this cart. Stop asking to change it.');
  await expect(cart(page).locator('.cart-line')).toHaveCount(1);

  // Wren holds 67 gp.
  await signIn(page, 'wren');
  await page.goto('/pack');
  // Each refusal reloads the pack, so each says something new, to tell when the page has its answer.
  for (const [typed, refusal] of [
    ['a few coins', 'Name how much you’ll chip in'],
    ['80 gp', 'Bryn Ashvale’s cart needs at most 75 gp more from the party.'],
    ['0', 'Name how much you’ll chip in'],
    ['70 gp', 'You have only 67 gp.'],
  ]) {
    await ask(page, 'Bryn Ashvale').getByLabel('Your pledge').fill(typed);
    await ask(page, 'Bryn Ashvale').getByRole('button', { name: 'Chip in' }).click();
    await expect(toasts(page)).toContainText(refusal);
  }
  await answer(page, 'wren', 'Bryn Ashvale', '60 gp');

  // Only what's left can still be pledged, which the suggestion keeps to rather than the equal share.
  await signIn(page, 'tamsin');
  await page.goto('/pack');
  await expect(ask(page, 'Bryn Ashvale')).toContainText('The others’ pledges leave only 15 gp for you.');
  await expect(ask(page, 'Bryn Ashvale').getByLabel('Your pledge')).toHaveValue('15 gp');
  await ask(page, 'Bryn Ashvale').getByLabel('Your pledge').fill('20 gp');
  await ask(page, 'Bryn Ashvale').getByRole('button', { name: 'Chip in' }).click();
  await expect(toasts(page)).toContainText('Bryn Ashvale’s cart needs at most 15 gp more from the party.');

  // A pledge can be changed, or taken back.
  await answer(page, 'wren', 'Bryn Ashvale', '50 gp');
  await expect(ask(page, 'Bryn Ashvale').getByLabel('Your pledge')).toHaveValue('50 gp');
  await expect(ask(page, 'Bryn Ashvale').locator('.status')).toHaveText('You pledged 50 gp');
  await answer(page, 'wren', 'Bryn Ashvale', null);
  await expect(ask(page, 'Bryn Ashvale').locator('.status')).toHaveText('You said no');
  await answer(page, 'tamsin', 'Bryn Ashvale', '20 gp');

  // Stopping calls the pledges off and lets the cart change again.
  await signIn(page, 'bryn');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await expect(pledgeRow(page, 'Wren Holloway')).toContainText('won’t chip in');
  await expect(pledgeRow(page, 'Tamsin Reed')).toContainText('pledged 20 gp');
  await cart(page).getByRole('button', { name: 'Stop asking the party' }).click();
  await expect(toasts(page)).toContainText('Stopped asking your party.');
  await expect(cart(page).locator('.pool')).toHaveCount(0);
  await expect(cart(page).getByRole('button', { name: 'One more Chain mail' })).toBeVisible();
  await expect(cart(page).getByRole('button', { name: 'Pool resources' })).toBeVisible();
  await signIn(page, 'oskar');
  await expect(page.locator('#offer-badge')).toHaveText('');
  await page.goto('/pack');
  await expect(page.locator('#pool-asks')).toHaveCount(0);
});

test('a pooling cart the DM empties stops asking the party, and can be stopped and filled again', async ({ page }) => {
  await startPool(page, 'wren', { 'Chain mail': 1 });
  await signIn(page, 'bryn');
  await expect(page.locator('#offer-badge')).toContainText('1');

  await signInAsDm(page);
  await page.goto('/dm/stores');
  await page.getByRole('link', { name: /The Rusty Anvil/ }).click();
  await page.locator('#stock-body tr', { hasText: 'Chain mail' }).getByRole('button', { name: 'Pull from shelf' }).click();
  await expect(page.locator('#stock-body tr', { hasText: 'Chain mail' })).toHaveCount(0);

  // Nobody is asked to chip in for an empty cart.
  await signIn(page, 'bryn');
  await expect(page.locator('#offer-badge')).toHaveText('');
  await page.goto('/pack');
  await expect(page.locator('#pool-asks')).toHaveCount(0);

  // Wren can still stop asking, and then fill the cart again.
  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await expect(cart(page)).toContainText('Everything that was in it has gone from the shelf.');
  await expect(cart(page).locator('.pool')).toHaveCount(0);
  await cart(page).getByRole('button', { name: 'Stop asking the party' }).click();
  await expect(toasts(page)).toContainText('Stopped asking your party.');
  await page.getByRole('button', { name: 'Add Longsword to cart' }).click();
  await expect(cart(page).locator('.cart-line', { hasText: 'Longsword' })).toBeVisible();
  await expect(cart(page).getByRole('button', { name: 'Pool resources' })).toBeVisible();
});

test('a pooling cart shows the party’s answers as they come in', async ({ page, openPage }) => {
  await startPool(page, 'wren', { 'Chain mail': 1 });
  const bryn = await openPage();
  await answer(bryn, 'bryn', 'Wren Holloway', '30 gp');
  // Wren's page checks for answers by itself.
  await expect(pledgeRow(page, 'Bryn Ashvale')).toContainText('pledged 30 gp', { timeout: 20_000 });
});

test('the DM pays pledges in proportion when they cut a pooled cart, and refuses a pledge its pledger can’t pay', async ({ page }) => {
  // Two longswords, 30 gp, all pledged: Bryn 20 gp and Tamsin 10 gp, so Wren pays nothing.
  await startPool(page, 'wren', { Longsword: 2 });
  await answer(page, 'bryn', 'Wren Holloway', '20 gp');
  await answer(page, 'tamsin', 'Wren Holloway', '10 gp');
  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await cart(page).getByRole('button', { name: 'Send to DM for approval' }).click();
  await expect(cart(page)).toContainText('Waiting on your DM.');

  // Tamsin spends her coin before the DM gets to it.
  await signInAsDm(page);
  await page.goto(`/dm/inventory/${TAMSIN}`);
  await page.locator('#sheet').getByLabel('Gold').fill('4');
  await page.locator('#sheet').getByRole('button', { name: 'Save' }).click();
  await expect(toasts(page)).toContainText('Saved Tamsin Reed’s purse: 4 gp.');
  await page.goto('/dm/carts');
  const card = page.locator('article', { hasText: 'Wren Holloway' });
  await expect(card).toContainText('Tamsin Reed pledged 10 gp but holds 4 gp.');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(page)).toContainText('Tamsin Reed pledged 10 gp but has only 4 gp.');
  await expect(card.locator('.status')).toHaveText('Pending');

  // Cut to one longsword, the pledges pay half each.
  await card.getByLabel('Quantity of Longsword').fill('1');
  await card.getByLabel('Quantity of Longsword').press('Tab');
  await expect(card.locator('.price-lg')).toHaveText('15 gp');
  await expect(card.locator('.pool-list li', { hasText: 'Bryn Ashvale' })).toContainText('10 gp');
  await expect(card.locator('.pool-list li', { hasText: 'Bryn Ashvale' })).toContainText('(pledged 20 gp)');
  await expect(card.locator('.pool-list li', { hasText: 'Tamsin Reed' })).toContainText('5 gp');
  await expect(card.locator('.pool-list li', { hasText: 'the rest' })).toContainText('0 gp');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(page)).toContainText('Tamsin Reed pledged 5 gp but has only 4 gp.');

  await page.goto(`/dm/inventory/${TAMSIN}`);
  await page.locator('#sheet').getByLabel('Gold').fill('288');
  await page.locator('#sheet').getByRole('button', { name: 'Save' }).click();
  await expect(toasts(page)).toContainText('Saved Tamsin Reed’s purse: 288 gp.');
  await page.goto('/dm/carts');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(page)).toContainText('Approved. Wren Holloway paid 0 gp and the party chipped in 15 gp.');

  await signIn(page, 'bryn');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 402 gp');
  await signIn(page, 'tamsin');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 283 gp');
  await signIn(page, 'wren');
  await expect(purse(page)).toHaveAttribute('aria-label', 'Purse: 67 gp');
});

test('the DM won’t approve a pooled cart whose pledges changed since their page showed it', async ({ page, openPage }) => {
  await startPool(page, 'wren', { 'Chain mail': 1 });
  await answer(page, 'bryn', 'Wren Holloway', '30 gp');
  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await cart(page).getByRole('button', { name: 'Send to DM for approval' }).click();
  await expect(cart(page)).toContainText('Waiting on your DM.');

  const dm = await openPage();
  await signInAsDm(dm);
  await dm.goto('/dm/carts');
  // Meanwhile Wren withdraws it, Bryn lowers the pledge, and Wren sends it again.
  await cart(page).getByRole('button', { name: 'Withdraw to make changes' }).click();
  await expect(toasts(page)).toContainText('It’s back with your party');
  await expect(cart(page)).toContainText('Asking your party to chip in.');
  const bryn = await openPage();
  await answer(bryn, 'bryn', 'Wren Holloway', '10 gp');
  await cart(page).getByRole('button', { name: 'Send to DM for approval' }).click();
  await expect(cart(page)).toContainText('Waiting on your DM.');

  const card = dm.locator('article', { hasText: 'Wren Holloway' });
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(dm)).toContainText('This cart changed since you opened it.');
  await expect(card.locator('.pool-list li', { hasText: 'Bryn Ashvale' })).toContainText('10 gp');
  await expect(card).toContainText('Wren Holloway’s purse: 67 gp → 2 gp after purchase.');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(dm)).toContainText('Approved. Wren Holloway paid 65 gp and the party chipped in 10 gp.');
});

test('a party sharing one purse can’t pool, and sharing calls off pools under way', async ({ page }) => {
  await startPool(page, 'wren', { 'Chain mail': 1 });
  await answer(page, 'bryn', 'Wren Holloway', '30 gp');

  await signInAsDm(page);
  await page.goto('/dm/campaigns');
  await page.locator('tbody tr', { hasText: 'Running now' }).getByRole('button', { name: 'Share one purse' }).click();
  await expect(toasts(page)).toContainText('now shares one purse');

  await signIn(page, 'wren');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  await expect(cart(page).locator('.pool')).toHaveCount(0);
  await expect(cart(page).getByRole('button', { name: 'Pool resources' })).toHaveCount(0);
  await expect(cart(page)).toContainText('The party purse will have');
  await expect(cart(page).getByRole('button', { name: 'One more Chain mail' })).toBeVisible();
  await signIn(page, 'bryn');
  await page.goto('/pack');
  await expect(page.locator('#pool-asks')).toHaveCount(0);
});
