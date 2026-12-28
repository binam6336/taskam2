const {request}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path'),fs=require('fs');
const php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094',root=path.join(__dirname,'..');
const driver=data=>JSON.parse(execFileSync(php,[root+'/tests/workflow/audit-driver.php',JSON.stringify(data)]));
(async()=>{const f=driver({action:'fixture'}),client=await request.newContext(),results=[];let checks=0;
 const check=(v,label)=>{assert(v,label);checks++;};
 const api=async(user,method,url,body,token)=>{const r=await client.fetch(base+url,{method,headers:{...(token===null?{}:{Authorization:'Bearer '+(token||f.users[user].token)}),Accept:'application/json'},...(body===undefined?{}:{data:body})});let json;try{json=await r.json();}catch{throw Error('Non-JSON '+method+' '+url+' '+r.status());}results.push({method,url:url.replace(/[a-z2-9]{12}/g,'<pid>'),http:r.status(),code:json.error_code});return {http:r.status(),json};};
 try{
  let r=await api('actor','GET','/api/v1/projects/show?id='+f.projects.A);check(r.http===200&&r.json.data.is_creator,'A creator visible '+JSON.stringify(r));
  r=await api('actor','POST','/api/v1/board/move',{id:f.tasks.A,status:'todo',expected_from:'planning'});check(r.http===200&&driver({action:'snapshot',task:f.tasks.A}).board_status==='todo','Manager can move A');check(r.json.data.allowed_moves.length>0,'Move response returns current allowed destinations');
  const original=driver({action:'snapshot',task:f.tasks.B});
  for(const [label,url,body] of [
   ['B transition','/api/v1/board/move',{id:f.tasks.B,status:'todo',expected_from:'planning'}],
   ['B title','/api/v1/tasks/update',{id:f.tasks.B,title:'نباید تغییر کند'}],
   ['B assignee','/api/v1/tasks/update',{id:f.tasks.B,assignee_id:f.users.actor.pid}],
   ['B project settings','/api/v1/projects/update',{id:f.projects.B,title:'نباید تغییر کند'}],
   ['B permission escalation','/api/v1/projects/member-permissions',{id:f.projects.B,user_id:f.users.target.pid,permissions:['manage_permissions']}],
  ]){r=await api('actor','POST',url,body);check(r.http>=400&&!r.json.success,label+' denied');}
  check(JSON.stringify(original)===JSON.stringify(driver({action:'snapshot',task:f.tasks.B})),'Denied requests leave task unchanged');
  r=await api('staff','POST','/api/v1/projects/member-permissions',{id:f.projects.B,user_id:f.users.target.pid,permissions:['edit_project']});check(!r.json.success&&r.http>=400,'Operational denial governs old permission API');
  for(const [path,body] of [['task-permissions',{permissions:['edit_info']}],['board-permissions',{permissions:['change_status']}],['member-role',{role:'admin'}]]){r=await api('staff','POST','/api/v1/projects/'+path,{id:f.projects.B,user_id:f.users.target.pid,...body});check(r.http===403&&!r.json.success,'Effective operational denial governs '+path);}
  r=await api('staff','GET','/api/v1/projects/show?id='+f.projects.B);check(r.http===200&&!r.json.data.my_permissions.includes('manage_permissions')&&!r.json.data.my_permissions.includes('edit_project'),'API reports effective permissions');check(r.json.data.members.filter(x=>x.user_id!==f.users.staff.pid).every(x=>x.email===null),'Denied permission does not expose member emails');
  r=await api('staff','POST','/api/v1/projects/'+f.projects.B+'/workflow',{routes:{member:'done',supervisor:'done',unit_manager:'done',admin:'done'},revision:''});check(r.http===409&&!r.json.success,'Legacy workflow writer cannot alter active designer');
  for(const action of ['status-key','preview','publish']) { r=await api('actor','POST','/api/v1/projects/'+f.projects.B+'/workflow/'+action,{});check(r.http===403,'Only authorized workflow publisher: '+action); }
  for(const url of ['/api/v1/projects/show?id='+f.projects.B,'/api/v1/board/list?project_id='+f.projects.B,'/api/v1/projects/'+f.projects.B+'/workflow']){r=await api('outsider','GET',url);check(r.http===404,'Outsider denied '+url);}
  for(const id of [f.tasks.B,f.tasks.private]){r=await api('outsider','POST','/api/v1/tasks/show',{id});check(r.http===404,'Outsider denied JSON task');}
  r=await api('actor','POST','/api/v1/tasks/show',{id:f.tasks.private});check(r.http===404,'Project membership cannot bypass confidential task');
  r=await api('actor','POST','/api/v1/tasks/update',{id:f.tasks.A,title:'نام مجاز',user_id:f.users.outsider.pid,is_completed:true,board_status:'done',blocked_at:'2026-01-01'});check(r.http===200,'Allowed field can be updated');const after=driver({action:'snapshot',task:f.tasks.A});check(after.user_id===f.users.actor.id&&!after.is_completed&&after.board_status==='todo','Mass assignment cannot change owner or workflow state');
  r=await api('actor','POST','/api/v1/tasks/update',{id:f.tasks.A,title:'ممنوع'},f.users.actor.read_token);check(r.http===403&&r.json.error_code==='TOKEN_READ_ONLY','Read-only token enforced');
  r=await api('actor','POST','/api/v1/tasks/show',{id:1});check(r.http===400,'Numeric identifiers rejected');
  r=await api('actor','POST','/api/v1/tasks/show',{id:'1 OR 1=1'});check(r.http===400,'Injected identifier rejected');
  r=await api('actor','GET','/api/v1/search?q='+encodeURIComponent("' OR 1=1 --"));check(r.http===200&&!JSON.stringify(r.json).includes(f.tasks.private),'Search input cannot reveal confidential task');
  const cors=await client.get(base+'/api/v1/me',{headers:{Authorization:'Bearer '+f.users.actor.token,Origin:'https://audit-untrusted.example.invalid'}});check(!cors.headers()['access-control-allow-origin'],'Untrusted browser origin does not receive CORS permission');
  const meta=await api('actor','GET','/api/v1');check(meta.http===200,'Public API index loads');const urls=Object.values(meta.json.data.endpoints).flat().map(x=>x.url);check(!urls.some(x=>/workflow|member-add|member-remove|member-permissions|task-permissions|board-permissions|member-role|workload/.test(x)),'Internal and disabled endpoints absent from public metadata');
  // Real CRUD on synthetic records; cleanup cascades only these users' records.
  r=await api('actor','POST','/api/v1/projects/create',{title:'پروژهٔ API',description:'تست قرارداد',priority_type:'percent'});check(r.http===200,'Project create');const project=r.json.data.id;
  r=await api('actor','POST','/api/v1/projects/update',{id:project,title:'پروژهٔ API ویرایش‌شده'});check(r.http===200&&r.json.data.title==='پروژهٔ API ویرایش‌شده','Project update');
  r=await api('actor','POST','/api/v1/labels/create',{project_id:project,title:'برچسب ممیزی',color:'purple'});check(r.http===200,'Label create');const label=r.json.data.id;
  r=await api('actor','POST','/api/v1/labels/update',{id:label,title:'برچسب ویرایش‌شده'});check(r.http===200,'Label update');
  r=await api('outsider','POST','/api/v1/labels/update',{id:label,title:'ممنوع'});check(r.http===404,'Cross-project label IDOR');
  r=await api('actor','POST','/api/v1/tasks/create',{project_id:project,title:'تسک قرارداد',subject_id:label,description:'<script>window.injected=true</script>',due_date:'2027-01-03',due_time:'10:15',reminder_every:10,reminder_unit:'minute'});check(r.http===200,'Task create');const task=r.json.data.id;check(typeof task==='string'&&r.json.data.reminder_every===10,'PID and reminder formats');
  r=await api('actor','POST','/api/v1/texts/create',{title:'یادداشت API',content:'محتوای تست'});check(r.http===200,'Text create');const text=r.json.data.id;
  r=await api('actor','POST','/api/v1/texts/update',{id:text,content:'محتوای اصلاح‌شده'});check(r.http===200,'Text update');
  r=await api('outsider','GET','/api/v1/texts/show?id='+text);check(r.http===404,'Personal text IDOR');
  const inventory=JSON.parse(execFileSync(php,[root+'/tests/workflow/api-contract.php'])),observed={},successes=[];
  for(const g of inventory.spec.groups)for(const e of g.endpoints){
   let url='/api/v1'+(e.path==='/'?'':e.path.replace('{project}',f.projects.A).replace('{meeting}','m2t3k4p5q6rs'));
   if(e.method==='GET'&&!e.path.includes('{meeting}')){
    const params={};for(const p of e.params){if(p.in!=='query')continue;if(p.name==='id')params.id=g.id==='texts'?text:g.id==='projects'?f.projects.A:f.tasks.A;else if(p.name==='project_id')params.project_id=f.projects.A;else if(p.name==='user_id')params.user_id=f.users.actor.pid;else if(p.name==='q')params.q='ممیزی';else if(p.name==='mobile')params.mobile=f.users.target.mobile;}
    if(e.path==='/colleagues/show')params.user_id=f.users.actor.pid;
    if(Object.keys(params).length)url+='?'+new URLSearchParams(params);
    r=await api('actor','GET',url);if(e.path==='/colleagues/show')check(r.http===404,'Non-colleague not disclosed');else {check(r.http===200&&r.json.success,'Authenticated GET '+e.path);if(e.path!=='/'&&!Array.isArray(e.example))for(const key of Object.keys(e.example||{}))check(key in (r.json.data||{}),'Response example field exists: '+e.path+' '+key);successes.push({path:e.path,keys:Object.keys(r.json.data||{}),exampleKeys:Object.keys(e.example||{})});}
   }
   if(e.method==='POST'||e.params.some(p=>p.required)){
    const invalidUrl='/api/v1'+e.path.replace('{project}',e.method==='POST'?f.projects.A:'p2t3k4p5q6rs').replace('{meeting}','m2t3k4p5q6rs');r=await api('actor',e.method,invalidUrl,e.method==='POST'?{}:undefined);check(r.http>=400&&r.http<500,'Validation boundary '+e.method+' '+e.path+' '+JSON.stringify(r));check(e.errors.some(x=>x.http===r.http&&x.code===r.json.error_code&&x.message===r.json.message),'Documented validation response agrees with HTTP '+e.path);observed[e.method+' '+e.path]={http:r.http,code:r.json.error_code,message:r.json.message,...(r.json.data?{data:r.json.data}:{})};
   }
  }
  for(const path of [...new Set(inventory.pages)]){const doc=await client.get(new URL(path,base).href);check(doc.status()===200,'Documentation page loads '+path);check(!/Undefined array key|Fatal error|Warning:/.test(await doc.text()),'Documentation has no PHP warnings');}
  for(const path of ['/docs/workflows','/docs/projects/member-add','/docs/projects/member-remove','/docs/projects/member-role','/docs/projects/member-permissions','/docs/projects/task-permissions','/docs/projects/board-permissions'])check((await client.get(base+path)).status()===404,'Internal docs page removed '+path);
  const swagger=await client.get(base+'/docs/openapi.json');check(swagger.status()===200&&Object.keys((await swagger.json()).paths).length>0,'Live OpenAPI renders');
  fs.writeFileSync('/tmp/kx-api-observed-errors.json',JSON.stringify(observed,null,2));fs.writeFileSync('/tmp/kx-api-success-contracts.json',JSON.stringify(successes,null,2));
  r=await api('actor','POST','/api/v1/texts/delete',{id:text});check(r.http===200,'Delete synthetic personal text');r=await api('actor','POST','/api/v1/labels/delete',{id:label});check(r.http===200,'Delete synthetic label');
  // Every actual API route: missing credentials must prevent reaching any mutation or provider call.
  for(const route of inventory.routes){const url=route.path.replace('{project}',f.projects.B).replace('{meeting}','m2t3k4p5q6rs');r=await api('actor',route.method,url,route.method==='POST'?{}:undefined,null);check(r.http===401||r.http===404,'Auth/ID boundary '+route.method+' '+url);check(!r.json.success,'No unauthenticated success');}
  const output={checks,results};fs.writeFileSync('/tmp/kx-api-workflow-audit.json',JSON.stringify(output,null,2));console.log('PASS '+checks+' assertions; cross-project roles, operational policy, IDOR, mass assignment, read tokens and all '+inventory.routes.length+' API authentication boundaries');
 }finally{await client.dispose();driver({action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exitCode=1;});
