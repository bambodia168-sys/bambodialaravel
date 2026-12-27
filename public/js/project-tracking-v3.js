/* Responsive project section rail and private, independent topic windows. */
(() => {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-v3-detail]');
    if (!root) return;
    const panels = [...root.querySelectorAll('[data-v3-panel]')];
    const links = [...root.querySelectorAll('[data-v3-tab]')];
    const nav = root.querySelector('[data-v3-tabs]');
    const sectionToggle = nav?.querySelector('[data-section-toggle]');
    const sectionLabel = nav?.querySelector('[data-section-label]');
    const keys = new Set(panels.map(panel => panel.id));
    const general = root.querySelector('#tracking-conversation');
    const launcher = root.querySelector('.v3-chat-launcher');
    const directory = root.querySelector('[data-chat-directory]');
    const template = root.querySelector('[data-chat-window-template]');
    const windows = new Map(general ? [[0,general]] : []);
    const mobile = window.matchMedia('(max-width: 640px)');
    const storageKey = 'bambodia-tracking-section:' + location.pathname;
    let active = root.dataset.v3Default;
    let saved = null;
    let z=1700;
    let currentWindow=null;
    let returnFocus=null;
    let directoryReturn=null;
    let topicData=[];
    let directoryLoading=false;
    let editingTopic=null;
    try { saved = sessionStorage.getItem(storageKey); sessionStorage.removeItem(storageKey); } catch {}
    const destination = link => link.getAttribute('href')?.slice(1);
    nav?.setAttribute('role','tablist');
    nav?.setAttribute('aria-orientation','vertical');
    links.forEach(link => {
      const id=destination(link);
      link.id='v3-tab-'+id;
      link.setAttribute('role','tab');
      link.setAttribute('aria-controls',id);
    });
    panels.forEach(panel => {
      panel.setAttribute('role','tabpanel');
      panel.setAttribute('aria-labelledby','v3-tab-'+panel.id);
      panel.tabIndex=0;
    });
    const closeDrawers=(except=null)=>root.querySelectorAll('[data-v3-drawer][open]').forEach(el=>{
      if(el!==except)el.open=false;
    });
    const expandMenu=open=>{
      nav?.classList.toggle('is-expanded',open);
      sectionToggle?.setAttribute('aria-expanded',String(open));
    };
    const show=(key,update=false,focus=false)=>{
      if(!keys.has(key))return;
      if(active!==key)closeDrawers();
      active=key;
      for(const panel of panels)panel.hidden=panel.id!==key;
      const phoneMenu=mobile.matches;
      for(const link of links){
        const selected=destination(link)===key;
        link.setAttribute('aria-selected',String(selected));
        link.tabIndex=selected?0:-1;
        if(selected){
          link.setAttribute('aria-current','page');
          if(sectionLabel)sectionLabel.textContent=link.textContent.trim();
          if(focus&&!phoneMenu)link.focus({preventScroll:true});
        }else link.removeAttribute('aria-current');
      }
      if(update&&location.hash!=='#'+key)history.pushState(null,'','#'+key);
      if(focus&&phoneMenu)sectionToggle?.focus({preventScroll:true});
      expandMenu(false);
    };
    sectionToggle?.addEventListener('click',()=>expandMenu(sectionToggle.getAttribute('aria-expanded')!=='true'));
    nav?.addEventListener('keydown',event=>{
      if(!['ArrowDown','ArrowUp','ArrowRight','ArrowLeft','Home','End'].includes(event.key))return;
      const current=links.indexOf(document.activeElement);
      if(current<0)return;
      event.preventDefault();
      const next=event.key==='Home'?0:event.key==='End'?links.length-1:(current+(['ArrowRight','ArrowDown'].includes(event.key)?1:-1)+links.length)%links.length;
      if(mobile.matches){
        // Keep the compact menu expanded while moving focus, then Enter chooses a section.
        links[current].tabIndex=-1;links[next].tabIndex=0;links[next].focus();
      }else show(destination(links[next]),true,true);
    });

    const csrf=document.querySelector('meta[name="csrf-token"]')?.content||'';
    const topicRequest=async(path='',data=null,method='GET')=>{
      const response=await fetch(general.dataset.topicUrl+path,{method,credentials:'same-origin',cache:'no-store',
        headers:{Accept:'application/json','X-CSRF-TOKEN':csrf,'X-Requested-With':'XMLHttpRequest',...(data?{'Content-Type':'application/json'}:{})},
        ...(data?{body:JSON.stringify(data)}:{})});
      const result=await response.json().catch(()=>({}));
      if(!response.ok)throw new Error(Object.values(result.errors||{}).flat()[0]||result.message||directory.dataset.error);
      return result;
    };
    const topicError=message=>{
      if(!directory)return;
      const el=directory.querySelector('[data-topic-error]');
      el.textContent=message;el.hidden=!message;
    };
    const visibleWindows=()=>[...windows.values()].filter(el=>!el.hidden);
    const focusWindow=box=>{
      currentWindow=box;
      box.style.zIndex=String(++z);
      // Cap the stack beneath drawers and below the topic directory.
      if(z>=1850){z=1700;visibleWindows().sort((a,b)=>Number(a.style.zIndex)-Number(b.style.zIndex)).forEach(el=>el.style.zIndex=String(++z));}
    };
    const updateLauncher=()=>{
      const any=visibleWindows().length>0;
      root.querySelectorAll('[data-v3-chat-toggle]').forEach(el=>el.setAttribute('aria-expanded',String(any)));
    };
    const viewportBounds=()=>({width:document.documentElement.clientWidth,height:window.innerHeight});
    const place=(box,left,top,width,height)=>{
      if(mobile.matches)return;
      const view=viewportBounds(), margin=12;
      const w=Math.min(view.width-2*margin,Math.max(320,width));
      const h=Math.min(view.height-2*margin,Math.max(370,height));
      box.style.width=w+'px';box.style.height=h+'px';
      box.style.left=Math.max(margin,Math.min(left,view.width-w-margin))+'px';
      box.style.top=Math.max(margin,Math.min(top,view.height-h-margin))+'px';
      box.style.right='auto';box.style.bottom='auto';
    };
    const clearGeometry=box=>['width','height','left','top','right','bottom'].forEach(prop=>box.style.removeProperty(prop));
    const closeWindow=(box,restore=true)=>{
      box.hidden=true;box.classList.remove('is-minimized');
      if(currentWindow===box)currentWindow=visibleWindows().at(-1)||null;
      updateLauncher();
      if(restore){
        if(!visibleWindows().length&&(location.hash==='#tracking-conversation'||location.hash.startsWith('#tracking-message-')))
          {const address=new URL(location.href);address.hash=active;address.searchParams.delete('conversation');history.replaceState(null,'',address);}
        (currentWindow?.querySelector('[data-chat-drag]')||((returnFocus?.isConnected&&!returnFocus.closest('[hidden]'))?returnFocus:launcher))?.focus({preventScroll:true});
      }
    };
    const closeDirectory=restore=>{
      if(!directory)return;
      directory.hidden=true;
      if(restore)(directoryReturn?.isConnected&&!directoryReturn.closest('[hidden]')?directoryReturn:launcher)?.focus({preventScroll:true});
    };
    const enableWindow=box=>{
      const header=box.querySelector('[data-chat-drag]');
      const resize=box.querySelector('[data-chat-resize]');
      let previousGeometry=null;
      let drag=null;
      box.addEventListener('pointerdown',()=>focusWindow(box));
      box.addEventListener('focusin',()=>focusWindow(box));
      box.querySelector('[data-v3-chat-close]').addEventListener('click',()=>closeWindow(box));
      box.querySelector('[data-chat-directory-toggle]').addEventListener('click',event=>openDirectory(event.currentTarget));
      box.querySelector('[data-chat-minimize]').addEventListener('click',event=>{
        if(mobile.matches){closeWindow(box);return;}
        if(box.classList.contains('is-minimized')){
          box.classList.remove('is-minimized');event.currentTarget.setAttribute('aria-pressed','false');
          box.dispatchEvent(new CustomEvent('tracking:chat-open'));
        }else{
          box.classList.add('is-minimized');event.currentTarget.setAttribute('aria-pressed','true');
        }
      });
      box.querySelector('[data-chat-maximize]').addEventListener('click',event=>{
        if(mobile.matches)return;
        const b=box.getBoundingClientRect(),view=viewportBounds();
        if(previousGeometry){place(box,...previousGeometry);previousGeometry=null;event.currentTarget.setAttribute('aria-pressed','false');}
        else{previousGeometry=[b.x,b.y,b.width,b.height];place(box,12,12,view.width-24,view.height-24);event.currentTarget.setAttribute('aria-pressed','true');}
      });
      const begin=(event,mode)=>{
        if(mobile.matches||event.button!==0||box.classList.contains('is-minimized')&&mode==='resize')return;
        if(mode==='move'&&event.target.closest('button,a,input,select,textarea'))return;
        const b=box.getBoundingClientRect();
        drag={mode,pointer:event.pointerId,x:event.clientX,y:event.clientY,rect:b};
        event.currentTarget.setPointerCapture(event.pointerId);
        box.classList.add('is-moving');event.preventDefault();
      };
      const move=event=>{
        if(!drag||drag.pointer!==event.pointerId)return;
        const {rect:r,mode}=drag,dx=event.clientX-drag.x,dy=event.clientY-drag.y;
        if(mode==='move')place(box,r.x+dx,r.y+dy,r.width,box.classList.contains('is-minimized')?parseFloat(box.style.height)||540:r.height);
        else place(box,r.x,r.y,r.width+dx,r.height+dy);
      };
      const end=()=>{drag=null;box.classList.remove('is-moving');};
      for(const [element,mode] of [[header,'move'],[resize,'resize']]){
        element.addEventListener('pointerdown',event=>begin(event,mode));
        element.addEventListener('pointermove',move);
        element.addEventListener('pointerup',end);element.addEventListener('pointercancel',end);element.addEventListener('lostpointercapture',end);
        element.addEventListener('keydown',event=>{
          if(mobile.matches||event.target!==element||!['ArrowLeft','ArrowRight','ArrowUp','ArrowDown'].includes(event.key))return;
          const r=box.getBoundingClientRect(),dx=event.key==='ArrowRight'?24:event.key==='ArrowLeft'?-24:0,dy=event.key==='ArrowDown'?24:event.key==='ArrowUp'?-24:0;
          if(mode==='move')place(box,r.x+dx,r.y+dy,r.width,r.height);
          else place(box,r.x,r.y,r.width+dx,r.height+dy);
          event.preventDefault();
        });
      }
    };
    const createWindow=topic=>{
      const box=template.content.firstElementChild.cloneNode(true);
      const prefix='tracking-topic-'+topic.id;
      for(const node of [box,...box.querySelectorAll('*')]){
        for(const attr of ['id','for','aria-labelledby','aria-controls']){
          const value=node.getAttribute(attr);
          if(value?.includes('tracking-topic-template'))node.setAttribute(attr,value.replaceAll('tracking-topic-template',prefix));
        }
      }
      box.dataset.chatTopic=String(topic.id);box.hidden=true;
      // Never copy flashed input or a General draft into another conversation.
      box.querySelectorAll('[data-ticket-message],[data-ticket-source-panel]').forEach(el=>{el.value='';el.defaultValue='';});
      box.querySelectorAll('[data-ticket-surface]').forEach(el=>el.replaceChildren());
      box.querySelector('[data-chat-title]').textContent=topic.title;
      general.after(box);
      windows.set(topic.id,box);
      box.dispatchEvent(new CustomEvent('tracking:initialize-editor',{bubbles:true}));
      box.dispatchEvent(new CustomEvent('tracking:initialize-chat',{bubbles:true}));
      enableWindow(box);
      box.dispatchEvent(new CustomEvent('tracking:chat-state',{detail:topic}));
      return box;
    };
    const openWindow=(topic,trigger=null,update=true)=>{
      if(!general)return;
      const id=Number(topic.id);
      let box=windows.get(id);
      if(!box)box=createWindow(topic);
      const others=visibleWindows().filter(el=>el!==box);
      if(!mobile.matches&&others.length>=3&&box.hidden){topicError(directory.dataset.windowLimit);return;}
      if(mobile.matches)others.forEach(el=>closeWindow(el,false));
      closeDrawers();
      returnFocus=trigger||launcher;
      const wasHidden=box.hidden;
      box.hidden=false;box.classList.remove('is-minimized');
      box.querySelector('[data-chat-minimize]').setAttribute('aria-pressed','false');
      if(!mobile.matches&&wasHidden){
        if(box.style.left){
          // A hidden window may have been positioned on a larger viewport.
          // Re-clamp saved geometry before showing it, including its close controls.
          const r=box.getBoundingClientRect();
          place(box,r.x,r.y,r.width,r.height);
        }else{
          const v=viewportBounds(),w=Math.min(410,v.width-24),h=Math.min(550,v.height-92);
          // Prefer non-overlapping windows on spacious desktops; cascade on smaller displays.
          const tile=others.length*(w+12);
          const fits=v.width-w-18-tile>=12;
          const offset=fits?tile:others.length*42;
          place(box,v.width-w-18-offset,v.height-h-76-(fits?0:others.length*34),w,h);
        }
      }
      focusWindow(box);updateLauncher();closeDirectory(false);
      box.dispatchEvent(new CustomEvent('tracking:chat-open'));
      box.querySelector('[data-chat-thread]').scrollTop=box.querySelector('[data-chat-thread]').scrollHeight;
      box.querySelector('[data-v3-chat-close]').focus({preventScroll:true});
      if(update){
        const address=new URL(location.href);address.hash='tracking-conversation';
        if(id)address.searchParams.set('conversation',String(id));else address.searchParams.delete('conversation');
        if(address.href!==location.href)history.pushState(null,'',address);
      }
    };
    const topicForm=directory?.querySelector('[data-new-topic]');
    const createInput=topicForm?.querySelector('input');
    const formLabel=topicForm?.querySelector('label');
    const createCaption=formLabel?.firstChild?.textContent;
    const createButton=topicForm?.querySelector('button');
    const createButtonMarkup=createButton?.innerHTML;
    const renderDirectory=payload=>{
      topicData=payload.topics||[];
      const list=directory.querySelector('[data-topic-list]');
      list.replaceChildren();
      for(const topic of topicData){
        const row=document.createElement('div');row.className='v4-topic-row';
        const button=document.createElement('button');button.type='button';button.className='v4-topic-open';
        button.dataset.openTopic=String(topic.id);
        const title=document.createElement('strong');title.textContent=topic.title;
        const info=document.createElement('small');info.textContent=(topic.archived?directory.dataset.archived+' · ':'')+String(topic.total);
        button.append(title,info);
        button.addEventListener('click',()=>openWindow(topic,button));
        row.append(button);
        if(topic.can_manage){
          for(const [action,label] of [['rename',directory.dataset.rename],[topic.archived?'restore':'archive',topic.archived?directory.dataset.restore:directory.dataset.archive]]){
            const control=document.createElement('button');control.type='button';control.className='v4-topic-action';control.textContent=label;
            control.dataset.topicAction=action;control.dataset.topicId=String(topic.id);
            control.addEventListener('click',async()=>{
              if(action==='rename'){
                editingTopic=topic.id;topicForm.hidden=false;formLabel.firstChild.textContent=directory.dataset.rename;
                createButton.textContent=directory.dataset.rename;createInput.value=topic.title;createInput.focus();return;
              }
              if(action==='archive'&&!window.confirm(directory.dataset.archiveConfirm))return;
              control.disabled=true;
              try{renderDirectory(await topicRequest('/'+topic.id,{archived:action==='archive'},'PATCH'));topicError('');}
              catch(error){topicError(error.message);control.disabled=false;}
            });
            row.append(control);
          }
        }
        list.append(row);
        const box=windows.get(topic.id);
        if(box){box.querySelector('[data-chat-title]').textContent=topic.title;box.dispatchEvent(new CustomEvent('tracking:chat-state',{detail:topic}));}
      }
      editingTopic=null;topicForm.hidden=!payload.can_create;createInput.value='';
      formLabel.firstChild.textContent=createCaption;createButton.innerHTML=createButtonMarkup;
    };
    const openDirectory=async(trigger=null,desiredId=null)=>{
      if(!directory)return;
      directoryReturn=trigger||launcher;
      directory.hidden=false;
      directory.querySelector('[data-directory-close]').focus({preventScroll:true});
      if(directoryLoading)return;
      directoryLoading=true;topicError('');
      try{
        const payload=await topicRequest();renderDirectory(payload);
        if(desiredId!==null){
          const target=topicData.find(t=>t.id===desiredId);
          if(target)openWindow(target,trigger,false);
          else topicError(directory.dataset.error);
        }
      }catch(error){topicError(error.message);}
      finally{directoryLoading=false;}
    };
    directory?.querySelector('[data-directory-close]').addEventListener('click',()=>closeDirectory(true));
    topicForm?.addEventListener('submit',async event=>{
      event.preventDefault();createButton.disabled=true;topicError('');
      try{
        const updating=editingTopic!==null;
        const result=await topicRequest(updating?'/'+editingTopic:'',{title:createInput.value.trim()},updating?'PATCH':'POST');
        renderDirectory(result);
        if(!updating){const topic=topicData.find(t=>t.id===result.id);if(topic)openWindow(topic,launcher);}
      }catch(error){topicError(error.message);}
      finally{createButton.disabled=false;}
    });
    if(general){general.hidden=true;enableWindow(general);}
    const fromHash=(initial=false)=>{
      let key='';try{key=decodeURIComponent(location.hash.slice(1));}catch{}
      if(key==='tracking-conversation'||key.startsWith('tracking-message-')){
        if(initial)show(keys.has(saved)?saved:root.dataset.v3Default);
        const topic=Number(new URLSearchParams(location.search).get('conversation')||0);
        if(Number.isSafeInteger(topic)&&topic>0)openDirectory(launcher,topic);
        else if(general)openWindow({id:0},null,false);
      }else{
        show(keys.has(key)?key:initial&&keys.has(saved)?saved:root.dataset.v3Default);
      }
    };
    root.classList.add('v3-enhanced');
    fromHash(true);
    root.addEventListener('click',event=>{
      const jump=event.target.closest('[data-v3-tab],[data-v3-jump],[data-v3-chat-toggle]');
      if(!jump||!root.contains(jump))return;
      const dest=destination(jump);
      if(jump.hasAttribute('data-v3-chat-toggle')){
        event.preventDefault();
        if(visibleWindows().length||windows.size>1)openDirectory(jump);
        else openWindow({id:0},jump);
      }else if(keys.has(dest)){event.preventDefault();show(dest,true,true);}
    });
    root.addEventListener('submit',event=>{
      if(event.defaultPrevented||event.target.closest('[data-v3-chat]'))return;
      const panel=event.target.closest('[data-v3-panel]');
      if(panel)try{sessionStorage.setItem(storageKey,panel.id)}catch{}
    });
    root.querySelectorAll('[data-v3-drawer]').forEach(drawer=>drawer.addEventListener('toggle',()=>{
      if(!drawer.open)return;
      closeDrawers(drawer);visibleWindows().forEach(box=>closeWindow(box,false));closeDirectory(false);
    }));
    document.addEventListener('keydown',event=>{
      if(event.key!=='Escape'||event.defaultPrevented||document.querySelector('dialog[open]'))return;
      if(directory&&!directory.hidden){closeDirectory(true);event.preventDefault();return;}
      const drawer=root.querySelector('[data-v3-drawer][open]');
      if(drawer){drawer.open=false;drawer.querySelector('summary')?.focus();event.preventDefault();}
      else if(currentWindow&&!currentWindow.hidden){closeWindow(currentWindow);event.preventDefault();}
      else if(nav?.classList.contains('is-expanded')){expandMenu(false);sectionToggle?.focus();}
    });
    const resizeWindows=()=>{
      if(mobile.matches){
        const keep=currentWindow&&!currentWindow.hidden?currentWindow:visibleWindows().at(-1);
        for(const box of windows.values()){clearGeometry(box);box.classList.remove('is-minimized');if(box!==keep&&!box.hidden)closeWindow(box,false);}
      }else for(const box of visibleWindows()){
        if(!box.style.left)continue;
        const r=box.getBoundingClientRect();
        place(box,r.x,r.y,r.width,box.classList.contains('is-minimized')?parseFloat(box.style.height)||550:r.height);
      }
    };
    window.addEventListener('resize',resizeWindows);
    mobile.addEventListener('change',resizeWindows);
    window.addEventListener('popstate',()=>fromHash());
    window.addEventListener('hashchange',()=>fromHash());
  });
})();
