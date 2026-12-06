(()=>{
 'use strict';
 document.querySelectorAll('[data-notification-widget]').forEach(root=>{
  const trigger=root.querySelector('.esco-notification-trigger'),panel=root.querySelector('.esco-notification-panel'),list=root.querySelector('.esco-notification-list'),badge=root.querySelector('.esco-notification-count'),panelCount=root.querySelector('.esco-notification-panel-count');
  if(!trigger||!panel||!list)return;
  const endpoint=root.dataset.endpoint||'',audience=root.dataset.audience||'member';let current=[],busy=false;
  const lang=document.documentElement.lang==='ja'?'ja':'vi';
  const emptyText=lang==='ja'?'新しい通知はありません。':'Chưa có thông báo mới.';
  const errorText=lang==='ja'?'通知を読み込めません。':'Không tải được thông báo.';
  const safeDate=value=>{if(!value)return '';const date=new Date(String(value).replace(' ','T'));return Number.isNaN(date.getTime())?String(value):new Intl.DateTimeFormat(lang==='ja'?'ja-JP':'vi-VN',{dateStyle:'short',timeStyle:'short'}).format(date)};
  function render(items){list.replaceChildren();if(!items.length){const p=document.createElement('p');p.className='esco-notification-empty';p.textContent=emptyText;list.append(p);return}items.forEach(item=>{const a=document.createElement('a');a.className='esco-notification-item';a.href=item.href||'#';const title=document.createElement('strong');title.textContent=item.title||'';a.append(title);if(item.detail){const detail=document.createElement('span');detail.textContent=item.detail;a.append(detail)}const date=document.createElement('time');date.dateTime=String(item.created_at||'').replace(' ','T');date.textContent=safeDate(item.created_at);a.append(date);list.append(a)})}
  async function refresh(){if(busy||!endpoint)return;busy=true;try{const response=await fetch(endpoint+'?audience='+encodeURIComponent(audience),{credentials:'same-origin',headers:{Accept:'application/json'}});if(!response.ok)throw new Error('request');const data=await response.json();current=Array.isArray(data.items)?data.items:[];const n=Math.max(0,Number(data.unread_count)||0);root.classList.toggle('is-unread',n>0);badge.hidden=n<1;badge.textContent=n>99?'99+':String(n);panelCount.textContent=n?String(n):'';render(current)}catch(_){const p=document.createElement('p');p.className='esco-notification-empty';p.textContent=errorText;list.replaceChildren(p)}finally{busy=false}}
  trigger.addEventListener('click',async()=>{const open=trigger.getAttribute('aria-expanded')==='true';trigger.setAttribute('aria-expanded',open?'false':'true');panel.hidden=open;if(open)return;await refresh();if(root.classList.contains('is-unread')){try{const csrf=root.dataset.csrf||'';const body=new URLSearchParams({csrf,action:'mark_read'});const response=await fetch(endpoint,{method:'POST',credentials:'same-origin',headers:{'Content-Type':'application/x-www-form-urlencoded','Accept':'application/json'},body});if(response.ok){root.classList.remove('is-unread');badge.hidden=true;panelCount.textContent=''}}catch(_){}}});
  document.addEventListener('click',event=>{if(!root.contains(event.target)){panel.hidden=true;trigger.setAttribute('aria-expanded','false')}});
  document.addEventListener('keydown',event=>{if(event.key==='Escape'){panel.hidden=true;trigger.setAttribute('aria-expanded','false')}});
  refresh();window.setInterval(()=>{if(document.visibilityState==='visible')refresh()},60000);
 });
})();

/* Header account, notification and menu-search popovers are mutually exclusive. */
(()=>{
 'use strict';
 const accounts='.esco-admin-account-menu,.esco-member-account-menu';
 const notifications='[data-notification-widget]';
 const searches='#escoAdminMenuSearch';
 const overflow='#esco-overflow';
 const closeAccounts=()=>document.querySelectorAll(accounts+'[open]').forEach(node=>{node.open=false});
 const closeNotifications=()=>document.querySelectorAll(notifications).forEach(root=>{const panel=root.querySelector('.esco-notification-panel'),trigger=root.querySelector('.esco-notification-trigger');if(panel)panel.hidden=true;if(trigger)trigger.setAttribute('aria-expanded','false')});
 const closeSearch=()=>document.querySelectorAll(searches).forEach(root=>{const panel=root.querySelector('.esco-menu-search-panel'),trigger=root.querySelector('.esco-menu-search-toggle');if(panel&&!panel.hidden){panel.hidden=true;if(trigger)trigger.setAttribute('aria-expanded','false')}});
 const closeOverflow=()=>document.querySelectorAll(overflow).forEach(root=>{const panel=root.querySelector('.esco-overflow-panel'),trigger=root.querySelector('.esco-overflow-toggle');if(panel)panel.hidden=true;if(trigger)trigger.setAttribute('aria-expanded','false')});
 const closeAll=()=>{closeAccounts();closeNotifications();closeSearch();closeOverflow()};
 document.addEventListener('pointerdown',event=>{
  const target=event.target instanceof Element?event.target:null;if(!target)return;
  if(target.closest('.esco-admin-account-trigger,.esco-member-account-trigger')){closeNotifications();closeSearch();closeOverflow();return}
  if(target.closest('.esco-notification-trigger')){closeAccounts();closeSearch();closeOverflow();return}
  if(target.closest('.esco-menu-search-toggle')){closeAccounts();closeNotifications();closeOverflow();return}
  if(target.closest('.esco-overflow-toggle')){closeAccounts();closeNotifications();closeSearch();return}
  if(target.closest(accounts+','+notifications+','+searches+','+overflow))return;
  closeAll();
 },true);
 document.addEventListener('keydown',event=>{if(event.key==='Escape')closeAll()},true);
 document.addEventListener('show.bs.modal',closeAll,true);
})();
