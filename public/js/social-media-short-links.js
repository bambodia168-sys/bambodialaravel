(() => {
'use strict';
const status = document.getElementById('short-copy-status');
if (!status) return;
let lastButton = null;
let sequence = 0;
document.querySelectorAll('[data-short-copy]').forEach(button => {
    button.addEventListener('click', async () => {
        const input = document.getElementById(button.dataset.shortCopy);
        const feedback = button.closest('.smm-short-row')?.querySelector('[data-short-feedback]');
        if (!(input instanceof HTMLInputElement) || !feedback) return;
        const current = ++sequence;
        if (lastButton) {
            lastButton.removeAttribute('data-copied');
            const label = lastButton.querySelector('[data-short-copy-label]');
            if (label) label.textContent = 'Copy';
        }
        lastButton = button;
        status.textContent = '';
        feedback.append(status);
        try {
            if (!navigator.clipboard || !window.isSecureContext) throw new Error('Clipboard unavailable');
            await navigator.clipboard.writeText(input.value);
            if (current !== sequence) return;
            button.dataset.copied = 'true';
            const label = button.querySelector('[data-short-copy-label]');
            if (label) label.textContent = 'Copied';
            status.textContent = 'Short URL copied.';
        } catch {
            if (current !== sequence) return;
            input.focus();
            input.select();
            status.textContent = 'Select Copy in your browser to copy the highlighted URL.';
        }
    });
});
})();
