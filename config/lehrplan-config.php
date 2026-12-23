<?php
declare(strict_types=1);

/**
 * Zentrale Lehrplan-Struktur: Teil → Thema → Lektionsnummern.
 *
 * Basis ist ausschließlich das vom Nutzer bereitgestellte offizielle
 * Programm (3. Klasse Sekundarstufe, Fremdsprachen – Deutsch) mit den
 * Lektionsnummern 1–53. Es werden bewusst KEINE zusätzlichen Themen
 * oder Lektionen erfunden.
 *
 * Diese Datei ist die EINE Quelle für diese Struktur. Sie wurde aus
 * video-erklaerung.php hierher verschoben (Phase-1-Refactor für die
 * Online-Übungen), damit video-erklaerung.php und uebungen-themen.php
 * garantiert dieselben Teile/Themen/Lektionsnummern verwenden und nicht
 * unabhängig voneinander gepflegt werden (Gefahr des Auseinanderlaufens).
 *
 * 'lessons' wird über [from, to] (inklusive) angegeben, die Lektionsnummer
 * bleibt exakt wie im offiziellen Programm erhalten.
 *
 * Rückgabewert: ['teile' => ..., 'finalReview' => ...]
 */

/**
 * 'label_ar' / 'title_ar' sind rein additiv (gleiches Muster wie 'label_ar'
 * in nav-config.php) — 'label'/'title' bleiben die deutsche Standardversion
 * und werden überall dort verwendet, wo bisher schon mit diesem Array
 * gearbeitet wird (z. B. video-erklaerung.php).
 */
$teile = [
    [
        'key'   => 'teil-1',
        'label' => 'Teil 1',
        'label_ar' => 'الجزء 1',
        'themen' => [
            ['key' => 'deutschland-algerien-heute', 'title' => 'Deutschland und Algerien heute', 'title_ar' => 'ألمانيا والجزائر اليوم', 'lessons' => [1, 2]],
            ['key' => 'die-deutsche-wirtschaft',     'title' => 'Die deutsche Wirtschaft',         'title_ar' => 'الاقتصاد الألماني', 'lessons' => [3, 9]],
            ['key' => 'kuenstlerleben',              'title' => 'Künstlerleben',                   'title_ar' => 'حياة الفنانين', 'lessons' => [10, 15]],
        ],
    ],
    [
        'key'   => 'teil-2',
        'label' => 'Teil 2',
        'label_ar' => 'الجزء 2',
        'themen' => [
            ['key' => 'der-technische-fortschritt', 'title' => 'Der technische Fortschritt', 'title_ar' => 'التقدم التقني', 'lessons' => [16, 21]],
            ['key' => 'umweltprobleme',             'title' => 'Umweltprobleme',              'title_ar' => 'المشاكل البيئية', 'lessons' => [22, 29]],
            ['key' => 'massenmedien',               'title' => 'Massenmedien',                'title_ar' => 'وسائل الإعلام', 'lessons' => [30, 36]],
        ],
    ],
    [
        'key'   => 'teil-3',
        'label' => 'Teil 3',
        'label_ar' => 'الجزء 3',
        'themen' => [
            ['key' => 'kommunikationsmittel',           'title' => 'Kommunikationsmittel',              'title_ar' => 'وسائل الاتصال', 'lessons' => [37, 42]],
            ['key' => 'jugendprobleme-arbeitswelt',      'title' => 'Jugendprobleme und Arbeitswelt',    'title_ar' => 'مشاكل الشباب وعالم الشغل', 'lessons' => [43, 53]],
        ],
    ],
];

/**
 * Finale Wiederholung — bewusst kein Lektionsbezug (keine Lektionsnummer
 * aus dem Programm), sondern feste, eigenständige Plätze (hier: 3, wie in
 * video-erklaerung.php für die Videos).
 */
$finalReview = [
    'key'   => 'finale-wiederholung',
    'label' => 'Finale Wiederholung',
    'label_ar' => 'المراجعة النهائية',
    'count' => 3,
];

return [
    'teile'       => $teile,
    'finalReview' => $finalReview,
];
