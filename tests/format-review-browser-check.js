const {chromium}=require('playwright');
const assert=require('node:assert/strict');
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
 await notice.waitFor({state:'visible'});await notice.getByRole('button',{name:'Keep formatting',exact:true}).click();assert.equal(await notice.isVisible(),false);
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
 await field2.locator('.nb-format-notice').getByRole('button',{name:'Keep formatting',exact:true}).click();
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
 assert.equal(ai,0);assert.equal(writes,0);
 assert.deepEqual(errors,[]);
 console.log('Formatting review: semantic preservation, repeat check, Code mode, undo, collapsed fields, dirty page and no-AI/no-save checks passed');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
