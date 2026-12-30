// Run with python3 tests/routing-smoke.py [--apache] --browser.
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch();
    try {
        const base = process.env.REVIEW_URL;
        const page = await browser.newPage({viewport: {width: 1440, height: 900}});
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        page.on('response', response => {
            if (response.status() >= 400) errors.push(response.status() + ' ' + new URL(response.url()).pathname);
        });
        await page.goto(base + '/login/');
        await page.fill('#username', 'admin');
        await page.fill('#password', process.env.REVIEW_PASSWORD);
        await page.click('#loginForm [type=submit]');
        await page.click('#topbarWebsiteView');
        const back = page.locator('#admin-bar a[href$="dashboard.php"]');
        await back.waitFor();
        assert.equal(page.url(), base + '/');
        await back.click();
        await page.waitForSelector('#topbarWebsiteView');
        assert.equal(new URL(page.url()).pathname, new URL(base).pathname + '/admin/dashboard');
        await page.goto(base + '/admin/dashboard#page/en_services__test');
        await page.locator('#editorViewBtn[href*="services/test"]').click();
        await back.waitFor();
        assert.equal(page.url(), base + '/services/test');
        assert.equal(await back.evaluate(a => a.href), base + '/admin/dashboard.php');
        await back.click();
        await page.click('.sidebar-logout');
        await page.waitForSelector('#loginForm');
        assert.equal(page.url(), base + '/admin/index.php');
        assert.deepEqual(errors, []);
        console.log('PASS browser: website and nested page preview, dashboard return and logout');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
