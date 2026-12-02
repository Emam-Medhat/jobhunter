// Phase I browser E2E (fixture subscription/invoice, test DB only; no payment provider is involved anywhere).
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
try {
  await login(page, 'e2e-candidate@example.test');

  await step('candidate sees their pro plan, unset price and their invoice', async () => {
    await page.goto(base + '/plan');
    await page.waitForSelector('[data-testid=my-plan]');
    assert.match(await page.getByTestId('my-plan').innerText(), /Pro/);
    assert.match(await page.getByTestId('my-plan').innerText(), /Prices are not decided yet; nothing is charged/);
    assert.match(await page.getByTestId('my-invoices').innerText(), /INV-\d{4}-\d{4}/);
    assert.match(await page.getByTestId('my-invoices').innerText(), /not set/);
    await page.screenshot({ path: shots + '/pI-my-plan.png', fullPage: true });
    // Item 2/3: every plan listed with limits, plus the rights and trial-credits notice.
    const cmp = await page.getByTestId('plan-comparison').innerText();
    assert.match(cmp, /Free/); assert.match(cmp, /Pro/); assert.match(cmp, /Premium/);
    const rights = await page.getByTestId('plan-rights').innerText();
    assert.match(rights, /Nothing is charged/); assert.match(rights, /trial\/test credits/);
  });

  await step('candidates are refused from plans and invoices admin pages', async () => {
    assert.equal((await page.goto(base + '/admin/plans')).status(), 403);
    assert.equal((await page.goto(base + '/admin/invoices')).status(), 403);
  });
  await page.context().clearCookies();

  await login(page, 'e2e-admin@example.test');
  await step('admin sees the catalogue with unset prices and the subscription', async () => {
    await page.goto(base + '/admin/plans');
    await page.waitForSelector('[data-testid=plan-catalogue]');
    const t = await page.getByTestId('plan-catalogue').innerText();
    assert.match(t, /Free/); assert.match(t, /Pro/); assert.match(t, /Premium/);
    assert.ok(!(await page.getByTestId('plan-catalogue').innerText()).match(/\$\d/), 'no price anywhere');
    assert.match(await page.getByTestId('subscription-list').innerText(), /e2e-candidate@example\.test/);
    await page.screenshot({ path: shots + '/pI-admin-plans.png', fullPage: true });
  });

  await step('admin invoices page lists the fixture invoice with an empty amount', async () => {
    await page.goto(base + '/admin/invoices');
    await page.waitForSelector('[data-testid=invoice-list]');
    assert.match(await page.getByTestId('invoice-list').innerText(), /INV-\d{4}-\d{4}/);
    assert.match(await page.getByTestId('invoice-list').innerText(), /not set/);
    await page.screenshot({ path: shots + '/pI-admin-invoices.png', fullPage: true });
  });

  await step('billing pages fit a phone screen', async () => {
    await page.setViewportSize({ width: 390, height: 844 });
    for (const p of ['/admin/plans', '/admin/invoices']) {
      await page.goto(base + p);
      await page.waitForSelector('h1');
      const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
      assert.ok(overflow <= 1, `${p} overflows by ${overflow}px`);
    }
  });

  assert.deepEqual(errors, [], 'no JS errors: ' + errors.join(' | '));
  console.log(`OK phasei (${n} steps)`);
} finally {
  await browser.close();
}
