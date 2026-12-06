'use strict';
(()=>{
 const root=document.getElementById('escoAdminMenuSearch');
 const toggle=document.getElementById('escoMenuSearchToggle');
 const panel=document.getElementById('escoMenuSearchPanel');
 const input=document.getElementById('escoMenuSearchInput');
 const close=document.getElementById('escoMenuSearchClose');
 const results=document.getElementById('escoMenuSearchResults');
 const hint=document.getElementById('escoMenuSearchHint');
 if(!root||!toggle||!panel||!input||!close||!results||!hint)return;

 const ja=(document.documentElement.lang||'').toLowerCase().startsWith('ja');
 const dashboardSelector='a.nav-link[href]';
 const sidebar=document.getElementById('sidebar-nav');
 const topnav=document.getElementById('admin-topnav-nav');
 const findDashboard=nav=>nav?[...nav.querySelectorAll(dashboardSelector)].find(link=>{
  try{return new URL(link.href,location.href).pathname.endsWith('/admin/dashboard.php')}catch{return false;}
 }):null;
 const dashboard=findDashboard(sidebar);
 let inSidebar=false,active=-1,items=[],searching=false;
 let sidebarRow=null,searchPage=null,content=null;
 if(dashboard){
  sidebarRow=document.createElement('div');
  sidebarRow.className='admin-dashboard-search-row';
  dashboard.before(sidebarRow);
  sidebarRow.append(dashboard,root);
  root.classList.add('is-sidebar-search');
  inSidebar=true;
  content=document.querySelector('.main-wrap > .content');
  if(content){searchPage=document.createElement('section');searchPage.className='esco-menu-search-page';searchPage.hidden=true;}
 }else{
  const topDashboard=findDashboard(topnav);
  if(topDashboard)topDashboard.after(root);
 }

 const normalize=value=>String(value||'').toLocaleLowerCase().normalize('NFD')
  .replace(/[\u0300-\u036f]/g,'').replace(/đ/g,'d').replace(/Đ/g,'d').trim();
 const menuNav=()=>document.getElementById('sidebar-nav')||document.getElementById('admin-topnav-nav');
 const menuLabel=link=>{
  let text=link.textContent||'';
  const icon=link.querySelector('.nav-icon');
  if(icon)text=text.replace(icon.textContent,'');
  return text.replace(/\s+/g,' ').trim();
 };
 function groupPath(link){
  const groups=[];
  let group=link.closest('details.nav-menu-group');
  while(group){
   const summary=group.querySelector(':scope > summary');
   const label=summary?.textContent.replace(/\s+/g,' ').trim();
   if(label)groups.unshift(label);
   group=group.parentElement?.closest('details.nav-menu-group')||null;
  }
  return groups;
 }
 function collect(){
  const nav=menuNav();
  if(!nav)return [];
  return [...nav.querySelectorAll('a.nav-link[href]')].map(link=>({
   label:menuLabel(link),path:groupPath(link),href:link.href
  })).filter(item=>item.label&&item.href);
 }
 function restoreSidebar(){
  if(!searching)return;
  searching=false;
  document.body.classList.remove('admin-menu-searching');
  root.classList.remove('is-expanded-results');
  if(sidebarRow&&root.parentElement!==sidebarRow)sidebarRow.append(root);
  if(searchPage){searchPage.hidden=true;searchPage.remove();}
 }
 function promoteResults(){
  if(!inSidebar||!content||!searchPage||searching)return;
  searching=true;
  searchPage.hidden=false;
  content.insertBefore(searchPage,content.firstChild);
  searchPage.append(root);
  root.classList.add('is-expanded-results');
  panel.hidden=false;
  document.body.classList.add('admin-menu-searching');
  requestAnimationFrame(()=>input.focus());
 }
 function clear(){
  results.replaceChildren();items=[];active=-1;input.value='';
  hint.textContent=ja?'メニュー名を入力して検索':'Nhập tên menu để lọc danh sách';
 }
 function render(){
  const query=normalize(input.value);
  results.replaceChildren();items=[];active=-1;
  if(!query){
   restoreSidebar();
   hint.textContent=ja?'メニュー名を入力して検索':'Nhập tên menu để lọc danh sách';
   return;
  }
  promoteResults();
  const all=collect();
  items=all.filter(item=>normalize([...item.path,item.label].join(' ')).includes(query)).slice(0,30);
  if(!items.length){hint.textContent=ja?'該当するメニューはありません':'Không tìm thấy menu phù hợp';return;}
  hint.textContent=(ja?'メニュー ':'Tìm thấy ')+items.length+(ja?' 件':' menu');
  for(const [index,item] of items.entries()){
   const link=document.createElement('a');
   link.className='esco-menu-search-result';link.href=item.href;
   link.setAttribute('role','option');link.setAttribute('aria-selected','false');link.dataset.index=String(index);
   const copy=document.createElement('span');copy.className='esco-menu-search-result-copy';
   const name=document.createElement('strong');name.textContent=item.label;copy.append(name);
   if(item.path.length){
    const path=document.createElement('small');path.className='esco-menu-search-result-path';
    path.setAttribute('aria-label',ja?'メニューの場所':'Đường dẫn menu');
    path.textContent=item.path.join(' › ');copy.append(path);
   }
   const arrow=document.createElement('span');arrow.className='esco-menu-search-result-arrow';
   arrow.setAttribute('aria-hidden','true');arrow.textContent='↗';link.append(copy,arrow);results.append(link);
  }
 }
 function choose(index){
  const links=[...results.querySelectorAll('a')];if(!links.length)return;
  active=Math.max(0,Math.min(index,links.length-1));
  links.forEach((link,i)=>{const selected=i===active;link.setAttribute('aria-selected',selected?'true':'false');if(selected)link.scrollIntoView({block:'nearest'});});
 }
 function openPanel(){
  panel.hidden=false;toggle.setAttribute('aria-expanded','true');render();
  requestAnimationFrame(()=>input.focus());
 }
 function closePanel(){
  restoreSidebar();panel.hidden=true;toggle.setAttribute('aria-expanded','false');clear();
 }
 toggle.addEventListener('click',()=>panel.hidden?openPanel():closePanel());
 close.addEventListener('click',()=>{closePanel();toggle.focus();});
 input.addEventListener('input',render);
 input.addEventListener('keydown',event=>{
  if(event.key==='Escape'){event.preventDefault();closePanel();toggle.focus();return;}
  if(event.key==='ArrowDown'){event.preventDefault();choose(active+1);return;}
  if(event.key==='ArrowUp'){event.preventDefault();choose(active<0?items.length-1:active-1);return;}
  if(event.key==='Enter'&&active>=0&&items[active]){event.preventDefault();window.location.assign(items[active].href);}
 });
 results.addEventListener('mousemove',event=>{const link=event.target.closest('a[data-index]');if(link)choose(Number(link.dataset.index));});
 document.addEventListener('pointerdown',event=>{
  if(!root.contains(event.target)&&!panel.contains(event.target)&&!panel.hidden)closePanel();
 });
 document.addEventListener('keydown',event=>{
  if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){
   event.preventDefault();if(panel.hidden)openPanel();else input.focus();
  }
 });
})();
