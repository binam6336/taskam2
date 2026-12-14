/* متکی به کد واقعی مرورگر و TourProgress؛ HTML و نشست‌ها fixture محلی هستند. */
const {chromium}=require('playwright'),http=require('http'),fs=require('fs'),path=require('path'),assert=require('assert'),{execFileSync}=require('child_process');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php';
const run=d=>JSON.parse(execFileSync(php,['-n',path.join(root,'tests/tour/driver.php'),JSON.stringify(d)],{encoding:'utf8'}));
const config=run({action:'config'}),states={a:null,b:null},posts=[];let user='a';
const fixture=(url)=>{const u=new URL(url,'http://x'),page=Object.keys(config.pages).find(k=>config.pages[k].path===u.pathname)||'dashboard';return `<!doctype html><html dir="rtl"><head><meta charset="utf-8"><meta name="base-url" content=""><link rel="stylesheet" href="/assets/css/app.css"><style>#main-content{margin-right:270px;width:calc(100% - 280px)}.sidebar{width:250px}#m-task .modal-box{width:500px;max-height:90vh;overflow:auto}@media(max-width:960px){#main-content{margin-right:0;width:100%}}</style></head><body data-layout="app">
<script id="boot" type="application/json">${JSON.stringify({tour:{...config,page,state:states[user],restart:u.searchParams.has('tour')}})}</script>
<button class="menu-btn">Menu</button><div class="overlay"></div><aside id="sidebar" class="sidebar"><a href="/projects" id="other">Projects</a><button data-user-menu aria-expanded="false" aria-controls="sb-user-menu">Account</button><div id="sb-user-menu" hidden><a role="menuitem" href="/tour/start">Guide</a></div></aside><main id="main-content" class="content">
<div class="page-head">${page}</div><div class="dash-stats">Stats</div><div class="dash-focus">Tasks</div><div class="dash-side">Review</div><details data-dashboard-report><summary>Reports</summary></details><div data-live="proj-body">Projects</div><div id="t-toolbar">Filter</div><div id="task-list">Tasks</div><button id="btn-new-task">Create</button></main>
<div id="m-task" class="modal"><form id="f-task"><div class="modal-box"><div data-tour="title"><input name="title" required></div><div data-tour="desc"><textarea name="description"></textarea></div><div data-tour="project"><select name="project_id" required><option value="">Choose</option><option value="demo">Project</option></select></div><div data-tour="assignee"><select name="assignee_id"><option value="me">Me</option></select></div><button type="button" data-tour="more" data-more-toggle aria-expanded="false">More</button>${['priority','label','due','files'].map(k=>`<div data-tour="${k}">${k}</div>`).join('')}<button data-tour="save" type="submit">Save</button></div></form></div>
<script src="/assets/js/app.js"></script><script src="/fixture.js"></script><script src="/assets/js/modules/tour.js"></script></body></html>`;};
const server=http.createServer((req,res)=>{
 if(req.url.startsWith('/assets/')){res.setHeader('content-type',req.url.endsWith('.css')?'text/css':'application/javascript');return res.end(fs.readFileSync(path.join(root,'public',req.url)));}
 if(req.url==='/fixture.js'){res.setHeader('content-type','application/javascript');return res.end(`document.addEventListener('tk:ready',()=>{document.querySelector('#btn-new-task').onclick=()=>TK.modal.open('m-task');document.querySelector('#f-task').onsubmit=e=>{e.preventDefault();document.querySelector('#f-task').dispatchEvent(new CustomEvent('tk:done',{bubbles:true,detail:{status:'success'}}));};});`);}
 if(req.method==='POST'&&req.url==='/tour'){let body='';req.on('data',d=>body+=d);req.on('end',()=>{const val=k=>(body.match(new RegExp('name="'+k+'"\\r\\n\\r\\n([^\\r]+)'))||[])[1];const action=val('action'),page=val('page');states[user]=run({action,page,old:states[user]});posts.push({user,action,page});res.setHeader('content-type','application/json');res.end(JSON.stringify({status:'success'}));});return;}
 res.setHeader('content-type','text/html');res.end(fixture(req.url));
});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
try{const page=await browser.newPage({viewport:{width:1440,height:1000}}),errors=[];page.on('pageerror',e=>errors.push(e.message));page.setDefaultTimeout(8000);const base='http://127.0.0.1:'+server.address().port;
const next=async()=>{await page.locator('[data-tour-ok]').click();await page.waitForTimeout(100);};
await page.goto(base+'/dashboard');await page.locator('.tour-pop.in').waitFor();
await page.evaluate(()=>document.querySelector('#other').click());assert(page.url().endsWith('/dashboard'),'sidebar click blocked');
assert.equal(await page.evaluate(()=>TK.leaveGuard()),true);await page.locator('#other').evaluate(el=>el.focus());assert(await page.locator('.tour').evaluate(el=>el.contains(document.activeElement)),'keyboard focus trapped');
for(let i=0;i<5;i++)await next();await page.locator('#sb-user-menu a').waitFor({state:'visible'});assert((await page.locator('.tour-body').textContent()).includes('راهنمای کار'),await page.locator('.tour-body').textContent());await next();await page.locator('.tour').waitFor({state:'detached'});
await page.reload();assert.equal(await page.locator('.tour').count(),0,'page seen once');
console.log('PASS dashboard once and locks');await page.goto(base+'/tasks');await page.locator('.tour-pop.in').waitFor();for(let i=0;i<3;i++)await next();await page.keyboard.press('Tab');assert.equal(await page.evaluate(()=>document.activeElement.id),'btn-new-task');await page.keyboard.press('Enter');await page.locator('[data-tour-ok]:disabled').waitFor();
assert((await page.locator('.tour-body').textContent()).includes('عنوان'));assert.equal(await page.evaluate(()=>document.querySelector('#f-task').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))),false,'early submit blocked');await page.evaluate(()=>document.querySelector('[data-tour-ok]').click());assert((await page.locator('.tour-body').textContent()).includes('عنوان'));
await page.locator('#f-task [name=title]').fill('تسک آموزشی');await page.locator('[data-tour-ok]:enabled').waitFor();await next();await next();await page.locator('[data-tour-ok]:disabled').waitFor();assert((await page.locator('.tour-body').textContent()).includes('پروژه'));
await page.locator('[name=project_id]').selectOption('demo');await page.locator('[data-tour-ok]:enabled').waitFor();await next();await next();await page.locator('[data-more-toggle]').click();await page.waitForTimeout(350);for(let i=0;i<4;i++)await next();await page.evaluate(()=>document.querySelector('#f-task').dispatchEvent(new CustomEvent('tk:done',{bubbles:true,detail:{status:'error'}})));assert.equal(await page.locator('[data-tour-ok]').count(),0,'failed save does not advance');await page.locator('[data-tour=save]').click();await page.locator('#sb-user-menu a').waitFor({state:'visible'});await next();await page.locator('.tour').waitFor({state:'detached'});
await page.reload();assert.equal(await page.locator('.tour').count(),0,'task tour persisted');
console.log('PASS task gates and submit');await page.goto(base+'/projects');await page.locator('.tour-pop.in').waitFor();await page.locator('[data-tour-exit]').click();await page.locator('.tour').waitFor({state:'detached'});await page.reload();assert.equal(await page.locator('.tour').count(),0,'skip only this page');
await page.goto(base+'/notes');await page.locator('.tour-pop.in').waitFor();await page.locator('[data-tour-exit]').click();await page.locator('.tour').waitFor({state:'detached'});
user='b';await page.goto(base+'/dashboard');assert.equal(await page.locator('.tour').count(),1,'separate account sees its own tour');
user='a';await page.goto(base+'/dashboard?tour=start');await page.locator('.tour-pop.in').waitFor();assert(posts.some(p=>p.action==='begin'));
for(let i=0;i<6;i++)await next();await page.waitForURL('**/projects');await page.locator('.tour-pop.in').waitFor();assert.equal(await page.locator('.tour').count(),1,'global includes already-seen project page');
// Complete the entire global sequence, including the second real form walkthrough.
for(let tries=0;tries<160&&await page.locator('.tour').count();tries++){
  const button=page.locator('[data-tour-ok]');
  if(await button.count()){
    if(await button.isDisabled()){
      const text=await page.locator('.tour-body').textContent();
      if(text.includes('عنوان'))await page.locator('[name=title]').fill('آموزش دوباره');
      else await page.locator('[name=project_id]').selectOption('demo');
      await page.waitForTimeout(40);
    }else await button.click();
  }else{
    const text=await page.locator('.tour-body').textContent();
    if(text.includes('ثبت تسک'))await page.locator('[data-tour=save]').click();
    else if(await page.locator('#m-task.open').count())await page.locator('[data-more-toggle]').click();
    else await page.locator('#btn-new-task').click();
  }
  await page.waitForTimeout(280);
}
assert.equal(await page.locator('.tour').count(),0,'global tour finishes');
for(const key of ['dashboard','projects','tasks','board','calendar','subjects','texts','colleagues','chat','profile','support','tokens'])assert(posts.some(p=>p.page===key&&p.action==='finish'),'global completes '+key);
for(const width of [390,820]){user='b';states.b=null;await page.setViewportSize({width,height:900});await page.goto(base+'/notes');await page.locator('.tour-pop.in').waitFor();const r=await page.locator('.tour-pop').boundingBox();assert(r.x>=0&&r.x+r.width<=width+1);await next();await page.locator('#sb-user-menu a').waitFor({state:'visible'});const help=await page.locator('.tour-pop').boundingBox();assert(help.x>=0&&help.x+help.width<=width+1);await page.locator('[data-tour-exit]').click();}
assert.deepEqual(errors,[]);console.log('PASS page-once persistence, per-account isolation, navigation/focus lock, mandatory title/project gates, successful form completion, per-page skip, global restart/navigation and 390/820/1440 popup bounds. HTTP/auth/HTML are fixtures.');
}finally{await browser.close();server.close();}})().catch(e=>{console.error(e);process.exitCode=1;server.close();});
