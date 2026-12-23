<?php
declare(strict_types=1);

/**
 * 2AS: Digital Examen. Das Menü (nav-2as-config.php) verlinkt auf diese Datei. Sie legt den Bereich fest
 * und lädt die gemeinsame Seite digital-examen.php, die dann die 2AS-Prüfungen zeigt.
 */
$examenStufe = '2as';
require __DIR__ . '/digital-examen.php';
