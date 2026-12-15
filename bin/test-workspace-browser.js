/* بررسی رابط در محیط آزمایشی مستقل؛ اطلاعات ورود از فایل محلی خوانده می‌شود. */
const { chromium } = require('playwright');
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
  try {
    await page.goto(base + '/login');
    await page.locator('#l-mobile').fill(fixture.mobile);
    await page.locator('#l-pass').fill(fixture.password);
    await page.locator('#form-login button[type=submit]').click();
    await page.waitForURL(u => !u.pathname.endsWith('/login'));
    const routes = ['/dashboard', '/projects', '/tasks', '/calendar', '/notes', '/colleagues', '/profile', '/tokens', '/docs', '/chat', '/support'];
    if (fixture.project) routes.push('/board?project=' + fixture.project, '/projects/' + fixture.project + '/workflow', '/projects/' + fixture.project + '/analytics');
    let checks = 0;
    for (const width of [390, 820, 1440]) {
      await page.setViewportSize({ width, height: 1000 });
      for (const route of routes) {
        const response = await page.goto(base + route);
        assert.equal(response.status(), 200, route);
        for (const theme of ['violet-light', 'violet-dark', 'green-light', 'green-dark', 'momentum-light', 'momentum-dark']) {
          await page.evaluate(value => {
            document.documentElement.dataset.theme = value;
            document.documentElement.dataset.mode = value.endsWith('light') ? 'light' : 'dark';
            document.dispatchEvent(new CustomEvent('tk:theme'));
          }, theme);
          assert(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth + 2), `${width} ${theme} ${route}: overflow`);
          checks++;
        }
      }
    }
    await page.goto(base + '/dashboard');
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
    for (const theme of ['violet-dark','violet-light','green-dark','green-light','momentum-dark','momentum-light']) {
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
