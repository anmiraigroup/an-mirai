/* AnMirai v0.9.38 — show the free-text field only for その他 / Khác. */
(function () {
  'use strict';
  function update(select, focus) {
    var wrap = select.closest('.fy-relation-field');
    if (!wrap) return;
    var other = wrap.querySelector('.fy-relation-other');
    if (!other) return;
    var input = other.querySelector('input[name="relationship_other"]');
    var visible = select.value === 'other';
    other.hidden = !visible;
    if (input) {
      input.required = visible;
      if (visible && focus) input.focus();
    }
  }
  document.querySelectorAll('.fy-page .fy-relation-select').forEach(function(select) {
    update(select, false);
    select.addEventListener('change', function () { update(select, true); });
  });
})();

