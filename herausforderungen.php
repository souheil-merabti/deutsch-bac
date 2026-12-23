<?php
declare(strict_types=1);

/**
 * Herausforderung – Bestenliste.
 *
 * Alle Schüler sehen hier die Rangliste der Punkte (Tabelle
 * exercise_results, pro Lektion zaehlt das BESTE Ergebnis – gespeichert
 * von save-score.php). Wer die meisten Punkte hat, steht oben und gewinnt.
 * Es werden nur Namen gezeigt, keine E-Mail-Adressen.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/points.php';

requireAuth('login.php');

$user = currentUser();
$activePage = 'herausforderungen';

// Bereich der Rangliste: GET-Parameter, sonst zuletzt benutzte Klasse.
$bereichWahl = punkteBereichNormalisieren((string) ($_GET['bereich'] ?? ''))
    ?? ((($_SESSION['bereich'] ?? '3as') === '2as') ? '2as' : '3as');
$bereich = $bereichWahl; // Menü zeigt dieselbe Klasse
$bereichLabel = $bereichWahl === '2as' ? '2AS' : '3AS';

$pdo = db();
punkteBereichSpalteSichern($pdo);

// Gesamtpunkte, die man in diesem Bereich erreichen kann (gleiche Zaehlung
// wie save-score.php).
$gesamtMoeglich = 0;
try {
    if ($bereichWahl === '2as') {
        $uebCfg2as = require __DIR__ . '/uebungen-2as-config.php';
        foreach ($uebCfg2as as $lektionCfg) {
            foreach (($lektionCfg['uebungen'] ?? []) as $u) {
                $typ = (string) ($u['typ'] ?? '');
                if ($typ === 'zuordnung') {
                    $gesamtMoeglich += count($u['loesung'] ?? []);
                } elseif ($typ !== 'schreiben' && $typ !== 'selbstkontrolle') {
                    $gesamtMoeglich += count($u['items'] ?? []);
                }
            }
        }
    } else {
        $uebCfg = require __DIR__ . '/uebungen-lektion-config.php';
        foreach ($uebCfg as $ex) {
            foreach (['multiple_choice', 'richtig_falsch', 'lueckentext', 'kurze_antwort', 'satzbildung'] as $k) {
                $gesamtMoeglich += count($ex[$k] ?? []);
            }
            $gesamtMoeglich += count($ex['zuordnung']['left'] ?? []);
            $gesamtMoeglich += count($ex['textverstaendnis']['rf'] ?? []) + count($ex['textverstaendnis']['fragen'] ?? []);
            if (!empty($ex['schreibaufgabe']['pruefpunkte'])) {
                $gesamtMoeglich += count($ex['schreibaufgabe']['pruefpunkte']) + 1;
            }
        }
    }
} catch (Throwable $e) {
    $gesamtMoeglich = 0;
}

// Rangliste laden (fehlende Tabelle / DB-Fehler = leere Liste).
$rangliste = [];
try {
    $stmt = $pdo->prepare(
        'SELECT r.user_id, u.name AS name, SUM(r.best_score) AS punkte, COUNT(*) AS lektionen
         FROM exercise_results r
         JOIN users u ON u.id = r.user_id
         WHERE r.bereich = :bereich
         GROUP BY r.user_id, u.name
         ORDER BY punkte DESC, lektionen DESC, u.name ASC
         LIMIT 100'
    );
    $stmt->execute(['bereich' => $bereichWahl]);
    foreach ($stmt->fetchAll() as $row) {
        $rangliste[] = [
            'user_id'   => (int) $row['user_id'],
            'name'      => (string) $row['name'],
            'punkte'    => (int) $row['punkte'],
            'lektionen' => (int) $row['lektionen'],
        ];
    }
} catch (Throwable $e) {
    $rangliste = [];
}

// Eigenen Platz bestimmen (auch wenn man nicht in den Top 100 ist).
$meinPlatz   = 0;
$meinePunkte = 0;
foreach ($rangliste as $i => $eintrag) {
    if ($eintrag['user_id'] === (int) $user['id']) {
        $meinPlatz   = $i + 1;
        $meinePunkte = $eintrag['punkte'];
        break;
    }
}
if ($meinPlatz === 0) {
    try {
        $stmt = $pdo->prepare('SELECT COALESCE(SUM(best_score), 0) FROM exercise_results WHERE user_id = :uid AND bereich = :bereich');
        $stmt->execute(['uid' => (int) $user['id'], 'bereich' => $bereichWahl]);
        $meinePunkte = (int) $stmt->fetchColumn();
        if ($meinePunkte > 0) {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM (
                     SELECT user_id, SUM(best_score) AS s FROM exercise_results WHERE bereich = :bereich GROUP BY user_id
                 ) x WHERE x.s > :meine'
            );
            $stmt->bindValue(':bereich', $bereichWahl);
            $stmt->bindValue(':meine', $meinePunkte, PDO::PARAM_INT);
            $stmt->execute();
            $meinPlatz = (int) $stmt->fetchColumn() + 1;
        }
    } catch (Throwable $e) {
        $meinPlatz = 0;
    }
}

?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Herausforderung – Bestenliste — Deutsch Bac</title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --line:#D8D9D2; --white:#FFFFFF; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }
.wrap{ max-width:880px; margin:0 auto; padding:40px 24px 64px; }
.page-head{ margin-bottom:8px; }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
h1{ font-size:25px; line-height:1.25; font-weight:700; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; line-height:1.6; max-width:640px; }
.empty-state{ margin-top:28px; padding:28px 24px; background:var(--white); border:1px solid var(--line); border-radius:12px; text-align:center; }
.empty-state h2{ font-size:16px; margin-bottom:8px; }
.empty-state p{ color:var(--ink-soft); font-size:14px; line-height:1.6; }
.mein-stand{
  margin-top:22px; padding:14px 18px; background:var(--white); border:1px solid var(--line);
  border-left:4px solid var(--prussian); border-radius:10px;
  display:flex; flex-wrap:wrap; gap:6px 26px; align-items:center; font-size:14.5px;
}
.mein-stand .wert{ font-weight:700; color:var(--prussian); }
.mein-stand a{ color:var(--prussian); font-weight:600; }
.rang-table{ width:100%; border-collapse:collapse; background:var(--white); border:1px solid var(--line); border-radius:12px; overflow:hidden; margin-top:22px; }
.rang-table th, .rang-table td{ text-align:left; padding:11px 16px; font-size:14.5px; border-bottom:1px solid #E7E8E1; }
.rang-table th{ font-size:12px; font-weight:600; text-transform:uppercase; letter-spacing:.05em; color:var(--ink-soft); background:#FAFAF7; }
.rang-table tr:last-child td{ border-bottom:none; }
.rang-table td.platz{ font-weight:700; color:var(--ink-soft); width:70px; }
.rang-table tr.top td.platz{ color:var(--prussian); }
.rang-table td.punkte{ font-weight:700; color:var(--prussian); text-align:right; }
.rang-table th.rechts{ text-align:right; }
.rang-table tr.ich td{ background:#F2F6FB; }
.du-badge{ color:var(--prussian); font-size:12px; font-weight:700; margin-left:8px; }
.bereich-wahl{ display:inline-flex; gap:4px; margin-top:18px; padding:4px; background:#EEF2F8; border-radius:14px; }
.bereich-wahl a{ padding:10px 26px; border-radius:11px; font-weight:800; font-size:15px; color:#5B6B82; text-decoration:none; }
.bereich-wahl a.aktiv{ background:#1D4ED8; color:#fff; box-shadow:0 4px 14px rgba(29,78,216,.35); }
.regeln{ margin-top:20px; font-size:13.5px; color:var(--ink-soft); line-height:1.7; max-width:640px; }
@media (max-width:600px){ .wrap{ padding:28px 16px 48px; } }
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <div class="page-head">
      <div class="eyebrow">Üben</div>
      <h1 class="page-title">Herausforderung – Bestenliste <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?></h1>
      <p class="sub">
        Die Rangliste zeigt die <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?>-Punkte aller Schüler aus den Übungen. Pro Lektion zählt das beste Ergebnis –
        wer eine Lektion wiederholt und sich verbessert, steigt in der Tabelle.<?php if ($gesamtMoeglich > 0): ?> In <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?> sind insgesamt <?= (int) $gesamtMoeglich ?> Punkte möglich.<?php endif; ?>
      </p>
      <div class="bereich-wahl" role="group" aria-label="3AS / 2AS">
        <a href="herausforderungen.php?bereich=3as"<?= $bereichWahl === '3as' ? ' class="aktiv" aria-current="true"' : '' ?>>3AS · Bac</a>
        <a href="herausforderungen.php?bereich=2as"<?= $bereichWahl === '2as' ? ' class="aktiv" aria-current="true"' : '' ?>>2AS</a>
      </div>
    </div>

    <?php if ($meinPlatz > 0): ?>
      <div class="mein-stand">
        <span>Dein Platz: <span class="wert"><?= (int) $meinPlatz ?></span></span>
        <span>Deine <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?>-Punkte: <span class="wert"><?= (int) $meinePunkte ?></span></span>
      </div>
    <?php else: ?>
      <div class="mein-stand">
        <span>Du hast in <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?> noch keine Punkte.</span>
        <span><a href="<?= $bereichWahl === '2as' ? '2as-uebungen.php?alle=1' : 'uebungen.php' ?>">Zu den Übungen</a></span>
      </div>
    <?php endif; ?>

    <?php if ($rangliste === []): ?>
      <div class="empty-state">
        <h2>Noch keine Punkte vergeben</h2>
        <p>Sei der Erste in <?= htmlspecialchars($bereichLabel, ENT_QUOTES, 'UTF-8') ?>: Mache Übungen, sammle Punkte und stehe als Erster in der Bestenliste!</p>
      </div>
    <?php else: ?>
      <table class="rang-table">
        <thead>
          <tr><th>Platz</th><th>Name</th><th>Lektionen</th><th class="rechts">Punkte</th></tr>
        </thead>
        <tbody>
          <?php foreach ($rangliste as $i => $e): ?>
            <?php $klassen = trim(($e['user_id'] === (int) $user['id'] ? 'ich ' : '') . ($i < 3 ? 'top' : '')); ?>
            <tr<?= $klassen !== '' ? ' class="' . $klassen . '"' : '' ?>>
              <td class="platz"><?= (int) ($i + 1) ?>.</td>
              <td><?= htmlspecialchars($e['name'], ENT_QUOTES, 'UTF-8') ?><?= $e['user_id'] === (int) $user['id'] ? '<span class="du-badge">(Du)</span>' : '' ?></td>
              <td><?= (int) $e['lektionen'] ?></td>
              <td class="punkte"><?= (int) $e['punkte'] ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>

      <p class="regeln">
        So funktioniert es: Jede Übung gibt Punkte – aber nur beim <strong>ersten Prüfen</strong>. Danach siehst du
        die Lösungen und kannst ohne Punkte weiter üben. Pro Lektion zählt dein bestes Ergebnis: Wenn du die
        Lektion später neu versuchst, kannst du deinen Rekord verbessern. Auch die Schreibaufgabe gibt automatisch Punkte.
      </p>
    <?php endif; ?>
  </main>
</body>
</html>
