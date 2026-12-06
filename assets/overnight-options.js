/* v0.9.19: explicit field selectors and independent forms; no reliance on form.elements.id */
(()=>{'use strict';
 const $=id=>document.getElementById(id);
 const dlg=$('ovOptionsDialog'),f=$('ovOptionsForm'),del=$('ovDeleteOption');
 if(!dlg||!f||!del)return;
 let data={};try{data=JSON.parse($('ovOptionData')?.textContent||'{}');}catch(e){console.error(e);}
 const field=name=>f.querySelector(`[name="${name}"]`);
 const delId=del.querySelector('[name="id"]');
 const open=()=>{if(!dlg.open)dlg.showModal();};
 $('ovAddOption')?.addEventListener('click',()=>{
   f.reset();field('id').value='0';field('kind').value='reason';field('sort_order').value='100';field('is_active').checked=true;
   del.hidden=true;open();
 });
 document.querySelectorAll('.ov-edit-option').forEach(btn=>btn.addEventListener('click',()=>{
   const record=data[btn.dataset.id];if(!record)return;
   f.reset();for(const key of ['id','kind','label_ja','label_vi','sort_order']){
     const input=field(key);if(input)input.value=record[key]??'';
   }
   field('is_active').checked=Number(record.is_active)===1;
   delId.value=String(record.id);del.hidden=false;open();
 }));
 $('ovCloseOptions')?.addEventListener('click',()=>dlg.close());
 del.addEventListener('submit',event=>{if(!confirm(window.OV_OPTION_DELETE_CONFIRM||'Delete?'))event.preventDefault();});
})();
