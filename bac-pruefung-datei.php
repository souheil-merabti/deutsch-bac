<?php
declare(strict_types=1);
/* Liefert die offiziellen Bac-Deutsch-PDFs aus pruefungen-bac/ aus.
   Nur für eingeloggte Nutzer (wie bac-aufgaben.php). Kein direkter
   öffentlicher Link: der Ordner ist per .htaccess gesperrt. */
require_once __DIR__ . '/config/auth.php';
requireAuth('/login.php');

$jahr = (int) ($_GET['jahr'] ?? 0);
$typ  = (string) ($_GET['typ'] ?? 'pruefung');
if ($jahr < 2014 || $jahr > 2026 || !in_array($typ, ['pruefung', 'loesung'], true)) {
    http_response_code(404);
    exit('Nicht gefunden.');
}
$name = 'bac-deutsch-' . $jahr . ($typ === 'loesung' ? '-loesung' : '') . '.pdf';
$file = __DIR__ . '/pruefungen-bac/' . $name;
if (!is_file($file)) {
    http_response_code(404);
    exit('Diese Datei ist noch nicht verfügbar.');
}
header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $name . '"');
header('Content-Length: ' . (string) filesize($file));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
readfile($file);
