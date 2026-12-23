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

$teile = [
    [
        'key'   => 'teil-1',
        'label' => 'Teil 1',
        'themen' => [
            ['key' => 'deutschland-algerien-heute', 'title' => 'Deutschland und Algerien heute', 'lessons' => [1, 2]],
            ['key' => 'die-deutsche-wirtschaft',     'title' => 'Die deutsche Wirtschaft',         'lessons' => [3, 9]],
            ['key' => 'kuenstlerleben',              'title' => 'Künstlerleben',                   'lessons' => [10, 15]],
        ],
    ],
    [
        'key'   => 'teil-2',
        'label' => 'Teil 2',
        'themen' => [
            ['key' => 'der-technische-fortschritt', 'title' => 'Der technische Fortschritt', 'lessons' => [16, 21]],
            ['key' => 'umweltprobleme',             'title' => 'Umweltprobleme',              'lessons' => [22, 29]],
            ['key' => 'massenmedien',               'title' => 'Massenmedien',                'lessons' => [30, 36]],
        ],
    ],
    [
        'key'   => 'teil-3',
        'label' => 'Teil 3',
        'themen' => [
            ['key' => 'Kommunikationsmittel',           'title' => 'Kommunikationsmittel',              'lessons' => [37, 42]],
            ['key' => 'jugendprobleme-arbeitswelt',      'title' => 'Jugendprobleme und Arbeitswelt',    'lessons' => [43, 53]],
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
    'count' => 3,
];

return [
    'teile'       => $teile,
    'finalReview' => $finalReview,
];
