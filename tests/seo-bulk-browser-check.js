const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1440,height:1000}});page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));const base=process.env.BULK_URL;
 let calls=0;page.on('request',req=>{if(new URLSearchParams(req.postData()||'').get('action')==='seo-bulk-batch')calls++;});
 try{
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.BULK_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#pages');await page.waitForFunction(()=>window.NB_SEO_LISTS?.pages?.length>50);
  await page.locator('#pageListSearch').fill('Bulk topic');await page.waitForFunction(()=>window.NB_SEO_LISTS?.pages?.length===55);
  await page.locator('[data-seo-bulk=pages]').click();await page.locator('.nb-bulk-picker [data-key]').first().waitFor();
  assert.equal(await page.locator('.nb-bulk-picker [data-key]').count(),55);assert.equal(calls,0);
  assert.equal(await page.locator('.nb-bulk-body > :first-child').getAttribute('class'),'nb-bulk-recent info-banner info-banner--warning mail-config-banner');
  assert.equal(await page.locator('.nb-bulk-recent .info-banner__icon svg').count(),1);
  assert.equal(await page.locator('.nb-bulk-picker input:checked').count(),25);
  await page.locator('[data-batch-size]').selectOption('50');assert.equal(await page.locator('.nb-bulk-picker input:checked').count(),50);
  await page.locator('[data-key=en_bulk54]').click();assert.equal(await page.locator('.nb-bulk-picker input:checked').count(),50);
  await page.locator('[data-batch-size]').selectOption('25');
  await page.locator('.nb-bulk-filters .nb-select__button').nth(3).click();await page.getByRole('option',{name:'Published',exact:true}).click();
  assert.equal(await page.locator('select[name=status]').inputValue(),'public');assert.equal(await page.locator('.nb-bulk-picker [data-key]').count(),55);

  await page.locator('[data-bulk=select-none]').click();await page.locator('[data-key=en_bulk0]').check();await page.locator('[data-key=en_bulk1]').check();
  await page.locator('[data-bulk=create]').click();await page.locator('[data-bulk=generate]').waitFor();assert.equal(calls,0);
  await page.locator('[data-bulk=generate]').click();await page.waitForFunction(()=>document.querySelector('[data-bulk=apply]')&&!document.querySelector('[data-bulk=apply]').disabled);assert.equal(calls,1);
  await page.locator('[data-row="1"]').uncheck();await page.locator('[data-bulk=apply]').click();await page.waitForFunction(()=>document.querySelector('.nb-bulk-progress').textContent.includes('1 saved'));
  assert.match(await page.locator('.nb-bulk-results').innerText(),/Backup: en_bulk0_/);
  await page.locator('[data-bulk=close]').click();await page.reload();await page.waitForFunction(()=>window.NB_SEO_LISTS?.pages?.length>0);
  await page.locator('[data-seo-bulk=pages]').click();await page.locator('[data-job]').first().click();await page.locator('.nb-bulk-results').waitFor();assert.equal(await page.locator('[data-row="1"]').isChecked(),false);
  await page.setViewportSize({width:390,height:844});assert.equal(await page.locator('.nb-seo-bulk').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
  await page.screenshot({path:'local-only/seo-bulk-mobile.png'});
  await page.locator('[data-bulk=close]').click();await page.setViewportSize({width:1440,height:1000});
  await page.goto(base+'/admin/dashboard.php?seoBulk=1&seoKind=news&seoMode=missing#news');await page.locator('.nb-bulk-picker [data-key]').waitFor();assert.equal(await page.locator('select[name=scope]').inputValue(),'news');assert.equal(await page.locator('.nb-bulk-picker [data-key]').count(),1);assert.equal(calls,1);
  await page.screenshot({path:'local-only/seo-bulk-selection.png'});
  await page.locator('[data-job="seo_111111111111111111111111"]').click();await page.locator('.nb-bulk-results article').first().waitFor();
  assert.equal(await page.locator('.nb-bulk-results article').count(),20);
  for(let i=0;i<9;i++)await page.locator('[data-bulk=next]').click();
  assert.equal(await page.locator('.nb-bulk-results article').count(),13);
  await page.locator('.nb-bulk-body').evaluate(el=>el.scrollTop=el.scrollHeight);
  const box=await page.locator('[data-bulk=apply]').boundingBox();assert(box&&box.y+box.height<=1000);
  const download=page.waitForEvent('download');await page.locator('[data-bulk=export-notes]').click();
  const file=await (await download).path();const notes=require('node:fs').readFileSync(file,'utf8');assert(notes.includes('Editorial advice 0')&&notes.includes('Editorial advice 192'));
  assert.equal(calls,1,'Reopening/exporting a saved job must not generate again');
  await page.locator('[data-results-filter]').selectOption('problems');assert.equal(await page.locator('.nb-bulk-results article').count(),20);
  await page.setViewportSize({width:390,height:844});await page.locator('.nb-bulk-body').evaluate(el=>el.scrollTop=el.scrollHeight);
  const mobileBox=await page.locator('[data-bulk=apply]').boundingBox();assert(mobileBox&&mobileBox.y+mobileBox.height<=844);
  await page.screenshot({path:'local-only/seo-bulk-recovery-mobile.png'});

  // Separate content review, a deselected fragment is not saved.
  await page.setViewportSize({width:1440,height:1000});await page.locator('[data-bulk=new]').click();
  await page.locator('[data-job]').first().click();await page.locator('[data-bulk=select-notes]').click();
  assert.equal(await page.locator('[data-note-row]:checked').count(),2);
  await page.locator('[data-bulk=content]').click();await page.locator('[data-bulk=generate]').click();
  await page.locator('[data-change-row]').first().waitFor();
  await page.locator('[data-change-row="1"]').uncheck();await page.locator('[data-bulk=apply]').click();
  await page.waitForFunction(()=>document.querySelector('.nb-bulk-progress').textContent.includes('1 saved'));
  assert.match(await page.locator('.nb-bulk-results').innerText(),/Choose an image/);
  assert.equal(await page.locator('[data-row="1"]').isChecked(),false);
  await page.screenshot({path:'local-only/seo-bulk-content-review.png'});
  await page.setViewportSize({width:390,height:844});
  assert.equal(await page.locator('.nb-seo-bulk').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
  assert.deepEqual(errors,[]);console.log('PASS bulk UI: 55 filtered entries across pagination, manual selection, review before apply, one-file backup, resume with exclusions, mobile fit and chat preselection without generation');
 }catch(e){console.error(await page.locator('.nb-seo-bulk').innerText().catch(()=>''));console.error(errors);throw e;}finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
