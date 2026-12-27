/* Progressive project workspace tabs, native links and a floating private conversation. */
(() => {
  'use strict';
  document.addEventListener('DOMContentLoaded', () => {
    const root = document.querySelector('[data-v3-detail]');
    if (!root) return;
    const panels = [...root.querySelectorAll('[data-v3-panel]')];
    const links = [...root.querySelectorAll('[data-v3-tab]')];
    const nav = root.querySelector('[data-v3-tabs]');
    const keys = new Set(panels.map(panel => panel.id));
    const chat = root.querySelector('[data-v3-chat]');
    const chatToggles = [...root.querySelectorAll('[data-v3-chat-toggle]')];
    const close = chat?.querySelector('[data-v3-chat-close]');
    const launcher = root.querySelector('.v3-chat-launcher');
    const storageKey = 'bambodia-tracking-section:' + location.pathname;
    let active = root.dataset.v3Default;
    let returnFocus = null;
    let saved = null;
    try { saved = sessionStorage.getItem(storageKey); sessionStorage.removeItem(storageKey); } catch {}
    const destination = link => link.getAttribute('href')?.slice(1);
    nav?.setAttribute('role','tablist');
    links.forEach(link => {
      const id = destination(link);
      link.id = 'v3-tab-' + id;
      link.setAttribute('role','tab');
      link.setAttribute('aria-controls',id);
    });
    panels.forEach(panel => {
      panel.setAttribute('role','tabpanel');
      panel.setAttribute('aria-labelledby','v3-tab-'+panel.id);
      panel.tabIndex=0;
    });
    const closeDrawers = (except=null) => root.querySelectorAll('[data-v3-drawer][open]').forEach(el => {
      if (el !== except) el.open=false;
    });
    const show = (key, update=false, focus=false) => {
      if (!keys.has(key)) return;
      if (active !== key) closeDrawers();
      active=key;
      for (const panel of panels) panel.hidden=panel.id!==key;
      for (const link of links) {
        const selected=destination(link)===key;
        link.setAttribute('aria-selected',String(selected));
        link.tabIndex=selected?0:-1;
        if(selected) link.setAttribute('aria-current','page');
        else link.removeAttribute('aria-current');
        if(selected && focus) link.focus({preventScroll:true});
      }
      if (update && location.hash!=='#'+key) history.pushState(null,'','#'+key);
      if (focus) {
        const current = links.find(link => destination(link)===key);
        if (current && nav) {
          const offset=current.offsetLeft-nav.scrollLeft;
          if(offset<0 || offset+current.offsetWidth>nav.clientWidth) nav.scrollLeft=current.offsetLeft-8;
        }
      }
    };
    const setChat = (open, trigger=null, update=true) => {
      if (!chat) return;
      if(open){
        closeDrawers();
        returnFocus=trigger||launcher;
        chat.hidden=false;
        if(launcher)launcher.hidden=true;
        chatToggles.forEach(el=>el.setAttribute('aria-expanded','true'));
        const thread=chat.querySelector('[data-chat-thread]');
        if(thread)thread.scrollTop=thread.scrollHeight;
        chat.dispatchEvent(new CustomEvent('tracking:chat-open'));
        close?.focus({preventScroll:true});
        if(update && location.hash!== '#tracking-conversation') history.pushState(null,'','#tracking-conversation');
      } else {
        chat.hidden=true;
        if(launcher)launcher.hidden=false;
        chatToggles.forEach(el=>el.setAttribute('aria-expanded','false'));
        if(update && (location.hash==='#tracking-conversation'||location.hash.startsWith('#tracking-message-')))history.replaceState(null,'','#'+active);
        if(trigger) (returnFocus?.isConnected && !returnFocus.closest('[hidden]') ? returnFocus : launcher)?.focus({preventScroll:true});
      }
    };
    const hashKey = () => decodeURIComponent(location.hash.slice(1));
    const fromHash = (initial=false) => {
      let key='';
      try { key=hashKey(); } catch {}
      if (key==='tracking-conversation'||key.startsWith('tracking-message-')) {
        if(initial)show(keys.has(saved)?saved:root.dataset.v3Default);
        setChat(true,null,false);
      } else {
        show(keys.has(key)?key:initial&&keys.has(saved)?saved:root.dataset.v3Default);
        setChat(false,null,false);
      }
    };
    root.classList.add('v3-enhanced');
    fromHash(true);
    root.addEventListener('click', event=>{
      const jump=event.target.closest('[data-v3-tab],[data-v3-jump],[data-v3-chat-toggle]');
      if(!jump||!root.contains(jump))return;
      const dest=destination(jump);
      if(jump.hasAttribute('data-v3-chat-toggle')){
        event.preventDefault();setChat(chat?.hidden!==false,jump);
      }else if(keys.has(dest)){
        event.preventDefault();show(dest,true,true);
      }
    });
    close?.addEventListener('click',()=>setChat(false,close));
    nav?.addEventListener('keydown',event=>{
      if(!['ArrowRight','ArrowLeft','Home','End'].includes(event.key))return;
      const current=links.indexOf(document.activeElement);
      if(current<0)return;
      event.preventDefault();
      const next=event.key==='Home'?0:event.key==='End'?links.length-1:(current+(event.key==='ArrowRight'?1:-1)+links.length)%links.length;
      show(destination(links[next]),true,true);
    });
    root.addEventListener('submit', event=>{
      if(event.defaultPrevented||event.target.closest('[data-v3-chat]'))return;
      const panel=event.target.closest('[data-v3-panel]');
      if(panel)try{sessionStorage.setItem(storageKey,panel.id)}catch{}
    });
    root.querySelectorAll('[data-v3-drawer]').forEach(drawer=>{
      drawer.addEventListener('toggle',()=>{
        if(!drawer.open)return;
        closeDrawers(drawer);
        if(chat && !chat.hidden)setChat(false,null,false);
      });
    });
    document.addEventListener('keydown',event=>{
      if(event.key!=='Escape'||event.defaultPrevented||document.querySelector('dialog[open]'))return;
      const drawer=root.querySelector('[data-v3-drawer][open]');
      if(drawer){drawer.open=false;drawer.querySelector('summary')?.focus();event.preventDefault();}
      else if(chat&&!chat.hidden){setChat(false,close);event.preventDefault();}
    });
    window.addEventListener('popstate',()=>fromHash());
    window.addEventListener('hashchange',()=>fromHash());
  });
})();
