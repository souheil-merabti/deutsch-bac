<?php
declare(strict_types=1);

/**
 * Liefert eine Prüfungs- oder Korrektur-PDF aus (digital-examen.php verlinkt hierher).
 *
 *   pruefung-datei.php?id=7              -> die Prüfung
 *   pruefung-datei.php?id=7&teil=korrektur -> die Korrektur
 *
 * Nur für eingeloggte Nutzer. Nicht veröffentlichte Prüfungen sieht nur ein Admin.
 * Der Ordner pruefungen/ ist für den Browser gesperrt; nur dieses Skript liest daraus.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/pruefungen-lib.php';

requireAuth('login.php');

$nichtGefunden = static function (): never {
    http_response_code(404);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Nicht gefunden';
    exit;
};

$id   = (int) (is_string($_GET['id'] ?? null) ? $_GET['id'] : 0);
$teil = ($_GET['teil'] ?? '') === 'korrektur' ? 'korrektur' : 'aufgabe';

$zeile = $id > 0 ? pruefungNachId(db(), $id) : null;
if ($zeile === null) {
    $nichtGefunden();
}
if ((int) $zeile['veroeffentlicht'] !== 1 && !istAdmin(currentUser())) {
    $nichtGefunden();
}

$pfad = pruefungDateiPfad((string) ($teil === 'korrektur' ? $zeile['korrektur'] : $zeile['datei']));
if ($pfad === null) {
    $nichtGefunden();
}

$typ  = $zeile['typ'] === 'examen' ? 'Examen' : 'Devoir';
$name = sprintf('%s-Semester%d-%s%d%s.pdf', (string) $zeile['stufe'], (int) $zeile['semester'], $typ, (int) $zeile['nr'], $teil === 'korrektur' ? '-Korrektur' : '');

// Sitzung freigeben, damit ein langer Download keine anderen Seiten blockiert.
session_write_close();

header('Content-Type: application/pdf');
header('Content-Disposition: inline; filename="' . $name . '"');
header('Content-Length: ' . (string) filesize($pfad));
header('X-Content-Type-Options: nosniff');
header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: private, no-cache');
readfile($pfad);
exit;
