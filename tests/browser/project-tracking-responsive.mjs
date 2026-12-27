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
  ['desktop',{width:1440,height:960}], ['compact-desktop',{width:1024,height:900}], ['tablet',{width:768,height:1024}], ['mobile',{width:390,height:844}],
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
async function inspectCompactHeader(page,label) {
  await page.locator('body.workspace-compact-search-ready').waitFor();
  const toggle=page.locator('[data-workspace-search-toggle]');
  const input=page.locator('[data-workspace-search]');
  const results=page.locator('[data-workspace-search-results]');
  const close=page.locator('[data-workspace-search-close]');
  const geometry=await page.evaluate(()=>{
    const bar=document.querySelector('.workspace-topbar').getBoundingClientRect();
    const actions=document.querySelector('.workspace-top-actions').getBoundingClientRect();
    const trigger=document.querySelector('.workspace-mobile-trigger')?.getBoundingClientRect();
    const controls=[...document.querySelectorAll('.workspace-top-actions > :is(button,a,details)')];
    return {allControlsVisible:controls.every(el=>el.getClientRects().length>0),height:bar.height,width:document.documentElement.clientWidth,actionsLeft:actions.left,actionsRight:actions.right,
      triggerOverlap:trigger&&trigger.width&&trigger.top<bar.bottom&&trigger.right>actions.left+2,
      controls:controls.map(el=>{const r=el.getBoundingClientRect();return {left:r.left,right:r.right,top:r.top,bottom:r.bottom};}),
      barTop:bar.top,barBottom:bar.bottom};
  });
  if(geometry.width>850) {
    assert.ok(await input.isVisible(),label+' desktop search field');
    assert.equal(await toggle.isVisible(),false,label+' desktop search icon hidden');
  } else {
    assert.ok(await toggle.isVisible(),label+' compact search icon');
    assert.equal(await input.isVisible(),false,label+' no permanent search row');
    assert.ok(geometry.allControlsVisible && geometry.height<=65 && geometry.actionsLeft>=-2 && geometry.actionsRight<=geometry.width+2 && !geometry.triggerOverlap,label+' compact header '+JSON.stringify(geometry));
    assert.ok(geometry.controls.every((r,i)=>r.top>=geometry.barTop-2&&r.bottom<=geometry.barBottom+2&&(!i||r.left>=geometry.controls[i-1].right-2)),label+' all controls in one row');
    const before=geometry.height;
    await toggle.click();
    assert.equal(await toggle.getAttribute('aria-expanded'),'true');
    assert.ok(await input.isVisible() && await results.isVisible(),label+' search opens results');
    assert.ok(await input.evaluate(el=>document.activeElement===el),label+' autofocus');
    assert.equal(await page.locator('.workspace-topbar').evaluate(el=>el.getBoundingClientRect().height),before,label+' popup does not expand header');
    const source=await page.locator('#workspace-navigation a.workspace-nav-link').evaluateAll(links=>links.map(link=>({href:link.href,label:link.textContent.trim(),display:link.querySelector('.workspace-nav-text')?.textContent.trim()||link.textContent.trim()})));
    assert.ok(source.length>0,label+' authorized menu');
    const resultLinks=results.locator('a');
    assert.deepEqual(await resultLinks.evaluateAll(links=>links.map(link=>link.href)),source.map(link=>link.href),label+' results restricted to existing role navigation');
    const query=source[0].display;
    await input.fill(query);
    assert.deepEqual(await resultLinks.evaluateAll(links=>links.map(link=>link.href)),source.filter(link=>link.label.toLocaleLowerCase().includes(query.toLocaleLowerCase())).map(link=>link.href),label+' filtered search');
    await input.fill('nonexistent-qa-menu-zzzz');
    assert.equal(await resultLinks.count(),0,label+' no-match state');
    await page.keyboard.press('Escape');
    assert.equal(await toggle.getAttribute('aria-expanded'),'false',label+' Escape closes');
    assert.equal(await input.isVisible(),false);
    assert.equal(await input.inputValue(),'');
    assert.ok(await toggle.evaluate(el=>document.activeElement===el),label+' focus restored');
    assert.equal(await page.locator('#workspace-navigation a.workspace-nav-link[hidden]').count(),0,label+' sidebar reset');
    await toggle.click();
    await close.click();
    assert.equal(await toggle.getAttribute('aria-expanded'),'false',label+' close button');
    await toggle.click();
    await page.mouse.click(1,1);
    assert.equal(await toggle.getAttribute('aria-expanded'),'false',label+' outside click');
  }
  console.log('PASS compact workspace header '+label);
}
async function inspect(page,layout,selector,label) {
  const root = page.locator(selector);
  await root.waitFor();
  assert.equal(await page.locator('body').getAttribute('data-workspace'),layout,label);
  const geometry = await root.evaluate(el => {
    const r=el.getBoundingClientRect(), w=document.documentElement.clientWidth;
    const visiblePanels=[...el.querySelectorAll('.tracking-panel,.tracking-admin-card,.v3-surface,.v3-metric,.v3-project-card')].filter(x=>x.getClientRects().length>0 && !x.closest('.tracking-project-board'));
    return {left:r.left,right:r.right,width:w,documentWidth:document.documentElement.scrollWidth,
      panels:visiblePanels.every(p=>{const b=p.getBoundingClientRect();return b.left>=-2&&b.right<=w+2&&b.width>0;})};
  });
  assert.ok(geometry.left>=-2 && geometry.right<=geometry.width+2 && geometry.documentWidth<=geometry.width+2 && geometry.panels,
    label+' overflows the viewport: '+JSON.stringify(geometry));
  if (geometry.width<=850) {
    const trigger=await page.locator('.workspace-mobile-trigger').evaluate(el=>{
      const r=el.getBoundingClientRect(), bar=document.querySelector('.workspace-topbar').getBoundingClientRect();
      const search=document.querySelector('.workspace-menu-search');
      const actions=document.querySelector('.workspace-top-actions').getBoundingClientRect();
      return {visible:r.width>=40 && r.height>=40,top:r.top,bottom:r.bottom,right:r.right,
        aboveContent:r.bottom<=bar.bottom+2,searchHidden:search.getClientRects().length===0,beforeActions:r.right<=actions.left+2};
    });
    assert.ok(trigger.visible&&trigger.aboveContent&&trigger.searchHidden&&trigger.beforeActions,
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
          assert.equal(await page.locator(selector).evaluate(el=>[...el.querySelectorAll('[aria-label], [title]')].some(node=>/^(tracking_v3\.)/.test(node.getAttribute('aria-label')||'')||/^(tracking_v3\.)/.test(node.getAttribute('title')||''))),false,label+' translated labels');
          if (admin && name==='portfolio') {
            assert.equal(await page.locator('.v3-view-toggle a[aria-label="Calendar"]').count(),1,label+' calendar label');
            if(device==='compact-desktop') assert.equal(await page.locator('.v3-metrics').evaluate(el=>getComputedStyle(el).gridTemplateColumns.split(' ').length),2,label+' metric columns');
          }
          assert.equal(await page.locator(selector).evaluate(el=>[...el.querySelectorAll('.v3-view-toggle a svg, .v3-tabs a svg, .v3-quick-grid a svg, .v3-attention-row svg')].some(svg=>svg.children.length===1 && svg.firstElementChild.tagName.toLowerCase()==='circle')),false,label+' distinct icons');
          await inspect(page,layout,selector,label);
          if(name==='detail') {
            await page.locator('.v3-enhanced').waitFor();
            const tabs=page.locator('[data-v3-tab]');
            const sectionToggle=page.locator('[data-section-toggle]');
            assert.equal(await page.locator('[data-v3-tabs]').getAttribute('aria-orientation'),'vertical');
            const chooseSection=async tab=>{if(await sectionToggle.isVisible() && await sectionToggle.getAttribute('aria-expanded')==='false')await sectionToggle.click();await tab.click();};
            for(let i=0;i<await tabs.count();i++){
              const tab=tabs.nth(i), hash=await tab.getAttribute('href');
              await chooseSection(tab);
              assert.equal(await tab.getAttribute('aria-selected'),'true');
              assert.ok(await page.locator(hash).isVisible(),label+' '+hash);
              assert.equal(await page.locator('[data-v3-panel]:visible').count(),1);
              await inspect(page,layout,selector,label+' '+hash);
            }
            await chooseSection(tabs.first());
            if(!admin){
              await page.locator('.v3-chat-launcher').click();
              const chat=page.locator('[data-v3-chat]');
              assert.ok(await chat.isVisible());
              const bounds=await chat.boundingBox();
              assert.ok(bounds.x>=-2&&bounds.y>=-2&&bounds.x+bounds.width<=viewport.width+2&&bounds.y+bounds.height<=viewport.height+2,label+' chat '+JSON.stringify(bounds));
              assert.ok(await chat.locator('[data-chat-thread]').isVisible());
              assert.equal(await chat.locator('.ticket-editor-toolbar').isVisible(),false,label+' compact composer');
              await chat.locator('[data-chat-format]').click();
              assert.ok(await chat.locator('.ticket-editor-toolbar').isVisible());
              await chat.locator('[data-chat-format]').click();
              if(viewport.width>640){
                const before=await chat.boundingBox();
                const drag=await chat.locator('[data-chat-drag]').boundingBox();
                await page.mouse.move(drag.x+20,drag.y+15);await page.mouse.down();
                await page.mouse.move(drag.x-40,drag.y-20,{steps:4});await page.mouse.up();
                const moved=await chat.boundingBox();
                assert.ok(moved.x<before.x-15,label+' movable window');
                const resize=await chat.locator('[data-chat-resize]').boundingBox();
                await page.mouse.move(resize.x+8,resize.y+8);await page.mouse.down();
                await page.mouse.move(resize.x+48,resize.y+28,{steps:4});await page.mouse.up();
                assert.ok((await chat.boundingBox()).width>moved.width,label+' resizable window');
                await chat.locator('[data-chat-minimize]').click();
                assert.ok((await chat.boundingBox()).height<100,label+' minimized');
                await chat.locator('[data-chat-minimize]').click();
                await chat.locator('[data-chat-maximize]').click();
                assert.ok((await chat.boundingBox()).width>moved.width,label+' maximized');
                await chat.locator('[data-chat-maximize]').click();
              }
              if(role!=='staff') await page.screenshot({path:output+'/project-chat-'+label+'.png'});
              await chat.locator('[data-v3-chat-close]').click();
              assert.ok(!(await chat.isVisible()));
            }
          }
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
      await visit(page,detail+'#tracking-conversation');
      const chat=page.locator('[data-v3-chat]');
      await chat.waitFor();
      const surface=chat.locator('[data-ticket-surface]');
      const message='Browser QA private update from '+role;
      await surface.fill(message);
      await chat.locator('[data-chat-submit]').click();
      const item=chat.locator('[data-message-id]').filter({has:page.locator('.tracking-chat-content').filter({hasText:message})});
      await item.waitFor();
      await item.locator('[data-chat-edit]').click();
      await chat.locator('[data-chat-edit-banner]').waitFor();
      const revised='Browser QA revised update from '+role;
      await surface.fill(revised);
      await chat.locator('[data-chat-submit]').click();
      const edited=chat.locator('[data-message-id]').filter({has:page.locator('.tracking-chat-content').filter({hasText:revised})});
      await edited.waitFor();
      if(role==='creator'){
        const customer=chat.locator('[data-message-id]').filter({has:page.locator('.tracking-chat-content').filter({hasText:'Browser QA revised update from customer'})});
        assert.equal(await customer.locator('[data-chat-edit]').count(),0);
        page.once('dialog',d=>d.accept());
        const editedId=await edited.getAttribute('data-message-id');
        await edited.locator('[data-chat-withdraw]').click();
        await chat.locator('[data-message-id="'+editedId+'"] .tracking-v3-withdrawn').waitFor();
      }
      // Desktop: create a topic, keep General open, send a message and reopen the independent window.
      await page.setViewportSize(dimensions[0][1]);
      // Reload the current deep link: a same-document hash navigation has no HTTP response.
      assert.equal((await page.reload({waitUntil:'domcontentloaded'}))?.status(),200);
      assert.equal(new URL(page.url()).hash,'#tracking-conversation');
      const general=page.locator('#tracking-conversation');
      // Regression: a desktop-positioned chat closed during a tablet viewport transition
      // must reopen within the new viewport without requiring a page refresh.
      const desktopBounds=await general.boundingBox();
      assert.ok(desktopBounds.x>dimensions[2][1].width,'desktop fixture is positioned beyond tablet width');
      await general.locator('[data-v3-chat-close]').click();
      await page.setViewportSize(dimensions[2][1]);
      await page.locator('.v3-chat-launcher').click();
      const tabletBounds=await general.boundingBox();
      assert.ok(tabletBounds.x>=0&&tabletBounds.y>=0&&tabletBounds.x+tabletBounds.width<=dimensions[2][1].width+2&&tabletBounds.y+tabletBounds.height<=dimensions[2][1].height+2,'hidden desktop chat reopens inside tablet viewport: '+JSON.stringify(tabletBounds));
      await general.locator('[data-chat-format]').click();
      assert.ok(await general.locator('.ticket-editor-toolbar').isVisible());
      await general.locator('[data-chat-format]').click();
      await general.locator('[data-v3-chat-close]').click();
      await page.setViewportSize(dimensions[0][1]);
      await page.locator('.v3-chat-launcher').click();
      console.log('PASS '+role+' closed-window viewport transition');
      await general.locator('[data-chat-directory-toggle]').click();
      const directory=page.locator('[data-chat-directory]');
      await directory.locator('[data-open-topic="0"]').waitFor();
      const newTopic=directory.locator('[data-new-topic]');
      await newTopic.locator('input').fill('QA '+role+' design');
      await newTopic.locator('button[type=submit]').click();
      const topic=page.locator('[data-v3-chat][data-chat-topic]:not([data-chat-topic="0"])');
      await topic.waitFor();
      assert.ok(await general.isVisible(),'General stays open');
      assert.equal(await topic.getAttribute('data-chat-ready'),'true','Dynamic chat controller initialized');
      assert.equal(await topic.locator('[data-ticket-editor]').getAttribute('data-tracking-editor-ready'),'true','Dynamic editor initialized');
      const topicText='Topic-only '+role+' message';
      await topic.locator('[data-ticket-surface]').fill(topicText);
      assert.ok((await topic.locator('[data-ticket-message]').inputValue()).includes(topicText),'Named composer synchronizes the hidden message');
      const sent=page.waitForResponse(r=>r.request().method()==='POST'&&new URL(r.url()).pathname===detail+'/conversation',{timeout:15000});
      await topic.locator('[data-chat-submit]').click();
      let response;
      try { response=await sent; }
      catch(error){throw new Error('Named conversation submit did not reach the server: '+await topic.locator('[data-chat-error]').textContent(),{cause:error});}
      const payload=await response.json().catch(()=>({}));
      assert.equal(response.status(),201,'Named message response: '+JSON.stringify({message:typeof payload.message==='string'&&response.status()!==201?payload.message:null,errors:payload.errors}));
      assert.ok(payload.message?.includes(topicText),'Named message response contains submitted content');
      await topic.locator('.tracking-chat-content').filter({hasText:topicText}).waitFor();
      console.log('PASS '+role+' named conversation send and isolation');
      assert.equal(await general.locator('.tracking-chat-content').filter({hasText:'Topic-only '+role+' message'}).count(),0);
      await topic.locator('[data-v3-chat-close]').click();
      assert.ok(!(await topic.isVisible()));
      await general.locator('[data-chat-directory-toggle]').click();
      await directory.locator('[data-open-topic]').filter({hasText:'QA '+role+' design'}).click();
      assert.ok(await topic.isVisible(),'Topic reopens');
      // Narrow phone: only one visible window at a time, directory still available.
      await page.setViewportSize(dimensions.at(-1)[1]);
      await general.waitFor({state:'hidden'});
      assert.equal(await page.locator('[data-v3-chat]:visible').count(),1);
      await topic.locator('[data-chat-directory-toggle]').click();
      await directory.locator('[data-open-topic="0"]').click();
      assert.ok(await general.isVisible());assert.ok(!(await topic.isVisible()));
    } else {
      for(const view of ['grid','list','board','timeline','calendar','reports']){
        await visit(page,index+'?layout='+view);
        await inspect(page,layout,selector,role+' mobile dark '+view);
      }
      await visit(page,detail);
      assert.equal(await page.locator('#admin-notifications form').count(),1);
      assert.equal(await page.locator('#admin-tasks form').count(),7);
      await page.locator('[data-section-toggle]').click();
      await page.locator('[data-v3-tab][href="#admin-tasks"]').click();
      await page.locator('#admin-tasks > details > summary').click();
      assert.ok(await page.locator('#admin-tasks > details[open] input[name="title"]').isVisible());
      await inspect(page,layout,selector,role+' mobile admin open create-task form');
      await page.keyboard.press('Escape');
      await page.locator('[data-section-toggle]').click();
      await page.locator('[data-v3-tab][href="#admin-resources"]').click();
      await page.locator('#admin-resources > details > summary').click();
      assert.ok(await page.locator('#admin-resources > details[open] input[name="title"]').isVisible());
      await inspect(page,layout,selector,role+' mobile admin open create-resource form');
    }
    // General UI audit on the same isolated accounts. No production writes.
    const auditRoutes = ({
      admin: ['/dashboard/product-manager'],
      staff: ['/dashboard/support-center'],
      creator: ['/studio/listings', '/builder?type=product', '/builder?type=project', '/builder?type=service', '/builder?type=freelance'],
      customer: ['/account', '/builder?type=job', '/', '/search?type=product', '/jobs', '/creators'],
    })[role];
    const auditDimensions = [dimensions[0], dimensions[2], dimensions[3], ['narrow-phone', {width:320,height:700}]];
    for (const [device,viewport] of auditDimensions) {
      await page.setViewportSize(viewport);
      for (const theme of ['light','dark']) {
        await page.evaluate(value=>localStorage.setItem('bambodia-theme',value),theme);
        for (const path of auditRoutes) {
          await visit(page,path);
          const label=[role,device,theme,path].join(' ');
          assert.equal(await page.locator('html').getAttribute('data-theme'),theme,label);
          const geometry=await page.evaluate(()=>{
            const w=document.documentElement.clientWidth;
            const filters=[...document.querySelectorAll('.workspace-body #workspace-content form.table-search')].filter(form=>form.getClientRects().length);
            const clipped=[];
            for (const form of filters) {
              const bounds=form.getBoundingClientRect();
              for (const control of form.querySelectorAll('input:not([type="hidden"]), select, button, a.btn')) {
                const r=control.getBoundingClientRect();
                if (r.width>0 && r.height>0 && (r.left<bounds.left-2 || r.right>bounds.right+2 || r.right>w+2)) clipped.push(control.getAttribute('aria-label')||control.textContent.trim()||control.name);
              }
            }
            return {viewport:w,documentWidth:document.documentElement.scrollWidth,filters:filters.length,clipped};
          });
          assert.ok(geometry.documentWidth<=geometry.viewport+2,label+' document overflow '+JSON.stringify(geometry));
          if(viewport.width<=850) assert.deepEqual(geometry.clipped,[],label+' inaccessible filter controls');
          if(path===auditRoutes[0]) await inspectCompactHeader(page,label);
          if(role==='admin' && path==='/dashboard/product-manager') assert.ok(geometry.filters>0,label+' expected filter regression fixture');
          if(path.startsWith('/builder')) {
            assert.ok(await page.locator('[data-builder-studio]').isVisible(),label+' builder rendered');
          }
          console.log('PASS responsive audit '+label);
        }
      }
    }
    // Tracking pages retain their upper-left navigation trigger even at 320px.
    await page.setViewportSize({width:320,height:700});
    for (const theme of ['light','dark']) {
      await page.evaluate(value=>localStorage.setItem('bambodia-theme',value),theme);
      await visit(page,index);
      await inspectCompactHeader(page,role+' narrow tracking '+theme);
    }
    await page.close();
  }
  // Developer Workspace is restricted to super-admin; use an isolated fixture.
  const developer=await browser.newPage({viewport:dimensions[0][1]});
  await visit(developer,'/login');
  const auth=developer.locator('form.auth-form');
  await auth.locator('input[name="email"]').fill('tracking.qa.developer@example.test');
  await auth.locator('input[name="password"]').fill('BrowserTrackingOnly123!');
  await auth.locator('button[type="submit"]').click();
  await developer.waitForURL(url=>url.pathname!=='/login');
  for (const [device,viewport] of [dimensions[0],dimensions[2],dimensions[3],['narrow-phone',{width:320,height:700}]]) {
    await developer.setViewportSize(viewport);
    for (const theme of ['light','dark']) {
      await developer.evaluate(value=>localStorage.setItem('bambodia-theme',value),theme);
      await visit(developer,'/developer');
      assert.equal(await developer.locator('body').getAttribute('data-workspace'),'developer');
      assert.equal(await developer.locator('html').getAttribute('data-theme'),theme);
      await inspectCompactHeader(developer,['developer',device,theme].join(' '));
    }
  }
  await developer.close();
} finally { await browser.close(); }
