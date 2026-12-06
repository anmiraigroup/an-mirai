'use strict';
(()=>{
 const root=document.querySelector('[data-photo-root]');
 if(!root)return;
 const employeePortraitRoot=root.hasAttribute('data-employee-portrait-root');
 const dialog=root.querySelector('[data-photo-dialog]');
 const canvas=dialog.querySelector('[data-photo-canvas]');
 const ctx=canvas.getContext('2d',{alpha:false});
 const fileInput=root.querySelector('[data-photo-input]');
 const replaceInput=dialog.querySelector('[data-photo-replace-input]');
 const adminEmployee=root.querySelector('[data-photo-employee]');
 const save=dialog.querySelector('[data-photo-save]');
 const zoom=dialog.querySelector('[data-photo-zoom]');
 const tilt=dialog.querySelector('[data-photo-tilt]');
 const message=dialog.querySelector('[data-photo-message]');
 let locale={};try{locale=JSON.parse(document.getElementById('photoLocale').textContent)}catch(e){}
 const tr=(key)=>locale[key]||key;
 let image=null,objectURL=null,currentId=0,currentEmployeeId=0,rotation=0,pan={x:0,y:0},drag=null,busy=false;
 const BG_URL='https://cdn.jsdelivr.net/npm/@mediapipe/selfie_segmentation@0.1.1675465747/';
 let segmentation=null,segmentationLoader=null;
 const W=360,H=480;
 const notify=(s)=>{message.textContent=s||'';};
 const reset=()=>{rotation=0;pan={x:0,y:0};zoom.value='1';tilt.value='0';notify('');draw()};
 function cover(){const quarter=Math.abs(Math.round(rotation/90))%2===1;const w=quarter?image.naturalHeight:image.naturalWidth,h=quarter?image.naturalWidth:image.naturalHeight;return Math.max(W/w,H/h)}
 function drawTo(c,ratio=1){
  if(!image)return;
  const x=c.getContext('2d',{alpha:false});x.imageSmoothingQuality='high';x.fillStyle='#e8ebf0';x.fillRect(0,0,W*ratio,H*ratio);
  x.save();x.translate((W/2+pan.x)*ratio,(H/2+pan.y)*ratio);
  x.rotate((rotation+Number(tilt.value))*Math.PI/180);
  const scale=cover()*Number(zoom.value)*ratio;x.scale(scale,scale);
  x.drawImage(image,-image.naturalWidth/2,-image.naturalHeight/2);x.restore();
 }
 function draw(){if(image)drawTo(canvas,1);}
 async function loadImage(src,isUrl){
  busy=true;save.disabled=true;notify(tr('loading'));
  try{
   const newImage=new Image();newImage.decoding='async';
   let imageSource=src;
   if(!isUrl){if(objectURL)URL.revokeObjectURL(objectURL);objectURL=URL.createObjectURL(src);imageSource=objectURL;}
   await new Promise((resolve,reject)=>{newImage.onload=resolve;newImage.onerror=reject;newImage.src=imageSource;});
   if(!newImage.naturalWidth)throw Error(tr('cant_decode'));
   image=newImage;reset();dialog.showModal();
  }catch(error){alert(error.message||tr('cant_decode'));}
  finally{busy=false;save.disabled=false;notify('');}
 }
 if(fileInput)fileInput.addEventListener('change',()=>{
  const f=fileInput.files?.[0];if(!f)return;
  if(f.size>20*1024*1024){alert(tr('too_large_source'));fileInput.value='';return;}
  currentId=0;
  currentEmployeeId=employeePortraitRoot?Number(root.dataset.employeeId)||0:(adminEmployee?Number(adminEmployee.value)||0:0);
  if(adminEmployee && !currentEmployeeId){alert(tr('choose_employee'));fileInput.value='';return;}
  loadImage(f,false);fileInput.value='';
 });
 root.querySelector('[data-photo-pick]')?.addEventListener('click',()=>fileInput?.click());
 root.querySelectorAll('[data-photo-edit]').forEach(btn=>btn.addEventListener('click',()=>{
  currentId=employeePortraitRoot?0:(Number(btn.dataset.photoEdit)||0);currentEmployeeId=employeePortraitRoot?Number(root.dataset.employeeId)||0:0;
  loadImage(btn.dataset.photoSource,true);
 }));
 root.querySelectorAll('[data-photo-replace]').forEach(btn=>btn.addEventListener('click',()=>{
  currentId=employeePortraitRoot?0:(Number(btn.dataset.photoReplace)||0);currentEmployeeId=employeePortraitRoot?Number(root.dataset.employeeId)||0:0;
  // Reuse the same editor; the employee cannot replace a completed approval.
  loadImage(btn.dataset.photoSource,true);
 }));
 replaceInput?.addEventListener('change',()=>{
  const f=replaceInput.files?.[0];if(!f)return;
  if(f.size>20*1024*1024){alert(tr('too_large_source'));replaceInput.value='';return;}
  loadImage(f,false);replaceInput.value='';
 });
 root.querySelectorAll('[data-photo-delete-form]').forEach(form=>form.addEventListener('submit',e=>{
  if(!confirm(tr('delete_confirm')))e.preventDefault();
 }));
 root.querySelector('[data-photo-portrait-delete]')?.addEventListener('click',async()=>{
  if(!employeePortraitRoot||!confirm(tr('delete_confirm')))return;
  const button=root.querySelector('[data-photo-portrait-delete]');button.disabled=true;
  try{
   const form=new FormData();form.append('csrf',root.dataset.csrf);form.append('action','portrait_delete');form.append('employee_id',String(Number(root.dataset.employeeId)||0));
   const response=await fetch(root.dataset.endpoint,{method:'POST',credentials:'same-origin',body:form,headers:{Accept:'application/json'}});const data=await response.json();
   if(!response.ok||!data.ok)throw Error(data.message||tr('upload_failed'));
   location.reload();
  }catch(error){notify(error.message||tr('upload_failed'));button.disabled=false;}
 });
 dialog.querySelector('[data-photo-left]').addEventListener('click',()=>{rotation-=90;pan={x:0,y:0};zoom.value=1;draw()});
 dialog.querySelector('[data-photo-right]').addEventListener('click',()=>{rotation+=90;pan={x:0,y:0};zoom.value=1;draw()});
 zoom.addEventListener('input',draw);tilt.addEventListener('input',draw);
 const removeBgBtn=dialog.querySelector('[data-photo-remove-bg]');
 const loadSegmentation=async()=>{
  if(segmentation)return segmentation;
  if(!segmentationLoader)segmentationLoader=new Promise((resolve,reject)=>{
   if(window.SelfieSegmentation)return resolve();
   const script=document.createElement('script');script.src=BG_URL+'selfie_segmentation.js';
   script.crossOrigin='anonymous';script.onload=resolve;script.onerror=()=>reject(Error('Could not load background model'));
   document.head.append(script);
  });
  await segmentationLoader;
  if(!window.SelfieSegmentation)throw Error('Segmentation unavailable');
  segmentation=new window.SelfieSegmentation({locateFile:(name)=>BG_URL+name});
  segmentation.setOptions({modelSelection:0});
  return segmentation;
 };
 removeBgBtn?.addEventListener('click',async()=>{
  if(!image||busy)return;
  busy=true;save.disabled=true;removeBgBtn.disabled=true;notify(tr('loading'));
  try{
   const engine=await loadSegmentation();
   const src=document.createElement('canvas');src.width=720;src.height=960;drawTo(src,2);
   const result=await new Promise((resolve,reject)=>{
    const stop=setTimeout(()=>reject(Error('Segmentation timeout')),30000);
    engine.onResults(r=>{clearTimeout(stop);resolve(r)});
    engine.send({image:src}).catch(err=>{clearTimeout(stop);reject(err)});
   });
   const comp=document.createElement('canvas');comp.width=src.width;comp.height=src.height;
   const cx=comp.getContext('2d');
   cx.drawImage(result.segmentationMask,0,0,comp.width,comp.height);
   cx.globalCompositeOperation='source-in';cx.drawImage(src,0,0);
   cx.globalCompositeOperation='destination-over';cx.fillStyle='#ffffff';cx.fillRect(0,0,comp.width,comp.height);
   cx.globalCompositeOperation='source-over';
   // Preserve the processed white-background photo as editable source.
   const blob=await new Promise(resolve=>comp.toBlob(resolve,'image/png'));
   if(!blob)throw Error('PNG creation failed');
   if(objectURL)URL.revokeObjectURL(objectURL);
   objectURL=URL.createObjectURL(blob);
   const next=new Image();await new Promise((resolve,reject)=>{next.onload=resolve;next.onerror=reject;next.src=objectURL});
   image=next;reset();notify(tr('bg_done'));
  }catch(err){notify(tr('bg_failed'));console.warn('Background removal unavailable',err);}
  finally{busy=false;save.disabled=false;removeBgBtn.disabled=false;}
 });
 dialog.querySelector('[data-photo-auto]').addEventListener('click',async()=>{
  pan={x:0,y:0};zoom.value=1;tilt.value=0;
  if('FaceDetector' in window && Math.abs(rotation)%180===0){
   try{
    const detector=new FaceDetector({fastMode:true,maxDetectedFaces:1});
    const faces=await detector.detect(image);
    if(faces?.length){
     const b=faces[0].boundingBox,s=cover(),fX=b.x+b.width/2-image.naturalWidth/2,fY=b.y+b.height/2-image.naturalHeight/2;
     // Face placed horizontally central and a little above the portrait's center.
     pan.x=-fX*s;pan.y=-fY*s-70;
     pan.x=Math.max(-W/2,Math.min(W/2,pan.x));pan.y=Math.max(-H/2,Math.min(H/2,pan.y));
    }else notify(tr('no_face'));
   }catch(e){notify(tr('no_face'));}
  }else notify(tr('no_face'));
  draw();
 });
 canvas.addEventListener('pointerdown',event=>{
  if(!image)return;canvas.setPointerCapture(event.pointerId);drag={x:event.clientX,y:event.clientY,ox:pan.x,oy:pan.y};
 });
 canvas.addEventListener('pointermove',event=>{
  if(!drag)return;
  const rect=canvas.getBoundingClientRect();
  pan.x=drag.ox+(event.clientX-drag.x)*W/rect.width;pan.y=drag.oy+(event.clientY-drag.y)*H/rect.height;draw();
 });
 for(const type of ['pointerup','pointercancel','lostpointercapture'])canvas.addEventListener(type,()=>{drag=null});
 dialog.querySelectorAll('[data-photo-cancel]').forEach(btn=>btn.addEventListener('click',()=>{if(!busy)dialog.close()}));
 dialog.addEventListener('close',()=>{if(objectURL){URL.revokeObjectURL(objectURL);objectURL=null;}});
 async function convert(){
  for(const size of [2,1.5,1]){
   const out=document.createElement('canvas');out.width=Math.round(W*size);out.height=Math.round(H*size);drawTo(out,size);
   for(const quality of [.87,.72,.56,.42]){
    const blob=await new Promise(resolve=>out.toBlob(resolve,'image/jpeg',quality));
    if(blob&&blob.size<1900000)return blob;
   }
  }
  throw Error(tr('file_limit'));
 }
 dialog.querySelector('[data-photo-download]').addEventListener('click',async()=>{
  if(!image||busy)return;busy=true;notify(tr('loading'));
  try{const blob=await convert(),src=URL.createObjectURL(blob),a=document.createElement('a');a.href=src;a.download='profile-photo.jpg';a.click();setTimeout(()=>URL.revokeObjectURL(src),60000);notify('');}
  catch(error){notify(error.message||tr('file_limit'));}
  finally{busy=false;}
 });
 save.addEventListener('click',async()=>{
  if(!image||busy)return;busy=true;save.disabled=true;notify(tr('loading'));
  try{
   const blob=await convert(),form=new FormData();
   form.append('csrf',root.dataset.csrf);form.append('action',employeePortraitRoot?'portrait_upload':(currentId?'edit':'upload'));
   if(currentId)form.append('id',String(currentId));
   if(currentEmployeeId)form.append('employee_id',String(currentEmployeeId));
   form.append(employeePortraitRoot?'portrait':'photo',blob,'profile.jpg');
   const r=await fetch(root.dataset.endpoint,{method:'POST',credentials:'same-origin',body:form,headers:{'Accept':'application/json'}});
   const data=await r.json();if(!r.ok||!data.ok)throw Error(data.message||'Error');
   dialog.close();location.reload();
  }catch(error){notify(error.message||tr('upload_failed'));}
  finally{busy=false;save.disabled=false;}
 });
})();
