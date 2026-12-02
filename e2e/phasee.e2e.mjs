// Phase E browser E2E (test DB only; mail uses the log mailer, nothing is delivered anywhere).
// Proves notification settings, the notifications list, mark-all-read, and access control.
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
  await step('settings page shows the digest choices, channels and the email test-mode note', async () => {
    await page.goto(base + '/settings/notifications');
    await page.waitForSelector('[data-testid=notif-settings]');
    assert.ok(await page.getByTestId('mail-log-note').isVisible());
    assert.equal(await page.locator('select[aria-label="Recommended jobs digest"]').inputValue(), 'daily');
  });
  await step('saving preferences persists them', async () => {
    await page.selectOption('select[aria-label="Recommended jobs digest"]', 'weekly');
    await page.uncheck('input[aria-label="Email"]');
    await page.click('[data-testid=save-notifications]');
    await page.waitForSelector('[data-testid=notif-message]');
    await page.reload(); await page.waitForSelector('[data-testid=notif-settings]');
    assert.equal(await page.locator('select[aria-label="Recommended jobs digest"]').inputValue(), 'weekly');
    assert.ok(!(await page.locator('input[aria-label="Email"]').isChecked()));
    await page.screenshot({ path: shots + '/pE-notif-settings.png', fullPage: true });
  });
  await step('notifications list shows the seeded follow-up and mark-all-read works', async () => {
    await page.goto(base + '/notifications');
    await page.waitForSelector('[data-testid=notification-list]');
    assert.match(await page.getByTestId('notification-list').innerText(), /Gulf Fixture Tech/);
    assert.match(await page.getByTestId('notification-list').innerText(), /unread/);
    await page.click('[data-testid=mark-all-read]');
    await page.waitForSelector('text=· read');
    await page.screenshot({ path: shots + '/pE-notifications.png', fullPage: true });
  });
  await step('notifications pages fit a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const p of ['/notifications', '/settings/notifications']) {
      await page.goto(base + p); await page.waitForLoadState('networkidle').catch(() => {});
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 1, `mobile overflow ${overflow}px on ${p}`);
    }
  });
  await step('a guest is sent to login', async () => {
    await page.context().clearCookies();
    await page.goto(base + '/notifications');
    await page.waitForURL(/\/login/);
  });
  assert.deepEqual(errors, []);
  console.log(`phasee E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/pE-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
