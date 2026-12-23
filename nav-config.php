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
 * überall dort verwendet, wo bisher schon mit diesem Array gearbeitet wird.
 */



return [
    // ---- Hauptbereiche der Seitenleiste (Reihenfolge = Reihenfolge im Menü) ----
    [
        'slug'     => 'bac-erklaerung',
        'label'    => 'Lektionen 3AS',
        'label_ar' => 'دروس السنة الثالثة',
        'href'     => 'bac-erklaerung.php',
        'icon'     => 'lektionen',
        'group'    => 'main',
    ],
    [
        'slug'     => 'uebungen',
        'label'    => 'Übungen 3AS',
        'label_ar' => 'تمارين السنة الثالثة',
        'href'     => 'uebungen.php',
        'icon'     => 'uebungen',
        'group'    => 'main',
        // Innerhalb einer Lektion führt dieser Punkt zu den Übungen DIESER Lektion
        // (siehe lern-kontext.php / header.php).
        'kontext'  => true,
    ],
    [
        'slug'     => 'pdf',
        'label'    => 'Bac-Prüfungen 3AS',
        'label_ar' => 'مواضيع البكالوريا – السنة الثالثة',
        'href'     => 'bac-aufgaben.php',
        'icon'     => 'pdf',
        'group'    => 'main',
    ],
    [
        'slug'     => 'digital-examen',
        'label'    => 'Digital Examen 3AS',
        'label_ar' => 'الامتحان الرقمي – السنة الثالثة',
        'href'     => 'digital-examen.php',
        'icon'     => 'examen',
        'group'    => 'main',
    ],
    // ---- Mein Bereich: in 3AS und 2AS immer gleiche Reihenfolge ----
    [
        'slug'     => 'punkte',
        'label'    => 'Meine Punkte',
        'label_ar' => 'نقاطي',
        'href'     => 'profile.php#points',
        'icon'     => 'punkte',
        'group'    => 'more',
    ],
    [
        'slug'     => 'herausforderungen',
        'label'    => 'Herausforderung',
        'label_ar' => 'تحديات',
        'href'     => 'herausforderungen.php',
        'icon'     => 'ziel',
        'group'    => 'more',
    ],
    [
        'slug'     => 'termine',
        'label'    => 'Termin buchen',
        'label_ar' => 'حجز موعد',
        'href'     => 'termine.php',
        'icon'     => 'kalender',
        'group'    => 'more',
    ],
    [
        'slug'     => 'kaufen',
        'label'    => 'Kurse / Preise',
        'label_ar' => 'شراء الدورة / الأسعار',
        'href'     => 'kurse.php',
        'icon'     => 'kaufen',
        'group'    => 'more',
    ],
];
