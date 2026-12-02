const {chromium}=require('playwright');
const assert=require('node:assert/strict');
(async()=>{
 const browser=await chromium.launch();
 try {
  const context=await browser.newContext();const page=await context.newPage();
  const base=process.env.REVIEW_URL;const errors=[];page.on('pageerror',e=>errors.push(e.message));
  await page.goto(base+'/admin/index.php');await page.locator('#username').fill('admin');await page.locator('#password').fill(process.env.REVIEW_PASSWORD);
  await Promise.all([page.waitForURL('**/admin/dashboard.php'),page.locator('button[type=submit]').click()]);
  let beats=0;page.on('request',req=>{if(new URLSearchParams(req.postData()||'').get('action')==='keepalive')beats++;});
  const cookie=()=>context.cookies().then(items=>items.find(x=>x.name==='PHPSESSID'));
  for(const path of ['/admin/dashboard.php','/']) {
   await page.goto(base+path);assert.equal(await page.evaluate(()=>window.NibblySessionActivity),true);
   const initial=(await cookie()).expires;
   // Only keyboard/input, no saves or navigation for longer than the entire timeout.
   await page.evaluate(()=>{const input=document.createElement('textarea');input.id='session-test-writing';document.body.append(input);});
   await page.locator('#session-test-writing').focus();
   for(let i=0;i<6;i++){await page.keyboard.type('Writing ');await page.waitForTimeout(1700);}
   assert.ok((await cookie()).expires>initial+5,'Activity did not renew browser cookie');
   const result=await page.evaluate(async()=>{
    const api=document.querySelector('script[src*="session-activity.js"]').dataset.api;
    return (await fetch(api+'?action=load&page=en_home')).status;
   });assert.equal(result,200,'Typing past initial timeout lost the session');
  }
  await page.waitForTimeout(2300);const settled=beats;
  await page.waitForTimeout(9000);assert.equal(beats,settled,'Idle tab sends periodic keepalives');
  assert.equal(await cookie(),undefined,'Browser cookie did not expire while idle');
  // Activity after expiry must neither revive the session nor redirect away from unsaved input.
  const before=page.url();await page.locator('#session-test-writing').focus();await page.keyboard.type('unsaved');await page.waitForTimeout(500);
  assert.equal(page.url(),before);assert.match(await page.locator('#session-test-writing').inputValue(),/unsaved/);
  assert.deepEqual(errors,[]);
  console.log('PASS dashboard + visual editor typing beyond expiry, idle expiry, unsaved text preserved');
 } finally {await browser.close();}
})().catch(e=>{console.error(e);process.exit(1);});
