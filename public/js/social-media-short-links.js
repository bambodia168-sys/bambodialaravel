(() => {
'use strict';
const status = document.getElementById('short-copy-status');
if (!status) return;
const rows = [...document.querySelectorAll('[data-short-row]')];
const selectAll = document.querySelector('[data-short-select-all]');
const selections = rows.map(row => row.querySelector('[data-short-select]'));
const bulkButtons = [...document.querySelectorAll('[data-short-bulk]')];
const selectionCount = document.querySelector('[data-short-selection]');
let lastButton = null;
let sequence = 0;
const selectedRows = () => rows.filter((row, i) => selections[i].checked);
const urls = () => selectedRows().map(row => row.querySelector('input[readonly]').value);
function refreshSelection() {
    const count = selectedRows().length;
    selectionCount.textContent = count + ' selected';
    selectAll.checked = count > 0 && count === rows.length;
    selectAll.indeterminate = count > 0 && count < rows.length;
    rows.forEach((row, i) => row.dataset.selected = String(selections[i].checked));
    bulkButtons.forEach(button => button.disabled = count === 0);
}
selectAll?.addEventListener('change', () => {
    selections.forEach(box => box.checked = selectAll.checked);
    refreshSelection();
});
selections.forEach(box => box.addEventListener('change', refreshSelection));
window.addEventListener('pageshow', () => {
    selections.forEach(box => box.checked = false);
    refreshSelection();
});
function resetCopy() {
    if (lastButton) {
        lastButton.removeAttribute('data-copied');
        const label = lastButton.querySelector('[data-short-copy-label]');
        if (label) label.textContent = 'Copy';
    }
    lastButton = null;
}
async function copyText(value) {
    if (!navigator.clipboard || !window.isSecureContext) throw new Error('Clipboard unavailable');
    await navigator.clipboard.writeText(value);
}
document.querySelectorAll('[data-short-copy]').forEach(button => {
    button.addEventListener('click', async () => {
        const input = document.getElementById(button.dataset.shortCopy);
        const dialog = button.closest('dialog');
        const feedback = dialog?.querySelector('[data-short-dialog-feedback]') || button.closest('[data-short-row]')?.querySelector('[data-short-feedback]');
        if (!(input instanceof HTMLInputElement) || !feedback) return;
        const current = ++sequence;
        resetCopy();
        lastButton = button;
        status.textContent = '';
        feedback.textContent = '';
        const target = dialog ? feedback : status;
        if (!dialog) feedback.append(status);
        try {
            await copyText(input.value);
            if (current !== sequence) return;
            button.dataset.copied = 'true';
            const label = button.querySelector('[data-short-copy-label]');
            if (label) label.textContent = 'Copied';
            target.textContent = 'Short URL copied.';
        } catch {
            if (current !== sequence) return;
            if (dialog) {
                const detail = dialog.querySelector('[data-short-detail-panel]');
                const toggle = dialog.querySelector('[data-short-details]');
                detail.hidden = false;
                toggle.setAttribute('aria-expanded','true');
                toggle.textContent = 'Hide details';
                const field = detail.querySelector('input[readonly]');
                field.focus();
                field.select();
            } else { input.focus(); input.select(); }
            target.textContent = 'Select Copy in your browser to copy the highlighted URL.';
        }
    });
});
const panel = status.closest('section') || document.querySelector('.smm-short-table-panel');
bulkButtons.forEach(button => button.addEventListener('click', async () => {
    const values = urls();
    if (!values.length) return;
    const current = ++sequence;
    resetCopy();
    panel.append(status);
    status.textContent = '';
    if (button.dataset.shortBulk === 'clear') {
        selections.forEach(box => box.checked = false);
        refreshSelection();
        return;
    }
    const data = values.join('\n');
    if (button.dataset.shortBulk === 'copy') {
        try {
            await copyText(data);
            if (current === sequence) status.textContent = values.length + ' short URLs copied.';
        } catch {
            if (current === sequence) status.textContent = 'Clipboard unavailable. Use Export selected to save the URLs.';
        }
    } else if (button.dataset.shortBulk === 'export') {
        const objectUrl = URL.createObjectURL(new Blob([data+'\n'], {type:'text/plain;charset=utf-8'}));
        const link = document.createElement('a');
        link.href = objectUrl;
        link.download = 'bambodia-short-links.txt';
        document.body.append(link);
        link.click();
        link.remove();
        setTimeout(() => URL.revokeObjectURL(objectUrl), 1000);
        status.textContent = 'Export prepared for ' + values.length + ' short URLs.';
    }
}));
document.querySelectorAll('[data-short-actions]').forEach(button => {
    const dialog = document.getElementById(button.dataset.shortActions);
    if (!(dialog instanceof HTMLDialogElement)) return;
    button.addEventListener('click', () => {
        dialog.querySelector('[data-short-dialog-feedback]').textContent = '';
        dialog.showModal();
    });
    dialog.querySelector('[data-short-close]').addEventListener('click', () => dialog.close());
    dialog.addEventListener('close', () => {
        dialog.querySelectorAll('input[type=password]').forEach(input => input.value = '');
        dialog.querySelectorAll('input[name=unshared]').forEach(input => input.checked = false);
        dialog.querySelectorAll('details[open]').forEach(detail => detail.open = false);
        button.focus();
    });
    const toggle = dialog.querySelector('[data-short-details]');
    const details = dialog.querySelector('[data-short-detail-panel]');
    toggle.addEventListener('click', () => {
        details.hidden = !details.hidden;
        toggle.setAttribute('aria-expanded', String(!details.hidden));
        toggle.textContent = details.hidden ? 'View details' : 'Hide details';
    });
});
refreshSelection();
})();
