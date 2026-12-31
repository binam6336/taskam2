/* آموزش مستقل هر صفحه؛ وضعیت فقط در حساب کاربر ذخیره می‌شود، نه دستگاه. */
(() => {
  'use strict';
  const boot = TK.boot().tour;
  if (!boot) return;
  const T = boot.texts || {}, pages = boot.pages || {};
  const page = boot.page;
  const workflowPractice = page === 'workflow' && TK.boot().roleWorkflow?.can_publish;
  let ui = null, waitTimer = 0, stopTracking = null, cur = null, saving = false, preparing = false, previousGuard = null, workflowStep = null;
  const visible = el => { const r = el.getBoundingClientRect(); return r.width > 0 && r.height > 0; };
  const find = selector => TK.qsa(selector).find(visible) || null;
  const sel = step => step?.target || '#main-content';
  const act = step => step?.action || 'ok';
  const POPUPS = '.rselect.open .rselect-menu, .picker-pop:not([hidden])';
  const practiceForm = step => TK.qs(step?.formSelector || '#f-task');
  const valid = step => step?.valid ? step.valid() : !step?.required || Boolean(practiceForm(step)?.elements[step.required]?.value.trim());
  const steps = (pages[page]?.steps || []).map((s,i) => ({...s,text:T['page_'+page+'_'+i] || s.text}));
  if (workflowPractice) steps.push(
    {target:'#workflow .wf-designer-actions',text:'«جزئیات» فهرست وضعیت‌ها و انتقال‌ها را باز و بسته می‌کند. «تمام‌صفحه» فضای بوم را بزرگ‌تر می‌کند. «ذخیره فرآیند» پیش‌نویس واقعی را بررسی و منتشر می‌کند.'},
    {target:'#workflow [data-wf-role-tools]',text:'«واگرد» و «ازنو» ویرایش قبلی را برمی‌گردانند یا دوباره اجرا می‌کنند. «فرآیندهای پیشنهادی» الگوی آماده می‌آورد. «دسترسی‌های عملیاتی» مجوز نقش‌ها را تنظیم می‌کند. «مرتب‌سازی بوم» فقط جای کارت‌ها را مرتب می‌کند.'},
    {target:'#workflow .wf-diagram-options',text:'منفی و مثبت اندازهٔ بوم را عوض می‌کنند و «نمای کلی» کل مسیر را جا می‌دهد. گزینهٔ کنار بوم، پیکان‌های بازگشت و لغو را هم نشان می‌دهد.'},
    {target:'#workflow .wf-edge-legend',text:'کارت‌ها وضعیت تسک را نشان می‌دهند. پیکان‌ها جهت جابه‌جایی را مشخص می‌کنند. مسیر مرحله‌ای به ایستگاه بعد می‌رود و مسیر تکمیل مستقیم می‌تواند به پایان برسد.'},
    {target:'#workflow [data-wf-add-status]',action:'practice',text:'تمرین را از همین‌جا شروع کنید. روی «ایجاد وضعیت» بزنید تا ساخت اولین کارت را با هم انجام دهیم.'},
  );
  // اعداد قدیمی مرحله‌های فرم حفظ شده‌اند؛ دیگر وضعیت حساب را با این اعداد بازنویسی نمی‌کنیم.
  const field = (id,name,extra={}) => ({id,target:`#f-task [data-tour="${name}"]`,text:T['step_'+id],back:steps.findIndex(s=>s.form),...extra});
  const canWrite = !document.body.hasAttribute('data-product-readonly');
  if (page === 'tasks' && !canWrite) {
    const creation = steps.findIndex(step => step.form);
    if (creation >= 0) steps.splice(creation);
  }
  if (page === 'tasks' && canWrite && TK.qs('#btn-new-task')) steps.push(
    field(5,'title',{required:'title'}),field(6,'desc'),field(7,'project',{required:'project_id'}),field(8,'assignee'),
    field(17,'more',{action:'click',prepare:()=>{const b=TK.qs('#f-task [data-more-toggle]');if(b?.getAttribute('aria-expanded')==='true')b.click();}}),
    field(9,'priority'),field(10,'label'),field(12,'due'),field(14,'files'),field(15,'save',{action:'submit'})
  );
  if (page === 'projects' && canWrite && TK.qs('#btn-new-project')) {
    steps.push(
      { target:'#btn-new-project', action:'click', text:'حالا ساخت یک پروژه را تمرین کنید. «پروژهٔ جدید» را باز کنید و برای کاری که تیم باید انجام دهد یک نام مشخص انتخاب کنید.' },
      { target:'#project-title-input', formSelector:'#f-project', back:steps.length, required:'project_title', action:'ok', interactive:true, text:'نام پروژه را وارد کنید. نام را طوری انتخاب کنید که همکارانتان بتوانند آن را در بین پروژه‌ها پیدا کنند.' },
      { target:'#f-project [data-ux-project-next]', action:'click', text:'روی «انتخاب همکاران» بزنید تا اعضای پروژه را مرور کنید.' },
      { target:'#f-project [data-ux-project-stage="people"]', interactive:true, text:'اگر همکار دارید، کسانی را انتخاب کنید که باید روی این پروژه کار کنند. می‌توانید این بخش را خالی بگذارید و بعداً همکار اضافه کنید.' },
      { target:'#f-project button[type="submit"]', formSelector:'#f-project', back:steps.length, action:'submit', text:'اگر می‌خواهید این پروژه ساخته شود، فرم را ثبت کنید. اگر فقط تمرین می‌کنید، آموزش را رد کنید و فرم را ببندید.' }
    );
  }
  if (page === 'board' && TK.qs('.kb-search input')) {
    steps.push({ target:'.kb-search input', interactive:true, text:'بخشی از نام یک تسک را در جست‌وجو بنویسید. با این کار می‌توانید همان تسک را بین ستون‌ها پیدا کنید. اگر نتیجه‌ای نبود، عبارت را کوتاه‌تر کنید.' });
  }
  if (page === 'dashboard') {
    steps.push({target:'#sb-user-menu [data-page-guide]',text:T.help_location,help:true,
      prepare:()=>{if(matchMedia('(max-width: 960px)').matches&&!TK.qs('.sidebar')?.classList.contains('open'))TK.qs('.menu-btn')?.click();const b=TK.qs('[data-user-menu]');if(b&&b.getAttribute('aria-expanded')!=='true')b.click();}});
  }
  const STEPS = steps;
  let stepTotal = STEPS.length;
  const currentStep = () => workflowStep || STEPS[cur];
  const save = async action => {
    const r = await TK.post('/tour',{action,page});
    if (!TK.ok(r)) { TK.toast(r?.message || 'ذخیرهٔ وضعیت آموزش انجام نشد؛ دوباره تلاش کنید.','error'); return false; }
    return r;
  };
  const allowed = target => {
    if (preparing || !ui) return true;
    if (ui.contains(target)) return true;
    const step = currentStep();
    const area = step && find(sel(step));
    // مراحل توضیحی قابل کلیک نیستند؛ تنها مرحلهٔ تعاملی اجازهٔ ورودی می‌دهد.
    return !step?.help && !!(step?.interactive || step?.required || act(step)!=='ok' || area?.closest('#f-task')) && !!area?.contains(target);
  };
  const block = e => {
    if (e.type==='submit' && (e.target === workflowStep?.form || (e.target === practiceForm(currentStep()) && act(currentStep())==='submit'))) return;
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
  const stopPositioning = () => {
    clearTimeout(waitTimer);
    stopTracking?.();
    stopTracking = null;
  };
  const finish = () => {
    stopPositioning();
    for(const type of ['pointerdown','mousedown','click','contextmenu','submit'])document.removeEventListener(type,block,true);
    document.removeEventListener('click',onClick,true);document.removeEventListener('submit',onSubmit,true);document.removeEventListener('focusin',onFocus,true);document.removeEventListener('keydown',onKey,true);document.removeEventListener('tk:done',onSaved,true);
    if(TK.leaveGuard===guard)TK.leaveGuard=previousGuard;
    ui?.remove();ui=null;cur=null;workflowStep=null;
  };
  TK.onPageDispose(finish);
  const complete = async action => {
    if(saving)return;saving=true;
    if (workflowStep) {
      try { await workflowStep.skip(); } finally { saving = false; }
      return;
    }
    if(action==='skip' && !boot.restart && !(await save('skip'))){saving=false;return;}
    finish();saving=false;
  };
  const advance = () => {
    if(cur===null || saving || !valid(currentStep()))return;
    if (workflowStep) { workflowStep.next?.(); return; }
    if(cur+1>=STEPS.length){
      const designer = workflowPractice && TK.qs('[data-wf-role-designer]');
      if (designer?.startPractice) {
        designer.startPractice({
          present: step => {
            workflowStep = step;
            show(step, STEPS.length + step.index, stepTotal);
          },
          record: async action => boot.restart || Boolean(await save(action)),
          finish,
        });
      } else complete('finish');
      return;
    }
    run(cur+1);
  };
  const onClick = e => {
    const step=currentStep();if(!step||!e.target.closest?.(sel(step)))return;
    if (act(step) === 'practice-open') {
      e.preventDefault(); e.stopImmediatePropagation();
      step.open();
      return;
    }
    if (act(step) === 'practice') {
      e.preventDefault(); e.stopImmediatePropagation();
      advance();
      return;
    }
    if (act(step) !== 'click') return;
    const id=cur;setTimeout(()=>{if(ui&&cur===id)advance();},250);
  };
  const onSubmit = e => {
    if(!e.target.matches('#f-task'))return;
    if(act(STEPS[cur])!=='submit'||!valid(STEPS[cur])||!e.target.elements.title.value.trim()||!e.target.elements.project_id.value){e.preventDefault();e.stopImmediatePropagation();}
  };
  const onSaved = e => {if(e.target === practiceForm(currentStep()) && act(currentStep()) === 'submit' && TK.ok(e.detail)) advance();};
  const onKey = e => {
    if (e.key === 'Escape') {
      e.preventDefault(); e.stopImmediatePropagation();
      if (!workflowStep) ui.querySelector('[data-tour-exit]')?.focus({preventScroll:true});
      return;
    }
    const step = currentStep();
    if (act(step) === 'practice-open' && (e.key === 'Enter' || e.key === ' ') && e.target.closest?.(sel(step))) {
      e.preventDefault(); e.stopImmediatePropagation(); step.open(); return;
    }
    if((e.ctrlKey||e.metaKey)&&e.key==='Enter'&&!currentStep()?.form&&act(currentStep())!=='submit'){e.preventDefault();e.stopImmediatePropagation();}
    if(e.key==='Tab'){
      const area=find(sel(currentStep()));const controls=[...ui.querySelectorAll('button:not(:disabled)')];
      if(area&&allowed(area)){
        const selector='input:not([type=hidden]),textarea,select,button:not(:disabled),[tabindex="0"]';
        controls.unshift(...area.querySelectorAll(selector));
        if(area.matches(selector))controls.unshift(area);
      }
      const visibleControls=controls.filter(visible),i=visibleControls.indexOf(document.activeElement);
      if(visibleControls.length){e.preventDefault();visibleControls[(i+(e.shiftKey?-1:1)+visibleControls.length)%visibleControls.length].focus({preventScroll:true});}
    }
  };
  const run = id => show(STEPS[id], id, stepTotal);
  const show = (step, id, total) => {
    stopPositioning();if(!ui)build();cur=id;
    const mount = step.dialog || document.body;
    if (ui.parentNode !== mount) mount.append(ui);
    preparing=true;step.prepare?.();preparing=false;
    const pop=ui.querySelector('.tour-pop');
    const topic = ({ tasks:'ثبت و پیگیری وظیفه', projects:'راه‌اندازی پروژه', board:'پیدا کردن کار در بورد', workflow:'تمرین طراحی فرآیند', dashboard:'برنامه‌ریزی کارهای امروز' })[page] || 'راهنمای این صفحه';
    ui.querySelector('.tour-body').innerHTML=`<div class="kx-tour-heading"><strong>${topic}</strong><span class="tour-step">${TK.fa(id+1)} / ${TK.fa(total)}</span></div><progress class="kx-tour-progress" max="${total}" value="${id+1}" aria-label="پیشرفت آموزش"></progress><p>${TK.esc(step.text||'')}</p><div class="tour-foot">${act(step)==='ok'?'<button type="button" class="btn btn-primary btn-sm" data-tour-ok>ادامه</button>':'<span class="tour-hint">'+(act(step)==='submit'?'فرم را بررسی کنید و دکمهٔ ثبت را بزنید.':'روی بخش مشخص‌شده کلیک کنید.')+'</span>'}<button type="button" class="tour-exit" data-tour-exit>رد کردن آموزش</button></div>`;
    const button=ui.querySelector('[data-tour-ok]');if(button)button.disabled=!valid(step);
    const start=performance.now();
    const wait=()=>{if(!ui)return;const el=find(sel(step)) || (id===0 && act(step)==='ok' ? find('#main-content') : null);if(!el){if(performance.now()-start>1600){if(step.dialog){pop.classList.add('in');track(step.dialog);return;}if ((step.required || act(step)==='submit') && Number.isInteger(step.back) && step.back >= 0) {run(step.back);return;}advance();return;}waitTimer=setTimeout(wait, 50);return;}
      el.scrollIntoView({block:'nearest'});pop.classList.add('in');step.focus?.();track(el);
    };wait();
  };
  const track = (el) => {
    const [top, right, bottom, left] = ui.querySelectorAll('.tour-shade');
    const ring = ui.querySelector('.tour-ring'), pop = ui.querySelector('.tour-pop'), arrow = ui.querySelector('.tour-arrow');
    let frameId = 0;
    let shown = new Set();
    const listeners = new AbortController();
    const schedule = () => {
      if (!frameId) frameId = requestAnimationFrame(update);
    };
    const size = new ResizeObserver(schedule);
    const changes = new MutationObserver(schedule);
    const observeTarget = () => {
      size.disconnect();
      changes.disconnect();
      size.observe(el);
      size.observe(pop);
      changes.observe(el.closest('.modal, #sidebar') || el, {
        childList: true, subtree: true, attributes: true,
        attributeFilter: ['class', 'hidden', 'open', 'aria-expanded'],
      });
    };
    const set = (n, x, y, w, h) => Object.assign(n.style, { left: x + 'px', top: y + 'px', width: Math.max(0, w) + 'px', height: Math.max(0, h) + 'px' });
    const updateValidity = () => {
      const next = ui.querySelector('[data-tour-ok]');
      if (next) next.disabled = !valid(currentStep());
    };
    const update = () => {
      frameId = 0;
      updateValidity();
      if (cur !== null && (!el.isConnected || !visible(el))) {
        const step = currentStep();
        const again = find(sel(step));
        if (again) { el = again; observeTarget(); }
        else if (step.back !== undefined) { run(step.back); return; } // مثلاً پنجره‌ی تسک بسته شد
        else return;
      }
      const vw = window.innerWidth, vh = window.innerHeight, pad = 6;
      const b = el.getBoundingClientRect();
      const pw = pop.offsetWidth, ph = pop.offsetHeight, gap = 16, m = 12;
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
    };
    const signal = listeners.signal;
    document.addEventListener('scroll', schedule, {capture: true, passive: true, signal});
    window.addEventListener('resize', schedule, {passive: true, signal});
    window.visualViewport?.addEventListener('resize', schedule, {passive: true, signal});
    document.addEventListener('tk:live', schedule, {signal});
    const onFieldChange = () => { updateValidity(); schedule(); };
    document.addEventListener('input', onFieldChange, {signal});
    document.addEventListener('change', onFieldChange, {signal});
    document.addEventListener('transitionend', e => {
      if (e.target.contains(el)) schedule();
    }, {signal});
    stopTracking = () => {
      cancelAnimationFrame(frameId);
      listeners.abort();
      size.disconnect();
      changes.disconnect();
    };
    observeTarget();
    update();
  };
  document.addEventListener('tk:ready', async () => {
    if(!pages[page])return;
    if (workflowPractice) {
      const designer = TK.qs('[data-wf-role-designer]');
      const start = () => {
        stepTotal = STEPS.length + Number(designer.dataset.wfPracticeSteps);
        run(0);
      };
      if (boot.restart) {
        const url = new URL(location.href);
        url.searchParams.delete('tour');
        history.replaceState(history.state, '', url);
      }
      if (designer?.startPractice) start();
      else designer?.addEventListener('wf:practice-ready', start, {once:true});
      return;
    }
    if (boot.restart) {
      const url = new URL(location.href);
      url.searchParams.delete('tour');
      history.replaceState(history.state, '', url);
      run(0);
      return;
    }
    const currentBoot = document.getElementById('boot');
    const response = await save('show');
    if (response?.shown && currentBoot === document.getElementById('boot')) run(0);
  },{once:true});
})();
