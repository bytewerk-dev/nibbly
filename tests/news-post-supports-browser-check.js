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
                aside: visible('#newsAsidePanel'), cover: visible('#newsCover'), sidebar: visible('#newsSidebar'),
                layouts: [...document.querySelectorAll('#newsImageLayout option')].map(o => o.value + (o.selected ? '*' : '')),
                saved: (({imageLayout, cover, aside}) => ({imageLayout, cover: cover?.src || '', aside: (aside || []).length}))(collectNewsPost()),
                supports: NEWS_POST_SUPPORTS,
            };
        });
        // Whatever is offered, the stored layout, cover and side column survive a save.
        assert.deepEqual(state.saved, {imageLayout: 'full', cover: '/assets/images/placeholder-image.webp', aside: 1});
        const expected = {
            core: {aside: true, cover: true, sidebar: true, layouts: ['column', 'full*', 'hidden']},
            site: {aside: false, cover: false, sidebar: false, layouts: ['full*', 'hidden']},
            declared: {aside: true, cover: false, sidebar: true, layouts: ['column', 'full*', 'hidden']},
        }[phase];
        assert.deepEqual({aside: state.aside, cover: state.cover, sidebar: state.sidebar, layouts: state.layouts}, expected, JSON.stringify(state));

        // Visual Editor: the title image tools follow the same declaration.
        await page.goto(base + '/news/supports-test');
        const enter = page.locator('#admin-btn-edit, [data-action="edit"], .admin-bar-btn-edit').first();
        await enter.click();
        await page.locator('figure[data-news-field="image"] .news-block-tools button').first().waitFor({state: 'attached'});
        const tools = await page.locator('figure[data-news-field="image"] .news-block-tools button').count();
        assert.equal(tools, phase === 'site' ? 2 : 3);
        assert.deepEqual(errors, []);
        console.log('PASS news post supports (' + phase + '): dashboard panels, title image choices, kept values, Visual Editor tools');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
