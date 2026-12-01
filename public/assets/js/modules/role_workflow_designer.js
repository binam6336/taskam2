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
  const releaseForm = release.querySelector('form');
  let state = initial;
  let editedDraft = structuredClone(initial.draft);
  const roleLabels = initial.roles;
  let dirty = false;
  const selected = new Set();
  const selectionLabel = designer.querySelector('[data-wf-selection-count]');
  let cancelSelection = null;
  const updateSelection = () => {
    for (const card of svg.querySelectorAll('.wf-status-node')) card.classList.toggle('is-selected', selected.has(card.dataset.status));
    selectionLabel.textContent = selected.size ? TK.fa(selected.size) + ' وضعیت انتخاب شده' : '';
    selectionLabel.hidden = !selected.size;
  };
  const discard = designer.querySelector('[data-wf-discard]');
  const confirmDiscard = (message, { okText } = {}) => new Promise(resolve => {
    if (discard.open) { resolve(false); return; }
    discard.returnValue = 'stay';
    discard.querySelector('[data-wf-discard-message]').textContent = message;
    discard.querySelector('[value="discard"]').textContent = okText || 'کنار گذاشتن تغییرات';
    discard.addEventListener('close', () => resolve(discard.returnValue === 'discard'), { once: true });
    discard.showModal();
  });
  const formValues = dialog => JSON.stringify([...dialog.querySelectorAll('input, select, textarea')].map(input =>
    input.type === 'checkbox' || input.type === 'radio' ? input.checked : input.value));
  const dialogValues = new Map();
  const dialogDirty = dialog => dialog.open && dialogValues.get(dialog) !== formValues(dialog);
  const openDialog = dialog => {
    dialogValues.set(dialog, formValues(dialog));
    dialog.showModal();
  };
  let saving = false;
  for (const dialog of [settings, release]) {
    const close = async event => {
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
  TK.leaveGuard.confirm = confirmDiscard;
  window.addEventListener('beforeunload', event => {
    if (!designer.isConnected || !TK.leaveGuard?.()) return;
    event.preventDefault();
    event.returnValue = '';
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
      return;
    }
    zoomTo(zoom * (action === 'in' ? 1.2 : 1 / 1.2), diagram.clientWidth / 2, diagram.clientHeight / 2);
  }));
  diagram.addEventListener('wheel', event => {
    if (!event.ctrlKey && !event.metaKey) return;
    event.preventDefault();
    const rect = diagram.getBoundingClientRect();
    zoomTo(zoom * Math.exp(-event.deltaY * .002), event.clientX - rect.left, event.clientY - rect.top);
  }, { passive: false });
  diagram.addEventListener('pointerenter', () => { hovered = true; });
  diagram.addEventListener('pointerleave', () => { hovered = false; });
  const setSpace = active => {
    spaceHeld = active;
    diagram.classList.toggle('is-space-pan', active);
  };
  document.addEventListener('keydown', event => {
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
    pan = null;
    diagram.classList.remove('is-panning');
  };
  window.addEventListener('blur', () => { setSpace(false); stopPan(); cancelConnection?.(); });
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
  const editDraft = (kind, item, endpoints = null) => {
    if (!state.can_publish) return;
    settings.classList.remove('wf-permissions-dialog');
    const draft = editedDraft;
    const isStatus = kind === 'status' || kind === 'gates';
    const fixedStatus = item && [draft.start, 'done', 'cancelled'].includes(item.id);
    const change = isStatus ? draft.statuses : draft.transitions;
    const settingsTitle = settings.querySelector('h3');
    settingsTitle.textContent = isStatus ? 'تنظیم وضعیت' : 'تنظیم انتقال';
    fields.replaceChildren();
    const remove = settingsForm.querySelector('[value="remove"]');
    remove.hidden = kind === 'gates' || !item || (isStatus && [draft.start, 'done', 'cancelled'].includes(item.id));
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
    } else if (isStatus) {
      control(fields, 'عنوان', 'label', { value: item?.label, required: true }).maxLength = 80;
      control(fields, 'رنگ', 'color', { type: 'color', value: item?.color ?? '#64748b' });
      control(fields, 'فعال', 'enabled', { type: 'checkbox', checked: item?.enabled ?? true }).disabled = Boolean(fixedStatus);
      if (!['done', 'cancelled'].includes(item?.id)) {
        control(fields, 'وضعیت شروع', 'start', { type: 'checkbox', checked: item?.id === draft.start }).disabled = item?.id === draft.start;
        const independent = control(fields, 'وضعیت مستقل', 'independent', { type: 'checkbox', checked: item?.independent });
        const help = document.createElement('small');
        help.className = 'wf-caption';
        help.textContent = 'تسک‌ها با مجوز جابه‌جایی از ستون‌های کاری وارد این وضعیت می‌شوند. این وضعیت نقطهٔ اتصال ورودی ندارد.';
        independent.closest('label').append(help);
      }
    } else {
      const active = draft.statuses.filter(status => status.enabled);
      const choices = active.map(status => [status.id, status.label]);
      control(fields, 'مبدأ', 'from', { choices, value: item?.from ?? endpoints?.from });
      control(fields, 'مقصد', 'to', { choices: active.filter(status => !status.independent).map(status => [status.id, status.label]), value: item?.to ?? endpoints?.to });
      const group = document.createElement('fieldset');
      const legend = document.createElement('legend');
      legend.textContent = 'نقش‌های مجاز';
      group.append(legend);
      for (const [id, label] of Object.entries(roleLabels)) {
        control(group, label, 'role', { type: 'checkbox', value: id, checked: item?.roles.includes(id) });
      }
      fields.append(group);
      control(fields, 'فقط مسئول تسک', 'assignee_only', { type: 'checkbox', checked: item?.assignee_only });
      control(fields, 'فقط درخواست‌دهندهٔ تسک', 'requester_only', { type: 'checkbox', checked: item?.requester_only });
      control(fields, 'دلیل الزامی', 'reason_required', { type: 'checkbox', checked: item?.reason_required });
    }
    settingsForm.onsubmit = async event => {
      const action = event.submitter?.value;
      if (action === 'cancel') return;
      const data = new FormData(settingsForm);
      if (action === 'remove') {
        change.splice(change.indexOf(item), 1);
        if (isStatus) draft.transitions = draft.transitions.filter(edge => edge.from !== item.id && edge.to !== item.id);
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
          change.push(row);
          settings.close();
        }
        if (!row.enabled) draft.transitions = draft.transitions.filter(edge => edge.from !== id && edge.to !== id);
      } else {
        const edge = { from: data.get('from'), to: data.get('to'), roles: data.getAll('role'),
          assignee_only: data.has('assignee_only'), requester_only: data.has('requester_only'), reason_required: data.has('reason_required') };
        if (!edge.from || !edge.to || edge.from === edge.to || !edge.roles.length ||
            draft.statuses.some(status => status.id === edge.to && status.independent) ||
            change.some(other => other !== item && other.from === edge.from && other.to === edge.to)) {
          event.preventDefault();
          TK.toast('مبدأ و مقصد متفاوت، مسیر یکتا و دست‌کم یک نقش انتخاب کنید.', 'error');
          return;
        }
        if (item) change[change.indexOf(item)] = edge;
        else change.push(edge);
        if ([edge.from, edge.to].includes('cancelled')) secondary.checked = true;
      }
      markChanged();
      render();
    };
    const submit = settingsForm.onsubmit;
    openDialog(settings);
  };
  const chooseNode = status => editDraft('status', status);
  toolBar.querySelector('[data-wf-add-status]').addEventListener('click', () => editDraft('status'));
  toolBar.querySelector('[data-wf-arrange-states]').addEventListener('click', () => {
    for (const status of editedDraft.statuses) {
      delete status.x;
      delete status.y;
    }
    markChanged();
    drawGraph(editedDraft);
  });
  secondary.addEventListener('change', () => drawGraph(editedDraft));

  const arrange = draft => {
    const active = draft.statuses.filter(status => status.enabled);
    const ranks = new Map([[draft.start, 0]]);
    const queue = [draft.start];
    const destinations = new Map(active.map(status => [status.id, []]));
    for (const edge of draft.transitions) destinations.get(edge.from)?.push(edge.to);
    for (let i = 0; i < queue.length; i++) {
      const from = queue[i];
      for (const to of destinations.get(from) || []) {
        if (to === 'cancelled' || ranks.has(to)) continue;
        ranks.set(to, ranks.get(from) + 1);
        queue.push(to);
      }
    }
    const last = Math.max(...ranks.values());
    const slots = new Map();
    const nodes = new Map();
    for (const status of active.filter(status => status.id !== 'cancelled')) {
      const reachable = ranks.has(status.id);
      const rank = ranks.get(status.id) ?? last;
      const slot = slots.get(rank) || 0;
      slots.set(rank, slot + 1);
      nodes.set(status.id, {
        status, rank, x: status.x ?? 24 + (last - rank) * 210,
        y: status.y ?? 70 + (slot + (reachable ? 0 : 1)) * 112,
      });
    }
    const cancelled = active.find(status => status.id === 'cancelled');
    if (cancelled) {
      const bottom = Math.max(70, ...[...nodes.values()].map(node => node.y));
      nodes.set('cancelled', { status: cancelled, rank: last + 1,
        x: cancelled.x ?? 24 + last * 105, y: cancelled.y ?? bottom + 124 });
    }
    return nodes;
  };
  const drawGraph = (draft) => {
    cancelConnection?.();
    cancelSelection?.();
    const element = (name, attributes) => {
      const el = document.createElementNS('http://www.w3.org/2000/svg', name);
      for (const [key, value] of Object.entries(attributes)) el.setAttribute(key, value);
      return el;
    };
    const nodes = arrange(draft);
    if (!nodes.size) return;
    for (const id of selected) if (!nodes.has(id)) selected.delete(id);
    const defs = element('defs', {});
    const marker = element('marker', { id: 'wf-role-arrow', viewBox: '0 0 10 10', refX: 9, refY: 5, markerWidth: 6, markerHeight: 6, orient: 'auto' });
    marker.append(element('path', { d: 'M 0 0 L 10 5 L 0 10 z' }));
    defs.append(marker);
    const lines = element('g', {});
    const cards = element('g', {});
    const cancelRail = element('path', { class: 'wf-secondary-edge' });
    const cancelArrow = element('path', { class: 'wf-secondary-edge', 'marker-end': 'url(#wf-role-arrow)' });
    if (secondary.checked) lines.append(cancelRail, cancelArrow);
    const wire = element('path', { class: 'wf-wire-drag', 'marker-end': 'url(#wf-role-arrow)', hidden: '' });
    lines.append(wire);
    const paths = [];
    const directions = new Set(draft.transitions.map(edge => edge.from + ':' + edge.to));
    for (const edge of draft.transitions) {
      const from = nodes.get(edge.from), to = nodes.get(edge.to);
      if (!from || !to) continue;
      const cancel = [edge.from, edge.to].includes('cancelled');
      // جای کارت روی بوم مجوز یا نوع مسیر را تعیین نمی‌کند.
      const reverse = !cancel && from.rank > to.rank && directions.has(edge.to + ':' + edge.from);
      if ((cancel || reverse) && !secondary.checked) continue;
      const line = element('path', { 'marker-end': 'url(#wf-role-arrow)', tabindex: 0,
        'class': cancel || reverse ? 'wf-secondary-edge' : 'wf-primary-edge',
        'aria-label': `${from.status.label} ← ${to.status.label}` });
      line.addEventListener('click', () => editDraft('edge', edge));
      line.addEventListener('keydown', event => { if (event.key === 'Enter') editDraft('edge', edge); });
      lines.append(line);
      paths.push({ from, to, line, cancel, reverse });
    }
    const redraw = (dragging = false) => {
      const positions = [...nodes.values()];
      const width = Math.max(dragging ? canvasSize.width : 610, ...positions.map(node => node.x + 190));
      const height = Math.max(dragging ? canvasSize.height : 245, ...positions.map(node => node.y + 88));
      canvasSize = { width, height };
      if (zoom === null) zoom = Math.max(.65, Math.min(1, diagram.clientWidth / width));
      updateScale();
      svg.setAttribute('viewBox', '0 0 ' + width + ' ' + height);
      const cancellation = nodes.get('cancelled');
      const incomingCancellation = paths.filter(({ to, from }) =>
        to === cancellation && from.y + 65 < cancellation.y
      );
      const railY = cancellation?.y - 19;
      const railTarget = cancellation?.x + 183;
      if (incomingCancellation.length) {
        const ports = incomingCancellation.map(({ from }) => from.x - 12);
        cancelRail.setAttribute('d', `M${Math.min(railTarget, ...ports)} ${railY} H${Math.max(railTarget, ...ports)}`);
        cancelArrow.setAttribute('d', `M${railTarget} ${railY} V${cancellation.y + 24} H${cancellation.x + 166}`);
      } else {
        cancelRail.removeAttribute('d');
        cancelArrow.removeAttribute('d');
      }
      let reverseLane = 0;
      for (const { from, to, line, reverse, cancel } of paths) {
        const joinsRail = to === cancellation && from.y + 65 < cancellation.y;
        if (joinsRail) line.removeAttribute('marker-end');
        else line.setAttribute('marker-end', 'url(#wf-role-arrow)');
        let path;
        if (reverse || (!cancel && from.x <= to.x)) {
          const x1 = from.x - 12, x2 = to.x + 178;
          const lane = Math.max(5, Math.min(from.y, to.y) - 25 - reverseLane++ % 5 * 9);
          path = `M${from.x} ${from.y + 24} H${x1} V${lane + 7} Q${x1} ${lane} ${x1 + 7} ${lane} H${x2 - 7} Q${x2} ${lane} ${x2} ${lane + 7} V${to.y + 24} H${to.x + 166}`;
        } else if (joinsRail) {
          path = `M${from.x} ${from.y + 24} H${from.x - 12} V${railY}`;
        } else if (cancel) {
          path = `M${from.x} ${from.y + 24} C${from.x - 42} ${from.y + 24}, ${to.x + 208} ${to.y + 24}, ${to.x + 166} ${to.y + 24}`;
        } else {
          const x1 = from.x, y1 = from.y + 24, x2 = to.x + 166, y2 = to.y + 24;
          const mid = (x1 + x2) / 2;
          if (x1 - x2 > 180) {
            const lane = Math.max(from.y, to.y) + 70;
            path = `M${x1} ${y1} H${x1 - 14} V${lane} H${x2 + 14} V${y2} H${x2}`;
          } else {
            path = y1 === y2 ? `M${x1} ${y1} H${x2}` : `M${x1} ${y1} C${mid} ${y1}, ${mid} ${y2}, ${x2} ${y2}`;
          }
        }
        line.setAttribute('d', path);
      }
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
      const rect = element('rect', { width: 166, height: 48, rx: 12 });
      if (node.status.color) card.style.setProperty('--wf-status-color', node.status.color);
      const label = element('text', { x: 83, y: 29, 'text-anchor': 'middle', direction: 'rtl' });
      const limit = 18;
      const name = [...node.status.label];
      if (name.length <= limit) {
        label.textContent = node.status.label;
      } else {
        const split = name.slice(0, limit + 1).lastIndexOf(' ');
        const first = split > 0 ? split : limit;
        const remainder = [...name.slice(first).join('').trim()];
        const top = element('tspan', { x: 83, y: 20 });
        const bottom = element('tspan', { x: 83, y: 37, class: 'wf-node-label-secondary' });
        top.textContent = name.slice(0, first).join('');
        bottom.textContent = remainder.slice(0, limit).join('') + (remainder.length > limit ? '…' : '');
        label.append(top, bottom);
      }
      const title = element('title', {});
      title.textContent = node.status.label + (node.status.independent ? ' · وضعیت مستقل' : '');
      card.append(rect, label, title);
      if (state.can_publish) {
        const makePort = (x, kind) => {
          const port = element('g', { transform: `translate(${x} 24)`, class: `wf-node-port wf-node-port-${kind}` });
          port.append(element('circle', { r: 12, class: 'wf-port-hit' }), element('circle', { r: 5, class: 'wf-port-dot' }));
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
      card.addEventListener('contextmenu', event => {
        if (!state.can_publish) return;
        event.preventDefault();
        const menu = document.createElement('dialog');
        menu.className = 'wf-context-actions';
        menu.setAttribute('aria-label', node.status.label);
        const title = document.createElement('header');
        title.textContent = node.status.label;
        menu.append(title);
        const add = (label, action, group = menu) => {
          const button = document.createElement('button');
          button.type = 'button';
          button.textContent = label;
          button.onclick = () => {
            menu.close();
            action?.();
          };
          group.append(button);
          return button;
        };
        add('ویرایش وضعیت', () => editDraft('status', node.status));
        add('تنظیم دسترسی نقش‌ها', () => editDraft('gates', node.status));
        const index = draft.statuses.indexOf(node.status);
        if (index > 0) add('ستون بورد · یک خانه جلوتر', () => reorderStatus(index, index - 1));
        if (index < draft.statuses.length - 1) add('ستون بورد · یک خانه عقب‌تر', () => reorderStatus(index, index + 1));
        const transitions = draft.transitions.filter(edge => [edge.from, edge.to].includes(node.status.id));
        if (transitions.length) {
          const group = document.createElement('details');
          const summary = document.createElement('summary');
          summary.textContent = 'انتقال‌ها (' + TK.fa(transitions.length) + ')';
          group.append(summary);
          for (const edge of transitions) {
            const outgoing = edge.from === node.status.id;
            const other = nodes.get(outgoing ? edge.to : edge.from)?.status;
            if (other) add((outgoing ? 'به ' : 'از ') + other.label, () => editDraft('edge', edge), group);
          }
          menu.append(group);
        }
        if (![draft.start, 'done', 'cancelled'].includes(node.status.id)) add('حذف وضعیت', () => {
          editDraft('status', node.status);
          settingsForm.querySelector('[value="remove"]').focus();
        }).classList.add('wf-menu-danger');
        add('انصراف');
        const position = () => {
          menu.style.left = Math.max(8, Math.min(event.clientX, innerWidth - menu.offsetWidth - 8)) + 'px';
          menu.style.top = Math.max(8, Math.min(event.clientY, innerHeight - menu.offsetHeight - 8)) + 'px';
        };
        const observer = new ResizeObserver(position);
        menu.addEventListener('close', () => {
          observer.disconnect();
          menu.remove();
        }, { once: true });
        menu.addEventListener('click', e => {
          const rect = menu.getBoundingClientRect();
          if (e.target === menu && (e.clientX < rect.left || e.clientX >= rect.right ||
              e.clientY < rect.top || e.clientY >= rect.bottom)) menu.close();
        });
        root.append(menu);
        menu.showModal();
        position();
        observer.observe(menu);
      });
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
        if (!state.can_publish || event.target.closest('.wf-node-port') || event.button !== 0 || event.ctrlKey || event.metaKey) return;
        const group = selected.has(node.status.id) ? [...selected].map(id => nodes.get(id)).filter(Boolean) : [node];
        drag = { id: event.pointerId, clientX: event.clientX, clientY: event.clientY, origin: point(event),
          group: group.map(member => ({ member, x: member.x, y: member.y })) };
        card.setPointerCapture(event.pointerId);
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
        markChanged();
      });
      card.addEventListener('lostpointercapture', () => {
        drag = null;
        if (moved) redraw();
      });
      card.addEventListener('keydown', event => {
        if (event.target !== card) return;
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
        if (!state.can_publish || moved || event.target.closest('.wf-node-port')) return;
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
    svg.replaceChildren(defs, lines, box, cards);
    updateSelection();
    redraw();
    if (!diagram.dataset.positioned) {
      diagram.scrollLeft = diagram.scrollWidth;
      diagram.dataset.positioned = '1';
    }
    diagram.hidden = false;
    toolBar.hidden = !state.can_publish;
  };
  const markChanged = () => {
    dirty = true;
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
    const row = (list, title, caption, edit) => {
      const item = document.createElement('li');
      const body = document.createElement(state.can_publish ? 'button' : 'div');
      if (state.can_publish) {
        body.type = 'button';
        body.addEventListener('click', edit);
      }
      const heading = document.createElement('strong');
      heading.textContent = title;
      const note = document.createElement('small');
      body.append(heading);
      if (caption) {
        note.textContent = caption;
        body.append(note);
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
      const item = row(statuses, status.label, caption, () => editDraft('status', status));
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
      row(edges, labels.get(edge.from) + ' ← ' + labels.get(edge.to), conditions.join('، '),
        () => editDraft('edge', edge));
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
    settings.classList.add('wf-permissions-dialog');
    settings.querySelector('h3').textContent = 'دسترسی‌های عملیاتی';
    settingsForm.querySelector('[value="remove"]').hidden = true;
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
          check.checked = Boolean(rules[role]?.[key]);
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
    saving = true;
    TK.busy(control, true);
    try {
      const response = await TK.post(root.dataset.endpoint + '/publish', {
        revision: state.revision, draft: JSON.stringify(draft), mapping: JSON.stringify(mapping),
      });
      if (!TK.ok(response)) {
        TK.toast(response.message, 'error');
        return;
      }
      if (release.open) release.close();
      dirty = false;
      TK.toast('فرآیند با موفقیت ذخیره شد.', 'success');
      await TK.reload();
    } finally {
      saving = false;
      TK.busy(control, false);
    }
  };
  const openRelease = async control => {
    const payload = JSON.stringify(editedDraft);
    TK.busy(control, true);
    result.textContent = 'در حال بررسی وضعیت تسک‌ها…';
    try {
      const validation = await TK.post(root.dataset.endpoint + '/validate', { draft: payload });
      if (!TK.ok(validation)) {
        result.textContent = validation.message;
        return;
      }
      const checked = validation.data;
      if (JSON.stringify(editedDraft) !== payload) {
        result.textContent = 'پیش‌نویس هنگام بررسی تغییر کرد. دوباره ذخیره کنید.';
        return;
      }
      if (checked.revision !== state.revision) {
        result.textContent = 'نسخهٔ فرآیند تغییر کرده است. صفحه را تازه کنید.';
        return;
      }
      const destination = checked.draft.statuses.filter(status => status.enabled);
      const ids = new Set(destination.map(status => status.id));
      const mapping = release.querySelector('[data-wf-role-mapping]');
      const lost = new Set([...checked.current_columns, ...Object.keys(checked.visible_counts)].filter(id => !ids.has(id)));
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
      result.textContent = '';
      openDialog(release);
    } finally {
      TK.busy(control, false);
    }
  };
  publish.addEventListener('click', () => openRelease(publish));
  render();
});
