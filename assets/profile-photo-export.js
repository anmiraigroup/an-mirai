'use strict';
(()=>{
 const tbl=document.querySelector('#photoExportTable');if(!tbl)return;
 const boxes=[...tbl.querySelectorAll('.photo-export-check')];
 const all=document.querySelector('#photoSelectAll'),find=document.querySelector('#photoExportSearch');
 const progress=document.querySelector('#photoExportProgress'),count=document.querySelector('#photoSelected');
 const btn=document.querySelector('#photoExportBtn');
 function refresh(){count.textContent=boxes.filter(b=>b.checked).length;boxes.forEach(b=>b.closest('tr').classList.toggle('photo-selected',b.checked));}
 all.addEventListener('change',()=>{boxes.forEach(b=>{if(!b.closest('tr').hidden)b.checked=all.checked});refresh()});
 boxes.forEach(b=>b.addEventListener('change',refresh));
 find.addEventListener('input',()=>{const q=find.value.toLocaleLowerCase().trim();boxes.forEach(b=>b.closest('tr').hidden=!b.closest('tr').dataset.search.includes(q));all.checked=false;refresh()});
 btn.addEventListener('click',async()=>{
  const selected=boxes.filter(b=>b.checked);
  if(!selected.length){alert('Hãy chọn ảnh để xuất / 写真を選択してください');return;}
  if(selected.length>50){alert('Mỗi lần xuất tối đa 50 ảnh / 一度に50枚まで');return;}
  if(typeof JSZip==='undefined'){alert('Missing ZIP library');return;}
  btn.disabled=true;const zip=new JSZip(),names={};
  try{
   let i=0;
   for(const item of selected){
    i++;progress.textContent=`${i}/${selected.length}`;
    const response=await fetch(item.dataset.source,{credentials:'same-origin'});
    if(!response.ok)throw Error(`Image ${item.value} unavailable`);
    const jpeg=await response.blob();if(jpeg.type!=='image/jpeg')throw Error('Unexpected image format');
    let name=(item.dataset.name||'profile').normalize('NFC').replace(/[\\/:*?"<>|\x00-\x1F]/g,'_').replace(/[. ]+$/g,'').trim().slice(0,100)||'profile';
    names[name]=(names[name]||0)+1;
    if(names[name]>1)name+=`_${names[name]}`;
    zip.file(name+'.jpg',jpeg);
   }
   progress.textContent='ZIP…';
   const content=await zip.generateAsync({type:'blob',compression:'DEFLATE',compressionOptions:{level:3}});
   const url=URL.createObjectURL(content),a=document.createElement('a');
   a.href=url;a.download=`ESCO_profile_photos_${new Date().toISOString().slice(0,10)}.zip`;document.body.appendChild(a);a.click();a.remove();setTimeout(()=>URL.revokeObjectURL(url),60000);
   progress.textContent='✓';
  }catch(err){progress.textContent=String(err.message||err);}
  finally{btn.disabled=false;}
 });
 refresh();
})();
