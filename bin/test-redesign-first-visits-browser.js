/* ثبت‌نام و تورهای واقعی؛ فعال‌سازی/پاکسازی فقط برای دادهٔ جدید در دیتابیس _test. */
const {chromium}=require('playwright'),assert=require('assert'),path=require('path'),fs=require('fs'),{execFileSync}=require('child_process');
const base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094',php=process.env.PHP_BIN||'php',mobile='09987'+String(Math.floor(100000+Math.random()*900000)),password='Tour'+require('crypto').randomBytes(12).toString('hex')+'!';
const driver=action=>JSON.parse(execFileSync(php,[path.join(__dirname,'../tests/redesign/driver.php'),JSON.stringify({action,mobile})],{encoding:'utf8'}));
(async()=>{const b=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});let f;try{
 const p=await b.newPage({viewport:{width:1440,height:1000},serviceWorkers:'block'}),errors=[],shown=[];p.setDefaultTimeout(20000);p.on('pageerror',e=>errors.push(e.message));p.on('request',r=>{if(r.url().endsWith('/tour')&&r.method()==='POST')shown.push(r.postData());});
 await p.goto(base+'/login?tab=register',{waitUntil:'domcontentloaded'});
 const signup=p.locator('#form-register'), continueSignup=()=>signup.locator('[data-register-next]').click();
 await signup.locator('[name=first_name]').fill('آموزش تست جدید');await continueSignup();
 assert(await signup.locator('#r-last').isVisible(), 'last name is required before proceeding');
 await signup.locator('[name=last_name]').fill('آزمایشی');await continueSignup();
 await signup.locator('[name=mobile]').fill(mobile);await continueSignup();
 await signup.locator('[data-register-skip-email]').click();
 await signup.locator('[name=password]').fill(password);await signup.locator('[name=password_confirm]').fill(password);await continueSignup();
 await signup.locator('.avatar-choice').first().click();
 await p.locator('#form-register [type=submit]').click({noWaitAfter:true});await p.waitForURL(u=>u.pathname.endsWith('/login')&&!u.searchParams.has('tab'));
 f=driver('activate');assert.equal(f.tour,'p3:0','registration sets fresh per-page progress');assert(f.project,'sample project exists');
 await p.locator('#form-login [name=mobile]').fill(mobile);await p.locator('#form-login [name=password]').fill(password);await p.locator('#form-login [type=submit]').click({noWaitAfter:true});await p.waitForURL(u=>u.pathname.endsWith('/dashboard'));
 await p.locator('.tour-pop.in').waitFor();await p.locator('[data-tour-exit]').click();await p.locator('.tour').waitFor({state:'detached'});assert.equal(driver('inspect').tour,'p3:1');
 await p.reload();assert.equal(await p.locator('.tour').count(),0,'no dashboard replay');
 // The first projects visit uses actual soft navigation; other direct routes exercise non-click entry.
 await p.evaluate(()=>TK.visit(TK.url('/projects')));await p.locator('.tour-pop.in').waitFor();
 assert.deepEqual(await p.evaluate(()=>Object.keys(TK.boot().tour.pages)),['projects']);
 assert.equal((await p.locator('.tour-step').innerText()).trim(),'۱ / ۸');
 await p.locator('[data-tour-exit]').click();await p.locator('.tour').waitFor({state:'detached'});assert.equal(driver('inspect').tour,'p3:3');
 for(const route of ['/tasks','/board?project='+f.project,'/calendar','/notes','/projects/'+f.project+'/workflow','/projects/'+f.project+'/analytics']){
  await p.goto(base+route);await p.locator('.tour-pop.in').waitFor();await p.locator('[data-tour-exit]').click();await p.locator('.tour').waitFor({state:'detached'});await p.reload();assert.equal(await p.locator('.tour').count(),0,'does not repeat '+route);
  const guide = p.locator('#sb-user-menu [data-page-guide]');
  const expectedGuide = new URL(p.url());
  expectedGuide.searchParams.set('tour', 'start');
  const guideUrl = new URL(await guide.getAttribute('href'), p.url());
  assert.equal(guideUrl.pathname, expectedGuide.pathname);
  assert.equal(guideUrl.search, expectedGuide.search);
  if (route.endsWith('/workflow')) {
   assert.equal((await guide.textContent()).trim(), 'راهنمای فرآیند');
   await p.locator('[data-user-menu]').click();
   await guide.click();
   const counter = p.locator('.tour-step');
   const total = (await counter.innerText()).split('/')[1].trim();
   for (let i = 0; i < 5; i++) {
    await p.locator('[data-tour-ok]').click();
    assert.equal((await counter.innerText()).split('/')[1].trim(), total, 'workflow tour total stays fixed');
   }
   const practice = p.locator('[data-wf-role-settings]');
   assert.equal(await practice.isVisible(), false, 'spotlight waits for the real create button');
   await p.locator('[data-wf-add-status]').click();
   await practice.locator('.tour-pop.in').waitFor();
   await practice.locator('[data-wf-tour-target] [name=label]').waitFor();
   assert(await practice.locator('[data-tour-ok]').isDisabled(), 'empty title keeps the same onboarding step');
   await practice.locator('[name=label]').fill('تمرین');
   await practice.locator('[data-tour-ok]').click();
   await practice.locator('[data-wf-tour-target] [name=enabled]').waitFor();
   await practice.locator('[data-tour-ok]').click();
   await practice.locator('[value=save][data-wf-tour-target]').click();
   await practice.waitFor({state:'hidden'});
   await p.locator('[data-wf-node-edit="practice_status"][data-wf-tour-target]').waitFor();
   assert.equal(await p.locator('[data-status="practice_status"]').count(), 1);
   await p.locator('[data-tour-exit]').click();
   await p.locator('[data-status="practice_status"]').waitFor({state:'detached'});
  }
 }
 // Another browser/session must read the same account history from the database.
 const c=await b.newContext({serviceWorkers:'block'}),other=await c.newPage();await other.goto(base+'/login',{waitUntil:'domcontentloaded'});await other.locator('#form-login [name=mobile]').fill(mobile);await other.locator('#form-login [name=password]').fill(password);await other.locator('#form-login [type=submit]').click({noWaitAfter:true});await other.waitForURL(u=>u.pathname.endsWith('/dashboard'));assert.equal(await other.locator('.tour').count(),0,'history shared across sessions');await c.close();
 const progress = driver('inspect').tour;
 await p.setViewportSize({width:390,height:900});
 await p.goto(base+'/dashboard');
 await p.locator('[data-sidebar]').click();
 await p.locator('[data-user-menu]').click();
 await p.locator('#sb-user-menu [data-page-guide]').click();
 await p.locator('.tour-pop.in').waitFor();
 const dashboardTargets = ['.ux-welcome', '.ux-metrics', '.ux-work', '[data-dashboard-report]', '#dash-wait'];
 for (const selector of dashboardTargets) {
  await p.waitForFunction(selector => {
   const target = document.querySelector(selector)?.getBoundingClientRect();
   const ring = document.querySelector('.tour-ring')?.getBoundingClientRect();
   return !!target && !!ring && ring.width > 0 && ring.left <= target.left + 1 &&
    ring.right >= Math.min(target.right, innerWidth) - 1 && ring.bottom > target.top && ring.top < target.bottom;
  }, selector);
  await p.locator('[data-tour-ok]').click();
 }
 await p.locator('[data-tour-exit]').click();
 await p.locator('.tour').waitFor({state:'detached'});
 assert.equal(driver('inspect').tour, progress, 'manual replay preserves per-page progress');
 driver('restrict-board');
 const locked = await p.goto(base+'/board?project='+f.project,{waitUntil:'domcontentloaded'});
 assert.equal(locked.status(),200);
 await p.getByRole('heading',{name:'دسترسی به این بخش فعال نیست'}).waitFor();
 assert.equal(await p.locator('#kb-board').count(),0);
 await p.locator('.tour-pop.in').waitFor();
 assert.equal(await p.evaluate(()=>TK.boot().tour.page),'board-locked');
 await p.locator('[data-tour-exit]').click();
 await p.locator('.tour').waitFor({state:'detached'});
 const blocked = await p.request.get(base+'/board/projects',{headers:{Accept:'application/json'}});
 assert.equal(blocked.status(),403);
 assert.deepEqual(errors,[]);console.log('PASS registration, independent first visits, reload, second session, manual mobile replay and restricted board screen.');
}finally{await b.close();if(f)driver('cleanup');}})().catch(e=>{console.error(e);process.exit(1);});
