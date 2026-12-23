<?php
declare(strict_types=1);

/**
 * Chargily-Webhook: Chargily ruft diese Datei nach einer Zahlung
 * automatisch auf (braucht eine oeffentliche Domain – auf localhost
 * uebernimmt zahlung-erfolg.php dieselbe Aufgabe).
 * Bei "checkout.paid" wird der Kauf sofort auf 'bezahlt' gesetzt.
 */

require_once __DIR__ . '/config/chargily.php';

$roheDaten = (string) file_get_contents('php://input');
$signatur  = (string) ($_SERVER['HTTP_SIGNATURE'] ?? '');

if (!chargilySignaturGueltig($roheDaten, $signatur)) {
    http_response_code(403);
    exit('Signatur ungueltig');
}

$ereignis = json_decode($roheDaten, true);
$typ      = is_array($ereignis) ? (string) ($ereignis['type'] ?? '') : '';
$checkout = is_array($ereignis) && is_array($ereignis['data'] ?? null) ? $ereignis['data'] : [];
$checkoutId = (string) ($checkout['id'] ?? '');

if ($typ === 'checkout.paid' && $checkoutId !== '') {
    $kauf = kaufNachExterneId($checkoutId);
    if ($kauf !== null) {
        kaufAlsBezahltSetzen((int) $kauf['id']);
    }
}

http_response_code(200);
echo 'ok';
