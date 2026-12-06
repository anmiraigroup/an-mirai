/* AnMirai v0.9.1 — standalone interaction controllers. */
'use strict';
(() => {
  // One change = one CSRF checked POST = HTTP 303 reload of the complete menu.
  document.querySelectorAll('[data-menu-auto]').forEach(control => {
    control.addEventListener('change', () => {
      const form = control.form;
      if (!form || form.getAttribute('aria-busy') === 'true') return;
      form.setAttribute('aria-busy','true');
      if (typeof form.requestSubmit === 'function') form.requestSubmit();
      else form.submit();
    });
  });

  const popover = document.getElementById('examActionsPopover');
  if (!popover) return;
  const strings = window.ESCO_EXAM_ACTIONS || {};
  const triggers = document.querySelectorAll('.exam-more-trigger');
  let current = null;
  function close() {
    if (current) current.setAttribute('aria-expanded','false');
    current = null;
    popover.hidden = true;
    popover.replaceChildren();
  }
  function menuItem(text,callback,href,danger=false) {
    const el = href ? document.createElement('a') : document.createElement('button');
    el.textContent = text;
    el.setAttribute('role','menuitem');
    if (href) el.href = href;
    else el.type='button';
    if (danger) el.classList.add('is-danger');
    if (callback)el.addEventListener('click',callback);
    popover.appendChild(el);
  }
  function open(button) {
    close();current=button;
    button.setAttribute('aria-expanded','true');
    menuItem(strings.view||'Xem câu hỏi',null,button.dataset.viewUrl);
    menuItem(strings.print||'In / PDF',null,button.dataset.printUrl);
    menuItem(strings.edit||'Sửa',() => {
      const hidden=button.parentElement?.querySelector('.js-edit-exam');
      close();hidden?.click();
    });
    menuItem(strings.del||'Xóa',() => {
      if (!window.confirm(strings.confirm||'Xóa đề thi này?')) return;
      document.getElementById('examDeleteId').value=button.dataset.examId;
      const form=document.getElementById('examDeleteForm');
      if (typeof form.requestSubmit === 'function')form.requestSubmit(); else form.submit();
    },null,true);
    popover.hidden=false;
    const rect=button.getBoundingClientRect();
    const width=popover.offsetWidth,height=popover.offsetHeight;
    popover.style.left=Math.max(8,Math.min(rect.right-width,window.innerWidth-width-8))+'px';
    popover.style.top=Math.max(8,Math.min(rect.bottom+6,window.innerHeight-height-8))+'px';
    popover.querySelector('[role="menuitem"]')?.focus();
  }
  triggers.forEach(button=>button.addEventListener('click',e=>{
    e.stopPropagation();if(current===button)close();else open(button);
  }));
  document.addEventListener('click',e=>{
    if(!popover.hidden && !popover.contains(e.target) && !e.target.closest('.exam-more-trigger'))close();
  });
  document.addEventListener('keydown',e=>{if(e.key==='Escape'&&!popover.hidden){close();}});
  window.addEventListener('scroll',close,true);
  window.addEventListener('resize',close);
})();

