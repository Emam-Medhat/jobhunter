// Gives every data table's cells a label from its column header, so the CSS can show each row as a card on phones.
(function () {
  function label(t) {
    var heads = t.querySelectorAll('thead th');
    if (!heads.length) { return; }
    var names = Array.prototype.map.call(heads, function (h) { return h.textContent.replace(/\s+/g, ' ').trim(); });
    t.setAttribute('data-stack', '');
    t.querySelectorAll('tbody tr').forEach(function (tr) {
      Array.prototype.forEach.call(tr.children, function (td, i) {
        if (td.tagName === 'TD' && names[i] && td.getAttribute('data-label') !== names[i]) { td.setAttribute('data-label', names[i]); }
      });
    });
  }
  function run() { document.querySelectorAll('table').forEach(label); }
  var queued = false;
  function later() { if (queued) { return; } queued = true; requestAnimationFrame(function () { queued = false; run(); }); }
  document.addEventListener('DOMContentLoaded', function () { run(); new MutationObserver(later).observe(document.body, { childList: true, subtree: true }); });
})();
