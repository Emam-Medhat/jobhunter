// Phase J browser E2E: Global Companies Directory (fixture registry import, test DB only; no live HTTP).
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

  await step('directory shows the not-complete note, real source counts and the hiring/all tabs', async () => {
    await page.goto(base + '/companies');
    await page.waitForSelector('[data-testid=coverage-note]');
    assert.match(await page.getByTestId('coverage-note').innerText(), /not complete/);
    assert.match(await page.getByTestId('coverage-counts').innerText(), /1 via SEC EDGAR/);
    await page.getByTestId('tab-all').click();
    await page.waitForSelector('text=Capitol Data Corp');
  });

  await step('the registry company is listed in all with its source badge and not-hiring marker, hidden from hiring', async () => {
    const list = await page.getByTestId('company-list').innerText();
    assert.match(list, /Capitol Data Corp/);
    assert.match(list, /SEC EDGAR/);
    assert.match(list, /not currently hiring/);
    await page.getByTestId('tab-hiring').click();
    await page.waitForFunction(() => !/Capitol Data Corp/.test(document.querySelector('[data-testid=company-list]')?.innerText || ''));
  });

  await step('name and country filters narrow the directory', async () => {
    await page.goto(base + '/companies?view=all&q=Capitol');
    await page.waitForSelector('article');
    const list = await page.getByTestId('company-list').innerText();
    assert.match(list, /Capitol Data Corp/);
    assert.doesNotMatch(list, /Delta Maritime/);
    await page.goto(base + '/companies?view=all&country=United+States');
    await page.waitForSelector('article');
    assert.match(await page.getByTestId('company-list').innerText(), /Capitol Data Corp/);
  });

  await step('company page shows the registry link, last-verified and the honesty line', async () => {
    await page.goto(base + '/companies?view=all&q=Capitol');
    await page.waitForSelector('article');
    await page.getByRole('link', { name: 'Capitol Data Corp' }).click();
    await page.waitForSelector('[data-testid=company-page]');
    await page.click('[data-testid=tab-about]');
    await page.waitForSelector('[data-testid=panel-about]');
    assert.match(await page.getByTestId('company-page').innerText(), /SEC EDGAR CIK 7777777/);   // the registry id sits in the page footer, not the About panel
    assert.match(await page.getByTestId('company-page').innerText(), /Last verified/);
    assert.match(await page.getByTestId('company-honesty').innerText(), /not guaranteed complete or current/);
    await page.screenshot({ path: shots + '/pJ-company.png', fullPage: true });
  });

  console.log('OK phasej (' + n + ' steps)');
} finally {
  await browser.close();
}
if (errors.length) { console.error(errors); process.exit(1); }
