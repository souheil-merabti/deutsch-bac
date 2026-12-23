<?php
declare(strict_types=1);

/**
 * Navigation der Seitenleiste im 2AS-Bereich (siehe header.php).
 * Die 3AS-Navigation steht unverändert in nav-config.php.
 *
 * Felder wie in nav-config.php: slug (für die Hervorhebung), label, label_ar, href, icon, group.
 * 'kontext' => true: führt innerhalb einer geöffneten Lektion zu den Übungen DIESER Lektion.
 */
return [
    [
        'slug'     => 'as2-lektionen',
        'label'    => 'Lektionen 2AS',
        'label_ar' => 'دروس السنة الثانية',
        'href'     => '2as-lektionen.php',
        'icon'     => 'lektionen',
        'group'    => 'main',
    ],
    [
        'slug'     => 'as2-uebungen',
        'label'    => 'Übungen 2AS',
        'label_ar' => 'تمارين السنة الثانية',
        'href'     => '2as-uebungen.php?alle=1',
        'icon'     => 'uebungen',
        'group'    => 'main',
        'kontext'  => true,
    ],
    [
        'slug'     => 'as2-pdf',
        'label'    => 'PDF 2AS',
        'label_ar' => 'ملفات PDF – السنة الثانية',
        'href'     => '2as-pdf.php',
        'icon'     => 'pdf',
        'group'    => 'main',
    ],
    [
        'slug'     => 'as2-digital-examen',
        'label'    => 'Digital Examen 2AS',
        'label_ar' => 'الامتحان الرقمي – السنة الثانية',
        'href'     => '2as-digital-examen.php',
        'icon'     => 'examen',
        'group'    => 'main',
    ],
    [
        'slug'     => 'as2-pruefungen',
        'label'    => 'Prüfungen 2AS',
        'label_ar' => 'امتحانات السنة الثانية',
        'href'     => '2as-pruefungen.php',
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
