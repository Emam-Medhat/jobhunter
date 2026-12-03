// Browser E2E for the admin source and merge pages. Same setup as jobs-page.e2e.mjs (scripts/e2e.sh).
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage();
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const row = k => page.locator(`tr[data-source="${k}"]`);

try {
  await step('admin signs in', async () => {
    await page.goto(base + '/login');
    await page.fill('input[type=email]', 'e2e-admin@example.test');
    await page.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
  });
  await step('sources page lists all eight sources, all disabled', async () => {
    await page.goto(base + '/admin/sources');
    await page.waitForSelector('tr[data-source]');
    assert.equal(await page.locator('tr[data-source]').count(), 8);
    for (const k of ['remotive', 'remoteok', 'greenhouse', 'lever', 'usajobs', 'jooble', 'adzuna', 'eures'])
      assert.equal((await page.getByTestId('enabled-' + k).innerText()).trim(), 'disabled');
  });
  await step('credentials status and limit basis are shown', async () => {
    assert.match(await row('usajobs').innerText(), /missing/);
    assert.match(await row('remotive').innerText(), /\(provider\)/);
    assert.match(await row('remoteok').innerText(), /\(ours\)/);
    assert.match(await row('remotive').innerText(), /Last success|\d{4}-\d{2}-\d{2}/);
  });
  await step('enabling an approval-required source is refused with a reason', async () => {
    await row('adzuna').getByRole('button', { name: 'Enable' }).click();
    await page.waitForSelector('[data-testid=source-message]');
    assert.match(await page.getByTestId('source-message').innerText(), /cannot be enabled: Needs written approval/);
    assert.equal((await page.getByTestId('enabled-adzuna').innerText()).trim(), 'disabled');
  });
  await step('enabling USAJOBS is refused while credentials are missing', async () => {
    await row('usajobs').getByRole('button', { name: 'Enable' }).click();
    await page.waitForFunction(() => /Credentials are missing/.test(document.querySelector('[data-testid=source-message]')?.innerText || ''));
  });
  await step('enabling Greenhouse is refused without an approved board', async () => {
    await row('greenhouse').getByRole('button', { name: 'Enable' }).click();
    await page.waitForFunction(() => /No verified real fetch|approved company/.test(document.querySelector('[data-testid=source-message]')?.innerText || ''));
  });
  await step('a verified source can be enabled and shows a next run, then disabled again', async () => {
    await row('remotive').getByRole('button', { name: 'Enable' }).click();
    await page.waitForFunction(() => document.querySelector('[data-testid=enabled-remotive]')?.innerText.trim() === 'enabled');
    assert.doesNotMatch(await row('remotive').innerText(), /not scheduled/);
    await row('remotive').getByRole('button', { name: 'Disable' }).click();
    await page.waitForFunction(() => document.querySelector('[data-testid=enabled-remotive]')?.innerText.trim() === 'disabled');
    assert.match(await row('remotive').innerText(), /not scheduled/);
  });
  await step('merged jobs page separates a record and keeps both jobs', async () => {
    await page.goto(base + '/admin/merges');
    await page.waitForSelector('.card');
    assert.match(await page.locator('.card').first().innerText(), /Fixture PHP Developer/);
    await page.locator('.card').first().getByRole('button', { name: 'Separate' }).last().click();
    await page.waitForFunction(() => /Record separated/.test(document.body.innerText));
    // Time-independent: search for the pair instead of assuming page-1 placement (filler fixtures drift newer as real time passes).
    await page.goto(base + '/jobs?q=Fixture+PHP+Developer');
    await page.waitForSelector('article');
    assert.equal(await page.locator('article', { hasText: 'Fixture PHP Developer' }).count(), 2);
  });
  await page.goto(base + '/admin/sources');
  await page.screenshot({ path: process.env.SHOT2 || '/tmp/admin-e2e.png', fullPage: true });
} finally {
  await browser.close();
}
console.log(`${n} admin E2E steps passed`);
