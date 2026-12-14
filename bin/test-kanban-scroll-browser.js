/* تست مرورگری کد واقعی refresh و انتقال؛ پاسخ‌های سرور fixture هستند و به دیتابیس وصل نمی‌شود. */
const { chromium } = require('playwright');
const http = require('http'), fs = require('fs'), path = require('path'), assert = require('assert');
const root = path.join(__dirname, '..');
let revision = 0, status = 'plan', delay = 0, project = 'project-a', requests = 0, boardDirection = 'rtl';
const html = () => `<!doctype html><html dir="rtl"><head><meta name="base-url" content=""><style>
body{margin:0}#kb-board{direction:${boardDirection};display:flex;width:100%;overflow:auto;height:400px}.kb-col{flex:0 0 300px}.kb-list{height:300px;overflow:auto}.filler{height:1600px}.kb-card{height:65px}.kb-collapsed{flex-basis:60px}
</style></head><body data-layout="app"><script type="application/json" id="boot">{}</script>
<div data-live="board-body"><div id="kb-board" data-project="${project}" data-kb-start="plan" tabindex="0">${['plan','doing','review','done','cancelled','extra','last'].map(col => `<section class="kb-col" data-col="${col}"><header>${col}</header><div class="kb-list" data-drop="${col}">${col === status ? `<div class="kb-card" id="kb-task-example" data-id="example" data-status="${status}" data-moves="plan doing review done cancelled"><button data-kb-menu>Menu</button></div>` : ''}<div class="filler">revision ${revision}</div></div></section>`).join('')}</div></div>
<script type="application/json" id="kb-data">${JSON.stringify({statuses:Object.fromEntries(['plan','doing','review','done','cancelled'].map(k=>[k,{label:k,icon:'',column:k}])),role_workflow:true})}</script>
<script src="/assets/js/app.js"></script><script src="/assets/js/modules/board.js"></script></body></html>`;
const server = http.createServer((req,res) => {
  if(req.url.startsWith('/assets/')){res.setHeader('content-type','application/javascript');return res.end(fs.readFileSync(path.join(root,'public',req.url)));}
  if(req.method === 'POST'){let body='';req.on('data',d=>body+=d);req.on('end',()=>{status=(body.match(/name="status"\r\n\r\n([^\r]+)/)||[])[1]||status;revision++;requests++;res.setHeader('content-type','application/json');res.end(JSON.stringify({status:'success',message:'ok'}));});return;}
  const content=html();res.setHeader('content-type','text/html');setTimeout(()=>res.end(content),delay);
});
(async()=>{await new Promise(r=>server.listen(0,'127.0.0.1',r));const browser=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});
try{const page=await browser.newPage();const errors=[];page.on('pageerror',e=>errors.push(e.message));const base='http://127.0.0.1:'+server.address().port;
for(const width of [390,820,1440])for(const direction of ['rtl','ltr']){
  boardDirection=direction;await page.setViewportSize({width,height:800});await page.goto(base+'/board');await page.waitForFunction(()=>window.TK?.live);
  await page.evaluate(direction=>{document.querySelector('#kb-board').style.direction=direction;},direction);
  const place=async()=>page.evaluate(()=>{const b=document.querySelector('#kb-board');b.scrollLeft=getComputedStyle(b).direction==='rtl'?-250:250;document.querySelector('[data-drop="review"]').scrollTop=180;return b.scrollLeft;});
  const check=async expected=>{assert.equal(await page.locator('#kb-board').evaluate(b=>b.scrollLeft),expected,'horizontal position preserved');assert.equal(await page.locator('[data-drop="review"]').evaluate(b=>b.scrollTop),180,'column vertical position preserved');};
  // Shared refresh is used by detail edits/completion, bulk actions and background polling.
  for(const action of ['edit','complete','correction','poll']){const before=await place();revision++;await page.evaluate(action=>action==='poll'?TK.live.refresh():TK.reload(),action);await check(before);}
  // The actual card menu / move callback must not scroll to the destination.
  const before=await place();await page.evaluate(()=>{const card=document.querySelector('#kb-task-example');card.querySelector('[data-kb-menu]').click();card.querySelector('[data-kb-to="done"]:not(:disabled)')?.click();});
  await page.waitForFunction(()=>!document.querySelector('.kb-saving'));await page.waitForTimeout(100);assert.equal(status,'done');assert.equal(await page.locator('#kb-task-example').getAttribute('data-status'),'done');await check(before);status='plan';revision++;await page.evaluate(()=>TK.reload());
  // Snapshot at DOM replacement, not at request start (user can pan during fetch).
  delay=150;revision++;await place();const pending=page.evaluate(()=>TK.reload());await page.waitForTimeout(40);const latest=await page.evaluate(()=>{const b=document.querySelector('#kb-board');b.scrollLeft*=1.5;return b.scrollLeft;});await pending;await check(latest);delay=0;
  // Saved column settings use same-page soft navigation and rerun the real module.
  const saved=await place();revision++;await page.evaluate(()=>TK.visit(location.href,{push:false,preserveBoard:true}));await check(saved);
}
assert.equal(requests,6,'one status POST per viewport/direction');
// A superseded response must not restore an obsolete viewport or markup.
delay=180;revision++;const stale=page.evaluate(()=>TK.live.refresh());await page.waitForTimeout(40);
revision++;delay=0;const current=await page.evaluate(()=>{const b=document.querySelector('#kb-board');b.scrollLeft=350;return b.scrollLeft;});
await page.evaluate(()=>TK.live.refresh());await stale;
assert.equal(await page.locator('#kb-board').evaluate(b=>b.scrollLeft),current);
assert((await page.locator('[data-drop="plan"] .filler').textContent()).includes('revision '+revision));

// A different project must never inherit the old viewport.
await page.evaluate(()=>document.querySelector('#kb-board').scrollLeft=-250);project='project-b';boardDirection='rtl';revision++;await page.evaluate(()=>TK.reload());assert.equal(await page.locator('#kb-board').evaluate(b=>b.scrollLeft),0);
assert.deepEqual(errors,[]);console.log('PASS: 390/820/1440 RTL/LTR; edit/complete/correction/poll refresh, real move callback, in-flight panning, same-page settings navigation, vertical lists and project isolation. Server responses are fixtures; no database/authentication integration claimed.');
}finally{await browser.close();server.close();}})().catch(e=>{console.error(e);process.exitCode=1;server.close();});
