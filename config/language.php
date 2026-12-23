<?php
/**
 * Sprachumschaltung (DE/AR) auf Basis der PHP-Session.
 *
 * Einbindung ganz oben in jeder Seite, VOR jeglicher HTML-Ausgabe
 * (also zusammen mit den anderen require_once-Aufrufen), z.B.:
 *
 *   require_once __DIR__ . '/config/language.php';
 *   $currentLang = currentLanguage();
 *
 * Ablauf beim Klick auf einen Sprachlink (?lang=de bzw. ?lang=ar):
 *   1. Dieses Skript erkennt den ?lang-Parameter,
 *   2. speichert ihn in $_SESSION['lang'],
 *   3. leitet per Redirect auf dieselbe Seite OHNE den ?lang-Parameter
 *      um (sauberer URL) -> das erzwingt den in Punkt 5 geforderten
 *      kompletten Neuladen der Seite,
 *   4. beim Neuladen liest currentLanguage() den Wert aus der Session.
 */

declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/**
 * Unterstützte Sprachen für den Umschalter. Bei Bedarf hier erweitern.
 */
const SUPPORTED_LANGUAGES = ['de', 'ar'];

/**
 * Sprachwechsel-Request abfangen (?lang=de oder ?lang=ar), BEVOR
 * irgendein HTML gesendet wurde - sonst schlägt header() fehl.
 */
if (isset($_GET['lang']) && in_array($_GET['lang'], SUPPORTED_LANGUAGES, true)) {
    $_SESSION['lang'] = $_GET['lang'];

    // Auf dieselbe URL umleiten, aber ohne den lang-Parameter,
    // damit die Seite sauber neu lädt und der Link wiederverwendbar bleibt.
    $path  = parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_PATH) ?: $_SERVER['PHP_SELF'];
    $query = [];
    parse_str(parse_url($_SERVER['REQUEST_URI'] ?? '', PHP_URL_QUERY) ?: '', $query);
    unset($query['lang']);

    $redirectUrl = $path . ($query !== [] ? '?' . http_build_query($query) : '');

    header('Location: ' . $redirectUrl);
    exit;
}

/**
 * Liefert die aktuell aktive Sprache ('de' oder 'ar'), Fallback 'de'.
 */
function currentLanguage(): string
{
    $lang = $_SESSION['lang'] ?? 'de';

    return in_array($lang, SUPPORTED_LANGUAGES, true) ? $lang : 'de';
}
