import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import {createHash} from 'node:crypto';
import {execFileSync} from 'node:child_process';
import {chromium,firefox,webkit} from 'playwright';
const origin='http://127.0.0.1:8098';
assert.equal(process.env.GITHUB_ACTIONS,'true');
assert.equal(process.env.INVOICE_BROWSER_ISOLATED,'1');
assert.equal(process.env.BASE_URL,origin);
const engine=process.env.INVOICE_ENGINE,device=process.env.INVOICE_VIEWPORT;
const browsers={chromium,firefox,webkit};
const sizes={desktop:{width:1440,height:900},tablet:{width:820,height:1180},mobile:{width:390,height:844}};
assert.ok(browsers[engine] && sizes[device]);
const fixture=JSON.parse(await fs.readFile('storage/framework/native-issuance-browser.json','utf8'));
const dir='invoice-browser-evidence/issuance';
await fs.mkdir(dir,{recursive:true});
const evidence={commit:process.env.GITHUB_SHA,engine,device,viewport:sizes[device],checks:[],screenshots:[],blockedExternalRequests:0,result:'FAIL'};
const record=name=>{evidence.checks.push(name);console.log('PASS '+name);};
function verifyFixture(action,markers,args=[]){
 const output=execFileSync('php',['tests/browser/native-invoice-issuance-fixture.php',action,...args],{encoding:'utf8'});
 process.stdout.write(output);
 const lines=output.split(/\r?\n/);
 for(const marker of markers)assert.equal(lines.filter(line=>line===marker+'=PASS').length,1,'Missing explicit fixture success: '+marker);
}
let browser;
const monitored=new Map();
async function newPage(){
 const context=await browser.newContext({viewport:sizes[device],deviceScaleFactor:1,colorScheme:'light',hasTouch:device!=='desktop',serviceWorkers:'block',reducedMotion:'reduce'});
 await context.addInitScript(()=>{if(!localStorage.getItem('bambodia-theme'))localStorage.setItem('bambodia-theme','light');});
 await context.route('**/*',route=>{
  const url=new URL(route.request().url());
  if(url.origin===origin||['data:','blob:','about:'].includes(url.protocol))return route.continue();
  evidence.blockedExternalRequests++;return route.abort();
 });
 const page=await context.newPage();page.setDefaultTimeout(15000);
 const errors=[];monitored.set(page,errors);
 page.on('pageerror',e=>errors.push('pageerror: '+e.message));
 page.on('console',m=>{if(m.type()==='error'&&!/^(net::ERR_FAILED|Failed to load resource|Load failed|NS_ERROR_FAILURE)/.test(m.text()))errors.push('console: '+m.text());});
 page.on('response',r=>{if(new URL(r.url()).origin===origin&&r.status()>=400&&r.request().resourceType()!=='document')errors.push('local HTTP '+r.status()+' '+new URL(r.url()).pathname);});
 return page;
}
async function visit(page,path,status=200){
 const u=new URL(path,origin);assert.equal(u.origin,origin);
 const r=await page.goto(u.href,{waitUntil:'load'});assert.equal(r.status(),status,path);return r;
}
async function login(role){
 const page=await newPage();await visit(page,'/login');
 const form=page.locator('form.auth-form').first();
 await form.locator('input[name="email"]').fill('invoice-browser.'+role+'@example.test');
 await form.locator('input[name="password"]').fill('InvoiceBrowserOnly123!');
 await Promise.all([page.waitForURL(u=>u.pathname!=='/login'),form.locator('button[type="submit"]').click()]);
 return page;
}
async function submit(page,button,path){
 const [response]=await Promise.all([page.waitForNavigation({waitUntil:'load'}),button.click()]);
 assert.ok(response,'Missing navigation response');
 assert.equal(response.status(),200,'Unexpected navigation HTTP '+response.status()+' at '+new URL(page.url()).pathname);
 assert.match(new URL(page.url()).pathname,path);
}
async function capture(page,name){
 const url=page.url(),panel=page.locator('.invoice-workspace').first(),palettes={};
 for(const theme of ['light','dark']){
  await page.evaluate(theme=>localStorage.setItem('bambodia-theme',theme),theme);
  const response=await page.reload({waitUntil:'load'});assert.equal(response.status(),200);assert.equal(page.url(),url);
  await panel.waitFor({state:'visible'});assert.equal(await page.locator('html').getAttribute('data-theme'),theme);
  assert.match(response.headers()['cache-control']??'',/no-store/);assert.match(response.headers()['x-robots-tag']??'',/noindex/);
  const layout=await panel.evaluate(el=>{
   const r=el.getBoundingClientRect(),root=document.documentElement;
   const controls=[...el.querySelectorAll('.invoice-form input:not([type=hidden]),.invoice-form button,.invoice-actions a')].filter(n=>n.getClientRects().length).map(n=>n.getBoundingClientRect());
   const style=getComputedStyle(el.querySelector('.panel'));
   const empty=el.querySelector('.invoice-empty'),emptyRect=empty?.getBoundingClientRect();
   const lineTables=[...el.querySelectorAll('.invoice-panel .table-scroll')];
   return {width:root.clientWidth,scroll:root.scrollWidth,left:r.left,right:r.right,fit:controls.every(b=>b.width>0&&b.left>=-3&&b.right<=root.clientWidth+3),palette:[style.backgroundColor,style.color],emptyFits:!emptyRect||(emptyRect.left>=-3&&emptyRect.right<=root.clientWidth+3),lineTablesFit:lineTables.every(t=>t.scrollWidth<=t.clientWidth+2)};
  });
  assert.ok(layout.scroll<=layout.width+4&&layout.left>=-3&&layout.right<=layout.width+3&&layout.fit&&layout.emptyFits&&layout.lineTablesFit,JSON.stringify(layout));
  palettes[theme]=layout.palette;
  const file=name+'-'+theme+'.png';await page.screenshot({path:dir+'/'+file,fullPage:true,animations:'disabled',timeout:15000});evidence.screenshots.push(file);
  const discardHeading=page.getByRole('heading',{name:'Discard private draft',exact:true});
  if(await discardHeading.count()){
   await discardHeading.scrollIntoViewIfNeeded();
   const bottom=name+'-'+theme+'-discard-section.png';
   await page.screenshot({path:dir+'/'+bottom,animations:'disabled',timeout:15000});evidence.screenshots.push(bottom);
  }
  assert.deepEqual(monitored.get(page),[],name+' browser errors');
 }
 assert.notDeepEqual(palettes.light,palettes.dark,name+' theme palette');
 record(name+' both themes, responsive layout and private headers');
}
async function noLeak(page,path){
 const response=await visit(page,path,404);assert.ok(!(await response.text()).includes('Synthetic sealed invoice item'));
}
try{
 browser=await browsers[engine].launch({headless:true});
 const seller=await login('seller'),buyer=await login('buyer'),outsider=await login('outsider'),admin=await login('admin');
 verifyFixture('baseline',['ISSUANCE_POST_LOGIN_BASELINE']);
 const draft='/studio/invoices/'+fixture.id,review=draft+'/issue-review',account='/account/invoices/'+fixture.id;
 await visit(buyer,'/account/invoices');await buyer.getByText('No invoices found.',{exact:true}).waitFor();
 await noLeak(buyer,account);await noLeak(outsider,review);await noLeak(admin,review);
 await visit(seller,draft);await seller.getByRole('link',{name:'Review issuance'}).waitFor();
 await submit(seller,seller.getByRole('link',{name:'Review issuance'}),/\/issue-review$/);
 await seller.getByRole('heading',{name:'Review invoice issuance',exact:true}).waitFor();
 await seller.getByText('Total: USD 45.00',{exact:true}).waitFor();
 await seller.getByText(fixture.buyer,{exact:true}).last().waitFor();
 await capture(seller,'01-issue-review');
 const form=seller.locator('form.invoice-issue-form'),checkbox=form.locator('input[name="confirm"]');
 assert.equal(await checkbox.isChecked(),false);assert.equal(await checkbox.evaluate(e=>e.required),true);
 await form.getByRole('button',{name:'Issue invoice',exact:true}).click();
 assert.equal(await checkbox.evaluate(e=>e.validity.valueMissing),true);
 assert.equal(new URL(seller.url()).pathname,review);
 await checkbox.check();await submit(seller,form.getByRole('button',{name:'Issue invoice',exact:true}),/\/studio\/invoices\/[a-f0-9-]{36}$/);
 const heading=seller.locator('.invoice-workspace h1');const number=await heading.innerText();
 assert.match(number,/^inv-[1-9][0-9]{9}$/);
 await seller.getByText('SEALED DOCUMENT — NOT A TAX INVOICE',{exact:true}).waitFor();
 assert.equal(await seller.locator('form.invoice-form').count(),1);
 await capture(seller,'02-issued-seller');
 await visit(buyer,'/account/invoices');await buyer.locator('.invoice-document-number').getByText(number,{exact:true}).waitFor();
 await capture(buyer,'03-issued-recipient-list');
 await visit(buyer,account);await buyer.getByRole('heading',{name:number,exact:true}).waitFor();
 await buyer.getByRole('heading',{name:'Current order payment state'}).waitFor();
 await buyer.getByText('Total: USD 45.00',{exact:true}).waitFor();
 assert.equal(await buyer.locator('form.invoice-form').count(),0);
 await capture(buyer,'04-issued-recipient');
 await noLeak(outsider,account);await noLeak(admin,draft);
 record('Native issuance, random number, explicit confirmation and participant visibility');
 verifyFixture('verify',['BROWSER_ISSUANCE_ATOMIC','BROWSER_COMMERCE_UNCHANGED']);
 record('Atomic issuance and unchanged protected commerce records');
 // The prior verifier confirms the outbox is pending and there are no documents.
 const output=execFileSync('php',['artisan','invoices:render-pdf','--limit=2'],{encoding:'utf8'});
 assert.match(output,/completed=1/);
 const repeat=execFileSync('php',['artisan','invoices:render-pdf','--limit=2'],{encoding:'utf8'});
 assert.match(repeat,/idle=1/);
 await visit(seller,draft);await visit(buyer,account);
 for(const page of [seller,buyer])await page.getByRole('link',{name:'Download invoice PDF'}).waitFor();
 const downloads=[];
 for(const [page,path] of [[seller,draft+'/pdf'],[buyer,account+'/pdf']]){
  const response=await page.context().request.get(origin+path);
  assert.equal(response.status(),200);
  assert.match(response.headers()['content-type'],/application\/pdf/);
  assert.match(response.headers()['cache-control'],/no-store/);
  assert.equal(response.headers()['content-disposition'],'attachment; filename="'+number+'.pdf"');
  const bytes=await response.body();assert.equal(bytes.subarray(0,8).toString(),'%PDF-1.4');
  const [download]=await Promise.all([page.waitForEvent('download'),page.getByRole('link',{name:'Download invoice PDF'}).click()]);
  assert.equal(download.suggestedFilename(),number+'.pdf');
  const actual=await fs.readFile(await download.path());assert.deepEqual(actual,bytes);
  if(page===seller){
   await fs.writeFile(dir+'/multilingual-invoice.pdf',actual);
   const fonts=execFileSync('pdffonts',[dir+'/multilingual-invoice.pdf'],{encoding:'utf8'});
   assert.match(fonts,/NotoSansKhmer/);assert.match(fonts,/NotoSansThai/);assert.match(fonts,/NotoSansCJK/);
   const texts=['-layout','-raw'].map(mode=>execFileSync('pdftotext',[mode,dir+'/multilingual-invoice.pdf','-'],{encoding:'utf8'}).normalize('NFC').replace(/\s/g,''));
   for(const token of [number,'USD45.00','សាកល្បង','示例客户','NguyễnVănAn','ลูกค้าตัวอย่าง','សេវាកម្ម','บริการ','Dịchvụ']){
    assert.ok(texts.some(s=>s.includes(token.normalize('NFC'))),'Missing exact extracted synthetic token: '+token);
   }
   record('MULTILINGUAL_PDF_EMBEDDED_FONTS_AND_TEXT');
  }
  downloads.push(createHash('sha256').update(bytes).digest('hex'));
 }
 assert.equal(downloads[0],downloads[1]);
 for(const [page,path,expected] of [[outsider,account+'/pdf',404],[admin,draft+'/pdf',404],[buyer,draft+'/pdf',403]]){
  const r=await page.context().request.get(origin+path);assert.equal(r.status(),expected);assert.doesNotMatch(r.headers()['content-type']??'',/application\/pdf/);
 }
 await capture(seller,'05-seller-pdf-ready');await capture(buyer,'06-buyer-pdf-ready');
 record('PDF_AUTHORIZED_DOWNLOADS_AND_INTEGRITY');
 record('PDF_IDEMPOTENT_GENERATION');
 const reason='សេវាកម្ម 服务 บริการ Dịch vụ — Synthetic correction';
 const reasonForm=seller.locator('form').filter({has:seller.getByRole('button',{name:'Review void',exact:true})});
 await reasonForm.locator('input[name="reason"]').fill(reason);
 await submit(seller,reasonForm.getByRole('button',{name:'Review void',exact:true}),/\/void-review$/);
 await seller.getByRole('heading',{name:'Review invoice void',exact:true}).waitFor();
 await seller.screenshot({path:dir+'/07-void-review.png',animations:'disabled'});
 const vf=seller.locator('form.invoice-void-form'),vc=vf.locator('input[name="confirm"]');
 assert.equal(await vc.isChecked(),false);assert.equal(await vc.evaluate(e=>e.required),true);
 await vf.getByRole('button',{name:'Confirm void',exact:true}).click();
 assert.equal(await vc.evaluate(e=>e.validity.valueMissing),true);
 await vc.check();await submit(seller,vf.getByRole('button',{name:'Confirm void',exact:true}),/\/studio\/invoices\/[a-f0-9-]{36}$/);
 await seller.getByRole('heading',{name:'Void invoice document'}).waitFor();
 await seller.getByText(reason,{exact:true}).waitFor();
 assert.equal(await seller.locator('form.invoice-form').count(),0);
 const unavailable=await seller.context().request.get(origin+draft+'/pdf');assert.equal(unavailable.status(),404);
 assert.match(execFileSync('php',['artisan','invoices:render-pdf','--limit=2'],{encoding:'utf8'}),/completed=1/);
 assert.match(execFileSync('php',['artisan','invoices:render-pdf','--limit=2'],{encoding:'utf8'}),/idle=1/);
 await visit(seller,draft);await visit(buyer,account);
 const voidHashes=[];
 for(const [page,path] of [[seller,draft+'/pdf'],[buyer,account+'/pdf']]){
  await page.getByText(reason,{exact:true}).waitFor();
  const r=await page.context().request.get(origin+path);assert.equal(r.status(),200);
  assert.equal(r.headers()['content-disposition'],'attachment; filename="'+number+'-void.pdf"');
  const bytes=await r.body();const hash=createHash('sha256').update(bytes).digest('hex');assert.notEqual(hash,downloads[0]);voidHashes.push(hash);
  const [download]=await Promise.all([page.waitForEvent('download'),page.getByRole('link',{name:'Download void PDF'}).click()]);
  assert.equal(download.suggestedFilename(),number+'-void.pdf');assert.deepEqual(await fs.readFile(await download.path()),bytes);
  if(page===seller){
   await fs.writeFile(dir+'/void-invoice.pdf',bytes);
   const text=execFileSync('pdftotext',['-raw',dir+'/void-invoice.pdf','-'],{encoding:'utf8'}).normalize('NFC').replace(/\s/g,'');
   for(const token of ['VOIDINVOICE','NOTPAYABLE',number,'USD45.00','សេវាកម្ម','服务','บริการ','Dịchvụ'])assert.ok(text.includes(token));
   execFileSync('pdftoppm',['-r','120','-png','-singlefile',dir+'/void-invoice.pdf',dir+'/void-invoice']);
  }
 }
 assert.equal(voidHashes[0],voidHashes[1]);await capture(seller,'08-void-seller');await capture(buyer,'09-void-buyer');
 await noLeak(outsider,account);await noLeak(admin,draft);
 for(const [page,path] of [[outsider,account+'/pdf'],[admin,draft+'/pdf']])assert.equal((await page.context().request.get(origin+path)).status(),404);
 verifyFixture('verify-void',['BROWSER_VOID_ORIGINAL_PRESERVED','BROWSER_VOID_COMMERCE_UNCHANGED'],[downloads[0]]);
 record('VOID_MULTILINGUAL_PDF_AND_PARTICIPANT_ISOLATION');
 // Earlier strict seven-table checks have passed; delivery is the only
 // authorized notification delta. The array transport cannot send real mail.
 await seller.getByRole('link',{name:'Review delivery',exact:true}).click();
 await seller.getByRole('heading',{name:'Review invoice delivery'}).waitFor();
 const df=seller.locator('form.invoice-delivery-form'),dc=df.locator('input[name="confirm"]');
 assert.equal(await dc.isChecked(),false);assert.equal(await dc.evaluate(e=>e.required),true);
 await capture(seller,'10-delivery-review');
 await df.getByRole('button',{name:'Queue delivery',exact:true}).click();
 assert.equal(await dc.evaluate(e=>e.validity.valueMissing),true);
 await dc.check();await submit(seller,df.getByRole('button',{name:'Queue delivery',exact:true}),/\/studio\/invoices\/[a-f0-9-]{36}$/);
 await seller.getByText('Pending',{exact:true}).waitFor();
 assert.match(execFileSync('php',['artisan','invoices:deliver','--limit=2'],{encoding:'utf8'}),/completed=1/);
 assert.match(execFileSync('php',['artisan','invoices:deliver','--limit=2'],{encoding:'utf8'}),/idle=1/);
 await visit(seller,draft);await seller.getByText('Accepted by mail transport',{exact:true}).waitFor();
 await capture(seller,'11-delivery-history');
 await visit(buyer,account);await buyer.getByRole('heading',{name:'Void invoice document'}).waitFor();
 assert.equal(await buyer.getByRole('link',{name:'Review delivery',exact:true}).count(),0);
 await noLeak(outsider,draft+'/delivery-review');await noLeak(admin,draft+'/delivery-review');
 verifyFixture('verify-delivery',['BROWSER_DELIVERY_NOTIFICATION_ONLY','BROWSER_DELIVERY_PROTECTED_COMMERCE'],[downloads[0],voidHashes[0]]);
 record('DELIVERY_CONFIRMED_PRIVATE_LINK');
 evidence.result='PASS';
}finally{await fs.writeFile(dir+'/result.json',JSON.stringify(evidence,null,2));if(browser)await browser.close();}
