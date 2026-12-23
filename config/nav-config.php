<?php
declare(strict_types=1);

/**
 * Zentrale Definition des Hauptmenüs.
 *
 * Neue Menüpunkte werden ausschließlich hier hinzugefügt/geändert;
 * includes/header.php rendert dieses Array automatisch.
 *
 * 'href' ist relativ zum dashboard/-Verzeichnis, da alle Lernseiten
 * dort liegen (bzw. später liegen werden).
 *
 * 'label_ar' – arabische Übersetzung für den Sprachumschalter im Header.
 * Rein additiv: 'label' bleibt die deutsche Standardbezeichnung und wird
 * überall dort verwendet, wo bisher schon mit diesem Array gearbeitet wird. morgen was ich machen sollte , um 9:00 uhr bis 12:00 gehe ihc zur Sprachschule und dann nachHaus zuruckkehre dann bewerbe ich und lerne ich deutsch 
 */

return [
    [
        'slug'     => 'wiederholung-2as',
        'label'    => 'Wiederholung 2AS',
        'label_ar' => 'مراجعة السنة الثانية ثانوي',
        'href'     => 'wiederholung-2as.php',
    ],
    [
        'slug'     => 'bac-erklaerung',
        'label'    => 'Bac-Erklärung',
        'label_ar' => 'شرح البكالوريا',
        'href'     => 'bac-erklaerung.php',
    ],
    [
        'slug'     => 'video-erklaerung',
        'label'    => 'Video-Erklärung (Bac)',
        'label_ar' => 'شرح بالفيديو (بكالوريا)',
        'href'     => 'video-erklaerung.php',
    ],
    [
        'slug'     => 'uebungen',
        'label'    => 'Übungen',
        'label_ar' => 'تمارين',
        'href'     => 'uebungen.php',
    ],
    [
        'slug'     => 'herausforderungen',
        'label'    => 'Herausforderungen',
        'label_ar' => 'تحديات',
        'href'     => 'herausforderungen.php',
    ],
    [
        'slug'     => 'individuelles-lernen',
        'label'    => 'Individuelles Lernen',
        'label_ar' => 'تعلم فردي',
        'href'     => 'individuelles-lernen.php',
    ],
];