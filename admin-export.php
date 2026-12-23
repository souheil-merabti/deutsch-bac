<?php
declare(strict_types=1);

/**
 * Admin – CSV-Export der Nutzerliste (nur LESEN).
 *
 * Aufruf: admin-export.php?q=...&filter=...&wilaya=...&sort=...&dir=...  (Link "CSV exportieren" in admin.php)
 * Gleiche Zugriffsregel (ADMIN_EMAILS) und gleiche Filter wie admin.php; es werden alle Treffer
 * exportiert, nicht nur die aktuelle Seite. Format: Semikolon + UTF-8 mit BOM (öffnet in Excel direkt sauber).
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';

$user = requireAdmin(true);

$pdo    = db();
$admins = adminEmails();

try {
    $z     = adminZustand($pdo, $admins, $_GET);
    $liste = adminNutzer($pdo, $admins, $z['q'], $z['sort'], $z['dir'], 1, 100000, $z['filter'], $z['wilaya'], $z['stufe']);
} catch (Throwable $e) {
    error_log('admin-export.php: ' . $e->getMessage());
    http_response_code(500);
    header('Content-Type: text/plain; charset=UTF-8');
    echo 'Der Export ist fehlgeschlagen. Details stehen im PHP-Fehlerprotokoll.';
    exit;
}

/** Schutz vor Formel-Einschleusung in Excel: Text, der mit = + - @ beginnt, bekommt ein Apostroph. */
function csvText(string $wert): string
{
    return ($wert !== '' && strpbrk($wert[0], "=+-@\t\r") !== false) ? "'" . $wert : $wert;
}

function csvZeit(string $mysqlZeit): string
{
    if ($mysqlZeit === '') {
        return '';
    }
    try {
        return (new DateTimeImmutable($mysqlZeit))->format('d.m.Y H:i');
    } catch (Throwable $e) {
        return $mysqlZeit;
    }
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="nutzer-' . date('Y-m-d') . '.csv"');

$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8-BOM für Excel

$mitStufe = adminHatStufe($pdo);
$kopf = ['Name', 'E-Mail', 'Wilaya'];
if ($mitStufe) {
    $kopf[] = 'Stufe';
}
$kopf[] = 'Punkte';
if ($liste['hatLetzte']) {
    $kopf[] = 'Letzte Aktivität';
}
$kopf[] = 'Registriert';
fputcsv($out, $kopf, ';', '"', '');

foreach ($liste['zeilen'] as $r) {
    $zeile = [csvText($r['name']), csvText($r['email']), csvText($r['wilaya'])];
    if ($mitStufe) {
        $zeile[] = $r['stufe'];
    }
    $zeile[] = $r['punkte'];
    if ($liste['hatLetzte']) {
        $zeile[] = csvZeit($r['letzte']);
    }
    $zeile[] = csvZeit($r['created']);
    fputcsv($out, $zeile, ';', '"', '');
}
fclose($out);
