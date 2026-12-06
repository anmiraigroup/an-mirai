/* v0.9.11: Compact options; show "other" only when selected. */
(()=>{'use strict';
 function chosen(grid,name){
   const select=grid.querySelector('select[name="'+name+'"]');
   if(select){return {other:select.selectedOptions[0]?.dataset.other==='1',text:select.selectedOptions[0]?.textContent||''};}
   const radio=grid.querySelector('input[type="radio"][name="'+name+'"]:checked');
   return {other:radio?.dataset.other==='1',text:radio?.closest('label')?.textContent||''};
 }
 function refresh(grid){
   if(!grid)return;
   const companySelect=grid.querySelector('select[name="company_id"]');
   const manager=grid.querySelector('input[name="manager_display"]');
   if(companySelect&&manager)manager.value=companySelect.selectedOptions[0]?.dataset.manager||'';
   for(const name of ['reason_id','place_id']){
      const selected=chosen(grid,name),wrap=grid.querySelector('[data-ov-for="'+name+'"]');
      if(!wrap)continue;
      wrap.hidden=!selected.other;
      const input=wrap.querySelector('input');
      if(input){input.disabled=!selected.other;input.required=selected.other;}
   }
   const notice=grid.parentElement?.querySelector('.ov-place-warning');
   if(notice)notice.hidden=!chosen(grid,'place_id').text.includes('技能実習生の部屋');
 }
 function all(scope=document){scope.querySelectorAll('.ov-grid').forEach(refresh);}
 document.addEventListener('change',event=>{
   if(event.target.matches?.('select[name="company_id"],select[name="reason_id"],select[name="place_id"],input[name="reason_id"],input[name="place_id"]'))refresh(event.target.closest('.ov-grid'));
 });
 document.addEventListener('DOMContentLoaded',()=>all());
 document.querySelectorAll('dialog.ov-dialog').forEach(d=>{
   d.addEventListener('ov-form-refresh',()=>all(d));
   d.addEventListener('close',()=>all(d));
 });
 all();
})();
