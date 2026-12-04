// Batch E2E (Phase C1 company page, Phase S feed/connections, Phase O email OTP) - test DB only.
import { chromium } from 'playwright-core';
import { fileURLToPath } from 'node:url';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const overflow = (page) => page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
const login = async (page, email) => {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', email);
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);
};
const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));

try {
  await login(page, 'e2e-candidate@example.test');

  await step('company page: header, tabs and real facts', async () => {
    await page.goto(base + '/companies?view=all&q=Marsa');
    await page.waitForSelector('article:has-text("Marsa Payments") h3 a');
    await page.click('article:has-text("Marsa Payments") h3 a');
    await page.waitForSelector('[data-testid=company-page]');
    const head = await page.textContent('.cp-identity');
    assert.ok(head.includes('Payments infrastructure for the Gulf'), 'tagline missing: ' + head);
    assert.ok(head.includes('software industry'), 'industry missing');
    for (const tab of ['home', 'about', 'posts', 'jobs', 'people']) {
      assert.equal(await page.locator(`[data-testid=tab-${tab}]`).count(), 1, 'missing tab ' + tab);
    }
    assert.equal(await page.locator('[data-testid=verified-badge]').count(), 0, 'unverified company must not show a badge');
    assert.equal(await page.locator('[data-testid=message-employer]').count(), 1, 'message the employer button missing for a signed-in candidate');
  });

  await step('company tabs switch and show real sections', async () => {
    await page.click('[data-testid=tab-about]');
    await page.waitForSelector('[data-testid=panel-about]');
    const about = await page.textContent('[data-testid=panel-about]');
    assert.ok(about.includes('We build payment rails'), 'about text missing');
    assert.ok(about.includes('Payments'), 'specialties missing');
    await page.click('[data-testid=tab-jobs]');
    await page.waitForSelector('[data-testid=panel-jobs]');
    assert.ok((await page.textContent('[data-testid=panel-jobs]')).includes('Senior Laravel Engineer'));
    await page.click('[data-testid=tab-posts]');
    await page.waitForSelector('[data-testid=panel-posts]');
    assert.ok((await page.textContent('[data-testid=panel-posts]')).includes('second engineering hub in Cairo'), 'company post missing');
    await page.screenshot({ path: shots + '/b1-company-posts.png', fullPage: false });
    await page.click('[data-testid=tab-people]');
    await page.waitForSelector('[data-testid=panel-people]');
    await page.screenshot({ path: shots + '/b1-company-light.png', fullPage: false });
  });

  await step('follow shows a real follower count', async () => {
    await page.click('[data-testid=tab-home]');
    await page.waitForSelector('[data-testid=follow-toggle]');
    // The seeded candidate may already follow this company, so flip whatever the state is and flip it back.
    const was = (await page.getAttribute('[data-testid=follow-toggle]', 'aria-pressed')) === 'true';
    const before = await page.textContent('[data-testid=follower-count]');
    await page.click('[data-testid=follow-toggle]');
    await page.waitForFunction((w) => document.querySelector('[data-testid=follow-toggle]').getAttribute('aria-pressed') === String(!w), was);
    const after = await page.textContent('[data-testid=follower-count]');
    assert.notEqual(before, after, 'follower count did not change: ' + before);
    await page.click('[data-testid=follow-toggle]');
    await page.waitForFunction((w) => document.querySelector('[data-testid=follow-toggle]').getAttribute('aria-pressed') === String(w), was);
  });

  await step('company page is responsive and dark mode uses our tokens', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    await page.goto(base + '/companies?view=all&q=Marsa');
    await page.click('article:has-text("Marsa Payments") h3 a');
    await page.waitForSelector('[data-testid=company-page]');
    const ov = await overflow(page);
    assert.ok(ov <= 1, 'company mobile overflow ' + ov);
    await page.screenshot({ path: shots + '/b1-company-mobile.png', fullPage: false });
    await page.setViewportSize({ width: 1440, height: 1000 });

    const dark = await browser.newContext({ viewport: { width: 1440, height: 1000 }, colorScheme: 'dark' });
    const d = await dark.newPage();
    await login(d, 'e2e-candidate@example.test');
    await d.goto(base + '/companies?view=all&q=Marsa');
    await d.click('article:has-text("Marsa Payments") h3 a');
    await d.waitForSelector('[data-testid=company-page]');
    const bg = await d.evaluate(() => getComputedStyle(document.body).backgroundColor);
    assert.equal(bg, 'rgb(12, 13, 17)');
    await d.screenshot({ path: shots + '/b1-company-dark.png', fullPage: false });
    await dark.close();
  });

  await step('feed: post, like and comment', async () => {
    await page.goto(base + '/feed');
    await page.waitForSelector('[data-testid=post-form]');
    await page.fill('[data-testid=post-body]', 'E2E post: looking for Laravel work in Cairo.');
    await page.click('[data-testid=post-submit]');
    await page.waitForSelector('[data-testid=feed-message]');
    const post = page.locator('[data-testid^=post-]').first();
    await post.waitFor();
    await page.waitForSelector('text=E2E post: looking for Laravel work in Cairo.');
    const likeBtn = page.locator('[data-testid^=like-]').first();
    await likeBtn.click();
    await page.waitForFunction(() => document.querySelector('[data-testid^=like-]').textContent.includes('Liked'));
    const commentInput = page.locator('[data-testid^=comment-input-]').first();
    await commentInput.fill('First comment');
    await commentInput.press('Enter');
    await page.waitForSelector('text=First comment');
    await page.screenshot({ path: shots + '/b1-feed-light.png', fullPage: false });
  });

  await step('feed: a post with an image renders the picture', async () => {
    await page.goto(base + '/feed');
    await page.waitForSelector('[data-testid=post-form]');
    await page.fill('[data-testid=post-body]', 'E2E post with a picture attached.');
    await page.setInputFiles('[data-testid=post-media-input]', fileURLToPath(new URL('./fixtures/media.png', import.meta.url)));
    await page.waitForSelector('[data-testid=post-media-chosen]');
    await page.click('[data-testid=post-submit]');
    await page.waitForSelector('[data-testid=post-image]');
    const box = await page.locator('[data-testid=post-image]').first().boundingBox();
    assert.ok(box && box.width > 100 && box.height > 50, 'image did not lay out: ' + JSON.stringify(box));
    const natural = await page.locator('[data-testid=post-image]').first().evaluate(img => ({ ok: img.complete && img.naturalWidth > 0 }));
    assert.ok(natural.ok, 'image failed to load from storage');
    await page.screenshot({ path: shots + '/b1-media-light.png', fullPage: false });
  });

  await step('a connections-only post is hidden from a stranger', async () => {
    const other = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const o = await other.newPage();
    await login(o, 'e2e-second@example.test');
    await o.goto(base + '/feed');
    await o.waitForSelector('[data-testid=feed-empty], [data-testid^=post-]');
    const body = await o.content();
    assert.ok(!body.includes('E2E post: looking for Laravel work in Cairo.'), 'stranger saw a connections-only post');
    await other.close();
  });

  await step('connect and accept, then the post becomes visible', async () => {
    const other = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const o = await other.newPage();
    await login(o, 'e2e-second@example.test');
    await o.goto(base + '/connections');
    await o.waitForSelector('[data-testid=people-search]');
    await o.fill('[data-testid=people-search]', 'E2E Candidate');
    await o.waitForSelector('[data-testid=people-results]');
    await o.locator('[data-testid^=connect-]').first().click();
    await o.waitForSelector('[data-testid=connections-message]');
    await other.close();

    await page.goto(base + '/connections');
    await page.waitForSelector('[data-testid=incoming-requests]');
    await page.locator('[data-testid^=accept-]').first().click();
    await page.waitForSelector('[data-testid=connections-message]');
    const conn = await page.textContent('[data-testid=my-connections]');
    assert.ok(conn.includes('Salma Farouk'), 'connection not listed: ' + conn);

    const other2 = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const o2 = await other2.newPage();
    await login(o2, 'e2e-second@example.test');
    await o2.goto(base + '/feed');
    await o2.waitForSelector('text=E2E post: looking for Laravel work in Cairo.');
    await other2.close();
  });

  await step('email OTP: turning it on sends the next sign-in to the code page', async () => {
    await page.goto(base + '/settings/security');
    await page.waitForSelector('[data-testid=otp-toggle]');
    await page.click('[data-testid=otp-toggle]');
    await page.waitForSelector('[data-testid=otp-on]');

    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const p2 = await ctx.newPage();
    await p2.goto(base + '/login');
    await p2.fill('input[type=email]', 'e2e-candidate@example.test');
    await p2.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([p2.waitForURL(u => u.pathname.includes('/login/otp')), p2.click('button[type=submit]')]);
    await p2.waitForSelector('[data-testid=otp-code]');
    assert.ok((await p2.content()).includes('6-digit code'), 'code page copy missing');
    await p2.screenshot({ path: shots + '/b1-otp-light.png', fullPage: false });
    await ctx.close();
  });

  await step('messages: the thread renders and a reply is sent', async () => {
    await page.goto(base + '/messages');
    await page.waitForSelector('[data-testid=inbox]');
    const thread = await page.textContent('[data-testid=thread]');
    assert.ok(thread.includes('I applied for the backend role'), 'first message missing');
    assert.ok(thread.includes('reviews applications on Sundays'), 'reply missing');
    await page.fill('[data-testid=msg-input]', 'Thank you, I will wait for Sunday.');
    await page.click('[data-testid=msg-send]');
    await page.waitForFunction(() => document.body.innerText.includes('Thank you, I will wait for Sunday.'));
    await page.screenshot({ path: shots + '/b1-messages.png', fullPage: false });
  });

  await step('moderation: staff hide a reported post', async () => {
    const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } });
    const admin = await ctx.newPage();
    await admin.goto(base + '/login');
    await admin.fill('input[type=email]', 'e2e-admin@example.test');
    await admin.fill('input[type=password]', 'E2e-fixture-pass-1');
    await Promise.all([admin.waitForURL(u => !u.pathname.includes('/login')), admin.click('button[type=submit]')]);
    await admin.goto(base + '/admin/moderation');
    await admin.waitForSelector('[data-testid=moderation]');
    const queue = await admin.textContent('[data-testid=moderation]');
    assert.ok(queue.includes('Looks like spam'), 'report reason missing: ' + queue.slice(0, 200));
    await admin.screenshot({ path: shots + '/b1-moderation-light.png', fullPage: false });
    await admin.click('[data-testid^=report-hide-]');
    await admin.waitForSelector('[data-testid=moderation-message]');
    const after = await admin.textContent('[data-testid=moderation-message]');
    assert.ok(after.includes('hidden'), 'hide confirmation missing: ' + after);
    await ctx.close();
  });

  await step('no uncaught page errors', async () => {
    assert.deepEqual(errors, []);
  });

  console.log('batch1 e2e passed:', n, 'steps');
} finally {
  await browser.close();
}
