const { chromium } = require('playwright');
const { execFileSync } = require('child_process');
const assert = require('assert');
const path = require('path');
const php = process.env.PHP_BIN || 'php';
const base = process.env.LARAVEL_TEST_URL || 'http://127.0.0.1:8094';
const driver = data => JSON.parse(execFileSync(php, [path.join(__dirname, '../tests/workflow/audit-driver.php'), JSON.stringify(data)]));
(async () => {
  const fixture = driver({ action: 'fixture' });
  const browser = await chromium.launch({ executablePath: process.env.CHROMIUM_PATH || '/usr/bin/chromium', args: ['--no-sandbox'] });
  try {
    const page = await browser.newPage({ viewport: { width: 1440, height: 1000 } });
    const errors = [];
    page.on('pageerror', error => errors.push(error.message));
    await page.goto(base + '/login');
    await page.locator('[name=mobile]').first().fill(fixture.users.actor.mobile);
    await page.locator('[name=password]').first().fill(fixture.users.actor.password);
    await page.locator('form[action$="/login"] button[type=submit]').click();
    await page.waitForURL(url => !url.pathname.endsWith('/login'));
    const originalSnapshots = driver({ action: 'legacy_workflow_snapshots', users: fixture.users, tasks: fixture.tasks });
    for (const project of ['A', 'B', 'old', 'overflow']) {
      const response = await page.goto(base + '/board?project=' + fixture.projects[project]);
      console.log('Kanban ' + project + ': HTTP ' + response.status());
      assert.equal(response.status(), 200, 'Kanban HTML must render for ' + project);
      await page.locator('#kb-board').waitFor();
      assert(await page.locator('.kb-col').count() >= 3);
      assert(await page.locator('.kb-card').count() > 0);
      assert.equal(await page.locator('#kb-board').getAttribute('data-project'), fixture.projects[project]);
    }
    for (const project of ['A','B','old','overflow']) {
      const taskResponse=await page.request.get(base+'/tasks/'+fixture.tasks[project],{headers:{Accept:'application/json'}});
      assert.equal(taskResponse.status(),200,'Task detail remains available');
      const api=await page.request.post(base+'/api/v1/tasks/show',{data:{id:fixture.tasks[project]},headers:{Authorization:'Bearer '+fixture.users.actor.token}});
      assert.equal(api.status(),200,'Public task API remains available');
      const body=await api.json();
      if(['A','B'].includes(project))assert.equal(body.data.workflow,null,'Old snapshot is inactive in role-based workflow');
      else assert(body.data.workflow&&body.data.workflow.stage==='supervisor','Legacy project retains snapshot display');
      const boardApi=await page.request.get(base+'/api/v1/board/list?project_id='+fixture.projects[project],{headers:{Authorization:'Bearer '+fixture.users.actor.token}});assert.equal(boardApi.status(),200,'Board API remains available');
      const archive=await page.request.get(base+'/board/archive?project='+fixture.projects[project],{headers:{Accept:'application/json'}});assert.equal(archive.status(),200,'Archive can read historical graph snapshots');
    }
    const list=await page.request.post(base+'/api/v1/tasks/list',{data:{count:100,page:1},headers:{Authorization:'Bearer '+fixture.users.actor.token}});assert.equal(list.status(),200,'Task list can include retained historical snapshots');
    assert.deepEqual(driver({action:'workflow_snapshots',tasks:Object.keys(originalSnapshots)}),originalSnapshots,'Read paths preserve original stored history byte for byte');
    assert.deepEqual(errors, []);
    console.log('PASS Kanban HTML for role-based and legacy projects, creator/member roles, cards and frontend initialization');
  } finally {
    await browser.close();
    driver({ action: 'cleanup', users: fixture.users });
  }
})().catch(error => { console.error(error); process.exitCode = 1; });
