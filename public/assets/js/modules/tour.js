/* آموزش مستقل هر صفحه؛ وضعیت فقط در حساب کاربر ذخیره می‌شود، نه دستگاه. */
(() => {
  'use strict';
  const boot = TK.boot().tour;
  if (!boot) return;
  const T = boot.texts || {}, pages = boot.pages || {};
  const KEYS = ['dashboard','projects','tasks','board','calendar','subjects','texts','colleagues','chat','profile','support','tokens','workflow','project-detail','task-detail','search','usage','install','project-analysis','storage-files','board-picker','board-locked'];
  const GLOBAL = KEYS.slice(0, 12), page = boot.page;
  const match = /^p2:([0-9a-f]{1,6}):(-|\d{1,2})$/.exec(boot.state || '');
  let mask = match ? parseInt(match[1],16) : ['done','skip'].includes(boot.state) ? (1 << KEYS.length)-1 : 0;
  let global = match && match[2] !== '-' ? Number(match[2]) : null;
  let ui = null, raf = 0, cur = null, saving = false, preparing = false, previousGuard = null;
  const visible = el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const find = selector => TK.qsa(selector).find(visible) || null;
  const sel = step => step?.target || '#main-content';
  const act = step => step?.action || 'ok';
  const POPUPS = '.rselect.open .rselect-menu, .picker-pop:not([hidden])';
  const valid = step => !step?.required || !!TK.qs('#f-task')?.elements[step.required]?.value.trim();
  const steps = (pages[page]?.steps || []).map((s,i) => ({...s,text:T['page_'+page+'_'+i] || s.text}));
  // اعداد قدیمی مرحله‌های فرم حفظ شده‌اند؛ دیگر وضعیت حساب را با این اعداد بازنویسی نمی‌کنیم.
  const field = (id,name,extra={}) => ({id,target:`#f-task [data-tour="${name}"]`,text:T['step_'+id],back:steps.findIndex(s=>s.form),...extra});
  if (page === 'tasks' && TK.qs('#btn-new-task')) steps.push(
    field(5,'title',{required:'title'}),field(6,'desc'),field(7,'project',{required:'project_id'}),field(8,'assignee'),
    field(17,'more',{action:'click',prepare:()=>{const b=TK.qs('#f-task [data-more-toggle]');if(b?.getAttribute('aria-expanded')==='true')b.click();}}),
    field(9,'priority'),field(10,'label'),field(12,'due'),field(14,'files'),field(15,'save',{action:'submit'})
  );
  steps.push({target:'#sb-user-menu a[href$="/tour/start"]',text:T.help_location,help:true,
    prepare:()=>{if(matchMedia('(max-width: 960px)').matches&&!TK.qs('.sidebar')?.classList.contains('open'))TK.qs('.menu-btn')?.click();const b=TK.qs('[data-user-menu]');if(b&&b.getAttribute('aria-expanded')!=='true')b.click();}});
  const STEPS = steps;
  const save = async action => {
    const r = await TK.post('/tour',{action,page});
    if (!TK.ok(r)) { TK.toast(r?.message || 'ذخیرهٔ وضعیت آموزش انجام نشد؛ دوباره تلاش کنید.','error'); return false; }
    return true;
  };
  const allowed = target => {
    if (preparing || !ui) return true;
    if (ui.contains(target)) return true;
    const step = STEPS[cur];
    const area = step && find(sel(step));
    // مراحل توضیحی قابل کلیک نیستند؛ تنها مرحلهٔ تعاملی اجازهٔ ورودی می‌دهد.
    return !step?.help && !!(step?.required || act(step)!=='ok' || area?.closest('#f-task')) && !!area?.contains(target);
  };
  const block = e => {
    if (e.type==='submit' && e.target.matches('#f-task') && act(STEPS[cur])==='submit') return;
    if (!allowed(e.target)) {e.preventDefault();e.stopImmediatePropagation();}
  };
  const onFocus = e => { if (!allowed(e.target)) ui.querySelector('[data-tour-ok]:not(:disabled),[data-tour-exit]')?.focus({preventScroll:true}); };
  const guard = () => true;
  guard.confirm = async () => {TK.toast('برای رفتن به صفحهٔ دیگر، آموزش را تمام کنید یا «رد کردن آموزش» را بزنید.','info');return false;};
  const build = () => {
    ui=document.createElement('div');ui.className='tour';
    ui.innerHTML='<div class="tour-shade"></div><div class="tour-shade"></div><div class="tour-shade"></div><div class="tour-shade"></div><div class="tour-ring"></div><div class="tour-pop" role="dialog" aria-modal="true" aria-live="polite" aria-label="آموزش کارلیکس"><span class="tour-arrow"></span><div class="tour-body"></div></div>';
    ui.addEventListener('click',e=>{e.stopPropagation();if(e.target.closest('[data-tour-ok]'))advance();else if(e.target.closest('[data-tour-exit]'))complete('skip');});
    document.body.append(ui);previousGuard=TK.leaveGuard;TK.leaveGuard=guard;
    for(const type of ['pointerdown','mousedown','click','contextmenu','submit'])document.addEventListener(type,block,true);
    document.addEventListener('click',onClick,true);document.addEventListener('submit',onSubmit,true);document.addEventListener('focusin',onFocus,true);
    document.addEventListener('keydown',onKey,true);
    document.addEventListener('tk:done',onSaved,true);
  };
  const finish = () => {
    cancelAnimationFrame(raf);
    for(const type of ['pointerdown','mousedown','click','contextmenu','submit'])document.removeEventListener(type,block,true);
    document.removeEventListener('click',onClick,true);document.removeEventListener('submit',onSubmit,true);document.removeEventListener('focusin',onFocus,true);document.removeEventListener('keydown',onKey,true);document.removeEventListener('tk:done',onSaved,true);
    if(TK.leaveGuard===guard)TK.leaveGuard=previousGuard;
    ui?.remove();ui=null;cur=null;
  };
  const complete = async action => {
    if(saving)return;saving=true;
    if(!(await save(action))){saving=false;return;}
    mask |= 1 << KEYS.indexOf(page);
    const next = action==='finish' && global!==null ? global+1 : null;
    finish();saving=false;
    if(next!==null && next<GLOBAL.length){const path=pages[GLOBAL[next]]?.path;if(path)await TK.visit(TK.url(path));}
  };
  const advance = () => {
    if(cur===null || saving || !valid(STEPS[cur]))return;
    if(cur+1>=STEPS.length){complete('finish');return;}
    run(cur+1);
  };
  const onClick = e => {
    const step=STEPS[cur];if(!step||!e.target.closest?.(sel(step))||act(step)!=='click')return;
    const id=cur;setTimeout(()=>{if(ui&&cur===id)advance();},250);
  };
  const onSubmit = e => {
    if(!e.target.matches('#f-task'))return;
    if(act(STEPS[cur])!=='submit'||!valid(STEPS[cur])||!e.target.elements.title.value.trim()||!e.target.elements.project_id.value){e.preventDefault();e.stopImmediatePropagation();}
  };
  const onSaved = e => {if(e.target.matches('#f-task')&&act(STEPS[cur])==='submit'&&TK.ok(e.detail))advance();};
  const onKey = e => {
    if(e.key==='Escape'){e.preventDefault();e.stopImmediatePropagation();return;}
    if((e.ctrlKey||e.metaKey)&&e.key==='Enter'&&act(STEPS[cur])!=='submit'){e.preventDefault();e.stopImmediatePropagation();}
    if(e.key==='Tab'){
      const area=find(sel(STEPS[cur]));const controls=[...ui.querySelectorAll('button:not(:disabled)')];
      if(area&&allowed(area)){
        const selector='input:not([type=hidden]),textarea,select,button:not(:disabled),[tabindex="0"]';
        controls.unshift(...area.querySelectorAll(selector));
        if(area.matches(selector))controls.unshift(area);
      }
      const visibleControls=controls.filter(visible),i=visibleControls.indexOf(document.activeElement);
      if(visibleControls.length){e.preventDefault();visibleControls[(i+(e.shiftKey?-1:1)+visibleControls.length)%visibleControls.length].focus({preventScroll:true});}
    }
  };
  const run = id => {
    cancelAnimationFrame(raf);if(!ui)build();cur=id;const step=STEPS[id];
    preparing=true;step.prepare?.();preparing=false;
    const pop=ui.querySelector('.tour-pop');
    ui.querySelector('.tour-body').innerHTML=`<div class="tour-step">${TK.fa(id+1)} / ${TK.fa(STEPS.length)}</div><p>${TK.esc(step.text||'')}</p><div class="tour-foot">${act(step)==='ok'?'<button type="button" class="btn btn-primary btn-sm" data-tour-ok>ادامه</button>':'<span class="tour-hint">'+(act(step)==='submit'?'فرم را بررسی کنید و «ثبت تسک» را بزنید.':'روی بخش مشخص‌شده کلیک کنید.')+'</span>'}<button type="button" class="tour-exit" data-tour-exit>رد کردن آموزش</button></div>`;
    const button=ui.querySelector('[data-tour-ok]');if(button)button.disabled=!valid(step);
    const start=performance.now();
    const wait=()=>{if(!ui)return;const el=find(sel(step));if(!el){if(performance.now()-start>1600){if(step.required||act(step)==='submit'){run(step.back);return;}advance();return;}raf=requestAnimationFrame(wait);return;}
      el.scrollIntoView({block:'nearest'});pop.classList.add('in');track(el);
    };wait();
  };
  const track = (el) => {
    const [top, right, bottom, left] = ui.querySelectorAll('.tour-shade');
    const ring = ui.querySelector('.tour-ring'), pop = ui.querySelector('.tour-pop'), arrow = ui.querySelector('.tour-arrow');
    let shown = new Set();
    const set = (n, x, y, w, h) => Object.assign(n.style, { left: x + 'px', top: y + 'px', width: Math.max(0, w) + 'px', height: Math.max(0, h) + 'px' });
    const frame = () => {
      const next = ui.querySelector('[data-tour-ok]');
      if (next) next.disabled = !valid(STEPS[cur]);
      if (cur !== null && (!el.isConnected || !visible(el))) {
        const step = STEPS[cur];
        const again = find(sel(step));
        if (again) el = again;
        else if (step.back !== undefined) { run(step.back); return; } // مثلاً پنجره‌ی تسک بسته شد
        else { raf = requestAnimationFrame(frame); return; }
      }
      const vw = window.innerWidth, vh = window.innerHeight, pad = 6;
      let b = el.getBoundingClientRect();
      let l = b.left, t = b.top, r = b.right, btm = b.bottom;
      const open = new Set();
      el.querySelectorAll(POPUPS).forEach((p) => {
        const q = p.getBoundingClientRect();
        if (!q.width) return;
        open.add(p);
        if (!shown.has(p)) p.scrollIntoView({ block: 'nearest' }); // سایه‌ها جلوی اسکرول را می‌گیرند؛ منوی تازه‌باز خودش دیده شود
        l = Math.min(l, q.left); t = Math.min(t, q.top); r = Math.max(r, q.right); btm = Math.max(btm, q.bottom);
      });
      shown = open;
      const x1 = Math.max(0, l - pad), y1 = Math.max(0, t - pad), x2 = Math.min(vw, r + pad), y2 = Math.min(vh, btm + pad);
      set(top, 0, 0, vw, y1);
      set(bottom, 0, y2, vw, vh - y2);
      set(left, 0, y1, x1, y2 - y1);
      set(right, x2, y1, vw - x2, y2 - y1);
      set(ring, x1, y1, x2 - x1, y2 - y1);

      // جای پنجره‌ی توضیح: سمت چپ بخش (سایدبار سمت راست است)، بعد راست، پایین، بالا
      const pw = pop.offsetWidth, ph = pop.offsetHeight, gap = 16, m = 12;
      const cx = (x1 + x2) / 2, cy = (y1 + y2) / 2;
      let side, px, py;
      if (x1 - gap - pw >= m) { side = 'left'; px = x1 - gap - pw; py = cy - ph / 2; }
      else if (vw - x2 - gap - pw >= m) { side = 'right'; px = x2 + gap; py = cy - ph / 2; }
      else if (vh - y2 - gap - ph >= m) { side = 'bottom'; py = y2 + gap; px = cx - pw / 2; }
      else { side = 'top'; py = y1 - gap - ph; px = cx - pw / 2; }
      px = Math.max(m, Math.min(px, vw - pw - m));
      py = Math.max(m, Math.min(py, vh - ph - m));
      pop.style.left = px + 'px';
      pop.style.top = py + 'px';
      pop.dataset.side = side;
      if (side === 'left' || side === 'right') { arrow.style.top = Math.max(14, Math.min(cy - py, ph - 14)) + 'px'; arrow.style.left = ''; }
      else { arrow.style.left = Math.max(14, Math.min(cx - px, pw - 14)) + 'px'; arrow.style.top = ''; }
      raf = requestAnimationFrame(frame);
    };
    cancelAnimationFrame(raf);
    frame();
  };
  document.addEventListener('tk:ready', async () => {
    if(!pages[page])return;
    if(boot.restart){if(!(await save('begin')))return;global=0;const url=new URL(location.href);url.searchParams.delete('tour');history.replaceState(history.state,'',url);}
    if(global!==null && GLOBAL[global]!==page && !(GLOBAL[global]==='board' && ['board-picker','board-locked'].includes(page))){const path=pages[GLOBAL[global]]?.path;if(path)TK.visit(TK.url(path));return;}
    if(global===null && (mask & (1 << KEYS.indexOf(page))))return;
    run(0);
  },{once:true});
})();
