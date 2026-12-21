(function () {
  'use strict';
  function ready() {
    document.querySelectorAll('.w9fc-template-control').forEach(function (control) {
      var input = control.querySelector('.w9fc-template-id');
      var pick = control.querySelector('.w9fc-pick-template');
      var clear = control.querySelector('.w9fc-clear-template');
      var name = control.querySelector('.w9fc-template-name');
      var frame;
      if (!input || !pick || !clear || !name) return;
      pick.addEventListener('click', function (event) {
        event.preventDefault();
        if (!window.wp || !window.wp.media) {
          name.textContent = 'The WordPress Media Library could not load. Reload this page and try again.';
          return;
        }
        if (!frame) {
          frame = window.wp.media({
            title: 'Select ' + control.dataset.form + ' PDF template',
            button: { text: 'Use this PDF' },
            library: { type: 'application/pdf' },
            multiple: false
          });
          frame.on('select', function () {
            var selected = frame.state().get('selection').first();
            if (!selected) return;
            var attachment = selected.toJSON();
            if (attachment.mime !== 'application/pdf') {
              name.textContent = 'Choose a PDF attachment.';
              return;
            }
            input.value = String(attachment.id);
            name.textContent = 'Selected: ' + (attachment.filename || attachment.title || 'PDF') + ' — click Save Settings to apply.';
          });
        }
        frame.open();
      });
      clear.addEventListener('click', function (event) {
        event.preventDefault();
        input.value = '0';
        name.textContent = 'Bundled template — click Save Settings to restore.';
      });
    });
  }
  if (document.readyState === 'loading') document.addEventListener('DOMContentLoaded', ready);
  else ready();
}());
