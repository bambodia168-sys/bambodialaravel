(()=>{'use strict';
const root=document.querySelector('[data-hb-manager]');if(!root)return;
const form=root.querySelector('[data-hb-form]'),preview=root.querySelector('[data-hb-preview]');
const get=name=>form.querySelector('[name="'+name+'"]:not([type=hidden])');
const hex=(value,fallback)=>/^#[0-9a-f]{6}$/i.test(value)?value:fallback;
const number=(value,max,fallback)=>Number.isFinite(Number(value))?Math.min(max,Math.max(0,Number(value))):fallback;
const positions=['center','left','right','top','bottom','top left','top right','bottom left','bottom right'];
function image(name){const value=get(name).selectedOptions[0]?.dataset.preview;if(!value)return 'none';try{const url=new URL(value,location.href);if(url.origin!==location.origin)return 'none';return 'url('+JSON.stringify(url.href)+')';}catch{return 'none';}}
function render(){
 const type=get('type').value;
 for(const el of form.querySelectorAll('[data-hb-group]')){const group=el.dataset.hbGroup;el.hidden=!(group===type||(group==='color'&&(type==='solid'||type==='gradient')));}
 const dark=root.dataset.themeMode==='dark', fallback=dark?'#091530':'#fffdf8';
 const c1=hex(get('color1').value,fallback),c2=hex(get('color2').value,fallback);
 const palette=get('preset').selectedOptions[0]?.dataset.colors?.split(',')||[];
 let base='linear-gradient('+fallback+','+fallback+')';
 if(type==='preset'&&palette.length===3&&palette.every(c=>/^#[0-9a-f]{6}$/i.test(c)))base='linear-gradient(135deg,'+palette.join(',')+')';
 if(type==='gradient')base='linear-gradient('+number(get('angle').value,360,135)+'deg,'+c1+','+c2+')';
 if(type==='solid')base='linear-gradient('+c1+','+c1+')';
 const desktop=type==='image'?image('desktop_id'):'none',mobile=type==='image'?image('mobile_id'):'none';
 preview.dataset.hbType=type;preview.dataset.hbAnimate=get('animate').checked?'1':'0';
 preview.dataset.hbEffects=get('effects_enabled').value==='1'?'1':'0';
 preview.dataset.hbEffectStyle=get('effect_style').value;
 root.querySelector('[data-hb-effect-style]').hidden=preview.dataset.hbEffects!=='1';
 const confirm=get('confirm');confirm.required=type==='image';confirm.disabled=type!=='image';
 for(const [key,value] of Object.entries({'base':base,'desktop':desktop,'mobile':mobile==='none'?desktop:mobile,'position':positions.includes(get('desktop_position').value)?get('desktop_position').value:'center','mobile-position':positions.includes(get('mobile_position').value)?get('mobile_position').value:'center','overlay':hex(get('overlay_color').value,fallback),'opacity':number(get('overlay_opacity').value,85,0)/100}))preview.style.setProperty('--hb-'+key,value);
}
function changed(){render();root.querySelector('[data-hb-dirty]').hidden=false;}
form.addEventListener('input',changed);form.addEventListener('change',changed);
root.querySelector('[data-hb-mobile]').addEventListener('click',e=>{const enabled=preview.classList.toggle('hb-mobile-preview');e.currentTarget.setAttribute('aria-pressed',String(enabled));e.currentTarget.textContent=enabled?'Desktop preview':'Mobile preview';});
render();
})();
