const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage();page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 try{
  const base=process.env.REVIEW_URL;await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#settings/news');
  await page.waitForFunction(()=>document.querySelectorAll('#newsCategoriesBody tr').length===2);
  const save=async()=>{
   const response=page.waitForResponse(r=>r.url().includes('api.php')&&(r.request().postData()||'').includes('save-news-categories'));
   await page.locator('#saveNewsSettingsBtn').click();assert.equal((await (await response).json()).success,true);
   await page.waitForFunction(()=>!document.getElementById('saveNewsSettingsBtn').disabled);
  };
  assert.equal(await page.locator('#newsCategoriesBody [data-field=name]').first().inputValue(),'News');
  assert.equal(await page.locator('#newsCategoriesBody [data-field=name]').first().isEditable(),true);
  await page.locator('#newsTimezone').selectOption('Asia/Kathmandu');
  await page.locator('#newsCategoriesBody [data-field=name]').first().fill('Renamed news');await save();
  await page.reload();await page.waitForFunction(()=>document.querySelectorAll('#newsCategoriesBody tr').length===2);
  assert.equal(await page.locator('#newsTimezone').inputValue(),'Asia/Kathmandu');
  assert.equal(await page.locator('#newsCategoriesBody [data-field=name]').first().inputValue(),'Renamed news');
  assert.equal(await page.locator('#newsCategoriesBody [data-field=slug]').first().inputValue(),'news');
  await page.locator('#newsCategoriesBody tr').last().getByRole('button',{name:'Delete',exact:true}).click();await save();
  await page.reload();await page.waitForFunction(()=>document.querySelectorAll('#newsCategoriesBody tr').length===1);
  await page.locator('#newsAddCategoryBtn').click();await page.locator('#newsCategoriesBody [data-field=name]').last().fill('New category');await save();
  await page.reload();await page.waitForFunction(()=>document.querySelectorAll('#newsCategoriesBody tr').length===2);
  assert.deepEqual(await page.locator('#newsCategoriesBody [data-field=name]').evaluateAll(els=>els.map(e=>e.value)),['Renamed news','New category']);
  // Opening from another settings panel must populate the same stored rows.
  await page.locator('[data-settings-tab=branding]').click();await page.locator('[data-settings-tab=news]').click();
  await page.waitForFunction(()=>document.querySelector('#newsCategoriesBody [data-field=name]')?.value==='Renamed news');
  assert.deepEqual(errors,[]);
  console.log('PASS: existing categories visible/editable; rename, delete, add and persistence after reload/tab navigation');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
