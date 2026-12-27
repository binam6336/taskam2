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
  function change(style, color) {
    state = {style, color};
    try { localStorage.setItem(key, JSON.stringify(state)); } catch {}
    apply();
    sync(true);
    // قرارداد موجود نمودارها و ویجت‌ها؛ نیاز به بارگذاری صفحه نیست.
    document.dispatchEvent(new CustomEvent('tk:theme'));
  }

  // قبل از اولین paint؛ این اسکریپت فقط در head پنل کاربر قرار دارد.
  apply();
  document.addEventListener('DOMContentLoaded', () => sync());
  document.addEventListener('tk:ready', () => { apply(); sync(); });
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
