// Phase P3 browser E2E: LinkedIn-style public profile - editor, visibility toggle, public page (test DB only).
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
const overflow = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
// Status checks go through the request API, not the page: a browser serves a cached 404 for a link that has
// just been switched back on, which is not what this step is testing.
const status = async (ctx, path) => (await ctx.request.get(base + path)).status();
const save = async (page) => {
  // Clear the previous "saved" marker first: otherwise this waits on a leftover from the last save.
  await page.evaluate(() => document.querySelector('[data-testid="profile-saved"]')?.remove());
  await page.click('form.pf-main button[type=submit]');
  await page.waitForSelector('[data-testid="profile-saved"]');
};

const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));

try {
  await login(page, 'e2e-candidate@example.test');

  await step('editor shows the public profile section with the current link', async () => {
    await page.goto(base + '/profile');
    await page.waitForSelector('[data-testid="public-toggle"]');
    assert.equal(await page.isChecked('[data-testid="public-toggle"]'), true);
    const url = await page.textContent('[data-testid="public-url"]');
    assert.ok(url.includes('/p/e2e-candidate'), 'public url was ' + url);
    await page.screenshot({ path: shots + '/p3-profile-light.png', fullPage: false });
  });

  await step('the public page renders every section for a signed-out visitor', async () => {
    const anon = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
    const v = await anon.newPage();
    const res = await v.goto(base + '/p/e2e-candidate');
    assert.equal(res.status(), 200);
    const text = await v.textContent('.pp-card');
    for (const needle of ['E2E Candidate', 'Backend engineer', 'Nile Robotics', 'Delta Soft', 'Mansoura University',
      'Global Job Hunter', 'AWS Cloud Practitioner', 'Laravel', 'About']) {
      assert.ok(text.includes(needle), 'missing on public page: ' + needle);
    }
    const html = await v.content();
    for (const secret of ['e2e-candidate@example.test', 'E2e-fixture-pass-1', '+20']) {
      assert.ok(!html.includes(secret), 'private value leaked: ' + secret);
    }
    assert.ok(html.includes('noindex'), 'public page must not be indexed');
    await v.screenshot({ path: shots + '/p3-public-light.png', fullPage: false });
    await anon.close();
  });

  await step('a private profile is a plain 404', async () => {
    const anon = await browser.newContext();
    const v = await anon.newPage();
    assert.equal(await status(anon, '/p/e2e-private'), 404);
    await anon.close();
  });

  await step('turning visibility off kills the link, turning it on brings it back', async () => {
    const anon = await browser.newContext();
    const v = await anon.newPage();

    await page.goto(base + '/profile');
    await page.waitForSelector('[data-testid="public-toggle"]');
    await page.uncheck('[data-testid="public-toggle"]');
    await page.waitForSelector('[data-testid="public-off"]');
    await save(page);
    assert.equal(await status(anon, '/p/e2e-candidate'), 404);

    await page.check('[data-testid="public-toggle"]');
    await page.waitForSelector('[data-testid="public-on"]');
    await save(page);
    assert.ok((await page.textContent('[data-testid="public-url"]')).includes('/p/e2e-candidate'));
    assert.equal(await status(anon, '/p/e2e-candidate'), 200);
    await anon.close();
  });

  await step('a chosen slug is used, and the old one stops working', async () => {
    await page.goto(base + '/profile');
    await page.waitForSelector('[data-testid="slug-input"]');
    await page.fill('[data-testid="slug-input"]', 'e2e-candidate-cv');
    await save(page);
    const anon = await browser.newContext();
    const v = await anon.newPage();
    assert.equal(await status(anon, '/p/e2e-candidate-cv'), 200);
    assert.equal(await status(anon, '/p/e2e-candidate'), 404);
    await v.goto(base + '/p/e2e-candidate-cv');
    await v.screenshot({ path: shots + '/p3-public-slug.png', fullPage: false });
    await anon.close();

    // Back to the seeded slug so a rerun of this script starts from the same place.
    await page.goto(base + '/profile');
    await page.waitForSelector('[data-testid="slug-input"]');
    await page.fill('[data-testid="slug-input"]', 'e2e-candidate');
    await save(page);
  });

  await step('the public page is responsive and has no horizontal overflow', async () => {
    const anon = await browser.newContext({ viewport: { width: 390, height: 844 } });
    const v = await anon.newPage();
    await v.goto(base + '/p/e2e-candidate');
    await v.waitForSelector('.pp-card');
    const ov = await overflow(v);
    assert.ok(ov <= 1, 'public mobile overflow ' + ov);
    await v.screenshot({ path: shots + '/p3-public-mobile.png', fullPage: false });
    await anon.close();

    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/profile');
    await page.waitForSelector('[data-testid="public-toggle"]');
    const ovp = await overflow(page);
    assert.ok(ovp <= 1, 'editor mobile overflow ' + ovp);
    await page.screenshot({ path: shots + '/p3-profile-mobile.png', fullPage: false });
    await page.setViewportSize({ width: 1440, height: 1000 });
  });

  await step('dark mode reaches the public page through the system preference', async () => {
    const anon = await browser.newContext({ viewport: { width: 1440, height: 1000 }, colorScheme: 'dark' });
    const v = await anon.newPage();
    await v.goto(base + '/p/e2e-candidate');
    await v.waitForSelector('.pp-card');
    const bg = await v.evaluate(() => getComputedStyle(document.body).backgroundColor);
    assert.equal(bg, 'rgb(12, 12, 26)');
    const card = await v.evaluate(() => getComputedStyle(document.querySelector('.pp-card')).backgroundColor);
    assert.equal(card, 'rgb(22, 23, 43)');
    await v.screenshot({ path: shots + '/p3-public-dark.png', fullPage: false });
    await anon.close();
  });

  await step('the editor renders in dark mode too', async () => {
    const anon = await browser.newContext({ viewport: { width: 1440, height: 1000 }, colorScheme: 'dark' });
    const v = await anon.newPage();
    await login(v, 'e2e-candidate@example.test');
    await v.goto(base + '/profile');
    await v.waitForSelector('[data-testid="public-toggle"]');
    const bg = await v.evaluate(() => getComputedStyle(document.body).backgroundColor);
    assert.equal(bg, 'rgb(12, 12, 26)');
    await v.screenshot({ path: shots + '/p3-profile-dark.png', fullPage: false });
    await anon.close();
  });

  await step('no uncaught page errors', async () => {
    assert.deepEqual(errors, []);
  });

  console.log('phasep3 e2e passed:', n, 'steps');
} finally {
  await browser.close();
}
