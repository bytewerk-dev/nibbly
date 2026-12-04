const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({headless: true});
    const page = await browser.newPage();
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const base = process.env.REVIEW_URL + '/admin/dashboard.php';
    const person = process.env.REVIEW_PERSON;
    try {
        await page.goto(process.env.REVIEW_URL + '/admin/index.php');
        await page.locator('#username').fill('admin'); await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        const cases = [
            {tab: 'news', id: 'test', field: '#newsTitle', value: 'News example', ready: () => newsData.some(p => p.id === 'test'), open: () => editPost('test'), close: () => showNewsList(), list: '#newsListContainer'},
            {tab: 'events', id: 'test-event', field: '[data-event-path$=".title.en"]', value: 'Example event', ready: () => eventsData?.events?.length > 0, open: () => openEventEditor(0), close: () => closeEventEditor(), list: '#eventsListView'},
            {tab: 'people', id: person, field: '#person-name', value: 'Test Person', ready: () => !!document.querySelector('[data-people="edit"]'), open: () => document.querySelector('[data-people="edit"]').click(), close: () => document.querySelector('[data-people="back"]').click(), list: '.people-list'},
        ];
        for (const c of cases) {
            await page.goto(base + '#' + c.tab); await page.waitForFunction(c.ready); await page.evaluate(c.open);
            await page.locator(c.field).waitFor({state: 'visible'});
            assert.equal(new URL(page.url()).hash, '#' + c.tab + '/' + encodeURIComponent(c.id));
            assert.equal(await page.locator(c.field).inputValue(), c.value);
            if (c.tab === 'news') assert.ok(await page.locator('.section-field-group--lightbox').evaluate(n => parseFloat(getComputedStyle(n).marginTop) >= 8), 'Lightbox has visible space above it');
            await page.reload(); await page.locator(c.field).waitFor({state: 'visible'});
            assert.equal(await page.locator(c.field).inputValue(), c.value, 'Reload reopens ' + c.tab);
            await page.evaluate(c.close); await page.locator(c.list).waitFor({state: 'visible'});
            assert.equal(new URL(page.url()).hash, '#' + c.tab);
            await page.goBack(); await page.locator(c.field).waitFor({state: 'visible'});
            assert.equal(await page.locator(c.field).inputValue(), c.value, 'Back reopens ' + c.tab);
            await page.goForward(); await page.locator(c.list).waitFor({state: 'visible'});
            await page.goto(base + '#' + c.tab + '/missing-entry'); await page.locator(c.list).waitFor({state: 'visible'});
            await page.waitForFunction(tab => location.hash === '#' + tab, c.tab);
            console.log('PASS ' + c.tab + ': edit URL, reload, list, back/forward, missing entry');
        }
        await page.goto(base + '?tab=news&post=test'); await page.locator('#newsTitle').waitFor({state: 'visible'});
        await page.waitForFunction(() => location.hash === '#news/test' && !location.search);
        await page.reload(); await page.locator('#newsTitle').waitFor({state: 'visible'});
        await page.goto(base + '#news/new'); await page.locator('#newsTitle').waitFor({state: 'visible'});
        await page.locator('#newsTitle').fill('New route record');
        await page.evaluate(() => savePost());
        await page.waitForFunction(() => location.hash.startsWith('#news/') && location.hash !== '#news/new');
        await page.reload(); await page.locator('#newsTitle').waitFor({state: 'visible'});
        assert.equal(await page.locator('#newsTitle').inputValue(), 'New route record');
        await page.goto(base + '#page/en_services__test');
        await page.locator('.nb-directory-settings').waitFor({state: 'visible'});
        assert.equal(await page.locator('.nb-directory-settings details').getAttribute('open'), null);
        assert.equal(await page.locator('.nb-directory-settings h3').textContent(), await page.evaluate(() => t('directory.settings')));
        assert.equal(await page.evaluate(() => currentPage), 'en_services__test');
        await page.reload(); await page.locator('.nb-directory-settings').waitFor({state: 'visible'});
        assert.equal(await page.evaluate(() => currentPage), 'en_services__test');
        // Back navigation from #news to a nested page must cleanly reopen it (regression for R9a).
        await page.evaluate(() => switchTab('news'));
        await page.locator('#newsListContainer').waitFor({state: 'visible'});
        await page.goBack();
        await page.locator('#nb-page-title').waitFor({state: 'visible'});
        assert.equal(await page.evaluate(() => currentPage), 'en_services__test');
        assert.equal(await page.locator('.toast.error').count(), 0);
        // The dashboard keeps news blocks mounted when switching to a custom page.
        await page.goto(base + '#news/test');
        await page.locator('#newsEditorContainer .section-item').first().waitFor({state: 'visible'});
        await page.locator('.sidebar-nav-item[data-tab=content]').click();
        await page.locator('#pageListContainer').waitFor({state: 'visible'});
        await page.locator('#pageListContainer').getByRole('link', { name: 'Profile', exact: true }).click();
        await page.waitForFunction(() => document.getElementById('editorContainer').offsetWidth || document.querySelector('.toast.error'));
        assert.deepEqual(await page.locator('.toast.error').allTextContents(), [], 'Opening a page must not collect hidden news blocks');
        await page.locator('#editorContainer').waitFor({state: 'visible'});
        assert.equal(await page.locator('#nb-page-title').inputValue(), 'Profile');
        assert.equal(await page.evaluate(() => Object.hasOwn(currentContent, 'sections')), false);
        assert.equal(await page.evaluate(() => saveContent()), true);
        await page.evaluate(() => openPageFromList('en', 'profile'));
        assert.equal(await page.evaluate(() => currentContent.intro.heading), 'Profile intro');
        assert.equal(await page.evaluate(() => Object.hasOwn(currentContent, 'sections')), false);
        assert.deepEqual(errors, []);
        console.log('PASS legacy news link and newly saved record route; no browser JS errors');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
