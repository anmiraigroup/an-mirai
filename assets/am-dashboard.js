(()=>{
 'use strict';
 const sidebar=document.getElementById('amSidebar');
 const menuButton=document.getElementById('amMobileMenu');
 const shade=document.getElementById('amSidebarShade');
 const closeMenu=()=>{sidebar?.classList.remove('is-open');document.body.classList.remove('am-menu-open');if(menuButton)menuButton.setAttribute('aria-expanded','false');if(shade)shade.hidden=true};
 menuButton?.addEventListener('click',()=>{const open=!sidebar.classList.contains('is-open');sidebar.classList.toggle('is-open',open);document.body.classList.toggle('am-menu-open',open);menuButton.setAttribute('aria-expanded',String(open));if(shade)shade.hidden=!open});
 shade?.addEventListener('click',closeMenu);sidebar?.querySelectorAll('.am-nav-link').forEach(link=>link.addEventListener('click',closeMenu));
 document.addEventListener('keydown',event=>{if(event.key==='Escape')closeMenu();if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();document.getElementById('amSearch')?.focus()}});

 const search=document.getElementById('amSearch');
 search?.addEventListener('input',()=>{const query=search.value.trim().toLocaleLowerCase();document.querySelectorAll('.am-quick-card,.am-level-card,.am-hub-card,.am-nav-link').forEach(item=>{item.hidden=!!query&&!item.textContent.toLocaleLowerCase().includes(query)});});

 const daysNode=document.getElementById('amCalendarDays');
 if(daysNode){
  const title=document.getElementById('amCalendarTitle');
  const note=document.getElementById('amCalendarNote');
  const today=new Date();today.setHours(0,0,0,0);
  let shown=new Date(today.getFullYear(),today.getMonth(),1),selected=new Date(today);
  const pad=value=>String(value).padStart(2,'0');
  const sameDay=(a,b)=>a.getFullYear()===b.getFullYear()&&a.getMonth()===b.getMonth()&&a.getDate()===b.getDate();
  const render=()=>{
   const monthLabel=new Intl.DateTimeFormat(document.documentElement.lang==='ja'?'ja-JP':'vi-VN',{month:'long',year:'numeric'}).format(shown);
   title.textContent=monthLabel.charAt(0).toLocaleUpperCase()+(monthLabel.slice(1));daysNode.replaceChildren();
   const first=new Date(shown.getFullYear(),shown.getMonth(),1);let offset=(first.getDay()+6)%7;const count=new Date(shown.getFullYear(),shown.getMonth()+1,0).getDate();
   for(let i=0;i<offset;i++){const blank=document.createElement('span');blank.className='am-calendar-day is-muted';blank.setAttribute('aria-hidden','true');daysNode.append(blank)}
   for(let day=1;day<=count;day++){const date=new Date(shown.getFullYear(),shown.getMonth(),day);const button=document.createElement('button');button.type='button';button.className='am-calendar-day';button.textContent=String(day);button.setAttribute('aria-label',new Intl.DateTimeFormat(document.documentElement.lang==='ja'?'ja-JP':'vi-VN',{dateStyle:'full'}).format(date));if(sameDay(date,today))button.classList.add('is-today');if(sameDay(date,selected))button.classList.add('is-selected');button.addEventListener('click',()=>{selected=date;render();const label=new Intl.DateTimeFormat(document.documentElement.lang==='ja'?'ja-JP':'vi-VN',{weekday:'short',day:'numeric',month:'short'}).format(date);note.textContent=sameDay(date,today)?'Hôm nay · '+label:'Ngày đã chọn · '+label});daysNode.append(button)}
  };
  document.getElementById('amCalendarPrev')?.addEventListener('click',()=>{shown=new Date(shown.getFullYear(),shown.getMonth()-1,1);render()});
  document.getElementById('amCalendarNext')?.addEventListener('click',()=>{shown=new Date(shown.getFullYear(),shown.getMonth()+1,1);render()});
  render();
 }
})();
