// Targeted QA screenshots (test DB only) plus a tap-target audit at 390px.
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
const pages = {
  candidate: ['/dashboard', '/jobs', '/plan', '/applications', '/feed', '/notifications', '/profile'],
  admin: ['/admin', '/admin/users', '/admin/sources', '/admin/job-intelligence', '/admin/verifications', '/admin/moderation', '/admin/plans', '/employer', '/employer/jobs', '/employer/company', '/employer/candidates'],
};
const accounts = { candidate: 'e2e-candidate@example.test', admin: 'e2e-admin@example.test' };
const only = (process.env.PAGES || '').split(',').filter(Boolean);
const audit = [];
try {
  for (const role of ['candidate', 'admin']) {
    const ctx = await browser.newContext({ viewport: { width: 1440, height: 900 } });
    const page = await ctx.newPage();
    await login(page, accounts[role]);
    await page.click('[data-testid=lang-ar]');
    await page.waitForTimeout(300);
    await page.setViewportSize({ width: 390, height: 844 });
    for (const path of pages[role]) {
      if (only.length && !only.includes(path)) continue;
      await page.goto(base + path);
      await page.waitForTimeout(350);
      const small = await page.evaluate(() => [...document.querySelectorAll('a,button,input:not([type=hidden]),select,textarea,summary')]
        .filter((e) => !e.closest('.sidebar') && e.offsetParent !== null && !e.classList.contains('sr-only'))
        .map((e) => { const r = e.getBoundingClientRect(); return { t: (e.textContent || e.getAttribute('aria-label') || e.type || '').trim().slice(0, 28), tag: e.tagName.toLowerCase(), w: Math.round(r.width), h: Math.round(r.height) }; })
        .filter((x) => x.h > 0 && (x.h < 44 || x.w < 44)));
      audit.push({ role, path, count: small.length, sample: small.slice(0, 5) });
      await page.screenshot({ path: `${out}/ar390-${role}-${path.replace(/\W+/g, '_')}.png` });
    }
    await ctx.close();
  }
  for (const a of audit) console.log(`${a.role} ${a.path} small-targets=${a.count} ${JSON.stringify(a.sample)}`);
  console.log('SHOTS DONE');
} finally { await browser.close(); }
