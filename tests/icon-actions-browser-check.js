const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch({headless:true});
 const page=await browser.newPage({viewport:{width:1440,height:1000}});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const base=process.env.REVIEW_URL;
 async function checkButtons(selector,radius){
  const metrics=await page.locator(selector).evaluateAll(els=>els.map(el=>{
   const s=getComputedStyle(el),b=el.getBoundingClientRect();
   return {w:b.width,h:b.height,r:s.borderRadius,label:el.getAttribute('aria-label')||el.title};
  }));
  assert.ok(metrics.length>=3,`Missing actions: ${selector}`);
  for(const m of metrics){assert.equal(m.w,m.h,JSON.stringify(m));assert.ok(m.h>=24);assert.equal(m.r,`${radius}px`);assert.ok(m.label);}
 }
 try{
  await page.goto(base+'/admin/index.php');
  await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#page/en_controls');
  await page.locator('[data-list-path="featured"]').waitFor({state:'attached'});
  const group=page.locator('[data-group-path="featured"] > .ce-group-header');
  await group.focus();
  const initial=await group.getAttribute('aria-expanded');
  await group.press('Enter');
  assert.equal(await group.getAttribute('aria-expanded'),String(initial!=='true'));
  await group.press('Space');
  assert.equal(await group.getAttribute('aria-expanded'),initial);
  if(initial!=='true')await group.click();
  const fold=page.locator('[data-list-path="featured"] button.ce-chevron').first();
  await fold.click();assert.equal(await fold.getAttribute('aria-expanded'),'true');
  await fold.click();assert.equal(await fold.getAttribute('aria-expanded'),'false');
  // Bulk expansion must update each marker, including the nested list entries.
  await page.evaluate(()=>{allExpanded=false;toggleAllGroups();});
  assert.equal(await fold.getAttribute('aria-expanded'),'true');
  const section=page.locator('.section-toggle-btn').first();
  await section.click();assert.equal(await section.getAttribute('aria-expanded'),'false');
  await section.click();assert.equal(await section.getAttribute('aria-expanded'),'true');
  const summary=page.locator('summary:visible').first();
  const wasOpen=await summary.evaluate(el=>el.parentElement.open);
  await summary.click();assert.equal(await summary.evaluate(el=>el.parentElement.open),!wasOpen);
  await summary.click();
  const glyphs=await page.locator('.ce-chevron,.section-toggle-btn,summary').evaluateAll(els=>els.map(el=>{
   const s=getComputedStyle(el,'::before');return {mask:s.maskImage,w:s.width,h:s.height};
  }));
  for(const glyph of glyphs){assert.match(glyph.mask,/m6/);assert.equal(glyph.w,'12px');assert.equal(glyph.h,'12px');}
  console.log('PASS disclosures: common chevrons, keyboard toggles, list/section states, bulk expansion and native details');
  await page.evaluate(()=>document.querySelectorAll('.collapsed').forEach(el=>el.classList.remove('collapsed')));
  for(const [preset,radius] of [['pop',24],['soft',6],['studio',3],['console',0]]){
   await page.evaluate(({preset,radius})=>applyTheme({preset,buttonRadius:radius}),{preset,radius});
   await checkButtons('.ce-array-item-actions .nb-icon-action',radius);
   await checkButtons('.ce-array-drag-handle',radius);
   await checkButtons('.section-actions .nb-icon-action',radius);
  }
  // Reordering still works; never save or delete real content.
  await page.locator('[onclick="moveArrayItem(\'featured\', 1, -1)"]').click();
  assert.equal(await page.evaluate(()=>currentContent.featured[0].title),'Second');
  if(!await page.locator('[data-list-path="featured"]').isVisible())await page.locator('[data-group-path="featured"] > .ce-group-header').click();
  await page.locator('[onclick="moveArrayItem(\'featured\', 0, 1)"]').click();
  assert.equal(await page.evaluate(()=>currentContent.featured[0].title),'First');
  await page.evaluate(()=>{isDirty=false;});
  page.on('dialog',d=>d.accept());
  await page.goto(base+'/admin/dashboard.php#settings/users');
  const del=page.locator('.users-table__actions .nb-icon-action--danger');
  await del.waitFor();
  for(const [preset,radius] of [['pop',24],['soft',6],['studio',3],['console',0]]){
   await page.evaluate(({preset,radius})=>applyTheme({preset,buttonRadius:radius}),{preset,radius});
   const metrics=await del.evaluate(el=>{
    const buttons=[...el.parentElement.querySelectorAll('button')];
    const expected=document.createElement('template');expected.innerHTML=icon('trash',14);
    return {sizes:buttons.map(b=>({w:b.offsetWidth,h:b.offsetHeight})),r:getComputedStyle(el).borderRadius,
      glyph:el.querySelector('svg').innerHTML,expectedGlyph:expected.content.querySelector('svg').innerHTML};
   });
   assert.equal(metrics.r,`${radius}px`);assert.equal(metrics.glyph,metrics.expectedGlyph);
   assert.equal(metrics.sizes[2].w,metrics.sizes[2].h);
   assert.equal(metrics.sizes[2].h,metrics.sizes[0].h);assert.equal(metrics.sizes[2].h,metrics.sizes[1].h);
   for(const hover of [false,true]){
    if(hover)await del.hover();else await page.mouse.move(0,0);
    await page.waitForTimeout(1000);
    const colors=await del.evaluate(el=>{
     const probe=document.createElement('span');probe.style.color='var(--nb-danger)';el.append(probe);
     const danger=getComputedStyle(probe).color;probe.remove();
     const s=getComputedStyle(el);return {color:s.color,bg:s.backgroundColor,danger,filled:el.classList.contains('btn-danger')};
    });
    assert.equal(colors.color,colors.danger);assert.notEqual(colors.bg,colors.danger);assert.equal(colors.filled,false);
   }
  }
  assert.deepEqual(errors,[]);
  console.log('PASS icon actions: square list/section controls, reorder, user action heights, shared trash, neutral surface and theme radii in four presets');
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
