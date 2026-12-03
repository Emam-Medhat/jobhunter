// Phase B browser E2E (synthetic CV, test DB only). NO AI provider is configured here: this proves the free rules-based checks,
// the "AI not set up" path, the admin provider/credit screens and access control. It does NOT prove any real provider works.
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
page.on('pageerror', e => errors.push(String(e)));
try {
  await login(page, 'e2e-candidate@example.test');
  await step('without a CV the AI tools page asks for one', async () => {
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    await Promise.all([page.waitForURL(/\/jobs\/\d+$/), page.locator('article h3 a').first().click()]);
    await page.click('[data-testid=ai-tools]');
    await page.waitForSelector('[data-testid=ai-needs-cv]');
  });
  await step('uploads a CV', async () => {
    await page.goto(base + '/cvs');
    await page.setInputFiles('input[aria-label="CV file"]', fixtures + 'synthetic-cv.docx');
    await page.fill('input[aria-label="CV label"]', 'B CV');
    await page.waitForTimeout(1500);
    await page.click('button:has-text("Upload CV")');
    for (let i = 0; i < 20 && !(await page.locator('a:has-text("Review")').count()); i++) { await page.waitForTimeout(1000); await page.reload(); }
    await page.waitForSelector('a:has-text("Review")', { timeout: 5000 });
  });
  await step('AI tools page shows the free ATS and skills checks and says AI is not set up; run buttons are disabled', async () => {
    await page.goto(base + '/jobs'); await page.waitForSelector('article');
    await Promise.all([page.waitForURL(/\/jobs\/\d+$/), page.locator('article h3 a').first().click()]);
    await page.click('[data-testid=ai-tools]');
    await page.waitForSelector('[data-testid=ats-rules]');
    assert.match(await page.getByTestId('ats-rules').innerText(), /ATS readiness \(free, rules-based\): \d+\/100/);
    assert.ok(await page.getByTestId('gap-local').isVisible());
    assert.ok(await page.getByTestId('ai-not-configured').isVisible());
    for (const f of ['ats_ai', 'skills_gap', 'interview_prep', 'application_assist']) assert.ok(await page.getByTestId('run-' + f).isDisabled());
    await page.screenshot({ path: shots + '/pB-job-ai.png', fullPage: true });
  });
  await step('candidate cannot open the AI admin pages', async () => {
    for (const p of ['/admin/ai-usage', '/admin/settings']) { const r = await page.goto(base + p); assert.equal(r.status(), 403); }
  });
  await page.context().clearCookies();
  await login(page, 'e2e-admin@example.test');
  await step('admin settings show fallback, prices, credits and provider check buttons (disabled without keys)', async () => {
    await page.goto(base + '/admin/settings');
    await page.waitForSelector('input[aria-label="Fallback Gemini"]');
    assert.ok(await page.locator('input[aria-label="OpenAI input price"]').isVisible());
    assert.ok(await page.getByTestId('check-openai').isDisabled());
    await page.screenshot({ path: shots + '/pB-settings.png', fullPage: true });
  });
  await step('admin saves fallback, prices and credit settings', async () => {
    await page.check('input[aria-label="Fallback Gemini"]');
    await page.fill('input[aria-label="OpenAI input price"]', '0.15'); await page.fill('input[aria-label="OpenAI output price"]', '0.6');
    await page.check('input[aria-label="Use AI credits"]');
    await page.click('button:has-text("Save settings")');
    await page.waitForSelector('[data-testid=settings-message]');
    await page.reload();
    assert.equal(await page.locator('input[aria-label="OpenAI input price"]').inputValue(), '0.15');
    assert.ok(await page.locator('input[aria-label="Fallback Gemini"]').isChecked());
    assert.ok(await page.locator('input[aria-label="Use AI credits"]').isChecked());
  });
  await step('admin grants credits and the ledger shows it; an overdraw is refused', async () => {
    await page.goto(base + '/admin/ai-usage');
    await page.fill('input[aria-label="User email"]', 'e2e-candidate@example.test'); await page.fill('input[aria-label="Credits"]', '5');
    await page.click('button:has-text("Apply")');
    await page.waitForSelector('text=is now 5');
    // Candidate now holds pro-plan credits (Phase I fixture), so overdraw with an amount that always exceeds any balance.
    await page.fill('input[aria-label="Credits"]', '-99999'); await page.click('button:has-text("Apply")');
    await page.waitForSelector('text=cannot go below 0');
    // The Phase G E2E fixture seeds one failed gemini call; the table must render it with its honest "not priced" marker.
    assert.match(await page.getByTestId('ai-usage-table').innerText(), /gemini/);
    assert.match(await page.getByTestId('ai-usage-table').innerText(), /not priced/);
    await page.screenshot({ path: shots + '/pB-ai-usage.png', fullPage: true });
  });
  assert.deepEqual(errors, []);
  console.log(`phaseb E2E: ${n} steps passed`);
} catch (e) {
  await page.screenshot({ path: shots + '/pB-failure.png', fullPage: true }).catch(() => {});
  console.error('FAIL', e.message);
  process.exitCode = 1;
} finally { await browser.close(); }
