// Messages badge (test DB only): the nav shows the unread count, and it clears after the thread is opened.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
  await page.goto(base + '/dashboard');
  const badge = page.getByTestId('nav-messages-badge');
  assert.ok(await badge.isVisible(), 'the messages badge renders');
  const shown = (await badge.innerText()).trim();
  assert.match(shown, /^\d+$/, 'the badge shows a real count');
  console.log('badge shows', shown);
  await page.screenshot({ path: shots + '/ms1-nav-badge.png' });
  await page.goto(base + '/messages?c=' + (process.env.THREAD || ''));
  await page.waitForTimeout(400);
  await page.goto(base + '/dashboard');
  const after = page.getByTestId('nav-messages-badge');
  const afterCount = await after.count() === 0 ? 0 : Number((await after.innerText()).trim());
  assert.ok(afterCount < Number(shown), `the badge must drop after reading a thread (was ${shown}, now ${afterCount})`);
  console.log('PASS messages badge shows', shown, 'and drops to', afterCount, 'after opening a thread');
} finally { await browser.close(); }
