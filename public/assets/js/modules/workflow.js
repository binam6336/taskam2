/* طراح فرآیند پروژه؛ فهرست‌های بومی برای لمس و صفحه‌کلید، Drag & Drop برای دسکتاپ. */
document.addEventListener('tk:ready', () => {
  const root = TK.qs('#workflow'), data = TK.boot().workflow;
  if (!root || !data) return;
  let routes = { ...data.routes }, saved = { ...data.routes }, revision = data.revision, dragging = '', saving = false;
  const labels = data.labels, roles = Object.keys(data.targets), E = TK.esc, save = root.querySelector('[data-wf-save]');
  const dirty = () => roles.some(role => routes[role] !== saved[role]);
  TK.leaveGuard = dirty;
  const route = start => {
    const path = [start], seen = new Set(); let node = start;
    while (node !== 'done') {
      if (seen.has(node) || !routes[node]) return null;
      seen.add(node); node = routes[node]; path.push(node);
    }
    return path;
  };
  function render() {
    const paths = roles.map(route), missing = [...new Set(Object.values(routes))].filter(role => role !== 'done' && !data.members[role]?.length);
    const valid = paths.every(Boolean) && !missing.length;
    root.querySelector('[data-wf-preview]').innerHTML = roles.map((role, index) => `<div class="wf-path"><div class="wf-path-label">تحویل توسط ${E(labels[role])}</div><ol>${(paths[index] || [role]).map((node, i) => `<li class="${node === 'done' ? 'is-final' : ''}"><span>${node === 'done' ? '✓' : TK.fa(i + 1)}</span>${E(labels[node])}</li>`).join('')}</ol></div>`).join('');
    const status = root.querySelector('[data-wf-validation]');
    status.classList.toggle('is-error', !valid);
    status.textContent = !paths.every(Boolean) ? 'مسیر باید بدون حلقه به تکمیل‌شده برسد.' : missing.length ? 'ابتدا بررسی‌کنندهٔ فعال اضافه کنید: ' + missing.map(role => labels[role]).join('، ') : 'همهٔ مسیرها به تکمیل‌شده می‌رسند.';
    root.querySelector('[data-wf-state]').textContent = dirty() ? 'تغییرات ذخیره‌نشده' : data.enabled ? 'نسخهٔ ذخیره‌شده' : 'آمادهٔ ساخت مسیر شما';
    if (save) save.disabled = saving || !valid || (data.enabled && !dirty());
    root.querySelectorAll('[data-wf-next]').forEach(el => { el.value = routes[el.dataset.wfNext]; });
    root.querySelectorAll('[data-wf-role]').forEach(el => el.classList.toggle('is-changed', routes[el.dataset.wfRole] !== saved[el.dataset.wfRole]));
  }
  root.addEventListener('change', e => { const role = e.target.dataset.wfNext; if (data.can_edit && role) { routes[role] = e.target.value; render(); } });
  const clearDrag = () => { dragging = ''; root.querySelectorAll('.is-drop-ok,.is-drop-no,.is-dragging').forEach(el => el.classList.remove('is-drop-ok','is-drop-no','is-dragging')); };
  root.addEventListener('dragstart', e => {
    const chip = e.target.closest('[data-wf-drag]'); if (!chip || !data.can_edit) return;
    dragging = chip.dataset.wfDrag; e.dataTransfer.setData('text/plain', dragging); e.dataTransfer.effectAllowed = 'copy'; chip.classList.add('is-dragging');
    root.querySelectorAll('[data-wf-drop]').forEach(el => el.classList.add(data.targets[el.dataset.wfDrop].includes(dragging) ? 'is-drop-ok' : 'is-drop-no'));
  });
  root.addEventListener('dragover', e => { const drop = e.target.closest('[data-wf-drop]'); if (drop && data.can_edit && data.targets[drop.dataset.wfDrop].includes(dragging)) { e.preventDefault(); e.dataTransfer.dropEffect = 'copy'; } });
  root.addEventListener('drop', e => {
    const drop = e.target.closest('[data-wf-drop]');
    if (drop && data.can_edit && data.targets[drop.dataset.wfDrop].includes(dragging)) { e.preventDefault(); routes[drop.dataset.wfDrop] = dragging; render(); }
    clearDrag();
  });
  root.addEventListener('dragend', clearDrag);
  root.addEventListener('click', async e => {
    const preset = e.target.closest('[data-wf-preset]');
    if (preset && data.can_edit) { routes = preset.dataset.wfPreset === 'simple' ? { member:'done', supervisor:'done', unit_manager:'done', admin:'done' } : preset.dataset.wfPreset === 'full' ? { member:'supervisor', supervisor:'unit_manager', unit_manager:'admin', admin:'done' } : { member:'supervisor', supervisor:'done', unit_manager:'done', admin:'done' }; render(); }
    if (e.target.closest('[data-wf-reset]')) { routes = { ...saved }; render(); }
    if (!e.target.closest('[data-wf-save]') || !data.can_edit || saving || save.disabled) return;
    const submitted = { ...routes }, payload = { revision };
    roles.forEach(role => payload['routes[' + role + ']'] = submitted[role]);
    saving = true; render(); TK.busy(save, true);
    try {
      const result = await TK.post(root.dataset.endpoint, payload);
      if (TK.ok(result)) { const cfg = result.data || result; revision = cfg.revision; saved = submitted; data.enabled = true; }
      TK.toast(result.message, TK.ok(result) ? 'success' : 'error');
    } finally { saving = false; TK.busy(save, false); render(); }
  });
  render();
});
