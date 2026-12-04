const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();const page=await browser.newPage({viewport:{width:1440,height:1000}});page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let failLaterReview=false;
 let reviews=0,generations=0,failNextSeo=false,selectedReviewNotes=[];
 await page.route('**/admin/api.php*',async route=>{
  const req=route.request(),u=new URL(req.url()),body=new URLSearchParams(req.postData()||''),action=u.searchParams.get('action')||body.get('action');
  if(action==='load-page-tools'||action==='page-tools-save'){
   const response=await route.fetch();const json=await response.json();if(json.success){json.data.ai=true;json.data.canGenerateImage=true;}
   return route.fulfill({response,json});
  }
  if(action==='page-tools-review'){
   reviews++;const mode=body.get('mode');
   if(failLaterReview && mode==='proofread' && Number(body.get('cursor'))>0) return route.fulfill({json:{success:false,message:'Fixture later batch failed'}}); if(mode==='proofread') selectedReviewNotes=JSON.parse(body.get('selectedNotes')||'[]'); if(mode==='seo') { await new Promise(resolve=>setTimeout(resolve,500)); if(failNextSeo){failNextSeo=false;return route.fulfill({json:{success:false,message:'Fixture review failed'}});} }
   const data=mode==='seo'?{seo:{title:'A thoughtful SEO title',description:'A clear and helpful description'},notes:['Clarify the main heading.']}:mode==='image-prompt'?{prompt:'A calm garden, photorealistic',alt:'A garden',notes:['Use a symbolic image.']}:{changes:[{id:1,path:'sections.0.content',before:'A typo here.',after:'A correction here.',kind:'correction',reason:'Spelling'},{id:0,path:'title',before:'Example page',after:'A clearer example',kind:'wording',reason:'Clarity'}],skipped:[{id:2,before:'Duplicate text',reason:'empty'}],next:failLaterReview?1:null,total:2};
   return route.fulfill({json:{success:true,data}});
  }
  if(action==='ai-generate-image'){generations++;return route.fulfill({json:{success:true,data:{job:{id:'fixture-image-job'}}}});}
  if(action==='ai-image-job-run')return route.fulfill({json:{success:true,data:{}}});
  if(action==='ai-image-jobs'&&generations)return route.fulfill({json:{success:true,data:{jobs:[{id:'fixture-image-job',status:'success',result:{path:'/assets/images/placeholder-image.webp'}}]}}});
  return route.continue();
 });
 try{
  const base=process.env.REVIEW_URL;await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#pages');await page.waitForFunction(()=>pageListCache?.pages?.length>0);await page.evaluate(()=>openPageFromList('en','home'));await page.locator('#editorContainer [data-page-tools]').waitFor({state:'visible'});
  assert.equal(await page.locator('#editorContainer [data-page-tools]').textContent(),'Page tools…'); // Formatting and SEO tools remain available without an AI key.
  await page.locator('#editorSeoHealth button').focus();await page.keyboard.press('Enter');
  await page.locator('[data-tab=seo][aria-selected=true]').waitFor();
  assert.match(await page.locator('#nb-pt-canonical-help').textContent(),/Normally leave this empty/);
  assert.equal(await page.locator('[data-meta="seo.canonical"]').getAttribute('aria-describedby'),'nb-pt-canonical-help');
  const sizes=await page.evaluate(()=>['seo','save','pick-og'].map(action=>document.querySelector(`[data-action="${action}"]`).getBoundingClientRect().height));
  assert.ok(Math.max(...sizes)-Math.min(...sizes)<1,sizes);
  assert.equal(await page.locator('[data-action=pick-og]').evaluate(el=>getComputedStyle(el).backgroundColor !== getComputedStyle(el.closest('.nb-pt-box')).backgroundColor),true);
  const disabledStyle=()=>page.locator('[data-action=save]').evaluate(el=>{const s=getComputedStyle(el);return [s.backgroundColor,s.backgroundImage,s.boxShadow,s.animationName];});
  const rest=await disabledStyle();const bounds=await page.locator('[data-action=save]').boundingBox();await page.mouse.move(bounds.x+10,bounds.y+10);await page.waitForTimeout(100);
  assert.deepEqual(await disabledStyle(),rest,'Disabled save must not react to hover');
  await page.locator('[data-action=seo]').hover();
  assert.equal(await page.locator('[data-action=seo]').evaluate(el=>getComputedStyle(el).animationName),'nb-hover-fill');
  await page.screenshot({path:'/tmp/nibbly-page-tools-buttons.png'});
  await page.locator('[data-tab=proofread]').click();

  assert.equal(await page.locator('[role=dialog][aria-modal=true]').count()>=1,true);
  assert.equal(await page.locator('[data-meta="seo.title"]').inputValue(),'Example page');
  assert.equal(await page.locator('[data-meta="seo.ogTitle"]').inputValue(),'Example page');
  assert.equal(await page.locator('[data-action=save]').isDisabled(),true);
  assert.match(await page.locator('[data-meta="seo.title"]').locator('..').textContent(),/Automatically uses/);
  assert.equal(await page.locator('.nb-pt-close svg').count(),1);
  await page.locator('[data-tab=seo]').click();
  assert.equal(await page.locator('[role=tab][aria-selected=true]').getAttribute('data-tab'),'seo');
  assert.equal(await page.locator('.nb-pt-sharing [data-meta="seo.ogTitle"]').isVisible(),true);
  assert.equal(await page.locator('.nb-pt-score').count(),1);
  const positions=await page.evaluate(()=>({action:document.querySelector('[data-action=seo]').getBoundingClientRect().top,fields:document.querySelector('.nb-pt-seo-settings').getBoundingClientRect().top}));
  assert.ok(positions.action<positions.fields);
  await page.locator('[role=tab][data-tab=seo]').focus();await page.keyboard.press('ArrowLeft');
  assert.equal(await page.locator('[role=tab][aria-selected=true]').getAttribute('data-tab'),'proofread');
  await page.keyboard.press('ArrowRight');
  await page.screenshot({path:'/tmp/nibbly-seo-tabs-overview.png'});
  await page.locator('[data-meta="seo.title"]').fill('An edited SEO title');await page.locator('[data-action=save]').click();
  await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.startsWith('Saved'));
  await page.locator('.nb-pt-close').click();await page.waitForFunction(()=>currentContent.seo?.title==='An edited SEO title');assert.equal(await page.evaluate(()=>currentContent.seo.ogTitle||''),'');
  // Dirty editor content is never overwritten by tools reading an older saved version.
  await page.evaluate(()=>{isDirty=true;});let warning='';page.once('dialog',async d=>{warning=d.message();await d.accept();});
  await page.locator('#editorContainer [data-page-tools]').click();assert.match(warning,/save your editor changes/);assert.equal(await page.locator('.nb-page-tools').count(),0);await page.evaluate(()=>{isDirty=false;});
  await page.locator('#editorContainer [data-page-tools]').click();await page.locator('[data-action=proofread]').click();await page.locator('[data-action=apply-review]').waitFor({state:'visible'});
  assert.equal(await page.locator('[data-change="0"]').isChecked(),true);assert.equal(await page.locator('[data-change="1"]').isChecked(),false);
  await page.locator('[data-action=apply-review]').click();await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.startsWith('Saved'));
  await page.locator('[data-tab=seo]').click();await page.locator('[data-action=seo]').click();
  assert.equal(await page.locator('.nb-pt-seo-progress').isVisible(),true);
  await page.locator('[data-action=use-seo]').waitFor();
  assert.equal(await page.locator('.nb-pt-seo-progress').isVisible(),false);
  assert.equal(await page.locator('[data-action=save]').isDisabled(),true);
  assert.match(await page.locator('.nb-pt-seo-proposal h3').textContent(),/New:/);
  const disclosure=page.locator('.nb-pt-seo-proposal summary');assert.equal(await disclosure.locator('svg.nb-pt-chevron').isVisible(),true);await disclosure.click();assert.equal(await page.locator('.nb-pt-seo-proposal dl').isVisible(),false);await disclosure.click();
  assert.match(await page.locator('.nb-pt-seo-notes').textContent(),/Clarify the main heading/);
  await page.screenshot({path:'/tmp/nibbly-seo-proposal-new.png'});
  assert.equal(await page.locator('[data-meta="seo.title"]').inputValue(),'An edited SEO title');await page.locator('[data-action=use-seo]').click();assert.equal(await page.locator('[data-meta="seo.title"]').inputValue(),'A thoughtful SEO title');assert.match(await page.locator('.nb-pt-seo-proposal h3').textContent(),/not saved yet/);assert.equal(await page.locator('[data-meta="seo.robots"]').inputValue(),'noindex, nofollow');
  await page.locator('[data-tab=proofread]').click();
  assert.equal(await page.locator('[data-action=save]').isVisible(),true);
  await page.locator('[data-review-note="0"]').check();
  const beforeBlockedReview=reviews;
  await page.locator('[data-action=proofread]').click();
  await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.includes('save the changed settings'));
  assert.equal(reviews,beforeBlockedReview,'Unsaved settings must block paid requests');
  await page.screenshot({path:'/tmp/nibbly-proofread-save.png'});
  await page.locator('[data-action=save]').click();await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.startsWith('Saved'));
  assert.equal(await page.locator('[data-review-note="0"]').isChecked(),true);
  assert.equal(await page.locator('[data-action=save]').isVisible(),false);
  await page.locator('[data-review-note="0"]').uncheck();
  await page.locator('[data-tab=seo]').click();
  assert.match(await page.locator('.nb-pt-seo-proposal h3').textContent(),/settings saved/);
  failNextSeo=true;await page.locator('[data-action=seo]').click();
  await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent==='Fixture review failed');
  assert.equal(await page.locator('.nb-pt-seo-progress').isVisible(),false);
  assert.match(await page.locator('.nb-pt-seo-proposal h3').textContent(),/settings saved/);
  assert.match(await page.locator('.nb-pt-seo-notes').textContent(),/Clarify the main heading/);
  assert.equal(await page.locator('[data-action=show-proofread]').evaluate(el=>getComputedStyle(el).backgroundColor !== getComputedStyle(el.closest('.nb-pt-box')).backgroundColor),true);
  await page.locator('[data-action=show-proofread]').click();
  assert.equal(await page.locator('[data-panel=proofread]').isVisible(),true);
  assert.equal(reviews,3,'Opening proofreading must not trigger an AI call');
  assert.match(await page.locator('.nb-pt-proofread-notes').textContent(),/Clarify the main heading/);
  assert.equal(await page.locator('[data-review-note="0"]').isChecked(),false);
  await page.locator('[data-review-note="0"]').check();
  await page.locator('[data-action=proofread]').click();await page.locator('[data-action=apply-review]').waitFor();
  assert.deepEqual(selectedReviewNotes,['Clarify the main heading.']);
  assert.match(await page.locator('.nb-pt-review-warnings').textContent(),/empty replacement/);
  assert.equal(await page.locator('.nb-pt-review-warnings input').count(),0);
  await page.screenshot({path:'/tmp/nibbly-proofread-skipped.png'});
  await page.locator('[data-tab=seo]').click();await page.locator('[data-tab=proofread]').click();
  assert.equal(await page.locator('[data-review-note="0"]').isChecked(),true);
  await page.locator('[data-tab=image]').click();await page.locator('.nb-pt-image-ai summary').click();await page.locator('[data-action=image-prompt]').click();await page.waitForFunction(()=>document.querySelector('#nb-pt-prompt').value.length>0);assert.equal(generations,0);
  await page.locator('[data-action=generate]').click();await page.locator('[data-action=use-image]').waitFor();assert.equal(await page.locator('[data-meta=image]').inputValue(),'');
  await page.locator('[data-action=use-image]').click();assert.equal(await page.locator('[data-meta=imageAlt]').inputValue(),'A garden');
  await page.locator('[data-action=save]').click();await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.startsWith('Saved'));assert.equal(generations,1);
  await page.locator('[data-action=pick-image]').click();await page.locator('#nb-imgmgr-modal.active').waitFor();assert.equal(await page.locator('#nb-imgmgr-modal').evaluate(el=>el.inert),false);await page.evaluate(()=>NbImageManager.close());
  await page.setViewportSize({width:390,height:844});assert.equal(await page.locator('.nb-pt-dialog').evaluate(el=>el.scrollWidth<=el.clientWidth),true);
  await page.locator('.nb-pt-close').click();await page.waitForFunction(()=>currentContent.sections[0].content.includes('A correction here.'));assert.equal(await page.evaluate(()=>currentContent.title),'Example page');
  await page.setViewportSize({width:1440,height:1000});await page.goto(base+'/admin/dashboard.php?tab=news&post=test');await page.locator('#newsEditorContainer [data-page-tools]').waitFor({state:'visible'});await page.locator('#newsEditorContainer [data-page-tools]').click();await page.locator('[data-meta=photoCredit]').waitFor({state:'attached'});await page.locator('[data-tab=image]').click();await page.locator('[data-meta=photoCredit]').fill('Photo author');await page.locator('[data-action=save]').click();await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.startsWith('Saved'));await page.locator('.nb-pt-close').click();await page.waitForFunction(()=>editingPost.photoCredit==='Photo author');
  await page.goto(base+'/');await page.locator('#admin-bar [data-page-tools]').waitFor({state:'visible'});await page.evaluate(()=>InlineEditor.enterEditMode());await page.locator('#admin-bar [data-page-tools]').waitFor({state:'visible'});await page.locator('#admin-bar [data-page-tools]').click();await page.locator('[data-action=proofread]').waitFor();await page.locator('[data-tab=seo]').click();assert.equal(await page.locator('[data-meta="seo.title"]').inputValue(),'A thoughtful SEO title');await page.locator('.nb-pt-close').click();
  assert.equal(reviews,5);
  await page.locator('#admin-bar [data-page-tools]').click();await page.locator('[data-action=proofread]').waitFor();
  failLaterReview=true;await page.locator('[data-action=proofread]').click();
  await page.waitForFunction(()=>document.querySelector('.nb-pt-status').textContent.includes('Fixture later batch failed'));
  assert.match(await page.locator('.nb-pt-status').textContent(),/did not finish/);
  assert.equal(await page.locator('.nb-pt-change').count(),2);
  assert.equal(await page.locator('[data-action=apply-review]').isVisible(),true);
  assert.deepEqual(errors,[]);
  console.log('PASS page/news/visual entry points, unsaved guard, reviewed selection, SEO preview/manual save, preserved noindex, prompt before generation, media picker and mobile fit');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
