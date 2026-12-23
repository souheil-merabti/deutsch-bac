<?php
declare(strict_types=1);

/**
 * Admin – eine Lektion bearbeiten oder neu anlegen (Titel, Lernziele, Wörter, Erklärungs-Bausteine,
 * Beispiele, Merke), ohne Code anzufassen.
 *
 * Gespeichert wird die komplette Lektion in der Tabelle lektionen_inhalt. Eine Lektion dort ersetzt die
 * gleichnummerige aus erklaerung-config.php (die Datei selbst wird nie verändert; "Zurücksetzen" löscht
 * nur die Admin-Version). Bausteine, die der Editor nicht bearbeiten kann (vergleich, struktur,
 * frageformen) und alle Bilder/Diagramme bleiben beim Speichern unverändert erhalten.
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

$lehrplan     = require __DIR__ . '/lehrplan-config.php';
$dateiInhalte = require __DIR__ . '/erklaerung-config.php';

$nr = (int) (is_string($_GET['nr'] ?? null) ? $_GET['nr'] : 0);
if ($nr < 1 || !adminLektionImLehrplan($nr, $lehrplan)) {
    header('Location: admin-lektionen.php');
    exit;
}

$tabelleOk = lektionenInhaltTabelle($pdo);
$dbInhalte = $tabelleOk ? lektionenInhaltLaden($pdo) : [];
$hatDb     = isset($dbInhalte[$nr]);
$istNeu    = !$hatDb && !isset($dateiInhalte[$nr]);
$basis     = $dbInhalte[$nr] ?? $dateiInhalte[$nr] ?? lektionenLeereLektion();

/** Thema und Teil dieser Lektion (nur für die Überschrift). */
$themaTitel = '';
foreach ($lehrplan['teile'] as $teil) {
    foreach ($teil['themen'] as $thema) {
        if ($nr >= (int) $thema['lessons'][0] && $nr <= (int) $thema['lessons'][1]) {
            $themaTitel = (string) $teil['label'] . ' · ' . (string) $thema['title'];
        }
    }
}

/** Alt-Format: eine einzige Erklärung als Fließtext (de/ar) statt einer Liste von Bausteinen. */
$istAltFormat = static function (array $lek): bool {
    $e = $lek['erklaerung'] ?? null;
    return is_array($e) && !isset($e['abschnitte']) && isset($e['de']);
};

const LEKTION_BLOCKTYPEN = [
    'abschnittstitel' => 'Abschnittstitel',
    'text'            => 'Text',
    'merkkasten'      => 'Merkkasten',
    'tabelle'         => 'Tabelle',
    'vergleich'       => 'Vergleich (nur ansehen)',
    'struktur'        => 'Struktur (nur ansehen)',
    'frageformen'     => 'Fragen (nur ansehen)',
];

/** @return list<array<string, mixed>> */
function lektionBloecke(array $lek): array
{
    $b = $lek['erklaerung']['abschnitte'] ?? [];
    return is_array($b) ? array_values(array_filter($b, 'is_array')) : [];
}

/** Text aus einem Formularfeld: nur Strings, Zeilenenden vereinheitlicht, außen getrimmt. */
function lektionText($wert): string
{
    return is_string($wert) ? trim(str_replace(["\r\n", "\r"], "\n", $wert)) : '';
}

/** Zweisprachiges Feld ['de' => .., 'ar' => ?..] oder null, wenn beides leer ist. */
function lektionPaar(string $de, string $ar): ?array
{
    return ($de === '' && $ar === '') ? null : ['de' => $de, 'ar' => $ar !== '' ? $ar : null];
}

/** Setzt/entfernt titel.de eines Bausteins, ohne titel.ar o. Ä. zu verlieren. */
function lektionTitelSetzen(array $block, string $de): array
{
    $titel = is_array($block['titel'] ?? null) ? $block['titel'] : [];
    if ($de !== '') {
        $titel['de'] = $de;
    } else {
        unset($titel['de']);
    }
    if ($titel === []) {
        unset($block['titel']);
    } else {
        $block['titel'] = $titel;
    }
    return $block;
}

/** Kurzbeschreibung eines nicht bearbeitbaren Bausteins. */
function lektionBlockZusammenfassung(array $b): string
{
    $typ = (string) ($b['typ'] ?? 'text');
    $t   = is_array($b['titel'] ?? null) ? trim((string) ($b['titel']['de'] ?? '')) : '';
    $teile = [];
    if ($t !== '') {
        $teile[] = '„' . $t . '“';
    }
    if ($typ === 'vergleich' && is_array($b['zeilen'] ?? null)) {
        $teile[] = count($b['zeilen']) . ' Zeilen (alt → neu)';
    } elseif ($typ === 'frageformen' && is_array($b['fragen'] ?? null)) {
        $teile[] = count($b['fragen']) . ' Fragen';
    } elseif ($typ === 'struktur' && is_array($b['formel'] ?? null)) {
        $teile[] = 'Formel: ' . implode(' + ', array_map('strval', $b['formel']));
    } elseif ($typ === 'tabelle' && is_array($b['zeilen'] ?? null)) {
        $teile[] = count($b['zeilen']) . ' Zeilen (enthält Sonderzeichen wie „|“)';
    }
    if (!empty($b['medien']) && is_array($b['medien'])) {
        $teile[] = count($b['medien']) . ' Bild(er) – bleiben erhalten';
    }
    return implode(' · ', $teile);
}

$version = md5((string) json_encode($basis, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

/* ------------------------------------------------------------------ Speichern / Aktionen (POST) */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $zurueck = 'admin-lektion.php?nr=' . $nr;
    $aktion  = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : 'save';
    $anker   = '';
    $flash   = ['fehler', 'Das hat nicht geklappt.'];

    if ($_POST === [] && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
        $flash = ['fehler', 'Die Eingabe ist zu groß für die Server-Einstellungen (post_max_size / max_input_vars in php.ini).'];
    } elseif (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $flash = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.'];
    } elseif (!$tabelleOk) {
        $flash = ['fehler', 'Die Datenbank-Tabelle für Lektionen konnte nicht angelegt werden (fehlende Rechte?). Details im PHP-Fehlerprotokoll.'];
    } elseif ($aktion === 'reset') {
        try {
            lektionenInhaltLoeschen($pdo, $nr);
            $flash = ['ok', $istNeu ? 'Nichts zu tun.' : 'Die Admin-Version wurde entfernt. Es gilt wieder die Version aus erklaerung-config.php.'];
        } catch (Throwable $e) {
            error_log('admin-lektion.php (reset): ' . $e->getMessage());
        }
    } elseif (!hash_equals($version, (string) ($_POST['version'] ?? ''))) {
        $flash = ['fehler', 'Die Lektion wurde in der Zwischenzeit geändert (zweites Fenster?). Nichts gespeichert – lade die Seite neu.'];
    } else {
        $neu      = $basis;
        $hinweise = [];
        $altFmt   = $istAltFormat($basis);

        $neu['title']           = lektionText($_POST['titel'] ?? '');
        $neu['lernziele']       = lektionPaar(lektionText($_POST['lernziele_de'] ?? ''), lektionText($_POST['lernziele_ar'] ?? ''));
        $neu['wichtigeWoerter'] = lektionPaar(lektionText($_POST['woerter_de'] ?? ''), lektionText($_POST['woerter_ar'] ?? ''));
        $neu['beispiele']       = lektionPaar(lektionText($_POST['beispiele_de'] ?? ''), lektionText($_POST['beispiele_ar'] ?? ''));
        $neu['merke']           = lektionPaar(lektionText($_POST['merke_de'] ?? ''), lektionText($_POST['merke_ar'] ?? ''));

        if ($altFmt) {
            $neu['erklaerung'] = lektionPaar(lektionText($_POST['erklaerung_de'] ?? ''), lektionText($_POST['erklaerung_ar'] ?? ''));
            if ($aktion === 'blockformat') {
                $de = (string) ($neu['erklaerung']['de'] ?? '');
                $ar = (string) ($neu['erklaerung']['ar'] ?? '');
                $neu['erklaerung'] = ['abschnitte' => $de === '' && $ar === '' ? [] : [['typ' => 'text', 'de' => $de, 'ar' => $ar !== '' ? $ar : null]]];
                $hinweise[] = 'Die Erklärung ist jetzt im Block-Format (mit Video-Plätzen).';
            }
        } else {
            // ---- Bausteine aus dem Formular (Reihenfolge = Reihenfolge im Formular) ----
            $basisBloecke = lektionBloecke($basis);
            $ein          = is_array($_POST['b'] ?? null) ? $_POST['b'] : [];
            ksort($ein, SORT_NUMERIC);
            $liste = [];
            $pos   = 0;

            foreach ($ein as $in) {
                if (!is_array($in)) {
                    continue;
                }
                $pos++;
                $orig  = (int) ($in['orig'] ?? -1);
                $block = ($orig >= 0 && isset($basisBloecke[$orig])) ? $basisBloecke[$orig] : null;
                $typ   = $block !== null ? (string) ($block['typ'] ?? 'text') : lektionText($in['typ'] ?? 'text');
                if ($block === null) {
                    $block = lektionenNeuerBlock($typ);
                    $typ   = (string) ($block['typ'] ?? 'text');
                }

                if ($typ === 'text' || $typ === 'abschnittstitel') {
                    $block['de'] = lektionText($in['de'] ?? '');
                    $ar          = lektionText($in['ar'] ?? '');
                    $block['ar'] = $ar !== '' ? $ar : null;
                } elseif ($typ === 'merkkasten') {
                    $block       = lektionTitelSetzen($block, lektionText($in['titel_de'] ?? ''));
                    $block['de'] = lektionText($in['de'] ?? '');
                    $ar          = lektionText($in['ar'] ?? '');
                    $block['ar'] = $ar !== '' ? $ar : null;
                } elseif ($typ === 'tabelle' && lektionenTabelleBearbeitbar($block)) {
                    $zeilen = array_values(array_filter(
                        array_map('trim', explode("\n", lektionText($in['tabelle'] ?? ''))),
                        static fn (string $z): bool => $z !== ''
                    ));
                    $zellen = array_map(static fn (string $z): array => array_map('trim', explode('|', $z)), $zeilen);
                    $fehler = '';
                    if ($zellen === []) {
                        $fehler = 'keine Zeilen';
                    } else {
                        $n = count($zellen[0]);
                        foreach ($zellen as $i => $z) {
                            if (count($z) !== $n) {
                                $fehler = 'Zeile ' . ($i + 1) . ' hat ' . count($z) . ' statt ' . $n . ' Zellen';
                                break;
                            }
                        }
                    }
                    if ($fehler !== '') {
                        $hinweise[] = 'Baustein ' . $pos . ' (Tabelle) wurde NICHT geändert: ' . $fehler . '.';
                    } else {
                        $block['spalten']        = array_shift($zellen);
                        $block['zeilen']         = $zellen;
                        $block['letzteSpalteAr'] = !empty($in['letzteSpalteAr']);
                    }
                    $block = lektionTitelSetzen($block, lektionText($in['titel_de'] ?? ''));
                }
                // vergleich / struktur / frageformen / nicht bearbeitbare Tabellen: unverändert übernehmen

                $liste[] = ['block' => $block, 'typ' => $typ];
            }

            // ---- Aktion: hoch / runter / löschen / hinzufügen ----
            if (preg_match('~^(hoch|runter|del):(\d+)$~', $aktion, $m) === 1) {
                $i = (int) $m[2];
                if (isset($liste[$i])) {
                    if ($m[1] === 'hoch' && $i > 0) {
                        [$liste[$i - 1], $liste[$i]] = [$liste[$i], $liste[$i - 1]];
                        $anker = '#b' . ($i - 1);
                    } elseif ($m[1] === 'runter' && $i < count($liste) - 1) {
                        [$liste[$i + 1], $liste[$i]] = [$liste[$i], $liste[$i + 1]];
                        $anker = '#b' . ($i + 1);
                    } elseif ($m[1] === 'del') {
                        array_splice($liste, $i, 1);
                        $anker = '#b' . max(0, $i - 1);
                    }
                }
            } elseif ($aktion === 'add') {
                $typNeu = lektionText($_POST['neuer_typ'] ?? 'text');
                if (!in_array($typNeu, ['abschnittstitel', 'text', 'merkkasten', 'tabelle'], true)) {
                    $typNeu = 'text';
                }
                $liste[] = ['block' => lektionenNeuerBlock($typNeu), 'typ' => $typNeu];
                $anker   = '#b' . (count($liste) - 1);
            }

            // ---- Beim normalen Speichern leere Text-Bausteine weglassen ----
            $bloecke = [];
            foreach ($liste as $eintrag) {
                $b   = $eintrag['block'];
                $typ = $eintrag['typ'];
                $leerText = (($b['de'] ?? '') === '' || !is_string($b['de'] ?? null)) && empty($b['ar']);
                if ($aktion === 'save' && in_array($typ, ['text', 'abschnittstitel', 'merkkasten'], true) && $leerText && empty($b['medien'])) {
                    continue;
                }
                $bloecke[] = $b;
            }

            $erkl                = is_array($basis['erklaerung'] ?? null) ? $basis['erklaerung'] : [];
            $erkl['abschnitte']  = $bloecke;
            $neu['erklaerung']   = $erkl;
        }

        if ($neu['title'] === '') {
            $flash = ['fehler', 'Bitte gib einen Titel für die Lektion ein. Nichts gespeichert.'];
        } else {
            try {
                lektionenInhaltSpeichern($pdo, $nr, $neu);
                $vorher  = count(lektionenLernabschnitte($basis));
                $nachher = count(lektionenLernabschnitte($neu));
                $text    = $aktion === 'save' ? 'Gespeichert.' : 'Geändert und gespeichert.';
                if ($vorher !== $nachher) {
                    $hinweise[] = 'Die Zahl der Lernabschnitte hat sich von ' . $vorher . ' auf ' . $nachher
                        . ' geändert. Prüfe die Videos dieser Lektion unter „Lektionen“, denn die Video-Plätze sind nach der Abschnitts-Nummer geordnet.';
                }
                $flash = [$hinweise === [] ? 'ok' : 'warn', trim($text . ' ' . implode(' ', $hinweise))];
            } catch (Throwable $e) {
                error_log('admin-lektion.php: ' . $e->getMessage());
                $flash = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.'];
            }
        }
    }

    $_SESSION['admin_flash'] = $flash;
    header('Location: ' . $zurueck . $anker);
    exit;
}

$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$altFormat = $istAltFormat($basis);
$bloecke   = $altFormat ? [] : lektionBloecke($basis);
$paar      = static function (string $schluessel, string $sprache) use ($basis): string {
    $v = $basis[$schluessel] ?? null;
    return is_array($v) && is_string($v[$sprache] ?? null) ? $v[$sprache] : '';
};
$erklText  = static function (string $sprache) use ($basis): string {
    $v = $basis['erklaerung'] ?? null;
    return is_array($v) && is_string($v[$sprache] ?? null) ? $v[$sprache] : '';
};
$titelWert = (string) ($basis['title'] ?? '');
$istBlock  = static fn (string $typ): bool => in_array($typ, ['abschnittstitel', 'text', 'merkkasten', 'tabelle'], true);

/** Eine Zeile zweisprachiger Textfelder (Deutsch links, Arabisch rechts). */
$zweiFelder = static function (string $id, string $name, string $label, string $de, string $ar, int $zeilen = 5): void {
    ?>
    <div class="ad-felder">
      <div>
        <label class="ad-feldlabel" for="<?= adminHtml($id) ?>-de"><?= adminHtml($label) ?> – Deutsch</label>
        <textarea class="ad-textarea" id="<?= adminHtml($id) ?>-de" name="<?= adminHtml($name) ?>_de" rows="<?= $zeilen ?>"><?= adminHtml($de) ?></textarea>
      </div>
      <div>
        <label class="ad-feldlabel" for="<?= adminHtml($id) ?>-ar"><?= adminHtml($label) ?> – العربية</label>
        <textarea class="ad-textarea ad-textarea-ar" id="<?= adminHtml($id) ?>-ar" name="<?= adminHtml($name) ?>_ar" rows="<?= $zeilen ?>" dir="rtl" lang="ar"><?= adminHtml($ar) ?></textarea>
      </div>
    </div>
    <?php
};
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin – Lektion <?= (int) $nr ?> — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'lektionen'; include __DIR__ . '/admin-nav.php'; ?>

  <a class="sp-back" href="admin-lektionen.php#l<?= (int) $nr ?>">← Zurück zu Lektionen und Videos</a>

  <header class="ad-head">
    <p class="ad-eyebrow"><?= adminHtml($themaTitel) ?></p>
    <h1>Lektion <?= (int) $nr ?><?= $istNeu ? ' anlegen' : ' bearbeiten' ?></h1>
    <p class="ad-sub">
      <?php if ($istNeu): ?>
        Diese Lektion hat noch keinen Inhalt. Sobald du einen Titel speicherst, erscheint sie auf der Lernseite.
      <?php elseif ($hatDb): ?>
        Du bearbeitest die Admin-Version dieser Lektion. Mit „Zurücksetzen“ gilt wieder die Version aus <code>erklaerung-config.php</code>.
      <?php else: ?>
        Beim ersten Speichern wird die Lektion aus <code>erklaerung-config.php</code> in die Datenbank übernommen
        und ab dann hier bearbeitet. Die Datei selbst bleibt unverändert.
      <?php endif; ?>
    </p>
  </header>

  <?php if ($meldung !== null): ?>
    <?php $mTyp = (string) ($meldung[0] ?? ''); ?>
    <p class="<?= $mTyp === 'ok' ? 'ad-ok' : ($mTyp === 'warn' ? 'ad-warn' : 'ad-error') ?>" role="status"><?= adminHtml((string) ($meldung[1] ?? '')) ?></p>
  <?php endif; ?>

  <?php if (!$tabelleOk): ?>
    <p class="ad-error">Die Tabelle <code>lektionen_inhalt</code> konnte nicht angelegt werden. Prüfe die Datenbank-Rechte (CREATE).</p>
  <?php endif; ?>

  <form method="post" action="admin-lektion.php?nr=<?= (int) $nr ?>">
    <?= csrf_field() ?>
    <input type="hidden" name="version" value="<?= adminHtml($version) ?>">
    <?php // Enter in einem Textfeld soll "Speichern" auslösen, nicht den ersten Baustein-Knopf. ?>
    <button type="submit" name="aktion" value="save" class="ad-visually-hidden" tabindex="-1" aria-hidden="true">Speichern</button>

    <section class="ad-panel" aria-labelledby="sTitel">
      <h2 id="sTitel">Titel</h2>
      <label class="ad-visually-hidden" for="titel">Titel der Lektion</label>
      <input class="ad-input" type="text" id="titel" name="titel" maxlength="200" required value="<?= adminHtml($titelWert) ?>" placeholder="z. B. Das Passiv">
    </section>

    <section class="ad-panel" aria-labelledby="sZiele">
      <h2 id="sZiele">Lernziele</h2>
      <?php $zweiFelder('lz', 'lernziele', 'Lernziele', $paar('lernziele', 'de'), $paar('lernziele', 'ar'), 6); ?>
    </section>

    <section class="ad-panel" aria-labelledby="sWoerter">
      <h2 id="sWoerter">Wichtige Wörter</h2>
      <p class="ad-note">Eine Zeile pro Wort, am besten so: <code>die Hauptstadt – العاصمة</code></p>
      <?php $zweiFelder('wo', 'woerter', 'Wichtige Wörter', $paar('wichtigeWoerter', 'de'), $paar('wichtigeWoerter', 'ar'), 8); ?>
    </section>

    <section class="ad-panel" aria-labelledby="sErkl">
      <h2 id="sErkl">Erklärung</h2>

      <?php if ($altFormat): ?>
        <p class="ad-note">Diese Lektion hat das alte Format: ein einziger Erklärungstext, ohne Abschnitte und ohne Video-Plätze.</p>
        <?php $zweiFelder('er', 'erklaerung', 'Erklärung', $erklText('de'), $erklText('ar'), 12); ?>
        <p class="ad-addbar"><button type="submit" name="aktion" value="blockformat" class="ad-btn ad-btn-ghost">Auf Block-Format umstellen (für Videos)</button></p>
      <?php else: ?>
        <p class="ad-note">Die Erklärung besteht aus Bausteinen. Ein neuer Lernabschnitt (mit eigenem Video) beginnt bei jedem
          <strong>Abschnittstitel</strong>; Lektionen ganz ohne Titel beginnen einen neuen Abschnitt bei jedem <strong>Text</strong>.
          Jeder Knopf (↑ ↓ ✕, Hinzufügen) speichert auch alles, was du eingetippt hast.</p>

        <?php if ($bloecke === []): ?>
          <p class="ad-empty">Noch keine Bausteine. Füge unten den ersten hinzu (meistens ein Abschnittstitel).</p>
        <?php endif; ?>

        <?php foreach ($bloecke as $i => $b): ?>
          <?php
            $typ    = (string) ($b['typ'] ?? 'text');
            $typLbl = LEKTION_BLOCKTYPEN[$typ] ?? $typ;
            $edit   = $istBlock($typ) && ($typ !== 'tabelle' || lektionenTabelleBearbeitbar($b));
            // der Original-Index zeigt auf den Baustein in der gespeicherten Version
          ?>
          <div class="ad-block<?= $edit ? '' : ' is-readonly' ?>" id="b<?= (int) $i ?>">
            <input type="hidden" name="b[<?= (int) $i ?>][orig]" value="<?= (int) $i ?>">
            <div class="ad-blockkopf">
              <span class="ad-blocktyp">Baustein <?= (int) $i + 1 ?> · <?= adminHtml($typLbl) ?></span>
              <span class="ad-blockbtns">
                <button type="submit" class="ad-iconbtn" name="aktion" value="hoch:<?= (int) $i ?>" aria-label="Baustein <?= (int) $i + 1 ?> nach oben"<?= $i === 0 ? ' disabled' : '' ?>>↑</button>
                <button type="submit" class="ad-iconbtn" name="aktion" value="runter:<?= (int) $i ?>" aria-label="Baustein <?= (int) $i + 1 ?> nach unten"<?= $i === count($bloecke) - 1 ? ' disabled' : '' ?>>↓</button>
                <button type="submit" class="ad-iconbtn is-danger" name="aktion" value="del:<?= (int) $i ?>" aria-label="Baustein <?= (int) $i + 1 ?> löschen"
                        onclick="return confirm('Diesen Baustein wirklich löschen?');">✕</button>
              </span>
            </div>

            <?php if ($typ === 'abschnittstitel'): ?>
              <div class="ad-felder">
                <div>
                  <label class="ad-feldlabel" for="b<?= (int) $i ?>-de">Titel – Deutsch</label>
                  <input class="ad-input" type="text" id="b<?= (int) $i ?>-de" name="b[<?= (int) $i ?>][de]" value="<?= adminHtml((string) ($b['de'] ?? '')) ?>">
                </div>
                <div>
                  <label class="ad-feldlabel" for="b<?= (int) $i ?>-ar">Titel – العربية</label>
                  <input class="ad-input" type="text" dir="rtl" lang="ar" id="b<?= (int) $i ?>-ar" name="b[<?= (int) $i ?>][ar]" value="<?= adminHtml((string) ($b['ar'] ?? '')) ?>">
                </div>
              </div>

            <?php elseif ($typ === 'text' || $typ === 'merkkasten'): ?>
              <?php if ($typ === 'merkkasten'): ?>
                <label class="ad-feldlabel" for="b<?= (int) $i ?>-t">Überschrift des Merkkastens</label>
                <input class="ad-input" type="text" id="b<?= (int) $i ?>-t" name="b[<?= (int) $i ?>][titel_de]" value="<?= adminHtml((string) ($b['titel']['de'] ?? '')) ?>">
              <?php endif; ?>
              <div class="ad-felder">
                <div>
                  <label class="ad-feldlabel" for="b<?= (int) $i ?>-de">Deutsch</label>
                  <textarea class="ad-textarea" id="b<?= (int) $i ?>-de" name="b[<?= (int) $i ?>][de]" rows="6"><?= adminHtml((string) ($b['de'] ?? '')) ?></textarea>
                </div>
                <div>
                  <label class="ad-feldlabel" for="b<?= (int) $i ?>-ar">العربية</label>
                  <textarea class="ad-textarea ad-textarea-ar" id="b<?= (int) $i ?>-ar" name="b[<?= (int) $i ?>][ar]" rows="6" dir="rtl" lang="ar"><?= adminHtml((string) ($b['ar'] ?? '')) ?></textarea>
                </div>
              </div>
              <?php if (!empty($b['medien']) && is_array($b['medien'])): ?>
                <p class="ad-blockinfo"><?= count($b['medien']) ?> Bild(er) gehören zu diesem Baustein und bleiben erhalten.</p>
              <?php endif; ?>

            <?php elseif ($edit && $typ === 'tabelle'): ?>
              <?php
                $zeilenText = [implode(' | ', array_map('strval', $b['spalten']))];
                foreach ($b['zeilen'] as $z) {
                    $zeilenText[] = implode(' | ', array_map('strval', $z));
                }
              ?>
              <label class="ad-feldlabel" for="b<?= (int) $i ?>-t">Überschrift der Tabelle</label>
              <input class="ad-input" type="text" id="b<?= (int) $i ?>-t" name="b[<?= (int) $i ?>][titel_de]" value="<?= adminHtml((string) ($b['titel']['de'] ?? '')) ?>">
              <label class="ad-feldlabel" for="b<?= (int) $i ?>-tab">Tabelle: erste Zeile = Spaltenüberschriften, danach eine Zeile pro Tabellenzeile, Zellen mit „ | “ trennen</label>
              <textarea class="ad-textarea ad-textarea-tabelle" id="b<?= (int) $i ?>-tab" name="b[<?= (int) $i ?>][tabelle]" rows="<?= min(16, count($zeilenText) + 1) ?>" wrap="off"><?= adminHtml(implode("\n", $zeilenText)) ?></textarea>
              <p class="ad-blockinfo"><label><input type="checkbox" name="b[<?= (int) $i ?>][letzteSpalteAr]" value="1"<?= !empty($b['letzteSpalteAr']) ? ' checked' : '' ?>>
                Letzte Spalte ist Arabisch (rechtsbündig)</label></p>

            <?php else: ?>
              <p class="ad-blockinfo">Dieser Baustein kann hier noch nicht bearbeitet werden, bleibt aber unverändert erhalten.
                Du kannst ihn verschieben oder löschen.<?php $z = lektionBlockZusammenfassung($b); echo $z !== '' ? ' ' . adminHtml($z) : ''; ?></p>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>

        <div class="ad-addbar">
          <label class="ad-feldlabel" for="neuer_typ">Neuen Baustein am Ende hinzufügen:</label>
          <select class="ad-select" id="neuer_typ" name="neuer_typ">
            <option value="abschnittstitel">Abschnittstitel</option>
            <option value="text">Text</option>
            <option value="merkkasten">Merkkasten</option>
            <option value="tabelle">Tabelle</option>
          </select>
          <button type="submit" name="aktion" value="add" class="ad-btn ad-btn-ghost">Hinzufügen</button>
        </div>
      <?php endif; ?>
    </section>

    <section class="ad-panel" aria-labelledby="sBsp">
      <h2 id="sBsp">Beispiele</h2>
      <?php $zweiFelder('bs', 'beispiele', 'Beispiele', $paar('beispiele', 'de'), $paar('beispiele', 'ar'), 6); ?>
    </section>

    <section class="ad-panel" aria-labelledby="sMerke">
      <h2 id="sMerke">Merke</h2>
      <?php $zweiFelder('mk', 'merke', 'Merke', $paar('merke', 'de'), $paar('merke', 'ar'), 5); ?>
    </section>

    <div class="ad-savebar">
      <button type="submit" name="aktion" value="save" class="ad-btn">Speichern</button>
      <a class="ad-btn ad-btn-ghost" href="admin-lektionen.php#l<?= (int) $nr ?>">Zu den Videos</a>
      <?php if ($hatDb): ?>
        <button type="submit" name="aktion" value="reset" class="ad-btn is-danger"
                onclick="return confirm('Die Admin-Version dieser Lektion wirklich verwerfen? Es gilt dann wieder die Version aus erklaerung-config.php.');">Zurücksetzen</button>
      <?php endif; ?>
    </div>
  </form>
</main>
</body>
</html>
