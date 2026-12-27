/* پنل مدیر ← فهرست پروژه‌ها: کلیک روی ردیف = پنجره‌ی جزئیات (سازنده، اعضا، تسک‌ها، تاریخ ایجاد)؛
   با کلیک روی «اعضا» یا «تسک‌ها» فهرست همان، با صفحه‌بندی (پیش‌فرض ۱۰، قابل انتخاب) در همان پنجره. */
document.addEventListener('tk:ready', () => {
  const E = TK.esc, F = TK.fa;
  const PER = TK.boot().adminList?.per || [10, 20, 50, 100];
  usersPart(E, F, PER);
  const m = TK.qs('#m-aproj'); if (!m) return;
  const info = TK.qs('#ap-info'), part = TK.qs('#ap-part');
  let pid = 0, cur = { kind: '', page: 1, per: PER[0] }, proj = null;

  const av = (name, src) => `<span class="avatar sm">${src ? `<img loading="lazy" decoding="async" src="${E(src)}" alt="">` : E(TK.initial(name))}</span>`;
  const pager = (d) => {
    if (d.pages <= 1 && d.total <= PER[0]) return '';
    const btn = (p, label, on = false, dis = false) => `<button type="button" class="btn btn-xs${on ? ' btn-primary' : ''}" data-ap-page="${p}"${dis ? ' disabled' : ''}>${label}</button>`;
    let h = btn(d.page - 1, '<i class="fa-solid fa-chevron-right"></i>', false, d.page <= 1);
    const from = Math.max(1, d.page - 2), to = Math.min(d.pages, d.page + 2);
    if (from > 1) h += btn(1, F(1)) + (from > 2 ? '<span class="faint">…</span>' : '');
    for (let i = from; i <= to; i++) h += btn(i, F(i), i === d.page);
    if (to < d.pages) h += (to < d.pages - 1 ? '<span class="faint">…</span>' : '') + btn(d.pages, F(d.pages));
    h += btn(d.page + 1, '<i class="fa-solid fa-chevron-left"></i>', false, d.page >= d.pages);
    return `<div class="flex between items-center wrap gap-2 mt-1 ap-pager"><div class="flex gap-1 items-center wrap">${h}</div>
      <label class="flex items-center gap-1 small muted users-per">نمایش در هر صفحه <select class="input" data-ap-per>${PER.map((n) => `<option value="${n}"${n === d.per ? ' selected' : ''}>${F(n)}</option>`).join('')}</select></label></div>`;
  };

  const loadPart = async () => {
    part.innerHTML = '<div class="muted small"><i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری…</div>';
    const r = await TK.get(`/admin/list/projects/${pid}/${cur.kind}`, { page: cur.page, per: cur.per });
    if (!TK.ok(r)) { part.innerHTML = `<div class="text-danger small">${E(r.message || 'خطا')}</div>`; return; }
    const head = cur.kind === 'members' ? `<h4><i class="fa-solid fa-users"></i> اعضای پروژه <span class="badge">${F(r.total)}</span></h4>` : `<h4><i class="fa-solid fa-list-check"></i> تسک‌های پروژه <span class="badge">${F(r.total)}</span></h4>`;
    const rows = cur.kind === 'members'
      ? r.items.map((x) => `<tr><td><div class="flex items-center gap-1">${av(x.name, x.avatar)}<b>${E(x.name)}</b></div></td><td class="ltr small">${E(x.mobile)}</td>
          <td><span class="badge${x.is_creator ? ' green' : ''}">${E(x.role)}</span></td><td class="small">${F(x.tasks)}</td><td class="small muted nowrap">${E(x.added_fa)}</td></tr>`).join('')
      : r.items.map((t) => `<tr><td class="bold">${E(t.title)}</td><td class="small">${E(t.assignee)}</td><td><span class="badge board-st tone-${E(t.tone)}">${E(t.status)}</span></td>
          <td class="small">${E(t.priority)}</td><td class="small${t.late ? ' prio-high' : ''}">${E(t.due_fa)}</td><td class="small muted nowrap">${E(t.created_fa)}</td></tr>`).join('');
    const th = cur.kind === 'members' ? '<th>عضو</th><th>موبایل</th><th>نقش</th><th>تسک</th><th>عضویت</th>' : '<th>تسک</th><th>مسئول</th><th>وضعیت</th><th>اولویت</th><th>سررسید</th><th>ایجاد</th>';
    part.innerHTML = head + `<div class="table-wrap"><table class="table"><thead><tr>${th}</tr></thead><tbody>${rows || '<tr><td colspan="6" class="center muted">موردی وجود ندارد.</td></tr>'}</tbody></table></div>` + pager(r);
    TK.qsa('[data-ap-show]', info).forEach((b) => b.classList.toggle('on', b.dataset.apShow === cur.kind));
  };

  const open = async (id) => {
    pid = id; cur = { kind: '', page: 1, per: PER[0] }; part.innerHTML = '';
    info.innerHTML = '<div class="muted small"><i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری…</div>';
    TK.modal.open(m);
    const r = await TK.get('/admin/list/projects/' + id);
    if (!TK.ok(r)) { info.innerHTML = `<div class="text-danger small">${E(r.message || 'خطا')}</div>`; return; }
    const p = r.project; proj = p;
    TK.qs('#ap-title').textContent = p.title;
    info.innerHTML = `${p.is_blocked ? '<div class="alert error mb-2"><i class="fa-solid fa-ban"></i> این پروژه مسدود شده است.</div>' : ''}
      ${p.description ? `<p class="muted small mb-2">${E(p.description)}</p>` : ''}
      <div class="grid ap-cards">
        <div class="card flat ap-card"><div class="xs muted">ایجادکننده</div><div class="flex items-center gap-1 mt-1">${av(p.creator, p.creator_avatar)}<div><b>${E(p.creator)}</b><div class="xs muted ltr">${E(p.creator_mobile || '')}</div></div></div>
          <button type="button" class="btn btn-sm btn-primary mt-2 ap-enter${p.can_enter ? '' : ' locked'}" data-ap-enter title="ورود به پنل سازنده با نقش مدیر و نمایش همین پروژه"><i class="fa-solid fa-right-to-bracket"></i> ورود به پروژه</button></div>
        <button type="button" class="card flat ap-card ap-link" data-ap-show="members"><div class="xs muted">تعداد اعضا</div><div class="ap-num">${F(p.members)} <span class="xs faint">از ${F(p.max_members)}</span></div><div class="xs ap-more">نمایش اعضا <i class="fa-solid fa-arrow-left"></i></div></button>
        <button type="button" class="card flat ap-card ap-link" data-ap-show="tasks"><div class="xs muted">تعداد تسک‌ها</div><div class="ap-num">${F(p.tasks)}</div><div class="xs muted">${F(p.tasks_done)} انجام‌شده${p.tasks_blocked ? ' • ' + F(p.tasks_blocked) + ' مسدود' : ''}</div><div class="xs ap-more">نمایش تسک‌ها <i class="fa-solid fa-arrow-left"></i></div></button>
        <div class="card flat ap-card"><div class="xs muted">تاریخ ایجاد</div><div class="bold mt-1">${E(p.created_fa)}</div><div class="xs muted mt-1">اولویت: ${E(p.priority_type)}</div></div>
      </div>`;
  };

  TK.on('click', 'tr[data-aproj]', (e, tr) => open(tr.dataset.aproj));
  TK.on('keydown', 'tr[data-aproj]', (e, tr) => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); open(tr.dataset.aproj); } });
  m.addEventListener('click', async (e) => {
    if (e.target.closest('[data-ap-enter]')) {
      if (!proj.can_enter) { TK.info(proj.enter_why || 'ورود ممکن نیست.', { title: 'ورود به پروژه', icon: 'fa-lock' }); return; }
      if (!(await TK.confirm(`پنل «${proj.creator}» (سازنده‌ی پروژه) با نقش مدیر در تب جدید باز می‌شود و پروژه‌ی «${proj.title}» در صفحه‌ی پروژه‌ها نمایش داده می‌شود. ادامه می‌دهید؟`, { okText: 'ورود به پروژه', danger: false }))) return;
      await TK.impersonate(proj.creator_id, '/projects?focus=' + proj.id);         // تب جدید؛ پنل مدیر همین‌جا می‌ماند
      return;
    }
    const s = e.target.closest('[data-ap-show]'); if (s) { cur = { kind: s.dataset.apShow, page: 1, per: cur.per }; loadPart(); return; }
    const pg = e.target.closest('[data-ap-page]'); if (pg && !pg.disabled) { cur.page = +pg.dataset.apPage; loadPart(); }
  });
  m.addEventListener('change', (e) => { if (e.target.matches('[data-ap-per]')) { cur.per = +e.target.value; cur.page = 1; loadPart(); } });
});

/* صفحه‌بندی مشترک پنجره‌ها: data-ap-page / data-ap-per (همان ظاهر بالا) */
function apPager(d, PER, F) {
  if (d.pages <= 1 && d.total <= PER[0]) return '';
  const btn = (p, label, on = false, dis = false) => `<button type="button" class="btn btn-xs${on ? ' btn-primary' : ''}" data-ap-page="${p}"${dis ? ' disabled' : ''}>${label}</button>`;
  let h = btn(d.page - 1, '<i class="fa-solid fa-chevron-right"></i>', false, d.page <= 1);
  const from = Math.max(1, d.page - 2), to = Math.min(d.pages, d.page + 2);
  if (from > 1) h += btn(1, F(1)) + (from > 2 ? '<span class="faint">…</span>' : '');
  for (let i = from; i <= to; i++) h += btn(i, F(i), i === d.page);
  if (to < d.pages) h += (to < d.pages - 1 ? '<span class="faint">…</span>' : '') + btn(d.pages, F(d.pages));
  h += btn(d.page + 1, '<i class="fa-solid fa-chevron-left"></i>', false, d.page >= d.pages);
  return `<div class="flex between items-center wrap gap-2 mt-1 ap-pager"><div class="flex gap-1 items-center wrap">${h}</div>
    <label class="flex items-center gap-1 small muted users-per">نمایش در هر صفحه <select class="input" data-ap-per>${PER.map((n) => `<option value="${n}"${n === d.per ? ' selected' : ''}>${F(n)}</option>`).join('')}</select></label></div>`;
}

/* پنل مدیر ← مدیریت کاربران: منوی ⋮ هر ردیف + پنجره‌ی «جزئیات» کاربر */
function usersPart(E, F, PER) {
  const dm = TK.qs('#m-udetail'); if (!dm) return;
  const tm = TK.qs('#m-utasks'), body = TK.qs('#ud-body'), tbody = TK.qs('#ut-body');
  // منوی ⋮: بیرون از جدول (position: fixed) تا در اسکرول جدول بریده نشود
  const closeMenus = () => TK.qsa('.u-menu.open').forEach((x) => { x.classList.remove('open'); x.querySelector('[data-umenu]')?.setAttribute('aria-expanded', 'false'); });
  TK.on('click', '[data-umenu]', (e, b) => {
    e.stopPropagation();
    const box = b.closest('.u-menu'), was = box.classList.contains('open'); closeMenus(); if (was) return;
    box.classList.add('open'); b.setAttribute('aria-expanded', 'true');
    const list = box.querySelector('.u-menu-list'), r = b.getBoundingClientRect();
    const h = list.offsetHeight, up = r.bottom + h + 8 > innerHeight;
    list.style.top = (up ? r.top - h - 6 : r.bottom + 6) + 'px'; list.style.left = Math.max(8, r.left) + 'px';
  });
  document.addEventListener('click', (e) => { if (e.target.closest('[data-umenu]')) return; if (!e.target.closest('.u-menu-list')) closeMenus(); else setTimeout(closeMenus, 0); });
  document.addEventListener('scroll', closeMenus, true);

  let user = null, tq = { page: 1, per: PER[0] }, detailRequest = 0;
  const enter = async (to, why) => {
    if (!user.can_enter) { TK.info(user.enter_why || why || 'ورود ممکن نیست.', { title: 'ورود به پنل کاربر', icon: 'fa-lock' }); return; }
    if (!(await TK.confirm(`پنل «${user.name}» با نقش مدیر در تب جدید باز می‌شود و همان صفحه نمایش داده می‌شود؛ پنل مدیر در همین تب می‌ماند. ادامه می‌دهید؟`, { okText: 'ورود به پنل', danger: false }))) return;
    await TK.impersonate(user.id, to);                                           // تب جدید؛ پنل مدیر همین‌جا می‌ماند
  };
  const open = async (id) => {
    const request = ++detailRequest;
    user = null;
    TK.qs('#ud-title').textContent = 'جزئیات کاربر';
    body.innerHTML = '<div class="muted small"><i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری…</div>';
    TK.modal.open(dm);
    const r = await TK.get(`/admin/users/${id}/details`);
    if (request !== detailRequest || !dm.classList.contains('open') || !dm.isConnected) return;
    if (!TK.ok(r)) { body.innerHTML = `<div class="text-danger small">${E(r.message || 'خطا')}</div>`; return; }
    user = r.user; const u = user;
    TK.qs('#ud-title').textContent = u.name;
    const options = Object.entries(u.category.options);
    const category = options.length ? `
      <form class="card flat mb-2" data-ud-category>
        <div class="flex items-center gap-2 wrap">
          <label for="ud-category-tier">دستهٔ کاربری</label>
          <select class="input" id="ud-category-tier" name="task_quota_tier">${options.map(([key, label]) => `<option value="${E(key)}"${key === u.category.key ? ' selected' : ''}>${E(label)}</option>`).join('')}</select>
          <button type="submit" class="btn btn-sm btn-primary" disabled>ذخیرهٔ دسته</button>
        </div>
      </form>` : `<div class="card flat mb-2"><span class="muted small">دستهٔ کاربری</span> <span class="badge">${E(u.category.label)}</span></div>`;
    const projects = r.projects.length ? r.projects.map((p) => `<button type="button" class="ud-proj" data-ud-proj="${E(p.to)}" title="ورود به پنل کاربر و فهرست تسک‌های این پروژه">
        <span class="avatar sm sq"><i class="fa-solid fa-diagram-project"></i></span><span class="grow min0"><b class="truncate">${E(p.title)}</b><span class="xs muted">${E(p.role)} • ${F(p.members)} عضو • ${F(p.my_tasks)} تسک او${p.blocked ? ' • مسدود' : ''}</span></span>
        <i class="fa-solid fa-arrow-left faint"></i></button>`).join('') : '<div class="muted small">عضو هیچ پروژه‌ای نیست.</div>';
    body.innerHTML = `<div class="flex items-center gap-2 mb-2"><span class="avatar lg">${u.avatar ? `<img loading="lazy" decoding="async" src="${E(u.avatar)}" alt="">` : E(TK.initial(u.name))}</span>
        <div><b>${E(u.name)}</b><div class="xs muted ltr">${E(u.mobile)}${u.email ? ' • ' + E(u.email) : ''}</div><span class="badge mt-1">${E(u.role)}</span></div></div>
      ${category}
      <div class="flex wrap gap-2 mb-2">
        ${u.quotas?.ai ? '<button type="button" class="btn btn-sm" data-ud-quota="ai"><i class="fa-solid fa-brain" aria-hidden="true"></i> ویرایش میزان مصرف هوش مصنوعی</button>' : ''}
        ${u.quotas?.storage ? '<button type="button" class="btn btn-sm" data-ud-quota="storage"><i class="fa-solid fa-hard-drive" aria-hidden="true"></i> ویرایش فضای ذخیره‌سازی</button>' : ''}
      </div>
      <div class="grid ap-cards mb-2">
        <div class="card flat ap-card"><div class="xs muted">پروژه‌ها</div><div class="ap-num">${F(r.projects.length)}</div></div>
        <button type="button" class="card flat ap-card ap-link" data-ud-tasks><div class="xs muted">تعداد تسک‌ها</div><div class="ap-num">${F(u.tasks)}</div>
          <div class="xs muted">${F(u.tasks_done)} انجام‌شده • ${F(u.tasks_review)} منتظر تأیید${u.tasks_late ? ' • ' + F(u.tasks_late) + ' عقب‌افتاده' : ''}</div><div class="xs ap-more">نمایش تسک‌ها <i class="fa-solid fa-arrow-left"></i></div></button>
        <div class="card flat ap-card"><div class="xs muted">تاریخ ایجاد</div><div class="bold mt-1">${E(u.created_fa)}</div></div>
        <div class="card flat ap-card"><div class="xs muted">آخرین بازدید</div><div class="bold mt-1">${u.last_active_ago ? E(u.last_active_ago) : 'هنوز وارد نشده'}</div>${u.last_active_fa ? `<div class="xs muted mt-1">${E(u.last_active_fa)}</div>` : ''}</div>
      </div>
      <h4><i class="fa-solid fa-diagram-project"></i> پروژه‌ها <span class="xs faint">(کلیک: ورود به پنل کاربر و تسک‌های همان پروژه)</span></h4>
      <div class="ud-projs">${projects}</div>`;
  };
  dm.addEventListener('change', (event) => {
    const form = event.target.closest('[data-ud-category]');
    if (form && user) form.querySelector('button').disabled = form.elements.task_quota_tier.value === user.category.key;
  });
  dm.addEventListener('submit', async (event) => {
    const form = event.target.closest('[data-ud-category]');
    if (!form) return;
    event.preventDefault();
    const account = user, select = form.elements.task_quota_tier, save = form.querySelector('button');
    if (!account || save.disabled) return;
    save.disabled = select.disabled = true;
    try {
      const r = await TK.post(`/admin/users/${encodeURIComponent(account.id)}/task-quota`, { task_quota_tier: select.value });
      if (TK.ok(r)) {
        account.category.key = r.category.key;
        account.category.label = r.category.label;
        account.quotas = null; // پیش‌فرض‌ها با دستهٔ جدید دوباره خوانده شوند.
        TK.toast(r.message, 'success');
      } else {
        TK.toast(r?.message || 'خطا', 'error');
      }
    } finally {
      select.disabled = false;
      save.disabled = select.value === account.category.key;
    }
  });
  const loadTasks = async () => {
    tbody.innerHTML = '<div class="muted small"><i class="fa-solid fa-spinner fa-spin"></i> در حال بارگذاری…</div>';
    const r = await TK.get(`/admin/users/${user.id}/tasks`, tq);
    if (!TK.ok(r)) { tbody.innerHTML = `<div class="text-danger small">${E(r.message || 'خطا')}</div>`; return; }
    const rows = r.items.map((t) => `<tr class="al-row" data-ud-task="${E(t.to)}" tabindex="0" title="ورود به پنل کاربر و باز کردن این تسک"><td class="bold">${E(t.title)}</td><td class="small">${E(t.project)}</td>
        <td><span class="badge board-st tone-${E(t.tone)}">${E(t.status)}</span></td><td class="small">${E(t.priority)}</td><td class="small${t.late ? ' prio-high' : ''}">${E(t.due_fa)}</td><td class="small muted nowrap">${E(t.created_fa)}</td></tr>`).join('');
    tbody.innerHTML = `<p class="hint">تسک‌هایی که مسئولشان «${E(user.name)}» است؛ با کلیک روی هر تسک با نقش مدیر وارد پنل او می‌شوید و همان تسک باز می‌شود.</p>
      <div class="table-wrap"><table class="table"><thead><tr><th>تسک</th><th>پروژه</th><th>وضعیت</th><th>اولویت</th><th>سررسید</th><th>ایجاد</th></tr></thead>
      <tbody>${rows || '<tr><td colspan="6" class="center muted">تسکی ندارد.</td></tr>'}</tbody></table></div>` + apPager(r, PER, F);
  };
  TK.on('click', '[data-user-details]', (e, b) => { closeMenus(); open(b.dataset.userDetails); });
  const qm = TK.qs('#m-ud-quota'), qf = TK.qs('#f-ud-quota');
  let quotaAccount = null, quotaKind = null, quotaSaving = false;
  dm.addEventListener('click', async (event) => {
    const button = event.target.closest('[data-ud-quota]');
    if (!button || !user || !qm || quotaSaving) return;
    const account = user, kind = button.dataset.udQuota;
    if (!account.quotas) {
      TK.busy(button, true);
      try {
        const r = await TK.get(`/admin/users/${encodeURIComponent(account.id)}/details`);
        if (!TK.ok(r)) { TK.toast(r.message || 'خطا در خواندن سهمیه', 'error'); return; }
        account.quotas = r.user.quotas;
      } finally { TK.busy(button, false); }
    }
    if (user !== account || !dm.classList.contains('open')) return;
    const quota = account.quotas?.[kind]; if (!quota) return;
    quotaAccount = account; quotaKind = kind;
    qf.action = TK.url(kind === 'ai' ? `/admin/ai-usage/${account.id}/quota` : `/admin/storage/users/${account.id}/quota`);
    TK.qs('#ud-quota-title').textContent = kind === 'ai' ? 'ویرایش میزان مصرف هوش مصنوعی' : 'ویرایش فضای ذخیره‌سازی';
    TK.qs('#ud-quota-name').textContent = account.name;
    TK.qs('#ud-quota-hint').textContent = (quota.limits.custom ? 'سهمیهٔ اختصاصی. ' : 'پیرو پیش‌فرض دستهٔ کاربری. ') + (kind === 'ai'
      ? 'سقف‌ها بر حسب توکن هستند؛ مصرف ثبت‌شده پاک نمی‌شود. بازگشت به پیش‌فرض، سقف‌های دستهٔ فعلی کاربر را اعمال می‌کند.'
      : 'سقف بر حسب مگابایت و بین پروژه‌های ساخته‌شدهٔ کاربر مشترک است. تغییر سقف یا بازگشت به پیش‌فرض هیچ فایلی را حذف نمی‌کند.');
    const labels = kind === 'ai' ? {daily: 'سقف روزانه (توکن)', monthly: 'سقف ماهانه (توکن)', total: 'سقف کلی (توکن)'} : {storage: 'سقف فضای مشترک (مگابایت)'};
    TK.qs('#ud-quota-fields').innerHTML = Object.entries(labels).map(([key, label]) => {
      const value = quota.limits[key], def = quota.defaults[key];
      return `<div class="field mb-2" data-ud-limit><label for="ud-limit-${key}">${E(label)}</label>
        <input class="input ltr" type="number" step="1" min="0" max="${kind === 'ai' ? '999999999999' : quota.max}" id="ud-limit-${key}" name="${key}" value="${value === null ? '' : E(String(value))}" ${value === null ? 'disabled' : 'required'}>
        <label class="check"><input type="checkbox" name="${key}_unlimited" value="1" data-ud-unlimited ${value === null ? 'checked' : ''}> نامحدود</label>
        <p class="small muted">پیش‌فرض دستهٔ ${E(account.category.label)}: ${def === null ? 'نامحدود' : F(def)}</p></div>`;
    }).join('');
    TK.modal.open(qm);
  });
  qf?.addEventListener('change', event => {
    if (!event.target.matches('[data-ud-unlimited]')) return;
    const input = event.target.closest('[data-ud-limit]').querySelector('input[type=number]');
    input.disabled = event.target.checked; input.required = !event.target.checked;
  });
  qf?.addEventListener('submit', async event => {
    event.preventDefault(); if (quotaSaving || !quotaAccount) return;
    const account = quotaAccount, kind = quotaKind, data = new FormData(qf), button = event.submitter;
    if (button?.name === 'reset') data.set('reset', '1');
    const controls = [...qf.querySelectorAll('input,button')], disabled = controls.map(el => el.disabled);
    quotaSaving = true; TK.busy(button, true); controls.forEach(el => el.disabled = true);
    try {
      const r = await TK.http(qf.action, {method: 'POST', form: data});
      TK.toast(r.message || 'خطا در ذخیرهٔ سهمیه', TK.ok(r) ? 'success' : 'error');
      if (TK.ok(r)) { account.quotas = null; if (quotaAccount === account && quotaKind === kind) TK.modal.close(qm); }
    } finally { TK.busy(button, false); controls.forEach((el, i) => el.disabled = disabled[i]); quotaSaving = false; }
  });
  dm.addEventListener('click', (e) => {
    const p = e.target.closest('[data-ud-proj]'); if (p) { enter(p.dataset.udProj); return; }
    if (e.target.closest('[data-ud-tasks]')) { tq = { page: 1, per: tq.per }; TK.qs('#ut-title').textContent = 'تسک‌های ' + user.name; TK.modal.open(tm); loadTasks(); }
  });
  tm.addEventListener('click', (e) => {
    const t = e.target.closest('[data-ud-task]'); if (t) { enter(t.dataset.udTask); return; }
    const pg = e.target.closest('[data-ap-page]'); if (pg && !pg.disabled) { tq.page = +pg.dataset.apPage; loadTasks(); }
  });
  tm.addEventListener('keydown', (e) => { const t = e.target.closest('[data-ud-task]'); if (t && e.key === 'Enter') enter(t.dataset.udTask); });
  tm.addEventListener('change', (e) => { if (e.target.matches('[data-ap-per]')) { tq.per = +e.target.value; tq.page = 1; loadTasks(); } });
}
