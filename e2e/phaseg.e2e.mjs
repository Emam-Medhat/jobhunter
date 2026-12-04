// Phase G browser E2E (fixture queue/scheduler/AI/source data, test DB only; no real external call is made here).
// Proves the admin intelligence pages render real values, access control, and mobile fit.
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
  await step('candidates are refused from every admin intelligence page', async () => {
    for (const p of ['/admin/health', '/admin/queue', '/admin/scheduler', '/admin/failed-jobs', '/admin/source-health', '/admin/usage']) {
      const resp = await page.goto(base + p);
      assert.equal(resp.status(), 403, p);
    }
  });
  await page.context().clearCookies();

  await login(page, 'e2e-admin@example.test');
  await step('system health shows real checks', async () => {
    await page.goto(base + '/admin/health');
    await page.waitForSelector('[data-testid=health-database]');
    assert.match(await page.getByTestId('health-database').innerText(), /OK/);
    assert.match(await page.getByTestId('health-queue').innerText(), /OK/);
    assert.match(await page.getByTestId('health-env').innerText(), /Queue connection/);
    await page.screenshot({ path: shots + '/pG-health.png', fullPage: true });
  });

  await step('queue monitor shows the fixture pending job', async () => {
    await page.goto(base + '/admin/queue');
    await page.waitForSelector('[data-testid=queue-summary]');
    assert.match(await page.getByTestId('queue-summary').innerText(), /3 pending/);
    assert.match(await page.getByTestId('queue-pending').innerText(), /FixtureQueuedJob/);
  });

  await step('scheduler monitor lists the registered schedule and recorded runs', async () => {
    await page.goto(base + '/admin/scheduler');
    await page.waitForSelector('[data-testid=scheduler-registered]');
    assert.match(await page.getByTestId('scheduler-registered').innerText(), /sources:dispatch/);
    assert.match(await page.getByTestId('scheduler-recent').innerText(), /jobs:expire/);
    assert.match(await page.getByTestId('scheduler-recent').innerText(), /finished/i);
    await page.screenshot({ path: shots + '/pG-scheduler.png', fullPage: true });
  });

  await step('failed jobs lists the fixture failure', async () => {
    await page.goto(base + '/admin/failed-jobs');
    await page.waitForSelector('[data-testid=failed-jobs-list]');
    assert.match(await page.getByTestId('failed-jobs-list').innerText(), /FixtureFailedJob/);
    assert.match(await page.getByTestId('failed-jobs-list').innerText(), /fixture failure for E2E/);
    await page.screenshot({ path: shots + '/pG-failed-jobs.png', fullPage: true });
  });

  await step('source health and usage render real aggregates', async () => {
    await page.goto(base + '/admin/source-health');
    await page.waitForSelector('[data-testid=source-health-table]');
    await page.goto(base + '/admin/usage');
    await page.waitForSelector('[data-testid=usage-totals]');
    assert.match(await page.getByTestId('usage-totals').innerText(), /AI calls \(30 days\)/);
    await page.screenshot({ path: shots + '/pG-usage.png', fullPage: true });
  });

  await step('AI usage page shows provider health from the last call', async () => {
    await page.goto(base + '/admin/ai-usage');
    await page.waitForSelector('[data-testid=ai-provider-health]');
    assert.match(await page.getByTestId('ai-provider-health').innerText(), /gemini/);
    assert.match(await page.getByTestId('ai-provider-health').innerText(), /rate limited/i);
  });

  await step('admin pages fit a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const p of ['/admin/health', '/admin/queue', '/admin/scheduler', '/admin/failed-jobs', '/admin/source-health', '/admin/usage']) {
      await page.goto(base + p);
      await page.waitForSelector('h1');
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 1, `${p} overflows by ${overflow}px`);
    }
    await page.screenshot({ path: shots + '/pG-health-mobile.png', fullPage: true });
  });

  assert.deepEqual(errors, [], 'no JS errors: ' + errors.join(' | '));
  console.log(`OK phaseg (${n} steps)`);
} finally {
  await browser.close();
}
