// Phase EV1 (test DB only): employer asks, admin approves, the badge appears - and nothing verifies before that.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-admin@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/employer/company');
  await page.getByTestId('employer-verification').waitFor();
  assert.equal(await page.getByTestId('verification-verified').count(), 0, 'not verified before a request');
  await page.getByTestId('verification-message').fill('We own this domain and can confirm it from the company mailbox.');
  await page.getByTestId('request-verification').click();
  await page.getByTestId('verification-pending').waitFor();
  await page.getByTestId('employer-verification').scrollIntoViewIfNeeded();
  await page.screenshot({ path: shots + '/ev1-employer-request.png' });

  await page.goto(base + '/admin/verifications');
  const row = page.locator('[data-testid^="verification-row-"]').first();
  await row.waitFor();
  const navLink = page.locator('.sidebar a[href$="/admin/verifications"]');
  assert.equal(await navLink.count(), 1, 'the queue is reachable from the staff navigation');
  await navLink.scrollIntoViewIfNeeded();
  assert.equal(await navLink.evaluate(el => el.classList.contains('active')), true, 'the queue item is the active nav entry');
  await page.screenshot({ path: shots + '/ev2-admin-queue.png' });
  await page.getByTestId('verification-admin-note').fill('Domain and mailbox checked.');
  await row.locator('[data-testid^="approve-"]').click();
  await page.getByTestId('verification-admin-message').waitFor();
  await page.screenshot({ path: shots + '/ev3-admin-approved.png' });

  await page.goto(base + '/employer/company');
  await page.getByTestId('verification-verified').waitFor();
  await page.getByTestId('employer-verification').scrollIntoViewIfNeeded();
  await page.screenshot({ path: shots + '/ev4-employer-verified.png' });

  console.log('PASS employer verification: request, admin approval, badge');
} finally { await browser.close(); }
