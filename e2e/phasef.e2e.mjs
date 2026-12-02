// Phase F browser E2E (fixture jobs, test DB only). Market intelligence is computed from our own jobs table; no external calls.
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
  await step('market page shows the fixture snapshot: overview, skills, salary note', async () => {
    await page.goto(base + '/market');
    await page.waitForSelector('[data-testid=snapshot-meta]');
    assert.match(await page.getByTestId('snapshot-meta').innerText(), /active jobs/);
    assert.match(await page.getByTestId('market-overview').innerText(), /Jobs by country/);
    assert.match(await page.getByTestId('market-overview').innerText(), /Egypt|UAE/);
    assert.match(await page.getByTestId('market-overview').innerText(), /New jobs per week/);
    assert.match(await page.getByTestId('market-skills').innerText(), /Skills in demand/);
    assert.match(await page.getByTestId('market-salaries').innerText(), /Not enough salary data yet|Title/);
    assert.equal(await page.getByTestId('compute-snapshot').count(), 0);
    await page.screenshot({ path: shots + '/pF-market.png', fullPage: true });
  });
  await step('market page fits a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/market'); await page.waitForSelector('[data-testid=snapshot-meta]');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, `mobile overflow ${overflow}px`);
    await page.screenshot({ path: shots + '/pF-market-mobile.png', fullPage: true });
  });
  await page.context().clearCookies();
  await login(page, 'e2e-admin@example.test');
  await step('admin sees and uses the compute button', async () => {
    await page.setViewportSize({ width: 1280, height: 1000 });
    await page.goto(base + '/market');
    await page.waitForSelector('[data-testid=compute-snapshot]');
    await page.click('[data-testid=compute-snapshot]');
    await page.waitForSelector('[data-testid=market-message]');
    assert.match(await page.getByTestId('market-message').innerText(), /computed from \d+ active jobs/);
  });
  await step('a guest is sent to login', async () => {
    await page.context().clearCookies();
    await page.goto(base + '/market');
    await page.waitForURL(/\/login/);
  });
  assert.deepEqual(errors, []);
  console.log(`phasef E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/pF-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
