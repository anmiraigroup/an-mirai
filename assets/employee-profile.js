'use strict';
(()=>{
 const fields=document.querySelector('.employee-fields-grid[data-saved-order]');
 const arrange=document.getElementById('employeeArrangeFields');
 const resetOrder=document.getElementById('employeeResetFieldOrder');
 const orderStatus=document.getElementById('employeeFieldOrderStatus');
 if(!fields||!arrange||!resetOrder)return;
 const form=document.getElementById('employeeDetailForm');
 const csrf=form?.querySelector('[name="csrf"]')?.value||'';
 const isJa=document.documentElement.lang==='ja';
 const groups=()=>[...fields.querySelectorAll('.quiz-fields-two')];
 const controls=()=>groups().flatMap(group=>[...group.querySelectorAll(':scope > label')]);
 const nameOf=label=>label.querySelector('input[name],select[name],textarea[name]')?.name||'';
 controls().forEach(label=>{label.dataset.employeeField=nameOf(label);label.tabIndex=-1;});
 const defaultOrder=controls().map(nameOf);
 let saved=[];try{saved=JSON.parse(fields.dataset.savedOrder||'[]');}catch{}
 const applyOrder=order=>{const rank=new Map(order.map((name,index)=>[name,index]));for(const group of groups()){const current=[...group.querySelectorAll(':scope > label')];current.sort((a,b)=>(rank.get(nameOf(a))??999)-(rank.get(nameOf(b))??999));current.forEach(label=>group.append(label));}};
 applyOrder(saved.length?saved:defaultOrder);
 async function saveOrder(){if(!csrf)return false;const order=controls().map(nameOf),body=new FormData();body.append('csrf',csrf);body.append('action','save_profile_field_order');body.append('order',JSON.stringify(order));if(orderStatus)orderStatus.textContent=isJa?'保存中…':'Đang lưu…';try{const response=await fetch(location.pathname,{method:'POST',credentials:'same-origin',body,headers:{Accept:'application/json'}});const result=await response.json();if(!response.ok||!result.ok)throw Error(result.message||'Save failed');fields.dataset.savedOrder=JSON.stringify(order);if(orderStatus)orderStatus.textContent=isJa?'保存しました':'Đã lưu';return true;}catch(error){if(orderStatus)orderStatus.textContent=isJa?'保存できません':'Lưu không thành công';return false;}}
 arrange.addEventListener('click',()=>{const active=fields.classList.toggle('employee-layout-edit');arrange.setAttribute('aria-pressed',String(active));arrange.textContent=active?(isJa?'並べ替え終了':'Xong sắp xếp'):(isJa?'項目を並べ替え':'Sắp xếp trường');resetOrder.hidden=!active;controls().forEach(label=>label.tabIndex=active?0:-1);});
 resetOrder.addEventListener('click',async()=>{applyOrder(defaultOrder);await saveOrder();});
 let activeGrip=null;
 fields.addEventListener('pointerdown',event=>{const label=event.target.closest('.quiz-fields-two > label');if(!label||!fields.classList.contains('employee-layout-edit')||event.target.closest('input,select,textarea,button'))return;event.preventDefault();activeGrip=label;label.setPointerCapture(event.pointerId);label.classList.add('employee-field-dragging');});
 fields.addEventListener('pointermove',event=>{if(!activeGrip)return;const moving=activeGrip,target=document.elementFromPoint(event.clientX,event.clientY)?.closest('.quiz-fields-two > label');if(!target||target===moving||target.parentElement!==moving.parentElement)return;const rect=target.getBoundingClientRect(),sameRow=Math.abs(event.clientY-(rect.top+rect.height/2))<rect.height*.42,before=event.clientY<rect.top+rect.height/2||(sameRow&&event.clientX<rect.left+rect.width/2);moving.parentElement.insertBefore(moving,before?target:target.nextSibling);});
 fields.addEventListener('pointerup',async()=>{if(!activeGrip)return;activeGrip.classList.remove('employee-field-dragging');activeGrip=null;await saveOrder();});
 fields.addEventListener('pointercancel',()=>{activeGrip?.classList.remove('employee-field-dragging');activeGrip=null;});
 fields.addEventListener('keydown',async event=>{const label=event.target.closest('.quiz-fields-two > label');if(!label||!event.altKey||!['ArrowUp','ArrowDown'].includes(event.key))return;event.preventDefault();const all=[...label.parentElement.querySelectorAll(':scope > label')],index=all.indexOf(label),next=all[index+(event.key==='ArrowUp'?-1:1)];if(!next)return;label.parentElement.insertBefore(label,event.key==='ArrowUp'?next:next.nextSibling);await saveOrder();label.focus();});
 const editButton=document.getElementById('employeeToggleEdit'),cancelButton=document.getElementById('employeeCancelEdit');
 const setEditing=active=>{form.classList.toggle('is-editing',active);form.classList.toggle('is-viewing',!active);editButton.setAttribute('aria-pressed',String(active));editButton.textContent=active?(isJa?'編集をキャンセル':'Hủy chỉnh sửa'):(isJa?'プロフィールを編集':'Sửa hồ sơ');arrange.hidden=!active;if(!active){fields.classList.remove('employee-layout-edit');arrange.setAttribute('aria-pressed','false');arrange.textContent=isJa?'項目を並べ替え':'Sắp xếp trường';resetOrder.hidden=true;}};
 editButton?.addEventListener('click',()=>{if(form.classList.contains('is-viewing'))setEditing(true);else{form.reset();setEditing(false);}});
 cancelButton?.addEventListener('click',()=>{form.reset();setEditing(false);});
 const portrait=document.getElementById('employeePortraitPreview'),placeholder=document.getElementById('employeePortraitPlaceholder');
 if(portrait&&placeholder){const sync=()=>{placeholder.hidden=!portrait.hidden;};new MutationObserver(sync).observe(portrait,{attributes:true,attributeFilter:['hidden']});sync();}
})();
