<?php
declare(strict_types=1);

/**
 * Admin – Lektions-Texte bearbeiten (neues Lektions-Modell).
 *
 * Jede BAC-Lektion kann EINEN Lesetext haben (Tabelle "lektionstexte").
 * Hat eine Lektion einen Text, zeigt die Lektionsseite nur noch:
 * Textblatt + Video 1 (Text lesen & Wortschatz) + Video 2 (Fragen zum
 * Text beantworten) + Uebungen. Ohne Text gilt der alte Inhalt weiter.
 *
 * Zugriff nur fuer ADMIN_EMAILS (.env), wie alle Admin-Seiten.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/config/texte.php';

$user = requireAdmin();

$currentLang = currentLanguage();
$activePage  = null;

// Alle BAC-Lektionen aus dem Lehrplan (eine Zeile pro Lektion).
$lehrplan       = require __DIR__ . '/lehrplan-config.php';
$erklaerungCfg  = require __DIR__ . '/erklaerung-config.php';
$alleLektionen  = []; // nr => ['titel' => string, 'thema' => string]
foreach (($lehrplan['teile'] ?? []) as $teil) {
    foreach (($teil['themen'] ?? []) as $thema) {
        [$von, $bis] = $thema['lessons'];
        for ($nr = (int) $von; $nr <= (int) $bis; $nr++) {
            $alleLektionen[$nr] = [
                'titel'    => (string) ($erklaerungCfg[$nr]['title'] ?? ('Lektion ' . $nr)),
                'thema'    => (string) ($thema['title'] ?? ''),
                'themaKey' => (string) ($thema['key'] ?? ''),
            ];
        }
    }
}
ksort($alleLektionen);

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $_SESSION['admin_flash'] = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.'];
    } else {
        $aktion  = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
        $lektion = (int) ($_POST['lektion'] ?? 0);
        try {
            if ($aktion === 'speichern' && isset($alleLektionen[$lektion])) {
                $titel = trim(is_string($_POST['titel'] ?? null) ? $_POST['titel'] : '');
                $text  = trim(is_string($_POST['text'] ?? null) ? $_POST['text'] : '');
                if ($text === '') {
                    $_SESSION['admin_flash'] = ['fehler', 'Der Text darf nicht leer sein. Zum Entfernen bitte „Text löschen“ nutzen.'];
                } else {
                    $ok = lektionsTextSpeichern($lektion, $titel, $text);
                    $_SESSION['admin_flash'] = $ok
                        ? ['ok', 'Text für Lektion ' . $lektion . ' gespeichert. Er ist sofort auf der Lektionsseite sichtbar.']
                        : ['fehler', 'Speichern hat nicht geklappt.'];
                }
            } elseif ($aktion === 'loeschen' && isset($alleLektionen[$lektion])) {
                $ok = lektionsTextLoeschen($lektion);
                $_SESSION['admin_flash'] = $ok
                    ? ['ok', 'Text für Lektion ' . $lektion . ' gelöscht. Es gilt wieder der bisherige Inhalt' . (lektionTextStandard($lektion) !== null ? ' bzw. der Standard-Text.' : '.')]
                    : ['fehler', 'Löschen hat nicht geklappt.'];
            } else {
                $_SESSION['admin_flash'] = ['fehler', 'Unbekannte Aktion.'];
            }
        } catch (Throwable $e) {
            error_log('admin-texte.php: ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.'];
        }
    }
}

$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$fehler = null;
if (is_array($meldung) && ($meldung[0] ?? '') === 'fehler') {
    $fehler  = (string) ($meldung[1] ?? '');
    $meldung = null;
}

// Auswahl: welche Lektion wird bearbeitet?
$wahl = (int) ($_GET['lektion'] ?? $_POST['lektion'] ?? 0);
if (!isset($alleLektionen[$wahl])) {
    $wahl = 0;
}
$wahlText = $wahl > 0 ? lektionsText($wahl) : null;
$wahlInDb = $wahl > 0 && lektionsTextInDatenbank($wahl);
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Texte – Admin — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
<style>
/* Texte, koordiniert wie Kauefe/Schuelerprofil: Marineblau/Blau/Gold/Gruen */
.tx-table{ width:100%; border-collapse:collapse; background:#fff; border:1px solid #E2E8F0; border-radius:16px; overflow:hidden; margin:18px 0 28px; box-shadow:0 8px 22px rgba(11,31,58,.06); }
.tx-table th, .tx-table td{ text-align:left; padding:11px 12px; font-size:14px; border-bottom:1px solid #E2E8F0; vertical-align:top; }
.tx-table thead th{ background:#F5F7FB; color:#0B1F3A; font-size:12.5px; text-transform:uppercase; letter-spacing:.03em; }
.tx-table tbody tr:hover{ background:rgba(29,78,216,.04); }
.tx-table a{ color:#1D4ED8; font-weight:700; text-decoration:none; }
.tx-badge{ font-weight:800; font-size:12px; padding:4px 10px; border-radius:999px; background:#EEF2F8; color:#334155; white-space:nowrap; }
.tx-db{ background:#E2F2E8; color:#14663C; }
.tx-standard{ background:#FBF0DA; color:#8A5A00; }
.tx-form{ background:#fff; border:1px solid #E2E8F0; border-radius:20px; padding:22px; margin:18px 0; box-shadow:0 10px 28px rgba(11,31,58,.07); }
.tx-form h2{ color:#0B1F3A; font-size:19px; }
.tx-form label{ display:block; font-size:13.5px; font-weight:700; color:#334155; margin:14px 0 6px; }
.tx-form input[type="text"]{ width:100%; padding:11px 12px; border:1.5px solid #D8DEEA; border-radius:12px; font:inherit; }
.tx-form textarea{ width:100%; padding:11px 12px; border:1.5px solid #D8DEEA; border-radius:12px; font:inherit; font-size:14.5px; line-height:1.65; }
.tx-form input[type="text"]:focus-visible, .tx-form textarea:focus-visible{ outline:2px solid #1D4ED8; outline-offset:1px; }
.tx-btn{ display:inline-flex; align-items:center; min-height:44px; border:1.5px solid transparent; border-radius:12px; padding:0 20px; font:inherit; font-weight:700; font-size:14.5px; cursor:pointer; margin:16px 8px 0 0; text-decoration:none; }
.tx-btn.ok{ background:#1D4ED8; color:#fff; }
.tx-btn.ok:hover{ background:#0B1F3A; }
.tx-btn.nein{ background:#fff; color:#B42318; border-color:#F1B8B2; margin:0 0 18px; }
.tx-btn.nein:hover{ background:#FFF5F4; }
.tx-btn.ansehen{ background:#fff; color:#0B1F3A; border-color:#C7D2E4; }
.tx-btn.ansehen:hover{ background:#EEF2F8; }
.tx-hilfe{ font-size:13.5px; color:#64748B; margin-top:6px; line-height:1.55; }
tr.tx-aktiv td{ background:#FFF9EC; }
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'texte'; include __DIR__ . '/admin-nav.php'; ?>

  <header class="ad-head">
    <div class="ad-eyebrow">Admin</div>
    <h1>Lektions-Texte</h1>
  </header>

    <?php if ($meldung !== null): ?>
      <p class="ad-ok" role="status"><?= adminHtml((string) $meldung[1]) ?></p>
    <?php endif; ?>
    <?php if ($fehler !== null): ?>
      <p class="ad-error" role="alert"><?= adminHtml($fehler) ?></p>
    <?php endif; ?>

    <p class="ad-sub">
      Eine Lektion <strong>mit</strong> Text zeigt auf der Lektionsseite nur noch: das Textblatt,
      <strong>Video 1</strong> (Text lesen &amp; Wortschatz) und <strong>Video 2</strong> (Fragen zum Text beantworten).
      Eine Lektion <strong>ohne</strong> Text zeigt weiter den bisherigen Inhalt.
      Absätze trennst du mit einer Leerzeile.
    </p>

    <?php if ($wahl > 0): ?>
      <form class="tx-form" method="post" action="admin-texte.php?lektion=<?= (int) $wahl ?>">
        <?= csrf_field() ?>
        <input type="hidden" name="aktion" value="speichern">
        <input type="hidden" name="lektion" value="<?= (int) $wahl ?>">
        <h2>Lektion <?= (int) $wahl ?>: <?= adminHtml($alleLektionen[$wahl]['titel']) ?></h2>
        <p class="tx-hilfe">
          Status:
          <?php if ($wahlInDb): ?>
            <span class="tx-badge tx-db">Text in Datenbank</span> – deine gespeicherte Fassung ist aktiv.
          <?php elseif ($wahlText !== null): ?>
            <span class="tx-badge tx-standard">Standard-Text</span> – noch nicht von dir gespeichert; beim Speichern wird er deiner.
          <?php else: ?>
            Noch kein Text – die Lektion zeigt den bisherigen Inhalt.
          <?php endif; ?>
        </p>
        <label for="txTitel">Titel des Textes (Überschrift auf dem Textblatt)</label>
        <input type="text" id="txTitel" name="titel" value="<?= adminHtml((string) ($wahlText['titel'] ?? '')) ?>" placeholder="z. B. Die deutsche Wirtschaft">
        <label for="txText">Text</label>
        <textarea id="txText" name="text" rows="18" placeholder="Hier den Lesetext einfügen. Absätze mit einer Leerzeile trennen."><?= adminHtml((string) ($wahlText['text'] ?? '')) ?></textarea>
        <button type="submit" class="tx-btn ok">Text speichern</button>
        <a class="tx-btn ansehen" href="bac-erklaerung.php?thema=<?= adminHtml(rawurlencode($alleLektionen[$wahl]['themaKey'])) ?>&amp;lektion=<?= (int) $wahl ?>">Lektionsseite ansehen</a>
      </form>

      <?php if ($wahlInDb): ?>
        <form method="post" action="admin-texte.php" onsubmit="return confirm('Text wirklich löschen? Die Lektion zeigt dann wieder den bisherigen Inhalt.');">
          <?= csrf_field() ?>
          <input type="hidden" name="aktion" value="loeschen">
          <input type="hidden" name="lektion" value="<?= (int) $wahl ?>">
          <button type="submit" class="tx-btn nein">Text für Lektion <?= (int) $wahl ?> löschen</button>
        </form>
      <?php endif; ?>
    <?php endif; ?>

    <table class="tx-table">
      <thead>
        <tr><th>Nr.</th><th>Thema</th><th>Lektion</th><th>Status</th><th></th></tr>
      </thead>
      <tbody>
        <?php foreach ($alleLektionen as $nr => $info): ?>
          <?php
            $inDb     = lektionsTextInDatenbank((int) $nr);
            $hatStd   = lektionTextStandard((int) $nr) !== null;
          ?>
          <tr<?= $wahl === (int) $nr ? ' class="tx-aktiv"' : '' ?>>
            <td><?= (int) $nr ?></td>
            <td><?= adminHtml($info['thema']) ?></td>
            <td><?= adminHtml($info['titel']) ?></td>
            <td>
              <?php if ($inDb): ?>
                <span class="tx-badge tx-db">Text ✓ (Datenbank)</span>
              <?php elseif ($hatStd): ?>
                <span class="tx-badge tx-standard">Standard-Text</span>
              <?php else: ?>
                <span class="tx-badge">Alter Inhalt</span>
              <?php endif; ?>
            </td>
            <td><a href="admin-texte.php?lektion=<?= (int) $nr ?>">Bearbeiten</a></td>
          </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </main>
</body>
</html>
