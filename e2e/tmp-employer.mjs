import { chromium } from 'playwright-core';
const base = 'http://127.0.0.1:8010';
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const run = async (tag, scheme, width, height, path) => {
  const ctx = await browser.newContext({ viewport: { width, height }, colorScheme: scheme, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'admin@fresh.test');
  await page.fill('input[type=password]', 'FreshInstall!2026');
  await page.click('button[type=submit]');
  await page.waitForTimeout(1800);
  await page.goto(base + path);
  await page.waitForTimeout(900);
  const probe = await page.evaluate(() => ({
    cards: document.querySelectorAll('.pf-card').length,
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    bodyBg: getComputedStyle(document.body).backgroundColor,
    h1: (document.querySelector('h1') || {}).innerText,
  }));
  console.log(tag, JSON.stringify(probe));
  await page.screenshot({ path: `/downloads/${tag}.png`, fullPage: false });
  await ctx.close();
};
await run('t1-employer-dash-light', 'light', 1440, 1000, '/employer');
await run('t1-employer-dash-dark', 'dark', 1440, 1000, '/employer');
await run('t1-employer-jobs-light', 'light', 1440, 1000, '/employer/jobs');
await run('t1-employer-candidates-light', 'light', 1440, 1000, '/employer/candidates');
await run('t1-employer-mobile', 'light', 390, 844, '/employer');
await browser.close();
