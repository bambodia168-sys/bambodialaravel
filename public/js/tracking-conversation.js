/* Bambodia private order chat: AJAX, progressive HTML fallback and single-use handovers. */
(() => {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('.project-tracking-detail');
    if (!root) return;

    const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
    const reducedMotion = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    const jsonHeaders = {'Accept':'application/json', 'X-Requested-With':'XMLHttpRequest', 'X-CSRF-TOKEN':csrf};
    const requestJson = async (url, options={}) => {
      const response = await fetch(url, {...options, credentials:'same-origin', cache:'no-store',
        headers: {...jsonHeaders, ...(options.headers || {})}});
      const payload = await response.json().catch(() => ({}));
      if (!response.ok) {
        const fieldErrors = Object.values(payload.errors || {}).flat();
        throw new Error(fieldErrors[0] || payload.message || 'Request failed. Please try again.');
      }
      return payload;
    };
    const errorFor = (element, message) => {
      if (!element) return;
      element.textContent = message || '';
      element.hidden = !message;
    };

    const initChat = chat => {
    if (!chat || chat.dataset.chatReady) return;
    chat.dataset.chatReady = 'true';
    const topicId = Number(chat.dataset.chatTopic || 0);
    const chatUrl = () => {
      const url=new URL(chat.dataset.conversationUrl,window.location.href);
      if(topicId)url.searchParams.set('topic',String(topicId));
      return url;
    };
    const applyState = payload => {
      if(typeof payload.archived!=='boolean')return;
      chat.classList.toggle('is-archived',payload.archived);
      if(chatForm)chatForm.hidden=payload.archived;
      chat.querySelector('[data-chat-archived]').hidden=!payload.archived;
    };
    const thread = chat?.querySelector('[data-chat-thread]');
    const chatForm = chat?.querySelector('[data-tracking-chat-form]');
    const older = chat?.querySelector('[data-chat-older]');
    const chatError = chat?.querySelector('[data-chat-error]');
    const chatCount = chat?.querySelector('[data-chat-count]');
    const chatCountLabel = chat?.querySelector('[data-chat-count-label]');
    const chatCounter = chat?.querySelector('[data-chat-counter]');
    let checking = false;
    let sending = false;
    let syncOffset = 0;
    let initiallyLoaded = topicId === 0;
    const format=chat.querySelector('[data-chat-format]');
    format?.addEventListener('click',()=>{
      const expanded=format.getAttribute('aria-expanded')!=='true';
      format.setAttribute('aria-expanded',String(expanded));
      chat.classList.toggle('v4-format-expanded',expanded);
    });

    const appendMessage = markup => {
      const template = document.createElement('template');
      template.innerHTML = markup;
      for (const node of Array.from(template.content.children)) {
        const id = node.getAttribute('data-message-id');
        if (!id || thread.querySelector('[data-message-id="' + id + '"]')) continue;
        thread.querySelector('[data-chat-empty]')?.remove();
        thread.append(node);
      }
    };
    const replaceMessages = markup => {
      const template=document.createElement('template');
      template.innerHTML=markup||'';
      for(const node of Array.from(template.content.children)){
        const id=node.dataset.messageId;
        if(!id)continue;
        const previous=thread.querySelector('[data-message-id="'+id+'"]');
        if(previous && Number(node.dataset.messageVersion||0)>=Number(previous.dataset.messageVersion||0)) previous.replaceWith(node);
      }
    };
    const refreshCount = value => {
      const number = Number(value);
      if (!Number.isSafeInteger(number) || number < 0) return;
      const word = number === 1 ? 'message' : 'messages';
      if (chatCount) chatCount.textContent = String(number);
      if(!topicId)root.querySelectorAll('[data-v3-chat-count]').forEach(el=>el.textContent=String(number));
      if (chatCountLabel) chatCountLabel.textContent = word;
      if (chatCounter) chatCounter.setAttribute('aria-label', number + ' ' + word);
    };
    const nearBottom = () => thread && (thread.scrollHeight-thread.scrollTop-thread.clientHeight) < 100;
    const scrollDown = force => {
      if (!thread || !force) return;
      thread.scrollTo({top:thread.scrollHeight,behavior:reducedMotion?'auto':'smooth'});
    };
    const updateCursors = () => {
      if (!thread) return;
      const all = Array.from(thread.querySelectorAll('[data-message-id]'));
      if (!all.length) {thread.dataset.firstId='0';thread.dataset.lastId='0';return;}
      thread.dataset.firstId = all[0].dataset.messageId;
      thread.dataset.lastId = all[all.length-1].dataset.messageId;
    };
    const pollMessages = async () => {
      if (!thread || checking || sending || document.hidden || chat.hidden || chat.classList.contains('is-minimized')) return;
      checking=true;
      try {
        const last=Number(thread.dataset.lastId||0);
        const url=chatUrl();
        if(initiallyLoaded)url.searchParams.set('after',String(last));
        // Check a bounded rotating window so edits to loaded older messages converge too.
        const known=[...thread.querySelectorAll('[data-message-id]')];
        if(syncOffset>=known.length)syncOffset=0;
        const slice=known.slice(syncOffset,syncOffset+60);
        for(const node of slice)url.searchParams.set('known['+node.dataset.messageId+']',node.dataset.messageVersion||'0');
        syncOffset+=slice.length;
        const keepBottom=nearBottom();
        const payload=await requestJson(url.toString());
        applyState(payload);
        if (!initiallyLoaded) {older.hidden=!payload.has_more;initiallyLoaded=true;}
        if (payload.html) appendMessage(payload.html);
        if (payload.changes) replaceMessages(payload.changes);
        updateCursors();
        refreshCount(payload.total);
        scrollDown(keepBottom);
        // Large backlogs are fetched on the next poll without a full reload.
      } catch (error) {
        // Transient network interruptions must not erase drafts or disrupt typing.
      } finally { checking=false; }
    };
    older?.addEventListener('click',async()=>{
      if (!thread || older.disabled) return;
      older.disabled=true;
      try{
        const url=chatUrl();
        url.searchParams.set('before',thread.dataset.firstId||'0');
        const previousHeight=thread.scrollHeight;
        const payload=await requestJson(url.toString());
        applyState(payload);
        const template=document.createElement('template');
        template.innerHTML=payload.html||'';
        for(const node of Array.from(template.content.children).reverse()){
          const id=node.dataset.messageId;
          if(id&&!thread.querySelector('[data-message-id="'+id+'"]'))thread.prepend(node);
        }
        thread.scrollTop+=thread.scrollHeight-previousHeight;
        updateCursors();
        older.hidden=!payload.has_more;
        refreshCount(payload.total);
      }catch(error){errorFor(chatError,error.message);}
      finally{older.disabled=false;}
    });
    if (thread) {
      thread.scrollTop=thread.scrollHeight;
      window.setInterval(pollMessages,7000);
      chat.addEventListener('tracking:chat-open',pollMessages);
      chat.addEventListener('tracking:chat-state',event=>applyState(event.detail));
      document.addEventListener('visibilitychange',()=>{if(!document.hidden)pollMessages();});
    }

    if (chatForm && thread) {
      const submit=chatForm.querySelector('[data-chat-submit]');
      const picker=chatForm.querySelector('[data-chat-attachments]');
      const attachButton=chatForm.querySelector('[data-chat-attach-button]');
      const fileNames=chatForm.querySelector('[data-chat-attachment-names]');
      const body=chatForm.querySelector('[data-ticket-message]');
      const surface=chatForm.querySelector('[data-ticket-surface]');
      const sourcePanel=chatForm.querySelector('[data-ticket-source-panel]');
      const sourceToggle=chatForm.querySelector('[data-ticket-toggle-source]');
      const editBanner=chatForm.querySelector('[data-chat-edit-banner]');
      const existingFiles=chatForm.querySelector('[data-chat-existing-files]');
      const submitLabel=chatForm.querySelector('[data-chat-submit-label]');
      let editing=null;
      const setEditor = html => {
        if(sourceToggle?.getAttribute('aria-pressed')==='true')sourceToggle.click();
        body.value=html;
        if(surface){
          surface.innerHTML=html;
          surface.dispatchEvent(new Event('input',{bubbles:true}));
        }
        if(sourcePanel)sourcePanel.value=html;
      };
      const clearEditor = () => {
        setEditor('');
        if(picker)picker.value='';
        if(fileNames){fileNames.replaceChildren();fileNames.hidden=true;}
      };
      const cancelEdit = () => {
        editing=null;
        clearEditor();
        if(editBanner)editBanner.hidden=true;
        if(existingFiles){existingFiles.replaceChildren();existingFiles.hidden=true;}
        if(submitLabel)submitLabel.textContent=chatForm.dataset.sendLabel;
        errorFor(chatError,'');
      };
      chatForm.querySelector('[data-chat-cancel-edit]')?.addEventListener('click',cancelEdit);
      thread.addEventListener('click',async event=>{
        const action=event.target.closest('[data-chat-edit],[data-chat-withdraw]');
        if(!action||sending||chat.classList.contains('is-archived'))return;
        const item=action.closest('[data-message-id]');
        if(!item)return;
        const id=item.dataset.messageId;
        const revision=Number(item.dataset.messageVersion||0);
        if(action.hasAttribute('data-chat-edit')){
          if(editing?.id===id)return;
          const currentText=(surface?.textContent||new DOMParser().parseFromString(body.value,'text/html').body.textContent||'').trim();
          if(editing||currentText||picker?.files?.length||surface?.querySelector('img,video,audio,iframe')){
            errorFor(chatError,chatForm.dataset.draftFirst);return;
          }
          editing={id,revision,url:action.dataset.url};
          const content=item.querySelector('[data-chat-edit-source]')?.value||'';
          setEditor(content);
          if(editBanner)editBanner.hidden=false;
          if(submitLabel)submitLabel.textContent=chatForm.dataset.saveLabel;
          if(existingFiles){
            existingFiles.replaceChildren();
            for(const file of item.querySelectorAll('[data-chat-file-id]')){
              const label=document.createElement('label');
              const input=document.createElement('input');
              input.type='checkbox';input.name='remove_attachments[]';input.value=file.dataset.chatFileId;
              const text=document.createElement('span');text.textContent=chatForm.dataset.removeLabel+': '+file.dataset.chatFileName;
              label.append(input,text);existingFiles.append(label);
            }
            existingFiles.hidden=!existingFiles.children.length;
          }
          errorFor(chatError,'');
          (surface?.hidden?body:surface)?.focus();
        }else{
          if(!window.confirm(chatForm.dataset.confirmWithdraw))return;
          action.disabled=true;
          sending=true;
          errorFor(chatError,'');
          try{
            const payload=await requestJson(action.dataset.url,{method:'DELETE',headers:{'Content-Type':'application/json'},body:JSON.stringify({revision})});
            if(payload.message)replaceMessages(payload.message);
            refreshCount(payload.total);
            if(editing?.id===id)cancelEdit();
          }catch(error){errorFor(chatError,error.message);action.disabled=false;}
          finally{sending=false;}
        }
      });
      attachButton?.addEventListener('click',()=>picker?.click());
      picker?.addEventListener('change',()=>{
        const files=Array.from(picker.files||[]);
        if (!fileNames) return;
        fileNames.replaceChildren();
        for (const file of files) {
          const item=document.createElement('span');
          item.textContent=file.name+' ('+Math.round(file.size/1024)+' KB)';
          fileNames.append(item);
        }
        fileNames.hidden=!files.length;
      });
      chatForm.addEventListener('submit',async event=>{
        if(event.defaultPrevented)return;
        event.preventDefault();
        if(sending)return;
        errorFor(chatError,'');
        // The shared support editor syncs its HTML source before this listener.
        const parsed=new DOMParser().parseFromString(body.value,'text/html');
        const text=parsed.body.textContent?.trim()||'';
        const hasMedia=Array.from(parsed.body.querySelectorAll('iframe,img,audio,video')).some(el=>{
          try {
            const src=new URL(el.getAttribute('src')||'');
            if(src.protocol!=='https:'||src.username||src.password)return false;
            if(el.localName!=='iframe')return true;
            return ['www.youtube-nocookie.com','youtube-nocookie.com','www.youtube.com','youtube.com']
              .includes(src.hostname) && /^\/embed\/[a-zA-Z0-9_-]{11}$/.test(src.pathname);
          } catch { return false; }
        });
        const count=picker?.files?.length||0;
        const retained=existingFiles?.querySelectorAll('input:not(:checked)').length||0;
        if(text.length<2&&!hasMedia&&count===0&&retained===0){
          errorFor(chatError,'Write a message, paste a YouTube link, or insert supported media.');
          return;
        }
        if(count>4||Array.from(picker.files||[]).reduce((s,f)=>s+f.size,0)>20*1024*1024){
          errorFor(chatError,'Choose up to four attachments, 20 MB combined.');
          return;
        }
        sending=true;
        submit.disabled=true;
        submit.setAttribute('aria-busy','true');
        try{
          const data=new FormData(chatForm);
          // Explicitly submit the synchronized value for dynamically cloned topic editors.
          data.set('message',body.value);
          if(topicId)data.set('topic',String(topicId));
          if(editing){data.set('_method','PATCH');data.set('revision',String(editing.revision));}
          const payload=await requestJson(editing?.url||chatForm.action,{method:'POST',body:data});
          if(payload.message){
            if(editing)replaceMessages(payload.message);
            else appendMessage(payload.message);
          }
          updateCursors();
          refreshCount(payload.total);
          scrollDown(true);
          if(editing)cancelEdit();
          else clearEditor();
          errorFor(chatError,'');
        }catch(error){errorFor(chatError,error.message);}
        finally{sending=false;submit.disabled=false;submit.removeAttribute('aria-busy');}
      });
    }

    };
    initChat(root.querySelector('#tracking-conversation'));
    root.addEventListener('tracking:initialize-chat',event=>initChat(event.target));

    const oncePanel=root.querySelector('#tracking-one-time');
    const onceForm=oncePanel?.querySelector('[data-once-form]');
    const onceError=oncePanel?.querySelector('[data-once-error]');
    const onceList=oncePanel?.querySelector('[data-once-list]');
    const onceStatus=oncePanel?.querySelector('[data-once-status]');
    const onceTimers=new WeakMap();

    onceForm?.addEventListener('submit',async event=>{
      event.preventDefault();
      const button=onceForm.querySelector('button[type="submit"]');
      if(button.disabled)return;
      button.disabled=true;errorFor(onceError,'');
      try{
        const payload=await requestJson(onceForm.action,{method:'POST',body:new FormData(onceForm)});
        onceList.querySelector('[data-once-empty]')?.remove();
        if(payload.note)onceList.insertAdjacentHTML('afterbegin',payload.note);
        onceForm.reset();
        onceForm.closest('details')?.removeAttribute('open');
        if(onceStatus)onceStatus.textContent='One-time note shared securely.';
      }catch(error){errorFor(onceError,error.message);}
      finally{button.disabled=false;}
    });

    oncePanel?.addEventListener('click',async event=>{
      const button=event.target.closest('[data-once-open],[data-once-revoke]');
      if(!button||button.disabled)return;
      const wrapper=button.closest('[data-once-id]');
      const reveal=wrapper?.querySelector('[data-once-reveal]');
      if(!wrapper)return;
      const opening=button.hasAttribute('data-once-open');
      if(opening&&!window.confirm('This note can only be opened once. Its contents will disappear from the server immediately after opening. Open now?'))return;
      if(!opening&&!window.confirm('Revoke this one-time note? It will no longer be accessible.'))return;
      button.disabled=true;errorFor(onceError,'');
      try{
        const payload=await requestJson(button.dataset.url,{method:'POST'});
        if(opening){
          if(reveal){
            reveal.textContent=payload.content||'';
            reveal.hidden=false;
            reveal.classList.add('is-visible');
            onceTimers.set(wrapper,window.setTimeout(()=>{
              reveal.textContent='';reveal.hidden=true;
              reveal.classList.remove('is-visible');
            },30000));
          }
          wrapper.querySelectorAll('[data-once-open],[data-once-revoke]').forEach(el=>el.remove());
          const meta=wrapper.querySelector('.tracking-once-item-top small');
          if(meta)meta.textContent='Opened · one-time access used';
          if(onceStatus)onceStatus.textContent='Opened. The note is now consumed and cannot be retrieved again.';
        }else{
          wrapper.querySelectorAll('[data-once-open],[data-once-revoke]').forEach(el=>el.remove());
          const meta=wrapper.querySelector('.tracking-once-item-top small');
          if(meta)meta.textContent='Revoked';
          if(onceStatus)onceStatus.textContent='One-time access revoked.';
        }
      }catch(error){
        errorFor(onceError,error.message);
        button.disabled=false;
      }
    });
    document.addEventListener('visibilitychange',()=>{
      if(!document.hidden)return;
      oncePanel?.querySelectorAll('[data-once-reveal]').forEach(element=>{
        element.textContent='';element.hidden=true;element.classList.remove('is-visible');
      });
    });
  });
})();

