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
   const c=await browser.newContext({serviceWorkers:'block',hasTouch:true,viewport:{width:1440,height:1080}}),p=await c.newPage(),u=fixture.users[role]; pages[role]=p;
   p.on('pageerror',e=>errors.push(role+': '+e.message));
   p.on('console',m=>{if(m.type()==='error'&&/Content Security Policy|violates.*directive/i.test(m.text()))errors.push(role+': '+m.text());});
   await p.goto(base+'/login'); await p.locator('[name=mobile]').first().fill(u.mobile); await p.locator('[name=password]').first().fill(u.password); await p.locator('form[action$="/login"] button[type=submit]').click(); await p.waitForURL(url=>!url.pathname.endsWith('/login'));
  }
  const owner=pages.creator;
  const expand=async p=>{await p.locator('[data-wf-open]').click();await p.locator('[data-wf-fullscreen][open]').waitFor();assert(await p.locator('[data-wf-fullscreen] [data-wf-exit]').isVisible());};
  await owner.goto(base+'/projects'); const count=owner.context().pages().length;
  await owner.locator('#proj-'+fixture.project+' [data-project-workflow]').click(); await owner.waitForURL('**/workflow');
  await owner.locator('[data-wf-canvas] .wf-node').first().waitFor(); assert.equal(owner.context().pages().length,count);
  assert((await owner.locator('.wf-hero h1').textContent()).includes('چه کسی'));
  assert.equal(await owner.locator('.wf-canvas-shell').evaluate(el=>getComputedStyle(el).overflow),'hidden');
  assert(await owner.locator('.wf-viewport').evaluate(el=>el.inert));
  await expand(owner);
  const bounds=await owner.locator('[data-wf-fullscreen]').boundingBox();assert.equal(bounds.x,0);assert.equal(bounds.y,0);assert.equal(bounds.width,1440);assert.equal(bounds.height,1080);
  const member=fixture.users.member.pid, supervisor=fixture.users.supervisor.pid;
  const initialZoom=await owner.locator('[data-wf-canvas]').evaluate(el=>Number(el.style.zoom)||1);
  const card=owner.locator(`[data-wf-node="${member}"]`), before=await card.evaluate(el=>({x:el.offsetLeft,y:el.offsetTop}));
  await card.scrollIntoViewIfNeeded();let box=await card.boundingBox();await owner.mouse.move(box.x+90,box.y+80);await owner.mouse.down();await owner.mouse.move(box.x+140,box.y+110,{steps:8});await owner.mouse.up();
  assert.equal(await card.evaluate(el=>el.offsetLeft),before.x+Math.round(50/initialZoom));
  await owner.locator('[data-wf-exit]').click();await owner.locator('[data-wf-fullscreen]').waitFor({state:'hidden'});assert(await owner.locator('.wf-viewport').evaluate(el=>el.inert));await expand(owner);assert.equal(await card.evaluate(el=>el.offsetLeft),before.x+Math.round(50/initialZoom));
  await owner.keyboard.press('Escape');await owner.locator('[data-wf-fullscreen]').waitFor({state:'hidden'});await expand(owner);
  await card.click({button:'right'});await owner.locator('[data-wf-menu]:visible').waitFor();assert.equal(await owner.locator('[data-wf-role-select]').inputValue(),'member');await owner.keyboard.press('Escape');assert(await owner.locator('[data-wf-fullscreen]').evaluate(el=>el.open));
  await owner.locator('[data-wf-preset=direct]').click();
  const connect=async(from,to)=>{await owner.locator(`[data-wf-options="${from}"]`).click();await owner.locator('[data-wf-destination]').selectOption(to);await owner.locator('[data-wf-close]').click();};
  // اتصال واقعی با اشاره‌گر از پورت خروجی به کارت مقصد؛ مقصد در بالای مبدأ هم درست است.
  const port=owner.locator(`[data-wf-port="${member}"]`),target=owner.locator(`[data-wf-node="${supervisor}"]`);await port.scrollIntoViewIfNeeded();let pbox=await port.boundingBox(),tbox=await target.boundingBox();
  await owner.mouse.move(pbox.x+pbox.width/2,pbox.y+pbox.height/2);await owner.mouse.down();await owner.mouse.move(tbox.x+tbox.width/2,tbox.y+tbox.height/2,{steps:12});await owner.mouse.up();
  await owner.locator(`[data-wf-options="${member}"]`).click();assert.equal(await owner.locator('[data-wf-destination]').inputValue(),supervisor);await owner.locator('[data-wf-close]').click();
  const arrow=owner.locator(`[data-wf-edge="${member}"]`);assert(await arrow.getAttribute('d'));await arrow.focus();await owner.keyboard.press('Enter');await owner.locator('[data-wf-unlink]').click();assert(await owner.locator('[data-wf-save]').isDisabled());await owner.locator('[data-wf-destination]').selectOption('done');await owner.locator('[data-wf-close]').click();
  const save=async()=>{let navigated=false;const track=f=>{if(f===owner.mainFrame())navigated=true;};owner.on('framenavigated',track);const r=owner.waitForResponse(r=>r.url().endsWith('/workflow')&&r.request().method()==='POST');assert(await owner.locator('.wf-fullscreen-head [data-wf-save]').isVisible());await owner.locator('[data-wf-save]').click();const res=await r;assert.equal(res.status(),200,await res.text());await owner.locator('#workflow.is-saving').waitFor({state:'hidden'});owner.off('framenavigated',track);assert(!navigated);assert(await owner.locator('[data-wf-fullscreen]').evaluate(el=>el.open));};
  const workflowURL=base+'/projects/'+fixture.project+'/workflow';
  const rejectSave=route=>route.request().method()==='POST'?route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({status:'error',message:'خطای آزمایشی ذخیره'})}):route.continue();await owner.route(workflowURL,rejectSave);
  const rejected=owner.waitForResponse(r=>r.url()===workflowURL&&r.request().method()==='POST');await owner.locator('[data-wf-save]').click();assert.equal((await rejected).status(),422);await owner.locator('#workflow.is-saving').waitFor({state:'hidden'});assert(await owner.locator('[data-wf-fullscreen]').evaluate(el=>el.open));assert(await owner.locator('[data-wf-save]').isEnabled());assert((await owner.locator('[data-wf-save-feedback]').innerText()).includes('خطای آزمایشی'));assert((await owner.locator('[data-wf-state]').innerText()).includes('ذخیره‌نشده'));await owner.unroute(workflowURL,rejectSave);
  const layout=await card.evaluate(el=>({x:el.offsetLeft,y:el.offsetTop}));await save();await owner.reload();await expand(owner);assert.deepEqual(await owner.locator(`[data-wf-node="${member}"]`).evaluate(el=>({x:el.offsetLeft,y:el.offsetTop})),layout);await owner.locator(`[data-wf-options="${member}"]`).click();assert.equal(await owner.locator('[data-wf-destination]').inputValue(),'done');await owner.locator('[data-wf-close]').click();
  console.log('PASS fullscreen on canvas click, exact viewport size, X/Escape exit without discarding, nested menu Escape, AJAX save without navigation and refresh persistence');
  await owner.locator(`[data-wf-options="${member}"]`).click();await owner.locator('[data-wf-role-select]').selectOption('supervisor');await owner.locator('[data-wf-close]').click();await save();
  let actual=await (await owner.request.get(base+'/api/v1/projects/'+fixture.project+'/workflow')).json();assert.equal(actual.data.people.find(p=>p.id===member).role,'supervisor');
  await owner.locator(`[data-wf-options="${member}"]`).click();await owner.locator('[data-wf-role-select]').selectOption('member');await owner.locator('[data-wf-close]').click();await save();
  console.log('PASS context-menu role editing changes actual project permissions atomically');

  const detail=async(role,key)=>{const p=pages[role];await p.goto(base+'/tasks?task='+fixture.shares[key]);await p.locator('#detail-body .td-title').waitFor(); return p;};
  const action=async(p,selector)=>{const wait=p.waitForResponse(r=>/\/tasks\/[^/]+\/(toggle|status)$/.test(r.url())&&r.request().method()==='POST');await p.locator(selector).click();const r=await wait;const data=await r.json();assert.equal(data.status,'success',JSON.stringify(data));return data;};
  await action(await detail('member','direct'),'[data-detail-toggle]'); assert.equal(state(fixture.tasks.direct).is_completed,1);
  console.log('PASS member completes directly through the actual task button');
  await owner.locator('[data-wf-preset=full]').click(); await connect(member,supervisor);await connect(supervisor,fixture.users.unit_manager.pid);await connect(fixture.users.unit_manager.pid,fixture.users.admin.pid);await connect(fixture.users.admin.pid,'done');await save();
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
  const manager=pages.unit_manager;await manager.goto(base+'/dashboard');await manager.locator('[data-ri-open][data-ri-role=unit_manager]').click();await manager.locator(`.ri-item[data-ri-id="${fixture.tasks.concurrent}"]`).click();await manager.locator('[data-ri-rework-open]').click();await manager.locator('[data-ri-return-to]').selectOption('todo');await manager.locator('#ri-rw-text').fill('بازگشت از صندوق بررسی');const inboxReturn=manager.waitForResponse(r=>r.url().endsWith('/'+fixture.tasks.concurrent+'/status')&&r.request().method()==='POST');await manager.locator('[data-ri-rw-send]').click();assert.equal((await (await inboxReturn).json()).status,'success');assert.equal(state(fixture.tasks.concurrent).board_status,'todo');assert.equal(state(fixture.tasks.concurrent).workflow_state,null);await manager.locator('[data-ri-close]').first().click();console.log('PASS review inbox returns to the selected Kanban column after its Undo delay');

  await action(await detail('member','rework'),'[data-detail-toggle]');const sup=await detail('supervisor','rework');
  await sup.locator('[data-detail-rework]').click();await sup.locator('#tk-prompt textarea, #tk-prompt input').first().waitFor();
  await sup.locator('#tk-prompt textarea, #tk-prompt input').first().fill('مستندات کامل شود');
  const returned=sup.waitForResponse(r=>/\/status$/.test(r.url())&&r.request().method()==='POST');await sup.locator('#tk-prompt select').selectOption('in_progress');await sup.locator('#tk-prompt [data-ok]').click();assert.equal((await (await returned).json()).status,'success');assert.equal(state(fixture.tasks.rework).board_status,'in_progress');assert.equal(state(fixture.tasks.rework).workflow_state,null);
  await action(await detail('member','rework'),'[data-detail-toggle]');assert.equal(state(fixture.tasks.rework).workflow_state.stage,'supervisor');
  const hist=await detail('member','rework');await hist.locator('[data-detail-history]').click();await hist.locator('#history-body .hist-item').first().waitFor();assert((await hist.locator('#history-body').innerText()).includes('مستندات کامل شود'));assert((await hist.locator('#history-body').innerText()).includes('فرآیند'));
  console.log('PASS return with reason, resubmission and the actual history window');
  const outsider=pages.outsider;const response=await outsider.request.get(base+'/projects/'+fixture.project+'/workflow');assert.equal(response.status(),404);
  await pages.member.goto(base+'/projects/'+fixture.project+'/workflow');assert.equal(await pages.member.locator('[data-wf-save]').count(),0);await expand(pages.member);await pages.member.locator(`[data-wf-options="${member}"]`).click();assert(await pages.member.locator('[data-wf-destination]').isDisabled());
  console.log('PASS foreign project is denied and project member gets read-only editor');
  const api=await (await owner.request.get(base+'/api/v1/projects/'+fixture.project+'/workflow')).json();assert(api.success);assert.equal(api.data.graph.nodes[member].next,supervisor);assert(api.data.people.every(p=>typeof p.id==='string'&&p.id.length===12));
  const taskApi=await (await pages.supervisor.request.post(base+'/api/v1/tasks/show',{headers:{'X-CSRF-Token':await pages.supervisor.locator('meta[name=csrf-token]').getAttribute('content')},data:{id:fixture.tasks.concurrent}})).json();assert.equal(taskApi.data.workflow,null);assert.equal(taskApi.data.board_status,'todo');const pendingApi=await(await pages.supervisor.request.post(base+'/api/v1/tasks/show',{headers:{'X-CSRF-Token':await pages.supervisor.locator('meta[name=csrf-token]').getAttribute('content')},data:{id:fixture.tasks.rework}})).json();assert.equal(pendingApi.data.workflow.stage,'supervisor');
  const noCsrf=await owner.request.post(base+'/projects/'+fixture.project+'/workflow',{form:{revision:''}});assert([403,419].includes(noCsrf.status()));
  const denied=await pages.member.evaluate(async project=>await TK.post('/api/v1/projects/'+project+'/workflow',{'routes[member]':'done','routes[supervisor]':'done','routes[unit_manager]':'done','routes[admin]':'done',revision:''}),fixture.project);assert(!denied.success);
  const malformed=await owner.evaluate(async project=>await TK.post('/api/v1/projects/'+project+'/workflow',{'routes[member]':'supervisor','routes[supervisor]':'member','routes[unit_manager]':'done','routes[admin]':'done',revision:''}),fixture.project);assert(!malformed.success);
  console.log('PASS API shares project authorization and rejects invalid paths');
  for(const theme of ['violet-dark','violet-light','green-dark','green-light']){await owner.context().addCookies([{name:'kx_theme',value:theme,url:base}]);await owner.goto(base+'/projects/'+fixture.project+'/workflow');await expand(owner);await owner.screenshot({path:'/tmp/kx-workflow-'+theme+'.png',fullPage:true});}
  await owner.setViewportSize({width:390,height:844});assert.deepEqual(await owner.locator('[data-wf-fullscreen]').boundingBox(),{x:0,y:0,width:390,height:844});assert(await owner.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
  await owner.locator(`[data-wf-options="${member}"]`).click();await owner.locator('[data-wf-destination]').selectOption('done');await owner.locator('[data-wf-close]').click();await owner.locator('[data-wf-start]').selectOption(member);assert((await owner.locator('[data-wf-preview]').textContent()).includes('تکمیل‌شده'));await owner.locator('[data-wf-reset]').first().click();await owner.evaluate(()=>{document.activeElement?.blur();window.scrollTo(0,0);});await owner.screenshot({path:'/tmp/kx-workflow-mobile.png',fullPage:true});
  await owner.locator('[data-wf-zoom=fit]').click();const scale=await owner.locator('[data-wf-scale]').textContent();assert(scale!=='۱۰۰٪');await owner.locator('[data-wf-zoom=in]').click();
  const mobileCard=owner.locator(`[data-wf-node="${member}"]`);await mobileCard.scrollIntoViewIfNeeded();const mb=await mobileCard.boundingBox(),cdp=await owner.context().newCDPSession(owner);await cdp.send('Input.dispatchTouchEvent',{type:'touchStart',touchPoints:[{x:mb.x+mb.width/2,y:mb.y+mb.height/2}]});await owner.waitForTimeout(650);await cdp.send('Input.dispatchTouchEvent',{type:'touchEnd',touchPoints:[]});await owner.locator('[data-wf-menu]:visible').waitFor();assert.equal(await owner.locator('[data-wf-role-select]').inputValue(),'member');await owner.screenshot({path:'/tmp/kx-workflow-mobile-menu.png',fullPage:true});await owner.locator('[data-wf-close]').click();
  await owner.locator('[data-wf-exit]').click();await owner.locator('[data-wf-fullscreen]').waitFor({state:'hidden'});assert(!(await owner.locator('html').getAttribute('class')).includes('wf-fullscreen-open'));await owner.locator('[data-wf-open]').focus();await owner.keyboard.press('Enter');await owner.locator('[data-wf-fullscreen][open]').waitFor();assert.deepEqual(await owner.locator('[data-wf-fullscreen]').boundingBox(),{x:0,y:0,width:390,height:844});
  await owner.evaluate(()=>TK.visit('/projects'));await owner.waitForURL('**/projects');assert(!(await owner.locator('html').getAttribute('class')||'').includes('wf-fullscreen-open'));await owner.locator('#proj-'+fixture.project+' [data-project-workflow]').click();await owner.waitForURL('**/workflow');await expand(owner);assert.deepEqual(await owner.locator('[data-wf-fullscreen]').boundingBox(),{x:0,y:0,width:390,height:844});
  console.log('PASS soft navigation from fullscreen releases scroll lock and editor reopens correctly');
  assert.deepEqual(errors,[]);console.log('PASS mobile native select and long-press, zoom/overview, four themes and no JavaScript or CSP errors');
 } catch(error) { console.error('Browser errors:',errors); if(pages.creator){ console.error('Owner URL:',pages.creator.url()); console.error((await pages.creator.locator('body').innerText()).slice(0,1600)); await pages.creator.screenshot({path:'/tmp/kx-workflow-failure.png',fullPage:true}); } throw error; } finally {await browser?.close();driver({action:'cleanup',users:fixture.users});}
})().catch(e=>{console.error(e);process.exitCode=1;});
