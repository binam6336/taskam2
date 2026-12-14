/* ویرایشگر ستون‌های بورد (v6.1): تنظیمات بورد هر پروژه (چرخ‌دنده) و «محتوا ← بورد» در پنل مدیر.
   ستون‌های ثابت (منتظر بررسی، انجام‌شده) حذف نمی‌شوند؛ فقط نام، آیکون و رنگشان عوض می‌شود.
   حذف ستونی که تسک دارد: ستون مقصد همان‌جا پرسیده می‌شود (moves). */
document.addEventListener('tk:ready', () => {
  const E = TK.esc;
  const setup = (ed) => {
    if (!ed || ed.dataset.ready) return;
    ed.dataset.ready = '1';
    const list = TK.qs('[data-bs-cols]', ed), startSel = TK.qs('[data-bs-start]', ed);
    const isProject = ed.dataset.scope === 'project';
    let st = null;             // {columns, start, icons, tones, max, max_label}
    let removed = [];          // ستون‌های حذف‌شده: {col, to}
    let seq = 0, dirty = false, expandedKey = '';
    const loadingControls=()=>TK.qsa('[data-bs-add],[data-bs-save],[data-bs-reset]',ed).forEach(btn=>btn.disabled=true);
    loadingControls();

    const freeCols = () => st.columns.filter((c) => !c.fixed);
    const touch = () => { dirty = true; };
    const toneDot = (t) => `<span class="bs-tone tone-${E(t)}" aria-hidden="true"></span>`;

    const picker = (c,i) => `<section class="bs-pop" data-i="${i}" aria-label="ظاهر ستون «${E(c.label)}»">
      <div class="bs-preview"><span class="bs-preview-symbol"><i class="fa-solid ${E(c.icon)}"></i></span><div><small>پیش‌نمایش ستون</small><b data-bs-preview-name>${E(c.label)}</b></div><button type="button" class="btn btn-ghost btn-icon" data-bs-close-picker aria-label="بستن انتخاب ظاهر"><i class="fa-solid fa-xmark"></i></button></div>
      <div class="bs-pop-h"><b>نماد مرحله</b><span>${TK.fa(st.icons.length)} انتخاب</span></div><div class="bs-icons">${st.icons.map(ic=>`<button type="button" data-set-icon="${E(ic)}" class="${ic===c.icon?'on':''}" title="${E(st.icon_labels[ic]||ic)}" aria-label="${E(st.icon_labels[ic]||ic)}" aria-pressed="${ic===c.icon}"><i class="fa-solid ${E(ic)}"></i></button>`).join('')}</div>
      <div class="bs-pop-h"><b>رنگ مرحله</b><span>${E(st.tones[c.tone]||'')}</span></div><div class="bs-tones">${Object.entries(st.tones).map(([k,l])=>`<button type="button" data-set-tone="${E(k)}" class="${k===c.tone?'on':''}" title="${E(l)}" aria-label="${E(l)}" aria-pressed="${k===c.tone}">${toneDot(k)}</button>`).join('')}</div></section>`;
    const draw = () => {
      list.innerHTML = st.columns.map((c, i) => `
        <li class="bs-row bs-column tone-${E(c.tone)}${c.fixed ? ' fixed' : ''}${c.key==='done'?' bs-terminal':''}" data-i="${i}" data-key="${E(c.key)}" ${i<st.columns.length-1?'data-bs-link':''}>
          <div class="bs-column-top"><button type="button" class="bs-grip" draggable="false" ${c.key==='done'?'disabled':''} title="برای جابه‌جایی بکشید" aria-label="جابه‌جایی ستون «${E(c.label)}»"><i class="fa-solid ${c.key==='done'?'fa-lock':'fa-grip-vertical'}"></i></button><span class="bs-number">${TK.fa(i+1)}</span><span class="bs-kind">${c.key==='done'?'پایان قفل‌شده':c.fixed?'مرحلهٔ فرآیند':'ستون کاری'}</span>${!c.fixed?`<button type="button" class="btn btn-ghost btn-icon btn-xs bs-del" data-bs-del="${i}" title="حذف ستون" aria-label="حذف ستون «${E(c.label)}»"><i class="fa-solid fa-trash"></i></button>`:''}</div>
          <div class="bs-column-name"><div class="bs-pick-wrap"><button type="button" class="bs-icon-btn" data-bs-icon="${i}" aria-expanded="${expandedKey===c.key}" title="آیکون و رنگ" aria-label="آیکون و رنگ ستون «${E(c.label)}»"><i class="fa-solid ${E(c.icon)}"></i><small>ظاهر</small></button></div><input class="input bs-label" value="${E(c.label)}" maxlength="${st.max_label}" data-bs-label="${i}" aria-label="نام ستون" required></div>
          <div class="bs-role">${E(c.fixed?c.role:'یک مرحلهٔ کاری پروژه؛ ترتیب را با کشیدن تغییر دهید.')}</div>
          <div class="bs-column-foot"><span class="badge bs-count">${TK.fa(c.count||0)} تسک</span><div class="bs-move"><button type="button" class="btn btn-ghost btn-sm" data-bs-up="${i}" ${i===0||c.key==='done'?'disabled':''} aria-label="انتقال به قبل">قبل <i class="fa-solid fa-arrow-up"></i></button><button type="button" class="btn btn-ghost btn-sm" data-bs-down="${i}" ${c.key==='done'||i>=st.columns.length-2?'disabled':''} aria-label="انتقال به بعد">بعد <i class="fa-solid fa-arrow-down"></i></button></div></div>
          ${expandedKey===c.key?picker(c,i):''}
        </li>`).join('') + removed.map((r, j) => `
        <li class="bs-row removed">
          <i class="fa-solid fa-trash bs-rm-ic" aria-hidden="true"></i>
          <div class="grow min0"><b>«${E(r.col.label)}»</b> حذف می‌شود${r.col.count ? `؛ ${TK.fa(r.col.count)} تسکش منتقل شود به:` : '.'}
            ${r.col.count ? `<select class="input bs-target" data-bs-target="${j}" aria-label="ستون مقصد تسک‌های «${E(r.col.label)}»">${st.columns.filter((c) => c.key !== 'done').map((c) => `<option value="${E(c.key)}" ${c.key === r.to ? 'selected' : ''}>${E(c.label)}</option>`).join('')}</select>` : ''}</div>
          <button type="button" class="btn btn-sm" data-bs-undo="${j}"><i class="fa-solid fa-rotate-left"></i> برگرداندن</button>
        </li>`).join('');
      const cur = st.start;
      startSel.innerHTML = freeCols().map((c) => `<option value="${E(c.key)}" ${c.key === cur ? 'selected' : ''}>${E(c.label)}</option>`).join('');
      if (!freeCols().some((c) => c.key === cur)) st.start = freeCols()[0]?.key || '';
      TK.qs('[data-bs-save]',ed).disabled=false;TK.qs('[data-bs-reset]',ed).disabled=false;
      TK.qs('[data-bs-add]', ed).disabled = st.columns.length >= st.max;
    };

    const load = async () => {
      const my = ++seq;loadingControls();
      list.innerHTML = '<li class="bs-loading"><span class="spin"></span></li>';
      const r = await TK.get(ed.dataset.load, isProject ? { project: ed.dataset.project } : {});
      if (my !== seq) return;
      if (!TK.ok(r)) { list.innerHTML = `<li class="bs-loading">${E(r?.message || 'خطا در دریافت تنظیمات')}</li>`; return; }
      st = { columns: r.columns, start: r.start, icons: r.icons, icon_labels: r.icon_labels || {}, tones: r.tones, max: r.max, max_label: r.max_label };
      removed = []; dirty = false; expandedKey = ''; draw();
    };

    /* انتخاب‌گر در خود ردیف باز می‌شود تا در موبایل هم بریده نشود. */
    const closePop = () => { expandedKey=''; TK.qsa('.bs-pop', ed).forEach(p=>p.remove()); TK.qsa('[data-bs-icon]',ed).forEach(b=>b.setAttribute('aria-expanded','false')); };
    ed.addEventListener('click', (e) => {
      if (drag?.moved) return;
      const ib=e.target.closest('[data-bs-icon]');
      if(ib){const c=st.columns[+ib.dataset.bsIcon];expandedKey=expandedKey===c.key?'':c.key;draw();list.querySelector(`[data-key="${CSS.escape(c.key)}"] [data-bs-icon]`)?.focus();return;}
      const close=e.target.closest('[data-bs-close-picker]');
      if(close){const row=close.closest('.bs-column');closePop();row.querySelector('[data-bs-icon]')?.focus();return;}
      const si=e.target.closest('[data-set-icon]'),stn=e.target.closest('[data-set-tone]');
      if(si||stn){const i=+e.target.closest('.bs-pop').dataset.i;if(si)st.columns[i].icon=si.dataset.setIcon;else st.columns[i].tone=stn.dataset.setTone;const selector=si?`[data-set-icon="${CSS.escape(si.dataset.setIcon)}"]`:`[data-set-tone="${CSS.escape(stn.dataset.setTone)}"]`;touch();draw();list.querySelector(selector)?.focus({preventScroll:true});return;}
      if(e.target.closest('.bs-column')?.dataset.key!==expandedKey)closePop();
      const up = e.target.closest('[data-bs-up]'), down = e.target.closest('[data-bs-down]');
      if (up || down) {
        const i = +(up || down).dataset[up ? 'bsUp' : 'bsDown'], j = up ? i - 1 : i + 1;
        if (j < 0 || j >= st.columns.length || st.columns[i].key==='done' || st.columns[j].key==='done') return;
        [st.columns[i], st.columns[j]] = [st.columns[j], st.columns[i]]; touch(); draw();
        TK.qs(`[data-bs-${up ? 'up' : 'down'}="${j}"]:not([disabled])`, ed)?.focus(); return;
      }
      const del = e.target.closest('[data-bs-del]');
      if (del) {
        const i = +del.dataset.bsDel;if(st.columns[i].fixed)return;const [col] = st.columns.splice(i, 1);
        if (!col.key.startsWith('new')) removed.push({ col, to: col.count ? (st.start !== col.key ? st.start : freeCols()[0]?.key) : '' });
        if (st.start === col.key) st.start = freeCols()[0]?.key || '';
        touch(); draw(); return;
      }
      const undo = e.target.closest('[data-bs-undo]');
      if (undo) {
        const [r] = removed.splice(+undo.dataset.bsUndo, 1);
        if (st.columns.length >= st.max) { removed.splice(+undo.dataset.bsUndo, 0, r); TK.toast('حداکثر ' + TK.fa(st.max) + ' ستون.', 'error'); return; }
        const di = st.columns.findIndex((c) => c.key === 'done');
        st.columns.splice(di < 0 ? st.columns.length : di, 0, r.col); touch(); draw(); return;
      }
    });
    ed.addEventListener('keydown', (e) => { if (e.key === 'Escape' && TK.qs('.bs-pop', ed)) { e.stopPropagation(); const row=TK.qs('.bs-pop',ed).closest('.bs-column');closePop();row.querySelector('[data-bs-icon]')?.focus(); } });
    ed.addEventListener('input', (e) => {
      const l = e.target.closest('[data-bs-label]');
      if (l) { const preview=l.closest('.bs-column').querySelector('[data-bs-preview-name]');if(preview)preview.textContent=l.value; st.columns[+l.dataset.bsLabel].label = l.value; touch(); const o = startSel.querySelector(`option[value="${CSS.escape(st.columns[+l.dataset.bsLabel].key)}"]`); if (o) o.textContent = l.value; }
    });
    ed.addEventListener('change', (e) => {
      const t = e.target.closest('[data-bs-target]');
      if (t) { removed[+t.dataset.bsTarget].to = t.value; touch(); }
      if (e.target === startSel) { st.start = startSel.value; touch(); }
    });
    TK.qs('[data-bs-add]', ed).addEventListener('click', () => {
      if (st.columns.length >= st.max) return;
      const di = st.columns.findIndex((c) => c.key === 'review');
      const col = { key: 'new' + Date.now().toString(36), label: 'ستون جدید', icon: 'fa-list-ul', tone: 'info', desc: '', fixed: false, role: '', count: 0 };
      st.columns.splice(di < 0 ? st.columns.length : di, 0, col); touch(); draw();
      const inp = TK.qs(`[data-bs-label="${st.columns.indexOf(col)}"]`, ed); inp?.focus(); inp?.select();
    });

    /* ترتیب DOM حین کشیدن عوض می‌شود؛ FLIP فاصلهٔ جابه‌جایی ردیف‌ها را نرم می‌کند.
       دادهٔ اصلی فقط در رهاکردن معتبر تغییر می‌کند؛ لغو هیچ تغییری ذخیره نمی‌کند. */
    let drag=null;
    const reduced=()=>matchMedia('(prefers-reduced-motion: reduce)').matches;
    const positions=()=>new Map([...list.querySelectorAll('.bs-column')].map(el=>[el,el.getBoundingClientRect().top]));
    const animateRows=before=>{for(const [el,y] of before){const delta=y-el.getBoundingClientRect().top;el.getAnimations().forEach(a=>a.cancel());if(!reduced()&&Math.abs(delta)>1)el.animate([{transform:`translateY(${delta}px)`},{transform:'translateY(0)'}],{duration:200,easing:'cubic-bezier(.2,.8,.2,1)'});}};
    const moveDrag=()=>{
      const d=drag;if(!d?.moved)return;
      const rect=list.getBoundingClientRect();if(d.x<rect.left||d.x>rect.right)return;
      const rows=[...list.querySelectorAll('.bs-column')],index=rows.indexOf(d.row);
      // offsetTop مستقل از انیمیشنِ در حال اجرا است.
      const target=rows.find(row=>row!==d.row&&d.y<rect.top+row.offsetTop+row.offsetHeight/2)||rows.find(row=>row.dataset.key==='done');
      if(!target||target===d.row.nextElementSibling||target===d.row)return;
      const targetIndex=rows.indexOf(target);
      if(targetIndex===index)return;
      const before=positions();list.insertBefore(d.row,target);d.grip.focus({preventScroll:true});d.grip.setPointerCapture(d.id);animateRows(before);
    };
    const tick=()=>{
      if(!drag)return;
      if(!ed.isConnected){finishDrag(false);return;}
      if(drag.moved){const body=ed.closest('.modal-body')||document.scrollingElement,rect=body===document.scrollingElement?{top:0,bottom:innerHeight}:body.getBoundingClientRect();
        const speed=drag.y<rect.top+55?-12:drag.y>rect.bottom-55?12:0;if(speed){body.scrollTop+=speed;moveDrag();}}
      drag.frame=requestAnimationFrame(tick);
    };
    const finishDrag=commit=>{
      const d=drag;if(!d)return;drag=null;window.removeEventListener('keydown',cancelKey,true);window.removeEventListener('blur',cancelBlur);cancelAnimationFrame(d.frame);d.row.classList.remove('dragging');list.classList.remove('bs-sorting');
      if(d.grip.hasPointerCapture(d.id))d.grip.releasePointerCapture(d.id);
      const before=positions(),keys=[...list.querySelectorAll('.bs-column')].map(el=>el.dataset.key);
      if(commit&&d.moved&&keys.join('|')!==st.columns.map(c=>c.key).join('|')){const byKey=new Map(st.columns.map(c=>[c.key,c]));st.columns=keys.map(k=>byKey.get(k));touch();TK.qs('[data-bs-announcement]',ed).textContent='ستون «'+byKey.get(d.key).label+'» به جایگاه '+TK.fa(keys.indexOf(d.key)+1)+' منتقل شد.';}
      expandedKey=d.expanded;draw();
      // عناصر تازهٔ draw با کلید به جایگاه قبلی وصل می‌شوند.
      const oldByKey=new Map([...before].map(([el,y])=>[el.dataset.key,y]));animateRows(new Map([...list.querySelectorAll('.bs-column')].map(el=>[el,oldByKey.get(el.dataset.key)??el.getBoundingClientRect().top])));
      list.querySelector(`[data-key="${CSS.escape(d.key)}"] .bs-grip`)?.focus({preventScroll:true});
    };
    const cancelKey=e=>{if(e.key==='Escape'&&drag){e.preventDefault();e.stopImmediatePropagation();finishDrag(false);}};
    const cancelBlur=()=>finishDrag(false);
    ed.closest('.modal')?.addEventListener('tk:close',cancelBlur);
    list.addEventListener('pointerdown',e=>{const grip=e.target.closest('.bs-grip:not(:disabled)');if(!grip||e.button!==0||drag)return;const row=grip.closest('.bs-column');drag={row,grip,key:row.dataset.key,id:e.pointerId,x:e.clientX,y:e.clientY,fromX:e.clientX,fromY:e.clientY,moved:false,expanded:expandedKey};window.addEventListener('keydown',cancelKey,true);window.addEventListener('blur',cancelBlur);grip.focus({preventScroll:true});grip.setPointerCapture(e.pointerId);e.preventDefault();drag.frame=requestAnimationFrame(tick);});
    list.addEventListener('pointermove',e=>{const d=drag;if(!d||e.pointerId!==d.id)return;d.x=e.clientX;d.y=e.clientY;if(!d.moved&&Math.hypot(d.x-d.fromX,d.y-d.fromY)>5){d.moved=true;closePop();d.row.classList.add('dragging');list.classList.add('bs-sorting');}if(d.moved){e.preventDefault();moveDrag();}});
    list.addEventListener('pointerup',e=>{if(!drag||e.pointerId!==drag.id)return;const rect=list.getBoundingClientRect(),body=ed.closest('.modal-body')?.getBoundingClientRect()||{top:0,bottom:innerHeight};finishDrag(e.clientX>=rect.left&&e.clientX<=rect.right&&e.clientY>=Math.max(rect.top,body.top)&&e.clientY<=Math.min(rect.bottom,body.bottom));});
    list.addEventListener('pointercancel',()=>finishDrag(false));
    list.addEventListener('keydown',e=>{if(e.key==='Escape'&&drag){e.preventDefault();e.stopPropagation();finishDrag(false);}});
    // هنگام خروج از تب، ردیف معلق یا حلقهٔ انیمیشن باقی نمی‌ماند.


    const send = async (data) => {
      finishDrag(false);
      const btn = TK.qs('[data-bs-save]', ed); TK.busy(btn, true);
      const r = await TK.post(ed.dataset.save, data);
      TK.busy(btn, false);
      TK.toast(r?.message || 'خطا', TK.ok(r) ? 'success' : 'error', TK.ok(r) ? 3500 : 6000);
      if (!TK.ok(r)) return;
      dirty = false;
      if (isProject) { TK.modal.close('m-board-settings'); TK.visit(location.href, { push: false, scroll: window.scrollY, preserveBoard: true }); } else load();
    };
    TK.qs('[data-bs-save]', ed).addEventListener('click', () => {
      if (st.columns.some((c) => !String(c.label).trim())) { TK.toast('نام همه‌ی ستون‌ها را وارد کنید.', 'error'); TK.qs('.bs-label:invalid', ed)?.focus(); return; }
      const moves = {}; removed.forEach((r) => { if (r.col.count) moves[r.col.key] = r.to; });
      const config = { columns: st.columns.map((c) => ({ key: c.key, label: c.label.trim(), icon: c.icon, tone: c.tone, desc: c.desc || '' })), start: st.start };
      send({ project: ed.dataset.project, config: JSON.stringify(config), moves: JSON.stringify(moves) });
    });
    TK.qs('[data-bs-reset]', ed).addEventListener('click', async () => {
      const msg = isProject ? 'بورد این پروژه به چیدمان پیش‌فرض برگردد؟ تسک‌های ستون‌هایی که در پیش‌فرض نیستند به ستون شروع منتقل می‌شوند.'
        : 'بورد پیش‌فرض به چیدمان اولیه‌ی کارلیکس برگردد؟ پروژه‌هایی که بورد اختصاصی ندارند همان را می‌بینند.';
      if (!(await TK.confirm(msg, { okText: 'بازگشت به پیش‌فرض' }))) return;
      send({ project: ed.dataset.project, reset: 1 });
    });
    ed.isDirty = () => dirty;
    ed.reload = load;
    if (!isProject) load();
  };

  TK.qsa('[data-board-editor]').forEach(setup);
  // پنجره‌ی تنظیمات بورد پروژه: با هر بار باز شدن از سرور (تعداد تسک‌های ستون‌ها تازه باشد)
  TK.on('click', '#kb-settings', () => {
    const ed = TK.qs('#m-board-settings [data-board-editor]'); if (!ed) return;
    setup(ed); ed.reload(); TK.modal.open('m-board-settings');
  });
  const trigger=TK.qs('#kb-settings');if(trigger)trigger.disabled=false;
});
