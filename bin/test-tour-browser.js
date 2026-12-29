/* متکی به کد واقعی مرورگر و TourProgress؛ HTML و نشست‌ها fixture محلی هستند. */
const {chromium}=require('playwright'),http=require('http'),fs=require('fs'),path=require('path'),assert=require('assert'),{execFileSync}=require('child_process');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php';
const run=d=>JSON.parse(execFileSync(php,['-n',path.join(root,'tests/tour/driver.php'),JSON.stringify(d)],{encoding:'utf8'}));
const config=run({action:'config'}),states={a:"p3:0",b:"done"},posts=[];let user='a';
const fixture=(url)=>{const u=new URL(url,'http://x'),page=Object.keys(config.pages).find(k=>config.pages[k].path===u.pathname)||'dashboard';return `<!doctype html><html dir="rtl"><head><meta charset="utf-8"><meta name="base-url" content=""><link rel="stylesheet" href="/assets/css/app.css"><style>#main-content{margin-right:270px;width:calc(100% - 280px)}.sidebar{width:250px}#m-task .modal-box{width:500px;max-height:90vh;overflow:auto}@media(max-width:960px){#main-content{margin-right:0;width:100%}}</style></head><body data-layout="app">
<script id="boot" type="application/json">${JSON.stringify({tourAuto:states[user]?.startsWith("p3:"),tour:{...config,page,restart:u.searchParams.has('tour')}})}</script>
<button class="menu-btn">Menu</button><div class="overlay"></div><aside id="sidebar" class="sidebar"><a href="/projects" id="other">Projects</a><a href="/tasks" id="go-tasks">Tasks</a><a href="/dashboard" id="go-dash">Dashboard</a><a href="/notes" id="go-notes">Notes</a><button data-user-menu aria-expanded="false" aria-controls="sb-user-menu">Account</button><div id="sb-user-menu" hidden><a role="menuitem" data-page-guide href="?tour=start">Guide</a></div></aside><main id="main-content" class="content">
<div class="page-head">${page}</div><div class="dash-stats">Stats</div><div class="dash-focus">Tasks</div><div class="dash-side">Review</div><details data-dashboard-report><summary>Reports</summary></details><div data-live="proj-body">Projects</div><div id="t-toolbar">Filter</div><div id="task-list">Tasks</div><button id="btn-new-task">Create</button></main>
<div id="m-task" class="modal"><form id="f-task"><div class="modal-box"><div data-tour="title"><input name="title" required></div><div data-tour="desc"><textarea name="description"></textarea></div><div data-tour="project"><select name="project_id" required><option value="">Choose</option><option value="demo">Project</option></select></div><div data-tour="assignee"><select name="assignee_id"><option value="me">Me</option></select></div><button type="button" data-tour="more" data-more-toggle aria-expanded="false">More</button>${['priority','label','due','files'].map(k=>`<div data-tour="${k}">${k}</div>`).join('')}<button data-tour="save" type="submit">Save</button></div></form></div>
<script src="/assets/js/app.js"></script><script src="/fixture.js"></script><script src="/assets/js/modules/tour.js"></script></body></html>`;};
const server=http.createServer((req,res)=>{
 if(req.url.startsWith('/assets/')){res.setHeader('content-type',req.url.endsWith('.css')?'text/css':'application/javascript');return res.end(fs.readFileSync(path.join(root,'public',req.url)));}
 if(req.url==='/fixture.js'){res.setHeader('content-type','application/javascript');return res.end(`document.addEventListener('tk:ready',()=>{document.querySelector('#btn-new-task').onclick=()=>TK.modal.open('m-task');document.querySelector('#f-task').onsubmit=e=>{e.preventDefault();document.querySelector('#f-task').dispatchEvent(new CustomEvent('tk:done',{bubbles:true,detail:{status:'success'}}));};});`);}
 if(req.method==='POST'&&req.url==='/tour'){let body='';req.on('data',d=>body+=d);req.on('end',()=>{const val=k=>(body.match(new RegExp('name="'+k+'"\\r\\n\\r\\n([^\\r]+)'))||[])[1];const action=val('action'),page=val('page');const old=states[user];states[user]=run({action,page,old});posts.push({user,action,page});res.setHeader('content-type','application/json');res.end(JSON.stringify({status:'success',shown:action==='show'&&states[user]!==old}));});return;}
 res.setHeader('content-type','text/html');res.end(fixture(req.url));
});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
try{const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));page.setDefaultTimeout(8000);const base='http://127.0.0.1:'+server.address().port;
const next=async()=>{await page.locator('[data-tour-ok]').click();await page.waitForTimeout(100);};
await page.goto(base+'/dashboard');await page.locator('.tour-pop.in').waitFor();
const watchSpotlight = () => page.evaluate(() => {
  const ring = document.querySelector('.tour-ring');
  let writes = 0;
  const observer = new MutationObserver(list => { writes += list.length; });
  observer.observe(ring, {attributes:true, attributeFilter:['style']});
  window.tourSpotlight = () => writes;
  window.stopWatchingSpotlight = () => observer.disconnect();
});
await page.waitForTimeout(100);
await watchSpotlight();
await page.waitForTimeout(200);
assert.equal(await page.evaluate(() => window.tourSpotlight()),0,'idle spotlight does not keep writing layout');
await page.setViewportSize({width:1400,height:1000});
await page.waitForFunction(() => window.tourSpotlight() > 0);
await page.evaluate(() => window.stopWatchingSpotlight());
for(let i=0;i<5;i++)await next();
assert(await page.locator('#sb-user-menu a').isVisible(),'dashboard ends with the guide link');
await next();await page.locator('.tour').waitFor({state:'detached'});
await page.reload();assert.equal(await page.locator('.tour').count(),0,'dashboard never replays');
await page.goto(base+'/tasks');await page.locator('.tour-pop.in').waitFor();
assert((await page.locator('.tour-step').innerText()).startsWith('\u06f1 /'));
assert(posts.some(p=>p.page==='tasks'&&p.action==='show'));
await page.evaluate(()=>document.querySelector('#other').click());assert(page.url().endsWith('/tasks'),'outside clicks blocked during the guide');
for(let i=0;i<3;i++)await next();await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.id),'btn-new-task');await page.keyboard.press('Enter');await page.locator('[data-tour-ok]:disabled').waitFor();
assert((await page.locator('.tour-body').textContent()).includes('عنوان'));assert.equal(await page.evaluate(()=>document.querySelector('#f-task').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))),false,'early submit blocked');await page.evaluate(()=>document.querySelector('[data-tour-ok]').click());assert((await page.locator('.tour-body').textContent()).includes('عنوان'));
await page.locator('#f-task [name=title]').fill('تسک آموزشی');await page.locator('[data-tour-ok]:enabled').waitFor();await next();await next();await page.locator('[data-tour-ok]:disabled').waitFor();assert((await page.locator('.tour-body').textContent()).includes('پروژه'));
await page.locator('[name=project_id]').selectOption('demo');await page.locator('[data-tour-ok]:enabled').waitFor();await next();await next();await page.locator('[data-more-toggle]').click();await page.waitForTimeout(350);for(let i=0;i<4;i++)await next();await page.evaluate(()=>document.querySelector('#f-task').dispatchEvent(new CustomEvent('tk:done',{bubbles:true,detail:{status:'error'}})));assert.equal(await page.locator('[data-tour-ok]').count(),0,'failed save does not advance');await page.locator('[data-tour=save]').click();await page.locator('.tour').waitFor({state:'detached'});assert(await page.locator('#sb-user-menu a').isHidden(),'task walkthrough stays in the task form');
await page.reload();assert.equal(await page.locator('.tour').count(),0,'task tour persisted');
console.log('PASS active task walkthrough stays on the page and retains form gates');
await page.locator('#other').click();await page.waitForURL('**/projects');await page.locator('.tour-pop.in').waitFor();
assert.equal((await page.locator('.tour-step').innerText()).trim(),'\u06f1 / \u06f3');
await page.locator('[data-tour-exit]').click();await page.locator('.tour').waitFor({state:'detached'});
await page.locator('#go-notes').click();await page.waitForURL('**/notes');await page.locator('.tour-pop.in').waitFor();await next();await page.locator('.tour').waitFor({state:'detached'});assert(await page.locator('#sb-user-menu a').isHidden());
user='b';await page.goto(base+'/dashboard');await page.locator('#go-tasks').click();await page.waitForURL('**/tasks');assert.equal(await page.locator('.tour').count(),0,'older account has no automatic tour');
await page.goto(base+'/dashboard?tour=start');await page.locator('.tour-pop.in').waitFor();for(let i=0;i<6;i++)await next();await page.locator('.tour').waitFor({state:'detached'});assert(page.url().endsWith('/dashboard'),'manual help does not go to another page');assert.equal(states.b,"done");
for(const width of [390,820]){states.b='p3:0';await page.setViewportSize({width,height:900});await page.goto(base+'/notes');await page.locator('.tour-pop.in').waitFor();const r=await page.locator('.tour-pop').boundingBox();assert(r.x>=0&&r.x+r.width<=width+1);await page.reload();assert.equal(await page.locator('.tour').count(),0,'an interrupted guide is not replayed');}
assert.deepEqual(errors,[]);console.log('PASS direct first entry, one display per account/page, independent skip, manual help and responsive popup');
}finally{await browser.close();server.close();}})().catch(e=>{console.error(e);process.exitCode=1;server.close();});
