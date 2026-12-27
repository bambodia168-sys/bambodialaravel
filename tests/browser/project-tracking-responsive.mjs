import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import { chromium } from 'playwright';

const base = process.env.BASE_URL;
assert.equal(base, 'http://127.0.0.1:8096', 'Browser test must use the isolated loopback application');
const {reference} = JSON.parse(await fs.readFile('storage/framework/project-tracking-browser.json','utf8'));
const output = process.env.BROWSER_ARTIFACT_DIR || 'browser-artifacts';
await fs.mkdir(output, { recursive: true });
const browser = await chromium.launch({headless:true});
const dimensions = [
  ['desktop',{width:1440,height:960}], ['tablet',{width:768,height:1024}], ['mobile',{width:390,height:844}],
];
const roles = [
  ['customer','account','/account/tracking'], ['creator','creator','/studio/tracking'],
  ['admin','admin','/dashboard/tracking'], ['staff','admin','/dashboard/tracking'],
];
const views = ['overview','list','board','tasks','timeline','calendar','reports'];
async function visit(page,path) {
  const response = await page.goto(base+path,{waitUntil:'domcontentloaded'});
  assert.equal(response?.status(),200,path);
}
async function inspect(page,layout,selector,label) {
  const root = page.locator(selector);
  await root.waitFor();
  assert.equal(await page.locator('body').getAttribute('data-workspace'),layout,label);
  const geometry = await root.evaluate(el => {
    const r=el.getBoundingClientRect(), w=document.documentElement.clientWidth;
    const visiblePanels=[...el.querySelectorAll('.tracking-panel,.tracking-admin-card')].filter(x=>x.getClientRects().length>0);
    return {left:r.left,right:r.right,width:w,documentWidth:document.documentElement.scrollWidth,
      panels:visiblePanels.every(p=>{const b=p.getBoundingClientRect();return b.left>=-2&&b.right<=w+2&&b.width>0;})};
  });
  assert.ok(geometry.left>=-2 && geometry.right<=geometry.width+2 && geometry.documentWidth<=geometry.width+2 && geometry.panels,
    label+' overflows the viewport: '+JSON.stringify(geometry));
  if (geometry.width<=850) {
    const trigger=await page.locator('.workspace-mobile-trigger').evaluate(el=>{
      const r=el.getBoundingClientRect(), bar=document.querySelector('.workspace-topbar').getBoundingClientRect();
      const search=document.querySelector('.workspace-menu-search').getBoundingClientRect();
      const actions=document.querySelector('.workspace-top-actions').getBoundingClientRect();
      return {visible:r.width>=40 && r.height>=40,top:r.top,bottom:r.bottom,right:r.right,
        aboveContent:r.bottom<=bar.bottom+2,aboveSearch:r.bottom<=search.top+2,beforeActions:r.right<=actions.left+2};
    });
    assert.ok(trigger.visible&&trigger.aboveContent&&trigger.aboveSearch&&trigger.beforeActions,
      label+' mobile navigation overlaps content or header controls: '+JSON.stringify(trigger));
  }
}
try {
  for (const [role,layout,index] of roles) {
    const page=await browser.newPage({viewport:dimensions[0][1]});
    await visit(page,'/login');
    const auth=page.locator('form.auth-form');
    await auth.locator('input[name="email"]').fill('tracking.qa.'+role+'@example.test');
    await auth.locator('input[name="password"]').fill('BrowserTrackingOnly123!');
    await auth.locator('button[type="submit"]').click();
    await page.waitForURL(url=>url.pathname!=='/login');
    const admin=layout==='admin';
    const selector=admin?'[data-tracking-admin]':'[data-tracking-workspace]';
    const detail=admin?'/dashboard/tracking/'+reference:'/tracking/orders/'+reference;
    for (const [device,viewport] of dimensions) {
      await page.setViewportSize(viewport);
      for (const theme of ['light','dark']) {
        await page.evaluate(value=>localStorage.setItem('bambodia-theme',value),theme);
        for (const [name,path] of [['portfolio',index],['detail',detail]]) {
          await visit(page,path);
          assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
          const label=[role,device,theme,name].join('-');
          await inspect(page,layout,selector,label);
          if (role!=='staff') await page.screenshot({path:output+'/project-tracking-'+label+'.png'});
          console.log('PASS '+label);
        }
      }
    }
    if(!admin) {
      // All portfolio views on the narrow viewport; each remains inside the workspace.
      for(const view of views) {
        await visit(page,index+'?view='+view);
        await inspect(page,layout,selector,role+' mobile dark '+view);
      }
    } else {
      await visit(page,detail);
      assert.equal(await page.locator('#admin-notifications form').count(),1);
      assert.equal(await page.locator('#admin-tasks form').count(),7);
      await page.locator('#admin-tasks > details > summary').click();
      assert.ok(await page.locator('#admin-tasks > details[open] input[name="title"]').isVisible());
      await inspect(page,layout,selector,role+' mobile admin open create-task form');
      await page.locator('#admin-resources > details > summary').click();
      assert.ok(await page.locator('#admin-resources > details[open] input[name="title"]').isVisible());
      await inspect(page,layout,selector,role+' mobile admin open create-resource form');
    }
    await page.close();
  }
} finally { await browser.close(); }
