'use strict';
(() => {
  const dialog = document.querySelector('#questionDialog, #examDialog');
  if (!dialog) return;
  const $ = id => document.getElementById(id);
  const open = () => { if (typeof dialog.showModal === 'function') dialog.showModal(); else dialog.setAttribute('open', ''); };
  const close = () => { if (typeof dialog.close === 'function') dialog.close(); else dialog.removeAttribute('open'); };
  dialog.querySelectorAll('[data-close-dialog]').forEach(b => b.addEventListener('click', close));
  dialog.addEventListener('click', e => { if (e.target === dialog) close(); });
  if ($('questionData')) {
    const entries = JSON.parse($('questionData').textContent || '{}');
    const settings = window.ESCO_QUIZ_MODAL || {};
    const form = $('questionForm'), editor = $('qEditor'), source = $('qHtml');
    let imageObjectUrl = null, savedImageUrl = '', isProcessingImage = false;
    const resizePanel = $('qImageResizePanel');
    const loadImage = async file => {
      if ('createImageBitmap' in window) { try { return await createImageBitmap(file,{imageOrientation:'from-image'}); } catch {} }
      const url=URL.createObjectURL(file);
      try { return await new Promise((resolve,reject)=>{const img=new Image();img.onload=()=>resolve(img);img.onerror=reject;img.src=url;}); }
      finally { URL.revokeObjectURL(url); }
    };
    const makeResizedImage = async file => {
      const img=await loadImage(file),sourceWidth=img.width,sourceHeight=img.height,out=document.createElement('canvas');
      let width=Math.min(1200,sourceWidth);
      try {
        for(let attempt=0;attempt<15;attempt++){
          const height=Math.max(1,Math.round(width*sourceHeight/sourceWidth));out.width=width;out.height=height;
          const c=out.getContext('2d');c.fillStyle='#fff';c.fillRect(0,0,width,height);c.drawImage(img,0,0,width,height);
          const quality=Math.max(.45,.92-attempt*.04),blob=await new Promise(resolve=>out.toBlob(resolve,'image/jpeg',quality));
          if(blob&&blob.size<1024*1024)return new File([blob],(file.name.replace(/\.[^.]+$/,'')||'question-image')+'.jpg',{type:'image/jpeg',lastModified:Date.now()});
          if(width<=1&&quality<=.45)break;width=Math.max(width<=320?1:320,Math.floor(width*.86));
        }
      } finally { if(img.close)img.close(); }
      throw new Error(document.documentElement.lang==='ja'?'画像を1 MB未満に圧縮できませんでした。':'Không thể nén ảnh xuống dưới 1 MB. Hãy chọn ảnh khác.');
    };
    const setValue = (row = null) => {
      form.reset();
      remembered = null;
      if (imageObjectUrl) { URL.revokeObjectURL(imageObjectUrl); imageObjectUrl = null; }
      savedImageUrl='';resizePanel.hidden=true;$('qImage').value='';
      $('qId').value = row ? row.id : 0;
      $('questionDialogTitle').textContent = row ? settings.editTitle : settings.newTitle;
      $('qSet').value = row ? String(row.set_id) : (settings.defaultSet && settings.defaultSet !== '0' ? settings.defaultSet : $('qSet').options[0]?.value || '');
      $('qAnswer').value = row ? row.answer : 'A';
      $('qText').value = row ? row.question_ja : '';
      $('qActive').checked = !row || Number(row.is_active) === 1;
      editor.innerHTML = row ? row.explanation_html : '';
      source.value = editor.innerHTML;
      $('qRemoveImage').checked = false;
      if (row && row.image_path) {
        savedImageUrl=settings.imageBase + row.image_path;
        $('qCurrentImage').hidden = false;
        $('qPreview').src = savedImageUrl;
      } else { $('qCurrentImage').hidden = true; $('qPreview').removeAttribute('src'); }
    };
    $('qImage').addEventListener('change', e => {
      const file = e.target.files?.[0];
      if (file && /^image\/(png|jpeg|webp|heic|heif|avif)$/.test(file.type)) {
        if(imageObjectUrl)URL.revokeObjectURL(imageObjectUrl);imageObjectUrl=URL.createObjectURL(file);$('qCurrentImage').hidden=false;$('qPreview').src=imageObjectUrl;$('qRemoveImage').checked=false;resizePanel.hidden=false;
      } else if(file) { e.target.value='';alert(document.documentElement.lang==='ja'?'JPG、PNG、WebP、HEIC、AVIFのみ対応しています。':'Chỉ hỗ trợ JPG, PNG, WebP, HEIC hoặc AVIF.'); }
    });
    $('qRemoveImage').addEventListener('change',e=>{if(e.target.checked){$('qImage').value='';resizePanel.hidden=true;if(imageObjectUrl){URL.revokeObjectURL(imageObjectUrl);imageObjectUrl=null;}if(savedImageUrl){$('qCurrentImage').hidden=false;$('qPreview').src=savedImageUrl;}else $('qCurrentImage').hidden=true;}else if(savedImageUrl){$('qCurrentImage').hidden=false;$('qPreview').src=savedImageUrl;}});
    document.querySelector('.js-new-question')?.addEventListener('click', () => { setValue(); open(); });
    document.querySelectorAll('.js-edit-question').forEach(b => b.addEventListener('click', () => {
      const row = entries[b.dataset.questionId];
      if (row) { setValue(row); open(); }
    }));
    // Editor applies formatting ONLY to the explanation contenteditable, never to question text.
    const box = dialog.querySelector('[data-rich-box]');
    let remembered = null;
    function memorize() {
      const s = window.getSelection();
      if (s && s.rangeCount && editor.contains(s.getRangeAt(0).commonAncestorContainer)) remembered = s.getRangeAt(0).cloneRange();
    }
    function restore() {
      if (!remembered) return;
      const s = window.getSelection(); s.removeAllRanges(); s.addRange(remembered);
    }
    function styleSelection(property, value) {
      const s = window.getSelection(); if (!s || !s.rangeCount) return;
      const range = s.getRangeAt(0); if (range.collapsed || !editor.contains(range.commonAncestorContainer)) return;
      const span = document.createElement('span'); span.style[property] = value;
      try {
        span.appendChild(range.extractContents()); range.insertNode(span);
        const next = document.createRange(); next.selectNodeContents(span);
        s.removeAllRanges(); s.addRange(next); memorize();
      } catch (err) { /* Invalid overlapping range; leave the explanation unchanged. */ }
    }
    editor.addEventListener('keyup', memorize);
    editor.addEventListener('mouseup', memorize);
    editor.addEventListener('focusout', memorize);
    box.querySelectorAll('button[data-rich-cmd],button[data-rich-style]').forEach(button => {
      button.addEventListener('mousedown', e => e.preventDefault());
      button.addEventListener('click', () => {
        editor.focus(); restore();
        if (button.dataset.richCmd) document.execCommand(button.dataset.richCmd, false);
        else styleSelection(button.dataset.richStyle, button.dataset.richValue);
        memorize();
      });
    });
    box.querySelector('[data-rich-size]').addEventListener('change', e => {
      const px = parseInt(e.target.value, 10);
      if(px >= 10 && px <= 36){ editor.focus(); restore(); styleSelection('fontSize', px + 'px'); }
      e.target.value = '';
    });
    box.querySelector('[data-rich-color]').addEventListener('input', e => {
      if(/^#[a-f0-9]{6}$/i.test(e.target.value)){ editor.focus();restore();styleSelection('color',e.target.value); }
    });
    editor.addEventListener('paste', e => {
      e.preventDefault();
      const text = e.clipboardData?.getData('text/plain') || '';
      document.execCommand('insertText', false, text);
    });
    form.addEventListener('submit', async e => {
      if(isProcessingImage){isProcessingImage=false;return;}
      source.value = editor.innerHTML;
      if (!editor.textContent.trim()) {
        e.preventDefault();editor.focus();alert(document.documentElement.lang === 'ja' ? '解説を入力してください。' : 'Vui lòng nhập giải thích.');
        return;
      }
      const selectedFile=$('qImage').files?.[0];if(!selectedFile)return;
      e.preventDefault();const submit=form.querySelector('[type="submit"]');submit.disabled=true;const status=$('qImageResizeStatus');if(status)status.textContent=document.documentElement.lang==='ja'?'画像の幅を調整して圧縮しています…':'Đang giới hạn chiều ngang và nén ảnh…';
      try{const small=await makeResizedImage(selectedFile);const transfer=new DataTransfer();transfer.items.add(small);$('qImage').files=transfer.files;isProcessingImage=true;form.requestSubmit();}
      catch(err){alert(err.message||'Image processing failed.');}
      finally{submit.disabled=false;if(status)status.textContent='';}
    });
  }
  if ($('examData')) {
    const entries = JSON.parse($('examData').textContent || '{}');
    const settings = window.ESCO_EXAM_MODAL || {};
    const form = $('examForm');
    function load(row = null) {
      form.reset();$('eId').value = row ? row.id : 0;
      $('examDialogTitle').textContent = row ? settings.editTitle : settings.newTitle;
      $('eSlug').value = row ? row.slug : '';
      $('eSlug').readOnly = Boolean(row);
      $('eSlug').required = !row;
      $('eSlugHint').hidden = !row;
      $('eTitleVi').value = row ? row.title_vi : '';
      $('eTitleJa').value = row ? row.title_ja : '';
      $('ePass').value = row ? row.pass_score : 12;
      if ($('eCategory')) $('eCategory').value = row ? (row.category_id || '') : (new URLSearchParams(location.search).get('category') || '');
      $('eActive').checked = row ? Number(row.is_active) === 1 : false;
      $('eActive').disabled = !row || Number(row.active_count) !== 20;
    }
    document.querySelector('.js-new-exam')?.addEventListener('click', () => { load(); open(); });
    document.querySelectorAll('.js-edit-exam').forEach(b => b.addEventListener('click', () => {
      const row = entries[b.dataset.examId];if(row){load(row);open();}
    }));
  }
})();
