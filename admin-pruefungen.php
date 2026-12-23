<?php
declare(strict_types=1);

/**
 * Admin – Digital Examen: pro Stufe (2AS / 3AS) und Semester 2 Devoirs + 2 Examen als PDF verwalten.
 * Pro Platz: Titel (optional), Prüfungs-PDF, Korrektur-PDF (optional), "für Schüler sichtbar".
 * Die Schüler sehen die Plätze in digital-examen.php. Zugriff: nur Admins (requireAdmin).
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/pruefungen-lib.php';

$user        = requireAdmin();
$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$pdo         = db();

$stufen    = pruefungStufen();
$stufeKey  = strtolower(is_string($_GET['stufe'] ?? null) ? $_GET['stufe'] : '');
if (!isset($stufen[$stufeKey])) {
    $stufeKey = '2as';
}
$tabelleOk = pruefungenTabelle($pdo);

/** Kurzer Name eines Platzes, z. B. "Semester 1 · Devoir 2". */
function pruefungSlotName(array $slot): string
{
    return 'Semester ' . (int) $slot['semester'] . ' · ' . ($slot['typ'] === 'examen' ? 'Examen' : 'Devoir') . ' ' . (int) $slot['nr'];
}

/* ------------------------------------------------------------------ Speichern (POST) */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $postStufe = strtolower(is_string($_POST['stufe'] ?? null) ? $_POST['stufe'] : '');
    if (!isset($stufen[$postStufe])) {
        $postStufe = '2as';
    }
    $semester = (int) (is_string($_POST['semester'] ?? null) ? $_POST['semester'] : 0);
    $typ      = is_string($_POST['typ'] ?? null) ? $_POST['typ'] : '';
    $nr       = (int) (is_string($_POST['nr'] ?? null) ? $_POST['nr'] : 0);
    $key      = 's' . $semester . '-' . $typ . '-' . $nr;
    $gueltig  = in_array($key, array_column(pruefungSlots(), 'key'), true);
    $flash    = ['fehler', 'Das hat nicht geklappt.'];

    if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $flash = ['fehler', 'Die Dateien sind zu groß für die Server-Einstellungen (post_max_size = ' . ini_get('post_max_size')
            . ', upload_max_filesize = ' . ini_get('upload_max_filesize') . '). Erhöhe beide Werte in php.ini und starte Apache neu.'];
    } elseif (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $flash = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.'];
    } elseif (!$tabelleOk) {
        $flash = ['fehler', 'Die Datenbank-Tabelle für Prüfungen konnte nicht angelegt werden (fehlende Rechte?). Details im PHP-Fehlerprotokoll.'];
    } elseif (!$gueltig) {
        $flash = ['fehler', 'Unbekannter Platz.'];
    } else {
        $alle      = pruefungenLaden($pdo, $postStufe);
        $alt       = $alle[$key] ?? ['titel' => '', 'datei' => '', 'korrektur' => '', 'veroeffentlicht' => false];
        $titel     = is_string($_POST['titel'] ?? null) ? trim(mb_substr($_POST['titel'], 0, 200, 'UTF-8')) : '';
        $datei     = (string) $alt['datei'];
        $korrektur = (string) $alt['korrektur'];
        $meldungen = [];

        // 1) Entfernen
        if (!empty($_POST['datei_loeschen']) && $datei !== '') {
            pruefungDateiLoeschen($datei);
            $datei = '';
        }
        if (!empty($_POST['korrektur_loeschen']) && $korrektur !== '') {
            pruefungDateiLoeschen($korrektur);
            $korrektur = '';
        }

        // 2) Neue Dateien
        foreach (['datei' => 'aufgabe', 'korrektur' => 'korrektur'] as $feld => $teil) {
            $f = $_FILES[$feld] ?? null;
            if (!is_array($f) || (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $r = pruefungPdfHochladen($f, $postStufe, $semester, $typ, $nr, $teil);
            if ($r['fehler'] !== '') {
                $meldungen[] = ($feld === 'datei' ? 'Prüfung' : 'Korrektur') . ': ' . $r['fehler'];
            } elseif ($feld === 'datei') {
                $datei = $r['name'];
            } else {
                $korrektur = $r['name'];
            }
        }

        // 3) Sichtbarkeit: nur mit Prüfungs-PDF
        $sichtbar = !empty($_POST['veroeffentlicht']);
        if ($sichtbar && $datei === '') {
            $sichtbar    = false;
            $meldungen[] = 'Zum Veröffentlichen braucht dieser Platz eine Prüfungs-PDF. Der Platz ist (noch) nicht sichtbar.';
        }

        try {
            pruefungSpeichern($pdo, $postStufe, $semester, $typ, $nr, $titel, $datei, $korrektur, $sichtbar);
            $flash = $meldungen === []
                ? ['ok', 'Gespeichert: ' . pruefungSlotName(['semester' => $semester, 'typ' => $typ, 'nr' => $nr]) . '.']
                : ['fehler', implode(' ', $meldungen)];
        } catch (Throwable $e) {
            error_log('admin-pruefungen.php: ' . $e->getMessage());
            $flash = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.'];
        }
    }
    $_SESSION['admin_flash'] = $flash;
    header('Location: admin-pruefungen.php?stufe=' . $postStufe . ($gueltig ? '#' . $key : ''));
    exit;
}

$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

/* ------------------------------------------------------------------ Daten für die Anzeige */

$zeilen = $tabelleOk ? pruefungenLaden($pdo, $stufeKey) : [];
$slots  = pruefungSlots();

/** Wie viele Plätze einer Stufe sind für Schüler sichtbar? */
$zaehler = [];
foreach (array_keys($stufen) as $k) {
    $n = 0;
    foreach ($tabelleOk ? pruefungenLaden($pdo, $k) : [] as $z) {
        if ($z['veroeffentlicht'] && $z['datei'] !== '') {
            $n++;
        }
    }
    $zaehler[$k] = $n;
}
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin – Prüfungen — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'pruefungen'; include __DIR__ . '/admin-nav.php'; ?>

  <header class="ad-head">
    <div class="ad-eyebrow">Admin</div>
    <h1>Digital Examen</h1>
    <p class="ad-sub">Pro Semester gibt es 2 Devoirs und 2 Examen. Lade für jeden Platz die Prüfung als PDF hoch
      (und, wenn du magst, die Korrektur) und stelle ihn dann auf „sichtbar“. Schüler sehen die Prüfungen
      auf der Seite „Digital Examen“; unsichtbare Plätze zeigen dort „Folgt in Kürze“.</p>
    <p class="ad-hint">Maximal <?= (int) (PRUEFUNG_MAX_BYTES / 1048576) ?> MB pro PDF. Server-Grenze für Uploads:
      <strong><?= adminHtml((string) ini_get('upload_max_filesize')) ?></strong> pro Datei.
      Die PDFs sind nur nach dem Login abrufbar, nicht über einen offenen Link.</p>
  </header>

  <?php if ($meldung !== null): ?>
    <p class="<?= ($meldung[0] ?? '') === 'ok' ? 'ad-ok' : 'ad-error' ?>" role="status"><?= adminHtml((string) ($meldung[1] ?? '')) ?></p>
  <?php endif; ?>

  <?php if (!$tabelleOk): ?>
    <p class="ad-error">Die Tabelle <code>pruefungen</code> konnte nicht angelegt werden. Prüfe die Datenbank-Rechte (CREATE).</p>
  <?php endif; ?>

  <p class="ad-hint"><strong>Neu für 2AS:</strong> Interaktive Prüfungen (2 pro Semester, mit Fragen, Note /20 und Punkten)
    verwaltest du hier: <a href="admin-pruefungen-2as.php">Prüfungen 2AS öffnen</a>. Unten bleiben die PDF-Plätze.</p>

  <nav class="ad-filterleiste ad-stufen" aria-label="Stufe wählen">
    <?php foreach ($stufen as $k => $label): ?>
      <a class="ad-chip-link<?= $k === $stufeKey ? ' is-active' : '' ?>" href="admin-pruefungen.php?stufe=<?= adminHtml($k) ?>"<?= $k === $stufeKey ? ' aria-current="true"' : '' ?>><?= adminHtml($label) ?> (<?= (int) $zaehler[$k] ?> von <?= count($slots) ?> sichtbar)</a>
    <?php endforeach; ?>
  </nav>

  <?php foreach ([1, 2] as $semester): ?>
    <section class="ad-panel" aria-labelledby="sem<?= $semester ?>">
      <h2 id="sem<?= $semester ?>">Semester <?= $semester ?></h2>
      <div class="ad-slotgrid">
        <?php foreach ($slots as $slot): ?>
          <?php
            if ($slot['semester'] !== $semester) {
                continue;
            }
            $z        = $zeilen[$slot['key']] ?? ['id' => 0, 'titel' => '', 'datei' => '', 'korrektur' => '', 'veroeffentlicht' => false];
            $name     = ($slot['typ'] === 'examen' ? 'Examen' : 'Devoir') . ' ' . $slot['nr'];
            $sichtbar = $z['veroeffentlicht'] && $z['datei'] !== '';
          ?>
          <form method="post" action="admin-pruefungen.php?stufe=<?= adminHtml($stufeKey) ?>" enctype="multipart/form-data" class="ad-slot" id="<?= adminHtml($slot['key']) ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="stufe" value="<?= adminHtml($stufeKey) ?>">
            <input type="hidden" name="semester" value="<?= (int) $slot['semester'] ?>">
            <input type="hidden" name="typ" value="<?= adminHtml($slot['typ']) ?>">
            <input type="hidden" name="nr" value="<?= (int) $slot['nr'] ?>">

            <div class="ad-slot-kopf">
              <h3><?= adminHtml($name) ?></h3>
              <?php if ($sichtbar): ?>
                <span class="sp-status sp-status-aktiv"><span aria-hidden="true">●</span> Sichtbar</span>
              <?php elseif ($z['datei'] !== ''): ?>
                <span class="sp-status sp-status-none"><span aria-hidden="true">●</span> Nicht sichtbar</span>
              <?php else: ?>
                <span class="sp-status sp-status-none"><span aria-hidden="true">●</span> Leer</span>
              <?php endif; ?>
            </div>

            <label class="ad-feldlabel" for="t-<?= adminHtml($slot['key']) ?>">Titel (optional)</label>
            <input class="ad-input" type="text" id="t-<?= adminHtml($slot['key']) ?>" name="titel" maxlength="200"
                   value="<?= adminHtml($z['titel']) ?>" placeholder="z. B. Das Passiv und Relativsätze">

            <label class="ad-feldlabel" for="d-<?= adminHtml($slot['key']) ?>">Prüfung (PDF)</label>
            <input class="ad-input ad-input-datei" type="file" accept="application/pdf,.pdf" id="d-<?= adminHtml($slot['key']) ?>" name="datei">
            <?php if ($z['datei'] !== ''): ?>
              <p class="ad-slot-datei">PDF vorhanden ·
                <a href="pruefung-datei.php?id=<?= (int) $z['id'] ?>" target="_blank" rel="noopener">ansehen</a>
                · <label><input type="checkbox" name="datei_loeschen" value="1"> entfernen</label></p>
            <?php endif; ?>

            <label class="ad-feldlabel" for="k-<?= adminHtml($slot['key']) ?>">Korrektur (PDF, optional)</label>
            <input class="ad-input ad-input-datei" type="file" accept="application/pdf,.pdf" id="k-<?= adminHtml($slot['key']) ?>" name="korrektur">
            <?php if ($z['korrektur'] !== ''): ?>
              <p class="ad-slot-datei">PDF vorhanden ·
                <a href="pruefung-datei.php?id=<?= (int) $z['id'] ?>&amp;teil=korrektur" target="_blank" rel="noopener">ansehen</a>
                · <label><input type="checkbox" name="korrektur_loeschen" value="1"> entfernen</label></p>
            <?php endif; ?>

            <p class="ad-slot-sichtbar"><label><input type="checkbox" name="veroeffentlicht" value="1"<?= $z['veroeffentlicht'] ? ' checked' : '' ?>>
              Für Schüler sichtbar</label></p>

            <button type="submit" class="ad-btn">Speichern</button>
          </form>
        <?php endforeach; ?>
      </div>
    </section>
  <?php endforeach; ?>
</main>
</body>
</html>
