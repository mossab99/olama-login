(() => {
 const preview=document.querySelector('.ola-preview');
 document.querySelector('.ola nav [aria-current]')?.scrollIntoView({block:'nearest',inline:'nearest'});
 if(!preview)return;
 const form=preview.closest('form'), fields=form.elements;
 function refresh(){
   const lang=fields.lang.value, accent=fields.color.value;
   preview.dir=lang==='ar'?'rtl':'ltr';
   preview.querySelector('h2').textContent=fields[lang].value;
   preview.querySelector('small').textContent=fields['support_'+lang].value;
   const ar=lang==='ar', labels=preview.querySelectorAll('p');
   labels[0].textContent=ar?'اسم المستخدم أو رقم العائلة':'Username or family number';
   labels[1].textContent=ar?'كلمة المرور':'Password';
   preview.querySelector('b').textContent=ar?'تسجيل الدخول':'Sign in';
   preview.querySelector('b').style.background=preview.style.borderColor=accent;
   const [r,g,b]=accent.slice(1).match(/../g).map(h=>parseInt(h,16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);
   const ratio=1.05/(.2126*r+.7152*g+.0722*b+.05);
   const out=document.querySelector('#ola-ratio');
   out.textContent=(form.closest('[lang]').lang==='ar'?'تباين النص الأبيض':'White text contrast')+' · '+ratio.toFixed(2)+':1 '+(ratio<4.5?'⚠ < 4.5':'✓');
   out.className=ratio<4.5?'ola-warn':'ola-ok';
 }
 form.addEventListener('input',refresh);refresh();
 document.querySelector('#ola-media').onclick=()=>{
   const m=wp.media({library:{type:'image'},multiple:false});
   m.on('select',()=>{const item=m.state().get('selection').first().toJSON();fields.logo.value=item.id;preview.querySelector('img').src=item.url});
   m.open();
 };
})();
