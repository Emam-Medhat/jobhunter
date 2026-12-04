// Visual QA sweep (test DB only): every page, at 1440 and 390, in English and Arabic.
// It does not judge taste - it flags measurable problems: horizontal overflow, clipped
// text, and Latin-script text left on an Arabic page. Screenshots are saved for anything flagged.
import { chromium } from 'playwright-core';
import fs from 'node:fs';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const out = process.env.QA_OUT || '/tmp/qa';
fs.mkdirSync(out, { recursive: true });
const sizes = [{ w: 1440, h: 900 }, { w: 390, h: 844 }];
const report = [];

const probe = () => {
  const w = window.innerWidth;
  const overflow = [];
  document.querySelectorAll('body *').forEach((el) => {
    if (el.closest('.sidebar') || el.closest('.scrim') || el.closest('.skip-link')) return;
    const r = el.getBoundingClientRect();
    if (r.width < 1 || r.height < 1) return;
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none' || cs.position === 'fixed') return;
    let scrollable = false;
    for (let a = el.parentElement; a && a !== document.body; a = a.parentElement) {
      const acs = getComputedStyle(a);
      if (['auto', 'scroll'].includes(acs.overflowX) && a.scrollWidth > a.clientWidth) { scrollable = true; break; }
    }
    if (scrollable) return;
    if (r.right > w + 1 || r.left < -1) {
      overflow.push({
        tag: el.tagName.toLowerCase(), testid: el.dataset.testid || '',
        cls: String(el.className || '').slice(0, 50),
        right: Math.round(r.right), left: Math.round(r.left),
        text: (el.textContent || '').trim().replace(/\s+/g, ' ').slice(0, 45),
      });
    }
  });

  const clipped = [];
  document.querySelectorAll('h1,h2,h3,td,th,button,a,span,strong,small,label,p,option').forEach((el) => {
    if (el.children.length) return;
    if (el.closest('.sidebar') || el.closest('.scrim')) return;
    if (el.classList.contains('sr-only')) return; // visually hidden by design
    if (el.clientWidth > 0 && el.scrollWidth > el.clientWidth + 2) {
      clipped.push({ tag: el.tagName.toLowerCase(), testid: el.dataset.testid || '', cw: el.clientWidth, sw: el.scrollWidth, text: (el.textContent || '').trim().slice(0, 45) });
    }
  });

  const latin = [];
  const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
  const arabic = /[\u0600-\u06FF]/;
  const skip = ['Global Job Hunter', 'GlobalJobHunter'];
  let n;
  while ((n = walker.nextNode())) {
    const t = (n.textContent || '').trim();
    if (t.length < 4 || arabic.test(t)) continue;
    if (!/[A-Za-z]{3,}/.test(t)) continue;
    if (/^[\w.+-]+@[\w.-]+$/.test(t) || /^https?:/.test(t)) continue;
    if (skip.some((s) => t.includes(s))) continue;
    const el = n.parentElement;
    if (!el || el.closest('.sidebar') || el.closest('.scrim') || el.closest('code') || el.closest('pre')) continue;
    if (el.dataset && el.dataset.noQa) continue;
    const cs = getComputedStyle(el);
    if (cs.visibility === 'hidden' || cs.display === 'none') continue;
    latin.push({ tag: el.tagName.toLowerCase(), testid: el.dataset.testid || '', text: t.slice(0, 60) });
  }

  return { docW: document.documentElement.scrollWidth, w, overflow: overflow.slice(0, 6), overflowCount: overflow.length, clipped: clipped.slice(0, 6), clippedCount: clipped.length, latin: latin.slice(0, 8), latinCount: latin.length };
};

async function sweep(page, lang, pages, shotsAlways = []) {
  for (const size of sizes) {
    await page.setViewportSize({ width: size.w, height: size.h });
    for (const [name, path] of pages) {
      const row = { lang, width: size.w, name, path };
      try {
        const res = await page.goto(base + path, { waitUntil: 'domcontentloaded', timeout: 20000 });
        await page.waitForTimeout(250);
        row.status = res ? res.status() : 0;
        row.url = new URL(page.url()).pathname;
        const p = await page.evaluate(probe);
        row.docW = p.docW;
        row.overflow = p.overflow;
        row.overflowCount = p.overflowCount;
        row.clipped = p.clipped;
        row.clippedCount = p.clippedCount;
        row.latin = lang === 'ar' ? p.latin : [];
        row.latinCount = lang === 'ar' ? p.latinCount : 0;
        const flagged = row.overflowCount > 0 || row.clippedCount > 0 || (lang === 'ar' && row.latinCount > 0) || row.status >= 400;
        if (flagged || shotsAlways.includes(name)) {
          const file = `${out}/${lang}-${size.w}-${name}.png`;
          await page.screenshot({ path: file, fullPage: false });
          row.shot = file;
        }
      } catch (e) {
        row.error = String(e).slice(0, 120);
      }
      report.push(row);
      fs.writeFileSync(`${out}/report.json`, JSON.stringify(report, null, 1));
    }
  }
}

const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL((u) => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};

const setLang = async (page, code) => {
  await page.setViewportSize({ width: 1440, height: 900 });   // the sidebar is off-canvas on mobile
  await page.goto(base + '/dashboard');
  await page.click(`[data-testid=lang-${code}]`);
  await page.waitForTimeout(400);
};

// Guests have no sidebar, so the switch lives on the auth card itself.
const setLangGuest = async (page, code) => {
  await page.goto(base + '/login');
  await page.click(`[data-testid=lang-${code}]`);
  await page.waitForTimeout(400);
};

const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
try {
  // Guest pages, no session.
  {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    for (const lang of ['en', 'ar']) {
      if (lang === 'ar') await setLangGuest(page, 'ar');
      await sweep(page, lang, [['home', '/'], ['login', '/login'], ['register', '/register']], ['home', 'login']);
    }
    await ctx.close();
  }

  // Candidate pages.
  {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await login(page, 'e2e-candidate@example.test');
    await page.goto(base + '/jobs');
    const jobHref = await page.locator('a[href*="/jobs/"]').first().getAttribute('href').catch(() => null);
    await page.goto(base + '/companies');
    const coHref = await page.locator('a[href*="/companies/"]').first().getAttribute('href').catch(() => null);
    const pages = [
      ['dashboard', '/dashboard'], ['jobs', '/jobs'], ['feed', '/feed'], ['connections', '/connections'],
      ['notifications', '/notifications'], ['matches', '/matches'], ['saved-searches', '/saved-searches'],
      ['applications', '/applications'], ['messages', '/messages'], ['companies', '/companies'],
      ['market', '/market'], ['cvs', '/cvs'], ['profile', '/profile'], ['people', '/people'],
      ['my-plan', '/plan'], ['settings-security', '/settings/security'], ['settings-notifications', '/settings/notifications'],
      ['settings-privacy', '/settings/privacy'], ['settings-appearance', '/settings/appearance'],
      ['settings-api', '/settings/api'], ['settings-blocked', '/settings/blocked'],
      ['public-profile', '/p/e2e-candidate'],
    ];
    if (jobHref) pages.push(['job-show', jobHref.startsWith('http') ? jobHref.replace(base, '') : jobHref]);
    if (coHref) pages.push(['company-show', coHref.startsWith('http') ? coHref.replace(base, '') : coHref]);
    for (const lang of ['en', 'ar']) {
      if (lang === 'ar') await setLang(page, 'ar');
      await sweep(page, lang, pages, ['dashboard', 'jobs']);
    }
    await ctx.close();
  }

  // Staff pages, plus the employer pages the staff fixture also owns.
  {
    const ctx = await browser.newContext();
    const page = await ctx.newPage();
    await login(page, 'e2e-admin@example.test');
    await page.goto(base + '/admin/users');
    const userHref = await page.locator('[data-testid^="user-link-"]').first().getAttribute('href').catch(() => null);
    const pages = [
      ['admin-overview', '/admin'], ['admin-analytics', '/admin/analytics'], ['admin-users', '/admin/users'],
      ['admin-sources', '/admin/sources'], ['admin-credentials', '/admin/credentials'], ['admin-settings', '/admin/settings'],
      ['admin-merges', '/admin/merges'], ['admin-job-intelligence', '/admin/job-intelligence'],
      ['admin-ai-usage', '/admin/ai-usage'], ['admin-company-reviews', '/admin/company-reviews'],
      ['admin-verifications', '/admin/verifications'], ['admin-audit', '/admin/audit-logs'],
      ['admin-health', '/admin/health'], ['admin-queue', '/admin/queue'], ['admin-scheduler', '/admin/scheduler'],
      ['admin-failed-jobs', '/admin/failed-jobs'], ['admin-source-health', '/admin/source-health'],
      ['admin-usage', '/admin/usage'], ['admin-plans', '/admin/plans'], ['admin-invoices', '/admin/invoices'],
      ['admin-moderation', '/admin/moderation'],
      ['employer-dashboard', '/employer'], ['employer-jobs', '/employer/jobs'],
      ['employer-company', '/employer/company'], ['employer-candidates', '/employer/candidates'],
    ];
    if (userHref) pages.push(['admin-user-detail', userHref.startsWith('http') ? userHref.replace(base, '') : userHref]);
    for (const lang of ['en', 'ar']) {
      if (lang === 'ar') await setLang(page, 'ar');
      await sweep(page, lang, pages, ['admin-overview', 'admin-users']);
    }
    await ctx.close();
  }

  const flagged = report.filter((r) => r.error || r.status >= 400 || r.overflowCount > 0 || r.clippedCount > 0 || r.latinCount > 0);
  console.log(`pages checked: ${report.length}, flagged: ${flagged.length}`);
  for (const r of flagged) {
    console.log(`${r.lang}/${r.width} ${r.name} [${r.status ?? 'ERR'}] docW=${r.docW} overflow=${r.overflowCount ?? 0} clipped=${r.clippedCount ?? 0} latin=${r.latinCount ?? 0} ${r.error || ''}`);
  }
} finally {
  await browser.close();
}
