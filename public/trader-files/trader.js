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

  // The home page's buttons open a form at once.
  var wanted = /^#(goods|money|add)$/.test(location.hash) && document.querySelector('dialog' + location.hash);
  if (wanted && !wanted.open) { wanted.showModal(); history.replaceState(null, '', location.pathname + location.search); }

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
  var sure = document.getElementById('sure'), asked = null;
  if (sure) sure.querySelector('[data-yes]').addEventListener('click', function () { sure.close(); asked.dataset.sure = '1'; asked.requestSubmit(); });
  // Finding a name in the list, and showing one side of it.
  var find = document.querySelector('[data-find]');
  if (find) {
    var sides = Array.from(document.querySelectorAll('[data-side]')), rows = Array.from(document.querySelectorAll('[data-row]')), side = '';
    var plain = function (text) { return text.toLowerCase().replace(/[أإآ]/g, 'ا').replace(/ة/g, 'ه').replace(/ى/g, 'ي').replace(/[٠-٩]/g, function (d) { return '٠١٢٣٤٥٦٧٨٩'.indexOf(d); }); };
    var filter = function () {
      var words = plain(find.value).trim(), shown = 0;
      rows.forEach(function (row) { row.hidden = (side && row.dataset.row !== side) || !plain(row.dataset.text).includes(words); if (!row.hidden) shown++; });
      document.querySelector('[data-none]').hidden = shown > 0;
    };
    find.addEventListener('input', filter);
    sides.forEach(function (button) { button.addEventListener('click', function () { side = button.dataset.side; sides.forEach(function (each) { each.setAttribute('aria-pressed', String(each === button)); }); filter(); }); });
    filter();
  }
  document.addEventListener('submit', function (event) {
    var form = event.target;
    if (form.dataset.confirm && !form.dataset.sure) {
      event.preventDefault();
      asked = form; sure.querySelector('p').textContent = form.dataset.confirm; sure.showModal();
      return;
    }
    // One press, one operation.
    if (form.dataset.sent) { event.preventDefault(); return; }
    form.dataset.sent = '1';
    form.querySelectorAll('button:not([type=button])').forEach(function (button) { button.disabled = true; });
  });
  window.addEventListener('pageshow', function (event) { if (event.persisted) window.location.reload(); });
})();
