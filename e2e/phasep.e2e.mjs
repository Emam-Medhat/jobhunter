// Phase P browser E2E: keyless registry columns render as official links (test DB fixtures only, no HTTP to registries).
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

  await step('the registry-imported fixture company shows the official Bronnoysund link', async () => {
    await page.goto(base + '/companies?view=all&q=Fjordline');
    await page.waitForSelector('a:has-text("Fjordline Shipping ASA")');
    await Promise.all([page.waitForNavigation(), page.click('a:has-text("Fjordline Shipping ASA")')]);
    await page.waitForSelector('text=Brønnøysund 123456785');
    const href = await page.getAttribute('a:has-text("Brønnøysund 123456785")', 'href');
    assert.equal(href, 'https://virksomhet.brreg.no/nb/oppslag/enheter/123456785');
    const honesty = await page.textContent('[data-testid="company-honesty"]');
    assert.ok(honesty.includes('authoritative record'));
    await page.screenshot({ path: shots + '/pP-registry-links.png' });
  });

  await step('the older EDGAR fixture link still renders (regression)', async () => {
    await page.goto(base + '/companies?view=all&q=Capitol');
    await page.waitForSelector('a:has-text("Capitol Data Corp")');
    await Promise.all([page.waitForNavigation(), page.click('a:has-text("Capitol Data Corp")')]);
    await page.waitForSelector('text=SEC EDGAR CIK 7777777');
  });

  await step('no horizontal overflow on the company page', async () => {
    for (const w of [1280, 768, 390]) {
      await page.setViewportSize({ width: w, height: 1000 });
      const ov = await page.evaluate(() => document.documentElement.scrollWidth - document.documentElement.clientWidth);
      assert.equal(ov, 0, 'overflow at width ' + w);
    }
  });

  assert.deepEqual(errors, []);
  console.log('phasep: keyless registries e2e done (' + n + ' steps)');
} finally {
  await browser.close();
}
