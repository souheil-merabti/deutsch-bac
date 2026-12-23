/* Schreibaufgaben (2AS): regelbasierte Fehlersuche – ohne KI, ohne Server.
 *
 * Läuft im Browser (window.DxSchreiben) und in Node (require) – so lässt sich alles testen:
 *   node tools/test-schreiben.js
 *
 *   DxSchreiben.pruefe(text, cfg) -> {
 *     leer:   true, wenn kein Text da ist,
 *     saetze: Anzahl der Sätze,
 *     funde:  [{k, w, s, p, n, m, a, b}]  k = Art des Fundes (Schlüssel für die Meldung),
 *                                          w = Wort im Text, s = Vorschlag, p = Pronomen,
 *                                          a/b = Zeichenbereich im Text (-1 = kein Wort),
 *     checks: [{id, ok}]                  Checkliste
 *   }
 *
 * Die Regeln kommen aus der Konfiguration (cfg, siehe uebungen-2as-config.php → 'schreiben'):
 *   verben      { "heißen": [ich, du, er, wir, ihr, sie], "spielen#prät": [...] }
 *               Schlüssel mit "#" = Zeitform ohne Infinitiv. Der Infinitiv von "sein" zählt nicht
 *               (sein = auch Besitzwort).
 *   refl        { "interessieren": "für" }  Reflexive Verben; das Wort nach dem Reflexivpronomen (hier "für")
 *               muss folgen, sonst wird nichts geprüft ("Er interessiert mich." ist richtig)
 *   grosse      Wörter, die immer großgeschrieben werden (Nomen, Länder, Städte)
 *   sprachen    Sprachen (nach sprechen/lernen großschreiben)
 *   monate      Monatsnamen (damit "am 5. Mai" kein Satzende ist)
 *   weil        true = Verbstellung im weil-Satz prüfen
 *   minSaetze   Mindestzahl Sätze
 *   checkliste  [{id, muster:[Regex-Text, …]}]  Muster gelten für den kleingeschriebenen Text,
 *               in dem ß→ss, ä→ae, ö→oe, ü→ue ersetzt wurde (also "heisse", "fuenfzehn").
 *
 * GRUNDSATZ: lieber einen Fehler übersehen als etwas Richtiges beanstanden.
 * Deshalb prüft das Werkzeug nur Stellen, an denen die Regel eindeutig ist:
 *  - Pronomen steht DIREKT vor/hinter dem Verb;
 *  - "sie", "Sie", "ihr" (auch Besitzwort/Dativ/Akkusativ) nur am Satzanfang;
 *  - nach "und"/"oder" (Karim und ich wohnen) wird nichts beanstandet;
 *  - ein Infinitiv direkt nach dem Pronomen nur am Satzanfang (Nebensatz: "weil er schwimmen will").
 */
(function (root, factory) {
  if (typeof module === 'object' && module.exports) { module.exports = factory(); }
  else { root.DxSchreiben = factory(); }
}(typeof self !== 'undefined' ? self : this, function () {
  'use strict';

  /* ---------- Kleine Hilfen ---------- */
  function fold(s) {
    return String(s || '').toLowerCase()
      .replace(/ß/g, 'ss').replace(/ä/g, 'ae').replace(/ö/g, 'oe').replace(/ü/g, 'ue');
  }
  function cap(s) { return s.charAt(0).toUpperCase() + s.slice(1); }
  function set(list) { var o = {}; for (var i = 0; i < list.length; i++) { o[list[i]] = true; } return o; }
  function startsLower(t) { return /^[a-zà-öø-ÿ]/.test(t); }
  function startsUpper(t) { return /^[A-ZÀ-ÖØ-Þ]/.test(t); }

  /* Wörter, die nach heiße / in / aus / sprechen NICHT beanstandet werden (Artikel, Pronomen, …) */
  var FUNK = set(('der die das dem den des ein eine einem einen einer eines kein keine keinem keinen keiner ' +
    'mein meine meinem meinen meiner meines dein deine deinem deinen deiner sein seine seinem seinen seiner ' +
    'ihr ihre ihrem ihren ihrer unser unsere unserem unseren unserer euer eure eurem euren eurer ' +
    'dieser diese dieses diesem diesen jeder jede jedes jedem jeden ' +
    'ich du er sie es wir man mich dich ihn uns euch ihnen mir dir ihm ' +
    'mit zu ueber von vor bei in im auf aus an am nach fuer ohne gegen durch um zwischen neben hinter unter ' +
    'auch nicht nur gar so also sehr ganz wirklich eigentlich schon noch immer oft manchmal jetzt hier dort da ' +
    'und oder aber wie als wenn weil dass ob dann denn doch ja nein mal etwa ca').split(' '));

  /* Wörter, die zwischen sprechen und der Sprache stehen dürfen */
  var SPR_ZWISCHEN = set(('auch gut gern gerne sehr nur etwas ein bisschen fliessend noch ziemlich schon kaum leider nicht ' +
    'ich du er sie es wir ihr man').split(' '));

  var FRAGE = set(('wie wer wo woher wohin was wann warum wieso weshalb welche welcher welches welchen wem wen wessen ' +
    'womit wofuer woran worauf wovon').split(' '));
  var FRAGE_VOR = set(Object.keys(FRAGE).concat(['alt', 'viel', 'viele', 'lange', 'oft']));

  /* Pronomen → erlaubte Plätze in der Verbtabelle (0 ich, 1 du, 2 er, 3 wir, 4 ihr, 5 sie) */
  var PRON = { ich: [0], du: [1], er: [2], wir: [3], ihr: [4], sie: [2, 5] };
  var SICHER = set(['ich', 'du', 'er', 'wir']);     // können nie Objekt sein → überall prüfbar
  var REFL = { ich: 'mich', du: 'dich', er: 'sich', wir: 'uns', ihr: 'euch', sie: 'sich' };
  var REFL_ALLE = set(['mich', 'dich', 'sich', 'uns', 'euch']);

  /* ---------- Zerlegen in Sätze und Wörter ---------- */
  var TOKEN = /([A-Za-zÀ-ÖØ-öø-ÿĀ-ſ]+(?:['’-][A-Za-zÀ-ÖØ-öø-ÿĀ-ſ]+)*)|(\d+(?:[.,]\d+)*)|([\u0600-\u06FF]+)|([.!?…]+)|([,;:])|(\n)/g;

  function zerlege(text, monate) {
    var re = new RegExp(TOKEN.source, 'g');
    var sents = [], cur = null, pending = false, m;

    function close(endChar, pos) { if (cur) { cur.end = endChar; cur.endPos = pos; } cur = null; }

    while ((m = re.exec(text)) !== null) {
      var a = m.index, b = a + m[0].length;
      if (m[1] || m[2] || m[3]) {
        // Zeilenumbruch + neues Wort mit Großbuchstaben = neuer Satz (ohne Satzzeichen). Klein = gleicher Satz.
        if (pending && cur && cur.toks.length && !(m[1] && startsLower(m[1]))) { close(null, -1); }
        pending = false;
        if (!cur) { cur = { toks: [], end: null, endPos: -1 }; sents.push(cur); }
        cur.toks.push({ t: m[0], a: a, b: b, type: m[1] ? 'w' : (m[2] ? 'n' : 'x') });
      } else if (m[4]) {
        if (!cur || !cur.toks.length) { continue; }
        var last = cur.toks[cur.toks.length - 1];
        if (m[0] === '.' && last.type === 'n' && /^\d+$/.test(last.t)) {
          // "am 5. Mai": Ordnungszahl, kein Satzende
          var nx = /^\s+([A-Za-zÄÖÜäöüß]+)/.exec(text.slice(b));
          if (nx && monate[fold(nx[1])]) { continue; }
        }
        pending = false;
        close(m[0], a);
      } else if (m[5]) {
        if (cur) { cur.toks.push({ t: m[0], a: a, b: b, type: ',' }); }
      } else if (m[6]) {
        if (cur && cur.toks.length) { pending = true; }
      }
    }
    if (cur && cur.toks.length) { close(null, -1); }
    return sents;
  }

  /* ---------- Verbtabellen ---------- */
  function bauIndex(verben) {
    var idx = {};
    function eintrag(form, key) {
      var f = fold(form);
      if (!idx[f]) { idx[f] = {}; }
      if (!idx[f][key]) { idx[f][key] = { v: key, slots: [], inf: false }; }
      return idx[f][key];
    }
    Object.keys(verben || {}).forEach(function (key) {
      var f = verben[key];
      if (!f || f.length < 6) { return; }
      for (var s = 0; s < 6; s++) { eintrag(f[s], key).slots.push(s); }
      if (key.indexOf('#') < 0 && fold(key) !== 'sein') { eintrag(key, key).inf = true; }
    });
    return idx;
  }

  function eintraege(idx, t) {
    var e = idx[fold(t)];
    if (!e) { return []; }
    return Object.keys(e).map(function (k) { return e[k]; });
  }
  /** Gehört das Wort zu einer Form des Verbs key (z. B. "kommen")? */
  function istFormVon(idx, t, key) {
    var list = eintraege(idx, t);
    for (var i = 0; i < list.length; i++) { if (list[i].v === key) { return true; } }
    return false;
  }

  /* ---------- Die Prüfung ---------- */
  function pruefe(text, cfg) {
    cfg = cfg || {};
    text = String(text || '');
    var monate = set((cfg.monate || []).map(fold));
    var sents = zerlege(text, monate);
    var idx = bauIndex(cfg.verben);
    var grosse = {};
    (cfg.grosse || []).forEach(function (w) { grosse[fold(w)] = w; });
    var sprachen = {};
    (cfg.sprachen || []).forEach(function (w) { sprachen[fold(w)] = w; });
    var sprachVerben = cfg.sprachVerben || ['sprechen', 'lernen'];
    var nameVerb = cfg.nameVerb || 'heißen';
    var refl = cfg.refl || {};

    var funde = [];
    var satzZahl = 0;

    function melde(k, tok, extra) {
      var f = { k: k, w: tok ? tok.t : '', s: '', p: '', n: 0, m: 0, a: tok ? tok.a : -1, b: tok ? tok.b : -1 };
      if (extra) { for (var key in extra) { if (Object.prototype.hasOwnProperty.call(extra, key)) { f[key] = extra[key]; } } }
      funde.push(f);
    }

    sents.forEach(function (S) {
      var T = S.toks;
      var woerter = T.filter(function (x) { return x.type === 'w' || x.type === 'x'; });
      if (!woerter.length) { return; }
      satzZahl++;

      var markiert = {};                         // Wortposition → schon durch eine genauere Regel erfasst
      function w(i) { return (i >= 0 && i < T.length && T[i].type === 'w') ? T[i] : null; }
      function low(i) { var x = w(i); return x ? fold(x.t) : ''; }
      /** Verb an Position i: kleingeschrieben – oder großgeschrieben nur am Satzanfang. */
      function verbStelle(i) { var x = w(i); return !!x && (startsLower(x.t) || i === 0); }
      function istUnd(i) { var l = low(i); return l === 'und' || l === 'oder' || l === 'sowie' || l === 'bzw'; }
      function hatKomma() { return T.some(function (x) { return x.type === ','; }); }

      /* 1) Satzanfang groß */
      var erstes = T[0];
      if (erstes.type === 'w' && startsLower(erstes.t)) {
        melde('anfang', erstes, { s: cap(erstes.t) });
      }

      /* 2) Satzende: Satzzeichen fehlt */
      if (S.end === null) {
        var lw = null;
        for (var q = T.length - 1; q >= 0; q--) { if (T[q].type === 'w' || T[q].type === 'x' || T[q].type === 'n') { lw = T[q]; break; } }
        if (lw) { melde('ende', lw); }
      }

      /* 3) Frage ohne Fragezeichen (nur Sätze mit ".") */
      if (S.end === '.') {
        var frage = false;
        if (w(0) && FRAGE[fold(T[0].t)] && !hatKomma()) {
          var p1 = 1;
          var l1 = low(1);
          if (l1 === 'alt' || l1 === 'viel' || l1 === 'viele' || l1 === 'lange' || l1 === 'oft') { p1 = 2; }   // "Wie alt bist du."
          if (w(p1) && startsLower(T[p1].t) && eintraege(idx, T[p1].t).some(function (e) { return e.slots.length > 0; })) { frage = true; }
        } else if (w(0) && (low(1) === 'du' || low(1) === 'ihr' || low(1) === 'er') &&
                   eintraege(idx, T[0].t).some(function (e) { return e.slots.length > 0; }) && !hatKomma()) {
          frage = true;                          // "Wohnst du in Oran."
        }
        if (frage) {
          var lw2 = null;
          for (var q2 = T.length - 1; q2 >= 0; q2--) { if (T[q2].type === 'w') { lw2 = T[q2]; break; } }
          melde('frage', lw2);
        }
      }

      /* 4) Name nach heiße/heißt/heißen */
      for (var i = 0; i < T.length; i++) {
        if (w(i) && verbStelle(i) && istFormVon(idx, T[i].t, nameVerb) && w(i + 1)) {
          var nm = T[i + 1];
          if (startsLower(nm.t) && !FUNK[fold(nm.t)] && !(w(i + 2) && startsUpper(T[i + 2].t))) {
            melde('name', nm, { s: cap(nm.t) });
            markiert[i + 1] = true;
          }
        }
      }

      /* 5) Ort nach "komme aus" / "wohne in" */
      for (var j = 0; j < T.length; j++) {
        if (!w(j) || !verbStelle(j)) { continue; }
        var praep = '';
        if (istFormVon(idx, T[j].t, 'kommen')) { praep = 'aus'; }
        else if (istFormVon(idx, T[j].t, 'wohnen')) { praep = 'in'; }
        if (praep && low(j + 1) === praep && w(j + 2)) {
          var ort = T[j + 2];
          if (startsLower(ort.t) && !FUNK[fold(ort.t)] && !(w(j + 3) && startsUpper(T[j + 3].t))) {
            melde('ort', ort, { s: cap(ort.t) });
            markiert[j + 2] = true;
          }
        }
      }

      /* 6) Sprache nach sprechen/lernen: Arabisch, Deutsch … */
      for (var k = 0; k < T.length; k++) {
        if (!w(k) || !verbStelle(k)) { continue; }
        var istSprachVerb = sprachVerben.some(function (v) { return istFormVon(idx, T[k].t, v); });
        if (!istSprachVerb) { continue; }
        var n = k + 1;
        while (w(n) && SPR_ZWISCHEN[fold(T[n].t)]) { n++; }
        // erste Sprache, dann Aufzählung "Arabisch, Französisch und Deutsch"
        while (w(n) && sprachen[fold(T[n].t)]) {
          if (startsLower(T[n].t)) {
            melde('sprache', T[n], { s: sprachen[fold(T[n].t)] });
            markiert[n] = true;
          }
          var nach = n + 1;
          if (T[nach] && (T[nach].type === ',' || istUnd(nach))) { nach++; } else { break; }
          n = nach;
        }
      }

      /* 7) Verb passt zum Pronomen (und Reflexivpronomen) */
      var verbGemeldet = {};
      function pruefePaar(pi, vi, inversion) {
        // pi = Position des Pronomens, vi = Position des Verbs
        var P = w(pi), V = w(vi);
        if (!P || !V || verbGemeldet[vi] || !verbStelle(vi)) { return; }
        var pl = P.t.toLowerCase();
        var erlaubt = PRON[pl];
        if (!erlaubt) { return; }
        var list = eintraege(idx, V.t);
        if (!list.length) { return; }
        // Zusammengesetztes Subjekt ("Karim und ich wohnen", "er und ich wohnen") nie beanstanden
        if (!inversion && istUnd(pi - 1)) { return; }
        if (inversion && istUnd(pi + 1)) { return; }
        // Mehrdeutige Pronomen (sie, Sie, ihr) nur am Satzanfang bzw. in einfachen Fragen
        if (!SICHER[pl]) {
          if (inversion) {
            var vorFrage = true;
            for (var z = 0; z < vi; z++) { if (!w(z) || !FRAGE_VOR[fold(T[z].t)]) { vorFrage = false; } }
            if (!vorFrage || pl === 'sie') { return; }
          } else if (pi !== 0) { return; }
        }
        // Passt irgendein Verb zum Pronomen? Dann ist alles in Ordnung.
        var ok = list.some(function (e) { return e.slots.some(function (s) { return erlaubt.indexOf(s) >= 0; }); });
        if (ok) { return; }
        // Infinitiv direkt nach dem Pronomen: nur am Satzanfang beanstanden (Nebensatz: "weil er schwimmen will").
        var nurInfinitiv = list.every(function (e) { return e.inf; });
        if (nurInfinitiv) {
          if (inversion) {
            var vf = true;
            for (var z2 = 0; z2 < vi; z2++) { if (!w(z2) || !FRAGE_VOR[fold(T[z2].t)]) { vf = false; } }
            if (!vf) { return; }
          } else if (pi !== 0) { return; }
        }
        var e0 = list[0];
        var tab = (cfg.verben || {})[e0.v];
        var vorschlag = '';
        if (tab) {
          vorschlag = tab[erlaubt[0]];
          if (erlaubt.length > 1 && tab[erlaubt[1]] !== vorschlag) { vorschlag += ' / ' + tab[erlaubt[1]]; }
        }
        melde('verb', V, { s: vorschlag, p: P.t });
        verbGemeldet[vi] = true;
      }
      for (var v = 0; v < T.length; v++) {
        if (!w(v) || !eintraege(idx, T[v].t).length) { continue; }
        if (w(v - 1)) { pruefePaar(v - 1, v, false); }       // "du wohnt"
        if (w(v + 1)) { pruefePaar(v + 1, v, true); }        // "wohnt du"
      }
      // Reflexivpronomen: "ich interessiere sich" → "mich"
      for (var r = 0; r + 2 < T.length; r++) {
        var Pp = w(r), Vv = w(r + 1), Rr = w(r + 2);
        if (!Pp || !Vv || !Rr || !verbStelle(r + 1)) { continue; }
        var pln = Pp.t.toLowerCase();
        if (!PRON[pln] || !REFL_ALLE[fold(Rr.t)] || istUnd(r - 1)) { continue; }
        if (!SICHER[pln] && r !== 0) { continue; }
        var le = eintraege(idx, Vv.t);
        // Nur prüfen, wenn danach das feste Wort kommt ("interessieren sich FÜR"): "Er interessiert mich." ist richtig.
        var istRefl = le.some(function (e) {
          var wort = refl[e.v.replace(/#.*$/, '')];
          return !!wort && e.slots.some(function (s) { return PRON[pln].indexOf(s) >= 0; }) &&
                 (typeof wort !== 'string' || low(r + 3) === fold(wort));
        });
        if (istRefl && fold(Rr.t) !== REFL[pln]) {
          melde('refl', Rr, { s: REFL[pln], p: Pp.t });
        }
      }

      /* 8) weil-Satz: das Verb steht am Ende */
      if (cfg.weil) {
        for (var wi = 0; wi < T.length; wi++) {
          if (low(wi) !== 'weil' || !w(wi + 1) || !w(wi + 2) || !verbStelle(wi + 2)) { continue; }
          var ve = eintraege(idx, T[wi + 2].t);
          var finit = ve.some(function (e) { return e.slots.length > 0 && !e.inf; });
          if (!finit) { continue; }
          var nx2 = T[wi + 3];
          if (!nx2 || nx2.type === ',' || istUnd(wi + 3) || low(wi + 3) === 'aber') { continue; }
          melde('weil', T[wi + 2]);
        }
      }

      /* 9) Nomen, Länder, Städte großschreiben (Liste aus der Konfiguration) */
      for (var g = 1; g < T.length; g++) {
        if (!w(g) || markiert[g] || !startsLower(T[g].t)) { continue; }
        var gw = grosse[fold(T[g].t)];
        if (gw) { melde('gross', T[g], { s: gw }); }
      }
    });

    /* 10) Mindestzahl Sätze */
    if (cfg.minSaetze && satzZahl > 0 && satzZahl < cfg.minSaetze) {
      melde('wenig', null, { n: cfg.minSaetze, m: satzZahl });
    }

    funde.sort(function (x, y) {
      if (x.a < 0 && y.a >= 0) { return 1; }
      if (y.a < 0 && x.a >= 0) { return -1; }
      return x.a - y.a;
    });

    /* Checkliste: kommt Name, Herkunft, Wohnort … im Text vor? */
    var gefaltet = fold(text);
    var checks = (cfg.checkliste || []).map(function (item) {
      var ok = false;
      (item.muster || []).forEach(function (p) {
        try { if (new RegExp(p, 'i').test(gefaltet)) { ok = true; } } catch (e) { /* ungültiges Muster */ }
      });
      return { id: item.id, ok: ok };
    });

    return { leer: text.replace(/\s+/g, '') === '', saetze: satzZahl, funde: funde, checks: checks };
  }

  return { pruefe: pruefe, fold: fold, zerlege: zerlege };
}));
