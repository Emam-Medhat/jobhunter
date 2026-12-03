// Phase O browser E2E: read-only personal API (test DB only; curl against the served app).
import { chromium } from 'playwright-core';
import { execSync } from 'node:child_process';
import assert from 'node:assert/strict';

const base = process.env.E2E_BASE || 'http://127.0.0.1:8765';
const shots = process.env.SHOTS || '/tmp';
const browser = await chromium.launch({ executablePath: process.env.CHROME || '/usr/bin/google-chrome', args: ['--no-sandbox'] });
let n = 0;
const step = async (name, fn) => { await fn(); n++; console.log('PASS', name); };
const page = await browser.newPage({ viewport: { width: 1280, height: 1000 } });
const errors = [];
page.on('pageerror', e => errors.push(String(e)));
const api = (token) => {
  const auth = token ? `-H "Authorization: Bearer ${token}"` : '';
  return execSync(`curl -s -w "\\n%{http_code}" ${auth} -H "Accept: application/json" ${base}/api/me`, { shell: '/bin/bash' }).toString();
};
try {
  await page.goto(base + '/login');
  await page.fill('input[type=email]', 'e2e-candidate@example.test');
  await page.fill('input[type=password]', 'E2e-fixture-pass-1');
  await Promise.all([page.waitForURL(u => !u.pathname.includes('login')), page.click('button[type=submit]')]);

  await step('API tokens page renders and is linked from the nav', async () => {
    await page.goto(base + '/settings/api');
    await page.waitForSelector('[data-testid="create-token"]');
    const nav = await page.textContent('.sidebar nav');
    assert.ok(nav.includes('API tokens'));
  });

  let token;
  await step('create a token; the plaintext is shown once', async () => {
    await page.fill('[data-testid="token-name"]', 'e2e script');
    await page.click('[data-testid="create-token"]');
    await page.waitForSelector('[data-testid="plain-token"]');
    token = (await page.textContent('[data-testid="plain-token"]')).trim();
    assert.ok(token.includes('|'), 'sanctum token shape');
    await page.waitForSelector('[data-testid="token-list"] article');
    await page.screenshot({ path: shots + '/pO-token.png' });
  });

  await step('the token reads /api/me; without it the API refuses', async () => {
    const ok = api(token).trim().split('\n');
    assert.equal(ok.pop(), '200');
    const me = JSON.parse(ok.join('\n'));
    assert.equal(me.email, 'e2e-candidate@example.test');
    const denied = api('').trim().split('\n');
    assert.equal(denied.pop(), '401');
  });

  await step('revoke cuts access immediately', async () => {
    await page.click('[data-testid^="revoke-"]');
    await page.waitForSelector('[data-testid="no-tokens"]');
    const denied = api(token).trim().split('\n');
    assert.equal(denied.pop(), '401');
  });

  assert.deepEqual(errors, []);
  console.log('phaseo: read-only API e2e done (' + n + ' steps)');
} finally {
  await browser.close();
}
