/* آزمایشگاه مستقل ظاهر پنل کاربر؛ بدون درخواست شبکه یا تغییر تنظیمات حساب. */
(() => {
  'use strict';
  const root = document.documentElement;
  const styles = new Set(['glass', 'aurora']);
  const colors = new Set(['violet', 'indigo', 'blue', 'cyan', 'teal', 'emerald', 'lime', 'amber', 'coral', 'rose']);
  const base = document.querySelector('meta[name="base-url"]')?.content || '/';
  const key = 'karlix.design-demo.v1:' + base;
  let state = { style: 'glass', color: 'violet', secondary: 'cyan' };
  try {
    const saved = JSON.parse(localStorage.getItem(key) || 'null');
    if (styles.has(saved?.style)) state.style = saved.style;
    if (colors.has(saved?.color)) state.color = saved.color;
    if (colors.has(saved?.secondary)) state.secondary = saved.secondary;
  } catch { /* مرورگر خصوصی یا ذخیره‌سازی در دسترس نیست */ }

  // انتخاب‌های حذف‌شده با حفظ رنگ به سبک معتبر تبدیل و پایدار می‌شوند.
  try { localStorage.setItem(key, JSON.stringify(state)); } catch {}
  function apply() {
    root.dataset.demoStyle = state.style;
    root.dataset.demoColor = state.color;
    root.dataset.demoSecondary = state.secondary;
  }
  function sync(announce = false) {
    const lab = document.getElementById('design-lab');
    if (!lab) return;
    let title = '', colorName = '';
    lab.querySelectorAll('[data-demo-select-style]').forEach(button => {
      const current = button.dataset.demoSelectStyle === state.style;
      button.setAttribute('aria-pressed', String(current));
      if (current) title = button.querySelector('.design-style-name').textContent;
    });
    lab.querySelectorAll('[data-demo-select-color]').forEach(button => {
      const current = button.dataset.demoSelectColor === state.color;
      button.setAttribute('aria-pressed', String(current));
      if (current) colorName = button.getAttribute('aria-label');
    });
    lab.querySelector('[data-demo-color-name]').textContent = colorName;
    let secondaryName = '';
    lab.querySelectorAll('[data-demo-select-secondary]').forEach(button => {
      const current = button.dataset.demoSelectSecondary === state.secondary;
      button.setAttribute('aria-pressed', String(current));
      if (current) secondaryName = button.title;
    });
    lab.querySelector('[data-demo-secondary-name]').textContent = secondaryName;
    lab.querySelector('[data-demo-status]').textContent = title + ' · اولیه: ' + colorName + ' · ثانویه: ' + secondaryName + (announce ? ' فعال شد.' : '');
  }
  // حرکت تنها هنگام اشارهٔ ماوس؛ بدون loop دائمی، observer یا تغییر هندسهٔ صفحه.
  const finePointer = matchMedia('(hover: hover) and (pointer: fine)');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const tiltSelector = '.dash-stats > .stat, .dash-insights > .card, .dash-side > .dash-suggest';
  const enterSelector = '.dash-head, .dash-stats > .stat, .dash-insights > .card, .dash-col > .card, .dash-side > .card';
  let activeCard = null, bounds = null, frame = 0, pointer = null;
  let enteredPage = null, enteredStyle = null, entryTimer = 0;
  let entering = [];
  const canTilt = () => state.style === 'aurora' && !document.hidden &&
    finePointer.matches && !reducedMotion.matches && document.body?.classList.contains('page-dashboard');
  const clearTilt = () => {
    if (frame) cancelAnimationFrame(frame);
    frame = 0; pointer = null; bounds = null;
    if (activeCard) {
      activeCard.removeAttribute('data-demo-tilting');
      for (const prop of ['--demo-rx', '--demo-ry', '--demo-rz', '--demo-z']) activeCard.style.removeProperty(prop);
    }
    activeCard = null;
  };
  const clearEntrance = () => {
    clearTimeout(entryTimer);
    entryTimer = 0;
    entering.forEach(card => card.removeAttribute('data-demo-enter'));
    entering = [];
  };
  function entrance(force = false) {
    const page = document.querySelector('.kx-dashboard-overview');
    if (!force && enteredPage === page && enteredStyle === state.style) return;
    clearTilt();
    clearEntrance();
    enteredPage = page;
    enteredStyle = state.style;
    if (state.style !== 'aurora' || reducedMotion.matches || document.hidden || !page) return;
    // فقط کارت‌های نزدیک viewport، نه صدها ردیف تسک؛ ورود اختیاری و کوتاه.
    entering = Array.from(document.querySelectorAll('body.page-dashboard ' + enterSelector.split(', ').join(', body.page-dashboard ')))
      .filter(card => {
        const rect = card.getBoundingClientRect();
        return rect.bottom > 0 && rect.top < innerHeight + 80 && rect.width > 0;
      }).slice(0, 10);
    entering.forEach(card => card.setAttribute('data-demo-enter', ''));
    entryTimer = setTimeout(clearEntrance, 480);
  }
  function moveCard(event) {
    if (!canTilt() || event.pointerType !== 'mouse') return;
    const card = event.target.closest?.(tiltSelector);
    if (!card || !card.isConnected || card.closest('[hidden]') ||
        card.matches('[data-demo-enter]') || card.contains(document.activeElement) ||
        event.buttons) {
      clearTilt();
      return;
    }
    if (activeCard !== card) {
      clearTilt();
      activeCard = card;
      bounds = card.getBoundingClientRect();
      if (!bounds.width || !bounds.height) { clearTilt(); return; }
      activeCard.setAttribute('data-demo-tilting', '');
    }
    pointer = {x:event.clientX, y:event.clientY};
    if (frame) return;
    frame = requestAnimationFrame(() => {
      frame = 0;
      if (!activeCard?.isConnected || !canTilt() || !pointer || !bounds) { clearTilt(); return; }
      const clamp = value => Math.max(-1, Math.min(1, value));
      const x = clamp((pointer.x - bounds.left) / bounds.width * 2 - 1);
      const y = clamp((pointer.y - bounds.top) / bounds.height * 2 - 1);
      const large = bounds.width > 420 || bounds.height > 260;
      const limit = large ? 1 : 1.8;
      activeCard.style.setProperty('--demo-rx', (-y * limit).toFixed(2) + 'deg');
      activeCard.style.setProperty('--demo-ry', (x * limit).toFixed(2) + 'deg');
      activeCard.style.setProperty('--demo-rz', (x * y * .38).toFixed(2) + 'deg');
      activeCard.style.setProperty('--demo-z', large ? '5px' : '9px');
    });
  }
  // Delegation: حتی پس از تعویض محتوای پنل، فقط یک مجموعه listener وجود دارد.
  document.addEventListener('pointermove', moveCard, {passive:true});
  document.addEventListener('pointerout', event => {
    if (activeCard && !activeCard.contains(event.relatedTarget)) clearTilt();
  }, {passive:true});
  document.addEventListener('pointercancel', clearTilt, {passive:true});
  document.addEventListener('scroll', clearTilt, {capture:true, passive:true});
  document.addEventListener('focusin', clearTilt);
  window.addEventListener('resize', clearTilt, {passive:true});
  window.addEventListener('blur', clearTilt);
  document.addEventListener('visibilitychange', () => {
    root.toggleAttribute('data-demo-page-hidden', document.hidden);
    if (document.hidden) { clearTilt(); clearEntrance(); }
  });
  finePointer.addEventListener('change', clearTilt);
  reducedMotion.addEventListener('change', () => { clearTilt(); clearEntrance(); });

  function change(style, color, secondary = state.secondary) {
    const styleChanged = state.style !== style;
    clearTilt();
    state = {style, color, secondary};
    try { localStorage.setItem(key, JSON.stringify(state)); } catch {}
    apply();
    sync(true);
    if (styleChanged) entrance(true);
    // قرارداد موجود نمودارها و ویجت‌ها؛ نیاز به بارگذاری صفحه نیست.
    document.dispatchEvent(new CustomEvent('tk:theme'));
  }

  window.addEventListener('storage', event => {
    if (event.key !== key) return;
    try {
      const saved = JSON.parse(event.newValue);
      if (styles.has(saved?.style) && colors.has(saved?.color)) {
        clearTilt(); state = {style:saved.style,color:saved.color,secondary:colors.has(saved.secondary)?saved.secondary:'cyan'}; apply(); sync();
        document.dispatchEvent(new CustomEvent('tk:theme'));
      }
    } catch {}
  });
  document.addEventListener('keydown', event => {
    if (event.key !== 'Escape') return;
    const menu = document.querySelector('.design-colors[open]');
    if (menu) { menu.open = false; menu.querySelector('summary').focus(); }
  });
  // پیش از اولین paint در head هر دو پنل؛ تعویض سبک هیچ محتوایی را جایگزین نمی‌کند.
  apply();
  document.addEventListener('DOMContentLoaded', () => { sync(); entrance(); });
  document.addEventListener('tk:ready', () => { apply(); sync(); entrance(); });
  // یک listener دائمی، حتی اگر بدنه در ناوبری نرم جایگزین شود.
  document.addEventListener('click', event => {
    document.querySelectorAll('.design-colors[open]').forEach(menu => { if (!menu.contains(event.target)) menu.open = false; });
    const button = event.target.closest?.('#design-lab button');
    if (!button) return;
    const style = button.dataset.demoSelectStyle;
    const color = button.dataset.demoSelectColor;
    const secondary = button.dataset.demoSelectSecondary;
    if (styles.has(style)) change(style, state.color);
    else if (colors.has(color)) change(state.style, color);
    else if (colors.has(secondary)) change(state.style, state.color, secondary);
    else if (button.hasAttribute('data-demo-reset')) change('glass', 'violet', 'cyan');
  });
})();
