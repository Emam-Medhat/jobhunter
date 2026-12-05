// Mobile probe: loads the site at phone widths in English and Arabic, reports horizontal overflow
// (document scrollWidth vs viewport) and names the elements that stick out past the viewport.
// With E2E_EMAIL/E2E_PASS set, it signs in first so the app pages (jobs, dashboard, admin) are checked too.
// Usage: node e2e/mobile-probe.e2e.mjs /tmp/shots [paths...]
import { chromium } from 'playwright-core';

const out = process.argv[2] || '/tmp';
const paths = process.argv.slice(3).length ? process.argv.slice(3) : ['/'];
const base = process.env.E2E_BASE || 'http://127.0.0.1:8897';
const widths = [360, 390, 412, 414];
const email = process.env.E2E_EMAIL || '';
const pass = process.env.E2E_PASS || '';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let bad = 0;

for (const locale of ['en', 'ar']) {
  for (const width of widths) {
    const ctx = await browser.newContext({ viewport: { width, height: 860 }, locale: locale === 'ar' ? 'ar-EG' : 'en-US' });
    const page = await ctx.newPage();
    if (email) {
      await page.goto(base + '/login', { waitUntil: 'networkidle' });
      await page.fill('input[type=email]', email);
      await page.fill('input[type=password]', pass);
      await Promise.all([page.waitForURL(u => !u.pathname.includes('login'), { timeout: 20000 }), page.click('button[type=submit]')]);
    }
    if (locale === 'ar') {
      await page.goto(base + '/', { waitUntil: 'networkidle' });
      const btn = page.locator('[data-testid=lang-ar]').first();
      if (await btn.count()) { await btn.click(); await page.waitForLoadState('networkidle'); }
    }
    for (const path of paths) {
      await page.goto(base + path, { waitUntil: 'networkidle' });
      const m = await page.evaluate(() => {
        const de = document.documentElement;
        const vw = de.clientWidth;
        const out = [];
        for (const el of document.querySelectorAll('body *')) {
          const r = el.getBoundingClientRect();
          if (r.width === 0 && r.height === 0) continue;
          const style = getComputedStyle(el);
          if (style.position === 'fixed' && style.visibility === 'hidden') continue;
          if (r.right > vw + 1 || r.left < -1) {
            out.push({ sel: el.tagName.toLowerCase() + (el.className && typeof el.className === 'string' ? '.' + el.className.trim().split(/\s+/).slice(0, 3).join('.') : ''), left: Math.round(r.left), right: Math.round(r.right), w: Math.round(r.width) });
          }
        }
        return { vw, sw: de.scrollWidth, dir: de.dir, title: document.title.slice(0, 40), overflowing: out.slice(0, 8), count: out.length };
      });
      const scrolls = m.sw > m.vw;
      if (scrolls) bad++;
      console.log(`${locale} ${width}px ${path} dir=${m.dir} scrollWidth=${m.sw} viewport=${m.vw} ${scrolls ? 'HORIZONTAL SCROLL' : 'ok'} (${m.count} past the edge)`);
      for (const o of m.overflowing) console.log(`    ${o.sel} left=${o.left} right=${o.right} w=${o.w}`);
      if (width === 390) await page.screenshot({ path: `${out}/mobile-${locale}-${width}${path.replace(/\//g, '_') || '_home'}.png`, fullPage: true });
    }
    await ctx.close();
  }
}
await browser.close();
console.log(bad === 0 ? 'NO HORIZONTAL SCROLL ANYWHERE' : `${bad} page/width combinations scroll horizontally`);
process.exit(bad === 0 ? 0 : 1);
