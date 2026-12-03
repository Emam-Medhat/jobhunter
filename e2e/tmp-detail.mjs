import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8010';
const width = Number(process.env.WIDTH || 1440);
const height = Number(process.env.HEIGHT || 1000);
const browser = await chromium.launch({ executablePath: '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const ctx = await browser.newContext({ viewport: { width, height }, deviceScaleFactor: 1 });
const page = await ctx.newPage();
await page.goto(base + '/login');
await page.fill('input[type=email]', 'admin@fresh.test');
await page.fill('input[type=password]', 'FreshInstall!2026');
await page.click('button[type=submit]');
await page.waitForTimeout(2000);
await page.goto(base + '/jobs');
await page.waitForSelector('article');
const href = await page.locator('article h3 a').first().getAttribute('href');
await page.goto(href.startsWith('http') ? href : base + href);
await page.waitForSelector('.job-head');
const probe = () => page.evaluate(() => {
  const cs = (sel, prop) => { const el = document.querySelector(sel); return el ? getComputedStyle(el)[prop] : 'missing'; };
  const box = (sel) => { const el = document.querySelector(sel); if (!el) return 'missing'; const r = el.getBoundingClientRect(); return `${Math.round(r.width)}x${Math.round(r.height)}`; };
  return {
    theme: document.documentElement.getAttribute('data-theme'),
    bodyBg: cs('body', 'backgroundColor'),
    headBg: cs('.job-head', 'backgroundColor'),
    headBgImage: (cs('.job-head', 'backgroundImage') || '').slice(0, 70),
    asideBg: cs('.job-aside > *', 'backgroundColor'),
    applyBtn: cs('.job-head .btn-primary, .job-head [data-testid=apply-original]', 'backgroundColor'),
    proseInk: cs('.prose', 'color'),
    factsLabel: cs('.facts-stack dt', 'color') + ' / ' + cs('.facts-stack dt', 'textTransform'),
    grid: cs('.job-body', 'gridTemplateColumns'),
    asideSticky: cs('.job-aside', 'position'),
    similarCount: document.querySelectorAll('.similar a, .similar li').length,
    overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
    h1: (document.querySelector('h1') || {}).innerText,
  };
});
console.log('light', JSON.stringify(await probe()));
await page.screenshot({ path: '/downloads/r3-detail-light.png', fullPage: false });
await page.screenshot({ path: '/downloads/r3-detail-light-full.png', fullPage: true });
await page.evaluate(() => document.documentElement.setAttribute('data-theme', 'dark'));
await page.waitForTimeout(400);
console.log('dark', JSON.stringify(await probe()));
await page.screenshot({ path: '/downloads/r3-detail-dark.png', fullPage: false });
await page.setViewportSize({ width: 390, height: 844 });
await page.waitForTimeout(400);
console.log('mobile', JSON.stringify(await probe()));
await page.screenshot({ path: '/downloads/r3-detail-mobile.png', fullPage: false });
await browser.close();
