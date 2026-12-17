(() => {
    'use strict';
    function preview(form) {
        const box = form.querySelector('[data-seo-preview]');
        if (!box) return;
        const value = (name) => form.elements.namedItem(name)?.value.trim() || '';
        const title = value('title') || 'Your search title';
        const description = value('description') || 'Your page description appears here.';
        box.querySelectorAll('[data-preview-title]').forEach((el) => { el.textContent = title; });
        box.querySelectorAll('[data-preview-description]').forEach((el) => { el.textContent = description; });
        const url = value('canonical_url') || box.dataset.site + (value('path') || '/');
        box.querySelector('[data-preview-url]').textContent = url;
        box.querySelector('[data-preview-length]').textContent = value('title').length + ' title characters · ' + value('description').length + ' description characters';
        const image = box.querySelector('[data-preview-image]');
        let src = box.dataset.fallbackImage;
        if (value('og_image_url').startsWith('https://')) src = value('og_image_url');
        if (src && image.getAttribute('src') !== src) image.setAttribute('src', src);
    }
    document.querySelectorAll('form').forEach((form) => {
        if (!form.querySelector('[data-seo-preview]')) return;
        preview(form);
        form.addEventListener('input', () => preview(form));
        form.addEventListener('change', () => preview(form));
    });
})();
