/* آزمون دوربین بوم با ورودی واقعی موس/لمس و دادهٔ پروژهٔ آزمایشی. */
const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path');
const base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8082',php=process.env.PHP_BIN||'php';
const driver=d=>JSON.parse(execFileSync(php,[path.join(__dirname,'../tests/workflow/local-driver.php'),JSON.stringify(d)]).toString()),f=driver({action:'fixture'});
(async()=>{let browser,p;const errors=[];try{
 browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});const c=await browser.newContext({hasTouch:true,serviceWorkers:'block',viewport:{width:1440,height:1080}});p=await c.newPage();p.on('pageerror',e=>errors.push(e.message));p.on('console',m=>{if(m.type()==='error'&&/Content Security Policy|violates.*directive/i.test(m.text()))errors.push(m.text());});
 await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(f.users.creator.mobile);await p.locator('[name=password]').first().fill(f.users.creator.password);await p.locator('form[action$="/login"] button[type=submit]').click();await p.waitForURL(u=>!u.pathname.endsWith('/login'));
 await p.goto(base+'/projects/'+f.project+'/workflow');await p.locator('[data-wf-open]').click();await p.locator('[data-wf-fullscreen][open]').waitFor();
 const camera=()=>p.locator('.wf-viewport').evaluate(el=>({left:el.scrollLeft,top:el.scrollTop,zoom:Number(document.querySelector('[data-wf-canvas]').style.zoom)||1}));
 const coords=()=>p.locator('[data-wf-nodes]').evaluate(el=>Object.fromEntries([...el.children].map(n=>[n.dataset.wfNode,{x:n.offsetLeft,y:n.offsetTop}])));
 const api=await(await p.request.get(base+'/api/v1/projects/'+f.project+'/workflow')).json();
 const checkLayout=async nodes=>{const actual=await coords();for(const [id,n] of Object.entries(nodes)){assert.deepEqual(actual[id],{x:n.x,y:n.y});if(n.next&&n.next!=='done')assert(n.y+143<nodes[n.next].y,'مقصد باید زیر مبدأ باشد');}const all=Object.values(actual);for(let i=0;i<all.length;i++)for(let j=i+1;j<all.length;j++)assert(Math.abs(all[i].x-all[j].x)>=224||Math.abs(all[i].y-all[j].y)>=143,'کارت‌ها نباید هم‌پوشانی داشته باشند');};
 await checkLayout(api.data.graph.nodes);await p.screenshot({path:'/tmp/kx-workflow-layout-default.png'});assert.equal(await p.evaluate(()=>TK.leaveGuard()),false);
 const member=f.users.member.pid,card=p.locator(`[data-wf-node="${member}"]`);await card.scrollIntoViewIfNeeded();let r=await card.boundingBox(),b=await camera(),layout=await coords();
 await p.mouse.move(r.x+r.width/2,r.y+r.height/2);await p.keyboard.down('Space');await p.mouse.down();await p.mouse.move(r.x+r.width/2-90,r.y+r.height/2-60,{steps:10});await p.mouse.up();await p.keyboard.up('Space');let a=await camera();assert(Math.abs(a.left-b.left-90)<2);assert(Math.abs(a.top-b.top-60)<2);assert.deepEqual(await coords(),layout);assert.equal(await p.evaluate(()=>TK.leaveGuard()),false);
 assert(!(await p.locator('.wf-viewport').getAttribute('class')).includes('is-panning'));
 console.log('PASS Space + mouse pans both axes over a card without editing it or scrolling the page');
 let vb=await p.locator('.wf-viewport').boundingBox(),cursor={x:vb.x+vb.width*.55,y:vb.y+vb.height*.45};
 const under=()=>p.locator('[data-wf-canvas]').evaluate((el,c)=>{const r=el.getBoundingClientRect(),z=Number(el.style.zoom)||1;return{x:(c.x-r.left)/z,y:(c.y-r.top)/z};},cursor);
 await p.mouse.move(cursor.x,cursor.y);b=await camera();const point=await under();await p.keyboard.down('Control');await p.mouse.wheel(0,-120);await p.keyboard.up('Control');await p.waitForTimeout(100);a=await camera();const point2=await under();assert(a.zoom>b.zoom);assert(Math.abs(point.x-point2.x)<3&&Math.abs(point.y-point2.y)<3,'نقطه زیر نشانگر باید ثابت بماند');await p.keyboard.down('Control');await p.mouse.wheel(0,120);await p.keyboard.up('Control');await p.waitForTimeout(100);assert(Math.abs((await camera()).zoom-b.zoom)<.01);assert.deepEqual(await coords(),layout);assert.equal(await p.evaluate(()=>visualViewport.scale),1);
 console.log('PASS Ctrl + wheel zooms around the cursor in both directions without browser zoom or layout changes');
 await p.locator('[data-wf-zoom=fit]').click();
 for(const plan of api.data.suggestions){await p.locator(`[data-wf-preset="${plan.id}"]`).click();await checkLayout(plan.nodes);await p.locator('[data-wf-arrange]').click();await checkLayout(plan.nodes);}
 console.log('PASS initial and suggested layouts follow the flow, do not overlap, and match server/auto-arrange positions');
 await p.locator('[data-wf-reset]').first().click();const cdp=await c.newCDPSession(p);
 const touch=async(type,points)=>cdp.send('Input.dispatchTouchEvent',{type,touchPoints:points.map((q,i)=>({id:i+1,x:q.x,y:q.y}))});
 for(const size of [{width:1024,height:900},{width:390,height:844}]){
  await p.setViewportSize(size);await p.locator('[data-wf-zoom=fit]').click();await p.locator('.wf-viewport').scrollIntoViewIfNeeded();vb=await p.locator('.wf-viewport').boundingBox();let cy=Math.min(vb.y+vb.height*.45,size.height-130),cx=vb.x+vb.width*.5;
  // تماس اول روی کارت: شروع انگشت دوم نباید کارت را جابه‌جا یا منوی نگه‌داشتن را باز کند.
  await card.scrollIntoViewIfNeeded();r=await card.boundingBox();cx=Math.max(vb.x+85,Math.min(vb.x+vb.width-85,r.x+r.width/2));cy=Math.max(vb.y+60,Math.min(size.height-90,r.y+r.height/2));
  if(size.width===1024){
   const first={x:r.x+r.width/2,y:r.y+r.height/2};const original=await coords();await touch('touchStart',[first]);await touch('touchMove',[{x:first.x+10,y:first.y+8}]);await touch('touchStart',[{x:first.x+10,y:first.y+8},{x:first.x+90,y:first.y+8}]);await touch('touchMove',[{x:first.x-5,y:first.y+8},{x:first.x+110,y:first.y+8}]);await touch('touchEnd',[]);assert.deepEqual(await coords(),original);assert(await p.locator('[data-wf-menu]').isHidden());await p.locator('[data-wf-zoom=fit]').click();
  }
  layout=await coords();b=await camera();const anchorBefore=await p.locator('[data-wf-canvas]').evaluate((el,c)=>{const r=el.getBoundingClientRect(),z=Number(el.style.zoom)||1;return{x:(c.x-r.left)/z,y:(c.y-r.top)/z};},{x:cx,y:cy});const initial=[{x:cx-40,y:cy},{x:cx+40,y:cy}];await touch('touchStart',initial);await touch('touchMove',[{x:cx-77,y:cy+8},{x:cx+53,y:cy+8}]);await touch('touchEnd',[]);await p.waitForTimeout(80);a=await camera();assert(a.zoom>b.zoom*1.4);const anchorAfter=await p.locator('[data-wf-canvas]').evaluate((el,c)=>{const r=el.getBoundingClientRect(),z=Number(el.style.zoom)||1;return{x:(c.x-r.left)/z,y:(c.y-r.top)/z};},{x:cx-12,y:cy+8});assert(Math.abs(anchorBefore.x-anchorAfter.x)<3&&Math.abs(anchorBefore.y-anchorAfter.y)<3);assert.deepEqual(await coords(),layout);assert(await p.locator('[data-wf-menu]').isHidden());
  // دو انگشت با فاصله ثابت، تنها دوربین را افقی/عمودی حرکت می‌دهند.
  b=await camera();await touch('touchStart',initial);await touch('touchMove',initial.map(q=>({x:q.x-45,y:q.y-35})));await touch('touchEnd',[]);await p.waitForTimeout(80);a=await camera();assert(Math.abs(a.left-b.left-45)<3);assert(Math.abs(a.top-b.top-35)<3);assert(Math.abs(a.zoom-b.zoom)<.01);assert.deepEqual(await coords(),layout);
  b=await camera();await touch('touchStart',[{x:cx-65,y:cy},{x:cx+65,y:cy}]);await touch('touchMove',initial);await touch('touchEnd',[]);await p.waitForTimeout(80);assert((await camera()).zoom<b.zoom*.75);assert.equal(await p.evaluate(()=>visualViewport.scale),1);assert.equal(await p.evaluate(()=>TK.leaveGuard()),false);
  await p.screenshot({path:`/tmp/kx-workflow-navigation-${size.width}.png`});
 }
 console.log('PASS tablet and mobile two-finger zoom in/out and two-axis pan without task edits, browser zoom or unwanted menus');
 // پس از لمس چندانگشتی، تک‌انگشت و Escape/Space همچنان قابل استفاده‌اند.
 await p.locator('[data-wf-exit]').click();await p.locator('[data-wf-open]').click();await p.locator('[data-wf-fullscreen][open]').waitFor();assert(!(await p.locator('.wf-viewport').getAttribute('class')).includes('is-panning'));assert.deepEqual(errors,[]);
 console.log('PASS gesture state resets after fullscreen exit and no JavaScript/CSP errors');
 }catch(e){if(p)await p.screenshot({path:'/tmp/kx-workflow-navigation-failure.png'});console.error(errors);throw e;}finally{await browser?.close();driver({action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exitCode=1;});
