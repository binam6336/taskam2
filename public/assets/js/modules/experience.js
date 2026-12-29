/* تجربهٔ شاخهٔ آزمایشی؛ تنها نمایش و ناوبری. درخواست‌ها و مجوزها همان مسیرهای برنامه‌اند. */
document.addEventListener('tk:ready', () => {
  const form = TK.qs('#f-project');
  if (form) {
    const basics = form.querySelector('[data-ux-project-stage="basics"]');
    const people = form.querySelector('[data-ux-project-stage="people"]');
    const next = form.querySelector('[data-ux-project-next]'), back = form.querySelector('[data-ux-project-back]'), save = form.querySelector('[data-ux-project-save]');
    const steps = form.querySelector('[data-ux-project-steps]');
    const progress = steps.querySelector('[data-ux-project-progress]');
    let wizard = false;
    const stage = n => {
      basics.hidden = n === 2; people.hidden = n === 1; next.hidden = n !== 1; save.hidden = n === 1; back.hidden = n !== 2;
      steps.hidden = false;
      steps.dataset.uxProjectSteps = String(n);
      progress.textContent = n === 1 ? '۱ از ۲ · نام پروژه' : '۲ از ۲ · دعوت همکاران (اختیاری)';
      (n === 1 ? form.elements.project_title : people.querySelector('#project-members-label'))?.focus();
    };
    TK.qs('#btn-new-project').addEventListener('click', () => {
      wizard = true;
      save.textContent = 'ساخت پروژه';
      stage(1);
    });
    next.addEventListener('click', () => { if (form.elements.project_title.reportValidity()) stage(2); });
    back.addEventListener('click', () => stage(1));
    form.addEventListener('submit', e => {
      if (wizard && !basics.hidden) { e.preventDefault(); e.stopImmediatePropagation(); if (form.elements.project_title.reportValidity()) stage(2); }
    }, true);
    TK.on('click','[data-edit-proj]', () => {wizard = false; basics.hidden = people.hidden = false;next.hidden = back.hidden = steps.hidden = true;save.hidden = false;save.textContent = 'ذخیرهٔ تغییرات';});
  }
  // Extra card metadata is available on demand; never rebuild cards/drag targets.
  TK.on('click','[data-ux-board-density]',(e,b)=>{
    const board=TK.qs('#kb-board');if(!board)return;
    const expanded=b.getAttribute('aria-pressed')!=='true';b.setAttribute('aria-pressed',String(expanded));board.classList.toggle('ux-expanded',expanded);
    b.textContent=expanded?'کارت خلاصه':'جزئیات کارت‌ها';
  });
});
