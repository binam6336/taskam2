/* مرورگر واقعی و دیتابیس جداگانه: دو سبک × ۱۰ رنگ، ناوبری نرم و بازگشت. */
const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const {execFileSync}=require('node:child_process');
const fs=require('node:fs');
const path=require('node:path');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php';
const base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';
assert(['localhost','127.0.0.1'].includes(new URL(base).hostname),'فقط محیط محلی');
const fixture=data=>JSON.parse(execFileSync(php,[root+'/tests/workflow/audit-driver.php',JSON.stringify(data)]));
const styles=['glass','aurora'];
const colors=['violet','indigo','blue','cyan','teal','emerald','lime','amber','coral','rose'];
(async()=>{
 const f=fixture({action:'fixture',ui_bugs:true,ui_colleagues:true});
 const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
 try{
  const p=await browser.newPage({viewport:{width:1440,height:1000},serviceWorkers:'block',reducedMotion:'reduce'});
  const errors=[],posts=[];p.on('pageerror',e=>errors.push(e.message));
  p.on('request',r=>{if(r.method()==='POST') posts.push(r.url());});
  await p.goto(base+'/login');
  await p.locator('[name=mobile]').first().fill(f.users.actor.mobile);
  await p.locator('[name=password]').first().fill(f.users.actor.password);
  await p.locator('#form-login [type=submit]').click();
  await p.waitForURL(/dashboard/); await p.locator('#design-lab').waitFor();
  await p.waitForFunction(()=>window.TK?.charts);
  assert.equal(await p.locator('.topbar [data-demo-select-style]').count(),2);
  assert.equal(await p.locator('[data-demo-select-color]').count(),10);
  assert.equal(await p.locator('[data-demo-select-secondary]').count(),10);
  const scope=await p.evaluate(()=>{window.__demoPage='same-document';return document.body.dataset.layout});
  assert.equal(scope,'app');
  const metrics=()=>p.evaluate(()=>{const lab=document.getElementById('design-lab');const cs=getComputedStyle(document.documentElement);return {style:document.documentElement.dataset.demoStyle,color:document.documentElement.dataset.demoColor,secondary:document.documentElement.dataset.demoSecondary,accent:cs.getPropertyValue('--main').trim(),radius:cs.getPropertyValue('--demo-radius').trim(),bg:cs.getPropertyValue('--bg').trim(),scheme:cs.colorScheme,overflow:document.documentElement.scrollWidth>innerWidth+2,labOverflow:lab?lab.scrollWidth>lab.clientWidth+2:false,doc:window.__demoPage};});
  const selectStyle=key=>p.locator('[data-demo-select-style="'+key+'"]').click();
  const selectColor=async key=>{const panel=p.locator('.design-colors');if(!await panel.getAttribute('open').then(x=>x!==null))await panel.locator('summary').click();await p.locator('[data-demo-select-color="'+key+'"]').click();};
  let total=0; const signatures=new Set();
  for(const width of [1440,820,390]){
   await p.setViewportSize({width,height:1000});
   for(const style of styles){
    await selectStyle(style);
    const accents=new Set();
    for(const color of colors){
     await selectColor(color);
     const m=await metrics();
     assert.equal(m.style,style);assert.equal(m.color,color);assert.equal(m.doc,'same-document');
     assert.equal(await p.locator('[data-demo-select-color][aria-pressed=true]').count(),1);
     assert.equal(await p.locator('[data-demo-select-style][aria-pressed=true]').count(),1);
     assert(!m.overflow&&!m.labOverflow,JSON.stringify({width,style,color,m}));
     accents.add(m.accent);total++;
    }
    assert.equal(accents.size,10,'ده رنگ متمایز در '+style);
    await selectColor('violet');
    if(width===1440){const m=await metrics();signatures.add(await p.locator('.kx-dashboard-overview').evaluate(el=>getComputedStyle(el).gridTemplateColumns)+'|'+m.radius);}
    if(process.env.DEMO_SCREENSHOTS&&(width===1440||width===390)){
     await p.locator('.design-colors').evaluate(el=>el.open=false);
     fs.mkdirSync(process.env.DEMO_SCREENSHOTS,{recursive:true});
     await p.evaluate(()=>scrollTo(0,0));await p.screenshot({path:path.join(process.env.DEMO_SCREENSHOTS,style+'-'+width+'.png')});
    }
   }
   console.log('PASS 20 style/palette combinations at '+width+'px');
  }
  assert.equal(signatures.size,2);
  for(const style of styles){await selectStyle(style);await selectColor('violet');
   const secondaryValues=new Set();for(const color of colors){
    if(!await p.locator('.design-colors').getAttribute('open').then(x=>x!==null))await p.locator('.design-colors summary').click();
    await p.locator('[data-demo-select-secondary="'+color+'"]').click();
    const m=await metrics();assert.equal(m.color,'violet');assert.equal(m.secondary,color);assert.equal(await p.locator('[data-demo-select-secondary][aria-pressed=true]').count(),1);
    secondaryValues.add(await p.evaluate(()=>getComputedStyle(document.documentElement).getPropertyValue('--demo2-rgb')));
   }assert.equal(secondaryValues.size,10);
  }
  await p.reload();await p.locator('#design-lab').waitFor();assert.equal((await metrics()).secondary,'rose');await p.evaluate(()=>{window.__demoPage='same-document';});
  console.log('PASS 20 independent secondary palette selections and persistence');

  // هر دو سبک از حالت روشن و تیرهٔ فعلی پیروی می‌کنند.
  await p.setViewportSize({width:1440,height:1000});
  await p.evaluate(()=>{document.documentElement.dataset.mode='light';document.dispatchEvent(new CustomEvent('tk:theme'));});
  for(const style of styles){
   await selectStyle(style);
   for(const color of colors){await selectColor(color);const m=await metrics();assert.equal(m.scheme,'light');assert(!m.overflow&&!m.labOverflow,JSON.stringify({style,color,m}));total++;}
   await selectColor('violet');
   if(process.env.DEMO_SCREENSHOTS){await p.locator('.design-colors').evaluate(el=>el.open=false);await p.evaluate(()=>scrollTo(0,0));await p.screenshot({path:path.join(process.env.DEMO_SCREENSHOTS,style+'-light-1440.png')});}
  }
  console.log('PASS 20 light-preference combinations at 1440px');
  await selectStyle('glass');await selectColor('teal');
  // No request that writes account preferences is generated by the demo.
  assert(!posts.some(u=>u.includes('/profile/appearance')),'demo unexpectedly wrote account preferences');
  for(const style of styles){
   await selectStyle(style);
   for(const route of ['/projects','/tasks','/board?project='+f.projects.A,'/calendar','/notes','/colleagues','/chat','/support','/profile','/dashboard']){
    await p.evaluate(url=>TK.visit(url),base+route);
    await p.waitForURL(base+route);
    const m=await metrics();
    assert.equal(m.doc,'same-document',route);assert.equal(m.style,style,route);assert.equal(m.color,'teal',route);
    assert.equal(await p.locator('body[data-layout="app"]').count(),1,route);
    assert(await p.locator('#main-content').isVisible(),route);
   }
   console.log('PASS 10 soft navigation transitions: '+style);
  }

  // دو سبک اصلاح‌شده: کنترل‌های واقعی همکاران، حالت فهرست و کارت، انتخاب مرتب‌سازی و صفحه‌بندی.
  for (const style of ['glass','aurora']) {
   await selectStyle(style);
   await p.evaluate(url=>TK.visit(url),base+'/colleagues');await p.waitForURL(base+'/colleagues');
   await p.locator('.col-item').first().waitFor();
   assert.equal(await p.locator('.col-item').count(),3);
   const css=await p.locator('.col-actions').first().evaluate(el=>Array.from(el.querySelectorAll('button,a')).map(b=>({bg:getComputedStyle(b).backgroundImage+'|'+getComputedStyle(b).backgroundColor,color:getComputedStyle(b).color})));
   assert.equal(new Set(css.map(x=>x.bg)).size,4,'action hierarchy '+style);
   await p.locator('[data-add-to-project]').first().click();
   await p.locator('#m-add-proj.open').waitFor();
   await p.locator('#m-add-proj.open [data-close]').first().click();
   await p.locator('#m-add-proj.open').waitFor({state:'hidden'});
   const grid=p.locator('[data-col-view="grid"]'),list=p.locator('[data-col-view="list"]');
   await grid.click();assert.equal(await grid.getAttribute('aria-pressed'),'true');
   await list.click();assert.equal(await list.getAttribute('aria-pressed'),'true');
   await p.locator('#col-sort').selectOption('alpha');
   await p.waitForFunction(()=>document.querySelector('#col-sort')?.value==='alpha');
   for(const width of [1440,820,390]){
    await p.setViewportSize({width,height:900});
    assert(!(await metrics()).overflow,style+' colleagues '+width);
    assert(await p.locator('.col-actions .col-grow .lbl').first().evaluate(el=>el.getBoundingClientRect().width>10),style+' visible action label '+width);
    assert(await p.locator('.col-actions .col-grow').evaluateAll(bs=>bs.every(b=>{const r=b.getBoundingClientRect(),l=b.querySelector('.lbl').getBoundingClientRect();return l.left>=r.left-1&&l.right<=r.right+1;})),style+' labels contained '+width);
    if(process.env.DEMO_SCREENSHOTS)await p.screenshot({path:path.join(process.env.DEMO_SCREENSHOTS,style+'-colleagues-'+width+'.png')});
   }
   await p.setViewportSize({width:1440,height:1000});
   await p.evaluate(url=>TK.visit(url),base+'/dashboard');await p.waitForURL(base+'/dashboard');await p.locator('#design-lab').waitFor();
   console.log('PASS '+style+' colleague action hierarchy, grid/list, sort, 3 widths');
  }
  // 3D واقعی در سه محور و عمق Z، فقط در Aurora با ماوس و حرکت مجاز.
  await selectStyle('glass');
  await p.emulateMedia({reducedMotion:'no-preference'});
  await selectStyle('aurora');
  assert(await p.locator('[data-demo-enter]').count()>0,'entry animation absent');
  await p.waitForFunction(()=>document.querySelectorAll('[data-demo-enter]').length===0);
  const card=p.locator('.dash-stats > .stat').first();
  await card.scrollIntoViewIfNeeded();
  const box=await card.boundingBox();
  await p.mouse.move(box.x+box.width*.72,box.y+box.height*.27);
  const tilt=()=>card.evaluate(el=>({rx:parseFloat(el.style.getPropertyValue('--demo-rx')),ry:parseFloat(el.style.getPropertyValue('--demo-ry')),rz:parseFloat(el.style.getPropertyValue('--demo-rz')),z:parseFloat(el.style.getPropertyValue('--demo-z')),transform:getComputedStyle(el).transform}));
  await p.waitForFunction(()=>document.querySelector('.dash-stats > .stat[data-demo-tilting]')?.style.getPropertyValue('--demo-rz'));
  await p.waitForTimeout(260);
  const one=await tilt();
  assert(one.rx>0 && one.ry>0 && one.rz<0 && one.z>0 && one.transform.startsWith('matrix3d'),JSON.stringify(one));
  await p.mouse.move(box.x+box.width*.27,box.y+box.height*.72);
  await p.waitForTimeout(260);
  const two=await tilt();
  assert(two.rx<0 && two.ry<0 && two.rz<0 && two.z<=9,JSON.stringify(two));
  assert.equal(await p.locator('[data-demo-tilting]').count(),1);
  await p.mouse.move(2,2);
  await p.waitForFunction(()=>!document.querySelector('[data-demo-tilting]'));
  assert.equal(await card.evaluate(el=>el.style.getPropertyValue('--demo-rx')),'');
  await p.mouse.move(box.x+box.width*.72,box.y+box.height*.27);
  await p.waitForFunction(()=>document.querySelector('[data-demo-tilting]'));
  await p.emulateMedia({reducedMotion:'reduce'});
  await p.waitForFunction(()=>!document.querySelector('[data-demo-tilting]'));
  assert.equal(await p.evaluate(()=>getComputedStyle(document.body,'::before').animationName),'none');
  await p.mouse.move(box.x+box.width*.27,box.y+box.height*.72);
  assert.equal(await p.locator('[data-demo-tilting]').count(),0);
  await selectStyle('glass');
  assert(await p.evaluate(()=>getComputedStyle(document.querySelector('.sidebar')).backdropFilter.includes('blur')));
  assert.equal(await p.locator('[data-demo-enter]').count(),0);
  console.log('PASS Aurora 3-axis tilt and Z depth, entry/cleanup, reduced motion; Liquid Glass backdrop blur');
  await selectStyle('glass');
  await p.locator('#btn-new-task').click();
  await p.locator('#m-task.open').waitFor();
  await p.waitForFunction(()=>document.querySelector('#m-task')._snap!==undefined);
  const titleField=p.locator('#m-task.open [name=title]');await titleField.fill('پیش‌نویس حفظ‌شده');
  await p.evaluate(()=>document.querySelector('[data-demo-select-style=aurora]').click());
  assert.equal(await titleField.inputValue(),'پیش‌نویس حفظ‌شده');assert(await p.locator('#m-task.open').isVisible());
  await p.evaluate(()=>document.querySelector('[data-demo-select-style=glass]').click());
  assert.equal(await titleField.inputValue(),'پیش‌نویس حفظ‌شده');
  await p.locator('#m-task.open [data-close]').first().click();
  await p.locator('#tk-confirm.open [data-ok]').click();
  await p.locator('#m-task.open').waitFor({state:'hidden'});
  await p.locator('#nt-btn').click();await p.locator('#nt-panel').waitFor();await p.locator('[data-nt-close]').click();
  console.log('PASS task dialog and notifications');
  await p.reload();await p.locator('#design-lab').waitFor();assert.equal((await metrics()).style,'glass');assert.equal((await metrics()).color,'teal');
  if(!await p.locator('.design-colors').getAttribute('open').then(x=>x!==null))await p.locator('.design-colors summary').click();await p.locator('[data-demo-reset]').click();assert.equal((await metrics()).style,'glass');assert.equal((await metrics()).color,'violet');
  await p.reload();await p.locator('#design-lab').waitFor();assert.equal((await metrics()).style,'glass');
  await p.evaluate(()=>{const base=(document.querySelector('meta[name=base-url]').content||'/');localStorage.setItem('karlix.design-demo.v1:'+base,JSON.stringify({style:'editorial',color:'amber'}));});
  await p.reload();await p.locator('#design-lab').waitFor();assert.equal((await metrics()).style,'glass');assert.equal((await metrics()).color,'amber');
  assert.equal(await p.evaluate(()=>JSON.parse(localStorage.getItem('karlix.design-demo.v1:'+(document.querySelector('meta[name=base-url]').content||'/'))).style),'glass');
  const auth=await browser.newPage({serviceWorkers:'block'});await auth.goto(base+'/login');
  assert.equal(await auth.locator('script[src*="design-demo.js"]').count(),0);
  assert.equal(await auth.locator('link[href*="design-demo.css"]').count(),0);
  await auth.close();
  assert.deepEqual(errors,[]);
  console.log('PASS '+total+' combinations, persistence, valid default reset; no JS errors or appearance writes');
 }finally{await browser.close();fixture({action:'cleanup',users:f.users});}
})().catch(err=>{console.error(err);process.exit(1);});
