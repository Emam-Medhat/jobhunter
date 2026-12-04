// Phase N browser E2E: company watchlists + alerts (test DB only).
import { chromium } from 'playwright-core';
import { execSync } from 'node:child_process';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const artisan = (cmd) => execSync('php artisan ' + cmd, { cwd: process.cwd() + '/..', env: process.env, stdio: 'pipe' }).toString();
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await step('watch a company from its page', async () => {
    await page.goto(base + '/companies?view=all');
    await page.waitForSelector('article:has-text("Delta Maritime") a');
    await page.click('article:has-text("Delta Maritime") h3 a');
    await page.waitForSelector('[data-testid="follow-toggle"]');
    await page.click('[data-testid="follow-toggle"]');
    await page.waitForFunction(() => document.querySelector('[data-testid="follow-toggle"]').getAttribute('aria-pressed') === 'true');
    await page.screenshot({ path: shots + '/pN-watch.png' });
  });

  await step('the Watching tab lists it', async () => {
    await page.goto(base + '/companies');
    await page.click('[data-testid="tab-watching"]');
    await page.waitForSelector('article:has-text("Delta Maritime")');
    const list = await page.textContent('[data-testid="company-tabs"] + * , main');
    assert.ok(list.includes('Delta Maritime'));
  });

  await step('a new job at the watched company triggers one alert, rendered on the notifications page', async () => {
    await page.waitForTimeout(1500);   // second-precision timestamps: the job must be strictly newer than the watch
    artisan('e2e:new-job "Fresh Watch Fixture" "Cairo, Egypt" "Delta Maritime"');
    const out = artisan('notifications:send --kind=watch-alerts');
    assert.ok(out.includes('1 users alerted'), 'watch alert reported 1: ' + out);
    let list = '';
    for (let i = 0; i < 15; i++) {
      await page.goto(base + '/notifications');
      await page.waitForSelector('[data-testid="notification-list"]');
      list = await page.textContent('[data-testid="notification-list"]');
      if (list.includes('Fresh Watch Fixture')) break;
      await page.waitForTimeout(1200);
    }
    assert.ok(list.includes('companies you watch'), 'watch alert heading shown');
    assert.ok(list.includes('Fresh Watch Fixture'), 'alert lists the new job');
    await page.screenshot({ path: shots + '/pN-alert.png' });
  });

  await step('no second alert without a new job; unwatch works', async () => {
    const out = artisan('notifications:send --kind=watch-alerts');
    assert.ok(out.includes('0 users alerted'), 'watermark prevents re-send: ' + out);
    await page.goto(base + '/companies?view=all');
    await page.waitForSelector('article:has-text("Delta Maritime") a');
    await page.click('article:has-text("Delta Maritime") h3 a');
    await page.waitForSelector('[data-testid="follow-toggle"]');
    await page.click('[data-testid="follow-toggle"]');
    await page.waitForFunction(() => document.querySelector('[data-testid="follow-toggle"]').getAttribute('aria-pressed') === 'false');
  });

  assert.deepEqual(errors, []);
  console.log('phasen: company watchlists e2e done (' + n + ' steps)');
} finally {
  await browser.close();
}
