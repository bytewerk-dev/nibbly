// Visual editor: list limits (min/max) and horizontal reordering. Run: python3 tests/list-limits-check.py
const { chromium } = require('playwright');
const { readFileSync } = require('node:fs');

const base = process.env.REVIEW_URL;
const titles = () => Object.values(JSON.parse(readFileSync(process.env.REVIEW_ROOT + '/content/pages/en_limits.json', 'utf8')).row).map(item => item.title);
async function until(condition, message) {
    for (let i = 0; i < 80; i++) { if (condition()) return; await new Promise(r => setTimeout(r, 100)); }
    throw Error('Timed out: ' + message + ' (' + titles().join(', ') + ')');
}

(async () => {
    const browser = await chromium.launch({ headless: true });
    try {
        const page = await (await browser.newContext({ viewport: { width: 1200, height: 900 } })).newPage();
        const errors = [];
        page.on('pageerror', error => errors.push(error.message));
        await page.goto(base + '/admin/index.php');
        await page.locator('#username').fill('admin');
        await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
        await Promise.all([page.waitForURL('**/admin/dashboard.php'), page.locator('form').first().locator('button[type=submit]').click()]);

        const enter = async () => {
            await page.goto(base + '/limits/');
            await page.locator('#admin-btn-edit').click();
            await page.waitForFunction(() => document.body.classList.contains('edit-mode-active'));
        };
        const shown = async (index, selector) => page.locator(`.row [data-list-index="${index}"] ${selector}`)
            .evaluate(el => getComputedStyle(el).display !== 'none');
        await enter();
        const row = page.locator('.row[data-editable-list]');
        if (await row.getAttribute('data-list-min') !== '2' || await row.getAttribute('data-list-max') !== '3') throw Error('limit attributes missing');

        // At the minimum: no delete, add available
        await page.locator('.row [data-list-index="0"]').hover();
        if (await shown(0, '.list-delete-btn')) throw Error('delete shown at the minimum: ' + await page.locator('.row [data-list-index="0"] .list-delete-btn').evaluate(el => el.className + ' | items ' + el.closest('[data-editable-list]').querySelectorAll('[data-list-index]').length + ' | min ' + el.closest('[data-editable-list]').dataset.listMin + ' | rule ' + [...document.styleSheets].some(sh => { try { return [...sh.cssRules].some(r => (r.selectorText || '').includes('list-limit-hidden')); } catch (e) { return false; } })));
        if (!await shown(0, '.list-item-add-btn')) throw Error('add hidden below the maximum');

        // Horizontal reorder: drop Alpha on the right half of Beta
        const handle = page.locator('.row [data-list-index="0"] .list-drag-handle');
        const target = await page.locator('.row [data-list-index="1"]').boundingBox();
        const from = await handle.boundingBox();
        await page.mouse.move(from.x + from.width / 2, from.y + from.height / 2);
        await page.mouse.down();
        const endX = target.x + target.width * 0.8, endY = target.y + target.height * 0.25;
        for (let i = 1; i <= 12; i++) await page.mouse.move(from.x + (endX - from.x) * i / 12, from.y + (endY - from.y) * i / 12);
        if (!await page.locator('.row [data-list-index="1"]').evaluate(el => el.classList.contains('drag-over-right'))) throw Error('no right-edge marker in a row');
        await page.screenshot({ path: process.env.REVIEW_SCREENSHOTS + '/row-drag.png' });
        await page.mouse.up();
        await page.locator('#admin-btn-save').click();
        await until(() => titles().join() === 'Beta,Alpha', 'horizontal reorder saved');

        // Add one: at the maximum, no add, delete available
        await enter();
        await page.locator('.row [data-list-index="0"]').hover();
        await Promise.all([page.waitForNavigation({ waitUntil: 'load' }), page.locator('.row [data-list-index="0"] .list-item-add-btn').click()]);
        await until(() => titles().length === 3, 'third item added');
        await page.waitForFunction(() => document.body.classList.contains('edit-mode-active'));
        await page.locator('.row [data-list-index="0"]').hover();
        if (await shown(0, '.list-item-add-btn')) throw Error('add shown at the maximum');
        if (!await shown(0, '.list-delete-btn')) throw Error('delete hidden above the minimum');
        await page.screenshot({ path: process.env.REVIEW_SCREENSHOTS + '/row-max.png' });

        // Editor dialogs on a site with color-scheme: dark keep light, readable inputs
        const fields = await page.evaluate(() => {
            const style = document.createElement('style');
            style.textContent = 'html { color-scheme: dark; }';
            document.head.appendChild(style);
            const modal = document.createElement('div');
            modal.className = 'editor-modal';
            modal.style.display = 'flex';
            modal.innerHTML = '<div class="editor-modal-content"><input type="text" class="prompt-dialog-input" value="x"><select class="prompt-dialog-input"><option>x</option></select></div>';
            document.body.appendChild(modal);
            const result = [...modal.querySelectorAll('.prompt-dialog-input')].map(el => getComputedStyle(el).backgroundColor);
            modal.remove(); style.remove();
            return result;
        });
        if (fields.some(color => color !== 'rgb(255, 255, 255)')) throw Error('dialog inputs on a dark site: ' + fields.join(', '));

        if (errors.length) throw Error(errors.join('\n'));
        console.log('PASS list limits: min/max attributes, no delete at min, no add at max, horizontal reorder with right-edge marker; dialog inputs light on dark sites');
    } finally {
        await browser.close();
    }
})().catch(error => { console.error(error); process.exit(1); });
