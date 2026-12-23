<?php
declare(strict_types=1);

/**
 * Google-Anmeldung (OAuth 2.0) für Deutsch Bac.
 * Zugangsdaten kommen aus der .env:
 *   GOOGLE_CLIENT_ID=...
 *   GOOGLE_CLIENT_SECRET=...
 * Ohne diese Werte ist der Google-Knopf einfach versteckt.
 */

require_once __DIR__ . '/database.php';

function googleClientId(): string
{
    return trim((string) db_env('GOOGLE_CLIENT_ID', ''));
}

function googleClientSecret(): string
{
    return trim((string) db_env('GOOGLE_CLIENT_SECRET', ''));
}

function googleAktiv(): bool
{
    return googleClientId() !== '' && googleClientSecret() !== '';
}

/** Rückleitungs-Adresse, muss in der Google Cloud Console eingetragen sein. */
function googleRedirectUri(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
        || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
    $host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    // App-Basis aus dem Dateisystem (lokal /Application, online leer) -
    // unabhaengig davon, in welchem Ordner die aufgerufene Datei liegt.
    return ($https ? 'https' : 'http') . '://' . $host . appUrl('google-callback.php');
}

/** Knopf „Mit Google fortfahren" (DE/AR), nur wenn Google eingerichtet ist. */
function googleKnopfHtml(bool $istAr): string
{
    if (!googleAktiv()) {
        return '';
    }
    $text = $istAr ? 'المتابعة عبر Google' : 'Mit Google fortfahren';
    $oder = $istAr ? 'أو' : 'oder';
    return '<a class="google-btn" href="google-login.php">'
        . '<svg width="20" height="20" viewBox="0 0 48 48" aria-hidden="true">'
        . '<path fill="#FFC107" d="M43.6 20.1H42V20H24v8h11.3C33.7 32.7 29.2 36 24 36c-6.6 0-12-5.4-12-12s5.4-12 12-12c3.1 0 5.9 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 13 4 4 13 4 24s9 20 20 20 20-9 20-20c0-1.3-.1-2.6-.4-3.9z"/>'
        . '<path fill="#FF3D00" d="M6.3 14.7l6.6 4.8C14.7 15.1 19 12 24 12c3.1 0 5.9 1.2 8 3l5.7-5.7C34.3 6.1 29.3 4 24 4 16.3 4 9.7 8.3 6.3 14.7z"/>'
        . '<path fill="#4CAF50" d="M24 44c5.2 0 9.9-2 13.4-5.2l-6.2-5.2C29.2 35.1 26.7 36 24 36c-5.2 0-9.6-3.3-11.3-7.9l-6.5 5C9.5 39.6 16.2 44 24 44z"/>'
        . '<path fill="#1976D2" d="M43.6 20.1H42V20H24v8h11.3c-.8 2.2-2.2 4.2-4.1 5.6l6.2 5.2C36.9 39.2 44 34 44 24c0-1.3-.1-2.6-.4-3.9z"/>'
        . '</svg><span>' . htmlspecialchars($text, ENT_QUOTES, 'UTF-8') . '</span></a>'
        . '<div class="oder-linie"><span>' . htmlspecialchars($oder, ENT_QUOTES, 'UTF-8') . '</span></div>';
}

function googleKnopfCss(): string
{
    return '.google-btn{ display:flex; align-items:center; justify-content:center; gap:12px;'
        . ' width:100%; padding:15px; border:1.5px solid #DADCE0; border-radius:999px;'
        . ' background:#fff; color:#3C4043; font-weight:600; font-size:15.5px; text-decoration:none;'
        . ' transition:background .15s ease, box-shadow .15s ease; }'
        . '.google-btn:hover{ background:#F8F9FA; box-shadow:0 4px 14px rgba(60,64,67,.18); }'
        . '.oder-linie{ display:flex; align-items:center; gap:14px; margin:22px 0; color:#80868B; font-size:13.5px; }'
        . '.oder-linie::before,.oder-linie::after{ content:""; flex:1; height:1px; background:#E2E8F0; }';
}
