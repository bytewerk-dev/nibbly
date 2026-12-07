const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const context = await browser.newContext({ viewport: { width: 1280, height: 800 }, reducedMotion: 'reduce' });
        const dashboard = await context.newPage();
        const editor = await context.newPage();
        const errors = [];
        context.on('weberror', err => errors.push(err.error().message));
        const base = process.env.REVIEW_URL;
        await dashboard.goto(base + '/admin/index.php');
        await dashboard.locator('#username').fill('admin');
        await dashboard.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([dashboard.waitForURL('**/admin/dashboard.php'), dashboard.locator('form button[type=submit]').first().click()]);
        await dashboard.goto(base + '/admin/dashboard.php#settings/theme');
        const presets = await dashboard.locator('.preset-card').evaluateAll(cards => cards.map(c => c.dataset.preset));
        assert.ok(presets.length > 0);
        const messages = {
            success: 'Änderungen gespeichert.', info: 'Eine Vorschau ist verfügbar.',
            warning: 'Bitte prüfe die Eingabe.', error: 'Verbindung fehlgeschlagen.'
        };
        const issues = [];
        const minima = {};
        function contrast(name, actual, minimum, where) {
            minima[name] = Math.min(minima[name] ?? Infinity, actual);
            if (actual < minimum) issues.push(where + ': ' + name + ' ' + actual.toFixed(2));
        }
        // Measure the actual painted sRGB values, including relative OKLCH and color-mix().
        function paint(root, {selectors, target}) {
            // History refreshes replace its rows. Resolve and measure the current row in one browser task.
            const el = target ? root.querySelector(target) : root;
            const ctx = document.createElement('canvas').getContext('2d', { willReadFrequently: true });
            function sample(color) {
                ctx.clearRect(0, 0, 1, 1);
                ctx.fillStyle = color;
                ctx.fillRect(0, 0, 1, 1);
                return [...ctx.getImageData(0, 0, 1, 1).data];
            }
            function luminance(rgb) {
                const [r, g, b] = rgb.map(n => n / 255).map(n => n <= 0.04045 ? n / 12.92 : ((n + 0.055) / 1.055) ** 2.4);
                return 0.2126 * r + 0.7152 * g + 0.0722 * b;
            }
            const bg = sample(getComputedStyle(el).backgroundColor);
            const ratios = selectors.map(selector => {
                const fg = sample(getComputedStyle(el.querySelector(selector)).color);
                const [low, high] = [luminance(bg), luminance(fg)].sort((a, b) => a - b);
                return (high + 0.05) / (low + 0.05);
            });
            return { bg, ratios, font: getComputedStyle(el).fontFamily, radius: getComputedStyle(el).borderTopLeftRadius };
        }

        async function saveTheme() {
            const saved = dashboard.waitForResponse(r => r.url().endsWith('/admin/api.php') && r.request().postData()?.includes('save-settings'));
            await dashboard.locator('#saveThemeBtn').click();
            assert.equal((await (await saved).json()).success, true);
        }

        for (const preset of presets) {
            await dashboard.locator('.preset-card[data-preset="' + preset + '"]').click();
            for (const mode of ['light', 'dark']) {
                await dashboard.locator('.theme-option[data-theme="' + mode + '"]').click();
                await saveTheme();
                await editor.goto(base + '/services/test');
                await editor.locator('#admin-btn-edit').click();
                let dashboardPaint;
                for (const [surface, page, root] of [['Dashboard', dashboard, 'html'], ['Editor', editor, '.nb-notice-layer']]) {
                    const where = [preset, mode, surface].join(' / ');
                    const layer = page.locator(root);
                    assert.equal(await layer.getAttribute('data-theme-preset'), preset, where);
                    assert.equal(await layer.getAttribute('data-site-theme'), mode, where);
                    const neighbour = surface === 'Dashboard' ? '.topbar-viewsite:not([hidden]) svg' : '.admin-bar-right .admin-bar-link svg';
                    const bellStyle = await page.locator('.nb-notice-bell').evaluate((button, selector) => {
                        const glyph = button.querySelector('svg');
                        const adjacent = document.querySelector(selector);
                        return { matchesSize: glyph.getBoundingClientRect().width === adjacent.getBoundingClientRect().width,
                            matchesColor: getComputedStyle(glyph).color === getComputedStyle(adjacent).color,
                            stroke: getComputedStyle(glyph).strokeWidth, target: button.getBoundingClientRect().width };
                    }, neighbour);
                    assert.deepEqual(bellStyle, { matchesSize: true, matchesColor: true,
                        stroke: surface === 'Dashboard' ? '1.5px' : '2px', target: 32 }, where + ' toolbar bell');
                    const toastIcons = {};
                    for (const type of Object.keys(messages)) {
                        await page.evaluate(([msg, type]) => window.NibblyNotifications.show(msg, type), [messages[type], type]);
                        const toast = page.locator('.nb-notice-toast');
                        toastIcons[type] = await toast.locator(':scope > svg').innerHTML();
                        const result = await toast.evaluate(paint, {selectors: ['.toast-message', ':scope > svg', 'button']});
                        assert.equal(result.bg[3], 255, where);
                        contrast('text', result.ratios[0], 4.5, where + ' ' + type);
                        contrast('icon', result.ratios[1], 3, where + ' ' + type);
                        contrast('close', result.ratios[2], 3, where);
                        if (type === 'warning') {
                            const style = [result.bg, result.font, result.radius];
                            if (surface === 'Dashboard') dashboardPaint = style;
                            else assert.deepEqual(style, dashboardPaint, where + ' shared appearance');
                            await page.screenshot({path: process.env.REVIEW_SCREENSHOTS + '/' + [preset, mode, surface].join('-') + '.png'});
                        }
                    }
                    await page.locator('.nb-notice-bell').click();
                    const panel = page.locator('.nb-notice-panel');
                    const backgrounds = new Set();
                    for (const type of Object.keys(messages)) {
                        const target = '.nb-notice-entry[data-type="' + type + '"]';
                        const row = panel.locator(target).first();
                        const icon = row.getByRole('img', {name: await page.evaluate(t => window.NB_LANG['notifications.' + t], type)});
                        assert.equal(await icon.locator('svg').innerHTML(), toastIcons[type], where + ' history icon ' + type);
                        const result = await panel.evaluate(paint, {target, selectors: ['.nb-notice-text', '.nb-notice-source', 'time', '.nb-notice-kind']});
                        assert.equal(result.bg[3], 255, where);
                        backgrounds.add(result.bg.join(','));
                        for (const [i, name] of ['entry', 'source', 'time', 'historyIcon'].entries()) {
                            contrast(name, result.ratios[i], name === 'historyIcon' ? 3 : 4.5, where + ' ' + type);
                        }
                    }
                    assert.ok(backgrounds.size >= 3, where + ' category backgrounds');
                    await page.keyboard.press('Escape');
                }
            }
        }
        for (const [size, pixels] of [['small', 12.88], ['large', 15.4]]) {
            await dashboard.locator('label:has(input[name="settingsFontSize"][value="' + size + '"])').click();
            await saveTheme();
            await editor.reload();
            for (const page of [dashboard, editor]) {
                await page.locator('.nb-notice-bell').waitFor();
                await page.evaluate(() => window.NibblyNotifications.show('Schriftgröße', 'info'));
                const actual = await page.locator('.toast-message').evaluate(el => parseFloat(getComputedStyle(el).fontSize));
                assert.ok(Math.abs(actual - pixels) < 0.02, size + ' toast font ' + actual);
            }
        }
        console.log('Minimum contrast ratios:', minima);
        assert.deepEqual([...errors, ...issues], []);
        console.log('PASS ' + presets.length + ' saved presets × 2 modes × dashboard and visual editor × 4 toast types, plus notification history');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
