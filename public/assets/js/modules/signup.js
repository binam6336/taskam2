document.addEventListener('tk:ready', () => {
  const form = document.getElementById('form-register');
  if (!form) return;

  const steps = [...form.querySelectorAll('[data-register-step]')];
  const next = form.querySelector('[data-register-next]');
  const back = form.querySelector('[data-register-back]');
  const skipEmail = form.querySelector('[data-register-skip-email]');
  const submit = form.querySelector('[data-register-submit]');
  const progress = form.querySelector('[data-register-progress]');
  const progressLabel = progress.querySelector('[data-register-step-label]');
  const presets = [...form.querySelectorAll('[name="avatar_preset"]')];
  const upload = form.elements.avatar;
  const filename = form.querySelector('[data-register-filename]');
  const avatarError = form.querySelector('[data-register-avatar-error]');
  const last = steps.length - 1;
  let active = 0;
  let sending = false;
  form.noValidate = true;

  const digits = value => value.replace(/[۰-۹]/g, digit => '۰۱۲۳۴۵۶۷۸۹'.indexOf(digit))
    .replace(/[٠-٩]/g, digit => '٠١٢٣٤٥٦٧٨٩'.indexOf(digit));
  const canonicalMobile = value => digits(value).replace(/[\s-]+/g, '')
    .replace(/^(?:\+98|0098)/, '0')
    .replace(/^9([0-9]{9})$/, '09$1');

  const show = (step, focus = true) => {
    active = step;
    steps.forEach((section, index) => { section.hidden = index !== active; });
    next.hidden = step === last;
    next.textContent = step === 2 ? 'ثبت ایمیل و ادامه' : 'ادامه';
    submit.hidden = step !== last;
    back.hidden = step === 0;
    skipEmail.hidden = step !== 2;
    progress.hidden = false;
    progress.querySelector('progress').value = step + 1;
    progressLabel.textContent = 'مرحلهٔ ' + TK.fa(step + 1) + ' از ' + TK.fa(steps.length);
    if (focus) steps[step].querySelector('h2').focus();
  };

  const invalidField = field => {
    const { name, value } = field;
    if (name === 'first_name' || name === 'last_name') {
      return !value.trim() || /[<>\u0000-\u001f]/u.test(value) ? 'نام و نام‌خانوادگی نامعتبر است.' : '';
    }
    if (name === 'mobile') return /^09[0-9]{9}$/.test(canonicalMobile(value)) ? '' : 'شماره موبایل باید با فرمت ۰۹xxxxxxxxx باشد.';
    if (name === 'password') {
      if (value.length < 8) return 'رمز عبور باید حداقل ۸ کاراکتر باشد.';
      if (new TextEncoder().encode(value).length > 128) return 'رمز عبور بیش از حد طولانی است.';
      if (!/\p{L}/u.test(value) || !/\d/.test(digits(value))) return 'رمز عبور باید شامل حداقل یک حرف و یک عدد باشد.';
    }
    if (name === 'password_confirm' && value !== form.elements.password.value) return 'تکرار رمز عبور مطابقت ندارد.';
    return '';
  };

  const validate = step => {
    if (step === last) {
      const file = upload.files[0];
      if (!file && !presets.some(input => input.checked)) {
        avatarError.textContent = 'یک آواتار انتخاب کنید یا تصویر شخصی آپلود کنید.';
        avatarError.hidden = false;
        presets[0].focus();
        return false;
      }
      if (file && file.size > 2 * 1024 * 1024) {
        avatarError.textContent = 'حجم تصویر نباید بیشتر از ۲ مگابایت باشد.';
        avatarError.hidden = false;
        upload.focus();
        return false;
      }
      return true;
    }
    for (const field of steps[step].querySelectorAll('input')) {
      field.setCustomValidity(invalidField(field));
      if (!field.checkValidity()) {
        if (active !== step) show(step, false);
        field.reportValidity();
        return false;
      }
    }
    if (step === 1) form.elements.mobile.value = canonicalMobile(form.elements.mobile.value);
    return true;
  };

  const advance = () => { if (active < last && validate(active)) show(active + 1); };
  next.addEventListener('click', advance);
  back.addEventListener('click', () => { if (active > 0) show(active - 1); });
  skipEmail.addEventListener('click', () => {
    form.elements.email.value = '';
    form.elements.email.setCustomValidity('');
    show(3);
  });
  form.addEventListener('input', event => { event.target.setCustomValidity?.(''); });
  form.addEventListener('keydown', event => {
    if (event.key === 'Enter' && !event.isComposing && active < last && event.target.matches('input')) {
      event.preventDefault();
      advance();
    }
  });
  const updateAvatar = () => {
    const file = upload.files[0];
    filename.textContent = file ? file.name : '';
    filename.hidden = !file;
    avatarError.hidden = true;
  };
  upload.addEventListener('change', () => {
    if (upload.files.length) presets.forEach(input => { input.checked = false; });
    updateAvatar();
  });
  presets.forEach(input => input.addEventListener('change', () => {
    upload.value = '';
    updateAvatar();
  }));
  form.addEventListener('submit', event => {
    if (active < last || sending) {
      event.preventDefault();
      if (!sending) advance();
      return;
    }
    for (let step = 0; step <= last; step++) {
      if (!validate(step)) {
        event.preventDefault();
        return;
      }
    }
    sending = true;
    submit.disabled = true;
    submit.textContent = 'در حال ساخت حساب…';
  });
  window.addEventListener('pageshow', event => {
    if (!event.persisted) return;
    sending = false;
    submit.disabled = false;
    submit.textContent = 'تکمیل و ساخت حساب';
  });

  show(Math.min(last, Math.max(0, Number(form.dataset.registerStart) - 1 || 0)), false);
});
