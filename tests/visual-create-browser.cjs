const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch({headless: true});
    const page = await browser.newPage({viewport: {width: 1280, height: 900}});
    page.setDefaultTimeout(10000);
    const base = process.env.REVIEW_URL;
    const dialog = page.locator('.nb-create-dialog');
    const guest = await browser.newPage();
    const errors = [];
    page.on('pageerror', e => errors.push(e.message));
    try {
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('button[type=submit]').click()]);
        async function hoverEffect(button) {
            await button.hover();
            const frames = await button.evaluate(el => {
                const animation = el.getAnimations().find(a => a.animationName === 'nb-hover-fill');
                const {duration} = animation.effect.getTiming();
                return {duration, frames: animation.effect.getKeyframes().map(f => [f.offset, f.backgroundColor])};
            });
            await page.mouse.move(0, 0);
            const exit = await button.evaluate(el => getComputedStyle(el).transitionDuration);
            return {...frames, exit};
        }
        await page.goto(base + '/admin/dashboard.php#settings/theme');
        const dashboardHover = await hoverEffect(page.locator('#saveThemeBtn'));
        const secondaryHover = await hoverEffect(page.locator('#resetThemeBtn'));
        const back = dialog.getByRole('button', {name:'Back', exact:true});
        await page.goto(base + '/editorial-draft-page');
        const open = async () => { await page.locator('[data-nb-create]').click(); await dialog.locator('.nb-create-choice').first().waitFor(); };
        const choice = async label => { await open(); await dialog.getByRole('button', {name:label, exact:true}).click(); };
        const submit = () => dialog.getByRole('button', {name:'Create Draft', exact:true}).click();
        const create = page.locator('#admin-bar [data-nb-create]');
        const edit = page.locator('#admin-btn-edit');
        await create.waitFor();
        const tools = page.locator('#admin-bar [data-page-tools]');
        await tools.waitFor();
        await page.locator('#admin-btn-content-editor').focus();
        await page.keyboard.press('Tab');
        assert.ok(await create.evaluate(el => el === document.activeElement));
        await page.keyboard.press('Tab');
        assert.ok(await tools.evaluate(el => el === document.activeElement));
        const bar = page.locator('#admin-bar');
        for (const name of ['Dashboard', 'Handbook']) {
            const link = bar.getByRole('link', {name, exact:true});
            assert.ok(await link.isVisible());
            assert.ok(await link.locator('.admin-bar-link-label').isHidden());
        }
        assert.ok(await bar.locator('.admin-bar-brand').isHidden());
        assert.ok(await bar.locator('.admin-bar-seo-short').isVisible());
        assert.ok(await bar.locator('.admin-bar-seo-score').isVisible());
        await page.setViewportSize({width:1700,height:900});
        assert.ok(await bar.locator('.admin-bar-brand').isVisible());
        assert.ok(await bar.locator('.admin-bar-seo-label').isVisible());
        await page.setViewportSize({width:1280,height:900});
        const appearance = control => control.evaluate(el => {
            const style = getComputedStyle(el);
            return [style.backgroundColor, style.color, style.fontFamily, style.borderRadius, style.backgroundImage];
        });
        const primaryStyle = await appearance(edit);
        assert.equal(primaryStyle[3], '12px');
        await open();
        await page.keyboard.press('Escape');
        await dialog.waitFor({state:'detached'});
        assert.ok(await page.locator('[data-nb-create]').evaluate(el => el === document.activeElement));
        await choice('Page');
        assert.deepEqual(await hoverEffect(back), secondaryHover);
        await back.click();
        await dialog.getByRole('button', {name:'Page', exact:true}).click();
        assert.deepEqual(await appearance(dialog.locator('button[type=submit]')), primaryStyle);
        assert.deepEqual(await hoverEffect(dialog.locator('button[type=submit]')), dashboardHover);
        assert.ok(await dialog.evaluate(el => el.querySelector('h2').getBoundingClientRect().top
            - el.getBoundingClientRect().top < 24));
        await dialog.locator('[name=title]').fill('Browser draft page');
        await dialog.locator('[name=parentId]').selectOption('');
        await submit();
        await page.waitForURL('**/browser-draft-page');
        await page.locator('body.visual-editing [data-add-first-section]').click();
        await page.locator('#add-section-modal [data-block-type=text]').click();
        await page.locator('.editable-content-area .editable-section').first().waitFor();
        assert.equal((await guest.goto(page.url())).status(), 404);

        const title = page.locator('h1 [data-field=title]').first();
        await title.click();
        await title.fill('My revised draft');
        await page.keyboard.press('Tab');
        await open();
        const choices = await dialog.locator('.nb-create-choice').allTextContents();
        const postKind = choices.includes('Media Coverage') ? 'Media Coverage' : 'Post';
        await dialog.getByRole('button', {name:postKind, exact:true}).click();
        await dialog.locator('[name=title]').fill('Browser editorial post');
        await submit();
        assert.deepEqual(await hoverEffect(back), secondaryHover);
        await back.click();
        assert.equal(await dialog.locator('[name=title]').inputValue(), 'Browser editorial post');
        await submit();
        await dialog.getByRole('button', {name:'Save and Continue'}).click();
        await page.waitForURL(/\/browser-editorial-post\/?$/);
        await page.locator('body.visual-editing [data-news-blocks=sections] button').first().waitFor();
        assert.equal((await guest.goto(page.url())).status(), 404);
        assert.ok((await (await page.request.get(base + '/browser-draft-page')).text()).includes('My revised draft'));

        await page.locator('#admin-btn-publish').click();
        await page.locator('#confirm-dialog-action-btn').click();
        await page.waitForFunction(() => !document.querySelector('#admin-btn-publish'));
        assert.equal((await guest.goto(page.url())).status(), 200);

        await page.setViewportSize({width:390,height:844});
        await choice('Event');
        assert.ok(await dialog.evaluate(el => el.getBoundingClientRect().right <= innerWidth));
        await dialog.locator('[name=title]').fill('Browser event');
        await dialog.locator('[name=date]').fill('2027-03-11');
        await submit();
        await page.locator('#event-editor-modal.active').waitFor();
        assert.equal(await page.locator('#event-title-en').inputValue(), 'Browser event');
        await page.locator('#event-location-en').fill('Vienna');
        await page.locator('#event-editor-modal .editor-btn-primary[onclick*="saveEvent"]').click();
        await page.waitForLoadState('domcontentloaded');
        assert.equal((await guest.goto(page.url())).status(), 404);

        await page.goto(base + '/browser-draft-page');
        await choice('Newsletter');
        await dialog.locator('[name=title]').fill('Browser newsletter');
        await submit();
        await page.waitForURL(/newsletter-draft\.php\?id=nl_/);
        await page.locator('[data-draft-action=first]').click();
        await page.locator('#draft-reader form').waitFor();
        assert.equal(await page.locator('#draft-reader h1').textContent(), 'Browser newsletter');
        assert.equal((await guest.request.get(page.url(), {maxRedirects:0})).status(), 302);
        await choice('Person');
        assert.deepEqual(await appearance(dialog.locator('button[type=submit]')), primaryStyle);
        assert.deepEqual(await hoverEffect(dialog.locator('button[type=submit]')), dashboardHover);
        await dialog.locator('[name=title]').fill('Browser profile');
        await submit();
        await page.waitForURL('**/dashboard.php#people/**');
        await page.waitForFunction(() => [...document.querySelectorAll('input')].some(el => el.value === 'Browser profile'));
        await page.goto(base + '/browser-draft-page');
        await choice('Form');
        await dialog.getByRole('button', {name:'Open Editor'}).click();
        await page.waitForFunction(() => document.getElementById('formEditorId')?.value?.startsWith('formular-') || [...document.querySelectorAll('#formsAdminForm input')].some(el => el.value.startsWith('formular-')));
        assert.deepEqual(errors, []);
        console.log('PASS browser: cancellation, page blocks, unsaved edits, publication, mobile dialog, event/profile/form editors');
    } finally { await browser.close(); }
})().catch(err => { console.error(err); process.exitCode = 1; });
