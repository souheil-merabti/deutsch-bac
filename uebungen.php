<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/config/zugang.php';
require_once __DIR__ . '/points.php';

requireAuth('/login.php');

$user = currentUser();
$currentLang = currentLanguage();
$activePage = 'uebungen';
$istAr = $currentLang === 'ar';

// Käufer-Status (nur Anzeige; die Übungsseiten selbst prüfen weiterhin)
$darfUeben = false;
try { $darfUeben = hatAktivenKauf($user, 'bac'); } catch (Throwable $e) { $darfUeben = false; }

// Echte Zahlen aus dem Lehrplan
$lehrplan = require __DIR__ . '/lehrplan-config.php';
$themenAnzahl = 0; $lektionenAnzahl = 0;
foreach (($lehrplan['teile'] ?? []) as $teil) {
    foreach (($teil['themen'] ?? []) as $thema) {
        $themenAnzahl++;
        $von = (int)($thema['lessons'][0] ?? 0);
        $bis = (int)($thema['lessons'][1] ?? $von);
        for ($n = $von; $n <= $bis; $n++) {
            $lektionenAnzahl++;
        }
    }
}

// Punkte-Stand 3AS (defensiv)
$punkte = ['total' => 0, 'max' => 0, 'lessons' => 0, 'items' => []];
try {
    require_once __DIR__ . '/config/database.php';
    $punkte = getUserPointsSummary(db(), (int)($user['id'] ?? 0), '3as');
} catch (Throwable $e) { /* Anzeige bleibt 0 */ }

$tt = $istAr ? [
    'pageTitle'=>'تمارين — Deutsch Bac','eyebrow'=>'السنة الثالثة ثانوي · 3AS','heading'=>'تمارين',
    'sub'=>'تدرّب هنا على كل دروس البكالوريا: تمارين حسب المواضيع مع النقاط، مواضيع البكالوريا من 2014 إلى 2026، وامتحان رقمي للتحضير.',
    'myPoints'=>'نقاطي في 3AS','lessonsDone'=>'درسًا منجزًا','of'=>'من',
    'c1t'=>'تمارين حسب المواضيع','c1d'=>'تمارين لكل درس من الدروس الـ53: فهم النص، قواعد ومفردات. النقاط تُحسب في أول محاولة.',
    'c1b'=>'فتح التمارين','themes'=>'موضوعًا','lessons'=>'درسًا',
    'c2t'=>'الامتحان الرقمي','c2d'=>'امتحان رقمي كامل مثل يوم البكالوريا: أسئلة، توقيت وتصحيح فوري مع العلامة.',
    'c2b'=>'بدء الامتحان الرقمي',
    'c3t'=>'التحضير للامتحان','c3d'=>'امتحانات البكالوريا الرسمية في الألمانية من 2014 إلى 2026 مع التصحيح — تدرّب عليها هنا.',
    'c3b'=>'فتح امتحانات البكالوريا',
    'lockT'=>'التمارين للمشتركين فقط','lockD'=>'اشترك في دورة البكالوريا 3AS لفتح كل التمارين والنقاط.','lockB'=>'عرض الأسعار',
] : [
    'pageTitle'=>'Übungen — Deutsch Bac','eyebrow'=>'3. Klasse · 3AS','heading'=>'Übungen',
    'sub'=>'Übe hier alle Bac-Lektionen: Übungen nach Themen mit Punkten, die Bac-Prüfungen 2014–2026 und das Digital Examen zur Vorbereitung.',
    'myPoints'=>'Meine Punkte 3AS','lessonsDone'=>'Lektionen gemacht','of'=>'von',
    'c1t'=>'Übungen nach Themen','c1d'=>'Übungen zu allen 53 Lektionen: Textverständnis, Grammatik und Wortschatz. Punkte zählen beim ersten Versuch.',
    'c1b'=>'Übungen öffnen','themes'=>'Themen','lessons'=>'Lektionen',
    'c2t'=>'Digital Examen','c2d'=>'Digital Examen wie am Bac-Tag: Fragen, Timer und sofortige Korrektur mit Note.',
    'c2b'=>'Digital Examen starten',
    'c3t'=>'Prüfungsvorbereitung','c3d'=>'Die offiziellen Bac-Prüfungen Deutsch von 2014 bis 2026 mit Musterlösung — hier übst du mit den echten Prüfungen.',
    'c3b'=>'Bac-Prüfungen öffnen',
    'lockT'=>'Übungen nur für Käufer','lockD'=>'Kaufe den BAC-Kurs 3AS, um alle Übungen und Punkte freizuschalten.','lockB'=>'Preise ansehen',
];
function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="<?= h($currentLang) ?>"<?= $istAr ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($tt['pageTitle']) ?></title>
<style>
:root{--bg:#F5F7FB;--ink:#14213D;--soft:#5B6B82;--blue:#1D4ED8;--navy:#0B1F3A;--gold:#D9A441;--green:#1E7A4F;--line:#E2E8F0;--white:#fff}
*{box-sizing:border-box;margin:0;padding:0}
body{font-family:system-ui,sans-serif;background:var(--bg);color:var(--ink);min-height:100vh}
.wrap{max-width:960px;margin:0 auto;padding:36px 24px 64px}
.eyebrow{font-size:13px;font-weight:700;letter-spacing:.04em;text-transform:uppercase;color:var(--blue)}
h1{font-size:28px;margin-top:4px}.sub{margin-top:8px;color:var(--soft);font-size:15px;max-width:680px;line-height:1.55}
.points-bar{margin-top:20px;background:var(--navy);color:#fff;border-radius:16px;padding:18px 22px;display:flex;gap:28px;flex-wrap:wrap;align-items:center}
.points-bar .num{font-size:26px;font-weight:800;color:var(--gold)}
.points-bar .lbl{font-size:13px;opacity:.85}
.grid{display:grid;grid-template-columns:repeat(3,1fr);gap:16px;margin-top:22px}
@media(max-width:860px){.grid{grid-template-columns:1fr}}
.card{background:var(--white);border:1px solid var(--line);border-radius:16px;padding:22px;display:flex;flex-direction:column;gap:10px}
.card h3{font-size:17px}.card p{color:var(--soft);font-size:14px;line-height:1.55;flex:1}
.meta{font-size:13px;font-weight:700;color:var(--blue)}
.btn{display:inline-flex;align-items:center;justify-content:center;padding:11px 16px;border-radius:10px;background:var(--blue);color:#fff;font-weight:700;font-size:14px;text-decoration:none}
.btn:hover{background:var(--navy)}
.btn.gold{background:var(--gold);color:var(--navy)}
.lock{margin-top:22px;background:#FFF8E6;border:1px solid var(--gold);border-radius:16px;padding:20px 22px}
.lock h3{font-size:16px}.lock p{color:var(--soft);font-size:14px;margin:6px 0 12px;line-height:1.55}
@media(max-width:600px){.wrap{padding:26px 16px 48px}}
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<main class="wrap">
  <div class="eyebrow"><?= h($tt['eyebrow']) ?></div>
  <h1><?= h($tt['heading']) ?></h1>
  <p class="sub"><?= h($tt['sub']) ?></p>

  <div class="points-bar">
    <div><div class="num"><?= (int)$punkte['total'] ?></div><div class="lbl"><?= h($tt['myPoints']) ?></div></div>
    <div><div class="num"><?= (int)$punkte['lessons'] ?> / <?= (int)$lektionenAnzahl ?></div><div class="lbl"><?= h($tt['lessonsDone']) ?></div></div>
  </div>

  <?php if (!$darfUeben): ?>
  <div class="lock">
    <h3><?= h($tt['lockT']) ?></h3>
    <p><?= h($tt['lockD']) ?></p>
    <a class="btn gold" href="kurse.php"><?= h($tt['lockB']) ?></a>
  </div>
  <?php endif; ?>

  <section class="grid">
    <div class="card">
      <h3><?= h($tt['c1t']) ?></h3>
      <p><?= h($tt['c1d']) ?></p>
      <div class="meta"><?= (int)$themenAnzahl ?> <?= h($tt['themes']) ?> · <?= (int)$lektionenAnzahl ?> <?= h($tt['lessons']) ?></div>
      <a class="btn" href="uebungen-themen.php"><?= h($tt['c1b']) ?></a>
    </div>
    <div class="card">
      <h3><?= h($tt['c2t']) ?></h3>
      <p><?= h($tt['c2d']) ?></p>
      <div class="meta">Digital Examen 3AS</div>
      <a class="btn" href="digital-examen.php"><?= h($tt['c2b']) ?></a>
    </div>
    <div class="card">
      <h3><?= h($tt['c3t']) ?></h3>
      <p><?= h($tt['c3d']) ?></p>
      <div class="meta">2014 – 2026</div>
      <a class="btn" href="bac-aufgaben.php"><?= h($tt['c3b']) ?></a>
    </div>
  </section>

</main>
</body>
</html>
