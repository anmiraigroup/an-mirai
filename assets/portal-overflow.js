/* v0.9.23 — Move only the public menu links that no longer fit into a real ☰ menu. */
(function () {
  'use strict';
  const nav = document.getElementById('esco-portal-main');
  const toggle = document.getElementById('esco-overflow-toggle');
  const panel = document.getElementById('esco-overflow-panel');
  const itemsBox = document.getElementById('esco-overflow-items');
  if (!nav || !toggle || !panel || !itemsBox) return;
  const original = Array.from(nav.children);
  if (!original.length) return;
  let open = false;
  let scheduled = false;
  function close() {
    open = false;
    panel.hidden = true;
    toggle.setAttribute('aria-expanded', 'false');
  }
  function recalc() {
    scheduled = false;
    // Restore canonical order first; dropdown elements never get duplicated.
    original.forEach(item => nav.appendChild(item));
    close();
    toggle.hidden = true;
    const available = nav.clientWidth;
    if (nav.scrollWidth <= available + 1) return;
    toggle.hidden = false;
    for (let i = original.length - 1; i >= 0 && nav.scrollWidth > nav.clientWidth + 1; i--) {
      itemsBox.insertBefore(original[i], itemsBox.firstChild);
    }
    if (!itemsBox.children.length) toggle.hidden = true;
  }
  function schedule() {
    if (scheduled) return;
    scheduled = true;
    requestAnimationFrame(recalc);
  }
  toggle.addEventListener('click', () => {
    open = !open;
    panel.hidden = !open;
    toggle.setAttribute('aria-expanded', String(open));
  });
  document.addEventListener('pointerdown', event => {
    if (open && !event.target.closest('#esco-overflow')) close();
  });
  document.addEventListener('keydown', event => {
    if (event.key === 'Escape' && open) { close(); toggle.focus(); }
  });
  window.addEventListener('resize', schedule, {passive:true});
  if (typeof ResizeObserver !== 'undefined') {
    const observer = new ResizeObserver(schedule);
    observer.observe(nav);
  }
  if (document.fonts && document.fonts.ready) document.fonts.ready.then(schedule);
  recalc();
})();
