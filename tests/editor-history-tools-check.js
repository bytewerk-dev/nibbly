const {chromium}=require('playwright');
const assert=require('node:assert/strict');

async function checkTextHeight(field, short) {
 const measure=()=>field.evaluate(el=>{
  const {lineHeight,paddingTop,paddingBottom}=getComputedStyle(el);
  return {height:el.clientHeight,scroll:el.scrollHeight,line:parseFloat(lineHeight),extra:parseFloat(paddingBottom)-parseFloat(paddingTop)};
 });
 await field.fill(short);
 const initial=await measure();
 assert.ok(initial.height>0 && initial.height<100, 'single-line field stays compact');
 if(initial.line) assert.ok(Math.abs(initial.extra-initial.line)<1,'one spare line');
 await field.fill('A long text with wrapped lines. '.repeat(180));
 const long=await measure();
 assert.ok(long.height>initial.height*3 && long.height>=long.scroll-1,'all lines are visible in the field');
 await field.fill(short);
 assert.equal((await measure()).height,initial.height,'shrinks after deletion');
}

(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1440,height:1000}});page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 const mod=process.platform==='darwin'?'Meta':'Control';
 const undo=()=>page.keyboard.press(mod+'+z'), redo=()=>page.keyboard.press(mod+'+Shift+z');
 const open=async()=>{await page.evaluate(()=>openPageFromList('en','home'));await page.locator('#nb-page-title').waitFor({state:'visible'});};
 try{
  const base=process.env.REVIEW_URL;await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#pages');await page.waitForFunction(()=>pageListCache?.pages?.length>0);await open();
  const title=page.locator('#nb-page-title');
  assert.equal(await page.locator('.nb-page-tools-row [data-page-tools]').innerText(),'Page tools…');
  assert.equal(await page.locator('.nb-page-save [data-page-tools],.nb-page-save .editor-undo-redo').count(),0);
  const boxes=await page.locator('.nb-page-tools-row .btn').evaluateAll(els=>els.map(el=>{const r=el.getBoundingClientRect();return {w:r.width,h:r.height};}));
  assert.equal(boxes.length,4);assert.ok(boxes.every(b=>b.h===boxes[0].h));assert.ok(boxes.slice(1).every(b=>b.w===b.h));
  assert.equal(await page.locator('#undoBtn').isDisabled(),true);
  const original=await title.inputValue();await title.fill('Changed title');await page.locator('#undoBtn').click();assert.equal(await title.inputValue(),original);
  await redo();assert.equal(await title.inputValue(),'Changed title');await undo();assert.equal(await title.inputValue(),original);
  await page.locator('#redoBtn').click();assert.equal(await title.inputValue(),'Changed title');
  // New edit invalidates redo, and typing within one field is grouped.
  await undo();await title.fill('Different title');assert.equal(await page.locator('#redoBtn').isDisabled(),true);
  await undo();assert.equal(await title.inputValue(),original);
  await title.focus();await title.evaluate(el=>el.setSelectionRange(el.value.length,el.value.length));await page.keyboard.type(' ABC',{delay:30});await undo();assert.equal(await title.inputValue(),original);await redo();assert.equal(await title.inputValue(),original+' ABC');
  await open();
  // Explicitly expand the first text section.
  await page.evaluate(()=>{const s=document.querySelector('.section-item');s.classList.add('is-open');const f=s.querySelector('.section-fields');if(f)f.style.display='';});
  const rich=page.locator('.section-item').first().locator('[contenteditable=true]').first();await rich.fill('Changed rich text');
  await page.locator('#undoBtn').click();assert.match(await rich.innerText(),/First paragraph/);
  await redo();assert.equal(await rich.innerText(),'Changed rich text');
  // Structure and text form a single chronological timeline.
  await page.evaluate(()=>moveSection(0,1));
  assert.equal(await page.evaluate(()=>currentContent.sections[1].content.includes('Changed rich text')),true);
  await page.locator('#undoBtn').click();assert.equal(await page.evaluate(()=>currentContent.sections[0].content.includes('Changed rich text')),true);
  await undo();assert.equal(await page.evaluate(()=>currentContent.sections[0].content.includes('First paragraph')),true);
  await redo();await page.locator('#redoBtn').click();assert.equal(await page.evaluate(()=>currentContent.sections[1].content.includes('Changed rich text')),true);
  await open();
  // Code-mode undo keeps the code editor visible and restores its text.
  const first=page.locator('.section-item').first();
  await first.locator('.nb-page-modes label').filter({hasText:'Code'}).click();
  const code=first.locator('textarea[data-key=content]');
  const previous=await code.inputValue();await code.fill('<p>Code changed.</p>');await undo();
  assert.equal(await code.isVisible(),true);assert.equal(await code.inputValue(),previous);
  await page.locator('#redoBtn').click();assert.equal(await code.isVisible(),true);assert.equal(await code.inputValue(),'<p>Code changed.</p>');
  await open();assert.equal(await page.locator('#undoBtn').isDisabled(),true);
  // No paid requests: module off OR no key must expose local SEO health, manual SEO, and image metadata without AI actions.
  await page.locator('[data-page-tools=page]').click();await page.locator('[data-meta="seo.title"]').waitFor({state:'visible'});
  assert.equal(await page.locator('#nb-pt-title').innerText(),'Page tools');
  assert.equal(await page.locator('.nb-page-tools [role=tablist]').isVisible(),true);
  assert.equal(await page.locator('[data-tab=proofread]').isVisible(),false);
  assert.equal(await page.locator('[data-tab=seo]').isVisible(),true);
  assert.equal(await page.locator('[data-tab=image]').isVisible(),true);
  assert.equal(await page.locator('.nb-pt-seo-overview').isVisible(),true);
  assert.equal(await page.locator('.nb-pt-health').isVisible(),true);
  assert.equal(await page.locator('.nb-pt-health .nb-pt-score').isVisible(),true);
  assert.ok((await page.locator('.nb-pt-health li').count())>0);
  assert.equal(await page.locator('.nb-pt-seo-start').isVisible(),false);
  assert.equal(await page.locator('[data-panel=proofread]').isVisible(),false);assert.equal(await page.locator('[data-panel=image]').isVisible(),false);
  await page.locator('[data-meta="seo.title"]').fill('Manual SEO '+process.env.REVIEW_AI);
  await page.locator('#nb-pt-tab-image').click();await page.locator('[data-panel=image]').waitFor({state:'visible'});
  assert.equal(await page.locator('.nb-pt-image-ai').isVisible(),false);
  await page.locator('[data-meta="imageAlt"]').fill('Manual Alt '+process.env.REVIEW_AI);
  await page.locator('[data-action=save]').click();
  await page.waitForFunction(()=>document.querySelector('[data-action=save]').disabled && document.querySelector('.nb-pt-status').textContent.length>0);
  await page.locator('.nb-pt-close').click();
  await page.waitForFunction((expected)=>currentContent?.seo?.title===expected,'Manual SEO '+process.env.REVIEW_AI);
  await page.locator('[data-page-tools=page]').click();await page.locator('[data-meta="seo.title"]').waitFor({state:'visible'});
  assert.equal(await page.locator('[data-meta="seo.title"]').inputValue(),'Manual SEO '+process.env.REVIEW_AI);
  await page.locator('#nb-pt-tab-image').click();await page.locator('[data-panel=image]').waitFor({state:'visible'});
  assert.equal(await page.locator('[data-meta="imageAlt"]').inputValue(),'Manual Alt '+process.env.REVIEW_AI);
  await page.screenshot({path:'/tmp/nibbly-manual-seo.png'});await page.locator('.nb-pt-close').click();await page.screenshot({path:'/tmp/nibbly-editor-tools.png'});
  await open();
  await page.evaluate(()=>toggleSectionOpen(0,true));
  await checkTextHeight(first.locator('.nb-page-rich-editor'),'One line');
  await first.locator('.nb-page-modes label').filter({hasText:'Code'}).click();
  await checkTextHeight(code,'<p>One line</p>');
  await page.evaluate(()=>{addSection('quote',1);toggleSectionOpen(1,true);});
  await checkTextHeight(page.locator('.section-item[data-type=quote] textarea'),'One line');
  assert.deepEqual(errors,[]);console.log('PASS: history, keyboard/button parity, layout, dynamic text height, local SEO health, image tab and manual SEO; AI module='+process.env.REVIEW_AI);
 }finally{await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
