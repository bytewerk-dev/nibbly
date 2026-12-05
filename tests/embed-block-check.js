const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext();
    const page = await context.newPage();
    const base = process.env.REVIEW_URL;
    const external = [];
    // Observe real network attempts, but never contact a third party in this test.
    await context.route('**/*', route => {
        const url = route.request().url();
        if (url.startsWith(base + '/')) return route.continue();
        external.push(url);
        return route.abort();
    });
    try {
        await page.goto(base + '/services/test');
        // Spotify, Dailymotion and Vimeo each get a placeholder; the unknown address renders nothing.
        assert.equal(await page.locator('.nb-video-placeholder').count(), 3);
        assert.equal(await page.locator('iframe').count(), 0);
        assert.deepEqual(external, []);
        const sources = await page.locator('.nb-video-placeholder').evaluateAll(nodes => nodes.map(n => n.dataset.nbVideoSrc));
        assert.deepEqual(sources, [
            'https://open.spotify.com/embed/track/4uLU6hMCjMI75M1A2tKUQC',
            'https://www.dailymotion.com/embed/video/x8abc12',
            'https://player.vimeo.com/video/1201457524?dnt=1',
        ]);
        const audio = page.locator('.nb-embed-audio');
        assert.equal(await audio.count(), 1);
        await audio.locator('[data-nb-video-load]').click();
        const frame = audio.locator('iframe');
        assert.equal(await frame.getAttribute('src'), sources[0]);
        // The audio player keeps its own height instead of the 16:9 video frame.
        assert.equal(Math.round((await frame.boundingBox()).height), 152);
        assert.equal(external.length, 1);
        assert.ok(external[0].startsWith('https://open.spotify.com/embed/track/'));
        console.log('PASS: embed block placeholders, unknown address, click-to-load and player height');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
