// Admin bar on the website: shown at once, "Edit" enabled once the content is loaded, no settings
// request for the bar. Run: python3 tests/browser-check.py admin-bar-check.js
const { chromium } = require('playwright');

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await (await browser.newContext({ viewport: { width: 1280, height: 900 } })).newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const base = process.env.REVIEW_URL;
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('form').first().locator('button[type=submit]').click()]);

        // Slow content requests (a busy server, a locked session): the bar must not wait for them
        const settingsRequests = [];
        page.on('request', request => { if (/action=load-settings/.test(request.url())) settingsRequests.push(request.url()); });
        await page.route(/admin\/api\.php\?action=(load|load-events)(&|$)/, async route => {
            await new Promise(resolve => setTimeout(resolve, 3000));
            await route.continue();
        });
        const started = Date.now();
        await page.goto(base + '/services/test/', { waitUntil: 'domcontentloaded' });
        await page.locator('#admin-bar').waitFor({ state: 'visible', timeout: 10000 });
        const barAfter = Date.now() - started;
        if (barAfter > 2500) throw Error('admin bar waited for the content requests: ' + barAfter + ' ms');
        const edit = page.locator('#admin-btn-edit');
        if (!await edit.isDisabled()) throw Error('"Edit" must wait until the content is loaded');
        if ((await page.locator('.admin-bar-brand').textContent() || '').trim() === '') throw Error('site name missing in the bar');

        await page.waitForFunction(() => !document.getElementById('admin-btn-edit').disabled, null, { timeout: 15000 });
        const readyAfter = Date.now() - started;
        if (readyAfter < 3000) throw Error('"Edit" enabled before the content arrived');
        await page.setViewportSize({ width: 1546, height: 900 });
        if (await page.locator('.admin-bar-brand').isVisible() || !await page.locator('.admin-bar-seo-short').isVisible()) {
            throw Error('Expected compact branding and SEO at 1546px');
        }
        async function checkToolbarRow() {
            const centers = await page.locator('#admin-bar :is(button, a, select):visible').evaluateAll(controls => controls.map(control => {
                const rect = control.getBoundingClientRect();
                return rect.top + rect.height / 2;
            }));
            if (Math.max(...centers) - Math.min(...centers) > 1) throw Error('Toolbar controls wrapped at 1546px');
        }
        await checkToolbarRow();
        await edit.click();
        await page.waitForFunction(() => document.body.classList.contains('edit-mode-active'));
        await checkToolbarRow();
        if (settingsRequests.length) throw Error('the bar still requested the settings: ' + settingsRequests.join(', '));

        if (errors.length) throw Error(errors.join('\n'));
        console.log(`PASS admin bar: shown after ${barAfter} ms while content took 3 s, "Edit" enabled after ${readyAfter} ms, no settings request`);
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
