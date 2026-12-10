import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
const origin=process.env.APP_URL;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.CAMPAIGN_UI03_ISOLATED!=='1'||origin!=='http://127.0.0.1:8098')throw Error('Isolated CI only');
const dir='ui03-campaign-evidence';await fs.mkdir(dir,{recursive:true});
const browser=await chromium.launch({headless:true});
try{
 for(const [device,viewport] of [['desktop',{width:1440,height:900}],['mobile',{width:390,height:844}]]){
  for(const theme of ['light','dark']){
   const engine=theme==='light'?'bambo':'plyr';
   const context=await browser.newContext({viewport,reducedMotion:'no-preference'});
   const guest=await browser.newContext({viewport,reducedMotion:'no-preference'});
   for(const c of [context,guest]){
    await c.addInitScript(t=>localStorage.setItem('bambodia-theme',t),theme);
    await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
   }
   try{
    const page=await context.newPage();await page.goto(origin+'/login');
    await page.locator('input[name=email]').fill('campaign-ui-'+device+'-'+theme+'@example.test');
    await page.locator('input[name=password]').fill('CampaignUiIsolated123!');
    await page.locator('form.auth-form button[type=submit]').click();await page.waitForURL('**/dashboard**');
    const home=await guest.newPage();
    const mediaRequests=[];home.on('request',r=>{if(r.url().includes('/homepage-campaign/video/'))mediaRequests.push(r.url())});
    await home.goto(origin+'/');
    const legacy=home.locator('#bambodia-advantage');assert.equal(await legacy.count(),1);assert.equal(await home.locator('#bambodia-join').count(),1);
    const footer=home.locator('.site-footer');
    const links=await footer.locator('a').evaluateAll(nodes=>nodes.map(x=>[x.href,x.getAttribute('aria-label'),x.querySelector('svg')?.outerHTML]));
    const hero=await home.locator('.hb-public.hb-'+theme).getAttribute('data-hb-revision');
    const privateUrl=origin+'/homepage-campaign/video/135677558';
    assert.equal((await guest.request.get(privateUrl)).status(),404);
    await page.goto(origin+'/dashboard/appearance');
    const row=page.locator('tr[data-hc-appearance-row]');assert.equal(await row.count(),1);
    await row.getByRole('button',{name:'Actions for Homepage Campaign'}).click();
    await row.getByRole('menuitem',{name:'Configure homepage campaign'}).click();
    await page.waitForURL('**/appearance/homepage-campaign');
    const form=page.locator('[data-hc-form]'),preview=page.locator('[data-hc-root]');
    const select=form.locator('[data-hc-slot]');
    assert.equal(await select.nth(0).inputValue(),'135677558');assert.equal(await select.nth(1).inputValue(),'229852800');
    await form.locator('[name=headline]').fill('Campaign '+device+' '+theme);
    assert.equal(await preview.locator('[data-hc-headline]').innerText(),'Campaign '+device+' '+theme);
    await page.getByRole('button',{name:'Dark preview',exact:true}).click();assert.equal(await page.locator('[data-hc-preview-frame]').getAttribute('data-hc-force-theme'),'dark');
    await page.getByRole('button',{name:'Mobile preview',exact:true}).click();assert.equal(await page.locator('[data-hc-preview-frame]').evaluate(el=>el.classList.contains('hc-mobile')),true);
    await page.getByRole('button',{name:'Desktop preview',exact:true}).click();
    await page.getByRole('button',{name:'Member preview',exact:true}).click();assert.equal(await preview.locator('[data-hc-primary]').innerText(),'My Account');
    await form.getByRole('button',{name:'Move video 1 down',exact:true}).click();assert.equal(await select.nth(0).inputValue(),'229852800');
    assert.equal(await preview.locator('[data-hc-track]').first().getAttribute('data-id'),'229852800');
    await form.getByRole('button',{name:'Move video 1 down',exact:true}).click();assert.equal(await select.nth(0).inputValue(),'135677558');
    await form.locator('[name=player]').selectOption(engine);
    await form.locator('[name=layout]').selectOption(theme==='light'?'split':'reverse');
    await home.reload();assert.equal(await legacy.count(),1);
    const save=async(enabled=true)=>{
      await form.locator('[name=enabled]').selectOption(enabled?'1':'0');
      if(enabled)await form.locator('[name=confirm]').check();
      await Promise.all([page.waitForNavigation(),form.getByRole('button',{name:'Save Live',exact:true}).click()]);
      assert.equal(await page.locator('.notice.error').count(),0);
      await home.reload();
    };
    await save();
    const root=home.locator('#bambodia-campaign'),video=root.locator('video'),shell=root.locator('[data-hc-player]'),tracks=root.locator('[data-hc-track]');
    assert.equal(await root.count(),1);assert.equal(await legacy.count(),0);assert.equal(await home.locator('#bambodia-join').count(),0);
    assert.equal(await root.getAttribute('data-hc-light'),'pearl');assert.equal(await root.getAttribute('data-hc-dark'),'midnight');
    assert.equal(await shell.getAttribute('data-hc-engine'),engine);
    assert.equal(await shell.getAttribute('data-configured-player'),engine==='plyr'?'plyr':null);
    assert.equal(await root.locator('[data-hc-playlist]').isVisible(),false);
    assert.equal(await root.locator('.hc-track').count(),0);
    assert.equal(await tracks.count(),2);assert.equal(await root.locator('[data-player-ad]').count(),0);
    assert.equal(await video.getAttribute('src'),null);assert.equal(mediaRequests.length,0);
    assert.equal(await video.evaluate(v=>v.muted),true);
    const waitPlaying=async(id)=>home.waitForFunction(id=>{const v=document.querySelector('#bambodia-campaign video');return v&&v.currentSrc.includes(id)&&!v.paused&&v.readyState>=2},id,{timeout:15000});
    await shell.scrollIntoViewIfNeeded();await waitPlaying('135677558');
    assert.equal(await tracks.first().getAttribute('data-selected'),'true');
    if(engine==='plyr'){
      await shell.locator('.plyr__controls').waitFor({state:'visible'});
      assert.equal(await root.locator('.hc-toolbar').isVisible(),false);
    }else{
      assert.equal(await video.evaluate(v=>v.controls),false);
      assert.equal(await root.locator('.hc-toolbar').isVisible(),true);
      assert.equal(await root.locator('[data-hc-toggle]').count(),1);
      await root.getByRole('button',{name:'Pause',exact:true}).click();
      assert.equal(await video.evaluate(v=>v.paused),true);
      await root.getByRole('button',{name:'Play',exact:true}).click();await waitPlaying('135677558');
      assert.equal(await root.locator('[data-hc-seek]').isEnabled(),true);
      await root.locator('[data-hc-seek]').evaluate(el=>{el.value='300';el.dispatchEvent(new Event('input',{bubbles:true}));});
      assert.ok(await video.evaluate(v=>v.currentTime>=v.duration*.25));
      await root.getByRole('button',{name:'Unmute',exact:true}).click();assert.equal(await video.evaluate(v=>v.muted),false);
      await root.getByRole('button',{name:'Mute',exact:true}).click();assert.equal(await video.evaluate(v=>v.muted),true);
    }
    const response=await guest.request.get(privateUrl,{headers:{Range:'bytes=0-1023'}});
    assert.equal(response.status(),206);assert.match(response.headers()['content-range'],/^bytes 0-1023\//);
    assert.match(response.headers()['cache-control'],/no-store/);
    await video.evaluate(v=>{v.currentTime=Math.max(0,v.duration-.3)});await waitPlaying('229852800');
    assert.equal(await tracks.nth(1).getAttribute('data-selected'),'true');
    assert.equal(await video.evaluate(v=>v.muted),true);
    await video.evaluate(v=>{v.currentTime=Math.max(0,v.duration-.3)});await waitPlaying('135677558');
    if(engine==='bambo'){
      await root.getByRole('button',{name:'Next video',exact:true}).click();await waitPlaying('229852800');
      await root.getByRole('button',{name:'Previous video',exact:true}).click();await waitPlaying('135677558');
      await root.locator('[data-hc-speed]').selectOption('1.5');assert.equal(await video.evaluate(v=>v.playbackRate),1.5);
    }
    await video.evaluate(v=>{v.muted=false;v.volume=.4});
    if(engine==='bambo')await root.getByRole('button',{name:'Next video',exact:true}).click();
    else await video.evaluate(v=>{v.currentTime=Math.max(0,v.duration-.3)});
    await waitPlaying('229852800');
    assert.equal(await video.evaluate(v=>v.muted),false);
    assert.ok(Math.abs(await video.evaluate(v=>v.volume)-.4)<.05);
    if(engine==='bambo')assert.equal(await video.evaluate(v=>v.playbackRate),1.5);
    await home.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
    await home.waitForFunction(()=>document.querySelector('#bambodia-campaign video').paused);
    await shell.scrollIntoViewIfNeeded();await waitPlaying('229852800');
    await video.evaluate(v=>v.pause());await home.evaluate(()=>window.scrollTo({top:0,behavior:'instant'}));
    await shell.scrollIntoViewIfNeeded();await home.waitForTimeout(500);assert.equal(await video.evaluate(v=>v.paused),true);
    await home.emulateMedia({reducedMotion:'reduce'});await home.reload();await shell.scrollIntoViewIfNeeded();await home.waitForTimeout(400);
    assert.equal(await video.getAttribute('src'),null);
    await root.getByRole('button',{name:'Play campaign',exact:true}).click();await waitPlaying('135677558');
    await video.evaluate(v=>v.pause());
    assert.equal(await root.locator('a.hc-primary').getAttribute('href'),origin+'/register');
    assert.equal(await root.locator('a.hc-secondary').getAttribute('href'),origin+'/login');
    assert.deepEqual(await footer.locator('a').evaluateAll(nodes=>nodes.map(x=>[x.href,x.getAttribute('aria-label'),x.querySelector('svg')?.outerHTML])),links);
    assert.equal(await home.locator('.hb-public.hb-'+theme).getAttribute('data-hb-revision'),hero);
    assert.ok(await home.evaluate(()=>document.documentElement.scrollWidth<=innerWidth+1));
    await home.screenshot({path:dir+'/'+device+'-'+theme+'-campaign.png'});
    const member=await context.newPage();await member.goto(origin+'/');
    assert.equal(await member.locator('#bambodia-campaign a.hc-primary').getAttribute('href'),origin+'/account');
    assert.equal(await member.locator('#bambodia-campaign a.hc-secondary').getAttribute('href'),origin+'/jobs');await member.close();
    await form.locator('input[type=checkbox][name=autoplay]').uncheck();
    await form.locator('input[type=checkbox][name=continuous]').uncheck();
    await form.locator('input[type=checkbox][name=repeat]').uncheck();
    await save();
    await home.emulateMedia({reducedMotion:'no-preference'});await shell.scrollIntoViewIfNeeded();await home.waitForTimeout(400);assert.equal(await video.getAttribute('src'),null);
    await root.getByRole('button',{name:'Play campaign',exact:true}).click();await waitPlaying('135677558');
    await video.evaluate(v=>{v.currentTime=Math.max(0,v.duration-.2)});
    await home.waitForFunction(()=>document.querySelector('#bambodia-campaign video').ended);
    assert.match(await video.evaluate(v=>v.currentSrc),/135677558/);
    await page.getByRole('button',{name:'Restore defaults',exact:true}).click();await page.waitForURL('**/appearance/homepage-campaign');
    await home.reload();assert.equal(await root.getAttribute('data-hc-autoplay'),'0');
    assert.equal(await form.locator('input[type=checkbox][name=autoplay]').isChecked(),true);
    await save(false);
    assert.equal(await root.count(),0);assert.equal(await legacy.count(),1);assert.equal(await home.locator('#bambodia-join').count(),1);
    assert.equal((await guest.request.get(privateUrl)).status(),404);
    await page.getByRole('button',{name:'Restore defaults',exact:true}).click();await page.waitForURL('**/appearance/homepage-campaign');
    console.log('PASS: '+device+' '+theme+' '+engine+' actual playlist, mute, pause, repeat, manual playback, routes, legacy fallback');
   }finally{await guest.close();await context.close();}
  }
 }
}finally{await browser.close();}
