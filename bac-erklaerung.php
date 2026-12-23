<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/lern-kontext.php';
require_once __DIR__ . '/lektionen-lib.php';
require_once __DIR__ . '/config/zugang.php'; // Bezahlschranke: Video 1 gratis, Rest nur mit Kauf
require_once __DIR__ . '/config/texte.php'; // Lektions-Texte (neues Modell: 1 Text + 2 Videos)


requireAuth('/login.php');

$user        = currentUser();
$currentLang = currentLanguage(); // 'de' oder 'ar', aus der PHP-Session (config/language.php)

/**
 * Slug für die Menü-Hervorhebung im zentralen Header (nav-config.php).
 * Muss exakt einem 'slug' in nav-config.php entsprechen.
 */
$activePage = 'bac-erklaerung';

/**
 * Teil/Thema/Lektionsnummern-Struktur aus der zentralen Quelle — identisch
 * zu der, die video-erklaerung.php und uebungen-themen.php verwenden. Hier
 * wird nichts Neues erfunden oder umbenannt.
 */
$lehrplan = require __DIR__ . '/lehrplan-config.php';
$teile    = $lehrplan['teile'];
$finalReview = $lehrplan['finalReview'] ?? null;

/**
 * Didaktische Inhalte pro Lektion (Titel, Lernziele, Erklärung, ...) —
 * separate Datenquelle, siehe erklaerung-config.php. Enthält aktuell nur
 * die Titel der Lektionen 1 und 2 (Phase 1); alle anderen Felder sind
 * dort bewusst NULL.
 */
$lektionInhalte = require __DIR__ . '/erklaerung-config.php';

/** Lektionen, die in der Admin (admin-lektion.php) gespeichert wurden, ersetzen die Datei-Version. */
$lektionInhalte = lektionenInhaltMergen($lektionInhalte);

/**
 * Video-Plätze (jeweils ein Video pro Lernabschnitt einer Lektion + die
 * "Finale Wiederholung") — siehe video-config.php. Fehlt die Datei oder ein
 * Eintrag, wird einfach ein Platzhalter angezeigt.
 */
$videoConfig   = is_file(__DIR__ . '/video-config.php')
    ? (require __DIR__ . '/video-config.php')
    : ['basisPfad' => 'videos/', 'lektionen' => [], 'finale' => []];
$videoBasisPfad = (string) ($videoConfig['basisPfad'] ?? 'videos/');

/** Videos, die in der Admin (admin-lektionen.php) eingetragen wurden, überschreiben video-config.php. */
$videoConfig = lektionenVideosMergen($videoConfig);

/**
 * Liefert den Inhalt einer Lektion, falls vorhanden, sonst null.
 */
function lektionInhalt(array $lektionInhalte, int $lektion): ?array
{
    return $lektionInhalte[$lektion] ?? null;
}

/**
 * Eine Lektion gilt als "verfügbar" (anklickbar), sobald mindestens ihr
 * Titel in erklaerung-config.php hinterlegt ist.
 */
function lektionVerfuegbar(array $lektionInhalte, int $lektion): bool
{
    return isset($lektionInhalte[$lektion]['title']);
}

/**
 * Lektions-Bild (Karten-Cover): assets/lektionen/lektion-<Nr>.webp,
 * wenn vorhanden. Sonst null -> die Karte zeigt die Farbflaeche.
 */
function lektionBildPfad(int $lektion): ?string
{
    $rel = 'assets/lektionen/lektion-' . $lektion . '.webp';
    return is_file(__DIR__ . '/' . $rel) ? $rel : null;
}


/**
 * Rendert eine Liste von Medien-Einträgen (Karten/Diagramme), siehe
 * erklaerung-config.php ('medien' auf Lektions- ODER Absatz-Ebene).
 * Jeder Eintrag: ['datei'=>string, 'titel'=>['de'=>...,'ar'=>?...], 'bildunterschrift'=>?['de'=>...,'ar'=>?...]]
 *
 * $wrapInSection = true  -> jedes Medium bekommt seine eigene Karte (Standalone-Nutzung, z.B. 'medien' auf Lektionsebene).
 * $wrapInSection = false -> nur der innere Inhalt (Bild + Bildunterschrift), zum Einbetten IN eine bereits offene Karte
 *                           (so landen Absatztext und sein Diagramm in derselben Karte, statt in zwei getrennten).
 */
function renderMedienListe(array $medienListe, bool $wrapInSection = true): void
{
    foreach ($medienListe as $medium) {
        ?>
        <?php if ($wrapInSection): ?><div class="erklaerung-section erklaerung-media"><?php endif; ?>
          <div class="media-block<?= !empty($medium['gross']) ? ' media-block-gross' : '' ?>">
            <?php if (!empty($medium['titel']['de'])): ?>
              <h4 class="media-title"><?= htmlspecialchars($medium['titel']['de'], ENT_QUOTES, 'UTF-8') ?></h4>
              <?php if (!empty($medium['titel']['ar'])): ?>
                <h4 class="media-title" dir="rtl"><?= htmlspecialchars($medium['titel']['ar'], ENT_QUOTES, 'UTF-8') ?></h4>
              <?php endif; ?>
            <?php endif; ?>
            <div class="media-frame">
              <a href="<?= htmlspecialchars($medium['datei'], ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener" title="Bild groß öffnen">
                <img src="<?= htmlspecialchars($medium['datei'], ENT_QUOTES, 'UTF-8') ?>"
                     alt="<?= htmlspecialchars($medium['titel']['de'] ?? '', ENT_QUOTES, 'UTF-8') ?>"
                     loading="lazy">
              </a>
            </div>
            <?php if (!empty($medium['bildunterschrift']['de'])): ?>
              <div class="content-de media-caption"><?= nl2br(htmlspecialchars($medium['bildunterschrift']['de'], ENT_QUOTES, 'UTF-8')) ?></div>
            <?php endif; ?>
            <?php if (!empty($medium['bildunterschrift']['ar'])): ?>
              <div class="content-ar media-caption" dir="rtl"><?= nl2br(htmlspecialchars($medium['bildunterschrift']['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
            <?php endif; ?>
          </div>
        <?php if ($wrapInSection): ?></div><?php endif; ?>
        <?php
    }
}



/**
 * Rendert eine Grammatik-Tabelle (z.B. Verb/Präposition/Kasus/Beispiel).
 * $tabelle: ['titel'=>?['de'=>string], 'spalten'=>list<string>, 'zeilen'=>list<list<string>>,
 *            'letzteSpalteAr'=>?bool (letzte Spalte rechtsbündig/rtl, z.B. arabische Bedeutung)]
 */
function renderGrammatikTabelle(array $tabelle): void
{
    ?>
    <div class="grammatik-tabelle-wrap">
      <table class="grammatik-tabelle">
        <?php if (!empty($tabelle['titel']['de'])): ?>
          <caption><?= htmlspecialchars($tabelle['titel']['de'], ENT_QUOTES, 'UTF-8') ?></caption>
        <?php endif; ?>
        <thead>
          <tr>
            <?php foreach ($tabelle['spalten'] as $spalte): ?>
              <th><?= htmlspecialchars($spalte, ENT_QUOTES, 'UTF-8') ?></th>
            <?php endforeach; ?>
          </tr>
        </thead>
        <tbody>
          <?php foreach ($tabelle['zeilen'] as $zeile): ?>
            <tr>
              <?php $letzterIndex = array_key_last($zeile); ?>
              <?php foreach ($zeile as $i => $zelle): ?>
                <?php $istAr = ($i === $letzterIndex) && !empty($tabelle['letzteSpalteAr']); ?>
                <td<?= $istAr ? ' class="ar-zelle" dir="rtl"' : '' ?>><?= htmlspecialchars((string) $zelle, ENT_QUOTES, 'UTF-8') ?></td>
              <?php endforeach; ?>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php
}

/**
 * Rendert einen Merkkasten (hervorgehobene Regel-Box).
 * $merkkasten: ['titel'=>?['de'=>string], 'de'=>?string, 'ar'=>?string]
 */
function renderMerkkasten(array $merkkasten): void
{
    ?>
    <div class="merkkasten">
      <?php if (!empty($merkkasten['titel']['de'])): ?>
        <div class="merkkasten-titel"><?= htmlspecialchars($merkkasten['titel']['de'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
      <?php if (!empty($merkkasten['de'])): ?>
        <div class="content-de"><?= nl2br(htmlspecialchars($merkkasten['de'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
      <?php if (!empty($merkkasten['ar'])): ?>
        <div class="content-ar" dir="rtl"><?= nl2br(htmlspecialchars($merkkasten['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
    </div>
    <?php
}

/**
 * Rendert eine Liste von Frageformen (z.B. "Worauf wartest du?").
 * $fragen: list<array{de:string, ar?:string}>
 */
function renderFrageformen(array $fragen): void
{
    ?>
    <div class="frage-liste">
      <?php foreach ($fragen as $frage): ?>
        <div class="frage-item">
          <span class="frage-de"><?= htmlspecialchars($frage['de'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php if (!empty($frage['ar'])): ?>
            <span class="frage-ar" dir="rtl"><?= htmlspecialchars($frage['ar'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Rendert eine visuelle Satzstruktur (z.B. "Subjekt + werden + ... + Infinitiv")
 * mit optionalem konkreten Beispiel darunter.
 * $struktur: ['formel'=>list<string>, 'beispiel'=>?['de'=>string, 'ergebnis'=>string]]
 */
function renderStruktur(array $struktur): void
{
    ?>
    <div class="struktur-box">
      <div class="struktur-formel">
        <?= implode('<span class="struktur-pfeil">+</span>', array_map(
              static fn($teil) => htmlspecialchars($teil, ENT_QUOTES, 'UTF-8'),
              $struktur['formel']
        )) ?>
      </div>
      <?php if (!empty($struktur['beispiel'])): ?>
        <div class="struktur-beispiel">
          <?= htmlspecialchars($struktur['beispiel']['de'], ENT_QUOTES, 'UTF-8') ?>
          <span class="pfeil-ergebnis">→ <?= htmlspecialchars($struktur['beispiel']['ergebnis'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endif; ?>
    </div>
    <?php
}

/**
 * Rendert einen Vorher/Nachher-Vergleich (z.B. Präsens → Futur I).
 * $zeilen: list<array{alt:string, neu:string}>
 */
function renderVergleich(array $zeilen): void
{
    ?>
    <div class="vergleich-grid">
      <?php foreach ($zeilen as $zeile): ?>
        <div class="vergleich-zeile">
          <span class="vergleich-alt"><?= htmlspecialchars($zeile['alt'], ENT_QUOTES, 'UTF-8') ?></span>
          <span class="vergleich-pfeil">→</span>
          <span class="vergleich-neu"><?= htmlspecialchars($zeile['neu'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      <?php endforeach; ?>
    </div>
    <?php
}

/**
 * Rendert die abschließende Zusammenfassungsbox ("Das musst du dir merken")
 * mit je einer Karte pro Hauptthema.
 * $zsf: ['titel'=>?['de'=>string], 'themen'=>list<array{titel:string, regel:string, beispiel?:string, ar?:string}>]
 */
function renderZusammenfassung(array $zsf): void
{
    ?>
    <div class="zusammenfassung-box">
      <?php if (!empty($zsf['titel']['de'])): ?>
        <h3><?= htmlspecialchars($zsf['titel']['de'], ENT_QUOTES, 'UTF-8') ?></h3>
      <?php endif; ?>
      <div class="zusammenfassung-grid">
        <?php foreach ($zsf['themen'] as $thema): ?>
          <div class="zusammenfassung-karte">
            <div class="zk-titel"><?= htmlspecialchars($thema['titel'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="zk-regel"><?= htmlspecialchars($thema['regel'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (!empty($thema['beispiel'])): ?>
              <div class="zk-beispiel"><?= htmlspecialchars($thema['beispiel'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
            <?php if (!empty($thema['ar'])): ?>
              <div class="zk-ar" dir="rtl"><?= htmlspecialchars($thema['ar'], ENT_QUOTES, 'UTF-8') ?></div>
            <?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php
}

/**
 * Rendert EINEN Baustein der Erklärung (Abschnittstitel, Text, Tabelle,
 * Merkkasten, Frageformen, Struktur, Vergleich). Unverändert aus der
 * bisherigen Schleife übernommen, nur als Funktion ausgelagert.
 */
function renderErklaerungsBlock(array $abschnitt): void
{
    $typ = $abschnitt['typ'] ?? 'text';
    ?>

  <?php if ($typ === 'abschnittstitel'): ?>
    <div class="abschnitt-titel">
      <h3><?= htmlspecialchars($abschnitt['de'], ENT_QUOTES, 'UTF-8') ?></h3>
      <?php if (!empty($abschnitt['ar'])): ?>
        <span class="abschnitt-titel-ar" dir="rtl"><?= htmlspecialchars($abschnitt['ar'], ENT_QUOTES, 'UTF-8') ?></span>
      <?php endif; ?>
    </div>

  <?php elseif ($typ === 'tabelle'): ?>
    <div class="erklaerung-section">
      <?php renderGrammatikTabelle($abschnitt); ?>
      <?php if (!empty($abschnitt['medien'])): ?>
        <?php renderMedienListe($abschnitt['medien'], false); ?>
      <?php endif; ?>
    </div>

  <?php elseif ($typ === 'html'): ?>
    <div class="erklaerung-section">
      <?php /* Vertrauenswürdiger HTML-Inhalt nur aus erklaerung-config.php (keine Nutzerdaten). */ ?>
      <?= $abschnitt['de'] ?? '' ?>
    </div>

  <?php elseif ($typ === 'merkkasten'): ?>
    <?php renderMerkkasten($abschnitt); ?>

  <?php elseif ($typ === 'frageformen'): ?>
    <div class="erklaerung-section">
      <?php if (!empty($abschnitt['de'])): ?>
        <div class="content-de"><?= nl2br(htmlspecialchars($abschnitt['de'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
      <?php renderFrageformen($abschnitt['fragen']); ?>
      <?php if (!empty($abschnitt['ar'])): ?>
        <div class="content-ar" dir="rtl"><?= nl2br(htmlspecialchars($abschnitt['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
      <?php if (!empty($abschnitt['medien'])): ?>
        <?php renderMedienListe($abschnitt['medien'], false); ?>
      <?php endif; ?>
    </div>

  <?php elseif ($typ === 'struktur'): ?>
    <div class="erklaerung-section">
      <?php if (!empty($abschnitt['de'])): ?>
        <div class="content-de"><?= nl2br(htmlspecialchars($abschnitt['de'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
      <?php renderStruktur($abschnitt); ?>
      <?php if (!empty($abschnitt['ar'])): ?>
        <div class="content-ar" dir="rtl"><?= nl2br(htmlspecialchars($abschnitt['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
      <?php endif; ?>
    </div>

  <?php elseif ($typ === 'vergleich'): ?>
    <div class="erklaerung-section">
      <?php if (!empty($abschnitt['titel']['de'])): ?>
        <h3><?= htmlspecialchars($abschnitt['titel']['de'], ENT_QUOTES, 'UTF-8') ?></h3>
      <?php endif; ?>
      <?php renderVergleich($abschnitt['zeilen']); ?>
      <?php if (!empty($abschnitt['medien'])): ?>
        <?php renderMedienListe($abschnitt['medien'], false); ?>
      <?php endif; ?>
    </div>

  <?php else: ?>
    <div class="erklaerung-section">
      <?php if (!empty($abschnitt['de'])): ?>
        <div class="content-de"><?= nl2br(htmlspecialchars($abschnitt['de'], ENT_QUOTES, 'UTF-8')) ?></div>
        <?php if (!empty($abschnitt['ar'])): ?>
          <div class="content-ar" dir="rtl"><?= nl2br(htmlspecialchars($abschnitt['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
        <?php endif; ?>
      <?php endif; ?>
      <?php if (!empty($abschnitt['medien'])): ?>
        <?php renderMedienListe($abschnitt['medien'], false); ?>
      <?php endif; ?>
    </div>
  <?php endif; ?>
    <?php
}


/**
 * Rendert die didaktischen Abschnitte einer Lektion (Lernziele, Wichtige
 * Wörter, Erklärung, Beispiele, Merke). Mit $mitVideos folgt nach jedem
 * Lernabschnitt sein Video (altes Modell); ohne Videos dient es als
 * Erklär-Teil nach Video 2 im Text-Modell (Gustavo, 2026-12-11).
 */
function renderDidaktikSektionen(array $aktuelleLektion, array $sections, array $tt, int $lektionNr, array $videoConfig, string $videoBasisPfad, bool $mitVideos): void
{
    foreach ($sections as $sKey => $sLabel) {
        if ($sKey === 'merke' && !empty($aktuelleLektion[$sKey]['themen'])) {
            renderZusammenfassung($aktuelleLektion[$sKey]);
        } elseif ($sKey === 'erklaerung' && !empty($aktuelleLektion[$sKey]['abschnitte'])) {
            ?>
            <div class="erklaerung-section">
              <h3><?= htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8') ?></h3>
            </div>
            <?php
            $lernabschnitte   = teileInLernabschnitte($aktuelleLektion[$sKey]['abschnitte']);
            $anzahlAbschnitte = count($lernabschnitte);
            foreach ($lernabschnitte as $abschnittIndex => $lernabschnitt) {
                $abschnittNr = $abschnittIndex + 1;
                ?>
                <section class="lernabschnitt" id="abschnitt-<?= (int) $abschnittNr ?>">
                  <div class="lernabschnitt-kopf">
                    <span class="lernabschnitt-label"><?= htmlspecialchars($tt['sectionWord'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $abschnittNr ?> <?= htmlspecialchars($tt['ofWord'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $anzahlAbschnitte ?></span>
                  </div>
                  <?php foreach ($lernabschnitt as $block) { renderErklaerungsBlock($block); } ?>
                  <?php
                  if ($mitVideos) {
                      renderVideoPlatz(
                          'L' . $lektionNr . '-A' . $abschnittNr,
                          $tt['videoWord'] . ' ' . $abschnittNr,
                          $tt['videoForSection'] . ' ' . $abschnittNr,
                          $videoConfig['lektionen'][$lektionNr][$abschnittNr] ?? null,
                          $videoBasisPfad,
                          $tt
                      );
                  }
                  ?>
                </section>
                <?php
            }
        } elseif (!empty($aktuelleLektion[$sKey]['de'])) {
            ?>
            <div class="erklaerung-section">
              <h3><?= htmlspecialchars($sLabel, ENT_QUOTES, 'UTF-8') ?></h3>
              <div class="content-de"><?= nl2br(htmlspecialchars($aktuelleLektion[$sKey]['de'], ENT_QUOTES, 'UTF-8')) ?></div>
              <?php if (!empty($aktuelleLektion[$sKey]['ar'])): ?>
                <div class="content-ar" dir="rtl"><?= nl2br(htmlspecialchars($aktuelleLektion[$sKey]['ar'], ENT_QUOTES, 'UTF-8')) ?></div>
              <?php endif; ?>
            </div>
            <?php
            if ($sKey === 'erklaerung' && !empty($aktuelleLektion['medien'])) {
                renderMedienListe($aktuelleLektion['medien']);
            }
        }
    }
}

/**
 * Rendert EINEN Video-Platz (eingebettetes Video oder Platzhalter).
 * $slotId ist die eindeutige Zuordnung, z.B. 'L5-A2' = Lektion 5, Abschnitt 2
 * oder 'FINALE-1' (steht als id/data-Attribut im HTML).
 *
 * @param mixed $eintrag Wert aus video-config.php (String oder null)
 */
function renderVideoPlatz(string $slotId, string $label, string $sub, $eintrag, string $basisPfad, array $tt): void
{
    // Bezahlschranke: Nummer aus der Slot-ID lesen (L5-A2 -> 2, FINALE-3 -> 3).
    // Video 1 ist gratis, ab Video 2 nur mit aktivem Kauf (Kurs 'bac').
    // Bei Sperre wird die Video-Quelle NICHT ins HTML geschrieben.
    $videoNr = 1;
    if (preg_match('/(?:-A|-)(\d+)$/', $slotId, $mSlot) === 1) {
        $videoNr = (int) $mSlot[1];
    }
    $gesperrt = !darfVideoSehen($GLOBALS['user'] ?? null, 'bac', $videoNr);
    $quelle = $gesperrt ? null : videoQuelle($eintrag, $basisPfad);
    ?>
    <div class="video-platz" id="video-<?= htmlspecialchars(strtolower($slotId), ENT_QUOTES, 'UTF-8') ?>" data-video-slot="<?= htmlspecialchars($slotId, ENT_QUOTES, 'UTF-8') ?>">
      <div class="video-platz-kopf">
        <span class="video-number"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        <?php if ($sub !== ''): ?>
          <span class="video-platz-sub"><?= htmlspecialchars($sub, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </div>
      <?php if ($quelle !== null && $quelle['typ'] === 'iframe'): ?>
        <div class="video-frame">
          <iframe src="<?= htmlspecialchars($quelle['src'], ENT_QUOTES, 'UTF-8') ?>" title="<?= htmlspecialchars(trim($label . ' ' . $sub), ENT_QUOTES, 'UTF-8') ?>" loading="lazy" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
          <?= videoWasserzeichenHtml($GLOBALS['user'] ?? null) ?>
        </div>
      <?php elseif ($quelle !== null): ?>
        <div class="video-frame">
          <video controls preload="metadata" playsinline src="<?= htmlspecialchars($quelle['src'], ENT_QUOTES, 'UTF-8') ?>"></video>
          <?= videoWasserzeichenHtml($GLOBALS['user'] ?? null) ?>
        </div>
      <?php elseif ($gesperrt && videoQuelle($eintrag, $basisPfad) !== null): ?>
        <?= paywallKarteHtml('bac', $label) ?>
      <?php else: ?>
        <div class="video-thumb"><span class="play-icon" aria-hidden="true">&#9654;</span></div>
        <div class="video-title-placeholder"><?= htmlspecialchars($tt['videoSoon'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>
    </div>
    <?php
}

/** 
 * Übersetzungen für den von dieser Seite selbst gerenderten Text.
 * Gleiches Muster wie in uebungen-themen.php ($pageStrings/$tt). Die
 * Teil-Labels und Thema-Titel kommen direkt aus $teile.
 */
$pageStrings = [
    'de' => [
        'pageTitle'       => 'Die Lektionen — Deutsch Bac',
        'eyebrow'         => 'Vorbereitung',
        'heading'         => 'Die Lektionen',
        'sub'             => 'Suche eine Lektion oder wähle ein Thema – die Erklärung kommt Schritt für Schritt, nach jedem Abschnitt folgt direkt das passende Video.',
        'themenWord'      => 'Themen',
        'lessonSing'      => 'Lektion',
        'lessonPlural'    => 'Lektionen',
        'lessonLabel'     => 'Lektion',
        'backToOverview'  => 'Zurück zu den Lektionen',
        'backToTopics'    => 'Zurück zu Übungen nach Themen',
        'openLektion'     => 'Lektion öffnen',
        'startExercises'  => 'Übungen starten',
        'noMoreLessons'   => '',
        'comingSoonCard'  => 'Inhalt folgt in Kürze.',
        'comingSoonBig'   => 'Die ausführliche Erklärung zu dieser Lektion wird als Nächstes ergänzt.',
        'available'       => 'Inhalte verfügbar',
        'inPreparation'   => 'In Vorbereitung',
        'sectionLernziele'=> 'Lernziele',
        'sectionWoerter'  => 'Wichtige Wörter',
        'sectionErklaerung'=> 'Erklärung',
        'sectionBeispiele'=> 'Beispiele',
        'sectionMerke'    => 'Merke',
        'notFound'        => 'Dieses Thema wurde nicht gefunden.',
        'searchLabel'     => 'Lektion suchen',
        'searchPlaceholder' => 'Lektion suchen …',
        'noResults'       => 'Keine passende Lektion gefunden.',
        'sectionWord'     => 'Abschnitt',
        'ofWord'          => 'von',
        'sectionSing'     => 'Abschnitt',
        'sectionPlural'   => 'Abschnitte',
        'videoWord'       => 'Video',
        'videoSing'       => 'Video',
        'videoPlural'     => 'Videos',
        'videoForSection' => 'zu Abschnitt',
        'videoSoon'       => 'Video folgt in Kürze.',
        'finalVideo'      => 'Finale Video',
        'finalBadge'      => 'Abschluss',
    ],
    'ar' => [
        'pageTitle'       => 'الدروس — Deutsch Bac',
        'eyebrow'         => 'التحضير',
        'heading'         => 'الدروس',
        'sub'             => 'ابحث عن درس أو اختر موضوعًا — الشرح خطوة بخطوة، وبعد كل قسم يظهر الفيديو المناسب مباشرة.',
        'themenWord'      => 'مواضيع',
        'lessonSing'      => 'درس',
        'lessonPlural'    => 'دروس',
        'lessonLabel'     => 'الدرس',
        'backToOverview'  => 'العودة إلى الدروس',
        'backToTopics'    => 'العودة إلى التمارين حسب المواضيع',
        'openLektion'     => 'فتح الدرس',
        'startExercises'  => 'بدء التمارين',
        'noMoreLessons'   => 'لا توجد دروس أخرى.',
        'comingSoonCard'  => 'المحتوى قادم قريبًا.',
        'comingSoonBig'   => 'سيتم إضافة الشرح المفصل لهذا الدرس لاحقًا.',
        'available'       => 'المحتوى متاح',
        'inPreparation'   => 'قيد التحضير',
        'sectionLernziele'=> 'أهداف الدرس',
        'sectionWoerter'  => 'كلمات مهمة',
        'sectionErklaerung'=> 'الشرح',
        'sectionBeispiele'=> 'أمثلة',
        'sectionMerke'    => 'تذكّر',
        'notFound'        => 'هذا الموضوع غير موجود.',
        'searchLabel'     => 'ابحث عن درس',
        'searchPlaceholder' => 'ابحث عن درس …',
        'noResults'       => 'لا يوجد درس مطابق.',
        'sectionWord'     => 'القسم',
        'ofWord'          => 'من',
        'sectionSing'     => 'قسم',
        'sectionPlural'   => 'أقسام',
        'videoWord'       => 'فيديو',
        'videoSing'       => 'فيديو',
        'videoPlural'     => 'فيديوهات',
        'videoForSection' => 'للقسم',
        'videoSoon'       => 'الفيديو قادم قريبًا.',
        'finalVideo'      => 'فيديو ختامي',
        'finalBadge'      => 'الختام',
    ],
];
$tt = $pageStrings[$currentLang] ?? $pageStrings['de'];

/**
 * GET-Parameter (gleiches Muster wie uebungen-themen.php -> uebung.php):
 * ?thema=<key> zeigt die Lektionsliste eines Themas,
 * ?thema=<key>&lektion=<n> zeigt die Erklärung einer einzelnen Lektion.
 */
$themaKey = isset($_GET['thema']) ? (string) $_GET['thema'] : null;
$lektionNr = isset($_GET['lektion']) ? (int) $_GET['lektion'] : null;

$aktuellerTeil  = null;
$aktuellesThema = null;
if ($themaKey !== null) {
    foreach ($teile as $teil) {
        foreach ($teil['themen'] as $t) {
            if ($t['key'] === $themaKey) {
                $aktuellerTeil  = $teil;
                $aktuellesThema = $t;
                break 2;
            }
        }
    }
}

$aktuelleLektion = null;
if ($aktuellesThema !== null && $lektionNr !== null) {
    [$lessonFrom, $lessonTo] = $aktuellesThema['lessons'];
    if ($lektionNr >= $lessonFrom && $lektionNr <= $lessonTo && lektionVerfuegbar($lektionInhalte, $lektionNr)) {
        $aktuelleLektion = lektionInhalt($lektionInhalte, $lektionNr);
    }
}

// Ansicht bestimmen: 'lektion' (Erklärung), 'thema' (Lektionsliste),
// 'uebersicht' (Teil/Thema-Menü) oder 'notfound' (ungültiger ?thema=-Wert).
if ($aktuellesThema !== null && $aktuelleLektion !== null) {
    $view = 'lektion';
} elseif ($aktuellesThema !== null) {
    $view = 'thema';
} elseif ($themaKey !== null) {
    $view = 'notfound';
} else {
    $view = 'uebersicht';
}

// Lern-Kontext für die Seitenleiste (siehe lern-kontext.php): Wird eine Lektion geöffnet, führt
// "Übungen" in der Seitenleiste zu den Übungen DIESER Lektion; in den Listen ist keine Lektion gewählt.
if ($view === 'lektion') {
    setzeLernKontext((string) $aktuellesThema['key'], (int) $lektionNr, (string) ($aktuelleLektion['title'] ?? ''));
} elseif ($view === 'uebersicht' || $view === 'thema') {
    loescheLernKontext();
}
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8') ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= htmlspecialchars($tt['pageTitle'], ENT_QUOTES, 'UTF-8') ?></title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }

.wrap{ max-width:960px; margin:0 auto; padding:40px 24px 64px; }

.page-head{ margin-bottom:8px; }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
.back-link{ display:inline-block; margin-bottom:14px; font-size:13px; font-weight:600; color:var(--ink-soft); text-decoration:none; }
.back-link:hover{ color:var(--prussian); }
h1{ font-size:26px; line-height:1.25; }
h2.thema-heading-title{ font-size:20px; line-height:1.3; margin-top:2px; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; max-width:640px; }

@media (max-width:600px){
  .wrap{ padding:28px 16px 48px; }
}

/* --- Teil-Sektionen (gleiches Muster wie video-erklaerung.php) --- */
.teil-section{ margin-top:32px; }
.teil-section:first-of-type{ margin-top:28px; }

.teil-heading{ display:flex; align-items:baseline; gap:10px; margin-bottom:14px; }
.teil-heading .teil-label{
  font-size:12px; font-weight:700; letter-spacing:.05em; text-transform:uppercase;
  color:var(--white); background:var(--prussian); border-radius:999px; padding:5px 12px;
}
.teil-heading .teil-count{ font-size:13px; color:var(--ink-soft); }

.thema-list{ display:flex; flex-direction:column; gap:12px; }

.thema-card{
  display:flex; align-items:center; justify-content:space-between; gap:14px;
  padding:16px 20px; border-radius:14px;
  text-decoration:none; color:#fff;
  background:linear-gradient(120deg,#1E3A5F,#3E6DA3);
  box-shadow:0 4px 14px rgba(27,36,48,.16);
}
.thema-card.g1{ background:linear-gradient(120deg,#1E3A5F,#3E6DA3); }
.thema-card.g2{ background:linear-gradient(120deg,#0E4A2F,#2E7D5B); }
.thema-card.g3{ background:linear-gradient(120deg,#7A3B10,#C07A2E); }
.thema-card.g4{ background:linear-gradient(120deg,#5B2A6E,#8E5BA6); }
.thema-card.g5{ background:linear-gradient(120deg,#8C2D1F,#C05A3A); }
.thema-card.g6{ background:linear-gradient(120deg,#14505C,#2E8C9E); }
.thema-card .thema-title{ color:#fff; font-size:18px; }
.thema-card .thema-meta{ color:rgba(255,255,255,.85); font-size:13px; }
.thema-card .thema-meta .lesson-range{ color:#fff; font-weight:700; }
.thema-nr{
  display:inline-block; align-self:flex-start; background:rgba(255,255,255,.22); color:#fff;
  font-size:11px; font-weight:800; letter-spacing:.07em; text-transform:uppercase;
  padding:3px 10px; border-radius:999px; margin-bottom:6px;
}
.thema-card .thema-status{ background:rgba(255,255,255,.2); color:#fff; margin-top:8px; align-self:flex-start; }
.thema-card .thema-status.available{ background:rgba(255,255,255,.28); color:#fff; }
.thema-card .thema-status.pending{ background:rgba(255,255,255,.14); color:rgba(255,255,255,.8); }
.thema-thumb{
  flex:0 0 auto; width:104px; height:64px; object-fit:cover; border-radius:10px;
  border:2px solid rgba(255,255,255,.65); box-shadow:0 3px 10px rgba(0,0,0,.25);
}
@media (max-width:700px){ .thema-thumb{ display:none; } }
/* Jede Einheit als eigene Gruppe: weisses Panel + Abstand trennt die Einheiten klar */
.thema-list{ gap:26px; }
.thema-block{
  background:var(--white); border:1px solid var(--line); border-radius:18px;
  padding:14px; box-shadow:0 2px 10px rgba(27,36,48,.05);
}
.thema-block .lektion-liste{ padding:10px 2px 2px; margin:0; }
.thema-heading{ display:flex; flex-direction:column; gap:4px; }
.thema-title{ font-size:15.5px; font-weight:700; color:var(--ink); }
.thema-meta{ font-size:13px; color:var(--ink-soft); }
.thema-meta .lesson-range{ color:var(--prussian); font-weight:600; }

.thema-status{
  flex:0 0 auto; font-size:11.5px; font-weight:700; letter-spacing:.03em;
  padding:5px 10px; border-radius:999px; white-space:nowrap;
}
.thema-status.available{ background:rgba(30,58,95,0.1); color:var(--prussian); }
.thema-status.pending{ background:rgba(75,85,99,0.08); color:var(--ink-soft); }

.thema-chevron{
  flex:0 0 auto; width:28px; height:28px; display:flex; align-items:center; justify-content:center;
  border-radius:50%; background:rgba(30,58,95,0.06); color:var(--prussian); font-size:14px;
}

/* --- Lektionskarten (Thema-Ansicht) --- */
.lesson-grid{ display:flex; flex-direction:column; gap:10px; margin-top:18px; }

.lesson-card{
  display:flex; align-items:center; gap:14px; padding:16px 18px;
  border:1px solid var(--line); border-radius:14px; background:var(--white);
}
.lesson-card .icon{
  flex:0 0 auto; width:38px; height:38px; border-radius:10px;
  background:rgba(30,58,95,0.08); color:var(--prussian);
  display:flex; align-items:center; justify-content:center; font-size:14px; font-weight:700;
}
.lesson-card .lesson-info{ display:flex; flex-direction:column; gap:2px; flex:1; min-width:0; }
.lesson-card .lesson-tag{ font-size:11.5px; font-weight:700; letter-spacing:.03em; text-transform:uppercase; color:var(--prussian); }
.lesson-card .lesson-title{ font-size:14.5px; font-weight:600; color:var(--ink); }
.lesson-card .lesson-title-placeholder{ font-size:13px; color:var(--ink-soft); font-style:italic; }

.lesson-card .open-btn{
  flex:0 0 auto; display:inline-flex; align-items:center; justify-content:center;
  padding:9px 16px; border-radius:9px; font-size:13px; font-weight:600; white-space:nowrap;
  text-decoration:none; border:1px solid var(--line); background:var(--white); color:var(--ink-soft);
  opacity:0.6; cursor:not-allowed;
}
.lesson-card .open-btn.enabled{
  background:var(--prussian); color:var(--white); border-color:var(--prussian); opacity:1; cursor:pointer;
}

.no-more-lessons{ margin-top:14px; font-size:13px; color:var(--ink-soft); font-style:italic; text-align:center; }

/* --- Lektion-Erklärungsseite --- */
.lektion-head{ margin-bottom:24px; }
.lektion-tag{ font-size:12px; font-weight:700; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }

.erklaerung-section{
  background:var(--white); border:1px solid var(--line); border-radius:16px;
  padding:20px 22px; margin-bottom:14px;
}
.erklaerung-section h3{ font-size:14.5px; color:var(--prussian); margin-bottom:8px; }
.erklaerung-section .content-de{ font-size:14.5px; line-height:1.65; color:var(--ink); }
.erklaerung-section .content-ar{
  margin-top:10px; padding-top:10px; border-top:1px dashed var(--line);
  font-size:14px; line-height:1.8; color:var(--ink-soft);
}
.erklaerung-section .placeholder{ font-size:13.5px; color:var(--ink-soft); font-style:italic; }

.erklaerung-media .media-frame{
  background:var(--paper); border:1px solid var(--line); border-radius:12px;
  padding:8px; overflow:hidden;
}
.erklaerung-media .media-frame img{ display:block; width:100%; height:auto; }
.erklaerung-media .media-caption{ font-size:13px; margin-top:10px; }
.erklaerung-media .media-caption.content-ar{ font-size:12.5px; }

/* Absatz-eigenes Diagramm: kleiner, zentriert, mit etwas Abstand zum Text darüber */
.media-block{ margin-top:14px; padding-top:14px; border-top:1px dashed var(--line); }
.media-block .media-title{
  font-size:12.5px; font-weight:700; color:var(--prussian);
  text-align:center; margin-bottom:8px;
}
.media-block .media-frame{
  background:var(--paper); border:1px solid var(--line); border-radius:10px;
  padding:6px; max-width:640px; margin:0 auto; overflow:hidden;
}
.media-block .media-frame img{ display:block; width:100%; height:auto; }
.media-block .media-caption{ font-size:12.5px; max-width:640px; margin:8px auto 0; text-align:center; }

@media (max-width:600px){
  .media-block .media-frame{ max-width:100%; }
  .media-block .media-caption{ max-width:100%; }
}

/* Größere Variante für eigenständige Diagramme (z.B. Lektion 2: Tabellen-
   und Struktur-Diagramme), die mehr Platz zum Lesen brauchen als die
   kleinen Absatz-Illustrationen von Lektion 1. */
.media-block.media-block-gross .media-frame{ max-width:100%; }
.media-block.media-block-gross .media-caption{ max-width:100%; }
@media (max-width:600px){
  .media-block.media-block-gross .media-frame{ max-width:100%; }
  .media-block.media-block-gross .media-caption{ max-width:100%; }
}

.pending-box{
  margin-top:8px; padding:28px 24px; background:var(--white); border:1px solid var(--line);
  border-radius:16px; text-align:center; color:var(--ink-soft); font-size:14px; line-height:1.6;
}

.start-exercises-btn{
  margin-top:20px; display:inline-flex; align-items:center; justify-content:center;
  padding:12px 22px; border-radius:11px; font-size:14.5px; font-weight:700;
  text-decoration:none; background:var(--prussian); color:var(--white);
}

.not-found-box{
  margin-top:32px; padding:32px 24px; background:var(--white); border:1px solid var(--line);
  border-radius:16px; text-align:center; color:var(--ink-soft);
}

/* --- Lektion 2: visuelle Bausteine (Tabellen, Merkkästen, Struktur, Zusammenfassung) --- */
.abschnitt-titel{
  margin:26px 0 4px; padding-bottom:6px; border-bottom:2px solid var(--brick);
  display:flex; align-items:baseline; justify-content:space-between; gap:10px; flex-wrap:wrap;
}
.abschnitt-titel:first-of-type{ margin-top:4px; }
.abschnitt-titel h3{ font-size:16px; color:var(--prussian); }
.abschnitt-titel .abschnitt-titel-ar{ font-size:13.5px; color:var(--ink-soft); }

.grammatik-tabelle-wrap{ overflow-x:auto; -webkit-overflow-scrolling:touch; }
table.grammatik-tabelle{ width:100%; border-collapse:collapse; font-size:13.5px; }
table.grammatik-tabelle caption{
  text-align:left; font-size:12.5px; font-weight:700; color:var(--prussian); margin-bottom:8px;
}
table.grammatik-tabelle th{
  text-align:left; padding:9px 10px; background:var(--prussian); color:var(--white);
  font-size:12px; font-weight:700; letter-spacing:.02em; white-space:nowrap;
}
table.grammatik-tabelle th:first-child{ border-radius:8px 0 0 0; }
table.grammatik-tabelle th:last-child{ border-radius:0 8px 0 0; }
table.grammatik-tabelle td{ padding:9px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
table.grammatik-tabelle tr:nth-child(even) td{ background:var(--paper); }
table.grammatik-tabelle td.ar-zelle{ direction:rtl; text-align:right; color:var(--ink-soft); }


/* Verben mit festen Präpositionen (Lektion 2): Farben + aufklappbare Tabellen */
.vp{ font-size:14.5px; line-height:1.65; }
.vp p{ margin:10px 0; }
.vp h4{ font-size:16px; color:var(--prussian); margin:18px 0 8px; }
.vp h5{ font-size:14.5px; color:var(--prussian); margin:16px 0 6px; }
.vp-list{ margin:8px 0 8px 22px; }
.vp-list li{ margin:5px 0; }
.vp-akk-t{ color:#1D4ED8; font-weight:700; }
.vp-dat-t{ color:#B91C1C; font-weight:700; }
.vp-prae{ color:#7C3AED; font-weight:800; }
.vp-wo-t{ color:#B45309; font-weight:800; }
.vp-legend{ display:flex; flex-wrap:wrap; gap:8px; align-items:center; margin:14px 0; padding:12px; border:1px solid var(--line); border-radius:12px; background:var(--paper); }
.vp-chip{ padding:4px 10px; border-radius:999px; font-weight:700; font-size:13px; }
.vp-chip.vp-akk{ background:#DBEAFE; color:#1D4ED8; }
.vp-chip.vp-dat{ background:#FEE2E2; color:#B91C1C; }
.vp-prae-chip{ background:#EDE9FE; color:#7C3AED; }
.vp-chip.vp-wo{ background:#FEF3C7; color:#B45309; }
.vp-scroll{ overflow-x:auto; -webkit-overflow-scrolling:touch; margin:10px 0; }
.vp-table{ width:100%; border-collapse:collapse; font-size:13.5px; }
.vp-table th{ text-align:left; padding:9px 10px; color:#fff; background:var(--prussian); }
.vp-akk-box .vp-table th{ background:#1D4ED8; }
.vp-dat-box .vp-table th{ background:#B91C1C; }
.vp-table td{ padding:9px 10px; border-bottom:1px solid var(--line); vertical-align:top; }
.vp-table tr:nth-child(even) td{ background:var(--paper); }
.vp-details{ margin:12px 0; border:1px solid var(--line); border-radius:12px; background:#fff; overflow:hidden; }
.vp-details summary{ cursor:pointer; list-style:none; padding:13px 16px; font-weight:800; color:var(--prussian); background:#EEF2F8; }
.vp-details summary::-webkit-details-marker{ display:none; }
.vp-details summary::after{ content:"▾"; float:right; }
.vp-details[open] summary::after{ content:"▴"; }
.vp-details .vp-body{ padding:6px 16px 16px; }
.vp-details .vp-scroll{ margin:0; }
.vp-note,.vp-warn{ margin:14px 0; padding:13px 15px; border-radius:12px; background:#EEF2F8; border-left:5px solid #1D4ED8; }
.vp-warn{ background:#FEF2F2; border-left-color:#B91C1C; }
.vp-grid{ display:grid; grid-template-columns:1fr 1fr; gap:12px; margin:10px 0; }
.vp-card{ border:1px solid var(--line); border-radius:12px; padding:13px 15px; background:#fff; }
.vp-akk-card{ border-top:5px solid #1D4ED8; }
.vp-dat-card{ border-top:5px solid #B91C1C; }
@media (max-width:700px){ .vp-grid{ grid-template-columns:1fr; } .vp-table{ font-size:12.5px; } }

.merkkasten{
  margin-top:14px; padding:16px 18px; background:rgba(179,73,47,0.06);
  border:1px solid rgba(179,73,47,0.25); border-left:4px solid var(--brick); border-radius:12px;
}
.merkkasten .merkkasten-titel{
  font-size:13.5px; font-weight:700; color:var(--brick); margin-bottom:6px;
  display:flex; align-items:center; gap:6px;
}
.merkkasten .merkkasten-titel::before{ content:"📌"; font-size:13px; }
.merkkasten .content-de{ font-size:14px; line-height:1.6; }
.merkkasten .content-ar{
  margin-top:8px; padding-top:8px; border-top:1px dashed rgba(179,73,47,0.25);
  font-size:13.5px; color:var(--ink-soft);
}

.frage-liste{ display:flex; flex-direction:column; gap:8px; margin-top:10px; }
.frage-item{
  display:flex; flex-wrap:wrap; align-items:baseline; gap:8px; padding:10px 12px;
  background:var(--paper); border:1px solid var(--line); border-radius:10px; font-size:13.5px;
}
.frage-item .frage-de{ font-weight:700; color:var(--prussian); }
.frage-item .frage-ar{ color:var(--ink-soft); }

.struktur-box{
  margin-top:12px; padding:16px; background:var(--paper); border:1px dashed var(--prussian);
  border-radius:12px; text-align:center;
}
.struktur-box .struktur-formel{ font-size:14.5px; font-weight:700; color:var(--prussian); }
.struktur-box .struktur-pfeil{ margin:0 6px; color:var(--brick); }
.struktur-box .struktur-beispiel{ margin-top:10px; font-size:14px; color:var(--ink); }
.struktur-box .struktur-beispiel .pfeil-ergebnis{ display:block; margin-top:4px; color:var(--prussian); font-weight:600; }

.vergleich-grid{ display:flex; flex-direction:column; gap:10px; margin-top:10px; }
.vergleich-zeile{
  display:flex; flex-wrap:wrap; align-items:center; gap:10px; padding:10px 12px;
  background:var(--paper); border:1px solid var(--line); border-radius:10px; font-size:13.5px;
}
.vergleich-zeile .vergleich-alt{ flex:1 1 200px; color:var(--ink-soft); }
.vergleich-zeile .vergleich-pfeil{ color:var(--brick); font-weight:700; }
.vergleich-zeile .vergleich-neu{ flex:1 1 200px; font-weight:600; color:var(--prussian); }

.zusammenfassung-box{
  margin-top:8px; padding:20px 22px; background:var(--prussian); color:var(--white);
  border-radius:16px; margin-bottom:14px;
}
.zusammenfassung-box h3{ font-size:15px; margin-bottom:14px; color:var(--white); }
.zusammenfassung-grid{ display:flex; flex-direction:column; gap:12px; }
.zusammenfassung-karte{
  background:rgba(255,255,255,0.08); border:1px solid rgba(255,255,255,0.15);
  border-radius:12px; padding:14px 16px;
}
.zusammenfassung-karte .zk-titel{ font-size:13.5px; font-weight:700; margin-bottom:6px; }
.zusammenfassung-karte .zk-regel{ font-size:13px; line-height:1.55; opacity:.95; }
.zusammenfassung-karte .zk-beispiel{ margin-top:6px; font-size:13px; font-style:italic; opacity:.85; }
.zusammenfassung-karte .zk-ar{
  margin-top:8px; padding-top:8px; border-top:1px dashed rgba(255,255,255,0.2);
  font-size:12.5px; opacity:.9;
}

@media (max-width:600px){
  table.grammatik-tabelle{ font-size:12.5px; }
  table.grammatik-tabelle th, table.grammatik-tabelle td{ padding:7px 8px; }
}

/* --- Die Lektionen: Suche + Lektionsliste je Thema --- */
.lektionen-suche{ margin:18px 0 6px; max-width:520px; }
.lektionen-suche-input{
  width:100%; padding:12px 14px; font:inherit; font-size:15px; color:var(--ink);
  background:var(--white); border:1px solid var(--line); border-radius:12px; outline:none;
  transition:border-color .15s ease, box-shadow .15s ease;
}
.lektionen-suche-input:focus{ border-color:var(--prussian); box-shadow:0 0 0 3px rgba(30,58,95,0.12); }
.visually-hidden{ position:absolute; width:1px; height:1px; overflow:hidden; clip:rect(0 0 0 0); white-space:nowrap; }
.suche-leer{ margin-top:22px; padding:18px; text-align:center; color:var(--ink-soft); font-size:14px; background:var(--white); border:1px dashed var(--line); border-radius:12px; }
[hidden]{ display:none !important; }

.thema-block{ display:flex; flex-direction:column; gap:8px; }
.lektion-liste{ list-style:none; display:grid; grid-template-columns:repeat(2, 1fr); gap:8px; margin:0 0 6px; padding:0 4px; }
.lektion-eintrag a{
  display:flex; align-items:center; gap:10px; padding:10px 12px;
  background:var(--white); border:1px solid var(--line); border-radius:10px;
  color:var(--ink); text-decoration:none; transition:border-color .15s ease, background .15s ease;
}
.lektion-eintrag a:hover{ border-color:var(--prussian); background:rgba(30,58,95,0.03); }
.lektion-nr{
  flex:0 0 auto; min-width:26px; height:26px; padding:0 6px; border-radius:8px;
  display:inline-flex; align-items:center; justify-content:center;
  background:var(--prussian); color:var(--white); font-size:12px; font-weight:700;
}
.lektion-text{ display:flex; flex-direction:column; min-width:0; }
.lektion-titel{ font-size:14px; font-weight:600; line-height:1.3; }
.lektion-meta{ font-size:12px; color:var(--ink-soft); }
/* Video-Karten (Udemy-Stil): Bild-Cover statt nur Text */
.lektion-liste{ gap:12px; }
.lektion-eintrag a.vkarte{
  display:flex; flex-direction:column; align-items:stretch; gap:0; padding:0; height:100%;
  border-radius:14px; overflow:hidden; transition:box-shadow .15s ease, transform .15s ease, border-color .15s ease;
}
.lektion-eintrag a.vkarte:hover{ box-shadow:0 8px 22px rgba(27,36,48,.13); transform:translateY(-2px); }
.vkarte-cover{
  position:relative; height:92px; display:flex; align-items:center; justify-content:center;
  background:linear-gradient(135deg,#1E3A5F,#3E6DA3);
}
.vkarte-cover.g1{ background:linear-gradient(135deg,#1E3A5F,#3E6DA3); }
.vkarte-cover.g2{ background:linear-gradient(135deg,#0E4A2F,#2E7D5B); }
.vkarte-cover.g3{ background:linear-gradient(135deg,#7A3B10,#C07A2E); }
.vkarte-cover.g4{ background:linear-gradient(135deg,#5B2A6E,#8E5BA6); }
.vkarte-cover.g5{ background:linear-gradient(135deg,#8C2D1F,#C05A3A); }
.vkarte-cover.g6{ background:linear-gradient(135deg,#14505C,#2E8C9E); }
.vkarte-play{
  width:42px; height:42px; border-radius:50%; background:rgba(255,255,255,.94); color:#1E3A5F;
  display:flex; align-items:center; justify-content:center; font-size:15px; padding-left:3px;
  box-shadow:0 3px 10px rgba(0,0,0,.25);
}
.vkarte-ribbon{
  position:absolute; top:8px; left:8px; background:rgba(27,36,48,.88); color:#fff;
  font-size:11px; font-weight:700; padding:3px 9px; border-radius:999px; letter-spacing:.02em;
}
.vkarte-ribbon.ok{ background:#0E4A2F; }
.vkarte-nr{
  position:absolute; bottom:8px; right:10px; color:rgba(255,255,255,.92);
  font-size:11.5px; font-weight:700; letter-spacing:.03em;
}
.vkarte-cover{ height:128px; }
.vkarte-img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
.vkarte-play{ position:relative; z-index:1; }
.vkarte-ribbon, .vkarte-nr{ z-index:1; }
.vkarte-body{ padding:11px 13px 13px; display:flex; flex-direction:column; gap:3px; }

/* --- Lektionsseite wie eine Udemy-Kursseite --- */
.kurs-hero{
  background:linear-gradient(120deg,#16283F,#1E3A5F 55%,#3E6DA3);
  color:#fff; border-radius:18px; padding:24px 26px; margin-bottom:20px;
}
.kurs-crumb{ font-size:12.5px; color:rgba(255,255,255,.75); margin-bottom:8px; }
.kurs-hero h1{ color:#fff; font-size:clamp(22px,3.4vw,32px); line-height:1.25; margin:0 0 12px; }
.kurs-hero-meta{ display:flex; flex-wrap:wrap; gap:8px 18px; align-items:center; font-size:13.5px; color:rgba(255,255,255,.88); }
.kurs-badge{ background:#C07A2E; color:#fff; font-weight:700; font-size:12px; padding:3px 10px; border-radius:999px; }
.kurs-badge.ok{ background:#2E7D5B; }
.kurs-grid{ display:grid; grid-template-columns:minmax(0,1fr) 320px; gap:22px; align-items:start; }
@media (max-width:900px){ .kurs-grid{ grid-template-columns:1fr; } .kurs-aside{ order:-1; } }
.kurs-main{ min-width:0; }
.kurs-main .video-platz{ margin-top:0; }
.lern-box{ border:1px solid var(--line); background:var(--white); border-radius:14px; padding:18px 20px; margin:18px 0; }
.lern-box h2, .inhalt-box h2{ font-size:17px; margin:0 0 12px; }
.lern-box ul{ list-style:none; display:grid; grid-template-columns:1fr 1fr; gap:8px 22px; }
@media (max-width:700px){ .lern-box ul{ grid-template-columns:1fr; } }
.lern-box li{ font-size:14px; padding-left:24px; position:relative; }
.lern-box li::before{ content:"\2713"; position:absolute; left:0; color:#2E7D5B; font-weight:800; }
.inhalt-box{ margin:18px 0; }
.inhalt-liste{ list-style:none; border:1px solid var(--line); border-radius:14px; overflow:hidden; background:var(--white); }
.inhalt-liste li + li{ border-top:1px solid var(--line); }
.inhalt-liste a{ display:flex; align-items:center; gap:12px; padding:12px 16px; text-decoration:none; color:var(--ink); }
.inhalt-liste a:hover{ background:var(--paper); }
.inhalt-play{ flex:0 0 auto; width:28px; height:28px; border-radius:50%; background:var(--prussian); color:#fff; display:flex; align-items:center; justify-content:center; font-size:10px; padding-left:2px; }
.inhalt-play.lock{ background:#9AA3AF; font-size:12px; padding-left:0; }
.inhalt-titel{ flex:1; font-size:14px; font-weight:600; }
.inhalt-badge{ font-size:12px; color:var(--ink-soft); white-space:nowrap; }
.inhalt-badge.gratis{ color:#0E4A2F; font-weight:700; }
.text-blatt{
  background:#FFFEF9; border:1.5px solid var(--ink); border-radius:8px;
  padding:22px 24px; margin:0 0 20px;
}
.text-blatt-kopf{ font-weight:800; letter-spacing:.06em; font-size:13px; margin-bottom:4px; }
.text-blatt-titel{ font-family:Georgia,'Times New Roman',serif; font-size:21px; margin:0 0 12px; }
.text-blatt-inhalt{ font-family:Georgia,'Times New Roman',serif; font-size:16.5px; line-height:1.8; }
.text-blatt-inhalt p{ margin:0 0 12px; }
.text-blatt-inhalt .text-gesperrt{ font-family:inherit; font-size:14px; font-weight:700; color:var(--prussian); }
.kurs-hinweis{ border:1px dashed var(--prussian); background:rgba(30,58,95,.06); border-radius:14px; padding:16px 18px; font-size:14px; margin:18px 0; }
.kurs-aside{ position:sticky; top:16px; }
@media (max-width:900px){ .kurs-aside{ position:static; } }
.kurs-karte{ background:var(--white); border:1px solid var(--line); border-radius:16px; overflow:hidden; box-shadow:0 10px 30px rgba(27,36,48,.13); }
.kurs-karte-cover{ position:relative; aspect-ratio:16/9; background:linear-gradient(135deg,#1E3A5F,#3E6DA3); display:flex; align-items:center; justify-content:center; }
.kurs-karte-cover img{ position:absolute; inset:0; width:100%; height:100%; object-fit:cover; }
.kurs-karte-play{ position:relative; z-index:1; width:54px; height:54px; border-radius:50%; background:rgba(255,255,255,.95); color:var(--prussian); display:flex; align-items:center; justify-content:center; font-size:19px; padding-left:4px; box-shadow:0 4px 14px rgba(0,0,0,.3); }
.kurs-karte-body{ padding:18px 20px 20px; }
.kurs-preis-label{ font-size:13px; color:var(--ink-soft); }
.kurs-preis{ font-size:30px; font-weight:800; margin:2px 0 12px; }
.kurs-frei{ font-size:17px; font-weight:800; color:#0E4A2F; margin-bottom:12px; }
.kurs-drinn{ list-style:none; display:flex; flex-direction:column; gap:7px; margin-bottom:16px; }
.kurs-drinn li{ font-size:13.5px; padding-left:22px; position:relative; }
.kurs-drinn li::before{ content:"\2713"; position:absolute; left:0; color:#2E7D5B; font-weight:800; }
.kurs-kaufen-btn{ display:block; text-align:center; background:var(--prussian); color:#fff; font-weight:700; padding:13px; border-radius:10px; text-decoration:none; }
.kurs-kaufen-btn:hover{ filter:brightness(1.12); }
.kurs-kaufen-btn.sekundaer{ background:#2E7D5B; }
.kurs-zahlung{ text-align:center; font-size:12px; color:var(--ink-soft); margin-top:10px; }
@media (max-width:700px){ .lektion-liste{ grid-template-columns:1fr; } }

/* --- Lektionsseite: breite, ausführliche Lernfläche + Kurs-Karte rechts --- */
.wrap.wrap-lektion{
  width:100%; max-width:1560px;
  padding:34px clamp(20px,2.6vw,44px) 76px;
}
.wrap-lektion .kurs-hero{ padding:32px 36px; margin-bottom:28px; }
.wrap-lektion .kurs-hero h1{ font-size:clamp(28px,3.2vw,40px); }
.wrap-lektion .kurs-grid{
  direction:ltr;
  grid-template-columns:minmax(0,1fr) 340px;
  gap:32px;
}
html[dir="rtl"] .wrap-lektion .kurs-main,
html[dir="rtl"] .wrap-lektion .kurs-aside{ direction:rtl; }
.wrap-lektion .kurs-main{ width:100%; }
.wrap-lektion .lern-box{ padding:26px 30px; margin:0 0 24px; border-radius:18px; }
.wrap-lektion .lern-box h2,
.wrap-lektion .inhalt-box h2{ font-size:20px; margin-bottom:16px; }
.wrap-lektion .lern-box li{ font-size:15.5px; line-height:1.55; }
.wrap-lektion .inhalt-box{ margin:0 0 28px; }
.wrap-lektion .inhalt-liste{ border-radius:18px; }
.wrap-lektion .inhalt-liste a{ padding:17px 20px; }
.wrap-lektion .inhalt-titel{ font-size:15.5px; }
.wrap-lektion .erklaerung-section{
  padding:28px 32px; margin-bottom:20px; border-radius:18px;
}
.wrap-lektion .erklaerung-section h3{ font-size:17px; margin-bottom:12px; }
.wrap-lektion .erklaerung-section .content-de{ font-size:16px; line-height:1.75; }
.wrap-lektion .erklaerung-section .content-ar{ font-size:15.5px; line-height:1.9; }
.wrap-lektion .vp{ font-size:16px; line-height:1.75; }
.wrap-lektion .vp-table{ font-size:15px; }
.wrap-lektion .vp-table th,
.wrap-lektion .vp-table td{ padding:12px 14px; }
.wrap-lektion .text-blatt{ padding:30px 34px; }
.wrap-lektion .kurs-aside{
  position:sticky; top:84px; align-self:start;
  justify-self:end; width:100%; max-width:340px;
}
.wrap-lektion .kurs-karte{ border-radius:20px; box-shadow:0 16px 38px rgba(27,36,48,.16); }
.wrap-lektion .kurs-karte-body{ padding:24px 24px 26px; }
.wrap-lektion .kurs-frei{ font-size:20px; margin-bottom:16px; }
.wrap-lektion .kurs-drinn{ gap:11px; margin-bottom:18px; }
.wrap-lektion .kurs-drinn.frei{ margin-bottom:0; }
.wrap-lektion .kurs-drinn li{ font-size:15px; line-height:1.5; }
@media (max-width:1150px){
  .wrap-lektion .kurs-grid{ grid-template-columns:minmax(0,1fr); }
  .wrap-lektion .kurs-aside{
    position:static; order:-1; justify-self:stretch; max-width:none;
  }
}
@media (max-width:700px){
  .wrap.wrap-lektion{ padding:22px 14px 52px; }
  .wrap-lektion .kurs-hero{ padding:24px 20px; }
  .wrap-lektion .lern-box,
  .wrap-lektion .erklaerung-section{ padding:20px 18px; }
  .wrap-lektion .text-blatt{ padding:22px 18px; }
  .wrap-lektion .vp-table{ font-size:13px; }
  .wrap-lektion .vp-table th,
  .wrap-lektion .vp-table td{ padding:9px 10px; }
}

/* --- Gemeinsame Lernseite: Lernabschnitte (Erklärung) + Video-Plätze --- */
.lernabschnitt{ margin-top:30px; }
.erklaerung-section + .lernabschnitt{ margin-top:18px; }
.lernabschnitt-kopf{ margin-bottom:12px; }
.lernabschnitt-label{
  display:inline-block; font-size:12px; font-weight:700; letter-spacing:.05em; text-transform:uppercase;
  color:var(--white); background:var(--prussian); border-radius:999px; padding:5px 12px;
}
.lernabschnitt .abschnitt-titel{ margin-top:12px; }

.video-platz{ border:1px solid var(--line); border-radius:14px; overflow:hidden; background:var(--white); margin-top:18px; }
.video-platz-kopf{ display:flex; flex-wrap:wrap; align-items:baseline; gap:8px; padding:12px 14px 10px; }
.video-number{ font-size:12px; font-weight:700; letter-spacing:.03em; text-transform:uppercase; color:var(--prussian); }
.video-platz-sub{ font-size:12.5px; color:var(--ink-soft); }
.video-thumb{
  aspect-ratio:16/9; display:flex; align-items:center; justify-content:center;
  background:linear-gradient(135deg, rgba(30,58,95,0.10), rgba(30,58,95,0.04));
}
.video-thumb .play-icon{
  width:40px; height:40px; border-radius:50%; background:rgba(30,58,95,0.15); color:var(--prussian);
  display:flex; align-items:center; justify-content:center; font-size:15px;
}
.video-title-placeholder{ font-size:13.5px; color:var(--ink-soft); font-style:italic; padding:10px 14px 14px; }
.video-frame{ aspect-ratio:16/9; background:#000; position:relative; }
.wm-badge{
  position:absolute; top:10px; left:12px; z-index:6; pointer-events:none;
  font-size:12px; font-weight:600; letter-spacing:.02em;
  color:rgba(255,255,255,.85); text-shadow:0 1px 3px rgba(0,0,0,.9), 0 0 8px rgba(0,0,0,.55);
  transition:top .6s ease, left .6s ease, right .6s ease, bottom .6s ease;
}
.video-frame iframe, .video-frame video{ display:block; width:100%; height:100%; border:0; }

.lesson-card .lesson-meta{ font-size:12.5px; color:var(--ink-soft); }

/* --- Finale Wiederholung (aus der bisherigen Video-Seite übernommen) --- */
.finale-section{ margin-top:32px; }
.finale-card{
  background:linear-gradient(180deg, rgba(179,73,47,0.05), var(--white) 70px);
  border:1px solid rgba(179,73,47,0.35); border-radius:16px; padding:20px 20px 22px;
}
.finale-head{ display:flex; align-items:center; gap:8px; margin-bottom:14px; }
.finale-head .badge{
  font-size:11px; font-weight:700; letter-spacing:.03em; text-transform:uppercase; color:var(--brick);
  border:1px solid rgba(179,73,47,0.4); border-radius:999px; padding:2px 9px;
}
.finale-head .finale-title{ font-size:16.5px; font-weight:700; color:var(--ink); }
.video-grid{ display:grid; grid-template-columns:repeat(3, 1fr); gap:14px; }
.video-grid .video-platz{ margin-top:0; }
@media (max-width:860px){ .video-grid{ grid-template-columns:repeat(2, 1fr); } }
@media (max-width:560px){ .video-grid{ grid-template-columns:1fr; } }
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap<?= $view === 'lektion' ? ' wrap-lektion' : '' ?>">

    <?php if ($view === 'uebersicht'): ?>

      <div class="page-head">
        <div class="eyebrow"><?= htmlspecialchars($tt['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
        <h1 class="page-title"><?= htmlspecialchars($tt['heading'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="sub"><?= htmlspecialchars($tt['sub'], ENT_QUOTES, 'UTF-8') ?></p>
      </div>

      <div class="lektionen-suche">
        <label class="visually-hidden" for="lektionSuche"><?= htmlspecialchars($tt['searchLabel'], ENT_QUOTES, 'UTF-8') ?></label>
        <input type="search" id="lektionSuche" class="lektionen-suche-input" placeholder="<?= htmlspecialchars($tt['searchPlaceholder'], ENT_QUOTES, 'UTF-8') ?>" autocomplete="off">
      </div>
      <p class="suche-leer" id="sucheLeer" hidden><?= htmlspecialchars($tt['noResults'], ENT_QUOTES, 'UTF-8') ?></p>

      <?php $hatKaufBacU = hatAktivenKauf($user, 'bac'); $farbNr = 0; ?>
      <?php foreach ($teile as $teil):
        $teilLabel = $currentLang === 'ar' ? ($teil['label_ar'] ?? $teil['label']) : $teil['label'];
      ?>
        <section class="teil-section" id="<?= htmlspecialchars($teil['key'], ENT_QUOTES, 'UTF-8') ?>">
          <div class="teil-heading">
            <span class="teil-label"><?= htmlspecialchars($teilLabel, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="teil-count"><?= count($teil['themen']) ?> <?= htmlspecialchars($tt['themenWord'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>

          <div class="thema-list">
            <?php foreach ($teil['themen'] as $thema):
              $farbNr++;
              [$lessonFrom, $lessonTo] = $thema['lessons'];
              $lessonCount = $lessonTo - $lessonFrom + 1;
              $themaTitle  = $currentLang === 'ar' ? ($thema['title_ar'] ?? $thema['title']) : $thema['title'];
              $lessonWord  = $lessonCount === 1 ? $tt['lessonSing'] : $tt['lessonPlural'];

              $hatInhalt = false;
              for ($l = $lessonFrom; $l <= $lessonTo; $l++) {
                  if (lektionVerfuegbar($lektionInhalte, $l)) { $hatInhalt = true; break; }
              }
            ?>
              <div class="thema-block" data-thema="<?= htmlspecialchars($thema['title'] . ' ' . ($thema['title_ar'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
              <a class="thema-card g<?= (int) ((($farbNr - 1) % 6) + 1) ?>" href="bac-erklaerung.php?thema=<?= urlencode($thema['key']) ?>">
                <div class="thema-heading">
                  <span class="thema-nr">Thema <?= (int) $farbNr ?></span>
                  <div class="thema-title"><?= htmlspecialchars($themaTitle, ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="thema-meta">
                    <span class="lesson-range"><?= htmlspecialchars($tt['lessonLabel'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $lessonFrom ?>–<?= (int) $lessonTo ?></span>
                    · <?= (int) $lessonCount ?> <?= htmlspecialchars($lessonWord, ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <span class="thema-status <?= $hatInhalt ? 'available' : 'pending' ?>">
                    <?= htmlspecialchars($hatInhalt ? $tt['available'] : $tt['inPreparation'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </div>
              </a>
              <?php if ($hatInhalt): ?>
                <ul class="lektion-liste">
                  <?php for ($l = $lessonFrom; $l <= $lessonTo; $l++): ?>
                    <?php
                      if (!lektionVerfuegbar($lektionInhalte, $l)) { continue; }
                      $lektionDaten  = lektionInhalt($lektionInhalte, $l);
                      $abschnitteAnz = anzahlLernabschnitte($lektionDaten);
                    ?>
                    <li class="lektion-eintrag" data-titel="<?= htmlspecialchars((string) $lektionDaten['title'], ENT_QUOTES, 'UTF-8') ?>">
                      <a class="vkarte" href="bac-erklaerung.php?thema=<?= urlencode($thema['key']) ?>&amp;lektion=<?= (int) $l ?>">
                        <?php $bildPfad = lektionBildPfad((int) $l); ?>
                        <span class="vkarte-cover g<?= (int) ((($farbNr - 1) % 6) + 1) ?>">
                          <?php if ($bildPfad !== null): ?>
                            <img class="vkarte-img" src="<?= htmlspecialchars($bildPfad, ENT_QUOTES, 'UTF-8') ?>" alt="" loading="lazy">
                          <?php endif; ?>
                          <span class="vkarte-play" aria-hidden="true">&#9654;</span>
                          <?php if ($hatKaufBacU): ?>
                            <span class="vkarte-ribbon ok">Freigeschaltet &#10003;</span>
                          <?php else: ?>
                            <span class="vkarte-ribbon">Video 1 gratis</span>
                          <?php endif; ?>
                          <span class="vkarte-nr">Lektion <?= (int) ($l - $lessonFrom + 1) ?></span>
                        </span>
                        <span class="vkarte-body">
                          <span class="lektion-titel"><?= htmlspecialchars((string) $lektionDaten['title'], ENT_QUOTES, 'UTF-8') ?></span>
                          <?php if ($abschnitteAnz > 0): ?>
                            <span class="lektion-meta"><?= (int) $abschnitteAnz ?> <?= htmlspecialchars($abschnitteAnz === 1 ? $tt['sectionSing'] : $tt['sectionPlural'], ENT_QUOTES, 'UTF-8') ?> · <?= (int) $abschnitteAnz ?> <?= htmlspecialchars($abschnitteAnz === 1 ? $tt['videoSing'] : $tt['videoPlural'], ENT_QUOTES, 'UTF-8') ?><?= $hatKaufBacU ? '' : ' · &#128274; ab Video 2 im Kurs' ?></span>
                          <?php endif; ?>
                        </span>
                      </a>
                    </li>
                  <?php endfor; ?>
                </ul>
              <?php endif; ?>
              </div>
            <?php endforeach; ?>
          </div>
        </section>
      <?php endforeach; ?>

      <?php if (!empty($finalReview) && (int) ($finalReview['count'] ?? 0) > 0): ?>
        <?php $finalLabel = $currentLang === 'ar' ? ($finalReview['label_ar'] ?? $finalReview['label']) : $finalReview['label']; ?>
        <section class="finale-section" id="<?= htmlspecialchars($finalReview['key'], ENT_QUOTES, 'UTF-8') ?>">
          <div class="finale-card">
            <div class="finale-head">
              <span class="finale-title"><?= htmlspecialchars($finalLabel, ENT_QUOTES, 'UTF-8') ?></span>
              <span class="badge"><?= htmlspecialchars($tt['finalBadge'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <div class="video-grid">
              <?php for ($i = 1; $i <= (int) $finalReview['count']; $i++): ?>
                <?php
                  renderVideoPlatz(
                      'FINALE-' . $i,
                      $tt['finalVideo'] . ' ' . str_pad((string) $i, 2, '0', STR_PAD_LEFT),
                      '',
                      $videoConfig['finale'][$i] ?? null,
                      $videoBasisPfad,
                      $tt
                  );
                ?>
              <?php endfor; ?>
            </div>
          </div>
        </section>
      <?php endif; ?>

    <?php elseif ($view === 'thema'): ?>

      <?php
        $teilLabel  = $currentLang === 'ar' ? ($aktuellerTeil['label_ar'] ?? $aktuellerTeil['label']) : $aktuellerTeil['label'];
        $themaTitle = $currentLang === 'ar' ? ($aktuellesThema['title_ar'] ?? $aktuellesThema['title']) : $aktuellesThema['title'];
        [$lessonFrom, $lessonTo] = $aktuellesThema['lessons'];
      ?>
      <a href="bac-erklaerung.php" class="back-link"><?= $currentLang === 'ar' ? '&rarr;' : '&larr;' ?> <?= htmlspecialchars($tt['backToOverview'], ENT_QUOTES, 'UTF-8') ?></a>

      <div class="page-head">
        <div class="eyebrow"><?= htmlspecialchars($teilLabel, ENT_QUOTES, 'UTF-8') ?></div>
        <h2 class="thema-heading-title"><?= htmlspecialchars($themaTitle, ENT_QUOTES, 'UTF-8') ?></h2>
      </div>

      <div class="lesson-grid">
        <?php
          $lektionNummer = 0;
          for ($l = $lessonFrom; $l <= $lessonTo; $l++):
            $lektionNummer++;
            $inhalt = lektionInhalt($lektionInhalte, $l);
            $verfuegbar = lektionVerfuegbar($lektionInhalte, $l);
            $anzahlAbschnitteKarte = $verfuegbar ? anzahlLernabschnitte($inhalt) : 0;
        ?>
          <div class="lesson-card">
            <span class="icon" aria-hidden="true"><?= (int) $lektionNummer ?></span>
            <div class="lesson-info">
              <span class="lesson-tag"><?= htmlspecialchars($tt['lessonLabel'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $lektionNummer ?></span>
              <?php if ($verfuegbar): ?>
                <span class="lesson-title"><?= htmlspecialchars($inhalt['title'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($anzahlAbschnitteKarte > 0): ?>
                  <span class="lesson-meta"><?= (int) $anzahlAbschnitteKarte ?> <?= htmlspecialchars($anzahlAbschnitteKarte === 1 ? $tt['sectionSing'] : $tt['sectionPlural'], ENT_QUOTES, 'UTF-8') ?> · <?= (int) $anzahlAbschnitteKarte ?> <?= htmlspecialchars($anzahlAbschnitteKarte === 1 ? $tt['videoSing'] : $tt['videoPlural'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              <?php else: ?>
                <span class="lesson-title-placeholder"><?= htmlspecialchars($tt['comingSoonCard'], ENT_QUOTES, 'UTF-8') ?></span>
              <?php endif; ?>
            </div>
            <?php if ($verfuegbar): ?>
              <a href="bac-erklaerung.php?thema=<?= urlencode($aktuellesThema['key']) ?>&amp;lektion=<?= (int) $l ?>" class="open-btn enabled"><?= htmlspecialchars($tt['openLektion'], ENT_QUOTES, 'UTF-8') ?></a>
            <?php else: ?>
              <span class="open-btn" aria-disabled="true"><?= htmlspecialchars($tt['openLektion'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php endif; ?>
          </div>
        <?php endfor; ?>
      </div>

      <p class="no-more-lessons"><?= htmlspecialchars($tt['noMoreLessons'], ENT_QUOTES, 'UTF-8') ?></p>

    <?php elseif ($view === 'lektion'): ?>

      <?php
        $themaTitle = $currentLang === 'ar' ? ($aktuellesThema['title_ar'] ?? $aktuellesThema['title']) : $aktuellesThema['title'];
        [$lessonFrom, ] = $aktuellesThema['lessons'];
        $lektionNummerImThema = $lektionNr - $lessonFrom + 1;

        $sections = [
            'lernziele'       => $tt['sectionLernziele'],
            'wichtigeWoerter' => $tt['sectionWoerter'],
            'erklaerung'      => $tt['sectionErklaerung'],
            'beispiele'       => $tt['sectionBeispiele'],
            'merke'           => $tt['sectionMerke'],
        ];
        $hatDidaktik = !empty($aktuelleLektion['medien']);
        foreach (array_keys($sections) as $sKey) {
            if (!empty($aktuelleLektion[$sKey]['de'])) { $hatDidaktik = true; break; }
            if ($sKey === 'erklaerung' && !empty($aktuelleLektion[$sKey]['abschnitte'])) { $hatDidaktik = true; break; }
            if ($sKey === 'merke' && !empty($aktuelleLektion[$sKey]['themen'])) { $hatDidaktik = true; break; }
        }
      ?>
      <?php
        // Kursseiten-Kopf wie bei Udemy: dunkles Band, grosses Video,
        // "Das lernst du" + Inhaltsliste, Kauf-Karte an der Seite.
        $hatKaufBac   = hatAktivenKauf($user, 'bac');
        $kursBacInfo  = kursKatalog()['bac'];
        $anzahlVideos = anzahlLernabschnitte($aktuelleLektion);
        $abschnittTitel = [];
        if (!empty($aktuelleLektion['erklaerung']['abschnitte'])) {
            foreach (teileInLernabschnitte($aktuelleLektion['erklaerung']['abschnitte']) as $gruppe) {
                $titel = '';
                foreach ($gruppe as $block) {
                    if (($block['typ'] ?? '') === 'abschnittstitel' && !empty($block['de'])) { $titel = (string) $block['de']; break; }
                }
                $abschnittTitel[] = $titel;
            }
        }
        $lektionBild = lektionBildPfad((int) $lektionNr);
        // Neues Lektions-Modell: Hat die Lektion einen Lesetext (Datenbank
        // oder Standard), zeigt die Seite NUR Text + 2 Videos statt der
        // alten Abschnitte (Lernziele/Woerter/Erklaerung/Beispiele/Merke).
        $dbText = lektionsText((int) $lektionNr);
        if ($dbText !== null) {
            $anzahlVideos = 2;
        }
        $anzeigeTitel = $dbText['titel'] ?? $aktuelleLektion['title'];
      ?>
      <div class="kurs-hero">
        <div class="kurs-crumb">BAC-Kurs (3AS) &rsaquo; <?= htmlspecialchars($themaTitle, ENT_QUOTES, 'UTF-8') ?></div>
        <h1><?= htmlspecialchars($anzeigeTitel, ENT_QUOTES, 'UTF-8') ?></h1>
        <div class="kurs-hero-meta">
          <span><?= htmlspecialchars($tt['lessonLabel'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $lektionNummerImThema ?> · <?= htmlspecialchars($themaTitle, ENT_QUOTES, 'UTF-8') ?></span>
          <?php if ($anzahlVideos > 0): ?><span><?= (int) $anzahlVideos ?> <?= htmlspecialchars($anzahlVideos === 1 ? $tt['videoSing'] : $tt['videoPlural'], ENT_QUOTES, 'UTF-8') ?></span><?php endif; ?>
          <?php if ($hatKaufBac): ?><span class="kurs-badge ok">Freigeschaltet &#10003;</span><?php else: ?><span class="kurs-badge">Video 1 gratis</span><?php endif; ?>
        </div>
      </div>

      <div class="kurs-grid">
        <div class="kurs-main">
      <?php if (!$hatKaufBac && $dbText === null): ?>
        <?php
          renderVideoPlatz(
              'L' . (int) $lektionNr . '-A1',
              $tt['videoWord'] . ' 1',
              $tt['videoForSection'] . ' 1',
              $videoConfig['lektionen'][$lektionNr][1] ?? null,
              $videoBasisPfad,
              $tt
          );
        ?>
      <?php endif; ?>

      <?php if ($abschnittTitel !== [] && $dbText === null): ?>
        <div class="lern-box">
          <h2>Das lernst du in dieser Lektion</h2>
          <ul>
            <?php foreach ($abschnittTitel as $titel): ?>
              <?php if ($titel !== ''): ?><li><?= htmlspecialchars($titel, ENT_QUOTES, 'UTF-8') ?></li><?php endif; ?>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="inhalt-box">
          <h2>Inhalte dieser Lektion</h2>
          <ul class="inhalt-liste">
            <?php foreach ($abschnittTitel as $i => $titel): ?>
              <?php $vNr = $i + 1; ?>
              <li>
                <?php if ($hatKaufBac): ?>
                  <a href="#abschnitt-<?= (int) $vNr ?>"><span class="inhalt-play">&#9654;</span><span class="inhalt-titel"><?= htmlspecialchars($titel !== '' ? $titel : ($tt['videoWord'] . ' ' . $vNr), ENT_QUOTES, 'UTF-8') ?></span><span class="inhalt-badge">Video <?= (int) $vNr ?></span></a>
                <?php elseif ($vNr === 1): ?>
                  <a href="#video-l<?= (int) $lektionNr ?>-a1"><span class="inhalt-play">&#9654;</span><span class="inhalt-titel"><?= htmlspecialchars($titel !== '' ? $titel : ($tt['videoWord'] . ' 1'), ENT_QUOTES, 'UTF-8') ?></span><span class="inhalt-badge gratis">Vorschau · gratis</span></a>
                <?php else: ?>
                  <a href="kaufen.php?kurs=bac"><span class="inhalt-play lock">&#128274;</span><span class="inhalt-titel"><?= htmlspecialchars($titel !== '' ? $titel : ($tt['videoWord'] . ' ' . $vNr), ENT_QUOTES, 'UTF-8') ?></span><span class="inhalt-badge">Video <?= (int) $vNr ?></span></a>
                <?php endif; ?>
              </li>
            <?php endforeach; ?>
          </ul>
        </div>
      <?php endif; ?>

      <?php if ($dbText !== null): ?>
        <?php $textAbsaetze = preg_split('/\n\s*\n/', trim((string) $dbText['text'])); ?>
        <div class="text-blatt">
          <div class="text-blatt-kopf">TEXT</div>
          <h2 class="text-blatt-titel"><?= htmlspecialchars((string) $dbText['titel'], ENT_QUOTES, 'UTF-8') ?></h2>
          <div class="text-blatt-inhalt">
            <?php foreach ($textAbsaetze as $absatzIdx => $absatz): ?>
              <?php if (!$hatKaufBac && $absatzIdx > 0) { break; } ?>
              <p><?= htmlspecialchars(trim((string) $absatz), ENT_QUOTES, 'UTF-8') ?></p>
            <?php endforeach; ?>
            <?php if (!$hatKaufBac && count($textAbsaetze) > 1): ?>
              <p class="text-gesperrt">&#128274; Der ganze Text ist im Kurs – unten freischalten.</p>
            <?php endif; ?>
          </div>
        </div>

        <?php
          renderVideoPlatz(
              'L' . (int) $lektionNr . '-A1',
              $tt['videoWord'] . ' 1',
              'Text lesen und Wortschatz erklären',
              $videoConfig['lektionen'][$lektionNr][1] ?? null,
              $videoBasisPfad,
              $tt
          );
          renderVideoPlatz(
              'L' . (int) $lektionNr . '-A2',
              $tt['videoWord'] . ' 2',
              'Fragen zum Text beantworten',
              $videoConfig['lektionen'][$lektionNr][2] ?? null,
              $videoBasisPfad,
              $tt
          );
        ?>

        <?php if ($hatKaufBac && $hatDidaktik): ?>
          <?php // Nach Video 2: Erklär-Teil der Lektion (z. B. Geografie in Lektion 1), ohne Zusatz-Videos. ?>
          <div class="erklaerung-section">
            <h3><?= htmlspecialchars($aktuelleLektion['title'], ENT_QUOTES, 'UTF-8') ?></h3>
          </div>
          <?php renderDidaktikSektionen($aktuelleLektion, $sections, $tt, (int) $lektionNr, $videoConfig, $videoBasisPfad, false); ?>
        <?php endif; ?>

        <?php if ($hatKaufBac): ?>
          <a href="uebung.php?thema=<?= urlencode($aktuellesThema['key']) ?>&amp;lektion=<?= (int) $lektionNr ?>" class="start-exercises-btn"><?= htmlspecialchars($tt['startExercises'], ENT_QUOTES, 'UTF-8') ?></a>
        <?php else: ?>
          <div class="kurs-hinweis">
            <strong>Video 2, der ganze Text und die Übungen sind im Kurs.</strong><br>
            Schalte den BAC-Kurs frei und lerne diese Lektion komplett – mit allen 53 Lektionen.
          </div>
        <?php endif; ?>

      <?php elseif (!$hatKaufBac): ?>
        <div class="kurs-hinweis">
          <strong>Die Erklärungen, alle weiteren Videos und die Übungen sind im Kurs.</strong><br>
          Schalte den BAC-Kurs frei und lerne diese Lektion komplett – mit allen 53 Lektionen.
        </div>
      <?php else: ?>
    
       <?php if ($hatDidaktik): ?>
        <?php renderDidaktikSektionen($aktuelleLektion, $sections, $tt, (int) $lektionNr, $videoConfig, $videoBasisPfad, true); ?>
      <?php else: ?>
        <div class="pending-box"><?= htmlspecialchars($tt['comingSoonBig'], ENT_QUOTES, 'UTF-8') ?></div>
      <?php endif; ?>

      <a href="uebung.php?thema=<?= urlencode($aktuellesThema['key']) ?>&amp;lektion=<?= (int) $lektionNr ?>" class="start-exercises-btn"><?= htmlspecialchars($tt['startExercises'], ENT_QUOTES, 'UTF-8') ?></a>
      <?php endif; // Ende Bezahlschranke (nur mit Kauf: komplette Lektion) ?>

        </div><!-- /.kurs-main -->
        <aside class="kurs-aside">
          <div class="kurs-karte">
            <div class="kurs-karte-cover">
              <?php if ($lektionBild !== null): ?>
                <img src="<?= htmlspecialchars($lektionBild, ENT_QUOTES, 'UTF-8') ?>" alt="">
              <?php endif; ?>
              <span class="kurs-karte-play" aria-hidden="true">&#9654;</span>
            </div>
            <div class="kurs-karte-body">
              <?php if ($hatKaufBac): ?>
                <div class="kurs-frei">&#10003; Kurs freigeschaltet</div>
                <ul class="kurs-drinn frei">
                  <li>Alle Videos dieser Lektion offen</li>
                  <li>Erklärungen Schritt für Schritt</li>
                  <li>Übungen zu jeder Lektion</li>
                </ul>
              <?php else: ?>
                <div class="kurs-preis-label"><?= htmlspecialchars($kursBacInfo['titel'], ENT_QUOTES, 'UTF-8') ?></div>
                <div class="kurs-preis"><?= number_format((int) $kursBacInfo['preis'], 0, ',', ' ') ?> DZD</div>
                <ul class="kurs-drinn">
                  <li>Alle 53 Lektionen mit allen Videos</li>
                  <li>Alle Übungen inklusive</li>
                  <li>12 Monate Zugang</li>
                  <li>Auf Handy und Computer lernen</li>
                </ul>
                <a class="kurs-kaufen-btn" href="kaufen.php?kurs=bac">Kurs kaufen</a>
                <div class="kurs-zahlung">Zahlung per CCP, BaridiMob oder Karte</div>
              <?php endif; ?>
            </div>
          </div>
        </aside>
      </div><!-- /.kurs-grid -->

    <?php else: ?>

      <a href="bac-erklaerung.php" class="back-link"><?= $currentLang === 'ar' ? '&rarr;' : '&larr;' ?> <?= htmlspecialchars($tt['backToOverview'], ENT_QUOTES, 'UTF-8') ?></a>
      <div class="not-found-box"><?= htmlspecialchars($tt['notFound'], ENT_QUOTES, 'UTF-8') ?></div>

    <?php endif; ?>

  </main>

  <script>
  (function(){
    var input = document.getElementById('lektionSuche');
    if (!input) return;
    var leer    = document.getElementById('sucheLeer');
    var blocks  = [].slice.call(document.querySelectorAll('.thema-block'));
    var teile   = [].slice.call(document.querySelectorAll('.teil-section'));
    var finale  = document.querySelector('.finale-section');

    function norm(s){
      s = (s || '').toLowerCase();
      try { s = s.normalize('NFD').replace(/[\u0300-\u036f]/g, ''); } catch (e) {}
      return s.trim();
    }
    function filter(){
      var q = norm(input.value);
      var any = false;
      blocks.forEach(function(b){
        var themaHit = q === '' || norm(b.getAttribute('data-thema')).indexOf(q) !== -1;
        var lessonHit = false;
        [].slice.call(b.querySelectorAll('.lektion-eintrag')).forEach(function(li){
          var hit = q === '' || themaHit || norm(li.getAttribute('data-titel')).indexOf(q) !== -1;
          li.hidden = !hit;
          if (hit) lessonHit = true;
        });
        var show = themaHit || lessonHit;
        b.hidden = !show;
        if (show) any = true;
      });
      teile.forEach(function(t){
        t.hidden = t.querySelectorAll('.thema-block:not([hidden])').length === 0;
      });
      if (finale) finale.hidden = q !== '';
      if (leer) leer.hidden = any || q === '';
    }
    input.addEventListener('input', filter);
  })();
  </script>
</body>
</html>