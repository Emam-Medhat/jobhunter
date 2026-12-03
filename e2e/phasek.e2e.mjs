// Phase K browser E2E: Global UX - dark mode, Arabic RTL, accessibility (test DB only).
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
const setPrefs = async (theme, locale) => {
  await page.goto(base + '/settings/appearance');
  await page.waitForSelector('[data-testid="ux-prefs"]');
  await page.selectOption('[data-testid="theme-select"]', theme);
  await page.selectOption('[data-testid="locale-select"]', locale);
  await page.click('[data-testid="ux-prefs"] button[type="submit"]');
  await page.waitForSelector('[data-testid="ux-prefs-message"]');
};
try {
  await login(page, 'e2e-candidate@example.test');

  await step('appearance page renders and is linked from the nav', async () => {
    await page.goto(base + '/settings/appearance');
    await page.waitForSelector('[data-testid="ux-prefs"]');
    const nav = await page.textContent('.sidebar nav');
    assert.ok(nav.includes('Appearance'));
  });

  await step('dark theme applies: attribute, computed background, persists across pages', async () => {
    await setPrefs('dark', 'en');
    await page.goto(base + '/dashboard');   // <html> data-theme updates on the next full render
    await page.waitForFunction(() => document.documentElement.getAttribute('data-theme') === 'dark');
    const bg = await page.evaluate(() => getComputedStyle(document.body).backgroundColor);
    assert.equal(bg, 'rgb(12, 12, 26)');
    await page.goto(base + '/jobs');
    await page.waitForFunction(() => document.documentElement.getAttribute('data-theme') === 'dark');
    await page.screenshot({ path: shots + '/pK-dark.png' });
  });

  await step('Arabic renders RTL with translated nav, no overflow desktop or mobile', async () => {
    await setPrefs('light', 'ar');
    await page.goto(base + '/dashboard');
    await page.waitForFunction(() => document.documentElement.dir === 'rtl' && document.documentElement.lang === 'ar');
    const nav = await page.textContent('.sidebar nav');
    assert.ok(nav.includes('الوظائف'));
    let ov = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    assert.ok(ov <= 1, 'RTL desktop overflow ' + ov);
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/jobs');
    await page.waitForSelector('article');
    ov = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    assert.ok(ov <= 1, 'RTL mobile overflow ' + ov);
    await page.screenshot({ path: shots + '/pK-rtl-mobile.png' });
    await page.setViewportSize({ width: 1280, height: 1000 });
  });

  await step('skip link is the first tab stop and aria-current marks the active nav item', async () => {
    await setPrefs('light', 'en');
    await page.goto(base + '/dashboard');
    await page.keyboard.press('Tab');
    const cls = await page.evaluate(() => document.activeElement.className);
    assert.ok(String(cls).includes('skip-link'));
    const current = await page.locator('.sidebar [aria-current="page"]').count();
    assert.equal(current, 1);
  });

  await step('dark + Arabic combined renders without overflow', async () => {
    await setPrefs('dark', 'ar');
    await page.goto(base + '/dashboard');
    await page.waitForFunction(() => document.documentElement.dir === 'rtl' && document.documentElement.getAttribute('data-theme') === 'dark');
    const ov = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
    assert.ok(ov <= 1, 'dark+RTL overflow ' + ov);
    await page.screenshot({ path: shots + '/pK-dark-rtl.png' });
  });

  assert.deepEqual(errors, []);
  console.log('phasek: Global UX e2e done (' + n + ' steps)');
} finally {
  // Restore defaults for the shared fixture user before other parts run.
  try { await setPrefs('light', 'en'); } catch {}
  await browser.close();
}
