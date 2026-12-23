/* 2AS – Übungen: Fortschritt auf den Lektionskarten (nur lesen).
 *
 * Quelle: localStorage "db_2as_uebungen" (wird von 2as-uebungen-digital.js geschrieben):
 *   {"v":1,"l":{"1":{"u1":{"b":4,"m":5,"s":true}}}}   s = Übung einmal komplett richtig gelöst
 * Karten mit data-ids (Übungs-IDs der Lektion) zeigen "X von N gelöst" und einen Balken;
 * sind alle gelöst, bekommt die Karte ein Häkchen.
 * Alle Zugriffe sind mit try/catch geschützt; leerer oder beschädigter Speicher heißt
 * "0 von N" (so steht es auch schon im HTML).
 */
(function () {
  'use strict';

  var KEY = 'db_2as_uebungen';
  var grid = document.getElementById('ulGrid');
  if (!grid) { return; }
  var tpl = grid.getAttribute('data-solved-tpl') || '{done} / {total}';

  function readState() {
    try {
      var raw = window.localStorage.getItem(KEY);
      if (!raw) { return {}; }
      var o = JSON.parse(raw);
      return (o && o.v === 1 && o.l && typeof o.l === 'object') ? o.l : {};
    } catch (e) {
      return {};
    }
  }

  function render() {
    var state = readState();
    var cards = grid.querySelectorAll('.ul-card[data-ids]');
    Array.prototype.forEach.call(cards, function (card) {
      var lek = card.getAttribute('data-lektion');
      var ids = (card.getAttribute('data-ids') || '').split(',').filter(Boolean);
      var perLesson = state[lek] && typeof state[lek] === 'object' ? state[lek] : {};
      var done = 0;
      ids.forEach(function (id) {
        var e = perLesson[id];
        if (e && typeof e === 'object' && e.s === true) { done++; }
      });
      var total = ids.length;
      var text = tpl.replace('{done}', String(done)).replace('{total}', String(total));
      var pct = total > 0 ? Math.round((done / total) * 100) : 0;

      var label = card.querySelector('.ul-prog-text');
      var fill  = card.querySelector('.ul-prog-fill');
      var bar   = card.querySelector('.ul-prog-track');
      var check = card.querySelector('.ul-check');
      if (label) { label.textContent = text; }
      if (fill)  { fill.style.width = pct + '%'; }
      if (bar) {
        bar.setAttribute('aria-valuemax', String(total));
        bar.setAttribute('aria-valuenow', String(done));
        bar.setAttribute('aria-valuetext', text);
      }
      var complete = total > 0 && done === total;
      card.classList.toggle('is-complete', complete);
      if (check) { check.hidden = !complete; }
    });
  }

  render();
  window.addEventListener('storage', function (e) { if (e.key === KEY || e.key === null) { render(); } });
  // Zurück-Navigation aus dem Browser-Cache: Stand neu lesen.
  window.addEventListener('pageshow', function (e) { if (e.persisted) { render(); } });
})();
