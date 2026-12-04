// Phase 3 browser E2E: search, filters, sorting, pagination, detail page, saved/favorite/applied, provider key page.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};
const count = async page => (await page.getByTestId('result-count').innerText()).trim();
const waitCount = (page, text) => page.waitForFunction(t => document.querySelector('[data-testid=result-count]')?.innerText.trim().startsWith(t), text);
const card = (page, title) => page.locator('article', { hasText: title });

const page = await browser.newPage({ viewport: { width: 1280, height: 900 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await login(page, 'e2e-candidate@example.test');
  await page.goto(base + '/jobs');
  await page.waitForSelector('article');

  await step('lists 30 jobs, 20 on the first page, and paginates to page 2', async () => {
    assert.match(await count(page), /^30 jobs/);
    assert.equal(await page.locator('article').count(), 20);
    await page.locator('button[wire\\:click^="nextPage"]:visible').first().click();
    await page.waitForFunction(() => document.querySelectorAll('article').length === 10);
  });
  await step('country filter', async () => {
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    await page.selectOption('select[aria-label=Country]', 'Egypt');
    await waitCount(page, '25 jobs');
    await page.selectOption('select[aria-label=Country]', 'United Arab Emirates');
    await waitCount(page, '1 job');
    assert.ok(await card(page, 'Fixture Senior Laravel Engineer').isVisible());
  });
  await step('city filter narrows within the country', async () => {
    await page.selectOption('select[aria-label=Country]', '');
    await page.selectOption('select[aria-label=City]', 'Dubai');
    await waitCount(page, '1 job');
    await page.selectOption('select[aria-label=City]', 'Cairo');
    await waitCount(page, '25 jobs');
    await page.selectOption('select[aria-label=City]', '');
  });
  await step('remote, job type, experience level and salary filters', async () => {
    await page.check('input[aria-label="Remote only"]');
    await waitCount(page, '4 jobs'); // Remotive + Remote OK merged job, Designer, Senior Laravel
    await page.selectOption('select[aria-label="Job type"]', 'contract');
    await waitCount(page, '1 job');
    await page.selectOption('select[aria-label="Job type"]', '');
    await page.selectOption('select[aria-label="Experience level"]', 'senior');
    await waitCount(page, '1 job');
    await page.selectOption('select[aria-label="Experience level"]', '');
    await page.uncheck('input[aria-label="Remote only"]');
    await page.fill('input[aria-label="Minimum salary"]', '5000');
    await waitCount(page, '1 job');
    await page.fill('input[aria-label="Minimum salary"]', '50000');
    await waitCount(page, '0 jobs');
    await page.fill('input[aria-label="Minimum salary"]', '');
    await waitCount(page, '30 jobs');
  });
  await step('company and source filters', async () => {
    await page.fill('input[aria-label=Company]', 'Delta');
    await waitCount(page, '1 job');
    await page.fill('input[aria-label=Company]', '');
    await waitCount(page, '30 jobs');
    await page.selectOption('select[aria-label=Source]', { label: 'Remote OK' });
    await waitCount(page, '1 job');
    assert.ok(await card(page, 'Fixture PHP Developer').isVisible());
    await page.selectOption('select[aria-label=Source]', '');
    await waitCount(page, '30 jobs');
  });
  await step('Gulf & Egypt Only: default is All Jobs, filter keeps unknown-location jobs out only in that mode', async () => {
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    assert.equal(await page.getByTestId('gulf-only').isChecked(), false);
    await waitCount(page, '30 jobs');
    await page.getByTestId('gulf-only').check();
    await waitCount(page, '27 jobs'); // 25 Egypt + 1 UAE + 1 remote Saudi
    assert.match(page.url(), /gulf_only=true/);
    await page.screenshot({ path: shots + '/p3-gulf-only.png', fullPage: true });
    await page.fill('input[type=search]', 'Remote Saudi');
    await waitCount(page, '1 job');
    assert.ok(await card(page, 'Fixture Remote Saudi Analyst').isVisible());
    await page.fill('input[type=search]', 'Unknown Location');
    await waitCount(page, '0 jobs');
    await page.fill('input[type=search]', 'PHP Developer');
    await waitCount(page, '0 jobs'); // Remote "Worldwide" is not treated as Gulf-eligible
    await page.fill('input[type=search]', '');
    await waitCount(page, '27 jobs');
    await page.check('input[aria-label="Remote only"]');
    await waitCount(page, '1 job'); // only the explicitly-allowed Saudi remote; Dubai remote is location_only (Phase A rule)
    assert.ok(!(await card(page, 'Fixture Senior Laravel Engineer').isVisible().catch(() => false)));
    await page.uncheck('input[aria-label="Remote only"]');
    await page.getByTestId('gulf-only').uncheck();
    await waitCount(page, '30 jobs');
    await page.fill('input[type=search]', 'Unknown Location');
    await waitCount(page, '1 job'); // still available in All Jobs
    await page.fill('input[type=search]', '');
    await waitCount(page, '30 jobs');
  });
  await step('text search uses the database and combines with filters', async () => {
    await page.fill('input[type=search]', 'Laravel');
    await waitCount(page, '1 job');
    await page.fill('input[type=search]', 'Fixture');
    await waitCount(page, '6 jobs');
    await page.selectOption('select[aria-label=Country]', 'Egypt');
    await waitCount(page, '1 job');
    assert.ok(await card(page, 'Fixture Junior Support Agent').isVisible());
  });
  await step('filters live in the URL and survive a reload; reset clears them', async () => {
    assert.match(page.url(), /country=Egypt/);
    await page.reload(); await page.waitForSelector('article');
    assert.match(await count(page), /^1 job/);
    await page.getByRole('button', { name: 'Reset' }).click();
    await waitCount(page, '30 jobs');
  });
  await step('sorting by highest salary puts the salaried job first, company A-Z orders alphabetically', async () => {
    await page.selectOption('select[aria-label="Sort by"]', 'salary_high');
    await page.waitForFunction(() => document.querySelector('article h3')?.innerText.includes('Senior Laravel'));
    await page.selectOption('select[aria-label="Sort by"]', 'company');
    await page.waitForFunction(() => document.querySelector('article h3 a')?.innerText.length > 0);
    const first = await page.locator('article p').first().innerText();
    assert.match(first, /^(Filler Co|Marsa|Delta|Brightwell|Harbor|Najd|Lantern|Fixture)/);
    await page.selectOption('select[aria-label="Sort by"]', 'newest');
    await page.waitForFunction(() => document.querySelector('article h3')?.innerText.includes('Senior Laravel'));
  });
  await step('filtered results screenshot', async () => {
    await page.selectOption('select[aria-label=Country]', 'United Arab Emirates');
    await waitCount(page, '1 job');
    await page.screenshot({ path: `${shots}/p3-filters.png`, fullPage: true });
    await page.getByRole('button', { name: 'Reset' }).click();
    await waitCount(page, '30 jobs');
  });
  await step('detail page shows source, dates, original link and safe description', async () => {
    await page.fill('input[type=search]', 'Laravel');
    await waitCount(page, '1 job');
    await Promise.all([page.waitForURL(/\/jobs\/\d+$/), card(page, 'Fixture Senior Laravel Engineer').locator('h3 a').click()]);
    assert.ok(await page.locator('h1', { hasText: 'Fixture Senior Laravel Engineer' }).isVisible());
    const body = await page.innerText('main, .content, body');
    assert.match(body, /Published/i); assert.match(body, /Source: Greenhouse boards|Greenhouse boards/);
    assert.match(body, /USD 8,000 to 12,000/);
    assert.ok(await page.getByTestId('eligibility').isVisible()); assert.match(await page.getByTestId('eligibility').innerText(), /not confirmed by the employer/);
    assert.match(await page.getByTestId('completeness').innerText(), /\/100/); assert.match(await page.getByTestId('quality').innerText(), /\/100/); assert.ok(await page.getByTestId('verified').isVisible());
    await page.screenshot({ path: shots + '/pA-job-detail.png', fullPage: true });
    assert.equal(await page.locator('[data-testid=sources] a', { hasText: 'View original posting' }).getAttribute('href'), 'https://boards.example.test/fx101');
    assert.match(await page.locator('[data-testid=description]').innerHTML(), /<b>great<\/b>/);
    assert.equal(await page.evaluate(() => window.__xss), undefined);
    assert.equal(await page.locator('[data-testid=description] script, [data-testid=description] img').count(), 0);
    await page.screenshot({ path: `${shots}/p3-detail.png`, fullPage: true });
  });
  await step('merged job detail lists both sources and says it is shown once', async () => {
    await page.goto(base + '/jobs'); await page.fill('input[type=search]', 'Fixture PHP');
    await waitCount(page, '1 job');
    await Promise.all([page.waitForURL(/\/jobs\/\d+$/), card(page, 'Fixture PHP Developer').locator('h3 a').click()]);
    assert.equal(await page.locator('[data-source-record]').count(), 2);
    assert.match(await page.innerText('[data-testid=sources]'), /Listed by 2 sources and shown once/);
  });
  await step('saved, favorite and applied persist across reload and appear in their tabs', async () => {
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    await page.fill('input[type=search]', 'Fixture Junior');
    await waitCount(page, '1 job');
    const c = card(page, 'Fixture Junior Support Agent');
    await c.locator('[data-action=saved]').click();
    await page.waitForFunction(() => document.querySelector('[data-action=saved]')?.getAttribute('aria-pressed') === 'true');
    await c.locator('[data-action=favorite]').click();
    await page.waitForFunction(() => document.querySelector('[data-action=favorite]')?.getAttribute('aria-pressed') === 'true');
    await c.locator('[data-action=applied]').click();
    await page.waitForFunction(() => document.querySelector('[data-action=applied]')?.getAttribute('aria-pressed') === 'true');
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    for (const [view, text] of [['saved', 'Fixture Junior'], ['favorites', 'Fixture Junior'], ['applied', 'Fixture Junior']]) {
      await page.locator(`[data-view=${view}]`).click();
      await page.waitForFunction(() => document.querySelectorAll('article').length === 1);
      assert.ok(await card(page, text).isVisible());
    }
    await card(page, 'Fixture Junior').locator('[data-action=applied]').click();
    await page.waitForFunction(() => document.querySelectorAll('article').length === 0);
    await page.locator('[data-view=saved]').click();
    await page.waitForFunction(() => document.querySelectorAll('article').length === 1);
    await page.screenshot({ path: `${shots}/p3-saved.png`, fullPage: true });
  });
  await step('another candidate does not see these states', async () => {
    const ctx = await browser.newContext(); const p2 = await ctx.newPage();
    await login(p2, 'e2e-admin@example.test');
    await p2.goto(base + '/jobs?view=saved');
    await p2.waitForSelector('[data-testid=result-count]');
    assert.match(await p2.getByTestId('result-count').innerText(), /^0 jobs/);
    // admin: provider keys page
    await p2.goto(base + '/admin/credentials');
    await p2.fill('[data-testid=confirm-password]', 'wrong-password');
    await p2.fill('[data-field=jooble-key]', 'E2E-SECRET-KEY-XYZ');
    await p2.click('[data-action=save-jooble]');
    await p2.waitForSelector('[data-testid=cred-error]');
    assert.equal((await p2.getByTestId('state-jooble-key').innerText()).trim(), 'missing');
    await p2.fill('[data-testid=confirm-password]', 'E2e-fixture-pass-1');
    await p2.fill('[data-field=jooble-key]', 'E2E-SECRET-KEY-XYZ');
    await p2.click('[data-action=save-jooble]');
    await p2.waitForSelector('[data-testid=cred-message]');
    assert.match(await p2.getByTestId('cred-message').innerText(), /saved \(encrypted\)/);
    assert.equal((await p2.getByTestId('state-jooble-key').innerText()).trim(), 'configured');
    assert.ok(!(await p2.content()).includes('E2E-SECRET-KEY-XYZ'));
    await p2.reload();
    assert.ok(!(await p2.content()).includes('E2E-SECRET-KEY-XYZ'));
    assert.equal(await p2.locator('[data-field=jooble-key]').inputValue(), '');
    assert.match(await p2.locator('[data-field=jooble-key]').getAttribute('placeholder'), /Configured \(hidden\)/);
    await p2.screenshot({ path: `${shots}/p3-credentials.png`, fullPage: true });
    // saving a key must not enable the source
    await p2.goto(base + '/admin/sources');
    assert.equal((await p2.getByTestId('enabled-jooble').innerText()).trim(), 'disabled');
    await p2.goto(base + '/admin/credentials');
    await p2.fill('[data-testid=confirm-password]', 'E2e-fixture-pass-1');
    await p2.click('[data-action=remove-jooble]');
    await p2.waitForFunction(() => /removed/.test(document.querySelector('[data-testid=cred-message]')?.innerText || ''));
    await ctx.close();
  });
  assert.deepEqual(errors, [], 'no JavaScript errors on the page');
} finally {
  await browser.close();
}
console.log(`${n} Phase 3 E2E steps passed`);
