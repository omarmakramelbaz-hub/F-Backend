(function () {
  'use strict';
  document.querySelectorAll('[data-dialog]').forEach(function (button) {
    button.addEventListener('click', function () { document.getElementById(button.dataset.dialog).showModal(); });
  });
  document.querySelectorAll('[data-close]').forEach(function (button) {
    button.addEventListener('click', function () { button.closest('dialog').close(); });
  });
  // A form that was refused opens again with what was typed in it.
  var refused = document.querySelector('dialog [data-open]');
  if (refused) refused.closest('dialog').showModal();

  function number(value) {
    value = String(value).replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }).replace(/٫/g, '.').replace(/[٬, ]/g, '');
    return /^\d+(\.\d+)?$/.test(value) ? Number(value) : 0;
  }
  document.querySelectorAll('[data-goods]').forEach(function (form) {
    function show() {
      var total = Math.round(number(form.quantity.value) * number(form.price.value) * 100) / 100 - number(form.discount.value);
      form.querySelector('output').textContent = Math.max(0, total).toLocaleString('en-US', { maximumFractionDigits: 2 }) + ' ج';
    }
    form.addEventListener('input', show); show();
  });
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form.dataset.confirm && !window.confirm(form.dataset.confirm)) { event.preventDefault(); return; }
    // One press, one operation.
    if (form.dataset.sent) { event.preventDefault(); return; }
    form.dataset.sent = '1';
    form.querySelectorAll('button:not([type=button])').forEach(function (button) { button.disabled = true; });
  });
  window.addEventListener('pageshow', function (event) { if (event.persisted) window.location.reload(); });
})();
