const {chromium} = require('playwright');
const assert = require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const context=await browser.newContext();
 const page=await context.newPage();
 const base=process.env.REVIEW_URL;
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
  await page.evaluate(()=>openPageFromList('en','services/test'));
  await top.waitFor({state:'visible'});assert.equal(await top.textContent().then(s=>s.trim()),'View page');
  assert.match(await top.getAttribute('href'),/\/services\/test$/);
  // Clean content opens directly, leaving the editor tab intact.
  const cleanPopup=context.waitForEvent('page');await top.click();const clean=await cleanPopup;await clean.waitForLoadState();assert.match(clean.url(),/\/services\/test$/);await clean.close();
  assert.equal(await modal.isVisible(),false);
  await page.locator('#nb-page-title').fill('Unsaved title');
  for(const id of ['#topbarContentView','#editorViewBtn','#topbarWebsiteView']) await guarded(id);
  await top.click({button:'middle'});await modal.waitFor({state:'visible'});await cancel();
  await top.click();const savedPopup=context.waitForEvent('page');await page.locator('#modalAlt').click();const saved=await savedPopup;await saved.waitForLoadState();await saved.close();
  assert.equal(await page.evaluate(()=>isDirty),true,'Viewing saved content does not discard the editor buffer');
  // Real browser navigation also warns; dismissing keeps the editor and changes.
  const warning=page.waitForEvent('dialog');const navigation=page.evaluate(()=>{location.href='/';});const dialog=await warning;assert.equal(dialog.type(),'beforeunload');await dialog.dismiss();await navigation;
  assert.match(page.url(),/admin\/dashboard/);
  await page.evaluate(()=>switchTab('content'));
  await page.evaluate(()=>openPageFromList('en','home'));
  await top.waitFor({state:'visible'});
  assert.equal(await page.evaluate(()=>isDirty),false,'Freshly loaded pages do not inherit stale dirty state');
  assert.equal(await top.getAttribute('href'),base+'/','Home links to the site root');
  await page.evaluate(()=>switchTab('news'));
  await page.waitForFunction(()=>newsData.some(p=>p.id==='test'));
  await page.evaluate(()=>editPost('test'));await top.waitFor({state:'visible'});
  assert.equal(await top.textContent().then(s=>s.trim()),'View post');
  await page.locator('#newsTitle').fill('Changed post');
  for(const id of ['#topbarContentView','#newsViewBtn','#topbarWebsiteView']) await guarded(id);
  await page.locator('#newsSlug').fill('changed-post');
  // Failed saving closes the temporary tab and never navigates away.
  await page.locator('#newsTitle').fill('');await top.click();
  const failedPopup=context.waitForEvent('page');await page.locator('#modalConfirm').click();const failed=await failedPopup;
  if(!failed.isClosed()) await failed.waitForEvent('close');
  assert.match(page.url(),/admin\/dashboard/);
  await page.locator('#newsTitle').fill('Changed post');await top.click();
  const updatedPopup=context.waitForEvent('page');await page.locator('#modalConfirm').click();const updated=await updatedPopup;
  await updated.waitForURL('**/news/changed-post');await updated.close();
  assert.match(await top.getAttribute('href'),/\/news\/changed-post$/);
  assert.equal(await page.evaluate(()=>newsHasUnsavedChanges()),false);
  await page.evaluate(()=>switchTab('events'));await page.waitForFunction(()=>eventsData?.events?.length>0);
  await page.evaluate(()=>openEventEditor(0));await top.waitFor({state:'visible'});
  assert.equal(await top.textContent().then(s=>s.trim()),'View event');
  assert.match(await top.getAttribute('href'),/\/events\/test-event$/);
  await page.locator('[data-event-path="events.0.title.en"]').fill('Changed event');
  for(const id of ['#topbarContentView','#eventViewBtn','#topbarWebsiteView']) await guarded(id);
  await top.click();const eventPopup=context.waitForEvent('page');await page.locator('#modalConfirm').click();const viewedEvent=await eventPopup;
  await viewedEvent.waitForURL('**/events/test-event');await viewedEvent.close();
  await top.waitFor({state:'hidden'});
  await page.evaluate(()=>openEventEditor(0));await page.locator('[data-event-path="events.0.title.en"]').fill('Discarded change');
  await page.locator('#topbarWebsiteView').click();await modal.waitFor({state:'visible'});
  await Promise.all([page.waitForURL(base+'/'),page.locator('#modalConfirm').click()]);
  assert.deepEqual(errors,[]);
  console.log('PASS: contextual links, pages/news/events, cancel, discard, save, save failure, updated URL and browser leave protection');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
