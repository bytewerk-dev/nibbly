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
  await route.fulfill({contentType:'application/json',body:JSON.stringify(fail?{success:false,message:'Temporary outage'}:{success:true,data:{fetchedAt:1796126400,cached:!refresh,textModels:[{id:refresh?'openai/latest-model':'openai/cached-model'}],imageModels:[]}})});
 });
 try{
  const base=process.env.REVIEW_URL;
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  await page.goto(base+'/admin/dashboard.php#settings/ai');
  const button=page.locator('#aiRefreshModelsBtn');await button.waitFor({state:'visible'});
  await page.waitForFunction(()=>aiOpenRouterModelsCache!==null&&!aiOpenRouterModelsLoading);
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
  assert.deepEqual(errors,[]);
  console.log('PASS model refresh UI: cache status, forced request, loading state, updated dropdown, preserved choices and failure fallback');
 }finally{await browser.close();}
})().catch(error=>{console.error(error);process.exit(1);});
