/* v0.9.19: modal editor shared by two clearly separated stamp sections */
(()=>{'use strict';
 const $=id=>document.getElementById(id),dlg=$('ovStampDialog'),f=$('ovStampForm'),del=$('ovDeleteStamp');if(!dlg||!f)return;
 const field=name=>f.querySelector(`[name="${name}"]`);
 const companyWrap=$('ovStampCompanyWrap'),companySelect=$('ovStampCompanyId');
 let stamps={};try{stamps=JSON.parse($('ovStampData')?.textContent||'{}');}catch(error){console.error(error);}
 function configure(kind){
   field('kind').value=kind;
   companyWrap.hidden=kind!=='company';companySelect.disabled=kind!=='company';companySelect.required=kind==='company';
   $('ovStampTitle').textContent=kind==='company'?window.OV_STAMPS_UI.company:window.OV_STAMPS_UI.union;
 }
 const open=()=>{if(!dlg.open)dlg.showModal();};
 document.querySelectorAll('.ov-stamp-add').forEach(btn=>btn.addEventListener('click',()=>{
   f.reset();field('id').value='0';configure(btn.dataset.kind);
   field('is_active').checked=true;if(del)del.hidden=true;open();
 }));
 document.querySelectorAll('.ov-edit-stamp').forEach(btn=>btn.addEventListener('click',()=>{
   const stamp=stamps[btn.dataset.id];if(!stamp)return;
   f.reset();configure(stamp.kind);field('id').value=stamp.id;field('person_name').value=stamp.person_name;
   if(stamp.kind==='company')companySelect.value=String(stamp.company_id||'0');
   field('is_active').checked=Number(stamp.is_active)===1;
   if(del){del.querySelector('[name="id"]').value=stamp.id;del.hidden=false;}
   open();
 }));
 $('ovCancelStamp')?.addEventListener('click',()=>dlg.close());
 del?.addEventListener('submit',event=>{if(!confirm(window.OV_STAMPS_UI?.confirm||'Delete?'))event.preventDefault();});
})();
