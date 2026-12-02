const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const assert = require('assert');
const path = require('path');
const php = process.env.PHP_BIN || 'php';
const base = process.env.LARAVEL_TEST_URL || 'http://127.0.0.1:8094';
const root = path.join(__dirname, '..');
const driver = data => JSON.parse(execFileSync(php, [root + '/tests/workflow/audit-driver.php', JSON.stringify(data)]));
(async () => {
  const fixture = driver({ action: 'fixture' });
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox'] });
  let page;
  try {
    page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.locator('[name=mobile]').first().fill(fixture.users.actor.mobile);
    await page.locator('[name=password]').first().fill(fixture.users.actor.password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await page.waitForURL(url => !url.pathname.endsWith('/login'));
    await page.goto(base + '/projects');
    await page.locator(`a[href$="/projects/${fixture.projects.A}/workflow"]`).click();
    await page.locator('.wf-status-node').first().waitFor();
    const count = await page.locator('.wf-status-node').count();
    const transitions = await page.evaluate(() => TK.boot().roleWorkflow.draft.transitions);
    const settings = page.locator('[data-wf-role-settings]');
    await page.locator('[data-wf-add-status]').click();
    await settings.locator('[name=label]').fill('مسیر مستقل آزمایشی');
    await settings.locator('[name=independent]').check();
    await settings.locator('[value=save]').click();
    const row = page.locator('[data-wf-status-row]').filter({ hasText: 'مسیر مستقل آزمایشی' });
    await row.waitFor();
    const id = await row.getAttribute('data-wf-status-row');
    await row.locator('.wf-status-grip').focus();
    await page.keyboard.press('ArrowUp');
    await page.keyboard.press('ArrowUp');
    const order = await page.locator('[data-wf-status-row]').evaluateAll(rows => rows.map(row => row.dataset.wfStatusRow));
    assert(order.indexOf(id) < order.indexOf('done'), 'Independent status precedes the final reachable status');
    const positions = () => page.locator('.wf-status-node').evaluateAll(nodes => Object.fromEntries(nodes.map(node => [node.dataset.status, node.getAttribute('transform')])));
    const before = await positions();
    await page.locator('[data-wf-arrange-states]').click();
    assert.equal(await page.locator('.wf-status-node').count(), count + 1, 'No status removed');
    const boxes = await page.locator('.wf-status-node').evaluateAll(nodes => nodes.map(node => {
      const rect = node.querySelector('rect').getBoundingClientRect();
      return { id: node.dataset.status, left: rect.left, top: rect.top, right: rect.right, bottom: rect.bottom };
    }));
    for (let i = 0; i < boxes.length; i++) for (let j = i + 1; j < boxes.length; j++) {
      const a = boxes[i], b = boxes[j];
      assert(!(a.left < b.right - 1 && a.right > b.left + 1 && a.top < b.bottom - 1 && a.bottom > b.top + 1), `Overlapping statuses: ${a.id}, ${b.id}`);
    }
    const arranged = await positions();
    await page.locator('[data-wf-undo]').click();
    assert.deepEqual(await positions(), before, 'Undo restores all status coordinates');
    await page.locator('[data-wf-redo]').click();
    assert.deepEqual(await positions(), arranged, 'Redo preserves the independent status');
    await page.locator('[data-wf-role-publish]').click();
    await page.locator('[data-wf-role-release][open]').waitFor();
    const publication = page.waitForResponse(response => response.url().endsWith('/workflow/publish') && response.request().method() === 'POST');
    await page.locator('[data-wf-role-release-submit]').click();
    const response = await publication;
    assert.equal(response.status(), 200, await response.text());
    const saved = await response.json();
    assert.deepEqual(saved.data.active.transitions, transitions, 'Arrange preserves all transition settings');
    const independent = saved.data.active.statuses.find(status => status.id === id);
    assert(independent && independent.enabled && independent.independent, 'Independent data retained by backend');
    await page.locator('[data-wf-role-release][open]').waitFor({ state: 'hidden' });
    const persisted = await positions();
    await page.reload();
    await page.locator('.wf-status-node').first().waitFor();
    assert.deepEqual(await positions(), persisted, 'Reload retains every status');
    const boot = await page.evaluate(() => TK.boot().roleWorkflow);
    assert(boot.draft.statuses.find(status => status.id === id).independent);
    for (const width of [390, 820, 1440]) {
      await page.setViewportSize({ width, height: 1000 });
      await page.locator('[data-wf-role-zoom=fit]').click();
      assert.equal(await page.locator(`[data-status="${id}"]`).count(), 1);
    }
    assert.deepEqual(errors, []);
    console.log('PASS independent status before completion: arrange has no overlaps, no deletion, real Undo/Redo, AJAX publish, reload and three viewport sizes');
  } catch (error) {
    if (page) await page.screenshot({ path: '/tmp/kx-workflow-arrange-failure.png' });
    throw error;
  } finally {
    await browser.close();
    driver({ action: 'cleanup', users: fixture.users });
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
