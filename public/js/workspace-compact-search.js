/* Use the existing authorized workspace navigation; never fetch or expose
   links from other accounts. The original desktop search remains intact. */
(() => {
  'use strict';
  const body = document.body;
  const panel = document.getElementById('workspace-menu-search');
  const input = panel?.querySelector('[data-workspace-search]');
  const toggle = document.querySelector('[data-workspace-search-toggle]');
  const closeButton = panel?.querySelector('[data-workspace-search-close]');
  const results = panel?.querySelector('[data-workspace-search-results]');
  const status = panel?.querySelector('[data-workspace-search-status]');
  const resultLinks = panel?.querySelector('[data-workspace-search-links]');
  const navigation = document.getElementById('workspace-navigation');
  if (!body?.dataset.workspace || !input || !toggle || !closeButton || !results || !status || !resultLinks || !navigation) return;

  const mobile = window.matchMedia('(max-width: 850px)');
  const isOpen = () => body.classList.contains('workspace-search-open');

  function renderResults() {
    if (!isOpen()) return;
    const query = input.value.toLocaleLowerCase().trim();
    const matches = [...navigation.querySelectorAll('a.workspace-nav-link')]
      .filter(link => !query || link.textContent.toLocaleLowerCase().includes(query));
    const fragment = document.createDocumentFragment();
    for (const link of matches) {
      const result = document.createElement('a');
      result.href = link.href;
      result.textContent = link.querySelector('.workspace-nav-text')?.textContent.trim() || link.textContent.trim();
      if (link.classList.contains('active') || link.getAttribute('aria-current') === 'page') {
        result.setAttribute('aria-current', 'page');
      }
      fragment.append(result);
    }
    resultLinks.replaceChildren(fragment);
    status.textContent = matches.length
      ? matches.length + (matches.length === 1 ? ' menu item' : ' menu items')
      : 'No matching menu items.';
  }
  function clearQuery() {
    if (input.value) {
      input.value = '';
      input.dispatchEvent(new Event('input', { bubbles: true }));
    }
  }
  function closeSearch(restoreFocus = false) {
    if (!isOpen()) return;
    body.classList.remove('workspace-search-open');
    toggle.setAttribute('aria-expanded', 'false');
    results.hidden = true;
    clearQuery();
    resultLinks.replaceChildren();
    if (restoreFocus && mobile.matches) toggle.focus({ preventScroll: true });
  }
  function openSearch() {
    if (!mobile.matches) return;
    body.classList.add('workspace-search-open');
    toggle.setAttribute('aria-expanded', 'true');
    results.hidden = false;
    renderResults();
    input.focus({ preventScroll: true });
  }

  toggle.addEventListener('click', () => isOpen() ? closeSearch(true) : openSearch());
  closeButton.addEventListener('click', () => closeSearch(true));
  input.addEventListener('input', renderResults);
  document.addEventListener('click', event => {
    if (isOpen() && !panel.contains(event.target) && !toggle.contains(event.target)) closeSearch();
  });
  document.addEventListener('keydown', event => {
    if (isOpen() && event.key === 'Escape') {
      event.preventDefault();
      event.stopPropagation();
      closeSearch(true);
    }
  }, true);
  mobile.addEventListener('change', () => {
    if (isOpen()) closeSearch();
    else if (mobile.matches) clearQuery();
  });
  body.classList.add('workspace-compact-search-ready');
})();
