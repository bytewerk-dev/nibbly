/* Run with python3 tests/browser-check.py backup-tier-contrast-check.js. */
const assert = require('node:assert/strict');
const fs = require('node:fs');
const { chromium } = require('playwright');

// Composite the transparent tier tint over the real table row, including hover.
function contrast(badge) {
    const ctx = document.createElement('canvas').getContext('2d', {willReadFrequently:true});
    function luminance() {
        const [r, g, b] = Array.from(ctx.getImageData(0, 0, 1, 1).data, n => n / 255)
            .map(n => n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4);
        return 0.2126 * r + 0.7152 * g + 0.0722 * b;
    }
    const layers = [];
    for (let el = badge; el; el = el.parentElement) layers.unshift(getComputedStyle(el).backgroundColor);
    for (const color of layers) {
        ctx.fillStyle = color;
        ctx.fillRect(0, 0, 1, 1);
    }
    const bg = luminance();
    ctx.fillStyle = getComputedStyle(badge).color;
    ctx.fillRect(0, 0, 1, 1);
    const fg = luminance();
    return (Math.max(fg, bg) + 0.05) / (Math.min(fg, bg) + 0.05);
}

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({reducedMotion:'reduce'});
        const tiers = ['daily', 'weekly', 'monthly', 'yearly', 'manual'];
        const backups = tiers.map(tier => ({tier, file: tier + '.zip', size: 1024, mtime: 1700000000}));
        await page.route('**/admin/api.php?action=backup-list', route =>
            route.fulfill({json: {success:true, data:{backups}}}));
        await page.goto(process.env.REVIEW_URL + '/admin/index.php');
        await page.fill('#username', 'admin');
        await page.fill('#password', process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.click('#loginForm button[type=submit]')]);
        await page.click('[data-tab="backup"]');
        await page.waitForSelector('#scheduledListBody .scheduled-tier');
        await page.addStyleTag({content:'* { transition: none !important; }'});
        const presets = await page.locator('.preset-card').evaluateAll(cards => cards.map(c => c.dataset.preset));
        assert(presets.length);
        const minima = {light:Infinity, dark:Infinity};
        const failures = [];
        for (const preset of presets) for (const mode of ['light','dark']) {
            await page.evaluate(([themePreset, siteTheme]) =>
                Object.assign(document.documentElement.dataset, {themePreset, siteTheme}), [preset,mode]);
            for (const tier of tiers) {
                const badge = page.locator('#scheduledListBody .scheduled-tier--' + tier);
                await page.mouse.move(0, 0);
                const normal = await badge.evaluate(contrast);
                await badge.hover();
                const hover = await badge.evaluate(contrast);
                const minimum = Math.min(normal, hover);
                minima[mode] = Math.min(minima[mode], minimum);
                if (minimum < 4.5) failures.push([preset, mode, tier, minimum.toFixed(2)]);
            }
        }
        console.log('Minimum tier contrast', minima);
        assert.deepEqual(failures, []);

        // Change only the disposable site's language. Simulate an external file listing offline.
        const settings = JSON.parse(fs.readFileSync(process.env.REVIEW_SETTINGS, 'utf8'));
        settings.backup = {remote_targets: [{
            id:'review-drive', type:'google_drive', enabled:true, name:'Test', settings:{access_token:'fixture'},
            last_status:'success', last_upload:'2026-12-28T15:22:00Z', last_message:'Upload complete.'
        }]};
        await page.route('**/admin/api.php?action=backup-remote-list&target_id=*', route =>
            route.fulfill({json:{success:true, data:{files:[...backups, {...backups[0],file:'remote-only.zip',mtime:1}]}}}));
        const languages = fs.readdirSync('admin/lang').filter(file => /^[a-z]{2}\.json$/.test(file));
        assert(languages.length);
        for (const file of languages) {
            const lang = file.slice(0, 2);
            const strings = JSON.parse(fs.readFileSync('admin/lang/' + file, 'utf8'));
            const expected = tiers.map(tier => strings['settings.backup_tier_' + tier]);
            assert(expected.every(label => label?.trim()), lang);
            settings.general = {adminLanguage:lang};
            fs.writeFileSync(process.env.REVIEW_SETTINGS, JSON.stringify(settings));
            await page.goto(process.env.REVIEW_URL + '/admin/dashboard.php');
            await page.click('[data-tab="backup"]');
            const badges = page.locator('#scheduledListBody .scheduled-tier');
            await badges.first().waitFor();
            assert.deepEqual(await badges.allTextContents(), expected, lang);
            const target = page.locator('.backup-remote-target');
            const connected = target.locator('.backup-remote-target__connected');
            assert.equal(await connected.innerText(), strings['settings.remote_connected']);
            if (lang === 'de') assert.equal(await connected.innerText(), 'Verbunden');
            assert(await connected.locator('svg').isVisible());
            for (const mode of ['dark','light']) {
                await page.evaluate(theme => document.documentElement.dataset.siteTheme = theme,mode);
                const green = await connected.locator('svg').evaluate(svg => {
                    const [r,g,b] = getComputedStyle(svg).stroke.match(/\d+/g).map(Number);
                    return g > r && g > b;
                });
                assert(green, lang + ' ' + mode + ' connection checkmark');
            }
            const reconnect = target.getByRole('button', {name:strings['settings.remote_reconnect'], exact:true});
            assert(!await reconnect.isVisible());
            await target.locator('.backup-target-toggle').click();
            await reconnect.waitFor();
            assert((await target.locator('.backup-remote-target__status').innerText()).includes(strings['toast.remote_upload_success']));
            await target.locator('.backup-target-toggle').click();
            await page.click('#editorialSchedule summary');
            await page.check('#editorialTargets input');
            assert.equal(await page.textContent('#editorialRemoteFolder'), '');
            assert(!await page.isVisible('#editorialRemoteFolder'));
            await target.getByRole('button', {name:strings['settings.remote_files'], exact:true}).click();
            const files = page.locator('#scheduledListBody tr');
            const copies = files.locator('button.backup-location[data-state="present"]');
            await copies.first().waitFor();
            assert.equal(await copies.count(),5);
            assert.deepEqual(await badges.allTextContents(),[...expected,expected[0]],lang);
            const local = strings['backup.location_local'];
            assert(local?.trim() && local !== 'Nibbly', lang);
            if (lang === 'de') assert.equal(local, 'Lokal');
            for (const [state,count] of [['present',5],['absent',1]]) {
                const label = local + ' · ' + strings['backup.' + state];
                const indicators = files.getByRole('img', {name:label, exact:true});
                assert.equal(await indicators.count(),count,lang);
                assert.equal(await indicators.first().getAttribute('title'),label,lang);
            }
            assert.equal(await target.locator('.backup-remote-file').count(),0);
            const save = strings['settings.remote_import'];
            assert(save?.trim() && !save.includes('Nibbly'), lang);
            if (lang === 'de') assert.equal(save, 'Lokal speichern');
            const remoteOnly = files.filter({has:page.locator('[data-target="local"][data-state="absent"]')});
            const copy = remoteOnly.locator('button.backup-location[data-state="copy"]');
            assert((await copy.getAttribute('title')).includes(save), lang);
            await copy.click();
            assert.equal(await page.textContent('#modalConfirm'),save,lang);
            await page.click('#modalCancel');
            await remoteOnly.locator('.scheduled-list__actions button').first().click();
            assert.equal(await page.textContent('#modalTitle'),save,lang);
            assert.equal(await page.textContent('#modalConfirm'),save,lang);
            await page.click('#modalCancel');
            await copies.first().click();
            await page.click('#modalAlt');
            assert((await page.textContent('#modalText')).includes(strings['settings.remote_delete_confirm']));
            await page.click('#modalCancel');
            await page.setViewportSize({width:320, height:800});
            await page.evaluate(() => document.fonts.ready);
            assert(await files.first().evaluate(el => el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth),
                lang + ' remote file overflows at 320px');
            assert(await page.locator('.scheduled-list').evaluate(el =>
                el.scrollWidth <= el.clientWidth && el.getBoundingClientRect().right <= innerWidth
            ), lang + ' backup list overflows at 320px');
            console.log(lang, expected.join(', '));
            await page.setViewportSize({width:1280, height:800});
        }
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
