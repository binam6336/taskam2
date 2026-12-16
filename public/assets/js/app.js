/* Karlix — هسته‌ی جاوااسکریپت یکپارچه (فضای نام TK). ماژول‌های هر صفحه در modules/ هستند. */
(() => {
  'use strict';
  const TK = (window.TK = {});
  const meta = (n) => document.querySelector(`meta[name="${n}"]`)?.content || '';
  TK.base = meta('base-url');
  TK.csrf = meta('csrf-token');
  TK.afterSwap = [];                                       // کارهای هسته که بعد از هر جابه‌جایی نرم صفحه دوباره اجرا می‌شوند
  TK.url = (p) => TK.base + '/' + String(p).replace(/^\//, '');
  TK.qs = (s, r = document) => r.querySelector(s);
  TK.qsa = (s, r = document) => Array.from(r.querySelectorAll(s));
  /* ───── data-css: CSP بدون 'unsafe-inline' (ویژگی style درون HTML اجرا نمی‌شود) ─────
     استایل‌های پویا (رنگ، عرض، متغیر --pc و …) در data-css می‌آیند و این‌جا با CSSOM اعمال می‌شوند.
     فقط ویژگی‌های مجاز و مقادیر ساده؛ url()/image/expression رد می‌شود تا HTML تزریق‌شده نتواند CSS بیرونی بارگذاری
     کند یا داده نشت دهد، و position: fixed / z-index مجاز نیست (پوشاندن صفحه). */
  const CSS_OK = /^(--[a-z0-9-]+|color|background|background-color|border-color|box-shadow|fill|stroke|opacity|width|height|min-width|max-width|min-height|max-height|margin|margin-(top|bottom|left|right|inline-start|inline-end)|padding|padding-(top|bottom|left|right|inline-start|inline-end)|padding-inline-start|font-size|font-weight|line-height|text-align|text-decoration|white-space|justify-content|align-items|flex|flex-direction|gap|display|cursor|overflow|top|left|right|bottom|position)$/;
  const applyCss = (el) => {
    const raw = el.getAttribute('data-css');
    el.removeAttribute('data-css');
    if (!raw) return;
    raw.split(';').forEach((d) => {
      const i = d.indexOf(':'); if (i < 1) return;
      const prop = d.slice(0, i).trim().toLowerCase(), val = d.slice(i + 1).trim();
      if (!CSS_OK.test(prop) || !val || val.length > 200 || /url|image|expression|attr\(|[\\<>{};@]/i.test(val)) return;
      if (prop === 'position' && !/^(relative|absolute|static)$/.test(val)) return;
      el.style.setProperty(prop, val);
    });
  };
  TK.applyCss = (root = document) => {
    if (root.nodeType === 1 && root.hasAttribute('data-css')) applyCss(root);
    if (root.querySelectorAll) root.querySelectorAll('[data-css]').forEach(applyCss);
  };
  TK.applyCss();
  new MutationObserver((list) => list.forEach((m) => {
    if (m.type === 'attributes') { if (m.target.hasAttribute('data-css')) applyCss(m.target); return; }
    m.addedNodes.forEach((n) => { if (n.nodeType === 1) TK.applyCss(n); });
  })).observe(document.documentElement, { childList: true, subtree: true, attributes: true, attributeFilter: ['data-css'] });

  TK.esc = (s) => String(s ?? '').replace(/[&<>"']/g, (c) => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  TK.fa = (n) => String(n).replace(/\d/g, (d) => '۰۱۲۳۴۵۶۷۸۹'[d]);
  TK.boot = () => { try { return JSON.parse(TK.qs('#boot')?.textContent || '{}') || {}; } catch { return {}; } };
  TK.on = (ev, sel, fn) => document.addEventListener(ev, (e) => { const t = e.target.closest?.(sel); if (t) fn(e, t); });
  TK.debounce = (fn, ms = 300) => { let t; return (...a) => { clearTimeout(t); t = setTimeout(() => fn(...a), ms); }; };
  // متن placeholder فیلدها که ادمین در «محتوا ← Placeholder» ویرایش کرده (boot.ph فقط ویرایش‌شده‌ها را دارد)
  TK.ph = (id, def) => { const m = TK.boot().ph; return (m && typeof m[id] === 'string') ? m[id] : def; };
  TK.initial = (n) => (String(n || '').trim()[0] || '؟');

  /* ───── HTTP ───── */
  TK.http = async (url, { method = 'GET', data = null, form = null, signal = undefined } = {}) => {
    const headers = { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json', 'X-CSRF-Token': TK.csrf };
    const opt = { method, headers, credentials: 'same-origin', signal };
    if (form) opt.body = form;
    else if (data && method !== 'GET') {
      const fd = new FormData();
      Object.entries(data).forEach(([k, v]) => (Array.isArray(v) ? v.forEach((x) => fd.append(k + '[]', x)) : v !== undefined && v !== null && fd.append(k, v)));
      opt.body = fd;
    }
    const full = url.startsWith('http') || url.startsWith(TK.base + '/') ? url : TK.url(url);
    // v7.8: درخواستی که فایل دارد با XHR فرستاده می‌شود تا پنجره‌ی پیشرفت آپلود (درصد + لغو) نمایش داده شود
    const files = opt.body instanceof FormData ? [...opt.body.values()].filter((v) => v instanceof File && v.size > 0) : [];
    let res;
    if (files.length) {
      const up = await TK.upload(full, opt, files);
      if (up.aborted) return { status: 'error', message: 'آپلود لغو شد.', aborted: true };
      if (up.error) return { status: 'error', message: 'ارتباط با سرور برقرار نشد.' };
      res = up;
    } else {
      try { res = await fetch(full, opt); }
      catch { return signal?.aborted ? { status: 'aborted', aborted: true } : { status: 'error', message: 'ارتباط با سرور برقرار نشد.' }; }
    }
    let json = null;
    try { json = await res.json(); } catch { json = { status: 'error', message: 'پاسخ نامعتبر از سرور (' + res.status + ')' }; }
    if (res.status === 419) { TK.toast(json.message || 'نشست منقضی شد؛ صفحه رفرش می‌شود.', 'warning'); setTimeout(() => location.reload(), 1400); }
    // پنجره‌ی ورود به پنل کاربر بسته شده (پایان زمان، بستن از پنل مدیر، …): صفحه‌ی توضیح سرور نمایش داده می‌شود
    if (json.code === 'IMPERSONATION_ENDED') { TK.toast(json.message || 'این پنجره بسته شده است.', 'warning', 6000); setTimeout(() => location.reload(), 1500); return json; }
    if (res.status === 401) { location.href = TK.url(json.error_code === 'REAUTH_REQUIRED' || json.code === 'REAUTH_REQUIRED' ? '/reauth' : '/login'); }
    json._http = res.status;
    return json;
  };
  /** آپلود با پنجره‌ی پیشرفت (درصد، حجم، دکمه‌ی لغو)؛ خروجی شبیه Response: {status, json()} یا {aborted} / {error} */
  TK.upload = (url, opt, files) => new Promise((resolve) => {
    const total = files.reduce((n, f) => n + f.size, 0);
    const mb = (b) => TK.fa((b / 1048576).toFixed(b < 10485760 ? 1 : 0)) + ' مگابایت';
    const box = document.createElement('div');
    box.className = 'up-pop'; box.setAttribute('role', 'dialog'); box.setAttribute('aria-modal', 'false'); box.setAttribute('aria-labelledby', 'up-pop-t');
    box.innerHTML = `<div class="up-pop-in"><div class="up-pop-h"><i class="fa-solid fa-cloud-arrow-up" aria-hidden="true"></i><b id="up-pop-t">در حال آپلود ${files.length > 1 ? TK.fa(files.length) + ' فایل' : 'فایل'}</b><span class="up-pop-pc" aria-live="polite">۰٪</span></div>
      <div class="up-pop-name">${TK.esc(files.length > 1 ? files.map((f) => f.name).slice(0, 3).join('، ') + (files.length > 3 ? ' و …' : '') : files[0].name)}</div>
      <div class="up-pop-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0"><div></div></div>
      <div class="up-pop-f"><span class="up-pop-sz">۰ از ${mb(total)}</span><button type="button" class="btn btn-sm up-pop-x"><i class="fa-solid fa-xmark" aria-hidden="true"></i> لغو آپلود</button></div></div>`;
    document.body.appendChild(box);
    const bar = box.querySelector('.up-pop-bar'), fill = bar.firstElementChild, pc = box.querySelector('.up-pop-pc'), sz = box.querySelector('.up-pop-sz');
    const done = (v) => { box.classList.add('out'); setTimeout(() => box.remove(), 220); resolve(v); };
    const xhr = new XMLHttpRequest();
    xhr.open(opt.method || 'POST', url, true);
    Object.entries(opt.headers || {}).forEach(([k, v]) => xhr.setRequestHeader(k, v));
    xhr.withCredentials = true;
    xhr.upload.onprogress = (e) => {
      if (!e.lengthComputable) return;
      const p = Math.min(100, Math.round((e.loaded / e.total) * 100));
      fill.style.width = p + '%'; bar.setAttribute('aria-valuenow', String(p)); pc.textContent = TK.fa(p) + '٪';
      sz.textContent = mb(Math.min(total, (e.loaded / e.total) * total)) + ' از ' + mb(total);
      if (p >= 100) { box.querySelector('#up-pop-t').textContent = 'در حال ذخیره…'; box.querySelector('.up-pop-x').disabled = true; }
    };
    xhr.onload = () => done({ status: xhr.status, json: async () => JSON.parse(xhr.responseText) });
    xhr.onerror = () => done({ error: true });
    xhr.onabort = () => done({ aborted: true });
    box.querySelector('.up-pop-x').addEventListener('click', () => xhr.abort());
    xhr.send(opt.body);
  });
  TK.get = (url, params = {}, options = {}) => { const q = new URLSearchParams(params).toString(); return TK.http(url + (q ? (url.includes('?') ? '&' : '?') + q : ''), options); };
  TK.post = (url, data) => TK.http(url, { method: 'POST', data });
  TK.ok = (r) => r && (r.status === 'success' || r.success === true);

  /* ───── Toast ───── */
  // متن خطاهایی که ادمین در «محتوا ← خطاها» ویرایش کرده ({name} = مقدار متغیر پیام اصلی)
  const errRules = (TK.boot().errs || []).map(([def, txt]) => {
    const vars = [...def.matchAll(/\{([a-z]+)\}/g)].map((m) => m[1]);
    const re = vars.length ? new RegExp('^' + def.split(/(\{[a-z]+\})/).map((p) => (/^\{[a-z]+\}$/.test(p) ? '(.+?)' : p.replace(/[.*+?^${}()|[\]\\]/g, '\\$&'))).join('') + '$', 's') : null;
    return { def, txt, re, vars };
  });
  TK.errText = (msg) => {
    for (const r of errRules) {
      if (!r.re) { if (msg === r.def) return r.txt; continue; }
      const m = String(msg).match(r.re);
      if (m) return r.vars.reduce((t, v, i) => t.split('{' + v + '}').join(m[i + 1]), r.txt);
    }
    return msg;
  };
  TK.toast = (msg, type = 'success', ms = 4200, { action } = {}) => {
    if (!msg) return;
    if (type === 'error' || type === 'warning') msg = TK.errText(String(msg));
    let box = TK.qs('.toasts');
    if (!box) { box = document.createElement('div'); box.className = 'toasts'; document.body.appendChild(box); }
    const icon = { success: 'fa-circle-check', error: 'fa-circle-xmark', warning: 'fa-triangle-exclamation', info: 'fa-circle-info' }[type] || 'fa-circle-info';
    const el = document.createElement('div');
    el.className = 'toast ' + type;
    el.innerHTML = `<i class="fa-solid ${icon}"></i><div>${TK.esc(msg)}</div>`;
    // دکمه‌ی اقدام داخل پیام (مثلاً «بازگردانی» بعد از انجام شدن تسک)
    if (action) {
      const b = document.createElement('button'); b.type = 'button'; b.className = 'toast-act'; b.textContent = action.label;
      b.addEventListener('click', () => { el.remove(); action.onClick(); }, { once: true });
      el.appendChild(b);
    }
    box.appendChild(el);
    setTimeout(() => { el.style.opacity = '0'; el.style.transition = '.3s'; setTimeout(() => el.remove(), 300); }, ms);
    return el;
  };

  /* ───── Modal ───── */
  TK.modal = {
    open(id) {
      const m = typeof id === 'string' ? document.getElementById(id) : id; if (!m) return;
      m.classList.add('open'); document.body.style.overflow = 'hidden'; m.querySelector('[autofocus],input:not([type=hidden]),textarea')?.focus({ preventScroll: true }); m.dispatchEvent(new CustomEvent('tk:open'));
      if (m.hasAttribute('data-guard')) setTimeout(() => { m._snap = TK.modal.snap(m); }, 80);   // حالت اولیه‌ی فرم (بعد از پر شدن خودکار)
    },
    /** امضای مقادیر فرم‌های داخل پنجره (برای تشخیص تغییر ذخیره‌نشده) */
    snap(m) { const p = []; TK.qsa('form', m).forEach((f) => { for (const [k, v] of new FormData(f)) p.push(k + '=' + (v instanceof File ? v.name : v)); }); return p.join('&'); },
    /** بستن به‌دست کاربر (Esc، کلیک بیرون، انصراف): پنجره‌ی data-guard با تغییر ذخیره‌نشده اول تأیید می‌گیرد */
    async tryClose(m) {
      if (m._beforeClose && await m._beforeClose() === false) return;
      if (m.hasAttribute('data-guard') && m._snap !== undefined && TK.modal.snap(m) !== m._snap) {
        if (!(await TK.confirm('تغییرات ذخیره نشده‌اند؛ پنجره بسته شود؟', { okText: 'بستن بدون ذخیره' }))) return;
        m.dispatchEvent(new CustomEvent('tk:discard'));
      }
      TK.modal.close(m);
    },
    close(id) { const m = typeof id === 'string' ? document.getElementById(id) : id; if (!m) return; m.classList.remove('open'); if (!TK.qs('.modal.open')) document.body.style.overflow = ''; m.dispatchEvent(new CustomEvent('tk:close')); },
  };
  TK.confirm = (message, { okText = 'تأیید', danger = true } = {}) => new Promise((resolve) => {
    const m = document.getElementById('tk-confirm');
    if (!m) return resolve(window.confirm(message));
    m.querySelector('[data-msg]').textContent = message;
    const ok = m.querySelector('[data-ok]'); ok.textContent = okText; ok.className = 'btn ' + (danger ? 'btn-danger' : 'btn-primary');
    const closed = () => done(false);
    const done = (v) => {
      m.removeEventListener('tk:close', closed);
      if (m.classList.contains('open')) TK.modal.close(m);
      ok.onclick = null; cancel.onclick = null; resolve(v);
    };
    const cancel = m.querySelector('[data-cancel]');
    ok.onclick = () => done(true); cancel.onclick = () => done(false);
    m.addEventListener('tk:close', closed);
    TK.modal.open(m);
  });

  // پنجره‌ی پرسیدن یک متن کوتاه (مثلاً علت برگرداندن تسک برای اصلاح)؛ انصراف = null
  TK.prompt = (message, { title = 'توضیح', okText = 'تأیید', multiline = false, value = '', password = false, choices = null, selected = '', required = false } = {}) => new Promise((resolve) => {
    let m = document.getElementById('tk-prompt');
    if (!m) {
      m = document.createElement('div'); m.className = 'modal'; m.id = 'tk-prompt';
      m.innerHTML = '<div class="modal-box sm"><form><div class="modal-head"><h3 data-title></h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-cancel aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>'
        + '<div class="modal-body"><div class="field"><label data-msg></label><div data-in></div></div></div>'
        + '<div class="modal-foot"><button type="button" class="btn" data-cancel>انصراف</button><button class="btn btn-primary" data-ok></button></div></form></div>';
      document.body.appendChild(m);
    }
    m.querySelector('[data-title]').textContent = title; m.querySelector('[data-msg]').textContent = message; m.querySelector('[data-ok]').textContent = okText;
    m.querySelector('[data-in]').innerHTML = multiline ? '<textarea class="input" rows="3" maxlength="255"></textarea>'
      : password ? '<input class="input ltr" type="password" maxlength="255" autocomplete="current-password" required>' : '<input class="input" maxlength="255">';
    const inp = m.querySelector('[data-in] .input'); inp.value = value; inp.required = required || password;if(choices){inp.setAttribute('aria-label','علت برگشت');inp.placeholder=TK.ph('board_rework','مثلاً: خروجی با طرح نهایی یکی نیست / تست‌ها کامل نشده');}
    if(choices){const label=document.createElement('label');label.textContent='ستون مقصد در کانبان';label.htmlFor='tk-prompt-target';const select=document.createElement('select');select.className='input';select.id='tk-prompt-target';select.required=true;for(const c of choices){const o=document.createElement('option');o.value=c.key;o.textContent=c.label;select.appendChild(o);}if(choices.some(c=>c.key===selected))select.value=selected;m.querySelector('[data-in]').prepend(label,select);}

    const form = m.querySelector('form');
    let settled = false;
    const done = (v) => { if (settled) return; settled = true; form.onsubmit = null; TK.modal.close(m); resolve(v); };
    form.onsubmit = (e) => { e.preventDefault(); done(choices ? {reason:inp.value.trim(),return_to:m.querySelector('select').value} : password ? inp.value : inp.value.trim()); };
    m.querySelectorAll('[data-cancel]').forEach((b) => { b.onclick = () => done(null); });
    m.addEventListener('tk:close', () => done(null), { once: true });
    TK.modal.open(m); setTimeout(() => inp.focus(), 50);
  });

  // همهٔ نقاط برگشت از یک انتخاب‌گر مقصد و علت استفاده می‌کنند.
  TK.returnTaskPrompt = async (taskOrId, selected = '') => {
    let task=taskOrId;
    if(typeof taskOrId==='string'){const r=await TK.get('/tasks/'+encodeURIComponent(taskOrId));if(!TK.ok(r)){TK.toast(r?.message||'خطا','error');return null;}task=r.task;}
    const choices=task?.board?.return_targets||[];
    if(!choices.length)return null;
    return TK.prompt('دلیل برگشت برای اصلاح را بنویسید؛ تسک به ستون انتخابی برمی‌گردد.',{title:'برگشت به کانبان',okText:'برگرداندن تسک',multiline:true,required:true,choices,selected});
  };

  /**
   * ورود مدیر به پنل کاربر در تب جدید (v5.1): نشست و تب پنل مدیر دست نمی‌خورد.
   * اگر مرورگر باز کردن تب را مسدود کند، پیام با دکمه‌ی «باز کردن پنل» نمایش داده می‌شود.
   */
  TK.impersonate = async (uid, to = '') => {
    const r = await TK.post('/admin/users/' + encodeURIComponent(uid) + '/impersonate', { to });
    if (!TK.ok(r) || !r.open) { TK.toast((r && r.message) || 'خطا', 'error'); return null; }
    const w = window.open(r.open, '_blank');
    if (w) { try { w.opener = null; } catch { /* */ } TK.toast(r.message, 'success'); }
    else TK.toast('مرورگر باز کردن تب جدید را مسدود کرد.', 'warning', 12000, { action: { label: 'باز کردن پنل', onClick: () => { const x = window.open(r.open, '_blank'); if (x) x.opener = null; } } });
    document.dispatchEvent(new CustomEvent('tk:impersonated'));
    return r;
  };
  TK.on('click', '[data-impersonate]', (e, b) => { e.preventDefault(); TK.impersonate(b.dataset.impersonate, b.dataset.to || ''); });
  // «پایان و بستن این پنجره» در نوار بالای پنل کاربر
  TK.on('submit', 'form[data-imp-exit]', async (e, f) => {
    e.preventDefault();
    const r = await TK.post(f.getAttribute('action'));
    if (r && r.close) { window.close(); setTimeout(() => { location.href = r.redirect; }, 300); }
  });

  // پنجره‌ی توضیح ساده (مثلاً دلیل قفل بودن تغییر وضعیت تسک)؛ عنصرش در صورت نبود (بعد از جابه‌جایی صفحه) ساخته می‌شود
  TK.info = (message, { title = 'توضیح', icon = 'fa-circle-info' } = {}) => {
    let m = document.getElementById('tk-info');
    if (!m) {
      m = document.createElement('div');
      m.className = 'modal'; m.id = 'tk-info';
      m.innerHTML = '<div class="modal-box sm"><div class="modal-body center"><div class="info-ico"><i class="fa-solid"></i></div><h3 class="mt-1" data-title></h3><p class="dc-7b4ece muted" data-msg></p><button type="button" class="btn btn-primary mt-1" data-close>متوجه شدم</button></div></div>';
      document.body.appendChild(m);
    }
    m.querySelector('.info-ico i').className = 'fa-solid ' + icon;
    m.querySelector('[data-title]').textContent = title;
    m.querySelector('[data-msg]').textContent = message;
    TK.modal.open(m);
  };
  TK.on('click', '[data-lock-reason]', (e, t) => { e.preventDefault(); e.stopPropagation(); TK.info(t.dataset.lockReason, { title: t.dataset.lockTitle || 'چرا نمی‌توانید وضعیت را تغییر دهید؟', icon: 'fa-lock' }); });

  /* ───── Form helpers ───── */
  TK.fillForm = (form, data = {}) => {
    TK.qsa('[name]', form).forEach((el) => {
      const n = el.name.replace(/\[\]$/, '');
      if (!(n in data)) return;
      const v = data[n];
      if (el.type === 'checkbox') { el.checked = Array.isArray(v) ? v.includes(el.value) : !!Number(v) || v === true; }
      else if (el.type === 'radio') el.checked = String(el.value) === String(v);
      else if (el.type !== 'file') el.value = v ?? '';
    });
  };
  TK.resetForm = (form) => { form.reset(); TK.qsa('input[type=hidden]:not([name=_csrf]):not([data-keep])', form).forEach((i) => (i.value = '')); };
  // انتخاب فایل با دکمه‌ی آیکونی (.file-pick) — v7.3: هر انتخاب تازه به فایل‌های قبلی اضافه می‌شود (نه جایگزین)،
  // هر فایل با × حذف می‌شود و سقف TK.MAX_FILES (۳۰) فایل است؛ فهرست کنار دکمه ([data-file-names]).
  TK.MAX_FILES = 30;
  const fileKey = (f) => f.name + '|' + f.size + '|' + f.lastModified;
  const setFiles = (inp, list) => { const dt = new DataTransfer(); list.forEach((f) => dt.items.add(f)); inp.files = dt.files; inp._acc = list; };
  const fileNames = (inp) => {
    const out = inp.closest('.file-pick-row')?.querySelector('[data-file-names]');
    const f = [...(inp.files || [])];
    inp.closest('.file-pick')?.classList.toggle('has-files', f.length > 0);
    if (!out) return;
    out.innerHTML = f.map((x, i) => `<span class="fp-chip" title="${TK.esc(x.name)}"><span class="fp-n">${TK.esc(x.name)}</span><button type="button" class="fp-rm" data-fp-rm="${i}" aria-label="حذف ${TK.esc(x.name)}">×</button></span>`).join('')
      + (f.length > 1 ? `<span class="fp-cnt">${TK.fa(f.length)} فایل</span>` : '');
  };
  TK.on('change', '.file-pick input[type=file]', (e, t) => {
    if (!t.hasAttribute('data-auto-upload') && typeof DataTransfer !== 'undefined') {
      const seen = new Set((t._acc || []).map(fileKey));
      let list = [...(t._acc || []), ...[...t.files].filter((f) => !seen.has(fileKey(f)))];
      if (list.length > TK.MAX_FILES) { TK.toast(`حداکثر ${TK.fa(TK.MAX_FILES)} فایل را می‌توانید یک‌جا پیوست کنید.`, 'warning'); list = list.slice(0, TK.MAX_FILES); }
      try { setFiles(t, list); } catch { /* مرورگر قدیمی: همان انتخاب آخر */ }
    } else if (t.files.length > TK.MAX_FILES) {
      TK.toast(`حداکثر ${TK.fa(TK.MAX_FILES)} فایل را می‌توانید یک‌جا پیوست کنید.`, 'warning');
      try { setFiles(t, [...t.files].slice(0, TK.MAX_FILES)); } catch { /* */ }
    }
    fileNames(t);
  });
  TK.on('click', '[data-fp-rm]', (e, b) => {
    e.preventDefault(); e.stopPropagation();
    const inp = b.closest('.file-pick-row')?.querySelector('.file-pick input[type=file]');
    if (!inp) return;
    const list = [...inp.files]; list.splice(Number(b.dataset.fpRm), 1);
    try { setFiles(inp, list); } catch { /* */ }
    fileNames(inp);
  });
  document.addEventListener('reset', (e) => setTimeout(() => TK.qsa('.file-pick input[type=file]', e.target).forEach((i) => { i._acc = []; fileNames(i); })), true);
  TK.busy = (btn, on) => {
    if (!btn) return;
    if (on) { btn.dataset.html = btn.innerHTML; btn.disabled = true; btn.innerHTML = '<span class="spin"></span>'; }
    else { btn.disabled = false; if (btn.dataset.html) btn.innerHTML = btn.dataset.html; }
  };
  TK.copy = async (text) => {
    try { await navigator.clipboard.writeText(text); }
    catch { const t = document.createElement('textarea'); t.value = text; document.body.appendChild(t); t.select(); document.execCommand('copy'); t.remove(); }
    TK.toast('کپی شد', 'success', 1600);
  };
  /* وضعیت تیک ردیف را بلافاصله از پاسخ سرور عوض می‌کند (v5.13.1)؛ تازه‌سازی زنده بعداً همان را از سرور می‌گذارد */
  TK.tickState = (t, d) => {
    if (!t || !d) return;
    const st = d.board_status;
    const done = d.is_completed === true || st === 'done';
    t.classList.toggle('on', done);
    t.classList.toggle('review', !done && st === 'review');
    t.closest('.item')?.classList.add('just-changed');
  };
  TK.after = (r, el) => {
    if (r && r.redirect) { setTimeout(() => TK.visit(r.redirect), 350); return; }
    const mode = el?.dataset.after || 'reload';
    if (mode === 'reload') TK.reload();                       // بدون مکث (v5.13.1)
    else if (mode.startsWith('redirect:')) setTimeout(() => TK.visit(TK.url(mode.slice(9))), 450);
  };

  /* ───── انتخابگر با لوگو/آواتار (جایگزین <select> برای کاربر و پروژه) ───── */
  TK.rselect = (host, { name, options, placeholder = 'انتخاب کنید', square = false }) => {   // eslint-disable-line prefer-const
    host.classList.add('rselect');
    host.innerHTML = `<input type="hidden" name="${TK.esc(name)}" value=""><button type="button" class="input rselect-btn"><span class="rselect-val"></span><i class="fa-solid fa-chevron-down xs faint"></i></button><div class="rselect-menu" role="listbox"></div>`;
    const inp = host.querySelector('input'), btn = host.querySelector('.rselect-btn'), val = host.querySelector('.rselect-val'), menu = host.querySelector('.rselect-menu');
    const av = (o) => `<span class="avatar sm ${square ? 'sq' : ''}">${o.img ? `<img loading="lazy" decoding="async" src="${TK.esc(o.img)}" alt="" loading="lazy">` : o.icon ? `<i class="fa-solid ${TK.esc(o.icon)}"></i>` : TK.esc(TK.initial(o.label))}</span>`;
    // گزینه‌ها: {value,label,img|icon} + اختیاری note (توضیح کوچک زیر نام)، disabled + hint (دلیل)، یا {group:'عنوان'} برای سرتیتر گروه
    // سرتیتر تاشو (v5.14): {group, fold:'کلید'} ← دکمه با فلش؛ گزینه‌های زیرش تا سرتیتر بعدی بسته‌اند مگر باز شود یا مقدار فعلی در آن باشد
    const open = new Set();
    const secOf = (v) => { let s = null; for (const o of options) { if (o.group !== undefined) s = o.fold || null; else if (String(o.value) === String(v)) return s; } return null; };
    const draw = () => {
      let sec = null, cur = null;
      const cnt = {};
      options.forEach((x) => { if (x.group !== undefined) cur = x.fold || null; else if (cur) cnt[cur] = (cnt[cur] || 0) + 1; });
      menu.innerHTML = options.length ? options.map((o) => {
        if (o.group !== undefined) {
          sec = o.fold || null;
          if (!sec) return `<div class="rselect-group">${TK.esc(o.group)}</div>`;
          const on = open.has(sec), n = cnt[sec] || 0;
          return `<button type="button" class="rselect-group rselect-fold" data-fold="${TK.esc(sec)}" aria-expanded="${on}"><span class="grow">${TK.esc(o.group)} <span class="faint">(${TK.fa(n)})</span></span><i class="fa-solid fa-chevron-down" aria-hidden="true"></i></button>`;
        }
        return `<div class="rselect-opt${o.disabled ? ' disabled' : ''}" role="option" data-v="${TK.esc(o.value)}"${o.disabled ? ' aria-disabled="true"' : ''}${sec && !open.has(sec) ? ' hidden' : ''}>${av(o)}<span class="truncate grow">${TK.esc(o.label)}${o.note ? `<small class="rselect-note">${TK.esc(o.note)}</small>` : ''}</span></div>`;
      }).join('')
        : '<div class="dc-daa164 faint small">موردی وجود ندارد</div>';
    };
    draw();
    const set = (v) => {
      v = v === null || v === undefined ? '' : String(v);
      inp.value = v;
      const sv = v ? secOf(v) : null;
      if (sv && !open.has(sv)) { open.add(sv); draw(); }
      const o = options.find((x) => x.group === undefined && String(x.value) === v);
      val.innerHTML = o ? `${av(o)}<span class="truncate">${TK.esc(o.label)}</span>` : `<span class="faint">${TK.esc(placeholder)}</span>`;
      TK.qsa('.rselect-opt', menu).forEach((el) => el.classList.toggle('active', el.dataset.v === v));
      host.classList.remove('invalid');
    };
    btn.addEventListener('click', (e) => { e.stopPropagation(); if (btn.disabled) return; TK.qsa('.rselect.open').forEach((x) => x !== host && x.classList.remove('open')); host.classList.toggle('open');
      // نزدیک پایین صفحه/کشو: منو رو به بالا باز شود
      if (host.classList.contains('open')) { const r = btn.getBoundingClientRect(), box = host.closest('.t-drawer, .modal-box')?.getBoundingClientRect(), bottom = Math.min(innerHeight, box ? box.bottom - 70 : innerHeight); host.classList.toggle('up', bottom - r.bottom < Math.min(250, menu.scrollHeight + 10) && r.top > bottom - r.bottom); } });
    menu.addEventListener('click', (e) => {
      const f = e.target.closest('[data-fold]');
      if (f) { e.stopPropagation(); const k = f.dataset.fold; open.has(k) ? open.delete(k) : open.add(k); draw(); TK.qsa('.rselect-opt', menu).forEach((el) => el.classList.toggle('active', el.dataset.v === inp.value)); return; }
      const o = e.target.closest('.rselect-opt'); if (!o) return;
      if (o.classList.contains('disabled')) { const d = options.find((x) => String(x.value) === o.dataset.v); if (d?.hint) TK.info(d.hint, { title: d.label, icon: 'fa-lock' }); return; }
      set(o.dataset.v); host.classList.remove('open'); inp.dispatchEvent(new Event('change', { bubbles: true }));
    });
    document.addEventListener('click', (e) => { if (!host.contains(e.target)) host.classList.remove('open'); });
    set('');
    return { input: inp, host, set, get: () => inp.value, option: (v) => options.find((x) => x.group === undefined && String(x.value) === String(v)) || null,
      setOptions(list) { const cur = inp.value; options = list; open.clear(); draw(); set(options.some((x) => x.group === undefined && String(x.value) === cur && !x.disabled) ? cur : ''); },
      disable(off) { host.classList.toggle('disabled', !!off); btn.disabled = !!off; inp.disabled = !!off; }, invalid() { host.classList.add('invalid'); } };
  };

  /*
   * <select data-logo-select>: همان select (با name/data-f/data-autosubmit) پنهان می‌ماند و یک انتخابگر با لوگو جایش نمایش داده می‌شود؛
   * لوگوی هر گزینه از data-img و گزینه‌ی بدون مقدار («همه») با آیکون. تغییر روی select اصلی اعمال و رویداد change آن صدا زده می‌شود.
   */
  TK.logoSelects = (root = document) => TK.qsa('select[data-logo-select]:not([data-logo-ready])', root).forEach((sel) => {
    sel.dataset.logoReady = '1';
    const host = document.createElement('div');
    sel.after(host); sel.hidden = true;
    const options = [...sel.options].map((o) => ({ value: o.value, label: o.textContent.trim(), img: o.dataset.img || '', icon: o.value === '' ? 'fa-layer-group' : '' }));
    const rs = TK.rselect(host, { name: '', options, placeholder: options[0]?.label || '', square: true });
    rs.input.removeAttribute('name');
    rs.set(sel.value);
    rs.input.addEventListener('change', () => { sel.value = rs.get(); sel.dispatchEvent(new Event('change', { bubbles: true })); });
    sel.addEventListener('tk:sync', () => rs.set(sel.value));        // مقدار select با کد عوض شد (مثلاً «حذف همه»ی فیلترها)
  });
  document.addEventListener('tk:ready', () => TK.logoSelects());
  document.addEventListener('tk:live', () => TK.logoSelects());

  /* ───── Global delegated behaviours ───── */
  TK.on('click', '[data-modal]', (e, t) => { e.preventDefault(); TK.modal.open(t.dataset.modal); });
  TK.on('click', '[data-close]', (e, t) => { e.preventDefault(); TK.modal.tryClose(t.closest('.modal')); });
  TK.on('mousedown', '.modal', (e, t) => { if (e.target === t) TK.modal.tryClose(t); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') { const m = TK.qsa('.modal.open').pop(); if (m) TK.modal.tryClose(m); TK.qsa('.dropdown.open,.qa.open').forEach((d) => d.classList.remove('open')); } });
  TK.on('change', '[data-autosubmit]', (e, t) => (t.form.requestSubmit ? t.form.requestSubmit() : t.form.submit()));
  TK.on('click', '[data-copy]', (e, t) => TK.copy(t.dataset.copy));
  TK.on('click', '[data-copy-target]', (e, t) => TK.copy(TK.qs(t.dataset.copyTarget)?.innerText || ''));
  TK.on('click', '.dropdown > [data-toggle]', (e, t) => { e.stopPropagation(); const d = t.parentElement; const was = d.classList.contains('open'); TK.qsa('.dropdown.open').forEach((x) => x.classList.remove('open')); if (!was) d.classList.add('open'); });
  document.addEventListener('click', (e) => { if (!e.target.closest('.dropdown')) TK.qsa('.dropdown.open').forEach((d) => d.classList.remove('open')); if (!e.target.closest('.qa')) TK.qs('.qa')?.classList.remove('open'); });
  // دسترس‌پذیری: دکمه‌های فقط‌آیکون نام بگیرند (از title)، دکمه‌ی بستن پنجره «بستن»
  const a11y = () => {
    TK.qsa('[data-close]:not([aria-label]):not([title])').forEach((b) => { if (!b.textContent.trim()) { b.setAttribute('aria-label', 'بستن'); b.title = 'بستن'; } });
    TK.qsa('.btn-icon[title]:not([aria-label]), a.btn[title]:not([aria-label])').forEach((b) => { if (!b.textContent.trim()) b.setAttribute('aria-label', b.title); });
    // برچسب فرم ← فیلد: هر .field که یک برچسب بدون for و یک فیلد اصلی دارد، با id/for به هم وصل شوند (کلیک روی برچسب و صفحه‌خوان)
    TK.qsa('.field > label:not([for])').forEach((l) => {
      const f = l.parentElement.querySelectorAll('input:not([type=hidden]):not([type=checkbox]):not([type=radio]), select, textarea');
      if (f.length !== 1 || l.contains(f[0])) return;
      if (!f[0].id) f[0].id = 'f-' + Math.random().toString(36).slice(2, 9);
      l.htmlFor = f[0].id;
    });
    // فیلدهای جستجو و فیلدهای بی‌برچسب: نام از placeholder
    TK.qsa('input:not([type=hidden]):not([aria-label]), textarea:not([aria-label])').forEach((i) => {
      if (i.placeholder && !(i.id && document.querySelector(`label[for="${CSS.escape(i.id)}"]`)) && !i.closest('label')) i.setAttribute('aria-label', i.placeholder);
    });
  };
  a11y(); document.addEventListener('tk:ready', a11y); document.addEventListener('tk:live', a11y);

  // پیام‌های اعتبارسنجی مرورگر به فارسی (به‌جای «Please fill out this field» در مرورگر انگلیسی)
  document.addEventListener('invalid', (e) => {
    const el = e.target, v = el.validity; if (!v || !el.setCustomValidity) return;
    el.setCustomValidity('');
    const f = TK.fa;
    const msg = v.valueMissing ? (el.type === 'checkbox' ? 'برای ادامه این گزینه را علامت بزنید.' : el.tagName === 'SELECT' || el.type === 'file' ? 'یک گزینه را انتخاب کنید.' : 'این فیلد را پر کنید.')
      : v.typeMismatch ? (el.type === 'email' ? 'ایمیل معتبر وارد کنید (مثل name@example.com).' : el.type === 'url' ? 'آدرس معتبر وارد کنید (با http:// یا https://).' : 'مقدار واردشده معتبر نیست.')
      : v.tooShort ? `حداقل ${f(el.minLength)} نویسه وارد کنید (الان ${f(el.value.length)}).`
      : v.tooLong ? `حداکثر ${f(el.maxLength)} نویسه مجاز است.`
      : v.rangeUnderflow ? `مقدار باید حداقل ${f(el.min)} باشد.`
      : v.rangeOverflow ? `مقدار باید حداکثر ${f(el.max)} باشد.`
      : v.stepMismatch ? 'مقدار واردشده مجاز نیست.'
      : v.patternMismatch ? (el.title || 'قالب واردشده درست نیست.')
      : v.badInput ? 'مقدار واردشده معتبر نیست.' : '';
    if (msg) el.setCustomValidity(msg);
  }, true);
  document.addEventListener('input', (e) => { if (e.target.setCustomValidity && e.target.validity?.customError) e.target.setCustomValidity(''); }, true);
  document.addEventListener('change', (e) => { if (e.target.setCustomValidity && e.target.validity?.customError) e.target.setCustomValidity(''); }, true);

  // موبایل: دکمه‌ی شناور هنگام اسکرول به پایین کنار می‌رود تا روی کارت‌ها نیفتد؛ با اسکرول به بالا برمی‌گردد
  let qaY = window.scrollY;
  window.addEventListener('scroll', () => {
    const qa = TK.qs('.qa'), y = window.scrollY; if (!qa) return;
    if (Math.abs(y - qaY) < 8) return;
    qa.classList.toggle('qa-hide', window.innerWidth <= 640 && y > qaY && y > 80);
    qaY = y;
  }, { passive: true });
  /* ───── سایدبار v5.8 (partials/sidebar.php): موبایل off-canvas، پاپ‌آپ زیرمنو، هایلایت متحرک، حالت rail + tooltip، پالت Ctrl/⌘+K ─────
     همه با delegation روی document (سایدبار در هر جابه‌جایی نرم صفحه دوباره ساخته می‌شود) */
  const sbMobile = window.matchMedia('(max-width: 960px)');
  const sbReduced = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const sbStore = { get(k) { try { return localStorage.getItem(k); } catch { return null; } }, set(k, v) { try { localStorage.setItem(k, v); } catch { /* حالت خصوصی */ } } };
  const sbSide = (open) => {
    const sb = TK.qs('#sidebar'); if (!sb) return;
    sb.classList.toggle('open', open); TK.qs('.overlay')?.classList.toggle('show', open);
    TK.qsa('[data-sidebar]').forEach((b) => b.setAttribute('aria-expanded', String(open)));
    if (!open) sbPopClose(false);
  };
  TK.on('click', '[data-sidebar]', () => sbSide(!TK.qs('#sidebar')?.classList.contains('open')));
  TK.on('click', '.overlay', () => sbSide(false));

  // پاپ‌آپ زیرمنو: هر بار یکی؛ موقعیت کنار سایدبار، فلش (--ay) دقیقاً روبه‌روی دکمه
  let sbPop = null, sbPopBtn = null;
  const sbPlace = () => {
    if (!sbPop || !sbPopBtn) return;
    const side = TK.qs('#sidebar').getBoundingClientRect(), r = sbPopBtn.getBoundingClientRect(), h = sbPop.offsetHeight;
    const mid = r.top + r.height / 2;
    const top = Math.max(12, Math.min(mid - 34, window.innerHeight - h - 12));
    sbPop.style.setProperty('--pop-top', top + 'px');
    if (!sbMobile.matches) sbPop.style.setProperty('--pop-right', (window.innerWidth - side.left + 12) + 'px');
    sbPop.style.setProperty('--ay', Math.max(18, Math.min(mid - top, h - 18)) + 'px');
  };
  const sbPopItems = () => TK.qsa('.sb-pop-a:not(.is-soon), .sb-subgroup > summary', sbPop).filter((x) => x.getClientRects().length);
  function sbPopClose(focusBack = true) {
    if (!sbPop) return;
    sbPop.hidden = true; sbPopBtn?.setAttribute('aria-expanded', 'false');
    const b = sbPopBtn; sbPop = null; sbPopBtn = null;
    if (focusBack && b) b.focus();
  }
  const sbPopOpen = (btn) => {
    const pop = document.getElementById(btn.getAttribute('aria-controls')); if (!pop) return;
    sbTipHide(); sbPopClose(false);
    sbPop = pop; sbPopBtn = btn; pop.hidden = false; btn.setAttribute('aria-expanded', 'true');
    sbPlace();
    const items = sbPopItems();
    (items.find((a) => a.getAttribute('aria-current') === 'page') || items[0] || TK.qs('.sb-pop-x', pop))?.focus({ preventScroll: true });
  };
  TK.on('click', '.sb-it[aria-controls]', (e, btn) => { e.stopPropagation(); if (sbPopBtn === btn) sbPopClose(); else sbPopOpen(btn); });
  TK.on('click', '.sb-pop-x', () => sbPopClose());
  document.addEventListener('toggle', (e) => { if (e.target.matches?.('.sb-subgroup')) sbPlace(); }, true);
  TK.on('click', '.sb-pop-a', () => { sbPopClose(false); if (sbMobile.matches) sbSide(false); });
  document.addEventListener('pointerdown', (e) => { if (sbPop && !e.target.closest('.sb-pop, .sb-it[aria-controls]')) sbPopClose(false); });
  document.addEventListener('keydown', (e) => {
    if (!sbPop || !sbPop.contains(document.activeElement)) return;
    const items = sbPopItems(), i = items.indexOf(document.activeElement);
    if (e.key === 'Escape') { e.preventDefault(); e.stopPropagation(); sbPopClose(); return; }
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); const n = items.length; if (n) items[((i < 0 ? -1 : i) + (e.key === 'ArrowDown' ? 1 : -1) + n) % n].focus(); return; }
    if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); items[e.key === 'Home' ? 0 : items.length - 1]?.focus(); return; }
    if (e.key === 'Tab') {
      const all = TK.qsa('a, button, summary', sbPop).filter((x) => x.getClientRects().length), first = all[0], last = all[all.length - 1];
      if ((!e.shiftKey && document.activeElement === last) || (e.shiftKey && document.activeElement === first)) { e.preventDefault(); sbPopClose(); }
    }
  }, true);
  window.addEventListener('resize', () => { sbPlace(); sbTipHide(); }, { passive: true });
  const sbBind = () => {
    const nav = TK.qs('.sb-nav'); if (!nav) return;
    nav.addEventListener('scroll', () => { sbPopClose(false); sbTipHide(); }, { passive: true });
    // هایلایت متحرک: offsetTop/offsetHeight خود li
    const hl = TK.qs('.sb-hl', nav), list = TK.qs('.sb-list', nav); if (!hl || !list) return;
    const move = (li) => { hl.style.setProperty('transform', 'translateY(' + li.offsetTop + 'px)'); hl.style.setProperty('height', li.offsetHeight + 'px'); hl.classList.add('on'); };
    list.addEventListener('pointerenter', (e) => { const li = e.target.closest?.('.sb-list > li'); if (li) move(li); }, true);
    list.addEventListener('focusin', (e) => { const li = e.target.closest('.sb-list > li'); if (li) move(li); });
    list.addEventListener('pointerleave', () => { if (!list.contains(document.activeElement)) hl.classList.remove('on'); });
    list.addEventListener('focusout', (e) => { if (!list.contains(e.relatedTarget) && !list.matches(':hover')) hl.classList.remove('on'); });
    sbRailSync();
    sbFit();
  };
  // v7.18: مثل ساختار قبلی (v5.8) هر گروه یک دکمه‌ی عنوان است که با کلیک زیرمنوی خود را در پاپ‌آپ باز/بسته می‌کند (li.sb-grp.is-folded)؛
  // سایدبار هرگز اسکرول داخلی ندارد: اگر باز هم جا نشد، چگالی فشرده (sb-dense). هیچ آیتمی حذف نمی‌شود.
  function sbFit() {
    const nav = TK.qs('#sidebar .sb-nav'); if (!nav) return;
    TK.qsa('[data-sb-grp]', nav).forEach((g) => g.classList.add('is-folded'));
    nav.classList.remove('sb-dense');
    if (nav.scrollHeight > nav.clientHeight + 1) nav.classList.add('sb-dense');
  }
  let sbFitT = 0;
  window.addEventListener('resize', () => { clearTimeout(sbFitT); sbFitT = setTimeout(sbFit, 80); }, { passive: true });
  document.fonts?.ready?.then(() => sbFit());

  // حالت rail (فقط دسکتاپ؛ کلاس پیش از رندر با assets/js/rail.js)
  const sbRail = () => document.documentElement.classList.contains('sb-rail') && !sbMobile.matches;
  function sbRailSync() {
    const on = document.documentElement.classList.contains('sb-rail');
    TK.qsa('.sb-rail-btn').forEach((b) => {
      b.setAttribute('aria-pressed', String(on)); b.setAttribute('aria-label', on ? 'باز کردن کامل منو' : 'جمع کردن منو');
      const i = b.querySelector('i'); if (i) { i.classList.toggle('fa-angles-right', !on); i.classList.toggle('fa-angles-left', on); }
    });
  }
  // v7.8: جمع/باز شدن نرم: اول نوشته‌ها محو می‌شوند، بعد عرض سایدبار و فاصله‌ی محتوا با انیمیشن عوض می‌شود، در آخر نوشته‌ها پدیدار می‌شوند
  let sbAnimT = 0;
  const sbRailToggle = () => {
    const html = document.documentElement, on = !html.classList.contains('sb-rail');
    sbStore.set('tk.sb.rail', on ? '1' : '0'); sbPopClose(false); sbTipHide();
    const reduce = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (reduce || sbMobile.matches) { html.classList.toggle('sb-rail', on); sbRailSync(); sbFit(); return; }
    clearTimeout(sbAnimT);
    html.classList.add('sb-anim', 'sb-fade');
    sbAnimT = setTimeout(() => {
      html.classList.toggle('sb-rail', on); sbRailSync(); sbFit();
      sbAnimT = setTimeout(() => { html.classList.remove('sb-fade'); sbAnimT = setTimeout(() => html.classList.remove('sb-anim'), 200); }, 280);
    }, on ? 140 : 0);
  };
  TK.on('click', '.sb-rail-btn', sbRailToggle);
  // tooltip در حالت rail
  let sbTipEl = null;
  function sbTipHide() { const t = TK.qs('#sb-tooltip'); if (t) t.hidden = true; if (sbTipEl) { sbTipEl.removeAttribute('aria-describedby'); sbTipEl = null; } }
  const sbTipShow = (el) => {
    if (!sbRail() || el === sbPopBtn) return;
    const t = TK.qs('#sb-tooltip'); if (!t) return;
    const txt = (el.querySelector('.sb-lbl')?.textContent || el.getAttribute('aria-label') || '').trim(); if (!txt) return;
    const r = el.getBoundingClientRect();
    t.textContent = txt; t.hidden = false;
    t.style.setProperty('--tt-right', (window.innerWidth - r.left + 10) + 'px');
    t.style.setProperty('--tt-top', (r.top + r.height / 2) + 'px');
    sbTipEl = el; el.setAttribute('aria-describedby', 'sb-tooltip');
  };
  const SB_TIP = '#sidebar .sb-it, #sidebar .sb-search, #sidebar .sb-rail-btn, #sidebar .sb-out, #sidebar .brand';
  document.addEventListener('pointerover', (e) => { const el = e.target.closest?.(SB_TIP); if (el && el !== sbTipEl) sbTipShow(el); else if (!el && sbTipEl) sbTipHide(); });
  document.addEventListener('focusin', (e) => { const el = e.target.closest?.(SB_TIP); if (el && el.matches(':focus-visible')) sbTipShow(el); });
  document.addEventListener('focusout', (e) => { if (e.target === sbTipEl) sbTipHide(); });
  document.addEventListener('pointerdown', sbTipHide);
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape') sbTipHide(); });


  // پالت جستجو و پرش سریع (Ctrl/⌘+K)
  const sbNorm = (s) => String(s || '').toLowerCase().replace(/ي/g, 'ی').replace(/ك/g, 'ک').replace(/[‌‏‎]/g, '').replace(/\s+/g, ' ').trim();
  let sbPalBack = null, sbPalRes = [], sbPalSel = 0;
  const sbPalItems = () => {
    const out = [];
    TK.qsa('#sidebar .sb-list > li > a.sb-it').forEach((a) => out.push({ label: a.querySelector('.sb-lbl')?.textContent.trim(), icon: a.querySelector('.sb-ic i')?.className, href: a.href, blank: a.target === '_blank' }));
    TK.qsa('#sidebar .sb-pop').forEach((p) => {
      const g = p.querySelector('.sb-pop-hd b')?.textContent.trim();
      TK.qsa('a.sb-pop-a', p).forEach((a) => out.push({ label: a.querySelector('.sb-pop-t b')?.childNodes[0]?.textContent.trim(), group: g, icon: a.querySelector('.sb-pop-ic i')?.className, href: a.href, blank: a.target === '_blank' }));
    });
    if (TK.qs('.qa-fab')) out.push({ label: 'ثبت تسک جدید', group: 'عملیات', icon: 'fa-solid fa-plus', run: () => TK.qs('.qa-fab')?.click() });
    if (!sbMobile.matches) out.push({ label: document.documentElement.classList.contains('sb-rail') ? 'باز کردن کامل منو' : 'جمع کردن منو', group: 'عملیات', icon: 'fa-solid fa-angles-right', run: sbRailToggle });
    return out;
  };
  // پنل کاربر (v7.13): پالت = جستجوی سراسری محتوا از سرور (GET /search، GlobalSearch)؛ پنل مدیر: همان پرش به صفحه‌ها
  let gsTimer = 0, gsSeq = 0, gsData = null, gsQ = '', gsDoneOpen = false, gsCtl = null;
  const gsCancel = () => { clearTimeout(gsTimer); gsTimer = 0; ++gsSeq; gsCtl?.abort(); gsCtl = null; };
  const gsDialog = () => TK.qs('.sb-palette.sb-gsearch');
  const gsActions = () => sbPalItems().filter((x) => x.run);          // خالی بودن جستجو: فقط عملیات (ثبت تسک، جمع کردن منو)
  const gsRender = () => {
    const d = gsDialog(), list = TK.qs('.sb-pal-list', d), q = TK.qs('.sb-pal-q', d).value.trim(), E = TK.esc;
    sbPalRes = [];
    const option = (x) => {
      const i = sbPalRes.push(x) - 1;
      const ic = x.color ? `<i class="fa-solid fa-tag" data-css="color:${E(x.color)}" aria-hidden="true"></i>` : `<i class="${E(x.icon || 'fa-solid fa-link')}" aria-hidden="true"></i>`;
      return `<li role="option" id="sb-pal-o${i}" data-i="${i}" class="${x.done ? 'is-done' : ''}">${ic}<span class="sb-pal-t"><b>${E(x.label)}</b>`
        + (x.snippet ? `<em>${E(x.snippet)}</em>` : '') + `</span>${x.sub ? `<small>${E(x.sub)}</small>` : ''}</li>`;
    };
    if (q.length < 2) {
      list.innerHTML = '<li class="sb-pal-gh" role="presentation">عملیات</li>' + gsActions().map(option).join('');
    } else {
      list.innerHTML = (gsData?.groups || []).map((g) => {
        if (g.key === 'tasks_done') {
          const i = sbPalRes.push({ toggleDone: true }) - 1;
          const head = `<li class="sb-pal-gh sb-pal-fold" role="option" id="sb-pal-o${i}" data-i="${i}"><button type="button" tabindex="-1" aria-expanded="${gsDoneOpen}" aria-controls="sb-pal-done"><i class="fa-solid fa-chevron-left${gsDoneOpen ? ' is-open' : ''}" aria-hidden="true"></i><b>انجام‌شده</b><small>${E(TK.fa(g.items.length))}</small></button></li>`;
          const body = gsDoneOpen ? g.items.map((it) => option({ ...it, label: it.title, icon: 'fa-solid ' + g.icon })).join('') : '';
          return head + `<li role="presentation" class="sb-pal-section" ${gsDoneOpen ? '' : 'hidden'}><ul id="sb-pal-done" role="group" aria-label="انجام‌شده">${body}</ul></li>`;
        }
        return `<li class="sb-pal-gh" role="presentation">${E(g.title)}</li>` + g.items.map((it) => option({ ...it, label: it.title, icon: 'fa-solid ' + g.icon })).join('');
      }).join('');
    }
    sbPalSel = Math.max(0, Math.min(sbPalSel, sbPalRes.length - 1));
    TK.qsa('[role="option"]', list).forEach((el) => el.setAttribute('aria-selected', String(Number(el.dataset.i) === sbPalSel)));
    const busy = !!gsTimer || (q.length >= 2 && gsQ !== q);
    TK.qs('.sb-pal-empty', d).hidden = busy || sbPalRes.length > 0 || q.length < 2;
    TK.qs('.sb-pal-hint', d).hidden = q.length >= 2 && sbPalRes.length > 0;
    TK.qs('.sb-pal-busy', d).hidden = !busy;
    TK.qs('.sb-pal-q', d).setAttribute('aria-activedescendant', sbPalRes.length ? 'sb-pal-o' + sbPalSel : '');
    TK.qs('#sb-pal-o' + sbPalSel, d)?.scrollIntoView({ block: 'nearest' });
  };
  const gsFetch = () => {
    const d = gsDialog(), q = TK.qs('.sb-pal-q', d).value.trim();
    gsCancel(); gsData = null; gsDoneOpen = false;
    if (q.length < 2) { gsData = null; gsQ = ''; sbPalSel = 0; gsRender(); return; }
    gsTimer = setTimeout(async () => {
      gsTimer = 0; const seq = ++gsSeq;
      gsRender();
      const ctl = new AbortController(); gsCtl = ctl;
      const r = await TK.get(d.dataset.search, { q }, { signal: ctl.signal });
      if (gsCtl === ctl) gsCtl = null;
      if (seq !== gsSeq || !d.open) return;                       // پاسخ قدیمی (کاربر ادامه‌ی تایپ داده)
      if (!TK.ok(r)) { gsData = { groups: [] }; gsQ = q; gsRender(); if (r.message) TK.toast(r.message, 'error'); return; }
      gsData = r.data || { groups: [] }; gsQ = q; sbPalSel = 0; gsRender();
      TK.qs('.sb-pal-live', d).textContent = gsData.total ? TK.fa(gsData.total) + ' نتیجه' : 'چیزی پیدا نشد';
    }, 250);
    gsRender();
  };
  const sbPalRender = () => {
    if (gsDialog()) { gsRender(); return; }
    const d = TK.qs('.sb-palette'), q = sbNorm(TK.qs('.sb-pal-q', d).value), list = TK.qs('.sb-pal-list', d);
    sbPalRes = sbPalItems().filter((x) => !q || sbNorm(x.label + ' ' + (x.group || '')).includes(q));
    sbPalSel = Math.min(sbPalSel, Math.max(0, sbPalRes.length - 1));
    list.innerHTML = sbPalRes.map((x, i) => `<li role="option" id="sb-pal-o${i}" aria-selected="${i === sbPalSel}" data-i="${i}"><i class="${TK.esc(x.icon || 'fa-solid fa-link')}" aria-hidden="true"></i><span>${TK.esc(x.label)}</span>${x.group ? `<small>${TK.esc(x.group)}</small>` : ''}</li>`).join('');
    TK.qs('.sb-pal-empty', d).hidden = sbPalRes.length > 0;
    TK.qs('.sb-pal-q', d).setAttribute('aria-activedescendant', sbPalRes.length ? 'sb-pal-o' + sbPalSel : '');
    TK.qs('#sb-pal-o' + sbPalSel, d)?.scrollIntoView({ block: 'nearest' });
  };
  const sbPalOpen = () => {
    const d = TK.qs('.sb-palette'); if (!d || d.open) return;
    sbPalBack = document.activeElement; sbPopClose(false); sbTipHide();
    TK.qs('.sb-pal-q', d).value = ''; sbPalSel = 0; gsData = null; gsQ = ''; gsDoneOpen = false; ++gsSeq; clearTimeout(gsTimer); gsTimer = 0; sbPalRender();
    d.showModal(); TK.qs('.sb-pal-q', d).focus();
  };
  const sbPalClose = () => { const d = TK.qs('.sb-palette'); if (d?.open) d.close(); };
  const sbPalRun = (i) => {
    const x = sbPalRes[i]; if (!x) return;
    if (x.toggleDone) { gsDoneOpen = !gsDoneOpen; sbPalSel = i; gsRender(); TK.qs('.sb-pal-q', gsDialog()).focus(); return; }
    sbPalClose(); sbPalBack = null;
    if (x.run) { x.run(); return; }
    // تسک در صفحه‌ای که جزئیات تسک دارد (tasks.js): همان‌جا باز شود
    if (x.open_task && TK.qs('#m-detail')) { const a = document.createElement('a'); a.hidden = true; a.dataset.openTask = x.open_task; document.body.appendChild(a); a.click(); a.remove(); return; }
    if (x.url) { if (TK.visit) TK.visit(x.url); else location.href = x.url; return; }
    if (x.blank) window.open(x.href, '_blank', 'noopener'); else if (TK.visit) TK.visit(x.href); else location.href = x.href;
  };
  TK.on('click', '.sb-search', () => { if (sbMobile.matches) sbSide(false); sbPalOpen(); });
  TK.on('input', '.sb-pal-q', () => { sbPalSel = 0; if (gsDialog()) gsFetch(); else sbPalRender(); });
  TK.on('keydown', '.sb-pal-q', (e) => {
    if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); const n = sbPalRes.length; if (n) { sbPalSel = Math.max(0, Math.min(n - 1, sbPalSel + (e.key === 'ArrowDown' ? 1 : -1))); sbPalRender(); } }
    else if (e.key === 'Enter') { e.preventDefault(); sbPalRun(sbPalSel); }
  });
  TK.on('click', '.sb-pal-list li[data-i]', (e, li) => sbPalRun(Number(li.dataset.i)));
  TK.on('click', '.sb-palette', (e, d) => { if (e.target === d) sbPalClose(); });   // کلیک روی backdrop
  document.addEventListener('close', (e) => { if (e.target.matches?.('.sb-palette')) { gsCancel(); const b = sbPalBack; sbPalBack = null; if (b && document.contains(b)) b.focus?.(); } }, true);
  document.addEventListener('keydown', (e) => {
    if (!(e.ctrlKey || e.metaKey) || e.altKey || e.shiftKey) return;
    if (e.key !== 'k' && e.key !== 'K' && e.key !== 'ن' && e.code !== 'KeyK') return;
    if (!TK.qs('.sb-palette')) return;
    e.preventDefault();
    if (TK.qs('.sb-palette').open) sbPalClose(); else sbPalOpen();
  });
  const sbKbd = () => { if (/Mac|iPhone|iPad/.test(navigator.platform || navigator.userAgent)) TK.qsa('.sb-kbd').forEach((k) => { k.textContent = '⌘ K'; }); };

  const sbSync = () => { gsCancel(); sbPop = null; sbPopBtn = null; sbSide(false); sbBind(); sbKbd(); };
  sbMobile.addEventListener?.('change', () => { sbPopClose(false); sbTipHide(); sbRailSync(); sbFit(); });
  sbSync();
  TK.afterSwap.push(sbSync);

  TK.on('submit', 'form[data-ajax]', async (e, form) => {
    e.preventDefault();
    if (form.dataset.confirm && !(await TK.confirm(form.dataset.confirm))) return;
    const btn = e.submitter || form.querySelector('[type=submit]:not([data-no-busy])');
    const fd = new FormData(form);
    // مقدار دکمه‌ی کلیک‌شده (name/value) به‌صورت خودکار در FormData نمی‌آید
    if (e.submitter && e.submitter.name && !fd.has(e.submitter.name)) fd.append(e.submitter.name, e.submitter.value);
    TK.busy(btn, true);
    const r = await TK.http(form.getAttribute('action') || location.href, { method: 'POST', form: fd });
    TK.busy(btn, false);
    TK.toast(r.message || (TK.ok(r) ? 'انجام شد' : 'خطا'), TK.ok(r) ? 'success' : 'error');
    form.dispatchEvent(new CustomEvent('tk:done', { detail: r, bubbles: true }));
    if (TK.ok(r)) { const m = form.closest('.modal'); if (m && form.dataset.keepOpen === undefined) TK.modal.close(m); TK.after(r, form); }
  });

  TK.on('click', '[data-post]', async (e, t) => {
    e.preventDefault();
    if (t.dataset.confirm && !(await TK.confirm(t.dataset.confirm, { danger: t.dataset.danger !== '0', okText: t.dataset.ok || 'تأیید' }))) return;
    if (t.dataset.busy) return;                                     // دوبار کلیک = یک درخواست
    t.dataset.busy = '1';
    const isTick = t.classList.contains('tick');
    TK.busy(t.classList.contains('btn') ? t : null, true);
    if (isTick) t.classList.add('pending');
    const extra = t.dataset.data ? JSON.parse(t.dataset.data) : {};
    const r = await TK.post(t.dataset.post, extra);
    delete t.dataset.busy;
    TK.busy(t.classList.contains('btn') ? t : null, false);
    if (isTick) { t.classList.remove('pending'); if (TK.ok(r)) TK.tickState(t, r.data || r); }
    const undo = TK.ok(r) && r.undo ? { label: 'بازگردانی', onClick: async () => { const u = await TK.post(r.undo); TK.toast(u.message, TK.ok(u) ? 'info' : 'error'); if (TK.ok(u)) TK.reload(); } } : null;
    TK.toast(r.message || (TK.ok(r) ? 'انجام شد' : 'خطا'), TK.ok(r) ? 'success' : 'error', undo ? 6500 : 4200, { action: undo });
    t.dispatchEvent(new CustomEvent('tk:done', { detail: r, bubbles: true }));
    if (TK.ok(r)) { if (t.dataset.remove) TK.qs(t.dataset.remove)?.remove(); TK.after(r, t); }
  });

  // data-edit: پر کردن فرم مودال و باز کردن آن
  TK.on('click', '[data-edit]', (e, t) => {
    e.preventDefault();
    const m = document.getElementById(t.dataset.target);
    if (!m) return;
    const data = JSON.parse(t.dataset.edit || '{}');
    const form = m.querySelector('form');
    TK.resetForm(form);
    TK.fillForm(form, data);
    if (t.dataset.action) form.setAttribute('action', TK.url(t.dataset.action));
    m.dispatchEvent(new CustomEvent('tk:fill', { detail: data }));
    TK.modal.open(m);
  });

  // فلش‌های سرور → toast (بعد از هر جابه‌جایی نرم صفحه هم)
  TK.showFlash = () => (TK.boot().flash || []).forEach((f) => TK.toast(f.message, f.type));
  TK.showFlash();
  TK.afterSwap.push(TK.showFlash);

  /* ───── Charts (SVG) ───── */
  // توکن‌های خوانای پالت مرجع در SVG و راهنما با تغییر تم نیز به‌روز می‌مانند.
  const C = ['var(--main-ink)', 'var(--warn-ink)', 'var(--danger-ink)', 'var(--ok-ink)', 'var(--info-ink)', 'var(--muted)'];
  TK.leaveGuard = null;   // ماژول صفحه می‌تواند تابعی بگذارد که «تغییر ذخیره‌نشده هست؟» را برگرداند (با ترک صفحه خودکار برمی‌گردد)
  // نام دسترس‌پذیر نمودار (UI-007 v7.3): عنوان کارت والد + خلاصه‌ی عددی، در aria-label و <title> خود SVG
  const chartName = (el, label, summary) => {
    const t = label || el.closest('.card')?.querySelector('h3, h4')?.textContent.trim() || 'نمودار';
    const sm = summary && summary.length > 320 ? summary.slice(0, 320) + '…' : summary;
    return TK.esc(sm ? `${t}: ${sm}` : t);
  };
  // حالت «بدون داده» (DATA-015 v7.7): به‌جای نمودار صفر، پیام صریح (و همان متن برای صفحه‌خوان)
  const emptyChart = (el, msg) => { el.innerHTML = `<div class="chart-empty" role="img" aria-label="${TK.esc(msg)}"><i class="fa-solid fa-chart-simple" aria-hidden="true"></i><span>${TK.esc(msg)}</span></div>`; };
  // درصد با جمع دقیق ۱۰۰ (بزرگ‌ترین باقی‌مانده؛ همان TaskAnalytics::percents سمت سرور، DATA-014)
  const percents = (vals) => {
    const tot = vals.reduce((a, b) => a + b, 0); if (!tot) return vals.map(() => 0);
    const raw = vals.map((v) => (v / tot) * 100), out = raw.map(Math.floor);
    raw.map((x, i) => [x - Math.floor(x), i]).sort((a, b) => b[0] - a[0] || a[1] - b[1]).slice(0, 100 - out.reduce((a, b) => a + b, 0)).forEach(([, i]) => { out[i]++; });
    return out;
  };
  TK.charts = {
    colors: C,
    percents,
    /** نمودار خطی؛ مقدار null = بدون داده (خط قطع می‌شود). با هاور روی هر ستون، مقادیر آن نقطه نمایش داده می‌شود. */
    // connect: نقاط هر سری با خط به هم وصل شوند حتی اگر بینشان داده نباشد (مقایسه‌ی سرعت اعضا)
    line(el, { labels, series, height = 220, max: fixedMax = null, suffix = '', connect = false, smooth = false, areaOpacity = null, label = '', empty = 'هنوز داده‌ای برای این نمودار نیست', emptyZero = true }) {
      if (!el) return;
      const anyVal = series.some((s) => s.data.some((v) => v !== null && v !== undefined && (!emptyZero || v !== 0)));
      if (!series.length || !anyVal) { emptyChart(el, empty); return; }
      // عرض viewBox = عرض واقعی نمودار تا متن‌ها با اندازه‌ی واقعی (نه کوچک‌شده) دیده شوند
      const W = Math.max(300, Math.round(el.clientWidth || 640)), H = height, p = { l: 38, r: 14, t: 14, b: 30 };
      const vals = series.flatMap((s) => s.data).filter((v) => v !== null && v !== undefined);
      const max = fixedMax || Math.max(4, ...vals);
      const step = Math.max(1, Math.ceil(max / 4)), top = fixedMax || step * Math.ceil(max / step);
      const n = labels.length;
      const x = (i) => p.l + (i * (W - p.l - p.r)) / Math.max(1, n - 1);
      const y = (v) => H - p.b - (v / top) * (H - p.t - p.b);
      const col = (s, k) => s.color || C[k % C.length];
      const every = Math.max(1, Math.ceil(n / Math.max(3, Math.floor(W / 70))));
      let g = '';
      for (let v = 0; v <= top; v += step) g += `<line class="axis" x1="${p.l}" x2="${W - p.r}" y1="${y(v)}" y2="${y(v)}" stroke-dasharray="3 4"/><text x="${p.l - 8}" y="${y(v) + 3}" text-anchor="end">${TK.fa(v)}</text>`;
      labels.forEach((l, i) => { if ((i % every === 0 && n - 1 - i >= every) || i === n - 1) g += `<text x="${x(i)}" y="${H - 8}" text-anchor="middle">${TK.esc(l)}</text>`; });
      series.forEach((s, k) => {
        const c = col(s, k);
        // تکه‌های پیوسته (بدون null)
        const segs = []; let cur = [];
        s.data.forEach((v, i) => { if (v === null || v === undefined) { if (cur.length && !connect) { segs.push(cur); cur = []; } } else cur.push(i); });
        if (cur.length) segs.push(cur);
        g += `<g class="sr" data-k="${k}">`;
        g += `<defs><linearGradient id="lg${k}${el.id}" x1="0" x2="0" y1="0" y2="1"><stop offset="0" stop-color="${c}" stop-opacity="${areaOpacity ?? (series.length > 2 ? '.12' : '.24')}"/><stop offset="1" stop-color="${c}" stop-opacity="0"/></linearGradient></defs>`;
        segs.forEach((idx) => {
          const pts = idx.map((i) => `${x(i)},${y(s.data[i])}`).join(' ');
          if (smooth && idx.length > 1) {
            // کنترل‌ها بین دو مقدار می‌مانند؛ منحنی از نقاط واقعی عبور می‌کند و بیش‌جهش ندارد.
            let curve = `M${x(idx[0])},${y(s.data[idx[0]])}`;
            idx.slice(1).forEach((i, j) => { const prev = idx[j], mid = (x(prev) + x(i)) / 2; curve += ` C${mid},${y(s.data[prev])} ${mid},${y(s.data[i])} ${x(i)},${y(s.data[i])}`; });
            if (!connect) g += `<path d="${curve} L${x(idx[idx.length - 1])},${y(0)} L${x(idx[0])},${y(0)} Z" fill="url(#lg${k}${el.id})"/>`;
            g += `<path d="${curve}" fill="none" stroke="${c}" stroke-width="3" stroke-linecap="round"/>`;
            return;
          }
          if (idx.length > 1 && !connect) g += `<polygon points="${x(idx[0])},${y(0)} ${pts} ${x(idx[idx.length - 1])},${y(0)}" fill="url(#lg${k}${el.id})"/>`;
          g += `<polyline points="${pts}" fill="none" stroke="${c}" stroke-width="2.4" stroke-linejoin="round" stroke-linecap="round"/>`;
        });
        const solo = s.data.filter((v) => v !== null && v !== undefined).length === 1;   // سری تک‌نقطه‌ای: نقطه‌ی پررنگ با نام
        s.data.forEach((v, i) => {
          if (v === null || v === undefined) return;
          g += solo ? `<circle class="pt" data-i="${i}" cx="${x(i)}" cy="${y(v)}" r="5.5" fill="${c}" stroke="var(--bg)" stroke-width="2"/>`
            + `<text class="pt-name" x="${x(i)}" y="${Math.max(12, y(v) - 10)}" text-anchor="middle" data-css="fill:${c}">${TK.esc(s.name)}</text>`
            : `<circle class="dc-48fbbf pt" data-i="${i}" cx="${x(i)}" cy="${y(v)}" r="3.2" stroke="${c}" stroke-width="2"/>`;
        });
        g += '</g>';
      });
      // ناحیه‌های هاور (یک ستون برای هر برچسب)
      const bw = (W - p.l - p.r) / Math.max(1, n - 1);
      g += `<line class="hover-line" x1="0" x2="0" y1="${p.t}" y2="${H - p.b}" data-css="display:none"/>`;
      labels.forEach((l, i) => { const x0 = Math.max(0, x(i) - bw / 2), x1 = Math.min(W, x(i) + bw / 2); g += `<rect class="hz" data-i="${i}" x="${x0}" y="0" width="${x1 - x0}" height="${H - p.b}" fill="transparent"/>`; });
      const nm = chartName(el, label, series.map((s) => `${s.name} ${(s.data || []).map((v, i) => (labels[i] ? labels[i] + ' ' : '') + (v === null || v === undefined ? 'بدون داده' : TK.fa(v))).join('، ')}`).join(' — '));
      el.innerHTML = `<div class="chart-box"><svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${nm}"><title>${nm}</title>${g}</svg><div class="chart-tip" hidden></div></div><div class="legend">${series.map((s, k) => `<span data-k="${k}"><i data-css="background:${col(s, k)}"></i>${TK.esc(s.name)}</span>`).join('')}</div>`;
      // هاور روی راهنما: بقیه‌ی سری‌ها کم‌رنگ شوند
      if (series.length > 1) TK.qsa('.legend [data-k]', el).forEach((lg) => {
        lg.addEventListener('mouseenter', () => TK.qsa('.sr', el).forEach((sr) => sr.classList.toggle('dim', sr.dataset.k !== lg.dataset.k)));
        lg.addEventListener('mouseleave', () => TK.qsa('.sr.dim', el).forEach((sr) => sr.classList.remove('dim')));
      });
      const svg = el.querySelector('svg'), tip = el.querySelector('.chart-tip'), hl = el.querySelector('.hover-line'), box = el.querySelector('.chart-box');
      const show = (i) => {
        TK.qsa('.pt', svg).forEach((c) => c.classList.toggle('on', +c.dataset.i === i));
        hl.setAttribute('x1', x(i)); hl.setAttribute('x2', x(i)); hl.style.display = '';
        tip.innerHTML = `<b>${TK.esc(labels[i])}</b>` + series.map((s, k) => `<div><i data-css="background:${col(s, k)}"></i>${TK.esc(s.name)}: <b>${s.data[i] === null || s.data[i] === undefined ? '—' : TK.fa(s.data[i]) + suffix}</b></div>`).join('');
        tip.hidden = false;
        const r = svg.getBoundingClientRect(), bx = box.getBoundingClientRect();
        const px = r.left - bx.left + (x(i) / W) * r.width;
        tip.style.left = Math.min(Math.max(px - tip.offsetWidth / 2, 0), bx.width - tip.offsetWidth) + 'px';
        tip.style.top = Math.max(0, (r.top - bx.top) + (p.t / H) * r.height - tip.offsetHeight - 6) + 'px';
      };
      const hide = () => { tip.hidden = true; hl.style.display = 'none'; TK.qsa('.pt.on', svg).forEach((c) => c.classList.remove('on')); };
      svg.addEventListener('mousemove', (e) => { const z = e.target.closest('.hz, .pt'); if (z) show(+z.dataset.i); });
      svg.addEventListener('mouseleave', hide);
      svg.addEventListener('touchstart', (e) => { const z = e.target.closest('.hz, .pt'); if (z) show(+z.dataset.i); }, { passive: true });
    },
    bars(el, { items, height = 220, label = '', empty = 'هنوز داده‌ای برای این نمودار نیست' }) {
      if (!el) return;
      if (!items.some((it) => it.value > 0)) { emptyChart(el, empty); return; }
      const W = Math.max(260, Math.round(el.clientWidth || 640)), H = height, p = { l: 10, r: 10, t: 22, b: 34 };
      const max = Math.max(1, ...items.map((i) => i.value));
      const bw = (W - p.l - p.r) / items.length;
      let g = '';
      items.forEach((it, i) => {
        const h = (it.value / max) * (H - p.t - p.b), x = p.l + i * bw + bw * 0.18, w = bw * 0.64, y = H - p.b - h, col = it.color || C[i % C.length];
        if (it.value > 0) g += `<rect x="${x}" y="${y}" width="${w}" height="${Math.max(h, 2)}" rx="6" fill="${col}" opacity=".9"><title>${TK.esc(it.label)}: ${TK.fa(it.value)}</title></rect>`;
        g += `<text class="bar-v" x="${x + w / 2}" y="${y - 7}" text-anchor="middle">${TK.fa(it.value)}</text>`;
        g += `<text x="${x + w / 2}" y="${H - 10}" text-anchor="middle">${TK.esc(String(it.label).slice(0, 14))}</text>`;
      });
      const nm = chartName(el, label, items.map((it) => `${it.label} ${TK.fa(it.value)}`).join('، '));
      el.innerHTML = `<svg viewBox="0 0 ${W} ${H}" role="img" aria-label="${nm}"><title>${nm}</title>${g}<line class="axis" x1="${p.l}" x2="${W - p.r}" y1="${H - p.b}" y2="${H - p.b}"/></svg>`;
    },
    donut(el, { items, center = '', showPct = false, rounded = false, label = '', empty = 'هنوز داده‌ای برای این نمودار نیست' }) {
      if (!el) return;
      if (!items.some((it) => it.value > 0)) { emptyChart(el, empty); return; }
      // رنگ فقط #hex یا var(--…) پذیرفته می‌شود (دفاع لایه‌ای در برابر تزریق در صفت style/stroke)
      const col = (c, i) => (/^#[0-9a-fA-F]{3,8}$|^var\(--[a-z0-9-]+\)$/.test(String(c || '')) ? c : C[i % C.length]);
      const total = items.reduce((s, i) => s + i.value, 0) || 1, R = 54, S = rounded ? 12 : 18, CIRC = 2 * Math.PI * R;
      const separate = rounded && items.filter(it => it.value > 0).length > 1;
      let off = 0, g = `<circle cx="70" cy="70" r="${R}" fill="none" stroke-width="${S}" class="dc-33bdb4"/>`;
      items.forEach((it, i) => {
        const len = (it.value / total) * CIRC;
        const gap = separate && len > S + 3 ? S + 3 : 0;
        if (it.value > 0) g += `<circle class="seg" data-i="${i}" cx="70" cy="70" r="${R}" fill="none" stroke="${col(it.color, i)}" stroke-width="${S}" stroke-linecap="${gap ? 'round' : 'butt'}" stroke-dasharray="${len - gap} ${CIRC - len + gap}" stroke-dashoffset="${-off - gap / 2}" transform="rotate(-90 70 70)"/>`;
        off += len;
      });
      const pcs = percents(items.map((it) => it.value));
      const nm = chartName(el, label, items.map((it) => `${it.label} ${TK.fa(it.value)}`).join('، '));
      el.innerHTML = `<div class="donut"><svg viewBox="0 0 140 140" role="img" aria-label="${nm}"><title>${nm}</title>${g}</svg><div class="center-txt">${center}</div></div><div class="dc-9b54a3 legend">${items.map((it, i) => `<span><i data-css="background:${col(it.color, i)}"></i>${TK.esc(it.label)} (${showPct ? TK.fa(it.pct ?? pcs[i]) + '٪' : TK.fa(it.value)})</span>`).join('')}</div>`;
      const ctr = el.querySelector('.center-txt'), base = ctr.innerHTML;
      TK.qsa('.seg', el).forEach((c) => {
        c.addEventListener('mouseenter', () => { const it = items[+c.dataset.i]; c.classList.add('on'); ctr.innerHTML = `<div><div class="donut-v">${TK.fa(it.value)}<small> (${TK.fa(it.pct ?? pcs[+c.dataset.i])}٪)</small></div><div class="donut-l">${TK.esc(it.label)}</div></div>`; });
        c.addEventListener('mouseleave', () => { c.classList.remove('on'); ctr.innerHTML = base; });
      });
    },
  };

  /* ═════════ سیستم زنده‌ی یکپارچه (AJAX) + اعلان مرورگر ═════════
     • بخش‌هایی با data-live بدون رفرش به‌روز می‌شوند (فقط وقتی داده‌ی صفحه تغییر کرده باشد)
     • نشان‌های سایدبار (پیام، پشتیبانی، ...) هر چند ثانیه تازه می‌شوند
     • پیام جدید و یادآوری تسک به‌صورت Notification مرورگر نمایش داده می‌شود (روی هر صفحه‌ی پنل) */
  TK.state = TK.state || {};
  const boot = TK.boot();
  const mem = {};
  const ls = {
    get(k) { try { return localStorage.getItem(k); } catch { return mem[k] ?? null; } },
    set(k, v) { try { localStorage.setItem(k, v); } catch { mem[k] = v; } },
  };

  /* ═════════ PWA: service worker، نصب و Web Push ═════════ */
  const swUrl = TK.qs('meta[name="sw-url"]')?.content;
  TK.pwa = {
    reg: null, installEvt: null,
    standalone: () => window.matchMedia('(display-mode: standalone)').matches || navigator.standalone === true,
    ios: () => /iphone|ipad|ipod/i.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1),
    pushSupported: () => 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window,
    async ready() { if (!('serviceWorker' in navigator) || !swUrl) return null; try { return TK.pwa.reg || (TK.pwa.reg = await navigator.serviceWorker.ready); } catch { return null; } },
    async subscription() { const r = await TK.pwa.ready(); return r?.pushManager ? r.pushManager.getSubscription() : null; },
    /** اجازه‌ی اعلان + اشتراک push + ثبت در سرور */
    async enablePush() {
      if (!TK.pwa.pushSupported()) return { ok: false, msg: TK.pwa.ios() && !TK.pwa.standalone() ? 'در آیفون ابتدا کارلیکس را به صفحه‌ی اصلی اضافه کنید و از همان‌جا باز کنید.' : 'این مرورگر از اعلان‌های PWA پشتیبانی نمی‌کند.' };
      const perm = Notification.permission === 'default' ? await Notification.requestPermission() : Notification.permission;
      if (perm !== 'granted') return { ok: false, msg: perm === 'denied' ? 'اعلان‌ها مسدود است؛ از تنظیمات سایت در مرورگر (آیکن قفل کنار آدرس) آن را «مجاز» کنید.' : 'اجازه‌ی اعلان داده نشد.' };
      const reg = await TK.pwa.ready(); if (!reg) return { ok: false, msg: 'service worker فعال نشد (سایت باید HTTPS باشد).' };
      const k = await TK.get('/push/key'); if (!TK.ok(k)) return { ok: false, msg: k.message || 'کلید اعلان دریافت نشد.' };
      const key = Uint8Array.from(atob(k.key.replace(/-/g, '+').replace(/_/g, '/') + '==='.slice((k.key.length + 3) % 4)), (c) => c.charCodeAt(0));
      let sub = await reg.pushManager.getSubscription();
      const cur = sub?.options?.applicationServerKey ? new Uint8Array(sub.options.applicationServerKey) : null;
      if (sub && cur && cur.join() !== key.join()) { await sub.unsubscribe(); sub = null; }   // کلید سرور عوض شده
      try { sub = sub || await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: key }); } catch (e) { return { ok: false, msg: 'ثبت اعلان در مرورگر ناموفق بود: ' + (e.message || e) }; }
      const j = sub.toJSON();
      const r = await TK.post('/push/subscribe', { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth });
      if (TK.ok(r)) ls.set('tk_push_sync', j.endpoint + '|' + Date.now());
      return { ok: TK.ok(r), msg: r.message, devices: r.devices };
    },
    async disablePush() {
      const sub = await TK.pwa.subscription(); if (!sub) return { ok: true, msg: 'اعلان‌های این دستگاه از قبل غیرفعال بود.' };
      const r = await TK.post('/push/unsubscribe', { endpoint: sub.endpoint }); await sub.unsubscribe(); ls.set('tk_push_sync', '');
      return { ok: true, msg: r.message || 'غیرفعال شد.' };
    },
    /** همگام‌سازی روزانه‌ی اشتراک با سرور (اگر مرورگر اشتراک را عوض کرده باشد) */
    async sync() {
      if (!TK.boot().live || !TK.pwa.pushSupported() || Notification.permission !== 'granted') return;
      const sub = await TK.pwa.subscription(); if (!sub) return;
      const [ep, at] = String(ls.get('tk_push_sync') || '').split('|');
      if (ep === sub.endpoint && Date.now() - Number(at || 0) < 864e5) return;
      const j = sub.toJSON();
      const r = await TK.post('/push/subscribe', { endpoint: j.endpoint, p256dh: j.keys.p256dh, auth: j.keys.auth });
      if (TK.ok(r)) ls.set('tk_push_sync', j.endpoint + '|' + Date.now());
    },
    async install() {
      const e = TK.pwa.installEvt; if (!e) return 'unavailable';
      e.prompt(); const { outcome } = await e.userChoice; TK.pwa.installEvt = null;
      document.dispatchEvent(new CustomEvent('tk:installable', { detail: false }));
      return outcome;
    },
  };
  // خروج: اشتراک اعلان همین مرورگر هم از حساب جدا می‌شود (روی دستگاه مشترک، اعلان‌های حساب قبلی به نفر بعدی نرسد)
  document.addEventListener('submit', async (e) => {
    const f = e.target;
    if (!(f instanceof HTMLFormElement) || !/\/logout$/.test(f.getAttribute('action') || '') || f.dataset.pushDone) return;
    e.preventDefault();
    f.dataset.pushDone = '1';
    try {
      const sub = TK.pwa.pushSupported() ? await Promise.race([TK.pwa.subscription(), new Promise((r) => setTimeout(() => r(null), 1500))]) : null;
      if (sub) { const i = document.createElement('input'); i.type = 'hidden'; i.name = 'push_endpoint'; i.value = sub.endpoint; f.appendChild(i); }
      ls.set('tk_push_sync', '');
    } catch { /* بدون اشتراک */ }
    f.submit();
  });
  window.addEventListener('beforeinstallprompt', (e) => { e.preventDefault(); TK.pwa.installEvt = e; document.dispatchEvent(new CustomEvent('tk:installable', { detail: true })); });
  window.addEventListener('appinstalled', () => { TK.pwa.installEvt = null; TK.toast('کارلیکس نصب شد؛ از صفحه‌ی اصلی دستگاه بازش کنید. 🎉', 'success', 6000); document.dispatchEvent(new CustomEvent('tk:installed')); });
  if ('serviceWorker' in navigator && swUrl && (location.protocol === 'https:' || /^(localhost|127\.0\.0\.1)$/.test(location.hostname))) {
    navigator.serviceWorker.register(swUrl, { scope: TK.base + '/' }).then((r) => { TK.pwa.reg = r; TK.pwa.sync(); }).catch(() => { /* بدون PWA ادامه */ });
    // پیام service worker: اعلانی که وقتی برنامه جلوی چشم است رسیده → toast داخل صفحه
    navigator.serviceWorker.addEventListener('message', (e) => {
      const m = e.data || {};
      if (m.type === 'tk-open' && m.url) location.href = m.url;
      if (m.type === 'tk-push' && m.payload) {
        const d = m.payload, url = d.url ? new URL(d.url, location.origin + TK.base + '/').href : '';
        if (d.kind === 'chat' && TK.state.chatUser && url.includes('user=' + TK.state.chatUser)) return;   // همین گفتگو باز است
        const el = TK.toast(d.title + (d.body ? ' — ' + String(d.body).slice(0, 90) : ''), 'info', 9000);
        if (el && url) { el.style.cursor = 'pointer'; el.addEventListener('click', () => (location.href = url)); }
      }
    });
  }

  /** اعلان از داخل صفحه: از طریق service worker (الزامی در کروم اندروید)، وگرنه Notification ساده، وگرنه toast */
  TK.notify = async ({ title, body = '', url = '', tag = '' }) => {
    const go = () => { window.focus(); if (url) location.href = url; };
    if ('Notification' in window && Notification.permission === 'granted') {
      const reg = await TK.pwa.ready();
      const opts = { body, tag: tag || undefined, renotify: !!tag, icon: TK.boot().brand?.icon || TK.url('assets/img/icon-192.png'), badge: TK.boot().brand?.badge || TK.url('assets/img/badge-96.png'), dir: 'rtl', lang: 'fa', vibrate: [120, 60, 120], data: { url: url ? new URL(url, location.href).href : location.href } };
      try {
        if (reg) { await reg.showNotification(title, opts); return; }
        const n = new Notification(title, opts);
        n.onclick = () => { n.close(); go(); };
        return;
      } catch { /* ادامه با toast */ }
    }
    const el = TK.toast(title + (body ? ' — ' + body.slice(0, 90) : ''), 'info', 9000);
    if (el && url) { el.style.cursor = 'pointer'; el.addEventListener('click', go); }
  };

  /* ───── بورد (v6.1): منوی «بورد» اول پروژه را می‌پرسد (هر پروژه بورد خودش را دارد) ───── */
  TK.on('click', '[data-board-pick]', async (e, a) => {
    if (e.ctrlKey || e.metaKey || e.shiftKey || e.button === 1) return;   // تب جدید: صفحه‌ی انتخاب پروژه
    e.preventDefault();
    let m = document.getElementById('m-board-pick');
    if (!m) {
      m = document.createElement('div'); m.className = 'modal kb-pick-modal'; m.id = 'm-board-pick';
      m.innerHTML = `<div class="modal-box sm"><div class="modal-head"><h3><i class="fa-solid fa-table-columns"></i> بورد کدام پروژه؟</h3><button type="button" class="btn btn-ghost btn-icon btn-sm" data-close aria-label="بستن"><i class="fa-solid fa-xmark"></i></button></div>
        <div class="modal-body"><div class="search mb-1"><i class="fa-solid fa-magnifying-glass"></i><input class="input" id="kb-pick-q" placeholder="جستجوی پروژه…" autocomplete="off" aria-label="جستجوی پروژه"></div><div class="list" id="kb-pick-list" role="list"></div></div></div>`;
      document.body.appendChild(m);
      TK.qs('#kb-pick-q', m).addEventListener('input', () => drawPick(m));
    }
    TK.qs('.sb-pop.open, dialog[open]')?.close?.();
    TK.qs('#kb-pick-q', m).value = '';
    TK.qs('#kb-pick-list', m).innerHTML = '<div class="empty small"><span class="spin"></span></div>';
    TK.modal.open(m.id);
    const r = await TK.get('/board/projects');
    m._items = TK.ok(r) ? r.projects : [];
    if (m._items.length === 1) { TK.modal.close(m.id); TK.visit(m._items[0].url); return; }
    drawPick(m); setTimeout(() => TK.qs('#kb-pick-q', m)?.focus(), 50);
  });
  const drawPick = (m) => {
    const q = (TK.qs('#kb-pick-q', m).value || '').trim();
    const rows = (m._items || []).filter((p) => !q || p.title.includes(q));
    TK.qs('#kb-pick-list', m).innerHTML = rows.map((p) => `<a class="kb-pick-item" role="listitem" href="${TK.esc(p.url)}" data-kb-pick-go>
        <span class="avatar sq">${p.image ? `<img loading="lazy" decoding="async" src="${TK.esc(p.image)}" alt="">` : TK.esc(TK.initial(p.title))}</span>
        <span class="grow min0"><b class="truncate">${TK.esc(p.title)}</b><small class="muted"> · ${TK.fa(p.open)} تسک باز</small></span><i class="fa-solid fa-chevron-left faint" aria-hidden="true"></i></a>`).join('')
      || `<div class="empty small">${(m._items || []).length ? 'پروژه‌ای با این نام نیست.' : 'هنوز عضو هیچ پروژه‌ای نیستید.'}</div>`;
  };
  TK.on('click', '[data-kb-pick-go]', () => TK.modal.close('m-board-pick'));

  // فقط نمای کانبان: درست پیش از تعویض DOM ثبت و پس از اعمال ترجیح ستون‌ها بازیابی می‌شود.
  const captureBoardViewport = () => {
    const board = TK.qs('#kb-board');
    if (!board) return null;
    return { project: board.dataset.project, left: board.scrollLeft, top: board.scrollTop,
      lists: [...board.querySelectorAll('.kb-list[data-drop]')].map(el => [el.dataset.drop, el.scrollTop]) };
  };
  const restoreBoardViewport = state => {
    const board = TK.qs('#kb-board');
    if (!state || !board || board.dataset.project !== state.project) return;
    for (const [column, top] of state.lists) {
      const list = board.querySelector(`.kb-list[data-drop="${CSS.escape(column)}"]`);
      if (list) list.scrollTop = top;
    }
    board.scrollLeft = state.left; board.scrollTop = state.top;
  };

  TK.live = {
    sig: null, busy: false, skip: false, ctl: null, seq: 0,
    has: () => !!TK.qs('[data-live]'),
    /**
     * تازه‌سازی بخش‌های زنده (v5.13.1): درخواست قبلیِ نیمه‌کاره لغو می‌شود و فقط آخرین درخواست اعمال می‌شود
     * (قبلاً درخواست بعد از عملیات پشت poll قبلی صف می‌شد). user = بعد از کار خود کاربر ← نشانگر «در حال به‌روزرسانی».
     */
    async refresh(user = false) {
      if (TK.live.ctl) TK.live.ctl.abort();
      const ctl = new AbortController(), my = ++TK.live.seq;
      TK.live.ctl = ctl; TK.live.busy = true;
      const regions = TK.qsa('[data-live]');
      if (user) regions.forEach((el) => el.classList.add('live-sync'));
      try {
        const res = await fetch(location.href, { signal: ctl.signal, headers: { 'X-Requested-With': 'XMLHttpRequest', 'X-Live': '1', Accept: 'text/html' }, credentials: 'same-origin' });
        if (!res.ok || !(res.headers.get('content-type') || '').includes('text/html')) return;
        const html = await res.text();
        if (my !== TK.live.seq) return;                          // درخواست تازه‌تری راه افتاده
        const doc = new DOMParser().parseFromString(html, 'text/html');
        const changed = [];
        let boardViewport = null;
        TK.qsa('[data-live]').forEach((el) => {
          const next = doc.querySelector(`[data-live="${el.dataset.live}"]`);
          if (!next) return;
          const a = document.activeElement;
          const typing = a && el.contains(a) && /^(INPUT|TEXTAREA|SELECT)$/.test(a.tagName);
          if (typing || el.querySelector('.dropdown.open')) return;     // وسط کار کاربر دست نمی‌زنیم
          if (next.innerHTML !== el.innerHTML) {
            if (el.dataset.live === 'board-body') boardViewport = captureBoardViewport();
            el.innerHTML = next.innerHTML; changed.push(el.dataset.live);
          }
        });
        if (changed.length) document.dispatchEvent(new CustomEvent('tk:live', { detail: { regions: changed } }));
        restoreBoardViewport(boardViewport);
      } catch { /* شبکه یا لغو */ } finally {
        if (my === TK.live.seq) {
          TK.live.busy = false; TK.live.ctl = null;
          TK.qsa('.live-sync').forEach((el) => el.classList.remove('live-sync'));
        }
      }
    },
    async poll() {
      const live = TK.boot().live;                       // بعد از جابه‌جایی نرم، scope صفحه‌ی جدید
      if (!live) return;
      const KEY = 'tk_lastmsg_' + (live.uid || '');
      const last = ls.get(KEY);
      const params = { scope: live.scope || '' };
      if (last === null) params.baseline = 1; else params.last_msg = last;
      const r = await TK.get('/live/poll', params);
      if (!r || r.status !== 'success') return;
      // متن صفحه‌خوان کنار شمارنده‌ی سایدبار («، n مورد»)
      const sbSr = (b, v) => { const sr = b.nextElementSibling; if (sr?.classList.contains('sb-sr')) sr.textContent = v ? '، ' + TK.fa(v) + ' مورد' : ''; };
      Object.entries(r.counts || {}).forEach(([k, v]) => TK.qsa(`[data-badge="${k}"]`).forEach((b) => { b.textContent = TK.fa(v); b.classList.toggle('zero', !v); sbSr(b, v); }));
      if (r.counts && 'notifs' in r.counts) TK.ntCount?.(r.counts.notifs);   // v7.15: برچسب دسترس‌پذیر زنگ اعلان‌ها
      TK.qsa('[data-badge-sum]').forEach((b) => {
        const keys = b.dataset.badgeSum.split(',');
        if (!keys.some((k) => k in (r.counts || {}))) return;
        const v = keys.reduce((s, k) => s + Number(r.counts[k] || 0), 0);
        b.textContent = TK.fa(v); b.classList.toggle('zero', !v); sbSr(b, v);
      });
      if (navigator.setAppBadge && r.counts && 'chat' in r.counts) { try { r.counts.chat ? navigator.setAppBadge(r.counts.chat) : navigator.clearAppBadge(); } catch { /* */ } }
      if (r.msg_base !== null && r.msg_base !== undefined) ls.set(KEY, String(r.msg_base));
      (r.messages || []).forEach((m) => {
        ls.set(KEY, String(m.id));                                          // نشانگر = شناسه‌ی عمومی آخرین پیام
        if (ls.get('tk_msg_n_' + m.id)) return;                             // تب دیگری قبلاً اعلان داده
        ls.set('tk_msg_n_' + m.id, '1');
        if (TK.state.chatUser === m.sender && document.hasFocus() && !document.hidden) return;   // همین گفتگو باز است
        TK.notify({ title: m.title, body: m.body, url: m.url, tag: 'msg-' + m.sender });
      });
      // هر نوبت ابتدا در سرور اتمیک گرفته می‌شود؛ تب دیگر یا Push همان نوبت را دوباره نمی‌فرستد.
      const dueNew = (r.due || []).filter((t) => t.reminder_ref);
      if (dueNew.length) {
        const ack = await TK.post('/notifications/ack', { ids: dueNew.map((t) => t.id), refs: JSON.stringify(Object.fromEntries(dueNew.map((t) => [t.id, t.reminder_ref]))) });
        if (TK.ok(ack)) {
          const claimed = new Set((ack.claimed || []).map(String));
          dueNew.filter((t) => claimed.has(String(t.id))).forEach((t) => TK.notify({ title: t.title, body: t.body, url: t.url, tag: 'task-' + t.id }));
        }
      }
      // v7.23: تلاش مجدد خودکار کارلیکس وقتی صفحه‌ی تسک باز نیست (نتیجه در یادداشت‌های تسک و در صورت خطای نهایی پیام کارلیکس در گفتگو)
      (r.karlix || []).forEach((k) => { if (!TK.karlixBusy?.has(String(k.note))) TK.post('/tasks/' + k.task + '/notes/' + k.note + '/karlix', {}); });
      if (r.sig) {
        if (TK.live.sig !== null && r.sig !== TK.live.sig && !TK.live.skip && !TK.live.busy) TK.live.refresh();
        TK.live.skip = false;
        TK.live.sig = r.sig;
      }
    },
  };
  /** بعد از هر عملیات موفق: اگر صفحه بخش زنده دارد بدون رفرش، وگرنه رفرش معمولی */
  TK.reload = async () => {
    if (!TK.live.has()) { location.reload(); return; }
    await TK.live.refresh(true);
    TK.live.skip = true;
    TK.live.poll();
  };

  if (boot.live) {
    const loop = async () => { try { await TK.live.poll(); } catch { /* ادامه */ } setTimeout(loop, document.hidden ? 15000 : 6000); };
    loop();
    document.addEventListener('visibilitychange', () => { if (!document.hidden) TK.live.poll(); });
  }

  /* مجوز اعلان مرورگر: دکمه‌ی زنگ بالای صفحه */
  let bell = TK.qs('#notif-btn');
  const paintBell = () => {
    if (!bell) return;
    const supported = 'Notification' in window, p = supported ? Notification.permission : 'denied';
    bell.dataset.state = p;
    bell.querySelector('i').className = p === 'granted' ? 'fa-solid fa-bell' : p === 'denied' ? 'fa-solid fa-bell-slash' : 'fa-regular fa-bell';
    bell.title = p === 'granted' ? 'اعلان‌های مرورگر فعال است (کلیک: اعلان آزمایشی)' : p === 'denied' ? 'اعلان‌ها مسدود است' : 'فعال‌سازی اعلان مرورگر';
  };
  paintBell();
  TK.afterSwap.push(() => { bell = TK.qs('#notif-btn'); paintBell(); });
  TK.on('click', '#notif-btn', async () => {
    if (!('Notification' in window)) return TK.toast('مرورگر شما از اعلان پشتیبانی نمی‌کند.', 'warning');
    if (Notification.permission === 'denied') return TK.toast('اعلان‌ها در مرورگر مسدود است؛ از آیکن قفل کنار آدرس، اعلان‌ها را «مجاز» کنید.', 'warning', 7000);
    if (TK.pwa.pushSupported()) {
      const r = await TK.pwa.enablePush(); paintBell();
      if (!r.ok) return TK.toast(r.msg, 'warning', 7000);
      const t = await TK.post('/push/test'); return TK.toast(TK.ok(t) ? 'اعلان‌ها فعال است؛ یک اعلان آزمایشی ارسال شد.' : r.msg, 'success');
    }
    if (Notification.permission === 'default') {
      const p = await Notification.requestPermission(); paintBell();
      return TK.toast(p === 'granted' ? 'اعلان‌های مرورگر فعال شد.' : 'اجازه‌ی اعلان داده نشد.', p === 'granted' ? 'success' : 'warning');
    }
    TK.notify({ title: 'پیام جدید – کارلیکس', body: 'اعلان‌های مرورگر فعال است ✅', url: '' });
  });
  /* ───── نوار بالا v7.15: زنگ اعلان‌ها (NotificationCenter = پیام‌های ربات)، منوی «ایجاد»، تغییر روشن/تیره ─────
     همه با delegation (نوار بالا با هر جابه‌جایی نرم دوباره ساخته می‌شود). متن اعلان‌ها فقط با textContent درج می‌شود. */
  const NT_IC = { meeting: 'fa-phone', mention: 'fa-at', rework: 'fa-rotate-left', review: 'fa-hourglass-half', reassign: 'fa-arrow-right-arrow-left', assign: 'fa-list-check', note: 'fa-comment-dots', security: 'fa-shield-halved', info: 'fa-bell' };
  const nt = { open: false, items: [], more: false, bot: '', busy: false, seq: 0, back: null };
  const ntEl = (sel) => TK.qs('#nt-panel ' + (sel || '')) || (sel ? null : TK.qs('#nt-panel'));
  const ntCount = (n) => {
    TK.qsa('[data-badge="notifs"]').forEach((b) => { b.textContent = TK.fa(n); b.classList.toggle('zero', !n); });
    const btn = TK.qs('#nt-btn'); if (btn) btn.setAttribute('aria-label', 'اعلان‌ها' + (n ? '، ' + TK.fa(n) + ' خوانده‌نشده' : ''));
    const c = ntEl('[data-nt-cnt]'); if (c) c.textContent = n ? TK.fa(n) + ' خوانده‌نشده' : '';
    const all = ntEl('[data-nt-all]'); if (all) all.hidden = !n;
  };
  TK.ntCount = ntCount;
  const ntRow = (x) => {
    const li = document.createElement('li'); li.className = 'nt-it' + (x.is_read ? '' : ' unread');
    const a = document.createElement('a'); a.className = 'nt-a'; a.href = x.url || TK.url('/chat?user=' + encodeURIComponent(nt.bot)); a.dataset.ntId = x.id;
    if (x.task_id) a.dataset.ntTask = x.task_id;
    if (x.meeting_id) a.setAttribute('data-no-nav', '');
    const ic = document.createElement('span'); ic.className = 'nt-ic nt-' + x.kind; ic.setAttribute('aria-hidden', 'true');
    const i = document.createElement('i'); i.className = 'fa-solid ' + (NT_IC[x.kind] || NT_IC.info); ic.appendChild(i);
    const tx = document.createElement('span'); tx.className = 'nt-tx';
    const b = document.createElement('b'); b.textContent = x.title; tx.appendChild(b);
    if (x.body) { const p = document.createElement('span'); p.className = 'nt-body'; p.textContent = x.body; tx.appendChild(p); }
    if (x.action_label) { const action = document.createElement('strong'); action.className = 'nt-meeting-action'; action.textContent = x.action_label; tx.appendChild(action); }
    const w = document.createElement('small'); w.textContent = x.when; tx.appendChild(w);
    a.append(ic, tx);
    if (!x.is_read) { const s = document.createElement('span'); s.className = 'sr-only'; s.textContent = '(خوانده‌نشده)'; a.appendChild(s); }
    li.appendChild(a); return li;
  };
  const ntRender = (r) => {
    const list = ntEl('[data-nt-list]'); if (!list) return;
    list.replaceChildren(...nt.items.map(ntRow)); list.setAttribute('aria-busy', 'false');
    if (!nt.items.length) {
      const li = document.createElement('li'); li.className = 'nt-empty';
      li.innerHTML = '<i class="fa-regular fa-bell" aria-hidden="true"></i><b>اعلانی ندارید</b><span>واگذاری تسک، منشن، درخواست بررسی و برگشت برای اصلاح اینجا نمایش داده می‌شود.</span>';
      list.appendChild(li);
    }
    const more = ntEl('[data-nt-more]'); if (more) more.hidden = !nt.more;
    const req = ntEl('[data-nt-req]');
    if (req && r && r.requests) {
      const parts = [];
      if (r.requests.colleagues) parts.push(['/colleagues?tab=requests', 'fa-user-plus', TK.fa(r.requests.colleagues) + ' درخواست همکاری در انتظار شما']);
      if (r.requests.projects) parts.push(['/projects', 'fa-diagram-project', TK.fa(r.requests.projects) + ' دعوت به پروژه در انتظار شما']);
      req.replaceChildren(...parts.map(([u, icn, t]) => { const a = document.createElement('a'); a.href = TK.url(u); a.className = 'nt-req-a'; const i = document.createElement('i'); i.className = 'fa-solid ' + icn; i.setAttribute('aria-hidden', 'true'); const s = document.createElement('span'); s.textContent = t; a.append(i, s); return a; }));
      req.hidden = !parts.length;
    }
  };
  const ntLoad = async (append = false) => {
    if (nt.busy) return; nt.busy = true; const my = ++nt.seq;
    const list = ntEl('[data-nt-list]'); if (list && !append) list.setAttribute('aria-busy', 'true');
    const r = await TK.get('/notifications/feed', append && nt.items.length ? { before: nt.items[nt.items.length - 1].id } : {});
    nt.busy = false; if (my !== nt.seq) return;
    if (!TK.ok(r)) { if (list) { list.setAttribute('aria-busy', 'false'); const li = document.createElement('li'); li.className = 'nt-empty'; li.textContent = r.message || 'دریافت اعلان‌ها ممکن نشد.'; list.replaceChildren(li); } return; }
    nt.items = append ? nt.items.concat(r.items) : r.items; nt.more = r.has_more; nt.bot = r.bot;
    const chat = ntEl('[data-nt-chat]'); if (chat) chat.href = TK.url('/chat?user=' + encodeURIComponent(r.bot));
    ntRender(r); ntCount(r.unread);
  };
  const ntPlace = () => {
    const p = ntEl(), b = TK.qs('#nt-btn'); if (!p || !b) return;
    const r = b.getBoundingClientRect();
    p.style.setProperty('--nt-top', (r.bottom + 8) + 'px');
    p.style.setProperty('--nt-left', Math.max(8, Math.min(r.left + r.width / 2 - p.offsetWidth / 2, window.innerWidth - p.offsetWidth - 8)) + 'px');
  };
  const ntClose = (focus = true) => {
    const p = ntEl(); if (!p || p.hidden) return;
    p.hidden = true; nt.open = false; TK.qs('#nt-btn')?.setAttribute('aria-expanded', 'false');
    if (focus) TK.qs('#nt-btn')?.focus();
  };
  const ntOpen = () => {
    const p = ntEl(); if (!p) return;
    tbMenuClose(false);
    p.hidden = false; nt.open = true; TK.qs('#nt-btn')?.setAttribute('aria-expanded', 'true'); ntPlace();
    ntEl('[data-nt-close]')?.focus({ preventScroll: true });
    ntLoad();
  };
  TK.on('click', '#nt-btn', (e) => { e.stopPropagation(); if (nt.open) ntClose(); else ntOpen(); });
  TK.on('click', '[data-nt-close]', () => ntClose());
  TK.on('click', '[data-nt-more]', () => ntLoad(true));
  TK.on('click', '[data-nt-all]', async () => {
    const r = await TK.post('/notifications/read', { all: '1' });
    if (!TK.ok(r)) return TK.toast(r.message, 'error');
    nt.items.forEach((x) => { x.is_read = true; }); ntRender(); ntCount(r.unread); TK.toast('همه‌ی اعلان‌ها خوانده شد.', 'success');
  });
  TK.on('click', '.nt-a', (e, a) => {
    const x = nt.items.find((i) => i.id === a.dataset.ntId);
    if (x && !x.is_read) { x.is_read = true; TK.post('/notifications/read', { id: x.id }).then((r) => { if (TK.ok(r)) ntCount(r.unread); }); }
    // تسک: در صفحه‌ای که پنجره‌ی جزئیات دارد همان‌جا باز می‌شود؛ وگرنه لینک /tasks?task=… (ناوبری نرم)
    if (a.dataset.ntTask && TK.tasks && TK.qs('#m-detail')) {
      e.preventDefault(); ntClose(false);
      const t = document.createElement('a'); t.hidden = true; t.dataset.openTask = a.dataset.ntTask; document.body.appendChild(t); t.click(); t.remove();
      return;
    }
    ntClose(false);
  });
  document.addEventListener('pointerdown', (e) => { if (nt.open && !e.target.closest('#nt-panel, #nt-btn')) ntClose(false); });
  document.addEventListener('keydown', (e) => { if (e.key === 'Escape' && nt.open) { e.preventDefault(); ntClose(); } });
  window.addEventListener('resize', () => { if (nt.open) ntPlace(); }, { passive: true });
  TK.afterSwap.push(() => { nt.open = false; nt.seq++; });

  // منوهای بازشو (v7.16): «ایجاد» در نوار بالا و منوی حساب پایین سایدبار — دکمه [aria-haspopup=menu][aria-controls] + div.tb-menu
  const MENU_BTN = '.tb-create-btn, [data-user-menu]';
  let tbOpen = null;
  const tbMenuClose = (focus = true) => {
    if (!tbOpen) return; const { m, b } = tbOpen; tbOpen = null;
    m.hidden = true; b.setAttribute('aria-expanded', 'false'); if (focus) b.focus();
  };
  const tbMenuItems = () => (tbOpen ? TK.qsa('[role=menuitem]', tbOpen.m) : []);
  TK.on('click', MENU_BTN, (e, b) => {
    e.stopPropagation(); const m = document.getElementById(b.getAttribute('aria-controls')); if (!m) return;
    const same = tbOpen && tbOpen.m === m; tbMenuClose(false); if (same) return;
    ntClose(false); m.hidden = false; b.setAttribute('aria-expanded', 'true'); tbOpen = { m, b }; tbMenuItems()[0]?.focus();
  });
  TK.on('click', '.tb-menu [role=menuitem]', (e, it) => {
    const k = it.dataset.create;
    if (it.type === 'submit') return;                       // خروج: فرم خودش ارسال می‌شود
    tbMenuClose(false);
    if (k === 'task') { if (TK.tasks?.openNew && TK.qs('#m-task')) TK.tasks.openNew(); else TK.visit(TK.url('/tasks?new=1')); }
    else if (k === 'project') { const b = TK.qs('#btn-new-project'); if (b) { e.preventDefault(); b.click(); } }
  });
  document.addEventListener('pointerdown', (e) => { if (tbOpen && !e.target.closest('.tb-menu, ' + MENU_BTN)) tbMenuClose(false); });
  document.addEventListener('keydown', (e) => {
    if (!tbOpen || !tbOpen.m.contains(document.activeElement)) return;
    const items = tbMenuItems(), i = items.indexOf(document.activeElement);
    if (e.key === 'Escape') { e.preventDefault(); tbMenuClose(); }
    else if (e.key === 'ArrowDown' || e.key === 'ArrowUp') { e.preventDefault(); items[(i + (e.key === 'ArrowDown' ? 1 : -1) + items.length) % items.length]?.focus(); }
    else if (e.key === 'Home' || e.key === 'End') { e.preventDefault(); items[e.key === 'Home' ? 0 : items.length - 1]?.focus(); }
    else if (e.key === 'Tab') tbMenuClose(false);
  });
  TK.afterSwap.push(() => { tbOpen = null; });
  const themeSync = () => {
    const dark = document.documentElement.dataset.mode === 'dark';
    TK.qsa('[data-theme-toggle]').forEach((t) => {
      const lbl = dark ? 'حالت روشن' : 'حالت تیره';
      if (t.classList.contains('tb-ib')) { t.setAttribute('aria-pressed', String(dark)); t.setAttribute('aria-label', lbl); t.title = lbl; }
      const i = t.querySelector('i'); if (i) i.className = 'fa-solid ' + (dark ? 'fa-sun' : 'fa-moon');
      const l = t.querySelector('[data-theme-label]'); if (l) l.textContent = lbl;
    });
  };
  themeSync(); TK.afterSwap.push(themeSync);

  // تغییر روشن ↔ تیره‌ی همان پالت (کوکی دستگاه kx_theme از مسیر پروفایل، بدون بارگذاری دوباره)
  TK.on('click', '[data-theme-toggle]', async (e, b) => {
    const html = document.documentElement, cur = html.dataset.theme || 'violet-dark';
    const next = /-dark$/.test(cur) ? cur.replace(/-dark$/, '-light') : cur.replace(/-light$/, '-dark');
    if (document.body.dataset.layout) {                     // پنل: کوکی دستگاه از مسیر پروفایل
      const r = await TK.post('/profile/appearance', { theme: next });
      if (!TK.ok(r)) return TK.toast(r.message, 'error');
    } else {                                                // ورود/ثبت‌نام (مهمان): همان کوکی kx_theme مستقیم
      document.cookie = 'kx_theme=' + next + '; path=' + (TK.url('/').replace(/\/$/, '') || '/') + '; max-age=31536000; samesite=lax' + (location.protocol === 'https:' ? '; secure' : '');
    }
    const dark = /-dark$/.test(next);
    html.classList.add('theme-switching');
    html.dataset.theme = next; html.dataset.mode = dark ? 'dark' : 'light';
    setTimeout(() => html.classList.remove('theme-switching'), 60);
    themeSync(); tbMenuClose(false);
    document.dispatchEvent(new CustomEvent('tk:theme'));
    const mc = TK.qs('meta[name=theme-color]'); if (mc) mc.content = getComputedStyle(document.body).backgroundColor;
    TK.qsa('input[name=theme]').forEach((x) => { x.checked = x.value === next; });
  });

  if (boot.live && 'Notification' in window && Notification.permission === 'default' && !sessionStorage.getItem('tk_notif_hint')) {
    sessionStorage.setItem('tk_notif_hint', '1');
    setTimeout(() => TK.toast('برای دریافت اعلان پیام جدید و یادآوری تسک روی دستگاه، زنگ بالای صفحه را باز کنید و «اعلان مرورگر» را بزنید.', 'info', 7000), 1500);
  }

  /* ───── دکمه‌ی × پاک‌کردن جستجو ─────
     روی همه‌ی فیلدهای جستجو (.search / .dx-search). جستجوی سمت سرور (فرم GET با پارامتر در آدرس): حذف پارامتر و بازگشت به همه‌ی داده‌ها
     با حفظ بقیه‌ی فیلترها. فیلتر زنده (سمت مرورگر): خالی کردن فیلد و ارسال رویداد input تا فهرست کامل برگردد. */
  const SEARCH_SEL = '.search > input.input, .dx-search > input.input';
  const inUrl = (inp) => {
    const f = inp.form;
    return !!(f && inp.name && (f.getAttribute('method') || 'get').toLowerCase() === 'get' && new URLSearchParams(location.search).get(inp.name));
  };
  const clearBtn = (inp) => inp.parentElement.querySelector(':scope > .search-clear');
  const syncClear = (inp) => { const b = clearBtn(inp); if (b) b.hidden = !(inp.value !== '' || inUrl(inp)); };
  TK.searchClear = (root = document) => TK.qsa(SEARCH_SEL, root).forEach((inp) => {
    if (!clearBtn(inp)) {
      const b = document.createElement('button');
      b.type = 'button'; b.className = 'search-clear'; b.title = 'پاک کردن جستجو'; b.setAttribute('aria-label', 'پاک کردن جستجو');
      b.innerHTML = '<i class="fa-solid fa-xmark"></i>';
      inp.after(b); inp.parentElement.classList.add('has-clear');
    }
    syncClear(inp);
  });
  document.addEventListener('input', (e) => { if (e.target.matches?.(SEARCH_SEL)) syncClear(e.target); });
  TK.on('click', '.search-clear', (e, b) => {
    const inp = b.parentElement.querySelector('input.input');
    if (!inp) return;
    if (inUrl(inp)) {
      const u = new URL(location.href);
      u.searchParams.delete(inp.name); u.searchParams.delete('page');
      TK.visit(u.toString());
      return;
    }
    inp.value = '';
    inp.dispatchEvent(new Event('input', { bubbles: true }));
    syncClear(inp); inp.focus();
  });
  document.addEventListener('tk:ready', () => TK.searchClear());
  // v7.16: منوی «ایجاد» (…?new=1): دکمه‌ی ساخت پیش‌فرض همان صفحه ([data-create-default]) باز می‌شود و پارامتر از آدرس حذف می‌شود
  const createDefault = () => {
    const q = new URLSearchParams(location.search); if (q.get('new') !== '1') return;
    const b = TK.qs('[data-create-default]'); if (!b) return;
    q.delete('new'); history.replaceState(history.state, '', location.pathname + (q.toString() ? '?' + q : '') + location.hash);
    setTimeout(() => b.click(), 0);
  };
  document.addEventListener('tk:ready', createDefault);
  // v7.16 (دمو): رنگ ثابت آواتار هر نفر — hue از نام (title/aria-label/alt یا متن)، با CSSOM (بدون style درون‌خطی)
  const avHue = (el) => {
    if (el.dataset.hue === '1' || el.querySelector('img')) return;
    const row = el.closest('li, .contact, .item, .col-item, .kb-card, a, button, .td-who, .sb-me');
    const k = (el.getAttribute('title') || el.getAttribute('aria-label') || el.dataset.name || (row && row !== el ? row.textContent : '') || el.textContent || '').trim().slice(0, 40);
    let x = 2166136261; for (const ch of k) { x ^= ch.codePointAt(0); x = Math.imul(x, 16777619) >>> 0; }   // FNV-1a: نام‌های نزدیک هم رنگ‌های دور
    const h = x % 360;
    el.style.setProperty('--h', String(h)); el.dataset.hue = '1';
  };
  const avScan = (root) => { if (root.nodeType !== 1) return; if (root.matches('.avatar, .proj-ic')) avHue(root); root.querySelectorAll?.('.avatar, .proj-ic').forEach(avHue); };
  avScan(document.body);
  new MutationObserver((ms) => ms.forEach((m) => m.addedNodes.forEach(avScan))).observe(document.body, { childList: true, subtree: true });
  document.addEventListener('tk:live', () => TK.searchClear());

  /* ───── نوار پیشرفت باریک سبز بالای صفحه ───── */
  TK.progress = (() => {
    let bar = null, timer = null, val = 0;
    const el = () => {
      if (!bar || !bar.isConnected) { bar = document.createElement('div'); bar.id = 'tk-progress'; bar.innerHTML = '<i></i>'; document.body.appendChild(bar); }
      return bar;
    };
    const set = (v) => { val = v; el().firstChild.style.transform = `scaleX(${v})`; };
    return {
      start() {
        clearInterval(timer); const b = el(); b.classList.remove('done'); b.classList.add('on'); set(0.08);
        // پیشروی آهسته تا ~۹۰٪ تا پاسخ برسد
        timer = setInterval(() => set(val + (0.9 - val) * 0.12), 180);
      },
      done() { clearInterval(timer); if (!bar) return; set(1); bar.classList.add('done'); setTimeout(() => bar && bar.classList.remove('on', 'done'), 320); },
    };
  })();

  /*
   * ───── ناوبری نرم (بدون بارگذاری کامل صفحه) ─────
   * کلیک روی لینک‌های داخلی پنل و فرم‌های GET: صفحه‌ی بعد با fetch گرفته و فقط <body> عوض می‌شود (CSS، app.js و حالت مرورگر می‌مانند).
   * هنگام hover روی لینک، صفحه از قبل گرفته می‌شود تا کلیک تقریباً بی‌انتظار باشد.
   * اسکریپت‌های بعد از app.js (widgets و ماژول‌های صفحه) دوباره اجرا می‌شوند؛ شنونده‌های document/window و setIntervalهایی که
   * آن‌ها ساخته‌اند هنگام ترک صفحه حذف می‌شوند تا تکراری نشوند. هر جا شک باشد (layout یا نسخه‌ی app.js متفاوت، redirect، خطا) بارگذاری معمولی.
   */
  const nativeAdd = EventTarget.prototype.addEventListener;
  const nativeInterval = window.setInterval.bind(window);
  const pageScope = { on: false, listeners: [], intervals: [] };
  EventTarget.prototype.addEventListener = function (type, fn, opts) {
    if (pageScope.on && (this === document || this === window || this === window.visualViewport)) pageScope.listeners.push([this, type, fn, opts]);
    return nativeAdd.call(this, type, fn, opts);
  };
  window.setInterval = function (...args) {
    const id = nativeInterval(...args);
    if (pageScope.on) pageScope.intervals.push(id);
    return id;
  };
  const teardown = () => {
    pageScope.listeners.forEach(([t, type, fn, o]) => t.removeEventListener(type, fn, o));
    pageScope.intervals.forEach((id) => clearInterval(id));
    pageScope.listeners = []; pageScope.intervals = [];
    TK.state.chatUser = null;
    // تابع‌هایی که ماژول صفحه روی TK عوض کرده (مثلاً TK.reload در تقویم) به نسخه‌ی هسته برمی‌گردند و افزوده‌های صفحه حذف می‌شوند
    if (coreTK) {
      Object.keys(TK).forEach((k) => { if (!(k in coreTK)) delete TK[k]; });
      Object.entries(coreTK).forEach(([k, v]) => { if (k !== 'csrf') TK[k] = v; });
    }
  };
  let coreTK = null;

  const SKIP = /^\/(?:files|api|meetings|logout|tour|docs|install|push|service-worker|manifest|offline|assets)(?:\/|$)|\.(?:pdf|zip|rar|7z|png|jpe?g|gif|webp|svg|csv|xlsx?|docx?|txt)$/i;
  const basePath = new URL(TK.base || '/', location.origin).pathname.replace(/\/$/, '');
  const navUrl = (href) => {
    // خروج از سند جلسه باید دستگاه‌ها را متوقف و هدرهای محدود صفحهٔ مقصد را دوباره دریافت کند.
    if (document.getElementById('meeting-room')) return null;
    let u;
    try { u = new URL(href, location.href); } catch { return null; }
    if (u.origin !== location.origin || !/^https?:$/.test(u.protocol)) return null;
    const path = basePath && u.pathname.startsWith(basePath) ? u.pathname.slice(basePath.length) || '/' : u.pathname;
    if (basePath && !u.pathname.startsWith(basePath)) return null;
    if (SKIP.test(path)) return null;
    if (u.hash && u.pathname === location.pathname && u.search === location.search) return null;   // پرش داخل همین صفحه
    return u;
  };
  // لینک تسک (data-open-task) در صفحه‌ای که پنجره‌ی جزئیات تسک دارد (TK.tasks)، همان‌جا باز می‌شود نه با ناوبری
  const normalLink = (a, e) => a && a.getAttribute('href') && !a.hasAttribute('download') && (!a.target || a.target === '_self') && !a.closest('[data-no-nav]') && !(a.hasAttribute('data-open-task') && TK.tasks)
    && !(e && (e.defaultPrevented || e.button !== 0 || e.metaKey || e.ctrlKey || e.shiftKey || e.altKey));
  const linkOk = (a, e) => normalLink(a, e) && navUrl(a.href);

  const tourClickKey = 'kx.tour.arrival';
  const rememberTourClick = href => {
    if (!TK.boot().tourAuto) return;
    const url = new URL(href, location.href);
    if (url.origin !== location.origin ||
        (!url.pathname.startsWith(basePath + '/') && url.pathname !== basePath) ||
        url.pathname + url.search === location.pathname + location.search) return;
    try { sessionStorage.setItem(tourClickKey, JSON.stringify({ url: url.pathname + url.search, at: Date.now() })); } catch {}
  };
  TK.consumeTourClick = () => {
    try {
      const marker = JSON.parse(sessionStorage.getItem(tourClickKey));
      sessionStorage.removeItem(tourClickKey);
      return marker?.url === location.pathname + location.search && Date.now() - marker.at < 90000;
    } catch { return false; }
  };

  const cache = new Map();                                 // پیش‌گرفته‌ها: url → { t, p }
  const get = (url) => {
    const hit = cache.get(url);
    if (hit && Date.now() - hit.t < 15000) { cache.delete(url); return hit.p; }
    return fetch(url, { credentials: 'same-origin', redirect: 'manual', headers: { Accept: 'text/html', 'X-Soft-Nav': '1' } })
      .then(async (res) => ({ res, html: res.type === 'opaqueredirect' ? '' : await res.text() }));
  };
  const prefetch = (url) => {
    if (cache.has(url) || cache.size > 20) return;
    const p = get(url);
    cache.set(url, { t: Date.now(), p });
    p.catch(() => cache.delete(url));
  };

  const layoutOf = (doc) => doc.body?.dataset.layout || '';
  const appSrc = (doc) => [...doc.querySelectorAll('script[src]')].find((s) => /\/js\/app\.js/.test(s.getAttribute('src')))?.getAttribute('src') || '';
  const APP_SRC = appSrc(document);                       // نسخه‌ی app.js همین صفحه (بعد از جابه‌جایی‌ها دیگر در DOM نیست)
  let navSeq = 0;
  let pageIndex = 0;
  let pageEntry = null;
  let leavePrompt = null;
  const historyIndex = () => window.navigation?.currentEntry?.index ?? history.state?.tkIndex;
  const rememberPageEntry = () => {
    pageIndex = historyIndex() ?? pageIndex;
    pageEntry = { url: location.href, state: history.state };
  };
  const canLeave = async () => {
    if (!TK.leaveGuard?.()) return true;
    if (leavePrompt) return false;
    const message = 'تغییرات ذخیره نشده‌اند؛ از این صفحه خارج می‌شوید؟';
    const options = { okText: 'خروج بدون ذخیره' };
    const confirm = TK.leaveGuard.confirm || TK.confirm;
    leavePrompt = confirm(message, options);
    try { return await leavePrompt; } finally { leavePrompt = null; }
  };

  TK.visit = async (href, { push = true, scroll = 0, checkedLeave = false, preserveBoard = false, tourClick = false } = {}) => {
    const u = navUrl(href);
    if (!u || !document.body.dataset.layout) { location.href = href; return; }
    if (!checkedLeave && !(await canLeave())) return;
    if (tourClick) rememberTourClick(u.href);
    const url = u.toString(), seq = ++navSeq;
    TK.progress.start();
    let out;
    try { out = await get(url); } catch { location.href = url; return; }
    if (seq !== navSeq) return;                            // کلیک جدیدتری آمده
    const { res, html } = out;
    const type = res.headers.get('content-type') || '';
    if (res.type === 'opaqueredirect' || !type.includes('text/html') || res.status >= 500 || !html) { location.href = url; return; }
    const doc = new DOMParser().parseFromString(html, 'text/html');
    if (layoutOf(doc) !== layoutOf(document) || appSrc(doc) !== APP_SRC) { location.href = url; return; }

    const boardViewport = preserveBoard && url === location.href ? captureBoardViewport() : null;
    if (push) history.replaceState({ ...(history.state || {}), tkScroll: window.scrollY }, '');
    TK.qsa('.modal.open').forEach((m) => m.classList.remove('open'));
    document.body.style.overflow = '';
    teardown();

    // سر صفحه: عنوان، تم، توکن CSRF
    document.title = doc.title;
    ['data-theme', 'data-mode', 'lang', 'dir'].forEach((k) => { const v = doc.documentElement.getAttribute(k); if (v !== null) document.documentElement.setAttribute(k, v); });
    const csrf = doc.querySelector('meta[name="csrf-token"]')?.content;
    if (csrf) { TK.csrf = csrf; const m = document.querySelector('meta[name="csrf-token"]'); if (m) m.content = csrf; }

    // بدنه: اسکریپت‌های فایل جدا می‌شوند تا به ترتیب دوباره اجرا شوند؛ toastها و نوار پیشرفت می‌مانند
    const srcs = [...doc.body.querySelectorAll('script[src]')].map((sc) => { const v = sc.getAttribute('src'); sc.remove(); return v; })
      .filter((v) => !/\/js\/app\.js/.test(v));
    const keep = TK.qsa('body > .toasts, body > #tk-progress');
    document.body.className = doc.body.className;
    [...doc.body.attributes].forEach((a) => document.body.setAttribute(a.name, a.value));
    document.body.replaceChildren(...[...doc.body.childNodes].map((n) => document.adoptNode(n)), ...keep);

    if (push) history.pushState({ tk: 1, tkIndex: pageIndex + 1 }, '', url);
    rememberPageEntry();
    TK.pagePath = location.pathname + location.search;      // صفحه‌ی بارشده (برای نادیده گرفتن popstateِ فقط-hash)
    window.scrollTo(0, scroll);

    pageScope.on = true;
    for (const src of srcs) {
      await new Promise((ok) => { const sc = document.createElement('script'); sc.src = src; sc.async = false; sc.onload = sc.onerror = ok; document.body.appendChild(sc); });
    }
    TK.afterSwap.forEach((fn) => { try { fn(); } catch (err) { console.error(err); } });
    document.dispatchEvent(new CustomEvent('tk:ready'));
    restoreBoardViewport(boardViewport);
    TK.progress.done();
  };

  if (document.body?.dataset.layout) {
    TK.pagePath = location.pathname + location.search;
    history.scrollRestoration = 'manual';
    if (history.state?.tkIndex == null) history.replaceState({ ...(history.state || {}), tk: 1, tkIndex: 0 }, '');
    rememberPageEntry();
    TK.on('click', 'a[href]', (e, a) => {
      if (!normalLink(a, e)) return;
      if (!navUrl(a.href)) { if (e.isTrusted) rememberTourClick(a.href); return; }
      e.preventDefault();
      TK.qs('.sidebar')?.classList.remove('open'); TK.qs('.overlay')?.classList.remove('show'); TK.visit(a.href, { tourClick: e.isTrusted });
    });
    // فرم‌های GET (جستجو و فیلترها) هم بدون بارگذاری
    TK.on('submit', 'form', (e, f) => {
      if (e.defaultPrevented || f.hasAttribute('data-ajax') || (f.getAttribute('method') || 'get').toLowerCase() !== 'get' || f.closest('[data-no-nav]')) return;
      const u = navUrl(f.getAttribute('action') || location.pathname); if (!u) return;
      e.preventDefault();
      const q = new URLSearchParams(); new FormData(f, e.submitter).forEach((v, k) => typeof v === 'string' && q.append(k, v));
      u.search = q.toString();
      TK.visit(u.toString());
    });
    // پیش‌گرفتن صفحه با hover/لمس (کمترین انتظار هنگام کلیک)
    let hoverT = null;
    document.addEventListener('mouseover', (e) => {
      const a = e.target.closest?.('a[href]'); if (!linkOk(a)) return;
      clearTimeout(hoverT); hoverT = setTimeout(() => prefetch(navUrl(a.href).toString()), 65);
    });
    document.addEventListener('mouseout', (e) => { if (e.target.closest?.('a[href]')) clearTimeout(hoverT); });
    document.addEventListener('touchstart', (e) => { const a = e.target.closest?.('a[href]'); if (linkOk(a)) prefetch(navUrl(a.href).toString()); }, { passive: true });
    // فقط تغییر hash (مثلاً بخش‌های پروفایل) صفحه را دوباره نمی‌گیرد؛ قبلاً popstate ← visit ← location.href ← popstate حلقه می‌شد (v5.14)
    window.addEventListener('popstate', async (e) => {
      if (location.pathname + location.search === TK.pagePath) { rememberPageEntry(); return; }
      if (leavePrompt) return;
      if (!(await canLeave())) {
        const index = historyIndex();
        if (index != null && pageIndex !== index) history.go(pageIndex - index);
        else if (pageEntry) history.pushState(pageEntry.state, '', pageEntry.url);
        return;
      }
      TK.visit(location.href, { push: false, scroll: history.state?.tkScroll || 0, checkedLeave: true });
    });
    // بارگذاری معمولی (لینک‌های خارج از ناوبری نرم، فرم‌های POST) هم نوار پیشرفت دارد
    window.addEventListener('beforeunload', (event) => {
      if (event.defaultPrevented || TK.leaveGuard?.()) return;
      TK.progress.start();
    });
    window.addEventListener('pageshow', (e) => { if (e.persisted) TK.progress.done(); });
  } else {
    TK.visit = (href) => { location.href = href; };
  }

  /* ───── نشانه‌ی اسکرول افقی تب‌ها (UI-002 v7.3) ─────
     ردیف‌های تب/چیپ که در موبایل جا نمی‌شوند: لبه‌ی محوشونده سمتی که هنوز ادامه دارد (sh-s / sh-e) و تب فعال در دید. */
  const SH_SEL = '.tabs, .pf-nav, .t-chips, .t-fgrp';
  const shPaint = (el) => {
    const max = el.scrollWidth - el.clientWidth;
    if (max <= 2) { el.classList.remove('sh-s', 'sh-e'); return; }
    const pos = Math.abs(el.scrollLeft);                      // RTL: صفر = لبه‌ی راست (شروع)
    el.classList.toggle('sh-s', pos > 2);
    el.classList.toggle('sh-e', pos < max - 2);
  };
  TK.scrollHints = () => TK.qsa(SH_SEL).forEach((el) => {
    const act = el.querySelector('.active, .on, [aria-current="page"], [aria-selected="true"]');
    if (act && el.scrollWidth > el.clientWidth) {
      const er = el.getBoundingClientRect(), ar = act.getBoundingClientRect();
      if (ar.left < er.left || ar.right > er.right) el.scrollLeft += ar.left < er.left ? ar.left - er.left - 12 : ar.right - er.right + 12;
    }
    shPaint(el);
  });
  document.addEventListener('scroll', (e) => { if (e.target.matches?.(SH_SEL)) shPaint(e.target); }, { capture: true, passive: true });
  window.addEventListener('resize', () => TK.scrollHints(), { passive: true });
  TK.afterSwap.push(TK.scrollHints);
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', TK.scrollHints); else TK.scrollHints();

  /* ───── Page module loader ─────
     ماژول‌های صفحه بعد از app.js لود می‌شوند؛ پس رویداد باید بعد از اجرای همه‌ی اسکریپت‌ها (DOMContentLoaded) ارسال شود.
     از این‌جا به بعد شنونده‌های document/window و setIntervalها مال «صفحه» هستند (widgets و ماژول‌ها) و با ترک صفحه حذف می‌شوند. */
  const fireReady = () => document.dispatchEvent(new CustomEvent('tk:ready'));
  if (document.body?.dataset.layout) { coreTK = { ...TK }; pageScope.on = true; }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', fireReady);
  else setTimeout(fireReady, 0);
})();
