<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/pruefungen-lib.php';

requireAuth('login.php');

$user        = currentUser();
$currentLang = currentLanguage(); // 'de' oder 'ar'

/**
 * Eine Seite für beide Bereiche: digital-examen.php (3AS, wie bisher) und 2as-digital-examen.php (2AS,
 * setzt vorher $examenStufe = '2as' und lädt diese Datei; auch ?stufe=2as funktioniert). Der Bereich bestimmt
 * Seitenmenü, Hervorhebung und die angezeigten Prüfungen.
 */
$stufe = (($examenStufe ?? '') === '2as' || (is_string($_GET['stufe'] ?? null) && strtolower($_GET['stufe']) === '2as')) ? '2as' : '3as';
$bereich    = $stufe;                                                     // vor header.php: wählt das Seitenmenü
$activePage = $stufe === '2as' ? 'as2-digital-examen' : 'digital-examen'; // Slug aus nav-2as-config.php bzw. nav-config.php

$pdo       = db();
$zeilen    = pruefungenLaden($pdo, $stufe); // fehlt die Tabelle, ist das einfach leer ("Folgt in Kürze")
$slots     = pruefungSlots();

$pageStrings = [
    'de' => [
        'pageTitle' => 'Digital Examen — Deutsch Bac',
        'heading'   => 'Digital Examen',
        'sub'       => 'Für jedes Semester findest du hier 2 Devoirs und 2 Examen als PDF.',
        'semester'  => [1 => 'Semester 1', 2 => 'Semester 2'],
        'devoir'    => 'Devoir',
        'examen'    => 'Examen',
        'open'      => 'Prüfung öffnen',
        'korrektur' => 'Korrektur ansehen',
        'soon'      => 'Folgt in Kürze',
    ],
    'ar' => [
        'pageTitle' => 'الامتحان الرقمي — Deutsch Bac',
        'heading'   => 'الامتحان الرقمي',
        'sub'       => 'تجد هنا في كل فصل فرضين وامتحانين بصيغة PDF.',
        'semester'  => [1 => 'الفصل الأول', 2 => 'الفصل الثاني'],
        'devoir'    => 'فرض',
        'examen'    => 'امتحان',
        'open'      => 'فتح الامتحان',
        'korrektur' => 'عرض التصحيح',
        'soon'      => 'قريبًا',
    ],
];
$tt = $pageStrings[$currentLang] ?? $pageStrings['de'];

$h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $h($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $h($tt['pageTitle']) ?></title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; --green:#2F7D4F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }

.wrap{ max-width:960px; margin:0 auto; padding:40px 24px 64px; }

.page-head{ margin-bottom:8px; }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
h1{ font-size:26px; line-height:1.25; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; line-height:1.55; }

.sem{ margin-top:36px; }
.sem h2{ font-size:19px; line-height:1.3; }
.grid{ margin-top:14px; display:grid; grid-template-columns:repeat(2, minmax(0,1fr)); gap:14px; }

.karte{
  display:flex; flex-direction:column; gap:10px; padding:18px 20px;
  background:var(--white); border:1px solid var(--line); border-radius:14px;
}
.karte-typ{ font-size:14px; font-weight:700; color:var(--prussian); }
.karte-titel{ font-size:16px; line-height:1.4; min-height:1.4em; }
.karte-aktionen{ margin-top:auto; display:flex; flex-wrap:wrap; gap:8px; }
.btn{
  display:inline-flex; align-items:center; justify-content:center; min-height:44px; padding:0 18px;
  border-radius:11px; font:inherit; font-size:14.5px; font-weight:650; text-decoration:none; cursor:pointer;
  border:1px solid var(--prussian); background:var(--prussian); color:var(--white);
}
.btn:hover{ background:var(--prussian-2); }
.btn-ghost{ background:var(--white); color:var(--prussian); }
.btn-ghost:hover{ background:rgba(30,58,95,0.06); }
.btn:focus-visible{ outline:2px solid var(--prussian); outline-offset:2px; }
.bald{ display:inline-flex; align-items:center; min-height:44px; font-size:14.5px; color:var(--ink-soft); }
.karte.is-leer{ background:transparent; border-style:dashed; }

@media (max-width:600px){
  .wrap{ padding:28px 16px 48px; }
  .grid{ grid-template-columns:1fr; }
}
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <div class="page-head">
      <div class="eyebrow"><?= $stufe === '2as' ? '2AS' : '3AS' ?></div>
      <h1 class="page-title"><?= $h($tt['heading']) ?></h1>
      <p class="sub"><?= $h($tt['sub']) ?></p>
    </div>

    <?php foreach ([1, 2] as $semester): ?>
      <section class="sem" aria-labelledby="sem<?= $semester ?>">
        <h2 id="sem<?= $semester ?>"><?= $h($tt['semester'][$semester]) ?></h2>
        <div class="grid">
          <?php foreach ($slots as $slot): ?>
            <?php
              if ($slot['semester'] !== $semester) {
                  continue;
              }
              $z        = $zeilen[$slot['key']] ?? null;
              $bereit   = $z !== null && $z['veroeffentlicht'] && $z['datei'] !== '';
              $typLabel = $tt[$slot['typ']] . ' ' . $slot['nr'];
            ?>
            <article class="karte<?= $bereit ? '' : ' is-leer' ?>">
              <span class="karte-typ"><?= $h($typLabel) ?></span>
              <?php if ($bereit && $z['titel'] !== ''): ?>
                <p class="karte-titel"><?= $h($z['titel']) ?></p>
              <?php endif; ?>
              <div class="karte-aktionen">
                <?php if ($bereit): ?>
                  <a class="btn" href="pruefung-datei.php?id=<?= (int) $z['id'] ?>" target="_blank" rel="noopener"><?= $h($tt['open']) ?></a>
                  <?php if ($z['korrektur'] !== ''): ?>
                    <a class="btn btn-ghost" href="pruefung-datei.php?id=<?= (int) $z['id'] ?>&amp;teil=korrektur" target="_blank" rel="noopener"><?= $h($tt['korrektur']) ?></a>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="bald"><?= $h($tt['soon']) ?></span>
                <?php endif; ?>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </main>
</body>
</html>
