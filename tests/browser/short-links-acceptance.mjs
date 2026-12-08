import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';

const origin = process.env.APP_URL;
if (process.env.GITHUB_ACTIONS !== 'true' || process.env.SMM55_ISOLATED !== '1' || origin !== 'http://127.0.0.1:8098') throw Error('Isolated CI only');
const out = 'short-links-browser-evidence';
await fs.mkdir(out, {recursive:true});
const browser = await chromium.launch({headless:true});
const url = 'https://bambodia.com/product?ref=browser-fixture';
const path = '/dashboard/social-media/short-links';
try {
  for (const [name, viewport] of [['desktop',{width:1440,height:900}],['mobile',{width:390,height:844}]]) {
    const context = await browser.newContext({viewport,permissions:['clipboard-read','clipboard-write']});
    // No browser network traffic beyond the disposable local application.
    await context.route('**/*', route => new URL(route.request().url()).origin === origin ? route.continue() : route.abort());
    const page = await context.newPage();
    await page.goto(origin+'/login');
    await page.locator('input[name=email]').fill('short-links-ci@example.test');
    await page.locator('input[name=password]').fill('ShortLinksIsolated123!');
    await page.locator('form.auth-form button[type=submit]').click();
    await page.waitForURL('**/dashboard**');
    for (const theme of ['light','dark']) {
      await page.evaluate(t=>localStorage.setItem('bambodia-theme',t),theme);
      const response = await page.goto(origin+path);
      assert.equal(response?.status(),200);
      assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
      await page.getByRole('heading',{name:'Short Links',exact:true}).waitFor();
      await page.getByRole('searchbox',{name:'Search short links'}).fill('browser-fixture');
      await page.getByRole('button',{name:'Search',exact:true}).click();
      const row = page.locator('.smm-short-row').filter({hasText:url});
      await row.waitFor();
      assert.equal(await row.count(),1);
      assert.equal(await row.getByText('Protected by saved post').count(),1);
      assert.equal(await row.getByText('Disable link',{exact:true}).count(),0);
      const value = await row.locator('input[readonly]').inputValue();
      assert.match(value,/^https:\/\/bambodia\.com\/s\/[a-z0-9]{8}$/);
      await row.getByRole('button',{name:'Copy',exact:true}).click();
      await page.locator('#short-copy-status').getByText('Short URL copied.',{exact:true}).waitFor();
      assert.equal(await page.evaluate(()=>navigator.clipboard.readText()),value);
      assert.equal(await row.locator('[data-short-copy-label]').innerText(),'Copied');
      assert.equal(await row.locator('[data-short-feedback] #short-copy-status').count(),1);
      assert.equal(await page.locator('[data-short-result-count]').innerText(),'1 link found');
      assert.equal(await row.locator('[data-state=active]').innerText(),'Active');
      await row.locator('#short-copy-status').evaluate(el=>el.scrollIntoView({block:'center'}));
      const overlap = await row.locator('#short-copy-status').evaluate(el=>{
        const nav=document.querySelector('.workspace-mobile-trigger');
        if(!nav || !nav.getClientRects().length) return false;
        const a=el.getBoundingClientRect(),b=nav.getBoundingClientRect();
        return a.left<b.right && a.right>b.left && a.top<b.bottom && a.bottom>b.top;
      });
      assert.equal(overlap,false,'Copy feedback must not overlap floating navigation');
      const layout = await row.evaluate(el=>{
        const box=el.getBoundingClientRect();
        const input=el.querySelector('input[readonly]').getBoundingClientRect();
        return {columns:getComputedStyle(el).gridTemplateColumns.split(' ').length,
          inside:input.left>=box.left-1&&input.right<=box.right+1,
          scroll:document.documentElement.scrollWidth, width:innerWidth,
          background:getComputedStyle(el).backgroundColor};
      });
      assert.equal(layout.columns,name==='mobile'?1:2);
      assert.ok(layout.inside && layout.scroll<=layout.width+1,JSON.stringify(layout));
      assert.ok(layout.background!=='rgba(0, 0, 0, 0)');
      await page.screenshot({path:out+'/'+name+'-'+theme+'.png',fullPage:true});
      console.log('PASS: '+name+' '+theme+' search, protected row, copy and layout');
    }
    await context.close();
  }
} finally {await browser.close();}
