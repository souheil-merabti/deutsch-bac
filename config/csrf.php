<?php
/**
 * CSRF token generation and validation.
 * Requires a started session (session_start() is called here if needed).
 */

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    // Gleiche Cookie-Einstellungen wie in auth.php, damit die Sitzung
    // auf jedem Hoster (auch InfinityFree) stabil bleibt.
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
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
 * Returns the current CSRF token, generating one if it doesn't exist yet.
 */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

/**
 * Renders a hidden <input> field carrying the CSRF token, for use inside <form>.
 */
function csrf_field(): string
{
    $token = htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8');
    return '<input type="hidden" name="csrf_token" value="' . $token . '">';
}

/**
 * Validates a submitted token against the one stored in session.
 * Uses a timing-safe comparison.
 */
function csrf_validate(?string $submittedToken): bool
{
    if (!is_string($submittedToken) || $submittedToken === '') {
        return false;
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '') {
        return false;
    }

    return hash_equals($sessionToken, $submittedToken);
}
