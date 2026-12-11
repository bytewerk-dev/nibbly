const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const base = process.env.REVIEW_URL;
        const context = await browser.newContext();
        await context.addCookies([{ name: 'PHPSESSID', value: process.env.REVIEW_SESSION, url: base }]);
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base + '/admin/dashboard#newsletter');
        const warning = page.locator('#newsletterDeliveryWarning');
        await warning.waitFor();
        await warning.getByRole('link').click();
        const selector = page.locator('#nlSet-postList');
        await selector.waitFor();
        assert.equal(await selector.inputValue(), '');
        assert.equal(await page.locator('[data-settings-tab=newsletter]').evaluate(el => el.previousElementSibling.dataset.settingsTab), 'email');
        async function selectList(id) {
            await selector.selectOption(id);
            await Promise.all([
                page.waitForResponse(r => r.request().postData()?.includes('newsletter-save-settings')),
                page.locator('#nlSettings button[type=submit]').click(),
            ]);
            await page.waitForFunction(value => window.NbPostMail.enabled === value, Boolean(id));
        }
        await selectList('list_test');
        await page.evaluate(() => { location.hash = 'news/sample'; });
        const dashboardTools = page.locator('#newsEditorContainer [data-page-tools]');
        await dashboardTools.click();
        async function checkReview() {
            await page.getByRole('tab', {name:'Newsletter delivery'}).click();
            await page.getByRole('button', {name:'Review delivery', exact:true}).click();
            const intro = page.locator('[data-intro]');
            await intro.fill('A new introduction for this test.');
            await page.frameLocator('.nb-pt-mail iframe').getByText('A new introduction for this test.').waitFor();
            assert(await page.locator('[data-all]').isChecked());
            assert.equal(await page.locator('[data-people] input').count(), 1);
        }
        await checkReview();
        await page.goto(base + '/news/sample');
        await page.locator('#admin-bar [data-page-tools]').click();
        await checkReview();
        await page.goto(base + '/admin/dashboard#settings/newsletter');
        await selectList('');
        await page.goto(base + '/news/sample');
        await page.locator('#admin-bar [data-page-tools]').click();
        await page.locator('.nb-pt-dialog [role=tab]').first().waitFor();
        assert.equal(await page.getByRole('tab', {name:'Newsletter delivery'}).count(), 0);
        assert.deepEqual(errors, []);
        console.log('PASS list activation, newsletter settings link, both editor previews and disabling post delivery');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
