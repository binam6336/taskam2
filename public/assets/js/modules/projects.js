document.addEventListener('tk:ready', () => {
  if (!TK.qs('#f-project')) return;
  // ?focus=<id> (از پنل مدیر ← «ورود به پروژه»): کارت همان پروژه برجسته و دیده شود
  const fid = new URLSearchParams(location.search).get('focus');
  const fc = fid && /^[a-z0-9]{12}$/.test(fid) ? TK.qs('#proj-' + fid) : null;
  if (fc) {
    fc.classList.add('proj-focus');
    setTimeout(() => fc.scrollIntoView({ behavior: 'smooth', block: 'center' }), 150);
    fc.addEventListener('animationend', () => fc.classList.add('proj-focus-done'), { once: true });
  }
  const data = () => { try { return JSON.parse(TK.qs('#proj-data').textContent); } catch { return { list: {}, colleagues: [], permDefs: {}, me: 0 }; } };
  const E = TK.esc, form = TK.qs('#f-project'), list = TK.qs('#members-list');

  /* لیست اعضا: سازنده و خودِ کاربر هرگز نمایش داده نمی‌شوند (همیشه عضوند) و نام اعضا از داده‌ی خود پروژه می‌آید */
  const memberChecks = (members = [], pendingIds = []) => {
    const hide = new Set([data().me, ...members.filter((m) => m.is_creator).map((m) => m.id)]);
    const names = new Map(data().colleagues.map((c) => [c.id, c.name]));
    members.forEach((m) => names.set(m.id, m.name));
    pendingIds.forEach((id) => { if (!names.has(id)) names.set(id, 'کاربر در انتظار تأیید'); });
    const selected = new Set(members.map((m) => m.id));
    const rows = [...names].filter(([id]) => !hide.has(id));
    const keep = members.filter((m) => hide.has(m.id)).map((m) => `<input type="hidden" name="members[]" value="${m.id}">`).join('');
    list.innerHTML = keep + (rows.map(([id, name]) => `<label class="project-person"><input type="checkbox" name="members[]" value="${id}" ${selected.has(id) || pendingIds.includes(id) ? 'checked' : ''}><span class="project-person-name"><b>${E(name)}</b>${pendingIds.includes(id) ? '<small>در انتظار تأیید کاربر</small>' : ''}</span></label>`).join('') || '<div class="muted small">همکار دیگری برای افزودن وجود ندارد. از بخش «همکاران» همکار اضافه کنید.</div>');
  };

  TK.qs('#btn-new-project').addEventListener('click', () => {
    TK.resetForm(form); form.setAttribute('action', TK.url('/projects')); form.max_members.value = 10; form.priority_type.value = 'category';
    TK.qs('#proj-title-h').textContent = 'پروژه جدید'; TK.qs('#members-field').classList.remove('hidden'); memberChecks(); TK.modal.open('m-project');
  });

  /* ستون دسترسی‌ها: سه گروه تسک، پروژه و بورد پروژه */
  const chips = (keys, defs, empty) => keys.map((k) => `<span class="dc-9a70ac chip">${E(defs[k]?.label || k)}</span>`).join('') || `<span class="faint small">${empty}</span>`;
  const permCell = (m) => `<div class="perm-cell"><span class="perm-cell-l">تسک:</span>${chips(m.task_perms, data().taskPermDefs, 'بدون دسترسی')}</div>
    <div class="perm-cell"><span class="perm-cell-l">پروژه:</span>${chips(m.perms, data().permDefs, 'بدون دسترسی ویژه')}</div>
    <div class="perm-cell"><span class="perm-cell-l">برد:</span><span class="dc-9a70ac chip"><i class="fa-solid fa-eye"></i> ${E(m.board_view_all ? 'تسک‌های همه‌ی اعضا' : viewSummary(m.board_view.length))}</span>${m.board_perms.map((k) => `<span class="dc-9a70ac chip">${E(data().boardPermDefs[k]?.label || k)}</span>`).join('')}${limitChip(m.board_limits)}</div>`;
  const limitText = (l) => Object.entries(data().limitDefs).filter(([k]) => l && l[k] !== undefined && l[k] !== '').map(([k, d]) => `${d.label}: ${TK.fa(l[k])}`).join('، ');
  const limitChip = (l) => { const t = limitText(l); return t ? `<span class="dc-9a70ac chip" title="سقف تعداد تسک"><i class="fa-solid fa-gauge-high"></i> ${E(t)}</span>` : ''; };
  const viewSummary = (n) => (n ? `تسک‌های خودش + ${TK.fa(n)} نفر` : 'فقط تسک‌های خودش');
  const roleBadge = (k) => { const r = data().roles[k] || data().roles.custom; return `<span class="badge role-badge ${E(r.tone)}" title="${E(r.desc)}"><i class="fa-solid ${E(r.icon)}"></i> ${E(r.label)}</span>`; };

  /* مدیریت پروژه */
  const manage = (id) => {
    const p = data().list[id]; const can = (k) => p.perms.includes(k);
    TK.qs('#mem-title').textContent = p.title;
    TK.qs('#mem-body').innerHTML = `
      <div class="flex gap-1 wrap mb-2">${can('add_member') ? `<button class="btn btn-primary btn-sm" data-add-mem="${id}"><i class="fa-solid fa-user-plus"></i> افزودن عضو</button>` : ''}${can('edit_project') ? `<button class="btn btn-sm" data-edit-proj="${id}"><i class="fa-solid fa-pen"></i> ویرایش اطلاعات پروژه</button>` : ''}</div>
      <div class="card flat mb-2 add-mem-box" id="add-mem-box" hidden>
        <div class="search mb-1"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="add-mem-q" placeholder="${E(TK.ph('project_member_search', 'جستجو در همکاران (نام یا موبایل)…'))}"></div>
        <div class="add-mem-list" id="add-mem-list"></div>
        <div class="flex gap-1 mt-1"><button type="button" class="btn btn-primary btn-sm" id="add-mem-go" disabled><i class="fa-solid fa-check"></i> افزودن انتخاب‌شده‌ها</button><button type="button" class="btn btn-sm" data-add-mem-close>انصراف</button></div>
      </div>
      <div class="table-wrap"><table class="table"><thead><tr><th>عضو</th><th>نقش</th><th></th></tr></thead><tbody>
      ${p.members.map((m) => `<tr><td><div class="flex items-center gap-1"><span class="avatar sm">${m.avatar ? `<img loading="lazy" decoding="async" src="${E(m.avatar)}" alt="">` : E(TK.initial(m.name))}</span><div><div>${E(m.name)}</div><div class="xs muted ltr">${E(m.mobile)}</div></div></div></td>
        <td>${m.is_creator ? '<span class="badge green"><i class="fa-solid fa-star"></i> سازنده</span>' : roleBadge(m.role)}</td>
        <td class="nowrap"><button class="btn btn-xs" data-mdetail="${id}:${m.id}" title="جزئیات دسترسی‌ها" aria-label="جزئیات دسترسی‌ها"><i class="fa-solid fa-eye"></i></button>
          ${!m.is_creator && can('manage_permissions') ? `<button class="btn btn-xs" data-mperm="${id}:${m.id}" title="تغییر نقش و دسترسی‌ها" aria-label="تغییر نقش و دسترسی‌ها"><i class="fa-solid fa-key"></i></button>` : ''}
          ${!m.is_creator && can('remove_member') ? `<button class="btn btn-xs btn-danger" data-post="${TK.url('/projects/' + id + '/members/' + m.id + '/remove')}" data-confirm="«${E(m.name)}» از پروژه حذف شود؟"><i class="fa-solid fa-user-minus"></i></button>` : ''}</td></tr>`).join('')}
      </tbody></table></div>`;
    TK.modal.open('m-members');
  };
  TK.on('click', '[data-project]', (e, t) => manage(t.dataset.project));

  /* «افزودن عضو» بالای جدول اعضا: جستجو در همکاران و انتخاب چندتایی (ویرایش اطلاعات پروژه جدا ماند) */
  let addPid = 0;
  const addDraw = () => {
    const p = data().list[addPid]; if (!p) return;
    const q = TK.qs('#add-mem-q').value.trim().toLowerCase(), have = new Set([...p.members.map((m) => m.id), ...(p.pending || [])]);
    const rows = data().colleagues.filter((c) => !have.has(c.id) && (!q || c.name.toLowerCase().includes(q) || String(c.mobile || '').includes(q)));
    TK.qs('#add-mem-list').innerHTML = rows.length ? rows.map((c) => `<label class="check"><input type="checkbox" value="${c.id}"><div class="flex items-center gap-1"><span class="avatar xs">${c.avatar ? `<img loading="lazy" decoding="async" src="${E(c.avatar)}" alt="">` : E(TK.initial(c.name))}</span><b>${E(c.name)}</b></div></label>`).join('')
      : `<div class="muted small">${data().colleagues.length ? 'همکاری با این جستجو پیدا نشد یا همه عضو پروژه‌اند.' : 'همکاری ندارید؛ از بخش «همکاران» همکار اضافه کنید.'}</div>`;
    TK.qs('#add-mem-go').disabled = true;
  };
  TK.on('click', '[data-add-mem]', (e, t) => { addPid = t.dataset.addMem; const b = TK.qs('#add-mem-box'); b.hidden = false; TK.qs('#add-mem-q').value = ''; addDraw(); TK.qs('#add-mem-q').focus(); });
  TK.on('click', '[data-add-mem-close]', () => { TK.qs('#add-mem-box').hidden = true; });
  TK.on('input', '#add-mem-q', addDraw);
  TK.on('change', '#add-mem-list input', () => { TK.qs('#add-mem-go').disabled = !TK.qs('#add-mem-list input:checked'); });
  TK.on('click', '#add-mem-go', async (e, b) => {
    const ids = TK.qsa('#add-mem-list input:checked').map((i) => i.value); if (!ids.length) return;
    TK.busy(b, true); const msgs = [];
    for (const id of ids) { const r = await TK.post('/projects/' + addPid + '/members/add', { user_id: id }); msgs.push(r.message); if (!TK.ok(r)) { TK.toast(r.message, 'error'); break; } }
    TK.busy(b, false);
    if (msgs.length) TK.toast(ids.length > 1 ? 'اعضای انتخاب‌شده اضافه شدند (یا برایشان درخواست عضویت رفت).' : msgs[0], 'success');
    TK.modal.close('m-members'); TK.reload();
  });

  /* جزئیات دسترسی‌های یک عضو (در فهرست اعضا فقط نشان نقش دیده می‌شود) */
  TK.on('click', '[data-mdetail]', (e, t) => {
    const [pid, uid] = t.dataset.mdetail.split(':'), p = data().list[pid], m = p.members.find((x) => x.id === uid);
    TK.qs('#md-name').textContent = m.name;
    TK.qs('#md-body').innerHTML = `<div class="flex items-center gap-1 mb-2"><span class="avatar">${m.avatar ? `<img loading="lazy" decoding="async" src="${E(m.avatar)}" alt="">` : E(TK.initial(m.name))}</span>
        <div><b>${E(m.name)}</b><div class="xs muted ltr">${E(m.mobile)}</div></div><span class="grow"></span>${m.is_creator ? '<span class="badge green"><i class="fa-solid fa-star"></i> سازنده</span>' : roleBadge(m.role)}</div>
      ${m.is_creator ? '<p class="muted small">سازنده‌ی پروژه همه‌ی دسترسی‌ها را دارد.</p>' : `<p class="xs muted mb-1">${E((data().roles[m.role] || data().roles.custom).desc)}</p>${permCell(m)}`}
      ${!m.is_creator && p.perms.includes('manage_permissions') ? `<div class="mt-2"><button class="btn btn-sm" data-mperm="${pid}:${uid}" data-close-detail aria-label="بستن"><i class="fa-solid fa-key"></i> تغییر نقش و دسترسی‌ها</button></div>` : ''}`;
    TK.modal.open('m-mdetail');
  });
  TK.on('click', '[data-close-detail]', () => TK.modal.close('m-mdetail'));

  TK.on('click', '[data-edit-proj]', (e, t) => {
    const p = data().list[t.dataset.editProj]; TK.modal.close('m-members');
    TK.resetForm(form); form.setAttribute('action', TK.url('/projects/' + p.id + '/update'));
    TK.qs('#proj-title-h').textContent = 'ویرایش پروژه';
    form.project_title.value = p.title; form.project_description.value = p.description || ''; form.max_members.value = p.max_members; form.priority_type.value = p.priority_type || 'category';
    const canMem = p.perms.includes('add_member') || p.perms.includes('remove_member');
    TK.qs('#members-field').classList.toggle('hidden', !canMem); TK.qs('#members-present').disabled = !canMem;
    memberChecks(p.members, p.pending);
    ['project_title', 'project_description', 'max_members', 'profile_image'].forEach((n) => (form[n].disabled = !p.perms.includes('edit_project')));
    TK.qsa('[name=priority_type]', form).forEach((r) => (r.disabled = !p.perms.includes('edit_project')));
    TK.modal.open('m-project');
  });

  // نقش و دسترسی فقط در کارت عضوِ صفحهٔ فرآیند ویرایش می‌شوند.
  TK.on('click','[data-mperm]',(e,t)=>{
    const [project,member]=t.dataset.mperm.split(':');
    TK.modal.close('m-members');TK.modal.close('m-mdetail');
    TK.visit(TK.url('/projects/'+encodeURIComponent(project)+'/workflow')+'?member='+encodeURIComponent(member)+'&access=1');
  });
});
