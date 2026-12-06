'use strict';
(()=>{
 const nav=document.getElementById('admin-topnav-nav');
 if(!nav)return;
 const original=[...nav.children];
 const more=document.createElement('details');more.className='admin-nav-more';more.innerHTML='<summary aria-label="Menu khác" title="Menu khác">☰</summary><div class="nav-submenu"></div>';
 if((document.documentElement.lang||'').toLowerCase().startsWith('ja')){more.firstElementChild.setAttribute('aria-label','その他のメニュー');more.firstElementChild.title='その他のメニュー';}
 const tray=more.querySelector('.nav-submenu');nav.append(more);
 const small=()=>window.matchMedia('(max-width:760px)').matches;
 function restore(){for(const item of original)nav.insertBefore(item,more);}
 function bindHover(){nav.querySelectorAll('details.nav-menu-group').forEach(group=>{
  if(group.dataset.hoverBound)return;group.dataset.hoverBound='1';
  group.addEventListener('pointerenter',event=>{if(!small()&&event.pointerType!=='touch')group.open=true;});
  group.addEventListener('pointerleave',()=>{if(!small()&&!group.contains(document.activeElement))group.open=false;});
 });}
 function layout(){
  restore();more.open=false;
  if(small()){more.style.display='none';return;}
  nav.classList.remove('show');more.style.display='none';
  const gap=parseFloat(getComputedStyle(nav).gap)||0,widths=original.map(node=>node.getBoundingClientRect().width);
  let used=widths.reduce((sum,width)=>sum+width,0)+gap*Math.max(0,widths.length-1);
  const available=nav.clientWidth-parseFloat(getComputedStyle(nav).paddingLeft)-parseFloat(getComputedStyle(nav).paddingRight);
  if(used>available){more.style.display='block';const reserve=more.getBoundingClientRect().width+gap;
   for(let i=original.length-1;i>=0&&used>available-reserve;i--){const item=original[i];tray.insertBefore(item,tray.firstChild);used-=widths[i]+gap;}
  }
  bindHover();
 }
 bindHover();
 let frame=0;const schedule=()=>{cancelAnimationFrame(frame);frame=requestAnimationFrame(layout);};
 window.addEventListener('resize',schedule,{passive:true});
 if('ResizeObserver'in window)new ResizeObserver(schedule).observe(nav.parentElement);
 if(document.fonts?.ready)document.fonts.ready.then(schedule);
 schedule();
})();
