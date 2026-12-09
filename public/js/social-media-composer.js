(() => {
'use strict';
const editor=document.getElementById('smm-body');
if(!editor)return;
const form=editor.closest('form'), root=editor.closest('[data-smm-composer]')||form, counter=document.getElementById('smm-counter');
const panel=form.querySelector('[data-smm-picker-panel]'), toggle=form.querySelector('[data-smm-picker]');
const tools=form.querySelector('[data-smm-tools]'), value=tools.querySelector('input');
let range=[0,0], history=[editor.value], cursor=0, activeTool=null, page=1, request=0;
const max=3000;
const preview=root.querySelector('[data-smm-live-preview]'), previewEmpty=root.querySelector('[data-smm-preview-empty]'), previewNote=root.querySelector('[data-smm-preview-note]');
const savedPreview=preview?.textContent??'', hasSavedPreview=preview?.dataset.smmSavedDraft==='1', hasShortenedPreview=preview?.dataset.smmSavedShortened==='1';
const destinationCount=root.querySelector('[data-smm-destination-count]');
const destinationInputs=Array.from(root.querySelectorAll('[data-smm-destination] input[type=checkbox]'));
const initialBody=editor.value, initialDestinations=destinationInputs.filter(input=>input.checked).map(input=>input.value).join(',');
const shortener=form.querySelector('input[type=checkbox][name=shorten_urls]'), initialShortener=shortener?.checked;
const listingMedia=form.querySelector('[data-smm-listing-media]'), pending=root.querySelector('[data-smm-pending-media]');
const pendingImage=pending?.querySelector('[data-smm-pending-image]'), pendingLive=root.querySelector('[data-smm-pending-live-image]'), pendingTitle=pending?.querySelector('[data-smm-pending-title]');
const attachmentCount=root.querySelector('[data-smm-attachment-count]'), noMedia=root.querySelector('[data-smm-no-media]');
const mediaNotice=root.querySelector('[data-smm-listing-media-notice]');
function mediaReason(item){return item?.media_status==='restricted'?'Featured photo unavailable for promotion. Check the listing media.':'';}
const liveMedia=root.querySelector('[data-smm-live-media]'), liveMediaStatus=root.querySelector('[data-smm-live-media-status]'), liveMediaEmpty=root.querySelector('[data-smm-live-media-empty]'), liveMediaPending=root.querySelector('[data-smm-live-media-pending]'), liveMediaError=root.querySelector('[data-smm-live-media-error]');
const savedCount=Number(liveMedia?.dataset.savedCount||pending?.dataset.savedCount||0);
const liveItems=Array.from(liveMedia?.querySelectorAll('img,video')||[]);
function refreshMediaError(){
 if(liveMediaError)liveMediaError.hidden=!liveItems.some(el=>!el.hidden&&el.dataset.previewFailed==='1');
}
for(const el of liveItems){
 el.addEventListener('error',()=>{el.dataset.previewFailed='1';refreshMediaError();});
 for(const event of ['load','loadedmetadata'])el.addEventListener(event,()=>{delete el.dataset.previewFailed;refreshMediaError();});
 if(el instanceof HTMLImageElement&&el.getAttribute('src')&&el.complete&&!el.naturalWidth)el.dataset.previewFailed='1';
}
refreshMediaError();
function approvedImage(url){try{const u=new URL(url,location.origin);return u.origin===location.origin&&['https:','http:'].includes(u.protocol)&&!u.username&&!u.password?u.href:null;}catch{return null;}}
function renderPending(){
 const has=Boolean(listingMedia?.value);
 if(pending)pending.hidden=!has;
 if(attachmentCount)attachmentCount.textContent=savedCount+' attached'+(has?' · 1 pending':'');
 if(noMedia)noMedia.hidden=has;
 if(liveMediaStatus)liveMediaStatus.textContent=(savedCount?savedCount+' saved attachment'+(savedCount===1?'':'s'):'No saved attachments')+(has?' · 1 pending':'');
 if(liveMediaEmpty)liveMediaEmpty.hidden=savedCount>0||has;
 if(liveMediaPending)liveMediaPending.hidden=!has;
 refreshMediaError();
}
function setPending(item){
 if(!listingMedia||!pending)return;
 listingMedia.value=item?.composer_media_key||'';
 const src=item?.image?approvedImage(item.image):null;
 for(const img of [pendingImage,pendingLive])if(img){delete img.dataset.previewFailed;if(src){img.src=src;img.hidden=false;}else{img.removeAttribute('src');img.hidden=true;}}
 if(pendingTitle)pendingTitle.textContent=item?.title||'Selected listing photo';
 renderPending();
}
pending?.querySelector('[data-smm-remove-pending]')?.addEventListener('click',()=>setPending(null));
renderPending();
function dirty(){return Boolean(listingMedia?.value)||shortener?.checked!==initialShortener||editor.value!==initialBody||destinationInputs.filter(input=>input.checked).map(input=>input.value).join(',')!==initialDestinations;}
function checkSaved(event){if(dirty()){event.preventDefault();window.alert('Save your draft before changing attachments or using another draft action.');}}
document.querySelectorAll('[data-smm-saved-action]').forEach(el=>el.addEventListener(el.tagName==='FORM'?'submit':'click',checkSaved));
const uploadToggle=root.querySelector('[data-smm-upload-toggle]'), uploadPanel=root.querySelector('#smm-upload-panel');
if(uploadToggle&&uploadPanel)uploadToggle.addEventListener('click',()=>{uploadPanel.hidden=!uploadPanel.hidden;uploadToggle.setAttribute('aria-expanded',String(!uploadPanel.hidden));});
function refreshDestinations(){
 if(destinationCount)destinationCount.textContent=destinationInputs.filter(input=>input.checked).length+' / 30 selected';
}
destinationInputs.forEach(input=>input.addEventListener('change',refreshDestinations));
refreshDestinations();
const chars=s=>Array.from(s).length;
const remember=()=>{if(history[cursor]!==editor.value){history=history.slice(0,cursor+1);history.push(editor.value);if(history.length>100)history.shift();cursor=history.length-1;}refresh();};
function refresh(){
 counter.textContent=chars(editor.value)+' / '+max;
 form.querySelector('[data-smm-command=undo]').disabled=cursor===0;
 form.querySelector('[data-smm-command=redo]').disabled=cursor===history.length-1;
 // Never display a stale saved payload as if it included unsaved editor edits.
 const saved=hasSavedPreview&&editor.value===initialBody&&shortener?.checked===initialShortener;
 const text=saved?savedPreview:editor.value;
 if(preview)preview.textContent=text;
 if(previewEmpty)previewEmpty.hidden=text.trim()!=='';
 if(previewNote)previewNote.textContent=saved?(hasShortenedPreview?'Saved publishing text · Short URLs applied.':'Saved publishing text.'):(shortener?.checked?'Unsaved text · Approved URLs will be shortened when you save or review.':'Unsaved text preview.');
}
shortener?.addEventListener('change',refresh);
const capture=()=>{range=[editor.selectionStart,editor.selectionEnd];};
editor.addEventListener('input',()=>{capture();remember();});
['select','keyup','mouseup','focus'].forEach(e=>editor.addEventListener(e,capture));
function insert(text,start=range[0],end=range[1]){
 const result=editor.value.slice(0,start)+text+editor.value.slice(end);
 if(chars(result)>max){editor.setCustomValidity('Post content must not exceed 3000 characters.');editor.reportValidity();editor.setCustomValidity('');return false;}
 editor.value=result;editor.focus();editor.setSelectionRange(start,start+text.length);capture();remember();return true;
}
function restore(i){if(i<0||i>=history.length)return;cursor=i;editor.value=history[cursor];editor.focus();editor.setSelectionRange(editor.value.length,editor.value.length);capture();refresh();}
const bold='ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijklmnopqrstuvwxyz0123456789';
const boldMap=Array.from(bold,(c,i)=>String.fromCodePoint(i<26?0x1d400+i:i<52?0x1d41a+i-26:0x1d7ce+i-52));
const italic=bold.slice(0,52);
const italicMap=Array.from(italic,(c,i)=>c==='h'?'ℎ':String.fromCodePoint(i<26?0x1d434+i:0x1d44e+i-26));
const unstyle=s=>Array.from(s).map(c=>{let i=boldMap.indexOf(c);if(i>=0)return bold[i];i=italicMap.indexOf(c);return i>=0?italic[i]:c;}).join('').replace(/[\u0332\u0336]/g,'');
const style=(s,base,map)=>Array.from(unstyle(s),c=>{const i=base.indexOf(c);return i>=0?map[i]:c;}).join('');
const lineTransform=(fn)=>{let start=editor.value.lastIndexOf('\n',Math.max(0,range[0]-1))+1;let end=editor.value.indexOf('\n',range[1]);if(end<0)end=editor.value.length;insert(editor.value.slice(start,end).split('\n').map(fn).join('\n'),start,end);};
form.querySelectorAll('[data-smm-command]').forEach(button=>{
 button.addEventListener('mousedown',e=>e.preventDefault());
 button.addEventListener('click',()=>{
  const cmd=button.dataset.smmCommand,s=editor.value.slice(...range);
  if(cmd==='undo')return restore(cursor-1);if(cmd==='redo')return restore(cursor+1);
  if(cmd==='bold'||cmd==='italic'||cmd==='underline'||cmd==='strike'||cmd==='clear'){
   if(!s){editor.focus();return;}
   if(cmd==='bold')insert(style(s,bold,boldMap));
   if(cmd==='italic')insert(style(s,italic,italicMap));
   if(cmd==='underline'||cmd==='strike')insert(Array.from(unstyle(s),c=>/\s/u.test(c)?c:c+(cmd==='underline'?'\u0332':'\u0336')).join(''));
   if(cmd==='clear')insert(unstyle(s));return;
  }
  if(cmd==='bullets')return lineTransform(line=>'• '+line.replace(/^•\s*/, ''));
  if(cmd==='numbered')return lineTransform((line,i)=>(i+1)+'. '+line.replace(/^\d+\.\s*/, ''));
  if(cmd==='quote')return lineTransform(line=>'│ '+line.replace(/^│\s*/, ''));
  if(cmd==='indent')return lineTransform(line=>'    '+line);
  if(cmd==='outdent')return lineTransform(line=>line.replace(/^(?: {1,4}|\t)/,''));
  activeTool=cmd;tools.hidden=false;value.value=cmd==='hashtag'?s.replace(/^#/,''):cmd==='link'?'https://':'';
  tools.querySelector('[data-smm-tool-label]').textContent=cmd==='link'?'Website URL':cmd==='hashtag'?'Hashtag':'Emoji or symbol';
  value.placeholder=cmd==='emoji'?'😊 ✨ 🚀 👍':'';
  value.focus();
 });
});
tools.querySelector('[data-smm-tool-cancel]').addEventListener('click',()=>{tools.hidden=true;editor.focus();editor.setSelectionRange(...range);});
tools.querySelector('[data-smm-tool-insert]').addEventListener('click',()=>{
 let text=value.value.trim();
 if(activeTool==='link'){try{const u=new URL(text);if(!['https:','http:'].includes(u.protocol)||u.username||u.password)throw Error();text=u.href;}catch{value.setCustomValidity('Enter a valid HTTP or HTTPS website URL.');value.reportValidity();value.setCustomValidity('');return;}}
 if(activeTool==='hashtag'){text=text.replace(/^#/,'').replace(/\s+/g,'');if(!/^[\p{L}\p{N}_]+$/u.test(text)){value.setCustomValidity('Use letters, numbers or underscores.');value.reportValidity();value.setCustomValidity('');return;}text='#'+text;}
 if(text&&insert(text)){tools.hidden=true;activeTool=null;}
});
const results=panel.querySelector('[data-smm-results]'), prev=panel.querySelector('[data-smm-prev]'), next=panel.querySelector('[data-smm-next]');
async function search(wanted=1){
 const id=++request;prev.disabled=true;next.disabled=true;results.textContent='Searching listings…';
 const url=new URL(panel.dataset.searchUrl,location.origin);if(url.origin!==location.origin)return;
 url.searchParams.set('q',panel.querySelector('#smm-picker-q').value);url.searchParams.set('type',panel.querySelector('select').value);url.searchParams.set('page',wanted);
 try{
  const response=await fetch(url,{credentials:'same-origin',headers:{Accept:'application/json'},cache:'no-store'});
  if(!response.ok)throw Error();const data=await response.json();if(id!==request)return;
  results.replaceChildren();page=data.page;prev.disabled=page<=1;next.disabled=!data.has_more||page>=10000;
  if(!data.items.length)results.textContent='No eligible listings on this page.';
  for(const item of data.items){
   const row=document.createElement('div');row.className='smm-picker-row';
   const text=document.createElement('div'), title=document.createElement('strong'), detail=document.createElement('small');title.textContent=item.title;detail.textContent=item.type_label+' · '+item.public_id;detail.className='text-muted';text.append(title,document.createElement('br'),detail);
   const image=item.image?approvedImage(item.image):null;
   if(image){const thumb=document.createElement('img');thumb.className='smm-picker-thumb';thumb.alt='Listing photo';thumb.loading='lazy';thumb.src=image;row.append(thumb);}
   else{detail.textContent+=' · '+(mediaReason(item)||'No eligible listing photo');}
   const btn=document.createElement('button');btn.type='button';btn.className='btn subtle';btn.textContent='Insert';
   btn.addEventListener('click',()=>{
    const before=editor.value.slice(0,range[0]), after=editor.value.slice(range[1]);
    const prefix=before&&!before.endsWith('\n\n')?(before.endsWith('\n')?'\n':'\n\n'):'';
    const suffix=after&&!after.startsWith('\n\n')?(after.startsWith('\n')?'\n':'\n\n'):'';
    if(item.composer_media_key&&listingMedia?.value&&listingMedia.value!==item.composer_media_key&&!window.confirm('Replace the pending listing photo? Saved attachments will not be removed.'))return;
    const full=panel.querySelector('[data-smm-full-listing-text]')?.checked;
    const content=item.composer_media_key&&!full?(item.composer_body||item.body):item.body;
    if(insert(prefix+content+suffix)){
     if(item.composer_media_key)setPending(item);
     if(mediaNotice){mediaNotice.textContent=mediaReason(item);mediaNotice.hidden=!mediaNotice.textContent;}
     panel.hidden=true;toggle.setAttribute('aria-expanded','false');
    }
   });
   row.append(text,btn);results.append(row);
  }
 }catch{if(id===request)results.textContent='Unable to load listings. Try again.';}
}
toggle.addEventListener('mousedown',e=>e.preventDefault());
toggle.addEventListener('click',()=>{panel.hidden=!panel.hidden;toggle.setAttribute('aria-expanded',String(!panel.hidden));if(!panel.hidden)search();});
panel.querySelector('[data-smm-picker-close]')?.addEventListener('click',()=>{panel.hidden=true;toggle.setAttribute('aria-expanded','false');editor.focus();editor.setSelectionRange(...range);});
panel.querySelector('[data-smm-search]').addEventListener('click',()=>search());
panel.querySelector('select').addEventListener('change',()=>search());
panel.querySelector('#smm-picker-q').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();search();}});
prev.addEventListener('click',()=>search(page-1));next.addEventListener('click',()=>search(page+1));
refresh();
})();

// Filter destinations visually; hidden selections remain checked and submitted.
(function () {
    function initDestinationFilter() {
        document.querySelectorAll('[data-smm-page-filter]').forEach(function (input) {
            const form=input.closest('[data-smm-composer]')||input.closest('form');
            if (!form) return;
            const rows=Array.from(form.querySelectorAll('[data-smm-destination]'));
            const empty=form.querySelector('[data-smm-no-destinations]');
            input.addEventListener('input',function () {
                const query=input.value.trim().toLocaleLowerCase();
                rows.forEach(function (row) {row.hidden=!row.textContent.toLocaleLowerCase().includes(query);});
                if(empty) empty.hidden=rows.some(function(row){return !row.hidden;});
            });
        });
    }
    if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',initDestinationFilter);else initDestinationFilter();
})();
