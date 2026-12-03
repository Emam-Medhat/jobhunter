import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8010';
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const ctx = await browser.newContext({ viewport: { width: 1440, height: 950 }, deviceScaleFactor: 1 });
const page = await ctx.newPage();
await page.goto(base + '/login');
await page.fill('input[type=email]', 'admin@fresh.test');
await page.fill('input[type=password]', 'FreshInstall!2026');
await page.click('button[type=submit]');
await page.waitForTimeout(2000);
await page.goto(base + '/dashboard');
await page.waitForTimeout(800);
const probe = await page.evaluate(() => {
  const b = document.querySelector('[data-testid=nav-notifications-badge]');
  const link = document.querySelector('[data-testid=nav-notifications]');
  const cs = b ? getComputedStyle(b) : null;
  return {
    badge: b ? b.innerText : 'missing',
    badgeBg: cs ? cs.backgroundColor : 'n/a',
    linkHref: link ? link.getAttribute('href') : 'missing',
    linkText: link ? link.innerText.trim() : 'missing',
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    settingsLabel: (document.querySelector('a[href$="/settings/notifications"]') || {}).innerText,
  };
});
console.log(JSON.stringify(probe));
await page.screenshot({ path: '/downloads/r5-badge-dashboard.png', fullPage: false });
await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
await page.waitForTimeout(300);
await page.screenshot({ path: '/downloads/r5-badge-dashboard-dark.png', fullPage: false });
await browser.close();
