const {chromium}=require('playwright');
const assert=require('node:assert/strict');
// Put the editing surface partly on screen; checking isVisible alone would also
// pass for a notice below the fold. Do not let a Playwright click scroll it into view.
async function assertNoticeInViewport(surface, notice, middle = false) {
 await surface.evaluate((el, middle) => {
  const field = el.getBoundingClientRect();
  window.scrollBy({top:field.top + (middle ? field.height / 2 : 0) - innerHeight / 2,behavior:'instant'});
 }, middle);
 const layout = await notice.evaluate(async el => {
  await new Promise(resolve => requestAnimationFrame(() => requestAnimationFrame(resolve)));
  const box = el.getBoundingClientRect();
  const field = el.parentElement.getBoundingClientRect();
  const leftInset = box.left - field.left, rightInset = field.right - box.right;
  const style = getComputedStyle(el);
  if (leftInset < 8 || Math.abs(leftInset - rightInset) > 1 ||
      parseFloat(style.paddingLeft) < 8 || style.paddingLeft !== style.paddingRight) {
   throw new Error('Unexpected horizontal notice insets: ' + leftInset + ', ' + rightInset);
  }
  const covered = [...el.querySelectorAll('button:not([hidden])')].filter(action => {
   const target = action.getBoundingClientRect();
   const hit = document.elementFromPoint(target.x + target.width / 2, target.y + target.height / 2);
   return !action.contains(hit);
  }).map(button => button.textContent);
  return {top:box.top,bottom:box.bottom,right:box.right,height:innerHeight,viewportWidth:innerWidth,covered};
 });
 assert(await surface.evaluate(el => el.getBoundingClientRect().bottom > innerHeight), 'field extends below the viewport');
 assert(layout.top >= 0 && layout.bottom <= layout.height && layout.right <= layout.viewportWidth + 1 && !layout.covered.length, JSON.stringify(layout));
}
(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1440,height:1000}});
 const errors=[];page.on('pageerror',e=>errors.push(e.message));page.setDefaultTimeout(12000);
 let writes=0,ai=0;page.on('request',req=>{if(req.method()==='POST'&&req.url().includes('api.php')){const a=new URLSearchParams(req.postData()||'').get('action')||'';if(/save|update/.test(a))writes++;if(/ai-|review/.test(a))ai++;}});
 try{
 const base=process.env.REVIEW_URL;await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
 await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
 await page.goto(base+'/admin/dashboard.php#pages');await page.waitForFunction(()=>pageListCache?.pages?.length>0);await page.evaluate(()=>openPageFromList('en','home'));
 await page.locator('#editorContainer .nb-format-check').first().waitFor({state:'attached'});
 const check=await page.evaluate(()=>{
  const r=NbFormatReview;
  const html='<div class="tow-highlight-green"><p><span style="font-family:Arial;color:red;font-weight:700;font-style:italic">Hello</span> <a href="/safe" title="Link">world</a></p><ul><li>Keep list</li></ul></div><div style="font-size:20px">One</div><div>Two</div><span class="footnote" id="note">Note</span>';
  const clean=r.clean(html);return {n:r.inspect(html),clean,again:r.inspect(clean),stable:r.clean(clean)===clean,plain:r.inspect('<div><p><span>Plain</span></p></div>')};
 });
 assert.equal(check.n,2);assert.equal(check.again,0);assert.equal(check.plain,0);assert.ok(check.stable);assert.match(check.clean,/<em><strong>Hello<\/strong><\/em>/);assert.match(check.clean,/class="tow-highlight-green"/);assert.match(check.clean,/<p>One<\/p><p>Two<\/p>/);assert.match(check.clean,/class="footnote"/);assert.match(check.clean,/<ul><li>Keep list<\/li><\/ul>/);assert.match(check.clean,/href="\/safe"/);
 // No AI key: the formatting overview remains available, including collapsed blocks.
 await page.locator('#editorContainer [data-format-page]').click();await page.locator('[data-tab=formatting][aria-selected=true]').waitFor();
 assert.equal(await page.locator('.nb-format-results li').count(),2);
 await page.locator('.nb-format-results li button').first().click();
 const field=page.locator('#editorContainer .html-editor').first();const notice=field.locator('.nb-format-notice');
 await notice.waitFor({state:'visible'});await notice.getByRole('button',{name:'Keep',exact:true}).click();assert.equal(await notice.isVisible(),false);
 await field.locator('.nb-format-check:visible').click();await notice.waitFor({state:'visible'});
 const original=await field.locator('textarea.section-field').inputValue();
 await notice.getByRole('button',{name:'Clean up',exact:true}).click();
 let value=await field.locator('textarea.section-field').inputValue();assert.doesNotMatch(value,/style=|Mso/);assert.match(value,/<strong>Imported text<\/strong>/);assert.match(value,/<a /);
 assert.equal(await page.evaluate(()=>isDirty),true);
 // Unified editor history must restore the uncleaned field.
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 await page.waitForFunction(old=>document.querySelector('#editorContainer textarea.section-field').value===old,original);
 // An accepted field is checked again after changing its contents, including Code mode.
 const field2=page.locator('#editorContainer .html-editor').first();await field2.locator('.nb-format-check:visible').click();
 await field2.locator('.nb-format-notice').getByRole('button',{name:'Keep',exact:true}).click();
 await field2.getByText('Code',{exact:true}).click();await field2.locator('textarea.section-field').fill('<p style="color:blue">New pasted text</p>');await field2.locator('.nb-format-notice').waitFor({state:'visible'});
 await page.screenshot({path:'/tmp/nibbly-format-review-field.png'});
 await field2.locator('.nb-format-notice').getByRole('button',{name:'Clean up',exact:true}).click();
 assert.doesNotMatch(await field2.locator('textarea.section-field').inputValue(),/style=/);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 await page.waitForFunction(()=>document.querySelector('#editorContainer textarea.section-field').value.includes('color:blue'));
 // Page scan is also available on the current unsaved content.
 await page.locator('#editorContainer [data-format-page]').click();await page.locator('[data-tab=formatting][aria-selected=true]').waitFor();assert.equal(await page.locator('[data-tab=seo]').isDisabled(),true);
 await page.screenshot({path:'/tmp/nibbly-format-review-overview.png'});await page.locator('.nb-pt-close').click();
 assert.equal(ai,0);assert.equal(writes,0);
 // Verify the live Visual Editor without saving any content.
 await page.evaluate(()=>{isDirty=false;});
 page.on('dialog', async d=>d.accept());
 await page.goto(base+'/');
 await page.locator('#admin-bar [data-format-page]').click();await page.locator('[data-tab=formatting][aria-selected=true]').waitFor();
 assert.ok(await page.locator('.nb-format-results li').count()>0);
 await page.locator('.nb-format-results li button').first().click();
 const visualNotice=page.locator('.nb-format-host .nb-format-notice:visible').first();await visualNotice.waitFor();
 await visualNotice.getByRole('button',{name:'Clean up',exact:true}).click();
 assert.equal(await page.locator('.nb-format-host .nb-format-notice:visible').count(),0);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 await page.locator('.nb-format-host .nb-format-notice:visible').first().waitFor({state:'visible'});
 await page.screenshot({path:'/tmp/nibbly-format-review-visual.png'});
 assert.equal(ai,0);assert.equal(writes,0);
 // The floating Visual Editor uses the same paste scope and a single-step undo.
 const floating = page.locator('.nb-format-host .nb-format-notice:visible').first();
 const liveField = await floating.locator('xpath=../preceding-sibling::*[1]').elementHandle();
 const originalLive = await liveField.innerHTML();
 await liveField.evaluate(el => {
  el.focus(); const r = document.createRange(); r.selectNodeContents(el); r.collapse(false);
  getSelection().removeAllRanges(); getSelection().addRange(r);
  const clip = new DataTransfer();clip.setData('text/html','<div class="wp-block-media-text is-stacked-on-mobile">' + '<p>Live paste</p>'.repeat(60) + '</div>');
  el.dispatchEvent(new ClipboardEvent('paste',{cancelable:true,bubbles:true,clipboardData:clip}));
 });
 await floating.getByText('These actions apply to the pasted content.',{exact:false}).waitFor();
 await assertNoticeInViewport(liveField, floating);
 await assertNoticeInViewport(liveField, floating, true);
 await floating.getByRole('button',{name:'Clean up',exact:true}).click();
 assert.match(await liveField.innerHTML(),/Live paste/);
 assert.doesNotMatch(await liveField.innerHTML(),/wp-block-media-text/);
 assert.match(await liveField.innerHTML(),/MsoNormal|font-size/,originalLive);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 assert.match(await liveField.innerHTML(),/wp-block-media-text/);
 // News uses the same rich field, but has its own dirty-state/undo host.
 await page.goto(base+'/admin/dashboard.php?tab=news&post=format-test');
 await page.locator('#newsEditorContainer [data-format-page]').waitFor();
 await page.locator('#newsEditorContainer [data-format-page]').click();await page.locator('[data-tab=formatting][aria-selected=true]').waitFor();
 assert.equal(await page.locator('.nb-format-results li').count(),1);
 await page.locator('.nb-format-results li button').click();
 const newsField=page.locator('#newsEditorContainer .html-editor').first();
 await newsField.locator('.nb-format-notice').getByRole('button',{name:'Clean up',exact:true}).click();
 assert.doesNotMatch(await newsField.locator('textarea.section-field').inputValue(),/style=/);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 await page.waitForFunction(()=>document.querySelector('#newsEditorContainer textarea.section-field').value.includes('color'));
 // Pasted source is scoped even when identical markup occurs outside the selection.
 const editor = page.locator('#newsEditorContainer .html-editor').first();
 const source = editor.locator('textarea.section-field');
 const visual = editor.locator('.nb-page-rich-editor');
 const review = editor.locator('.nb-format-notice');
 const pasted = '<div class="wp-block-media-text is-stacked-on-mobile"><figure class="wp-block-media-text__media"><img src="/photo.jpg" alt="Photo"><figcaption>A caption</figcaption></figure><div class="wp-block-media-text__content"><p class="house">Text <span class="footnote">Note</span></p></div></div>';
 const prefix = '<p class="house" style="color:blue">Before</p>';
 const suffix = '<p class="MsoNormal">After</p>';
 async function paste(target, content, format) {
  await target.evaluate((el, [value, type]) => {
   el.focus(); const clipboardData = new DataTransfer(); clipboardData.setData(type, value);
   el.dispatchEvent(new ClipboardEvent('paste', {clipboardData, bubbles:true, cancelable:true}));
  }, [content, format]);
 }
 await editor.getByText('Code',{exact:true}).click();
 await source.fill('<p style="color:blue">Long article</p>\n'.repeat(100));
 for (const viewport of [{width:1280,height:720},{width:390,height:700}]) {
  await page.setViewportSize(viewport);
  await page.locator('.admin-sidebar').evaluate(async el => {
   el.getBoundingClientRect();
   await Promise.all(el.getAnimations().map(animation => animation.finished));
  });
  await assertNoticeInViewport(editor.locator('.nb-code-field:visible'),review);
 }
 await review.getByRole('button',{name:'Keep',exact:true}).click();
 assert(await review.isHidden());
 await page.setViewportSize({width:1440,height:1000});
 await source.fill(prefix+suffix);
 await source.evaluate((el, at) => el.setSelectionRange(at, at), prefix.length);
 await paste(source, pasted, 'text/plain');
 await review.getByText('These actions apply to the pasted content.',{exact:false}).waitFor();
 await review.getByRole('button',{name:'Clean up',exact:true}).click();
 assert.equal(await review.isVisible(),false);
 let cleaned = await source.inputValue();
 assert(cleaned.startsWith(prefix) && cleaned.endsWith(suffix));
 assert.match(cleaned, /<figure><img[^>]+><figcaption>A caption<\/figcaption><\/figure>/);
 assert.doesNotMatch(cleaned, /wp-block|is-stacked|<div/);
 assert.match(cleaned, /class="footnote"/);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 assert.equal(await source.inputValue(), prefix+pasted+suffix);
 await source.fill(prefix+suffix);
 await source.evaluate((el, at) => el.setSelectionRange(at, at), prefix.length);
 await paste(source, pasted, 'text/plain');
 assert.match(await review.locator('.nb-format-message').innerText(),/footnotes into ordinary text/);
 await review.getByRole('button',{name:'Clear all styles',exact:true}).click();
 cleaned = await source.inputValue();
 assert(cleaned.startsWith(prefix) && cleaned.endsWith(suffix));
 assert.doesNotMatch(cleaned.slice(prefix.length,-suffix.length),/class=|style=/);
 await page.keyboard.press(process.platform==='darwin'?'Meta+z':'Control+z');
 assert.equal(await source.inputValue(),prefix+pasted+suffix);
 // The visual paste action must not touch the previous styled paragraph.
 await source.fill(prefix);
 await editor.getByText('Visual',{exact:true}).click();
 await visual.evaluate(el => {el.focus(); const r = document.createRange(); r.selectNodeContents(el); r.collapse(false); getSelection().removeAllRanges(); getSelection().addRange(r);});
 await paste(visual,pasted,'text/html');
 await review.getByText('These actions apply to the pasted content.',{exact:false}).waitFor();
 await review.getByRole('button',{name:'Clean up',exact:true}).click();
 assert.match(await source.inputValue(),/class="house" style="color:blue">Before/);
 assert.doesNotMatch(await source.inputValue(),/wp-block|is-stacked/);
 assert.equal(await visual.locator('figure img').count(),1);
 assert.equal(await visual.locator('figure figcaption').innerText(),'A caption');

 // Dashboard link defaults, explicit overrides and editing an existing link at the caret.
 await editor.getByText('Code',{exact:true}).click(); await source.fill('<p>Music</p>');
 await editor.getByText('Visual',{exact:true}).click();
 await visual.evaluate(el => {el.focus(); getSelection().selectAllChildren(el.querySelector('p')); el.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));});
 const linkButton=editor.locator('[data-command=createLink]:visible');
 await linkButton.click();
 const linkPanel=editor.locator('.nb-page-link-panel:visible');
 const href=linkPanel.locator('input[type=text]'), tab=linkPanel.locator('input[type=checkbox]');
 await href.fill(base+'/about'); assert.equal(await tab.isChecked(),false);
 await href.fill('https://outside.example/release'); assert.equal(await tab.isChecked(),true);
 await linkPanel.getByRole('button',{name:'Apply'}).click();
 const anchor=visual.locator('a');
 assert.equal(await anchor.getAttribute('target'),'_blank');assert.match(await anchor.getAttribute('rel'),/\bnoreferrer\b/);
 await anchor.evaluate(a=>{const r=document.createRange();r.selectNodeContents(a);r.collapse(true);getSelection().removeAllRanges();getSelection().addRange(r);a.dispatchEvent(new MouseEvent('mouseup',{bubbles:true}));});
 await linkButton.click();await tab.uncheck();await linkPanel.getByRole('button',{name:'Apply'}).click();
 assert.equal(await anchor.getAttribute('target'),'_self');assert.match(await anchor.getAttribute('rel'),/\bnoreferrer\b/);
 await editor.getByText('Code',{exact:true}).click();
 assert.match(await source.inputValue(),/target="_self"/);
 await source.evaluate(el=>{el.focus();const pos=el.value.indexOf('Music');el.setSelectionRange(pos,pos+2);});
 await editor.locator('.nb-code-toolbar:visible').getByRole('button',{name:'Insert link',exact:true}).click();
 assert.equal(await tab.isChecked(),false);await tab.check();await linkPanel.getByRole('button',{name:'Apply'}).click();
 assert.match(await source.inputValue(),/target="_blank"/);
 assert.equal(((await source.inputValue()).match(/<a\b/g)||[]).length,1);
 assert.equal(ai,0);assert.equal(writes,0);
 assert.deepEqual(errors,[]);
 console.log('Formatting review: semantic preservation, repeat check, Code mode, undo, collapsed fields, dirty page and no-AI/no-save checks passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
