/* حرکت محدود پوستهٔ نهایی؛ هیچ انتخاب سبک یا رنگی وجود ندارد. */
(() => {
  'use strict';
  const root = document.documentElement;
  // تنظیمات آزمایشگاه قدیمی دیگر روی ظاهر نهایی تأثیر ندارند.
  try { localStorage.removeItem('karlix.design-demo.v1:' + (document.querySelector('meta[name=base-url]')?.content || '/')); } catch {}
  // حرکت تنها هنگام اشارهٔ ماوس؛ بدون loop دائمی، observer یا تغییر هندسهٔ صفحه.
  const finePointer = matchMedia('(hover: hover) and (pointer: fine)');
  const reducedMotion = matchMedia('(prefers-reduced-motion: reduce)');
  const tiltSelector = '.dash-stats > .stat, .dash-insights > .card, .dash-side > .dash-suggest';
  const enterSelector = '.dash-head, .dash-stats > .stat, .dash-insights > .card, .dash-col > .card, .dash-side > .card';
  let activeCard = null, bounds = null, frame = 0, pointer = null;
  let enteredPage = null, enteredStyle = null, entryTimer = 0;
  let entering = [];
  const canTilt = () =>  !document.hidden &&
    finePointer.matches && !reducedMotion.matches && document.body?.classList.contains('page-dashboard');
  const clearTilt = () => {
    if (frame) cancelAnimationFrame(frame);
    frame = 0; pointer = null; bounds = null;
    if (activeCard) {
      activeCard.removeAttribute('data-aurora-tilting');
      for (const prop of ['--ui-rx', '--ui-ry', '--ui-rz', '--ui-z']) activeCard.style.removeProperty(prop);
    }
    activeCard = null;
  };
  const clearEntrance = () => {
    clearTimeout(entryTimer);
    entryTimer = 0;
    entering.forEach(card => card.removeAttribute('data-aurora-enter'));
    entering = [];
  };
  function entrance(force = false) {
    const page = document.querySelector('.kx-dashboard-overview');
    if (!force && enteredPage === page && enteredStyle === 'aurora') return;
    clearTilt();
    clearEntrance();
    enteredPage = page;
    enteredStyle = 'aurora';
    if (reducedMotion.matches || document.hidden || !page) return;
    // فقط کارت‌های نزدیک viewport، نه صدها ردیف تسک؛ ورود اختیاری و کوتاه.
    entering = Array.from(document.querySelectorAll('body.page-dashboard ' + enterSelector.split(', ').join(', body.page-dashboard ')))
      .filter(card => {
        const rect = card.getBoundingClientRect();
        return rect.bottom > 0 && rect.top < innerHeight + 80 && rect.width > 0;
      }).slice(0, 10);
    entering.forEach(card => card.setAttribute('data-aurora-enter', ''));
    entryTimer = setTimeout(clearEntrance, 480);
  }
  function moveCard(event) {
    if (!canTilt() || event.pointerType !== 'mouse') return;
    const card = event.target.closest?.(tiltSelector);
    if (!card || !card.isConnected || card.closest('[hidden]') ||
        card.matches('[data-aurora-enter]') || card.contains(document.activeElement) ||
        event.buttons) {
      clearTilt();
      return;
    }
    if (activeCard !== card) {
      clearTilt();
      activeCard = card;
      bounds = card.getBoundingClientRect();
      if (!bounds.width || !bounds.height) { clearTilt(); return; }
      activeCard.setAttribute('data-aurora-tilting', '');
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
      activeCard.style.setProperty('--ui-rx', (-y * limit).toFixed(2) + 'deg');
      activeCard.style.setProperty('--ui-ry', (x * limit).toFixed(2) + 'deg');
      activeCard.style.setProperty('--ui-rz', (x * y * .38).toFixed(2) + 'deg');
      activeCard.style.setProperty('--ui-z', large ? '5px' : '9px');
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
    root.toggleAttribute('data-aurora-page-hidden', document.hidden);
    if (document.hidden) { clearTilt(); clearEntrance(); }
  });
  finePointer.addEventListener('change', clearTilt);
  reducedMotion.addEventListener('change', () => { clearTilt(); clearEntrance(); });


  document.addEventListener('DOMContentLoaded', () => entrance());
  document.addEventListener('tk:ready', () => entrance());
})();
