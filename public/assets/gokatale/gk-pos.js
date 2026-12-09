// Highlight the chosen menu category on the POS (Restora has no active state for it).
(function () {
  function mark(a) { var t = a.textContent.trim(); document.querySelectorAll('.list-of-item li a').forEach(function (x) { x.classList.toggle('gk-on', x.textContent.trim() === t); }); }
  document.addEventListener('click', function (e) {
    var a = e.target.closest && e.target.closest('.list-of-item li a');
    if (a) mark(a);
  });
  window.addEventListener('load', function () { setTimeout(function () { var f = document.querySelector('.list-of-item li a'); if (f && !document.querySelector('.list-of-item a.gk-on')) mark(f); }, 400); });
})();
