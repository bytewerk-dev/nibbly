const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch({headless: true});
    const page = await browser.newPage({viewport: {width: 1440, height: 1000}});
    const base = process.env.REVIEW_URL, phase = process.env.REVIEW_PHASE;
    const errors = []; page.on('pageerror', e => errors.push(e.message)); page.setDefaultTimeout(12000);
    try {
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin'); await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        await page.goto(base + '/admin/dashboard.php#news');
        await page.waitForFunction(() => typeof newsData !== 'undefined' && newsData.some(p => p.id === 'supports-test'));
        await page.evaluate(() => editPost('supports-test'));
        await page.locator('#newsImageLayout').waitFor({state: 'attached'});
        const state = await page.evaluate(() => {
            const visible = selector => { const el = document.querySelector(selector); return !!el && !el.closest('[hidden]'); };
            return {
                aside: visible('#newsAsidePanel'), cover: visible('#newsField_cover'), sidebar: visible('#newsSidebar'),
                labels: [...document.querySelectorAll('[id^="newsField_"][id$="Title"], label[for^="newsField_"]')].map(el => el.textContent.trim()),
                coverValues: ['newsField_cover', 'newsField_cover_label', 'newsField_issue'].map(id => document.getElementById(id)?.value ?? null),
                layouts: [...document.querySelectorAll('#newsImageLayout option')].map(o => o.value + (o.selected ? '*' : '')),
                saved: (({imageLayout, cover, aside}) => ({imageLayout, cover: cover?.src || '', aside: (aside || []).length}))(collectNewsPost()),
                supports: NEWS_POST_SUPPORTS,
            };
        });
        // Whatever is offered, the stored layout, side column and cover (a site field, declared or not) survive a save.
        assert.deepEqual(state.saved, {imageLayout: 'full', cover: '/assets/images/placeholder-image.webp', aside: 1});
        const expected = {
            core: {aside: true, cover: false, sidebar: true, layouts: ['column', 'full*', 'hidden']},
            site: {aside: false, cover: false, sidebar: false, layouts: ['full*', 'hidden']},
            declared: {aside: true, cover: true, sidebar: true, layouts: ['column', 'full*', 'hidden']},
        }[phase];
        assert.deepEqual({aside: state.aside, cover: state.cover, sidebar: state.sidebar, layouts: state.layouts}, expected, JSON.stringify(state));

        // Post fields of the site: one panel each, only when declared.
        assert.deepEqual(state.labels, phase === 'declared' ? ['Issue cover', 'Issue', 'Issue'] : []);
        assert.deepEqual(state.coverValues, phase === 'declared' ? ['/assets/images/placeholder-image.webp', '1/2026', ''] : [null, null, null]);
        if (phase === 'declared') {
            await page.locator('#newsField_cover_label').fill('2/2026');
            await page.locator('#newsField_issue').fill('Spring');
            const edited = await page.evaluate(() => (({cover, issue}) => ({cover, issue}))(collectNewsPost()));
            assert.deepEqual(edited, {cover: {src: '/assets/images/placeholder-image.webp', label: '2/2026'}, issue: 'Spring'});
            await page.locator('#newsField_cover').fill('');
            assert.equal(await page.evaluate(() => collectNewsPost().cover), null);
        }

        // Visual Editor: the title image tools follow the same declaration.
        await page.goto(base + '/news/supports-test');
        const enter = page.locator('#admin-btn-edit, [data-action="edit"], .admin-bar-btn-edit').first();
        await enter.click();
        await page.locator('figure[data-news-field="image"] .news-block-tools button').first().waitFor({state: 'attached'});
        const tools = await page.locator('figure[data-news-field="image"] .news-block-tools button').count();
        assert.equal(tools, phase === 'site' ? 2 : 3);
        if (phase === 'declared') {
            // A declared image field opens the media library on click.
            await page.locator('img[data-news-field="cover"].news-editable').click();
            const modal = page.locator('#nb-imgmgr-modal.active');
            await modal.waitFor({state: 'visible'});
            const other = modal.locator('.nb-imgmgr-grid .nb-imgmgr-item:not([data-path$="placeholder-image.webp"])').first();
            const chosen = await other.getAttribute('data-path');
            await other.locator('.nb-imgmgr-check').click();
            await modal.locator('[data-action="confirm"]').click();
            await page.waitForFunction(() => !document.querySelector('.site-cover--empty'));
            assert.ok((await page.locator('img[data-news-field="cover"]').getAttribute('src')).endsWith(chosen.replace(/^\//, '')), chosen);
        } else {
            assert.equal(await page.locator('.news-post-page__cover, [data-news-field="cover"]').count(), 0);
        }
        assert.deepEqual(errors, []);
        console.log('PASS news post supports (' + phase + '): dashboard panels, site post fields, title image choices, kept values, Visual Editor tools');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
