/* Run with python3 tests/browser-check.py page-history-check.js. */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const base = process.env.REVIEW_URL;
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('form button[type=submit]').first().click()]);
        const csrf = await page.evaluate(() => CSRF_TOKEN);
        const api = base + '/admin/api.php';
        const panel = page.locator('#pageHistoryPolicy');
        const preview = panel.locator('#historyPreview li');
        const status = panel.locator('#historyStatus');
        const hint = panel.locator('#historyRuleHint');
        await page.locator('[data-tab="backup"]').click();
        await panel.locator('summary').click();
        await status.filter({hasText: 'No saved page versions yet.'}).waitFor();
        assert(await page.isDisabled('#historyPage'));
        assert.equal(await preview.count(), 0);
        await panel.locator('summary').click();
        for (const [key, count] of [['en_home', 9], ['en_services__test', 1]]) {
            let state = await (await page.request.get(api, {params: {action: 'load', page: key}})).json();
            const content = state.data;
            for (let i = 0; i < count; i++) {
                state = await (await page.request.post(api, {form: {action: 'save', page: key,
                    revision: state.revision, content: JSON.stringify({...content, title: 'Version ' + i}), csrf_token: csrf}})).json();
                assert.ok(state.success, state.message);
            }
        }
        await page.goto(base + '/admin/dashboard.php#page/en_home');
        const versions = page.locator('#backupList .backup-item');
        await versions.last().locator('[data-backup-protection]').click();
        await page.locator('#backupPinLabel').fill('Before <relaunch>');
        await page.locator('#modalConfirm').click();
        const pinned = versions.filter({hasText: 'Before <relaunch>'});
        await pinned.waitFor();
        assert.equal(await pinned.locator('.section-delete-btn').count(), 0);
        await page.locator('[data-tab="backup"]').click();
        await page.locator('#pageHistoryPolicy summary', {hasText: 'Page history retention'}).click();
        await page.locator('#historyPreview li').first().waitFor();
        assert.equal(await page.locator('#historyPreview li').count(), 9);
        assert.match(await hint.textContent(), /latest 30 versions/);
        assert.match(await status.textContent(), /All 9 versions/);
        assert.equal(await preview.filter({hasText: 'Before <relaunch>'}).count(), 1);
        assert.equal(await preview.locator('time').count(), 9);
        assert(await panel.locator('#historyPreview').evaluate(el => el.scrollHeight > el.clientHeight && getComputedStyle(el).overflowY === 'auto'));
        await page.getByRole('combobox', {name: 'Retention rule', exact: true}).click();
        await page.getByRole('option', {name: 'Calendar tiers'}).click();
        await page.waitForFunction(() => document.querySelector('#historyStatus').textContent.startsWith('6 kept'));
        assert.equal(await page.locator('#historyPreview li').filter({hasText: 'Remove during cleanup'}).count(), 3);
        assert.match(await hint.textContent(), /latest 5 versions/);
        assert.equal(await preview.locator('.history-decision--protected').count(), 1);
        assert.equal(await preview.locator('.history-decision--keep').count(), 5);
        assert.equal(await preview.locator('.history-decision--remove').count(), 3);
        const pagePicker = panel.getByRole('combobox', {name: 'Effect on saved page versions'});
        await pagePicker.click();
        await page.getByRole('option', {name: 'en / services/test'}).click();
        await status.filter({hasText: '1 version will be kept. None will be deleted.'}).waitFor();
        assert.equal(await preview.count(), 1);
        assert(!/\.json/.test(await preview.innerText()));
        assert(await preview.locator('time').evaluate(el => el.textContent === nbFormatDate(el.dateTime, 'datetime')));
        assert.equal(await page.locator('#historyMode').inputValue(), 'tiered');
        await pagePicker.click();
        await page.getByRole('option', {name: 'en / home'}).click();
        await status.filter({hasText: '6 kept'}).waitFor();
        await page.locator('#pageHistoryForm button[type=submit]').click();
        await page.waitForFunction(() => document.querySelector('#pageHistoryForm button[type=submit]').disabled && !document.querySelector('#historyMode').disabled);
        await page.reload();
        await page.locator('#pageHistoryPolicy summary').click();
        await page.locator('#historyPreview li').first().waitFor();
        assert.equal(await page.locator('#historyMode').inputValue(), 'tiered');
        assert.equal(await page.locator('#historyPreview li').count(), 9);
        await page.goto(base + '/admin/dashboard.php#page/en_home');
        await pinned.locator('[data-backup-protection]').click();
        assert.equal(await page.locator('#backupPinLabel').inputValue(), 'Before <relaunch>');
        await page.locator('#modalAlt').click();
        await pinned.waitFor({state: 'detached'});
        assert.equal(await versions.locator('.section-delete-btn').count(), 9);
        assert.deepEqual(errors, []);
        console.log('PASS Chromium page history: empty, single, scrollable list, dates, protected label, keep/remove preview, saved policy on reload and unpin');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
