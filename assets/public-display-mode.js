'use strict';
(()=>{
 const init=()=>{
 const footer=document.querySelector('.sitefoot');if(!footer||document.getElementById('publicDeviceSwitch'))return;
 const ja=(document.documentElement.lang||'').toLowerCase().startsWith('ja');
 const labels=ja?{system:'端末に合わせる',desktop:'パソコン',tablet:'タブレット',mobile:'スマートフォン',switcher:'表示モードを切り替え'}:{system:'Tự nhận theo thiết bị',desktop:'Máy tính',tablet:'Máy tính bảng',mobile:'Điện thoại',switcher:'Đổi thiết bị hiển thị'};
 let mode='system';try{const saved=localStorage.getItem('esco_public_display_mode');if(['system','desktop','tablet','mobile'].includes(saved))mode=saved}catch{}
 const details=document.createElement('details');details.id='publicDeviceSwitch';details.className='public-device-switch';
 const summary=document.createElement('summary');summary.setAttribute('aria-label',labels.switcher);summary.title=labels.switcher;summary.innerHTML='— <span class="public-device-label"></span> <span aria-hidden="true">⌄</span>';details.append(summary);
 const menu=document.createElement('div');menu.className='public-device-options';const title=document.createElement('strong');title.textContent=labels.switcher;menu.append(title);
 const labelNode=summary.querySelector('.public-device-label');const viewport=document.querySelector('meta[name="viewport"]');const ua=navigator.userAgent||'';const isPhone=()=>/Android|iPhone|iPod|Mobile/i.test(ua)||Math.min(screen.width||9999,screen.height||9999)<=800;const isTablet=()=>/iPad|Tablet|Android(?!.*Mobile)/i.test(ua)||(navigator.platform==='MacIntel'&&navigator.maxTouchPoints>1)||(/Android/i.test(ua)&&!isPhone());
 const apply=()=>{let shown=mode==='system'?(isPhone()?'mobile':(isTablet()?'tablet':'desktop')):mode;if(viewport)viewport.content=shown==='desktop'?'width=1280, initial-scale=1':(shown==='tablet'?'width=1180, initial-scale=1':'width=device-width, initial-scale=1');document.documentElement.dataset.publicDisplay=mode;document.documentElement.dataset.publicNativeTablet=String(isTablet());labelNode.textContent=labels[shown];details.querySelectorAll('button[data-mode]').forEach(b=>b.setAttribute('aria-pressed',String(b.dataset.mode===mode)))};
 for(const key of ['system','desktop','tablet','mobile']){const button=document.createElement('button');button.type='button';button.dataset.mode=key;button.textContent=labels[key];button.addEventListener('click',()=>{mode=key;try{localStorage.setItem('esco_public_display_mode',mode)}catch{}apply();details.open=false});menu.append(button)}
 details.append(menu);footer.append(details);apply();window.addEventListener('resize',()=>{if(mode==='system')apply()},{passive:true});
 };
 if(document.readyState==='loading')document.addEventListener('DOMContentLoaded',init,{once:true});else init();
})();
