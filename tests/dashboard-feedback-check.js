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
        for (const width of [1440, 768, 390, 360]) {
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
                    // Sticky geometry and ResizeObserver callbacks settle at paint after the button label is restored.
                    const geometry = await status.evaluate(async el => {
                        await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
                        const rect = el.getBoundingClientRect();
                        const buttons = [...el.parentElement.querySelectorAll('button')];
                        const bubble = document.querySelector('body > .nb-copilot .nb-copilot-toggle').getBoundingClientRect();
                        const bounds = buttons.map(btn => btn.getBoundingClientRect());
                        const field = document.getElementById('settingsRecipientEmail').getBoundingClientRect();
                        const stacked = bounds.length > 1 && bounds[1].top >= bounds[0].bottom;
                        const form = el.closest('form').getBoundingClientRect();
                        return {
                            directChild: el.parentElement.classList.contains('settings-actions'),
                            buttonGap: bounds.every(b => rect.top - b.bottom >= 15.9),
                            fullWidth: Math.abs(form.right - rect.right) < 1 && Math.abs(rect.left - form.left) < 1,
                            fieldEdges: el.id !== 'emailTestResult' || innerWidth > 390 ||
                                (Math.abs(rect.right - field.right) < 1 && Math.abs(rect.left - field.left) < 1),
                            compact: bounds.every(b => b.width < 0.75 * rect.width),
                            mobileStack: innerWidth > 390 || bounds.length === 1 || stacked,
                            equalStack: !stacked || Math.abs(bounds[0].width - bounds[1].width) < 1,
                            buttonsClear: bounds.every(b => b.right <= bubble.left || b.left >= bubble.right || b.bottom <= bubble.top || b.top >= bubble.bottom),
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
                if (width === 360 && tab === 'email') {
                    const assistant = page.locator('body > .nb-copilot .nb-copilot-toggle');
                    async function bubbleTop() {
                        return assistant.evaluate(async el => {
                            await new Promise(resolve => requestAnimationFrame(resolve));
                            return el.getBoundingClientRect().top;
                        });
                    }
                    const raised = await bubbleTop();
                    await page.locator('.nb-notice-bell').click();
                    const normal = await bubbleTop();
                    const history = await page.locator('.nb-notice-panel').boundingBox();
                    assert.ok(raised < normal && history.y + history.height <= normal, 'history clears the assistant');
                    await page.keyboard.press('Escape');
                    assert.ok(Math.abs((await bubbleTop()) - raised) < 1, 'closing history clears the feedback again');
                }
            }
            await page.evaluate(message => showToast(message, 'error'), message);
            assert.ok(await page.locator('.toast.error').evaluate(el =>
                el.getBoundingClientRect().left >= 0 && el.scrollWidth <= el.clientWidth));
        }
        assert.deepEqual(errors, []);
        console.log('PASS dashboard feedback: SMTP, AI and form actions, success and long errors, sticky buttons, floating assistant and toasts at 1440, 768, 390 and 360 px');
    } finally { await browser.close(); }
})().catch(error => { console.error(error); process.exitCode = 1; });
