document.addEventListener('tk:ready', () => {
  if (TK.checklistEditor) return;
  const editors = new WeakMap();
  // فقط منبع اصلی فرم؛ کادرهای متن دیداری نباید دوباره ویرایشگر بسازند.
  const selector = '#f-task textarea[name="description"],#f-note textarea[name="note"],.note-edit>textarea:not(.checklist-prose)';
  const parse = text => {
    const rows = [];
    String(text || '').split(/\r\n|\n|\r/).forEach(line => {
      const match = line.match(/^\s*[-*] \[([ xX])\] ?(.*)$/);
      if (match) rows.push({check: true, done: match[1].toLowerCase() === 'x', text: match[2]});
      else if (rows.length && !rows[rows.length - 1].check) rows[rows.length - 1].text += '\n' + line;
      else rows.push({check: false, text: line});
    });
    // حتی فهرست بدون مقدمه هم کادر متن جدا دارد؛ کادر خالی دادهٔ اضافی ذخیره نمی‌کند.
    if (rows[0]?.check) rows.unshift({check: false, text: '', virtual: true});
    return rows;
  };
  const serialize = rows => rows.filter(row => !row.virtual || row.text !== '').map(row => row.check ? '- [' + (row.done ? 'x' : ' ') + '] ' + row.text : row.text).join('\n');
  const mount = (ta, force = false) => {
    let state = editors.get(ta);
    if (!force && !parse(ta.value).some(row => row.check)) {
      if (state) { state.box.remove(); editors.delete(ta); }
      ta.hidden = false;
      return;
    }
    if (state && state.last === ta.value) {
      // ریست فرم، کنترل‌های دیداری را هم پاک می‌کند؛ مقدارشان از متن اصلی بازگردانده شود.
      state.box.querySelectorAll('[data-checklist-index]').forEach(line => {
        const row = state.rows[Number(line.dataset.checklistIndex)];
        const input = row.check ? line.querySelector('input[type=text]') : line;
        if (input.value !== row.text) input.value = row.text;
        if (row.check) { line.querySelector('input[type=checkbox]').checked = !!row.done; line.classList.toggle('is-checked', !!row.done); }
      });
      state.box.querySelectorAll('input,textarea,button').forEach(el => el.disabled = ta.disabled || ta.readOnly);
      return;
    }
    if (!state) {
      const box = document.createElement('div');
      box.className = 'checklist-composer'; box.setAttribute('role', 'group'); box.setAttribute('aria-label', 'متن و چک‌لیست');
      ta.after(box); state = {box, rows: [], last: null, active: null}; editors.set(ta, state);
    }
    state.rows = parse(ta.value); ta.hidden = true;
    const save = () => { state.last = serialize(state.rows); ta.value = state.last; ta.dispatchEvent(new Event('input', {bubbles: true})); };
    const redraw = focus => {
      if (!state.rows.some(row => row.check)) { mount(ta); ta.focus(); }
      else paint(focus);
    };
    const paint = focus => {
      state.box.replaceChildren();
      state.rows.forEach((row, index) => {
        const input = document.createElement(row.check ? 'input' : 'textarea');
        input.className = row.check ? 'input' : 'input checklist-prose';
        if (row.check) input.type = 'text'; else input.rows = 3;
        if (ta.hasAttribute('data-mention-ta')) input.setAttribute('data-mention-ta', '');
        input.value = row.text; input.placeholder = row.check ? 'متن مورد چک‌لیست' : ta.placeholder || 'متن';
        input.setAttribute('aria-label', row.check ? 'متن مورد چک‌لیست' : 'متن جدا از چک‌لیست');
        input.disabled = ta.disabled || ta.readOnly;
        input.addEventListener('focus', () => { state.active = input; });
        input.addEventListener('input', () => { row.text = input.value; save(); });
        input.addEventListener('keydown', e => {
          if (e.key === 'Enter' && !e.ctrlKey && !e.metaKey && document.querySelector('#mn-pop:not([hidden])')) return;
          if (e.key === 'Enter' && (e.ctrlKey || e.metaKey)) { e.preventDefault(); ta.form?.requestSubmit(); return; }
          if (!row.check) return;
          if (e.key === 'Enter') {
            e.preventDefault(); const pos = input.selectionStart, tail = input.value.slice(input.selectionEnd); row.text = input.value.slice(0, pos);
            if (!row.text && !tail) { row.check = false; save(); redraw(index); return; }
            state.rows.splice(index + 1, 0, {check: true, done: false, text: tail}); save(); paint(index + 1);
          }
          if (e.key === 'Backspace' && !input.value && state.rows.length > 1) { e.preventDefault(); state.rows.splice(index, 1); save(); redraw(Math.max(0, index - 1)); }
        });
        if (!row.check) { input.dataset.checklistIndex = index; state.box.append(input); return; }
        input.addEventListener('paste', e => {
          const text = e.clipboardData?.getData('text/plain'); if (!text?.includes('\n')) return;
          e.preventDefault(); const lines = (input.value.slice(0, input.selectionStart) + text + input.value.slice(input.selectionEnd)).split(/\r?\n/);
          state.rows.splice(index, 1, ...lines.map(text => ({check: true, done: false, text}))); save(); paint(index + lines.length - 1);
        });
        const line = document.createElement('div'); line.dataset.checklistIndex = index; line.className = 'checklist-compose-row' + (row.done ? ' is-checked' : '');
        const check = document.createElement('input'); check.type = 'checkbox'; check.checked = !!row.done; check.disabled = ta.disabled || ta.readOnly;
        check.setAttribute('aria-label', 'انجام‌شدن مورد ' + state.rows.slice(0, index + 1).filter(row => row.check).length);
        check.addEventListener('change', () => { row.done = check.checked; line.classList.toggle('is-checked', row.done); save(); });
        const remove = document.createElement('button'); remove.type = 'button'; remove.className = 'btn btn-ghost btn-xs'; remove.textContent = '×';
        remove.setAttribute('aria-label', 'حذف این خط'); remove.disabled = ta.disabled || ta.readOnly;
        remove.addEventListener('click', () => { state.rows.splice(index, 1); save(); redraw(Math.min(index, state.rows.length - 1)); });
        line.append(check, input, remove); state.box.append(line);
      });
      const add = document.createElement('button'); add.type = 'button'; add.className = 'checklist-compose-add'; add.disabled = ta.disabled || ta.readOnly;
      add.setAttribute('aria-label', 'افزودن مورد چک‌لیست'); add.innerHTML = '<i class="fa-solid fa-plus" aria-hidden="true"></i><span>چک‌لیست: افزودن مورد جدید…</span>';
      add.addEventListener('click', () => TK.checklistEditor.add(ta)); state.box.append(add);
      if (focus !== undefined) {
        const line = state.box.querySelector('[data-checklist-index="' + focus + '"]');
        const input = line?.matches('textarea') ? line : line?.querySelector('input[type=text]');
        input?.focus(); input?.setSelectionRange(input.value.length, input.value.length);
      }
    };
    state.last = ta.value; state.paint = paint; paint();
  };
  TK.checklistEditor = {
    syncAll: () => document.querySelectorAll(selector).forEach(ta => mount(ta)),
    target: ta => { const state = editors.get(ta); return state?.active?.isConnected ? state.active : state?.box.querySelector('.checklist-prose') || ta; },
    add: ta => {
      if (!ta || ta.disabled || ta.readOnly) return;
      const state = editors.get(ta);
      if (state) { state.rows.push({check: true, done: false, text: ''}); ta.value = serialize(state.rows); state.last = null; }
      // انتخاب متن نباید آن را به چک‌لیست تبدیل کند؛ مورد جدید همیشه زیر محتوای موجود اضافه می‌شود.
      else ta.value += (ta.value && !ta.value.endsWith('\n') ? '\n' : '') + '- [ ] ';
      mount(ta, true); const next = editors.get(ta); next.paint(next.rows.length - 1); ta.dispatchEvent(new Event('input', {bubbles: true}));
    }
  };
  const editor = TK.checklistEditor;
  // روی body باقی‌مانده در ناوبری نرم، observer متعلق به صفحه قبلی نباید فعال بماند.
  const observer = new MutationObserver(() => editor.syncAll());
  observer.observe(document.body, {childList: true, subtree: true});
  TK.onPageDispose(() => observer.disconnect());
  editor.syncAll();
});
