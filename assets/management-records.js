/* Lightweight, sanitized server-side rich text form; no external editor JS. */
(()=>{'use strict';
 const dialog=document.getElementById('mr-edit-dialog'),form=document.getElementById('mr-edit-form');
 if(!dialog||!form)return;
 const rows=JSON.parse(document.getElementById('mr-edit-data').textContent||'{}');
 const fields=['id','consultation_date','company_id','person_in_charge_id','subject_name','who_category','consult_category','status','urgency','completed_date'];
 function open(id){
  const data=rows[String(id)]||{};
  form.reset();fields.forEach(name=>{const field=form.elements.namedItem(name);if(field)field.value=data[name]??(name==='consultation_date'?new Date().toISOString().slice(0,10):'')});
  if(!id){form.elements.namedItem('id').value='0';form.elements.namedItem('status').value='new';form.elements.namedItem('urgency').value='medium';}
  ['response_content','response_result','followup_content'].forEach(name=>{
    const editor=form.querySelector('[data-editor="'+name+'"]'),hidden=form.elements.namedItem(name);
    if(editor&&hidden){editor.innerHTML=data[name]||'';hidden.value=data[name]||'';}
  });
  dialog.querySelector('[data-form-title]').textContent=id?dialog.dataset.titleEdit:dialog.dataset.titleNew;
  dialog.showModal();
 }
 document.getElementById('mr-new-record')?.addEventListener('click',()=>open(0));
 document.querySelectorAll('[data-mr-edit]').forEach(btn=>btn.addEventListener('click',()=>open(btn.dataset.mrEdit)));
 dialog.querySelectorAll('[data-mr-close]').forEach(btn=>btn.addEventListener('click',()=>dialog.close()));
 dialog.querySelectorAll('[data-mr-command]').forEach(btn=>btn.addEventListener('click',()=>{
   const editor=btn.closest('.mr-rich').querySelector('.mr-editor');editor.focus();
   document.execCommand(btn.dataset.mrCommand,false,null);
 }));
 form.addEventListener('submit',()=>{
  form.querySelectorAll('[data-editor]').forEach(editor=>{const hidden=form.elements.namedItem(editor.dataset.editor);if(hidden)hidden.value=editor.innerHTML;});
 });
})();
