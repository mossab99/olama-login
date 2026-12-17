const { chromium } = require('playwright-core'),
  assert = require('node:assert/strict'),
  { execFileSync } = require('node:child_process');
(async () => {
  const base = process.env.OLAMA_LAB;
  assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
  const php = String.raw`require 'wp/wp-load.php';
if(!defined('OLAMA_DISPOSABLE')||OLAMA_DISPOSABLE!==true||DB_NAME!=='olama_fixture'||!class_exists('Two_Factor_Core'))exit(1);
$u=get_user_by('login','boss');
if(!$u||!user_can($u,'manage_options'))exit(2);
$p=wp_generate_password(30,false);wp_set_password($p,$u->ID);
Two_Factor_Core::get_providers();
$codes=Two_Factor_Backup_Codes::get_instance()->generate_codes($u,['number'=>3]);
update_user_meta($u->ID,'_two_factor_enabled_providers',['Two_Factor_Backup_Codes']);
update_option('ol_login',['mode'=>'live','mfa'=>1,'limit'=>1]);
echo json_encode([$p,$codes[0]]);`;
  const [pwd, code] = JSON.parse(execFileSync('php', ['-r', php]).toString());
  const b = await chromium.launch({ channel: 'chrome', headless: true });
  try {
    const p = await b.newPage({ viewport: { width: 390, height: 800 } });
    p.setDefaultTimeout(18000);
    const logged = async () =>
      (await p.context().cookies()).some((c) => c.name.startsWith('wordpress_logged_in_'));
    await p.goto(base + '/wp-login.php?ol_lang=en');
    await p.fill('#user_login', 'boss');
    await p.fill('#user_pass', pwd);
    const start = Date.now();
    await p.click('#wp-submit');
    await p.waitForSelector('#authcode');
    await p.waitForLoadState('load');
    await p.screenshot({ path: 'challenge.png', fullPage: true });
    assert.equal(await logged(), false);
    assert(await p.evaluate(() => document.documentElement.scrollWidth <= innerWidth));
    console.log('Challenge ms', Date.now() - start);
    if (process.env.OLAMA_INVALID_CODE) {
      await p.fill('#authcode', (code[0] === '0' ? '1' : '0') + code.slice(1));
      await p.waitForLoadState('networkidle');
      assert.equal(await logged(), false);
      console.log('Invalid MFA code received no authenticated cookie');
      return;
    }
    const t = Date.now();
    await p.fill('#authcode', code);
    await p.waitForURL('**/wp-admin/**');
    await p.waitForLoadState('domcontentloaded');
    assert(await logged());
    console.log('Completion incl redirect ms', Date.now() - t);
    for (const section of ['overview', 'access', 'settings', 'performance', 'experience']) {
      await p.goto(
        base +
          '/wp-admin/' +
          (process.env.OLAMA_TOOLS ? 'admin' : 'options-general') +
          '.php?page=olama-login&section=' +
          section,
      );
      await p.waitForSelector('.ola main');
      if (section === 'settings') {
        const forbidden = await p.request.post(base + '/wp-admin/admin-post.php', {
          form: { action: 'ol_save', section: 'settings', mode: 'observe' },
        });
        assert.equal(forbidden.status(), 403);
        for (const type of ['redacted', 'investigation']) {
          const nonce = await p.locator('.ola form:has(input[value=ol_export]) [name=_wpnonce]').inputValue();
          const response = await p.request.get(base + '/wp-admin/admin-post.php', {
            params: { action: 'ol_export', type, period: '1h', _wpnonce: nonce },
          });
          const data = await response.json();
          assert.equal(data.version, '1.2.0-beta.1');
          assert.equal('records' in data, type === 'investigation');
          assert(!JSON.stringify(data).includes(pwd));
        }
      }
      if (section === 'overview') await p.screenshot({ path: 'admin.png' });
    }
    console.log('MFA cookie boundary and administration passed');
  } finally {
    await b.close();
  }
})();
