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
$activePage = 'as2-pdf';

$pageStrings = [
    'de' => [
        'pageTitle'    => 'PDF — 2AS — Deutsch Bac',
        'eyebrow'      => '2. Klasse (2AS)',
        'heading'      => 'PDF zum Mitnehmen',
        'sub'          => 'Lernen kannst du in den Lektionen, üben bei den Übungen – hier findest du alles zum Ausdrucken, Speichern und Wiederholen.',
        'booksTitle'   => 'Die Hefte',
        'cheatTitle'   => 'Spickzettel zum Ausdrucken',
        'cheatSub'     => 'je 1 Seite',
        'grammarTitle' => 'Grammatik-Heft',
        'grammarDesc'  => 'Alle 8 Lektionen: Wortschatz, Grammatik, Beispiele (Deutsch / Arabisch).',
        'exTitle'      => 'Übungs-Heft',
        'exDesc'       => 'Übungen zu allen 8 Lektionen, Lösungen am Ende.',
        'pdfOpen'      => 'PDF öffnen',
        'pdfDownload'  => 'Herunterladen',
        'onePage'      => '1 Seite · A4',
    ],
    'ar' => [
        'pageTitle'    => 'ملفات PDF — السنة الثانية — Deutsch Bac',
        'eyebrow'      => 'السنة الثانية ثانوي (2AS)',
        'heading'      => 'ملفات PDF للمراجعة',
        'sub'          => 'تتعلّم في الدروس وتتمرّن في التمارين — وهنا تجد كل ما تحتاجه للطباعة والحفظ والمراجعة.',
        'booksTitle'   => 'الكتيّبات',
        'cheatTitle'   => 'ملخّصات للطباعة',
        'cheatSub'     => 'صفحة واحدة لكل ملخّص',
        'grammarTitle' => 'كتيّب القواعد',
        'grammarDesc'  => 'الدروس الثمانية: مفردات وقواعد وأمثلة (ألمانية / عربية).',
        'exTitle'      => 'كتيّب التمارين',
        'exDesc'       => 'تمارين للدروس الثمانية، والحلول في النهاية.',
        'pdfOpen'      => 'فتح PDF',
        'pdfDownload'  => 'تحميل',
        'onePage'      => 'صفحة واحدة · A4',
    ],
];
$tt = $pageStrings[$currentLang] ?? $pageStrings['de'];

$hefte = [
    ['title' => $tt['grammarTitle'], 'desc' => $tt['grammarDesc'], 'file' => PDF_GRAMMATIK_2AS],
    ['title' => $tt['exTitle'],      'desc' => $tt['exDesc'],      'file' => PDF_UEBUNGEN_2AS],
];

/** Spickzettel (je eine A4-Seite) liegen im Ordner spickzettel/. */
$spickzettel = [
    [
        'file'  => 'spickzettel/2as-verben.pdf',
        'title' => ['de' => 'Verben', 'ar' => 'الأفعال'],
        'desc'  => ['de' => 'Präsens, sein/haben, Modalverben, Präteritum, Perfekt, Satzstellung.', 'ar' => 'المضارع، sein و haben، الأفعال المساعدة، الماضي البسيط والتام، ترتيب الجملة.'],
    ],
    [
        'file'  => 'spickzettel/2as-faelle.pdf',
        'title' => ['de' => 'Artikel und Fälle', 'ar' => 'الحالات النحوية والأدوات'],
        'desc'  => ['de' => 'Nominativ, Akkusativ, Dativ, Genitiv, Präpositionen, Adjektivendungen.', 'ar' => 'الأدوات في الحالات الأربع، حروف الجر، نهايات الصفات.'],
    ],
    [
        'file'  => 'spickzettel/2as-zahlen-zeit.pdf',
        'title' => ['de' => 'Zahlen und Zeit', 'ar' => 'الأعداد والزمن'],
        'desc'  => ['de' => 'Zahlen bis 1000, Ordnungszahlen, Uhrzeit, Wochentage, Monate, Komparativ.', 'ar' => 'الأعداد حتى 1000، الأعداد الترتيبية، الساعة، الأيام والأشهر، المقارنة.'],
    ],
    [
        'file'  => 'spickzettel/2as-pronomen.pdf',
        'title' => ['de' => 'Fragewörter und Pronomen', 'ar' => 'أدوات الاستفهام والضمائر'],
        'desc'  => ['de' => 'W-Fragen, Personal-, Possessiv-, Demonstrativ- und Relativpronomen, kein/nicht.', 'ar' => 'أدوات الاستفهام، ضمائر الشخص والملكية والإشارة والموصولة، kein و nicht.'],
    ],
];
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

    <h2 class="pdf-section-title"><?= e2as($tt['cheatTitle']) ?> <span><?= e2as($tt['cheatSub']) ?></span></h2>
    <div class="spick-grid">
      <?php foreach ($spickzettel as $s): ?>
        <?php $lang = $currentLang === 'ar' ? 'ar' : 'de'; ?>
        <article class="spick-card">
          <span class="meta"><?= e2as($tt['onePage']) ?></span>
          <h3><?= e2as($s['title'][$lang]) ?></h3>
          <p><?= e2as($s['desc'][$lang]) ?></p>
          <div class="pdf-block-aktionen">
            <a class="btn primary" href="<?= e2as($s['file']) ?>" target="_blank" rel="noopener"><?= e2as($tt['pdfOpen']) ?></a>
            <a class="btn" href="<?= e2as($s['file']) ?>" download><?= e2as($tt['pdfDownload']) ?></a>
          </div>
        </article>
      <?php endforeach; ?>
    </div>

    <h2 class="pdf-section-title"><?= e2as($tt['booksTitle']) ?></h2>
    <?php foreach ($hefte as $heft): ?>
      <div class="pdf-row">
        <div class="pdf-row-text">
          <strong><?= e2as($heft['title']) ?></strong>
          <span><?= e2as($heft['desc']) ?></span>
        </div>
        <div class="pdf-block-aktionen">
          <a class="btn primary" href="<?= e2as($heft['file']) ?>" target="_blank" rel="noopener"><?= e2as($tt['pdfOpen']) ?></a>
          <a class="btn" href="<?= e2as($heft['file']) ?>" download><?= e2as($tt['pdfDownload']) ?></a>
        </div>
      </div>
    <?php endforeach; ?>
  </main>
</body>
</html>
