import {chromium} from 'playwright';
import assert from 'node:assert/strict';
import fs from 'node:fs/promises';
import {createHash} from 'node:crypto';
import {execFileSync} from 'node:child_process';
const origin=process.env.APP_URL, temp=process.env.RUNNER_TEMP;
if(process.env.GITHUB_ACTIONS!=='true'||process.env.MCP_SOCIAL_BROWSER_CI!=='1'||origin!=='http://127.0.0.1:8097'||process.env.APP_ENV!=='local')throw Error('Isolated CI only');
const path='/dashboard/social-media/mcp-approval',url=origin+path;
const items=await fs.readFile(temp+'/phase7f-browser-fixture.json','utf8');
const password='Phase7fBrowserFixture123!';
const browser=await chromium.launch({headless:true});
let ref;
try{
 const guest=await browser.newContext(),context=await browser.newContext();
 for(const c of [guest,context])await c.route('**/*',r=>new URL(r.request().url()).origin===origin?r.continue():r.abort());
 assert.equal((await guest.request.get(url,{maxRedirects:0})).status(),302);
 const page=await context.newPage();await page.goto(origin+'/login');
 await page.locator('input[name=email]').fill('phase7f-browser@example.test');
 await page.locator('input[name=password]').fill(password);
 await page.locator('form.auth-form button[type=submit]').click();await page.waitForURL('**/dashboard**');
 const initial=await page.goto(url);assert.equal(initial.status(),200);
 assert.match(initial.headers()['cache-control'],/no-store/);
 assert.equal(initial.headers()['referrer-policy'],'no-referrer');
 assert.equal(initial.headers()['x-frame-options'],'DENY');
 const token=await page.locator('input[name=_token]').inputValue();
 assert.ok(token.length>20);
 // Browser-owned cookie jar, but no same-origin fetch metadata or CSRF token.
 const missing=await context.request.post(url+'/review',{form:{items_json:items},maxRedirects:0});
 assert.equal(missing.status(),419,'Missing CSRF token must be rejected');
 const wrong=await context.request.post(url+'/review',{form:{items_json:items,_token:'invalid-fixture-token'},maxRedirects:0});
 assert.equal(wrong.status(),419,'Invalid CSRF token must be rejected');
 await page.locator('textarea[name=items_json]').fill(items);
 const [review]=await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Review schedule',exact:true}).click()]);
 assert.equal(review.status(),200);
 assert.match(await page.locator('main').innerText(),/Browser Fixture Page/);
 const digest=await page.locator('input[name=preview_digest]').inputValue();
 assert.match(digest,/^[a-f0-9]{64}$/);
 const forbidden=await context.request.post(url+'/approve',{form:{items_json:items,preview_digest:digest,confirm:'1',password},maxRedirects:0});
 assert.equal(forbidden.status(),419,'Approval endpoint must reject missing CSRF token');
 await page.locator('input[name=confirm]').check();
 await page.locator('input[name=password]').fill(password);
 const [approval]=await Promise.all([page.waitForNavigation(),page.getByRole('button',{name:'Issue approval reference'}).click()]);
 assert.equal(approval.status(),200);
 assert.match(approval.headers()['cache-control'],/no-store/);
 assert.equal(approval.headers()['referrer-policy'],'no-referrer');
 assert.match(await page.locator('main').innerText(),/Approval issued/);
 ref=(await page.locator('main pre').innerText()).trim();
 assert.match(ref,/^[a-f0-9]{64}$/);
 assert.ok(!(await page.content()).includes(password));
 assert.ok(!(await page.content()).includes('phase7f-provider-fixture-secret'));
 let throttled=false;
 for(let i=0;i<7;i++){
    const r=await context.request.get(url,{maxRedirects:0});
    if(r.status()===429){throttled=true;break;}
    assert.equal(r.status(),200);
 }
 assert.ok(throttled,'Authenticated approval route must throttle requests');
 const hash=createHash('sha256').update(ref).digest('hex');
 assert.match(execFileSync('php',['tests/browser/mcp-phase7f-seed.php','verify'],{input:hash,encoding:'utf8'}),/BROWSER_DB_INVARIANTS=PASS/);
 await context.close();await guest.close();
}finally{await browser.close();}
const logs=[temp+'/phase7f-browser-server.log'];
for(const entry of await fs.readdir('storage/logs'))if(entry.endsWith('.log'))logs.push('storage/logs/'+entry);
for(const log of logs){
 const content=await fs.readFile(log,'utf8');
 for(const secret of [password,ref,'phase7f-provider-fixture-secret'])assert.ok(!content.includes(secret),'Sensitive fixture value appeared in local application/server log');
}
console.log('BROWSER_CSRF_MISSING_INVALID_AND_APPROVAL=PASS');
console.log('BROWSER_AUTH_THROTTLE_NO_STORE=PASS');
console.log('BROWSER_HASH_ONLY_APPROVAL_ZERO_PUBLICATIONS=PASS');
console.log('BROWSER_LOCAL_LOG_SECRET_SCAN=PASS');
