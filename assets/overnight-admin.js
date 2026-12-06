/* AnMirai v0.9.24 — review state and bulk selection */
(()=>{'use strict';
const records=JSON.parse(document.getElementById('ovRecords')?.textContent||'{}');
const ui=window.OV_REVIEW_UI||{};
const editor=document.getElementById('ovEditor'),review=document.getElementById('ovReviewDialog'),form=document.getElementById('ovEditForm');
const by=id=>document.getElementById(id);
const userSelect=by('ovUserId');
function fillNewIdentity(){const option=userSelect?.selectedOptions[0],grid=form?.querySelector('.ov-profile-grid');if(!grid)return;const profile=option?.value?option.dataset:{};grid.querySelector('[name="company_id"]').value=profile.companyId||'';grid.querySelector('[data-ov-profile="company"]').value=profile.company||'';grid.querySelector('[data-ov-profile="manager"]').value=profile.manager||'';grid.querySelector('[data-ov-profile="employee"]').value=profile.employee||'';grid.querySelector('[data-ov-profile="arrival"]').value=profile.arrival||'';}
userSelect?.addEventListener('change',fillNewIdentity);
by('ovAdd')?.addEventListener('click',()=>{form.reset();by('ovId').value='0';fillNewIdentity();editor.showModal();editor.dispatchEvent(new Event('ov-form-refresh'));});
const choices=Array.from(review?.querySelectorAll('input[name="status"]')||[]);
const note=by('ovReviewNote'),noteWrap=by('ovReviewNoteWrap');
function updateNote(){const invalid=choices.some(c=>c.checked&&c.value==='invalid');noteWrap.hidden=!invalid;note.disabled=!invalid;note.required=invalid;if(!invalid)note.value='';}
choices.forEach(r=>r.addEventListener('change',updateNote));
function openReview(ids,row){
 by('ovReviewIds').replaceChildren();by('ovReviewAction').value=row?'status':'bulk_status';
 const reviewError=by('ovReviewError');if(reviewError){reviewError.hidden=true;reviewError.textContent='';}
 by('ovReviewId').value=row?row.id:'';by('ovDeleteId').value=row?row.id:'';
 by('ovDeleteForm').hidden=!row;by('ovReviewTitle').textContent=row?(ui.review||'Review'):(ui.bulk||'Bulk review');
 for(const id of (row?[]:ids)){const input=document.createElement('input');input.type='hidden';input.name='ids[]';input.value=String(id);by('ovReviewIds').append(input);}
 choices.forEach(c=>{c.checked=((row?.status||'pending')===c.value);});
 note.value=row?.status==='invalid'?(row.review_note||''):'';updateNote();review.showModal();
}
document.querySelectorAll('.ov-review').forEach(btn=>btn.addEventListener('click',()=>{const row=records[btn.dataset.id];if(row)openReview([],row);}));
const detail=by('ovDetailDialog');let detailRecord=null;
const detailValue=(id,value)=>{const el=by(id);if(el)el.textContent=value==null||value===''?'—':String(value)};
const detailEdit=by('ovDetailEditForm'),detailEditButton=by('ovDetailEditButton');
function setDetailMode(editing){detailEdit.dataset.mode=editing?'edit':'view';detailEditButton.hidden=editing;const actions=detailEdit.querySelector('[data-edit-actions]');if(actions)actions.hidden=!editing;}
function refreshDetailOption(name){const select=detailEdit.querySelector(`[name="${name}"]`),wrap=detailEdit.querySelector(`[data-detail-other="${name}"]`),input=wrap?.querySelector('input');if(!select||!wrap||!input)return;const other=select.selectedOptions[0]?.dataset.other==='1';wrap.hidden=!other;input.disabled=!other;input.required=other;if(!other)input.value='';}
function fillDetailForm(row){
 const values={company_id:row.resolved_company_id||row.company_id,employee_name:row.employee_name,arrival_japan:row.arrival_japan,manager_display:row.assigned_manager||row.manager_name,reason_id:row.reason_id,reason_other:row.reason_other,place_id:row.place_id,place_other:row.place_other,stay_address:row.stay_address,contact:row.contact,start_date:row.start_date,end_date:row.end_date,emergency_contact:row.emergency_contact,id:row.id,user_id:row.user_id};
 for(const [name,value] of Object.entries(values)){const control=detailEdit.querySelector(`[name="${name}"]`);if(control)control.value=value==null?'':String(value);}
 const company=detailEdit.querySelector('[name="company_id"]'),manager=detailEdit.querySelector('[name="manager_display"]');if(company&&manager)manager.value=company.selectedOptions[0]?.dataset.manager||String(row.assigned_manager||row.manager_name||'');
 refreshDetailOption('reason_id');refreshDetailOption('place_id');
}
detailEdit?.addEventListener('change',event=>{
 const name=event.target?.name;
 if(name==='company_id'){const manager=detailEdit.querySelector('[name="manager_display"]');if(manager)manager.value=event.target.selectedOptions[0]?.dataset.manager||'';}
 if(name==='reason_id'||name==='place_id')refreshDetailOption(name);
});
function updateDetailNote(){const invalid=detailEdit?.querySelector('input[name="status"]:checked')?.value==='invalid',label=by('ovDetailNoteLabel'),field=by('ovDetailStatusNote');if(label)label.hidden=!invalid;if(field){field.hidden=!invalid;field.disabled=!invalid;field.required=invalid;if(!invalid)field.value='';}}
detailEdit?.querySelectorAll('input[name="status"]').forEach(input=>input.addEventListener('change',updateDetailNote));
document.querySelectorAll('.ov-name-preview').forEach(btn=>btn.addEventListener('click',()=>{
 const row=records[btn.dataset.id];if(!row||!detail)return;detailRecord=row;
 detailValue('ovDetailId','#'+row.id);detailValue('ovDetailCompany',row.company_name);detailValue('ovDetailEmployee',row.employee_name);detailValue('ovDetailArrival',row.arrival_japan);detailValue('ovDetailManager',row.assigned_manager||row.manager_name);detailValue('ovDetailReason',(row.reason_label||'')+(row.reason_other?' / '+row.reason_other:''));detailValue('ovDetailPlace',(row.place_label||'')+(row.place_other?' / '+row.place_other:''));detailValue('ovDetailAddress',row.stay_address);detailValue('ovDetailContact',row.contact);detailValue('ovDetailPeriod',(row.start_date||'')+'  ～  '+(row.end_date||''));detailValue('ovDetailEmergency',row.emergency_contact);detailValue('ovDetailSubmitter',[row.submitter_name,row.username?'('+row.username+')':''].filter(Boolean).join(' ')||'—');detailValue('ovDetailSubmitted',row.created_at);
 detailEdit.querySelector('[name="id"]').value=String(row.id);detailEdit.querySelectorAll('input[name="status"]').forEach(input=>input.checked=input.value===row.status);by('ovDetailStatusNote').value=row.status==='invalid'?(row.review_note||''):'';updateDetailNote();
 fillDetailForm(row);setDetailMode(false);
 if(typeof detail.showModal==='function')detail.showModal();else detail.setAttribute('open','');
}));
detailEditButton?.addEventListener('click',()=>{if(!detailRecord)return;fillDetailForm(detailRecord);setDetailMode(true);});
by('ovDetailCancelEdit')?.addEventListener('click',()=>{if(detailRecord)fillDetailForm(detailRecord);setDetailMode(false);});
const checkboxes=[...document.querySelectorAll('.ov-row-select')],all=by('ovSelectAll'),bulk=by('ovBulkReview');
function chosen(){return checkboxes.filter(box=>box.checked).map(box=>box.value);}
function refreshSelection(){const selected=chosen();
 checkboxes.forEach(box=>box.closest('tr')?.classList.toggle('ov-batch-selected',box.checked));
 if(all){all.checked=checkboxes.length>0&&selected.length===checkboxes.length;all.indeterminate=selected.length>0&&selected.length<checkboxes.length;}
 if(bulk)bulk.disabled=selected.length===0;
 if(by('ovSelectedCount'))by('ovSelectedCount').textContent=(ui.count||'Selected: __COUNT__').replace('__COUNT__',String(selected.length));
}
all?.addEventListener('change',()=>{checkboxes.forEach(box=>box.checked=all.checked);refreshSelection();});
checkboxes.forEach(box=>box.addEventListener('change',refreshSelection));
bulk?.addEventListener('click',()=>{const ids=chosen();if(ids.length)openReview(ids,null);});
refreshSelection();
const restore=window.OV_BULK_REVIEW_RESTORE;
if(restore&&Array.isArray(restore.ids)&&restore.ids.length){
 const selectedIds=new Set(restore.ids.map(String));
 checkboxes.forEach(box=>box.checked=selectedIds.has(box.value));
 refreshSelection();openReview(restore.ids,null);
 const selectedStatus=choices.find(choice=>choice.value===restore.status);
 if(selectedStatus)selectedStatus.checked=true;
 if(note)note.value=String(restore.note||'');updateNote();
 const reviewError=by('ovReviewError');if(reviewError){reviewError.textContent=String(restore.error||'');reviewError.hidden=!restore.error;}
}
document.querySelectorAll('[data-close]').forEach(btn=>btn.addEventListener('click',()=>by(btn.dataset.close)?.close()));
const nextFlow=new URLSearchParams(window.location.search);
if(nextFlow.get('open_next')==='1'){
 const excluded=nextFlow.get('exclude')||'';
 const nextButton=[...document.querySelectorAll('.ov-name-preview')].find(btn=>String(btn.dataset.id)!==excluded&&records[btn.dataset.id]?.status==='pending');
 nextButton?.click();
}
})();

