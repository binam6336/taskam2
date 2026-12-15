/* بررسی ورود، ویدیو و تحویل نسخهٔ تازه با کش فعال؛ بدون تغییر اطلاعات حساب‌ها. */
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const crypto = require('node:crypto');
const fs = require('node:fs');
const base = (process.env.KARLIX_UI_URL || 'http://localhost/karlix').replace(/\/$/, '');
assert(['localhost', '127.0.0.1'].includes(new URL(base).hostname), 'Local server required');

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, headless: true });
  const context = await browser.newContext({ viewport: { width: 1440, height: 1000 } });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  try {
    await page.goto(base + '/offline');
    await page.evaluate(async () => {
      const old = await caches.open('tk-static-regression-old');
      await old.put(new URL('assets/css/workspace.css?v=old', location.href), new Response('body { background: magenta }'));
    });
    await page.goto(base + '/login');
    await page.waitForFunction(() => !!navigator.serviceWorker.controller, null, { timeout: 20000 });
    assert(!(await page.evaluate(() => caches.keys())).includes('tk-static-regression-old'), 'Old worker cache removed');
    await page.reload();
    await page.waitForFunction(() => {
      const v = document.querySelector('video');
      return v && !v.paused && v.readyState >= 2 && v.currentTime > .2;
    }, null, { timeout: 20000 });
    const time = await page.locator('video').evaluate(v => v.currentTime);
    await page.waitForFunction(t => document.querySelector('video').currentTime > t + .5, time);
    assert(await page.locator('video').evaluate(v => v.muted && v.loop && v.playsInline && !v.error), 'Muted looping inline video');
    console.log('PASS video advances with an active service worker');
    const palette = await page.locator('link[href*="/css/palette.css"]').getAttribute('href');
    const source = fs.readFileSync('public/assets/css/palette.css');
    assert.equal(new URL(palette, base).searchParams.get('v'), crypto.createHash('sha256').update(source).digest('hex').slice(0, 16));
    assert.equal(await (await page.request.get(new URL(palette, base).href)).text(), source.toString());
    console.log('PASS current CSS content hash and old cache upgrade');
    for (const width of [390, 820, 1440]) {
      await page.setViewportSize({ width, height: 1000 });
      for (const mode of ['dark', 'light']) {
        await page.evaluate(mode => { document.documentElement.dataset.mode = mode; document.documentElement.dataset.theme = 'violet-' + mode; }, mode);
        await page.locator('#t-login').click();
        await page.locator('#l-mobile').fill('09123456789');
        await page.locator('#l-pass').fill('UiTest123');
        await page.locator('#form-login .pw-eye').click();
        assert.equal(await page.locator('#l-pass').getAttribute('type'), 'text');
        await page.locator('#form-login .pw-eye').click();
        assert.equal(await page.locator('#l-pass').getAttribute('type'), 'password');
        for (const id of ['l-mobile', 'l-pass']) {
          const box = await page.locator('#' + id).evaluate(el => {
            const s = getComputedStyle(el);
            return { top: s.borderTopWidth, bottom: s.borderBottomWidth, radius: parseFloat(s.borderRadius), height: el.getBoundingClientRect().height };
          });
          assert(box.top === box.bottom && box.radius >= 10 && box.height >= 44, 'Full input border and touch target');
        }
        await page.locator('#t-login').focus();
        await page.keyboard.press('ArrowLeft');
        assert(await page.locator('#form-register').isVisible(), 'Keyboard register tab');
        await page.keyboard.press('ArrowRight');
        assert(await page.locator('#form-login').isVisible(), 'Keyboard login tab');
        assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), 'No horizontal overflow');
      }
    }
    assert.deepEqual(errors, []);
    console.log('PASS login fields, password toggle, keyboard tabs, both modes at 390/820/1440');
  } finally { await browser.close(); }
})().catch(e => { console.error(e); process.exitCode = 1; });
