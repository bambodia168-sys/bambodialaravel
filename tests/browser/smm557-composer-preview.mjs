import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const origin=process.env.APP_URL;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.SMM55_ISOLATED!=='1'||origin!=='http://127.0.0.1:8098')throw Error('Isolated CI only');
const dir='smm557-composer-evidence';
await fs.mkdir(dir,{recursive:true});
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
  for(const theme of ['light','dark']){
   await page.evaluate(t=>localStorage.setItem('bambodia-theme',t),theme);
   await page.goto(origin+'/dashboard/social-media/create');
   assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
   const toggle=page.locator('input[type=checkbox][name=shorten_urls]');
   assert.equal(await toggle.isChecked(),true);
   const body=page.locator('#smm-body'),preview=page.locator('[data-smm-live-preview]'),note=page.locator('[data-smm-preview-note]');
   const long='https://bambodia.com/freelance?=111496427-hire-me-to-speed-up-a-wordpress-website';
   const original='Listing '+name+' '+theme+'\n'+long;
   await body.fill(original);
   assert.match(await note.textContent(),/will be shortened/);
   await page.getByRole('button',{name:'Save draft',exact:true}).click();
   await page.waitForURL('**/social-media/posts/*');
   await page.locator('[data-smm-saved-shortened="1"]').waitFor({state:'visible'});
   const saved=await preview.textContent();
   assert.match(saved,/https:\/\/bambodia\.com\/s\/[a-z0-9]{8}/);
   assert.ok(!saved.includes(long));
   assert.equal(await body.inputValue(),original);
   assert.equal(await preview.count(),1);
   assert.equal(await page.getByText('Saved shortened publishing text',{exact:true}).count(),0);
   assert.match(await note.textContent(),/Short URLs applied/);
   // An unsaved change is explicitly identified; undo returns to exact saved preview.
   await body.fill(original+'\nEdited');
   assert.match(await preview.textContent(),/Edited/);
   assert.match(await note.textContent(),/Unsaved text/);
   await page.getByRole('button',{name:'Undo',exact:true}).click();
   assert.equal(await preview.textContent(),saved);
   await page.screenshot({path:dir+'/'+name+'-'+theme+'.png',fullPage:true});
   await toggle.uncheck();
   assert.equal(await preview.textContent(),original);
   await page.getByRole('button',{name:'Save draft',exact:true}).click();
   await page.locator('[data-smm-saved-draft="1"][data-smm-saved-shortened="0"]').waitFor({state:'visible'});
   assert.equal(await preview.textContent(),original);
   assert.equal(await toggle.isChecked(),false);
   console.log('PASS: '+name+' '+theme+' automatic shortening, single saved preview, unsaved state, undo and opt-out');
  }
  await context.close();
 }
}finally{await browser.close();}
