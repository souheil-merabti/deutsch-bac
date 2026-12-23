<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';

requireAuth('/login.php');

$user = currentUser();
$currentLang = currentLanguage(); // 'de' oder 'ar', aus der PHP-Session (config/language.php)

/**
 * Slug für die Menü-Hervorhebung. Bewusst KEIN eigener nav-config.php-
 * Eintrag: diese Seite ist der Einstieg, den die Karte "Übungen nach
 * Themen" auf uebungen.php öffnet, nicht ein eigener Hauptmenüpunkt.
 * Im Menü bleibt daher "Übungen" (uebungen.php) aktiv markiert.
 */
$activePage = 'uebungen';

/**
 * Lehrplan-Struktur (Teil → Thema → Lektionsnummern) aus der zentralen
 * Quelle — identisch zu der, die video-erklaerung.php verwendet. Es wird
 * hier nichts Neues erfunden oder umbenannt. Enthält jetzt auch 'label_ar'
 * / 'title_ar' (additiv, siehe lehrplan-config.php).
 */
$lehrplan = require __DIR__ . '/lehrplan-config.php';
$teile    = $lehrplan['teile'];

/**
 * Übersetzungen für den von dieser Seite selbst gerenderten Text.
 * Gleiches Muster wie in uebungen.php ($pageStrings/$tt). Die Teil-Labels
 * und Thema-Titel kommen direkt aus $teile (siehe oben), nicht von hier.
 */
$pageStrings = [
    'de' => [
        'pageTitle'    => 'Übungen nach Themen — Deutsch Bac',
        'backLink'     => 'Zurück zu Übungen',
        'eyebrow'      => '3. Klasse',
        'heading'      => 'Übungen nach Themen',
        'sub'          => 'Wähle ein Thema, um die zugehörigen Lektionen zu sehen.',
        'themenWord'   => 'Themen',
        'lessonSing'   => 'Lektion',
        'lessonPlural' => 'Lektionen',
        'lessonLabel'  => 'Lektion',
        'exercises'    => 'Übungen',
        'emptyNote'    => 'Noch keine Übungen verfügbar.',
        'startLabel'   => 'Übungen starten',
        'phaseNote'    => 'Punkte zählen beim ersten Prüfen pro Besuch. Wiederholen ist Üben ohne neue Punkte.',
        'previewLink'  => '',
    ],
    'ar' => [
        'pageTitle'    => 'تمارين حسب المواضيع — Deutsch Bac',
        'backLink'     => 'العودة إلى التمارين',
        'eyebrow'      => 'السنة الثالثة ثانوي',
        'heading'      => 'تمارين حسب المواضيع',
        'sub'          => 'اختر موضوعًا لعرض الدروس المرتبطة به. سيتم إضافة إمكانية حل التمارين مباشرة عبر الإنترنت درسًا بعد درس، اعتمادًا على البرنامج الرسمي للسنة الثالثة ثانوي، شعبة اللغات الأجنبية – ألمانية.',
        'themenWord'   => 'مواضيع',
        'lessonSing'   => 'درس',
        'lessonPlural' => 'دروس',
        'lessonLabel'  => 'الدرس',
        'exercises'    => 'التمارين',
        'emptyNote'    => 'لا توجد تمارين متاحة بعد.',
        'startLabel'   => 'بدء التمارين',
        'phaseNote'    => 'النقاط تُحسب في أول تصحيح في كل زيارة. التكرار للتدرب دون نقاط جديدة.',
        'previewLink'  => '  ',
    ],
];
$tt = $pageStrings[$currentLang] ?? $pageStrings['de'];

/**
 * Übungszähler pro Lektion — PHASE 2: für Lektion 1 existiert jetzt eine
 * echte Datenquelle (uebungen-lektion-config.php, siehe dort). Für jede
 * andere Lektionsnummer bleibt es unverändert bei 0 (kein Eintrag in
 * der Konfigurationsdatei), damit sich am Verhalten für alle übrigen
 * Lektionen nichts ändert.
 *
 * Gezählt werden alle automatisch überprüfbaren Aufgaben (Multiple
 * Choice, Richtig/Falsch, Lückentext, Zuordnung, Kurze Antworten) plus
 * die Schreibaufgabe, falls vorhanden — reine Anzeige-Information für
 * die Kartenübersicht, keine Bewertungslogik.
 */
$uebungenConfig = require __DIR__ . '/uebungen-lektion-config.php';

function exerciseCountForLesson(int $lessonNumber): int
{
    global $uebungenConfig;

    $lektionUebungen = $uebungenConfig[$lessonNumber] ?? null;
    if ($lektionUebungen === null) {
        return 0;
    }

    $count = 0;
    $count += count($lektionUebungen['multiple_choice'] ?? []);
    $count += count($lektionUebungen['richtig_falsch'] ?? []);
    $count += count($lektionUebungen['lueckentext'] ?? []);
    if (!empty($lektionUebungen['zuordnung']['left'])) {
        $count += count($lektionUebungen['zuordnung']['left']);
    }
    $count += count($lektionUebungen['kurze_antwort'] ?? []);
    $count += count($lektionUebungen['satzbildung'] ?? []);
    if (!empty($lektionUebungen['schreibaufgabe'])) {
        $count += 1;
    }

    return $count;
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8') ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($tt['pageTitle'], ENT_QUOTES, 'UTF-8') ?></title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }

.wrap{ max-width:960px; margin:0 auto; padding:40px 24px 64px; }

.page-head{ margin-bottom:8px; }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
.back-link{ display:inline-block; margin-bottom:14px; font-size:13px; font-weight:600; color:var(--ink-soft); text-decoration:none; }
.back-link:hover{ color:var(--prussian); }
h1{ font-size:26px; line-height:1.25; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; max-width:640px; }

@media (max-width:600px){
  .wrap{ padding:28px 16px 48px; }
}

/* --- Teil-Sektionen (gleiches Muster wie video-erklaerung.php) --- */
.teil-section{ margin-top:32px; }
.teil-section:first-of-type{ margin-top:28px; }

.teil-heading{ display:flex; align-items:baseline; gap:10px; margin-bottom:14px; }
.teil-heading .teil-label{
  font-size:12px; font-weight:700; letter-spacing:.05em; text-transform:uppercase;
  color:var(--white); background:var(--prussian); border-radius:999px; padding:5px 12px;
}
.teil-heading .teil-count{ font-size:13px; color:var(--ink-soft); }

.thema-list{ display:flex; flex-direction:column; gap:12px; }

.thema-card{ background:var(--white); border:1px solid var(--line); border-radius:16px; overflow:hidden; }

.thema-trigger{
  width:100%; display:flex; align-items:center; justify-content:space-between; gap:12px;
  padding:18px 20px; background:transparent; border:none; cursor:pointer; text-align:left; font-family:inherit;
}
.thema-heading{ display:flex; flex-direction:column; gap:4px; }
.thema-title{ font-size:15.5px; font-weight:700; color:var(--ink); }
.thema-meta{ font-size:13px; color:var(--ink-soft); }
.thema-meta .lesson-range{ color:var(--prussian); font-weight:600; }

.thema-chevron{
  flex:0 0 auto; width:28px; height:28px; display:flex; align-items:center; justify-content:center;
  border-radius:50%; background:rgba(30,58,95,0.06); color:var(--prussian); font-size:14px;
  transition:transform .18s ease;
}
.thema-card.open .thema-chevron{ transform:rotate(90deg); }

.thema-panel{ display:none; padding:0 20px 20px; }
.thema-card.open .thema-panel{ display:block; }

/* --- Lektionskarten (angelehnt an das Beispiel in der Aufgabenstellung) --- */
.lesson-grid{ display:flex; flex-direction:column; gap:10px; }

.lesson-card{
  display:flex; align-items:center; gap:14px; padding:14px 16px;
  border:1px solid var(--line); border-radius:12px; background:var(--paper);
}
.lesson-card .icon{
  flex:0 0 auto; width:38px; height:38px; border-radius:10px;
  background:rgba(30,58,95,0.08); color:var(--prussian);
  display:flex; align-items:center; justify-content:center; font-size:14px; font-weight:700;
}
.lesson-card .lesson-info{ display:flex; flex-direction:column; gap:2px; flex:1; min-width:0; }
.lesson-card .lesson-title{ font-size:13.5px; font-weight:600; color:var(--ink); }
.lesson-card .lesson-count{ font-size:12.5px; color:var(--ink-soft); }
.lesson-card .lesson-empty-note{ font-size:11.5px; color:var(--ink-soft); font-style:italic; }

.lesson-card .start-btn{
  flex:0 0 auto; display:inline-flex; align-items:center; justify-content:center;
  padding:8px 14px; border-radius:9px; font-size:12.5px; font-weight:600; white-space:nowrap;
  text-decoration:none; border:1px solid var(--line); background:var(--white); color:var(--ink-soft);
  opacity:0.6; cursor:not-allowed;
}
.lesson-card .start-btn.enabled{
  background:var(--prussian); color:var(--white); border-color:var(--prussian); opacity:1; cursor:pointer;
}

.phase-note{
  margin-top:28px; background:rgba(30,58,95,0.06); border:1px solid rgba(30,58,95,0.2);
  border-radius:14px; padding:16px 18px; color:var(--ink-soft); font-size:13.5px; line-height:1.55;
}
.phase-note b{ color:var(--prussian); }
.phase-note a{ color:var(--prussian); font-weight:600; }
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <a href="uebungen.php" class="back-link"><?= $currentLang === 'ar' ? '&rarr;' : '&larr;' ?> <?= htmlspecialchars($tt['backLink'], ENT_QUOTES, 'UTF-8') ?></a>

    <div class="page-head">
      <div class="eyebrow"><?= htmlspecialchars($tt['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
      <h1 class="page-title"><?= htmlspecialchars($tt['heading'], ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="sub"><?= htmlspecialchars($tt['sub'], ENT_QUOTES, 'UTF-8') ?></p>
    </div>

    <?php foreach ($teile as $teil):
      $teilLabel = $currentLang === 'ar' ? ($teil['label_ar'] ?? $teil['label']) : $teil['label'];
    ?>
      <section class="teil-section" id="<?= htmlspecialchars($teil['key'], ENT_QUOTES, 'UTF-8') ?>">
        <div class="teil-heading">
          <span class="teil-label"><?= htmlspecialchars($teilLabel, ENT_QUOTES, 'UTF-8') ?></span>
          <span class="teil-count"><?= count($teil['themen']) ?> <?= htmlspecialchars($tt['themenWord'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>

        <div class="thema-list">
          <?php foreach ($teil['themen'] as $thema):
            [$lessonFrom, $lessonTo] = $thema['lessons'];
            $lessonCount = $lessonTo - $lessonFrom + 1;
            $themaTitle  = $currentLang === 'ar' ? ($thema['title_ar'] ?? $thema['title']) : $thema['title'];
            $lessonWord  = $lessonCount === 1 ? $tt['lessonSing'] : $tt['lessonPlural'];
          ?>
            <div class="thema-card" id="thema-<?= htmlspecialchars($thema['key'], ENT_QUOTES, 'UTF-8') ?>">
              <button
                type="button"
                class="thema-trigger"
                aria-expanded="false"
                aria-controls="thema-panel-<?= htmlspecialchars($thema['key'], ENT_QUOTES, 'UTF-8') ?>"
              >
                <div class="thema-heading">
                  <div class="thema-title"><?= htmlspecialchars($themaTitle, ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="thema-meta">
                    <span class="lesson-range"><?= htmlspecialchars($tt['lessonLabel'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $lessonFrom ?>–<?= (int) $lessonTo ?></span>
                    · <?= (int) $lessonCount ?> <?= htmlspecialchars($lessonWord, ENT_QUOTES, 'UTF-8') ?>
                  </div>
                </div>
                <span class="thema-chevron" aria-hidden="true">&#8250;</span>
              </button>

              <div class="thema-panel" id="thema-panel-<?= htmlspecialchars($thema['key'], ENT_QUOTES, 'UTF-8') ?>">
                <div class="lesson-grid">
                  <?php for ($lesson = $lessonFrom; $lesson <= $lessonTo; $lesson++):
                    $count = exerciseCountForLesson($lesson);
                    $hasExercises = $count > 0;
                  ?>
                    <div class="lesson-card">
                      <span class="icon" aria-hidden="true"><?= (int) $lesson ?></span>
                      <div class="lesson-info">
                        <span class="lesson-title"><?= htmlspecialchars($tt['lessonLabel'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $lesson ?></span>
                        <span class="lesson-count"><?= htmlspecialchars($tt['exercises'], ENT_QUOTES, 'UTF-8') ?>: <?= (int) $count ?></span>
                        <?php if (!$hasExercises): ?>
                          <span class="lesson-empty-note"><?= htmlspecialchars($tt['emptyNote'], ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                      </div>
                      <?php if ($hasExercises): ?>
                        <a href="uebung.php?thema=<?= urlencode($thema['key']) ?>&amp;lektion=<?= (int) $lesson ?>" class="start-btn enabled"><?= htmlspecialchars($tt['startLabel'], ENT_QUOTES, 'UTF-8') ?></a>
                      <?php else: ?>
                        <span class="start-btn" aria-disabled="true"><?= htmlspecialchars($tt['startLabel'], ENT_QUOTES, 'UTF-8') ?></span>
                      <?php endif; ?>
                    </div>
                  <?php endfor; ?>
                </div>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>

    <div class="phase-note">
      <b><?= $currentLang === 'ar' ? 'ملاحظة:' : 'Hinweis:' ?></b> <?= htmlspecialchars($tt['phaseNote'], ENT_QUOTES, 'UTF-8') ?> <a href="uebung.php"><?= htmlspecialchars($tt['previewLink'], ENT_QUOTES, 'UTF-8') ?></a>.
    </div>
  </main>
  <script>
document.querySelectorAll('.thema-trigger').forEach(function (btn) {
  btn.addEventListener('click', function () {
    var card = btn.closest('.thema-card');
    var isOpen = card.classList.toggle('open');
    btn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  });
});

</script>
 
</body>
</html>

