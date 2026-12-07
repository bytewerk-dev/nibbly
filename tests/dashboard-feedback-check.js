const { chromium } = require('playwright');
const assert = require('node:assert/strict');

(async () => {
    const browser = await chromium.launch();
    try {
        const page = await browser.newPage({ reducedMotion: 'reduce' });
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        const message = 'Test connection failed. ' + 'LongServerDiagnostic'.repeat(18);
        let success = true;
        await page.route('**/admin/api.php', async route => {
            const body = route.request().postData() || '';
            if (/\b(test-email|ai-test)\b/.test(body) || (!success && body.includes('save-form'))) {
                return route.fulfill({ json: { success, data: {}, message } });
            }
            return route.continue();
        });
        await page.goto(process.env.REVIEW_URL + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('form button[type=submit]').first().click()]);
        for (const width of [1440, 360]) {
            await page.setViewportSize({ width, height: 800 });
            for (const [tab, button, result] of [
                ['email', 'testEmailBtn', 'emailTestResult'],
                ['ai', 'testAiBtn', 'aiSettingsResult'],
                ['forms', 'saveFormBtn', 'formsAdminResult']
            ]) {
                await page.goto(process.env.REVIEW_URL + '/admin/dashboard.php#settings/' + tab);
                if (tab === 'forms') await page.waitForFunction(() => document.getElementById('formEditorId').value);
                await page.locator('body > .nb-copilot .nb-copilot-toggle').waitFor({ timeout: 5000 }).catch(error => { throw new Error(width + ' / ' + tab + ': ' + error); });
                for (success of [true, false]) {
                    await page.locator('#' + button).click();
                    const status = page.locator('#' + result + '.settings-test-result--' + (success ? 'success' : 'error'));
                    await status.waitFor();
                    if (!success) assert.equal(await status.textContent(), message);
                    const geometry = await status.evaluate(el => {
                        const rect = el.getBoundingClientRect();
                        const buttons = [...el.parentElement.querySelectorAll('button')];
                        const bubble = document.querySelector('.nb-copilot-toggle').getBoundingClientRect();
                        return {
                            directChild: el.parentElement.classList.contains('settings-actions'),
                            below: buttons.every(btn => btn.getBoundingClientRect().bottom <= rect.top),
                            fits: rect.left >= 0 && rect.right <= innerWidth && rect.top >= 0 && rect.bottom <= innerHeight,
                            wraps: el.scrollWidth <= el.clientWidth,
                            clear: rect.right <= bubble.left || rect.bottom <= bubble.top || rect.top >= bubble.bottom,
                            visibleTop: el.contains(document.elementFromPoint(rect.left + rect.width / 2, rect.top + 2))
                        };
                    });
                    for (const [check, passed] of Object.entries(geometry)) {
                        assert.ok(passed, [width, tab, success, check].join(' / '));
                    }
                    if (tab === 'email' && !success && process.env.REVIEW_SCREENSHOTS) {
                        await page.screenshot({path: process.env.REVIEW_SCREENSHOTS + '/smtp-' + width + '.png'});
                    }
                }
            }
            await page.evaluate(message => showToast(message, 'error'), message);
            assert.ok(await page.locator('.toast.error').evaluate(el =>
                el.getBoundingClientRect().left >= 0 && el.scrollWidth <= el.clientWidth));
        }
        assert.deepEqual(errors, []);
        console.log('PASS dashboard feedback: SMTP, AI and form actions, success and long errors, sticky buttons, floating assistant and toasts at 1440 and 360 px');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
