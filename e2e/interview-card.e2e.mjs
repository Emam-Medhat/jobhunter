// Dashboard interview card (test DB only): logs in as the seeded candidate and checks the upcoming interview shows.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/dashboard');
  const card = page.getByTestId('dash-interviews');
  assert.ok(await card.isVisible(), 'the upcoming interviews card renders');
  const text = await card.innerText();
  assert.match(text, /Senior Laravel Engineer/);
  assert.match(text, /Nile Tech/);
  await page.screenshot({ path: shots + '/p1b-interview-card.png' });
  assert.deepEqual(errors, []);
  console.log('PASS dashboard shows the upcoming interview');
} finally {
  await browser.close();
}
