document.addEventListener('tk:ready', () => {
  const root = document.querySelector('#workflow');
  const designer = root?.querySelector('[data-wf-role-designer]');
  const initial = TK.boot().roleWorkflow;
  if (!designer || !initial || designer.dataset.initialized) return;
  designer.dataset.initialized = '1';

  const result = designer.querySelector('[data-wf-role-result]');
  const edges = designer.querySelector('[data-wf-role-edges]');
  const statuses = designer.querySelector('[data-wf-role-statuses]');
  const badge = designer.querySelector('[data-wf-role-state]');
  const publish = designer.querySelector('[data-wf-role-publish]');
  const diagram = designer.querySelector('[data-wf-role-diagram]');
  const svg = designer.querySelector('[data-wf-role-graph]');
  const secondary = designer.querySelector('[data-wf-show-secondary]');
  const toolBar = designer.querySelector('[data-wf-role-tools]');
  const settings = designer.querySelector('[data-wf-role-settings]');
  const settingsForm = settings.querySelector('form');
  const fields = settings.querySelector('[data-wf-role-settings-fields]');
  const release = designer.querySelector('[data-wf-role-release]');
  const templateDialog = designer.querySelector('[data-wf-template-dialog]');
  const releaseForm = release.querySelector('form');
  let state = initial;
  let editedDraft = structuredClone(initial.draft);
  const roleLabels = initial.roles;
  const edgeSummary = designer.querySelector('[data-wf-edge-summary]');
  const edgeHelp = edgeSummary.textContent;
  const edgeDescription = edge => {
    const labels = new Map(editedDraft.statuses.map(status => [status.id,status.label]));
    const scope = [edge.assignee_only ? 'فقط مسئول تسک' : '',edge.requester_only ? 'فقط درخواست‌دهنده' : '',edge.reason_required ? 'با ثبت دلیل' : ''].filter(Boolean);
    return `${labels.get(edge.from)} ← ${labels.get(edge.to)} · نقش‌های مجاز: ${edge.roles.map(role=>roleLabels[role]||role).join('، ')}${scope.length?' · '+scope.join(' · '):''}`;
  };
  let dirty = false, practicing = false;
  let timeline = null, savedDraft = '', historyQueued = false, viewChanged = false, cancelDrag = null, selectedEdge = null, activeMenu = null, positionContext = null;
  const undoButton = designer.querySelector('[data-wf-undo]'), redoButton = designer.querySelector('[data-wf-redo]');
  const snapshot = () => ({ draft: structuredClone(editedDraft), view: { zoom, left: diagram.scrollLeft, top: diagram.scrollTop, secondary: secondary.checked }, selected: [...selected] });
  const historyButtons = () => {
    const locked = saving || settings.open || release.open || templateDialog.open || Boolean(activeMenu?.open);
    undoButton.disabled = locked || !timeline?.past.length;
    redoButton.disabled = locked || !timeline?.future.length;
  };
  const commitHistory = () => {
    historyQueued = false; viewChanged = false;
    if (!timeline || saving || practicing) return;
    timeline.commit(snapshot());
    dirty = JSON.stringify(editedDraft) !== savedDraft;
    badge.textContent = dirty ? 'تغییرات ذخیره‌نشده' : state.active ? 'فرآیند فعال' : 'هماهنگ با بورد فعلی';
    historyButtons();
  };
  const queueHistory = () => { if (!historyQueued) { historyQueued = true; queueMicrotask(() => { if (historyQueued) commitHistory(); }); } };
  const closeContext = () => { if (activeMenu?.open) activeMenu.close(); };
  const restore = next => {
    if (!next) return;
    closeContext(); cancelConnection?.(); cancelDrag?.(); cancelSelection?.();
    editedDraft = structuredClone(next.draft); selected.clear(); next.selected.forEach(id => selected.add(id));
    selectedEdge = null; secondary.checked = next.view.secondary; zoom = next.view.zoom;
    dirty = JSON.stringify(editedDraft) !== savedDraft;
    render(); diagram.scrollLeft = next.view.left; diagram.scrollTop = next.view.top;
    result.textContent = dirty ? 'ویرایش بوم بازیابی شد؛ هنوز ذخیره نشده است.' : 'بوم به آخرین نسخهٔ ذخیره‌شده بازگشت.';
    historyButtons();
  };
  const travel = forward => {
    if (!state.can_publish || saving || settings.open || release.open || templateDialog.open) return;
    if (cancelDrag) { cancelDrag(); return; }
    clearTimeout(zoomTimer);
    if (historyQueued || viewChanged || JSON.stringify(editedDraft) !== JSON.stringify(timeline.present.draft)) commitHistory();
    restore(forward ? timeline.redo() : timeline.undo());
  };
  undoButton.addEventListener('click', () => travel(false)); redoButton.addEventListener('click', () => travel(true));
  document.addEventListener('keydown', event => {
    if (!designer.isConnected || event.defaultPrevented || !(event.ctrlKey || event.metaKey) || event.altKey ||
        event.target.closest?.('input,textarea,select,[contenteditable="true"]') || settings.open || release.open || templateDialog.open || activeMenu?.open) return;
    if (event.key.toLowerCase() !== 'z' && event.key.toLowerCase() !== 'y') return;
    event.preventDefault(); travel(event.shiftKey || event.key.toLowerCase() === 'y');
  });
  const showContext = (event, title, actions) => {
    event.preventDefault?.(); event.stopPropagation?.(); closeContext();
    const menu = document.createElement('dialog'); activeMenu = menu;
    menu.className = 'wf-context-actions'; menu.setAttribute('aria-label', title);
    const heading = document.createElement('header'); heading.textContent = title; menu.append(heading);
    for (const [label, action, danger, disabled, key] of actions) {
      const button = document.createElement('button'); button.type = 'button'; button.textContent = label;
      if (key) button.dataset.wfMenuAction = key;
      if (danger) button.className = 'wf-menu-danger';
      button.disabled = Boolean(disabled);
      if (disabled) button.title = 'وضعیت پایانی قابل حذف نیست؛ عنوان و رنگ آن قابل ویرایش است.';
      button.addEventListener('click', () => { menu.close(); action?.(); }); menu.append(button);
    }
    const position = () => {
      menu.style.left = Math.max(8, Math.min(event.clientX ?? 8, innerWidth - menu.offsetWidth - 8)) + 'px';
      menu.style.top = Math.max(8, Math.min(event.clientY ?? 8, innerHeight - menu.offsetHeight - 8)) + 'px';
    };
    const observer = new ResizeObserver(position);
    menu.addEventListener('close', () => { observer.disconnect(); menu.remove(); if (activeMenu === menu) { activeMenu = null; positionContext = null; } historyButtons(); }, { once: true });
    menu.addEventListener('click', e => { const r = menu.getBoundingClientRect(); if (e.target === menu && (e.clientX < r.left || e.clientX > r.right || e.clientY < r.top || e.clientY > r.bottom)) menu.close(); });
    positionContext = position; root.append(menu); menu.showModal(); position(); observer.observe(menu); menu.querySelector('button')?.focus({ preventScroll: true }); historyButtons();
    return menu;
  };
  const statusMenu = (event, status, edit = editDraft) => {
    const index = editedDraft.statuses.indexOf(status);
    const actions = [
      ['حذف وضعیت', () => edit('delete-status', status), true, ['done', 'cancelled'].includes(status.id), 'delete-status'],
      ['ویرایش وضعیت', () => edit('status', status)],
      ['تنظیم دسترسی نقش‌ها', () => edit('gates', status)],
      ['ایجاد انتقال', () => edit('edge', null, { from: status.id }), false, false, 'add-edge'],
    ];
    if (index > 0) actions.push(['ستون بورد · یک خانه جلوتر', () => reorderStatus(index, index - 1)]);
    if (index < editedDraft.statuses.length - 1) actions.push(['ستون بورد · یک خانه عقب‌تر', () => reorderStatus(index, index + 1)]);
    actions.push(['انصراف']);
    return showContext(event, status.label, actions);
  };
  const edgeMenu = (event, edge) => {
    if (!state.can_publish) return;
    showContext(event, 'تنظیم انتقال', [
      ['ویرایش انتقال و نقاط اتصال', () => editDraft('edge', edge)],
      ['مسیریابی خودکار', () => { delete edge.routing; markChanged(); render(); }],
      ['حذف انتقال', () => { editedDraft.transitions = editedDraft.transitions.filter(item => item !== edge); selectedEdge = null; markChanged(); render(); }, true],
      ['انصراف'],
    ]);
  };
  const element = (name, attributes) => {
    const el = document.createElementNS('http://www.w3.org/2000/svg', name);
    for (const [key, value] of Object.entries(attributes)) el.setAttribute(key, value);
    return el;
  };
  const canvasAction = (attrs, label, icon, activate) => {
    const button = element('g', { ...attrs, class: 'wf-canvas-action', role: 'button', tabindex: 0, 'aria-label': label });
    const title = element('title', {});
    title.textContent = label;
    button.append(element('rect', { x: -10, y: -10, width: 20, height: 20, rx: 5 }), title);
    if (icon === 'edit') button.append(element('path', { d: 'M-5 5l1-4 6-6 3 3-6 6z M1-4l3 3' }));
    else for (const cy of [-4, 0, 4]) button.append(element('circle', { cy, r: 1.15 }));
    button.addEventListener('pointerdown', event => event.stopPropagation());
    const trigger = event => {
      event.preventDefault();
      event.stopPropagation();
      activate(button);
    };
    button.addEventListener('click', trigger);
    button.addEventListener('keydown', event => {
      if (['Enter', ' '].includes(event.key)) trigger(event);
    });
    return button;
  };
  diagram.addEventListener('contextmenu', event => { event.preventDefault(); if ([diagram, svg].includes(event.target)) closeContext(); }, true);
  // Programmatic focus/scroll during a menu click must not immediately dismiss it.
  diagram.addEventListener('wheel', closeContext, { passive: true });
  window.addEventListener('resize', () => positionContext?.());
  const selected = new Set();
  const selectionLabel = designer.querySelector('[data-wf-selection-count]');
  let cancelSelection = null;
  const updateSelection = () => {
    for (const id of selected) if (!editedDraft.statuses.some(status => status.id === id && status.enabled)) selected.delete(id);
    for (const card of svg.querySelectorAll('.wf-status-node')) card.classList.toggle('is-selected', selected.has(card.dataset.status));
    selectionLabel.textContent = selected.size ? TK.fa(selected.size) + ' وضعیت انتخاب شده' : '';
    selectionLabel.hidden = !selected.size;
  };
  const discard = designer.querySelector('[data-wf-discard]');
  const confirmDiscard = (message, { okText, onSave } = {}) => new Promise(resolve => {
    if (discard.open) { resolve(false); return; }
    discard.returnValue = 'stay';
    discard.querySelector('[data-wf-discard-message]').textContent = message;
    discard.querySelector('[value="discard"]').textContent = okText || 'کنار گذاشتن تغییرات';
    discard.querySelector('[value="save-exit"]').hidden = !onSave;
    discard.addEventListener('close', () => {
      if (discard.returnValue === 'save-exit' && onSave) onSave().then(resolve, () => resolve(false));
      else resolve(discard.returnValue === 'discard');
    }, { once: true });
    discard.showModal();
  });
  const formValues = dialog => JSON.stringify([...dialog.querySelectorAll('input, select, textarea')].map(input =>
    input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value));
  const dialogValues = new Map();
  const dialogDirty = dialog => dialog.open && dialogValues.get(dialog) !== formValues(dialog);
  const openDialog = dialog => {
    dialogValues.set(dialog, formValues(dialog));
    dialog.showModal();
    historyButtons();
  };
  let saving = false;
  for (const dialog of [settings, release]) dialog.addEventListener('close', historyButtons);
  for (const dialog of [settings, release]) {
    const close = async event => {
      if (dialog === settings && practicing) {
        if (event.type === 'cancel') event.preventDefault();
        return;
      }
      if (event.type === 'submit' && event.submitter?.value !== 'cancel') return;
      if (!saving && !dialogDirty(dialog)) return;
      event.preventDefault();
      if (saving) return;
      if (await confirmDiscard('ویرایش‌های این پنجره کنار گذاشته شوند؟')) dialog.close();
    };
    dialog.addEventListener('cancel', close);
    dialog.addEventListener('submit', close, true);
  }
  TK.leaveGuard = () => designer.isConnected && (dirty || dialogDirty(settings) || dialogDirty(release));
  TK.leaveGuard.confirm = (message, options) => confirmDiscard(message, {
    ...options,
    onSave: dirty && state.can_publish && !settings.open && !release.open && !saving
      ? () => openRelease(publish, { exit: true }) : null,
  });
  window.addEventListener('beforeunload', event => {
    if (!designer.isConnected || !TK.leaveGuard?.()) return;
    event.preventDefault();
    event.returnValue = '';
  });
  const fullscreenButton = designer.querySelector('[data-wf-fullscreen]');
  const inspectorButton = designer.querySelector('[data-wf-inspector]');
  const setInspector = visible => {
    designer.classList.toggle('is-inspector-hidden', !visible);
    inspectorButton.setAttribute('aria-expanded', String(visible));
  };
  setInspector(innerWidth > 800);
  inspectorButton.addEventListener('click', () => setInspector(designer.classList.contains('is-inspector-hidden')));
  const setFullscreen = active => {
    cancelDrag?.(); cancelConnection?.(); cancelSelection?.(); closeContext();
    const left = diagram.scrollLeft, top = diagram.scrollTop;
    designer.classList.toggle('is-studio-fullscreen', active);
    document.documentElement.classList.toggle('wf-studio-open', active);
    fullscreenButton.setAttribute('aria-pressed', String(active));
    fullscreenButton.querySelector('span').textContent = active ? 'خروج از تمام‌صفحه' : 'تمام‌صفحه';
    fullscreenButton.querySelector('i').className = 'wf-fullscreen-icon';
    diagram.scrollLeft = left; diagram.scrollTop = top;
    fullscreenButton.focus({ preventScroll: true });
  };
  fullscreenButton.addEventListener('click', () => setFullscreen(!designer.classList.contains('is-studio-fullscreen')));
  document.addEventListener('keydown', event => {
    if (!designer.isConnected || event.defaultPrevented || event.key !== 'Escape' || cancelDrag || cancelConnection || settings.open || release.open || templateDialog.open || activeMenu?.open) return;
    if (designer.classList.contains('is-studio-fullscreen')) { event.preventDefault(); setFullscreen(false); }
  });
  let zoom = null;
  let canvasSize = { width: 610, height: 245 };
  let spaceHeld = false;
  let pan = null;
  let cancelConnection = null;
  let hovered = false;
  const scaleLabel = designer.querySelector('[data-wf-role-scale]');
  const updateScale = () => {
    svg.setAttribute('width', Math.round(canvasSize.width * zoom));
    svg.setAttribute('height', Math.round(canvasSize.height * zoom));
    scaleLabel.textContent = TK.fa(Math.round(zoom * 100)) + '٪';
  };
  const zoomTo = (next, x, y) => {
    const previous = zoom;
    const left = diagram.scrollLeft, top = diagram.scrollTop;
    zoom = Math.max(.25, Math.min(2.5, next));
    updateScale();
    diagram.scrollLeft = (left + x) * zoom / previous - x;
    diagram.scrollTop = (top + y) * zoom / previous - y;
  };
  designer.querySelectorAll('[data-wf-role-zoom]').forEach(button => button.addEventListener('click', () => {
    const action = button.dataset.wfRoleZoom;
    if (action === 'fit') {
      zoom = Math.min(1, diagram.clientWidth / canvasSize.width, diagram.clientHeight / canvasSize.height);
      updateScale();
      diagram.scrollLeft = 0;
      diagram.scrollTop = 0;
      queueHistory();
      return;
    }
    zoomTo(zoom * (action === 'in' ? 1.2 : 1 / 1.2), diagram.clientWidth / 2, diagram.clientHeight / 2);
    queueHistory();
  }));
  let zoomTimer;
  diagram.addEventListener('wheel', event => {
    if (!event.ctrlKey && !event.metaKey) return;
    event.preventDefault();
    const rect = diagram.getBoundingClientRect();
    zoomTo(zoom * Math.exp(-event.deltaY * .002), event.clientX - rect.left, event.clientY - rect.top);
    viewChanged = true; clearTimeout(zoomTimer); zoomTimer = setTimeout(queueHistory, 180);
  }, { passive: false });
  diagram.addEventListener('pointerenter', () => { hovered = true; });
  diagram.addEventListener('pointerleave', () => { hovered = false; });
  const setSpace = active => {
    spaceHeld = active;
    diagram.classList.toggle('is-space-pan', active);
  };
  document.addEventListener('keydown', event => {
    if (!designer.isConnected) return;
    if (event.key === 'Escape' && cancelDrag) { event.preventDefault(); cancelDrag(); return; }
    if (event.key === 'Escape' && cancelConnection) {
      event.preventDefault();
      cancelConnection();
      return;
    }
    if (event.key === 'Escape' && selected.size && !settings.open && !release.open &&
        !root.querySelector('.wf-context-actions[open]') && (hovered || diagram.contains(document.activeElement))) {
      cancelSelection?.();
      selected.clear();
      updateSelection();
    }
    if (event.code !== 'Space' || settings.open || release.open ||
        (!hovered && !diagram.contains(document.activeElement)) ||
        event.target.closest?.('textarea, select, input:not([type="checkbox"]), [contenteditable="true"]')) return;
    event.preventDefault();
    setSpace(true);
  }, true);
  document.addEventListener('keyup', event => {
    if (event.code === 'Space') setSpace(false);
  }, true);
  const stopPan = () => {
    if (pan && diagram.hasPointerCapture(pan.id)) diagram.releasePointerCapture(pan.id);
    if (pan) queueHistory();
    pan = null;
    diagram.classList.remove('is-panning');
  };
  window.addEventListener('blur', () => { setSpace(false); stopPan(); cancelConnection?.(); cancelDrag?.(); closeContext(); });
  diagram.addEventListener('pointerdown', event => {
    if (!(spaceHeld && event.button === 0) && event.button !== 1) return;
    event.preventDefault();
    event.stopPropagation();
    diagram.focus({ preventScroll: true });
    pan = { id: event.pointerId, x: event.clientX, y: event.clientY, left: diagram.scrollLeft, top: diagram.scrollTop };
    diagram.setPointerCapture(event.pointerId);
    diagram.classList.add('is-panning');
  }, true);
  diagram.addEventListener('pointermove', event => {
    if (pan?.id !== event.pointerId) return;
    diagram.scrollLeft = pan.left + pan.x - event.clientX;
    diagram.scrollTop = pan.top + pan.y - event.clientY;
  });
  for (const event of ['pointerup', 'pointercancel', 'lostpointercapture']) {
    diagram.addEventListener(event, e => { if (pan?.id === e.pointerId) stopPan(); });
  }
  const touches = new Map(); let gesture = null;
  const touchState = () => {
    const [a,b] = [...touches.values()], rect = diagram.getBoundingClientRect();
    return { x:(a.x+b.x)/2-rect.left, y:(a.y+b.y)/2-rect.top, distance:Math.max(1,Math.hypot(a.x-b.x,a.y-b.y)) };
  };
  diagram.addEventListener('pointerdown', event => {
    if (event.pointerType !== 'touch') return;
    touches.set(event.pointerId,{x:event.clientX,y:event.clientY});
    if (touches.size !== 2) return;
    event.preventDefault(); event.stopPropagation(); cancelDrag?.(); cancelConnection?.();
    const current = touchState(); gesture = { ...current, zoom, left:diagram.scrollLeft, top:diagram.scrollTop };
    for (const id of touches.keys()) diagram.setPointerCapture(id);
  }, true);
  diagram.addEventListener('pointermove', event => {
    if (!touches.has(event.pointerId)) return;
    touches.set(event.pointerId,{x:event.clientX,y:event.clientY});
    if (!gesture || touches.size < 2) return;
    event.preventDefault(); event.stopPropagation(); const current = touchState();
    zoom = Math.max(.25,Math.min(2.5,gesture.zoom*current.distance/gesture.distance)); updateScale();
    const ratio = zoom/gesture.zoom;
    diagram.scrollLeft = (gesture.left+gesture.x)*ratio-current.x;
    diagram.scrollTop = (gesture.top+gesture.y)*ratio-current.y;
  }, true);
  const endTouch = event => {
    touches.delete(event.pointerId);
    if (gesture && touches.size < 2) { gesture = null; queueHistory(); }
  };
  for (const name of ['pointerup','pointercancel','lostpointercapture']) diagram.addEventListener(name,endTouch,true);
  window.addEventListener('blur', () => { touches.clear(); gesture = null; });
  const editDraft = (kind, item, endpoints = null, exercise = null) => {
    if (!state.can_publish) return;
    settings.classList.remove('wf-permissions-dialog');
    settings.classList.add('wf-edit-dialog');
    const draft = editedDraft;
    const deletingStatus = kind === 'delete-status';
    const isStatus = kind === 'status' || kind === 'gates' || deletingStatus;
    const fixedStatus = item && [draft.start, 'done', 'cancelled'].includes(item.id);
    const change = isStatus ? draft.statuses : draft.transitions;
    let createdId = null;
    const settingsTitle = settings.querySelector('h3');
    const statusName = id => draft.statuses.find(status => status.id === id)?.label || id;
    settingsTitle.textContent = deletingStatus ? 'حذف وضعیت · ' + item.label : isStatus
      ? (item ? 'ویرایش وضعیت · ' + item.label : 'وضعیت جدید')
      : (item ? 'ویرایش انتقال' : 'انتقال جدید');
    const description = settings.querySelector('[data-wf-settings-description]');
    description.hidden = !item || isStatus;
    description.textContent = item && !isStatus ? statusName(item.from) + ' ← ' + statusName(item.to) : '';
    fields.replaceChildren();
    const section = (title, { columns = false, collapsible = false } = {}) => {
      const box = document.createElement(collapsible ? 'details' : 'section');
      box.className = 'wf-edit-section';
      if (collapsible) box.open = true;
      const heading = document.createElement(collapsible ? 'summary' : 'h4');
      heading.textContent = title;
      const body = document.createElement('div');
      body.className = columns ? 'wf-edit-fields wf-edit-columns' : 'wf-edit-fields';
      box.append(heading, body);
      fields.append(box);
      return body;
    };
    const remove = settingsForm.querySelector('[value="remove"]');
    remove.hidden = kind === 'gates' || !item || (isStatus && ['done', 'cancelled'].includes(item.id));
    settingsForm.querySelector('[value="save"]').hidden = deletingStatus;
    remove.textContent = isStatus ? 'حذف وضعیت' : 'حذف انتقال';
    const control = (parent, title, name, options) => {
      const wrapper = document.createElement('label');
      const label = document.createElement('span');
      label.textContent = title;
      const input = document.createElement(options.choices ? 'select' : 'input');
      input.name = name;
      if (options.choices) {
        for (const [value, label] of options.choices) input.add(new Option(label, value));
      } else {
        input.type = options.type || 'text';
        input.required = Boolean(options.required);
        input.checked = Boolean(options.checked);
        if (options.pattern) input.pattern = options.pattern;
      }
      if (options.value !== undefined) input.value = options.value;
      if (options.readOnly) input.readOnly = true;
      if (input.type !== 'checkbox') input.className = 'input';
      if (input.type === 'checkbox') {
        wrapper.className = 'wf-toggle';
        wrapper.append(input, label);
      } else wrapper.append(label, input);
      parent.append(wrapper);
      return input;
    };
    if (kind === 'gates') {
      settingsTitle.textContent = 'دسترسی ورود و خروج · ' + item.label;
      for (const [gate, title] of [['entry_roles', 'ورود به وضعیت'], ['exit_roles', 'خروج از وضعیت']]) {
        const group = document.createElement('fieldset');
        const legend = document.createElement('legend');
        legend.textContent = title;
        group.append(legend);
        for (const [id, label] of Object.entries(roleLabels)) {
          control(group, label, gate, { type: 'checkbox', value: id, checked: !item[gate] || item[gate].includes(id) });
        }
        fields.append(group);
      }
    } else if (isStatus && !deletingStatus) {
      const appearance = section('مشخصات کارت', { columns: true });
      control(appearance, 'عنوان وضعیت', 'label', { value: item?.label, required: true }).maxLength = 80;
      control(appearance, 'رنگ کارت', 'color', { type: 'color', value: item?.color ?? '#64748b' });
      const behavior = section('رفتار وضعیت');
      control(behavior, 'وضعیت فعال', 'enabled', { type: 'checkbox', checked: item?.enabled ?? true }).disabled = Boolean(fixedStatus);
      if (!['done', 'cancelled'].includes(item?.id)) {
        control(behavior, 'وضعیت شروع', 'start', { type: 'checkbox', checked: item?.id === draft.start }).disabled = item?.id === draft.start;
        const independent = control(behavior, 'وضعیت مستقل', 'independent', { type: 'checkbox', checked: item?.independent });
        const help = document.createElement('small');
        help.className = 'wf-caption';
        help.textContent = 'تسک‌ها با مجوز جابه‌جایی از ستون‌های کاری وارد این وضعیت می‌شوند. این وضعیت نقطهٔ اتصال ورودی ندارد.';
        independent.closest('label').append(help);
      }
    } else if (!deletingStatus) {
      const active = draft.statuses.filter(status => status.enabled);
      const choices = active.map(status => [status.id, status.label]);
      const endpointsGroup = section('مبدأ و مقصد', { columns: true });
      control(endpointsGroup, 'از وضعیت', 'from', { choices, value: item?.from ?? endpoints?.from });
      control(endpointsGroup, 'به وضعیت', 'to', { choices: active.filter(status => !status.independent).map(status => [status.id, status.label]), value: item?.to ?? endpoints?.to });
      const routing = section('مسیر و نقاط اتصال خط', { columns: true, collapsible: true });
      const ports = [['','خودکار'],['left','چپ'],['right','راست'],['top','بالا'],['bottom','پایین']];
      control(routing, 'نقطهٔ خروج خط', 'source_port', { choices: ports, value: item?.routing?.source || '' });
      control(routing, 'نقطهٔ ورود خط', 'target_port', { choices: ports, value: item?.routing?.target || '' });
      const group = section('نقش‌های مجاز', { columns: true });
      const roles = Object.entries(roleLabels).map(([id, label]) =>
        control(group, label, 'role', { type: 'checkbox', value: id, checked: item?.roles.includes(id) }));
      const heading = group.previousElementSibling;
      const header = document.createElement('header');
      header.className = 'wf-edit-section-head';
      heading.before(header);
      const selectAll = document.createElement('input');
      selectAll.type = 'checkbox';
      const selectAllLabel = document.createElement('label');
      selectAllLabel.className = 'wf-select-all';
      selectAllLabel.append(selectAll, 'انتخاب همه');
      header.append(heading, selectAllLabel);
      const syncSelection = () => {
        const selected = roles.filter(role => role.checked).length;
        selectAll.checked = selected === roles.length;
        selectAll.indeterminate = selected > 0 && selected < roles.length;
      };
      selectAll.addEventListener('change', () => {
        roles.forEach(role => { role.checked = selectAll.checked; });
        syncSelection();
      });
      roles.forEach(role => role.addEventListener('change', syncSelection));
      syncSelection();
      const conditions = section('شرط‌های انتقال');
      control(conditions, 'فقط مسئول تسک', 'assignee_only', { type: 'checkbox', checked: item?.assignee_only });
      control(conditions, 'فقط درخواست‌دهندهٔ تسک', 'requester_only', { type: 'checkbox', checked: item?.requester_only });
      control(conditions, 'دلیل الزامی', 'reason_required', { type: 'checkbox', checked: item?.reason_required });
    }
    if (isStatus && kind !== 'gates' && item) {
      const deletion = section(deletingStatus ? 'تأیید حذف از فرآیند' : 'حذف وضعیت');
      const help = document.createElement('p');
      help.className = 'wf-caption';
      help.textContent = ['done', 'cancelled'].includes(item.id)
        ? 'وضعیت‌های پایانی حفظ می‌شوند؛ عنوان و رنگ آن‌ها قابل ویرایش است.'
        : 'این وضعیت و اتصال‌های ورودی و خروجی آن از پیش‌نویس حذف می‌شوند. مسیرهای لازم را دوباره وصل کنید. هنگام ذخیره، مقصد تسک‌های موجود را انتخاب خواهید کرد.';
      deletion.append(help);
      if (item.id === draft.start) {
        control(deletion, 'برای حذف وضعیت شروع، ابتدا شروع جدید را انتخاب کنید', 'replacement_start', {
          choices: [['', 'انتخاب وضعیت شروع جدید'], ...draft.statuses
            .filter(status => status.enabled && ![item.id, 'done', 'cancelled'].includes(status.id))
            .map(status => [status.id, status.label])],
        });
      }
    }
    settingsForm.onsubmit = async event => {
      const action = event.submitter?.value;
      const data = new FormData(settingsForm);
      if (exercise) {
        event.preventDefault();
        if (action === 'cancel') { exercise.skip(event.submitter); return; }
        if (!exercise.accepts(action, data)) return;
      } else if (action === 'cancel') return;
      if (action === 'remove') {
        event.preventDefault();
        if (!item || (isStatus && ['done', 'cancelled'].includes(item.id))) return;
        if (isStatus && item.id === draft.start) {
          const replacement = settingsForm.elements.namedItem('replacement_start');
          replacement.required = true;
          const validReplacement = replacement.reportValidity();
          replacement.required = false;
          if (!validReplacement) return;
          if (!draft.statuses.some(status => status.id === replacement.value && status.enabled && ![item.id, 'done', 'cancelled'].includes(status.id))) return;
          draft.start = replacement.value;
        }
        const index = change.indexOf(item);
        if (index < 0) return;
        change.splice(index, 1);
        if (isStatus) {
          draft.transitions = draft.transitions.filter(edge => edge.from !== item.id && edge.to !== item.id);
          selected.delete(item.id);
        }
        selectedEdge = null;
        settings.close('removed');
      } else if (kind === 'gates') {
        item.entry_roles = data.getAll('entry_roles');
        item.exit_roles = data.getAll('exit_roles');
      } else if (isStatus) {
        let id = item?.id;
        const independent = data.has('independent');
        if (independent && draft.transitions.some(edge => edge.to === id)) {
          event.preventDefault();
          TK.toast('برای مستقل کردن وضعیت، ابتدا اتصال‌های ورودی آن را حذف کنید.', 'error');
          return;
        }
        if (!id && exercise) id = exercise.statusId;
        if (!id) {
          event.preventDefault();
          const button = event.submitter;
          if (button.disabled) return;
          TK.busy(button, true);
          try {
            const response = await TK.post(root.dataset.endpoint + '/status-key', {});
            if (!TK.ok(response)) { TK.toast(response.message, 'error'); return; }
            if (!settings.open || settingsForm.onsubmit !== submit) return;
            id = response.data.key;
          } finally { TK.busy(button, false); }
        }
        const row = { ...item, id, label: data.get('label').trim(), column: id, color: data.get('color'),
          enabled: Boolean(fixedStatus) || data.has('enabled'), independent };
        if (!row.label || (!item && (change.some(status => status.id === id) || ['archived', 'rework'].includes(id))) ||
            (!row.enabled && (draft.start === id || data.has('start') || ['done', 'cancelled'].includes(id))) ||
            (data.has('start') && ['done', 'cancelled'].includes(id))) {
          event.preventDefault();
          TK.toast('عنوان، شناسه و فعال بودن وضعیت را بررسی کنید.', 'error');
          return;
        }
        if (data.has('start')) draft.start = id;
        if (item) change[change.indexOf(item)] = row;
        else {
          row.x = 24;
          row.y = Math.min(24000, Math.max(0, ...change.map(status => status.y ?? 0)) + 96);
          change.push(row); createdId = id;
          settings.close();
        }
        if (!row.enabled) draft.transitions = draft.transitions.filter(edge => edge.from !== id && edge.to !== id);
      } else {
        const routing = { ...item?.routing };
        for (const [side,field] of [['source','source_port'],['target','target_port']]) { if(data.get(field)) routing[side]=data.get(field); else delete routing[side]; }
        const edge = { ...item, routing, from: data.get('from'), to: data.get('to'), roles: data.getAll('role'),
          assignee_only: data.has('assignee_only'), requester_only: data.has('requester_only'), reason_required: data.has('reason_required') };
        if (!edge.from || !edge.to || edge.from === edge.to || !edge.roles.length ||
            draft.statuses.some(status => status.id === edge.to && status.independent) ||
            change.some(other => other !== item && other.from === edge.from && other.to === edge.to)) {
          event.preventDefault();
          TK.toast('مبدأ و مقصد متفاوت، مسیر یکتا و دست‌کم یک نقش انتخاب کنید.', 'error');
          return;
        }
        if (!Object.keys(routing).length) delete edge.routing;
        if (item) change[change.indexOf(item)] = edge;
        else change.push(edge);
        if ([edge.from, edge.to].includes('cancelled')) secondary.checked = true;
      }
      markChanged();
      render();
      if (createdId) {
        selected.clear(); selected.add(createdId); updateSelection();
        const node = svg.querySelector('[data-status="' + CSS.escape(createdId) + '"]');
        if (node) { const r = node.getBoundingClientRect(), box = diagram.getBoundingClientRect(); diagram.scrollLeft += r.left + r.width / 2 - box.left - box.width / 2; diagram.scrollTop += r.top + r.height / 2 - box.top - box.height / 2; }
        result.textContent = 'وضعیت ساخته شد؛ مسیر خروجی آن را به مرحلهٔ بعد وصل کنید و سپس فرآیند را ذخیره کنید.';
      }
      if (exercise) {
        if (settings.open) settings.close();
        exercise.saved(data);
      }
    };
    const submit = settingsForm.onsubmit;
    openDialog(settings);
  };
  const chooseNode = status => editDraft('status', status);
  toolBar.querySelector('[data-wf-add-status]').addEventListener('click', () => editDraft('status'));
  const templateList = templateDialog.querySelector('[data-wf-template-list]');
  for (const template of TK.boot().workflowTemplates || []) {
    const card = document.createElement('button'); card.type = 'button'; card.className = 'wf-template-card'; card.dataset.wfTemplate = template.id;
    const icon = document.createElement('i'); icon.className = 'fa-solid ' + template.icon; icon.setAttribute('aria-hidden', 'true');
    const title = document.createElement('strong'); title.textContent = template.title;
    const description = document.createElement('span'); description.textContent = template.description;
    const path = document.createElement('span'); path.className = 'wf-template-path';
    for (const status of template.draft.statuses.filter(status => status.id !== 'cancelled')) {
      const step = document.createElement('span'); step.textContent = status.label; path.append(step);
    }
    const action = document.createElement('b'); action.textContent = 'استفاده از این فرآیند';
    card.append(icon, title, description, path, action); templateList.append(card);
    card.addEventListener('click', () => {
      if (!state.can_publish || saving) return;
      if (historyQueued || viewChanged) commitHistory();
      closeContext(); cancelConnection?.(); cancelDrag?.(); cancelSelection?.();
      editedDraft = { ...editedDraft, ...structuredClone(template.draft) };
      selected.clear(); selectedEdge = null; markChanged(); render(); templateDialog.close();
      result.textContent = 'پیش‌نویس «' + template.title + '» آماده شد؛ می‌توانید آن را ویرایش یا واگرد کنید و سپس ذخیره کنید.';
    });
  }
  toolBar.querySelector('[data-wf-templates]').addEventListener('click', () => { if (state.can_publish && !saving) openDialog(templateDialog); });
  templateDialog.querySelector('[data-wf-template-close]').addEventListener('click', () => templateDialog.close());
  templateDialog.addEventListener('close', historyButtons);

  toolBar.querySelector('[data-wf-arrange-states]').addEventListener('click', () => {
    for (const status of editedDraft.statuses) {
      delete status.x;
      delete status.y;
    }
    for (const edge of editedDraft.transitions) delete edge.routing;
    markChanged();
    drawGraph(editedDraft);
  });
  secondary.addEventListener('change', () => { drawGraph(editedDraft); queueHistory(); });

  const arrange = KxWorkflowCanvas.arrange;
  const drawGraph = (draft) => {
    cancelConnection?.();
    cancelSelection?.();
    const nodes = arrange(draft);
    if (!nodes.size) return;
    for (const id of selected) if (!nodes.has(id)) selected.delete(id);
    const defs = element('defs', {});
    const marker = element('marker', { id: 'wf-role-arrow', viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 6, markerHeight: 6, orient: 'auto' });
    marker.append(element('path', { d: 'M 0 0 L 10 5 L 0 10 z' }));
    defs.append(marker);
    const directMarker = marker.cloneNode(true); directMarker.id='wf-role-direct-arrow'; directMarker.classList.add('wf-direct-marker'); defs.append(directMarker);
    const lines = element('g', {});
    const cards = element('g', {});
    const wire = element('path', { class: 'wf-wire-drag', 'marker-end': 'url(#wf-role-arrow)', hidden: '' });
    lines.append(wire);
    const paths = [];
    const highlight = id => {
      const item = paths.find(row=>row.edge.from+':'+row.edge.to===id);
      diagram.classList.toggle('has-edge-focus',Boolean(item));
      for (const row of paths) row.line.classList.toggle('is-focused',row===item);
      for (const node of nodes.values()) {
        node.element?.classList.toggle('is-edge-source',item?.from===node);
        node.element?.classList.toggle('is-edge-target',item?.to===node);
      }
      edgeSummary.textContent = item ? (item.hint?.kind==='direct'?'تکمیل مستقیم · ':'')+edgeDescription(item.edge) : edgeHelp;
    };

    const handles = element('g', { class: 'wf-edge-controls' });
    const directions = new Set(draft.transitions.map(edge => edge.from + ':' + edge.to));
    for (const edge of draft.transitions) {
      const from = nodes.get(edge.from), to = nodes.get(edge.to);
      if (!from || !to) continue;
      const cancel = [edge.from, edge.to].includes('cancelled');
      // جای کارت روی بوم مجوز یا نوع مسیر را تعیین نمی‌کند.
      const reverse = !cancel && from.rank > to.rank && directions.has(edge.to + ':' + edge.from);
      if ((cancel || reverse) && !secondary.checked) continue;
      const id = edge.from + ':' + edge.to;
      const line = element('path', { 'marker-end': 'url(#wf-role-arrow)',
        'class': (cancel || reverse ? 'wf-secondary-edge' : 'wf-primary-edge') + (selectedEdge === id ? ' is-selected' : '') });
      const hit = element('path', { class: 'wf-edge-hit', tabindex: 0, role: 'button', 'data-wf-edge': id, 'aria-label': `انتقال از ${from.status.label} به ${to.status.label}` });
      const title = element('title', {}); title.textContent=edgeDescription(edge); hit.append(title);
      hit.addEventListener('pointerenter',()=>highlight(id)); hit.addEventListener('pointerleave',()=>highlight(selectedEdge));
      hit.addEventListener('focus',()=>highlight(id)); hit.addEventListener('blur',()=>highlight(selectedEdge));
      const endpoint = element('g',{class:'wf-edge-endpoints'}); endpoint.append(element('circle',{r:3}),element('circle',{r:3}));
      const label = element('g',{class:'wf-direct-label',hidden:''});label.append(element('rect',{x:-66,y:-11,width:132,height:22,rx:7}),element('text',{'text-anchor':'middle',y:4}));label.lastChild.textContent='تکمیل مستقیم';
      const grip = element('g', { class: 'wf-edge-bend', tabindex: 0, role: 'button', 'data-wf-bend': id, 'aria-label': 'تغییر مسیر خط؛ با کلیدهای جهت یا کشیدن' });
      grip.append(element('circle', { r: 7 }), element('title', {})); grip.querySelector('title').textContent = 'برای تغییر مسیر بکشید؛ راست‌کلیک برای تنظیم انتقال';
      const options = canvasAction({ 'data-wf-edge-menu': id }, 'گزینه‌های انتقال', 'menu', button => {
        const box = button.getBoundingClientRect();
        edgeMenu({ clientX: box.left, clientY: box.bottom }, edge);
      });
      const edit = canvasAction({ 'data-wf-edge-edit': id }, 'ویرایش انتقال', 'edit', () => editDraft('edge', edge));
      const hideControls = (item, hidden) => {
        for (const control of [item.grip, item.options, item.edit]) control.toggleAttribute('hidden', hidden);
      };
      hideControls({ grip, options, edit }, selectedEdge !== id || !state.can_publish);
      const select = event => {
        event?.stopPropagation(); selectedEdge = id; highlight(id);
        for (const item of paths) {
          const current = item.edge === edge;
          item.line.classList.toggle('is-selected', current);
          hideControls(item, !current || !state.can_publish);
          item.label.toggleAttribute('hidden', current || item.hint?.kind !== 'direct');
        }
      };
      hit.addEventListener('click', select); hit.addEventListener('dblclick', event => { event.stopPropagation(); editDraft('edge', edge); });
      for (const target of [hit, grip, options]) target.addEventListener('contextmenu', event => { select(event); edgeMenu(event, edge); });
      hit.addEventListener('keydown', event => { if (event.key === 'Enter' || event.key === ' ') { event.preventDefault(); select(event); if (state.can_publish) editDraft('edge', edge); } });
      grip.addEventListener('pointerdown', event => {
        if (!state.can_publish || event.button !== 0 || spaceHeld) return;
        event.preventDefault(); event.stopPropagation(); const original = edge.routing ? structuredClone(edge.routing) : null, pointer = event.pointerId;
        let moved = false; grip.setPointerCapture(pointer);
        const move = next => { if (next.pointerId !== pointer) return; const at = point(next); edge.routing = { ...edge.routing, bend: { x: Math.max(0, Math.min(24000, Math.round(at.x))), y: Math.max(0, Math.min(24000, Math.round(at.y))) } }; moved = true; redraw(true); markChanged(true); };
        const clean = () => { grip.removeEventListener('pointermove', move); grip.removeEventListener('pointerup', finish); grip.removeEventListener('pointercancel', cancel); grip.removeEventListener('lostpointercapture', finish); if (grip.hasPointerCapture(pointer)) grip.releasePointerCapture(pointer); cancelDrag = null; };
        const finish = () => { clean(); if (moved) { markChanged(); render(); } };
        const cancel = () => { if (original) edge.routing = original; else delete edge.routing; clean(); dirty = JSON.stringify(editedDraft) !== savedDraft; render(); };
        cancelDrag = cancel; grip.addEventListener('pointermove', move); grip.addEventListener('pointerup', finish); grip.addEventListener('pointercancel', cancel); grip.addEventListener('lostpointercapture', finish);
      });
      grip.addEventListener('keydown', event => {
        const delta = {ArrowLeft:[-10,0],ArrowRight:[10,0],ArrowUp:[0,-10],ArrowDown:[0,10]}[event.key];
        if (!delta || !state.can_publish) return; event.preventDefault(); event.stopPropagation();
        const current = edge.routing?.bend || paths.find(item => item.edge === edge).geometry.handle;
        edge.routing = { ...edge.routing, bend: { x: Math.max(0,Math.min(24000,current.x+delta[0])), y: Math.max(0,Math.min(24000,current.y+delta[1])) } }; markChanged(); redraw();
      });
      lines.append(line, hit);
      handles.append(endpoint, label, grip, options, edit);
      paths.push({ from, to, edge, line, hit, grip, options, edit, endpoint, label, cancel, reverse });
    }
    const redraw = (dragging = false) => {
      const positions = [...nodes.values()], used = []; let maxX = 0, maxY = 0, minX = 0, minY = 0;
      const plan = KxWorkflowCanvas.connectionPlan(positions,paths.map(item=>item.edge));
      for (const [index, item] of paths.entries()) {
        item.hint = plan.get(item.edge);
        const direct = item.hint.kind==='direct';
        item.line.classList.toggle('wf-direct-edge',direct); item.hit.dataset.edgeKind=item.hint.kind;
        item.line.setAttribute('marker-end',direct?'url(#wf-role-direct-arrow)':'url(#wf-role-arrow)');
        item.label.toggleAttribute('hidden',!direct || selectedEdge===item.edge.from+':'+item.edge.to); item.endpoint.classList.toggle('is-direct',direct);
        const geometry = KxWorkflowCanvas.route(item.from, item.to, positions, item.edge.routing, index, used, item.hint); item.geometry = geometry; used.push(geometry.points);
        item.line.setAttribute('d', geometry.d); item.hit.setAttribute('d', geometry.d);
        const ends=[geometry.source,geometry.target];[...item.endpoint.children].forEach((circle,index)=>{circle.setAttribute('cx',ends[index].x);circle.setAttribute('cy',ends[index].y);});
        item.label.setAttribute('transform',`translate(${geometry.label.x} ${geometry.label.y})`);
        item.grip.setAttribute('transform', `translate(${geometry.handle.x} ${geometry.handle.y})`);
        item.options.setAttribute('transform', `translate(${geometry.handle.x + 15} ${geometry.handle.y - 20})`);
        item.edit.setAttribute('transform', `translate(${geometry.handle.x - 15} ${geometry.handle.y - 20})`);
        for (const p of geometry.points) { minX = Math.min(minX, p.x - 28); minY = Math.min(minY, p.y - 28); maxX = Math.max(maxX, p.x + 48); maxY = Math.max(maxY, p.y + 48); }
      }
      minX = Math.min(minX, dragging ? canvasSize.minX || 0 : 0); minY = Math.min(minY, dragging ? canvasSize.minY || 0 : 0);
      const width = Math.max(dragging ? canvasSize.width : 610, maxX - minX, ...positions.map(node => node.x + 190 - minX));
      const height = Math.max(dragging ? canvasSize.height : 245, maxY - minY, ...positions.map(node => node.y + 88 - minY)); canvasSize = { width, height, minX, minY };
      if (zoom === null) zoom = Math.max(.65, Math.min(1, diagram.clientWidth / width)); updateScale(); svg.setAttribute('viewBox', `${minX} ${minY} ${width} ${height}`);
    };
    const startWire = (event, source, handle) => {
      if (!state.can_publish || spaceHeld || event.button !== 0) return;
      event.preventDefault();
      event.stopPropagation();
      const pointer = event.pointerId;
      const origin = { x: source.x, y: source.y + 24 };
      let hoveredPort = null;
      let pointerPosition = event;
      let frame = null;
      handle.setPointerCapture(pointer);
      wire.removeAttribute('hidden');
      diagram.classList.add('is-linking');
      const targetAt = e => {
        const element = document.elementFromPoint(e.clientX, e.clientY);
        const hit = element?.closest('[data-wf-input]')
          || element?.closest('.wf-status-node')?.querySelector('[data-wf-input]');
        return hit && svg.contains(hit) ? hit : null;
      };
      const move = e => {
        if (e.pointerId !== pointer) return;
        pointerPosition = e;
        const matrix = svg.getScreenCTM();
        if (!matrix) return;
        const point = new DOMPoint(e.clientX, e.clientY).matrixTransform(matrix.inverse());
        const hit = targetAt(e);
        const port = hit?.dataset.wfInput === source.status.id ? null : hit;
        hoveredPort?.classList.remove('is-target');
        hoveredPort = port;
        hoveredPort?.classList.add('is-target');
        const target = port ? nodes.get(port.dataset.wfInput) : null;
        const x = target ? target.x + 166 : point.x, y = target ? target.y + 24 : point.y;
        const bend = Math.max(24, Math.min(90, Math.abs(origin.x - x) / 2));
        wire.setAttribute('d', `M${origin.x} ${origin.y} C${origin.x - bend} ${origin.y}, ${x + bend} ${y}, ${x} ${y}`);
      };
      const follow = () => {
        if (!handle.isConnected) {
          clean();
          return;
        }
        const rect = diagram.getBoundingClientRect();
        const { clientX: x, clientY: y } = pointerPosition;
        if (x >= rect.left && x <= rect.right && y >= rect.top && y <= rect.bottom) {
          const speed = (value, start, end) => value < start + 35 ? -Math.ceil((start + 35 - value) / 3)
            : value > end - 35 ? Math.ceil((value - end + 35) / 3) : 0;
          const left = diagram.scrollLeft, top = diagram.scrollTop;
          diagram.scrollLeft += speed(x, rect.left, rect.right);
          diagram.scrollTop += speed(y, rect.top, rect.bottom);
          if (left !== diagram.scrollLeft || top !== diagram.scrollTop) move(pointerPosition);
        }
        frame = requestAnimationFrame(follow);
      };
      const clean = () => {
        cancelAnimationFrame(frame);
        handle.removeEventListener('pointermove', move);
        handle.removeEventListener('pointerup', finish);
        handle.removeEventListener('pointercancel', clean);
        handle.removeEventListener('lostpointercapture', clean);
        if (handle.hasPointerCapture(pointer)) handle.releasePointerCapture(pointer);
        hoveredPort?.classList.remove('is-target');
        wire.setAttribute('hidden', '');
        wire.removeAttribute('d');
        diagram.classList.remove('is-linking');
        cancelConnection = null;
      };
      const finish = e => {
        if (e.pointerId !== pointer) return;
        const port = targetAt(e);
        clean();
        if (!port) {
          const card = document.elementFromPoint(e.clientX, e.clientY)?.closest('.wf-status-node');
          if (svg.contains(card) && nodes.get(card.dataset.status)?.status.independent) {
            TK.toast('وضعیت مستقل نمی‌تواند اتصال ورودی داشته باشد.', 'error');
          }
          return;
        }
        if (port.dataset.wfInput === source.status.id) {
          TK.toast('مبدأ و مقصد انتقال باید متفاوت باشند.', 'error');
          return;
        }
        const endpoints = { from: source.status.id, to: port.dataset.wfInput };
        const edge = draft.transitions.find(item => item.from === endpoints.from && item.to === endpoints.to);
        editDraft('edge', edge, endpoints);
      };
      cancelConnection = clean;
      handle.addEventListener('pointermove', move);
      handle.addEventListener('pointerup', finish);
      handle.addEventListener('pointercancel', clean);
      handle.addEventListener('lostpointercapture', clean);
      move(event);
      frame = requestAnimationFrame(follow);
    };
    for (const node of nodes.values()) {
      const card = element('g', { tabindex: 0, 'data-status': node.status.id, 'aria-label': node.status.label, transform: `translate(${node.x} ${node.y})`,
        'class': node.status.id === draft.start ? 'wf-status-node wf-start-node' : 'wf-status-node' });
      node.status.x ??= node.x;
      node.status.y ??= node.y;
      const rect = element('rect', { width: 166, height: 48, rx: 7 });
      if (node.status.color) card.style.setProperty('--wf-status-color', node.status.color);
      const labelX = state.can_publish ? 65 : 83;
      const label = element('text', { x: labelX, y: 29, 'text-anchor': 'middle', direction: 'rtl' });
      const limit = 18;
      const name = [...node.status.label];
      if (name.length <= limit) {
        label.textContent = node.status.label;
      } else if (name.slice(0, limit + 1).includes(' ')) {
        const first = name.slice(0, limit + 1).lastIndexOf(' ');
        const remainder = [...name.slice(first).join('').trim()];
        const top = element('tspan', { x: labelX, y: 20 });
        const bottom = element('tspan', { x: labelX, y: 37, class: 'wf-node-label-secondary' });
        top.textContent = name.slice(0, first).join('');
        bottom.textContent = remainder.slice(0, limit).join('') + (remainder.length > limit ? '…' : '');
        label.append(top, bottom);
      } else label.textContent = name.slice(0, limit - 1).join('') + '…';
      const title = element('title', {});
      title.textContent = node.status.label + (node.status.independent ? ' · وضعیت مستقل' : '');
      const accent = element('g', { class: 'wf-node-accent', 'aria-hidden': 'true' });
      accent.append(element('rect', { x: 156, y: 9, width: 3, height: 30, rx: 1.5 }));
      card.append(rect, accent, label, title);
      if (state.can_publish) {
        const makePort = (x, kind) => {
          const port = element('g', { transform: `translate(${x} 24)`, class: `wf-node-port wf-node-port-${kind}` });
          port.append(element('circle', { r: 12, class: 'wf-port-hit' }), element('rect', { x: -4.5, y: -4.5, width: 9, height: 9, rx: 2, class: 'wf-port-dot' }));
          card.append(port);
          return port;
        };
        if (!node.status.independent) makePort(166, 'input').setAttribute('data-wf-input', node.status.id);
        const output = makePort(0, 'output');
        output.setAttribute('data-wf-output', node.status.id);
        output.setAttribute('tabindex', '0');
        output.setAttribute('role', 'button');
        output.setAttribute('aria-label', 'اتصال از ' + node.status.label);
        output.addEventListener('pointerdown', event => startWire(event, node, output));
        output.addEventListener('click', event => event.stopPropagation());
        output.addEventListener('keydown', event => {
          if (event.key !== 'Enter') return;
          event.stopPropagation();
          editDraft('edge', null, { from: node.status.id });
        });
      }
      cards.append(card);
      node.element = card;
      const nodeMenu = event => {
        if (!state.can_publish) return;
        statusMenu(event, node.status);
      };
      card.addEventListener('contextmenu', nodeMenu);
      if (state.can_publish) {
        const edit = canvasAction({ transform: 'translate(123 24)', 'data-wf-node-edit': node.status.id },
          'ویرایش وضعیت ' + node.status.label, 'edit', () => chooseNode(node.status));
        const options = canvasAction({ transform: 'translate(146 24)', 'data-wf-node-menu': node.status.id },
          'گزینه‌های وضعیت ' + node.status.label, 'menu', button => {
            const box = button.getBoundingClientRect();
            nodeMenu({ clientX: box.left, clientY: box.bottom });
          });
        card.append(edit, options);
      }
      const reposition = (x, y) => {
        node.x = node.status.x = Math.min(24000, Math.max(0, Math.round(x)));
        node.y = node.status.y = Math.min(24000, Math.max(0, Math.round(y)));
        card.setAttribute('transform', `translate(${node.x} ${node.y})`);
        redraw();
        markChanged();
      };
      let drag = null;
      let moved = false;
      card.addEventListener('pointerdown', event => {
        moved = false;
        if (!state.can_publish || event.target.closest('.wf-node-port,.wf-canvas-action') || event.button !== 0 || event.ctrlKey || event.metaKey) return;
        const group = selected.has(node.status.id) ? [...selected].map(id => nodes.get(id)).filter(Boolean) : [node];
        drag = { id: event.pointerId, clientX: event.clientX, clientY: event.clientY, origin: point(event),
          group: group.map(member => ({ member, x: member.x, y: member.y })) };
        card.setPointerCapture(event.pointerId);
        cancelDrag = () => { const original = drag; drag = null; if (original) for (const item of original.group) { item.member.x = item.member.status.x = item.x; item.member.y = item.member.status.y = item.y; } moved = false; cancelDrag = null; dirty = JSON.stringify(editedDraft) !== savedDraft; if (card.hasPointerCapture(event.pointerId)) card.releasePointerCapture(event.pointerId); render(); };
      });
      card.addEventListener('pointermove', event => {
        if (drag?.id !== event.pointerId) return;
        if (!moved && Math.hypot(event.clientX - drag.clientX, event.clientY - drag.clientY) < 5) return;
        if (!moved && !selected.has(node.status.id)) {
          selected.clear();
          selected.add(node.status.id);
          updateSelection();
        }
        moved = true;
        const pointer = point(event);
        const x = Math.max(-Math.min(...drag.group.map(item => item.x)), Math.min(24000 - Math.max(...drag.group.map(item => item.x)), Math.round(pointer.x - drag.origin.x)));
        const y = Math.max(-Math.min(...drag.group.map(item => item.y)), Math.min(24000 - Math.max(...drag.group.map(item => item.y)), Math.round(pointer.y - drag.origin.y)));
        for (const item of drag.group) {
          const member = item.member;
          member.x = member.status.x = item.x + x;
          member.y = member.status.y = item.y + y;
          member.element.setAttribute('transform', `translate(${member.x} ${member.y})`);
        }
        redraw(true);
        markChanged(true);
      });
      card.addEventListener('pointercancel', () => cancelDrag?.());
      card.addEventListener('lostpointercapture', () => { drag = null; cancelDrag = null; if (moved) { redraw(); markChanged(); } });
      card.addEventListener('keydown', event => {
        if (event.target !== card) return;
        if (event.key === 'ContextMenu' || event.key === 'F10' && event.shiftKey) { const r = card.getBoundingClientRect(); nodeMenu({clientX:r.left,clientY:r.bottom}); event.preventDefault(); return; }
        if (event.key === 'Enter') {
          if (state.can_publish && (event.ctrlKey || event.metaKey)) {
            if (!selected.delete(node.status.id)) selected.add(node.status.id);
            updateSelection();
          } else chooseNode(node.status);
          return;
        }
        const delta = { ArrowLeft: [-12, 0], ArrowRight: [12, 0], ArrowUp: [0, -12], ArrowDown: [0, 12] }[event.key];
        if (!delta || !state.can_publish) return;
        event.preventDefault();
        reposition(node.x + delta[0], node.y + delta[1]);
      });
      card.addEventListener('click', event => {
        if (!state.can_publish || moved || event.target.closest('.wf-node-port,.wf-canvas-action')) return;
        if (event.ctrlKey || event.metaKey) {
          if (selected.has(node.status.id)) selected.delete(node.status.id);
          else selected.add(node.status.id);
          updateSelection();
        } else if (selected.size > 1) {
          selected.clear();
          selected.add(node.status.id);
          updateSelection();
        } else chooseNode(node.status);
      });
    }
    const box = element('rect', { class: 'wf-selection-box', rx: 5, hidden: '' });
    const point = event => new DOMPoint(event.clientX, event.clientY).matrixTransform(svg.getScreenCTM().inverse());
    let selecting = null;
    diagram.onpointerdown = event => {
      if (!state.can_publish || ![svg, diagram].includes(event.target) || event.button !== 0 || spaceHeld || event.pointerType === 'touch') return;
      const bounds = diagram.getBoundingClientRect();
      if (event.clientX - bounds.left >= diagram.clientWidth || event.clientY - bounds.top >= diagram.clientHeight) return;
      event.preventDefault();
      diagram.focus({ preventScroll: true });
      selecting = { id: event.pointerId, start: point(event), x: event.clientX, y: event.clientY,
        original: event.ctrlKey || event.metaKey ? new Set(selected) : new Set(), moved: false };
      if (!selecting.original.size) selected.clear();
      updateSelection();
      diagram.setPointerCapture(event.pointerId);
    };
    const trackSelection = event => {
      if (selecting?.id !== event.pointerId) return;
      if (!selecting.moved && Math.hypot(event.clientX - selecting.x, event.clientY - selecting.y) < 4) return;
      selecting.moved = true;
      const { x, y } = point(event);
      const { start, original } = selecting;
      const left = Math.min(start.x, x), right = Math.max(start.x, x);
      const top = Math.min(start.y, y), bottom = Math.max(start.y, y);
      for (const [key, value] of Object.entries({ x: left, y: top, width: right - left, height: bottom - top })) box.setAttribute(key, value);
      box.removeAttribute('hidden');
      selected.clear();
      for (const id of original) selected.add(id);
      for (const node of nodes.values()) {
        if (node.x < right && node.x + 166 > left && node.y < bottom && node.y + 48 > top) selected.add(node.status.id);
      }
      updateSelection();
    };
    cancelSelection = () => {
      if (!selecting) return;
      const id = selecting.id;
      selecting = null;
      box.setAttribute('hidden', '');
      if (diagram.hasPointerCapture(id)) diagram.releasePointerCapture(id);
    };
    diagram.onpointermove = trackSelection;
    diagram.onpointerup = event => {
      if (selecting?.id !== event.pointerId) return;
      trackSelection(event);
      cancelSelection();
    };
    diagram.onlostpointercapture = event => {
      if (selecting?.id === event.pointerId) cancelSelection();
    };
    svg.replaceChildren(defs, lines, box, cards, handles);
    updateSelection();
    redraw(); highlight(selectedEdge);
    if (!diagram.dataset.positioned) {
      diagram.scrollLeft = diagram.scrollWidth;
      diagram.dataset.positioned = '1';
    }
    diagram.hidden = false;
    toolBar.hidden = !state.can_publish;
  };
  const markChanged = (transient = false) => {
    if (practicing) return;
    dirty = JSON.stringify(editedDraft) !== savedDraft;
    if (!transient) queueHistory();
    badge.textContent = 'تغییرات ذخیره‌نشده';
    result.textContent = '';
  };
  const reorderStatus = (from, to, focus = false) => {
    if (from === to || to < 0 || to >= editedDraft.statuses.length) return;
    const [status] = editedDraft.statuses.splice(from, 1);
    editedDraft.statuses.splice(to, 0, status);
    markChanged();
    render();
    designer.querySelector('[data-wf-order-status]').textContent = status.label + '، جایگاه ' + TK.fa(to + 1);
    if (focus) statuses.children[to].querySelector('.wf-status-grip').focus({ preventScroll: true });
  };
  const statusGrip = (item, status, index) => {
    const grip = document.createElement('button');
    grip.type = 'button';
    grip.className = 'wf-status-grip';
    grip.setAttribute('aria-label', 'تغییر ترتیب ' + status.label);
    grip.title = 'برای تغییر ترتیب بکشید یا کلید جهت بالا و پایین را بزنید';
    grip.addEventListener('keydown', event => {
      if (!['ArrowUp', 'ArrowDown'].includes(event.key)) return;
      event.preventDefault();
      reorderStatus(index, index + (event.key === 'ArrowUp' ? -1 : 1), true);
    });
    grip.addEventListener('pointerdown', event => {
      if (event.button !== 0 || !event.isPrimary) return;
      event.preventDefault();
      grip.focus({ preventScroll: true });
      grip.setPointerCapture(event.pointerId);
      const scroller = statuses.closest('.wf-designer-details');
      let pointer = event;
      let insertion = index;
      let marker = null;
      let frame = null;
      const update = () => {
        marker?.classList.remove('wf-drop-before', 'wf-drop-after');
        const rows = [...statuses.children];
        const next = rows.findIndex(row => {
          const rect = row.getBoundingClientRect();
          return pointer.clientY < rect.top + rect.height / 2;
        });
        insertion = next < 0 ? rows.length : next;
        marker = rows[Math.min(insertion, rows.length - 1)];
        marker.classList.add(next < 0 ? 'wf-drop-after' : 'wf-drop-before');
      };
      const inside = () => {
        const rect = scroller.getBoundingClientRect();
        return pointer.clientX >= rect.left && pointer.clientX <= rect.right &&
          pointer.clientY >= rect.top && pointer.clientY <= rect.bottom;
      };
      const follow = () => {
        if (!grip.isConnected) { clean(); return; }
        if (inside()) {
          const rect = scroller.getBoundingClientRect();
          if (pointer.clientY < rect.top + 28) scroller.scrollTop -= 8;
          if (pointer.clientY > rect.bottom - 28) scroller.scrollTop += 8;
          update();
        } else marker?.classList.remove('wf-drop-before', 'wf-drop-after');
        frame = requestAnimationFrame(follow);
      };
      const move = next => { pointer = next; };
      const clean = () => {
        cancelAnimationFrame(frame);
        item.classList.remove('is-sorting');
        marker?.classList.remove('wf-drop-before', 'wf-drop-after');
        grip.removeEventListener('pointermove', move);
        grip.removeEventListener('pointerup', finish);
        grip.removeEventListener('lostpointercapture', clean);
      };
      const finish = end => {
        pointer = end;
        const dropped = inside();
        if (dropped) update();
        clean();
        if (dropped) reorderStatus(index, insertion > index ? insertion - 1 : insertion, true);
      };
      item.classList.add('is-sorting');
      grip.addEventListener('pointermove', move);
      grip.addEventListener('pointerup', finish);
      grip.addEventListener('lostpointercapture', clean);
      frame = requestAnimationFrame(follow);
    });
    item.append(grip);
  };

  const render = () => {
    badge.textContent = dirty ? 'تغییرات ذخیره‌نشده' : state.active ? 'فرآیند فعال' : 'هماهنگ با بورد فعلی';
    publish.hidden = !state.can_publish;
    drawGraph(editedDraft);
    statuses.replaceChildren();
    edges.replaceChildren();
    const labels = new Map(editedDraft.statuses.map(status => [status.id, status.label]));
    const row = (list, title, caption, edit, index = null) => {
      const item = document.createElement('li');
      const body = document.createElement(state.can_publish ? 'button' : 'div');
      body.className = 'wf-row-content';
      if (state.can_publish) {
        body.type = 'button';
        body.setAttribute('aria-label', 'ویرایش ' + title);
        body.addEventListener('click', edit);
      }
      if (index !== null) {
        const number = document.createElement('span');
        number.className = 'wf-row-index';
        number.textContent = TK.fa(index + 1);
        number.setAttribute('aria-hidden', 'true');
        body.append(number);
      }
      const copy = document.createElement('span');
      copy.className = 'wf-row-copy';
      const heading = document.createElement('strong');
      heading.textContent = title;
      const note = document.createElement('small');
      copy.append(heading);
      if (caption) {
        note.textContent = caption;
        copy.append(note);
      }
      body.append(copy);
      if (state.can_publish) {
        const pencil = document.createElement('i');
        pencil.className = 'fa-solid fa-pen wf-row-edit';
        pencil.setAttribute('aria-hidden', 'true');
        body.append(pencil);
      }
      item.append(body);
      list.append(item);
      return item;
    };
    for (const [index, status] of editedDraft.statuses.entries()) {
      const caption = [
        !status.enabled && 'غیرفعال',
        status.id === editedDraft.start && 'شروع',
        status.independent && 'مستقل',
      ].filter(Boolean).join(' · ');
      const item = row(statuses, status.label, caption, () => editDraft('status', status), index);
      item.dataset.wfStatusRow = status.id;
      if (state.can_publish) statusGrip(item, status, index);
    }
    for (const edge of editedDraft.transitions) {
      const conditions = [
        ...edge.roles.map(role => roleLabels[role]),
        ...(edge.assignee_only ? ['فقط مسئول'] : []),
        ...(edge.requester_only ? ['فقط درخواست‌دهنده'] : []),
        ...(edge.reason_required ? ['دلیل الزامی'] : []),
      ];
      const item = row(edges, labels.get(edge.from) + ' ← ' + labels.get(edge.to), conditions.join('، '),
        () => editDraft('edge', edge));
      item.dataset.wfTransitionRow = edge.from + ':' + edge.to;
    }
  };

  const operationGroups = [
    { title: 'تسک‌ها', scopes: true, rules: {
      view: 'مشاهدهٔ تسک', create_task: 'ایجاد تسک', edit_info: 'ویرایش عنوان و شرح',
      edit_due: 'ویرایش سررسید', edit_meta: 'ویرایش اولویت و مشخصات', reassign: 'تغییر مسئول',
      notes: 'یادداشت', change_project: 'تغییر پروژهٔ تسک',
    } },
    { title: 'پروژه و بورد', rules: { edit_project: 'ویرایش پروژه', manage_board: 'مدیریت بورد', create_label: 'ایجاد لیبل' } },
    { title: 'اعضا و دسترسی‌ها', rules: { add_member: 'افزودن عضو', remove_member: 'خارج کردن عضو', manage_permissions: 'مدیریت دسترسی‌ها' } },
    { title: 'گزارش‌ها و فضای ذخیره‌سازی', rules: { view_analytics: 'مشاهدهٔ گزارش‌ها', view_storage: 'مشاهدهٔ فضای ذخیره‌سازی' } },
  ];
  toolBar.querySelector('[data-wf-permissions]').addEventListener('click', () => {
    const defaults = initial.default_permissions;
    const rules = structuredClone(editedDraft.permissions || defaults);
    const original = JSON.stringify(rules);
    fields.replaceChildren();
    settings.classList.remove('wf-edit-dialog');
    settings.querySelector('[data-wf-settings-description]').hidden = true;
    settings.classList.add('wf-permissions-dialog');
    settings.querySelector('h3').textContent = 'دسترسی‌های عملیاتی';
    settingsForm.querySelector('[value="remove"]').hidden = true;
    settingsForm.querySelector('[value="save"]').hidden = false;
    const wrap = document.createElement('div');
    wrap.className = 'wf-permission-matrix';
    const table = document.createElement('table');
    const header = table.createTHead().insertRow();
    const heading = document.createElement('th');
    heading.textContent = 'مجوز عملیاتی';
    header.append(heading);
    for (const label of Object.values(roleLabels)) {
      const col = document.createElement('th');
      col.scope = 'col';
      col.textContent = label;
      header.append(col);
    }
    const body = table.createTBody();
    for (const group of operationGroups) {
      const section = body.insertRow().insertCell();
      section.colSpan = Object.keys(roleLabels).length + 1;
      section.className = 'wf-matrix-section';
      section.textContent = group.title;
      for (const [key, title] of Object.entries(group.rules)) {
        const row = body.insertRow();
        const label = document.createElement('th');
        label.scope = 'row';
        label.textContent = title;
        row.append(label);
        for (const [role, roleLabel] of Object.entries(roleLabels)) {
          const check = document.createElement('input');
          check.type = 'checkbox';
          check.checked = role==='ceo' || Boolean(rules[role]?.[key]);
          check.disabled = role==='ceo';
          if (role==='ceo') { rules.ceo ||= {}; rules.ceo[key]='visible'; }
          check.setAttribute('aria-label', title + ' · ' + roleLabel);
          check.addEventListener('change', () => {
            rules[role] ??= {};
            if (check.checked) rules[role][key] = defaults[role]?.[key] || 'visible';
            else delete rules[role][key];
          });
          row.insertCell().append(check);
        }
      }
    }
    wrap.append(table);
    fields.append(wrap);
    settingsForm.onsubmit = event => {
      if (event.submitter?.value === 'cancel' || JSON.stringify(rules) === original) return;
      editedDraft.permissions = rules;
      markChanged();
    };
    openDialog(settings);
  });

  const releaseButton = release.querySelector('[data-wf-role-release-submit]');
  const publishDraft = async (control, draft, mapping) => {
    if (saving) return false;
    saving = true;
    TK.busy(control, true);
    try {
      const response = await TK.post(root.dataset.endpoint + '/publish', {
        revision: state.revision, draft: JSON.stringify(draft), mapping: JSON.stringify(mapping),
      });
      if (!TK.ok(response)) {
        TK.toast(response.message, 'error');
        return false;
      }
      const publication = response.data;
      state = { ...state, revision: publication.revision, active: publication.active !== null,
        previous: publication.previous, can_rollback: publication.can_rollback, draft: publication.active };
      Object.assign(initial, state);
      editedDraft = structuredClone(publication.active);
      dirty = false; selectedEdge = null; render();
      savedDraft = JSON.stringify(editedDraft); timeline.reset(snapshot());
      TK.toast('فرآیند با موفقیت ذخیره شد.', 'success');
      if (release.open) release.close('published');
      return true;
    } finally {
      saving = false;
      TK.busy(control, false); historyButtons();
    }
  };
  const openRelease = async (control, { exit = false } = {}) => {
    if (control.disabled || saving || practicing || release.open) return false;
    const payload = JSON.stringify(editedDraft);
    TK.busy(control, true);
    result.textContent = 'در حال بررسی وضعیت تسک‌ها…';
    let validation;
    try {
      validation = await TK.post(root.dataset.endpoint + '/validate', { draft: payload });
    } finally { TK.busy(control, false); }
    const invalid = message => {
      result.textContent = message;
      if (exit) TK.toast(message, 'error');
      return false;
    };
    if (!TK.ok(validation)) return invalid(validation.message);
    if (JSON.stringify(editedDraft) !== payload) return invalid('پیش‌نویس هنگام بررسی تغییر کرد. دوباره ذخیره کنید.');
    if (validation.data.revision !== state.revision) return invalid('نسخهٔ فرآیند تغییر کرده است. صفحه را تازه کنید.');

    const checked = validation.data;
    const destination = checked.draft.statuses.filter(status => status.enabled);
    const ids = new Set(destination.map(status => status.id));
    const mapping = release.querySelector('[data-wf-role-mapping]');
    const lost = new Set([...checked.current_columns, ...Object.keys(checked.visible_counts)].filter(id => !ids.has(id)));
    result.textContent = '';
    if (exit && !lost.size) return publishDraft(control, checked.draft, {});
    const affected = [...lost].reduce((count, status) => count + (checked.visible_counts[status] || 0), 0);
    const impact = release.querySelector('[data-wf-role-impact]');
    impact.hidden = !affected;
    impact.textContent = affected ? TK.fa(affected) + ' تسک قابل مشاهده به تعیین مقصد نیاز دارند.' : '';
    mapping.replaceChildren();
    for (const from of lost) {
      const row = document.createElement('label');
      row.textContent = checked.current_labels[from] || from;
      const select = document.createElement('select');
      select.name = from;
      select.className = 'input';
      select.required = Boolean(checked.visible_counts[from]);
      select.add(new Option('انتخاب مقصد کاری', ''));
      for (const status of destination.filter(item => !['done', 'cancelled', 'review'].includes(item.id))) {
        select.add(new Option(status.label, status.id));
      }
      row.append(select);
      mapping.append(row);
    }
    releaseForm.onsubmit = event => {
      if (event.submitter?.value === 'cancel') return;
      event.preventDefault();
      if (releaseButton.disabled) return;
      const choices = Object.fromEntries([...new FormData(releaseForm)].filter(([, to]) => to));
      publishDraft(releaseButton, checked.draft, choices);
    };
    releaseButton.textContent = exit ? 'ذخیره و خروج' : 'ذخیره فرآیند';
    release.returnValue = '';
    const completion = exit ? new Promise(resolve => {
      release.addEventListener('close', () => resolve(release.returnValue === 'published'), { once: true });
    }) : false;
    openDialog(release);
    return completion;
  };
  publish.addEventListener('click', () => openRelease(publish));
  const lifecycle = new MutationObserver(() => { if (!designer.isConnected) { clearTimeout(zoomTimer); closeContext(); cancelConnection?.(); document.documentElement.classList.remove('wf-studio-open'); lifecycle.disconnect(); } });
  lifecycle.observe(document.body, { childList: true });
  render();
  savedDraft = JSON.stringify(editedDraft); timeline = new KxWorkflowCanvas.History(snapshot()); historyButtons();
  const instructions = [
    ['status', 'save', [
      ['نام و رنگ وضعیت', 'نام روی کارت و ستون بورد دیده می‌شود. یک عنوان مثل «بازبینی» بنویسید. رنگ برای تشخیص وضعیت روی بوم است.', ['label', 'color']],
      ['رفتار وضعیت', '«فعال» وضعیت را در مسیر قابل استفاده می‌کند. «شروع» محل ورود تسک تازه است. «مستقل» اتصال ورودی ندارد. برای تمرین فقط «فعال» روشن بماند.', ['enabled', 'start', 'independent']],
      ['ساخت وضعیت', 'دکمهٔ «ساخت وضعیت تمرینی» را بزنید تا کارت جدید روی بوم ظاهر شود.'],
    ]],
    ['status', 'save', [
      ['ویرایش کارت', 'در بوم روی کارت یا در «جزئیات» روی نام وضعیت بزنید تا این فرم باز شود. برای تمرین، عنوان یا رنگ کارت را تغییر دهید.', ['label', 'color']],
      ['اعمال ویرایش وضعیت', 'عنوان یا رنگ تازه را با «اعمال در پیش‌نویس» روی کارت ببینید.'],
    ]],
    ['edge', 'save', [
      ['مبدأ و مقصد انتقال', 'تسک از مبدأ به مقصد می‌رود. مبدأ را روی وضعیت تمرینی بگذارید و وضعیت دیگری را به‌عنوان مقصد انتخاب کنید.', ['from', 'to']],
      ['نقطه‌های اتصال', 'محل شروع و پایان پیکان روی کارت‌ها فقط شکل خط را عوض می‌کند. می‌توانید حالت خودکار را نگه دارید.', ['source_port', 'target_port']],
      ['نقش‌های مجاز', 'فقط نقش‌های انتخاب‌شده اجازهٔ استفاده از این مسیر را دارند. دست‌کم یک نقش را انتخاب کنید.', ['role']],
      ['ساخت انتقال', '«اعمال در پیش‌نویس» را بزنید تا پیکان بین دو وضعیت اضافه شود.'],
    ]],
    ['edge', 'save', [
      ['شرط‌های انتقال', 'برای ویرایش، خط یا ردیف انتقال در «جزئیات» را باز کنید. می‌توانید استفاده از مسیر را به مسئول یا درخواست‌دهندهٔ تسک محدود کنید.', ['assignee_only', 'requester_only']],
      ['دلیل الزامی', 'این گزینه را فعال کنید تا برای عبور از مسیر، کاربر دلیل جابه‌جایی را ثبت کند.', ['reason_required']],
      ['اعمال ویرایش انتقال', '«اعمال در پیش‌نویس» را بزنید تا شرط جدید روی مسیر ثبت شود.'],
    ]],
    ['edge', 'remove', [
      ['حذف انتقال', '«حذف انتقال» را بزنید. پیکان و مجوز جابه‌جایی از آن مسیر برداشته می‌شوند و دو وضعیت باقی می‌مانند.'],
    ]],
    ['delete-status', 'remove', [
      ['حذف وضعیت', 'از منوی کارت می‌توانید وضعیت را حذف کنید. اتصال‌های باقی‌مانده هم حذف می‌شوند. در فرآیند واقعی، هنگام ذخیره برای تسک‌های موجود مقصد تعیین می‌کنید. حالا وضعیت تمرینی را حذف کنید.'],
    ]],
  ];
  const entrySteps = [0, 1, 2, 1, 1, 2];
  const total = instructions.reduce((sum, [, , tips], stage) => sum + tips.length + entrySteps[stage], 1);
  designer.dataset.wfPracticeSteps = total;
  designer.startPractice = ({ present, record, finish }) => {
    if (!state.can_publish || practicing) return;
    if (historyQueued || viewChanged) commitHistory();
    const before = snapshot(), previousResult = result.textContent;
    const inspectorWasOpen = inspectorButton.getAttribute('aria-expanded') === 'true';
    const saveButton = settingsForm.querySelector('[value="save"]');
    const cancelButton = settingsForm.querySelector('[value="cancel"]');
    const removeButton = settingsForm.querySelector('[value="remove"]');
    let statusId = 'practice_status', destination = '', step = 0, part = 0, index = 0, recording = false;
    let activeTip = null;
    while (editedDraft.statuses.some(status => status.id === statusId)) statusId += '_';
    practicing = true;
    editedDraft = structuredClone(before.draft);
    cancelButton.hidden = true;

    const leave = async (action, button) => {
      if (recording) return;
      recording = true;
      TK.busy(button, true);
      try {
        if (!(await record(action))) {
          present({ ...activeTip, text: 'وضعیت آموزش ذخیره نشد. دوباره تلاش کنید. ' + activeTip.text });
          return;
        }
        if (!designer.isConnected) return;
        clearTimeout(zoomTimer);
        finish();
        if (settings.open) settings.close();
        closeContext();
        root.querySelector('[data-wf-tour-target]')?.removeAttribute('data-wf-tour-target');
        cancelButton.hidden = false;
        practicing = false;
        setInspector(inspectorWasOpen);
        restore(before);
        result.textContent = action === 'show' ? 'تمرین فرآیند تمام شد. پیش‌نویس اصلی بازیابی شد.' : previousResult;
        if (designer.getClientRects().length) toolBar.querySelector('[data-wf-add-status]').focus();
      } finally {
        recording = false;
        TK.busy(button, false);
        if (!practicing) {
          saveButton.textContent = 'اعمال در پیش‌نویس';
        }
      }
    };
    const skip = () => leave('skip', document.querySelector('.tour [data-tour-exit]'));
    const spotlight = (target, heading, text, { controls = [], validation, advance, open, dialog = settings } = {}) => {
      root.querySelector('[data-wf-tour-target]')?.removeAttribute('data-wf-tour-target');
      target.dataset.wfTourTarget = '';
      activeTip = {
        target: '[data-wf-tour-target]', dialog, interactive: true, index, skip,
        text: heading + ' — ' + text,
        action: open ? 'practice-open' : advance ? 'ok' : 'practice-submit',
        form: open || advance ? null : settingsForm,
        valid: validation,
        next: advance,
        open,
        focus: () => (controls[0] || target).focus({ preventScroll: true }),
      };
      present(activeTip);
    };
    const next = () => {
      if (step === instructions.length) {
        settings.querySelector('h3').textContent = 'پایان تمرین فرآیند';
        settings.querySelector('[data-wf-settings-description]').hidden = true;
        fields.replaceChildren();
        saveButton.hidden = false;
        saveButton.textContent = 'پایان آموزش';
        removeButton.hidden = true;
        settingsForm.onsubmit = event => {
          event.preventDefault();
          leave(event.submitter?.value === 'save' ? 'show' : 'skip', event.submitter || saveButton);
        };
        openDialog(settings);
        spotlight(saveButton, 'پایان تمرین', 'یک وضعیت و یک انتقال را ساختید، ویرایش کردید و حذف کردید. در کار واقعی، «اعمال در پیش‌نویس» بوم را تغییر می‌دهد و «ذخیره فرآیند» تغییرات را برای پروژه ثبت می‌کند.');
        return;
      }
      const [kind, expected, tips] = instructions[step];
      const status = editedDraft.statuses.find(item => item.id === statusId);
      const edge = editedDraft.transitions.find(item => item.from === statusId && item.to === destination);
      part = 0;
      const showTip = () => {
        const [heading, text, names = []] = tips[part];
        const submit = !names.length;
        const action = expected === 'save' ? saveButton : removeButton;
        saveButton.hidden = expected !== 'save';
        removeButton.hidden = expected !== 'remove';
        if (submit) {
          spotlight(action, heading, text);
          return;
        }
        const inputs = [...fields.querySelectorAll('input, select')].filter(input => names.includes(input.name));
        const first = inputs[0];
        first.closest('details')?.setAttribute('open', '');
        const target = inputs.length > 1 ? first.closest('.wf-edit-fields') : first.closest('label');
        const validation = () => {
          const data = new FormData(settingsForm);
          const label = data.get('label')?.trim();
          if (names.includes('label')) return Boolean(label) && (!status || label !== status.label || data.get('color') !== status.color);
          if (names.includes('enabled')) return data.has('enabled') && !data.has('start') && !data.has('independent');
          if (names.includes('from')) return data.get('from') === statusId && Boolean(data.get('to')) && data.get('to') !== statusId;
          if (names.includes('role')) return data.getAll('role').length > 0;
          if (names.includes('reason_required')) return data.has('reason_required');
          return true;
        };
        spotlight(target, heading, text, { controls: inputs, validation, advance: () => {
          part++;
          index++;
          showTip();
        }});
      };
      const openEditor = () => {
        editDraft(kind, kind === 'edge' ? edge : status, { from: statusId }, {
          statusId,
          skip,
          accepts: (action, data) => {
            if (action !== expected || part !== tips.length - 1) return false;
            let error = '';
            if (expected === 'save' && kind === 'status') {
              const label = data.get('label').trim();
              if (!label || !data.has('enabled') || data.has('start') || data.has('independent')) error = 'عنوان را وارد کنید. وضعیت باید فعال باشد و گزینه‌های شروع و مستقل خاموش باشند.';
              else if (status && label === status.label && data.get('color') === status.color) error = 'برای ادامه، عنوان یا رنگ وضعیت را تغییر دهید.';
            }
            if (expected === 'save' && kind === 'edge') {
              const to = data.get('to');
              if (data.get('from') !== statusId || !to || to === statusId || !data.getAll('role').length) error = 'مبدأ را وضعیت تمرینی بگذارید و مقصد متفاوت و دست‌کم یک نقش انتخاب کنید.';
              else if (edge && (to !== destination || !data.has('reason_required'))) error = 'مسیر تمرینی را حفظ کنید و «دلیل الزامی» را فعال کنید.';
            }
            if (error) present({ ...activeTip, text: error });
            return !error;
          },
          saved: data => {
            if (step === 2) destination = data.get('to');
            step++;
            index++;
            next();
          },
        });
        saveButton.textContent = step === 0 ? 'ساخت وضعیت تمرینی' : 'اعمال در پیش‌نویس';
        if (step === 2) settingsForm.elements.namedItem('to').value = '';
        showTip();
      };
      if (!entrySteps[step]) { openEditor(); return; }
      const enter = () => { index++; openEditor(); };
      const nodeControl = attribute => svg.querySelector('[' + attribute + '="' + CSS.escape(statusId) + '"]');
      if (step === 1) {
        spotlight(nodeControl('data-wf-node-edit'), 'وضعیت روی بوم اضافه شد', 'این مداد، عنوان، رنگ و رفتار وضعیت را باز می‌کند. روی آن بزنید و کارت تازه را ویرایش کنید.', { dialog: null, open: enter });
      } else if (step === 2 || step === 5) {
        const adding = step === 2;
        const button = nodeControl('data-wf-node-menu');
        spotlight(button, 'منوی کارت وضعیت', 'سه‌نقطه را بزنید. از این منو می‌توانید وضعیت را حذف کنید، دسترسی ورود و خروج را تنظیم کنید یا انتقال بسازید.', {
          dialog: null, open: () => {
            index++;
            const box = button.getBoundingClientRect();
            const menu = statusMenu({ clientX: box.left, clientY: box.bottom }, status);
            menu.addEventListener('cancel', event => event.preventDefault());
            const command = menu.querySelector(adding ? '[data-wf-menu-action="add-edge"]' : '[data-wf-menu-action="delete-status"]');
            spotlight(command, adding ? 'ایجاد انتقال' : 'حذف وضعیت', adding
              ? 'روی «ایجاد انتقال» بزنید. بیرون از تمرین می‌توانید نقطهٔ خروج یک کارت را به ورودی کارت دیگری هم بکشید.'
              : 'روی «حذف وضعیت» بزنید تا تأیید حذف کارت تمرینی را ببینید.', {
              dialog: menu, open: () => { menu.close(); enter(); },
            });
          },
        });
      } else {
        setInspector(true);
        const row = edges.querySelector('[data-wf-transition-row="' + CSS.escape(statusId + ':' + destination) + '"] > button');
        spotlight(row, step === 3 ? 'انتقال به فهرست اضافه شد' : 'باز کردن انتقال برای حذف', 'این ردیف مبدأ، مقصد و نقش‌ها را نشان می‌دهد. روی آن بزنید تا تنظیمات انتقال باز شود. روی بوم هم می‌توانید خط را انتخاب کنید و مداد آن را بزنید.', { dialog: null, open: enter });
      }
    };
    next();
  };
  designer.dispatchEvent(new Event('wf:practice-ready'));
});
