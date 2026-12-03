import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8010';
const tag = process.env.TAG || 'light';
const width = Number(process.env.WIDTH || 1440);
const height = Number(process.env.HEIGHT || 950);
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const ctx = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1 });
const page = await ctx.newPage();
await page.goto(base + '/login');
await page.fill('input[type=email]', 'admin@fresh.test');
await page.fill('input[type=password]', 'FreshInstall!2026');
await page.click('button[type=submit]');
await page.waitForTimeout(2500);
await page.goto(base + '/jobs');
await page.waitForTimeout(1200);
const probe = await page.evaluate(() => {
  const cs = (sel, prop) => {
    const el = document.querySelector(sel);
    return el ? getComputedStyle(el)[prop] : 'missing';
  };
  return {
    sidebarBg: cs('.sidebar', 'backgroundColor'),
    sidebarImage: cs('.sidebar', 'backgroundImage').slice(0, 80),
    primaryBtn: cs('[data-testid=save-search-submit]', 'backgroundColor'),
    bodyBg: cs('body', 'backgroundColor'),
    ink: cs('body', 'color'),
    activeNav: cs('.sidebar nav a.active', 'backgroundImage').slice(0, 60),
    logo: cs('.logo', 'backgroundImage').slice(0, 60),
    tabsActive: cs('.tab.active', 'backgroundColor'),
    inputBg: cs('#jobs-quick-search', 'backgroundColor'),
    selectBg: cs('.filters select', 'backgroundColor'),
    chipBg: cs('.chip', 'backgroundColor'),
    planCardVisible: (() => { const el = document.querySelector('[data-testid=sidebar-plan]'); if (!el) return 'missing'; const r = el.getBoundingClientRect(); return r.bottom <= window.innerHeight + 1 ? 'in-view' : 'below-fold'; })(),
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
  };
});
console.log(tag, JSON.stringify(probe));
console.log(tag, 'jobs-count:', await page.getByTestId('result-count').innerText().catch(() => 'n/a'));
await page.screenshot({ path: `/downloads/design2-jobs-${tag}.png`, fullPage: false });
await browser.close();
