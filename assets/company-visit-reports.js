(()=>{'use strict';
const printButton=document.getElementById('cvrPrint');
if(printButton){printButton.addEventListener('click',async()=>{printButton.disabled=true;try{const form=document.getElementById('cvrPrintLog');if(form){const response=await fetch(form.action,{method:'POST',body:new FormData(form),credentials:'same-origin',headers:{'X-Requested-With':'XMLHttpRequest'}});if(!response.ok)throw new Error('log');}}catch(_error){const message=window.CVR_PRINT?.error;if(message)window.alert(message);}finally{printButton.disabled=false;window.print();}});}
const typeSelect=document.getElementById('cvrReportType');
if(typeSelect){typeSelect.addEventListener('change',()=>{const workers=document.querySelector('input[name="sections[]"][value="workers"]');if(workers&&!workers.dataset.touched)workers.checked=typeSelect.value==='detailed';});document.querySelectorAll('input[name="sections[]"]').forEach(input=>input.addEventListener('change',()=>{if(input.value==='workers')input.dataset.touched='1';}));}
})();
