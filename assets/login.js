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

(() => {
 const user=document.querySelector('#user_login'),pass=document.querySelector('#user_pass'),sky=document.querySelector('.ol-sky');
 const hint=document.getElementById('ol-digit');
 if(user && hint){
   user.closest('p')?.after(hint);
   user.setAttribute('aria-describedby', [user.getAttribute('aria-describedby'),hint.id].filter(Boolean).join(' '));
 }
 document.querySelector('#login_error')?.setAttribute('role','alert');
 if(!sky || !user || !pass) return;
 const draw=()=>{sky.className='ol-sky s'+(user.value ? (pass.value?2:1) : 0)};
 user.form.addEventListener('input',draw);
 user.form.addEventListener('submit',()=>sky.className='ol-sky s3');
 window.addEventListener('pageshow',draw);draw();
})();
