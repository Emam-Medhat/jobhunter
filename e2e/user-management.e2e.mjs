// Phase UM1 (test DB only): search, suspend with a reason, open the detail page, reinstate.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-admin@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/admin/users');
  await page.getByTestId('users-table').waitFor();
  const total = (await page.getByTestId('count-total').innerText()).trim();
  assert.ok(Number(total.replace(/,/g, '')) > 0, 'the total is a real count');
  await page.screenshot({ path: shots + '/um1-users.png' });

  await page.getByTestId('users-search').fill('e2e-second@example.test');
  const row = page.locator('[data-testid^="user-row-"]').first();
  await row.waitFor();
  await row.locator('[data-testid^="suspend-"]').click();
  await page.getByTestId('suspend-reason').fill('Repeated spam applications against the same employer.');
  await page.getByTestId('suspend-confirm').click();
  await page.locator('[data-testid^="status-suspended-"]').first().waitFor();
  await page.screenshot({ path: shots + '/um2-suspended.png' });

  await page.locator('[data-testid^="user-link-"]').first().click();
  await page.getByTestId('admin-user-detail').waitFor();
  await page.getByTestId('suspension-reason').waitFor();
  await page.screenshot({ path: shots + '/um3-detail-suspended.png' });

  await page.getByTestId('reinstate-user').click();
  await page.getByTestId('user-status-active').waitFor();
  await page.screenshot({ path: shots + '/um4-detail-active.png' });

  console.log('PASS user management: counts, search, suspend with reason, detail, reinstate');
} finally { await browser.close(); }
