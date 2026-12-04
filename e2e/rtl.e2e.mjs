// Arabic / RTL browser check (test DB only). Switches the language from the top bar, proves the document flips to RTL,
// that the sidebar lands on the right, that the main screens render Arabic, and switches back to English.
import { chromium } from 'playwright-core';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await step('English shell is left to right', async () => {
    assert.equal(await page.getAttribute('html', 'dir'), 'ltr');
    assert.match(await page.locator('.sidebar nav').innerText(), /Dashboard/);
  });

  await step('the top bar switcher flips the shell to Arabic RTL', async () => {
    await Promise.all([page.waitForLoadState('networkidle'), page.click('[data-testid=lang-ar]')]);
    await page.goto(base + '/dashboard');
    assert.equal(await page.getAttribute('html', 'dir'), 'rtl');
    const nav = await page.locator('.sidebar nav').innerText();
    assert.match(nav, /لوحة التحكم/);
    assert.match(nav, /الوظائف/);
  });

  await step('sidebar sits on the right and text aligns right', async () => {
    const box = await page.locator('.sidebar').boundingBox();
    const vw = page.viewportSize().width;
    assert.ok(box.x + box.width > vw - 5, `sidebar should hug the right edge, x=${box.x} width=${box.width}`);
    const align = await page.locator('.sidebar nav a').first().evaluate(el => getComputedStyle(el).direction);
    assert.equal(align, 'rtl');
    await page.screenshot({ path: shots + '/i18n-ar-dashboard.png' });
  });

  await step('main screens render Arabic with RTL', async () => {
    for (const [url, text] of [['/jobs', 'عرض الإعلان الأصلي'], ['/applications', 'طلبات التقديم'], ['/messages', 'لا محادثات بعد'], ['/feed', 'اكتب منشوراً'], ['/profile', 'حفظ الملف الشخصي']]) {
      await page.goto(base + url);
      assert.equal(await page.getAttribute('html', 'dir'), 'rtl');
      assert.ok((await page.content()).includes(text), `${url} should render ${text}`);
    }
    await page.goto(base + '/feed');
    await page.screenshot({ path: shots + '/i18n-ar-feed.png' });
  });

  await step('Arabic holds up on a phone width', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/dashboard');
    assert.equal(await page.getAttribute('html', 'dir'), 'rtl');
    await page.screenshot({ path: shots + '/i18n-ar-mobile.png' });
  });

  await step('switching back to English restores LTR', async () => {
    await page.setViewportSize({ width: 1280, height: 1000 });
    await page.goto(base + '/dashboard');
    await Promise.all([page.waitForLoadState('networkidle'), page.click('[data-testid=lang-en]')]);
    await page.goto(base + '/dashboard');
    assert.equal(await page.getAttribute('html', 'dir'), 'ltr');
    assert.match(await page.locator('.sidebar nav').innerText(), /Dashboard/);
  });

  assert.deepEqual(errors, []);
  console.log(`OK ${n} steps`);
} finally {
  await browser.close();
}
