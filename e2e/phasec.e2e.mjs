// Phase C browser E2E (test DB only). Proves the candidate's own application tracker: tracking from a job page,
// the kanban board, moving stages, details/notes/due dates, archiving and access control. Nothing is sent to any employer.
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
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await login(page, 'e2e-candidate@example.test');
  await step('job page: "Track in my applications" adds the job as a wishlist card', async () => {
    await page.goto(base + '/jobs?q=Designer'); await page.waitForSelector('article');   // a job the seed does not already track
    await Promise.all([page.waitForURL(/\/jobs\/\d+$/), page.locator('article h3 a').first().click()]);
    await page.click('[data-testid=track-app]');
    await page.waitForSelector('[data-testid=track-message]');
    assert.match(await page.getByTestId('track-message').innerText(), /Saved/);   // the label the user asked for
  });
  await step('kanban shows the tracked job and moves it between stages', async () => {
    await page.goto(base + '/applications');
    await page.waitForSelector('[data-testid=kanban]');
    const card = page.locator('[data-testid=kanban] article', { hasText: 'Designer' }).first();
    await card.locator('select').selectOption('interview');
    await page.waitForTimeout(800);
    await page.reload(); await page.waitForSelector('[data-testid=kanban]');
    assert.equal(await page.locator('[data-testid=kanban] article', { hasText: 'Designer' }).first().locator('select').inputValue(), 'interview');
  });
  await step('details panel: notes, next step and a due date; the due notice appears', async () => {
    await page.locator('[data-testid=kanban] article button:has-text("Details")').first().click();
    await page.waitForSelector('[data-testid=app-detail]');
    await page.fill('input[aria-label="Next step"]', 'Send thank-you email');
    await page.fill('input[aria-label="Due date"]', '2020-01-01');
    await page.fill('textarea[aria-label="Notes"]', 'They asked about salary.');
    await page.click('[data-testid=save-details]');
    await page.waitForSelector('[data-testid=due-count]');
    assert.match(await page.getByTestId('due-count').innerText(), /1 follow-up due/);
    await page.screenshot({ path: shots + '/pC-applications.png', fullPage: true });
  });
  await step('manual add with a javascript: link stores no link; archive hides the card and show-archived brings it back', async () => {
    await page.fill('input[aria-label="Job title"]', 'Manual Role');
    await page.fill('input[aria-label="Company"]', 'Manual Co');
    await page.fill('input[aria-label="Link"]', 'javascript:alert(1)');
    await page.click('button:has-text("Add")');
    await page.waitForSelector('text=Added "Manual Role"');
    const manual = page.locator('[data-testid=kanban] article:has-text("Manual Role")');
    await manual.locator('button:has-text("Details")').click();
    await page.waitForSelector('[data-testid=app-detail] h2:has-text("Manual Role at Manual Co")');
    assert.equal(await page.locator('[data-testid=app-detail] a:has-text("Open the posting")').count(), 0);
    assert.equal(await page.locator('a[href^="javascript"]').count(), 0);
    await page.click('button:has-text("Archive")');
    await page.waitForTimeout(800);
    assert.equal(await page.locator('[data-testid=kanban] article:has-text("Manual Role")').count(), 0);
    await page.check('input[aria-label="Show archived"]');
    await page.waitForSelector('[data-testid=kanban] article:has-text("Manual Role")');
  });
  await step('kanban fits a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/applications'); await page.waitForSelector('[data-testid=kanban]');
    const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    assert.ok(overflow <= 1, `mobile overflow ${overflow}px`);
    await page.screenshot({ path: shots + '/pC-applications-mobile.png', fullPage: true });
  });
  await step('a guest is sent to login', async () => {
    await page.context().clearCookies();
    await page.goto(base + '/applications');
    await page.waitForURL(/\/login/);
  });
  assert.deepEqual(errors, []);
  console.log(`phasec E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/pC-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
