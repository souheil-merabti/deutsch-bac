<?php
/**
 * Authentication helpers for Deutsch Bac (session-based auth over the `users` table).
 */

declare(strict_types=1);

require_once __DIR__ . '/database.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Sitzungs-Cookie: nur über HTTPS (wenn die Seite HTTPS nutzt), nicht per JavaScript lesbar,
    // nicht bei fremden Seiten mitgesendet. Gilt nur, wenn DIESE Datei die Sitzung startet.
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443';
    ini_set('session.use_strict_mode', '1');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $https,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Werte von users.account_status, die "gesperrt" bedeuten. Bewusst eng gehalten (kein 'inactive',
 * 'pending' o. Ä.), damit nicht versehentlich normale Konten ausgesperrt werden.
 */
const KONTO_GESPERRT_WERTE = ['disabled', 'suspended', 'blocked', 'banned', 'locked', 'gesperrt', 'deactivated', 'deleted'];

function kontoStatusGesperrt(?string $status): bool
{
    return $status !== null && in_array(strtolower(trim($status)), KONTO_GESPERRT_WERTE, true);
}

/* ---- Ein-Geraet-Schutz -----------------------------------------------------
 * Pro Konto ist nur EINE aktive Sitzung erlaubt: Wer sich auf einem zweiten
 * Geraet anmeldet, meldet das erste automatisch ab. Dafuer speichert der
 * Login ein zufaelliges Sitzungs-Token (als Hash in users.aktive_sitzung),
 * und currentUser() vergleicht es bei jedem Aufruf. Admin-Adressen
 * (ADMIN_EMAILS) sind ausgenommen – wie bei der Konto-Sperre oben, damit
 * sich der Admin nie selbst aussperrt. Die Spalte legt sich selbst an.
 */
function sitzungsSpalteBereit(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->query('SELECT aktive_sitzung FROM users LIMIT 1');
        return $bereit = true;
    } catch (Throwable $e) {
        try {
            $pdo->exec('ALTER TABLE users ADD COLUMN aktive_sitzung CHAR(64) NULL');
            return $bereit = true;
        } catch (Throwable $e2) {
            error_log('auth.php: Spalte aktive_sitzung nicht verfuegbar, Ein-Geraet-Schutz aus: ' . $e2->getMessage());
            return $bereit = false;
        }
    }
}

/** Beim Login/Registrieren: neues Sitzungs-Token setzen (meldet andere Geraete ab). */
function sitzungStarten(int $userId): void
{
    try {
        $pdo = db();
        if (!sitzungsSpalteBereit($pdo)) {
            return;
        }
        $token = bin2hex(random_bytes(32));
        $_SESSION['sitzungs_token'] = $token;
        $pdo->prepare('UPDATE users SET aktive_sitzung = :h WHERE id = :id')
            ->execute(['h' => hash('sha256', $token), 'id' => $userId]);
    } catch (Throwable $e) {
        error_log('auth.php: sitzungStarten: ' . $e->getMessage());
    }
}

/** true = diese Sitzung ist die aktuell erlaubte des Kontos. */
function sitzungIstAktuell(array $user): bool
{
    if (isReservedAdminEmail((string) ($user['email'] ?? ''))) {
        return true; // Admin nie aussperren
    }
    try {
        $pdo = db();
        if (!sitzungsSpalteBereit($pdo)) {
            return true;
        }
        $st = $pdo->prepare('SELECT aktive_sitzung FROM users WHERE id = :id LIMIT 1');
        $st->execute(['id' => (int) $user['id']]);
        $gespeichert = $st->fetchColumn();
        $gespeichert = is_string($gespeichert) ? $gespeichert : '';
        $token = (string) ($_SESSION['sitzungs_token'] ?? '');
        if ($gespeichert === '') {
            // Konto hat noch kein Token (z. B. Sitzung von vor dem Update):
            // diese Sitzung uebernimmt es, statt den Nutzer auszusperren.
            sitzungStarten((int) $user['id']);
            return true;
        }
        return $token !== '' && hash_equals($gespeichert, hash('sha256', $token));
    } catch (Throwable $e) {
        error_log('auth.php: sitzungIstAktuell: ' . $e->getMessage());
        return true;
    }
}

/**
 * Returns the currently logged-in user's row (without password_hash), or null.
 */
function currentUser(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    static $cached = null;
    if ($cached !== null) {
        return $cached ?: null;
    }

    try {
        $stmt = db()->prepare('SELECT id, name, email, created_at, account_status FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $_SESSION['user_id']]);
    } catch (PDOException $e) {
        // Spalte account_status fehlt: ohne sie weiterarbeiten.
        $stmt = db()->prepare('SELECT id, name, email, created_at FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $_SESSION['user_id']]);
    }
    $user = $stmt->fetch();

    // Gesperrtes Konto (außer Admin-Adressen, damit man sich nie selbst aussperrt): Sitzung beenden.
    if ($user && kontoStatusGesperrt(isset($user['account_status']) ? (string) $user['account_status'] : null)
        && !isReservedAdminEmail((string) $user['email'])) {
        $user = false;
    }

    // Ein-Geraet-Schutz: Wurde das Konto auf einem anderen Geraet angemeldet,
    // ist diese Sitzung nicht mehr die aktuelle -> abmelden + Hinweis merken.
    if ($user && !sitzungIstAktuell($user)) {
        unset($_SESSION['user_id'], $_SESSION['sitzungs_token']);
        $_SESSION['geraet_hinweis'] = true;
        $cached = false;
        return null;
    }

    if (!$user) {
        // Stale session (user deleted, etc.)
        unset($_SESSION['user_id']);
        $cached = false;
        return null;
    }

    $cached = $user;
    return $user;
}

function isLoggedIn(): bool
{
    return currentUser() !== null;
}

/**
 * Redirects to $to if the visitor is already authenticated. Call at the top
 * of guest-only pages (registration, login).
 */
function requireGuest(string $to = 'dashboard.php'): void
{
    if (isLoggedIn()) {
        header('Location: ' . appUrl($to));
        exit;
    }
}

/**
 * Redirects to $to if the visitor is NOT authenticated. Call at the top of
 * protected pages (dashboard, profile, ...).
 */
function requireAuth(string $to = 'login.php'): void
{
    if (!isLoggedIn()) {
        header('Location: ' . appUrl($to));
        exit;
    }
}

/**
 * Result object for register()/login() so callers can branch on success
 * and show the right field-level error.
 */
final class AuthResult
{
    public function __construct(
        public readonly bool $success,
        public readonly string $message = '',
        public readonly ?array $user = null
    ) {
    }
}

/**
 * Ist diese E-Mail in ADMIN_EMAILS (.env) eingetragen? Solche Adressen dürfen NICHT über das
 * öffentliche Registrierungsformular angelegt werden – sonst könnte sich jemand, der die
 * Admin-Adresse kennt, vor dir registrieren und wäre Admin. Das Admin-Konto legst du mit
 * database/create-admin.php an.
 */
function isReservedAdminEmail(string $email): bool
{
    $roh   = (string) db_env('ADMIN_EMAILS', '');
    $teile = preg_split('/[\s,;]+/', $roh);
    foreach (is_array($teile) ? $teile : [] as $teil) {
        if ($teil !== '' && mb_strtolower(trim($teil), 'UTF-8') === strtolower($email)) {
            return true;
        }
    }
    return false;
}

/* ---- Login-Sperre gegen Passwort-Raten ------------------------------------
 * Nach 5 Fehlversuchen pro (E-Mail + IP) oder 20 pro IP in 15 Minuten gibt es 15 Minuten Pause.
 * Eine Sperre pro (E-Mail + IP) sperrt dich nicht aus, wenn jemand anderes dein Konto "beschießt".
 * Die Tabelle login_attempts legt sich selbst an. Gelingt das nicht (fehlende Rechte), läuft der
 * Login ganz normal weiter, nur ohne Sperre (Fehler steht im PHP-Fehlerprotokoll).
 * Es wird nur REMOTE_ADDR benutzt (X-Forwarded-For kann man fälschen).
 */
const LOGIN_MAX_PRO_KONTO_IP = 5;
const LOGIN_MAX_PRO_IP       = 20;
const LOGIN_FENSTER_MINUTEN  = 15;

function loginClientIp(): string
{
    return substr((string) ($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45);
}

function loginSperreBereit(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS login_attempts (
                id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                email_hash CHAR(64) NOT NULL,
                ip VARCHAR(45) NOT NULL,
                attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_login_email_ip (email_hash, ip, attempted_at),
                INDEX idx_login_ip (ip, attempted_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        return $bereit = true;
    } catch (Throwable $e) {
        error_log('auth.php: login_attempts nicht verfügbar, Login-Sperre aus: ' . $e->getMessage());
        return $bereit = false;
    }
}

function loginIstGesperrt(PDO $pdo, string $emailHash, string $ip): bool
{
    try {
        $st = $pdo->prepare(
            'SELECT COALESCE(SUM(email_hash = :h), 0) AS paar, COUNT(*) AS gesamt
             FROM login_attempts
             WHERE ip = :ip AND attempted_at >= (NOW() - INTERVAL ' . (int) LOGIN_FENSTER_MINUTEN . ' MINUTE)'
        );
        $st->execute(['h' => $emailHash, 'ip' => $ip]);
        $row = $st->fetch() ?: [];
        return (int) ($row['paar'] ?? 0) >= LOGIN_MAX_PRO_KONTO_IP
            || (int) ($row['gesamt'] ?? 0) >= LOGIN_MAX_PRO_IP;
    } catch (Throwable $e) {
        error_log('auth.php: Login-Sperre (Prüfung): ' . $e->getMessage());
        return false;
    }
}

function loginFehlversuchMerken(PDO $pdo, string $emailHash, string $ip): void
{
    try {
        $pdo->prepare('INSERT INTO login_attempts (email_hash, ip) VALUES (:h, :ip)')
            ->execute(['h' => $emailHash, 'ip' => $ip]);
        if (random_int(1, 20) === 1) { // ab und zu alte Einträge (> 1 Tag) aufräumen
            $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
        }
    } catch (Throwable $e) {
        error_log('auth.php: Login-Sperre (Speichern): ' . $e->getMessage());
    }
}

function loginFehlversucheLoeschen(PDO $pdo, string $emailHash, string $ip): void
{
    try {
        $pdo->prepare('DELETE FROM login_attempts WHERE email_hash = :h AND ip = :ip')
            ->execute(['h' => $emailHash, 'ip' => $ip]);
    } catch (Throwable $e) {
        error_log('auth.php: Login-Sperre (Löschen): ' . $e->getMessage());
    }
}

function isValidEmail(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Registers a new user. Validates input, checks for duplicate email,
 * hashes the password, inserts the row, and logs the user in.
 */
function registerUser(string $name, string $email, string $password, string $passwordConfirm): AuthResult
{
    $name  = trim($name);
    $email = strtolower(trim($email));

    if ($name === '' || mb_strlen($name) < 2) {
        return new AuthResult(false, 'Merci d\'indiquer ton nom complet.');
    }

    if (!isValidEmail($email)) {
        return new AuthResult(false, 'Adresse e-mail invalide.');
    }

    if (isReservedAdminEmail($email)) {
        // Gleiche Meldung wie bei einer vorhandenen Adresse: verrät nicht, wer Admin ist.
        return new AuthResult(false, 'Un compte existe déjà avec cette adresse e-mail.');
    }

    if (mb_strlen($password) < 8) {
        return new AuthResult(false, 'Le mot de passe doit contenir au moins 8 caractères.');
    }

    if ($password !== $passwordConfirm) {
        return new AuthResult(false, 'Les mots de passe ne correspondent pas.');
    }

    $pdo = db();

    $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $check->execute(['email' => $email]);
    if ($check->fetch()) {
        return new AuthResult(false, 'Un compte existe déjà avec cette adresse e-mail.');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $insert = $pdo->prepare(
        'INSERT INTO users (name, email, password_hash) VALUES (:name, :email, :password_hash)'
    );

    try {
        $insert->execute([
            'name'          => $name,
            'email'         => $email,
            'password_hash' => $hash,
        ]);
    } catch (PDOException $e) {
        // Race condition on the unique email constraint, or other DB failure.
        if ((int) $e->getCode() === 23000) {
            return new AuthResult(false, 'Un compte existe déjà avec cette adresse e-mail.');
        }
        throw $e;
    }

    $userId = (int) $pdo->lastInsertId();

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    sitzungStarten($userId);

    $user = ['id' => $userId, 'name' => $name, 'email' => $email];

    return new AuthResult(true, 'Compte créé avec succès.', $user);
}

/**
 * Verifies credentials and logs the user in on success.
 */
function loginUser(string $email, string $password): AuthResult
{
    $email = strtolower(trim($email));

    if (!isValidEmail($email) || $password === '') {
        return new AuthResult(false, 'Identifiants invalides.');
    }

    $pdo       = db();
    $ip        = loginClientIp();
    $emailHash = hash('sha256', $email);
    $sperre    = loginSperreBereit($pdo);

    if ($sperre && loginIstGesperrt($pdo, $emailHash, $ip)) {
        return new AuthResult(
            false,
            'Zu viele Anmeldeversuche. Bitte warte ' . LOGIN_FENSTER_MINUTEN . ' Minuten. / محاولات دخول كثيرة. انتظر ' . LOGIN_FENSTER_MINUTEN . ' دقيقة.'
        );
    }

    $stmt = $pdo->prepare('SELECT id, name, email, password_hash FROM users WHERE email = :email LIMIT 1');
    $stmt->execute(['email' => $email]);
    $row = $stmt->fetch();

    if (!$row) {
        // Gleiche Rechenzeit wie bei einer vorhandenen E-Mail, damit man nicht erraten kann,
        // welche Adressen registriert sind.
        static $attrappe = null;
        $attrappe ??= password_hash('attrappe', PASSWORD_DEFAULT);
        password_verify($password, $attrappe);
    }

    if (!$row || !password_verify($password, $row['password_hash'])) {
        if ($sperre) {
            loginFehlversuchMerken($pdo, $emailHash, $ip);
        }
        return new AuthResult(false, 'Identifiants invalides.');
    }

    if ($sperre) {
        loginFehlversucheLoeschen($pdo, $emailHash, $ip);
    }

    // Gesperrtes Konto (Passwort stimmt, aber der Admin hat es gesperrt)
    $kontoStatus = null;
    try {
        $st = $pdo->prepare('SELECT account_status FROM users WHERE id = :id LIMIT 1');
        $st->execute(['id' => (int) $row['id']]);
        $roh = $st->fetchColumn();
        $kontoStatus = is_string($roh) ? $roh : null;
    } catch (Throwable $e) {
        // Spalte fehlt: keine Sperre möglich
    }
    if (kontoStatusGesperrt($kontoStatus) && !isReservedAdminEmail($email)) {
        return new AuthResult(false, 'Dieses Konto wurde deaktiviert. Bitte wende dich an den Administrator. / تم تعطيل هذا الحساب. تواصل مع المشرف.');
    }

    session_regenerate_id(true);
    $_SESSION['user_id'] = (int) $row['id'];
    sitzungStarten((int) $row['id']);

    try {
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = :id')->execute(['id' => (int) $row['id']]);
    } catch (Throwable $e) {
        // Spalte last_login_at fehlt: nicht schlimm
    }

    unset($row['password_hash']);

    return new AuthResult(true, 'Connexion réussie.', $row);
}

function logoutUser(): void
{
    $_SESSION = [];

    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }

    session_destroy();
}
