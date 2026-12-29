/* Run with python3 tests/browser-check.py backup-controls-check.js. */
const assert = require('node:assert/strict');
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch();
    try {
        const base = process.env.REVIEW_URL;
        const page = await browser.newPage({ reducedMotion: 'reduce' });
        page.setDefaultTimeout(7500);
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        // Capture writes inside the test page. Never put a web-cron token on the system clipboard.
        await page.addInitScript(() => {
            Object.defineProperty(navigator, 'clipboard', { value: {
                async writeText(text) {
                    if (window.denyCopy) throw new Error('Denied');
                    window.copiedText = text;
                }
            }});
        });
        let full = {}, editorial = {};
        await page.route('**/*', async route => {
            const req = route.request();
            if (!req.url().startsWith(base + '/')) return route.abort();
            const body = req.postData() || '';
            if (body.includes('total-reset')) {
                errors.push('Unexpected reset request');
                return route.abort();
            }
            const isFull = req.url().endsWith('?action=backup-status');
            if (!isFull && !body.includes('backup-editorial-status')) return route.continue();
            const response = await route.fetch();
            const json = await response.json();
            Object.assign(json.data, isFull ? full : editorial);
            await route.fulfill({ response, json });
        });
        await page.goto(base + '/admin/index.php');
        await page.fill('#username', 'admin');
        await page.fill('#password', process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.click('form#loginForm button[type=submit]')]);
        const refresh = async () => {
            await page.goto(base + '/admin/dashboard.php?review=controls#backup');
            await page.waitForSelector('#editorialRunStatus:not([data-state="loading"])', {state:'attached'});
            await page.click('#editorialSchedule > summary');
        };
        await refresh();
        const status = page.locator('.scheduled-status');
        const states = () => status.evaluateAll(nodes => nodes.map(n => n.dataset.state));
        assert.deepEqual(await states(), ['idle', 'idle']);
        const bars = await status.evaluateAll(nodes => nodes.map(n => [
            n.textContent.trim().replace(/\s+/g,' '), n.offsetHeight, getComputedStyle(n).backgroundColor,
            getComputedStyle(n).borderWidth, n.querySelectorAll('svg').length
        ]));
        assert.deepEqual(bars[0], bars[1]);
        assert.equal(bars[0][0], 'Last run: Never');
        assert.equal(bars[0][3], '0px');
        assert.equal(bars[0][4], 1);

        const editorialLimit = page.locator('#editorialScheduleForm [name=storage_limit_mb]');
        const previousLimit = await editorialLimit.inputValue();
        await page.fill('#storageLimitMb', '1234');
        await page.fill('#retentionDaily', '8');
        const saved = page.waitForResponse(r => r.request().postData()?.includes('backup-update-settings'));
        await page.click('#scheduledSaveBtn');
        assert((await (await saved).json()).success);
        await refresh();
        assert.equal(await page.inputValue('#storageLimitMb'), '1234');
        assert.equal(await page.inputValue('#retentionDaily'), '8');
        assert.equal(await editorialLimit.inputValue(), previousLimit);
        await page.locator('.backup-remote__add [role=combobox]').click();
        await page.getByRole('option', {name:'WebDAV', exact:true}).click();
        await page.click('#remoteAddBtn');
        await page.locator('#remoteTargetList [data-type="webdav"]').waitFor();

        const reset = page.locator('#dangerZone');
        assert(!await reset.evaluate(el => el.open));
        await reset.locator('summary').click();
        assert.equal(await reset.locator('summary').innerText(), 'Reset installation');
        assert(await reset.locator('.danger-zone-card__warning').isVisible());
        const surface = selector => page.locator(selector).evaluate(el => {
            const style = getComputedStyle(el);
            return [style.backgroundColor, style.borderColor, style.borderRadius];
        });
        assert.deepEqual(await surface('#dangerZone'), await surface('#editorialSchedule'));
        for (const value of ['delete', 'DELETE ', 'DELETE', '']) {
            await page.fill('#totalResetConfirm', value);
            assert.equal(await page.isEnabled('#totalResetBtn'), value === 'DELETE');
        }

        const copy = async id => {
            const button = page.locator('[data-copy-code="' + id + '"]');
            const code = page.locator('#' + id);
            await button.click();
            await button.filter({hasText: 'Copied'}).waitFor();
            const text = await code.textContent();
            assert(text && !/[\n\r]/.test(text));
            assert(await page.evaluate(text => window.copiedText === text, text));
            return text;
        };
        const mode = value => page.locator('[name=scheduledCronMode][value=' + value + '] + span').click();
        await page.click('.scheduled-cron > summary');
        assert(!await page.isVisible('#webCronSetup'));
        assert(!await page.isVisible('#cronShellCommand'));
        const path = await copy('cronScriptPath');
        assert(path.endsWith('/cli/backup.php'));
        assert.equal(await copy('cronArguments'), '--action=run');
        await page.click('.scheduled-cron__alternative > summary');
        assert.equal(await copy('cronShellCommand'), "/absolute/path/to/php '" + path + "' --action=run");
        const checkWidth = async () => {
            for (const width of [1440, 768, 320]) {
                await page.setViewportSize({ width, height: 900 });
                assert(await page.locator('.scheduled-cron code:visible, #dangerZone, .scheduled-status').evaluateAll(nodes =>
                    nodes.every(n => n.scrollWidth <= n.clientWidth + 1 && n.getBoundingClientRect().right <= innerWidth)));
            }
        };
        await checkWidth();
        await mode('web');
        assert(!await page.isVisible('#serverCronSetup'));
        const url = new URL(await copy('webCronUrl'));
        assert(url.origin === base && url.pathname === '/api/backup-cron.php' && url.searchParams.has('token'));
        await checkWidth();
        await page.evaluate(() => { window.denyCopy = true; });
        await page.click('[data-copy-code="webCronUrl"]');
        await page.getByText('Copy failed. Please select and copy the text manually.').first().waitFor();
        assert.equal(await page.locator('[data-copy-code="webCronUrl"]').innerText(), 'Copy');
        await mode('server');
        assert(!await page.isVisible('#webCronSetup'));

        await page.setViewportSize({width:1280, height:900});
        const run = days => ({ enabled: true, last_run: new Date(Date.now() - days * 86400000).toISOString(), last_status: 'success' });
        full = { ...run(3), cron_mode:'web' };
        editorial = { ...run(3), interval_days:7 };
        await refresh();
        await page.click('.scheduled-cron > summary');
        assert(await page.isVisible('#webCronSetup'));
        assert.deepEqual(await states(), ['ok','warning']);
        assert.equal(await page.innerText('#scheduledLastRun'), '3 days ago');
        assert.match(await page.innerText('#scheduledStatusMessage'), /overdue/);
        full = run(0);
        editorial = {...run(0), last_status:'error', last_message:'<b>Failed upload</b>'};
        await refresh();
        assert.deepEqual(await states(), ['error','ok']);
        assert.equal(await page.innerText('#editorialLastRun'), 'Failed');
        assert.match(await page.innerText('#editorialStatusMessage'), /<b>Failed upload<\/b>/);
        assert.equal(await page.locator('#editorialStatusMessage b').count(), 0);
        full = {...run(0), last_status:'warning', last_message:'Incomplete archive'};
        editorial = {...run(9), interval_days:7};
        await refresh();
        assert.deepEqual(await states(), ['warning','warning']);
        assert.equal(await page.innerText('#scheduledStatusMessage'), 'Incomplete archive');
        assert.equal(await page.innerText('#editorialLastRun'), '9 days ago');
        assert.deepEqual(errors, []);
        console.log('PASS backup controls: status and intervals, cron modes, four copy buttons, denied copy, responsive layout and reset guard');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
