'use strict';
(()=>{
 const config=JSON.parse(document.getElementById('fyZipData').textContent);
 const button=document.getElementById('fyZipStart'),status=document.getElementById('fyZipStatus'),progress=document.getElementById('fyZipProgress'),download=document.getElementById('fyZipDownload');
 const text=(vi,ja)=>config.ja?ja:vi;
 const safe=value=>(String(value||'').replace(/[\x00-\x1f<>:"/\\|?*]/g,'_').replace(/^[. ]+|[. ]+$/g,'').slice(0,160)||'Ho_so');
 function unique(name,used){let candidate=name,index=2;while(used.has(candidate.toLowerCase())){const suffix=' ('+(index++)+')',dot=name.lastIndexOf('.');candidate=dot>0?name.slice(0,dot)+suffix+name.slice(dot):name+suffix;}used.add(candidate.toLowerCase());return candidate;}
 let blobUrl=null,running=false;
 async function summary(worker){
  const body=new FormData();body.append('csrf',config.csrf);body.append('year',String(config.year));body.append('profile_ids[]',String(worker.id));
  const response=await fetch(config.printUrl,{method:'POST',credentials:'same-origin',body});
  if(!response.ok)throw Error(text('Không mở được bản tổng hợp.','一覧表を取得できません。'));
  const html=await response.text();const frame=document.createElement('iframe');frame.title='PDF rendering';frame.setAttribute('aria-hidden','true');frame.style.cssText='position:fixed;left:-12000px;top:0;width:900px;height:1200px;border:0;pointer-events:none';
  try{
   await new Promise((resolve,reject)=>{const timer=setTimeout(()=>reject(Error(text('Hết thời gian tạo trang PDF.','PDFページの読み込みがタイムアウトしました。'))),45000);frame.onload=()=>{clearTimeout(timer);resolve();};frame.srcdoc=html;document.body.append(frame);});
   const doc=frame.contentDocument,sheet=doc.querySelector('.sheet');if(!sheet)throw Error(text('Bản tổng hợp không hợp lệ; hãy đăng nhập lại.','一覧表が無効です。再ログインしてください。'));
   doc.querySelector('.toolbar')?.remove();sheet.style.cssText+=';width:210mm;max-width:none;min-height:297mm;margin:0;box-shadow:none;break-after:auto;transform:none';
   await doc.fonts.ready;
   await new Promise((resolve,reject)=>{const script=doc.createElement('script'),timer=setTimeout(()=>reject(Error('PDF library timeout')),45000);script.src=config.pdfLibrary;script.onload=()=>{clearTimeout(timer);resolve();};script.onerror=()=>{clearTimeout(timer);reject(Error(text('Không tải được thư viện PDF.','PDFライブラリーを読み込めません。')));};doc.head.append(script);});
   const output=await frame.contentWindow.html2pdf().set({margin:0,image:{type:'jpeg',quality:0.97},html2canvas:{scale:2,scrollX:0,scrollY:0,windowWidth:900,backgroundColor:'#ffffff'},jsPDF:{unit:'mm',format:'a4',orientation:'portrait'},pagebreak:{mode:['css','legacy'],avoid:['tr']}}).from(sheet).outputPdf('arraybuffer');
   // Copy out of the iframe realm before removing it; ZIP expects this window's byte array.
   return new Uint8Array(output).slice();
  }finally{frame.remove();}
 }
 button.addEventListener('click',async()=>{
  if(running)return;running=true;button.disabled=true;download.hidden=true;progress.value=0;
  try{
   if(typeof JSZip==='undefined')throw Error(text('Không tải được thư viện ZIP.','ZIPライブラリーを読み込めません。'));
   const zip=new JSZip(),folders=new Set();
   for(const [index,worker] of config.workers.entries()){
    status.textContent=text('Đang đóng gói: ','作成中：')+worker.name+' ('+(index+1)+'/'+config.workers.length+')';
    const folder=zip.folder(unique(safe(worker.name),folders)),names=new Set();
    const pdf=await summary(worker);folder.file(unique('扶養家族申告・書類確認一覧_'+config.year+'.pdf',names),pdf,{binary:true});
    for(const file of worker.files){
     status.textContent=worker.name+' — '+file.name;
     const response=await fetch(file.url,{credentials:'same-origin'});if(!response.ok)throw Error(text('Không đọc được PDF: ','PDFを取得できません：')+file.name);
     const bytes=await response.arrayBuffer(),header=new TextDecoder('latin1').decode(bytes.slice(0,1024));if(!header.includes('%PDF-'))throw Error(text('Tệp trả về không phải PDF: ','PDF以外の応答です：')+file.name);
     // Archive the original response bytes. Never re-render or recompress attached PDFs.
     folder.file(unique(safe(file.name),names),bytes,{binary:true,compression:'STORE'});
    }
    progress.value=index+1;
   }
   status.textContent=text('Đang tạo tệp ZIP…','ZIPファイルを作成中…');
   const blob=await zip.generateAsync({type:'blob',compression:'STORE',streamFiles:true});
   if(blobUrl)URL.revokeObjectURL(blobUrl);blobUrl=URL.createObjectURL(blob);download.href=blobUrl;
   download.download=safe(config.workers.map(worker=>worker.name).join('_'))+'_'+config.date+'.zip';download.hidden=false;
   status.textContent=text('Đã tạo ZIP. Bấm Tải ZIP nếu trình duyệt chưa tự tải.','ZIPを作成しました。保存されない場合は「ZIPを保存」を押してください。');download.click();
  }catch(error){status.textContent=text('Không tạo được ZIP: ','ZIPを作成できません：')+(error.message||String(error));}
  finally{running=false;button.disabled=false;}
 });
 button.click();
})();
