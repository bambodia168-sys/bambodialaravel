(() => {
    const root = document.querySelector('[data-email-layout-studio]');
    if (!root) return;
    const form = root.querySelector('#global-email-layout');
    const frame = root.querySelector('[data-preview-frame]');
    const status = root.querySelector('[data-preview-status]');
    const stage = root.querySelector('[data-preview-stage]');
    const source = form.querySelector('[data-logo-source]');
    const upload = form.querySelector('[data-logo-upload]');
    const media = form.querySelector('[data-media-select]');
    let objectUrl = '';
    let controller;

    function logoState() {
        if (!source) return;
        const selected = source.value;
        const custom = selected === 'custom';
        const option = Array.from(form.querySelectorAll('[data-logo-option]')).find(el => el.dataset.logoOption === selected);
        let url = option?.dataset.logoUrl || '';
        if (objectUrl) URL.revokeObjectURL(objectUrl);
        objectUrl = '';
        if (custom && upload.files[0]) {
            objectUrl = URL.createObjectURL(upload.files[0]);
            url = objectUrl;
        } else if (custom && media.value) {
            url = media.selectedOptions[0]?.dataset.preview || '';
        }
        const image = form.querySelector('[data-logo-thumbnail]');
        image.hidden = !url;
        if (url) image.src = url;
        else image.removeAttribute('src');
        form.querySelector('[data-logo-placeholder]').hidden = !!url;
        form.querySelector('[data-logo-status]').textContent = url ? 'Selected logo' : selected === 'none' ? 'Text-only header' : 'Logo unavailable — name fallback';
    }

    function colors() {
        for (const output of form.querySelectorAll('[data-color-value]')) {
            output.textContent = form.elements.namedItem(output.dataset.colorValue).value.toUpperCase();
        }
    }

    async function preview(draft) {
        if (draft && !form.checkValidity()) {
            status.textContent = 'Complete the required design fields to preview.';
            return;
        }
        if (controller) controller.abort();
        controller = new AbortController();
        const current = controller;
        status.textContent = draft ? 'Updating unsaved preview…' : 'Loading saved design…';
        try {
            const response = await fetch(form.dataset.previewUrl, {
                method: draft ? 'POST' : 'GET',
                body: draft ? new FormData(form) : undefined,
                headers: { Accept: 'application/json, text/html' },
                credentials: 'same-origin',
                signal: current.signal,
            });
            if (!response.ok || response.redirected) {
                let message = 'Preview unavailable. Check your settings or reopen the builder.';
                if (response.headers.get('content-type')?.includes('application/json')) {
                    const error = await response.json();
                    if (error.message) message = error.message;
                }
                throw new Error(message);
            }
            const html = await response.text();
            if (current !== controller) return;
            frame.srcdoc = html;
            status.textContent = draft ? 'Unsaved design preview · save to apply globally' : 'Saved global design';
        } catch (error) {
            if (error.name !== 'AbortError' && current === controller) status.textContent = error.message;
        }
    }

    // Draft previews are explicit to avoid rate limits and repeated file uploads.
    form.addEventListener('input', () => {
        colors();
        status.textContent = 'Unsaved changes · select Preview unsaved changes';
    });
    form.addEventListener('change', event => {
        if (event.target === upload && upload.files.length) {
            source.value = 'custom';
            media.value = '';
        }
        if (event.target === media && media.value) {
            source.value = 'custom';
            upload.value = '';
        }
        if (source && event.target === source && source.value !== 'custom') {
            media.value = '';
            upload.value = '';
        }
        if ([source, upload, media].includes(event.target)) logoState();
        colors();
    });
    for (const preset of form.querySelectorAll('[data-palette-bg]')) {
        preset.addEventListener('click', () => {
            form.elements.background.value = preset.dataset.paletteBg;
            form.elements.color.value = preset.dataset.paletteFg;
            const accent = form.elements.accent || form.elements.link_color;
            if (accent) accent.value = preset.dataset.paletteAccent;
            colors();
            status.textContent = 'Palette applied to draft · preview or save';
        });
    }
    form.querySelector('[data-draft-preview]').addEventListener('click', event => {
        event.preventDefault();
        preview(true);
    });
    for (const button of root.querySelectorAll('[data-preview-width]')) {
        button.addEventListener('click', () => {
            stage.classList.toggle('is-mobile', button.dataset.previewWidth === 'mobile');
            for (const item of root.querySelectorAll('[data-preview-width]')) item.setAttribute('aria-pressed', String(item === button));
        });
    }
    if (source) {
        const image = form.querySelector('[data-logo-thumbnail]');
        image.addEventListener('error', () => {
            image.hidden = true;
            form.querySelector('[data-logo-placeholder]').hidden = false;
            form.querySelector('[data-logo-status]').textContent = 'Logo could not load — check the file or public URL';
        });
    }
    logoState();
    colors();
    preview(false);
})();
