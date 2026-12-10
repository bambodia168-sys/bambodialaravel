import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const origin=process.env.APP_URL;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.HERO_UI01_ISOLATED!=='1'||origin!=='http://127.0.0.1:8098')throw Error('Isolated CI only');
const dir='ui01-hero-evidence';await fs.mkdir(dir,{recursive:true});
const browser=await chromium.launch({headless:true});
try{
 for(const [name,viewport] of [['desktop',{width:1440,height:900}],['mobile',{width:390,height:844}]]){
  for(const theme of ['light','dark']){
   // Separate isolated administrators avoid exceeding real production-equivalent
   // per-user rate limits while exercising repeated Save Live operations.
  const context=await browser.newContext({viewport,reducedMotion:'reduce'});
  await context.route('**/*',route=>new URL(route.request().url()).origin===origin?route.continue():route.abort());
  const page=await context.newPage();
  await page.goto(origin+'/login');
  await page.locator('input[name=email]').fill('hero-ui-'+name+'-'+theme+'@example.test');
  await page.locator('input[name=password]').fill('HeroUiIsolated123!');
  await page.locator('form.auth-form button[type=submit]').click();
  await page.waitForURL('**/dashboard**');
   await page.evaluate(t=>localStorage.setItem('bambodia-theme',t),theme);
   const manager=origin+'/dashboard/appearance/hero-background?theme='+theme;
   await page.goto(origin+'/dashboard/appearance');
   const row=page.locator('.data-table tbody tr[data-hb-appearance-row]');
   assert.equal(await row.count(),1);
   assert.equal(await row.locator('td').count(),4);
   assert.equal(await page.locator('.data-table tbody tr').count(),7); // UI.02 adds one footer setting.
   await row.getByRole('button',{name:'Actions for Homepage Hero Background'}).click();
   const action=row.getByRole('menuitem',{name:'Configure hero background'});
   await action.waitFor({state:'visible'});
   assert.equal(await action.getAttribute('href'),origin+'/dashboard/appearance/hero-background');
   await action.click();
   await page.waitForURL('**/appearance/hero-background');
   await page.goto(manager);
   assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
   const form=page.locator('[data-hb-form]'),preview=page.locator('[data-hb-preview]');
   const layout=await page.evaluate(()=>{
    const panel=document.querySelector('.hb-manager-grid'),select=document.querySelector('[data-hb-form] select[name=type]'),number=document.querySelector('[name=overlay_opacity]'),search=document.querySelector('[name=media_q]'),publication=document.querySelector('.hb-publication-body');
    const styled=el=>{const s=getComputedStyle(el);return parseFloat(s.borderTopWidth)>=1&&parseFloat(s.borderTopLeftRadius)>=8&&el.getBoundingClientRect().height>=40&&s.backgroundColor!=='rgba(0, 0, 0, 0)'};
    return {panel:parseFloat(getComputedStyle(panel).paddingLeft),publication:parseFloat(getComputedStyle(publication).paddingLeft),select:styled(select),number:styled(number),search:styled(search),overflow:document.querySelector('.hb-manager').scrollWidth>document.querySelector('.hb-manager').clientWidth+1};
   });
   assert.ok(layout.panel>=16&&layout.publication>=16);
   assert.ok(layout.select&&layout.number&&layout.search);
   assert.equal(layout.overflow,false);
   await form.locator('[name=type]').selectOption('preset');
   assert.equal(await form.locator('[name=preset] option').count(),8);
   for(const preset of ['champagne','royal','aurora','platinum','jade','rose','sky','sand']){
    await form.locator('[name=preset]').selectOption(preset);
    assert.match(await preview.evaluate(el=>el.style.getPropertyValue('--hb-base')),/^linear-gradient/);
   }
   await form.locator('[name=type]').selectOption('gradient');
   await form.locator('[name=color1]').fill(theme==='light'?'#d9af71':'#163044');
   await form.locator('[name=color2]').fill(theme==='light'?'#e4eefc':'#36506a');
   assert.equal(await page.locator('[data-hb-dirty]').isVisible(),true);
   assert.equal(await page.locator('[data-hb-go-live]').isEnabled(),true);
   await page.getByRole('button',{name:'Mobile preview',exact:true}).click();
   assert.equal(await preview.evaluate(el=>el.classList.contains('hb-mobile-preview')),true);
   await page.getByRole('button',{name:'Desktop preview',exact:true}).click();
   await page.screenshot({path:dir+'/'+name+'-'+theme+'-manager.png',fullPage:true});
   // Save a visibly distinct preset with one request and verify the active
   // frontend layer, not just an administrative success notification.
   const home=await context.newPage();await home.goto(origin+'/');
   const layer=home.locator('.hb-public.hb-'+theme);
   const prior=await layer.evaluate(el=>getComputedStyle(el).backgroundImage);
   const opposite=home.locator('.hb-public.hb-'+(theme==='dark'?'light':'dark'));
   const oppositeRevision=await opposite.getAttribute('data-hb-revision');
   await form.locator('[name=type]').selectOption('preset');
   const chosen=theme==='light'?'jade':'rose';
   await form.locator('[name=preset]').selectOption(chosen);
   await form.locator('[name=animate][type=checkbox]').check();
   const previewBackground=await preview.evaluate(el=>getComputedStyle(el).backgroundImage);
   await page.getByRole('button',{name:'Save Live',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();
   assert.equal(await layer.getAttribute('data-hb-preset'),chosen);
   assert.equal(await layer.getAttribute('data-hb-animate'),'1');
   assert.equal(await opposite.getAttribute('data-hb-revision'),oppositeRevision);
   assert.equal(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),previewBackground);
   assert.notEqual(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),prior);
   assert.equal(await layer.evaluate(el=>getComputedStyle(el,'::after').opacity),'0');
   assert.equal(await layer.evaluate(el=>getComputedStyle(el).animationName),'none');
   await home.emulateMedia({reducedMotion:'no-preference'});
   assert.equal(await layer.evaluate(el=>getComputedStyle(el).animationName),'hb-gradient');
   const position=await layer.evaluate(el=>getComputedStyle(el).backgroundPosition);
   await home.waitForTimeout(900);
   assert.notEqual(await layer.evaluate(el=>getComputedStyle(el).backgroundPosition),position);
   await home.screenshot({path:dir+'/'+name+'-'+theme+'-animated-preset.png',fullPage:true});
   await home.emulateMedia({reducedMotion:'reduce'});
   assert.equal(await layer.evaluate(el=>getComputedStyle(el).animationName),'none');
   // Effects are independent of the accepted palette and never intercept input.
   const gradientBefore=await layer.evaluate(el=>getComputedStyle(el).backgroundImage);
   const effectControl=form.locator('[name=effects_enabled]');
   assert.equal(await effectControl.inputValue(),'0');
   assert.equal(await layer.locator('[data-hb-effects-layer]').count(),0);
   await effectControl.selectOption('1');
   for(const style of ['ambient','digital','heritage']){
    await form.locator('[name=effect_style]').selectOption(style);
    assert.equal(await preview.locator('.hb-effect-'+style).isVisible(),true);
    await page.getByRole('button',{name:'Save Live',exact:true}).click();
    await page.waitForURL('**/appearance/hero-background?theme='+theme);
    await home.reload();
    const effect=layer.locator('.hb-effect-'+style);
    assert.equal(await effect.isVisible(),true);
    assert.equal(await layer.getAttribute('data-hb-effect-style'),style);
    assert.equal(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),gradientBefore);
    assert.equal(await opposite.getAttribute('data-hb-revision'),oppositeRevision);
    const accent=effect.locator(style==='ambient'?'.hb-orb-left':'.hb-edge-left');
    assert.equal(await accent.evaluate(el=>getComputedStyle(el).animationName),'none');
    await home.emulateMedia({reducedMotion:'no-preference'});
    assert.equal(await accent.evaluate(el=>getComputedStyle(el).animationName),style==='ambient'?'hb-accent-float':'hb-accent-breathe');
    assert.equal(await effect.evaluate(el=>getComputedStyle(el).pointerEvents),'none');
    await home.locator('.hero-search input').click();
    await home.screenshot({path:dir+'/'+name+'-'+theme+'-'+style+'.png',fullPage:true});
    await home.emulateMedia({reducedMotion:'reduce'});
   }
   await form.locator('[name=animate][type=checkbox]').uncheck();
   await page.getByRole('button',{name:'Save Live',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();await home.emulateMedia({reducedMotion:'no-preference'});
   assert.equal(await layer.locator('.hb-effect-heritage .hb-edge-left').evaluate(el=>getComputedStyle(el).animationName),'none');
   await home.emulateMedia({reducedMotion:'reduce'});
   await effectControl.selectOption('0');
   assert.equal(await preview.locator('[data-hb-effects-layer]').isVisible(),false);
   await page.getByRole('button',{name:'Save Live',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();
   assert.equal(await layer.locator('[data-hb-effects-layer]').count(),0);
   assert.equal(await layer.evaluate(el=>getComputedStyle(el).backgroundImage),gradientBefore);
   await form.locator('[name=type]').selectOption('image');
   await form.locator('[name=desktop_id]').selectOption({label:await form.locator('[name=desktop_id] option').nth(1).textContent()});
   assert.match(await preview.evaluate(el=>el.style.getPropertyValue('--hb-desktop')),/\/media\/[0-9]{9}\/preview/);
   await form.locator('[name=mobile_position]').selectOption('top');
   await form.locator('[name=animate][type=checkbox]').check();
   await form.locator('[name=confirm]').check();
   await page.getByRole('button',{name:'Save Live',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();
   assert.equal(await layer.getAttribute('data-hb-type'),'image');
   assert.equal(await home.locator('html').getAttribute('data-theme'),theme);
   assert.equal(await layer.isVisible(),true);
   assert.equal(await home.locator('.hb-public.hb-'+(theme==='dark'?'light':'dark')).isVisible(),false);
   const url=await layer.evaluate(el=>getComputedStyle(el,'::before').backgroundImage.match(/url\("?(.*?)"?\)/)?.[1]);
   assert.ok(url&&url.includes('/hero-background/'+theme+'/desktop/'));
   const response=await home.request.get(url);
   assert.equal(response.status(),200);assert.equal(response.headers()['content-type'],'image/webp');
   assert.equal(await layer.evaluate(el=>getComputedStyle(el,'::before').animationName),'none');
   assert.equal(await home.locator('.marketplace-home-hero h1').isVisible(),true);
   assert.equal(await home.locator('.hero-search').isVisible(),true);
   assert.ok(await home.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
   await home.screenshot({path:dir+'/'+name+'-'+theme+'-live.png',fullPage:true});
   await page.getByRole('button',{name:'Restore defaults',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();assert.equal(await layer.getAttribute('data-hb-type'),'image');
   await page.getByRole('button',{name:'Save Live',exact:true}).click();
   await page.waitForURL('**/appearance/hero-background?theme='+theme);
   await home.reload();assert.equal(await layer.getAttribute('data-hb-preset'),theme==='light'?'champagne':'royal');
   await home.screenshot({path:dir+'/'+name+'-'+theme+'-default.png',fullPage:true});await home.close();
   console.log('PASS: '+name+' '+theme+' eight presets, single Save Live, computed frontend palette, actual animation, optional decorative effects, WebP image, reduced motion, reset and homepage search');
  await context.close();
  }
 }
}finally{await browser.close();}
