/* تست واقعی صفحهٔ پروژه‌ها، طراح مسیر و اقدام هر نقش در مرورگر محلی. */
const { chromium } = require('playwright'), { execFileSync, execFile } = require('child_process'), { promisify } = require('util'), path = require('path'), assert = require('assert');
const base = process.env.LARAVEL_TEST_URL || 'http://127.0.0.1:8082', php = process.env.PHP_BIN || 'php';
const driver = data => JSON.parse(execFileSync(php,[path.join(__dirname,'../tests/workflow/local-driver.php'),JSON.stringify(data)]).toString());
const fixture = driver({action:'fixture'}), state = pid => driver({action:'task',pid});
(async () => {
 let browser; const pages={}, errors=[];
 try {
  browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH || '/usr/bin/chromium',args:['--no-sandbox']});

  for (const role of Object.keys(fixture.users)) {
   const c=await browser.newContext({serviceWorkers:'block',viewport:{width:1440,height:1080}}),p=await c.newPage(),u=fixture.users[role]; pages[role]=p;
   p.on('pageerror',e=>errors.push(role+': '+e.message));
   await p.goto(base+'/login'); await p.locator('[name=mobile]').first().fill(u.mobile); await p.locator('[name=password]').first().fill(u.password); await p.locator('form[action$="/login"] button[type=submit]').click(); await p.waitForURL(url=>!url.pathname.endsWith('/login'));
  }
  const owner=pages.creator;
  await owner.goto(base+'/projects'); const count=owner.context().pages().length;
  await owner.locator('#proj-'+fixture.project+' [data-project-workflow]').click(); await owner.waitForURL('**/workflow');
  await owner.locator('[data-wf-preview] .wf-path').first().waitFor(); assert.equal(owner.context().pages().length,count);
  assert.equal(await owner.locator('.wf-hero h1').textContent(),'هر تیم، یک مسیر مخصوص خودش.');
  assert.equal(await owner.locator('.wf-lanes').evaluate(el=>getComputedStyle(el).display),'grid');
  await owner.locator('[data-wf-drag=done]').dragTo(owner.locator('[data-wf-drop=member]'));
  assert.equal(await owner.locator('[data-wf-next=member]').inputValue(),'done');
  const save=async()=>{const r=owner.waitForResponse(r=>r.url().endsWith('/workflow')&&r.request().method()==='POST'); await owner.locator('[data-wf-save]').click(); const res=await r; assert.equal(res.status(),200,await res.text());};
  await save(); await owner.reload(); assert.equal(await owner.locator('[data-wf-next=member]').inputValue(),'done');
  console.log('PASS same-tab project entry, real drag/drop, save and refresh persistence');
  const detail=async(role,key)=>{const p=pages[role];await p.goto(base+'/tasks?task='+fixture.shares[key]);await p.locator('#detail-body .td-title').waitFor(); return p;};
  const action=async(p,selector)=>{const wait=p.waitForResponse(r=>/\/tasks\/[^/]+\/(toggle|status)$/.test(r.url())&&r.request().method()==='POST');await p.locator(selector).click();const r=await wait;const data=await r.json();assert.equal(data.status,'success',JSON.stringify(data));return data;};
  await action(await detail('member','direct'),'[data-detail-toggle]'); assert.equal(state(fixture.tasks.direct).is_completed,1);
  console.log('PASS member completes directly through the actual task button');
  await owner.locator('[data-wf-preset=full]').click(); await save();
  await action(await detail('member','multi'),'[data-detail-toggle]'); assert.equal(state(fixture.tasks.multi).workflow_state.stage,'supervisor');
  for (const [role,next] of [['supervisor','unit_manager'],['unit_manager','admin'],['admin','done']]) {
   const p=pages[role];await p.goto(base+'/dashboard'); const inbox=p.locator('[data-ri-role='+role+']');assert((await inbox.textContent()).includes('۱'));await p.screenshot({path:'/tmp/kx-workflow-inbox-'+role+'.png',fullPage:true});
   await p.locator('[data-ri-open][data-ri-role='+role+']').click();await p.locator('.ri-item').first().waitFor();assert((await p.locator('.ri-d-scroll').textContent()).includes(next==='done'?'تکمیل‌شده':next==='admin'?'مدیر کل':'مدیر پروژه'));await p.locator('[data-ri-close]').first().click();
   await detail(role,'multi');assert((await p.locator('[data-detail-approve]').textContent()).includes(next==='done'?'تکمیل‌شده':next==='admin'?'مدیر کل':'مدیر پروژه'));
   await action(p,'[data-detail-approve]');assert.equal(state(fixture.tasks.multi).workflow_state.stage,next);
  }
  assert.equal(state(fixture.tasks.multi).is_completed,1);console.log('PASS multi-stage approval, role inbox counts and visible next destination');
  await action(await detail('member','concurrent'),'[data-detail-toggle]');
  const concurrent = await Promise.all([0,1].map(()=>promisify(execFile)(php,[path.join(__dirname,'../tests/workflow/local-driver.php'),JSON.stringify({action:'approve',task:fixture.tasks.concurrent,user:fixture.users.supervisor.pid})])));
  assert.equal(concurrent.filter(r=>JSON.parse(r.stdout).ok).length,1);assert.equal(state(fixture.tasks.concurrent).workflow_state.stage,'unit_manager');
  console.log('PASS two independent concurrent reviewers advance the stage only once');
  await action(await detail('member','rework'),'[data-detail-toggle]');const sup=await detail('supervisor','rework');
  await sup.locator('[data-detail-rework]').click();await sup.locator('#tk-prompt textarea, #tk-prompt input').first().waitFor();
  await sup.locator('#tk-prompt textarea, #tk-prompt input').first().fill('مستندات کامل شود');
  const returned=sup.waitForResponse(r=>/\/status$/.test(r.url())&&r.request().method()==='POST');await sup.locator('#tk-prompt [data-ok]').click();assert.equal((await (await returned).json()).status,'success');assert.equal(state(fixture.tasks.rework).board_status,'rework');
  await action(await detail('member','rework'),'[data-detail-toggle]');assert.equal(state(fixture.tasks.rework).workflow_state.stage,'supervisor');
  const hist=await detail('member','rework');await hist.locator('[data-detail-history]').click();await hist.locator('#history-body .hist-item').first().waitFor();assert((await hist.locator('#history-body').innerText()).includes('مستندات کامل شود'));assert((await hist.locator('#history-body').innerText()).includes('فرآیند'));
  console.log('PASS return with reason, resubmission and the actual history window');
  const outsider=pages.outsider;const response=await outsider.request.get(base+'/projects/'+fixture.project+'/workflow');assert.equal(response.status(),404);
  await pages.member.goto(base+'/projects/'+fixture.project+'/workflow');assert.equal(await pages.member.locator('[data-wf-save]').count(),0);assert(await pages.member.locator('[data-wf-next=member]').isDisabled());
  console.log('PASS foreign project is denied and project member gets read-only editor');
  const api=await (await owner.request.get(base+'/api/v1/projects/'+fixture.project+'/workflow')).json();assert(api.success);assert.equal(api.data.routes.member,'supervisor');
  const taskApi=await (await pages.supervisor.request.get(base+'/api/v1/tasks/show?id='+fixture.tasks.concurrent)).json();assert.equal(taskApi.data.workflow.stage,'unit_manager');
  const noCsrf=await owner.request.post(base+'/projects/'+fixture.project+'/workflow',{form:{revision:''}});assert([403,419].includes(noCsrf.status()));
  const denied=await pages.member.evaluate(async project=>await TK.post('/api/v1/projects/'+project+'/workflow',{'routes[member]':'done','routes[supervisor]':'done','routes[unit_manager]':'done','routes[admin]':'done',revision:''}),fixture.project);assert(!denied.success);
  const malformed=await owner.evaluate(async project=>await TK.post('/api/v1/projects/'+project+'/workflow',{'routes[member]':'supervisor','routes[supervisor]':'member','routes[unit_manager]':'done','routes[admin]':'done',revision:''}),fixture.project);assert(!malformed.success);
  console.log('PASS API shares project authorization and rejects invalid paths');
  for(const theme of ['violet-dark','violet-light','green-dark','green-light']){await owner.context().addCookies([{name:'kx_theme',value:theme,url:base}]);await owner.goto(base+'/projects/'+fixture.project+'/workflow');await owner.screenshot({path:'/tmp/kx-workflow-'+theme+'.png',fullPage:true});}
  await owner.setViewportSize({width:390,height:844});assert(await owner.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await owner.locator('[data-wf-next=member]').selectOption('done');assert((await owner.locator('[data-wf-preview]').textContent()).includes('تکمیل‌شده'));await owner.locator('[data-wf-reset]').click();await owner.evaluate(()=>{document.activeElement?.blur();window.scrollTo(0,0);});await owner.screenshot({path:'/tmp/kx-workflow-mobile.png',fullPage:true});
  assert.deepEqual(errors,[]);console.log('PASS mobile native select, four theme layouts and no JavaScript errors');
 } catch(error) { console.error('Browser errors:',errors); if(pages.creator){ console.error('Owner URL:',pages.creator.url()); console.error((await pages.creator.locator('body').innerText()).slice(0,1600)); await pages.creator.screenshot({path:'/tmp/kx-workflow-failure.png',fullPage:true}); } throw error; } finally {await browser?.close();driver({action:'cleanup',users:fixture.users});}
})().catch(e=>{console.error(e);process.exitCode=1;});
