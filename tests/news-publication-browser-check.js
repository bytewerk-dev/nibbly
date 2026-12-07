const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const base = process.env.REVIEW_URL;
        const release = Number(process.env.RELEASE_MS);
        const context = await browser.newContext({ timezoneId: 'America/Los_Angeles', viewport: {width: 1320, height: 900} });
        await context.addCookies([{ name: 'PHPSESSID', value: process.env.REVIEW_SESSION, url: base }]);
        const page = await context.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.clock.install({ time: new Date(release - 120000) });
        const newsRequest = /[?&]action=load-news&/;
        let releaseList;
        const waitForList = new Promise(resolve => { releaseList = resolve; });
        await page.route(newsRequest, async route => {
            await waitForList;
            await route.continue();
        }, { times: 1 });
        await page.goto(base + '/admin/dashboard.php#news', { waitUntil: 'domcontentloaded' });
        const loading = page.locator('#newsListLoading');
        const rows = page.locator('#newsListBody');
        await loading.waitFor();
        assert.equal(await loading.getByRole('status').innerText(), 'Loading posts…');
        assert(await loading.locator('.nb-spinner').isVisible());
        const header = await page.locator('#newsListTable thead').boundingBox();
        const status = await loading.getByRole('status').boundingBox();
        assert(status.y >= header.y + header.height - 1, 'loading status is below the column headings');
        assert.equal(await rows.getAttribute('aria-busy'), 'true');
        releaseList();
        await loading.waitFor({ state: 'hidden' });
        assert.equal(await rows.getAttribute('aria-busy'), null);
        assert.equal(await loading.locator('td').evaluate(cell => cell.colSpan), await page.locator('#newsListTable thead th').count());
        const scheduled = page.locator('#newsFilterLinks [data-filter-value="scheduled"]');
        await scheduled.click();
        const titles = page.locator('#newsListBody .page-list-title-link');
        assert.deepEqual(await titles.allTextContents(), ['Scheduled']);
        assert.equal(await page.locator('#newsListBody .news-scheduled').textContent(), 'Scheduled');
        assert.match(await page.locator('#newsListBody time').innerText(), /12:34/);
        const category = await page.locator('#newsCategoryLinks').boundingBox();
        const search = await page.locator('#newsListSearch').boundingBox();
        assert(category.x + category.width <= search.x + 1);
        assert(Math.abs(category.y + category.height / 2 - search.y - search.height / 2) <= 2);
        await page.clock.fastForward(121000);
        assert.equal(await scheduled.textContent(), 'Scheduled (0)');
        assert.deepEqual(await titles.allTextContents(), []);
        await page.locator('#newsFilterLinks [data-filter-value="published"]').click();
        assert.deepEqual(await titles.allTextContents(), ['Scheduled', 'Archive']);

        await page.route(newsRequest, route => route.abort(), { times: 1 });
        await page.evaluate(() => loadNews());
        assert(await page.locator('.toast.error').isVisible());
        assert(await loading.isHidden());
        assert.equal(await rows.getAttribute('aria-busy'), null);
        assert.deepEqual(await titles.allTextContents(), ['Scheduled', 'Archive']);

        await page.goto(base + '/admin/dashboard.php#news/draft');
        const time = page.locator('#newsPublishTime');
        const save = page.locator('#newsSaveBtn');
        await time.fill('17:45');
        const fieldSize = await time.evaluate(el => getComputedStyle(el).fontSize);
        for (const selector of ['.nb-news-draft', '.nb-news-comments', '.nb-news-category']) {
            assert.equal(await page.locator(selector).first().evaluate(el => getComputedStyle(el).fontSize), fieldSize, selector);
        }
        const wrapped = await page.locator('.nb-news-comments').evaluate(label => {
            label.style.maxInlineSize = 'min-content';
            const text = document.createRange();
            text.selectNodeContents(label.lastChild);
            const lines = [...text.getClientRects()].filter(rect => rect.width > 0);
            const control = label.querySelector('input').getBoundingClientRect();
            const first = lines[0];
            const offset = (control.top + control.bottom - first.top - first.bottom) / 2;
            label.style.removeProperty('max-inline-size');
            return { lines: lines.length, offset, gap: first.left - control.right };
        });
        assert(wrapped.lines >= 2, 'the comments label wraps');
        assert(Math.abs(wrapped.offset) <= 1.5, 'the checkbox is centred on the first line');
        assert(wrapped.gap > 0 && wrapped.gap <= 6.5, 'the checkbox sits close to its label');
        await page.locator('#newsUndoBtn').click();
        assert.equal(await time.inputValue(), '12:34');
        await page.locator('#newsRedoBtn').click();
        assert.equal(await time.inputValue(), '17:45');
        assert.equal(await save.textContent(), 'Schedule');
        await page.locator('#newsSaveDraftBtn').click();
        await page.waitForFunction(() => !newsHasUnsavedChanges());
        await page.reload();
        assert(await page.locator('#newsHidden').isChecked());
        assert.match(await page.locator('#newsScheduleHint').innerText(), /17:45/);
        await save.click();
        await page.waitForFunction(() => !document.querySelector('#newsHidden').checked);

        await page.goto(base + '/news/draft');
        await page.locator('#admin-bar [data-page-tools]').click();
        const field = name => page.locator('[data-news-setting="' + name + '"]');
        await field('date').waitFor();
        assert.equal(await field('publishTime').inputValue(), '17:45');
        assert.match(await field('publishTime').locator('..').innerText(), /Asia\/Kathmandu/);
        await field('slug').fill('new-address');
        await field('author').fill('New editor');
        await field('tags').fill('music, cinema');
        await field('flags').fill('featured');
        assert.equal(await page.locator('[data-news-url]').innerText(), '/news/new-address');
        await Promise.all([page.waitForURL('**/news/new-address'), page.locator('.nb-pt-dialog [data-action=save]').click()]);
        await page.locator('#admin-bar [data-page-tools]').click();
        await field('date').waitFor();
        assert.equal(await field('author').inputValue(), 'New editor');
        assert.equal(await field('flags').inputValue(), 'featured');
        assert.match(await field('tags').inputValue(), /cinema/i);
        assert.deepEqual(errors, []);
        console.log('PASS news list release boundary, time zone, draft and schedule actions, undo/redo and visual settings after a slug change');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
