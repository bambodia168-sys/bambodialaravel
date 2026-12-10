(() => {
'use strict';
function setup(root){
  const $=s=>root.querySelector(s);
  const video=$('[data-hc-video]'),shell=$('[data-hc-player]'),media=$('[data-hc-media]'),playlist=$('[data-hc-playlist]');
  const startScreen=$('[data-hc-start-screen]'),start=$('[data-hc-start]'),status=$('[data-hc-status]');
  const player=shell.closest('.hc-player'),toggle=$('[data-hc-toggle]'),seek=$('[data-hc-seek]'),time=$('[data-hc-time]'),mute=$('[data-hc-mute]'),volume=$('[data-hc-volume]');
  const prev=$('[data-hc-prev]'),next=$('[data-hc-next]'),speed=$('[data-hc-speed]'),pip=$('[data-hc-pip]'),full=$('[data-hc-fullscreen]');
  const preview=root.dataset.hcPreview==='1',reduce=matchMedia('(prefers-reduced-motion: reduce)');
  const enabled=name=>root.dataset['hc'+name]==='1';
  let tracks=[],index=0,visible=false,wanted=!preview&&enabled('Autoplay')&&!reduce.matches,manual=false,suspended=false,switching=false,pending=false,rate=1,attempt=0;
  const fmt=name=>name.replace(/\.[^.]+$/,'');
  const inPlayer=()=>document.pictureInPictureElement===video||document.fullscreenElement===player||document.fullscreenElement===shell||document.fullscreenElement===video||Boolean(video.webkitDisplayingFullscreen);
  const viewable=()=>inPlayer()||(visible&&!document.hidden);
  const note=text=>{status.textContent=text};
  const stamp=seconds=>{const s=Math.floor(Number.isFinite(seconds)?Math.max(0,seconds):0);return Math.floor(s/60)+':'+String(s%60).padStart(2,'0');};
  function syncControls(){
    const playing=!video.paused&&!video.ended,valid=Number.isFinite(video.duration)&&video.duration>0;
    const label=playing?'Pause':'Play';
    toggle.setAttribute('aria-label',label);toggle.title=label;
    $('[data-hc-play-icon]').hidden=playing;$('[data-hc-pause-icon]').hidden=!playing;
    seek.disabled=!valid;seek.value=valid?String(Math.round(1000*video.currentTime/video.duration)):'0';
    time.textContent=stamp(video.currentTime)+' / '+stamp(video.duration);
    seek.setAttribute('aria-valuetext',time.textContent);
    const silent=video.muted||video.volume===0, soundLabel=silent?'Unmute':'Mute';
    mute.setAttribute('aria-label',soundLabel);mute.title=soundLabel;
    $('[data-hc-sound]').hidden=silent;$('[data-hc-silent]').hidden=!silent;
    volume.value=String(video.muted?0:video.volume);
  }
  function refresh(){
    tracks=Array.from(playlist.querySelectorAll('[data-hc-track]'));
    tracks.forEach((t,i)=>{t.dataset.selected=String(i===index);});
    toggle.disabled=!tracks.length;
    syncControls();
    start.disabled=!tracks.length;
    prev.disabled=tracks.length<2||(!enabled('Repeat')&&index===0);
    next.disabled=tracks.length<2||(!enabled('Repeat')&&index===tracks.length-1);
    pip.hidden=!(document.pictureInPictureEnabled&&typeof video.requestPictureInPicture==='function');
    full.hidden=!(document.fullscreenEnabled&&typeof player.requestFullscreen==='function')&&typeof video.webkitEnterFullscreen!=='function';
  }
  function source(i){
    if(!tracks[i])return false;
    index=i;const url=tracks[i].dataset.src;
    if(!url)return false;
    if(video.getAttribute('src')!==url){
      switching=true;attempt++;pending=false;
      video.src=url;video.preload='metadata';video.load();video.playbackRate=rate;
    }
    video.setAttribute('aria-label',fmt(tracks[i].dataset.name||'Campaign video'));
    refresh();return true;
  }
  function play(user=false){
    if(user){manual=true;wanted=true;}
    if(!wanted||!viewable()||!tracks.length||pending)return;
    suspended=false;
    if(!source(index))return;
    if(!video.paused&&!video.ended){startScreen.hidden=true;return;}
    const ticket=++attempt;pending=true;
    // Keep this call synchronous with manual clicks for browser activation.
    const result=video.play();
    Promise.resolve(result).then(()=>{
      if(ticket!==attempt)return;
      pending=false;startScreen.hidden=true;note('');
      if(!viewable())reconcile();
    }).catch(()=>{
      if(ticket!==attempt)return;
      pending=false;switching=false;
      if(!viewable())return;
      wanted=false;startScreen.hidden=false;note('Playback is paused. Select Play campaign to continue.');
    });
  }
  function reconcile(){
    if(!viewable()){
      suspended=true;
      if(!video.paused||pending){attempt++;pending=false;video.pause();}
      return;
    }
    suspended=false;
    if(wanted)play();
  }
  function choose(i){
    if(!tracks[i])return;
    manual=true;wanted=true;note('');if(source(i))play(true);
  }
  function step(offset){
    if(!tracks.length)return;
    let n=index+offset;
    if(n<0||n>=tracks.length){if(!enabled('Repeat'))return;n=(n+tracks.length)%tracks.length;}
    choose(n);
  }
  video.defaultMuted=enabled('Muted');video.muted=enabled('Muted');
  start.addEventListener('click',()=>play(true));
  prev.addEventListener('click',()=>step(-1));next.addEventListener('click',()=>step(1));
  toggle.addEventListener('click',()=>{
    if(!video.paused&&!video.ended){wanted=false;attempt++;pending=false;video.pause();syncControls();}
    else play(true);
  });
  seek.addEventListener('input',()=>{if(Number.isFinite(video.duration)&&video.duration>0)video.currentTime=Number(seek.value)*video.duration/1000;});
  mute.addEventListener('click',()=>{if(video.muted||video.volume===0){if(video.volume===0)video.volume=1;video.muted=false;}else video.muted=true;syncControls();});
  volume.addEventListener('input',()=>{video.volume=Number(volume.value);video.muted=video.volume===0;syncControls();});
  ['timeupdate','durationchange','volumechange','emptied','seeking','seeked'].forEach(event=>video.addEventListener(event,syncControls));
  speed.addEventListener('change',()=>{rate=Number(speed.value);video.playbackRate=rate;});
  video.addEventListener('ratechange',()=>{if(!switching){rate=video.playbackRate;if([...speed.options].some(o=>Number(o.value)===rate))speed.value=String(rate);}});
  video.addEventListener('loadedmetadata',()=>{video.playbackRate=rate;switching=false;refresh();});
  video.addEventListener('play',()=>{wanted=true;startScreen.hidden=true;refresh();if(!viewable())reconcile();});
  video.addEventListener('pause',()=>{if(!suspended&&!switching&&!video.ended&&!video.error)wanted=false;refresh();});
  video.addEventListener('ended',()=>{
    if(!enabled('Continuous')){wanted=false;refresh();return;}
    let n=index+1;
    if(n>=tracks.length){if(!enabled('Repeat')){wanted=false;refresh();return;}n=0;}
    wanted=true;if(viewable()){source(n);play();}else{index=n;refresh();}
  });
  video.addEventListener('error',()=>{switching=false;pending=false;wanted=false;startScreen.hidden=false;note('Video temporarily unavailable. Try again or choose another video.');});
  shell.querySelector('[data-player-retry]')?.addEventListener('click',()=>{
    if(preview){shell.querySelector('[data-player-recovery]').hidden=true;source(index);video.load();play(true);}
  });
  pip.addEventListener('click',async()=>{try{if(document.pictureInPictureElement===video)await document.exitPictureInPicture();else await video.requestPictureInPicture();}catch{note('Picture in picture is unavailable until the video is loaded.')}});
  full.addEventListener('click',async()=>{try{if(document.fullscreenElement)await document.exitFullscreen();else if(player.requestFullscreen)await player.requestFullscreen();else video.webkitEnterFullscreen();}catch{note('Fullscreen is unavailable in this browser.')}});
  document.addEventListener('fullscreenchange',reconcile);document.addEventListener('visibilitychange',reconcile);
  ['enterpictureinpicture','leavepictureinpicture','webkitbeginfullscreen','webkitendfullscreen'].forEach(event=>video.addEventListener(event,reconcile));
  reduce.addEventListener?.('change',()=>{if(reduce.matches&&!manual){wanted=false;video.pause();refresh();}});
  if('IntersectionObserver' in window){
    const observer=new IntersectionObserver(entries=>{visible=entries.some(e=>e.isIntersecting&&e.intersectionRatio>=.35);reconcile();},{threshold:[0,.35]});
    observer.observe(shell);
  }else{
    const check=()=>{const r=shell.getBoundingClientRect();visible=r.top<innerHeight&&r.bottom>0;reconcile();};addEventListener('scroll',check,{passive:true});addEventListener('resize',check);check();
  }
  function replaceTracks(items){
    wanted=false;manual=false;suspended=true;switching=true;attempt++;pending=false;
    video.pause();video.removeAttribute('src');video.preload='none';video.load();
    index=0;startScreen.hidden=false;playlist.replaceChildren();
    items.forEach(item=>{
      const b=document.createElement('span');b.dataset.hcTrack='';b.dataset.src=item.src;b.dataset.id=item.id;b.dataset.name=item.name;playlist.append(b);
    });
    video.defaultMuted=enabled('Muted');video.muted=enabled('Muted');note(items.length?'':'Select videos to preview.');refresh();
  }
  // The dedicated Bambo controls must never compete with browser controls.
  // If the optional Plyr engine initializes, its own single toolbar takes over.
  if(preview||shell.dataset.hcEngine==='bambo')video.controls=false;
  refresh();
  return {replaceTracks,video};
}
function editor(form,root,player){
  const frame=document.querySelector('[data-hc-preview-frame]'),theme=document.querySelector('[data-hc-preview-theme]'),mobile=document.querySelector('[data-hc-mobile]'),account=document.querySelector('[data-hc-preview-account]');
  const dirty=document.querySelector('[data-hc-dirty]'),slots=Array.from(form.querySelectorAll('[data-hc-slot]'));
  let member=false,last='';
  const get=name=>form.querySelector('[name="'+name+'"]')?.value||'';
  const checked=name=>form.querySelector('input[type=checkbox][name="'+name+'"]')?.checked;
  function update(mark=true){
    for(const key of ['kicker','headline','description'])root.querySelector('[data-hc-'+key+']').textContent=get(key);
    root.querySelector('[data-hc-primary]').textContent=get(member?'member_primary':'guest_primary');
    root.querySelector('[data-hc-secondary]').textContent=get(member?'member_secondary':'guest_secondary');
    for(const [data,field] of [['hcLayout','layout'],['hcLight','light_palette'],['hcDark','dark_palette']])root.dataset[data]=get(field);
    for(const key of ['autoplay','continuous','repeat','muted'])root.dataset['hc'+key[0].toUpperCase()+key.slice(1)]=checked(key)?'1':'0';
    const items=slots.map(s=>s.selectedOptions[0]).filter(o=>o&&o.value&&o.dataset.preview).map(o=>({id:o.value,src:o.dataset.preview,name:o.dataset.title}));
    const fingerprint=JSON.stringify(items);
    if(fingerprint!==last){last=fingerprint;player.replaceTracks(items);} 
    if(mark)dirty.hidden=false;
  }
  form.addEventListener('input',()=>update());form.addEventListener('change',e=>{update();if(e.target.name==='muted')player.video.muted=checked('muted');});
  form.addEventListener('click',e=>{const b=e.target.closest('[data-hc-order]');if(!b)return;const i=slots.indexOf(b.closest('.hc-slot').querySelector('select')),j=i+Number(b.dataset.hcOrder);if(slots[j]){[slots[i].value,slots[j].value]=[slots[j].value,slots[i].value];update();}});
  theme.addEventListener('click',()=>{const dark=frame.dataset.hcForceTheme==='dark';frame.dataset.hcForceTheme=dark?'light':'dark';theme.textContent=dark?'Dark preview':'Light preview';});
  mobile.addEventListener('click',()=>{const active=frame.classList.toggle('hc-mobile');mobile.textContent=active?'Desktop preview':'Mobile preview';mobile.setAttribute('aria-pressed',String(active));});
  account.addEventListener('click',()=>{member=!member;account.textContent=member?'Guest preview':'Member preview';update(false);});
  update(false);
}
document.querySelectorAll('[data-hc-root]').forEach(root=>{
  const player=setup(root),form=document.querySelector('[data-hc-form]');
  if(form&&root.dataset.hcPreview==='1')editor(form,root,player);
});
})();
