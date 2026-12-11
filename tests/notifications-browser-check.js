const {chromium} = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    const context = await browser.newContext({viewport: {width: 1440, height: 900}, reducedMotion: 'reduce'});
    const page = await context.newPage();
    const base = process.env.REVIEW_URL;
    const errors = [];
    context.on('weberror', err => errors.push(err.error().message));
    const bell = p => p.locator('.nb-notice-bell');
    const panel = p => p.locator('#nb-notice-panel');
    async function login(p, user) {
        await p.goto(base + '/admin/index.php');
        await p.locator('#username').fill(user);
        await p.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([p.waitForURL('**/admin/dashboard.php'), p.locator('form button[type=submit]').first().click()]);
    }
    async function checkContrast(p, inEditor) {
        const modeRoot = inEditor ? '.nb-notice-layer' : 'html';
        const toast = p.locator('.nb-notice-toast');
        const original = await p.locator(modeRoot).getAttribute('data-site-theme');
        const colors = {};
        for (const mode of ['light', 'dark']) {
            await p.locator(modeRoot).evaluate((el, m) => { el.dataset.siteTheme = m; }, mode);
            for (const type of ['success','warning','error','info']) {
                await p.evaluate(type => window.NibblyNotifications.show('Reading sample · ' + type, type), type);
                const paint = await toast.evaluate(el => {
                    const css = getComputedStyle(el);
                    const canvas = document.createElement('canvas').getContext('2d');
                    function rgba(color) {
                        canvas.clearRect(0,0,1,1);
                        canvas.fillStyle = color;
                        canvas.fillRect(0,0,1,1);
                        return [...canvas.getImageData(0,0,1,1).data];
                    }
                    return {bg: rgba(css.backgroundColor), text: rgba(css.color), opacity: css.opacity};
                });
                assert.equal(paint.bg[3], 255, 'solid background: ' + [inEditor, mode, type]);
                assert.equal(paint.opacity, '1');
                function luminance(rgb) {
                    const [r,g,b] = rgb.map(n => n / 255).map(n => n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4);
                    return r * 0.2126 + g * 0.7152 + b * 0.0722;
                }
                const values = [luminance(paint.bg), luminance(paint.text)].sort((a,b) => b-a);
                assert.ok((values[0]+0.05)/(values[1]+0.05) >= 4.5, 'readable text: ' + [inEditor, mode, type]);
                colors[mode] = paint.bg;
            }
            // Only the background under the toast changes. Its inner pixels must stay identical.
            const rect = await toast.boundingBox();
            const clip = {x:Math.ceil(rect.x + 8), y:Math.ceil(rect.y + 6), width:Math.floor(rect.width - 16), height:Math.floor(rect.height - 12)};
            await p.evaluate(() => {
                const under = document.createElement('div');
                under.id = 'contrast-fixture';
                under.style.cssText = 'position:fixed;inset:0;z-index:29999;pointer-events:none;background:black;color:white;font:18px monospace';
                under.textContent = 'Text under the notification '.repeat(1000);
                document.body.append(under);
            });
            const before = await p.screenshot({clip});
            await p.locator('#contrast-fixture').evaluate(el => {el.style.background='white'; el.style.color='black';});
            assert.ok(before.equals(await p.screenshot({clip})), 'underlying text does not show through: ' + [inEditor, mode]);
            await p.locator('#contrast-fixture').evaluate(el => el.remove());
        }
        assert.notDeepEqual(colors.dark, colors.light);
        await p.locator(modeRoot).evaluate((el, m) => { el.dataset.siteTheme = m; }, original);
        await toast.locator('button').click();
    }
    const exact = (p, msg) => panel(p).getByText(msg, {exact: true});
    try {
        await login(page, 'admin');
        await bell(page).focus();
        await page.keyboard.press('Enter');
        await page.getByText('No notifications.').waitFor();
        await page.keyboard.press('Escape');
        assert.equal(await bell(page).evaluate(b => b === document.activeElement), true);
        // Produce a real settings result. The provider response is local and deterministic.
        const smtp = 'SMTP connection failed <img src=x onerror=alert(1)> · ' + 'Diagnostic'.repeat(20);
        await page.route('**/admin/api.php', route => {
            if ((route.request().postData() || '').includes('name="action"\r\n\r\ntest-email'))
                return route.fulfill({json: {success: false, message: smtp}});
            return route.continue();
        });
        await page.goto(base + '/admin/dashboard.php#settings/email');
        await page.locator('#testEmailBtn').click();
        await page.locator('#emailTestResult').getByText(smtp, {exact: true}).waitFor();
        await page.locator('.nb-notice-bell.has-unread').waitFor();
        await page.evaluate(() => showToast('Saved sample', 'success'));
        await page.locator('.toast .nb-notice-close').click();
        assert.equal(await page.locator('.toast').count(), 0);
        await bell(page).click();
        await exact(page, smtp).waitFor();
        await exact(page, 'Saved sample').waitFor();
        assert.equal(await panel(page).locator('img').count(), 0);
        assert.equal(await exact(page, smtp).locator('..').locator('.nb-notice-source').textContent(), 'Email');
        await page.waitForFunction(() => !document.querySelector('.nb-notice-bell.has-unread'));
        await page.screenshot({path: process.env.REVIEW_SCREENSHOTS + '/dashboard-notifications.png'});
        await page.keyboard.press('Escape');

        await checkContrast(page, false);
        const editor = await context.newPage();
        await editor.goto(base + '/services/test');
        // A first admin visit may announce newly created fields after editor startup.
        // Finish that notification before testing the save toast's own lifetime.
        if (await editor.evaluate(() => Boolean(window.NB_AUTO_GENERATED?.length))) {
            await editor.locator('.editor-toast .nb-notice-close').click();
        }
        await bell(editor).click();
        await exact(editor, smtp).waitFor();
        await editor.keyboard.press('Escape');
        await editor.locator('#admin-btn-edit').click();
        await editor.clock.install();
        await editor.locator('#admin-btn-save').click();
        const editorToast = editor.locator('.editor-toast');
        await editorToast.waitFor();
        const editorMessage = await editorToast.locator('.toast-message').textContent();
        await editorToast.hover();
        await editor.clock.fastForward(6200);
        assert.equal(await editorToast.count(), 1, 'hover pauses the timer');
        await editorToast.locator('button').focus();
        await editor.mouse.move(1, 200);
        await editor.clock.fastForward(6200);
        assert.equal(await editorToast.count(), 1, 'keyboard focus also pauses the timer');
        await bell(editor).focus();
        await editor.clock.fastForward(6200);
        await editorToast.waitFor({state: 'detached'});
        await editor.setViewportSize({width: 360, height: 780});
        await bell(editor).click();
        await exact(editor, editorMessage).waitFor();
        assert.match(await exact(editor, editorMessage).locator('..').locator('.nb-notice-source').textContent(), /Visual editor/i);
        // Read viewport-relative bounds after the resized toolbar and its panel have rendered.
        const box = await panel(editor).evaluate(el => new Promise(resolve => requestAnimationFrame(() =>
            resolve(el.getBoundingClientRect().toJSON()))));
        assert.ok(box.left >= 0 && box.right <= 360 && box.top >= 0 && box.bottom <= 780, JSON.stringify(box));
        await editor.screenshot({path: process.env.REVIEW_SCREENSHOTS + '/editor-notifications-360.png'});
        await editor.keyboard.press('Escape');
        await checkContrast(editor, true);
        await page.reload();
        await bell(page).click();
        await exact(page, editorMessage).waitFor();
        await page.keyboard.press('Escape');

        // One burst replaces transient toasts, and the server and panel keep only the latest fifty.
        await page.evaluate(() => { for (let i = 1; i <= 63; i++) showToast('Burst ' + i, 'success'); });
        await bell(page).click();
        await page.waitForFunction(() => document.querySelectorAll('.nb-notice-entry').length === 50);
        await page.waitForFunction(async () => {
            const body = new FormData();
            body.set('action','notifications'); body.set('csrf_token',CSRF_TOKEN);
            const {data} = await (await fetch('api.php',{method:'POST',body})).json();
            return data.entries.length === 50 && data.entries[49].message === 'Burst 14' && data.entries[0].message === 'Burst 63';
        });
        await page.reload();
        await bell(page).click();
        await exact(page, 'Burst 63').waitFor();
        const messages = await panel(page).locator('.nb-notice-text').allTextContents();
        assert.deepEqual(messages, Array.from({length: 50}, (_, i) => 'Burst ' + (63 - i)));
        // A deletion made in the editor is reflected in the open dashboard and survives retries.
        await bell(editor).click();
        const deleted = exact(editor, 'Burst 62').locator('..');
        const deletedId = await deleted.getAttribute('data-id');
        await deleted.getByRole('button', {name: 'Delete notification'}).focus();
        await editor.keyboard.press('Enter');
        await exact(page, 'Burst 62').waitFor({state: 'detached'});
        await deleted.waitFor({state: 'detached'});
        assert.equal(await editor.locator(':focus').locator('..').locator('..').locator('.nb-notice-text').textContent(), 'Burst 61');
        await editor.keyboard.press('Escape');
        const token = await page.evaluate(() => CSRF_TOKEN);
        const api = async fields => (await (await context.request.post(base + '/admin/api.php', {
            form: {action:'notifications', csrf_token:token, ...fields}
        })).json()).data;
        const late = {id:deletedId, time:Date.now(), message:'Burst 62', source:'Test', type:'info'};
        assert.ok(!(await api(late)).entries.some(e => e.id === deletedId));
        const older = await api({...late, id:'older-retry', time:Date.now() - 60000});
        assert.equal(older.entries.length, 49, 'older writes do not refill a slot freed by deletion');
        await page.reload();
        await bell(page).click();
        await exact(page, 'Burst 61').waitFor();
        assert.equal(await exact(page, 'Burst 62').count(), 0);
        await page.setViewportSize({width: 360, height: 640});
        const list = panel(page).locator('ol');
        await list.focus();
        await page.keyboard.press('End');
        await exact(page, 'Burst 14').scrollIntoViewIfNeeded();
        const lastVisible = await exact(page, 'Burst 14').evaluate(el => {
            const rect = el.getBoundingClientRect();
            const bottom = document.querySelector('body > .nb-copilot:not([hidden], .nb-copilot--embedded) .nb-copilot-toggle')?.getBoundingClientRect().top || innerHeight;
            return rect.bottom <= bottom && rect.left >= 0 && rect.right <= innerWidth;
        });
        assert.ok(lastVisible, 'the oldest entry can be read above the floating assistant on mobile');
        const clearButton = panel(page).getByRole('button', {name:'Delete all notifications'});
        const footerBox = await clearButton.boundingBox();
        const listBox = await list.boundingBox();
        assert.ok(footerBox.y >= listBox.y + listBox.height - 1 && footerBox.y + footerBox.height <= 640, 'footer stays visible below the scrolling list');
        await page.keyboard.press('Escape');
        assert.equal((await context.request.get(base + '/admin/api.php?action=notifications')).status(), 405);
        assert.equal((await context.request.post(base + '/admin/api.php', {form:{action:'notifications'}})).status(), 403);
        await page.evaluate(() => { showToast('Saved before navigation', 'info'); location.assign('/services/test'); });
        await page.waitForURL('**/services/test');
        await bell(page).click();
        await exact(page, 'Saved before navigation').waitFor();
        await page.goto(base + '/admin/dashboard.php');
        const otherContext = await browser.newContext();
        const other = await otherContext.newPage();
        assert.equal((await otherContext.request.post(base + '/admin/api.php', {form:{action:'notifications'}})).status(), 401);
        await login(other, 'editor');
        await bell(other).click();
        assert.ok(!(await panel(other).innerText()).includes('Burst '));
        await other.keyboard.press('Escape');
        await other.evaluate(() => showToast('Editor account notice', 'warning'));
        await bell(other).click();
        await exact(other, 'Editor account notice').waitFor();
        assert.equal(await exact(other, 'Saved before navigation').count(), 0);
        await otherContext.close();
        // The same account can read its notifications from a separate browser login.
        const ttlContext = await browser.newContext();
        const ttlPage = await ttlContext.newPage();
        await login(ttlPage, 'editor');
        const ttlToken = await ttlPage.evaluate(() => CSRF_TOKEN);
        const ttlApi = async fields => (await (await ttlContext.request.post(base + '/admin/api.php', {
            form: {action:'notifications', csrf_token:ttlToken, ...fields}
        })).json()).data;
        const age = 24 * 60 * 60 * 1000;
        const old = {id:'near-expiry', type:'warning', source:'Clock', message:'Almost expired'};
        const staleWrite = await ttlApi({...old, time:Date.now() - age - 1000});
        assert.ok(!staleWrite.entries.some(e => e.id === old.id), JSON.stringify(staleWrite));
        assert.ok(staleWrite.entries.some(e => e.message === 'Editor account notice'));
        assert.ok(!staleWrite.entries.some(e => e.message === 'Saved before navigation'));
        for (const entry of staleWrite.entries) await ttlApi({remove:entry.id});
        await ttlApi({...old, time:Date.now() - age + 2500});
        await bell(ttlPage).click();
        await exact(ttlPage, old.message).waitFor();
        await panel(ttlPage).getByText('No notifications.', {exact:true}).waitFor();
        assert.equal((await ttlApi({})).entries.length, 0);
        await ttlPage.evaluate(() => window.NibblyNotifications.record('Delete last'));
        const only = exact(ttlPage, 'Delete last').locator('..');
        const trash = only.getByRole('button', {name:'Delete notification'});
        const failRemoval = route => (route.request().postData() || '').includes('name="remove"')
            ? route.abort() : route.continue();
        await ttlPage.route('**/admin/api.php', failRemoval);
        await trash.click();
        await panel(ttlPage).getByRole('alert').waitFor();
        assert.ok(await trash.isEnabled());
        await ttlPage.unroute('**/admin/api.php', failRemoval);
        await trash.click();
        await panel(ttlPage).getByText('No notifications.', {exact:true}).waitFor();
        assert.equal(await ttlPage.locator('.nb-notice-heading button').evaluate(el => el === document.activeElement), true);
        assert.equal((await ttlApi({})).entries.length, 0);
        await ttlPage.evaluate(() => window.NibblyNotifications.record('Other account keeps this'));
        await exact(ttlPage, 'Other account keeps this').waitFor();
        await page.goto(await page.locator('.sidebar-logout').evaluate(a => a.href));
        await login(page, 'admin');
        await bell(page).click();
        await exact(page, 'Saved before navigation').waitFor();
        const clear = panel(page).getByRole('button', {name:'Delete all notifications'});
        const anotherTab = await context.newPage();
        await anotherTab.goto(base + '/services/test');
        await bell(anotherTab).click();
        await exact(anotherTab, 'Saved before navigation').waitFor();
        await clear.click();
        await panel(page).getByText('No notifications.', {exact:true}).waitFor();
        await panel(anotherTab).getByText('No notifications.', {exact:true}).waitFor();
        assert.ok(await clear.isDisabled());
        await page.reload();
        await bell(page).click();
        await panel(page).getByText('No notifications.', {exact:true}).waitFor();
        assert.ok((await ttlApi({})).entries.some(e => e.message === 'Other account keeps this'));
        await ttlContext.close();
        assert.deepEqual(errors, []);
        console.log('PASS notifications: real SMTP and editor feedback, keyboard, dismiss, hover and focus timers, opaque light/dark surfaces and text contrast, desktops and phones, cross-tab history, reload, newest 50, expiration, individual and bulk deletion, account isolation and persistence across logins');
    } finally { await browser.close(); }
})().catch(err => { console.error(err); process.exitCode = 1; });
