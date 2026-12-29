/* تست واقعی روی دیتابیس _test؛ fixture و پاکسازی با driver محدود به محیط آزمایش. */
const {chromium}=require('playwright'),{execFileSync}=require('child_process'),assert=require('assert'),path=require('path'),fs=require('fs');
const root=path.join(__dirname,'..'),php=process.env.PHP_BIN||'php',base=process.env.LARAVEL_TEST_URL||'http://127.0.0.1:8094';
assert(['127.0.0.1','localhost'].includes(new URL(base).hostname));
const driver=data=>JSON.parse(execFileSync(php,[root+'/tests/workflow/audit-driver.php',JSON.stringify(data)]));
(async()=>{const f=driver({action:'fixture',ui_bugs:true}),b=await chromium.launch({executablePath:process.env.CHROMIUM_PATH||'/usr/bin/chromium',args:['--no-sandbox']});try{
 const p=await b.newPage({serviceWorkers:'block'}),errors=[];p.on('pageerror',e=>errors.push(e.message));
 await p.goto(base+'/login');await p.locator('[name=mobile]').first().fill(f.users.actor.mobile);await p.locator('[name=password]').first().fill(f.users.actor.password);await p.locator('#form-login [type=submit]').click();await p.waitForURL(/dashboard/);
 const out=process.env.KARLIX_TEST_SCREENSHOTS;if(out)fs.mkdirSync(out,{recursive:true});
 for(const width of [390,820,1440,1796])for(const mode of ['light','dark']){
  await p.setViewportSize({width,height:1000});await p.evaluate(mode=>{document.documentElement.dataset.mode=mode;document.documentElement.dataset.theme='violet-'+mode;},mode);
  assert(await p.locator('.dash-task').count(),'long task is rendered');
  const failures=await p.evaluate(()=>{
   const columns = [...document.querySelectorAll('.ux-work, .ux-desk-aside')];
   const issues = [];
   for (const col of columns) {
    const a = col.getBoundingClientRect();
    for (const child of col.children) {
     const c = child.getBoundingClientRect();
     if(c.left<a.left-1||c.right>a.right+1) issues.push(child.className);
    }
   }
   const [a,b] = columns.map(el => el.getBoundingClientRect());
   if(a && b && a.left<b.right-1 && b.left<a.right-1 && a.top<b.bottom-1 && b.top<a.bottom-1) issues.push('columns overlap');
   return issues;
  });assert.deepEqual(failures,[],width+' '+mode);
  if(out)await p.locator('.ux-home').screenshot({path:path.join(out,'dashboard-'+width+'-'+mode+'.png'),animations:'disabled'});
 }
 await p.setViewportSize({width:1440,height:1000});await p.goto(base+'/projects/'+f.projects.A+'/workflow');
 const dialog=p.locator('[data-wf-role-settings]'),undo=p.locator('[data-wf-undo]'),redo=p.locator('[data-wf-redo]');
 const positions=()=>p.locator('.wf-status-node').evaluateAll(ns=>Object.fromEntries(ns.map(n=>[n.dataset.status,n.getAttribute('transform')])));
 const menuDelete=async id=>{const button=p.locator(`[data-wf-node-menu="${id}"]`);await button.scrollIntoViewIfNeeded();await button.click();const menu=p.locator('.wf-context-actions[open]');await menu.waitFor();const remove=menu.getByRole('button',{name:'حذف وضعیت',exact:true});assert.equal(await menu.locator('button').first().textContent(),'حذف وضعیت');const visible=await remove.evaluate(el=>{const a=el.getBoundingClientRect(),b=el.parentElement.getBoundingClientRect();return a.top>=b.top&&a.bottom<=b.bottom&&el.parentElement.scrollTop===0;});assert(visible,'delete is visible without scrolling');await remove.click();};
 await p.locator('[data-wf-status-row=todo] .wf-row-content').click();await dialog.locator('[name=label]').fill('در انتظار بررسی و تأیید مدیر واحد فنی');await dialog.locator('[value=save]').click();
 for(const width of [390,820,1440,1716])for(const mode of ['light','dark']){
  await p.setViewportSize({width,height:1000});await p.evaluate(mode=>{document.documentElement.dataset.mode=mode;document.documentElement.dataset.theme='violet-'+mode;},mode);
  assert.equal(await p.locator('[data-wf-status-delete]').count(),0,'no delete buttons in order list');
  const layout=await p.locator('[data-wf-role-statuses]').evaluate(el=>({fits:el.scrollWidth<=el.clientWidth+1,rows:[...el.children].every(row=>row.scrollWidth<=row.clientWidth+1),copy:[...el.querySelectorAll('.wf-row-copy')].every(copy=>copy.clientWidth>=60)}));assert.deepEqual(layout,{fits:true,rows:true,copy:true},width+' '+mode);
  await menuDelete('todo');assert(await dialog.locator('[value=remove]').isVisible());await dialog.locator('[value=cancel]').click();
  const terminal=p.locator('[data-wf-node-menu=done]');await terminal.scrollIntoViewIfNeeded();await terminal.click();assert(await p.locator('.wf-context-actions[open]').getByRole('button',{name:'حذف وضعیت',exact:true}).isDisabled());await p.keyboard.press('Escape');
 }
 await p.setViewportSize({width:1440,height:1000});
 const original=await positions();await menuDelete('todo');assert(await dialog.locator('[value=save]').isHidden());await dialog.locator('[value=cancel]').click();assert.equal(await p.locator('[data-status=todo]').count(),1,'cancel preserves status');
 await menuDelete('todo');await dialog.locator('[value=remove]').click();assert.equal(await p.locator('[data-status=todo]').count(),0);assert(!(await dialog.evaluate(e=>e.open)));
 await undo.click();assert.deepEqual(await positions(),original);await redo.click();const remaining=await positions();for(const [id,pos]of Object.entries(remaining))assert.equal(pos,original[id],'delete must not move '+id);
 const publish=async mappings=>{const checked=p.waitForResponse(r=>r.url().endsWith('/workflow/validate'));await p.locator('[data-wf-role-publish]').click();assert.equal((await checked).status(),200);const release=p.locator('[data-wf-role-release]');await release.waitFor({state:'visible'});for(const [from,to]of Object.entries(mappings))await release.locator(`select[name="${from}"]`).selectOption(to);const sent=p.waitForResponse(r=>r.url().endsWith('/workflow/publish'));await release.locator('[data-wf-role-release-submit]').click();const response=await sent;assert.equal(response.status(),200,await response.text());await release.waitFor({state:'hidden'});};
 await publish({todo:'doing'});assert.equal(driver({action:'snapshot',task:f.tasks.A}).board_status,'doing','existing task migrated, not deleted');await p.reload();assert.equal(await p.locator('[data-status=todo]').count(),0,'deletion survives reload');
 await menuDelete('planning');await dialog.locator('[value=remove]').click();assert(await dialog.evaluate(e=>e.open),'start requires explicit replacement');await dialog.locator('[name=replacement_start]').selectOption('doing');await dialog.locator('[value=remove]').click();await undo.click();assert.equal(await p.locator('[data-status=planning]').count(),1);await redo.click();await publish({});await p.reload();assert.equal(await p.locator('.wf-start-node').getAttribute('data-status'),'doing');assert.equal(await p.locator('[data-status=planning]').count(),0);
 await p.locator('[data-wf-status-row=done] .wf-row-content').click();assert(await dialog.locator('[value=remove]').isHidden(),'terminal status remains protected');assert(await dialog.locator('[value=save]').isVisible());await dialog.locator('[value=cancel]').click();assert.deepEqual(errors,[]);
 console.log('PASS status-card menu deletion and responsive order list in eight workflow theme/width cases, 8 dashboard cases with long task; status deletion/cancel/undo/redo, unchanged positions, real validate/publish, existing-task mapping, reload, explicit start replacement and terminal protection.');
}finally{await b.close();driver({action:'cleanup',users:f.users});}})().catch(e=>{console.error(e);process.exit(1);});
