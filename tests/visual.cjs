const { chromium } = require('playwright-core'),
  assert = require('node:assert');
(async () => {
  const base = process.env.OLAMA_LAB;
  assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
  const b = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const p = await b.newPage();
    for (const lang of ['ar', 'en']) {
      for (const width of [1280, 768, 390, 320]) {
        await p.setViewportSize({ width, height: width === 320 ? 650 : 800 });
        await p.goto(base + '/wp-login.php?ol_lang=' + lang);
        await p.evaluate(() => document.fonts.ready);
        await p.waitForTimeout(300); // Let WordPress finish its delayed initial focus.
        await p.screenshot({ path: lang + width + '.png', fullPage: true });
        assert(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
        assert.equal(await p.locator('html').getAttribute('dir'), lang === 'ar' ? 'rtl' : 'ltr');
        await p.focus('#user_login');
        await p.keyboard.press('Tab');
        assert(await p.locator('#user_pass').evaluate((e) => e === document.activeElement));
      }
      await p.fill('#user_login', 'fixture-missing');
      await p.fill('#user_pass', 'invalid-fixture');
      await p.click('#wp-submit');
      await p.waitForSelector('#login_error', { timeout: 5000 });
      await p.screenshot({ path: lang + 'error.png', fullPage: true });
      await p.goto(base + '/wp-login.php?action=lostpassword');
      await p.screenshot({ path: lang + 'reset.png', fullPage: true });
      assert(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    }
    console.log('Visual assertions passed');
  } finally {
    await b.close();
  }
})();
