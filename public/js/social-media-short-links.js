(() => {
'use strict';
const status = document.getElementById('short-copy-status');
if (!status) return;
document.querySelectorAll('[data-short-copy]').forEach(button => {
    button.addEventListener('click', async () => {
        const input = document.getElementById(button.dataset.shortCopy);
        if (!(input instanceof HTMLInputElement)) return;
        try {
            if (!navigator.clipboard || !window.isSecureContext) throw new Error('Clipboard unavailable');
            await navigator.clipboard.writeText(input.value);
            status.textContent = 'Short URL copied.';
        } catch {
            input.focus();
            input.select();
            status.textContent = 'Select Copy in your browser to copy the highlighted URL.';
        }
    });
});
})();
