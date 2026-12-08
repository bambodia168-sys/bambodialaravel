import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const origin=process.env.APP_URL;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SMM55_ISOLATED!=='1'||origin!=='http://127.0.0.1:8098')throw Error('Isolated CI only');
const dir='smm710-listing-photo-evidence';await fs.mkdir(dir,{recursive:true});
const browser=await chromium.launch({headless:true});
try{
 for(const [name,viewport] of [['desktop',{width:1440,height:900}],['mobile',{width:390,height:844}]]){
  const context=await browser.newContext({viewport});
  await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  const page=await context.newPage();
  await page.goto(origin+'/login');
  await page.locator('input[name=email]').fill('short-links-ci@example.test');
  await page.locator('input[name=password]').fill('ShortLinksIsolated123!');
  await page.locator('form.auth-form button[type=submit]').click();
  await page.waitForURL('**/dashboard**');
  async function pick(title){
   await page.getByRole('button',{name:'Insert listing',exact:true}).click();
   await page.locator('#smm-picker-q').fill(title);
   await page.locator('[data-smm-search]').click();
   const row=page.locator('.smm-picker-row').filter({hasText:title});
   await row.waitFor({state:'visible'});
   return row;
  }
  async function loaded(selector){
   await page.waitForFunction(s=>{const img=document.querySelector(s);return img&&img.complete&&img.naturalWidth>0;},selector);
  }
  for(const theme of ['light','dark']){
   await page.evaluate(t=>localStorage.setItem('bambodia-theme',t),theme);
   await page.goto(origin+'/dashboard/social-media/create');
   assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
   const row=await pick('Approved listing photo browser fixture');
   await loaded('.smm-picker-thumb');
   await row.getByRole('button',{name:'Insert',exact:true}).click();
   await page.locator('[data-smm-pending-media]').waitFor({state:'visible'});
   await loaded('[data-smm-pending-image]');await loaded('[data-smm-pending-live-image]');
   assert.match(await page.locator('[data-smm-attachment-count]').textContent(),/1 pending/);
   assert.match(await page.locator('#smm-body').inputValue(),/Approved listing photo browser fixture/);
   assert.ok((await page.locator('[data-smm-listing-media]').inputValue()).length>64);
   await page.screenshot({path:dir+'/'+name+'-'+theme+'-pending.png',fullPage:true});
   await page.getByRole('button',{name:'Save draft',exact:true}).click();
   await page.waitForURL('**/social-media/posts/*');
   await page.locator('.smm-sidebar-attachments img').waitFor({state:'visible'});
   await loaded('.smm-sidebar-attachments img');
   assert.match(await page.locator('[data-smm-attachment-count]').textContent(),/1 attached/);
   assert.equal(await page.locator('[data-smm-listing-media]').inputValue(),'');
   await page.getByRole('button',{name:'Review saved post',exact:true}).click();
   await page.waitForURL('**/preview');
   await loaded('.smm-review-photo img');
   await page.screenshot({path:dir+'/'+name+'-'+theme+'-saved.png',fullPage:true});
   await page.goto(origin+'/dashboard/social-media/create');
   const empty=await pick('Text only browser fixture');
   assert.match(await empty.textContent(),/No eligible listing photo/);
   await empty.getByRole('button',{name:'Insert',exact:true}).click();
   assert.equal(await page.locator('[data-smm-listing-media]').inputValue(),'');
   assert.equal(await page.locator('[data-smm-pending-media]').isVisible(),false);
   console.log('PASS: '+name+' '+theme+' picker thumbnail, pending preview, immutable saved photo, review preview and text-only fallback');
  }
  await context.close();
 }
}finally{await browser.close();}
