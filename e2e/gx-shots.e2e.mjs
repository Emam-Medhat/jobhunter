// Graphite screenshots of the real app (test DB fixtures only): dark and light, English and Arabic.
import { chromium } from 'playwright-core';
const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const out = process.env.SHOTS || '/tmp/gx';
const pages = (process.env.PAGES || '/dashboard,/jobs,/matches,/notifications,/settings/appearance').split(',');
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  for (const [theme, lang] of [['dark', 'en'], ['light', 'en'], ['dark', 'ar'], ['light', 'ar']]) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 }, reducedMotion: 'no-preference' });
    const page = await ctx.newPage();
    await page.goto(base + '/login');
    await page.fill('input[type=email]', 'e2e-candidate@example.test');
    await page.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
    await page.evaluate(([t]) => document.documentElement.setAttribute('data-theme', t), [theme]);
    await Promise.all([page.waitForLoadState('networkidle'), page.click(lang === 'ar' ? '[data-testid=lang-ar]' : '[data-testid=lang-en]')]);
    for (const p of pages) {
      await page.goto(base + p);
      await page.waitForLoadState('networkidle');
      await page.evaluate(([t]) => document.documentElement.setAttribute('data-theme', t), [theme]);
      await page.waitForTimeout(1600);
      await page.screenshot({ path: `${out}/${theme}-${lang}-${p.replace(/\W+/g, '_')}.png` });
    }
    await ctx.close();
  }
  console.log('done');
} finally { await browser.close(); }
