// Phase BLK1 (test DB only): block from a thread, the composer disappears on both sides, unblock from settings.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });

async function login(page, email) {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
}

try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  page.on('dialog', d => d.accept());
  await login(page, 'e2e-candidate@example.test');
  await page.goto(base + '/messages');
  await page.getByTestId('msg-input').waitFor();

  await page.getByTestId('block-from-thread').click();
  await page.getByTestId('thread-blocked').waitFor();
  assert.equal(await page.getByTestId('msg-input').count(), 0, 'the composer is gone after blocking');
  assert.ok(await page.getByTestId('unblock-from-thread').isVisible(), 'the blocker can unblock from the thread');
  await page.screenshot({ path: shots + '/blk1-thread-blocked.png' });

  await page.goto(base + '/settings/blocked');
  const row = page.locator('[data-testid^="block-row-"]').first();
  await row.waitFor();
  await page.screenshot({ path: shots + '/blk1-blocked-settings.png' });
  const rowText = await row.innerText();

  const other = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await login(other, 'e2e-admin@example.test');
  await other.goto(base + '/messages');
  await other.getByTestId('thread-blocked').waitFor();
  assert.equal(await other.getByTestId('msg-input').count(), 0, 'the other side has no composer');
  assert.equal(await other.getByTestId('unblock-from-thread').count(), 0, 'the other side gets no unblock button');

  await page.getByRole('button', { name: 'Unblock' }).first().click();
  await page.getByTestId('blocked-empty').waitFor();
  await page.goto(base + '/messages');
  await page.getByTestId('msg-input').waitFor();

  console.log('PASS blocking works both ways; blocked row was:', rowText.replace(/\n/g, ' | '));
} finally { await browser.close(); }
