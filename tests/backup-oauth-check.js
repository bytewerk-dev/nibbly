// Run via python3 tests/backup-oauth-check.py. Emulate a different site in Chromium.
const {chromium} = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const base = process.env.REVIEW_URL;
        const context = await browser.newContext();
        context.setDefaultTimeout(7500);
        const page = await context.newPage();
        let scenario, provider;
        await context.route('**/*', route => {
            const url = new URL(route.request().url());
            return url.origin === base || url.origin === process.env.BROKER ? route.continue() : route.abort();
        });
        await page.goto(base + '/admin/index.php');
        await page.fill('#username','admin');
        await page.fill('#password', process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.click('#loginForm button[type=submit]')]);
        await page.click('[data-tab="backup"]');
        await page.evaluate(() => {
            window.results = [];
            window.addEventListener('message', e => {
                if (e.data?.type === 'nibbly:backup-oauth') window.results.push(e.data.ok);
            });
        });
        const actions = type => page.locator('.backup-remote-target[data-type="' + type + '"] .backup-remote-target__actions button');
        async function checkActions(type, connected) {
            const buttons = actions(type);
            await buttons.first().waitFor();
            const card = page.locator('.backup-remote-target[data-type="' + type + '"]').first();
            const indicator = card.locator('.backup-remote-target__connected');
            assert.equal(await indicator.count(), connected ? 1 : 0);
            if (connected) {
                assert.equal(await indicator.innerText(), 'Connected');
                assert(await indicator.locator('svg').isVisible());
                assert.equal(await card.locator('.backup-remote-target__footer button').innerText(), 'Reconnect');
                assert.deepEqual(await card.locator('.backup-remote-target__actions button').evaluateAll(items => items.map(btn => btn.disabled)),
                    [false, false, false], type);
                return;
            }
            assert.equal(await buttons.first().innerText(), {
                dropbox:'Connect Dropbox', google_drive:'Connect Google', onedrive:'Connect OneDrive'
            }[type]);
            assert.deepEqual(await buttons.evaluateAll(items => items.map(btn => btn.disabled)),
                [false, true, true, false], type);
        }
        for (provider of ['dropbox','google','onedrive']) {
            const type = provider === 'google' ? 'google_drive' : provider;
            await checkActions(type, false);
            for (scenario of ['incorrect','cancel','incomplete','success']) {
                const [popup, response] = await Promise.all([
                    page.waitForEvent('popup'),
                    context.waitForEvent('response', r => r.status() === 303 && r.url() === base + '/admin/api.php'),
                    actions(type).first().click()
                ]);
                assert.equal(response.request().method(), 'POST');
                await popup.waitForURL(process.env.BROKER + '/**');
                const url = new URL(popup.url());
                assert.equal(url.pathname, '/' + provider + '/start');
                const callback = new URL(url.searchParams.get('return_url'));
                assert.equal(callback.origin, base);
                assert.equal(callback.searchParams.get('action'), 'backup-' + provider + '-broker-callback');
                assert(!url.searchParams.has('csrf_token'));
                callback.searchParams.set('state', scenario === 'incorrect' ? 'wrong' : url.searchParams.get('state'));
                if (scenario === 'cancel') callback.searchParams.set('error', 'access_denied');
                else callback.searchParams.set('exchange_id', (scenario === 'incomplete' ? 'b' : 'a').repeat(32));
                await popup.locator('a').evaluate((a, href) => a.href = href, callback.href);
                await popup.click('a');
                await page.waitForFunction(() => window.results.length);
                assert.equal(await page.evaluate(() => window.results.shift()), scenario === 'success', provider + ' ' + scenario);
                const status = await page.evaluate(async () => (await fetch('api.php?action=backup-status')).json());
                assert(status.success);
                assert(!JSON.stringify(status).includes('mock-'));
                assert.equal(status.data.remote_targets.find(t => t.id === type).last_status === 'connected', scenario === 'success');
                if (scenario === 'success') await page.locator('.backup-remote-target[data-type="' + type + '"] [data-state="connected"]').waitFor({state:'attached'});
                await checkActions(type, scenario === 'success');
                await popup.close();
            }
            console.log('PASS', provider, 'POST, cross-site return, wrong state, denied, no refresh token, success, masking');
        }
        await page.selectOption('#remoteProviderSelect', 'onedrive');
        await page.click('#remoteAddBtn');
        const extra = page.locator('.backup-remote-target[data-type="onedrive"]').last();
        assert.deepEqual(await extra.locator('.backup-remote-target__actions button').evaluateAll(items => items.map(btn => btn.disabled)),
            [false, true, true, false]);
        const sibling = page.locator('.backup-remote-target[data-type="dropbox"] [data-setting="path"]');
        await page.locator('.backup-remote-target[data-type="dropbox"] .backup-target-toggle').click();
        await sibling.fill('/pending');
        await extra.getByRole('button', {name:'Delete', exact:true}).click();
        await page.click('#modalConfirm');
        assert.equal(await sibling.inputValue(), '/pending');
        for (const type of ['dropbox','google_drive','onedrive']) await checkActions(type, true);
        console.log('PASS per-target cloud controls, confirmed removal and pending edits');
    } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
