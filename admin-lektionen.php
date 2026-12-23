<?php
declare(strict_types=1);

/**
 * Admin – Lektionen: Video-Links der Lernseite (bac-erklaerung.php) verwalten, ohne Code anzufassen.
 *
 * Pro Lektion gibt es so viele Video-Plätze wie Lernabschnitte (genau wie auf der Lernseite).
 * Gespeichert wird in der Tabelle lektion_videos; ein Eintrag hier überschreibt video-config.php.
 * Zugriff: nur Admins (requireAdmin).
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/lektionen-lib.php';

$user        = requireAdmin();
$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$pdo         = db();

$lehrplan   = require __DIR__ . '/lehrplan-config.php';
$inhalte    = lektionenInhaltMergen(require __DIR__ . '/erklaerung-config.php');
$videoDatei = is_file(__DIR__ . '/video-config.php')
    ? (require __DIR__ . '/video-config.php')
    : ['basisPfad' => 'videos/', 'lektionen' => [], 'finale' => []];
$basisPfad  = (string) ($videoDatei['basisPfad'] ?? 'videos/');
$finale     = $lehrplan['finalReview'] ?? null;
$finaleAnz  = is_array($finale) ? max(0, (int) ($finale['count'] ?? 0)) : 0;

$tabelleOk = lektionenVideoTabelle($pdo);

/** Erlaubte Video-Plätze einer Lektion (0 = Finale Wiederholung). @return list<int> */
function adminLektionPlaetze(int $nr, array $inhalte, int $finaleAnz): array
{
    if ($nr === 0) {
        return $finaleAnz > 0 ? range(1, $finaleAnz) : [];
    }
    return array_column(lektionenLernabschnitte($inhalte[$nr] ?? null), 'nr');
}

/* ------------------------------------------------------------------ Speichern (POST) */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $nr    = (int) (is_string($_POST['lektion'] ?? null) ? $_POST['lektion'] : -1);
    $flash = ['fehler', 'Das hat nicht geklappt.', $nr];

    if ($_POST === [] && $_FILES === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        // PHP hat die ganze Anfrage verworfen, weil sie größer ist als post_max_size.
        $flash = ['fehler', 'Die Datei ist zu groß für die Server-Einstellungen (post_max_size = ' . ini_get('post_max_size')
            . ', upload_max_filesize = ' . ini_get('upload_max_filesize') . '). Erhöhe beide Werte in php.ini und starte Apache neu.', -1];
    } elseif (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $flash = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.', $nr];
    } elseif (!$tabelleOk) {
        $flash = ['fehler', 'Die Datenbank-Tabelle für Videos konnte nicht angelegt werden (fehlende Rechte?). Details im PHP-Fehlerprotokoll.', $nr];
    } elseif ($nr < 0 || ($nr > 0 && !adminLektionImLehrplan($nr, $lehrplan))) {
        $flash = ['fehler', 'Unbekannte Lektion.', $nr];
    } else {
        $plaetze = adminLektionPlaetze($nr, $inhalte, $finaleAnz);
        $urls    = is_array($_POST['url'] ?? null) ? $_POST['url'] : [];

        // 1) Hochgeladene Dateien annehmen; der neue Dateiname ersetzt den Eintrag im Textfeld.
        $uploadFehler = [];
        $hochgeladen  = 0;
        $dateien      = $_FILES['datei'] ?? null;
        foreach ($plaetze as $platz) {
            $err = is_array($dateien['error'] ?? null) ? (int) ($dateien['error'][$platz] ?? UPLOAD_ERR_NO_FILE) : UPLOAD_ERR_NO_FILE;
            if ($err === UPLOAD_ERR_NO_FILE) {
                continue;
            }
            $r = lektionenVideoHochladen($nr, $platz, [
                'name'     => $dateien['name'][$platz] ?? '',
                'tmp_name' => $dateien['tmp_name'][$platz] ?? '',
                'error'    => $err,
                'size'     => $dateien['size'][$platz] ?? 0,
            ], $basisPfad);
            if ($r['fehler'] !== '') {
                $uploadFehler[] = 'Platz ' . $platz . ': ' . $r['fehler'];
            } else {
                $urls[$platz] = $r['name'];
                $hochgeladen++;
            }
        }

        // 2) Links / Dateinamen speichern
        try {
            $e      = lektionenVideosSpeichern($pdo, $nr, $urls, $basisPfad, $plaetze);
            $fehler = array_merge($uploadFehler, $e['fehler']);
            if ($fehler !== []) {
                $flash = ['fehler', implode(' ', $fehler), $nr];
            } else {
                $flash = ['ok', 'Gespeichert (' . $e['gespeichert'] . ' Video(s), davon ' . $hochgeladen . ' hochgeladen; ' . $e['entfernt'] . ' entfernt).', $nr];
            }
        } catch (Throwable $ex) {
            error_log('admin-lektionen.php: ' . $ex->getMessage());
            $flash = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.', $nr];
        }
    }
    $_SESSION['admin_flash'] = $flash;
    header('Location: admin-lektionen.php' . ($nr >= 0 ? '#l' . $nr : ''));
    exit;
}

$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);
$offeneLektion = is_array($meldung) && isset($meldung[2]) ? (int) $meldung[2] : -1;

$dbVideos      = $tabelleOk ? lektionenVideosLaden($pdo) : [];
$videoDateien  = lektionenVideoDateien($basisPfad);

/** Wert, der gerade auf der Lernseite gilt: Datenbank vor Datei. */
$wert = static function (int $lektion, int $nr) use ($dbVideos, $videoDatei): string {
    if ($lektion === 0) {
        $v = $dbVideos[0][$nr] ?? ($videoDatei['finale'][$nr] ?? '');
    } else {
        $v = $dbVideos[$lektion][$nr] ?? ($videoDatei['lektionen'][$lektion][$nr] ?? '');
    }
    return is_string($v) ? $v : '';
};

/** Eine Tabelle mit Eingabefeldern für die Plätze. @param list<array{nr:int,label:string}> $plaetze */
$zeichnePlaetze = static function (int $lektion, array $plaetze) use ($wert, $basisPfad): void {
    ?>
    <form method="post" action="admin-lektionen.php" class="ad-videoform" enctype="multipart/form-data">
      <?= csrf_field() ?>
      <input type="hidden" name="lektion" value="<?= (int) $lektion ?>">
      <div class="ad-table-wrap">
        <table class="ad-table">
          <thead>
            <tr>
              <th scope="col">Abschnitt</th>
              <th scope="col">Video</th>
              <th scope="col">Status</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($plaetze as $p): ?>
              <?php $w = $wert($lektion, $p['nr']); $ok = videoQuelle($w, $basisPfad) !== null; ?>
              <tr>
                <td data-label="Abschnitt"><?= (int) $p['nr'] ?>. <?= adminHtml($p['label']) ?></td>
                <td data-label="Video">
                  <label class="ad-feldlabel" for="f<?= (int) $lektion ?>-<?= (int) $p['nr'] ?>">Datei vom Computer hochladen (.mp4 / .webm)</label>
                  <input class="ad-input ad-input-datei" type="file" accept="video/mp4,video/webm,.mp4,.webm"
                         id="f<?= (int) $lektion ?>-<?= (int) $p['nr'] ?>" name="datei[<?= (int) $p['nr'] ?>]">
                  <label class="ad-feldlabel" for="v<?= (int) $lektion ?>-<?= (int) $p['nr'] ?>">… oder Dateiname aus videos/ bzw. Link</label>
                  <input class="ad-input" type="text" inputmode="url" autocomplete="off" spellcheck="false" list="videodateien"
                         id="v<?= (int) $lektion ?>-<?= (int) $p['nr'] ?>" name="url[<?= (int) $p['nr'] ?>]"
                         value="<?= adminHtml($w) ?>" maxlength="500"
                         placeholder="lektion-05-abschnitt-01.mp4 oder https://…">
                </td>
                <td data-label="Status">
                  <?= $ok ? '<span class="ad-stufe-badge">Video gesetzt</span>' : '<span class="ad-leer">Platzhalter</span>' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
      <p class="ad-formfuss"><button type="submit" class="ad-btn">Speichern</button></p>
    </form>
    <?php
};
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin – Lektionen — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'lektionen'; include __DIR__ . '/admin-nav.php'; ?>

  <header class="ad-head">
    <p class="ad-eyebrow">Admin · 3AS – Bac-Bereich</p>
    <h1>Lektionen und Videos</h1>
    <p class="ad-sub">Wähle für jeden Lernabschnitt eine Videodatei von deinem Computer aus (.mp4 oder .webm) und
      klicke auf „Speichern“. Die Datei wird im Ordner <code>videos/</code> abgelegt und sofort auf der Lernseite
      gezeigt. Du kannst auch einen Dateinamen eintragen, den du selbst in <code>videos/</code> kopiert hast, oder einen
      YouTube-/Vimeo-Link. Ein leeres Feld zeigt „Video folgt in Kürze“. Einträge hier überschreiben <code>video-config.php</code>.</p>
    <p class="ad-hint">Server-Grenzen für Uploads: <strong><?= adminHtml((string) ini_get('upload_max_filesize')) ?></strong> pro Datei,
      <strong><?= adminHtml((string) ini_get('post_max_size')) ?></strong> pro Speichern. Für große Videos erhöhe
      <code>upload_max_filesize</code> und <code>post_max_size</code> in <code>php.ini</code> (XAMPP: <code>C:\xampp\php\php.ini</code>)
      und starte Apache neu. Lädst du mehrere Videos auf einmal hoch, zählt die Summe.</p>
  </header>

  <?php if ($meldung !== null): ?>
    <p class="<?= ($meldung[0] ?? '') === 'ok' ? 'ad-ok' : 'ad-error' ?>" role="status"><?= adminHtml((string) ($meldung[1] ?? '')) ?></p>
  <?php endif; ?>

  <?php if (!$tabelleOk): ?>
    <p class="ad-error">Die Tabelle <code>lektion_videos</code> konnte nicht angelegt werden. Prüfe die Datenbank-Rechte
      (CREATE) oder lege sie von Hand an. Bis dahin gelten nur die Einträge aus <code>video-config.php</code>.</p>
  <?php endif; ?>

  <datalist id="videodateien">
    <?php foreach ($videoDateien as $vd): ?><option value="<?= adminHtml($vd) ?>"><?php endforeach; ?>
  </datalist>

  <?php foreach ($lehrplan['teile'] as $teil): ?>
    <?php foreach ($teil['themen'] as $thema): ?>
      <section class="ad-panel" aria-labelledby="t-<?= adminHtml((string) $thema['key']) ?>">
        <p class="ad-eyebrow"><?= adminHtml((string) $teil['label']) ?></p>
        <h2 id="t-<?= adminHtml((string) $thema['key']) ?>"><?= adminHtml((string) $thema['title']) ?></h2>

        <?php for ($n = (int) $thema['lessons'][0]; $n <= (int) $thema['lessons'][1]; $n++): ?>
          <?php
            $inhalt  = $inhalte[$n] ?? null;
            $titel   = is_array($inhalt) ? (string) ($inhalt['title'] ?? '') : '';
            $plaetze = lektionenLernabschnitte($inhalt);
            $gesetzt = 0;
            foreach ($plaetze as $p) {
                if (videoQuelle($wert($n, $p['nr']), $basisPfad) !== null) {
                    $gesetzt++;
                }
            }
          ?>
          <details class="sp-thema" id="l<?= (int) $n ?>"<?= $offeneLektion === $n ? ' open' : '' ?>>
            <summary>
              <span class="sp-thema-titel">Lektion <?= (int) $n ?><?= $titel !== '' ? ' – ' . adminHtml($titel) : '' ?></span>
              <span class="sp-thema-info">
                <?php if ($titel === ''): ?>
                  noch kein Inhalt
                <?php elseif ($plaetze === []): ?>
                  keine Lernabschnitte
                <?php else: ?>
                  <?= (int) $gesetzt ?> / <?= count($plaetze) ?> Videos
                <?php endif; ?>
              </span>
            </summary>
            <p class="ad-formfuss"><a class="ad-btn ad-btn-ghost" href="admin-lektion.php?nr=<?= (int) $n ?>"><?= $titel === '' ? 'Lektion anlegen' : 'Inhalt bearbeiten' ?></a></p>
            <?php if ($titel === ''): ?>
              <p class="ad-note ad-note-pad">Diese Lektion hat noch keine Erklärung. Sobald sie Inhalt hat, erscheinen hier ihre Video-Plätze.</p>
            <?php elseif ($plaetze === []): ?>
              <p class="ad-note ad-note-pad">Diese Lektion hat kein Absatz-Format und damit keine Video-Plätze.</p>
            <?php else: ?>
              <?php $zeichnePlaetze($n, $plaetze); ?>
            <?php endif; ?>
          </details>
        <?php endfor; ?>
      </section>
    <?php endforeach; ?>
  <?php endforeach; ?>

  <?php if ($finaleAnz > 0): ?>
    <section class="ad-panel" aria-labelledby="t-finale">
      <p class="ad-eyebrow">Zum Schluss</p>
      <h2 id="t-finale"><?= adminHtml((string) ($finale['label'] ?? 'Finale Wiederholung')) ?></h2>
      <details class="sp-thema" id="l0"<?= $offeneLektion === 0 ? ' open' : '' ?>>
        <summary>
          <span class="sp-thema-titel"><?= adminHtml((string) ($finale['label'] ?? 'Finale Wiederholung')) ?></span>
          <span class="sp-thema-info"><?= $finaleAnz ?> Videos</span>
        </summary>
        <?php
          $finalePlaetze = [];
          for ($i = 1; $i <= $finaleAnz; $i++) {
              $finalePlaetze[] = ['nr' => $i, 'label' => 'Finale Video ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT)];
          }
          $zeichnePlaetze(0, $finalePlaetze);
        ?>
      </details>
    </section>
  <?php endif; ?>
</main>
</body>
</html>
