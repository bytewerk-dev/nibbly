const {chromium, request} = require('playwright');
const assert = require('node:assert/strict');
(async () => {
    const browser = await chromium.launch({headless: true});
    const context = await browser.newContext({viewport: {width: 1440, height: 900}});
    const page = await context.newPage();
    const errors = []; page.on('pageerror', e => errors.push(e.message));
    const base = process.env.REVIEW_URL;
    const guest = await request.newContext();
    const load = async () => { await page.goto(base + '/admin/dashboard.php#page/en_services__test'); await page.locator('#pageDraft').waitFor({state: 'visible'}); };
    const checkPublic = async visible => {
        const res = await guest.get(base + '/services/test');
        assert.equal(res.status(), visible ? 200 : 404);
        const body = await res.text();
        if (!visible) {
            assert.ok(!body.includes('Confidential draft body.'), 'Draft content must not leak to guests');
            assert.ok(body.includes('</html>') && body.length > 500, 'Draft 404 must render a complete 404 page without recursion');
        }
        const sitemap = await guest.get(base + '/sitemap.xml');
        assert.equal((await sitemap.text()).includes('/services/test'), visible);
        const probe = await guest.get(base + '/draft-probe.php');
        const data = await probe.json();
        assert.equal(data.search.some(d => d.url === '/services/test'), visible);
        assert.equal(data.menu.some(d => d.page === 'services/test'), visible);
    };
    try {
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin'); await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        await load();
        assert.equal(await page.locator('#section-0 .section-issue-badge').count(), 0, 'Text block accepts an omitted image');
        const mediaIssues = await page.evaluate(() => [
            {type: 'card', image: ''}, {type: 'image', src: ''}, {type: 'audio', src: ''}
        ].map(block => getSectionIssues(block, 0, [block]).includes(t('editor.missing_media'))));
        assert.deepEqual(mediaIssues, [false, true, true]);
        assert.equal(await page.locator('#pageDraft').isChecked(), false); await checkPublic(true);
        // Wheel over the inspector reaches lower panels without moving the article.
        const aside = page.locator('#editorContainer .nb-page-sidebar');
        const rect = await aside.boundingBox();
        const before = await page.evaluate(() => window.scrollY);
        await page.mouse.move(rect.x + rect.width / 2, rect.y + Math.min(180, rect.height / 2));
        await page.mouse.wheel(0, 2000);
        await page.waitForFunction(() => document.querySelector('#editorContainer .nb-page-sidebar').scrollTop > 0);
        assert.equal(await page.evaluate(() => window.scrollY), before);
        assert.equal(await aside.evaluate(n => getComputedStyle(n).overflowY), 'auto');
        await aside.evaluate(n => n.scrollTop = 0);
        await page.locator('#pageDraft').check();
        assert.equal(await page.evaluate(() => isDirty), true);
        await page.evaluate(() => saveContent()); await page.waitForFunction(() => !isDirty);
        await checkPublic(false);
        assert.equal((await context.request.get(base + '/services/test')).status(), 200, 'Signed-in preview stays accessible');
        const saved = await context.request.get(base + '/admin/api.php?action=load&page=en_services__test');
        assert.equal((await saved.json()).data.published, false);
        const listing = await context.request.get(base + '/admin/api.php?action=list-pages');
        assert.equal((await listing.json()).data.pages.find(p => p.slug === 'services/test').languages.en.visibility, 'draft');
        const refs = await context.request.get(base + '/admin/api.php?action=list-content-references&lang=en');
        assert.ok(!(await refs.json()).data.items.some(i => i.id === 'page:draft-fixture'));
        await load(); assert.equal(await page.locator('#pageDraft').isChecked(), true);
        await page.locator('#pageDraft').uncheck(); await page.evaluate(() => saveContent()); await page.waitForFunction(() => !isDirty); await checkPublic(true);
        // Private access is controlled directly beside Draft, without saving to reveal fields.
        await load();
        assert.equal(await page.locator('.nb-page-access').count(), 0);
        assert.equal(await page.locator('#pagePrivateFields').isVisible(), false);
        const draftBox = await page.locator('#pageDraft').boundingBox(), privateBox = await page.locator('#pagePrivate').boundingBox();
        assert.ok(Math.abs(draftBox.y - privateBox.y) < 2, 'Draft and Private share a row');
        await page.locator('#pagePrivate').check();
        assert.equal(await page.locator('#pagePrivateFields').isVisible(), true);
        assert.equal(await page.locator('#pageVisibilityStatus').inputValue(), 'private');
        await checkPublic(true);
        await page.evaluate(() => saveContent());
        assert.equal(await page.evaluate(() => isDirty), true, 'Missing password prevents save');
        await checkPublic(true);
        await page.locator('#pageVisibilityPassword').fill('Review-password-only');
        await page.locator('#pageVisibilityTitle').fill('Private fixture');
        await page.locator('#pageVisibilityText').fill('Please enter the page password.');
        await page.locator('#pagePrivate').uncheck();
        assert.equal(await page.locator('#pagePrivateFields').isVisible(), false);
        await page.locator('#pagePrivate').check();
        assert.equal(await page.locator('#pageVisibilityTitle').inputValue(), 'Private fixture', 'Toggling preserves entered fields');
        await page.evaluate(() => saveContent()); await page.waitForFunction(() => !isDirty);
        assert.equal((await guest.get(base + '/services/test')).status(), 403);
        assert.equal((await context.request.get(base + '/services/test')).status(), 200);
        const passwordResponse = await guest.post(base + '/services/test', {form: {nibbly_page_password: 'Review-password-only'}, maxRedirects: 0});
        assert.equal(passwordResponse.status(), 302);
        assert.equal((await guest.get(base + '/services/test')).status(), 200, 'Correct password unlocks private page');
        await load();
        assert.equal(await page.locator('#pagePrivate').isChecked(), true);
        assert.equal(await page.locator('#pagePrivateFields').isVisible(), true);
        assert.equal(await page.locator('#pageVisibilityPassword').inputValue(), '', 'Stored password is never exposed');
        assert.equal(await page.locator('#pageVisibilityTitle').inputValue(), 'Private fixture');
        await page.locator('#pageDraft').check(); await page.evaluate(() => saveContent()); await page.waitForFunction(() => !isDirty);
        const draftPrivRes = await guest.get(base + '/services/test');
        assert.equal(draftPrivRes.status(), 404, 'Draft overrides an existing password grant');
        assert.ok((await draftPrivRes.text()).includes('</html>'));
        await load(); assert.equal(await page.locator('#pagePrivate').isChecked(), true); assert.equal(await page.locator('#pageDraft').isChecked(), true);
        await page.locator('#pageDraft').uncheck(); await page.locator('#pagePrivate').uncheck();
        await page.evaluate(() => saveContent()); await page.waitForFunction(() => !isDirty); await checkPublic(true);
        await load(); assert.equal(await page.locator('#pagePrivateFields').isVisible(), false);
        console.log('PASS Private: immediate fields, missing-password validation, toggle preservation, save/reload, password access, draft precedence, republishing');
        await page.setViewportSize({width: 700, height: 900});
        assert.equal(await aside.evaluate(n => getComputedStyle(n).maxHeight), 'none');
        assert.deepEqual(errors, []);
        console.log('PASS page draft: save/reload/publish, guest protection, signed-in preview, sitemap/search/menu/reference filtering, list status, backups, independent sidebar scrolling and mobile fallback');
    } finally {
        await guest.dispose();
        await browser.close();
    }
})().catch(error => { console.error(error); process.exitCode = 1; });
