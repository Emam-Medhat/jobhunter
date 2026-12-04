// Numeric contrast audit (WCAG 2.x, target 4.5:1 normal text, 3:1 large) and empty-state shots. Test DB only.
import { chromium } from 'playwright-core';
const base = process.env.BASE || 'http://127.0.0.1:8765';
const out = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};
const measure = () => {
  const parse = (s) => { const m = s.match(/rgba?\(([^)]+)\)/); if (!m) return null; const p = m[1].split(/[ ,\/]+/).filter(Boolean).map(Number); return { r: p[0], g: p[1], b: p[2], a: p[3] ?? 1 }; };
  const lum = ({ r, g, b }) => { const f = (v) => { v /= 255; return v <= 0.03928 ? v / 12.92 : ((v + 0.055) / 1.055) ** 2.4; }; return 0.2126 * f(r) + 0.7152 * f(g) + 0.0722 * f(b); };
  const over = (fg, bg) => ({ r: fg.r * fg.a + bg.r * (1 - fg.a), g: fg.g * fg.a + bg.g * (1 - fg.a), b: fg.b * fg.a + bg.b * (1 - fg.a), a: 1 });
  const bgOf = (el) => { const stack = []; for (let e = el; e; e = e.parentElement) { const c = parse(getComputedStyle(e).backgroundColor); if (c && c.a > 0) { stack.push(c); if (c.a >= 1) break; } } let base = { r: 255, g: 255, b: 255, a: 1 }; for (const c of stack.reverse()) base = over(c, base); return base; };
  const bad = [];
  document.querySelectorAll('body *').forEach((el) => {
    if (el.closest('.sidebar') || el.closest('svg')) return;
    const own = [...el.childNodes].filter((n) => n.nodeType === 3 && n.textContent.trim()).map((n) => n.textContent.trim()).join(' ');
    if (!own || el.offsetParent === null) return;
    const cs = getComputedStyle(el); if (cs.visibility === 'hidden' || +cs.opacity === 0) return;
    const fg = parse(cs.color); if (!fg) return;
    const bg = bgOf(el); const f = over({ ...fg, a: fg.a * (+cs.opacity || 1) }, bg);
    const L1 = lum(f), L2 = lum(bg); const ratio = (Math.max(L1, L2) + 0.05) / (Math.min(L1, L2) + 0.05);
    const px = parseFloat(cs.fontSize); const large = px >= 24 || (px >= 18.66 && +cs.fontWeight >= 700);
    if (ratio < (large ? 3 : 4.5)) bad.push({ cls: (el.className || el.tagName).toString().slice(0, 28), text: own.slice(0, 26), ratio: +ratio.toFixed(2), px });
  });
  return bad;
};
const pages = ['/dashboard', '/jobs', '/plan', '/applications', '/feed', '/notifications', '/profile', '/cvs', '/matches', '/messages', '/connections', '/companies', '/market'];
const staff = ['/admin', '/admin/users', '/admin/sources', '/admin/job-intelligence', '/admin/verifications', '/employer', '/employer/jobs', '/employer/company', '/employer/candidates'];
const tally = {};
try {
  for (const [email, list, theme] of [['e2e-candidate@example.test', pages, 'light'], ['e2e-admin@example.test', staff, 'light']]) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await login(page, email);
    await page.click('[data-testid=lang-ar]'); await page.waitForTimeout(300);
    for (const path of list) {
      await page.goto(base + path); await page.waitForTimeout(300);
      for (const b of await page.evaluate(measure)) { const k = `${b.cls}|${b.px}px`; (tally[k] ||= { ...b, pages: new Set() }).pages.add(path); }
    }
    await ctx.close();
  }
  // Empty states: sparse account, Arabic, 390
  const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
  const page = await ctx.newPage();
  await login(page, 'e2e-second@example.test');
  await page.click('[data-testid=lang-ar]'); await page.waitForTimeout(300);
  await page.setViewportSize({ width: 390, height: 844 });
  for (const path of ['/dashboard', '/applications', '/matches', '/cvs', '/notifications', '/messages', '/feed']) {
    await page.goto(base + path); await page.waitForTimeout(350);
    await page.screenshot({ path: `${out}/empty-${path.replace(/\W+/g, '_')}.png` });
    console.log('EMPTY', path, JSON.stringify((await page.evaluate(() => (document.querySelector('main, .content')?.innerText || '').replace(/\s+/g, ' ').slice(0, 220)))));
  }
  await ctx.close();
  for (const v of Object.values(tally).sort((a, b) => a.ratio - b.ratio)) console.log(`CONTRAST ${v.ratio} ${v.px}px .${v.cls} "${v.text}" pages=${[...v.pages].join(',')}`);
  console.log('QA DONE');
} finally { await browser.close(); }
