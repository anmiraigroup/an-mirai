/* AnMirai 0.9.45: accessible sidebar accordion; no expand/collapse-all control. */
(() => {
  'use strict';
  const nav = document.getElementById('sidebar-nav');
  const sidebar = document.getElementById('sidebar');
  if (!nav || !sidebar) return;
  const groups = Array.from(nav.querySelectorAll(':scope > details.nav-menu-group'));
  const isMobile = () => window.matchMedia('(max-width: 800px)').matches;

  groups.forEach(group => {
    const summary = group.querySelector(':scope > summary');
    if (!summary) return;
    summary.setAttribute('aria-expanded', group.open ? 'true' : 'false');
    group.addEventListener('toggle', () => {
      summary.setAttribute('aria-expanded', group.open ? 'true' : 'false');
      if (!group.open) return;
      groups.forEach(other => {
        if (other !== group && other.open) other.open = false;
      });
      // Keep the opened section visible inside the sidebar, not the page behind it.
      if (isMobile() && sidebar.classList.contains('show')) {
        requestAnimationFrame(() => {
          const navTop = sidebar.getBoundingClientRect().top;
          const top = summary.getBoundingClientRect().top;
          if (top < navTop + 8 || top > window.innerHeight - 100) {
            sidebar.scrollTop += top - navTop - 90;
          }
        });
      }
    });
  });
})();

