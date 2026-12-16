/* صفحه و گزارش واقعی با fixture خصوصی؛ شامل بررسی داده، رنگ، فیلتر و دانلود خروجی‌ها. */
const {chromium}=require('playwright'),assert=require('assert'),fs=require('fs'),path=require('path'),{execFileSync}=require('child_process');
const f=JSON.parse(fs.readFileSync(process.env.KARLIX_TEST_FIXTURES||'/tmp/karlix-ui-fixtures.json')),base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094',out=process.argv[2]||'/tmp/karlix-redesign';
assert(f.testDatabase?.endsWith('_test'));fs.mkdirSync(out,{recursive:true});
const number=text=>Number(text.replace(/[۰-۹]/g,c=>'۰۱۲۳۴۵۶۷۸۹'.indexOf(c)).replace(/[^\d.-]/g,''));
(async()=>{const b=await chromium.launch({executablePath:'/usr/bin/chromium',args:['--no-sandbox']});try{
 const p=await b.newPage({viewport:{width:1440,height:1000},serviceWorkers:'block'}),errors=[],rows=[];p.setDefaultTimeout(45000);p.on('pageerror',e=>errors.push(e.message));
 await p.goto(base+'/login');await p.locator('#form-login [name=mobile]').fill(f.users.creator.mobile);await p.locator('#form-login [name=password]').fill(f.users.creator.password);await p.locator('#form-login [type=submit]').click({noWaitAfter:true});await p.waitForURL(u=>!u.pathname.endsWith('/login'));
 for(const width of [1440,820,390])for(const theme of ['violet-dark','violet-light']){
  await p.setViewportSize({width,height:1000});await p.context().addCookies([{name:'kx_theme',value:theme,url:base}]);
  for(const [name,route]of [['dashboard','/dashboard'],['tasks','/tasks'],['projects','/projects'],['board','/board?project='+f.project],['profile','/profile'],['analytics','/projects/'+f.project+'/analytics']]){
   const r=await p.goto(base+route);assert.equal(r.status(),200,name);await p.waitForTimeout(100);
   let baselineOverflow=0;
   const overflow=await p.evaluate(()=>Math.max(0,document.documentElement.scrollWidth-innerWidth));
   if(overflow>2){
    assert.notEqual(name,'analytics','analytics must fit the viewport');
    const handlers=[];
    for(const file of ['palette','workspace']){const body=execFileSync('git',['show',(process.env.KARLIX_UI_BASE_REV||'3c64ae5')+':public/assets/css/'+file+'.css'],{cwd:path.join(__dirname,'..'),encoding:'utf8'}),pattern='**/assets/css/'+file+'.css*',handler=route=>route.fulfill({contentType:'text/css',body});await p.route(pattern,handler);handlers.push([pattern,handler]);}
    await p.reload();await p.waitForTimeout(100);baselineOverflow=await p.evaluate(()=>Math.max(0,document.documentElement.scrollWidth-innerWidth));assert(overflow<=baselineOverflow,'no new overflow '+name);
    for(const [pattern,handler]of handlers)await p.unroute(pattern,handler);await p.reload();await p.waitForTimeout(100);
   }
   const color=await p.evaluate(()=>({secondary:getComputedStyle(document.body).getPropertyValue('--surface-2').trim(),bg:getComputedStyle(document.body).backgroundImage}));assert.notEqual(color.secondary.toLowerCase(),'#242131');if(theme.endsWith('light'))assert(color.bg.includes('gradient'));
   if(name==='analytics'){
    const t=await p.evaluate(()=>TK.boot().analytics.totals),actual=(await p.locator('.an-cards .num').allTextContents()).map(number);assert.deepEqual(actual,[t.total,t.done,t.review,t.open-t.review,t.overdue]);
    for(const id of ['ch-trend','ch-prio','ch-speed'])assert.equal(await p.locator('#'+id).count(),1);
    assert.equal(await p.locator('.an-members thead th').count(),8);assert.equal(await p.locator('.an-summary-guide').getAttribute('open'),null,'long definitions collapsed');
    await p.locator('.an-summary-guide summary').click();assert(await p.locator('.an-summary-guide').evaluate(el=>el.open));await p.locator('.an-summary-guide summary').click();
    await p.screenshot({path:path.join(out,`analytics-${theme}-${width}.png`),animations:'disabled'});
   }
   rows.push({width,theme,page:name,status:r.status(),secondary:color.secondary,overflow,baselineOverflow});
  }
 }
 await p.setViewportSize({width:1440,height:1000});
 const request=p.waitForResponse(r=>r.url().includes('/analytics/speed')&&r.url().includes('metric=count'));await p.locator('#sp-metric [data-v=count]').click();assert.equal((await request).status(),200);await p.waitForFunction(()=>TK.analyticsSpeed.metric==='count');
 const range=await p.locator('#sp-range button:not(.on)').first().getAttribute('data-v'),rangeResponse=p.waitForResponse(r=>r.url().includes('/analytics/speed')&&r.url().includes('range='+range));await p.locator('#sp-range button:not(.on)').first().click();assert.equal((await rangeResponse).status(),200);await p.waitForFunction(range=>TK.analyticsSpeed.range===range,range);
 // The PDF walks siblings of an-cards: all sections must remain in that traversal after the new layout.
 assert(await p.locator('.an-cards').evaluate(el=>{let ids=[];for(let n=el;n;n=n.nextElementSibling)ids.push(...[...n.querySelectorAll('[id]')].map(e=>e.id));return ['ch-trend','ch-prio','ch-speed'].every(id=>ids.includes(id));}));
 const formats=[['csv','csv'],['excel','xlsx']];if(process.env.KARLIX_TEST_PDF==='1')formats.push(['pdf','pdf']);
 for(const [type,extension]of formats){
  if(!(await p.locator('#an-reports details').evaluate(el=>el.open)))await p.locator('#an-reports summary').click();const downloaded=p.waitForEvent('download',{timeout:90000});await p.locator(`[data-report="${type}"]`).click();const d=await downloaded;assert.equal(await d.failure(),null);await d.saveAs(path.join(out,'project.'+extension));assert(fs.statSync(path.join(out,'project.'+extension)).size>500);
 }
 assert.deepEqual(errors,[]);fs.writeFileSync(path.join(out,'results.json'),JSON.stringify({rows,errors,filters:true,reports:formats.map(x=>x[1])},null,2));console.log('PASS 36 actual panel/theme/viewport cases, real KPI equality, chart/table preservation, expandable definitions, speed filters and CSV/XLSX downloads (PDF is opt-in via KARLIX_TEST_PDF=1).');
}finally{await b.close();}})().catch(e=>{console.error(e);process.exit(1);});
