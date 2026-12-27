const {chromium}=require('playwright'),{execFileSync}=require('child_process'),path=require('path'),assert=require('assert');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const run=(file,data)=>JSON.parse(execFileSync(php,[root+'/'+file,JSON.stringify(data)])),brand=data=>run('tests/brand/local-driver.php',data),f=brand({action:'fixture'}),made=[];
(async()=>{let b;try{
 run('tests/admin/user-mutations-driver.php',{action:'promote',pid:f.users[0].pid});
 b=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});
 const login=async(user)=>{const context=await b.newContext({serviceWorkers:'block'}),p=await context.newPage();await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(user.mobile);await p.locator('[name=password]').first().fill(user.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));await p.goto(base+'/admin');return p;};
 const limited=await login(f.users[0]),manager=await login(f.users[1]),mobile='099'+String(Math.floor(10000000+Math.random()*89999999)),payload={first_name:'معماری آزمایشی',last_name:'ثبت',mobile,password:'Modular-User!12345',role:'super',status:'active',task_quota_tier:'professional'};
 const post=(p,url,data)=>p.evaluate(async({url,data})=>{const r=await TK.post(url,data);return {ok:TK.ok(r),message:r.message};},{url,data});
 let r=await post(limited,'/admin/users',payload);assert(r.ok,JSON.stringify(r));let target=run('tests/admin/user-mutations-driver.php',{action:'state',mobile});assert(target);made.push({pid:target.pid});assert.equal(target.role,'user');assert.equal(target.task_quota_tier,'normal');
 r=await post(limited,'/admin/users/'+target.pid+'/update',{...payload,password:'',first_name:'معماری آزمایشی ویرایش',last_name:'جدید',admin_permissions:'["manage_admins"]'});assert(r.ok,JSON.stringify(r));target=run('tests/admin/user-mutations-driver.php',{action:'state',mobile});assert.equal(target.first_name,'معماری آزمایشی ویرایش');assert.equal(target.role,'user');
 r=await post(limited,'/admin/users/'+f.users[1].pid+'/status',{status:'blocked'});assert(!r.ok,'limited admin must not block another administrator');
 r=await post(manager,'/admin/users/'+target.pid+'/status',{status:'blocked'});assert(r.ok,JSON.stringify(r));assert.equal(run('tests/admin/user-mutations-driver.php',{action:'state',mobile}).status,'blocked');r=await post(manager,'/admin/users/'+target.pid+'/status',{status:'active'});assert(r.ok);
 r=await post(manager,'/admin/users/'+target.pid+'/update',{...payload,password:'New-Password!12345',role:'user',admin_password:'wrong'});assert(!r.ok,'password reset requires administrator password');
 r=await post(manager,'/admin/users/'+target.pid+'/update',{...payload,password:'New-Password!12345',role:'user',admin_password:f.users[1].password});assert(r.ok,JSON.stringify(r));
 console.log('PASS native admin user creation/edit/block/unblock/password step-up; limited admin cannot set privileged role/tier or block another administrator');
}finally{await b?.close();brand({action:'cleanup',users:[...made,...f.users]});}})().catch(e=>{console.error(e);process.exit(1)});
