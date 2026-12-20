(() => {
  'use strict';
  document.querySelectorAll('[data-performance-filter-toggle]').forEach(toggle => {
    const heading = toggle.closest('.role-dashboard-heading,.studio-analytics-heading');
    const panel = document.getElementById(toggle.getAttribute('aria-controls'));
    if (!heading || !panel || !heading.contains(panel)) return;

    heading.classList.add('responsive-performance-heading');
    const close = (restoreFocus = false) => {
      heading.classList.remove('is-filter-open');
      toggle.setAttribute('aria-expanded', 'false');
      if (restoreFocus && !toggle.hidden) toggle.focus();
    };
    // Content width, not viewport width: sidebar and browser zoom are accounted for.
    const resize = () => {
      const compact = heading.clientWidth < 1050;
      if (!compact && heading.classList.contains('is-filter-compact')) close();
      if (compact && !heading.classList.contains('is-filter-compact') && panel.contains(document.activeElement)) {
        toggle.hidden = false;
        toggle.focus();
      }
      heading.classList.toggle('is-filter-compact', compact);
      toggle.hidden = !compact;
    };
    toggle.addEventListener('click', () => {
      const open = toggle.getAttribute('aria-expanded') === 'true';
      if (open) close();
      else {
        heading.classList.add('is-filter-open');
        toggle.setAttribute('aria-expanded', 'true');
      }
    });
    document.addEventListener('click', event => {
      if (!heading.contains(event.target)) close();
    });
    heading.addEventListener('keydown', event => {
      if (event.key === 'Escape' && toggle.getAttribute('aria-expanded') === 'true') {
        event.preventDefault();
        close(true);
      }
    });
    heading.addEventListener('focusout', event => {
      if (event.relatedTarget && !heading.contains(event.relatedTarget)) close();
    });
    resize();
    if ('ResizeObserver' in window) new ResizeObserver(resize).observe(heading);
    else window.addEventListener('resize', resize);
  });
})();
