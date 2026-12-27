/* صفحات واقعی، هر دو تم، سه عرض؛ فقط دادهٔ ساختگی در دیتابیس _test. */
const {chromium}=require('playwright'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process'),fs=require('node:fs'),path=require('node:path');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';
assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const driver=(file,data)=>JSON.parse(execFileSync(php,[root+'/'+file,JSON.stringify(data)]));
(async()=>{
 const f=driver('tests/workflow/audit-driver.php',{action:'fixture',ui_bugs:true,ui_colleagues:true}),a=driver('tests/brand/local-driver.php',{action:'fixture'});
 const browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
 const errors=[],failed=[],consoleErrors=[];let checks=0;
 try{
 const page=await browser.newPage({viewport:{width:1440,height:1000},reducedMotion:'reduce',serviceWorkers:'block'});
 page.on('pageerror',e=>errors.push(e.message));page.on('console',m=>{if(m.type()==='error')consoleErrors.push(m.text());});page.on('response',r=>{if(r.status()>=500)failed.push(r.url()+' '+r.status());});
 async function login(p,u){await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(u.mobile);await p.locator('[name=password]').first().fill(u.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));}
 async function theme(p,style,mode){await p.evaluate(({style,mode})=>{document.documentElement.dataset.mode=mode;document.documentElement.dataset.theme='violet-'+mode;document.querySelector('[data-demo-select-style='+style+']').click();document.dispatchEvent(new CustomEvent('tk:theme'));},{style,mode});}
 async function check(p,label){assert(await p.locator('#main-content').isVisible(),label);assert.equal(await p.locator('.topbar [data-demo-select-style]').count(),2,label);assert(await p.locator('.design-lab').evaluate(el=>{const r=el.getBoundingClientRect();return r.left>=0&&r.right<=innerWidth+1;}),'selector '+label);assert(await p.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+2),'overflow '+label);checks++;}
 await login(page,f.users.actor);
 const routes=['/dashboard','/projects','/tasks','/board?project='+f.projects.A,'/projects/'+f.projects.A+'/workflow','/projects/'+f.projects.A+'/analytics','/calendar','/notes','/colleagues','/chat','/support','/profile'];
 for(const width of [390,820,1440]){
  await page.setViewportSize({width,height:1000});
  for(const route of routes){
   await page.evaluate(url=>TK.visit(url),base+route);await page.waitForURL(base+route);
   for(const mode of ['light','dark'])for(const style of ['glass','aurora']){await theme(page,style,mode);await check(page,width+' '+route+' '+style+' '+mode);
    if(process.env.DEMO_SCREENSHOTS&&width===1440&&['/projects','/profile'].includes(route)){fs.mkdirSync(process.env.DEMO_SCREENSHOTS,{recursive:true});await page.screenshot({path:path.join(process.env.DEMO_SCREENSHOTS,style+'-'+mode+'-'+route.slice(1)+'.png'),animations:'disabled'});}
   }
  }
  console.log('PASS 48 page/style/theme checks at '+width+'px');
 }
 // هویت کارت‌ها، وضعیت‌ها و اسکرول افقی هنگام تعویض سبک حفظ می‌شوند.
 await page.goto(base+'/board?project='+f.projects.A);await page.locator('#kb-board').waitFor();
 await page.evaluate(()=>{const b=document.querySelector('#kb-board');b.querySelectorAll('.kb-col').forEach(el=>el.classList.remove('kb-collapsed'));b.scrollLeft=-160;window.__board=b;window.__cards=[...b.querySelectorAll('.kb-card')];window.__left=b.scrollLeft;});
 for(const style of ['aurora','glass']){await page.locator('[data-demo-select-style='+style+']').click();assert(await page.evaluate(()=>window.__board===document.querySelector('#kb-board')&&window.__cards.every(c=>c.isConnected)&&Math.abs(window.__board.scrollLeft-window.__left)<=1),'board state '+style);}
 console.log('PASS Kanban DOM identity and horizontal scroll retained across style changes');
 // مودال باز هم بلافاصله سبک جدید می‌گیرد و اطلاعات تسک عوض نمی‌شود.
 await page.locator('[data-open-task]').first().click();await page.locator('#m-detail.open').waitFor();
 const before=await page.locator('#m-detail .td-title').textContent();
 for(const style of ['aurora','glass']){await page.evaluate(style=>document.querySelector('[data-demo-select-style='+style+']').click(),style);assert(await page.locator('#m-detail.open').isVisible());assert.equal(await page.locator('#m-detail .td-title').textContent(),before);if(process.env.DEMO_SCREENSHOTS)await page.screenshot({path:path.join(process.env.DEMO_SCREENSHOTS,style+'-task-detail.png'),animations:'disabled'});}
 await page.locator('#m-detail [data-close]').first().click();
 const admin=await browser.newPage({viewport:{width:1440,height:1000},serviceWorkers:'block',reducedMotion:'reduce'});admin.on('pageerror',e=>errors.push(e.message));admin.on('console',m=>{if(m.type()==='error')consoleErrors.push(m.text());});await login(admin,a.users[1]);
 for(const route of ['/admin','/admin/analysis','/admin/storage','/admin/ai-usage','/admin/support','/admin/docs']){await admin.goto(base+route);for(const width of [390,820,1440]){await admin.setViewportSize({width,height:1000});for(const mode of ['light','dark'])for(const style of ['glass','aurora']){await theme(admin,style,mode);await check(admin,'admin '+route+' '+width+' '+style+' '+mode);}}}
 console.log('PASS 72 admin page/style/theme/width checks');
 await page.goto(base+'/dashboard');await page.setViewportSize({width:1440,height:1000});
 for(const style of ['glass','aurora']){await theme(page,style,'dark');await page.locator('.sb-rail-btn').click();await page.waitForFunction(()=>document.documentElement.classList.contains('sb-rail'));assert(await page.locator('.sidebar').evaluate(el=>el.getBoundingClientRect().width<100));await check(page,'collapsed sidebar '+style);await page.locator('.sb-rail-btn').click();await page.waitForFunction(()=>!document.documentElement.classList.contains('sb-rail'));}
 console.log('PASS collapsed sidebar in both styles');
 assert.deepEqual(consoleErrors,[]);
assert.deepEqual(errors,[]);assert.deepEqual(failed,[]);console.log('PASS '+checks+' responsive checks, task popup, no JavaScript errors or HTTP 500');
 }finally{await browser.close();driver('tests/workflow/audit-driver.php',{action:'cleanup',users:f.users});driver('tests/brand/local-driver.php',{action:'cleanup',users:a.users});}
})().catch(e=>{console.error(e);process.exit(1);});
