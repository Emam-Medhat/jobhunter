// Visual + layout check of every page on desktop and mobile (real Chrome, test DB). Saves screenshots and fails on horizontal overflow or JS errors.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const out = process.env.SHOTS || '/tmp';
const fixtures = new URL('../tests/fixtures/', import.meta.url).pathname;
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const sizes = { desktop: { width: 1366, height: 900 }, mobile: { width: 390, height: 844, deviceScaleFactor: 2, isMobile: true, hasTouch: true } };
const results = [];
const errors = [];

async function login(page, email) {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
}
async function shoot(page, vp, name, path) {
  const r = await page.goto(base + path);
  await page.waitForLoadState('networkidle').catch(() => {});
  await page.waitForTimeout(300);
  const status = r.status();
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  await page.screenshot({ path: `${out}/ui-${vp}-${name}.png`, fullPage: true });
  results.push({ vp, name, path, status, overflow });
  assert.ok(status < 400, `${vp} ${path} -> ${status}`);
  assert.ok(overflow <= 1, `${vp} ${path} overflows horizontally by ${overflow}px`);
}

let cvId, jobId;
for (const [vp, size] of Object.entries(sizes)) {
  const ctx = await browser.newContext({ viewport: { width: size.width, height: size.height }, deviceScaleFactor: size.deviceScaleFactor || 1, isMobile: !!size.isMobile, hasTouch: !!size.hasTouch });
  const page = await ctx.newPage();
  page.on('pageerror', e => errors.push(`${vp}: ${e}`));
  try {
    for (const [n, p] of [['welcome', '/'], ['login', '/login'], ['register', '/register'], ['forgot-password', '/forgot-password'], ['reset-password', '/reset-password/sometoken']]) await shoot(page, vp, n, p);
    await login(page, 'e2e-candidate@example.test');
    if (!cvId) {
      await page.goto(base + '/cvs');
      await page.setInputFiles('input[aria-label="CV file"]', fixtures + 'synthetic-cv.docx');
      await page.fill('input[aria-label="CV label"]', 'Screens CV');
      await page.waitForTimeout(1500);
      await page.click('button:has-text("Upload CV")');
      for (let i = 0; i < 20 && !(await page.locator('a:has-text("Review")').count()); i++) { await page.waitForTimeout(1000); await page.reload(); }
      await page.click('a:has-text("Review")');
      await page.waitForURL(/\/cvs\/\d+/);
      cvId = page.url().match(/\/cvs\/(\d+)/)[1];
      await page.goto(base + '/cvs/' + cvId);
      await page.click('[data-testid=analyze]').catch(() => {});
      await page.goto(base + '/matches'); await page.waitForSelector('article', { timeout: 20000 });
      jobId = (await page.locator('article[data-match]').first().getAttribute('data-match'));
    }
    for (const [n, p] of [['dashboard', '/dashboard'], ['jobs', '/jobs'], ['job-detail', `/jobs/${jobId}`], ['recommended', '/matches'], ['my-cvs', '/cvs'], ['cv-review', `/cvs/${cvId}`], ['cv-optimize', `/cvs/${cvId}/optimize?job=${jobId}`], ['applications', '/applications'], ['companies', '/companies'], ['market', '/market'], ['profile', '/profile'], ['notifications', '/notifications'], ['notif-settings', '/settings/notifications'], ['security', '/settings/security'], ['privacy', '/settings/privacy']]) await shoot(page, vp, n, p);
    if (vp === 'mobile') {
      await page.goto(base + '/dashboard');
      assert.equal(await page.locator('.sidebar').evaluate(e => e.getBoundingClientRect().right <= 0), true, 'menu closed by default on mobile');
      await page.click('.menu-btn');
      await page.waitForTimeout(400);
      assert.equal(await page.locator('.sidebar').evaluate(e => e.getBoundingClientRect().left >= 0), true, 'menu opens on mobile');
      await page.screenshot({ path: `${out}/ui-mobile-menu-open.png` });
      await page.click('.scrim', { position: { x: 360, y: 400 } });
      await page.waitForTimeout(400);
      assert.equal(await page.locator('.sidebar').evaluate(e => e.getBoundingClientRect().right <= 0), true, 'menu closes');
    }
    await page.context().clearCookies();
    await login(page, 'e2e-admin@example.test');
    for (const [n, p] of [['admin-overview', '/admin'], ['admin-users', '/admin/users'], ['admin-sources', '/admin/sources'], ['admin-credentials', '/admin/credentials'], ['admin-settings', '/admin/settings'], ['admin-merges', '/admin/merges'], ['admin-job-intelligence', '/admin/job-intelligence'], ['admin-audit', '/admin/audit-logs']]) await shoot(page, vp, n, p);
  } catch (e) { console.error('FAIL', vp, e.message); process.exitCode = 1; await page.screenshot({ path: `${out}/ui-${vp}-FAILURE.png`, fullPage: true }).catch(() => {}); }
  await ctx.close();
}
for (const r of results) console.log(`${r.vp.padEnd(8)} ${String(r.status)} overflow=${r.overflow} ${r.path}`);
if (errors.length) { console.error('JS errors:', errors); process.exitCode = 1; }
await browser.close();
