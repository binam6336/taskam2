/* نیازمندی تست: Playwright و axe-core در NODE_PATH؛ فقط دیتابیس با پسوند _test. */
const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),fs=require('fs'),path=require('path');
const repo=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8082';
const driver=data=>JSON.parse(execFileSync(php,[path.join(repo,'tests/workflow/local-driver.php'),JSON.stringify(data)]));
const f=driver({action:'fixture'}),axe=fs.readFileSync(require.resolve('axe-core/axe.min.js'),'utf8'),report={tokens:[],axe:[],layouts:[]};
execFileSync(php,[path.join(repo,'tests/dashboard/local-driver.php'),JSON.stringify(f)]);
(async()=>{let b,p;const errors=[];try{
 b=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});p=await b.newPage({viewport:{width:1440,height:1080},hasTouch:true,serviceWorkers:'block'});p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(m.type()==='error'&&/Content Security Policy|violates.*directive/i.test(m.text()))errors.push(m.text());});
 const login=async user=>{await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(user.mobile);await p.locator('[name=password]').first().fill(user.password);await p.locator('form[action$="/login"] button[type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));};
 await login(f.users.creator);await p.goto(base+'/dashboard');await p.locator('.page-dashboard').waitFor();
 const theme=async value=>p.evaluate(value=>{document.documentElement.dataset.theme=value;document.documentElement.dataset.mode=value.endsWith('dark')?'dark':'light';document.dispatchEvent(new CustomEvent('tk:theme'));},value);
 const matrix=()=>p.evaluate(()=>{
   const c=getComputedStyle(document.body),canvas=document.createElement('canvas');canvas.width=canvas.height=1;const ctx=canvas.getContext('2d'),el=document.createElement('span');document.body.appendChild(el);
   const rgb=value=>{el.style.color=value;ctx.clearRect(0,0,1,1);ctx.fillStyle=getComputedStyle(el).color;ctx.fillRect(0,0,1,1);return [...ctx.getImageData(0,0,1,1).data].slice(0,3);};
   const lum=rgb=>rgb.map(v=>{v/=255;return v<=.04045?v/12.92:((v+.055)/1.055)**2.4;}).reduce((a,v,i)=>a+v*[.2126,.7152,.0722][i],0);
   const ratio=(a,b)=>{const x=lum(rgb(a)),y=lum(rgb(b));return (Math.max(x,y)+.05)/(Math.min(x,y)+.05);},v=k=>c.getPropertyValue(k).trim(),out=[];
   const add=(name,ink,bg,min)=>out.push({name,ratio:+ratio(ink,bg).toFixed(3),min});
   for(const bg of ['--c-page','--c-card','--c-subtle','--c-hover','--c-input','--c-sel','--c-sel-strong'])for(const ink of ['--text','--muted','--faint','--main-ink'])add(ink+' / '+bg,v(ink),v(bg),4.5);
   for(const bg of ['--btn-bg','--btn-bg-hover'])add('button / '+bg,'#fff',v(bg),4.5);
   for(const state of ['danger','warn','info','ok'])add(state,v('--'+state+'-ink'),v('--'+state+'-bg'),4.5);
   for(const bg of ['--c-card','--c-input','--c-hover'])add('control / '+bg,v('--control-border'),v(bg),3);
   for(const bg of ['--c-card','--c-page','--c-input'])add('focus / '+bg,v('--focus-ring'),v(bg),3);
   el.remove();return out;
 });
 const audit=async label=>{await p.evaluate(axe);const r=await p.evaluate(()=>axe.run(document,{runOnly:{type:'rule',values:['color-contrast','aria-valid-attr-value','aria-required-attr','duplicate-id-aria','button-name','link-name']}}));report.axe.push({label,violations:r.violations.map(v=>({id:v.id,nodes:v.nodes.map(n=>({target:n.target,summary:n.failureSummary}))})),incomplete:r.incomplete.map(v=>({id:v.id,nodes:v.nodes.length}))});assert.deepEqual(r.violations.map(v=>({id:v.id,targets:v.nodes.map(n=>n.target)})),[],label);};
 for(const width of [1440,820,390]){
  await p.setViewportSize({width,height:1080});
  for(const palette of ['violet','green','momentum'])for(const mode of ['dark','light']){
   const name=palette+'-'+mode;await theme(name);await p.screenshot({path:'/tmp/kx-dashboard-ui-'+name+'-'+width+'.png',fullPage:true,animations:'disabled'});
   const overflow=await p.evaluate(()=>document.documentElement.scrollWidth-innerWidth);assert(overflow<=1,name+' '+width+' horizontal overflow');
   const positions=await p.locator('[data-dash-period]').evaluateAll(els=>els.map(el=>({id:el.id,y:el.getBoundingClientRect().y,display:getComputedStyle(el).display,hidden:el.hidden})));assert.deepEqual(positions.map(x=>x.id),['dash-sec-today','dash-sec-late','dash-sec-soon']);assert(positions.every((x,i)=>!x.hidden&&x.display!=='none'&&(!i||x.y>positions[i-1].y)));
   const values=await matrix();report.tokens.push({name,width,values});report.layouts.push({name,width,overflow});
   if(palette==='violet')await audit(name+' '+width);
  }
 }
 const failures=report.tokens.flatMap(t=>t.values.filter(x=>x.ratio<x.min).map(x=>({theme:t.name,width:t.width,...x})));assert.deepEqual(failures,[],JSON.stringify(failures));
 console.log('PASS all six theme palettes at 390/820/1440: visible priority order, no overflow and measured text/control/focus contrast pairs');
 await theme('violet-dark');await p.setViewportSize({width:1440,height:1080});
 const today=p.locator('#dash-sec-today');assert.equal(await today.locator('.dash-task:visible').count(),4);const total=await today.locator('.dash-task').count();assert(total>4);await today.locator('[data-dash-more]').click();assert.equal(await today.locator('.dash-task:visible').count(),total);await today.locator('[data-dash-more]').click();assert.equal(await today.locator('.dash-task:visible').count(),4);
 await p.locator('[data-dash-prio=high]').click();assert.equal(await p.locator('.dash-task:visible:not([data-prio=high])').count(),0);await p.evaluate(()=>document.dispatchEvent(new CustomEvent('tk:live')));assert.equal(await p.locator('.dash-task:visible:not([data-prio=high])').count(),0);await p.locator('[data-dash-prio=all]').click();
 await p.locator('[data-dash-tab=late]').click();assert.equal(await p.locator('#dash-period-late').evaluate(el=>el===document.activeElement),true);assert(await p.locator('#dash-sec-today').isVisible());await p.locator('[data-dash-tab=today]').focus();await p.keyboard.press('ArrowLeft');assert.equal(await p.locator('[data-dash-tab=late]').evaluate(el=>el===document.activeElement),true);
 const first=today.locator('.dash-task:visible').first();await first.focus();await p.keyboard.press('ArrowDown');assert.equal(await today.locator('.dash-task:visible').nth(1).evaluate(el=>el===document.activeElement),true);await first.click();await p.locator('#detail-body .td-title').waitFor();await p.locator('#m-detail [data-close]').first().click();
 await p.locator('#btn-new-task').click();await p.locator('#m-task.open').waitFor();await p.locator('#m-task [data-close]').first().click();
 await p.locator('#nt-btn').click();assert(await p.locator('#nt-panel').isVisible());await p.locator('[data-nt-close]').click();
 const details=p.locator('[data-dashboard-report]');await details.locator('summary').focus();await p.keyboard.press('Space');await p.locator('#ch-trend svg').waitFor();assert.equal(await p.locator('#ch-ratio svg').count(),1);assert.equal(await p.locator('#ch-prio svg').count(),1);await p.screenshot({path:'/tmp/kx-dashboard-reports-dark.png',fullPage:true,animations:'disabled'});await audit('expanded reports dark');
 await theme('violet-light');await p.screenshot({path:'/tmp/kx-dashboard-reports-light.png',fullPage:true,animations:'disabled'});await audit('expanded reports light');assert(await p.locator('#ch-trend svg').getAttribute('viewBox'));
 await p.locator('.dash-side .dash-secondary > summary').click();assert(await p.locator('.dash-kv').isVisible());assert(await p.locator('.dash-team').isVisible());
 console.log('PASS priority filter, live refresh, all loaded rows, jump/keyboard navigation, task details, task creation, notifications, secondary data and all three charts');
 for(const route of ['/tasks','/projects','/board?project='+f.project,'/profile']){
  await p.goto(base+route);for(const mode of ['dark','light']){await theme('violet-'+mode);await p.screenshot({path:'/tmp/kx-page-'+route.split('?')[0].slice(1)+'-'+mode+'.png',animations:'disabled'});await audit(route+' '+mode);}
 }
 console.log('PASS sampled tasks, projects, Kanban and profile retain their page structures and have no audited contrast/name/ARIA violations');
 await p.context().clearCookies();await login(f.users.outsider);await p.goto(base+'/dashboard');assert.equal(await p.locator('.dash-task').count(),0);assert.equal(await p.locator('[data-dash-period]').count(),3);await p.locator('[data-dashboard-report]>summary').click();await p.locator('#ch-trend .chart-empty').waitFor();assert.equal(await p.locator('#ch-ratio .chart-empty').count(),1);assert.deepEqual(errors,[]);
 console.log('PASS empty dashboard and empty charts; no JavaScript or CSP errors');
 }catch(e){if(p)await p.screenshot({path:'/tmp/kx-dashboard-ui-failure.png',fullPage:true,animations:'disabled'});throw e;}finally{fs.writeFileSync('/tmp/kx-dashboard-ui-report.json',JSON.stringify(report,null,2));await b?.close();driver({action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exitCode=1;});
