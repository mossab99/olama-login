// Run against a local disposable WordPress fixture with artwork on and exam mode off.
const { chromium } = require('playwright-core');
const assert = require('node:assert/strict');
const base = process.env.OLAMA_LAB;
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
(async () => {
  const browser = await chromium.launch({ channel: 'chrome' });
  try {
    for (const lang of ['ar','en']) {
      const page = await browser.newPage();
      page.on('pageerror', e => { throw e; });
      await page.goto(base + '/wp-login.php?ol_lang=' + lang);
      assert.equal(await page.locator('html').getAttribute('dir'), lang === 'ar' ? 'rtl' : 'ltr');
      for (const [width,height] of [[1366,768],[901,720],[768,1024],[390,844],[320,640]]) {
        await page.setViewportSize({width,height});
        const [sky,brand,submit] = await Promise.all(['.ol-sky','.ol-brand','#wp-submit'].map(s=>page.locator(s).boundingBox()));
        assert.ok(await page.evaluate(()=>document.documentElement.scrollWidth <= innerWidth));
        if (width <= 900) assert.ok(sky.y + sky.height <= brand.y + 1);
        assert.ok(submit.y + submit.height <= height, lang + ' ' + width);
      }
      await page.fill('#user_login','example');
      await page.waitForSelector('.ol-sky.s1');
      await page.fill('#user_pass','example');
      await page.waitForSelector('.ol-sky.s2');
      await page.click('.wp-hide-pw');
      assert.equal(await page.locator('#user_pass').getAttribute('type'), 'text');
      await page.click('.ol-support-link');
      assert.ok(page.url().endsWith('#ol-help'));
      await page.evaluate(()=>document.querySelector('#loginform').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true})));
      await page.waitForSelector('.ol-sky.s3');
      assert.equal(await page.locator('#wp-submit').inputValue(),lang === 'ar' ? 'جارٍ تسجيل الدخول…' : 'Signing in…');
      assert.equal(await page.evaluate(()=>document.querySelector('#loginform').dispatchEvent(new Event('submit',{bubbles:true,cancelable:true}))),false);
      await page.evaluate(()=>window.dispatchEvent(new Event('pageshow')));
      assert.equal(await page.locator('#wp-submit').getAttribute('aria-disabled'),null);
      await page.emulateMedia({reducedMotion:'reduce'});
      assert.equal(await page.locator('.ol-sky svg').evaluate(e=>getComputedStyle(e).animationName),'none');
      await page.click('.ol-recover');
      await page.waitForSelector('#lostpasswordform');
      await page.close();
      console.log('PASS', lang, 'responsive layout, animation, help, recovery, submit and restore');
    }
    const plain = await browser.newPage({javaScriptEnabled:false});
    await plain.goto(base+'/wp-login.php');
    assert.ok(await plain.locator('#wp-submit').isEnabled());
    assert.ok(await plain.locator('.ol-support-link').isVisible());
    assert.ok(await plain.locator('.ol-recover').isVisible());
    console.log('PASS controls available without JavaScript');
  } finally { await browser.close(); }
})();
