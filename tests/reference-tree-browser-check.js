const {chromium}=require('playwright');
const assert=require('node:assert/strict');
const fs=require('node:fs');
(async()=>{
 const browser=await chromium.launch({headless:true}),page=await browser.newPage({viewport:{width:1440,height:1100}});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const base=process.env.REVIEW_URL;
 const stored=()=>JSON.parse(fs.readFileSync(process.env.REVIEW_ROOT+'/content/pages/en_cards.json','utf8')).sections[0].reference;
 try {
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#page/en_cards');
  const picker=page.locator('[data-section-reference-key="reference"] .nb-reference');
  // Some renderers mount directly on the section-reference element.
  const host=page.locator('[data-section-reference-key="reference"]');
  await host.locator('[data-reference-direct]').waitFor();
  const available=()=>host.locator('select').last().locator('option').evaluateAll(els=>els.map(e=>e.value));
  assert((await available()).includes('page:dogs'));
  const expand=host.locator('[data-reference-toggle="section:knowledge"]');
  assert.equal(await expand.getAttribute('aria-expanded'),'false');
  await expand.click();
  assert.equal(await expand.getAttribute('aria-expanded'),'true');
  assert(await host.locator('[data-reference-category="section:animals"]').isVisible());
  await host.locator('[data-reference-direct]').check();
  assert.equal(await expand.getAttribute('aria-expanded'),'true');
  let options=await available();
  assert(!options.includes('page:dogs'));assert(options.includes('page:animals'));assert(options.includes('page:guide'));assert(options.includes('page:related'));
  assert(await host.locator('.nb-reference-warning').isVisible());
  assert.equal(await host.evaluate(el=>el.nbReference.read().target),'page:dogs');
  await page.locator('button[onclick="saveContent()"]:visible').first().click();
  await page.waitForFunction(()=>!document.querySelector('button[onclick="saveContent()"]')?.disabled);
  for(let i=0;i<50&&!stored().directChildren;i++)await page.waitForTimeout(100);
  assert.equal(stored().directChildren,true);assert.equal(stored().target,'page:dogs');assert.equal(stored().titleOverride,'Custom dog title');
  // Type switching replaces the page tree with actual post categories, preserving the target.
  await host.locator('[data-reference-filter="kind"]').selectOption('news');
  assert.equal(await host.locator('.nb-reference-sections').count(),0);
  assert(await host.locator('[data-reference-category="news-category:updates"]').isVisible());
  assert.deepEqual((await available()).filter(Boolean),['news:post']);
  assert.equal(await host.evaluate(el=>el.nbReference.read().target),'page:dogs');
  page.on('dialog',d=>d.accept());
  // Load the saved reference in the actual visual editor.
  await page.goto(base+'/cards');await page.locator('#admin-btn-edit').click();
  const block=page.locator('.editable-content-area > .editable-section').first();await block.hover();await block.locator('.overlay-btn-edit').click();
  const modal=page.locator('#editor-modal');await modal.locator('[data-reference-direct]').waitFor();
  assert(await modal.locator('[data-reference-direct]').isChecked());
  await modal.locator('[data-reference-direct]').uncheck();
  assert(await modal.locator('.nb-reference select').last().locator('option[value="page:dogs"]').count());
  assert.equal(await modal.locator('.nb-reference-warning').count(),0);
  await page.setViewportSize({width:430,height:900});
  const overflow=await modal.locator('.nb-reference').evaluate(el=>el.scrollWidth>el.clientWidth+1);
  assert.equal(overflow,false);
  assert.deepEqual(errors,[]);
  console.log('PASS reference tree: nesting, expansion persistence, direct/descendant/related pages, post categories, saved filters, retained targets and visual editor at mobile width');
 } finally {await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
