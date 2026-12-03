import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8010';
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const run = async (tag, scheme, width, height, path, full) => {
  const ctx = await browser.newContext({ viewport: { width, height }, colorScheme: scheme, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'admin@fresh.test');
  await page.fill('input[type=password]', 'FreshInstall!2026');
  await page.click('button[type=submit]');
  await page.waitForTimeout(1800);
  await page.goto(base + path);
  await page.waitForTimeout(900);
  const probe = await page.evaluate(() => {
    const cs = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : 'missing'; };
    return {
      cards: document.querySelectorAll('.pf-card').length,
      grid: cs('.pf-layout', 'gridTemplateColumns'),
      activeTab: cs('.pf-main', 'color'),
      cardBg: cs('.pf-card', 'backgroundColor'),
      count: (document.querySelector('.pf-summary strong') || {}).innerText,
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    };
  });
  console.log(tag, JSON.stringify(probe));
  await page.screenshot({ path: `/downloads/${tag}.png`, fullPage: !!full });
  await ctx.close();
};
await run('r8-profile-light', 'light', 1440, 1000, '/profile', false);
await run('r8-profile-light-full', 'light', 1440, 1000, '/profile', true);
await run('r8-profile-dark', 'dark', 1440, 1000, '/profile', false);
await run('r8-profile-mobile', 'light', 390, 844, '/profile', false);
await browser.close();
