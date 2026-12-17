const {chromium}=require('playwright-core'),assert=require('node:assert/strict'),{execFileSync}=require('node:child_process');
(async()=>{
const base=process.env.OLAMA_LAB;
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
const password=execFileSync('php',[__dirname+'/console-setup.php',process.argv[2]]).toString().trim();
const browser=await chromium.launch({channel:'chrome',headless:true});
try{
 const p=await browser.newPage();p.setDefaultTimeout(30000);
 p.on('pageerror',e=>{throw e});
 await p.goto(base+'/wp-login.php?redirect_to='+encodeURIComponent(base+'/wp-admin/options-general.php?page=olama-login'));
 await p.fill('#user_login','labadmin');await p.fill('#user_pass',password);
 await Promise.all([p.waitForNavigation(),p.click('#wp-submit')]);

 const path=base+'/wp-admin/options-general.php?page=olama-login&ui=en&section=';
 async function post(section,overrides={},rejected=false){
   await p.goto(path+section);
   const fields=await p.locator('form.ola-card').first().evaluate(f=>[...new FormData(f).entries()]);
   const params=new URLSearchParams(fields);
   for (const [k,v] of Object.entries(overrides)) params.set(k,v);
   const r=await p.request.post(base+'/wp-admin/admin-post.php',{data:params.toString(),headers:{'content-type':'application/x-www-form-urlencoded'},maxRedirects:0});
   if(rejected)assert.match(await r.text(),/Preview the sign-in page/);
   else if(r.status()!==302)throw Error(section+' '+r.status()+' '+(await r.text()).slice(-380));
 }
 await p.goto(path+'settings');
 const nonce=await p.locator('form:has([value=ol_export]) [name=_wpnonce]').inputValue();
 const before=await (await p.request.get(base+'/wp-admin/admin-post.php',{params:{action:'ol_export',type:'configuration',_wpnonce:nonce}})).json();
 assert.equal(before.mode,'live');
 for(const section of ['experience','networks','roles','access','pages','settings'])await post(section);
 await p.goto(path+'overview');
 assert.equal(await p.locator('input[name=mode]:checked').inputValue(),'live');
 await post('overview',{mode:'observe'});
 await post('overview',{mode:'live'},true);
 await post('overview',{section:'academy',accept:'1'},true);
 await post('settings',{configuration:JSON.stringify(before)},true);
 await post('overview',{mode:'preview'});
 await post('settings',{configuration:JSON.stringify(before),confirm_network:'1'});
 const after=await (await p.request.get(base+'/wp-admin/admin-post.php',{params:{action:'ol_export',type:'configuration',_wpnonce:nonce}})).json();
 assert.deepEqual(after,before);
 console.log('PASS settings, stage guards, import and restoration');
 for(const lang of ['ar','en']){
 for(const s of (process.env.TABS||'overview people roles networks pages experience access settings').split(' ')){
 await p.goto(base+'/wp-admin/options-general.php?page=olama-login&section='+s+'&ui='+lang);
 if(!await p.locator('.ola main').count())throw Error((await p.locator('body').innerText()).slice(-240));
 await p.evaluate(()=>document.fonts.ready);
 for(const width of [1280,768,390,320]){
 await p.setViewportSize({width,height:820});
 await p.screenshot({path:lang+'-'+s+width+'.png',fullPage:true});
 if(await p.evaluate(()=>document.documentElement.scrollWidth>innerWidth))throw Error('overflow '+lang+s+width);
 }
 console.log('rendered',lang,s);
 }
 }
}finally{await browser.close()}
})()
