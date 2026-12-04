// Phase D browser E2E (fixture enrichment data, test DB only; no real API call is made here).
// Proves the companies directory, the detail page with source attribution, access control, and mobile layout.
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
  await step('directory lists companies with job counts, country and enrichment badges', async () => {
    await page.goto(base + '/companies');
    await page.waitForSelector('[data-testid=company-list]');
    const row = page.locator('article:has-text("Marsa Payments")');
    await row.waitFor();
    assert.match(await row.innerText(), /United Arab Emirates/);
    assert.match(await row.innerText(), /Wikidata/);
    assert.match(await row.innerText(), /GLEIF/);
    assert.match(await row.innerText(), /\d+ jobs?/);
  });
  await step('search filters the directory', async () => {
    await page.fill('input[aria-label="Search companies"]', 'nothing-matches');
    await page.waitForSelector('text=No companies found');
    await page.fill('input[aria-label="Search companies"]', 'Marsa');
    await page.waitForSelector('article:has-text("Marsa Payments")');
  });
  await step('detail page shows the profile with source attribution and open jobs; no admin buttons for a candidate', async () => {
    await page.locator('article:has-text("Marsa Payments") h3 a').click();
    await page.waitForSelector('[data-testid=company-page]');
    await page.click('[data-testid=tab-about]');
    await page.waitForSelector('[data-testid=panel-about]');
    assert.match(await page.getByTestId('panel-about').innerText(), /Dubai/);
    assert.match(await page.getByTestId('panel-about').innerText(), /Marsa Payments LLC/);
    assert.ok(await page.locator('a[href="https://www.wikidata.org/wiki/Q100"]').count());
    assert.ok(await page.locator('a[href^="https://search.gleif.org/"]').count());
    await page.click('[data-testid=tab-jobs]');
    await page.waitForSelector('[data-testid=panel-jobs]');
    assert.match(await page.getByTestId('panel-jobs').innerText(), /Senior Laravel Engineer/);
    assert.equal(await page.getByTestId('admin-lookup').count(), 0);
    await page.screenshot({ path: shots + '/pD-company.png', fullPage: true });
  });
  await page.context().clearCookies();
  await login(page, 'e2e-admin@example.test');
  await step('admin sees the lookup buttons on the detail page', async () => {
    await page.goto(base + '/companies');
    await page.waitForSelector('article:has-text("Marsa Payments")');
    await page.locator('article:has-text("Marsa Payments") h3 a').click();
    await page.click('[data-testid=tab-about]');   // the lookup buttons live on the About tab
    await page.waitForSelector('[data-testid=admin-lookup]');
  });
  await step('directory fits a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/companies'); await page.waitForSelector('[data-testid=company-list]');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, `mobile overflow ${overflow}px`);
    await page.screenshot({ path: shots + '/pD-companies-mobile.png', fullPage: true });
  });
  await step('a guest is sent to login', async () => {
    await page.context().clearCookies();
    await page.goto(base + '/companies');
    await page.waitForURL(/\/login/);
  });
  assert.deepEqual(errors, []);
  console.log(`phased E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/pD-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
