(() => {
  'use strict';
  const main = document.getElementById('studio-listing-form');
  const upload = document.querySelector('form[data-original-release-draft]');
  if (!main || !upload) return;

  // The upload form has independent validation and must not send its file
  // or require completed rights evidence when the listing is saved as a draft.
  const fields = ['version','target','shared_update','release_notes','rights_evidence','rights_source_url','rights_attested'];
  main.addEventListener('formdata', event => {
    for (const name of fields) {
      const field = upload.elements.namedItem(name);
      if (!field) continue;
      event.formData.set('original_release_draft[' + name + ']',
        field.type === 'checkbox' ? (field.checked ? '1' : '0') : field.value);
    }
  });
  const button = upload.querySelector('[data-save-original-draft]');
  if (button) button.hidden = false;
})();
