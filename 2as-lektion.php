<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/2as-helfer.php';

requireAuth('login.php');

$user        = currentUser();
$currentLang = currentLanguage(); // 'de' oder 'ar'

/** Bereich + Menü-Hervorhebung für die Seitenleiste (header.php, nav-2as-config.php). */
$bereich    = '2as';
$activePage = 'as2-lektionen';

$lehrplan  = lehrplan2as();
$lektionNr = isset($_GET['lektion']) ? (int) $_GET['lektion'] : 0;
$lektion   = lektion2as($lektionNr);

// Geöffnete Lektion merken: "Übungen" in der Seitenleiste führt jetzt zu den Übungen dieser Lektion.
if ($lektion !== null) {
    setzeKontext2as($lektionNr);
}

/** Video-Plätze (video-2as-config.php) — fehlt die Datei oder ein Eintrag, erscheint ein Platzhalter. */
$videoConfig    = is_file(__DIR__ . '/video-2as-config.php')
    ? (require __DIR__ . '/video-2as-config.php')
    : ['basisPfad' => 'videos/', 'einheiten' => []];
$videoBasisPfad = (string) ($videoConfig['basisPfad'] ?? 'videos/');

$pageStrings = [
    'de' => ['pageTitle' => 'Lektion — 2AS — Deutsch Bac'],
    'ar' => ['pageTitle' => 'الدرس — السنة الثانية — Deutsch Bac'],
];
$tt = array_merge(strings2as($currentLang), $pageStrings[$currentLang] ?? $pageStrings['de']);
if ($lektion !== null) {
    $tt['pageTitle'] = $lektion['title'] . ' — 2AS — Deutsch Bac';
}

$anzahlLektionen = count($lehrplan['lektionen']);
$hatKauf2as = $lektion !== null && hatAktivenKauf($user, '2as'); // Bezahlschranke (config/zugang.php, via 2as-helfer.php)
?>
<!DOCTYPE html>
<html lang="<?= e2as($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e2as($tt['pageTitle']) ?></title>
<link rel="stylesheet" href="2as-dashboard.css?v=<?= (int) @filemtime(__DIR__ . '/2as-dashboard.css') ?>">
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <?php if ($lektion === null): ?>
      <div class="empty-state">
        <h2><?= e2as($tt['notFound']) ?></h2>
        <p><a href="2as-lektionen.php"><?= e2as($tt['backToList']) ?></a></p>
      </div>

    <?php else: ?>
      <?php
        $einheiten       = $lektion['einheiten'];
        $anzahlEinheiten = count($einheiten);
        $semesterListe   = [];
        foreach ($einheiten as $einheit) {
            $semesterListe[(int) $einheit['semester']] = true;
        }
        ksort($semesterListe);
      ?>
      <div class="page-head">
        <div class="eyebrow"><?= e2as($tt['lesson']) ?> <?= (int) $lektionNr ?> <?= e2as($tt['of']) ?> <?= (int) $anzahlLektionen ?></div>
        <h1><?= e2as((string) $lektion['title']) ?></h1>
        <div class="chip-row">
          <?php foreach ($semesterListe as $sNr => $unused): ?>
            <span class="semester-badge"><?= e2as(semesterLabel2as((int) $sNr, $tt)) ?></span>
          <?php endforeach; ?>
        </div>
      </div>

      <?php if (!$hatKauf2as && $anzahlEinheiten > 1): ?>
        <div class="lock-banner">
          <span><strong>Einheit 1 ist gratis.</strong> Die Einheiten 2–<?= (int) $anzahlEinheiten ?> sind im 2AS-Kurs enthalten.</span>
          <a class="btn primary" href="kaufen.php?kurs=2as">Kurs freischalten</a>
        </div>
      <?php elseif ($hatKauf2as): ?>
        <div class="lock-banner offen"><span><strong>2AS-Kurs freigeschaltet ✓</strong> Alle Einheiten sind offen.</span></div>
      <?php endif; ?>

      <div class="lektion-aktionen">
        <a class="btn primary" href="2as-uebungen.php?lektion=<?= (int) $lektionNr ?>"><?= e2as($tt['toExercises']) ?></a>
        <a class="btn" href="2as-lektionen.php"><?= e2as($tt['backToList']) ?></a>
      </div>

      <nav class="chip-row" aria-label="<?= e2as($tt['units']) ?>">
        <?php foreach ($einheiten as $idx => $einheit): ?>
          <a class="chip" href="#einheit-<?= (int) ($idx + 1) ?>"><?= e2as($tt['unit']) ?> <?= (int) ($idx + 1) ?></a>
        <?php endforeach; ?>
      </nav>

      <?php /* Erklärung 1 → Video 1 → Erklärung 2 → Video 2 …: jede Einheit hat ihren eigenen Video-Platz direkt dahinter. */ ?>
      <?php // Bezahlschranke: Einheit 1 = Gratis-Vorschau, Einheiten 2+ nur mit Kauf ($hatKauf2as oben) ?>
      <?php foreach ($einheiten as $idx => $einheit): ?>
        <?php $einheitNr = $idx + 1; ?>
        <?php if ($einheitNr > 1 && !$hatKauf2as): ?>
        <section class="einheit" id="einheit-<?= (int) $einheitNr ?>">
          <div class="einheit-kopf">
            <span class="einheit-label"><?= e2as($tt['unit']) ?> <?= (int) $einheitNr ?> <?= e2as($tt['of']) ?> <?= (int) $anzahlEinheiten ?></span>
            <span class="semester-badge"><?= e2as(semesterLabel2as((int) $einheit['semester'], $tt)) ?></span>
          </div>
          <h2 class="einheit-titel"><?= e2as((string) $einheit['title']) ?></h2>
          <div class="lock-row">
            <span class="lock-row-text">&#128274; Im Kurs enthalten <span class="lock-row-ar" dir="rtl">ضمن الدورة</span></span>
            <a class="btn" href="kaufen.php?kurs=2as">Freischalten</a>
          </div>
        </section>
        <?php else: ?>
        <section class="einheit" id="einheit-<?= (int) $einheitNr ?>">
          <div class="einheit-kopf">
            <span class="einheit-label"><?= e2as($tt['unit']) ?> <?= (int) $einheitNr ?> <?= e2as($tt['of']) ?> <?= (int) $anzahlEinheiten ?></span>
            <span class="semester-badge"><?= e2as(semesterLabel2as((int) $einheit['semester'], $tt)) ?></span>
          </div>
          <h2 class="einheit-titel"><?= e2as((string) $einheit['title']) ?></h2>

          <details class="plan-block">
            <summary class="plan-kopf"><?= e2as($tt['overview']) ?> <span class="plan-toggle" aria-hidden="true">▾</span></summary>
            <?php foreach ([['ziele', 'goals'], ['stuetzen', 'texts'], ['ressourcen', 'grammar']] as [$feld, $labelKey]): ?>
              <?php if (!empty($einheit[$feld])): ?>
                <div class="plan-gruppe">
                  <h3><?= e2as($tt[$labelKey]) ?></h3>
                  <ul class="plan-liste">
                    <?php foreach ($einheit[$feld] as $punkt): ?>
                      <li><?= e2as((string) $punkt) ?></li>
                    <?php endforeach; ?>
                  </ul>
                </div>
              <?php endif; ?>
            <?php endforeach; ?>
          </details>

          <?php if (!empty($einheit['pdf'])): ?>
            <?php renderPdfBlock2as($tt['explanation'], PDF_GRAMMATIK_2AS, $einheit['pdf'], $tt); ?>
          <?php endif; ?>

          <?php
            renderVideoPlatz2as(
                'L' . (int) $lektionNr . '-E' . (int) $einheitNr,
                $tt['videoWord'] . ' ' . (int) $einheitNr,
                $tt['videoForUnit'] . ' ' . (int) $einheitNr,
                $videoConfig['einheiten']['L' . (int) $lektionNr . '-E' . (int) $einheitNr] ?? null,
                $videoBasisPfad,
                $tt
            );
          ?>
        </section>
        <?php endif; // Ende Bezahlschranke Einheit ?>
      <?php endforeach; ?>

      <?php if (!$hatKauf2as && $anzahlEinheiten > 1): ?>
        <?= paywallBoxHtml('2as') ?>
      <?php endif; ?>

      <div class="lektion-nav">
        <?php if (lektion2as($lektionNr - 1) !== null): ?>
          <a class="btn" href="2as-lektion.php?lektion=<?= (int) ($lektionNr - 1) ?>">&larr; <?= e2as($tt['prevLesson']) ?></a>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
        <a class="btn primary" href="2as-uebungen.php?lektion=<?= (int) $lektionNr ?>"><?= e2as($tt['toExercises']) ?></a>
        <?php if (lektion2as($lektionNr + 1) !== null): ?>
          <a class="btn" href="2as-lektion.php?lektion=<?= (int) ($lektionNr + 1) ?>"><?= e2as($tt['nextLesson']) ?> &rarr;</a>
        <?php else: ?>
          <span></span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
  </main>

  <script src="2as-dashboard.js?v=<?= (int) @filemtime(__DIR__ . '/2as-dashboard.js') ?>" defer></script>
</body>
</html>
