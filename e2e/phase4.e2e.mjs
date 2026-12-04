// Phase 4 browser E2E (synthetic CV, test DB only). AI is NOT configured here: this proves the "not configured" UI path, not a real provider.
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
const fixtures = new URL('../tests/fixtures/', import.meta.url).pathname;
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
let cvId;
page.on('pageerror', e => errors.push(String(e)));
try {
  await login(page, 'e2e-candidate@example.test');

  await step('rejects a non-CV file with a clear message', async () => {
    await page.goto(base + '/cvs');
    await page.setInputFiles('input[aria-label="CV file"]', { name: 'evil.pdf', mimeType: 'application/pdf', buffer: Buffer.from('MZ not a pdf at all') });
    await page.click('button:has-text("Upload CV")');
    await page.waitForSelector('[data-testid=cv-error]');
  });
  await step('uploads a DOCX CV and reads its text', async () => {
    await page.goto(base + '/cvs');
    await page.setInputFiles('input[aria-label="CV file"]', fixtures + 'synthetic-cv.docx');
    await page.fill('input[aria-label="CV label"]', 'E2E CV');
    await page.waitForTimeout(1500); // let Livewire finish the temporary upload
    await page.click('button:has-text("Upload CV")');
    for (let i = 0; i < 20 && !(await page.locator('a:has-text("Review")').count()); i++) { await page.waitForTimeout(1000); await page.reload(); }
    await page.waitForSelector('a:has-text("Review")', { timeout: 5000 });
  });
  await step('review page shows parsed data and saves a manual correction', async () => {
    await page.click('a:has-text("Review")');
    await page.waitForURL(/\/cvs\/\d+/);
    cvId = page.url().match(/\/cvs\/(\d+)/)[1];
    await page.waitForSelector('h1:has-text("Review CV")');
    const vals = await page.$$eval('input,textarea', els => els.map(e => e.value).join(' | '));
    const body = (await page.innerText('body')) + ' ' + vals;
    assert.ok(body.includes('Layla Example'));
    assert.ok(body.includes('Nile Pay'));
    await page.screenshot({ path: shots + '/p4-cv-review.png', fullPage: true });
  });
  await step('analysis without an AI provider says so (no fake result)', async () => {
    await page.click('[data-testid=analyze]');
    await page.waitForSelector('[data-testid=analysis-status]');
    const t = (await page.innerText('[data-testid=analysis-status]')).trim();
    assert.equal(t, 'Not configured');
    await page.screenshot({ path: shots + '/p4-analysis-not-configured.png', fullPage: true });
  });
  await step('recommended jobs shows scored matches with skills and explanation', async () => {
    await page.goto(base + '/matches');
    await page.waitForSelector('[data-testid=score]', { timeout: 20000 });
    assert.ok((await page.locator('[data-testid=score]').count()) > 0);
    await page.screenshot({ path: shots + '/p4-matches.png', fullPage: true });
  });
  await step('tailor page for a job reports the AI is not set up', async () => {
    await page.goto(base + '/matches');
    const href = await page.locator('article h3 a').first().getAttribute('href');
    await page.goto(href.startsWith('http') ? href : base + href);
    await page.click('[data-testid=tailor-for-job]');
    await page.waitForSelector('[data-testid=optimize-start]');
    await page.click('[data-testid=optimize-start]');
    await page.waitForSelector('[data-testid=optimize-status]');
    assert.equal((await page.innerText('[data-testid=optimize-status]')).trim(), 'Not configured');
    await page.screenshot({ path: shots + '/p4-optimize-not-configured.png', fullPage: true });
  });
  await step('dashboard lists CVs, analysis history and matches', async () => {
    await page.goto(base + '/dashboard');
    await page.waitForSelector('[data-testid=dash-cvs]');
    assert.ok((await page.innerText('[data-testid=dash-history]')).includes('Not configured'));
    assert.ok((await page.innerText('[data-testid=dash-versions]')).includes('E2E CV'));
    await page.screenshot({ path: shots + '/p4-dashboard.png', fullPage: true });
  });
  await step('a candidate cannot open the admin settings; admin can and sees no key values', async () => {
    const r = await page.goto(base + '/admin/settings');
    assert.equal(r.status(), 403);
    await page.context().clearCookies();
    await login(page, 'e2e-admin@example.test');
    await page.goto(base + '/admin/settings');
    await page.waitForSelector('h1:has-text("System settings")');
    assert.ok(!(await page.content()).match(/sk-[A-Za-z0-9]{10}/));
    await page.screenshot({ path: shots + '/p4-admin-settings.png', fullPage: true });
  });
  await step('another signed-in user (admin) gets 404 on the candidate CV review, download and optimise URLs', async () => {
    for (const path of [`/cvs/${cvId}`, `/cvs/${cvId}/download`, `/cvs/${cvId}/optimize`]) {
      const r = await page.goto(base + path);
      assert.equal(r.status(), path.endsWith("/download") ? 403 : 404, path);   // the download route is signed-URL only: an unsigned link is refused with 403 before ownership is even checked
    }
  });
  await step('a logged-out visitor is sent to login for CV pages', async () => {
    await page.context().clearCookies();
    await page.goto(base + `/cvs/${cvId}/download`);
    assert.match(page.url(), /\/login/);
  });
  assert.deepEqual(errors, []);
  console.log(`phase4 E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/p4-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
