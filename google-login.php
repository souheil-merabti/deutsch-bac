<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/google.php';

if (!googleAktiv()) {
    header('Location: ' . appUrl('login.php'));
    exit;
}

// Zufalls-Schutz gegen gefälschte Rückleitungen
$_SESSION['google_state'] = bin2hex(random_bytes(16));

$params = http_build_query([
    'client_id'     => googleClientId(),
    'redirect_uri'  => googleRedirectUri(),
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $_SESSION['google_state'],
    'prompt'        => 'select_account',
]);

header('Location: https://accounts.google.com/o/oauth2/v2/auth?' . $params);
exit;
