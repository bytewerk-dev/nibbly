const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({headless: true});
    const page = await browser.newPage(); const base = process.env.REVIEW_URL;
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    try {
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin'); await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        const scores = [];
        for (const count of [0, 1, 2]) {
            await page.route('**/services/test', async route => {
                const response = await route.fetch(); let html = await response.text();
                html = html.replace(/<h1\b[^>]*>[\s\S]*?<\/h1>/gi, '');
                html = html.replace(/(<main\b[^>]*>)/i, '$1' + '<h1>Template heading</h1>'.repeat(count));
                await route.fulfill({response, body: html});
            });
            await page.goto(base + '/services/test');
            await page.waitForFunction(() => window.NB_SEO_HEALTH?.rendered === true);
            const h = await page.evaluate(() => window.NB_SEO_HEALTH); scores.push(h.score);
            assert.equal(await page.locator('.admin-bar-seo-score').textContent(), `${h.score}/100`);
            assert.ok((await page.locator('.admin-bar-seo').getAttribute('class')).includes('--' + h.status));
            await page.locator('.admin-bar-seo').click();
            await page.locator('.nb-pt-score').waitFor({state: 'attached'});
            assert.equal(await page.locator('.nb-pt-score > span:last-child').textContent(), `${h.score}/100`);
            assert.deepEqual(await page.locator('.nb-pt-health li').allTextContents(), h.issues);
            await page.locator('.nb-pt-close').click();
            assert.equal(await page.locator('.admin-bar-seo-score').textContent(), `${h.score}/100`);
            await page.unroute('**/services/test');
        }
        assert.equal(scores[1] - scores[0], 14, 'Missing rendered H1 costs 14 points');
        assert.equal(scores[1] - scores[2], 8, 'Multiple rendered H1s cost 8 points');
        assert.deepEqual(errors, []);
        console.log('PASS: toolbar and dialog agree for zero, one and two rendered H1s, including status and issue details.');
    } finally {
        await browser.close();
    }
})().catch(e => { console.error(e); process.exit(1); });
