// Arabic screenshots at 1213x900 (test DB only): the dashboard and the company Reviews tab.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  const page = await browser.newPage({ viewport: { width: 1213, height: 900 } });
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await Promise.all([page.waitForLoadState('networkidle'), page.click('[data-testid=lang-ar]')]);
  await page.goto(base + '/dashboard');
  await page.waitForLoadState('networkidle');
  assert.equal(await page.getAttribute('html', 'dir'), 'rtl', 'the document is RTL');
  assert.match(await page.locator('.sidebar nav').innerText(), /لوحة التحكم/);
  await page.screenshot({ path: shots + '/ar-dashboard-1213.png' });

  await page.goto(base + '/companies');
  await page.getByRole('link', { name: 'Gulf Fixture Tech' }).first().click();
  await page.getByTestId('tab-reviews').click();
  await page.getByTestId('review-summary').waitFor();
  await page.waitForTimeout(500);
  assert.equal(await page.getAttribute('html', 'dir'), 'rtl', 'the company page is RTL');
  await page.screenshot({ path: shots + '/ar-company-reviews-1213.png' });
  console.log('PASS arabic screenshots at 1213x900');
} finally { await browser.close(); }
