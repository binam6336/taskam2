/* آزمایشگاه مستقل ظاهر پنل کاربر؛ بدون درخواست شبکه یا تغییر تنظیمات حساب. */
(() => {
  'use strict';
  const root = document.documentElement;
  const styles = new Set(['glass', 'dark', 'spatial', 'aurora', 'editorial', 'original']);
  const colors = new Set(['violet', 'indigo', 'blue', 'cyan', 'teal', 'emerald', 'lime', 'amber', 'coral', 'rose']);
  const base = document.querySelector('meta[name="base-url"]')?.content || '/';
  const key = 'karlix.design-demo.v1:' + base;
  let state = { style: 'glass', color: 'violet' };
  try {
    const saved = JSON.parse(localStorage.getItem(key) || 'null');
    if (styles.has(saved?.style)) state.style = saved.style;
    if (colors.has(saved?.color)) state.color = saved.color;
  } catch { /* مرورگر خصوصی یا ذخیره‌سازی در دسترس نیست */ }

  function apply() {
    if (state.style === 'original') delete root.dataset.demoStyle;
    else root.dataset.demoStyle = state.style;
    if (state.style === 'original' && state.color === 'violet') delete root.dataset.demoColor;
    else root.dataset.demoColor = state.color;
  }
  function sync(announce = false) {
    const lab = document.getElementById('design-lab');
    if (!lab) return;
    let title = 'ظاهر اصلی', colorName = '';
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
    lab.querySelector('[data-demo-reset]').setAttribute('aria-pressed', String(state.style === 'original' && state.color === 'violet'));
    if (announce) lab.querySelector('[data-demo-status]').textContent = title + ' · ' + colorName + ' فعال شد.';
    else lab.querySelector('[data-demo-status]').textContent = title + ' · ' + colorName;
  }
  // حرکت تنها هنگام اشارهٔ ماوس؛ بدون loop دائمی، observer یا تغییر هندسهٔ صفحه.
  const finePointer = matchMedia('(hover: hover) and (pointer: fine)');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const tiltSelector = '.dash-stats > .stat, .dash-insights > .card, .dash-side > .dash-suggest, .design-style';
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
      const limit = large ? 1.65 : 3.2;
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

  function change(style, color) {
    const styleChanged = state.style !== style;
    clearTilt();
    state = {style, color};
    try { localStorage.setItem(key, JSON.stringify(state)); } catch {}
    apply();
    sync(true);
    if (styleChanged) entrance(true);
    // قرارداد موجود نمودارها و ویجت‌ها؛ نیاز به بارگذاری صفحه نیست.
    document.dispatchEvent(new CustomEvent('tk:theme'));
  }

  // قبل از اولین paint؛ این اسکریپت فقط در head پنل کاربر قرار دارد.
  apply();
  document.addEventListener('DOMContentLoaded', () => { sync(); entrance(); });
  document.addEventListener('tk:ready', () => { apply(); sync(); entrance(); });
  // یک listener دائمی، حتی اگر بدنه در ناوبری نرم جایگزین شود.
  document.addEventListener('click', event => {
    const button = event.target.closest?.('#design-lab button');
    if (!button) return;
    const style = button.dataset.demoSelectStyle;
    const color = button.dataset.demoSelectColor;
    if (styles.has(style)) change(style, state.color);
    else if (colors.has(color)) change(state.style, color);
    else if (button.hasAttribute('data-demo-reset')) change('original', 'violet');
  });
})();
