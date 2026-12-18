(() => {
  const user = document.querySelector('#user_login');
  const pass = document.querySelector('#user_pass');
  const sky = document.querySelector('.ol-sky');
  const hint = document.getElementById('ol-digit');
  const help = document.querySelector('#nav .ol-support-link');
  const row = document.querySelector('#loginform .forgetmenot');
  if (help && row && !help.parentElement.querySelector('a:not(.ol-support-link)')) {
    const nav = help.parentElement;
    row.append(help);
    if (!nav.textContent.trim() && !nav.children.length) nav.hidden = true;
  }
  if (user && hint) {
    user.closest('p')?.after(hint);
    user.setAttribute('aria-describedby', [user.getAttribute('aria-describedby'), hint.id].filter(Boolean).join(' '));
  }
  document.querySelector('#login_error')?.setAttribute('role','alert');

  const form = document.querySelector('#loginform, #lostpasswordform');
  if (!form) return;
  const button = form.querySelector('#wp-submit');
  const ar = document.documentElement.lang === 'ar';
  const label = form.id === 'loginform'
    ? (ar ? 'جارٍ تسجيل الدخول…' : 'Signing in…')
    : (ar ? 'جارٍ الإرسال…' : 'Sending…');
  const draw = () => {
    if (!sky || !user || !pass) return;
    sky.className = 'ol-sky s' + (user.value ? (pass.value ? 2 : 1) : 0);
  };
  let timer, original;
  const reset = () => {
    clearTimeout(timer);
    if (original !== undefined) {
      button.value = original;
      button.removeAttribute('aria-disabled');
      original = undefined;
    }
    form.removeAttribute('aria-busy');
    draw();
  };
  form.addEventListener('input', draw);
  form.addEventListener('submit', event => {
    if (event.defaultPrevented) return;
    if (form.hasAttribute('aria-busy')) {
      event.preventDefault();
      return;
    }
    form.setAttribute('aria-busy', 'true');
    // Keep the native submit control in the POST and respect other validation handlers.
    timer = setTimeout(() => {
      if (event.defaultPrevented) return reset();
      if (button) {
        original = button.value;
        button.value = label;
        button.setAttribute('aria-disabled', 'true');
      }
      if (sky) sky.className = 'ol-sky s3';
      timer = setTimeout(reset, 10000);
    }, 0);
  });
  window.addEventListener('pageshow', reset);
  draw();
})();
