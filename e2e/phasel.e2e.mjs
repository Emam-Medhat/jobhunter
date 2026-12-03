// Phase L browser E2E: saved searches + job alerts (test DB only; commands run against jobhunter_test).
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

  await step('save the current search from the Jobs page', async () => {
    await page.goto(base + '/jobs');
    await page.waitForSelector('[data-testid="save-search-form"]');
    await page.selectOption('select[aria-label="Country"]', 'Egypt');
    await page.waitForTimeout(700);   // live filter round-trip
    await page.fill('[data-testid="save-search-name"]', 'Egypt daily');
    await page.selectOption('[data-testid="save-search-frequency"]', 'daily');
    await page.click('[data-testid="save-search-submit"]');
    await page.waitForSelector('[data-testid="save-search-message"]');
  });

  await step('saved search appears on its management page with summary and working filters link', async () => {
    await page.goto(base + '/saved-searches');
    await page.waitForSelector('[data-testid="saved-search-list"] article');
    const card = await page.textContent('[data-testid="saved-search-list"]');
    assert.ok(card.includes('Egypt daily'), 'name listed');
    assert.ok(card.includes('Egypt'), 'summary carries the country filter');
    const href = await page.getAttribute('[data-testid="saved-search-list"] a', 'href');
    assert.ok(href.includes('country=Egypt'), 'view link carries filters: ' + href);
    await page.screenshot({ path: shots + '/pL-saved-searches.png' });
  });

  await step('a new matching job triggers an alert; the notifications page renders it', async () => {
    await page.waitForTimeout(1500);   // MySQL timestamps are second-precision: the job must be strictly newer than the search
    artisan('e2e:new-job');
    const out = artisan('notifications:send --kind=alerts-daily');
    assert.ok(out.includes('1 searches alerted'), 'alert send reported 1: ' + out);
    let list = '';
    for (let i = 0; i < 15; i++) {   // the alert is queued (ShouldQueue); the e2e queue worker processes it asynchronously
      await page.goto(base + '/notifications');
      await page.waitForSelector('[data-testid="notification-list"]');
      list = await page.textContent('[data-testid="notification-list"]');
      if (list.includes('Egypt daily')) break;
      await page.waitForTimeout(1200);
    }
    assert.ok(list.includes('Egypt daily'), 'alert names the search');
    assert.ok(list.includes('Fresh Alert Fixture Engineer'), 'alert lists the new job');
    await page.screenshot({ path: shots + '/pL-alert.png' });
  });

  await step('no second alert when nothing new arrived', async () => {
    const out = artisan('notifications:send --kind=alerts-daily');
    assert.ok(out.includes('0 searches alerted'), 'watermark prevents re-send: ' + out);
  });

  await step('frequency change and delete work from the management page', async () => {
    await page.goto(base + '/saved-searches');
    await page.waitForSelector('[data-testid="saved-search-list"] article');
    await page.click('article button:has-text("Weekly")');
    await page.waitForSelector('[data-testid="saved-searches-message"]');
    const pressed = await page.getAttribute('article button:has-text("Weekly")', 'aria-pressed');
    assert.equal(pressed, 'true');
    await page.click('article button:has-text("Delete")');
    await page.waitForSelector('[data-testid="no-saved-searches"]');
  });

  assert.deepEqual(errors, []);
  console.log('phasel: saved-search alerts e2e done (' + n + ' steps)');
} finally {
  await browser.close();
}
