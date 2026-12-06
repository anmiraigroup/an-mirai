(()=>{
 'use strict';
 const groups=[
  [['あ','a'],['い','i'],['う','u'],['え','e'],['お','o']],
  [['か','ka'],['き','ki'],['く','ku'],['け','ke'],['こ','ko']],
  [['さ','sa'],['し','shi'],['す','su'],['せ','se'],['そ','so']],
  [['た','ta'],['ち','chi'],['つ','tsu'],['て','te'],['と','to']],
  [['な','na'],['に','ni'],['ぬ','nu'],['ね','ne'],['の','no']],
  [['は','ha'],['ひ','hi'],['ふ','fu'],['へ','he'],['ほ','ho']],
  [['ま','ma'],['み','mi'],['む','mu'],['め','me'],['も','mo']],
  [['や','ya'],['ゆ','yu'],['よ','yo']],
  [['ら','ra'],['り','ri'],['る','ru'],['れ','re'],['ろ','ro']],
  [['わ','wa'],['を','wo'],['ん','n']]
 ];
 const katakana=[
  [['ア','a'],['イ','i'],['ウ','u'],['エ','e'],['オ','o']],
  [['カ','ka'],['キ','ki'],['ク','ku'],['ケ','ke'],['コ','ko']],
  [['サ','sa'],['シ','shi'],['ス','su'],['セ','se'],['ソ','so']],
  [['タ','ta'],['チ','chi'],['ツ','tsu'],['テ','te'],['ト','to']],
  [['ナ','na'],['ニ','ni'],['ヌ','nu'],['ネ','ne'],['ノ','no']],
  [['ハ','ha'],['ヒ','hi'],['フ','fu'],['ヘ','he'],['ホ','ho']],
  [['マ','ma'],['ミ','mi'],['ム','mu'],['メ','me'],['モ','mo']],
  [['ヤ','ya'],['ユ','yu'],['ヨ','yo']],
  [['ラ','ra'],['リ','ri'],['ル','ru'],['レ','re'],['ロ','ro']],
  [['ワ','wa'],['ヲ','wo'],['ン','n']]
 ];
 const names=['あ','か','さ','た','な','は','ま','や','ら','わ'];
 const hiraNames=['あ · a i u e o','か · ka ki ku ke ko','さ · sa shi su se so','た · ta chi tsu te to','な · na ni nu ne no','は · ha hi fu he ho','ま · ma mi mu me mo','や · ya yu yo','ら · ra ri ru re ro','わ · wa wo n'];
 const kanaNames=['ア · a i u e o','カ · ka ki ku ke ko','サ · sa shi su se so','タ · ta chi tsu te to','ナ · na ni nu ne no','ハ · ha hi fu he ho','マ · ma mi mu me mo','ヤ · ya yu yo','ラ · ra ri ru re ro','ワ · wa wo n'];
 const $=id=>document.getElementById(id), card=$('amFlashcard'),rowSelect=$('amRowSelect');
 if(!card||!rowSelect)return;
 const storage={get(key,fallback){try{const value=localStorage.getItem(key);return value===null?fallback:JSON.parse(value)}catch(_){return fallback}},set(key,value){try{localStorage.setItem(key,JSON.stringify(value))}catch(_){}}};
 let script=new URLSearchParams(location.search).get('script')==='katakana'?'katakana':'hiragana';
 let rowValue='all',deck=[],index=0,flipped=false;
 const data=()=>script==='katakana'?katakana:groups;
 const key=()=>`anmirai:${script}:known`;
 const known=()=>{const value=storage.get(key(),[]);return new Set(Array.isArray(value)?value:[])};
 const todayKey=()=>`anmirai:${script}:reviewed:${new Date().toLocaleDateString('sv-SE')}`;
 const today=()=>Math.max(0,Number(storage.get(todayKey(),0))||0);
 const saveKnown=set=>storage.set(key(),[...set]);
 const filteredCards=()=>data().flatMap((group,g)=>group.map(([character,reading])=>({character,reading,group:g,id:`${g}-${character}`}))).filter(item=>rowValue==='all'||item.group===Number(rowValue));
 const render=()=>{
  deck=filteredCards();if(!deck.length){index=0;return}index=(index+deck.length)%deck.length;flipped=false;
  const item=deck[index];$('amCardLabel').textContent=script==='katakana'?'KATAKANA':'HIRAGANA';$('amCardCharacter').textContent=item.character;$('amCardAnswer').textContent=item.reading;$('amCardAnswer').hidden=true;$('amCardCharacter').hidden=false;$('amCardHint').textContent='Chạm để xem cách đọc';card.classList.remove('is-flipped');
  $('amCardCount').textContent=`${index+1} / ${deck.length}`;card.setAttribute('aria-label',`${script==='katakana'?'Katakana':'Hiragana'} ${item.character}. Nhấn để lật thẻ`);
  const totalKnown=known().size;$('amLearnedCount').textContent=String(totalKnown);$('amReviewedCount').textContent=String(today());
  const currentKnown=deck.filter(entry=>known().has(entry.id)).length,percent=deck.length?Math.round(currentKnown/deck.length*100):0;$('amProgressLine').style.width=`${percent}%`;$('amProgressText').textContent=`${currentKnown} / ${deck.length} chữ đã thuộc trong nhóm này`;
  document.querySelectorAll('#amRowGrid button').forEach(button=>button.setAttribute('aria-pressed',String(button.dataset.row===rowValue)));
 };
 const flip=()=>{flipped=!flipped;$('amCardCharacter').hidden=flipped;$('amCardAnswer').hidden=!flipped;$('amCardHint').textContent=flipped?'Cách đọc Romaji':'Chạm để xem cách đọc';card.setAttribute('aria-label',flipped?`Cách đọc ${deck[index].character}: ${deck[index].reading}`:`${script==='katakana'?'Katakana':'Hiragana'} ${deck[index].character}. Nhấn để lật thẻ`);card.classList.toggle('is-flipped',flipped);if(flipped){storage.set(todayKey(),today()+1);$('amReviewedCount').textContent=String(today())}};
 const move=delta=>{if(!deck.length)return;index=(index+delta+deck.length)%deck.length;render()};
 const setScript=value=>{script=value;index=0;document.querySelectorAll('[data-script]').forEach(button=>{const active=button.dataset.script===script;button.classList.toggle('is-active',active);button.setAttribute('aria-pressed',String(active))});rowSelect.innerHTML='<option value="all">Tất cả các nhóm</option>'+data().map((_,i)=>`<option value="${i}">${script==='katakana'?kanaNames[i]:hiraNames[i]}</option>`).join('');document.querySelectorAll('#amRowGrid button').forEach((button,i)=>{button.textContent=script==='katakana'?kanaNames[i].split(' ')[0]:names[i];button.setAttribute('aria-label',`Nhóm ${script==='katakana'?kanaNames[i]:hiraNames[i]}`)});render()};
 const grid=$('amRowGrid');groups.forEach((_,i)=>{const button=document.createElement('button');button.type='button';button.dataset.row=String(i);button.textContent=names[i];button.setAttribute('aria-pressed','false');button.addEventListener('click',()=>{rowValue=String(i);rowSelect.value=rowValue;index=0;render()});grid.append(button)});
 document.querySelectorAll('[data-script]').forEach(button=>button.addEventListener('click',()=>setScript(button.dataset.script)));
 rowSelect.addEventListener('change',()=>{rowValue=rowSelect.value;index=0;render()});
 card.addEventListener('click',flip);card.addEventListener('keydown',event=>{if(event.key==='Enter'||event.key===' '){event.preventDefault();flip()}});
 $('amPrevious').addEventListener('click',()=>move(-1));$('amNext').addEventListener('click',()=>move(1));$('amAgain').addEventListener('click',()=>move(1));
 $('amKnown').addEventListener('click',()=>{if(!deck.length)return;const set=known();set.add(deck[index].id);saveKnown(set);move(1)});
 document.addEventListener('keydown',event=>{if(event.target instanceof HTMLElement&&/INPUT|SELECT|TEXTAREA|BUTTON/.test(event.target.tagName))return;if(event.code==='Space'){event.preventDefault();flip()}else if(event.key==='ArrowRight')move(1);else if(event.key==='ArrowLeft')move(-1)});
 setScript(script);rowSelect.value='all';
})();
