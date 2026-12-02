const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const assert = require('assert');
const path = require('path');
const php = process.env.PHP_BIN || 'php', base = process.env.LARAVEL_TEST_URL || 'http://127.0.0.1:8094';
const driver = data => JSON.parse(execFileSync(php, [path.join(__dirname, '../tests/workflow/audit-driver.php'), JSON.stringify(data)]));
(async () => {
  const fixture = driver({ action: 'fixture' });
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox'] });
  let page;
  try {
    page = await browser.newPage({ viewport: { width: 1440, height: 1100 } });
    const errors = []; page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.locator('[name=mobile]').first().fill(fixture.users.actor.mobile);
    await page.locator('[name=password]').first().fill(fixture.users.actor.password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await page.waitForURL(url => !url.pathname.endsWith('/login'));
    await page.goto(base + '/projects/' + fixture.projects.A + '/workflow');
    const boot = await page.evaluate(() => TK.boot().roleWorkflow);
    const draft = structuredClone(boot.draft);
    for (const from of ['planning','todo','doing']) draft.transitions.push({from,to:'done',roles:['ceo'],...(from==='planning'?{routing:{source:'left',target:'right'}}:{})});
    // Historical coordinates produced by the previous shortest-path layout.
    const old = {planning:[654,70],todo:[444,70],doing:[234,70],review:[24,70],done:[444,182],cancelled:[339,306]};
    for(const status of draft.statuses) [status.x,status.y]=old[status.id];
    const seeded = await page.request.post(base+'/api/v1/projects/'+fixture.projects.A+'/workflow/publish',{headers:{Authorization:'Bearer '+fixture.users.actor.token},data:{revision:boot.revision,draft}});
    assert.equal(seeded.status(),200,await seeded.text());
    const canonical=(await seeded.json()).data.active;
    await page.reload(); await page.locator('.wf-status-node').first().waitFor();
    const positions = () => page.locator('.wf-status-node').evaluateAll(nodes=>Object.fromEntries(nodes.map(node=>[node.dataset.status,node.getAttribute('transform')])));
    const before = await positions(); await page.locator('[data-wf-arrange-states]').click();
    const arranged = await positions();
    const boxes = await page.locator('.wf-status-node').evaluateAll(nodes=>Object.fromEntries(nodes.map(node=>{const r=node.querySelector('rect').getBoundingClientRect();return [node.dataset.status,{x:r.x,y:r.y}];})));
    for (const id of ['planning','todo','doing','review']) { assert(Math.abs(boxes.done.y-boxes[id].y)<1,'Completion is on the main row');assert(boxes.done.x<boxes[id].x,'Completion follows all working stages'); }
    const direct = page.locator('[data-edge-kind=direct]'); assert.equal(await direct.count(),3);
    const ends = await direct.evaluateAll(paths=>paths.map(el=>{const p=el.getPointAtLength(el.getTotalLength());return [p.x,p.y];}));
    assert.equal(new Set(ends.map(point=>point.join(','))).size,3,'Completion arrows do not merge at a shared endpoint');
    assert.equal(await page.locator('.wf-direct-label:not([hidden])').count(),3);
    const hit = page.locator('[data-wf-edge="planning:done"]');await hit.scrollIntoViewIfNeeded();
    const point = await hit.evaluate(el=>{const p=el.getPointAtLength(el.getTotalLength()*.45).matrixTransform(el.getScreenCTM());return {x:p.x,y:p.y};});
    await page.mouse.click(point.x,point.y);
    const caption = await page.locator('[data-wf-edge-summary]').innerText();
    assert(caption.includes(boot.roles.ceo)&&caption.includes(draft.statuses.find(s=>s.id==='planning').label)&&caption.includes(draft.statuses.find(s=>s.id==='done').label));
    assert.equal(await page.locator('[data-status=planning].is-edge-source').count(),1);assert.equal(await page.locator('[data-status=done].is-edge-target').count(),1);
    await page.locator('[data-wf-undo]').click();assert.deepEqual(await positions(),before);await page.locator('[data-wf-redo]').click();assert.deepEqual(await positions(),arranged);
    await page.locator('[data-wf-role-publish]').click();await page.locator('[data-wf-role-release][open]').waitFor();
    const publication = page.waitForResponse(response=>response.url().endsWith('/workflow/publish')&&response.request().method()==='POST');await page.locator('[data-wf-role-release-submit]').click();
    const response=await publication;assert.equal(response.status(),200,await response.text());const saved=await response.json();
    const semantic=edges=>edges.map(({routing,...edge})=>edge);assert.deepEqual(semantic(saved.data.active.transitions),semantic(canonical.transitions),'Frontend layout does not change transitions or role permissions');
    assert.deepEqual(saved.data.active.permissions,canonical.permissions);
    assert(!saved.data.active.transitions.find(e=>e.from==='planning'&&e.to==='done').routing,'Auto-arrange refreshes visual routing while preserving transitions');
    await page.locator('[data-wf-role-release][open]').waitFor({state:'hidden'});const persisted=await positions();await page.reload();await page.locator('.wf-status-node').first().waitFor();assert.deepEqual(await positions(),persisted);
    for (const width of [390,820,1440]) for (const theme of ['violet-light','violet-dark']) {
      await page.setViewportSize({width,height:1100});await page.evaluate(theme=>{document.documentElement.dataset.theme=theme;document.documentElement.dataset.mode=theme.endsWith('light')?'light':'dark';},theme);
      await page.locator('[data-wf-role-zoom=fit]').click();assert.equal(await direct.count(),3);assert(await page.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
      await page.screenshot({path:`/tmp/kx-workflow-shortcuts-${width}-${theme}.png`,animations:'disabled'});
    }
    assert.deepEqual(errors,[]);console.log('PASS sequential + restricted direct completion: aligned terminal, separate arrows, source/target/role highlighting, Undo/Redo, AJAX/reload, six viewport/theme combinations and unchanged backend rules');
  } catch(error) { if(page) await page.screenshot({path:'/tmp/kx-workflow-shortcuts-failure.png'}); throw error; }
  finally { await browser.close();driver({action:'cleanup',users:fixture.users}); }
})().catch(error=>{console.error(error);process.exitCode=1;});
