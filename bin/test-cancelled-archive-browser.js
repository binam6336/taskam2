const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';
assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const run=data=>JSON.parse(execFileSync(php,[root+'/tests/workflow/audit-driver.php',JSON.stringify(data)]));
const f=run({action:'fixture'});
const db=mode=>JSON.parse(execFileSync(php,['-r',`require $argv[1].'/app/bootstrap.php';require BASE_PATH.'/laravel/bootstrap/app.php';if(!str_ends_with((string)env('DB_NAME'),'_test'))exit(1);$f=json_decode($argv[2],true);$uid=$f['users']['actor']['id'];if($argv[3]==='prepare'){App\\Core\\DB::update('users',['task_quota_tier'=>'professional'],'id=?',[$uid]);App\\Core\\DB::update('tasks',['board_status'=>'cancelled','is_completed'=>0],'pid=?',[$f['tasks']['A']]);}echo json_encode(App\\Core\\DB::one('SELECT board_status,is_completed,archived_at FROM tasks WHERE pid=?',[$f['tasks']['A']]));`,root,JSON.stringify(f),mode]));
(async()=>{let browser;try{
 db('prepare');browser=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});const p=await browser.newPage({serviceWorkers:'block'}),errors=[];p.setDefaultTimeout(15000);p.on('pageerror',e=>errors.push(e.message));
 await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(f.users.actor.mobile);await p.locator('[name=password]').first().fill(f.users.actor.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));
 await p.goto(base+'/board?project='+f.projects.A);const card=p.locator('#kb-task-'+f.tasks.A);await card.waitFor();assert((await card.getAttribute('data-moves')).split(' ').includes('archived'));
 await card.focus();await card.press('Enter');await p.locator('[data-kb-to=archived]').click();await p.waitForFunction(id=>document.querySelector('#kb-task-'+id)?.closest('[data-col]')?.dataset.col==='archived',f.tasks.A);
 assert.equal(db('inspect').board_status,'cancelled');assert.equal(db('inspect').is_completed,0);assert(db('inspect').archived_at);
 await p.locator('[data-kb-archive-more]').click();const restore=p.locator('[data-kb-restore="'+f.tasks.A+'"]');await restore.waitFor();assert.equal(await restore.getAttribute('data-restore-status'),'cancelled');await restore.click();
 await p.waitForFunction(id=>document.querySelector('#kb-task-'+id)?.closest('[data-col]')?.dataset.col==='cancelled',f.tasks.A);assert.deepEqual(db('inspect'),{board_status:'cancelled',is_completed:0,archived_at:null});assert.deepEqual(errors,[]);
 console.log('PASS real browser: cancelled card archive option, AJAX archive, archive dialog restore to cancelled, persistent database state, no console errors.');
}finally{await browser?.close();run({action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exit(1)});
