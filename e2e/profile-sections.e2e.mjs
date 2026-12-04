// Phase PF1/PF2 (test DB only): the new profile sections, endorsements and the recommendation flow.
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
  const viewer = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await login(viewer, 'e2e-second@example.test');

  await viewer.goto(base + '/p/e2e-candidate');
  for (const t of ['Publications', 'Awards', 'Volunteer experience', 'Recommendations']) {
    assert.ok(await viewer.getByRole('heading', { name: t }).first().isVisible(), `${t} section renders`);
  }
  await viewer.getByText('Indexing strategies for MySQL').first().waitFor();
  await viewer.getByText('Omar took over the billing rewrite').first().waitFor();
  assert.ok(await viewer.getByText('Resala').first().isVisible(), 'volunteer organisation renders');

  // PHP and Laravel are endorsed by this viewer (1 each), MySQL by nobody yet.
  const mysqlRow = viewer.locator('li', { has: viewer.locator('.chip', { hasText: 'MySQL' }) }).first();
  assert.match((await mysqlRow.innerText()), /0 endorsements/, 'MySQL shows a real zero');
  const phpRow = viewer.locator('li', { has: viewer.locator('.chip', { hasText: 'PHP' }) }).first();
  assert.match((await phpRow.innerText()), /1 endorsement/, 'PHP shows one real endorsement');
  await viewer.screenshot({ path: shots + '/pf1-public-profile.png', fullPage: true });

  await mysqlRow.getByRole('button', { name: 'Endorse' }).click();
  await viewer.waitForLoadState('load');
  const mysqlAfter = viewer.locator('li', { has: viewer.locator('.chip', { hasText: 'MySQL' }) }).first();
  assert.match((await mysqlAfter.innerText()), /1 endorsement/, 'the endorsement lands and the count goes up');
  await viewer.screenshot({ path: shots + '/pf2-endorsed.png', fullPage: true });

  const priv = await viewer.goto(base + '/p/e2e-private');
  assert.equal(priv.status(), 404, 'a private profile stays 404');

  const owner = await browser.newPage({ viewport: { width: 1280, height: 900 } });
  await login(owner, 'e2e-candidate@example.test');
  await owner.goto(base + '/profile');
  const recRow = owner.locator('[data-testid^="recommendation-row-"]').first();
  await recRow.waitFor();
  assert.match(await recRow.innerText(), /Shown on your public profile/, 'accepted recommendation is listed for the owner');
  assert.match(await owner.getByTestId('endorsement-counts').innerText(), /MySQL - 1/, 'owner sees the endorsement count');
  await recRow.scrollIntoViewIfNeeded();
  await owner.screenshot({ path: shots + '/pf1-owner-recommendations.png' });
  const vol = owner.locator('fieldset', { hasText: 'Volunteer experience' }).first();
  await vol.scrollIntoViewIfNeeded();
  await owner.screenshot({ path: shots + '/pf1-owner-sections.png' });

  console.log('PASS profile sections, endorsements and recommendations');
} finally { await browser.close(); }
