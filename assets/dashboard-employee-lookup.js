'use strict';
(()=>{
 const root=document.getElementById('escoEmployeeLookup');
 const launch=document.querySelector('[data-employee-lookup-open]');
 if(!root||!launch)return;
 const input=root.querySelector('#escoEmployeeLookupInput');
 const status=root.querySelector('#escoEmployeeLookupStatus');
 const results=root.querySelector('#escoEmployeeLookupResults');
 const detail=root.querySelector('#escoEmployeeLookupDetail');
 const lang=root.dataset.lang==='ja'?'ja':'vi';
 const text={
  vi:{loading:'Đang tìm hồ sơ…',empty:'Nhập mã hồ sơ, họ tên hoặc Katakana để bắt đầu.',none:'Không tìm thấy hồ sơ phù hợp.',error:'Không thể tìm hồ sơ lúc này. Hãy thử lại sau.',count:n=>`${n} kết quả`,person:'Cá nhân',work:'Công việc & lưu trú',dispatch:'Đơn vị liên quan',address:'Địa chỉ',note:'Ghi chú',name:'Họ và tên',kana:'Tên Katakana',birth:'Ngày sinh',age:'tuổi',gender:'Giới tính',phone:'Số điện thoại',company:'Doanh nghiệp',status:'Tình trạng làm việc',visa:'Tư cách lưu trú',expiry:'Hạn visa',group:'Nhóm',arrival:'Ngày nhập cảnh',planned:'Ngày hết hạn dự kiến',resigned:'Ngày nghỉ việc',dispatchCompany:'Công ty phái cử',jlpt:'Năng lực tiếng Nhật',sbi:'Mã SBI',account:'Tài khoản thành viên',addressText:'Địa chỉ / số phòng',noteText:'Nội dung ghi chú',active:'Đang làm việc',inactive:'Đã nghỉ việc',accountActive:'Đang hoạt động',accountLocked:'Đang khóa',noAccount:'Chưa liên kết tài khoản',noNote:'Chưa có ghi chú',noAddress:'Chưa nhập địa chỉ'},
  ja:{loading:'プロフィールを検索しています…',empty:'プロフィールID、氏名またはカタカナを入力してください。',none:'該当するプロフィールが見つかりません。',error:'検索できませんでした。しばらくしてから再度お試しください。',count:n=>`${n}件`,person:'個人情報',work:'勤務・在留情報',dispatch:'所属情報',address:'住所',note:'備考',name:'氏名',kana:'カタカナ氏名',birth:'生年月日',age:'歳',gender:'性別',phone:'電話番号',company:'企業',status:'就業状況',visa:'在留資格',expiry:'在留期限',group:'グループ',arrival:'入国日',planned:'在留期限予定',resigned:'退職日',dispatchCompany:'送り出し機関',jlpt:'日本語能力',sbi:'SBI番号',account:'会員アカウント',addressText:'住所・部屋番号',noteText:'備考内容',active:'就業中',inactive:'退職済み',accountActive:'有効',accountLocked:'停止中',noAccount:'アカウント未連携',noNote:'備考なし',noAddress:'住所未登録'}
 }[lang];
 let timer=0,requestId=0,items=[];
 const esc=value=>String(value??'').replace(/[&<>"']/g,char=>({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[char]));
 const value=(data,key)=>{const v=String(data[key]??'').trim();return v===''?'—':v};
 const age=date=>{const m=String(date||'').match(/^(\d{4})-(\d{2})-(\d{2})$/);if(!m)return '';const today=new Date();let n=today.getFullYear()-Number(m[1]);if(today.getMonth()+1<Number(m[2])||(today.getMonth()+1===Number(m[2])&&today.getDate()<Number(m[3])))n--;return n>=0?` (${n} ${text.age})`:''};
 const showImageFallback=(element,initial)=>{element.innerHTML=esc(initial||'?');};
 const photoMarkup=(url,name,classes)=>{const initial=Array.from(String(name||'?').trim())[0]||'?';return `<span class="${classes}" data-fallback="${esc(initial)}">${url?`<img src="${esc(url)}" alt="${esc(name)}">`:esc(initial)}</span>`;};
 const attachImageFallbacks=scope=>scope.querySelectorAll('img').forEach(img=>img.addEventListener('error',()=>{const host=img.parentElement;if(host)showImageFallback(host,host.dataset.fallback||'?');},{once:true}));
 const open=()=>{root.hidden=false;document.body.classList.add('esco-lookup-open');status.textContent=text.empty;results.innerHTML='';detail.hidden=true;input.value='';window.setTimeout(()=>input.focus(),30);};
 const close=()=>{root.hidden=true;document.body.classList.remove('esco-lookup-open');launch.focus();};
 const renderResults=()=>{
  if(!items.length){results.innerHTML=`<div class="esco-employee-lookup-empty">${esc(text.none)}</div>`;return;}
  results.innerHTML=items.map((item,index)=>`<button type="button" class="esco-employee-lookup-result" data-employee-result="${index}">${photoMarkup(item.portrait,item.name,'esco-employee-lookup-result-photo')}<span class="esco-employee-lookup-result-copy"><strong>${esc(item.name)}</strong><small>${esc([item.katakana,item.company].filter(Boolean).join(' · '))}</small></span><code class="esco-employee-lookup-result-code">${esc(item.code)}</code></button>`).join('');
  attachImageFallbacks(results);
 };
 const row=(label,val)=>`<div class="esco-employee-lookup-field"><small>${esc(label)}</small><strong>${esc(val||'—')}</strong></div>`;
 const group=(title,fields,wide=false,single=false)=>`<section class="esco-employee-lookup-group${wide?' wide':''}"><h4>${esc(title)}</h4><div class="esco-employee-lookup-fields${single?' single':''}">${fields.join('')}</div></section>`;
 const renderDetail=person=>{
  results.innerHTML='';results.hidden=true;detail.hidden=false;
  const photo=root.querySelector('#escoEmployeeLookupPhoto');photo.dataset.fallback=Array.from(String(person.name||'?').trim())[0]||'?';photo.innerHTML=person.portrait?`<img src="${esc(person.portrait)}" alt="${esc(person.name)}">`:esc(photo.dataset.fallback);attachImageFallbacks(photo);
  root.querySelector('#escoEmployeeLookupName').textContent=person.name||'—';
  const kana=root.querySelector('#escoEmployeeLookupKana');kana.textContent=person.katakana||'';kana.hidden=!person.katakana;
  root.querySelector('#escoEmployeeLookupCompany').textContent=person.company||'—';
  const statusLabel=person.work_status==='active'?text.active:text.inactive;
  const gender=lang==='ja'?({Nam:'男性','Nữ':'女性',Male:'男性',Female:'女性'}[person.gender]||person.gender||'—'):(person.gender||'—');
  root.querySelector('#escoEmployeeLookupBadges').innerHTML=`<span class="esco-employee-lookup-badge">${esc(person.code)}</span><span class="esco-employee-lookup-badge ${person.work_status==='active'?'is-working':'is-retired'}">${esc(statusLabel)}</span>${person.visa?`<span class="esco-employee-lookup-badge">${esc(person.visa)}</span>`:''}`;
  const groups=[];
  groups.push(group(text.person,[row(text.name,value(person,'name')),row(text.birth,value(person,'birth')+age(person.birth)),row(text.gender,gender),row(text.phone,value(person,'phone'))]));
  groups.push(group(text.work,[row(text.company,value(person,'company')),row(text.status,statusLabel),row(text.visa,value(person,'visa')),row(text.expiry,value(person,'visa_expiry')),row(text.group,value(person,'group_number')),row(text.arrival,value(person,'arrival_date')),row(text.planned,value(person,'expected_expiry')),row(text.resigned,value(person,'resignation_date'))]));
  const account=person.account_username?`${person.account_username} · ${person.account_active?text.accountActive:text.accountLocked}`:text.noAccount;
  groups.push(group(text.dispatch,[row(text.dispatchCompany,value(person,'dispatch_company')),row(text.jlpt,value(person,'jlpt')),row(text.sbi,value(person,'sbi')),row(text.account,account)]));
  groups.push(group(text.address,[row(text.addressText,person.address||text.noAddress)],false,true));
  groups.push(group(text.note,[row(text.noteText,person.note||text.noNote)],true,true));
  root.querySelector('#escoEmployeeLookupGroups').innerHTML=groups.join('');
  root.querySelector('#escoEmployeeLookupOpenProfile').href=person.detail_url;
 };
 const search=async()=>{
  const query=input.value.trim(),current=++requestId;window.clearTimeout(timer);detail.hidden=true;results.hidden=false;items=[];
  if(!query){status.textContent=text.empty;results.innerHTML='';return;}
  status.textContent=text.loading;results.innerHTML='';
  try{const url=new URL(root.dataset.endpoint,window.location.href);url.searchParams.set('q',query);const response=await fetch(url.toString(),{credentials:'same-origin',headers:{Accept:'application/json'}});const payload=await response.json();if(current!==requestId)return;if(!response.ok||!payload.ok)throw new Error('lookup');items=Array.isArray(payload.items)?payload.items:[];status.textContent=items.length?text.count(items.length):'';renderResults();}
  catch(_error){if(current!==requestId)return;status.textContent=text.error;results.innerHTML='';}
 };
 launch.addEventListener('click',open);
 root.querySelectorAll('[data-employee-lookup-close]').forEach(button=>button.addEventListener('click',close));
 input.addEventListener('input',()=>{window.clearTimeout(timer);timer=window.setTimeout(search,220);});
 results.addEventListener('click',event=>{const button=event.target.closest('[data-employee-result]');if(!button)return;const person=items[Number(button.dataset.employeeResult)];if(person)renderDetail(person);});
 root.querySelector('#escoEmployeeLookupBack').addEventListener('click',()=>{detail.hidden=true;results.hidden=false;renderResults();input.focus();});
 document.addEventListener('keydown',event=>{
  if((event.ctrlKey||event.metaKey)&&event.key.toLowerCase()==='k'){event.preventDefault();if(root.hidden)open();else input.focus();}
  if(!root.hidden&&event.key==='Escape'){event.preventDefault();close();}
 });
})();
