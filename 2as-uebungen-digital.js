/* Digitale 2AS-Übungen – Korrektur im Browser.
 *
 * Daten: <script type="application/json" id="dxData"> (von 2as-uebungen-digital.php)
 * Speicher: localStorage "db_2as_uebungen" (nur im Browser, keine Datenbank)
 *   {"v":1,"l":{"1":{"u1":{"b":4,"m":5,"s":false}}}}
 *   l = Lektion → Übung → b = beste Punktzahl, m = Maximum, s = einmal komplett richtig
 *   Selbstkontrolle (Übersetzung) und "schreiben" (Text + Fehlersuche, 2as-schreiben.js): Knopf
 *   "Als erledigt markieren" setzt {b:0, m:0, s:true}; sie zählen als gelöste Übung, aber nicht bei den Punkten.
 *   Der geschriebene Text wird NICHT gespeichert (nur der Haken).
 * Punkte: Nur das erste Prüfen jeder Übung pro Besuch zählt (wie 3AS).
 * Die Summe der ersten Versuche dieser Lektion geht an save-score.php
 * (bereich=2as); der Server behält das beste Ergebnis pro Lektion.
 * Alle localStorage-Zugriffe sind mit try/catch geschützt; ohne Speicher läuft alles
 * weiter, der Stand gilt dann nur bis zum Schließen der Seite.
 */
(function () {
  'use strict';

  var dataEl = document.getElementById('dxData');
  var root = document.getElementById('dx');
  if (!dataEl || !root) { return; }

  var D;
  try { D = JSON.parse(dataEl.textContent); } catch (e) { return; }
  var T = D.t || {};
  var EX = D.ex || {};
  var LEK = String(D.lektion);
  var LANG = D.lang === 'ar' ? 'ar' : 'de';
  var KEY = 'db_2as_uebungen';
  var MAX = parseInt(root.getAttribute('data-max'), 10) || 0;
  var COUNT = parseInt(root.getAttribute('data-count'), 10) || 0;
  // Übungen ohne automatische Korrektur: werden per Knopf als erledigt markiert.
  function isManual(typ) { return typ === 'selbstkontrolle' || typ === 'schreiben'; }

  /* ---------- Speicher ---------- */
  var state = { v: 1, l: {} };
  (function init() {
    var raw = null;
    try { raw = window.localStorage.getItem(KEY); } catch (e) { raw = null; }
    if (raw) {
      try {
        var o = JSON.parse(raw);
        if (o && o.v === 1 && o.l && typeof o.l === 'object') { state = o; }
      } catch (e) { /* beschädigt: neu beginnen */ }
    }
    if (!state.l[LEK] || typeof state.l[LEK] !== 'object') { state.l[LEK] = {}; }
  })();

  function save() {
    try { window.localStorage.setItem(KEY, JSON.stringify(state)); } catch (e) { /* nur diese Sitzung */ }
  }

  /* ---------- Hilfen ---------- */
  function fmt(tpl, vars) {
    return String(tpl).replace(/\{(\w+)\}/g, function (m, k) { return vars[k] !== undefined ? vars[k] : m; });
  }
  function norm(s) { return String(s || '').replace(/\s+/g, ' ').trim().toLowerCase(); }
  /** Für den Vergleich: Satzzeichen am Ende, Leerraum vor Satzzeichen und Apostroph-Varianten egal. */
  function clean(s) {
    return norm(s)
      .replace(/[\u2018\u2019\u00B4`]/g, "'")
      .replace(/\s+([.,!?;:])/g, '$1')
      .replace(/[.!?\u2026]+$/, '')
      .trim();
  }
  function fold(s) {
    return clean(s).replace(/ß/g, 'ss').replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue');
  }

  /** Prüft eine Antwort. note = richtige Schreibweise, wenn nur mit ae/oe/ue/ss getippt wurde. */
  function matchItem(typ, value, answers) {
    var v = clean(value), i;
    for (i = 0; i < answers.length; i++) {
      if (clean(answers[i]) === v) { return { ok: true, note: '' }; }
    }
    if (typ !== 'auswahl') {
      var f = fold(value);
      for (i = 0; i < answers.length; i++) {
        if (fold(answers[i]) === f) { return { ok: true, note: answers[i] }; }
      }
    }
    return { ok: false, note: '' };
  }

  function fieldsOf(section) { return section.querySelectorAll('.dx-field'); }
  function q(section, sel) { return section.querySelector(sel); }
  function exState(id) { return state.l[LEK][id] || null; }

  /* ---------- Anzeige: Stand oben + "Beste" je Übung ---------- */
  function renderSummary() {
    var pts = 0, solved = 0;
    Object.keys(EX).forEach(function (id) {
      var s = exState(id);
      if (!s) { return; }
      if (s.s) { solved++; }                                   // zählt jede Übung (auch Selbstkontrolle)
      if (!isManual(EX[id].typ)) { pts += s.b || 0; }          // Punkte nur automatisch korrigiert
    });
    document.getElementById('dxPts').textContent = pts;
    document.getElementById('dxSolved').textContent = solved;
    document.getElementById('dxBarFill').style.width = (MAX ? Math.round((pts / MAX) * 100) : 0) + '%';
    renderNav();
  }

  /** Navigation 1–N: erledigte Übungen bekommen Häkchen (CSS) + Text für Screenreader. */
  function renderNav() {
    var links = root.querySelectorAll('.dx-nav-link');
    Array.prototype.forEach.call(links, function (a) {
      var s = exState(a.getAttribute('data-ex'));
      var done = !!(s && s.s);
      var label = fmt(T.navItem, { n: a.getAttribute('data-nr') });
      a.classList.toggle('is-done', done);
      a.setAttribute('aria-label', done ? label + ' – ' + T.stateDone : label);
    });
  }

  function renderBest(section) {
    var s = exState(section.getAttribute('data-ex'));
    var badge = q(section, '.dx-best');
    if (!badge) { return; }
    if (s && s.m) {
      badge.textContent = fmt(T.best, { n: s.b, m: s.m });
      badge.hidden = false;
    } else if (s && s.s && isManual(section.getAttribute('data-typ'))) {
      badge.textContent = T.done;
      badge.hidden = false;
    } else {
      badge.hidden = true;
    }
  }

  /* ---------- Aktionen einer Übung ---------- */
  function setButtons(section, mode) {
    // mode: 'start' | 'checked' | 'perfect' | 'solved'
    q(section, '.dx-check').hidden = !(mode === 'start');
    q(section, '.dx-retry').hidden = !(mode === 'checked');
    q(section, '.dx-solve').hidden = !(mode === 'checked');
    q(section, '.dx-reset').hidden = (mode === 'start');
  }

  /* ---------- Punkte an den Server (Bereich 2AS) ---------- */
  var ersterVersuch = {}; // Übung-ID -> richtige Antworten beim ersten Prüfen dieses Besuchs
  function punkteSenden(resultEl) {
    var summe = 0;
    Object.keys(ersterVersuch).forEach(function (id) { summe += ersterVersuch[id]; });
    try {
      fetch('save-score.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        credentials: 'same-origin',
        body: JSON.stringify({ bereich: '2as', thema: '2as', lektion: parseInt(LEK, 10), score: summe })
      })
        .then(function (r) { return r.json(); })
        .then(function (res) {
          if (!res || !res.ok) { return; }
          var badge = document.getElementById('headerPoints');
          if (badge) { badge.textContent = res.total; }
          if (resultEl && T.savedPts) {
            resultEl.textContent += ' · ' + fmt(T.savedPts, { n: res.best, m: res.total });
          }
        })
        .catch(function () { /* Punkte bleiben im Browser gespeichert */ });
    } catch (e) { /* kein fetch: Übung läuft trotzdem */ }
  }

  function check(section) {
    var id = section.getAttribute('data-ex');
    var ex = EX[id];
    var fields = fieldsOf(section);
    var result = q(section, '.dx-result');
    var i, f;

    for (i = 0; i < fields.length; i++) {
      if (!fields[i].disabled && norm(fields[i].value) === '') {
        result.textContent = T.fillAll;
        result.className = 'dx-result dx-result-warn';
        fields[i].focus();
        return;
      }
    }

    var right = 0;
    for (i = 0; i < fields.length; i++) {
      f = fields[i];
      var idx = parseInt(f.getAttribute('data-i'), 10);
      var res = ex.typ === 'zuordnung'
        ? { ok: f.value === ex.l[idx], note: '' }
        : matchItem(ex.items[idx].t, f.value, ex.items[idx].a);
      var li = f.closest('.dx-item');
      var fb = li.querySelector('.dx-fb');
      li.classList.toggle('dx-ok', res.ok);
      li.classList.toggle('dx-bad', !res.ok);
      f.setAttribute('aria-invalid', res.ok ? 'false' : 'true');
      fb.textContent = res.ok
        ? (res.note ? T.correct + ' · ' + fmt(T.spelling, { w: res.note }) : T.correct)
        : T.wrong;
      fb.hidden = false;
      if (res.ok) { right++; }
    }

    var total = fields.length;
    var prev = exState(id);
    state.l[LEK][id] = {
      b: Math.max(prev ? prev.b || 0 : 0, right),
      m: total,
      s: !!(prev && prev.s) || right === total
    };
    save();
    renderBest(section);
    renderSummary();

    // Nur erstes Prüfen dieser Übung pro Besuch gibt Punkte (wie 3AS).
    var erstesMal = !(id in ersterVersuch);
    if (erstesMal) { ersterVersuch[id] = right; }

    var msg = fmt(T.result, { n: right, m: total });
    if (right === total) {
      result.textContent = msg + ' – ' + T.perfect;
      result.className = 'dx-result dx-result-ok';
      for (i = 0; i < fields.length; i++) { fields[i].disabled = true; }
      setButtons(section, 'perfect');
    } else {
      result.textContent = msg + ' – ' + T.tryAgain;
      result.className = 'dx-result dx-result-bad';
      setButtons(section, 'checked');
    }
    if (erstesMal) { punkteSenden(result); }
  }

  function retry(section) {
    var fields = fieldsOf(section), first = null;
    Array.prototype.forEach.call(fields, function (f) {
      var li = f.closest('.dx-item');
      if (li.classList.contains('dx-ok')) {
        f.disabled = true;                      // richtige Antworten bleiben stehen
      } else {
        f.value = '';
        f.disabled = false;
        f.removeAttribute('aria-invalid');
        li.classList.remove('dx-bad');
        var fb = li.querySelector('.dx-fb'); fb.hidden = true; fb.textContent = '';
        if (!first) { first = f; }
      }
    });
    var result = q(section, '.dx-result');
    result.textContent = '';
    result.className = 'dx-result';
    setButtons(section, 'start');
    if (first) { first.focus(); }
  }

  function solve(section) {
    var id = section.getAttribute('data-ex');
    var ex = EX[id];
    Array.prototype.forEach.call(fieldsOf(section), function (f) {
      var li = f.closest('.dx-item');
      f.disabled = true;
      if (li.classList.contains('dx-bad')) {
        var idx = parseInt(f.getAttribute('data-i'), 10);
        var text;
        if (ex.typ === 'zuordnung') {
          var opt = f.querySelector('option[value="' + ex.l[idx] + '"]');
          text = opt ? opt.textContent : ex.l[idx];
        } else {
          text = ex.items[idx].a.join(' / ');
        }
        li.querySelector('.dx-fb').textContent = T.wrong + ' · ' + T.rightIs + ' ' + text;
      }
    });
    setButtons(section, 'solved');
  }

  function reset(section) {
    Array.prototype.forEach.call(fieldsOf(section), function (f) {
      f.disabled = false;
      f.value = '';
      f.removeAttribute('aria-invalid');
      var li = f.closest('.dx-item');
      li.classList.remove('dx-ok', 'dx-bad');
      var fb = li.querySelector('.dx-fb'); fb.hidden = true; fb.textContent = '';
    });
    var result = q(section, '.dx-result');
    result.textContent = '';
    result.className = 'dx-result';
    setButtons(section, 'start');
    var first = fieldsOf(section)[0];
    if (first) { first.focus(); }
  }

  /* ---------- Selbstkontrolle: "Als erledigt markieren" ---------- */
  function renderDoneBtn(section) {
    var btn = q(section, '.dx-done-btn');
    if (!btn) { return; }
    var s = exState(section.getAttribute('data-ex'));
    var on = !!(s && s.s);
    btn.textContent = on ? T.unmarkDone : T.markDone;
    btn.classList.toggle('is-on', on);
  }

  function toggleDone(section) {
    var id = section.getAttribute('data-ex');
    var s = exState(id);
    if (s && s.s) { delete state.l[LEK][id]; }
    else { state.l[LEK][id] = { b: 0, m: 0, s: true }; }
    save();
    renderDoneBtn(section);
    renderBest(section);
    renderSummary();
  }

  /* ---------- Schreiben: Text schreiben + Fehler suchen ---------- */
  /** Meldungstext mit Platzhaltern {w} {s} {p} {n} {m}: Wörter aus dem Text kommen als <bdi> (links→rechts), nur textContent. */
  function msgNode(f) {
    var tpl = T['m_' + f.k] || f.k;
    var vars = { w: f.w, s: f.s, p: f.p, n: f.n, m: f.m };
    var frag = document.createDocumentFragment();
    tpl.split(/(\{[wspnm]\})/).forEach(function (part) {
      var mm = /^\{([wspnm])\}$/.exec(part);
      if (mm && vars[mm[1]] !== undefined && vars[mm[1]] !== '') {
        if (mm[1] === 'n' || mm[1] === 'm') { frag.appendChild(document.createTextNode(String(vars[mm[1]]))); return; }
        var b = document.createElement('bdi');
        b.className = 'dx-w-de'; b.lang = 'de'; b.dir = 'ltr';
        b.textContent = vars[mm[1]];
        frag.appendChild(b);
      } else if (part) {
        frag.appendChild(document.createTextNode(part));
      }
    });
    return frag;
  }

  /** Text mit <mark> bei verdächtigen Wörtern (nur textContent, nie innerHTML). */
  function renderMarked(box, text, funde) {
    box.textContent = '';
    var groups = {}, order = [];
    funde.forEach(function (f, i) {
      if (f.a < 0) { return; }
      var key = f.a + '-' + f.b;
      if (!groups[key]) { groups[key] = { a: f.a, b: f.b, nums: [] }; order.push(groups[key]); }
      groups[key].nums.push(i + 1);
    });
    order.sort(function (x, y) { return x.a - y.a; });
    var pos = 0;
    order.forEach(function (g) {
      if (g.a < pos) { return; }
      if (g.a > pos) { box.appendChild(document.createTextNode(text.slice(pos, g.a))); }
      var mk = document.createElement('mark');
      mk.appendChild(document.createTextNode(text.slice(g.a, g.b)));
      var sup = document.createElement('sup');
      sup.className = 'dx-w-n';
      sup.textContent = g.nums.join(',');
      mk.appendChild(sup);
      box.appendChild(mk);
      pos = g.b;
    });
    if (pos < text.length) { box.appendChild(document.createTextNode(text.slice(pos))); }
  }

  function writeFind(section) {
    var ex = EX[section.getAttribute('data-ex')];
    var ta = q(section, '.dx-write-text');
    var out = q(section, '.dx-w-out');
    var count = q(section, '.dx-w-count');
    var detail = q(section, '.dx-w-detail');
    out.hidden = false;
    if (!window.DxSchreiben) { count.textContent = ''; detail.hidden = true; return; }
    var text = ta.value;
    var r = window.DxSchreiben.pruefe(text, ex.cfg);
    if (r.leer) {
      count.textContent = T.wEmpty;
      count.className = 'dx-w-count dx-result-warn';
      detail.hidden = true;
      ta.focus();
      return;
    }
    detail.hidden = false;
    var n = r.funde.length;
    count.textContent = n === 0 ? T.wNone : (n === 1 ? T.wCountOne : fmt(T.wCount, { n: n }));
    count.className = 'dx-w-count ' + (n === 0 ? 'dx-result-ok' : 'dx-result-bad');

    renderMarked(q(section, '.dx-w-marked'), text, r.funde);

    var list = q(section, '.dx-w-list');
    list.textContent = '';
    r.funde.forEach(function (f) {
      var li = document.createElement('li');
      li.appendChild(msgNode(f));
      list.appendChild(li);
    });
    q(section, '.dx-w-h-find').hidden = (n === 0);
    list.hidden = (n === 0);

    var checks = q(section, '.dx-w-checks');
    checks.textContent = '';
    var labels = {};
    (ex.cfg.checkliste || []).forEach(function (c) { labels[c.id] = c[LANG] || c.de || c.id; });
    r.checks.forEach(function (c) {
      var li = document.createElement('li');
      li.className = c.ok ? 'is-ok' : 'is-miss';
      li.textContent = (c.ok ? '\u2713 ' : '\u2717 ') + (labels[c.id] || c.id) + ' \u2013 ' + (c.ok ? T.wHave : T.wMissing);
      checks.appendChild(li);
    });
  }

  function writeClear(section) {
    var ta = q(section, '.dx-write-text');
    ta.value = '';
    q(section, '.dx-w-out').hidden = true;
    ta.focus();
  }

  /* ---------- Ereignisse ---------- */
  root.addEventListener('click', function (e) {
    var btn = e.target.closest ? e.target.closest('button') : null;
    if (!btn || !root.contains(btn)) { return; }
    var section = btn.closest('.dx-ex');
    if (!section) { return; }

    if (btn.classList.contains('dx-check')) { check(section); }
    else if (btn.classList.contains('dx-retry')) { retry(section); }
    else if (btn.classList.contains('dx-solve')) { solve(section); }
    else if (btn.classList.contains('dx-reset')) { reset(section); }
    else if (btn.classList.contains('dx-done-btn')) { toggleDone(section); }
    else if (btn.classList.contains('dx-w-find')) { writeFind(section); }
    else if (btn.classList.contains('dx-w-clear')) { writeClear(section); }
    else if (btn.classList.contains('dx-model-btn')) {
      var model = document.getElementById(btn.getAttribute('aria-controls'));
      var open = model.hidden;
      model.hidden = !open;
      btn.setAttribute('aria-expanded', open ? 'true' : 'false');
      if (section.getAttribute('data-typ') === 'schreiben') { btn.textContent = open ? T.wModelHide : T.wModelShow; }
      else { btn.textContent = open ? T.hideModel : T.showModel; }
    }
  });

  // Strg/Cmd + Enter im Schreibfeld = Fehler suchen
  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !(e.ctrlKey || e.metaKey) || !e.target.classList || !e.target.classList.contains('dx-write-text')) { return; }
    e.preventDefault();
    writeFind(e.target.closest('.dx-ex'));
  });

  // Enter im Textfeld = Prüfen
  root.addEventListener('keydown', function (e) {
    if (e.key !== 'Enter' || !e.target.classList || !e.target.classList.contains('dx-input')) { return; }
    var section = e.target.closest('.dx-ex');
    var btn = section && q(section, '.dx-check');
    if (btn && !btn.hidden) { e.preventDefault(); check(section); }
  });

  Array.prototype.forEach.call(root.querySelectorAll('.dx-ex'), function (section) {
    renderBest(section);
    renderDoneBtn(section);
  });
  renderSummary();
})();
