import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const origin=process.env.APP_URL;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.FOOTER_UI02_ISOLATED!=='1'||origin!=='http://127.0.0.1:8098')throw Error('Isolated CI only');
const dir='ui02-footer-evidence';await fs.mkdir(dir,{recursive:true});
const browser=await chromium.launch({headless:true});
try{
 for(const [name,viewport] of [['desktop',{width:1440,height:900}],['mobile',{width:390,height:844}]]){
  for(const theme of ['light','dark']){
   const context=await browser.newContext({viewport,reducedMotion:'reduce'});
   await context.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
   const page=await context.newPage();await page.goto(origin+'/login');
   await page.locator('input[name=email]').fill('footer-ui-'+name+'-'+theme+'@example.test');
   await page.locator('input[name=password]').fill('FooterUiIsolated123!');
   await page.locator('form.auth-form button[type=submit]').click();await page.waitForURL('**/dashboard**');
   await page.evaluate(t=>localStorage.setItem('bambodia-theme',t),theme);
   const home=await context.newPage();await home.goto(origin+'/');
   const footer=home.locator('.site-footer'),layer=footer.locator('.fb-public.fb-'+theme);
   const opposite=footer.locator('.fb-public.fb-'+(theme==='dark'?'light':'dark'));
   const oppositeBefore=await opposite.count()?await opposite.getAttribute('data-fb-revision'):null;
   const legacy=await footer.evaluate(el=>getComputedStyle(el).backgroundImage);
   if(name==='desktop')assert.equal(await layer.count(),0);
   assert.equal(await footer.locator('.footer-columns > div').count(),4);
   // The site identity migration seeds website and GitHub; the isolated
   // footer fixture adds Facebook, LinkedIn and Telegram.
   const social=footer.locator('.footer-social a');
   assert.equal(await social.count(),5);
   assert.equal(await social.locator('svg').count(),5);
   assert.deepEqual(await social.locator('svg').evaluateAll(nodes=>nodes.map(x=>x.dataset.socialBrand)),['facebook','linkedin','telegram','website','github']);
   const socialBefore=await social.evaluateAll(nodes=>nodes.map(x=>({href:x.href,label:x.getAttribute('aria-label'),svg:x.querySelector('svg')?.outerHTML})));
   for(const link of await social.all())assert.equal(await link.locator('svg').count(),1);
   const content=await footer.locator('.footer-columns').innerText();
   const links=await footer.locator('a').evaluateAll(nodes=>nodes.map(x=>[x.href,x.getAttribute('aria-label')]));
   const hero=await home.locator('.hb-public.hb-'+theme).getAttribute('data-hb-revision');
   await page.goto(origin+'/dashboard/appearance');
   const row=page.locator('tr[data-fb-appearance-row]');assert.equal(await row.count(),1);
   await row.getByRole('button',{name:'Actions for Footer Background'}).click();
   await row.getByRole('menuitem',{name:'Configure footer background'}).click();
   await page.waitForURL('**/appearance/footer-background');
   await page.goto(origin+'/dashboard/appearance/footer-background?theme='+theme);
   const form=page.locator('[data-fb-form]'),preview=page.locator('[data-fb-preview]');
   assert.equal(await form.locator('[name=preset] option').count(),6);
   assert.equal(await form.locator('[name=animate][type=checkbox]').isChecked(),false);
   for(const preset of ['royal','pearl','emerald','slate','gold','blue']){
    await form.locator('[name=preset]').selectOption(preset);
    assert.match(await preview.evaluate(el=>el.style.getPropertyValue('--fb-base')),/^linear-gradient/);
   }
   await page.getByRole('button',{name:'Mobile preview',exact:true}).click();
   assert.equal(await preview.evaluate(el=>el.classList.contains('fb-mobile-preview')),true);
   await page.getByRole('button',{name:'Desktop preview',exact:true}).click();
   assert.ok(await page.evaluate(()=>document.querySelector('.fb-manager').scrollWidth<=document.querySelector('.fb-manager').clientWidth+1));
   await home.reload();
   if(name==='desktop'){assert.equal(await layer.count(),0);assert.equal(await footer.evaluate(el=>getComputedStyle(el).backgroundImage),legacy);}
   const save=async()=>{await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Save Live',exact:true}).click()]);assert.match(page.url(),/footer-background\?theme=/);await home.reload();};
   await form.locator('[name=preset]').selectOption(theme==='light'?'royal':'pearl');
   const gradient=await preview.evaluate(el=>getComputedStyle(el).backgroundImage);
   await save();assert.equal(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),gradient);
   assert.equal(await layer.isVisible(),true);
   assert.equal(await footer.locator('.brand-logo-dark').isVisible(),true);
   assert.equal(await footer.locator('.brand-logo-light').isVisible(),false);
   assert.equal(await layer.locator('[data-fb-effects-layer]').count(),0);
   await form.locator('[name=effects_enabled]').selectOption('1');
   await form.locator('[name=animate][type=checkbox]').check();
   for(const style of ['khmer','angkor','digital']){
    await form.locator('[name=effect_style]').selectOption(style);
    assert.equal(await preview.locator('.fb-effect-'+style).isVisible(),true);
    await save();const effect=layer.locator('.fb-effect-'+style);
    assert.equal(await effect.isVisible(),true);assert.equal(await effect.evaluate(el=>getComputedStyle(el).animationName),'none');
    assert.equal(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),gradient);
    await home.emulateMedia({reducedMotion:'no-preference'});
    assert.equal(await effect.evaluate(el=>getComputedStyle(el).animationName),'fb-breathe');
    assert.equal(await effect.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
    const opacity=await effect.evaluate(el=>getComputedStyle(el).opacity);await home.waitForTimeout(900);
    assert.notEqual(await effect.evaluate(el=>getComputedStyle(el).opacity),opacity);
    await footer.scrollIntoViewIfNeeded();await home.screenshot({path:dir+'/'+name+'-'+theme+'-'+style+'.png'});
    await home.emulateMedia({reducedMotion:'reduce'});
   }
   await form.locator('[name=animate][type=checkbox]').uncheck();await save();
   await home.emulateMedia({reducedMotion:'no-preference'});
   assert.equal(await layer.locator('.fb-effect-digital').evaluate(el=>getComputedStyle(el).animationName),'none');
   await form.locator('[name=effects_enabled]').selectOption('0');await save();assert.equal(await layer.locator('[data-fb-effects-layer]').count(),0);
   await form.locator('[name=type]').selectOption('solid');await form.locator('[name=color1]').fill('#f0f0f0');await save();
   assert.equal(await layer.getAttribute('data-fb-tone'),'dark');assert.equal(await footer.locator('.brand-logo-light').isVisible(),true);
   await form.locator('[name=type]').selectOption('gradient');await form.locator('[name=color2]').fill('#aabbcc');await save();assert.equal(await layer.getAttribute('data-fb-type'),'gradient');
   await form.locator('[name=type]').selectOption('image');
   await form.locator('[name=desktop_id]').selectOption({index:1});await form.locator('[name=mobile_id]').selectOption({index:1});await form.locator('[name=mobile_position]').selectOption('top');await form.locator('[name=confirm]').check();await save();
   const url=await layer.evaluate(el=>getComputedStyle(el,'::before').backgroundImage.match(/url\("?(.*?)"?\)/)?.[1]);
   assert.ok(url&&url.includes('/footer-background/'+theme+'/'+(name==='mobile'?'mobile':'desktop')+'/'));const response=await home.request.get(url);
   assert.equal(response.status(),200);assert.equal(response.headers()['content-type'],'image/webp');
   assert.equal(await footer.locator('.footer-columns').innerText(),content);
   assert.deepEqual(await footer.locator('a').evaluateAll(nodes=>nodes.map(x=>[x.href,x.getAttribute('aria-label')])),links);
   assert.equal(await social.count(),5);
   assert.equal(await social.locator('svg').count(),5);
   assert.deepEqual(await social.evaluateAll(nodes=>nodes.map(x=>({href:x.href,label:x.getAttribute('aria-label'),svg:x.querySelector('svg')?.outerHTML}))),socialBefore);
   for(const link of await social.all())assert.equal(await link.locator('svg').count(),1);
   for(const link of await social.all()){
    assert.match(await link.evaluate(el=>getComputedStyle(el).transitionProperty),/transform/);
    assert.equal(await link.evaluate(el=>getComputedStyle(el).backgroundColor),'rgba(0, 0, 0, 0)');
   }
   assert.equal(await home.locator('.hb-public.hb-'+theme).getAttribute('data-hb-revision'),hero);
   assert.equal(await opposite.count()?await opposite.getAttribute('data-fb-revision'):null,oppositeBefore);
   await page.getByRole('button',{name:'Restore defaults',exact:true}).click();await page.waitForURL('**/footer-background?theme='+theme);
   await home.reload();assert.equal(await layer.getAttribute('data-fb-type'),'image');
   await save();assert.equal(await layer.getAttribute('data-fb-preset'),'royal');
   assert.ok(await home.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await footer.scrollIntoViewIfNeeded();await home.screenshot({path:dir+'/'+name+'-'+theme+'-default.png'});
   console.log('PASS: '+name+' '+theme+' presets, legacy preservation, Save Live, effects, reduced motion, images, logo, links, hero and reset');
   await context.close();
  }
 }
}finally{await browser.close();}
