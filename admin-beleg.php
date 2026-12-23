<?php
declare(strict_types=1);

/**
 * Zeigt einen hochgeladenen Zahlungsbeleg (Reçu) – nur für Admins.
 * Die Dateien liegen in uploads/belege/ (per .htaccess gesperrt) und
 * werden nur über diese Seite ausgeliefert.
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/zugang.php';

requireAuth('login.php');
$user = currentUser();
if (!zugangIstAdmin($user)) {
    http_response_code(403);
    exit('Nur für Admins.');
}

$id = (int) ($_GET['id'] ?? 0);
$beleg = null;
try {
    $pdo = db();
    kaeufeTabelleBereit($pdo);
    $st = $pdo->prepare('SELECT beleg FROM kaeufe WHERE id = :id LIMIT 1');
    $st->execute(['id' => $id]);
    $beleg = $st->fetchColumn() ?: null;
} catch (Throwable $e) {
    $beleg = null;
}

if (!is_string($beleg) || $beleg === '' || basename($beleg) !== $beleg) {
    http_response_code(404);
    exit('Kein Beleg gefunden.');
}

$pfad = __DIR__ . '/uploads/belege/' . $beleg;
if (!is_file($pfad)) {
    http_response_code(404);
    exit('Beleg-Datei nicht gefunden.');
}

$mime = (string) (mime_content_type($pfad) ?: 'application/octet-stream');
header('Content-Type: ' . $mime);
header('Content-Disposition: inline; filename="' . $beleg . '"');
header('Content-Length: ' . (string) filesize($pfad));
header('X-Content-Type-Options: nosniff');
readfile($pfad);
