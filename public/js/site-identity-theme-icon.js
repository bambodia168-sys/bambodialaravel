/* Sync uploaded dark/light favicons to the existing UI theme toggle. */
(() => {
  function start() {
    const icon = document.querySelector('[data-site-theme-icon]');
    if (!icon) return;
    const { lightHref, darkHref } = icon.dataset;
    const update = () => {
      const current = document.documentElement.dataset.theme === 'dark' ? darkHref : lightHref;
      if (current && icon.getAttribute('href') !== current) icon.setAttribute('href', current);
    };
    update();
    // A single shared favicon needs no theme observer or repeated DOM lookup.
    if (lightHref === darkHref) return;
    new MutationObserver(update).observe(document.documentElement, {
      attributes: true, attributeFilter: ['data-theme'],
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', start, { once: true });
  else start();
})();
