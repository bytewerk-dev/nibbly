const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext({viewport: {width: 1440, height: 1000}});
    const page = await context.newPage();
    const base = process.env.REVIEW_URL;
    const errors = []; page.on('pageerror', e => errors.push(e.message)); page.setDefaultTimeout(12000);
    const external = [];
    await context.route('**/*', route => {
        const url = route.request().url();
        if (url.startsWith(base + '/')) return route.continue();
        external.push(url); return route.abort();
    });
    try {
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin'); await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        await page.goto(base + '/admin/dashboard.php#pages');
        await page.waitForFunction(() => pageListCache?.pages?.length > 0);
        await page.evaluate(() => openPageFromList('en', 'home'));
        const buttons = page.locator('#editorContainer .nb-page-rich-toolbar:not(.nb-code-toolbar) .nb-block-detect');
        await buttons.first().waitFor({state: 'attached'});
        assert.equal(await buttons.count(), 2);
        assert.equal(await buttons.first().getAttribute('aria-label'), 'Detect blocks');
        const types = () => page.evaluate(() => currentContent.sections.map(s => s.type));
        // Nothing to find: the block stays as it is.
        await buttons.nth(0).click();
        assert.deepEqual(await types(), ['text', 'text']);
        await buttons.nth(1).click();
        assert.deepEqual(await types(), ['text', 'text', 'image', 'youtube', 'heading', 'text']);
        const sections = await page.evaluate(() => currentContent.sections);
        assert.equal(sections[1].id, 'mixed');
        assert.match(sections[1].content, /Before\./);
        assert.equal(sections[2].src, '/assets/images/a.webp');
        assert.equal(sections[3].videoId, 'dQw4w9WgXcQ');
        assert.equal(sections[4].text, 'Heading');
        assert.match(sections[5].content, /After\./);
        // One undo step restores the single text block.
        await page.evaluate(() => editorUndo());
        assert.deepEqual(await types(), ['text', 'text']);
        assert.deepEqual(errors, []);
        assert.deepEqual(external, []);
        console.log('PASS: Detect blocks in the dashboard: no-op, conversion, kept identity and undo');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
