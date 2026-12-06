'use strict';
function editTable(id,on){const root=document.getElementById(id);if(!root)return;root.classList.toggle('editing',on);if(!on){root.querySelectorAll('[data-original]').forEach(el=>{if(el.type==='checkbox')el.checked=el.dataset.original==='1';else el.value=el.dataset.original;});}}
function filterTable(inputId,tableId){const query=(document.getElementById(inputId)?.value||'').trim().toLocaleLowerCase();document.querySelectorAll('#'+tableId+' tbody tr').forEach(row=>{row.hidden=!row.textContent.toLocaleLowerCase().includes(query);});}
function confirmDelete(message){return confirm(message);}
