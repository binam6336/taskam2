/* بررسی رابط در محیط آزمایشی مستقل؛ اطلاعات ورود از فایل محلی خوانده می‌شود. */
const { chromium, devices } = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const fixturePath = process.env.KARLIX_UI_FIXTURE;
assert(fixturePath, 'KARLIX_UI_FIXTURE must point to an isolated local test fixture');
const fixture = JSON.parse(fs.readFileSync(fixturePath, 'utf8'));
assert(fixture.testDatabase?.endsWith('_test'), 'Only isolated test databases are allowed');
const base = process.env.KARLIX_UI_URL || 'http://127.0.0.1:8098';
assert(['127.0.0.1', 'localhost'].includes(new URL(base).hostname), 'Local server required');

(async () => {
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH, headless: true });
  const context = await browser.newContext({ serviceWorkers: 'block' });
  const page = await context.newPage();
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));
  page.on('response', r => { if (r.status() >= 500) errors.push(`${r.status()} ${new URL(r.url()).pathname}`); });
  const login = async target => {
    await target.goto(base + '/login');
    await target.locator('#l-mobile').fill(fixture.mobile);
    await target.locator('#l-pass').fill(fixture.password);
    await target.locator('#form-login button[type=submit]').click();
    await target.waitForURL(u => !u.pathname.endsWith('/login'));
  };
  try {
    await login(page);
    const routes = ['/dashboard', '/projects', '/tasks', '/calendar', '/notes', '/colleagues', '/profile', '/tokens', '/docs', '/chat', '/support'];
    if (fixture.project) routes.push('/board?project=' + fixture.project, '/projects/' + fixture.project + '/workflow', '/projects/' + fixture.project + '/analytics');
    const sizes = [
      { width: 320, height: 568 }, { width: 390, height: 844 },
      { width: 667, height: 375 }, { width: 820, height: 1180 },
      { width: 1024, height: 600 }, { width: 1440, height: 720 },
      { width: 1920, height: 1080 },
    ];
    let checks = 0;
    for (const route of routes) {
      const response = await page.goto(base + route);
      assert.equal(response.status(), 200, route);
      for (const size of sizes) {
        await page.setViewportSize(size);
        for (const theme of ['violet-light', 'violet-dark']) {
          await page.evaluate(value => {
            document.documentElement.dataset.theme = value;
            document.documentElement.dataset.mode = value.endsWith('light') ? 'light' : 'dark';
            document.dispatchEvent(new CustomEvent('tk:theme'));
          }, theme);
          assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), `${size.width}×${size.height} ${theme} ${route}: overflow`);
          checks++;
        }
      }
    }
    await page.goto(base + '/chat');
    await page.locator('#contacts .contact').first().click();
    const composerFits = () => {
      const bottom = (visualViewport?.height || innerHeight) + (visualViewport?.offsetTop || 0);
      const form = document.querySelector('#chat-form');
      return form.getBoundingClientRect().bottom <= bottom - 1
        && [...form.children].every(el => {
          const box = el.getBoundingClientRect();
          return box.height >= 44 && box.left >= 0 && box.right <= innerWidth;
        });
    };
    for (const size of sizes) {
      await page.setViewportSize(size);
      assert(await page.evaluate(composerFits), `Chat composer fits ${size.width}×${size.height}`);
    }
    const touch = await browser.newContext({ ...devices['iPhone 13'], serviceWorkers: 'block' });
    try {
      const phone = await touch.newPage();
      await login(phone);
      await phone.goto(base + '/chat');
      await phone.locator('#contacts .contact').first().tap();
      const text = phone.locator('#chat-text');
      await text.waitFor();
      assert(!await text.evaluate(el => document.activeElement === el), 'Touch does not focus the editor when opening a conversation');
      await text.tap();
      await text.fill('نمونه\n'.repeat(20));
      // کوچک‌شدن فضای دید مثل باز شدن صفحه‌کلید، با ارتفاع ثابت سند.
      await phone.evaluate(() => {
        Object.defineProperty(visualViewport, 'height', { configurable: true, value: 370 });
        visualViewport.dispatchEvent(new Event('resize'));
      });
      assert(await phone.evaluate(composerFits), 'Composer, attachment and send fit above the simulated keyboard');
      await phone.locator('#chat-back').tap();
      assert(await phone.locator('#contacts').isVisible(), 'Touch back returns to the conversation list');
    } finally { await touch.close(); }
    console.log('PASS chat composer on seven layouts and simulated mobile keyboard');
    await page.goto(base + '/dashboard');
    assert(await page.locator('.dash-stats .st-label > i').evaluateAll(icons => icons.length === 4 && icons.every(icon => {
      const glyph = getComputedStyle(icon, '::before'), tile = icon.getBoundingClientRect();
      return glyph.maskImage !== 'none' && parseFloat(glyph.width) <= tile.width - 10;
    })), 'Dashboard glyphs have room inside their tiles');
    assert(await page.evaluate(() => {
      const mount = document.createElement('section');
      mount.id = 'workspace-chart-regression'; document.body.appendChild(mount);
      const options = { labels: ['a','b','c','d','e'], series: [{ name: 'sample', data: [0,4,null,2,6] }] };
      TK.charts.line(mount, { ...options, smooth: true });
      const smooth = mount.querySelectorAll('path[d*=" C"][stroke]').length === 2
        && mount.querySelectorAll('circle.pt').length === 4 && !mount.innerHTML.includes('NaN');
      TK.charts.line(mount, options);
      const defaultLine = mount.querySelectorAll('polyline').length === 2;
      mount.remove(); return smooth && defaultLine;
    }), 'Smooth chart preserves null gaps and data points; default charts remain linear');
    await page.emulateMedia({ reducedMotion: 'reduce' });
    for (const theme of ['violet-dark', 'violet-light']) {
      await page.evaluate(value => {
        document.documentElement.dataset.theme = value;
        document.documentElement.dataset.mode = value.endsWith('light') ? 'light' : 'dark';
      }, theme);
      const failures = await page.evaluate(() => {
        const canvas = document.createElement('canvas'), ctx = canvas.getContext('2d');
        canvas.width = canvas.height = 1;
        const rgba = color => { ctx.clearRect(0,0,1,1); ctx.fillStyle = color; ctx.fillRect(0,0,1,1); return [...ctx.getImageData(0,0,1,1).data].map((v,i) => i === 3 ? v/255 : v); };
        const background = el => {
          if (!el) return [255,255,255];
          const color = rgba(getComputedStyle(el).backgroundColor);
          if (color[3] === 1) return color.slice(0,3);
          return background(el.parentElement).map((v,i) => color[i]*color[3] + v*(1-color[3]));
        };
        const luminance = color => color.slice(0,3).map(v => { v /= 255; return v <= .04045 ? v/12.92 : ((v+.055)/1.055)**2.4; }).reduce((sum,v,i) => sum + v*[.2126,.7152,.0722][i], 0);
        return [...document.querySelectorAll('.dash-date,.ph-text p,.st-label,.st-value,.st-meta,.tb-h,.sb-lbl,.card-head h3,.dash-period-head h4,.tr-title,.tr-meta .chip-s')]
          .filter(el => el.offsetWidth && el.offsetHeight && el.textContent.trim()).flatMap(el => {
            const style = getComputedStyle(el), a = luminance(rgba(style.color)), b = luminance(background(el));
            const ratio = (Math.max(a,b)+.05)/(Math.min(a,b)+.05);
            const large = parseFloat(style.fontSize) >= 24 || (parseFloat(style.fontSize) >= 18.66 && parseInt(style.fontWeight) >= 700);
            return ratio + .03 < (large ? 3 : 4.5) ? [{ text: el.textContent.trim().slice(0,60), ratio }] : [];
          });
      });
      assert.deepEqual(failures, [], theme + ': key dashboard text contrast');
    }
    await page.setViewportSize({ width: 390, height: 900 });
    await page.locator('[data-sidebar]').click();
    assert(await page.locator('#sidebar').evaluate(el => el.classList.contains('open')), 'Mobile navigation opens');
    await page.locator('.overlay').click({ position: { x: 12, y: 300 } });
    assert(!await page.locator('#sidebar').evaluate(el => el.classList.contains('open')), 'Mobile navigation closes');
    await page.locator('.kx-workspace-nav a[href$="/projects"]').click();
    await page.waitForURL('**/projects');
    assert.equal(await page.locator('.kx-workspace-nav [aria-current="page"]').evaluate(el => el.href), base + '/projects', 'Active view follows navigation');
    assert.deepEqual(errors, [], 'No JavaScript or server errors');
    console.log(`PASS ${checks} page/viewport/theme combinations; mobile navigation, active view, JavaScript and server responses`);
  } finally {
    await browser.close();
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
