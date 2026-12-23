<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';

if (csrf_validate($_GET['csrf_token'] ?? null)) {
    logoutUser();
}

/**
 * Whitelist-basierter Redirect nach dem Logout. Erlaubt aktuell nur
 * 'registration.php' als Ziel (z.B. "Neues Konto erstellen" von der
 * eingeloggten Startseite). Jeder andere Wert wird ignoriert, um Open
 * Redirects auszuschließen.
 */
$allowedNextTargets = [
    'registration.php' => 'registration.php',
];

$next = $_GET['next'] ?? null;
$redirectTo = 'index.php';

if (is_string($next) && isset($allowedNextTargets[$next])) {
    $redirectTo = $allowedNextTargets[$next];
}

header('Location: ' . $redirectTo);
exit;
