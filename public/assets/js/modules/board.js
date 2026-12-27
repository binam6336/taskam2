document.addEventListener('tk:ready', () => {
  const lockedReturn = TK.qs('[data-kb-lock-return]');
  if (lockedReturn) {
    lockedReturn.focus({ preventScroll: true });
    return;
  }
  if (!TK.qs('#kb-board') && !TK.qs('[data-live="board-body"]')) return;
  const boardData = (() => { try { return JSON.parse(TK.qs('#kb-data').textContent); } catch { return {}; } })();
  const statuses = boardData.statuses || {};
  const columnOf = status => statuses[status]?.column || status;
  const E = TK.esc;

  /* کشیدن فضای خالی بورد برای پیمایش؛ سطح کارت برای جابه‌جایی خود تسک است. */
  let pan = null;
  const NO_PAN = '.kb-card, .kb-handle, button, input, select, textarea, label, [data-kb-limit], .kb-limit-pop, .kb-menu';
  document.addEventListener('mousedown', (e) => {
    const board = e.target.closest?.('#kb-board');
    if (!board || e.button !== 0 || e.target.closest(NO_PAN) || board.scrollWidth <= board.clientWidth) return;
    pan = { board, x: e.clientX, y: e.clientY, left: board.scrollLeft, moved: false };
  });
  document.addEventListener('mousemove', (e) => {
    if (!pan) return;
    const dx = e.clientX - pan.x;
    if (!pan.moved) {
      if (Math.abs(dx) < 6 || Math.abs(dx) < Math.abs(e.clientY - pan.y)) return;   // کلیک ساده یا حرکت عمودی اسکرول حساب نمی‌شود
      pan.moved = true; pan.board.classList.add('kb-panning'); getSelection()?.removeAllRanges();
    }
    pan.board.scrollLeft = pan.left - dx;
    e.preventDefault();                                   // انتخاب متن هنگام کشیدن
  });
  const endPan = () => {
    if (!pan) return;
    if (pan.moved) {
      const b = pan.board;
      b.classList.remove('kb-panning');
      const eat = (ev) => { ev.stopPropagation(); ev.preventDefault(); };
      window.addEventListener('click', eat, { capture: true, once: true });
      setTimeout(() => window.removeEventListener('click', eat, { capture: true }), 0);
    }
    pan = null;
  };
  document.addEventListener('mouseup', endPan);
  window.addEventListener('blur', endPan);
  // کشیدن کارت و لینک آن با Pointer Events انجام می‌شود، نه drag بومی مرورگر.
  document.addEventListener('dragstart', (e) => { if (e.target.closest?.('#kb-board')) e.preventDefault(); });

  /* پروژه: جابه‌جایی بین بورد پروژه‌ها */
  const picker = TK.qs('[data-kb-project-picker]');
  if (picker) {
    document.addEventListener('pointerdown', (e) => {
      if (picker.open && !picker.contains(e.target)) picker.open = false;
    });
    picker.addEventListener('keydown', (e) => {
      if (e.key !== 'Escape' || !picker.open) return;
      e.preventDefault();
      e.stopPropagation();
      picker.open = false;
      picker.querySelector('summary').focus();
    });
    picker.addEventListener('focusout', (e) => {
      if (!picker.contains(e.relatedTarget)) picker.open = false;
    });
    picker.addEventListener('click', (e) => {
      if (e.target.closest('a')) picker.open = false;
    });
  }

  /* شمارنده‌ی ستون‌ها بعد از هر جابه‌جایی */
  const recount = () => TK.qsa('.kb-col:not([data-col="archived"])').forEach((c) => {
    const n = c.querySelectorAll('.kb-card').length;
    c.querySelectorAll('.kb-count').forEach((x) => { x.textContent = TK.fa(n); });
    if (n) c.classList.remove('kb-collapsed');
  });

  /* انتقال: جابه‌جایی فوری در صفحه، اگر سرور رد کرد برمی‌گردد */
  const move = async (card, status, reason = '') => {
    const from = card?.dataset.status;
    if (!card || from === status || card.classList.contains('kb-saving')) return;
    const column = columnOf(status);
    const list = TK.qs(`[data-drop="${CSS.escape(column)}"]`), back = card.parentElement, next = card.nextElementSibling;
    if (!list) return;
    list.prepend(card); card.dataset.status = status; recount();
    card.classList.add('kb-saving');
    const r = await TK.post('/board/tasks/' + card.dataset.id + '/move', { status, reason, expected_from: from });
    card.classList.remove('kb-saving');
    if (!TK.ok(r)) {
      back.insertBefore(card, next); card.dataset.status = from; recount();
      if (r?.error_code === 'TRANSITION_REASON_REQUIRED' || r?.code === 'TRANSITION_REASON_REQUIRED') {
        const explanation = await TK.prompt(r.message, { title: 'دلیل انتقال', multiline: true, required: true });
        if (typeof explanation === 'string' && explanation.trim()) return move(card, status, explanation);
        return;
      }
      TK.toast(r?.message || 'خطا در جابه‌جایی', 'error');
      return;
    }
    TK.toast(r.message, 'success', 1800);
    // ستون مقصد باز می‌ماند؛ تازه‌سازی و برجسته‌کردن کارت نباید نمای فعلی بورد را جابه‌جا کند.
    const dest = list.closest('.kb-col');
    if (dest) setPref(dest, false);
    await TK.reload();                         // علت توقف، مرتب‌سازی و شمارنده‌ها از سرور
    const nc = TK.qs('#kb-task-' + CSS.escape(card.dataset.id));
    if (nc) { nc.classList.add('kb-flash'); setTimeout(() => nc.classList.remove('kb-flash'), 1600); }
  };

  /* برگشت از بررسی به هر ستون کاری، با ثبت علت انجام می‌شود. */
  const allowed = (card,status) => (card.dataset.moves||'').split(' ').includes(status);
  const destinations = (card, column) => Object.keys(statuses).filter(status =>
    status !== card.dataset.status && columnOf(status) === column && allowed(card, status)
  );
  const request = async (card,status) => {
    if(card.dataset.status===status)return;
    if(!allowed(card,status)){TK.toast(`اجازه‌ی انتقال این تسک به «${statuses[status]?.label||status}» را ندارید.`,'error');return;}
    if(!boardData.role_workflow&&!boardData.can_override&&['review','done'].includes(card.dataset.status)&&!['review','done','archived'].includes(status)){
      const payload=await TK.returnTaskPrompt(card.dataset.id,status);if(!payload)return;
      return move(card,payload.return_to,payload.reason);
    }
    return move(card,status);
  };

  /* Whole-card pointer dragging: mouse, pen and touch share one commit path. */
  let dragged = null, dragSession = null;
  const clearDrag = () => {
    const session=dragSession;dragSession=null;dragged=null;
    if (!session) return;
    cancelAnimationFrame(session.frame);session.ghost?.remove();session.card.classList.remove('kb-dragging');
    if(session.card.hasPointerCapture(session.id))session.card.releasePointerCapture(session.id);
    TK.qsa('.kb-col.kb-over,.kb-col.kb-deny').forEach(col=>col.classList.remove('kb-over','kb-deny'));
    // پس از Escape ممکن است pointerup در نوبت بعد برسد؛ کلیک همان کارت نباید منوی انتقال باز کند.
    if(session.started){const eat=e=>{if(session.card.contains(e.target)){e.preventDefault();e.stopPropagation();}};window.addEventListener('click',eat,{capture:true,once:true});setTimeout(()=>window.removeEventListener('click',eat,true),350);}
  };
  const dragColumn = session => {
    const col=document.elementFromPoint(session.x,session.y)?.closest('.kb-col');
    TK.qsa('.kb-col.kb-over').forEach(item=>{if(item!==col)item.classList.remove('kb-over');});
    if(col && destinations(session.card,col.dataset.col).length){col.classList.remove('kb-collapsed');col.classList.add('kb-over');return col;}return null;
  };
  const followDrag = () => {
    const session=dragSession;if(!session?.started)return;
    if(!session.card.isConnected){clearDrag();return;}
    session.ghost.style.transform=`translate3d(${session.x-session.dx}px,${session.y-session.dy}px,0)`;
    const board=TK.qs('#kb-board'),rect=board.getBoundingClientRect(),left=Math.max(0,rect.left),right=Math.min(innerWidth,rect.right),zone=Math.min(80,(right-left)/4);
    let speed=0;if(session.x<left+zone)speed=-Math.min(20,(left+zone-session.x)/3);else if(session.x>right-zone)speed=Math.min(20,(session.x-right+zone)/3);
    board.scrollLeft+=speed;
    const col=dragColumn(session),list=col?.querySelector('.kb-list');
    if(list){const bounds=list.getBoundingClientRect();if(session.y<bounds.top+45)list.scrollTop-=10;else if(session.y>bounds.bottom-45)list.scrollTop+=10;}
    session.frame=requestAnimationFrame(followDrag);
  };
  document.addEventListener('pointerdown',e=>{
    const card=e.target.closest?.('#kb-board .kb-card[data-kb-draggable="true"]');
    if(!card||dragSession||!e.isPrimary||e.button!==0||card.classList.contains('kb-saving')||e.target.closest('button,input,textarea,select,.kb-menu'))return;
    dragSession={id:e.pointerId,card,startX:e.clientX,startY:e.clientY,x:e.clientX,y:e.clientY,started:false};
  });
  document.addEventListener('pointermove',e=>{
    const session=dragSession;if(!session||session.id!==e.pointerId)return;session.x=e.clientX;session.y=e.clientY;
    if(!session.started){if(Math.hypot(session.x-session.startX,session.y-session.startY)<6)return;
      session.started=true;dragged=session.card;closeMenu();const rect=dragged.getBoundingClientRect();session.dx=session.startX-rect.left;session.dy=session.startY-rect.top;
      session.ghost=dragged.cloneNode(true);session.ghost.removeAttribute('id');session.ghost.querySelectorAll('[id]').forEach(el=>el.removeAttribute('id'));session.ghost.classList.add('kb-drag-ghost');session.ghost.inert=true;session.ghost.setAttribute('aria-hidden','true');session.ghost.style.width=rect.width+'px';document.body.append(session.ghost);
      dragged.classList.add('kb-dragging');dragged.setPointerCapture(e.pointerId);getSelection()?.removeAllRanges();
      TK.qsa('.kb-col').forEach(col=>col.classList.toggle('kb-deny',!destinations(dragged,col.dataset.col).length));followDrag();
    }e.preventDefault();
  },{passive:false});
  document.addEventListener('pointerup',e=>{const session=dragSession;if(!session||session.id!==e.pointerId)return;const col=session.started?dragColumn(session):null,choices=col?destinations(session.card,col.dataset.col):[];clearDrag();if(choices.length===1)request(session.card,choices[0]);else if(choices.length>1)showMoveMenu(session.card,choices);});
  document.addEventListener('pointercancel',clearDrag);document.addEventListener('lostpointercapture',e=>{if(dragSession?.id===e.pointerId&&e.target===dragSession.card&&!dragSession.card.hasPointerCapture(e.pointerId))clearDrag();});window.addEventListener('blur',clearDrag);
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&dragSession){e.preventDefault();clearDrag();return;}const card=e.target.closest?.('#kb-board .kb-card');if(card&&e.target===card&&['Enter',' '].includes(e.key)){e.preventDefault();showMoveMenu(card);}});
  TK.on('contextmenu','#kb-board .kb-card',(e,card)=>{e.preventDefault();showMoveMenu(card);});
  TK.on('click','#kb-board .kb-card',(e,card)=>{if(!e.target.closest('a,button,input,label,.kb-menu')&&!dragSession?.started)showMoveMenu(card);});

  /* ───── ستون‌ها (v7.18، مثل کانبان دمو): جمع/باز کردن هر ستون با دکمه‌ی سربرگ، به تفکیک پروژه در localStorage
     (پیش‌فرض: ستون خالی جمع است، جز ستون شروع)؛ بعد از تازه‌سازی زنده (tk:live) دوباره اعمال می‌شود ───── */
  const kbRtl = () => getComputedStyle(TK.qs('#kb-board')).direction === 'rtl';
  const colKey = (c) => 'kx.kb.col.' + (TK.qs('#kb-board')?.dataset.project || '') + '.' + c.dataset.col;
  const pref = (c) => { try { return localStorage.getItem(colKey(c)); } catch { return null; } };
  const setPref = (c, v) => { try { localStorage.setItem(colKey(c), v ? '1' : '0'); } catch { /* حالت خصوصی */ } };
  const applyCols = () => TK.qsa('#kb-board > .kb-col').forEach((c) => {
    const p = pref(c);
    if (p !== null) c.classList.toggle('kb-collapsed', p === '1');
    c.querySelector('.kb-col-strip')?.setAttribute('aria-expanded', String(!c.classList.contains('kb-collapsed')));
  });
  applyCols();
  document.addEventListener('tk:live', applyCols);
  TK.on('click', '[data-kb-collapse]', (e, b) => {
    const c = b.closest('.kb-col'); c.classList.add('kb-collapsed'); setPref(c, true);
    c.querySelector('[data-kb-expand]')?.focus();
  });
  TK.on('click', '[data-kb-expand]', (e, b) => {
    const c = b.closest('.kb-col'); c.classList.remove('kb-collapsed'); setPref(c, false);
    c.querySelector('[data-kb-collapse]')?.focus();
  });
  // پیمایش افقی با صفحه‌کلید روی خود بورد (فوکوس‌پذیر)
  document.addEventListener('keydown', (e) => {
    if (e.target.id !== 'kb-board' || !['ArrowLeft', 'ArrowRight', 'Home', 'End'].includes(e.key)) return;
    e.preventDefault();
    const b = e.target, step = 300;
    if (e.key === 'Home') return b.scrollTo({ left: 0, behavior: 'smooth' });
    if (e.key === 'End') return b.scrollTo({ left: kbRtl() ? -b.scrollWidth : b.scrollWidth, behavior: 'smooth' });
    b.scrollBy({ left: e.key === 'ArrowLeft' ? -step : step, behavior: 'smooth' });
  });
  // ستون شروع (مگر کارت برجسته‌ای باشد): تأییدکننده «بررسی سرپرست»، بقیه ستون شروع بورد پروژه؛ اگر خالی بود اولین ستون دارای کارت
  if (!TK.qs('.kb-card.kb-focus')) {
    const b = TK.qs('#kb-board');
    const want = b && TK.qs(`#kb-board > .kb-col[data-col="${b.dataset.kbStart}"]`);
    const first = want && want.querySelector('.kb-card') ? want : TK.qsa('#kb-board > .kb-col').find((c) => c.querySelector('.kb-card'));
    if (first && b && b.scrollWidth > b.clientWidth + 2) {
      const br = b.getBoundingClientRect(), fr = first.getBoundingClientRect();
      // RTL: ستون را به لبه‌ی شروع (راست) بیاور
      b.scrollLeft += kbRtl() ? fr.right - br.right : fr.left - br.left;
    }
  }

  /* منوی «انتقال به…» (لمسی و صفحه‌کلید) */
  const closeMenu = () => { TK.qsa('.kb-menu').forEach((m) => m.remove()); TK.qsa('.kb-handle[aria-expanded="true"]').forEach((b) => b.setAttribute('aria-expanded', 'false')); };
  const showMoveMenu = (card, choices = Object.keys(statuses)) => {
    closeMenu();
    const m = document.createElement('div'); m.className = 'kb-menu'; m.setAttribute('role', 'menu');
    m.innerHTML = '<div class="kb-menu-h">انتقال به</div>' + choices.map(k => {
      const s = statuses[k];
      return `<button type="button" role="menuitem" data-kb-to="${E(k)}" ${k === card.dataset.status || !allowed(card, k) ? 'disabled' : ''}><i class="fa-solid ${E(s.icon)}"></i> ${E(s.label)}${k !== card.dataset.status && !allowed(card, k) ? ' <i class="fa-solid fa-lock kb-menu-lock"></i>' : ''}</button>`;
    }).join('');
    card.appendChild(m); card.querySelector('[data-kb-menu]')?.setAttribute('aria-expanded', 'true');
    m.querySelector('button:not([disabled])')?.focus({ preventScroll: true });
  };
  TK.on('click', '[data-kb-menu]', (e, b) => {
    const card = b.closest('.kb-card');
    if (card.querySelector('.kb-menu')) closeMenu();
    else showMoveMenu(card);
  });
  TK.on('click', '[data-kb-archive-task]', (e, b) => {
    e.preventDefault();
    const card = b.closest('.kb-card');
    if (!card || card.classList.contains('kb-saving')) return;
    closeMenu();
    request(card, 'archived');
  });
  TK.on('click', '[data-kb-to]', (e, b) => { const card = b.closest('.kb-card'); closeMenu(); request(card, b.dataset.kbTo); });
  document.addEventListener('click', (e) => { if (!e.target.closest('.kb-menu, [data-kb-menu], #kb-board .kb-card')) closeMenu(); });

  /* ستون بیشتر از سقف: آیکون ! → توضیح */
  const closeLimit = (except) => TK.qsa('.kb-limit-pop:not([hidden])').forEach((p) => { if (p !== except) { p.hidden = true; p.previousElementSibling?.setAttribute('aria-expanded', 'false'); } });
  TK.on('click', '[data-kb-limit]', (e, b) => {
    const pop = b.nextElementSibling;
    closeLimit(pop);
    pop.hidden = !pop.hidden;
    b.setAttribute('aria-expanded', pop.hidden ? 'false' : 'true');
  });
  document.addEventListener('click', (e) => { if (!e.target.closest('.kb-limit-pop, [data-kb-limit]')) closeLimit(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeLimit(); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') closeMenu(); });

  /* آمدن از جزئیات تسک (?task=): کارت برجسته در وسط دید */
  const f = TK.qs('.kb-card.kb-focus');
  if (f) f.scrollIntoView({ block: 'center', inline: 'center' });

  /* ───── فیلترها بدون دکمه (AJAX): فقط بخش برد از سرور تازه می‌شود و آدرس صفحه هم به‌روز می‌ماند ───── */
  const ff = TK.qs('.kb-filters');
  if (ff) {
    let seq = 0;
    const apply = async () => {
      const q = new URLSearchParams();
      new FormData(ff).forEach((v, k) => { if (typeof v === 'string' && v.trim() !== '') q.set(k, v.trim()); });
      history.replaceState(history.state, '', TK.url('/board') + (q.toString() ? '?' + q : ''));   // کارت برجسته (?task=) با فیلتر جدید کنار می‌رود
      const my = ++seq;
      while (TK.live.busy) await new Promise((r) => setTimeout(r, 40));
      if (my !== seq) return;                                        // تغییر جدیدتری در راه است
      const body = TK.qs('[data-live="board-body"]');
      body?.classList.add('kb-loading'); TK.progress.start();
      await TK.live.refresh();
      body?.classList.remove('kb-loading'); TK.progress.done();
    };
    ff.addEventListener('submit', (e) => { e.preventDefault(); apply(); });
    ff.querySelector('[name=q]')?.addEventListener('input', TK.debounce(apply, 350));
  }

  /* ───── آرشیو ───── */
  const filters = () => { const u = new URLSearchParams(location.search); return { project: u.get('project') || TK.qs('#kb-board')?.dataset.project || '', mine: u.get('mine') || '', q: u.get('q') || '' }; };

  // آیکون آرشیو در ستون «انجام‌شده»: همه‌ی انجام‌شده‌های این برد (با فیلترهای فعلی)
  TK.on('click', '[data-kb-archive-all]', async (e, b) => {
    const n = Number(b.dataset.kbArchiveAll) || 0;
    if (!(await TK.confirm(`${TK.fa(n)} تسک انجام‌شده به آرشیو برد منتقل شود؟ روی خود تسک‌ها اثری ندارد و از آرشیو قابل بازگردانی است.`, { okText: 'انتقال به آرشیو', danger: false }))) return;
    TK.busy(b, true);
    const r = await TK.post('/board/archive-done', filters());
    TK.busy(b, false);
    TK.toast(r?.message || 'خطا', TK.ok(r) ? 'success' : 'error');
    if (TK.ok(r)) TK.reload();
  });

  // «مشاهده بیشتر»: پاپ‌آپ همه‌ی آرشیو
  let archItems = [];
  const archRender = () => {
    const q = (TK.qs('#kb-arch-q').value || '').trim().toLowerCase();
    const rows = archItems.filter((t) => !q || t.title.toLowerCase().includes(q) || (t.project || '').toLowerCase().includes(q));
    TK.qs('#kb-arch-count').textContent = TK.fa(archItems.length);
    TK.qs('#kb-arch-list').innerHTML = rows.map((t) => `<div class="item kb-arch-item">
        <span class="avatar sm" title="${E(t.assignee || 'بدون مسئول')}">${t.assignee_avatar ? `<img loading="lazy" decoding="async" src="${E(t.assignee_avatar)}" alt="">` : E(TK.initial(t.assignee || '؟'))}</span>
        <div class="grow"><a class="bold" href="${E(t.url)}" data-open-task="${t.id}">${E(t.title)}</a>
          <div class="xs muted">${t.project ? `<i class="fa-solid fa-diagram-project"></i> ${E(t.project)} • ` : ''}آرشیو: ${E(t.archived_fa)}${t.completed_fa ? ` • انجام: ${E(t.completed_fa)}` : ''}</div></div>
        ${t.can_restore ? `<button type="button" class="btn btn-sm" data-kb-restore="${t.id}" data-restore-status="${E(t.restore_status || 'done')}" title="بازگرداندن به وضعیت پیش از آرشیو"><i class="fa-solid fa-rotate-left"></i> بازگردانی</button>` : ''}
      </div>`).join('') || '<div class="empty small">موردی در آرشیو نیست.</div>';
  };
  const archLoad = async () => {
    TK.qs('#kb-arch-list').innerHTML = '<div class="empty small"><span class="spin"></span></div>';
    const r = await TK.get('/board/archive', filters());
    archItems = TK.ok(r) ? r.items : [];
    if (!TK.ok(r)) TK.toast(r?.message || 'خطا در دریافت آرشیو', 'error');
    archRender();
  };
  TK.on('click', '[data-kb-archive-more]', () => { TK.qs('#kb-arch-q').value = ''; TK.modal.open('m-kb-archive'); archLoad(); });
  TK.qs('#kb-arch-q')?.addEventListener('input', archRender);
  TK.on('click', '[data-kb-restore]', async (e, b) => {
    TK.busy(b, true);
    const r = await TK.post('/board/tasks/' + b.dataset.kbRestore + '/move', { status: b.dataset.restoreStatus || 'done' });
    TK.toast(r?.message || 'خطا', TK.ok(r) ? 'success' : 'error');
    if (TK.ok(r)) { archItems = archItems.filter((t) => String(t.id) !== b.dataset.kbRestore); archRender(); TK.reload(); } else TK.busy(b, false);
  });
});
