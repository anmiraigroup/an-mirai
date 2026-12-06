/* AnMirai 外泊届: client-side Unicode PDF per company with PDF output only.
   Uses only the browser's own fonts; no third-party server receives personal data. */
(()=>{'use strict';
const doc=document,form=doc.querySelector('#ovExportForm');if(!form)return;
const records=JSON.parse(doc.querySelector('#ovExportRows')?.textContent||'{}');
const stamps=JSON.parse(doc.querySelector('#ovExportStamps')?.textContent||'{}');
const ui=window.OV_EXPORT_TEXT||{};
const progress=doc.querySelector('#ovExportProgress');
const selected=()=>[...doc.querySelectorAll('.ov-row-select:checked')].map(x=>records[x.value]).filter(Boolean);
const getValue=(id)=>doc.getElementById(id)?.value||'';
const selection=()=>({company:stamps[getValue('ovCompanyStamp')]||null,union:stamps[getValue('ovUnionStamp')]||null,companyDate:getValue('ovCompanyDate'),unionDate:getValue('ovUnionDate')});
function validate(){
 const rows=selected();
 if(!rows.length)throw new Error(ui.select||'Hãy chọn ít nhất một đơn.');
 const pick=selection();
 for(const [stamp,date,label] of [[pick.company,pick.companyDate,'company'],[pick.union,pick.unionDate,'union']]){
  if(!stamp)continue;
  if(!/^\d{4}-\d{2}-\d{2}$/.test(date)||Number.isNaN(Date.parse(date+'T00:00:00')))
   throw new Error(document.documentElement.lang==='ja'?'押印日を選択してください。':'Hãy chọn ngày đóng dấu.');
 }
 return {rows,pick};
}
function toggleStampDates(){
 for(const [kind,control,wrap,date] of [['company','ovCompanyStamp','ovCompanyDateWrap','ovCompanyDate'],['union','ovUnionStamp','ovUnionDateWrap','ovUnionDate']]){
  const enabled=getValue(control)!=='0'&&getValue(control)!=='';
  const region=doc.getElementById(wrap),input=doc.getElementById(date);
  if(region)region.hidden=!enabled;
  if(input){input.disabled=!enabled;input.required=enabled;if(enabled&&!input.value)input.value=new Date().toLocaleDateString('en-CA',{timeZone:'Asia/Tokyo'});}
 }
}
for(const id of ['ovCompanyStamp','ovUnionStamp'])doc.getElementById(id)?.addEventListener('change',toggleStampDates);toggleStampDates();
const safeName=(s)=>String(s||'Unknown').replace(/[\\/:*?"<>|\x00-\x1f]/g,'_').replace(/\s+/g,' ').trim().slice(0,90)||'Unknown';
const warning=(s)=>{progress.textContent=s;progress.style.color='#b91c1c';};
const stampCanvas=(stamp,date)=>{
  if(!stamp)return null;let c=doc.createElement('canvas');c.width=720;c.height=720;let g=c.getContext('2d');g.scale(2,2);g.clearRect(0,0,360,360);
  g.strokeStyle='#c62828';g.fillStyle='#c62828';g.lineWidth=8;g.beginPath();g.arc(180,180,160,0,Math.PI*2);g.stroke();
  g.lineWidth=3;g.beginPath();g.arc(180,180,148,0,Math.PI*2);g.stroke();g.beginPath();g.moveTo(35,136);g.lineTo(325,136);g.moveTo(35,224);g.lineTo(325,224);g.stroke();
  g.textAlign='center';g.textBaseline='middle';g.font='bold 58px "Noto Sans CJK JP", "Yu Gothic", Meiryo, sans-serif';g.fillText('承認',180,88);
  g.font='bold 39px "Noto Sans CJK JP", "Yu Gothic", Meiryo, sans-serif';g.fillText(date.replace(/-/g,'/'),180,180,310);
  const name=String(stamp.person_name||'').replace(/^[・·•\s]+|[・·•\s]+$/g,'');g.font=`bold ${name.length>5?35:53}px "Noto Sans CJK JP", "Yu Gothic", Meiryo, sans-serif`;g.fillText(name,180,275,290);
  return c;
};
const allToggle=doc.querySelector('#ovSelectAll');
const checkboxes=[...doc.querySelectorAll('.ov-row-select')];
const updateSelectedRows=()=>{
  let n=0;
  for(const checkbox of checkboxes){
    const checked=checkbox.checked;
    checkbox.closest('tr')?.classList.toggle('ov-export-selected',checked);
    checkbox.closest('tr')?.setAttribute('aria-selected',checked?'true':'false');
    if(checked)n++;
  }
  if(allToggle){allToggle.checked=checkboxes.length>0&&n===checkboxes.length;allToggle.indeterminate=n>0&&n<checkboxes.length;}
  const counter=doc.getElementById('ovExportSelectedCount');
  if(counter){const template=window.OV_EXPORT_SELECTED_TEMPLATE||'Đã chọn: __COUNT__ đơn';counter.textContent=template.replace('__COUNT__',String(n));}
};
allToggle?.addEventListener('change',e=>{checkboxes.forEach(x=>x.checked=e.target.checked);updateSelectedRows()});
checkboxes.forEach(x=>x.addEventListener('change',updateSelectedRows));
updateSelectedRows();
function newPage(row,pick){
 const width=1240,height=1754,scale=2,c=doc.createElement('canvas');c.width=width*scale;c.height=height*scale;
 const g=c.getContext('2d');g.scale(scale,scale);g.fillStyle='#fff';g.fillRect(0,0,width,height);
 const black='#171b23';g.fillStyle=black;g.textBaseline='alphabetic';
 const draw=(str,x,y,size=24,bold=false,maxWidth=1140,align='left')=>{g.textAlign=align;g.font=`${bold?'700':'400'} ${size}px "Noto Sans CJK JP","Yu Gothic",Meiryo,"Arial",sans-serif`;g.fillStyle=black;g.fillText(String(str||''),x,y,maxWidth);};
 const line=(x1,y1,x2,y2,color='#444',w=1.5)=>{g.beginPath();g.strokeStyle=color;g.lineWidth=w;g.moveTo(x1,y1);g.lineTo(x2,y2);g.stroke()};
 const rect=(x,y,w,h)=>{g.strokeStyle='#444';g.lineWidth=1.5;g.strokeRect(x,y,w,h)};
 const x=60,right=1180;
 draw('外　泊　届',70,110,47,true);draw('Giấy phép Ngủ bên ngoài',70,155,27,true);
 // Explicit 2x2 approval table: two title cells above two separate seal cells.
 g.fillStyle='#eef3f8';g.fillRect(840,45,169,40);g.fillRect(1009,45,169,40);
 g.fillStyle='#fff';g.fillRect(840,85,169,115);g.fillRect(1009,85,169,115);
 rect(840,45,169,40);rect(1009,45,169,40);rect(840,85,169,115);rect(1009,85,169,115);
 draw('企業担当者',924.5,72,17,true,163,'center');draw('組合担当者',1093.5,72,17,true,163,'center');
 const cd=pick.company?stampCanvas(pick.company,pick.companyDate):null;
 const ud=pick.union?stampCanvas(pick.union,pick.unionDate):null;
 if(cd)g.drawImage(cd,874.5,92,100,100);if(ud)g.drawImage(ud,1043.5,92,100,100);
 let y=225;
 const rules=[
 ['・外泊の14日間前までに、申請してください。','Điền và gửi đơn xin ngủ ngoài trước 14 ngày.'],
 ['・外泊先では日本のルールを守り、危険行為をしないこと。','Tuân thủ luật pháp Nhật Bản và tránh hành vi nguy hiểm.'],
 ['・他の実習生の寮に泊まってはいけません。','Không được tự ý ở tại ký túc xá của thực tập sinh khác.'],
 ['・交通事故等が発生した時は、すぐに担当者へ連絡すること。','Nếu có tai nạn, hãy liên hệ người quản lý ngay.'],
 ['・在留カードと保険証を必ず携帯すること。','Luôn mang theo thẻ ngoại kiều và thẻ bảo hiểm.'],
 ['・仕事の前日までに必ず帰ってくること。','Phải về trước ngày làm việc, tránh ảnh hưởng tới công việc.']
 ];
 for(const [ja,vi] of rules){draw(ja,70,y,22,false,1100);y+=31;draw(vi,70,y,20,false,1100);y+=42;}
 y+=14; const rowH=115;
 // Company, name, date-of-arrival block
 rect(65,y,1115,rowH);line(490,y,490,y+rowH);line(915,y,915,y+rowH);line(65,y+40,1180,y+40);
 draw('所属 / Tên công ty',80,y+29,20);draw('氏名 / Họ và tên',505,y+29,20);draw('入国日 / Ngày đến Nhật',930,y+29,18);
 draw(row.company_name,80,y+82,25,true,395);draw(row.employee_name,505,y+82,25,true,395);draw(row.arrival_japan||'—',930,y+82,23,false,238);
 y+=rowH+22;
 const tbox=(label,value,boxH=115)=>{rect(65,y,1115,boxH);line(370,y,370,y+boxH);draw(label,80,y+52,22,true,278);const parts=wrapText(g,String(value||''),780,23);parts.slice(0,3).forEach((s,i)=>draw(s,388,y+45+i*29,23,i===0,770));y+=boxH;};
 tbox('理由 / Lý do',row.reason_label+(row.reason_other?' / '+row.reason_other:''),110);
 tbox('住所 / Địa chỉ',row.stay_address,140);
 tbox('連絡先 / Liên lạc',row.contact,105);
 rect(65,y,1115,108);line(370,y,370,y+108);
 draw('外泊期間 / Ngày đi – về',80,y+55,21,true,280);draw(String(row.start_date||'')+'  ～  '+String(row.end_date||''),395,y+58,25,true,745);y+=130;
 tbox('緊急連絡先 / Liên lạc khẩn cấp',row.emergency_contact,150);
 y+=35;draw('実習担当者と組合の承認を頂くまで、外泊できません。',70,y,23,true);y+=35;
 draw('Không được ở ngoài khi chưa có xác nhận của công ty và nghiệp đoàn.',70,y,20);y+=50;
 draw('自己責任を持って記入してください。',70,y,21);y+=30;draw('Chịu trách nhiệm về những thông tin đã khai.',70,y,20);
 draw('提出日 / Ngày nộp: '+String(row.created_at||'').slice(0,10),1170,1700,19,false,800,'right');
 return c;
}
function wrapText(g,text,maxWidth,fontSize){g.font=`${fontSize}px "Noto Sans CJK JP",Meiryo,Arial,sans-serif`;const result=[];
 for(const paragraph of text.split('\n')){let line='';for(const c of [...paragraph]){if(line&&g.measureText(line+c).width>maxWidth){result.push(line);line=c}else line+=c;}result.push(line);}return result;}
const TE=new TextEncoder();function bytes(str){return TE.encode(str)};
function serializePage(c){const w=c.width,h=c.height,raw=atob(c.toDataURL('image/jpeg',0.99).split(',')[1]),jpeg=new Uint8Array(raw.length);for(let j=0;j<raw.length;j++)jpeg[j]=raw.charCodeAt(j);c.width=1;c.height=1;return {width:w,height:h,jpeg};}
function pdfFromCanvases(pages){let sections=[],offsets=[0],length=0;const emit=part=>{let data=typeof part==='string'?bytes(part):part;sections.push(data);length+=data.length};
 const start=id=>{offsets[id]=length;emit(id+' 0 obj\n')};const end=()=>emit('\nendobj\n');const n=pages.length;
 emit('%PDF-1.4\n%\xC2\xB5\xC2\xB5\n');start(1);emit('<< /Type /Catalog /Pages 2 0 R >>');end();
 start(2);emit('<< /Type /Pages /Kids ['+Array.from({length:n},(_,i)=>(5+3*i)+' 0 R').join(' ') +'] /Count '+n+' >>');end();
 for(let i=0;i<n;i++){
   const id=3+i*3,content='q 595.28 0 0 841.89 0 0 cm /Im0 Do Q',jpeg=pages[i].jpeg;
   start(id);emit('<< /Length '+bytes(content).length+' >>\nstream\n'+content+'\nendstream');end();
   start(id+1);emit('<< /Type /XObject /Subtype /Image /Width '+pages[i].width+' /Height '+pages[i].height+' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length '+jpeg.length+' >>\nstream\n');emit(jpeg);emit('\nendstream');end();
   start(id+2);emit('<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595.28 841.89] /Resources << /XObject << /Im0 '+(id+1)+' 0 R >> >> /Contents '+id+' 0 R >>');end();
 }
 const xref=length;emit('xref\n0 '+(3+3*n)+'\n0000000000 65535 f \n');for(let i=1;i<=2+3*n;i++)emit(String(offsets[i]||0).padStart(10,'0')+' 00000 n \n');
 emit('trailer\n<< /Root 1 0 R /Size '+(3+3*n)+' >>\nstartxref\n'+xref+'\n%%EOF');
 return new Blob(sections,{type:'application/pdf'});
}
const download=(blob,name)=>{const a=doc.createElement('a');a.href=URL.createObjectURL(blob);a.download=name;doc.body.append(a);a.click();setTimeout(()=>{URL.revokeObjectURL(a.href);a.remove()},2000)};
const previewButton=doc.querySelector('#ovPdfPreview');
const makePdf=async(rows,pick)=>{const pages=[];for(let i=0;i<rows.length;i++){if(progress)progress.textContent=`${ui.previewing||'Đang tạo PDF'} ${rows[i].company_name} ${i+1}/${rows.length}`;pages.push(serializePage(newPage(rows[i],pick)));if(i%6===5)await new Promise(resolve=>setTimeout(resolve,0));}return pdfFromCanvases(pages);};
previewButton?.addEventListener('click',async()=>{
 const popup=window.open('about:blank','_blank','popup=yes,width=1100,height=850,resizable=yes,scrollbars=yes');
 if(!popup){warning(document.documentElement.lang==='ja'?'PDFプレビューのポップアップがブロックされました。ポップアップを許可してください。':'Trình duyệt đã chặn cửa sổ PDF. Hãy cho phép cửa sổ bật lên rồi thử lại.');return;}
 popup.document.write('<!doctype html><html><head><meta charset="utf-8"><title>PDF</title><style>body{font:16px system-ui,sans-serif;padding:2rem;color:#253247}</style></head><body>PDFを準備しています… / Đang chuẩn bị PDF…</body></html>');popup.document.close();
 try{
  previewButton.disabled=true;progress.style.color='';progress.textContent=ui.previewing||'Đang tạo PDF…';
  const {rows,pick}=validate();const requestKey=JSON.stringify({ids:[...doc.querySelectorAll('.ov-row-select:checked')].map(x=>x.value).sort(),...selection()});
  const audit=new FormData(form);audit.set('format','pdf');if(!window.OV_WINDOWS_TICKET&&!window.OV_EXPORT_LOG_URL)throw new Error('Missing PDF audit endpoint');
  const blob=await makePdf(rows,pick);const current=JSON.stringify({ids:[...doc.querySelectorAll('.ov-row-select:checked')].map(x=>x.value).sort(),...selection()});if(requestKey!==current)throw new Error(document.documentElement.lang==='ja'?'選択が変更されました。もう一度PDFを表示してください。':'Đơn hoặc con dấu đã thay đổi. Hãy mở PDF lại.');
  if(!window.OV_WINDOWS_TICKET){const response=await fetch(window.OV_EXPORT_LOG_URL,{method:'POST',body:audit,credentials:'same-origin'});const result=await response.json();if(!response.ok||!result.ok)throw new Error(result.error||'PDF audit failed');}
  const url=URL.createObjectURL(blob);popup.location.replace(url);progress.textContent='';
 }catch(e){console.error(e);if(!popup.closed)popup.close();warning((ui.error||'Không thể tạo PDF')+': '+e.message)}finally{previewButton.disabled=false;}
});
})();

