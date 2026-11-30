import { test, expect, Page } from '@playwright/test';

// AC-1.4: retail purchase end to end with the P1 payment method (card to card).
// AC-1.11: the same purchase with every external domain blocked.
// Needs a published, in-stock product (PRODUCT_ID, default 138) and the
// card-to-card gateway configured (local test values only).
const PRODUCT_ID = process.env.PRODUCT_ID ?? '138';

async function blockExternal(page: Page, baseURL: string) {
	const own = new URL(baseURL).hostname;
	const local = new Set([own, '127.0.0.1', 'localhost']);
	await page.route('**/*', (route) => {
		const host = new URL(route.request().url()).hostname;
		return local.has(host) ? route.continue() : route.abort();
	});
}

async function buy(page: Page) {
	await page.goto(`/?add-to-cart=${PRODUCT_ID}`);
	await page.goto('/checkout/');

	await page.fill('#billing_first_name', 'مریم');
	await page.fill('#billing_last_name', 'تستی');
	// Persian digits and spaces: stored as 09121234567 (FR-1.7).
	await page.fill('#billing_phone', '۰۹۱۲ ۱۲۳ ۴۵۶۷');
	await page.fill('#billing_address_1', 'خیابان تست، پلاک ۱');
	await page.evaluate(() => {
		const $ = (window as any).jQuery;
		$('#billing_state').val('THR').trigger('change');
	});
	await expect(page.locator('#billing_city option')).not.toHaveCount(1, { timeout: 15_000 });
	await page.evaluate(() => {
		const $ = (window as any).jQuery;
		$('#billing_city').val('تهران').trigger('change');
	});
	await page.fill('#billing_postcode', '۱۲۳۴۵-۶۷۸۹۰');

	await page.locator('.blockUI').first().waitFor({ state: 'detached', timeout: 15_000 }).catch(() => {});
	await page.check('#payment_method_ws_card_transfer');
	await page.click('#place_order');

	await expect(page).toHaveURL(/order-received\/\d+/, { timeout: 30_000 });
	await expect(page.locator('.ws-card-transfer')).toContainText('کارت به کارت');
}

test('retail checkout with card transfer (AC-1.4)', async ({ page }) => {
	await buy(page);
});

test('checkout works with external domains blocked (AC-1.11)', async ({ page, baseURL }) => {
	await blockExternal(page, baseURL!);
	await buy(page);
});

test('invalid mobile is rejected (FR-1.7)', async ({ page }) => {
	await page.goto(`/?add-to-cart=${PRODUCT_ID}`);
	await page.goto('/checkout/');
	await page.fill('#billing_first_name', 'تست');
	await page.fill('#billing_last_name', 'تست');
	await page.fill('#billing_phone', '02112345678');
	await page.check('#payment_method_ws_card_transfer');
	await page.click('#place_order');
	await expect(page.locator('.woocommerce-NoticeGroup-checkout')).toContainText('شماره موبایل درست نیست', { timeout: 20_000 });
});
