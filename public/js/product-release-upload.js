(() => {
  'use strict';
  const selector = 'form[data-release-upload]';
  const limit = 1024 * 1024 * 1024;
  const directLimit = 25 * 1024 * 1024;
  const hex = bytes => Array.from(new Uint8Array(bytes), x => x.toString(16).padStart(2, '0')).join('');
  async function fingerprint(file) {
    const n = Math.min(file.size, 256 * 1024);
    const data = new Blob([file.slice(0, n), file.slice(-n), String(file.size), file.name]);
    return hex(await crypto.subtle.digest('SHA-256', await data.arrayBuffer()));
  }
  async function request(url, options) {
    const response = await fetch(url, {credentials: 'same-origin', ...options,
      headers: {'Accept':'application/json','X-Requested-With':'XMLHttpRequest',...(options.headers || {})}});
    let reply;
    try { reply = await response.json(); } catch { reply = {}; }
    if (!response.ok) {
      const error = new Error(Object.values(reply.errors || {}).flat()[0] || reply.message || 'Upload request failed (' + response.status + ').');
      error.status = response.status; throw error;
    }
    return reply;
  }
  document.querySelectorAll(selector).forEach(form => {
    const fileInput=form.querySelector('input[name=artifact]');
    const button=form.querySelector('button[type=submit]');
    const progress=form.querySelector('progress[data-release-progress]');
    const status=form.querySelector('[data-release-status]');
    const cancel=form.querySelector('[data-release-cancel]');
    const root=form.dataset.releaseUpload;
    const token=form.querySelector('input[name=_token]').value;
    const storageKey='bambodia-release-upload:'+root;
    const show=(message,received=0,total=1)=>{status.textContent=message;progress.hidden=false;progress.max=total;progress.value=received;};
    let busy=false;
    const saved=()=>{try {return JSON.parse(localStorage.getItem(storageKey)||'null');}catch{return null;}};
    const save=data=>{try{localStorage.setItem(storageKey,JSON.stringify(data));}catch{}};
    const clear=()=>{try{localStorage.removeItem(storageKey);}catch{}};
    const body=values=>{const fd=new FormData();fd.append('_token',token);Object.entries(values).forEach(([k,v])=>fd.append(k,v));return fd;};
    if (saved()) {cancel.hidden=false;show('An incomplete upload can be resumed by selecting the same file and submitting again.');}
    cancel.addEventListener('click',async()=>{
      if(busy)return;
      const record=saved();
      if(!record){cancel.hidden=true;return;}
      try {await request(root+'/'+encodeURIComponent(record.id),{method:'DELETE',headers:{'X-CSRF-TOKEN':token}});}
      catch(e){if(e.status!==404&&e.status!==410){show(e.message);return;}}
      clear();cancel.hidden=true;show('Upload cancelled. No original was published.');
    });
    form.addEventListener('submit', async event => {
      const file=fileInput.files?.[0];
      if (!file) return;
      if(file.size>limit || file.size===0){event.preventDefault();show('Choose a nonempty file no larger than 1 GiB (1024 MiB).');return;}
      if(file.size<=directLimit && !saved()) return; // Ordinary upload is the no-JavaScript fallback.
      event.preventDefault();
      if(busy)return;
      busy=true;button.disabled=true;cancel.disabled=true;
      try {
        if(!crypto.subtle || !crypto.randomUUID) throw new Error('A secure browser connection is required for resumable uploads.');
        const mark=await fingerprint(file);
        let record=saved();
        if(record && (record.fingerprint!==mark || record.name!==file.name || record.size!==file.size)){
          cancel.hidden=false;throw new Error('Select the same file to resume, or cancel the previous transfer first.');
        }
        if(!record){record={id:crypto.randomUUID(),name:file.name,size:file.size,fingerprint:mark};save(record);}
        const url=root+'/'+encodeURIComponent(record.id);
        const fields=new FormData(form);fields.delete('artifact');
        let state=await request(root,{method:'POST',body:body({upload_id:record.id,filename:file.name,size:file.size,fingerprint:mark})});
        cancel.hidden=false;
        let offset=state.received;
        const chunk=state.chunk_bytes;
        if (!Number.isSafeInteger(offset) || offset<0 || offset>file.size || !Number.isSafeInteger(chunk) || chunk<=0) throw new Error('Invalid upload server response.');
        while(offset<file.size){
          const next=Math.min(file.size,offset+chunk);
          show('Uploading privately · '+Math.floor(offset/file.size*100)+'%',offset,file.size);
          try{
            state=await request(url+'/chunk',{method:'POST',body:body({offset,chunk:file.slice(offset,next)})});
            if(state.received!==next) throw new Error('Unexpected upload offset.');
            offset=state.received;
          }catch(error){
            // Network interruption or an ambiguous response: inspect persisted offset, then let the user explicitly resume.
            try{const current=await request(url,{method:'GET'});show('Transfer paused at '+Math.floor(current.received/file.size*100)+'%. Submit again to resume.',current.received,file.size);}catch{}
            throw error;
          }
        }
        show('Transfer complete. Verifying original and submitting it for review…',file.size,file.size);
        const complete=await request(url+'/complete',{method:'POST',body:fields});
        if(!complete.complete) throw new Error('Finalization was not confirmed.');
        clear();window.location.assign(complete.redirect);
      }catch(error){
        show(error.status===410 ? 'Upload session expired. Cancel the previous transfer, then restart.' : error.message+' Select the same file and submit to retry.', progress.value, Math.max(progress.max,1));
        cancel.hidden=!saved();
      }finally{busy=false;button.disabled=false;cancel.disabled=false;}
    });
  });
})();
