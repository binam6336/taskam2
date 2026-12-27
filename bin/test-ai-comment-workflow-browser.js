const fs=require('fs'),path=require('path'),assert=require('assert'),{execFileSync}=require('child_process'),{chromium}=require('playwright');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094',envPath=path.join(root,'.env');
assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const run=(file,data)=>JSON.parse(execFileSync(php,[root+'/'+file,JSON.stringify(data)]));
// Refuse before touching an .env that is not an explicitly isolated test database.
execFileSync(php,['-r',`require $argv[1].'/laravel/bootstrap/runtime.php';if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);`,root]);
const original=fs.readFileSync(envPath);let f,browser;
(async()=>{try{
 let env=original.toString();for(const [key,value]of Object.entries({APP_KEY:'',AI_ENABLED:'true',AGNES_API_KEY:'local-intent-test-no-external-provider',AGNES_API_URL:'https://fixture.invalid/v1/chat/completions'})){const re=new RegExp('^'+key+'=.*$','m');env=re.test(env)?env.replace(re,key+'='+value):env+'\n'+key+'='+value;}fs.writeFileSync(envPath,env);
 f=run('tests/workflow/audit-driver.php',{action:'fixture'});
 execFileSync(php,['-r',`require $argv[1].'/laravel/bootstrap/app.php';if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);KarlixLaravel\\Shared\\Database\\DB::update('users',['task_quota_tier'=>'professional'],'id=?',[(int)$argv[2]]);`,root,String(f.users.actor.id)]);
 browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});const p=await browser.newPage({serviceWorkers:'block'}),errors=[];p.setDefaultTimeout(15000);p.on('pageerror',e=>errors.push(e.message));
 await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(f.users.actor.mobile);await p.locator('[name=password]').first().fill(f.users.actor.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));
 await p.goto(base+'/board?project='+f.projects.A);await p.evaluate(id=>TK.tasks.open(id),f.tasks.A);await p.locator('#f-note [name=note]').fill('@کارلیکس تکمیل کن تسک رو');
 const [response]=await Promise.all([p.waitForResponse(r=>r.url().endsWith('/tasks/'+f.tasks.A+'/notes')&&r.request().method()==='POST'),p.locator('#f-note').getByRole('button',{name:'ثبت یادداشت',exact:true}).click()]);const saved=await response.json();assert(saved.assistant);
 await p.waitForFunction(id=>document.querySelector('#kb-task-'+id)?.closest('[data-col]')?.dataset.col==='done',f.tasks.A);const after=await p.evaluate(id=>TK.get('/tasks/'+id),f.tasks.A);assert(after.task.is_completed);assert.equal(after.task.notes.find(n=>n.id===saved.assistant).ai_state,'done');assert(after.task.notes.some(n=>n.is_ai),'real bot reply is present');assert.equal(await p.locator('[data-ai-decision=confirm]').count(),0,'no confirmation button for status action');
 await p.reload();await p.evaluate(id=>TK.tasks.open(id),f.tasks.A);const reloaded=await p.evaluate(id=>TK.get('/tasks/'+id),f.tasks.A);assert(reloaded.task.is_completed);assert.equal(await p.locator('[data-ai-decision=confirm]').count(),0);assert.deepEqual(errors,[]);
 console.log('PASS actual comment form, empty APP_KEY, workflow planning→done, automatic completion without confirmation, persisted after reload and updates Kanban; no provider call.');
}finally{try{await browser?.close();if(f)run('tests/workflow/audit-driver.php',{action:'cleanup',users:f.users});}finally{fs.writeFileSync(envPath,original);}}})().catch(e=>{console.error(e);process.exit(1)});
