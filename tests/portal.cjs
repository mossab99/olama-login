const {chromium} = require('playwright-core');
const assert = require('node:assert/strict');
const base = process.env.OLAMA_LAB;
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
const pass = require('child_process').execFileSync('php',[__dirname+'/portal-setup.php',process.argv[2]]).toString().trim();
(async()=>{
    const browser = await chromium.launch({channel:'chrome'});
    try {
        for (const [login,destination] of [['fixture_olama_teacher','/wp-admin/admin.php?page=olama-dashboard'],['fixture_teacher','/wp-admin/admin.php?page=olama-dashboard'],['fixture_olama_family','/family/']]) {
            const page = await browser.newPage();
            await page.goto(base+'/wp-login.php');
            await page.fill('#user_login',login);
            await page.fill('#user_pass',pass);
            await Promise.all([page.waitForNavigation(),page.click('#wp-submit')]);
            assert.equal(page.url(),base+destination);
            if (login.endsWith('teacher')) {
                assert.equal(await page.locator('.ol-portal').count(),1);
                assert.equal(await page.locator('#adminmenumain').isVisible(),false);
                assert.equal(await page.locator('a[href*="profile.php"]').count(),0);
                if (process.env.TEST_MENU) {
                    assert.match(await page.content(),/olama-fixture-lesson/);
                    assert.doesNotMatch(await page.content(),/olama-fixture-finance/);
                    await page.goto(base+'/wp-admin/admin.php?page=olama-fixture-lesson');
                    assert.equal(await page.locator('#fixture-work').count(),1);
                    assert.equal(await page.locator('.ol-portal').count(),1);
                    assert.equal(await page.locator('#adminmenumain').isVisible(),false);
                }
            } else assert.equal(await page.locator('#wpadminbar').count(),0);
            for (const path of ['profile.php','index.php','users.php','admin.php?page=olama-login','profile.php?page=olama-dashboard']) {
                const r = await page.request.get(base+'/wp-admin/'+path,{maxRedirects:0});
                if (path === 'admin.php?page=olama-login' && r.status() === 403) continue;
                assert.equal(r.headers().location,base+destination,path+' returned '+r.status());
            }
            const nonce = await page.request.get(base+'/wp-admin/admin-ajax.php?action=rest-nonce');
            const rest = await page.request.post(base+'/?rest_route=/wp/v2/users/me',{
                headers:{'X-WP-Nonce':(await nonce.text()).trim()}, data:{name:'Forbidden'}
            });
            assert.equal(rest.status(),403);
            assert.equal((await rest.json()).code,'rest_cannot_edit');
            const write = await page.request.post(base+'/wp-admin/profile.php',{maxRedirects:0});
            assert.equal(write.status(),403);
            console.log('PASS',login);
            await page.close();
        }
    } finally { await browser.close(); }
})();
