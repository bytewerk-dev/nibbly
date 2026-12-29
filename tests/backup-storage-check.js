const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

(async () => {
    const browser = await chromium.launch();
    const page = await browser.newPage({acceptDownloads:true});
    const errors = [];
    let scans = 0;
    page.on('pageerror', e => errors.push(e.message));
    page.setDefaultTimeout(7500);
    const base = process.env.REVIEW_URL;
    await page.route('**/*', route => {
        if (route.request().url().includes('action=backup-remote-list')) scans++;
        return route.request().url().startsWith(base + '/') ? route.continue() : route.abort();
    });
    try {
        await page.goto(base + '/admin/index.php');
        await page.fill('#username','admin');
        await page.fill('#password', process.env.REVIEW_PASSWORD);
        await page.click('#loginForm button[type=submit]');
        await page.waitForURL('**/admin/dashboard.php');
        await page.click('[data-tab="backup"]');
        const refresh = page.locator('#backupLocationRefresh');
        await refresh.waitFor();
        assert.equal(scans,0);
        const row = text => page.locator('#scheduledListBody tr').filter({hasText:text});
        const full = row('Full website'), editorial = row('Without media');
        const actions = r => r.locator('.scheduled-list__actions button');
        await refresh.click();
        await page.waitForSelector('#backupLocationStatus:not(:empty)');
        await page.waitForSelector('#backupLocationRefresh:enabled');
        assert.equal(scans,7);
        assert.equal(await page.locator('#scheduledListBody tr').count(),2);
        assert.equal(await full.locator('[data-state=error]').count(),1);
        assert.equal(await editorial.locator('[data-target=fault]').count(),0);
        assert.equal(await actions(full).count(),2);
        await actions(full).nth(1).click();
        await page.click('#modalConfirm');
        await page.waitForSelector('#modalText input[name=restoreMode]');
        await page.click('#modalCancel');
        await actions(full).last().click();
        await page.click('#modalConfirm');
        await full.locator('[data-target=local][data-state=absent]').waitFor();
        const [download] = await Promise.all([page.waitForEvent('download'), (async () => {
            await actions(full).first().click();
            await page.click('#modalConfirm');
        })()]);
        assert.equal(download.suggestedFilename(),process.env.REVIEW_FULL);
        const copy = path.join(process.env.REVIEW_ROOT,'backups',process.env.REVIEW_FULL);
        assert.deepEqual(fs.readFileSync(await download.path()),fs.readFileSync(copy));
        await full.locator('[data-target=b][data-state=missing]').click();
        await page.click('#modalConfirm');
        await full.locator('[data-target=b][data-state=present]').waitFor();
        const home = path.join(process.env.REVIEW_ROOT,'content/pages/en_home.json');
        fs.writeFileSync(home,JSON.stringify({title:'Later'}));
        await actions(editorial).nth(1).click();
        await page.click('#modalConfirm');
        await page.waitForSelector('.modal-backup-review');
        await page.click('#modalCancel');
        assert.match(fs.readFileSync(home,'utf8'),/Later/);
        await editorial.getByRole('button',{name:'Upload to all missing destinations'}).click();
        await page.click('#modalConfirm');
        await editorial.locator('[data-target=c][data-state=present]').waitFor();
        assert.equal(await editorial.locator('[data-state=present]').count(),4);
        if (process.env.REVIEW_SCREENSHOTS) {
            for (const name of ['scheduled-list','backup-remote']) {
                await page.locator('.'+name).screenshot({path:path.join(process.env.REVIEW_SCREENSHOTS,name+'.png')});
            }
        }
        await actions(full).last().click();
        await page.click('#modalConfirm');
        await full.locator('[data-target=local][data-state=absent]').waitFor();
        assert(!fs.existsSync(copy));
        await full.locator('[data-target=b][data-state=copy]').click();
        await page.click('#modalConfirm');
        await full.locator('[data-target=local][data-state=present]').waitFor();
        for (const width of [320,480,768,820,1280]) {
            await page.setViewportSize({width,height:900});
            assert(await page.locator('.scheduled-list').evaluate(el => el.scrollWidth <= el.clientWidth+1),width);
        }
        const form = page.locator('#scheduledBackupForm');
        const field = key => form.locator('[data-delivery='+key+']');
        assert.equal(await field('mode').inputValue(),'local');
        await field('mode').selectOption('fallback');
        await field('primary').selectOption('a');
        await field('reserve').selectOption('b');
        await Promise.all([page.waitForResponse(r=>r.request().postData()?.includes('backup-update-settings')),
            page.click('#scheduledSaveBtn')]);
        await page.reload();
        await page.click('[data-tab="backup"]');
        await field('primary').waitFor();
        assert.equal(await field('primary').inputValue(),'a');
        assert.equal(await field('reserve').inputValue(),'b');
        assert.equal(await page.locator('#editorialScheduleForm [data-delivery=mode]').inputValue(),'local');
        assert.deepEqual(errors,[]);
        console.log('PASS remote-only rows, scoped scans, partial failure, download, restore preview, manual uploads, 320–1280 and policy persistence');
    } catch (error) {
        console.error(errors,await page.locator('#scheduledListBody').innerText());
        throw error;
    } finally { await browser.close(); }
})().catch(err => {console.error(err); process.exitCode = 1;});
