const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const page=await browser.newPage({viewport:{width:1440,height:1000}});
 page.setDefaultTimeout(10000);page.setDefaultNavigationTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const base=process.env.REVIEW_URL;
 const selectors={pages:'#pageListTable',news:'#newsListTable',events:'#eventsListTable',people:'.people-table'};
 async function visit(kind){
  console.log('Checking '+kind);
  await page.goto(base+'/admin/dashboard.php#'+kind);
  const rows = kind === 'news' ? '#newsListBody tr' : selectors[kind]+' tbody tr';
  await page.locator(rows).first().waitFor();
 }
 try{
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  for(const kind of Object.keys(selectors)){
   await visit(kind);
   const table=page.locator(selectors[kind]);
   assert.equal(await table.locator('thead .nb-list-image-col').count(),1,kind);
   const img=table.locator('.nb-list-thumbnail__image').first();await img.waitFor();
   await page.waitForFunction(sel=>{const img=document.querySelector(sel+' .nb-list-thumbnail__image');return img?.complete&&img.naturalWidth>0;},selectors[kind]);
   assert.equal(await img.getAttribute('alt'),'');
  }
  await visit('pages');
  assert.ok(await page.locator('#pageListTable .nb-list-thumbnail:not(:has(img))').count());
  const unsafe=await page.evaluate(()=>NbListThumbnails.cell('pages','javascript:alert(1)'));assert.ok(!unsafe.includes('<img'));
  await page.evaluate(()=>document.querySelector('#pageListTable .nb-list-thumbnail__image').src='/missing-test-image.png');
  await page.waitForFunction(()=>!document.querySelector('#pageListTable .nb-list-thumbnail__image'));
  await page.goto(base+'/admin/dashboard.php#settings/theme');
  await page.locator('#settingsThumbnails-pages + .toggle-slider').waitFor({state:'visible'});
  await page.waitForFunction(()=>currentSettings !== null);
  await page.locator('#settingsThumbnails-pages + .toggle-slider').click();await page.locator('#settingsThumbnails-events + .toggle-slider').click();
  const response=page.waitForResponse(r=>r.url().includes('api.php')&&r.request().method()==='POST'&&r.request().postData()?.includes('save-settings'));
  await page.locator('#saveThemeBtn').click();assert.ok((await (await response).json()).success);
  for(const kind of Object.keys(selectors)){
   await page.evaluate(kind=>{location.hash=kind;},kind);
   await page.locator(selectors[kind]).waitFor({state:'visible'});
   assert.equal(await page.locator(selectors[kind]+' thead .nb-list-image-col').count(),['pages','events'].includes(kind)?0:1,kind+' persisted independent preference');
  }
  await visit('pages');assert.equal(await page.locator('#pageListTable .nb-list-image-col').count(),0);
  await visit('events');assert.equal(await page.locator('#eventsListTable .nb-list-image-col').count(),0);
  await page.goto(base+'/admin/dashboard.php#settings/theme');await page.locator('#settingsThumbnails-pages + .toggle-slider').waitFor({state:'visible'});
  assert.equal(await page.locator('#settingsThumbnails-pages').isChecked(),false);
  assert.equal(await page.locator('#settingsThumbnails-news').isChecked(),true);
  await page.setViewportSize({width:390,height:844});await visit('news');
  const size=await page.locator('#newsListTable .nb-list-thumbnail').first().boundingBox();assert.equal(size.width,36);assert.equal(size.height,36);
  assert.deepEqual(errors,[]);
  console.log('PASS thumbnails: all four lists, actual images, missing/failed/unsafe images, independent settings, reload, mobile, no JS errors');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
