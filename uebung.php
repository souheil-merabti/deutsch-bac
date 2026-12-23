<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/lern-kontext.php';
require_once __DIR__ . '/config/zugang.php'; // Bezahlschranke

requireAuth('/login.php');

$user = currentUser();
$activePage = 'uebungen';

$lehrplan = require __DIR__ . '/lehrplan-config.php';
$teile    = $lehrplan['teile'];

/**
 * Geplante Übungstypen (Architektur, Phase 1 — noch keine Umsetzung
 * für alle Typen, nur die Aufzählung aus der Aufgabenstellung als
 * feste Referenz, damit spätere Übungen konsistent eingeordnet werden
 * können). Diese Konstante wird aktuell nur zu Dokumentationszwecken
 * hier gehalten.
 */
const PLANNED_EXERCISE_TYPES = [
    'multiple_choice',
    'lueckentext',
    'richtige_antwort_waehlen',
    'satz_ergaenzen',
    'woerter_ordnen',
    'grammatikform_waehlen',
    'satz_korrigieren',
    'zuordnung',
    'kurze_schreibaufgabe',
];

$themaKey = isset($_GET['thema']) ? (string) $_GET['thema'] : null;
$lektion  = isset($_GET['lektion']) ? (int) $_GET['lektion'] : null;

$thema = null;
if ($themaKey !== null) {
    foreach ($teile as $teil) {
        foreach ($teil['themen'] as $t) {
            if ($t['key'] === $themaKey) {
                $thema = $t;
                break 2;
            }
        }
    }
}

/**
 * PHASE 2: Für Lektion 1 existiert jetzt eine echte Datenquelle
 * (uebungen-lektion-config.php, siehe dort). Für jede andere Lektion
 * bleibt das Verhalten unverändert: kein Eintrag → "leer"-Zustand.
 * Der Demo-Modus (kein thema/lektion in der URL) bleibt ebenfalls
 * unverändert und zeigt weiterhin die Platzhalter-Struktur.
 */
$uebungenConfig = require __DIR__ . '/uebungen-lektion-config.php';

$isRealRequest = $thema !== null && $lektion !== null;
$lektionUebungen = ($isRealRequest && $lektion !== null) ? ($uebungenConfig[$lektion] ?? null) : null;

/**
 * Textverstaendnis wie in der echten Pruefung (siehe dzexams-Vorbild):
 * Ein Lesetext, danach (1) Richtig/Falsch MIT Zitat aus dem Text als
 * Begruendung und (2) Fragen, die aus dem Text beantwortet werden.
 * Daten: $lektionUebungen['textverstaendnis'] in uebungen-lektion-config.php
 * ('position' => 'anfang' = vor den normalen Uebungen, 'ende' = danach).
 */
function renderTextverstaendnisSektion(array $tv): void
{
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    ?>
    <section class="ex-section tv-section" data-ex-type="textverstaendnis" id="sec-tv" style="--sec-accent:#8C2D1F">
      <div class="ex-section-head">
        <span class="ex-section-icon">&#128214;</span>
        <div>
          <h2>Textverständnis – wie in der Prüfung</h2>
          <span class="ex-section-count">Lies den Text und antworte aus dem Text</span>
        </div>
      </div>

      <div class="tv-blatt">
        <div class="tv-text-kopf">TEXT</div>
        <?php if (!empty($tv['titel'])): ?>
          <h3 class="tv-titel"><?= $h((string) $tv['titel']) ?></h3>
        <?php endif; ?>
        <div class="tv-text">
          <?php foreach (preg_split('/\n\s*\n/', trim((string) ($tv['text'] ?? ''))) as $absatz): ?>
            <p><?= $h(trim($absatz)) ?></p>
          <?php endforeach; ?>
        </div>
        <?php if (!empty($tv['woerter'])): ?>
          <div class="tv-woerter">
            <?php foreach ($tv['woerter'] as $w): ?>
              <div class="tv-wort"><span><?= $h((string) ($w['de'] ?? '')) ?></span> = <span dir="rtl"><?= $h((string) ($w['ar'] ?? '')) ?></span></div>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>

      <?php if (!empty($tv['rf'])): ?>
        <h3 class="tv-aufgabe">1. Richtig oder falsch? Begründe deine Antwort mit einem Zitat aus dem Text.</h3>
        <?php foreach ($tv['rf'] as $i => $q): ?>
          <div class="ex-question" data-qkind="mc" data-qid="tvrf-<?= (int) $i ?>">
            <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= $h((string) $q['text']) ?></span></div>
            <div class="ex-options">
              <label class="ex-option">
                <input type="radio" name="tvrf-<?= (int) $i ?>" value="0">
                <span>Richtig</span>
              </label>
              <label class="ex-option">
                <input type="radio" name="tvrf-<?= (int) $i ?>" value="1">
                <span>Falsch</span>
              </label>
            </div>
            <label class="tv-zitat-label" for="tvz-<?= (int) $i ?>">Zitat aus dem Text:</label>
            <input type="text" class="tv-zitat-input" id="tvz-<?= (int) $i ?>" data-qid="tvz-<?= (int) $i ?>" placeholder="Schreibe den Satz aus dem Text hierher …" autocomplete="off">
            <div class="ex-feedback" hidden></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>

      <?php if (!empty($tv['fragen'])): ?>
        <h3 class="tv-aufgabe">2. Fragen zum Text – antworte mit Hilfe des Textes.</h3>
        <?php foreach ($tv['fragen'] as $i => $q): ?>
          <div class="ex-question ex-short-answer" data-qkind="short" data-qid="tvf-<?= (int) $i ?>">
            <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= $h((string) $q['text']) ?></span></div>
            <input type="text" data-qid="tvf-<?= (int) $i ?>" autocomplete="off">
            <div class="ex-feedback" hidden></div>
          </div>
        <?php endforeach; ?>
      <?php endif; ?>
    </section>
    <?php
}
$hasRealExercises = $lektionUebungen !== null;
$isDemo = !$isRealRequest;

// Bezahlschranke: Die Uebungen einer echten Lektion gibt es nur mit gekauftem BAC-Kurs.
// (Der Demo-Modus ohne thema/lektion bleibt unveraendert.)
if ($isRealRequest && !hatAktivenKauf($user, 'bac')) {
    header('Location: kurse.php');
    exit;
}

// Lern-Kontext für die Seitenleiste: "Übungen" bleibt mit dieser Lektion verknüpft (lern-kontext.php).
if ($thema !== null && $lektion !== null) {
    [$kontextVon, $kontextBis] = $thema['lessons'];
    if ($lektion >= $kontextVon && $lektion <= $kontextBis) {
        setzeLernKontext((string) $themaKey, (int) $lektion);
    }
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Übung — Deutsch Bac</title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; --green:#2E7D46; --red:#B3492F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }

.wrap{ max-width:640px; margin:0 auto; padding:40px 24px 64px; }
@media (max-width:600px){ .wrap{ padding:28px 16px 48px; } }

.back-link{ display:inline-block; margin-bottom:14px; font-size:13px; font-weight:600; color:var(--ink-soft); text-decoration:none; }
.back-link:hover{ color:var(--prussian); }

.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
h1{ font-size:24px; line-height:1.25; margin-bottom:6px; }
.sub{ color:var(--ink-soft); font-size:14px; margin-bottom:24px; }

.demo-badge{
  display:inline-block; font-size:11px; font-weight:700; letter-spacing:.04em; text-transform:uppercase;
  color:var(--brick); border:1px solid rgba(179,73,47,0.4); border-radius:999px; padding:3px 10px; margin-bottom:14px;
}

.sub-ar{ color:var(--ink-soft); font-size:13.5px; margin-top:-16px; margin-bottom:24px; line-height:1.8; max-width:100%; overflow-wrap:break-word; }

/* --- Übersicht: Sprungmarken zu den Aufgabentypen --- */
.ex-overview{
  background:var(--white); border:1px solid var(--line); border-radius:16px;
  padding:16px 18px; margin-bottom:22px;
}
.ex-overview-title{ font-size:12.5px; font-weight:700; text-transform:uppercase; letter-spacing:.03em; color:var(--ink-soft); margin-bottom:12px; }
.ex-nav{ display:flex; flex-wrap:wrap; gap:8px; }
.ex-nav-chip{
  display:inline-flex; align-items:center; gap:7px; padding:7px 12px 7px 8px;
  border-radius:999px; border:1px solid var(--line); background:var(--paper);
  text-decoration:none; color:var(--ink); font-size:12.5px; font-weight:600;
  transition:border-color .15s ease, transform .1s ease;
}
.ex-nav-chip:hover{ border-color:var(--chip-accent, var(--prussian)); transform:translateY(-1px); }
.ex-nav-chip .chip-icon{
  display:inline-flex; align-items:center; justify-content:center; width:22px; height:22px;
  border-radius:50%; background:var(--chip-accent, var(--prussian)); color:#fff; font-size:12px; flex:0 0 auto;
}
.ex-nav-chip .chip-count{ color:var(--ink-soft); font-weight:500; }

/* --- Fortschritt (live, über alle Aufgabentypen) --- */
.ex-progress-wrap{
  background:var(--white); border:1px solid var(--line); border-radius:14px;
  padding:14px 18px; margin-bottom:26px;
}
.ex-progress-head{ display:flex; align-items:center; justify-content:space-between; margin-bottom:8px; }
.ex-progress-label{ font-size:13px; font-weight:600; color:var(--ink-soft); }
.ex-progress-track{ height:7px; border-radius:999px; background:var(--line); overflow:hidden; }
.ex-progress-fill{ height:100%; background:var(--prussian); border-radius:999px; width:0%; transition:width .25s ease; }

/* --- Leerer Zustand (echte Lektion ohne Übungen) --- */
.empty-state{
  background:var(--white); border:1px solid var(--line); border-radius:16px; padding:32px 24px; text-align:center;
}
.empty-state .icon{ font-size:32px; margin-bottom:10px; }
.empty-state p{ color:var(--ink-soft); font-size:14px; margin-top:6px; }
.empty-state .back-btn{
  display:inline-flex; margin-top:18px; padding:10px 18px; border-radius:9px; font-size:13.5px; font-weight:600;
  background:var(--prussian); color:var(--white); text-decoration:none;
}

/* --- Fortschritt --- */
.progress-head{ display:flex; align-items:center; justify-content:space-between; margin-bottom:10px; }
.progress-label{ font-size:13px; font-weight:600; color:var(--ink-soft); }
.progress-track{ height:6px; border-radius:999px; background:var(--line); overflow:hidden; margin-bottom:24px; }
.progress-fill{ height:100%; background:var(--prussian); border-radius:999px; transition:width .2s ease; }

/* --- Fragekarte --- */
.question-card{ background:var(--white); border:1px solid var(--line); border-radius:16px; padding:24px; }
.question-type-tag{ font-size:11px; font-weight:700; letter-spacing:.03em; text-transform:uppercase; color:var(--prussian); margin-bottom:10px; }
.question-text{ font-size:16px; font-weight:600; line-height:1.5; margin-bottom:20px; }

.options{ display:flex; flex-direction:column; gap:10px; }
.option{
  display:flex; align-items:center; gap:12px; padding:12px 14px; border:1px solid var(--line);
  border-radius:12px; cursor:pointer; font-size:14px;
}
.option:hover{ border-color:var(--prussian); }
.option input{ accent-color:var(--prussian); width:16px; height:16px; flex:0 0 auto; }
.option.selected{ border-color:var(--prussian); background:rgba(30,58,95,0.05); }

.option.correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.option.incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }

.nav-row{ display:flex; justify-content:space-between; align-items:center; margin-top:22px; gap:10px; }
.btn{
  display:inline-flex; align-items:center; justify-content:center; gap:6px; padding:10px 18px;
  border-radius:9px; font-size:13.5px; font-weight:600; border:1px solid var(--line); background:var(--white);
  color:var(--ink-soft); cursor:pointer;
}
.btn.primary{ background:var(--prussian); color:var(--white); border-color:var(--prussian); }
.btn:disabled{ opacity:0.5; cursor:not-allowed; }

/* --- Ergebnis --- */
.result-card{ background:var(--white); border:1px solid var(--line); border-radius:16px; padding:28px 24px; text-align:center; }
.result-score{ font-size:32px; font-weight:800; color:var(--prussian); }
.result-percent{ font-size:14px; color:var(--ink-soft); margin-top:4px; }

.review-list{ margin-top:24px; display:flex; flex-direction:column; gap:12px; text-align:left; }
.review-item{ border:1px solid var(--line); border-radius:12px; padding:14px 16px; }
.review-item .q{ font-size:13.5px; font-weight:600; margin-bottom:8px; }
.review-item .your-answer{ font-size:13px; color:var(--red); }
.review-item .correct-answer{ font-size:13px; color:var(--green); margin-top:4px; }
.review-item.ok .your-answer{ color:var(--green); }

.phase-note{
  margin-top:28px; background:rgba(30,58,95,0.06); border:1px solid rgba(30,58,95,0.2);
  border-radius:14px; padding:14px 16px; color:var(--ink-soft); font-size:13px; line-height:1.55;
}
.phase-note b{ color:var(--prussian); }

/* --- Übungsblatt (mehrere Aufgabentypen, eine Seite) --- */
.ex-score-banner{
  display:none; align-items:center; justify-content:space-between; gap:16px;
  background:var(--white); border:1px solid var(--prussian); border-radius:14px;
  padding:16px 20px; margin-bottom:26px; position:sticky; top:70px; z-index:5;
}
.ex-score-banner.visible{ display:flex; }
.ex-score-banner .score-num{ font-size:22px; font-weight:800; color:var(--prussian); }
.ex-score-banner .score-percent{ font-size:13px; color:var(--ink-soft); }

.ex-section{ margin-top:32px; scroll-margin-top:24px; }
.ex-section:first-of-type{ margin-top:8px; }
.ex-section-head{ display:flex; align-items:center; gap:12px; margin-bottom:4px; }
.ex-section-icon{
  display:flex; align-items:center; justify-content:center; width:38px; height:38px; flex:0 0 auto;
  border-radius:11px; background:var(--sec-accent, var(--prussian)); color:#fff; font-size:17px;
}
.ex-section h2{ font-size:17px; }
.ex-section .ex-section-count{ font-size:12.5px; color:var(--ink-soft); font-weight:500; }
.ex-section .ex-section-hint{ font-size:13px; color:var(--ink-soft); margin:8px 0 14px; }

.ex-question{
  background:var(--white); border:1px solid var(--line); border-left:4px solid var(--sec-accent, var(--line));
  border-radius:14px; padding:18px 18px; margin-bottom:12px;
}
.ex-question .ex-text{ display:flex; gap:10px; font-size:14.5px; font-weight:600; margin-bottom:12px; line-height:1.5; }
.ex-qnum{
  display:inline-flex; align-items:center; justify-content:center; width:24px; height:24px; flex:0 0 auto;
  border-radius:50%; background:rgba(30,58,95,0.08); color:var(--prussian); font-size:12.5px; font-weight:700;
}

.ex-options{ display:flex; flex-direction:column; gap:8px; }
.ex-option{
  display:flex; align-items:center; gap:10px; padding:10px 12px; border:1px solid var(--line);
  border-radius:10px; cursor:pointer; font-size:13.5px;
}
.ex-option:hover{ border-color:var(--prussian); }
.ex-option input{ accent-color:var(--prussian); width:15px; height:15px; flex:0 0 auto; }
.ex-option.correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.ex-option.incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }

.ex-fill-line{ font-size:14.5px; line-height:1.8; }
.ex-fill-line input[type="text"]{
  display:inline-block; width:140px; margin:0 4px; padding:5px 8px; border:1.5px solid var(--line);
  border-radius:7px; font-size:13.5px; font-family:inherit; text-align:center;
}
.ex-fill-line input[type="text"].correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.ex-fill-line input[type="text"].incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }

.tv-blatt{
  background:#FFFEF9; border:1.5px solid var(--ink); border-radius:6px;
  padding:20px 22px; margin:6px 0 18px;
}
.tv-text-kopf{ font-weight:800; letter-spacing:.06em; font-size:13px; margin-bottom:4px; }
.tv-titel{ font-family:Georgia,'Times New Roman',serif; font-size:19px; margin:0 0 10px; }
.tv-text{ font-family:Georgia,'Times New Roman',serif; font-size:16px; line-height:1.75; }
.tv-text p{ margin:0 0 12px; }
.tv-woerter{ border-top:1px dashed var(--line); padding-top:10px; display:flex; flex-direction:column; gap:3px; font-size:13.5px; }
.tv-wort span:first-child{ font-weight:700; }
.tv-aufgabe{ font-size:15.5px; margin:20px 0 10px; text-decoration:underline; }
.tv-zitat-label{ display:block; font-size:13px; font-weight:600; color:var(--ink-soft); margin:10px 0 5px; }
.tv-zitat-input{
  width:100%; padding:9px 12px; border:1px solid var(--line); border-radius:8px;
  font:inherit; font-size:14px; background:var(--white);
}
.tv-zitat-input.correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.tv-zitat-input.incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }
.ex-short-answer input[type="text"]{
  width:100%; padding:9px 12px; border:1.5px solid var(--line); border-radius:9px;
  font-size:13.5px; font-family:inherit; margin-top:2px;
}
.ex-short-answer input[type="text"].correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.ex-short-answer input[type="text"].incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }

.ex-feedback{ margin-top:8px; font-size:12.5px; font-weight:600; }
.ex-feedback.ok{ color:var(--green); }
.ex-feedback.bad{ color:var(--red); }

.match-row{ display:flex; align-items:center; justify-content:space-between; gap:12px; margin-bottom:10px; }
.match-row .match-left{ font-size:13.5px; font-weight:600; flex:1; }
.match-row select{
  flex:1; padding:8px 10px; border:1.5px solid var(--line); border-radius:9px;
  font-size:13px; font-family:inherit; background:var(--white); color:var(--ink);
}
.match-row select.correct{ border-color:var(--green); background:rgba(46,125,70,0.08); }
.match-row select.incorrect{ border-color:var(--red); background:rgba(179,73,47,0.08); }

.check-btn-row{ margin-top:26px; text-align:center; }
.check-btn{
  display:inline-flex; align-items:center; justify-content:center; padding:13px 30px;
  border-radius:11px; font-size:14.5px; font-weight:700; border:none; cursor:pointer;
  background:var(--prussian); color:var(--white);
}
.check-btn:hover{ background:var(--prussian-2); }

.essay-card{
  background:var(--white); border:1px solid var(--line); border-left:4px solid var(--sec-accent, var(--line));
  border-radius:14px; padding:18px;
}
.essay-card textarea{
  width:100%; min-height:140px; padding:12px 14px; border:1.5px solid var(--line); border-radius:10px;
  font-family:inherit; font-size:14px; resize:vertical;
}
.essay-word-count{ margin-top:8px; font-size:12px; color:var(--ink-soft); text-align:right; }
.essay-note{
  margin-top:12px; font-size:12.5px; color:var(--ink-soft); font-style:italic; line-height:1.5;
}
.essay-auto{ margin-top:14px; border-top:1px dashed var(--line); padding-top:12px; }
.essay-auto-titel{ font-size:13px; font-weight:700; color:var(--ink); margin-bottom:8px; }
.essay-liste{ list-style:none; margin:0 0 10px; padding:0; }
.essay-liste li{ font-size:13.5px; color:var(--ink-soft); padding:4px 0; display:flex; gap:8px; align-items:baseline; }
.essay-liste li .essay-box{ font-size:15px; line-height:1; }
.essay-liste li.ok{ color:#0E4A2F; font-weight:600; }
.essay-punkte{ font-size:14px; font-weight:800; color:var(--prussian); margin:6px 0 10px; }
.essay-pruef-btn{
  background:#6B3FA0; color:#fff; border:none; border-radius:10px; padding:10px 18px;
  font:inherit; font-weight:700; font-size:14px; cursor:pointer;
}
.essay-pruef-btn:hover{ background:#593384; }
.essay-feedback{ margin-top:10px; font-size:13.5px; line-height:1.55; color:var(--ink); }
.essay-muster-btn{
  display:block; margin-top:12px; background:none; border:1.5px solid #6B3FA0; color:#593384;
  border-radius:10px; padding:9px 14px; font:inherit; font-weight:600; font-size:13px; cursor:pointer;
}
.essay-muster-btn:hover{ background:#F4F1FA; }
.check-hinweis{ margin-top:10px; font-size:13px; color:var(--ink-soft); line-height:1.55; max-width:520px; }
.essay-muster{
  margin-top:12px; background:#F4F1FA; border:1px solid #D9CFF0; border-radius:10px; padding:12px 14px;
}
.essay-muster-titel{ font-size:13px; font-weight:700; color:#593384; margin-bottom:6px; }
.essay-muster p{ margin:0; font-size:14px; line-height:1.65; }

/* --- Satzbildung: Wörter anklicken und zu einem Satz zusammensetzen --- */
.satz-slot{
  min-height:46px; display:flex; flex-wrap:wrap; align-items:center; gap:8px;
  padding:10px 12px; border:1.5px dashed var(--line); border-radius:10px;
  margin-bottom:10px; background:var(--paper);
}
.satz-slot.correct{ border-style:solid; border-color:var(--green); background:rgba(46,125,70,0.08); }
.satz-slot.incorrect{ border-style:solid; border-color:var(--red); background:rgba(179,73,47,0.08); }
.satz-pool{ display:flex; flex-wrap:wrap; gap:8px; margin-bottom:8px; }
.wort-chip{
  display:inline-flex; align-items:center; padding:7px 12px; border-radius:9px;
  border:1px solid var(--line); background:var(--white); color:var(--ink);
  font-size:13.5px; font-family:inherit; cursor:pointer; user-select:none;
}
.wort-chip:hover{ border-color:var(--prussian); }
.satz-slot .wort-chip{ background:rgba(30,58,95,0.07); border-color:var(--prussian); }
.satz-reset{
  background:none; border:none; color:var(--ink-soft); font-size:12px; font-family:inherit;
  text-decoration:underline; cursor:pointer; padding:0;
}

[hidden]{ display:none !important; }

/* --- Lesetext-Karte (nur sichtbar, wenn eine Lektion ein 'text'-Feld hat) --- */
.ex-lesetext{
  background:var(--white); border:1px solid var(--line); border-radius:16px;
  padding:20px 22px; margin-bottom:22px;
}
.ex-lesetext-title{
  font-size:12.5px; font-weight:700; text-transform:uppercase; letter-spacing:.03em;
  color:var(--ink-soft); margin-bottom:10px;
}
.ex-lesetext-de{ font-size:14.5px; line-height:1.7; color:var(--ink); }
.ex-lesetext-ar{
  margin-top:14px; padding-top:14px; border-top:1px dashed var(--line);
  font-size:14px; line-height:1.9; color:var(--ink-soft);
}
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <a href="uebungen-themen.php" class="back-link">&larr; Zurück zu den Themen</a>

    <?php if ($isRealRequest): ?>
      <div class="eyebrow"><?= htmlspecialchars($thema['title'] ?? 'Unbekanntes Thema', ENT_QUOTES, 'UTF-8') ?></div>
      <h1>Lektion <?= (int) $lektion ?></h1>

      <?php if (!$hasRealExercises): ?>
        <div class="empty-state">
          <div class="icon" aria-hidden="true">&#128221;</div>
          <strong>Noch keine Übungen verfügbar</strong>
          <p>Für diese Lektion wurden noch keine Online-Übungen hinzugefügt. Schau später wieder vorbei.</p>
          <a href="uebungen-themen.php" class="back-btn">Zurück zur Übersicht</a>
        </div>
      <?php else: ?>

        <p class="sub">Bearbeite alle Aufgaben und klicke danach auf „Übungen überprüfen“, um deine Punktzahl zu sehen.</p>
        <p class="sub-ar" dir="rtl">أنجز جميع التمارين ثم اضغط على «تحقق من التمارين» لمعرفة نتيجتك.</p>

        <?php if (!empty($lektionUebungen['text'])): ?>
          <div class="ex-lesetext">
            <div class="ex-lesetext-title">Lesetext</div>
            <div class="ex-lesetext-de"><?= nl2br(htmlspecialchars($lektionUebungen['text']['de'], ENT_QUOTES, 'UTF-8')) ?></div>
            <?php if (!empty($lektionUebungen['text']['ar'])): ?>
              <div class="ex-lesetext-ar" dir="rtl"><?= nl2br(htmlspecialchars($lektionUebungen['text']['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
            <?php endif; ?>
          </div>
        <?php endif; ?>

        <?php
          // Übersicht der vorhandenen Aufgabentypen für diese Lektion:
          // Icon, Farbe, Anker-ID und Anzahl Fragen pro Typ (nur befüllte Typen).
          $exTypeMeta = [
              'multiple_choice' => ['icon' => '☰',  'color' => '#1E3A5F', 'label' => 'Multiple Choice',    'anchor' => 'sec-mc'],
              'richtig_falsch'  => ['icon' => '✓',  'color' => '#2E7D46', 'label' => 'Richtig / Falsch',   'anchor' => 'sec-rf'],
              'lueckentext'     => ['icon' => '✎',  'color' => '#B98900', 'label' => 'Lückentext',          'anchor' => 'sec-lt'],
              'zuordnung'       => ['icon' => '⇄',  'color' => '#0E7C86', 'label' => 'Zuordnung',           'anchor' => 'sec-zu'],
              'kurze_antwort'   => ['icon' => '💬', 'color' => '#B3492F', 'label' => 'Kurze Antworten',    'anchor' => 'sec-ka'],
              'satzbildung'     => ['icon' => '🧩', 'color' => '#8E5DB3', 'label' => 'Satzbildung',        'anchor' => 'sec-sb'],
              // 'schreibaufgabe' wird unten separat gerendert (keine Fragenanzahl, sondern freier Text).
          ];
          $totalCount = 0;
          foreach (['multiple_choice','richtig_falsch','lueckentext','kurze_antwort','satzbildung'] as $k) {
              $totalCount += count($lektionUebungen[$k] ?? []);
          }
          if (!empty($lektionUebungen['zuordnung']['left'])) {
              $totalCount += count($lektionUebungen['zuordnung']['left']);
          }
          if (!empty($lektionUebungen['textverstaendnis'])) {
              $totalCount += count($lektionUebungen['textverstaendnis']['rf'] ?? [])
                           + count($lektionUebungen['textverstaendnis']['fragen'] ?? []);
          }
          // Schreibaufgabe: automatische Pruefung gibt Punkte (je Pruefpunkt 1 + Wortzahl 1).
          $essayMaxPunkte = 0;
          if (!empty($lektionUebungen['schreibaufgabe']['pruefpunkte'])) {
              $essayMaxPunkte = count($lektionUebungen['schreibaufgabe']['pruefpunkte']) + 1;
              $totalCount += $essayMaxPunkte;
          }
        ?>

        <div class="ex-overview">
          <div class="ex-overview-title">Aufgabentypen in dieser Lektion</div>
          <div class="ex-nav">
            <?php foreach ($exTypeMeta as $key => $meta): ?>
              <?php
                if ($key === 'zuordnung') {
                    $count = count($lektionUebungen['zuordnung']['left'] ?? []);
                } else {
                    $count = count($lektionUebungen[$key] ?? []);
                }
                if ($count === 0) continue;
              ?>
              <a class="ex-nav-chip" href="#<?= htmlspecialchars($meta['anchor'], ENT_QUOTES, 'UTF-8') ?>" style="--chip-accent:<?= htmlspecialchars($meta['color'], ENT_QUOTES, 'UTF-8') ?>">
                <span class="chip-icon"><?= $meta['icon'] ?></span>
                <span><?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="chip-count"><?= (int) $count ?></span>
              </a>
            <?php endforeach; ?>
            <?php if (!empty($lektionUebungen['textverstaendnis'])): ?>
              <a class="ex-nav-chip" href="#sec-tv" style="--chip-accent:#8C2D1F">
                <span class="chip-icon">&#128214;</span>
                <span>Textverständnis</span>
                <span class="chip-count"><?= (int) (count($lektionUebungen['textverstaendnis']['rf'] ?? []) + count($lektionUebungen['textverstaendnis']['fragen'] ?? [])) ?></span>
              </a>
            <?php endif; ?>
            <?php if (!empty($lektionUebungen['schreibaufgabe'])): ?>
              <a class="ex-nav-chip" href="#sec-es" style="--chip-accent:#6B3FA0">
                <span class="chip-icon">✍</span>
                <span>Schreibaufgabe</span>
                <?php if ($essayMaxPunkte > 0): ?><span class="chip-count"><?= (int) $essayMaxPunkte ?></span><?php endif; ?>
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="ex-progress-wrap">
          <div class="ex-progress-head">
            <span class="ex-progress-label" id="exProgressLabel">0 von <?= (int) $totalCount ?> Aufgaben beantwortet</span>
          </div>
          <div class="ex-progress-track"><div class="ex-progress-fill" id="exProgressFill"></div></div>
        </div>

        <div class="ex-score-banner" id="exScoreBanner">
          <div>
            <div class="score-num" id="exScoreNum">0 / 0</div>
            <div class="score-percent" id="exScorePercent">0&nbsp;%</div>
            <div class="score-percent" id="exScoreSaved" style="margin-top:6px"></div>
          </div>
        </div>

        <form id="exForm">
          <?php if (!empty($lektionUebungen['textverstaendnis']) && (($lektionUebungen['textverstaendnis']['position'] ?? 'anfang') === 'anfang')): ?>
            <?php renderTextverstaendnisSektion($lektionUebungen['textverstaendnis']); ?>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['multiple_choice'])): ?>
            <section class="ex-section" data-ex-type="multiple_choice" id="sec-mc" style="--sec-accent:#1E3A5F">
              <div class="ex-section-head">
                <span class="ex-section-icon">☰</span>
                <div>
                  <h2>Multiple Choice</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['multiple_choice']) ?> Fragen</span>
                </div>
              </div>
              <?php foreach ($lektionUebungen['multiple_choice'] as $i => $q): ?>
                <div class="ex-question" data-qkind="mc" data-qid="mc-<?= (int) $i ?>">
                  <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= htmlspecialchars($q['text'], ENT_QUOTES, 'UTF-8') ?></span></div>
                  <div class="ex-options">
                    <?php foreach ($q['options'] as $oi => $optionText): ?>
                      <label class="ex-option">
                        <input type="radio" name="mc-<?= (int) $i ?>" value="<?= (int) $oi ?>">
                        <span><?= htmlspecialchars($optionText, ENT_QUOTES, 'UTF-8') ?></span>
                      </label>
                    <?php endforeach; ?>
                  </div>
                  <div class="ex-feedback" hidden></div>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['richtig_falsch'])): ?>
            <section class="ex-section" data-ex-type="richtig_falsch" id="sec-rf" style="--sec-accent:#2E7D46">
              <div class="ex-section-head">
                <span class="ex-section-icon">✓</span>
                <div>
                  <h2>Richtig oder Falsch?</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['richtig_falsch']) ?> Aussagen</span>
                </div>
              </div>
              <?php foreach ($lektionUebungen['richtig_falsch'] as $i => $q): ?>
                <div class="ex-question" data-qkind="mc" data-qid="rf-<?= (int) $i ?>">
                  <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= htmlspecialchars($q['text'], ENT_QUOTES, 'UTF-8') ?></span></div>
                  <div class="ex-options">
                    <label class="ex-option">
                      <input type="radio" name="rf-<?= (int) $i ?>" value="0">
                      <span>Richtig</span>
                    </label>
                    <label class="ex-option">
                      <input type="radio" name="rf-<?= (int) $i ?>" value="1">
                      <span>Falsch</span>
                    </label>
                  </div>
                  <div class="ex-feedback" hidden></div>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['lueckentext'])): ?>
            <section class="ex-section" data-ex-type="lueckentext" id="sec-lt" style="--sec-accent:#B98900">
              <div class="ex-section-head">
                <span class="ex-section-icon">✎</span>
                <div>
                  <h2>Lückentext</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['lueckentext']) ?> Lücken</span>
                </div>
              </div>
              <p class="ex-section-hint">Ergänze die fehlenden Wörter.</p>
              <?php foreach ($lektionUebungen['lueckentext'] as $i => $q): ?>
                <div class="ex-question" data-qkind="fill" data-qid="lt-<?= (int) $i ?>">
                  <div class="ex-fill-line">
                    <span class="ex-qnum"><?= (int) ($i + 1) ?></span>
                    <?= htmlspecialchars($q['before'], ENT_QUOTES, 'UTF-8') ?>
                    <input type="text" data-qid="lt-<?= (int) $i ?>" autocomplete="off">
                    <?= htmlspecialchars($q['after'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div class="ex-feedback" hidden></div>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['zuordnung']['left'])): ?>
            <section class="ex-section" data-ex-type="zuordnung" id="sec-zu" style="--sec-accent:#0E7C86">
              <div class="ex-section-head">
                <span class="ex-section-icon">⇄</span>
                <div>
                  <h2>Zuordnung</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['zuordnung']['left']) ?> Paare</span>
                </div>
              </div>
              <p class="ex-section-hint"><?= htmlspecialchars($lektionUebungen['zuordnung']['hinweis'] ?? 'Ordne jedem Bundesland die richtige Hauptstadt zu.', ENT_QUOTES, 'UTF-8') ?></p>
              <div class="ex-question" data-qkind="match">
                <?php foreach ($lektionUebungen['zuordnung']['left'] as $i => $leftLabel): ?>
                  <div class="match-row" data-qid="z-<?= (int) $i ?>">
                    <span class="match-left"><?= htmlspecialchars($leftLabel, ENT_QUOTES, 'UTF-8') ?></span>
                    <select data-qid="z-<?= (int) $i ?>">
                      <option value="">— wählen —</option>
                    </select>
                  </div>
                <?php endforeach; ?>
                <div class="ex-feedback" hidden></div>
              </div>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['kurze_antwort'])): ?>
            <section class="ex-section" data-ex-type="kurze_antwort" id="sec-ka" style="--sec-accent:#B3492F">
              <div class="ex-section-head">
                <span class="ex-section-icon">💬</span>
                <div>
                  <h2>Kurze Antworten</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['kurze_antwort']) ?> Fragen</span>
                </div>
              </div>
              <?php foreach ($lektionUebungen['kurze_antwort'] as $i => $q): ?>
                <div class="ex-question ex-short-answer" data-qkind="short" data-qid="ka-<?= (int) $i ?>">
                  <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= htmlspecialchars($q['text'], ENT_QUOTES, 'UTF-8') ?></span></div>
                  <input type="text" data-qid="ka-<?= (int) $i ?>" autocomplete="off">
                  <div class="ex-feedback" hidden></div>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['satzbildung'])): ?>
            <section class="ex-section" data-ex-type="satzbildung" id="sec-sb" style="--sec-accent:#8E5DB3">
              <div class="ex-section-head">
                <span class="ex-section-icon">🧩</span>
                <div>
                  <h2>Satzbildung</h2>
                  <span class="ex-section-count"><?= count($lektionUebungen['satzbildung']) ?> Sätze</span>
                </div>
              </div>
              <p class="ex-section-hint">Klicke die Wörter in der richtigen Reihenfolge an, um den Satz zu bilden.</p>
              <?php foreach ($lektionUebungen['satzbildung'] as $i => $q): ?>
                <div class="ex-question ex-satzbau" data-qkind="satz" data-qid="sb-<?= (int) $i ?>">
                  <div class="ex-text"><span class="ex-qnum"><?= (int) ($i + 1) ?></span><span><?= htmlspecialchars($q['text'] ?? 'Bilde einen Satz.', ENT_QUOTES, 'UTF-8') ?></span></div>
                  <div class="satz-slot" data-qid="sb-<?= (int) $i ?>"></div>
                  <div class="satz-pool" data-qid="sb-<?= (int) $i ?>"></div>
                  <button type="button" class="satz-reset" data-qid="sb-<?= (int) $i ?>">Zurücksetzen</button>
                  <div class="ex-feedback" hidden></div>
                </div>
              <?php endforeach; ?>
            </section>
          <?php endif; ?>

          <?php if (!empty($lektionUebungen['textverstaendnis']) && (($lektionUebungen['textverstaendnis']['position'] ?? 'anfang') === 'ende')): ?>
            <?php renderTextverstaendnisSektion($lektionUebungen['textverstaendnis']); ?>
          <?php endif; ?>

          <div class="check-btn-row">
            <button type="button" class="check-btn" id="exCheckBtn">Übungen überprüfen</button>
            <p class="check-hinweis">Wichtig: Nur das <strong>erste</strong> Prüfen gibt Punkte. Danach siehst du die Lösungen und kannst weiter üben – aber ohne Punkte.</p>
          </div>
        </form>

        <?php if (!empty($lektionUebungen['schreibaufgabe'])): ?>
          <?php $essay = $lektionUebungen['schreibaufgabe']; ?>
          <section class="ex-section" data-ex-type="schreibaufgabe" id="sec-es" style="--sec-accent:#6B3FA0">
            <div class="ex-section-head">
              <span class="ex-section-icon">✍</span>
              <div>
                <h2>Schreibaufgabe</h2>
                <span class="ex-section-count">Freier Text</span>
              </div>
            </div>
            <div class="essay-card">
              <p class="ex-text"><?= htmlspecialchars($essay['prompt'], ENT_QUOTES, 'UTF-8') ?></p>
              <textarea id="essayText" placeholder="Schreibe hier deinen Text..."></textarea>
              <div class="essay-word-count"><span id="essayWordCount">0</span> Wörter (Ziel: <?= (int) $essay['minWords'] ?>–<?= (int) $essay['maxWords'] ?>)</div>
              <?php if (!empty($essay['pruefpunkte'])): ?>
                <div class="essay-auto">
                  <div class="essay-auto-titel">Automatische Prüfung – das muss in deinem Text sein:</div>
                  <ul class="essay-liste" id="essayListe">
                    <li><span class="essay-box">&#9744;</span> <?= (int) $essay['minWords'] ?>–<?= (int) $essay['maxWords'] ?> Wörter</li>
                    <?php foreach ($essay['pruefpunkte'] as $pp): ?>
                      <li><span class="essay-box">&#9744;</span> <?= htmlspecialchars((string) $pp['label'], ENT_QUOTES, 'UTF-8') ?></li>
                    <?php endforeach; ?>
                  </ul>
                  <div class="essay-punkte" id="essayPunkte">Deine Punkte hier: 0 / <?= (int) (count($essay['pruefpunkte']) + 1) ?></div>
                  <button type="button" class="essay-pruef-btn" id="essayPruefBtn">&#10003; Text prüfen</button>
                  <p class="essay-feedback" id="essayFeedback" hidden></p>
                  <?php if (!empty($essay['muster'])): ?>
                    <button type="button" class="essay-muster-btn" id="essayMusterBtn">Musterlösung ansehen – Achtung: danach keine Punkte für die Schreibaufgabe</button>
                    <div class="essay-muster" id="essayMuster" hidden>
                      <div class="essay-muster-titel">Musterlösung – vergleiche und verbessere deinen Text, dann prüfe noch einmal!</div>
                      <p><?= nl2br(htmlspecialchars((string) $essay['muster'], ENT_QUOTES, 'UTF-8')) ?></p>
                    </div>
                  <?php endif; ?>
                </div>
              <?php endif; ?>
              <p class="essay-note"></p>
            </div>
          </section>
        <?php endif; ?>

        <script>
        (function () {
          var DATA = <?= json_encode($lektionUebungen, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
          var THEMA   = <?= json_encode($themaKey, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>;
          var LEKTION = <?= (int) $lektion ?>;
          function normalize(value) {
            return String(value || '').trim().toLowerCase();
          }

          // --- Zuordnung: rechte Spalte mischen und Dropdowns befüllen ---
          if (DATA.zuordnung && DATA.zuordnung.left && DATA.zuordnung.left.length) {
            var rightOptions = DATA.zuordnung.right.slice();
            for (var i = rightOptions.length - 1; i > 0; i--) {
              var j = Math.floor(Math.random() * (i + 1));
              var tmp = rightOptions[i]; rightOptions[i] = rightOptions[j]; rightOptions[j] = tmp;
            }
            document.querySelectorAll('.match-row select').forEach(function (select) {
              rightOptions.forEach(function (optionText) {
                var opt = document.createElement('option');
                opt.value = optionText;
                opt.textContent = optionText;
                select.appendChild(opt);
              });
            });
          }

          // --- Satzbildung: Wörter mischen, Pool befüllen, Klick verschiebt zwischen Pool/Slot ---
          (DATA.satzbildung || []).forEach(function (q, i) {
            var qid = 'sb-' + i;
            var pool = document.querySelector('.satz-pool[data-qid="' + qid + '"]');
            var slot = document.querySelector('.satz-slot[data-qid="' + qid + '"]');
            if (!pool || !slot) return;

            var words = q.loesung.slice();
            for (var w = words.length - 1; w > 0; w--) {
              var w2 = Math.floor(Math.random() * (w + 1));
              var tmp = words[w]; words[w] = words[w2]; words[w2] = tmp;
            }

            words.forEach(function (word) {
              var chip = document.createElement('button');
              chip.type = 'button';
              chip.className = 'wort-chip';
              chip.textContent = word;
              chip.addEventListener('click', function () {
                if (chip.parentElement === pool) { slot.appendChild(chip); }
                else { pool.appendChild(chip); }
                updateProgress();
              });
              pool.appendChild(chip);
            });

            var resetBtn = document.querySelector('.satz-reset[data-qid="' + qid + '"]');
            if (resetBtn) {
              resetBtn.addEventListener('click', function () {
                while (slot.firstChild) { pool.appendChild(slot.firstChild); }
                slot.classList.remove('correct', 'incorrect');
                var fb = slot.closest('.ex-question').querySelector('.ex-feedback');
                if (fb) fb.hidden = true;
                updateProgress();
              });
            }
          });

          // --- Live-Fortschritt: wie viele der (bewerteten) Aufgaben sind schon beantwortet? ---
          var progressLabel = document.getElementById('exProgressLabel');
          var progressFill  = document.getElementById('exProgressFill');
          var progressTotal =
            (DATA.multiple_choice ? DATA.multiple_choice.length : 0) +
            (DATA.richtig_falsch ? DATA.richtig_falsch.length : 0) +
            (DATA.lueckentext ? DATA.lueckentext.length : 0) +
            (DATA.zuordnung && DATA.zuordnung.left ? DATA.zuordnung.left.length : 0) +
            (DATA.kurze_antwort ? DATA.kurze_antwort.length : 0) +
            (DATA.satzbildung ? DATA.satzbildung.length : 0) +
            (DATA.textverstaendnis ? ((DATA.textverstaendnis.rf || []).length + (DATA.textverstaendnis.fragen || []).length) : 0);

          function updateProgress() {
            var answered = 0;
            (DATA.multiple_choice || []).forEach(function (q, i) {
              if (document.querySelector('input[name="mc-' + i + '"]:checked')) answered++;
            });
            (DATA.richtig_falsch || []).forEach(function (q, i) {
              if (document.querySelector('input[name="rf-' + i + '"]:checked')) answered++;
            });
            (DATA.lueckentext || []).forEach(function (q, i) {
              var input = document.querySelector('input[data-qid="lt-' + i + '"]');
              if (input && input.value.trim() !== '') answered++;
            });
            if (DATA.zuordnung && DATA.zuordnung.left) {
              DATA.zuordnung.left.forEach(function (leftLabel, i) {
                var select = document.querySelector('select[data-qid="z-' + i + '"]');
                if (select && select.value !== '') answered++;
              });
            }
            (DATA.kurze_antwort || []).forEach(function (q, i) {
              var input = document.querySelector('input[data-qid="ka-' + i + '"]');
              if (input && input.value.trim() !== '') answered++;
            });
            (DATA.satzbildung || []).forEach(function (q, i) {
              var slot = document.querySelector('.satz-slot[data-qid="sb-' + i + '"]');
              if (slot && slot.children.length === q.loesung.length) answered++;
            });
            if (DATA.textverstaendnis) {
              (DATA.textverstaendnis.rf || []).forEach(function (q, i) {
                if (document.querySelector('input[name="tvrf-' + i + '"]:checked')) answered++;
              });
              (DATA.textverstaendnis.fragen || []).forEach(function (q, i) {
                var input = document.querySelector('input[data-qid="tvf-' + i + '"]');
                if (input && input.value.trim() !== '') answered++;
              });
            }

            if (progressLabel) progressLabel.textContent = answered + ' von ' + progressTotal + ' Aufgaben beantwortet';
            if (progressFill) progressFill.style.width = (progressTotal > 0 ? Math.round((answered / progressTotal) * 100) : 0) + '%';
          }

          document.querySelectorAll('#exForm input[type="radio"], #exForm input[type="text"]').forEach(function (el) {
            el.addEventListener('change', updateProgress);
            el.addEventListener('input', updateProgress);
          });
          document.querySelectorAll('#exForm select').forEach(function (el) {
            el.addEventListener('change', updateProgress);
          });
          // Zuordnung-Dropdowns werden erst oben befüllt — nach dem nächsten Tick beobachten.
          setTimeout(function () {
            document.querySelectorAll('.match-row select').forEach(function (el) {
              el.addEventListener('change', updateProgress);
            });
          }, 0);
          updateProgress();

          // --- Wörter zählen für die Schreibaufgabe (rein informativ, keine Bewertung) ---
          var essayText = document.getElementById('essayText');
          var essayWordCount = document.getElementById('essayWordCount');
          if (essayText) {
            essayText.addEventListener('input', function () {
              var words = essayText.value.trim().length ? essayText.value.trim().split(/\s+/) : [];
              essayWordCount.textContent = String(words.length);
            });
          }

          // --- Schreibaufgabe: automatische Pruefung (Checkliste + Punkte) ---
          // Live beim Tippen: erfuellte Punkte werden gruen. Nach dem Pruefen
          // erscheint die Musterloesung; verbessern + erneut pruefen gibt die
          // restlichen Punkte (der beste Stand wird gespeichert).
          function essayFold(s) {
            return String(s || '').toLowerCase()
              .replace(/ä/g, 'a').replace(/ö/g, 'o').replace(/ü/g, 'u').replace(/ß/g, 'ss');
          }
          function essayWertung() {
            var cfg = DATA.schreibaufgabe;
            if (!cfg || !cfg.pruefpunkte || !essayText) return null;
            var text = ' ' + essayFold(essayText.value).replace(/\s+/g, ' ') + ' ';
            var words = essayText.value.trim().length ? essayText.value.trim().split(/\s+/) : [];
            var items = [];
            var woerterOk = words.length >= (cfg.minWords || 0) && words.length <= (cfg.maxWords || 100000);
            items.push(woerterOk);
            var punkte = woerterOk ? 1 : 0;
            cfg.pruefpunkte.forEach(function (pp) {
              var ok = false;
              if (pp.saetze) {
                ok = (essayText.value.match(/[.!?]/g) || []).length >= pp.saetze;
              } else {
                var distinct = 0, treffer = 0;
                (pp.any || []).forEach(function (alt) {
                  var count = text.split(essayFold(alt)).length - 1;
                  if (count > 0) distinct++;
                  treffer += count;
                });
                ok = pp.treffer ? (treffer >= pp.treffer) : (distinct >= (pp.anzahl || 1));
              }
              items.push(ok);
              if (ok) punkte++;
            });
            return { punkte: punkte, max: items.length, items: items };
          }
          function essayAnzeigen() {
            var w = essayWertung();
            if (!w) return;
            document.querySelectorAll('#essayListe li').forEach(function (li, i) {
              var ok = !!w.items[i];
              li.classList.toggle('ok', ok);
              var box = li.querySelector('.essay-box');
              if (box) box.textContent = ok ? '☑' : '☐';
            });
            var pEl = document.getElementById('essayPunkte');
            if (pEl) pEl.textContent = 'Deine Punkte hier: ' + w.punkte + ' / ' + w.max;
          }
          var essayGeprueft = false;
          // Punkte-Regel: Nur das ERSTE Pruefen zaehlt. Danach sind die
          // Loesungen sichtbar – weiter ueben ist erlaubt, aber ohne Punkte.
          var punkteGezählt = false;
          var ersterScore = 0;
          var ersterTotal = 0;
          var musterVorherGesehen = false;
          if (essayText && DATA.schreibaufgabe && DATA.schreibaufgabe.pruefpunkte) {
            essayText.addEventListener('input', essayAnzeigen);
            essayAnzeigen();
          }
          var essayPruefBtn = document.getElementById('essayPruefBtn');
          if (essayPruefBtn) {
            essayPruefBtn.addEventListener('click', function () {
              essayGeprueft = true;
              essayAnzeigen();
              var w = essayWertung();
              var fb = document.getElementById('essayFeedback');
              if (fb && w) {
                fb.hidden = false;
                if (punkteGezählt) {
                  fb.textContent = 'Übungsmodus: Deine Punkte wurden schon gezählt. Du kannst weiter üben, aber ohne Punkte.';
                } else if (w.punkte >= w.max) {
                  fb.textContent = 'Alles erfüllt – starke Arbeit! Diese Punkte zählen beim ersten „Übungen überprüfen“ unten mit.';
                } else {
                  fb.textContent = 'Du hast ' + w.punkte + ' von ' + w.max + ' Punkten in der Checkliste. Verbessere deinen Text und klicke dann unten auf „Übungen überprüfen“ – nur das erste Prüfen gibt Punkte.';
                }
              }
            });
          }
          // Musterloesung nur ueber den eigenen Button – wer sie VOR dem
          // ersten Pruefen ansieht, bekommt fuer die Schreibaufgabe keine Punkte.
          var essayMusterBtn = document.getElementById('essayMusterBtn');
          if (essayMusterBtn) {
            essayMusterBtn.addEventListener('click', function () {
              if (!punkteGezählt) musterVorherGesehen = true;
              var m = document.getElementById('essayMuster');
              if (m) m.hidden = false;
              essayMusterBtn.hidden = true;
            });
          }

          // --- Überprüfen ---
          var checkBtn = document.getElementById('exCheckBtn');
          checkBtn.addEventListener('click', function () {
            var total = 0;
            var correctCount = 0;

            // Multiple Choice
            (DATA.multiple_choice || []).forEach(function (q, i) {
              total++;
              var qid = 'mc-' + i;
              var selected = document.querySelector('input[name="' + qid + '"]:checked');
              var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
              var isCorrect = !!selected && parseInt(selected.value, 10) === q.correctIndex;
              if (isCorrect) correctCount++;
              questionEl.querySelectorAll('.ex-option').forEach(function (optionEl, oi) {
                optionEl.classList.remove('correct', 'incorrect');
                if (oi === q.correctIndex) optionEl.classList.add('correct');
                else if (selected && parseInt(selected.value, 10) === oi) optionEl.classList.add('incorrect');
              });
              var fb = questionEl.querySelector('.ex-feedback');
              fb.hidden = false;
              if (!selected) {
                fb.textContent = 'Keine Antwort ausgewählt. Richtige Antwort: ' + q.options[q.correctIndex];
                fb.className = 'ex-feedback bad';
              } else if (isCorrect) {
                fb.textContent = 'Richtig!';
                fb.className = 'ex-feedback ok';
              } else {
                fb.textContent = 'Leider falsch. Richtige Antwort: ' + q.options[q.correctIndex];
                fb.className = 'ex-feedback bad';
              }
            });

            // Richtig / Falsch
            (DATA.richtig_falsch || []).forEach(function (q, i) {
              total++;
              var qid = 'rf-' + i;
              var correctIndex = q.correct ? 0 : 1;
              var selected = document.querySelector('input[name="' + qid + '"]:checked');
              var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
              var isCorrect = !!selected && parseInt(selected.value, 10) === correctIndex;
              if (isCorrect) correctCount++;
              questionEl.querySelectorAll('.ex-option').forEach(function (optionEl, oi) {
                optionEl.classList.remove('correct', 'incorrect');
                if (oi === correctIndex) optionEl.classList.add('correct');
                else if (selected && parseInt(selected.value, 10) === oi) optionEl.classList.add('incorrect');
              });
              var fb = questionEl.querySelector('.ex-feedback');
              fb.hidden = false;
              var correctLabel = q.correct ? 'Richtig' : 'Falsch';
              if (!selected) {
                fb.textContent = 'Keine Antwort ausgewählt. Richtige Antwort: ' + correctLabel;
                fb.className = 'ex-feedback bad';
              } else if (isCorrect) {
                fb.textContent = 'Richtig!';
                fb.className = 'ex-feedback ok';
              } else {
                fb.textContent = 'Leider falsch. Richtige Antwort: ' + correctLabel;
                fb.className = 'ex-feedback bad';
              }
            });

            // Lückentext
            (DATA.lueckentext || []).forEach(function (q, i) {
              total++;
              var qid = 'lt-' + i;
              var input = document.querySelector('input[data-qid="' + qid + '"]');
              var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
              var value = normalize(input.value);
              var isCorrect = q.accepted.some(function (acc) { return normalize(acc) === value; });
              if (isCorrect) correctCount++;
              input.classList.remove('correct', 'incorrect');
              input.classList.add(isCorrect ? 'correct' : 'incorrect');
              var fb = questionEl.querySelector('.ex-feedback');
              fb.hidden = false;
              if (isCorrect) {
                fb.textContent = 'Richtig!';
                fb.className = 'ex-feedback ok';
              } else {
                fb.textContent = 'Leider falsch. Richtige Antwort: ' + q.accepted[0];
                fb.className = 'ex-feedback bad';
              }
            });

            // Zuordnung
            if (DATA.zuordnung && DATA.zuordnung.left && DATA.zuordnung.left.length) {
              DATA.zuordnung.left.forEach(function (leftLabel, i) {
                total++;
                var qid = 'z-' + i;
                var select = document.querySelector('select[data-qid="' + qid + '"]');
                var rowEl = document.querySelector('.match-row[data-qid="' + qid + '"]');
                var correctValue = DATA.zuordnung.right[i];
                var isCorrect = select.value !== '' && select.value === correctValue;
                if (isCorrect) correctCount++;
                select.classList.remove('correct', 'incorrect');
                select.classList.add(isCorrect ? 'correct' : 'incorrect');
                if (!isCorrect) {
                  var hint = rowEl.querySelector('.match-hint');
                  if (!hint) {
                    hint = document.createElement('span');
                    hint.className = 'match-hint ex-feedback bad';
                    hint.style.marginLeft = '10px';
                    rowEl.appendChild(hint);
                  }
                  hint.textContent = 'Richtig: ' + correctValue;
                }
              });
              var matchFeedback = document.querySelector('.ex-question[data-qkind="match"] > .ex-feedback');
              if (matchFeedback) matchFeedback.hidden = true;
            }

            // Kurze Antworten
            (DATA.kurze_antwort || []).forEach(function (q, i) {
              total++;
              var qid = 'ka-' + i;
              var input = document.querySelector('input[data-qid="' + qid + '"]');
              var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
              var value = normalize(input.value);
              var isCorrect = q.accepted.some(function (acc) { return value.indexOf(normalize(acc)) !== -1; });
              if (isCorrect) correctCount++;
              input.classList.remove('correct', 'incorrect');
              input.classList.add(isCorrect ? 'correct' : 'incorrect');
              var fb = questionEl.querySelector('.ex-feedback');
              fb.hidden = false;
              if (isCorrect) {
                fb.textContent = 'Richtig!';
                fb.className = 'ex-feedback ok';
              } else {
                fb.textContent = 'Leider falsch. Mögliche Antwort: ' + q.accepted[0];
                fb.className = 'ex-feedback bad';
              }
            });

            // Textverstaendnis: Richtig/Falsch + Zitat
            if (DATA.textverstaendnis) {
              (DATA.textverstaendnis.rf || []).forEach(function (q, i) {
                total++;
                var qid = 'tvrf-' + i;
                var correctIndex = q.correct ? 0 : 1;
                var selected = document.querySelector('input[name="' + qid + '"]:checked');
                var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
                var quoteInput = document.querySelector('input[data-qid="tvz-' + i + '"]');
                var rfOk = !!selected && parseInt(selected.value, 10) === correctIndex;
                var quoteVal = quoteInput ? normalize(quoteInput.value) : '';
                var zitatOk = quoteVal !== '' && quoteVal.indexOf(normalize(q.kern)) !== -1;
                var isCorrect = rfOk && zitatOk;
                if (isCorrect) correctCount++;
                questionEl.querySelectorAll('.ex-option').forEach(function (optionEl, oi) {
                  optionEl.classList.remove('correct', 'incorrect');
                  if (oi === correctIndex) optionEl.classList.add('correct');
                  else if (selected && parseInt(selected.value, 10) === oi) optionEl.classList.add('incorrect');
                });
                if (quoteInput) {
                  quoteInput.classList.remove('correct', 'incorrect');
                  quoteInput.classList.add(zitatOk ? 'correct' : 'incorrect');
                }
                var fb = questionEl.querySelector('.ex-feedback');
                fb.hidden = false;
                var correctLabel = q.correct ? 'Richtig' : 'Falsch';
                if (!selected) {
                  fb.textContent = 'Keine Antwort ausgewählt. Richtige Antwort: ' + correctLabel + '. Zitat: „' + q.zitat + '"';
                  fb.className = 'ex-feedback bad';
                } else if (!rfOk) {
                  fb.textContent = 'Leider falsch. Richtige Antwort: ' + correctLabel + '. Zitat aus dem Text: „' + q.zitat + '"';
                  fb.className = 'ex-feedback bad';
                } else if (!zitatOk) {
                  fb.textContent = 'Richtig/Falsch stimmt – aber dein Zitat passt nicht. Gesuchtes Zitat: „' + q.zitat + '"';
                  fb.className = 'ex-feedback bad';
                } else {
                  fb.textContent = 'Richtig – mit passendem Zitat!';
                  fb.className = 'ex-feedback ok';
                }
              });

              // Textverstaendnis: Fragen zum Text
              (DATA.textverstaendnis.fragen || []).forEach(function (q, i) {
                total++;
                var qid = 'tvf-' + i;
                var input = document.querySelector('input[data-qid="' + qid + '"]');
                var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
                var value = normalize(input.value);
                var isCorrect = q.accepted.some(function (acc) { return value.indexOf(normalize(acc)) !== -1; });
                if (isCorrect) correctCount++;
                input.classList.remove('correct', 'incorrect');
                input.classList.add(isCorrect ? 'correct' : 'incorrect');
                var fb = questionEl.querySelector('.ex-feedback');
                fb.hidden = false;
                if (isCorrect) {
                  fb.textContent = 'Richtig!';
                  fb.className = 'ex-feedback ok';
                } else {
                  fb.textContent = 'Leider falsch. Mögliche Antwort: ' + q.accepted[0];
                  fb.className = 'ex-feedback bad';
                }
              });
            }

            // Satzbildung
            (DATA.satzbildung || []).forEach(function (q, i) {
              total++;
              var qid = 'sb-' + i;
              var slot = document.querySelector('.satz-slot[data-qid="' + qid + '"]');
              var questionEl = document.querySelector('.ex-question[data-qid="' + qid + '"]');
              var current = Array.prototype.map.call(slot.children, function (el) { return el.textContent; });
              var isCorrect = current.length === q.loesung.length && current.every(function (w, idx) { return w === q.loesung[idx]; });
              if (isCorrect) correctCount++;
              slot.classList.remove('correct', 'incorrect');
              slot.classList.add(isCorrect ? 'correct' : 'incorrect');
              var fb = questionEl.querySelector('.ex-feedback');
              fb.hidden = false;
              if (isCorrect) {
                fb.textContent = 'Richtig!';
                fb.className = 'ex-feedback ok';
              } else {
                fb.textContent = 'Leider falsch. Richtiger Satz: ' + q.loesung.join(' ');
                fb.className = 'ex-feedback bad';
              }
            });

            // Schreibaufgabe: Punkte aus der automatischen Pruefung dazuzaehlen
            var essayW = (typeof essayWertung === 'function') ? essayWertung() : null;
            if (essayW) {
              total += essayW.max;
              correctCount += essayW.punkte;
              essayGeprueft = true;
              essayAnzeigen();
              var essayMusterEl = document.getElementById('essayMuster');
              if (essayMusterEl) essayMusterEl.hidden = false;
              var essayMusterBtnEl = document.getElementById('essayMusterBtn');
              if (essayMusterBtnEl) essayMusterBtnEl.hidden = true;
            }

            var banner = document.getElementById('exScoreBanner');
            var savedEl = document.getElementById('exScoreSaved');
            if (!punkteGezählt) {
              // ERSTES Pruefen: nur dieses zaehlt Punkte und wird gespeichert.
              var zaehlScore = correctCount;
              var essayHinweis = '';
              if (musterVorherGesehen && essayW) {
                zaehlScore -= essayW.punkte;
                if (zaehlScore < 0) zaehlScore = 0;
                essayHinweis = ' (Schreibaufgabe ohne Punkte – die Musterlösung wurde vorher angesehen.)';
              }
              punkteGezählt = true;
              ersterScore = zaehlScore;
              ersterTotal = total;
              document.getElementById('exScoreNum').textContent = zaehlScore + ' / ' + total;
              document.getElementById('exScorePercent').textContent = (total > 0 ? Math.round((zaehlScore / total) * 100) : 0) + '\u00A0%';
              banner.classList.add('visible');
              banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
              fetch('save-score.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                credentials: 'same-origin',
                body: JSON.stringify({ thema: THEMA, lektion: LEKTION, score: zaehlScore })
              })
                .then(function (r) { return r.json(); })
                .then(function (res) {
                  if (!res || !res.ok) { savedEl.textContent = ''; return; }
                  savedEl.textContent = (res.isRecord
                    ? '⭐ Gespeichert: ' + res.best + ' Punkte in dieser Lektion · Gesamt: ' + res.total + ' Punkte'
                    : 'Dein Rekord: ' + res.best + ' / ' + res.max + ' · Gesamt: ' + res.total + ' Punkte') + essayHinweis;
                })
                .catch(function () { savedEl.textContent = ''; });
            } else {
              // Weitere Runden: nur Ueben, keine Punkte (Loesungen sind sichtbar).
              document.getElementById('exScoreNum').textContent = ersterScore + ' / ' + ersterTotal;
              document.getElementById('exScorePercent').textContent = (ersterTotal > 0 ? Math.round((ersterScore / ersterTotal) * 100) : 0) + '\u00A0%';
              banner.classList.add('visible');
              banner.scrollIntoView({ behavior: 'smooth', block: 'start' });
              savedEl.textContent = 'Übungsmodus: Diese Runde hättest du ' + correctCount + ' / ' + total + ' – gezählt werden nur die Punkte vom ersten Prüfen (' + ersterScore + ' / ' + ersterTotal + ').';
            }
          });
        })();
        </script>

      <?php endif; ?>

    <?php else: ?>
      <span class="demo-badge">Struktur-Vorschau</span>
      <div class="eyebrow">Beispiel — kein echter Lehrinhalt</div>
      <h1>So wird eine Online-Übung aussehen</h1>
      <p class="sub">Diese Ansicht zeigt nur die geplante Architektur (Fortschritt, Fragen, Auswahl, Korrektur, Ergebnis) anhand von drei Platzhalter-Fragen. Es sind keine echten Bac-Inhalte.</p>

      <div id="quizApp">
        <div id="quizRunning">
          <div class="progress-head">
            <span class="progress-label" id="progressLabel">Frage 1 von 3</span>
          </div>
          <div class="progress-track"><div class="progress-fill" id="progressFill" style="width:33%"></div></div>

          <div class="question-card">
            <div class="question-type-tag" id="typeTag">Multiple Choice</div>
            <div class="question-text" id="questionText">[Platzhalter-Frage 1]</div>
            <div class="options" id="optionsList"></div>

            <div class="nav-row">
              <button type="button" class="btn" id="prevBtn" disabled>Zurück</button>
              <button type="button" class="btn primary" id="nextBtn" disabled>Weiter</button>
            </div>
          </div>
        </div>

        <div id="quizResult" hidden>
          <div class="result-card">
            <div class="result-score" id="scoreText">0 / 3</div>
            <div class="result-percent" id="scorePercent">0 %</div>

            <div class="review-list" id="reviewList"></div>
          </div>
        </div>
      </div>

      <script>
      (function () {
        // Rein strukturelle Demo-Daten — kein echter Lehrinhalt, nur zum
        // Testen des Frage-für-Frage-Ablaufs (Auswahl → Weiter → Prüfen → Ergebnis).
        var questions = [
          {
            type: 'Multiple Choice',
            text: '[Platzhalter-Frage 1]',
            options: ['[Antwort A]', '[Antwort B]', '[Antwort C]', '[Antwort D]'],
            correctIndex: 0
          },
          {
            type: 'Multiple Choice',
            text: '[Platzhalter-Frage 2]',
            options: ['[Antwort A]', '[Antwort B]', '[Antwort C]', '[Antwort D]'],
            correctIndex: 2
          },
          {
            type: 'Multiple Choice',
            text: '[Platzhalter-Frage 3]',
            options: ['[Antwort A]', '[Antwort B]', '[Antwort C]', '[Antwort D]'],
            correctIndex: 1
          }
        ];

        var current = 0;
        var answers = new Array(questions.length).fill(null);

        var progressLabel = document.getElementById('progressLabel');
        var progressFill  = document.getElementById('progressFill');
        var typeTag       = document.getElementById('typeTag');
        var questionText  = document.getElementById('questionText');
        var optionsList   = document.getElementById('optionsList');
        var prevBtn       = document.getElementById('prevBtn');
        var nextBtn       = document.getElementById('nextBtn');
        var quizRunning   = document.getElementById('quizRunning');
        var quizResult    = document.getElementById('quizResult');

        function renderQuestion() {
          var q = questions[current];
          progressLabel.textContent = 'Frage ' + (current + 1) + ' von ' + questions.length;
          progressFill.style.width = Math.round(((current + 1) / questions.length) * 100) + '%';
          typeTag.textContent = q.type;
          questionText.textContent = q.text;

          optionsList.innerHTML = '';
          q.options.forEach(function (optionText, index) {
            var label = document.createElement('label');
            label.className = 'option' + (answers[current] === index ? ' selected' : '');

            var input = document.createElement('input');
            input.type = 'radio';
            input.name = 'q' + current;
            input.checked = answers[current] === index;
            input.addEventListener('change', function () {
              answers[current] = index;
              renderQuestion();
            });

            var span = document.createElement('span');
            span.textContent = optionText;

            label.appendChild(input);
            label.appendChild(span);
            optionsList.appendChild(label);
          });

          prevBtn.disabled = current === 0;
          nextBtn.disabled = answers[current] === null;
          nextBtn.textContent = current === questions.length - 1 ? 'Antworten überprüfen' : 'Weiter';
        }

        function renderResult() {
          var correctCount = 0;
          var reviewList = document.getElementById('reviewList');
          reviewList.innerHTML = '';

          questions.forEach(function (q, index) {
            var isCorrect = answers[index] === q.correctIndex;
            if (isCorrect) correctCount++;

            var item = document.createElement('div');
            item.className = 'review-item' + (isCorrect ? ' ok' : '');

            var qLine = document.createElement('div');
            qLine.className = 'q';
            qLine.textContent = 'Frage ' + (index + 1) + ': ' + q.text;
            item.appendChild(qLine);

            var yourAnswer = document.createElement('div');
            yourAnswer.className = 'your-answer';
            yourAnswer.textContent = (isCorrect ? '✓ ' : '❌ ') + 'Deine Antwort: ' + q.options[answers[index]];
            item.appendChild(yourAnswer);

            if (!isCorrect) {
              var correctAnswer = document.createElement('div');
              correctAnswer.className = 'correct-answer';
              correctAnswer.textContent = '✓ Richtige Antwort: ' + q.options[q.correctIndex];
              item.appendChild(correctAnswer);
            }

            reviewList.appendChild(item);
          });

          document.getElementById('scoreText').textContent = correctCount + ' / ' + questions.length;
          document.getElementById('scorePercent').textContent = Math.round((correctCount / questions.length) * 100) + ' %';

          quizRunning.hidden = true;
          quizResult.hidden = false;
        }

        prevBtn.addEventListener('click', function () {
          if (current > 0) { current--; renderQuestion(); }
        });

        nextBtn.addEventListener('click', function () {
          if (current < questions.length - 1) {
            current++;
            renderQuestion();
          } else {
            renderResult();
          }
        });

        renderQuestion();
      })();
      </script>
    <?php endif; ?>

    <div class="phase-note">
      <b>Hinweis:</b>
    </div>
  </main>
</body>
</html>
