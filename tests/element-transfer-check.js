const {chromium} = require('playwright');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const {REVIEW_ROOT:root, REVIEW_PASSWORD:password, REVIEW_URL:url} = process.env;
const stored = (name='pages/en_services__test')=>JSON.parse(fs.readFileSync(root+'/content/'+name+'.json'));
const issues = name=>stored(name).sections[0].data.items;
(async()=>{
    const browser = await chromium.launch();
    const p = await browser.newPage({viewport:{width:1360,height:940}});
    p.setDefaultTimeout(4500);
    const errors=[];
    p.on('pageerror', e=>errors.push(e.message));
    // Keep the OS clipboard untouched. Simulate permission denial and clipboard changes across pages.
    await p.addInitScript(()=>{
        const browserPermissions=navigator.permissions;
        const permission=new EventTarget();
        permission.state='granted';
        window.setClipboardPermission=state=>{
            permission.state=state;
            permission.dispatchEvent(new Event('change'));
        };
        window.reads=0;
        Object.defineProperty(navigator,'permissions',{value:{
            async query({name}) {
                if(window.useBrowserPermission)return browserPermissions.query({name});
                if(name!=='clipboard-read')throw Error();
                return permission;
            }
        }});
        Object.defineProperty(navigator,'clipboard',{value:{
            async writeText(value) { if(window.deny)throw Error(); sessionStorage.clip=value; },
            async readText() {
                window.reads++;
                if(window.emptyOnce){window.emptyOnce=false;return '';}
                const {state}=await navigator.permissions.query({name:'clipboard-read'});
                if(window.deny || state!=='granted')throw new DOMException('Waiting for access','NotAllowedError');
                return sessionStorage.clip;
            }
        }});
    });
    const $=sel=>p.locator(sel);
    const button=name=>$('.nb-transfer').getByRole('button',{name,exact:true});
    const confirm=()=>$('.nb-transfer .nb-x-primary').click();
    const closed=()=>$('.nb-transfer').waitFor({state:'detached'});
    const editions=$('.edition');
    const edit=async path=>{
        await p.goto(url+path);
        if (!await p.evaluate(()=>document.body.classList.contains('edit-mode-active'))) await $('#admin-btn-edit').click();
        await $('.edit-mode-active').first().waitFor();
    };
    const trigger=async(key,loc=editions.first(),bar='.editable-list-overlay')=>{
        await loc.evaluate(e=>e.scrollIntoView({block:'center'}));
        await loc.hover();
        await loc.locator(bar+' [data-transfer="'+key+'"]').first().click();
    };
    const checkItemBar=async (owner,selector)=>{
        const bar=owner.locator(selector);
        const measure=async()=>{
            const rect=await bar.boundingBox();
            const width=p.viewportSize().width;
            assert(rect.width>(await owner.boundingBox()).width,'bar can extend past a narrow item');
            assert(rect.x>=7 && rect.x+rect.width<=width-7,'bar stays inside viewport');
            const rows=await bar.locator('button:visible').evaluateAll(buttons=>
                buttons.map(b=>Math.round(b.getBoundingClientRect().top)));
            assert(rows.length>=6);
            assert.equal(new Set(rows).size,1,'buttons fit on one row');
        };
        // Simulate a narrow theme without having to duplicate its markup.
        const style=await p.addStyleTag({content:'.edition, .block-gallery__item { width:130px; min-height:160px; }'});
        await p.setViewportSize({width:390,height:900});
        await owner.evaluate(e=>e.scrollIntoView({block:'center',behavior:'instant'}));
        await owner.hover();
        await measure();
        await bar.locator('[data-transfer=json]').focus();
        await p.setViewportSize({width:320,height:900});
        await p.waitForFunction(()=>window.visualViewport.width<=320);
        await measure();
        await p.evaluate(()=>document.activeElement.blur());
        await style.evaluate(el=>el.remove());
        await p.setViewportSize({width:1360,height:940});
    };
    try {
        await p.goto(url+'/admin/index.php');
        await $('#username').fill('admin');
        await $('#password').fill(password);
        await Promise.all([p.waitForURL('**/admin/dashboard.php'),p.locator('form').first().locator('button[type=submit]').click()]);
        await edit('/services/test/');
        await trigger('duplicate');
        await button('Cancel').click();
        assert.equal(issues().length,1);
        await trigger('duplicate');
        await confirm();await closed();
        assert.equal(issues().length,2);
        await $('#admin-btn-undo').click();
        await editions.nth(1).waitFor({state:'detached'});
        assert.equal(issues().length,1);
        await $('#admin-btn-redo').click();
        await editions.nth(1).waitFor();
        assert.equal(issues().length,2);
        assert.deepEqual(await editions.first().locator('[data-transfer]').evaluateAll(nodes=>nodes.map(b=>b.dataset.transfer)),
            ['duplicate','copy','paste','json']);
        await trigger('copy');
        await p.waitForFunction(()=>!!sessionStorage.clip);
        assert.equal(await $('.nb-transfer').count(),0);
        assert.equal(await p.evaluate(()=>window.reads),0);
        await p.evaluate(()=>sessionStorage.clip='');
        const mod=process.platform==='darwin'?'Meta':'Control';
        await editions.first().locator('[data-transfer=copy]').focus();
        await p.keyboard.press(mod+'+c');
        await p.waitForFunction(()=>!!sessionStorage.clip);
        const item=JSON.parse(await p.evaluate(()=>sessionStorage.clip));
        assert.equal(item.type,'publication');
        assert.equal(item.kind,'item');
        item.data.pdf.text='Updated in a text editor';
        await p.evaluate(obj=>sessionStorage.clip=JSON.stringify(obj),item);
        await edit('/');
        await editions.first().locator('[data-transfer=paste]').focus();
        await p.keyboard.press(mod+'+v');
        await $('.nb-transfer .nb-x-primary').waitFor();
        await p.evaluate(()=>sessionStorage.clip='Other text');
        await confirm();await closed();
        assert.equal(issues('pages/en_home')[1].pdf.text,item.data.pdf.text);
        assert.equal(stored('pages/en_home').sections[0].data.columns,2);
        assert.equal(issues()[0].pdf.text,'Read');
        console.log('PASS cancellation, independent copies, undo/redo and cross-page clipboard');
        // Use the browser's real permission change event, with clipboard data confined to the fixture.
        await p.evaluate(()=>{
            window.useBrowserPermission=true;
            window.reads=0;
            sessionStorage.clip='';
            navigator.clipboard.write=async items=>{
                const blob=await items[0].getType('text/plain');
                sessionStorage.clip=await blob.text();
            };
        });
        await trigger('copy');
        await p.waitForFunction(()=>!!sessionStorage.clip);
        assert.equal(JSON.parse(await p.evaluate(()=>sessionStorage.clip)).type,'publication');
        await trigger('paste');
        await button('Try again').waitFor();
        await p.context().grantPermissions(['clipboard-read'],{origin:url});
        await button('Insert').waitFor();
        assert.equal(await p.evaluate(()=>window.reads),2);
        await button('Cancel').click();
        await p.evaluate(()=>{window.useBrowserPermission=false;delete navigator.clipboard.write;});
        console.log('PASS ClipboardItem text and Chromium permission change');
        await p.evaluate(obj=>{
            sessionStorage.clip=JSON.stringify(obj);
            window.reads=0;
            window.setClipboardPermission('prompt');
        },item);
        await trigger('paste');
        await button('Try again').waitFor();
        assert.equal(await $('.nb-x-source').count(),0);
        await p.evaluate(()=>window.setClipboardPermission('granted'));
        await button('Insert').waitFor();
        assert.equal(await p.evaluate(()=>window.reads),2);
        assert.equal(await $('.nb-transfer select').count(),0);
        await button('Cancel').click();
        await p.evaluate(()=>{window.reads=0;window.emptyOnce=true;});
        await trigger('paste');
        await button('Insert').waitFor();
        assert.equal(await p.evaluate(()=>window.reads),2);
        await button('Cancel').click();
        await p.evaluate(()=>{window.reads=0;window.setClipboardPermission('prompt');});
        await trigger('paste');
        await button('Try again').waitFor();
        await p.keyboard.press('Escape');
        await p.evaluate(()=>window.setClipboardPermission('granted'));
        assert.equal(await p.evaluate(()=>window.reads),1,'a closed dialog never reads again');
        assert.equal(issues('pages/en_home').length,2);
        console.log('PASS delayed clipboard grant, empty first result, one automatic retry and cancellation');
        await p.setViewportSize({width:390,height:844});
        await p.evaluate(()=>{window.deny=true;window.reads=0;window.setClipboardPermission('denied');});
        await trigger('copy');
        assert.deepEqual(JSON.parse(await $('.nb-x-source').inputValue()).data,issues()[0]);
        await p.keyboard.press('Escape');
        await trigger('paste');
        await button('Paste JSON').waitFor();
        assert.equal(await p.evaluate(()=>window.reads),1);
        assert.equal(await $('.nb-x-source').count(),0);
        await p.evaluate(obj=>{
            const clipboardData=new DataTransfer();
            clipboardData.setData('text/plain',JSON.stringify(obj));
            document.dispatchEvent(new ClipboardEvent('paste',{clipboardData,bubbles:true,cancelable:true}));
        },item);
        await button('Cancel').click();
        assert.equal(await p.evaluate(()=>window.reads),1,'native paste does not request clipboard access again');
        await trigger('json');
        assert.ok(await $('.nb-transfer').evaluate(el=>el.clientWidth>=el.scrollWidth-1 && el.getBoundingClientRect().right<=390));
        await $('.nb-x-source').fill('{');await confirm();
        await $('.nb-x-error').waitFor();
        await $('.nb-x-source').fill(JSON.stringify({...item,data:{...item.data,title:'From JSON'}}));await confirm();
        await button('Insert').click();await closed();
        assert.deepEqual(issues('pages/en_home').map(row=>row.title),['Issue 1','From JSON','Issue 1']);
        assert.equal(issues('pages/en_home')[2].pdf.text,item.data.pdf.text);
        await $('#admin-btn-undo').click();
        await editions.nth(2).waitFor({state:'detached'});
        assert.equal(issues('pages/en_home').length,2);
        await p.setViewportSize({width:1360,height:940});
        await trigger('json');
        await $('.nb-x-source').fill('keep this edit');
        await button('Insert from template').click();
        await button('Paste JSON').click();
        assert.equal(await $('.nb-x-source').inputValue(),'keep this edit');
        assert.equal(await p.evaluate(()=>window.reads),1,'opening JSON and templates never reads the clipboard');
        await button('Save as template').click();
        await $('.nb-x-field input').first().fill('My publication');
        await confirm();await closed();
        // The receiving page has no list. Its first item must work as soon as the
        // server replaces the sections, with exactly the same controls as after reload.
        const receiver=()=>stored('pages/en_services__receiver').sections;
        const beforeInsert=receiver();
        await edit('/services/receiver/');
        assert.equal(await editions.count(),0);
        await trigger('json',$('.editable-section').first(),'.nibbly-editor-section-overlay');
        await button('Insert from template').click();
        await $('.nb-x-library .nb-x-primary').click();
        await $('.nb-x-hint').first().waitFor();
        await confirm();await closed();
        const wrapped=receiver()[1];
        assert.equal(wrapped.type,'site-editions');
        assert.deepEqual(wrapped.data.items,[issues('pages/en_home')[0]]);
        assert.deepEqual(receiver(),[...beforeInsert,wrapped]);
        const checkGroup=async()=>{
            assert.equal(await editions.count(),1);
            assert.equal(await editions.first().getAttribute('data-group'),'sections.1.data.items.0');
            assert.equal(await editions.first().getAttribute('data-group-editor-ready'),'true');
            assert.equal(await editions.locator('.editable-list-overlay').count(),1);
        };
        await checkGroup();
        await checkItemBar(editions.first(),'.editable-list-overlay');
        await $('#admin-btn-save').click();
        await $('.nb-notice-toast[data-type="success"] .toast-message').filter({hasText:/^Saved!?$/}).waitFor();
        await edit('/services/receiver/');
        await checkGroup();
        assert.deepEqual(receiver(),[...beforeInsert,wrapped]);
        console.log('PASS first publication on a different page, group controls and save confirmation');
        await edit('/services/test/');
        await $('.editable-section').nth(1).hover();
        await $('.editable-section').nth(1).locator('.section-add-btn-toggle').first().click();
        await $('.section-type-picker [data-transfer=json]').click();
        await button('Insert from template').click();
        // Click the enhanced listbox options to exercise the full pointer sequence.
        const chooseFilter=async(index,value)=>{
            const filter=$('.nb-x-filters .nb-select').nth(index);
            await filter.locator('.nb-select__button').click();
            const menu=$('.nb-transfer .nb-select__list:visible');
            const option=await filter.locator('select').evaluate((el,val)=>
                Array.from(el.options).findIndex(opt=>opt.value===val),value);
            assert.ok(option>=0,'filter contains '+value);
            await menu.getByRole('option').nth(option).click();
            assert.ok(await $('.nb-transfer[open]').isVisible(),'selecting a filter keeps the library open');
            assert.equal(await filter.locator('select').inputValue(),value);
            assert.equal(await menu.count(),0);
        };
        await chooseFilter(0,'shared');
        assert.equal(await $('.nb-x-library .nb-x-card').count(),0);
        await chooseFilter(0,'private');
        await chooseFilter(1,'publication');
        await chooseFilter(2,'en');
        assert.equal(await $('.nb-x-library .nb-x-card strong').innerText(),'My publication');
        console.log('PASS template scope, type and language filters keep the dialog open');
        await $('.nb-x-library .nb-x-primary').click();
        await $('.nb-x-hint').first().waitFor();
        await confirm();await closed();
        assert.equal(stored().sections[2].type,'site-editions');
        assert.equal(stored().sections[2].data.items.length,1);
        assert.notEqual(stored().sections[2].id,stored().sections[0].id);
        await $('#admin-btn-undo').click();
        await $('.editable-section').nth(3).waitFor({state:'detached'});
        assert.equal(stored().sections.length,3);
        console.log('PASS permission fallback, template across reload, wrapper and undo');
        await checkItemBar($('.block-gallery__item').first(),'.news-gallery-tools');
        console.log('PASS gallery and list item controls beyond card edges at 390 and 320 px');
        await trigger('duplicate',$('.block-gallery__item').first(),'.news-gallery-tools');
        await confirm();await closed();
        assert.equal(stored().sections[2].images.length,2);
        await trigger('duplicate',$('.editable-section').first(),'.nibbly-editor-section-overlay');
        await confirm();await closed();
        assert.deepEqual(stored().sections[1].data,stored().sections[0].data);
        await edit('/news/block-post');
        await trigger('duplicate',$('[data-news-block="sections.0"]'),'.news-block-tools');
        await confirm();await closed();
        assert.equal(stored('news/2026-01-02-block-post').sections.length,2);
        console.log('PASS gallery image, whole list and news block');
        await p.goto(url+'/admin/dashboard.php#pages');
        await p.waitForFunction(()=>pageListCache?.pages?.length>0);
        await p.evaluate(()=>openPageFromList('en','home'));
        await $('#nb-page-title').waitFor();
        await p.evaluate(()=>toggleSectionOpen(0,true));
        await $('#section-0 .ce-array-item [data-transfer=json]').first().click();
        await button('Insert from template').click();
        await chooseFilter(0,'private');
        await p.mouse.click(10,10);
        await closed();
        await $('#section-0 .ce-array-item [data-transfer=duplicate]').first().click();
        await confirm();await closed();
        const count=()=>p.evaluate(()=>currentContent.sections[0].data.items.length);
        assert.equal(await count(),3);
        assert.equal(issues('pages/en_home').length,2);
        await $('#undoBtn').click();assert.equal(await count(),2);
        await $('#redoBtn').click();assert.equal(await count(),3);
        await p.evaluate(()=>saveContent());
        assert.equal(issues('pages/en_home').length,3);
        assert.deepEqual(issues('pages/en_home')[0],issues('pages/en_home')[1]);
        console.log('PASS dashboard draft, undo/redo, save');
        await p.goto(url+'/admin/dashboard.php#news');
        await p.waitForFunction(()=>newsData?.length>0);
        await p.evaluate(()=>editPost('2026-01-02-block-post'));
        await $('#newsBlocks-sections [data-transfer=duplicate]').first().click();
        await confirm();await closed();
        assert.equal(await p.evaluate(()=>newsBlocks.sections.length),3);
        assert.equal(stored('news/2026-01-02-block-post').sections.length,2);
        await p.evaluate(()=>savePost());
        assert.equal(stored('news/2026-01-02-block-post').sections.length,3);
        console.log('PASS dashboard news draft and save');
        assert.deepEqual(errors,[]);
    } catch (e) {
        console.error(errors,await $('.nb-transfer').allTextContents());
        throw e;
    } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exitCode=1;});
