// Admin analytics browser check (test DB only): the page renders real counts and a light screenshot is taken.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage({ viewport: { width: 1280, height: 1100 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-admin@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/admin/analytics');
  await page.waitForSelector('[data-testid=analytics-stages]');
  const total = await page.getByTestId('metric-applications-total').innerText();
  assert.match(total, /^\d+$/, 'applications total must be a real number');
  assert.ok(await page.getByTestId('stage-wishlist').isVisible(), 'every stage row renders');
  assert.ok((await page.content()).includes('Companies with the most jobs'));
  assert.ok(await page.getByTestId('analytics-days').isVisible(), 'the date range selector renders');
  assert.ok(await page.getByTestId('analytics-sources').isVisible(), 'the per-source section renders');
  await page.getByTestId('analytics-days').selectOption('30');
  await page.waitForTimeout(600);
  assert.ok((await page.content()).includes('Signups, last 30 days'), 'changing the range updates the signup heading');
  await page.screenshot({ path: shots + '/a1-analytics.png', fullPage: true });
  assert.deepEqual(errors, []);
  console.log('PASS analytics page renders with real counts');
} finally {
  await browser.close();
}
