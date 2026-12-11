const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext();
    const page = await context.newPage();
    const base = process.env.REVIEW_URL;
    const videoRequests = [];
    // Observe real network attempts, but never contact a third party in this test.
    await context.route('**/*', route => {
        const url = route.request().url();
        if (url.startsWith(base + '/')) return route.continue();
        if (/youtube|ytimg|vimeo/.test(url)) videoRequests.push(url);
        return route.abort();
    });
    try {
        await page.goto(base + '/services/test');
        assert.equal(await page.locator('.nb-video-placeholder').count(), 2);
        const poster = page.locator('.nb-video-poster');
        assert.equal(await poster.count(), 1);
        assert.equal(await poster.evaluate(img => new URL(img.src).origin), new URL(page.url()).origin);
        assert(await poster.evaluate(img => img.decode().then(() => img.naturalWidth > 0)));
        assert.equal(await page.locator('iframe').count(), 0);
        assert.deepEqual(videoRequests, []);
        // A modified data attribute must not bypass the provider/path allowlist.
        for (const bad of ['https://evil.example/video', 'https://player.vimeo.com/video/1\\n', 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ?autoplay=1']) {
            await page.evaluate(src => { const p = document.querySelector('.nb-video-placeholder'); p.dataset.nbVideoSrc = src; p.querySelector('button').click(); }, bad);
            assert.equal(await page.locator('iframe').count(), 0);
        }
        await page.reload();
        const first = page.locator('[data-nb-video-load]').first();
        await first.focus();
        await page.keyboard.press('Enter');
        await page.waitForFunction(() => document.querySelectorAll('.nb-video iframe').length === 1);
        assert.equal(await page.locator('.nb-video-placeholder').count(), 1);
        assert.equal(await page.locator('.nb-video iframe').getAttribute('title'), 'First video');
        assert.equal(await page.locator('.nb-video iframe').getAttribute('referrerpolicy'), 'no-referrer');
        await page.waitForTimeout(100);
        assert.equal(videoRequests.length, 1);
        await page.reload();
        assert.equal(await page.locator('.nb-video-placeholder').count(), 2, 'Activation is not persisted');
        assert.equal(await page.locator('iframe').count(), 0);

        await page.goto(base + '/news/video-test');
        assert.equal(await page.locator('.nb-video-placeholder').count(), 2, 'News uses the same renderer');
        assert.equal(await page.locator('iframe').count(), 0);
        await page.locator('[data-nb-video-load]').last().click();
        assert.equal(await page.locator('.nb-video iframe').count(), 1);

        await page.goto(base + '/video-fixture.php');
        assert.equal(await page.locator('.nb-video-title').textContent(), '<Title>');
        assert.equal(await page.locator('[data-nb-video-load]').textContent(), 'Vimeo-Video laden');
        await page.setViewportSize({width: 390, height: 844});
        await page.locator('[data-nb-video-load]').click();
        assert.equal(await page.locator('.nb-video iframe').getAttribute('src'), 'https://player.vimeo.com/video/123456789?h=abc123');
        assert.ok(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth));

        // Login in the disposable site; both public admin view and dialog previews remain inert.
        await page.setViewportSize({width: 1280, height: 900});
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        await page.goto(base + '/services/test');
        assert.equal(await page.locator('iframe').count(), 0);
        await page.locator('[data-nb-video-load]').first().click();
        assert.equal(await page.locator('.nb-video iframe').count(), 1, 'An admin outside edit mode can activate videos');
        await page.evaluate(() => InlineEditor.openEditor(0, {type:'youtube', title:'Preview', videoId:'dQw4w9WgXcQ'}, 'en_services__test'));
        const preview = page.locator('#editor-youtube-preview');
        assert.equal(await preview.locator('iframe').count(), 0);
        await preview.locator('[data-nb-video-load]').click();
        assert.equal(await preview.locator('iframe').count(), 1);
        const requestsBeforeTyping = videoRequests.length;
        await page.locator('#editor-input-videoId-input').fill('JpYEP-osTFI');
        assert.equal(await preview.locator('iframe').count(), 0, 'Changing the ID resets activation');
        await page.waitForTimeout(100);
        assert.equal(videoRequests.length, requestsBeforeTyping);
        await page.locator('#editor-input-videoId-input').fill('bad-id');
        assert.equal(await preview.locator('[data-nb-video-load]').count(), 0);
        await page.locator('#editor-input-videoId-input').fill('JpYEP-osTFI');
        await page.screenshot({path:'/tmp/nibbly-video-preview.png'});

        const noJs = await browser.newContext({javaScriptEnabled:false});
        await noJs.route('**/*', route => route.request().url().startsWith(base + '/') ? route.continue() : route.abort());
        const staticPage = await noJs.newPage();
        await staticPage.goto(base + '/services/test');
        assert.equal(await staticPage.locator('.nb-video iframe').count(), 0);
        assert.equal(await staticPage.locator('noscript a').first().getAttribute('href'), 'https://www.youtube.com/watch?v=dQw4w9WgXcQ');
        await noJs.close();
        console.log('PASS: pages, news, Vimeo, keyboard, mobile, admin preview, no-JS and request isolation');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
