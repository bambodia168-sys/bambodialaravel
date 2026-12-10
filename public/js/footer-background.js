(()=>{'use strict';
const root=document.querySelector('[data-fb-manager]');if(!root)return;
const form=root.querySelector('[data-fb-form]'),preview=root.querySelector('[data-fb-preview]');
const get=name=>form.querySelector('[name="'+name+'"]:not([type=hidden])');
const hex=(value,fallback)=>/^#[0-9a-f]{6}$/i.test(value)?value:fallback;
const number=(value,max,fallback)=>Number.isFinite(Number(value))?Math.min(max,Math.max(0,Number(value))):fallback;
const toneFor=(type,preset,dark,c)=>{
 if(type==='preset')return preset==='pearl'&&!dark?'dark':'light';
 if(type==='solid'){const rgb=[1,3,5].map(i=>parseInt(c.slice(i,i+2),16)/255).map(v=>v<=.04045?v/12.92:((v+.055)/1.055)**2.4);return .2126*rgb[0]+.7152*rgb[1]+.0722*rgb[2]>.179?'dark':'light';}
 return dark?'light':'dark';
};
const positions=['center','left','right','top','bottom','top left','top right','bottom left','bottom right'];
function image(name){const value=get(name).selectedOptions[0]?.dataset.preview;if(!value)return 'none';try{const url=new URL(value,location.href);if(url.origin!==location.origin)return 'none';return 'url('+JSON.stringify(url.href)+')';}catch{return 'none';}}
function render(){
 const type=get('type').value;
 for(const el of form.querySelectorAll('[data-fb-group]')){const group=el.dataset.fbGroup;el.hidden=!(group===type||(group==='color'&&(type==='solid'||type==='gradient'))||(group==='overlay'&&(type==='gradient'||type==='image')));}
 const dark=root.dataset.themeMode==='dark', fallback=dark?'#101d35':'#e5ecf7';
 const c1=hex(get('color1').value,fallback),c2=hex(get('color2').value,fallback);
 const palette=get('preset').selectedOptions[0]?.dataset.colors?.split(',')||[];
 let base=dark?'linear-gradient(#101d35,#080f20)':'linear-gradient(#e5ecf7,#fafbfd)';
 if(type==='preset'&&palette.length===3&&palette.every(c=>/^#[0-9a-f]{6}$/i.test(c)))base='linear-gradient(135deg,'+palette.join(',')+')';
 if(type==='gradient')base='linear-gradient('+number(get('angle').value,360,135)+'deg,'+c1+','+c2+')';
 if(type==='solid')base='linear-gradient('+c1+','+c1+')';
 const desktop=type==='image'?image('desktop_id'):'none',mobile=type==='image'?image('mobile_id'):'none';
 preview.dataset.fbTone=toneFor(type,get('preset').value,dark,c1);
 preview.dataset.fbType=type;preview.dataset.fbAnimate=get('animate').checked?'1':'0';
 preview.dataset.fbEffects=get('effects_enabled').value==='1'?'1':'0';
 preview.dataset.fbEffectStyle=get('effect_style').value;
 root.querySelector('[data-fb-effect-style]').hidden=preview.dataset.fbEffects!=='1';
 const confirm=get('confirm');confirm.required=type==='image';confirm.disabled=type!=='image';
 for(const [key,value] of Object.entries({'base':base,'desktop':desktop,'mobile':mobile==='none'?desktop:mobile,'position':positions.includes(get('desktop_position').value)?get('desktop_position').value:'center','mobile-position':positions.includes(get('mobile_position').value)?get('mobile_position').value:'center','overlay':hex(get('overlay_color').value,fallback),'opacity':number(get('overlay_opacity').value,85,0)/100}))preview.style.setProperty('--fb-'+key,value);
}
function changed(){render();root.querySelector('[data-fb-dirty]').hidden=false;}
form.addEventListener('input',changed);form.addEventListener('change',changed);
root.querySelector('[data-fb-mobile]').addEventListener('click',e=>{const enabled=preview.classList.toggle('fb-mobile-preview');e.currentTarget.setAttribute('aria-pressed',String(enabled));e.currentTarget.textContent=enabled?'Desktop preview':'Mobile preview';});
render();
})();
