// Browser E2E for the candidate jobs page. Needs the app served with APP_ENV=testing on jobhunter_test (see scripts/e2e.sh).
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const page = await browser.newPage();
const results = [];
const step = async (name, fn) => { await fn(); results.push('PASS ' + name); console.log('PASS', name); };

try {
  await step('anonymous visitor is redirected to login', async () => {
    await page.goto(base + '/jobs');
    assert.match(page.url(), /\/login$/);
  });
  await step('candidate can sign in', async () => {
    await page.fill('input[type=email]', 'e2e-candidate@example.test');
    await page.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
  });
  await step('jobs page lists active jobs', async () => {
    await page.goto(base + '/jobs');
    await page.waitForSelector('article');
    assert.equal(await page.locator('article').count(), 20);
    assert.match(await page.getByTestId('result-count').innerText(), /^30 jobs/);
  });
  await step('merged job shows both source attributions with original links', async () => {
    await page.fill('input[type=search]', 'PHP Developer');
    await page.waitForFunction(() => document.querySelectorAll('article').length === 1);
    const card = page.locator('article', { hasText: 'PHP Developer' });
    const text = await card.innerText();
    assert.match(text, /Source: Remotive \(remotive\.com\)/);
    assert.match(text, /Source: Remote OK \(remoteok\.com\)/);
    const hrefs = await card.locator('a', { hasText: 'View original posting' }).evaluateAll(a => a.map(x => [x.href, x.rel, x.target]));
    assert.deepEqual(hrefs.map(h => h[0]).sort(), ['https://remoteok.com/remote-jobs/e2e-9', 'https://remotive.com/remote-jobs/e2e-5']);
    for (const h of hrefs) { assert.match(h[1], /noopener/); assert.match(h[1], /nofollow/); assert.equal(h[2], '_blank'); }
  });
  await step('single-source job links to its own original posting', async () => {
    await page.fill('input[type=search]', 'Designer');
    await page.waitForFunction(() => document.querySelectorAll('article').length === 1);
    const card = page.locator('article', { hasText: 'Designer' });
    assert.equal(await card.locator('a', { hasText: 'View original posting' }).getAttribute('href'), 'https://remotive.com/remote-jobs/e2e-6');
  });
  await step('search filters the list live', async () => {
    await page.fill('input[type=search]', 'Designer');
    await page.waitForFunction(() => document.querySelectorAll('article').length === 1);
    assert.ok(await page.getByText('Designer').isVisible());
    assert.equal(await page.getByText('PHP Developer').count(), 0);
  });
  await step('candidate cannot open the admin sources page', async () => {
    const r = await page.goto(base + '/admin/sources');
    assert.equal(r.status(), 403);
  });
  await page.goto(base + '/jobs');
  await page.screenshot({ path: process.env.SHOT || '/tmp/jobs-e2e.png', fullPage: true });
} finally {
  await browser.close();
}
console.log(`${results.length} E2E steps passed`);
