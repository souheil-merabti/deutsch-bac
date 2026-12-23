<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/google.php';

function googleFehler(): void
{
    header('Location: ' . appUrl('login.php?google=fehler'));
    exit;
}

if (!googleAktiv()) {
    googleFehler();
}

$code  = (string) ($_GET['code'] ?? '');
$state = (string) ($_GET['state'] ?? '');
if ($code === '' || $state === '' || !hash_equals((string) ($_SESSION['google_state'] ?? ''), $state)) {
    googleFehler();
}
unset($_SESSION['google_state']);

// Code gegen Zugangstoken tauschen
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_POST           => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => googleClientId(),
        'client_secret' => googleClientSecret(),
        'redirect_uri'  => googleRedirectUri(),
        'grant_type'    => 'authorization_code',
    ]),
]);
$antwort = curl_exec($ch);
curl_close($ch);
$token = is_string($antwort) ? json_decode($antwort, true) : null;
if (!is_array($token) || empty($token['access_token'])) {
    googleFehler();
}

// Profil von Google holen (Name, E-Mail, Foto)
$ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($ch, [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $token['access_token']],
]);
$antwort = curl_exec($ch);
curl_close($ch);
$profil = is_string($antwort) ? json_decode($antwort, true) : null;
if (!is_array($profil) || empty($profil['email']) || empty($profil['email_verified'])) {
    googleFehler();
}

$email = strtolower(trim((string) $profil['email']));
$name  = trim((string) ($profil['name'] ?? ''));
if ($name === '') {
    $name = explode('@', $email)[0];
}

$pdo  = db();
$stmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
$stmt->execute(['email' => $email]);
$row = $stmt->fetch();

if ($row) {
    $userId = (int) $row['id'];
} else {
    // Neues Konto: Zufalls-Passwort (Anmeldung läuft über Google)
    $hash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
    $ins  = $pdo->prepare('INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :hash)');
    $ins->execute(['name' => mb_substr($name, 0, 120), 'email' => $email, 'hash' => $hash]);
    $userId = (int) $pdo->lastInsertId();

    // Google-Foto als Profilbild übernehmen, wenn vorhanden
    if (!empty($profil['picture'])) {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO user_profiles (user_id, avatar_url) VALUES (:uid, :avatar)
                 ON DUPLICATE KEY UPDATE avatar_url = VALUES(avatar_url)'
            );
            $stmt->execute(['uid' => $userId, 'avatar' => (string) $profil['picture']]);
        } catch (Throwable $e) {
            // Profil kann später ergänzt werden
        }
    }
}

session_regenerate_id(true);
$_SESSION['user_id'] = $userId;
if (function_exists('sitzungStarten')) {
    sitzungStarten($userId);
}

header('Location: ' . appUrl('wiederholung-2as.php'));
exit;
