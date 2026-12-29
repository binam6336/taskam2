document.addEventListener('tk:ready', () => {
  // «منتظر اقدام» ← برگرداندن تسک «بررسی سرپرست» برای اصلاح، بدون باز کردن تسک
  TK.on('click', '[data-dash-rework]', async (e, b) => {
    e.preventDefault();
    const payload=await TK.returnTaskPrompt(b.dataset.dashRework);if(!payload)return;
    const r=await TK.post('/tasks/'+b.dataset.dashRework+'/status',{status:'rework',...payload});
    TK.toast(r.message, TK.ok(r) ? 'success' : 'error'); if (TK.ok(r)) TK.reload();
  });
  const d = TK.boot().d; if (!d) return;
  const report=TK.qs('[data-dashboard-report]');
  const renderCharts=()=>{
    if(!report?.isConnected){document.removeEventListener('tk:theme',renderCharts);return;}
    const colors=getComputedStyle(document.body);
    const trend = TK.qs('#ch-trend');
    if (report.open || !report.contains(trend)) {
      TK.charts.line(trend, { labels: d.trend.labels, height: 174, smooth: true, areaOpacity: .48, series: [{ name: 'تسک تازه', data: d.trend.tasks, color: colors.getPropertyValue('--main').trim() }], empty: 'در ۷ روز اخیر تسک تازه‌ای به شما واگذار نشده است' });
    }
    if (!report.open) return;
    // DATA-003: تأییدشده / منتظر تأیید / در جریان (تحویل‌نشده)؛ مرکز = درصد تأییدشده
    const ratio = d.stats.total ? Math.round((d.stats.completed / d.stats.total) * 100) : 0;
    TK.charts.donut(TK.qs('#ch-ratio'), { rounded: true, items: [{ label: 'تأییدشده', value: d.stats.completed, color: colors.getPropertyValue('--chart-reviewed').trim() }, { label: 'منتظر تأیید', value: d.stats.waiting || 0, color: colors.getPropertyValue('--chart-waiting').trim() }, { label: 'در جریان', value: d.stats.pending, color: colors.getPropertyValue('--chart-open').trim() }],
      center: '<div>' + TK.fa(ratio) + '٪<div class="donut-l">تأییدشده</div></div>', empty: 'هنوز تسکی که مسئولش شما باشید ثبت نشده است' });
    const po = d.prio_open || d.stats;   // پایه‌ی شمارش: فقط تسک‌های باز (همان تب «در جریان»)
    TK.charts.bars(TK.qs('#ch-prio'), { height: 190, empty: 'تسک در جریانی ندارید', items: [{ label: 'زیاد', value: po.high, color: colors.getPropertyValue('--danger-ink').trim() }, { label: 'متوسط', value: po.medium, color: colors.getPropertyValue('--warn-ink').trim() }, { label: 'کم', value: po.low, color: colors.getPropertyValue('--main').trim() }] });
  };
  report?.addEventListener('toggle',renderCharts);
  document.addEventListener('tk:theme',renderCharts);
  renderCharts();

});

// پیشخوان v5.6: فیلتر اولویت، بخش‌های تاشو، چیپ‌های پرش، انیمیشن ورود، کیبورد (N و ↑/↓)
document.addEventListener('tk:ready', () => {
  if (!TK.qs('[data-live="dash-main"]')) return;
  const store = {
    get(k) { try { return localStorage.getItem(k); } catch { return null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { /* حالت خصوصی */ } },
  };
  const PK = 'tk.dash.prio', SK = 'tk.dash.sec.';
  const NAMES = { high: 'بالا', medium: 'متوسط', low: 'پایین' };
  const reduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const expanded = new Set();
  const lanes = new Map();
  let prio = store.get(PK); if (!['all', 'high', 'medium', 'low'].includes(prio)) prio = 'all';

  const applyFilter = (announce) => {
    TK.qsa('[data-dash-prio]').forEach((b) => b.setAttribute('aria-pressed', String(b.dataset.dashPrio === prio)));
    let shown = 0;
    TK.qsa('[data-dash-period]').forEach(body=>{
      const rows=TK.qsa('.dash-task',body), matches=rows.filter(r=>prio==='all'||r.dataset.prio===prio);
      const limit=Number(body.dataset.previewLimit)||4, open=expanded.has(body.dataset.dashPeriod);
      const visible=new Set(open?matches:matches.slice(0,limit));rows.forEach(r=>r.hidden=!visible.has(r));
      const empty=TK.qs('.dash-empty',body);if(empty)empty.hidden=matches.length>0;
      const more=TK.qs('[data-dash-more]',body);if(more){more.hidden=matches.length<=limit;more.setAttribute('aria-expanded',String(open));more.textContent=open?'نمایش کمتر':'نمایش '+TK.fa(matches.length-limit)+' تسک دیگر';}
      shown+=visible.size;
    });
    const live = TK.qs('#dash-filter-live');
    if (live && announce) live.textContent = TK.fa(shown) + ' تسک نمایش داده می‌شود' + (prio === 'all' ? '' : ' (اولویت ' + NAMES[prio] + ')');
  };
  const applySections = () => TK.qsa('[data-dash-sec]').forEach((b) => {
    const open = store.get(SK + b.dataset.dashSec) !== '0';
    b.setAttribute('aria-expanded', String(open));
    const body = document.getElementById(b.getAttribute('aria-controls')); if (body) body.hidden = !open;
  });
  const animate = () => {
    if (reduced()) return;
    TK.qsa('.dash-focus .dash-tasks').forEach((list) => TK.qsa('.dash-task', list).forEach((r, i) => {
      r.style.setProperty('animation-delay', (i * 35) + 'ms'); r.classList.add('dash-in');
    }));
  };
  const init = (anim) => { applySections(); applyFilter(false); if (anim) animate(); };
  init(true);
  // به‌روزرسانی زنده‌ی بخش بالای پیشخوان (data-live) HTML را عوض می‌کند → وضعیت دوباره اعمال شود
  document.addEventListener('toggle', (e) => {
    if (e.target.matches?.('[data-dash-lane]')) lanes.set(e.target.dataset.dashLane, e.target.open);
  }, true);
  document.addEventListener('tk:live', () => {
    TK.qsa('[data-dash-lane]').forEach((lane) => {
      if (lanes.has(lane.dataset.dashLane)) lane.open = lanes.get(lane.dataset.dashLane);
    });
    init(false);
  });

  TK.on('click', '[data-dash-prio]', (e, b) => { prio = b.dataset.dashPrio; store.set(PK, prio); applyFilter(true); });
  // هر سه بازه همیشه دیده می‌شوند؛ نوار بالا فقط به بخش انتخابی پرش می‌کند.
  const tabSel=(b,focus)=>{
    TK.qsa('[data-dash-tab]').forEach(t=>{if(t===b)t.setAttribute('aria-current','location');else t.removeAttribute('aria-current');});
    const section=document.getElementById(b.getAttribute('aria-controls'));
    section?.scrollIntoView({behavior:reduced()?'auto':'smooth',block:'start'});
    if(focus)b.focus({preventScroll:true});
  };
  TK.on('click','[data-dash-tab]',(e,b)=>{if(e.ctrlKey||e.metaKey||e.shiftKey||e.altKey)return;e.preventDefault();tabSel(b,false);TK.qs('h4',document.getElementById(b.getAttribute('aria-controls')))?.focus({preventScroll:true});});
  TK.on('keydown','[data-dash-tab]',(e,b)=>{const all=TK.qsa('[data-dash-tab]'),i=all.indexOf(b),k={ArrowLeft:1,ArrowRight:-1,Home:-i,End:all.length-1-i}[e.key];if(k===undefined)return;e.preventDefault();tabSel(all[(i+k+all.length)%all.length],true);});
  TK.on('click','[data-dash-more]',(e,b)=>{const key=b.dataset.dashMore;if(expanded.has(key))expanded.delete(key);else expanded.add(key);applyFilter(true);});
  TK.on('click', '[data-dash-sec]', (e, b) => {
    const open = b.getAttribute('aria-expanded') !== 'true';
    store.set(SK + b.dataset.dashSec, open ? '1' : '0'); applySections();
  });
  // چیپ‌های خلاصه: پرش به بخش و فوکوس روی اولین لینک/دکمه‌ی قابل‌مشاهده‌ی آن
  TK.on('click', '[data-dash-jump]', (e, b) => {
    const sec = document.getElementById(b.dataset.dashJump); if (!sec) return;
    const tog = TK.qs('[data-dash-sec]', sec);
    if (tog && tog.getAttribute('aria-expanded') === 'false') tog.click();
    sec.scrollIntoView({ behavior: reduced() ? 'auto' : 'smooth', block: 'start' });
    const target = TK.qsa('.dash-sec-body a:not([hidden]), .dash-sec-body button:not([hidden]), .list a, .list button', sec).find((x) => x.offsetParent !== null)
      || TK.qs('a, button', sec);
    if (target) target.focus({ preventScroll: true });
  });
  // کیبورد: N/ی = ثبت سریع؛ ↑/↓ روی ردیف تسک = ردیف قابل‌مشاهده‌ی بعدی/قبلی (Enter خود لینک را باز می‌کند)
  document.addEventListener('keydown', (e) => {
    if (e.ctrlKey || e.metaKey || e.altKey) return;
    const el = document.activeElement;
    if ((e.key === 'ArrowDown' || e.key === 'ArrowUp') && el && el.classList.contains('dash-task')) {
      const rows = TK.qsa('[data-live="dash-main"] .dash-task').filter((r) => !r.hidden && r.offsetParent !== null);
      const i = rows.indexOf(el), next = rows[i + (e.key === 'ArrowDown' ? 1 : -1)];
      if (next) { e.preventDefault(); next.focus(); }
      return;
    }
    if (e.key !== 'n' && e.key !== 'N' && e.key !== 'ی') return;
    if (el && (el.isContentEditable || /^(INPUT|TEXTAREA|SELECT)$/.test(el.tagName))) return;
    if (TK.qs('.modal.open')) return;
    const fab = TK.qs('.qa-fab'); if (fab) { e.preventDefault(); fab.click(); }
  });
});
