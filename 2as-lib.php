<?php
declare(strict_types=1);

/**
 * Gemeinsame Hilfen für den 2AS-Bereich (Übersicht, Lektionsseite, Übungen).
 *
 *  - Zugriff auf 2as-lektionen-config.php
 *  - eigener Lern-Kontext (Session-Schlüssel '2as_aktuelle_lektion'),
 *    getrennt vom Kontext des 3AS-Bereichs in lern-kontext.php
 *  - Texte (DE/AR) für die neuen 2AS-Seiten
 *
 * Es wird nichts in der Datenbank gespeichert (Lernfortschritt: nur im Browser,
 * siehe 2as-fortschritt.js).
 */

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

const ZWEI_AS_KONTEXT_KEY = '2as_aktuelle_lektion';

function zweiAsH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** @return array<string, mixed> */
function zweiAsConfig(): array
{
    static $config = null;
    if ($config === null) {
        $config = require __DIR__ . '/2as-lektionen-config.php';
    }
    return $config;
}

/**
 * Liefert eine Lektion samt abgeleiteter Angaben oder null, wenn die Nummer
 * nicht existiert.
 *
 * @return array<string, mixed>|null
 */
function zweiAsLektion(int $id): ?array
{
    $cfg = zweiAsConfig();
    if (!isset($cfg['lektionen'][$id])) {
        return null;
    }
    $l = $cfg['lektionen'][$id];
    $l['id']          = $id;
    $l['thema_titel'] = (string) ($cfg['themen'][$l['thema']] ?? '');
    $l['semester']    = zweiAsSemesterVon($id);
    return $l;
}

function zweiAsSemesterVon(int $id): int
{
    foreach (zweiAsConfig()['semester'] as $nr => $s) {
        if ($id >= $s['von'] && $id <= $s['bis']) {
            return (int) $nr;
        }
    }
    return 1;
}

/** Nummer der vorherigen / nächsten Lektion (oder null). */
function zweiAsNachbar(int $id, int $richtung): ?int
{
    $ziel = $id + $richtung;
    return isset(zweiAsConfig()['lektionen'][$ziel]) ? $ziel : null;
}

/**
 * Link zum Übungsheft (bestehendes PDF) an der Stelle des Themas der Lektion.
 */
function zweiAsUebungenPdfUrl(?int $thema): string
{
    $pdf = zweiAsConfig()['uebungen_pdf'];
    $url = (string) $pdf['datei'];
    if ($thema !== null && isset($pdf['seiten'][$thema])) {
        $url .= '#page=' . (int) $pdf['seiten'][$thema];
    }
    return $url;
}

/**
 * Wandelt den 'video'-Eintrag einer Lektion in etwas Anzeigbares um.
 * Gleiche Regeln wie in bac-erklaerung.php: YouTube-Link oder Datei.
 *
 * @return array{typ:string, src:string}|null
 */
function zweiAsVideo(?string $eintrag): ?array
{
    $eintrag = trim((string) $eintrag);
    if ($eintrag === '') {
        return null;
    }
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $eintrag, $m) === 1) {
        return ['typ' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1]];
    }
    // Lokale Datei: nur relative Pfade ohne "..", keine fremden Adressen.
    if (preg_match('~^(?!https?:|//)[A-Za-z0-9_./-]+\.(mp4|webm|ogg)$~i', $eintrag) === 1 && strpos($eintrag, '..') === false) {
        return ['typ' => 'datei', 'src' => $eintrag];
    }
    return null;
}

/**
 * Abschnitte einer Lektion (optional) aus 2as-lektionen-config.php:
 *   'abschnitte' => [ ['titel' => '…', 'text' => '…', 'video' => null|'…'], … ]
 * Gibt eine bereinigte Liste zurück; leere Einträge werden übersprungen.
 * Ohne Abschnitte ist die Liste leer – dann zeigt die Seite die bisherige Ansicht.
 *
 * @return list<array{titel:string, absaetze:list<string>, video:array{typ:string, src:string}|null}>
 */
function zweiAsAbschnitte(array $lektion): array
{
    $out = [];
    foreach (($lektion['abschnitte'] ?? []) as $a) {
        if (!is_array($a)) {
            continue;
        }
        $titel = trim((string) ($a['titel'] ?? ''));
        $text  = trim((string) ($a['text'] ?? ''));
        $video = zweiAsVideo(isset($a['video']) ? (string) $a['video'] : null);
        if ($titel === '' && $text === '' && $video === null) {
            continue;
        }
        $absaetze = $text === '' ? [] : array_values(array_filter(
            array_map('trim', preg_split('/\R{2,}/u', $text) ?: []),
            static fn(string $s): bool => $s !== ''
        ));
        $out[] = ['titel' => $titel, 'absaetze' => $absaetze, 'video' => $video];
    }
    return $out;
}

/** HTML für ein eingebettetes Video (YouTube-nocookie oder lokale Datei). */
function zweiAsVideoHtml(array $video, string $titel): string
{
    if ($video['typ'] === 'iframe') {
        return '<iframe src="' . zweiAsH($video['src']) . '" title="' . zweiAsH($titel) . '" loading="lazy"'
            . ' allow="accelerometer; encrypted-media; gyroscope; picture-in-picture; fullscreen"'
            . ' allowfullscreen referrerpolicy="strict-origin-when-cross-origin"></iframe>';
    }
    return '<video controls preload="metadata" playsinline src="' . zweiAsH($video['src']) . '"></video>';
}

// ---------------------------------------------------------------------------
// Lern-Kontext 2AS (getrennt von lern-kontext.php / 3AS)
// ---------------------------------------------------------------------------

function setze2asKontext(int $id): void
{
    if (zweiAsLektion($id) !== null) {
        $_SESSION[ZWEI_AS_KONTEXT_KEY] = $id;
    }
}

/**
 * Aktuelle 2AS-Lektion im Format, das header.php für den Block
 * "Aktuelle Lektion" erwartet (inkl. Links in den 2AS-Bereich), oder null.
 *
 * @return array<string, mixed>|null
 */
function lese2asKontext(): ?array
{
    $id = isset($_SESSION[ZWEI_AS_KONTEXT_KEY]) ? (int) $_SESSION[ZWEI_AS_KONTEXT_KEY] : 0;
    $l  = $id > 0 ? zweiAsLektion($id) : null;
    if ($l === null) {
        return null;
    }
    return [
        'thema'         => '2as',
        'lektion'       => $id,
        'nummer'        => $id,
        'titel'         => (string) $l['titel'],
        'themaTitel'    => (string) $l['thema_titel'],
        'themaTitelAr'  => (string) $l['thema_titel'],
        'href_uebungen' => '2as-uebungen.php?id=' . $id,
        'href_lektion'  => '2as-lektion.php?id=' . $id,
    ];
}

// ---------------------------------------------------------------------------
// Texte der neuen 2AS-Seiten
// ---------------------------------------------------------------------------

/** @return array<string, string> */
function zweiAsTexte(string $lang): array
{
    $texte = [
        'de' => [
            'eyebrow'        => 'Vorbereitung',
            'pageTitle'      => 'Wiederholung – 2. Klasse',
            'listTitle'      => 'Die Lektionen',
            'listIntro'      => 'Suche eine Lektion oder wähle ein Thema – die Erklärung kommt Schritt für Schritt, nach jedem Abschnitt folgt direkt das passende Video.',
            'searchLabel'    => 'Lektion suchen',
            'searchPlaceholder' => 'Lektion suchen, z. B. Akkusativ, Familie, Perfekt …',
            'noResults'      => 'Keine Lektion gefunden. Versuche einen anderen Suchbegriff.',
            'noneInSemester' => 'Keine Treffer in diesem Semester.',
            'lessonWord'     => 'Lektion',
            'continue'       => 'Weiterlernen',
            'startFirst'     => 'Mit Lektion 1 beginnen',
            'hoursWord'      => 'Stunden',
            'back'           => 'Zurück zu den Lektionen',
            'explanation'    => 'Erklärung',
            'video'          => 'Video zur Erklärung',
            'videoSoon'      => 'Das Video zu dieser Lektion kommt bald.',
            'goals'          => 'Lernziele',
            'texts'          => 'Texte und Dialoge',
            'grammar'        => 'Wortschatz und Grammatik',
            'exercises'      => 'Zu den Übungen',
            'prev'           => 'Vorherige Lektion',
            'next'           => 'Nächste Lektion',
            'topic'          => 'Thema',
            'exTitle'        => 'Übungen',
            'exPdf'          => 'Übungsheft als PDF öffnen',
            'exChoose'       => 'Wähle zuerst eine Lektion. Die Übungen erscheinen dann passend zu dieser Lektion.',
            'toLessons'      => 'Zu den Lektionen',
            'toLesson'       => 'Zur Erklärung dieser Lektion',
            'notFound'       => 'Diese Lektion wurde nicht gefunden.',
            'markDone'       => 'Als erledigt markieren',
            'undoDone'       => 'Erledigt – zurücknehmen',
            'msgDone'        => 'Diese Lektion ist als erledigt markiert.',
            'msgUndone'      => 'Die Markierung wurde zurückgenommen.',
            'doneBadge'      => 'Erledigt',
            'progressTpl'    => '{done} von {total}',
            'progressLabel'  => 'Fortschritt',
            'storageOff'     => 'Dein Fortschritt kann in diesem Browser nicht gespeichert werden (z. B. im privaten Modus).',
        ],
        'ar' => [
            'eyebrow'        => 'التحضير',
            'pageTitle'      => 'مراجعة – السنة الثانية',
            'listTitle'      => 'الدروس',
            'listIntro'      => 'ابحث عن درس أو اختر موضوعًا – يأتي الشرح خطوة بخطوة، وبعد كل جزء يظهر الفيديو المناسب.',
            'searchLabel'    => 'ابحث عن درس',
            'searchPlaceholder' => 'ابحث عن درس، مثلاً: Akkusativ، Familie، Perfekt …',
            'noResults'      => 'لم يتم العثور على درس. جرّب كلمة بحث أخرى.',
            'noneInSemester' => 'لا نتائج في هذا الفصل.',
            'lessonWord'     => 'الدرس',
            'continue'       => 'متابعة التعلّم',
            'startFirst'     => 'ابدأ بالدرس 1',
            'hoursWord'      => 'ساعات',
            'back'           => 'العودة إلى الدروس',
            'explanation'    => 'الشرح',
            'video'          => 'فيديو الشرح',
            'videoSoon'      => 'فيديو هذا الدرس قادم قريبًا.',
            'goals'          => 'الأهداف',
            'texts'          => 'النصوص والحوارات',
            'grammar'        => 'المفردات والقواعد',
            'exercises'      => 'انتقل إلى التمارين',
            'prev'           => 'الدرس السابق',
            'next'           => 'الدرس التالي',
            'topic'          => 'الموضوع',
            'exTitle'        => 'تمارين',
            'exPdf'          => 'فتح كراس التمارين PDF',
            'exChoose'       => 'اختر درسًا أولاً، وستظهر التمارين الخاصة به.',
            'toLessons'      => 'إلى الدروس',
            'toLesson'       => 'إلى شرح هذا الدرس',
            'notFound'       => 'لم يتم العثور على هذا الدرس.',
            'markDone'       => 'تحديد الدرس كمنجز',
            'undoDone'       => 'منجز – إلغاء التحديد',
            'msgDone'        => 'تم تحديد هذا الدرس كمنجز.',
            'msgUndone'      => 'تم إلغاء التحديد.',
            'doneBadge'      => 'منجز',
            'progressTpl'    => '{done} من {total}',
            'progressLabel'  => 'التقدّم',
            'storageOff'     => 'لا يمكن حفظ تقدّمك في هذا المتصفح (مثلاً في الوضع الخاص).',
        ],
    ];
    return $texte[$lang] ?? $texte['de'];
}
