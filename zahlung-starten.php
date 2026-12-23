<?php
declare(strict_types=1);

/**
 * Startet die Online-Zahlung (Chargily): legt einen Checkout an und
 * leitet den Schueler auf die Chargily-Bezahlseite weiter.
 * Aufruf: zahlung-starten.php?kurs=bac|2as|bundle
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/chargily.php';

requireAuth('login.php');

$user   = currentUser();
$userId = (int) ($user['id'] ?? 0);
$kurs   = is_string($_GET['kurs'] ?? null) ? $_GET['kurs'] : '';

if (!kursIstGueltig($kurs) || !chargilyAktiv()) {
    header('Location: kaufen.php');
    exit;
}
if (hatAktivenKauf($user, $kurs)) {
    header('Location: kaufen.php?kurs=' . $kurs);
    exit;
}

$url = chargilyCheckoutStarten($userId, $kurs);
if ($url === null) {
    header('Location: kaufen.php?kurs=' . $kurs);
    exit;
}
header('Location: ' . $url);
exit;
