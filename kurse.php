<?php
declare(strict_types=1);

/**
 * Kurs-Uebersicht (der koordinierte Einstieg, wie die Kursseite bei Udemy).
 *
 * Der Schueler sieht hier ZUERST beide Kurse (3AS/BAC und 2AS):
 *   - was der Kurs enthaelt (Lektionen / Einheiten)
 *   - was gratis ist: das 1. Video jeder Lektion / Einheit
 *   - was der Kurs kostet und ob er fuer ihn schon freigeschaltet ist
 *   - Buttons: "Lektionen oeffnen" (sofort, ohne Zahlung) und "Kaufen"
 *
 * Registrieren ist kostenlos und ohne Admin-Annahme: Nach der
 * Registrierung kann der Schueler sofort Lektionen oeffnen und die
 * Gratis-Videos sehen. Der Admin bestaetigt nur die BEZAHLUNG
 * (admin-kaeufe.php) – nicht den Zugang zu den Gratis-Inhalten.
 *
 * Unten gibt es ein TEST-Video (Beispiel-Datei, kein Kursinhalt),
 * damit Schueler und Admin sofort sehen koennen, wie Gratis-Video
 * und Sperre aussehen.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/zugang.php';

requireAuth('login.php');

$user    = currentUser();
$katalog = kursKatalog();

// Kurs-Umfang aus den zentralen Lehrplaenen zaehlen (nichts erfinden).
$bacLektionen = 0;
$bacPlan = require __DIR__ . '/lehrplan-config.php';
foreach (($bacPlan['teile'] ?? []) as $teil) {
    foreach (($teil['themen'] ?? []) as $thema) {
        [$von, $bis] = $thema['lessons'];
        $bacLektionen += ((int) $bis - (int) $von + 1);
    }
}
$as2Plan      = require __DIR__ . '/lehrplan-2as-config.php';
$as2Lektionen = count($as2Plan['lektionen'] ?? []);
$as2Einheiten = 0;
foreach (($as2Plan['lektionen'] ?? []) as $lektion2as) {
    $as2Einheiten += count($lektion2as['einheiten'] ?? []);
}

$kurse = [
    'bac' => [
        'titel'   => $katalog['bac']['titel'],
        'umfang'  => $bacLektionen . ' Lektionen, jeder Lektions-Abschnitt mit eigenem Video',
        'oeffnen' => 'bac-erklaerung.php',
    ],
    '2as' => [
        'titel'   => $katalog['2as']['titel'],
        'umfang'  => $as2Lektionen . ' Lektionen, ' . $as2Einheiten . ' Einheiten, jede Einheit mit eigenem Video',
        'oeffnen' => '2as-lektionen.php',
    ],
    'bundle' => [
        'titel'   => $katalog['bundle']['titel'],
        'umfang'  => 'Beide Kurse zusammen: BAC (3AS) + 2AS, alle Videos',
        'oeffnen' => 'bac-erklaerung.php',
    ],
];

// TEST-Video (oeffentliche Beispiel-Datei von MDN, KEIN Kursinhalt):
// Slot 1 zeigt, wie ein Gratis-Video aussieht, Slot 2 zeigt die Sperre
// bzw. das freigeschaltete Video – mit dem echten Kauf-Status des Users.
$testVideoUrl = 'https://interactive-examples.mdn.mozilla.net/media/cc0-videos/flower.mp4';
$testFrei     = darfVideoSehen($user, 'bac', 2); // Kauf-Status fuer Slot 2

function kurseH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Unsere Kurse — Deutsch Bac</title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --green:#0E4A2F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); }
.wrap{ max-width:900px; margin:0 auto; padding:32px 16px 64px; }
h1{ font-size:27px; margin-bottom:6px; }
.sub{ color:var(--ink-soft); margin-bottom:22px; line-height:1.55; }
.steps{ display:grid; grid-template-columns:repeat(auto-fit,minmax(190px,1fr)); gap:12px; margin-bottom:28px; }
.step{ background:var(--white); border:1px solid var(--line); border-radius:12px; padding:14px 16px; font-size:14px; line-height:1.5; }
.step strong{ display:block; margin-bottom:4px; }
.grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(255px,1fr)); gap:14px; margin-bottom:30px; }
.card{ background:var(--white); border:1.5px solid var(--line); border-radius:14px; padding:20px; }
.card.aktiv{ border-color:var(--green); }
.card h2{ font-size:17px; margin-bottom:6px; }
.umfang{ color:var(--ink-soft); font-size:14px; line-height:1.5; }
.preis{ font-size:24px; font-weight:700; color:var(--prussian); margin:10px 0 4px; }
.gratis{ font-size:13.5px; color:var(--green); font-weight:600; }
.badge{ display:inline-block; font-size:12px; font-weight:700; padding:3px 9px; border-radius:20px; background:#E7F0E9; color:var(--green); margin-top:8px; }
.badge.offen{ background:#FBF0DA; color:#7A5510; }
.btn{ display:block; text-align:center; padding:11px; border-radius:8px; background:var(--prussian); color:#fff; font-weight:600; text-decoration:none; margin-top:14px; }
.btn:hover{ background:var(--prussian-2); }
.btn.zweit{ background:var(--white); color:var(--prussian); border:1.5px solid var(--prussian); }
.testbox{ background:var(--white); border:1px solid var(--line); border-radius:14px; padding:20px; }
.testbox h2{ font-size:17px; margin-bottom:6px; }
.testbox p{ color:var(--ink-soft); font-size:14px; line-height:1.55; margin-bottom:14px; }
video{ width:100%; border-radius:10px; background:#000; }
.lock{ border:1.5px dashed var(--line); border-radius:10px; padding:18px; text-align:center; font-size:14.5px; line-height:1.6; }
a{ color:var(--prussian); }
</style>
<script src="assets/theme-init.js"></script>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="wrap">
  <h1>Unsere Kurse: BAC (3AS) und 2AS</h1>
  <p class="sub">So funktioniert es – ganz ohne Warten: Du musst <strong>nicht</strong> erst bezahlt haben, um die Lektionen zu finden.
  Oeffne einen Kurs, sieh dir in jeder Lektion das <strong>erste Video gratis</strong> an – und kaufe den Kurs erst, wenn du alle Videos sehen willst.</p>

  <div class="steps">
    <div class="step"><strong>1. Registrieren (gratis)</strong>Dein Konto ist sofort aktiv – keine Annahme durch den Admin noetig.</div>
    <div class="step"><strong>2. Lektionen oeffnen</strong>Alle Lektionen von 3AS und 2AS sind sofort sichtbar.</div>
    <div class="step"><strong>3. Gratis-Video sehen</strong>Das 1. Video jeder Lektion / Einheit ist kostenlos.</div>
    <div class="step"><strong>4. Kurs kaufen</strong>Ab Video 2 brauchst du den Kurs. Nach deiner Zahlung schaltet der Admin alle Videos fuer 12 Monate frei.</div>
  </div>

  <div class="grid">
    <?php foreach ($kurse as $kursKey => $kursInfo): ?>
      <?php $aktiv = hatAktivenKauf($user, $kursKey); ?>
      <div class="card<?= $aktiv ? ' aktiv' : '' ?>">
        <h2><?= kurseH($kursInfo['titel']) ?></h2>
        <p class="umfang"><?= kurseH($kursInfo['umfang']) ?></p>
        <div class="preis"><?= kurseH(number_format((int) $katalog[$kursKey]['preis'], 0, ',', ' ')) ?> DZD</div>
        <p class="gratis">1. Video jeder Lektion: gratis</p>
        <?php if ($aktiv): ?>
          <span class="badge">Fuer dich freigeschaltet ✓</span>
        <?php else: ?>
          <span class="badge offen">Nur Gratis-Videos offen</span>
        <?php endif; ?>
        <a class="btn" href="<?= kurseH($kursInfo['oeffnen']) ?>">Lektionen oeffnen</a>
        <?php if (!$aktiv): ?>
          <a class="btn zweit" href="kaufen.php?kurs=<?= kurseH($kursKey) ?>">Kurs kaufen</a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div class="testbox">
    <h2>Test: So sieht ein Gratis-Video aus (Video 1)</h2>
    <p>Das ist nur eine Beispiel-Datei zum Testen, kein Kursinhalt. Genau so spielt spaeter das erste echte Video jeder Lektion ab:</p>
    <video controls preload="metadata" playsinline src="<?= kurseH($testVideoUrl) ?>"></video>

    <h2 style="margin-top:24px;">Test: So sieht Video 2 aus</h2>
    <?php if ($testFrei): ?>
      <p>Du hast den BAC-Kurs (oder das Bundle) gekauft – darum spielt auch dieses Test-Video bei dir ab:</p>
      <video controls preload="metadata" playsinline src="<?= kurseH($testVideoUrl) ?>"></video>
    <?php else: ?>
      <p>Du hast den Kurs noch nicht gekauft – darum ist dieses Test-Video gesperrt, genau wie alle echten Videos ab Nr. 2:</p>
      <div class="lock">🔒 <strong>Dieses Video ist im Kurs enthalten.</strong><br>
      <a href="kaufen.php?kurs=bac">BAC-Kurs kaufen / freischalten &rarr;</a></div>
    <?php endif; ?>
  </div>

  <p style="margin-top:24px;"><a href="bac-erklaerung.php">Zu den BAC-Lektionen (3AS)</a> · <a href="2as-lektionen.php">Zu den 2AS-Lektionen</a> · <a href="kaufen.php">Kaufen / meine Kaeufe</a></p>
</div>
</body>
</html>
