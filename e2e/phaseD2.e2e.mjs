// Phase D2 browser E2E (fixture discovery/review data, test DB only; no real API call is made here).
// Proves the hiring/all tabs with discovery badges, the admin review queue (view + dismiss), and access control.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await login(page, 'e2e-candidate@example.test');

  await step('hiring tab is the default and hides discovered companies with no jobs', async () => {
    await page.goto(base + '/companies');
    await page.waitForSelector('[data-testid=company-list]');
    assert.ok(await page.locator('article:has-text("Gulf Fixture Tech")').count() > 0);
    assert.equal(await page.locator('text=Fixture Discovered Holding').count(), 0);
  });

  await step('All companies tab shows the discovered company with provenance and no-jobs badges', async () => {
    await page.click('[data-testid=tab-all]');
    await page.waitForSelector('article:has-text("Fixture Discovered Holding")');
    const row = page.locator('article:has-text("Fixture Discovered Holding")');
    assert.ok(await row.locator('text=not currently hiring').count() > 0, 'no-jobs badge');
    assert.ok(await row.locator('text=discovered via Wikidata').count() > 0, 'provenance badge');
    await page.screenshot({ path: shots + '/pD2-companies-all-tab.png', fullPage: true });
  });

  await step('candidates are refused from the admin review queue', async () => {
    const resp = await page.goto(base + '/admin/company-reviews');
    assert.equal(resp.status(), 403);
  });
  await page.context().clearCookies();

  await login(page, 'e2e-admin@example.test');
  await step('admin sees the pending review with both candidate entities', async () => {
    await page.goto(base + '/admin/company-reviews');
    await page.waitForSelector('[data-testid=review-list]');
    assert.ok(await page.locator('text=Nile Fixture').count() > 0);
    assert.ok(await page.locator('[data-testid=use-Q111]').count() === 1);
    assert.ok(await page.locator('[data-testid=use-Q222]').count() === 1);
    await page.screenshot({ path: shots + '/pD2-admin-review-queue.png', fullPage: true });
  });

  await step('dismissing a review resolves it and stores nothing', async () => {
    await page.click('[data-testid^=dismiss-]');
    await page.waitForSelector('[data-testid=no-reviews]');
    assert.ok(await page.locator('text=Recently resolved').count() > 0);
    await page.screenshot({ path: shots + '/pD2-admin-review-dismissed.png', fullPage: true });
  });

  await step('review queue is responsive on a phone viewport', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/admin/company-reviews');
    await page.waitForSelector('[data-testid=no-reviews]');
    await page.screenshot({ path: shots + '/pD2-admin-reviews-mobile.png', fullPage: true });
  });

  assert.deepEqual(errors, [], 'no JS errors: ' + errors.join(' | '));
  console.log(`OK phaseD2 (${n} steps)`);
} finally {
  await browser.close();
}
