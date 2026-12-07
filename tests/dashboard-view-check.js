const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext();
 const page=await context.newPage();
 const base=process.env.REVIEW_URL;
 const dashboard=async()=>{await page.goto(base+'/admin/dashboard.php#pages');await page.waitForFunction(()=>pageListCache?.pages?.length>0);};
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const top=page.locator('#topbarContentView'), modal=page.locator('#modalOverlay');
 const cancel=async()=>{await page.locator('#modalCancel').click();await modal.waitFor({state:'hidden'});};
 const guarded=async selector=>{await page.locator(selector).click();await modal.waitFor({state:'visible'});assert.match(await modal.textContent(),/unsaved|Unsaved/);await cancel();};
 try{
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#pages');
  await page.waitForFunction(()=>pageListCache?.pages?.length>0);
  assert.equal(await top.isVisible(),false);
  assert.equal(await page.locator('#topbarWebsiteView').isVisible(),true);
  assert.equal(await page.locator('#topbarWebsiteView').innerText(),'Go to Website');
  await page.evaluate(()=>openPageFromList('en','services/test'));
  await top.waitFor({state:'visible'});assert.equal(await top.textContent().then(s=>s.trim()),'View Page');
  assert.match(await top.getAttribute('href'),/\/services\/test$/);
  assert.equal(await page.locator('#topbarWebsiteView').isVisible(),false);
  assert.equal(await page.locator('.topbar-actions a:visible').count(),1);
  assert.equal(await page.locator('#editorViewBtn').innerText(),'View Page');
  // Clean content switches this tab to the frontend.
  await top.click();await page.waitForURL('**/services/test');assert.equal(context.pages().length,1);
  await dashboard();await page.evaluate(()=>openPageFromList('en','services/test'));await top.waitFor({state:'visible'});
  await page.locator('#nb-page-title').fill('Unsaved title');
  for(const id of ['#topbarContentView','#editorViewBtn']) await guarded(id);
  // Native new-tab gestures bypass the modal and preserve the dirty editor.
  for(const gesture of [{button:'middle'},{modifiers:[process.platform==='darwin'?'Meta':'Control']}]) {
   const popup=context.waitForEvent('page');await top.click(gesture);const tab=await popup;
   await tab.waitForURL('**/services/test');assert.match(tab.url(),/\/services\/test$/);await tab.close();
   assert.equal(await modal.isVisible(),false);assert.equal(await page.evaluate(()=>isDirty),true);
  }
  // Both keyboard modifiers bypass our handler, independent of OS browser bindings.
  for(const modifier of ['metaKey','ctrlKey']) {
   assert.equal(await page.evaluate(modifier=>{
    const event=new MouseEvent('click',{[modifier]:true,cancelable:true});
    viewWithUnsavedCheck(event,document.getElementById('editorViewBtn'),()=>true,()=>{throw Error('Unexpected save');});
    return event.defaultPrevented;
   },modifier),false);
  }
  // Real browser navigation also warns; dismissing keeps the editor and changes.
  const warning=page.waitForEvent('dialog');const navigation=page.evaluate(()=>{location.href='/';});const dialog=await warning;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await navigation;
  assert.match(page.url(),/admin\/dashboard/);
  // Explicit discard navigates once without a second beforeunload dialog.
  let unexpectedDialogs=0;
  page.on('dialog',async dialog=>{unexpectedDialogs++;await dialog.dismiss();});
  await top.click();await page.locator('#modalAlt').click();await page.waitForURL('**/services/test');
  assert.equal(unexpectedDialogs,0);assert.equal(context.pages().length,1);
  await dashboard();await page.evaluate(()=>openPageFromList('en','services/test'));await top.waitFor({state:'visible'});
  assert.notEqual(await page.locator('#nb-page-title').inputValue(),'Unsaved title');
  await page.locator('#nb-page-title').fill('Saved page title');
  await page.locator('#editorViewBtn').click();await page.locator('#modalConfirm').click();await page.waitForURL('**/services/test');
  assert.equal(unexpectedDialogs,0);
  await dashboard();await page.evaluate(()=>openPageFromList('en','services/test'));await top.waitFor({state:'visible'});
  assert.equal(await page.locator('#nb-page-title').inputValue(),'Saved page title');
  await page.evaluate(()=>switchTab('content'));
  await page.evaluate(()=>openPageFromList('en','home'));
  await top.waitFor({state:'visible'});
  assert.equal(await page.evaluate(()=>isDirty),false,'Freshly loaded pages do not inherit stale dirty state');
  assert.equal(await top.getAttribute('href'),base+'/','Home links to the site root');
  await page.evaluate(()=>switchTab('news'));
  await page.waitForFunction(()=>newsData.some(p=>p.id==='test'));
  await page.evaluate(()=>editPost('test'));await top.waitFor({state:'visible'});
  assert.equal(await top.textContent().then(s=>s.trim()),'View Post');
  assert.equal(await page.locator('.topbar-actions a:visible').count(),1);
  assert.equal(await page.locator('#topbarWebsiteView').isVisible(),false);
  await page.locator('#newsTitle').fill('Changed post');
  for(const id of ['#topbarContentView','#newsViewBtn']) await guarded(id);
  await page.locator('#newsSlug').fill('changed-post');
  assert.equal(await page.locator('#newsViewBtn').innerText(),'View Post');
  // Failed saving never navigates away or drops the dirty buffer.
  await page.locator('#newsTitle').fill('');await top.click();await page.locator('#modalConfirm').click();
  await page.locator('.toast.error').waitFor({state:'visible'});
  assert.match(page.url(),/admin\/dashboard/);assert.equal(context.pages().length,1);
  assert.equal(await page.evaluate(()=>newsHasUnsavedChanges()),true);
  await page.locator('#newsTitle').fill('Changed post');await top.click();await page.locator('#modalConfirm').click();
  await page.waitForURL('**/news/changed-post');assert.equal(unexpectedDialogs,0);
  await dashboard();await page.evaluate(()=>switchTab('news'));await page.waitForFunction(()=>newsData.some(p=>p.slug==='changed-post'));
  await page.evaluate(()=>editPost(newsData.find(p=>p.slug==='changed-post').id));await top.waitFor({state:'visible'});
  assert.equal(await page.locator('#newsTitle').inputValue(),'Changed post');
  assert.equal(await page.evaluate(()=>newsHasUnsavedChanges()),false);
  await page.evaluate(()=>switchTab('events'));await page.waitForFunction(()=>eventsData?.events?.length>0);
  await page.evaluate(()=>openEventEditor(0));await top.waitFor({state:'visible'});
  assert.equal(await top.textContent().then(s=>s.trim()),'View Event');
  assert.equal(await page.locator('.topbar-actions a:visible').count(),1);
  assert.equal(await page.locator('#topbarWebsiteView').isVisible(),false);
  assert.match(await top.getAttribute('href'),/\/events\/test-event$/);
  await page.locator('[data-event-path="events.0.title.en"]').fill('Changed event');
  for(const id of ['#topbarContentView','#eventViewBtn']) await guarded(id);
  assert.equal(await page.locator('#eventViewBtn').innerText(),'View Event');
  await top.click();await page.locator('#modalConfirm').click();await page.waitForURL('**/events/test-event');
  assert.equal(unexpectedDialogs,0);assert.equal(context.pages().length,1);
  await dashboard();await page.evaluate(()=>switchTab('events'));await page.waitForFunction(()=>eventsData?.events?.length>0);
  assert.equal(await page.evaluate(()=>eventsData.events[0].title.en),'Changed event');
  await page.evaluate(()=>addNewEvent());
  await page.locator('[data-event-path$=".title.en"]').fill('Unsaved new event');
  assert.equal(await top.isVisible(),false);
  assert.equal(await page.locator('#topbarWebsiteView').isVisible(),true);
  await page.locator('#topbarWebsiteView').click();await modal.waitFor({state:'visible'});
  await Promise.all([page.waitForURL(base+'/'),page.locator('#modalAlt').click()]);
  assert.equal(unexpectedDialogs,0);

  await page.setViewportSize({width: 2400, height: 1000});
  await page.goto(base + '/admin/dashboard.php#settings/theme');
  const widthField = page.locator('#settingsContentWidth');
  await page.waitForFunction(() => settingsLoaded);
  assert.equal(await widthField.inputValue(), '1200');
  await widthField.fill('1027');
  await page.locator('#saveThemeBtn').click();
  await page.waitForFunction(() => currentSettings.theme.contentWidth === 1027);
  await page.reload();
  await page.waitForFunction(() => settingsLoaded);
  assert.equal(await widthField.inputValue(), '1027');
  for (const [tab, column] of [['home', '.dashboard-home'], ['pages', '.nb-directory-main'], ['media', '.nb-imgmgr-modal--embedded .nb-imgmgr-content']]) {
   await page.goto(base + '/admin/dashboard.php#' + tab);
   const content = page.locator(column);
   await content.waitFor();
   assert(Math.abs((await content.boundingBox()).width - 1027) < 1, tab);
  }
  await page.goto(base + '/admin/dashboard.php#settings/theme');
  await page.locator('#settingsContentWidthFull').check();
  assert(await widthField.isDisabled());
  await page.locator('#saveThemeBtn').click();
  await page.waitForFunction(() => currentSettings.theme.contentWidth === 'full');
  await page.goto(base + '/admin/dashboard.php#home');
  assert((await page.locator('.dashboard-home').boundingBox()).width > 2000);
  assert.deepEqual(errors,[]);
  console.log('PASS: contextual links, pages/news/events, cancel, discard, save, save failure, updated URL and browser leave protection');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
