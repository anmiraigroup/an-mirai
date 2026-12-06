/* ESCO v0.9.28 — Persistent sidebar rail, hover/focus expansion, and accessible mobile scrim. */
(()=>{'use strict';
  const body=document.body, sidebar=document.getElementById('sidebar'), pin=document.getElementById('esco-sidebar-pin');
  if(!body.classList.contains('esco-tabler')||!sidebar||!pin)return;
  // The original PHP menu renders an unwrapped text node after the icon.
  // Normalize that text into a label span so the compact rail truly shows icons only.
  sidebar.querySelectorAll('#sidebar-nav > a.nav-link').forEach(link=>{
    Array.from(link.childNodes).forEach(node=>{
      if(node.nodeType===3&&node.textContent.trim()){
        const label=document.createElement('span');label.className='esco-nav-label';
        label.textContent=node.textContent.trim();link.replaceChild(label,node);
      }
    });
  });
  const key='esco_hrm_admin_sidebar_collapsed_v1';
  let collapsed=false;
  try{collapsed=localStorage.getItem(key)==='1'}catch(_e){}
  const ja=(document.documentElement.lang||'').toLowerCase().startsWith('ja');
  const label=(collapsed)=>ja?(collapsed?pin.dataset.expandJa:pin.dataset.collapseJa):(collapsed?pin.dataset.expandVi:pin.dataset.collapseVi);
  function apply(value){
    collapsed=!!value;body.classList.toggle('sidebar-collapsed',collapsed);
    pin.setAttribute('aria-pressed',String(collapsed));pin.setAttribute('aria-label',label(collapsed));
    pin.title=label(collapsed);
    try{localStorage.setItem(key,collapsed?'1':'0')}catch(_e){}
  }
  apply(collapsed);
  pin.addEventListener('click',()=>apply(!collapsed));
  const scrim=document.createElement('button');
  scrim.type='button';scrim.className='sidebar-mobile-scrim';scrim.hidden=true;
  scrim.setAttribute('aria-label',ja?'メニューを閉じる':'Đóng menu');
  body.appendChild(scrim);
  const mobileToggle=document.querySelector('.mobile-menu');
  const isMobile=()=>window.matchMedia('(max-width:800px)').matches;
  const sync=()=>{const shown=isMobile()&&sidebar.classList.contains('show');scrim.hidden=!shown;
    if(mobileToggle)mobileToggle.setAttribute('aria-expanded',String(shown));};
  if(mobileToggle){mobileToggle.setAttribute('aria-controls','sidebar');mobileToggle.setAttribute('aria-expanded','false');
    mobileToggle.addEventListener('click',()=>{requestAnimationFrame(sync)});}
  scrim.addEventListener('click',()=>{sidebar.classList.remove('show');sync();});
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&sidebar.classList.contains('show')){sidebar.classList.remove('show');sync();if(mobileToggle)mobileToggle.focus();}});
  window.addEventListener('resize',()=>{if(!isMobile())sidebar.classList.remove('show');sync();},{passive:true});
  // Icon-only mode is discoverable with native tooltips.
  sidebar.querySelectorAll('#sidebar-nav > .nav-link,#sidebar-nav > .nav-menu-group > summary').forEach(el=>{
    const labelText=el.textContent.trim();if(labelText&&!el.hasAttribute('title'))el.title=labelText;
  });
  sync();
})();
