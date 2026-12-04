// Targeted QA screenshots: the worst three Arabic defects + the admin table overflow fix.
import { chromium } from 'playwright-core';
const base = process.env.BASE || 'http://127.0.0.1:8765';
const out = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const shot = async (page, name) => page.screenshot({ path: `${out}/${name}.png`, fullPage: false });
try {
  // guest home in Arabic
  {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(base + '/login');
    await page.click('[data-testid=lang-ar]');
    await page.waitForTimeout(400);
    await page.goto(base + '/');
    await page.waitForTimeout(400);
    await shot(page, 'qa-home-ar');
    await ctx.close();
  }
  // signed-in: jobs (1440) and my-plan (390), Arabic
  {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await page.goto(base + '/login');
    await page.fill('input[type=email]', 'e2e-candidate@example.test');
    await page.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.click('button[type=submit]')]);
    await page.click('[data-testid=lang-ar]');
    await page.waitForTimeout(400);
    await page.goto(base + '/jobs');
    await page.waitForTimeout(400);
    await shot(page, 'qa-jobs-ar');
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/plan');
    await page.waitForTimeout(400);
    await shot(page, 'qa-myplan-ar-390');
    await ctx.close();
  }
  // admin job intelligence at 390 (was overflowing table)
  {
    const ctx = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const page = await ctx.newPage();
    await page.goto(base + '/login');
    await page.fill('input[type=email]', 'e2e-admin@example.test');
    await page.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.click('button[type=submit]')]);
    await page.goto(base + '/admin/job-intelligence');
    await page.waitForTimeout(400);
    await shot(page, 'qa-admin-ji-390');
    await ctx.close();
  }
  console.log('SHOTS DONE');
} finally { await browser.close(); }
