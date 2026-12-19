// Disposable WordPress only. Requires User Switching, academy mode and the portal fixtures.
const {chromium} = require('playwright-core');
const assert = require('node:assert/strict');
const base = process.env.OLAMA_LAB;
assert(/^http:\/\/127\.0\.0\.1:\d+$/.test(base));
(async () => {
    const pass = require('child_process').execFileSync('php',[__dirname+'/console-setup.php',process.argv[2]]).toString().trim();
    const browser = await chromium.launch({channel:'chrome'});
    try {
        const page = await browser.newPage();
        const options = {waitUntil:'domcontentloaded'};
        await page.route('**/*',r=>r.request().isNavigationRequest()?r.continue():r.abort());
        await page.goto(base+'/wp-login.php?redirect_to='+encodeURIComponent(base+'/wp-admin/users.php'),options);
        await page.fill('#user_login','labadmin');
        await page.fill('#user_pass',pass);
        await Promise.all([page.waitForNavigation(options),page.click('#wp-submit')]);
        for (const [name,path,selector] of [
            ['fixture_olama_teacher','/wp-admin/admin.php','.ol-switch-back'],
            ['fixture_olama_family','/family/','#user_switching_switch_on a']
        ]) {
            await page.goto(base+'/wp-admin/users.php?s='+name,options);
            const link = page.locator('tr[id^="user-"] a[href*="action=switch_to_user"]').first();
            const response = await page.goto(await link.getAttribute('href'),options);
            if (process.env.TEST_BLOCKED_TEACHER && name==='fixture_olama_teacher') {
                assert.equal(response.status(),403);
                await page.goto(base+'/wp-admin/users.php',options);
            } else {
                assert.equal(new URL(page.url()).pathname,path);
                assert.equal(await page.locator('#loginform').count(),0);
                await page.goto(await page.locator(selector).getAttribute('href'),options);
            }
            assert.equal(new URL(page.url()).pathname,'/wp-admin/users.php');
            console.log('PASS administrator session restored after',name);
        }
    } finally { await browser.close(); }
})();
