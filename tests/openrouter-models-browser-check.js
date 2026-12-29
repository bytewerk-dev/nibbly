const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();
 const context=await browser.newContext({viewport:{width:1440,height:1000}});
 const page=await context.newPage();
 page.setDefaultTimeout(10000);
 const errors=[];page.on('pageerror',e=>errors.push(e.message));
 let fail=false;const requests=[];
 await page.route('**/admin/api.php',async route=>{
  const body=route.request().postData()||'';
  if(body.includes('ai-image-models') && /name="service"\r?\n\r?\nkie/.test(body)){
   const models = [
    {id:'gpt-image-2-5-flare',label:'GPT Image',textLabel:'GPT Image Text to Image',editLabel:'GPT Image Image to Image',maxReferences:16,vendor:'OpenAI',resolutions:['1K','2K','4K'],editResolutions:['1K','2K']},
    {id:'flux-3/klein-text-to-image',label:'Flux 3 Klein',textLabel:'Flux 3 Klein',editLabel:null,vendor:'Black Forest Labs'},
    {id:'qwen/image-edit',label:'Qwen Edit',textLabel:null,editLabel:'Qwen Edit',maxReferences:1,vendor:'Qwen'}
   ];
   const refresh=/name="refresh"\r?\n\r?\n1/.test(body);
   return route.fulfill({contentType:'application/json',body:JSON.stringify({success:true,data:{models,cached:!refresh,fetchedAt:1796126400}})});
  }
  if(body.includes('ai-kie-models')){
   const refresh=/name="refresh"\r?\n\r?\n1/.test(body);
   requests.push({refresh,provider:'kie'});
   await new Promise(resolve=>setTimeout(resolve,200));
   const textModels=['gpt-6-2-sol','claude-opus-5','gemini-4-neon-openai','grok-4-7','kimi-k3'].map(id=>({id,name:id==='gpt-6-2-sol'?'GPT 6.2 Sol':id}));
   return route.fulfill({contentType:'application/json',body:JSON.stringify(fail?{success:false,message:'Temporary outage'}:{success:true,data:{fetchedAt:1796126400,cached:!refresh,textModels}})});
  }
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
  await page.waitForFunction(()=>!!aiModelCatalogs.openrouter&&!aiCatalogLoading.openrouter);
  assert.deepEqual(await page.locator('#aiImageModelPicker option').evaluateAll(options=>options.map(o=>o.value)),['google/test-image']);
  const original=await page.locator('#aiChatModel').inputValue();assert.equal(original,'openai/selected-model');
  assert.match(await page.locator('#aiModelsHint').textContent(),/Cached/);
  await button.click();assert.equal(await button.isDisabled(),true);
  await page.waitForFunction(()=>!aiCatalogLoading.openrouter);
  assert.equal(requests.at(-1).refresh,true);
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),['openai/latest-model']);
  assert.equal(await page.locator('#aiChatModel').inputValue(),original);
  assert.equal(await page.locator('#aiTextModel').inputValue(),'openai/selected-text');
  await page.locator('#aiModelCol_chat .nb-combobox__toggle').click();
  assert.equal(await page.locator('#aiModelCol_chat .nb-combobox__option').textContent(),'openai/latest-model');
  fail=true;await button.click();await page.waitForFunction(()=>!aiCatalogLoading.openrouter);
  assert.equal(await page.locator('#aiModelsHint').textContent(),await page.evaluate(()=>t('ai.openrouter_models_failed')));
  assert.doesNotMatch(await page.locator('#aiModelsHint').textContent(),/Temporary outage/);
  assert.equal(await button.isEnabled(),true);
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),['openai/latest-model']);
  assert.equal(await page.locator('#aiChatModel').inputValue(),original);
  const filter=page.locator('#aiImportantVendorsOnly');assert.equal(await filter.isChecked(),true);
  await page.evaluate(()=>{
   aiModelCatalogs.openrouter.textModels=['qwen/new','openai/new','google/new','anthropic/new','mistralai/new','anthropic/older','openai/new:batch','anthropic/new:batch','qwen/new:batch'].map(id=>({id}));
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
  fail=false;
  await page.locator('#aiProvider').selectOption('kie');
  await page.waitForFunction(()=>!!aiModelCatalogs.kie&&!aiCatalogLoading.kie);
  assert.match(await page.locator('#aiModelsHint').textContent(),/3 of 5 Kie.ai/);
  assert.deepEqual(await page.evaluate(()=>aiModelSuggestions()),['claude-opus-5','gpt-6-2-sol','gemini-4-neon-openai']);
  const textField=page.locator('#aiTextModel');
  await textField.fill('GPT 6.2');
  await page.locator('#aiModelCol_text .nb-combobox__option:visible').click();
  assert.equal(await textField.inputValue(),'gpt-6-2-sol');
  await filter.uncheck();
  assert.match(await page.locator('#aiModelsHint').textContent(),/5 of 5 Kie.ai/);
  await field.fill('moonshot');
  await page.locator('#aiModelCol_chat .nb-combobox__option:visible').click();
  assert.equal(await field.inputValue(),'kimi-k3');
  await filter.check();
  await button.click();
  await page.waitForFunction(()=>!aiCatalogLoading.kie);
  assert.deepEqual(requests.at(-1),{refresh:true,provider:'kie'});
  assert.equal(await field.inputValue(),'kimi-k3');
  assert.equal(await textField.inputValue(),'gpt-6-2-sol');
  fail=true;await button.click();await page.waitForFunction(()=>!aiCatalogLoading.kie);
  assert.equal(await page.locator('#aiModelsHint').textContent(),await page.evaluate(()=>t('ai.models_failed')));
  assert.doesNotMatch(await page.locator('#aiModelsHint').textContent(),/Temporary outage/);
  assert.equal(await page.evaluate(()=>aiModelSuggestions().length),3);
  assert.equal(await field.inputValue(),'kimi-k3');
  console.log('PASS Kie live catalog: default and full provider groups, search by title and vendor, independent text and chat choices, refresh and failure fallback');
  await page.waitForFunction(()=>aiLiveImageModels.kie?.models.length===3);
  const scope=page.locator('#aiImageVendor'), picker=page.locator('#aiImageModelPicker');
  const visibleIds=()=>picker.locator('optgroup option').evaluateAll(options=>options.map(option=>option.value));
  assert.deepEqual(await visibleIds(),['gpt-image-2-5-flare']);
  await page.locator('#aiImageService').selectOption('kie');
  await page.locator('#aiProvider').selectOption('openrouter');
  assert.equal(await page.locator('#aiImageVendorGroup').evaluate(el=>!el.hidden),true);
  await scope.evaluate(el=>{el.value='Black Forest Labs';el.dispatchEvent(new Event('change',{bubbles:true}));});
  assert.deepEqual(await visibleIds(),['flux-3/klein-text-to-image']);
  await picker.evaluate(el=>{el.value='flux-3/klein-text-to-image';el.dispatchEvent(new Event('change',{bubbles:true}));});
  assert.equal(await page.locator('#aiImageServiceModel').inputValue(),'flux-3/klein-text-to-image');
  assert.equal(await page.evaluate(()=>collectAiSettingsForm().imageService.model),'flux-3/klein-text-to-image');
  await page.evaluate(()=>aiLoadLiveImageModels('kie',true));
  await page.waitForFunction(()=>!aiLiveImageLoading.kie);
  assert.equal(await picker.inputValue(),'flux-3/klein-text-to-image');
  await page.evaluate(()=>addAiImageReferenceMedia(['/assets/images/test.png']));
  assert.equal(await picker.inputValue(),'');
  assert.equal(await picker.evaluate(el=>el.validity.valueMissing || (el.disabled && !el.value)),true);
  assert.equal(await page.locator('#aiGenerateImageButton').isDisabled(),true);
  await scope.evaluate(el=>{el.value='all';el.dispatchEvent(new Event('change',{bubbles:true}));});
  assert.deepEqual(await visibleIds(),['gpt-image-2-5-flare','qwen/image-edit']);
  const pick = id => picker.evaluate((el, value) => {
   el.value = value;
   el.dispatchEvent(new Event('change', {bubbles:true}));
  }, id);
  await pick('qwen/image-edit');
  assert.equal(await picker.locator('option:checked').textContent(),'Qwen Edit');
  await page.evaluate(()=>addAiImageReferenceMedia(['/assets/images/second.png']));
  assert.equal(await picker.inputValue(),'');
  assert.deepEqual(await visibleIds(),['gpt-image-2-5-flare']);
  await page.evaluate(()=>removeAiImageReference(1));
  assert.equal(await picker.inputValue(),'qwen/image-edit');
  await pick('gpt-image-2-5-flare');
  assert.equal(await picker.locator('option:checked').textContent(),'GPT Image Image to Image');
  assert.equal(await page.locator('#aiImageScale option[value="3840"]').count(),0);
  await page.evaluate(()=>removeAiImageReference(0));
  assert.equal(await picker.locator('option:checked').textContent(),'GPT Image Text to Image');
  await page.locator('#aiImageService').selectOption('inherit');
  assert.equal(await page.locator('#aiImageVendorGroup').evaluate(el=>el.hidden),true);
  console.log('PASS Kie image generator: inherited and independent service, provider filter, selection, refresh and save payload');

  fail = false;
  await page.locator('#aiProvider').selectOption('kie');
  const selectChat = async (id, status) => {
   await field.fill(id);
   await field.press('Tab');
   await page.waitForFunction(status => document.getElementById('aiAgentStatus').textContent.includes(status),status);
  };
  const save = async (id, reload) => {
   const saved = page.waitForResponse(response => response.request().postData()?.includes('save-ai-settings'));
   const mounted = reload ? page.waitForEvent('domcontentloaded') : Promise.resolve();
   await page.locator('#saveAiSettingsBtn').click();
   assert.equal((await (await saved).json()).success,true);
   await mounted;
   await page.waitForFunction(id => currentAiSettings?.chatModel === id, id);
  };
  const openTab = tab => page.evaluate(tab => switchTab(tab, {settingsTab:'ai'}), tab);
  const editor = await page.context().newPage();
  const checkEditor = async (copilot, agent, classic) => {
   await editor.goto(process.env.REVIEW_URL + '/services/test');
   assert.deepEqual(await editor.evaluate(() => [
    window.NB_AI_COPILOT_AVAILABLE, !!window.NB_AI_AGENT?.available, window.NB_AI_AGENT?.classic ?? null
   ]), [copilot, agent, classic]);
   assert.equal(await editor.locator('script[src*="/js/ai-copilot.js"]').count(), Number(copilot));
  };
  const agentStatus = page.locator('#aiAgentStatus');
  await selectChat('gpt-unknown-fixture','could not be verified');
  await selectChat('gpt-6-2-sol','supports the AI agent');
  assert.equal(await page.evaluate(()=>!!window.NB_AI_AGENT?.available),false,'preview does not enable the running agent');
  await page.locator('label:has(#aiEnabled)').click();
  await page.locator('label:has(#aiAgentEnabled)').click();
  await save('gpt-6-2-sol', true);
  assert.match(await agentStatus.textContent(), /ready/i);
  assert.equal(await textField.inputValue(),'gpt-6-2-sol');
  await openTab('home');
  const toggleMode = page.locator('#aiAssistantEmbed .nb-agent-mode');
  await toggleMode.waitFor({state:'visible'});
  await checkEditor(true, true, true);
  await toggleMode.locator('[data-arg="classic"]').click();
  assert.equal(await toggleMode.locator('[data-arg="classic"]').getAttribute('aria-pressed'),'true');
  await openTab('settings');
  await page.locator('label:has(#aiAgentClassicMode)').click();
  await save('gpt-6-2-sol',true);
  await openTab('home');
  const badge=page.locator('#aiAssistantBadge');
  await badge.waitFor({state:'visible'});
  assert.equal(await badge.textContent(),'Agent');
  await checkEditor(true, true, false);
  assert.equal(await toggleMode.isVisible(),false);
  await openTab('settings');
  await selectChat('kimi-k3','chat only');
  await save('kimi-k3',true);
  assert.equal(await textField.inputValue(),'gpt-6-2-sol','changing the chat model preserves the text model');
  await openTab('home');
  assert.equal(await page.locator('#aiAssistantCard').isVisible(),false,'classic is disabled and the model has no agent');
  await checkEditor(false, false, null);
  await openTab('settings');
  await page.locator('label:has(#aiAgentClassicMode)').click();
  await save('kimi-k3',true);
  await openTab('home');
  await badge.waitFor({state:'visible'});
  assert.equal(await badge.textContent(),'Classic');
  await checkEditor(true, false, null);
  assert.equal(await toggleMode.isVisible(),false);
  console.log('PASS Kie agent settings: capability preview, separate saved models, Agent/Classic switch, agent only, disabled fallback and Classic only');
  assert.deepEqual(errors,[]);
  console.log('PASS model refresh UI: cache status, forced request, loading state, updated dropdown, preserved choices and failure fallback');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
