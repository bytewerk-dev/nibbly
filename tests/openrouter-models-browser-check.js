const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();
 const page=await browser.newPage({viewport:{width:1440,height:1000}});
 page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let fail=false;const requests=[];
 await page.route('**/admin/api.php',async route=>{
  const body=route.request().postData()||'';
  if(!body.includes('ai-openrouter-models'))return route.continue();
  const refresh=/name="refresh"\r?\n\r?\n1/.test(body);
  requests.push({refresh});
  await new Promise(resolve=>setTimeout(resolve,200));
  await route.fulfill({contentType:'application/json',body:JSON.stringify(fail?{success:false,message:'Temporary outage'}:{success:true,data:{fetchedAt:1796126400,cached:!refresh,textModels:[{id:refresh?'openai/latest-model':'openai/cached-model'}],imageModels:['openrouter/auto','openrouter/auto-code','openrouter/auto-beta','google/test-image'].map(id=>({id,name:id}))}})});
 });
 try{
  const base=process.env.REVIEW_URL;
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#settings/ai');
  const button=page.locator('#aiRefreshModelsBtn');await button.waitFor({state:'visible'});
  await page.waitForFunction(()=>aiOpenRouterModelsCache!==null&&!aiOpenRouterModelsLoading);
  assert.deepEqual(await page.locator('#aiImageModelPicker option').evaluateAll(options=>options.map(o=>o.value)),['google/test-image']);
  const original=await page.locator('#aiChatModel').inputValue();assert.equal(original,'openai/selected-model');
  assert.match(await page.locator('#aiModelsHint').textContent(),/Cached/);
  await button.click();assert.equal(await button.isDisabled(),true);
  await page.waitForFunction(()=>!aiOpenRouterModelsLoading);
  assert.equal(requests.at(-1).refresh,true);
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),['openai/latest-model']);
  assert.equal(await page.locator('#aiChatModel').inputValue(),original);
  assert.equal(await page.locator('#aiTextModel').inputValue(),'openai/selected-text');
  await page.locator('#aiModelCol_chat .nb-combobox__toggle').click();
  assert.equal(await page.locator('#aiModelCol_chat .nb-combobox__option').textContent(),'openai/latest-model');
  fail=true;await button.click();await page.waitForFunction(()=>!aiOpenRouterModelsLoading);
  assert.match(await page.locator('#aiModelsHint').textContent(),/Temporary outage/);
  assert.equal(await button.isEnabled(),true);
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),['openai/latest-model']);
  assert.equal(await page.locator('#aiChatModel').inputValue(),original);
  const filter=page.locator('#aiImportantVendorsOnly');assert.equal(await filter.isChecked(),true);
  await page.evaluate(()=>{
   aiOpenRouterModelsCache.textModels=['qwen/new','openai/new','google/new','anthropic/new','mistralai/new','anthropic/older','openai/new:batch','anthropic/new:batch','qwen/new:batch'].map(id=>({id}));
   applyOpenRouterModels();
  });
  const expected=['anthropic/new','anthropic/older','openai/new','google/new','mistralai/new'];
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),expected);
  const toggle=page.locator('#aiModelCol_chat .nb-combobox__toggle');await toggle.click();
  const header=name=>page.locator('#aiModelCol_chat .nb-combobox__group-label').filter({hasText:name});
  const field=page.locator('#aiChatModel');
  assert.deepEqual(await page.locator('#aiModelCol_chat .nb-combobox__group-label').allTextContents(),['Anthropic','OpenAI','Google','Mistral']);
  assert.equal(await header('OpenAI').getAttribute('aria-expanded'),'true');
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'false');
  assert.deepEqual(await page.locator('#aiModelCol_chat .nb-combobox__option:visible').allTextContents(),['openai/new']);
  await header('Anthropic').click();
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'true');
  assert.equal(await field.getAttribute('aria-expanded'),'true');
  await header('Anthropic').click();
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'false');
  assert.equal(await field.inputValue(),original);
  await toggle.click();await toggle.click();
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'false');
  await filter.uncheck();await toggle.click();
  assert.deepEqual(await page.locator('#aiModelCol_chat .nb-combobox__option').allTextContents(),[...expected,'qwen/new']);
  assert.equal(await page.locator('#aiModelCol_chat [role=group][aria-label=Qwen]').count(),1);
  await field.fill('qwen');
  assert.equal(await header('Qwen').getAttribute('aria-expanded'),'true');
  assert.deepEqual(await page.locator('#aiModelCol_chat .nb-combobox__option:visible').allTextContents(),['qwen/new']);
  await field.press('ArrowDown');await field.press('ArrowDown');await field.press('Enter');
  assert.equal(await field.inputValue(),'qwen/new');
  await filter.check();assert.equal(await field.inputValue(),'qwen/new');
  await toggle.click();
  await field.press('ArrowDown'); // Anthropic header
  await field.press('ArrowRight'); // expand
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'true');
  await field.press('ArrowDown'); // new
  await field.press('ArrowLeft'); // parent
  await field.press('ArrowLeft'); // collapse
  assert.equal(await header('Anthropic').getAttribute('aria-expanded'),'false');
  await field.press('ArrowDown'); // OpenAI header, hidden Anthropic models skipped
  assert.equal(await field.getAttribute('aria-activedescendant'),await header('OpenAI').getAttribute('id'));
  await field.press('Enter'); // expand without selecting
  assert.equal(await field.inputValue(),'qwen/new');
  await field.press('ArrowDown');await field.press('Enter');
  assert.equal(await field.inputValue(),'openai/new');
  assert.equal(await page.locator('#aiTextModel').inputValue(),'openai/selected-text');
  await toggle.click();await field.press('Escape');
  assert.equal(await field.getAttribute('aria-expanded'),'false');
  assert.equal(await field.getAttribute('aria-activedescendant'),null);
  console.log('PASS provider disclosures: default selected group, mouse toggles, retained state, automatic search expansion, keyboard collapse/expand, hidden models skipped and Escape');
  assert.deepEqual(errors,[]);
  console.log('PASS model refresh UI: cache status, forced request, loading state, updated dropdown, preserved choices and failure fallback');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
