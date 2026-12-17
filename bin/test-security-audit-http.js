const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const run=(file,data)=>JSON.parse(execFileSync(php,[root+'/'+file,JSON.stringify(data)])),f=run('tests/workflow/audit-driver.php',{action:'fixture'}),driver=(action,data={})=>run('tests/security/audit-driver.php',{action,fixture:f,...data});
(async()=>{const b=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});try{
 const s=driver('seed'),p=await b.newPage({serviceWorkers:'block'}),errors=[];p.on('pageerror',e=>errors.push(e.message));
 await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(f.users.actor.mobile);await p.locator('[name=password]').first().fill(f.users.actor.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));
 const query='?project='+f.projects.B+'&session='+s.session,transcript=()=>p.request.get(base+'/board/ai/session'+query),poll=()=>p.request.get(base+'/board/ai/status'+query+'&ref=ABCDEF0123456789');
 let r=await transcript();assert.equal(r.status(),200,await r.text());assert((await r.text()).includes(s.secret));r=await poll();assert.equal(r.status(),200);assert((await r.text()).includes(s.secret));
 r=await p.request.get(new URL(s.download,base).href);assert.equal(r.status(),200);assert((await r.text()).includes(s.secret));
 driver('revoke');r=await transcript();assert.equal(r.status(),200);assert(!(await r.text()).includes(s.secret));r=await poll();assert.equal(r.status(),200);assert(!(await r.text()).includes(s.secret));assert.equal((await p.request.get(new URL(s.download,base).href)).status(),404);
 const file=base+'/files/support_files/'+s.support;assert.equal((await p.request.get(file)).status(),404);
 driver('admin',{allowed:false});assert.equal((await p.request.get(file)).status(),404);assert.equal((await p.request.get(base+'/files/support_files/'+('a'.repeat(32))+'.txt')).status(),404);
 driver('admin',{allowed:true});r=await p.request.get(file);assert.equal(r.status(),200);assert.equal(await r.text(),'SYNTHETIC SUPPORT FILE');
 driver('remove_member');assert.equal((await transcript()).status(),404);assert.equal((await p.request.get(new URL(s.download,base).href)).status(),404);
 // The actual bundled Swagger renderer sanitizes untrusted OpenAPI descriptions.
 await p.route('**/docs/openapi*',route=>route.fulfill({contentType:'application/json',body:JSON.stringify({openapi:'3.0.3',info:{title:'Security regression',version:'1',description:'<img src=x onerror="window.securityAuditXss=true"><script>window.securityAuditXss=true</script>Visible description'},paths:{'/ping':{get:{summary:'Ping',responses:{200:{description:'OK'}}}}}})}));
 await p.goto(base+'/docs/swagger');await p.locator('.swagger-ui .opblock-tag').first().waitFor();await p.locator('.swagger-ui .opblock-tag').first().click();await p.locator('.swagger-ui .opblock').first().waitFor();assert.equal(await p.locator('#swagger [onerror],#swagger script').count(),0);assert(!(await p.evaluate(()=>window.securityAuditXss)));assert((await p.locator('#swagger').innerText()).includes('Visible description'));assert.deepEqual(errors,[]);
 console.log('PASS real HTTP transcript/poll/export before and after ACL revocation, project removal, support file permissions/404 parity and Swagger render + synthetic XSS sanitization.');
}finally{await b.close();driver('cleanup');run('tests/workflow/audit-driver.php',{action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exit(1);});
