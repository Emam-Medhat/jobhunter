import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8010';
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const shoot = async (tag, scheme, width, height, full) => {
  const ctx = await browser.newContext({ viewport: { width, height }, colorScheme: scheme, deviceScaleFactor: 1 });
  const page = await ctx.newPage();
  await page.goto(base + '/');
  await page.waitForTimeout(600);
  const probe = await page.evaluate(() => {
    const cs = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : 'missing'; };
    return {
      bodyBg: cs('body', 'backgroundColor'),
      h1: cs('h1', 'color'),
      searchBg: cs('.landing-search', 'backgroundColor'),
      btn: cs('.landing-search .btn', 'backgroundColor'),
      card: cs('.landing-job', 'backgroundColor'),
      stats: (document.querySelector('[data-testid=landing-stats]') || {}).innerText,
      jobCards: document.querySelectorAll('[data-testid=landing-job]').length,
      sources: document.querySelectorAll('.landing-sources li').length,
      overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    };
  });
  console.log(tag, JSON.stringify(probe));
  await page.screenshot({ path: `/downloads/r4-landing-${tag}.png`, fullPage: !!full });
  await ctx.close();
};
await shoot('light', 'light', 1440, 1000, false);
await shoot('light-full', 'light', 1440, 1000, true);
await shoot('dark', 'dark', 1440, 1000, false);
await shoot('mobile', 'light', 390, 844, false);
await browser.close();
