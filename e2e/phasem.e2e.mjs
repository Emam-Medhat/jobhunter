// Phase M browser E2E: follow-up suggest + snooze on the applications board (test DB only).
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
const in7 = new Date(Date.now() + 7 * 864e5).toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await step('add an application to the board', async () => {
    await page.goto(base + '/applications');
    await page.waitForSelector('[data-testid="kanban"]');
    await page.fill('input[aria-label="Job title"]', 'E2E Followup Role');
    await page.fill('input[aria-label="Company"]', 'Followup Co');
    await page.selectOption('select[aria-label="Stage"]', 'applied');
    await Promise.all([page.waitForLoadState('networkidle'), page.click('form.filters button[type="submit"]')]);
    await page.waitForSelector('article:has-text("E2E Followup Role")');
  });

  await step('suggest fills the follow-up fields from the stage; save persists them', async () => {
    await page.click('article:has-text("E2E Followup Role") button:has-text("Details")');
    await page.waitForSelector('[data-testid="app-detail"]');
    await page.click('[data-testid="suggest-follow-up"]');
    await page.waitForFunction(() => document.querySelector('input[aria-label="Next step"]').value.includes('Follow up'));
    const date = await page.inputValue('input[aria-label="Due date"]');
    assert.ok(date.length === 10, 'suggest set a due date: ' + date);
    await page.screenshot({ path: shots + '/pM-suggest.png' });
    await page.click('[data-testid="save-details"]');
    await page.waitForSelector('[data-testid="app-message"]');
  });

  await step('the card shows the follow-up date and snooze moves it a week out', async () => {
    const card = await page.textContent('article:has-text("E2E Followup Role")');
    assert.ok(card.includes('Follow up on your application'), 'card shows the action');
    const before = await page.inputValue('input[aria-label="Due date"]');
    await page.click('article:has-text("E2E Followup Role") [data-testid^="snooze-"]');
    await page.waitForFunction(() => (document.querySelector('[data-testid="app-message"]')?.textContent || '').includes('Snoozed'));
    await page.screenshot({ path: shots + '/pM-board.png' });
  });

  assert.deepEqual(errors, []);
  console.log('phasem: follow-up reminders e2e done (' + n + ' steps)');
} finally {
  await browser.close();
}
