/* ESCO medical v0.9.44: localized form controls, batch timeline and image compression */
(function () {
  'use strict';
  var detailColumns=document.querySelector('[data-med-detail-columns]');
  if(detailColumns){
    var detailLeft=detailColumns.querySelector('[data-med-detail-left]>.med-card');
    var detailTimeline=detailColumns.querySelector('[data-med-detail-timeline]');
    var detailMobile=window.matchMedia('(max-width: 850px)');
    function syncDetailTimelineHeight(){
      if(!detailLeft||!detailTimeline)return;
      if(detailMobile.matches){detailTimeline.style.height='';return;}
      detailTimeline.style.height=Math.ceil(detailLeft.getBoundingClientRect().height)+'px';
    }
    syncDetailTimelineHeight();
    if(window.ResizeObserver&&detailLeft){new ResizeObserver(syncDetailTimelineHeight).observe(detailLeft);}
    window.addEventListener('resize',syncDetailTimelineHeight,{passive:true});
    if(detailMobile.addEventListener)detailMobile.addEventListener('change',syncDetailTimelineHeight);
    else if(detailMobile.addListener)detailMobile.addListener(syncDetailTimelineHeight);
  }
  document.querySelectorAll('.med-form').forEach(function (form) {
    function refresh() {
      form.querySelectorAll('[data-med-select]').forEach(function (select) {
        var other = form.querySelector('[data-med-other="' + select.dataset.medSelect + '"]');
        if (!other) return;
        other.hidden = select.value !== 'other';
        var input = other.querySelector('input');
        if (input) input.required = select.value === 'other';
      });
    }
    refresh();
    form.addEventListener('change', function (ev) {
      if (ev.target.matches('[data-med-select]')) refresh();
    });
  });
  document.querySelectorAll('[data-med-timeline-form]').forEach(function (form) {
    var list = form.querySelector('[data-med-list]');
    var template = form.querySelector('[data-med-template]');
    var add = form.querySelector('[data-med-add]');
    if (!list || !template || !add) return;
    var next = list.querySelectorAll('[data-med-row]').length;
    add.addEventListener('click', function () {
      if (list.querySelectorAll('[data-med-row]').length >= 80) return;
      list.insertAdjacentHTML('beforeend', template.innerHTML.replace(/__INDEX__/g, String(next++)));
      var last = list.lastElementChild;
      if (last) last.scrollIntoView({block: 'nearest', behavior: 'smooth'});
    });
    list.addEventListener('click', function (ev) {
      var btn = ev.target.closest('[data-med-remove]');
      if (btn) btn.closest('[data-med-row]').remove();
    });
    // Only a status selector remains visible. Previously recorded insurance amount
    // and received date stay in hidden inputs; never clear them on initialization.
    // The server validates submitted changes and preserves payment history.
  });

  var TWO_MB = 2 * 1024 * 1024;
  function compressPhoto(file) {
    return new Promise(function (resolve, reject) {
      var image = new Image();
      var url = URL.createObjectURL(file);
      function release() { URL.revokeObjectURL(url); }
      image.onerror = function () { release(); reject(new Error('Invalid image')); };
      image.onload = function () {
        var width = image.naturalWidth, height = image.naturalHeight;
        if (!width || !height || width * height > 40000000) { release(); reject(new Error('Image too large')); return; }
        var limit = 2000, scale = Math.min(1, limit / Math.max(width, height));
        var canvas = document.createElement('canvas');
        var ctx = canvas.getContext('2d');
        if (!ctx) { release(); reject(new Error('Canvas unavailable')); return; }
        var attempt = 0;
        function draw() {
          var w = Math.max(1, Math.round(width * scale)), h = Math.max(1, Math.round(height * scale));
          canvas.width = w; canvas.height = h;
          ctx.fillStyle = '#ffffff'; ctx.fillRect(0, 0, w, h);
          ctx.drawImage(image, 0, 0, w, h);
          var q = Math.max(0.46, 0.83 - attempt * 0.07);
          canvas.toBlob(function (blob) {
            if (!blob) { release(); reject(new Error('Image compression failed')); return; }
            if (blob.size < TWO_MB && blob.size > 0) {
              release(); resolve(new File([blob], file.name.replace(/\.[^.]+$/, '') + '.jpg', {type: 'image/jpeg'})); return;
            }
            if (++attempt >= 8) { release(); reject(new Error('Image cannot be compressed')); return; }
            scale *= 0.78;
            draw();
          }, 'image/jpeg', q);
        }
        draw();
      };
      image.src = url;
    });
  }
  document.querySelectorAll('[data-med-upload]').forEach(function (form) {
    var input = form.querySelector('input[type="file"]');
    var message = form.querySelector('.med-upload-message');
    var button = form.querySelector('button[type="submit"]');
    if (!input) return;
    var processing = false, ready = false;
    form.addEventListener('submit', async function (event) {
      if (ready) return;
      if (!input.files.length) return;
      event.preventDefault();
      if (processing) return;
      processing = true; if (button) button.disabled = true;
      if (message) message.textContent = form.dataset.medProcessing || '';
      try {
        var dt = new DataTransfer();
        for (var file of Array.from(input.files)) {
          if (file.type === 'application/pdf' || /\.pdf$/i.test(file.name)) {
            if (file.size >= TWO_MB) throw new Error(form.dataset.medPdfError);
            dt.items.add(file);
          } else if (file.type.startsWith('image/')) {
            dt.items.add(await compressPhoto(file));
          } else {throw new Error(form.dataset.medError);}
        }
        input.files = dt.files;
        ready = true;
        if (message) message.textContent = form.dataset.medReady || '';
        HTMLFormElement.prototype.submit.call(form);
      } catch (e) {
        ready = false;
        if (message) message.textContent = e.message || form.dataset.medError || '';
        processing = false; if (button) button.disabled = false;
      }
    });
  });
})();

/* ESCO v0.9.50: compact toggles, staff status dialog, private receipt gallery. */
(function () {
  'use strict';
  function refreshPaid(row) {
    if (!row) return;
    var select = row.querySelector('[data-med-exp-status]');
    var field = row.querySelector('[data-med-paid-field]');
    if (!select || !field) return;
    var eligible = ['transferred','paid','received'].includes(select.value);
    field.hidden = !eligible;
    var input = field.querySelector('input');
    if (input) input.disabled = !eligible;
  }
  document.querySelectorAll('[data-med-list]').forEach(function (list) {
    list.querySelectorAll('[data-med-row]').forEach(refreshPaid);
    list.addEventListener('change',function (event) {
      if(event.target.matches('[data-med-exp-status]')) refreshPaid(event.target.closest('[data-med-row]'));
    });
    new MutationObserver(function () {list.querySelectorAll('[data-med-row]').forEach(refreshPaid);}).observe(list,{childList:true});
  });
  document.querySelectorAll('[data-med-collapse]').forEach(function (section) {
    var btn=section.querySelector('[data-med-collapse-toggle]');
    var body=section.querySelector('.med-collapsible-body');
    if (!btn || !body) return;
    function update() {
      var collapsed=body.hidden;
      var label=collapsed?btn.dataset.medOpenLabel:btn.dataset.medCloseLabel;
      btn.setAttribute('aria-expanded',String(!collapsed));
      btn.setAttribute('aria-label',label);btn.title=label;
      var icon=btn.querySelector('[data-med-toggle-icon]');
      if(icon) icon.textContent=collapsed?'▾':'▴';
    }
    update();
    btn.addEventListener('click',function () {body.hidden=!body.hidden;update();});
  });
  var statusDialog=document.querySelector('[data-med-status-dialog]');
  if (statusDialog) {
    var trigger=document.querySelector('[data-med-status-open]');
    var select=statusDialog.querySelector('[data-med-status-choice]');
    var note=statusDialog.querySelector('[data-med-status-note]');
    function syncNote() {
      if (!select || !note) return;
      var isIncorrect=select.value==='incorrect';note.hidden=!isIncorrect;
      var field=note.querySelector('textarea');
      if(field){field.required=isIncorrect;field.disabled=!isIncorrect;}
    }
    syncNote();
    if(select)select.addEventListener('change',syncNote);
    if(trigger)trigger.addEventListener('click',function () {
      if(typeof statusDialog.showModal==='function') statusDialog.showModal();
      else statusDialog.setAttribute('open','');
    });
    statusDialog.querySelectorAll('[data-med-status-close]').forEach(function (btn) {
      btn.addEventListener('click',function () {if(typeof statusDialog.close==='function')statusDialog.close();else statusDialog.removeAttribute('open');});
    });
    statusDialog.addEventListener('click',function (ev) {if(ev.target===statusDialog)statusDialog.close();});
  }
  var galleryGrid=document.querySelector('[data-med-thumb-grid]');
  var thumbSize=document.querySelector('[data-med-thumb-size]');
  var thumbOutput=document.querySelector('[data-med-thumb-value]');
  if(galleryGrid && thumbSize){
    function syncThumb(){galleryGrid.style.setProperty('--med-thumb-size',thumbSize.value+'px');if(thumbOutput)thumbOutput.textContent=thumbSize.value+' px';}
    thumbSize.addEventListener('input',syncThumb);syncThumb();
  }
  var dialog=document.querySelector('[data-med-preview-dialog]');
  if(!dialog || !galleryGrid)return;
  var items=Array.from(galleryGrid.querySelectorAll('[data-med-gallery-item]'));
  var title=dialog.querySelector('[data-med-preview-title]');
  var img=dialog.querySelector('[data-med-preview-image]');
  var frame=dialog.querySelector('[data-med-preview-frame]');
  var prev=dialog.querySelector('[data-med-preview-prev]');
  var next=dialog.querySelector('[data-med-preview-next]');
  var count=dialog.querySelector('[data-med-preview-count]');
  var zoom=dialog.querySelector('[data-med-image-zoom]');
  var zoomOutput=dialog.querySelector('[data-med-image-zoom-value]');
  var close=dialog.querySelector('[data-med-preview-close]');
  var index=0;
  function clear() {
    if(frame){frame.removeAttribute('src');frame.hidden=true;}
    if(img){img.removeAttribute('src');img.hidden=true;}
  }
  function syncZoom() {
    if(!zoom || !img)return;
    var size=Number(zoom.value)||100;
    img.style.width=size+'%';img.style.maxWidth='none';img.style.height='auto';img.style.maxHeight=size===100?'100%':'none';
    if(zoomOutput)zoomOutput.textContent=size+'%';
  }
  if(zoom)zoom.addEventListener('input',syncZoom);
  function show(i) {
    if(!items.length)return;
    index=(i+items.length)%items.length;
    var el=items[index];var url=el.dataset.medPreviewUrl;
    clear();if(title)title.textContent=el.dataset.medPreviewName||'';
    if(count)count.textContent=(index+1)+' / '+items.length;
    if(prev)prev.disabled=items.length<=1;
    if(next)next.disabled=items.length<=1;
    if(zoom){zoom.value='100';zoom.disabled=el.dataset.medPreviewMime==='application/pdf';}
    syncZoom();
    if(el.dataset.medPreviewMime==='application/pdf'){
      if(frame){frame.src=url;frame.hidden=false;}
    }else if(img){img.src=url;img.alt=el.dataset.medPreviewName||'';img.hidden=false;}
    if(!dialog.open){
      if(typeof dialog.showModal==='function')dialog.showModal();
      else window.open(url,'_blank','noopener');
    }
  }
  items.forEach(function (btn,i) {btn.addEventListener('click',function () {show(i);});});
  if(prev)prev.addEventListener('click',function () {show(index-1);});
  if(next)next.addEventListener('click',function () {show(index+1);});
  if(close)close.addEventListener('click',function () {if(dialog.open)dialog.close();clear();});
  dialog.addEventListener('close',clear);
  dialog.addEventListener('click',function (ev) {if(ev.target===dialog)dialog.close();});
  dialog.addEventListener('keydown',function(ev){
    if(ev.key==='ArrowLeft'){ev.preventDefault();show(index-1);}
    if(ev.key==='ArrowRight'){ev.preventDefault();show(index+1);}
  });
})();
