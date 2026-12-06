'use strict';
(()=>{
 const ja=(document.documentElement.lang||'').startsWith('ja');
 const check=form=>{
  const files=[...form.querySelectorAll('input[type="file"]')].flatMap(input=>[...input.files]);
  const oversized=files.filter(file=>file.size>5*1024*1024);
  const invalid=files.filter(file=>!file.name.toLowerCase().endsWith('.pdf'));
  const issues=[];
  if(oversized.length)issues.push((ja?'5MBを超えるファイル：':'Tệp vượt quá 5 MB: ')+oversized.map(file=>file.name).join(', '));
  if(invalid.length)issues.push(ja?'PDFのみ選択してください。':'Chỉ chọn tệp PDF.');
  if(files.length>15)issues.push(ja?'一度に15件まで選択してください。':'Mỗi lần chỉ chọn tối đa 15 tệp.');
  const message=issues.join('\n');form.querySelector('[data-pdf-warning]').textContent=message;
  form.querySelectorAll('button[type="submit"]').forEach(button=>button.disabled=!!message);
  return message;
 };
 document.querySelectorAll('[data-fy-pdf-form]').forEach(form=>{
  form.querySelectorAll('input[type="file"]').forEach(input=>input.addEventListener('change',()=>{const message=check(form);if(message)alert(message);}));
  form.addEventListener('submit',event=>{const message=check(form);if(message){event.preventDefault();alert(message);}});
 });
 const bulk=document.getElementById('fy-pdf-delete-form'),all=document.getElementById('fy-pdf-select-all');
 if(bulk&&all){
  const rows=[...document.querySelectorAll('.fy-pdf-row-select')],button=document.getElementById('fy-pdf-delete-selected'),counter=document.getElementById('fy-pdf-selected-count');
  const sync=()=>{const count=rows.filter(row=>row.checked).length;button.disabled=count===0;all.disabled=rows.length===0;all.checked=rows.length>0&&count===rows.length;all.indeterminate=count>0&&count<rows.length;counter.textContent=ja?'選択：'+count+' / '+rows.length:'Đã chọn '+count+' / '+rows.length+' tệp';};
  all.addEventListener('change',()=>{rows.forEach(row=>row.checked=all.checked);sync();});rows.forEach(row=>row.addEventListener('change',sync));
  bulk.addEventListener('submit',event=>{const count=rows.filter(row=>row.checked).length;if(!count||!confirm(ja?count+'件のPDFを削除しますか？元に戻せません。':'Xóa '+count+' tệp PDF đã chọn? Không thể khôi phục.'))event.preventDefault();});
  sync();
 }
})();
