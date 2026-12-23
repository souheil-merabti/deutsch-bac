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
$activePage = 'as2-uebungen';

$lehrplan  = lehrplan2as();
$lektionNr = isset($_GET['lektion']) ? (int) $_GET['lektion'] : 0;
$lektion   = lektion2as($lektionNr);

// Die Übungen hängen immer an einer Lektion; diese wird für die Seitenleiste gemerkt.
// Zusätzlich merken wir die zuletzt geöffnete Übungs-Lektion für "Weitermachen" in der Auswahl.
if ($lektion !== null) {
    setzeKontext2as($lektionNr);
    $_SESSION['zuletzt_uebung_2as'] = $lektionNr;
} elseif (isset($_GET['alle'])) {
    // Link "Alle Übungen": zurück zur Lektionsliste = keine Lektion mehr aktiv (wie in 2as-lektionen.php).
    loescheKontext2as();
}

// Bezahlschranke: Die Uebungen einer Lektion gibt es nur mit gekauftem 2AS-Kurs.
// (Die Lektions-Auswahl ohne gewaehlte Lektion bleibt sichtbar.)
if ($lektion !== null && !hatAktivenKauf($user, '2as')) {
    header('Location: kurse.php');
    exit;
}

// Nur für die Auswahl: zuletzt geöffnete Lektion und digitale Übungen je Lektion.
$zuletztNr = $_SESSION['zuletzt_uebung_2as'] ?? null;
$zuletzt   = (is_int($zuletztNr) && $lektion === null) ? lektion2as($zuletztNr) : null;
$digitalCfg = [];
if ($lektion === null) {
    $geladen    = require __DIR__ . '/uebungen-2as-config.php';
    $digitalCfg = is_array($geladen) ? $geladen : [];
}

$pageStrings = [
    'de' => [
        'pageTitle'   => 'Übungen — 2AS — Deutsch Bac',
        'eyebrow'     => '2. Klasse (2AS)',
        'heading'     => 'Übungen',
        'subPick'     => 'Wähle eine Lektion. Wo es Übungen zum direkten Lösen gibt, kannst du sie online machen – zu jeder Lektion findest du außerdem die Übungen und Lösungen im Übungs-PDF.',
        'lastOpened'  => 'Zuletzt geöffnet',
        'continue'    => 'Weitermachen',
        'pdfShort'    => 'Übungs-PDF',
        'tagDigital'  => 'Digitale Übungen',
        'tagPdf'      => 'Nur PDF',
        'solvedOf'    => '{done} von {total} gelöst',
        'listLabel'   => 'Lektionen',
        'exercises'   => 'Übungen',
        'solutions'   => 'Lösungen',
        'otherLesson' => 'Andere Lektion',
    ],
    'ar' => [
        'pageTitle'   => 'تمارين — السنة الثانية — Deutsch Bac',
        'eyebrow'     => 'السنة الثانية ثانوي (2AS)',
        'heading'     => 'تمارين',
        'subPick'     => 'اختر درسًا. حيث توجد تمارين يمكن حلّها مباشرة يمكنك القيام بها عبر الإنترنت، وفي كل درس ستجد أيضًا التمارين والحلول في ملف التمارين PDF.',
        'lastOpened'  => 'آخر درس فتحته',
        'continue'    => 'تابع',
        'pdfShort'    => 'ملف التمارين PDF',
        'tagDigital'  => 'تمارين رقمية',
        'tagPdf'      => 'PDF فقط',
        'solvedOf'    => '{done} من {total} محلولة',
        'listLabel'   => 'الدروس',
        'exercises'   => 'تمارين',
        'solutions'   => 'الحلول',
        'otherLesson' => 'درس آخر',
    ],
];
$tt = array_merge(strings2as($currentLang), $pageStrings[$currentLang] ?? $pageStrings['de']);
?>
<!DOCTYPE html>
<html lang="<?= e2as($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e2as($tt['pageTitle']) ?></title>
<link rel="stylesheet" href="2as-dashboard.css?v=<?= (int) @filemtime(__DIR__ . '/2as-dashboard.css') ?>">
<link rel="stylesheet" href="2as-uebungen-digital.css?v=<?= (int) @filemtime(__DIR__ . '/2as-uebungen-digital.css') ?>">
<?php if ($lektion === null): ?>
<link rel="stylesheet" href="2as-uebungen-liste.css?v=<?= (int) @filemtime(__DIR__ . '/2as-uebungen-liste.css') ?>">
<?php endif; ?>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <?php if ($lektion === null): ?>
      <div class="page-head">
        <div class="eyebrow"><?= e2as($tt['eyebrow']) ?></div>
        <h1><?= e2as($tt['heading']) ?></h1>
        <p class="sub"><?= e2as($tt['subPick']) ?></p>
      </div>
      <?php if ($zuletzt !== null): ?>
        <a class="ul-weiter" href="2as-uebungen.php?lektion=<?= (int) $zuletztNr ?>">
          <span class="ul-weiter-text">
            <span class="ul-weiter-label"><?= e2as($tt['lastOpened']) ?></span>
            <span class="ul-weiter-titel"><?= e2as($tt['lesson']) ?> <?= (int) $zuletztNr ?> · <?= e2as((string) $zuletzt['title']) ?></span>
          </span>
          <span class="ul-weiter-aktion"><?= e2as($tt['continue']) ?></span>
        </a>
      <?php endif; ?>

      <ul class="ul-grid" id="ulGrid" aria-label="<?= e2as($tt['listLabel']) ?>" data-solved-tpl="<?= e2as($tt['solvedOf']) ?>">
        <?php foreach ($lehrplan['lektionen'] as $nr => $lek): ?>
          <?php
            $digital   = $digitalCfg[$nr]['uebungen'] ?? [];
            $digIds    = [];
            foreach ($digital as $dxUebung) {
                if (isset($dxUebung['id'])) {
                    $digIds[] = (string) $dxUebung['id'];
                }
            }
            $anzahlEin = count($lek['einheiten'] ?? []);
          ?>
          <li>
            <a class="ul-card<?= $digIds ? ' ul-card-digital' : '' ?>" href="2as-uebungen.php?lektion=<?= (int) $nr ?>"
               data-lektion="<?= (int) $nr ?>"<?= $digIds ? ' data-ids="' . e2as(implode(',', $digIds)) . '"' : '' ?>>
              <span class="ul-kopf">
                <span class="lektion-nr"><?= (int) $nr ?></span>
                <span class="ul-titel"><?= e2as((string) $lek['title']) ?></span>
                <?php if ($digIds): ?>
                  <span class="ul-check" hidden aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg></span>
                <?php endif; ?>
              </span>

              <span class="ul-meta">
                <?php if ($anzahlEin > 0): ?>
                  <span><?= (int) $anzahlEin ?> <?= e2as($anzahlEin === 1 ? $tt['unitSing'] : $tt['units']) ?></span>
                <?php endif; ?>
                <?php if (!empty($lek['uebungen'])): ?>
                  <span><?= e2as($tt['pdfShort']) ?>: <?= e2as(seitenText2as($lek['uebungen'], $tt)) ?></span>
                <?php endif; ?>
              </span>

              <?php if ($digIds): ?>
                <span class="ul-tag ul-tag-digital"><?= e2as($tt['tagDigital']) ?> · <?= count($digIds) ?></span>
                <span class="ul-prog">
                  <span class="ul-prog-text"><?= e2as(str_replace(['{done}', '{total}'], ['0', (string) count($digIds)], $tt['solvedOf'])) ?></span>
                  <span class="ul-prog-track" role="progressbar" aria-valuemin="0" aria-valuemax="<?= count($digIds) ?>" aria-valuenow="0"
                        aria-valuetext="<?= e2as(str_replace(['{done}', '{total}'], ['0', (string) count($digIds)], $tt['solvedOf'])) ?>">
                    <span class="ul-prog-fill" style="width:0%"></span>
                  </span>
                </span>
              <?php else: ?>
                <span class="ul-tag"><?= e2as($tt['tagPdf']) ?></span>
              <?php endif; ?>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>

    <?php else: ?>
      <div class="page-head">
        <div class="eyebrow"><?= e2as($tt['lesson']) ?> <?= (int) $lektionNr ?></div>
        <h1><?= e2as($tt['heading']) ?>: <?= e2as((string) $lektion['title']) ?></h1>
      </div>

      <div class="lektion-aktionen">
        <a class="btn primary" href="2as-lektion.php?lektion=<?= (int) $lektionNr ?>"><?= e2as($tt['toExplanation']) ?></a>
      </div>

      <?php include __DIR__ . '/2as-uebungen-digital.php'; // digitale Übungen, falls für diese Lektion vorhanden ?>

      <section class="einheit">
        <?php renderPdfBlock2as($tt['exercises'], PDF_UEBUNGEN_2AS, $lektion['uebungen'], $tt); ?>
        <?php renderPdfBlock2as($tt['solutions'], PDF_UEBUNGEN_2AS, $lektion['loesungen'], $tt); ?>
      </section>

      <div class="chip-row" aria-label="<?= e2as($tt['otherLesson']) ?>">
        <?php foreach ($lehrplan['lektionen'] as $nr => $lek): ?>
          <a class="chip<?= $nr === $lektionNr ? ' active' : '' ?>" href="2as-uebungen.php?lektion=<?= (int) $nr ?>" <?= $nr === $lektionNr ? 'aria-current="page"' : '' ?>>
            <?= (int) $nr ?> · <?= e2as((string) $lek['title']) ?>
          </a>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <script src="2as-dashboard.js?v=<?= (int) @filemtime(__DIR__ . '/2as-dashboard.js') ?>" defer></script>
  <?php if ($lektion === null): ?>
  <script src="2as-uebungen-liste.js?v=<?= (int) @filemtime(__DIR__ . '/2as-uebungen-liste.js') ?>" defer></script>
  <?php endif; ?>
  <?php if (function_exists('dx2asUebungen') && dx2asUebungen((int) $lektionNr) !== []): ?>
  <script src="2as-schreiben.js?v=<?= (int) @filemtime(__DIR__ . '/2as-schreiben.js') ?>" defer></script>
  <script src="2as-uebungen-digital.js?v=<?= (int) @filemtime(__DIR__ . '/2as-uebungen-digital.js') ?>" defer></script>
  <?php endif; ?>
</body>
</html>
