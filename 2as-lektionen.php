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

// Zurück in der Lektionsliste = keine Lektion gewählt (Menüpunkt "Übungen" zeigt dann alle Lektionen).
loescheKontext2as();

$hatKauf2asU = hatAktivenKauf($user, '2as');

$lehrplan = lehrplan2as();

$pageStrings = [
    'de' => [
        'pageTitle'         => 'Die Lektionen / Videos — 2AS — Deutsch Bac',
        'eyebrow'           => '2. Klasse (2AS)',
        'heading'           => 'Die Lektionen / Videos',
        'sub'               => 'Suche eine Lektion oder Einheit – oder wähle ein Semester. In jeder Lektion folgt nach der Erklärung einer Einheit direkt das passende Video.',
        'searchLabel'       => 'Lektion suchen',
        'searchPlaceholder' => 'Lektion oder Einheit suchen …',
        'noResults'         => 'Keine passende Lektion gefunden.',
    ],
    'ar' => [
        'pageTitle'         => 'الدروس / الفيديوهات — السنة الثانية — Deutsch Bac',
        'eyebrow'           => 'السنة الثانية ثانوي (2AS)',
        'heading'           => 'الدروس / الفيديوهات',
        'sub'               => 'ابحث عن درس أو وحدة — أو اختر فصلًا. في كل درس يظهر الفيديو المناسب مباشرة بعد شرح كل وحدة.',
        'searchLabel'       => 'ابحث عن درس',
        'searchPlaceholder' => 'ابحث عن درس أو وحدة …',
        'noResults'         => 'لا يوجد درس مطابق.',
    ],
];
$tt = array_merge(strings2as($currentLang), $pageStrings[$currentLang] ?? $pageStrings['de']);

// Semester -> Lektion -> Einheiten (die Einheiten tragen ihr Semester im Lehrplan)
$gruppen = [];
foreach ($lehrplan['lektionen'] as $lNr => $lek) {
    foreach ($lek['einheiten'] as $idx => $einheit) {
        $gruppen[(int) $einheit['semester']][$lNr][] = ['nr' => $idx + 1, 'einheit' => $einheit];
    }
}
ksort($gruppen);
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
    <div class="page-head">
      <div class="eyebrow"><?= e2as($tt['eyebrow']) ?></div>
      <h1><?= e2as($tt['heading']) ?></h1>
      <p class="sub"><?= e2as($tt['sub']) ?></p>
    </div>

    <?php if (!$hatKauf2asU): ?>
      <div class="lock-banner">
        <span><strong>Einheit 1 jeder Lektion ist gratis.</strong> Die weiteren Einheiten sind im 2AS-Kurs enthalten.</span>
        <a class="btn primary" href="kaufen.php?kurs=2as">Kurs freischalten</a>
      </div>
    <?php else: ?>
      <div class="lock-banner offen"><span><strong>2AS-Kurs freigeschaltet ✓</strong> Alle Einheiten sind offen.</span></div>
    <?php endif; ?>

    <div class="lektionen-suche">
      <label class="visually-hidden" for="lektionSuche"><?= e2as($tt['searchLabel']) ?></label>
      <input type="search" id="lektionSuche" class="lektionen-suche-input" placeholder="<?= e2as($tt['searchPlaceholder']) ?>" autocomplete="off">
    </div>

    <nav class="chip-row" aria-label="<?= e2as($tt['semester']) ?>">
      <?php foreach ($gruppen as $sNr => $unused): ?>
        <a class="chip" href="#semester-<?= (int) $sNr ?>"><?= e2as(semesterLabel2as((int) $sNr, $tt)) ?></a>
      <?php endforeach; ?>
    </nav>

    <p class="suche-leer" id="sucheLeer" hidden><?= e2as($tt['noResults']) ?></p>

    <?php foreach ($gruppen as $sNr => $lektionenImSemester): ?>
      <?php
        $anzahlSemester = 0;
        foreach ($lektionenImSemester as $liste) {
            $anzahlSemester += count($liste);
        }
      ?>
      <section class="semester" id="semester-<?= (int) $sNr ?>">
        <div class="semester-kopf">
          <h2><?= e2as(semesterLabel2as((int) $sNr, $tt)) ?></h2>
          <span class="semester-meta"><?= (int) $anzahlSemester ?> <?= e2as($tt['units']) ?></span>
        </div>

        <?php foreach ($lektionenImSemester as $lNr => $eintraege): ?>
          <?php $lek = $lehrplan['lektionen'][$lNr]; ?>
          <div class="lektion-karte" data-suche="<?= e2as((string) $lek['title']) ?>">
            <a class="lektion-karte-kopf g<?= (int) ((($lNr - 1) % 6) + 1) ?>" href="2as-lektion.php?lektion=<?= (int) $lNr ?>">
              <span class="lektion-nr">Lektion <?= (int) $lNr ?></span>
              <span class="lektion-karte-titel"><?= e2as((string) $lek['title']) ?></span>
              <span class="lektion-karte-meta"><?= count($eintraege) ?> <?= e2as(count($eintraege) === 1 ? $tt['unitSing'] : $tt['units']) ?></span>
            </a>
            <ul class="einheiten-liste">
              <?php foreach ($eintraege as $x): ?>
                <?php
                  $suchtext = $x['einheit']['title'] . ' '
                      . implode(' ', $x['einheit']['ziele']) . ' '
                      . implode(' ', $x['einheit']['stuetzen']) . ' '
                      . implode(' ', $x['einheit']['ressourcen']);
                ?>
                <li class="einheit-eintrag" data-suche="<?= e2as($suchtext) ?>">
                  <a class="ekarte" href="2as-lektion.php?lektion=<?= (int) $lNr ?>#einheit-<?= (int) $x['nr'] ?>">
                    <span class="ekarte-cover g<?= (int) ((($lNr - 1) % 6) + 1) ?>">
                      <span class="ekarte-play" aria-hidden="true">&#9654;</span>
                      <?php if ($hatKauf2asU): ?>
                        <span class="ekarte-ribbon ok">Freigeschaltet &#10003;</span>
                      <?php elseif ((int) $x['nr'] === 1): ?>
                        <span class="ekarte-ribbon">Video 1 gratis</span>
                      <?php else: ?>
                        <span class="ekarte-ribbon">&#128274; Im Kurs</span>
                      <?php endif; ?>
                    </span>
                    <span class="ekarte-body">
                      <span class="einheit-nr"><?= (int) $x['nr'] ?></span>
                      <span class="einheit-text"><?= e2as((string) $x['einheit']['title']) ?></span>
                    </span>
                  </a>
                </li>
              <?php endforeach; ?>
            </ul>
          </div>
        <?php endforeach; ?>
      </section>
    <?php endforeach; ?>
  </main>

  <script>
  (function () {
    var input = document.getElementById('lektionSuche');
    if (!input) return;
    var leer      = document.getElementById('sucheLeer');
    var karten    = [].slice.call(document.querySelectorAll('.lektion-karte'));
    var semesters = [].slice.call(document.querySelectorAll('.semester'));

    function norm(s) {
      s = (s || '').toLowerCase();
      try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
      return s.trim();
    }
    function filter() {
      var q = norm(input.value);
      var any = false;
      karten.forEach(function (k) {
        var kartenTreffer = q === '' || norm(k.getAttribute('data-suche')).indexOf(q) !== -1;
        var einheitTreffer = false;
        [].slice.call(k.querySelectorAll('.einheit-eintrag')).forEach(function (li) {
          var hit = q === '' || kartenTreffer || norm(li.getAttribute('data-suche')).indexOf(q) !== -1;
          li.hidden = !hit;
          if (hit) einheitTreffer = true;
        });
        k.hidden = !einheitTreffer;
        if (einheitTreffer) any = true;
      });
      semesters.forEach(function (s) {
        s.hidden = s.querySelectorAll('.lektion-karte:not([hidden])').length === 0;
      });
      if (leer) leer.hidden = any || q === '';
    }
    input.addEventListener('input', filter);
  })();
  </script>
</body>
</html>
