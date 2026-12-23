/* 2AS – Lernfortschritt (nur im Browser, ohne Datenbank).
 *
 * Speicher: localStorage, Schlüssel "db_2as_fortschritt"
 * Format:   {"v":1,"erledigt":{"3":1732300000000,"7":1732300100000}}
 *           (Schlüssel = Lektions-Nummer, Wert = Zeitpunkt des Markierens)
 *
 * Alle Zugriffe auf localStorage sind mit try/catch geschützt. Ist der
 * Speicher leer, beschädigt oder gesperrt (z. B. privater Modus), gilt
 * "nichts erledigt" – die Seiten zeigen dann 0 von N und funktionieren weiter.
 *
 * Wird von 2as-uebersicht.php (Häkchen + Balken) und 2as-lektion.php
 * (Button "Als erledigt markieren") eingebunden.
 */
(function () {
  'use strict';

  var KEY = 'db_2as_fortschritt';
  var memory = null;      // Notlösung für die laufende Seite, falls Schreiben scheitert
  var storageOk = true;

  function parse(raw) {
    var out = {};
    if (!raw) { return out; }
    try {
      var data = JSON.parse(raw);
      var map = data && typeof data === 'object' ? data.erledigt : null;
      if (map && typeof map === 'object' && !Array.isArray(map)) {
        Object.keys(map).forEach(function (k) {
          var id = parseInt(k, 10);
          if (id > 0 && String(id) === k) { out[id] = Number(map[k]) || 1; }
        });
      }
    } catch (e) { /* beschädigter Inhalt → wie leer behandeln */ }
    return out;
  }

  function load() {
    if (memory) { return memory; }
    try {
      return parse(window.localStorage.getItem(KEY));
    } catch (e) {
      storageOk = false;
      return {};
    }
  }

  function save(map) {
    try {
      window.localStorage.setItem(KEY, JSON.stringify({ v: 1, erledigt: map }));
      storageOk = true;
      memory = null;
      return true;
    } catch (e) {
      storageOk = false;
      memory = map;
      return false;
    }
  }

  function copy(map) {
    var c = {};
    Object.keys(map).forEach(function (k) { c[k] = map[k]; });
    return c;
  }

  var api = {
    isDone: function (id) { return !!load()[id]; },
    set: function (id, done) {
      var map = copy(load());
      if (done) { map[id] = Date.now(); } else { delete map[id]; }
      return save(map);
    },
    all: function () { return load(); },
    storageOk: function () { return storageOk; },
    onExternalChange: function (cb) {
      window.addEventListener('storage', function (e) {
        if (e.key === KEY || e.key === null) { memory = null; cb(); }
      });
    }
  };
  window.ZweiAsFortschritt = api;

  /* ---------- Übersicht: Häkchen auf den Karten + Balken je Semester ---------- */
  function initOverview(grid) {
    var tpl  = grid.getAttribute('data-progress-tpl') || '{done} / {total}';
    var cols = Array.prototype.slice.call(grid.querySelectorAll('.lk-col'));

    function render() {
      var map = load();
      cols.forEach(function (col) {
        var cards = Array.prototype.slice.call(col.querySelectorAll('.lk-card'));
        var n = 0;
        cards.forEach(function (card) {
          var id   = parseInt(card.getAttribute('data-id'), 10);
          var done = !!map[id];
          if (done) { n++; }
          card.classList.toggle('is-done', done);
          var badge = card.querySelector('.lk-done');
          if (badge) { badge.hidden = !done; }
        });

        var total = cards.length;
        var pct   = total > 0 ? Math.round((n / total) * 100) : 0;
        var text  = tpl.replace('{done}', String(n)).replace('{total}', String(total));
        var label = col.querySelector('.lk-prog-text');
        var bar   = col.querySelector('.lk-prog-track');
        var fill  = col.querySelector('.lk-prog-fill');
        if (label) { label.textContent = text; }
        if (fill)  { fill.style.width = pct + '%'; }
        if (bar) {
          bar.setAttribute('aria-valuemax', String(total));
          bar.setAttribute('aria-valuenow', String(n));
          bar.setAttribute('aria-valuetext', text);
        }
      });
    }

    render();
    api.onExternalChange(render);
    // Zurück-Navigation aus dem Browser-Cache: Stand neu lesen.
    window.addEventListener('pageshow', function (e) { if (e.persisted) { render(); } });
  }

  /* ---------- Lektionsseite: Button "Als erledigt markieren" ---------- */
  function initLesson(btn) {
    var id = parseInt(btn.getAttribute('data-id'), 10);
    if (!(id > 0)) { return; }

    var labelEl = btn.querySelector('.ls-done-label');
    var status  = document.getElementById('lsDoneStatus');
    var warn    = document.getElementById('lsDoneWarn');

    function render(announce) {
      var done = api.isDone(id);
      btn.classList.toggle('is-done', done);
      if (labelEl) {
        labelEl.textContent = btn.getAttribute(done ? 'data-label-undo' : 'data-label-mark') || '';
      }
      if (status) {
        status.textContent = announce
          ? (btn.getAttribute(done ? 'data-msg-done' : 'data-msg-undone') || '')
          : (done ? (btn.getAttribute('data-msg-done') || '') : '');
      }
      if (warn) { warn.hidden = api.storageOk(); }
    }

    btn.addEventListener('click', function () {
      api.set(id, !api.isDone(id));
      render(true);
    });

    render(false);
    api.onExternalChange(function () { render(false); });
    window.addEventListener('pageshow', function (e) { if (e.persisted) { render(false); } });
  }

  function init() {
    var grid = document.getElementById('lkGrid');
    if (grid) { initOverview(grid); }
    var btn = document.getElementById('lsDoneBtn');
    if (btn) { initLesson(btn); }
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', init);
  } else {
    init();
  }
})();
