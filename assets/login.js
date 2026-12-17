document.addEventListener('submit', (event) => {
  const form = event.target;
  if (form.matches('#loginform,#lostpasswordform')) {
    form.setAttribute('aria-busy', 'true');
    setTimeout(() => form.removeAttribute('aria-busy'), 10000);
  }
});
window.addEventListener('pageshow', () =>
  document.querySelectorAll('[aria-busy]').forEach((form) => form.removeAttribute('aria-busy')),
);
