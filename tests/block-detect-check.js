// NbBlockDetect.split() in a real DOM: no server, no network.
const { chromium } = require('playwright');
const assert = require('node:assert/strict');
const path = require('node:path');

(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext();
    const page = await context.newPage();
    const requests = [];
    const base = 'http://nibbly.test/';
    // One local document so relative addresses resolve; every other request counts as a leak.
    await context.route('**/*', route => {
        if (route.request().url() === base) return route.fulfill({contentType: 'text/html', body: '<!doctype html><html lang="en"><body></body></html>'});
        requests.push(route.request().url()); return route.abort();
    });
    try {
        await page.goto(base);
        await page.evaluate(() => { window.NB_LANG = {'block_detect.label': 'Blöcke erkennen'}; });
        await page.addScriptTag({path: path.join(__dirname, '..', 'js', 'block-detect.js')});
        const result = await page.evaluate(() => {
            const d = window.NbBlockDetect;
            const html = '<p>Intro <a href="https://example.com/">stays a link</a>.</p>'
                + '<figure><img src="/assets/images/a.webp" alt="A"><figcaption>Caption <span class="block-image__credit">Credit</span></figcaption></figure>'
                + '<p>https://www.youtube.com/watch?v=dQw4w9WgXcQ</p>'
                + '<p><a href="https://vimeo.com/1201457524">https://vimeo.com/1201457524</a></p>'
                + '<h2>Heading</h2>'
                + '<p>Listen: <a href="https://open.spotify.com/intl-de/track/4uLU6hMCjMI75M1A2tKUQC?si=x">the song</a> now.</p>'
                + '<iframe src="https://w.soundcloud.com/player/?url=https%3A//api.soundcloud.com/tracks/123456"></iframe>'
                + '<p><a href="https://www.mixcloud.com/some.dj/a-show/">https://www.mixcloud.com/some.dj/a-show/</a></p>'
                + '<blockquote><p>Quote</p><cite>Someone</cite></blockquote><ul><li>One</li></ul><hr>'
                + '<pre>https://youtu.be/dQw4w9WgXcQ</pre><p>End</p>';
            const block = {id: 'block_a', type: 'text', title: 'Kept', style: 'lead', content: html};
            const parts = d.split(block, d.types);
            d.register('site-thing', url => url.hostname === 'thing.example' ? {type: 'site-thing', url: url.href} : null);
            const site = d.split({type: 'text', content: '<p>https://thing.example/x</p><p>after</p>'}, d.types);
            const frag = document.createElement('template');
            frag.innerHTML = '<iframe src="https://www.youtube.com/embed/dQw4w9WgXcQ"></iframe><iframe src="https://evil.example/x"></iframe>';
            d.preserveEmbeds(frag.content);
            const button = d.button(() => {});
            return {
                parts, site, preserved: frag.innerHTML, label: button.getAttribute('aria-label'),
                none: d.split({type: 'text', content: '<p>Just text.</p>'}, d.types),
                notText: d.split({type: 'image', src: '/a.webp'}, d.types),
                asideOnly: d.split(block, ['heading']).map(p => p.type),
            };
        });
        const types = result.parts.map(p => p.type);
        assert.deepEqual(types, ['text', 'image', 'youtube', 'youtube', 'heading', 'text', 'embed', 'text', 'soundcloud', 'embed', 'quote', 'list', 'divider', 'text']);
        const [first, image, youtube, vimeo, heading, , spotify, , soundcloud, mixcloud, quote, list, , last] = result.parts;
        // The first text keeps the block's identity; later parts get ids of their own.
        assert.equal(first.id, 'block_a'); assert.equal(first.title, 'Kept'); assert.equal(first.style, 'lead');
        assert.match(first.content, /stays a link/);
        assert.equal(new Set(result.parts.map(p => p.id)).size, result.parts.length);
        assert.deepEqual([image.src, image.alt, image.caption, image.credit], ['/assets/images/a.webp', 'A', 'Caption', 'Credit']);
        assert.equal(youtube.videoId, 'dQw4w9WgXcQ');
        assert.equal(vimeo.videoId, 'https://vimeo.com/1201457524');
        assert.deepEqual([heading.level, heading.text], ['h2', 'Heading']);
        assert.equal(spotify.url, 'https://open.spotify.com/track/4uLU6hMCjMI75M1A2tKUQC');
        assert.equal(soundcloud.trackId, '123456');
        assert.equal(mixcloud.url, 'https://www.mixcloud.com/some.dj/a-show/');
        assert.deepEqual([quote.text, quote.attribution], ['Quote', 'Someone']);
        assert.match(list.content, /<li>One<\/li>/);
        // Code samples are never converted, and the label of a named link stays in the sentence.
        assert.match(last.content, /<pre>https:\/\/youtu\.be\/dQw4w9WgXcQ<\/pre>/);
        assert.match(result.parts[5].content, /Listen: the song/);
        assert.equal(result.none, null); assert.equal(result.notText, null);
        assert.deepEqual(result.asideOnly, ['text', 'heading', 'text']);
        assert.deepEqual(result.site.map(p => p.type), ['site-thing', 'text']);
        assert.match(result.preserved, /^<a href="https:\/\/www\.youtube\.com\/embed\/dQw4w9WgXcQ">/);
        assert.match(result.preserved, /<iframe src="https:\/\/evil\.example\/x">/);
        assert.equal(result.label, 'Blöcke erkennen');
        assert.deepEqual(requests, []);
        console.log('block-detect-check: ok');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
