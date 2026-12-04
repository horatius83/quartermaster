import type { Page } from '@playwright/test';
import { test, expect, signIn, signInAsDm, toasts, BRYN } from './fixtures';

const categoryOf = (page: Page, name: string) =>
  page.locator('#catalog-body tr').filter({ has: page.locator(`input[name="name"][value="${name}"]`) }).getByLabel('Category');

// The Rusty Anvil is the seed's first store.
const RUSTY_ANVIL = 1;

/** As the DM, put a new service on The Rusty Anvil's shelf. */
async function stockService(page: Page, name: string, price: string): Promise<void> {
  await signInAsDm(page);
  await page.goto(`/dm/stores/${RUSTY_ANVIL}`);
  const form = page.locator('#stock-form');
  await form.getByRole('combobox', { name: 'Stock an item' }).fill(name);
  await form.getByLabel('Price').fill(price);
  await form.locator('select[name="category_id"]').selectOption('Service');
  await form.getByRole('button', { name: 'Add to shelf' }).click();
  await expect(page.locator('#stock-body tr', { hasText: name })).toContainText('Service');
}

test('a service bought at a store is paid for and recorded, but never goes in the pack', async ({ page }) => {
  await stockService(page, 'Blade sharpening', '5 sp');

  // Bryn starts with 412 gp.
  await signIn(page, 'bryn');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  const ware = page.locator('#wares article', { hasText: 'Blade sharpening' });
  await expect(ware.locator('.tag')).toHaveText('Service');
  await ware.getByRole('button', { name: 'Add Blade sharpening to cart' }).click();
  await page.getByRole('button', { name: 'One more Blade sharpening' }).click();
  const cart = page.locator('#cart');
  await expect(cart).toContainText('You’ll have 411 gp left.');
  await cart.getByRole('button', { name: 'Send to DM for approval' }).click();
  await expect(cart).toContainText('Waiting on your DM.');

  await signInAsDm(page);
  await page.goto('/dm/carts');
  const card = page.locator('article', { hasText: 'Bryn Ashvale' });
  await expect(card.locator('.cart-line', { hasText: 'Blade sharpening' })).toContainText('Service');
  await card.getByRole('button', { name: 'Approve' }).click();
  await expect(card.locator('.status')).toHaveText('Approved');

  await signIn(page, 'bryn');
  await page.goto('/pack');
  await expect(page.locator('#purse')).toHaveAttribute('aria-label', 'Purse: 411 gp');
  await expect(page.locator('tbody tr', { hasText: 'Blade sharpening' })).toHaveCount(0);

  await page.goto('/history');
  const service = page.locator('tbody tr', { hasText: 'Blade sharpening' });
  await expect(service).toContainText('2 ×');
  await expect(service).toContainText('Service paid for');
  await expect(service).toContainText('At The Rusty Anvil');
  // No + or −: nothing went into the pack.
  await expect(service.locator('.delta')).not.toContainText(/[+−]/);
  const paid = page.locator('tbody tr', { hasText: 'Paid at The Rusty Anvil' });
  await expect(paid).toContainText('−1 gp');
});

test('a cart of goods and services puts only the goods in the pack', async ({ page }) => {
  await stockService(page, 'Armor fitting', '2 gp');

  await signIn(page, 'bryn');
  await page.getByRole('link', { name: 'The Rusty Anvil' }).click();
  const cart = page.locator('#cart');
  await page.getByRole('button', { name: 'Add Longsword to cart' }).click();
  // Let the first add land before the second, so neither reply draws the cart over the other.
  await expect(cart).toContainText('Longsword');
  await page.getByRole('button', { name: 'Add Armor fitting to cart' }).click();
  await expect(cart).toContainText('You’ll have 395 gp left.');
  await cart.getByRole('button', { name: 'Send to DM for approval' }).click();

  await signInAsDm(page);
  await page.goto('/dm/carts');
  await page.locator('article', { hasText: 'Bryn Ashvale' }).getByRole('button', { name: 'Approve' }).click();
  await expect(toasts(page)).toContainText('Bryn Ashvale paid 17 gp.');

  await page.goto(`/dm/inventory/${BRYN}`);
  const pack = page.locator('#inv-body');
  await expect(pack.locator('tr', { hasText: 'Longsword' })).toHaveCount(2);
  await expect(pack).not.toContainText('Armor fitting');
  // A pack's filters leave out services, since a pack never holds one.
  await expect(page.locator('#inv-filters')).not.toContainText('Service');

  await page.goto(`/dm/history/${BRYN}`);
  await expect(page.locator('tbody tr', { hasText: 'Armor fitting' })).toContainText('Service paid for');
  await expect(page.locator('tbody tr', { hasText: 'Longsword' }).first()).toContainText('Bought');
});

test('the DM can’t give a service to a pack', async ({ page }) => {
  await stockService(page, 'Rope splicing', '5 sp');
  await page.goto(`/dm/inventory/${BRYN}`);
  const form = page.locator('#give-form');
  await expect(form.locator('select[name="category_id"] option', { hasText: 'Service' })).toHaveCount(0);
  const item = form.getByLabel('Item', { exact: true });
  // Its suggestions leave services out.
  await item.fill('rope');
  const suggestions = page.locator('#give-item-suggest');
  await expect(suggestions).toContainText('Hempen rope');
  await expect(suggestions).not.toContainText('Rope splicing');
  await item.fill('Rope splicing');
  await form.getByRole('button', { name: 'Add to pack' }).click();
  await expect(toasts(page)).toContainText('Rope splicing is a service, so it can’t go in a pack.');
  await expect(page.locator('#inv-body')).not.toContainText('Rope splicing');
});

test('the DM can’t put a service in the party stash', async ({ page }) => {
  await stockService(page, 'Blade sharpening', '5 sp');
  await page.goto('/dm/campaigns');
  await page.locator('tbody tr', { hasText: 'Running now' }).getByRole('button', { name: 'Share one purse' }).click();
  await expect(toasts(page)).toContainText('now shares one purse');

  await page.goto('/dm/party-stash');
  const form = page.locator('#give-form');
  await form.getByLabel('Item', { exact: true }).fill('Blade sharpening');
  await form.getByRole('button', { name: 'Add to stash' }).click();
  await expect(toasts(page)).toContainText('Blade sharpening is a service, so it can’t go in a pack.');
  await expect(page.locator('#inv-body')).not.toContainText('Blade sharpening');
});

test('the stock form won’t sell a catalog item as a service it isn’t', async ({ page }) => {
  await signInAsDm(page);
  await page.goto(`/dm/stores/${RUSTY_ANVIL}`);
  const form = page.locator('#stock-form');
  await form.getByRole('combobox', { name: 'Stock an item' }).fill('Quiver');
  // Wait for the catalog's details, which set Category to the item's own, before choosing another.
  await expect(page.locator('#stock-item-description')).toHaveAttribute('data-found', '1');
  await form.locator('select[name="category_id"]').selectOption('Service');
  await form.getByRole('button', { name: 'Add to shelf' }).click();
  await expect(toasts(page)).toContainText('Quiver is in the catalog as Adventuring Gear, not a service.');
  await expect(page.locator('#stock-body tr', { hasText: 'Quiver' })).toHaveCount(0);
});

test('an item in a pack can’t become a service', async ({ page }) => {
  await signInAsDm(page);
  await page.goto('/dm/catalog');
  await categoryOf(page, 'Torch').selectOption('Service');
  await expect(toasts(page)).toContainText('Torch is in a pack or a party stash, so it can’t become a service.');

  // One nobody holds can.
  await categoryOf(page, 'Warhammer').selectOption('Service');
  await expect(toasts(page)).toContainText('Saved Warhammer.');
});
