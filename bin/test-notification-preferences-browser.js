const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path'),fs=require('fs');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const run=(file,data)=>JSON.parse(execFileSync(php,[root+'/'+file,JSON.stringify(data)])),f=run('tests/workflow/audit-driver.php',{action:'fixture'}),driver=action=>run('tests/security/audit-driver.php',{action,fixture:f});
(async()=>{const b=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});try{
 const p=await b.newPage({serviceWorkers:'block'}),errors=[];p.on('pageerror',e=>errors.push(e.message));
 const login=async page=>{await page.goto(base+'/login');await page.locator('[name=mobile]').first().fill(f.users.actor.mobile);await page.locator('[name=password]').first().fill(f.users.actor.password);await page.locator('#form-login [type=submit]').click();await page.waitForURL(u=>!u.pathname.endsWith('/login'));};await login(p);
 const panel=p.locator('#nt-panel'),toggle=key=>panel.locator(`[data-notif-key=${key}]`);
 const open=async()=>{if(!(await panel.isVisible()))await p.locator('#nt-btn').click();await toggle('enabled').waitFor();};
 const change=async(key,value)=>{await open();if(await toggle(key).isChecked()===value)return;const response=p.waitForResponse(r=>r.url().endsWith('/notifications/preferences')&&r.request().method()==='POST');await toggle(key).setChecked(value);const r=await response;assert.equal(r.status(),200,await r.text());await p.waitForFunction(()=>document.querySelector('[data-notif-key=enabled]').disabled===false);assert.equal(await toggle(key).isChecked(),value);};
 await open();assert.equal(await panel.locator('[role=switch]').count(),5);assert.equal(await panel.locator('[data-nt-list],[data-nt-all]').count(),0);
 await change('reminders',false);await change('enabled',false);for(const key of ['reminders','overdue','colleagues','karlix'])assert(await toggle(key).isDisabled());assert(await panel.locator('fieldset').evaluate(e=>parseFloat(getComputedStyle(e).opacity)<0.6));
 await change('enabled',true);assert(!(await toggle('reminders').isChecked()));assert(await toggle('overdue').isEnabled());
 await change('overdue',false);await change('colleagues',false);await change('karlix',false);await p.reload();await open();for(const key of ['reminders','overdue','colleagues','karlix'])assert(!(await toggle(key).isChecked()));
 assert.equal((await p.request.post(base+'/notifications/preferences',{data:{key:'enabled',enabled:'0'}})).status(),419,'CSRF cannot be bypassed');
 const invalid=await p.evaluate(()=>TK.post('/notifications/preferences',{key:'admin_role',enabled:'1'}));assert.equal(invalid.status,'error');
 const spoof=await p.evaluate(user=>TK.post('/notifications/preferences',{key:'overdue',enabled:'1',user_id:user}),f.users.owner.pid);assert.equal(spoof.status,'success');const inspected=driver('notification_inspect');assert.equal(inspected.actor.overdue,true);assert.deepEqual(inspected.owner,{enabled:true,reminders:true,overdue:true,colleagues:true,karlix:true},'other account unchanged');
 // A failed save rolls the visible switch back.
 await p.route('**/notifications/preferences',route=>route.request().method()==='POST'?route.fulfill({status:422,contentType:'application/json',body:JSON.stringify({status:'error',message:'خطای آزمایشی ذخیره'})}):route.continue(),{times:1});
 await toggle('colleagues').check();await p.waitForFunction(()=>!document.querySelector('[data-notif-key=enabled]').disabled);assert(!(await toggle('colleagues').isChecked()));await p.unroute('**/notifications/preferences');
 const seed=driver('notification_messages'),poll=async()=>{const r=await p.request.get(base+'/live/poll?scope=dashboard&last_msg='+seed.baseline);assert.equal(r.status(),200);return r.json();};
 await change('colleagues',true);let r=await poll();assert.equal(r.messages.length,1);assert.equal(r.messages[0].kind,'chat');
 await change('colleagues',false);await change('karlix',true);r=await poll();assert.equal(r.messages.length,1);assert.equal(r.messages[0].kind,'system');
 await change('enabled',false);r=await poll();assert.equal(r.messages.length,0);assert(r.msg_base,'disabled notifications still advance cursor');assert.equal(driver('notification_inspect').messages,3,'messages were delivered and retained');
 await change('enabled',true);
 const out=process.env.KARLIX_TEST_SCREENSHOTS;if(out)fs.mkdirSync(out,{recursive:true});
 for(const width of [390,820,1440])for(const mode of ['light','dark']){await p.setViewportSize({width,height:900});await p.evaluate(mode=>{document.documentElement.dataset.mode=mode;document.documentElement.dataset.theme='violet-'+mode;},mode);await open();const rect=await panel.boundingBox();assert(rect.x>=0&&rect.x+rect.width<=width+1&&rect.y+rect.height<=901);if(out)await p.screenshot({path:path.join(out,'preferences-'+width+'-'+mode+'.png'),animations:'disabled'});}
 await p.keyboard.press('Escape');assert(await panel.isHidden());
 const second=await b.newPage({serviceWorkers:'block'});await login(second);await second.locator('#nt-btn').click();await second.locator('[data-notif-key=colleagues]').waitFor();assert(!(await second.locator('[data-notif-key=colleagues]').isChecked()));assert(await second.locator('[data-notif-key=karlix]').isChecked());await second.close();assert.deepEqual(errors,[]);
 console.log('PASS five AJAX switches, master disabled/dim state, reload + second-session persistence, failed-save rollback, CSRF/invalid-key/account isolation, live category filtering with chat retention, and six theme/viewport layouts.');
}finally{await b.close();run('tests/workflow/audit-driver.php',{action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exit(1);});
