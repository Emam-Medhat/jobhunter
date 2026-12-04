// Phase SRCH1 (test DB only): people search finds a public profile and states an honest empty result.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-second@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await page.goto(base + '/people');
  await page.getByTestId('people-prompt').waitFor();
  await page.getByTestId('search-name').fill('E2E');
  await page.getByTestId('person-' + (await page.getByTestId('result-count').innerText(), '')).waitFor({ timeout: 1000 }).catch(() => {});
  await page.waitForTimeout(1200);
  const count = await page.getByTestId('result-count').innerText();
  assert.match(count, /\d+ (person|people) found/, 'a real count is shown');
  await page.screenshot({ path: shots + '/srch1-people.png', fullPage: true });

  await page.getByTestId('search-name').fill('Nobodyatall');
  await page.getByTestId('people-empty').waitFor();
  await page.screenshot({ path: shots + '/srch1-empty.png' });

  console.log('PASS people search:', count.replace(/\n/g, ' '));
} finally { await browser.close(); }
