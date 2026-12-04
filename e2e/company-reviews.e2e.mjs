// Phase REV1 (test DB only): the company reviews tab shows a real review and the form for an eligible viewer.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/companies');
  await page.getByRole('link', { name: 'Gulf Fixture Tech' }).first().click();
  await page.getByTestId('tab-reviews').click();
  await page.getByTestId('review-summary').waitFor();
  assert.ok(await page.getByText('Clear process, real engineering').isVisible(), 'the real review renders');
  assert.ok(await page.getByTestId('review-form').isVisible(), 'an eligible viewer gets the form');
  await page.screenshot({ path: shots + '/rev1-company-reviews.png', fullPage: true });
  console.log('PASS company reviews');
} finally { await browser.close(); }
