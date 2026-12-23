<?php
declare(strict_types=1);

/**
 * Gemeinsame Funktionen für den 2AS-Bereich (Learning Dashboard 2AS).
 *
 *  - Lehrplan laden (lehrplan-2as-config.php)
 *  - aktuelle Lektion in der Session merken (für den Menüpunkt "Übungen")
 *  - Video-Plätze und PDF-Blöcke rendern
 *
 * Alle Funktionen heißen "…2as", damit sie nichts im 3AS-Bereich überschreiben.
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/zugang.php'; // Bezahlschranke: Video 1 gratis, Rest nur mit Kauf (Kurs '2as')

const KONTEXT_2AS_KEY   = 'aktuelle_lektion_2as';
const PDF_GRAMMATIK_2AS = 'grammatik-2as.pdf';
const PDF_UEBUNGEN_2AS  = 'uebungen-wiederholung-2as.pdf';

function e2as(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

function lehrplan2as(): array
{
    static $lehrplan = null;
    if ($lehrplan === null) {
        $lehrplan = require __DIR__ . '/lehrplan-2as-config.php';
    }
    return $lehrplan;
}

function lektion2as(int $nr): ?array
{
    return lehrplan2as()['lektionen'][$nr] ?? null;
}

/** Merkt sich die geöffnete Lektion (nur gültige Lektionen). */
function setzeKontext2as(int $lektion): void
{
    if (lektion2as($lektion) !== null) {
        $_SESSION[KONTEXT_2AS_KEY] = $lektion;
    }
}

/** Zurück zur Lektionsliste = keine Lektion mehr gewählt. */
function loescheKontext2as(): void
{
    unset($_SESSION[KONTEXT_2AS_KEY]);
}

/**
 * @return array{lektion:int, titel:string}|null
 */
function leseKontext2as(): ?array
{
    $nr = $_SESSION[KONTEXT_2AS_KEY] ?? null;
    if (!is_int($nr)) {
        return null;
    }
    $lektion = lektion2as($nr);
    if ($lektion === null) {
        return null;
    }
    return ['lektion' => $nr, 'titel' => (string) $lektion['title']];
}

function semesterLabel2as(int $nr, array $tt): string
{
    return $tt['semester'] . ' ' . str_pad((string) $nr, 2, '0', STR_PAD_LEFT);
}

/** "Seite 4" bzw. "Seiten 4–5" */
function seitenText2as(array $seiten, array $tt): string
{
    $von = (int) $seiten[0];
    $bis = (int) ($seiten[1] ?? $seiten[0]);
    return $von === $bis ? $tt['page'] . ' ' . $von : $tt['pages'] . ' ' . $von . '–' . $bis;
}

/** Texte, die auf mehreren 2AS-Seiten gebraucht werden. */
function strings2as(string $lang): array
{
    if ($lang === 'ar') {
        return [
            'semester'      => 'الفصل',
            'lesson'        => 'الدرس',
            'unit'          => 'الوحدة',
            'units'         => 'وحدات',
            'unitSing'      => 'وحدة',
            'of'            => 'من',
            'overview'      => 'نظرة عامة من المنهاج',
            'goals'         => 'الأهداف',
            'texts'         => 'نصوص وحوارات',
            'grammar'       => 'القواعد والمفردات',
            'explanation'   => 'الشرح في ملف PDF',
            'page'          => 'الصفحة',
            'pages'         => 'الصفحات',
            'pdfOpenPage'   => 'فتح الصفحة في PDF',
            'pdfShow'       => 'عرض هنا',
            'pdfHide'       => 'إخفاء',
            'videoWord'     => 'فيديو',
            'videoForUnit'  => 'للوحدة',
            'videoSoon'     => 'الفيديو قادم قريبًا.',
            'toExercises'   => 'تمارين هذا الدرس',
            'toExplanation' => 'شرح هذا الدرس',
            'prevLesson'    => 'الدرس السابق',
            'nextLesson'    => 'الدرس التالي',
            'notFound'      => 'هذا الدرس غير موجود.',
            'backToList'    => 'العودة إلى الدروس',
        ];
    }
    return [
        'semester'      => 'Semester',
        'lesson'        => 'Lektion',
        'unit'          => 'Einheit',
        'units'         => 'Einheiten',
        'unitSing'      => 'Einheit',
        'of'            => 'von',
        'overview'      => 'Überblick aus dem Lehrplan',
        'goals'         => 'Ziele',
        'texts'         => 'Texte und Dialoge',
        'grammar'       => 'Grammatik und Wortschatz',
        'explanation'   => 'Erklärung im PDF',
        'page'          => 'Seite',
        'pages'         => 'Seiten',
        'pdfOpenPage'   => 'PDF-Seite öffnen',
        'pdfShow'       => 'Hier anzeigen',
        'pdfHide'       => 'Ausblenden',
        'videoWord'     => 'Video',
        'videoForUnit'  => 'zu Einheit',
        'videoSoon'     => 'Video folgt in Kürze.',
        'toExercises'   => 'Übungen zu dieser Lektion',
        'toExplanation' => 'Zur Erklärung dieser Lektion',
        'prevLesson'    => 'Vorherige Lektion',
        'nextLesson'    => 'Nächste Lektion',
        'notFound'      => 'Diese Lektion wurde nicht gefunden.',
        'backToList'    => 'Zurück zu den Lektionen',
    ];
}

/**
 * Wandelt einen Eintrag aus video-2as-config.php in eine abspielbare Quelle um.
 * Erlaubt: YouTube-Link, Vimeo-Link, direkter https-Link auf .mp4/.webm/.ogg
 * oder ein Dateiname im Ordner videos/. Alles andere ergibt null = Platzhalter.
 *
 * @param mixed $eintrag
 * @return array{typ:string, src:string}|null
 */
function videoQuelle2as($eintrag, string $basisPfad): ?array
{
    if (!is_string($eintrag)) {
        return null;
    }
    $eintrag = trim($eintrag);
    if ($eintrag === '') {
        return null;
    }
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $eintrag, $m) === 1) {
        return ['typ' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1]];
    }
    if (preg_match('~^https?://(?:www\.)?vimeo\.com/(?:video/)?([0-9]+)~', $eintrag, $m) === 1) {
        return ['typ' => 'iframe', 'src' => 'https://player.vimeo.com/video/' . $m[1]];
    }
    if (preg_match('~^https://[^\s"\'<>]+\.(?:mp4|webm|ogg)(?:\?[^\s"\'<>]*)?$~i', $eintrag) === 1) {
        return ['typ' => 'datei', 'src' => $eintrag];
    }
    if (preg_match('~^[A-Za-z0-9._/-]+\.(?:mp4|webm|ogg)$~i', $eintrag) === 1 && strpos($eintrag, '..') === false) {
        return ['typ' => 'datei', 'src' => $basisPfad . ltrim($eintrag, '/')];
    }
    return null;
}

/**
 * Rendert EINEN Video-Platz (eingebettetes Video oder Platzhalter).
 * $slotId ist die eindeutige Zuordnung, z.B. 'L3-E2' (Lektion 3, Einheit 2).
 *
 * @param mixed $eintrag Wert aus video-2as-config.php (String oder null)
 */
function renderVideoPlatz2as(string $slotId, string $label, string $sub, $eintrag, string $basisPfad, array $tt): void
{
    // Bezahlschranke: Nummer aus der Slot-ID lesen (L3-E2 -> 2).
    // Video 1 ist gratis, ab Video 2 nur mit aktivem Kauf (Kurs '2as').
    // Bei Sperre wird die Video-Quelle NICHT ins HTML geschrieben.
    $videoNr = 1;
    if (preg_match('/-E(\d+)$/', $slotId, $mSlot) === 1) {
        $videoNr = (int) $mSlot[1];
    }
    $gesperrt = !darfVideoSehen($GLOBALS['user'] ?? null, '2as', $videoNr);
    $quelle = $gesperrt ? null : videoQuelle2as($eintrag, $basisPfad);
    ?>
    <div class="video-platz" id="video-<?= e2as(strtolower($slotId)) ?>" data-video-slot="<?= e2as($slotId) ?>">
      <div class="video-platz-kopf">
        <span class="video-number"><?= e2as($label) ?></span>
        <?php if ($sub !== ''): ?>
          <span class="video-platz-sub"><?= e2as($sub) ?></span>
        <?php endif; ?>
      </div>
      <?php if ($quelle !== null && $quelle['typ'] === 'iframe'): ?>
        <div class="video-frame">
          <iframe src="<?= e2as($quelle['src']) ?>" title="<?= e2as(trim($label . ' ' . $sub)) ?>" loading="lazy" allow="encrypted-media; picture-in-picture; fullscreen" allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>
          <?= videoWasserzeichenHtml($GLOBALS['user'] ?? null) ?>
        </div>
      <?php elseif ($quelle !== null): ?>
        <div class="video-frame">
          <video controls preload="metadata" playsinline src="<?= e2as($quelle['src']) ?>"></video>
          <?= videoWasserzeichenHtml($GLOBALS['user'] ?? null) ?>
        </div>
      <?php elseif ($gesperrt && videoQuelle2as($eintrag, $basisPfad) !== null): ?>
        <?= paywallKarteHtml('2as', $label) ?>
      <?php else: ?>
        <div class="video-thumb"><span class="play-icon" aria-hidden="true">&#9654;</span></div>
        <div class="video-title-placeholder"><?= e2as($tt['videoSoon']) ?></div>
      <?php endif; ?>
    </div>
    <?php
}

/**
 * PDF-Block: Button "PDF-Seite öffnen" (neuer Tab, springt zur Seite) und
 * "Hier anzeigen" (lädt das PDF erst beim Klick in einen Rahmen; auf dem
 * Smartphone ausgeblendet, siehe 2as-dashboard.css/js).
 *
 * @param array{0:int,1?:int} $seiten
 */
function renderPdfBlock2as(string $titel, string $datei, array $seiten, array $tt): void
{
    $von = (int) $seiten[0];
    $url = $datei . '#page=' . $von;
    ?>
    <div class="pdf-block">
      <div class="pdf-block-kopf">
        <span class="pdf-block-titel"><?= e2as($titel) ?></span>
        <span class="pdf-block-seiten"><?= e2as(seitenText2as($seiten, $tt)) ?></span>
      </div>
      <div class="pdf-block-aktionen">
        <a class="btn primary" href="<?= e2as($url) ?>" target="_blank" rel="noopener"><?= e2as($tt['pdfOpenPage']) ?></a>
        <button
          type="button"
          class="btn secondary pdf-toggle"
          aria-expanded="false"
          data-src="<?= e2as($url . '&view=FitH') ?>"
          data-title="<?= e2as($titel . ' – ' . seitenText2as($seiten, $tt)) ?>"
          data-show="<?= e2as($tt['pdfShow']) ?>"
          data-hide="<?= e2as($tt['pdfHide']) ?>"
        ><?= e2as($tt['pdfShow']) ?></button>
      </div>
      <div class="pdf-frame-wrap" hidden></div>
    </div>
    <?php
}
