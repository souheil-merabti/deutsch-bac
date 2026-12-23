<?php
declare(strict_types=1);

/**
 * Chargily Pay (Algerien, CIB / EDAHABIA) – Anbindung fuer die
 * AUTOMATISCHE Freischaltung nach Online-Zahlung.
 *
 * So funktioniert es:
 *   1. Schueler klickt in kaufen.php auf "Mit Karte zahlen"
 *      -> zahlung-starten.php legt hier einen Checkout an.
 *   2. Schueler bezahlt auf der Chargily-Seite mit CIB / EDAHABIA.
 *   3. Chargily meldet die Zahlung zurueck:
 *      a) per Weiterleitung auf zahlung-erfolg.php (dort pruefen wir
 *         den Status per API und schalten sofort frei) – geht auch
 *         auf localhost / XAMPP.
 *      b) per Webhook an zahlung-webhook.php (braucht eine oeffentliche
 *         Domain, also auf dem echten Server).
 *
 * Voraussetzung: Secret Key in der .env:
 *   CHARGILY_SECRET_KEY=sk_...   (Chargily-Dashboard -> Entwickler)
 *
 * API-Doku: https://dev.chargily.com (Pay v2, https://pay.chargily.com/api/v2)
 */

if (!function_exists('db')) {
    require_once __DIR__ . '/database.php';
}
require_once __DIR__ . '/zugang.php';

function chargilySecret(): string
{
    return trim((string) (db_env('CHARGILY_SECRET_KEY', '') ?? ''));
}

function chargilyBasisUrl(): string
{
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    $scheme = $https ? 'https' : 'http';
    $host   = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
    $dir    = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
    return $scheme . '://' . $host . $dir;
}

/** API-Aufruf an Chargily. Gibt [httpCode, daten] zurueck. */
function chargilyApi(string $methode, string $pfad, ?array $daten = null): array
{
    $ch = curl_init('https://pay.chargily.com/api/v2/' . ltrim($pfad, '/'));
    $optionen = [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . chargilySecret(),
            'Content-Type: application/json',
        ],
    ];
    if ($methode === 'POST') {
        $optionen[CURLOPT_POST]       = true;
        $optionen[CURLOPT_POSTFIELDS] = json_encode($daten ?? []);
    }
    curl_setopt_array($ch, $optionen);
    $antwort = curl_exec($ch);
    $code    = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $json = is_string($antwort) ? json_decode($antwort, true) : null;
    return [$code, is_array($json) ? $json : []];
}

/**
 * Offenen Kauf anlegen + Chargily-Checkout erstellen.
 * Gibt die Checkout-URL zurueck oder null bei Fehler.
 */
function chargilyCheckoutStarten(int $userId, string $kurs): ?string
{
    if (!chargilyAktiv() || !kursIstGueltig($kurs) || $userId < 1) {
        return null;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return null;
        }
        $betrag = (int) kursKatalog()[$kurs]['preis'];
        $ins = $pdo->prepare(
            "INSERT INTO kaeufe (user_id, kurs, betrag_dzd, zahlart, status)
             VALUES (:uid, :kurs, :betrag, 'chargily', 'offen')"
        );
        $ins->execute(['uid' => $userId, 'kurs' => $kurs, 'betrag' => $betrag]);
        $kaufId = (int) $pdo->lastInsertId();

        $basis = chargilyBasisUrl();
        [$code, $checkout] = chargilyApi('POST', 'checkouts', [
            'amount'           => $betrag,
            'currency'         => 'dzd',
            'success_url'      => $basis . '/zahlung-erfolg.php?kauf=' . $kaufId,
            'failure_url'      => $basis . '/kaufen.php?kurs=' . $kurs,
            'webhook_endpoint' => $basis . '/zahlung-webhook.php',
            'description'      => 'Deutsch Bac: ' . kursKatalog()[$kurs]['titel'],
            'metadata'         => ['kauf_id' => (string) $kaufId],
        ]);
        $checkoutId  = (string) ($checkout['id'] ?? '');
        $checkoutUrl = (string) ($checkout['checkout_url'] ?? '');
        if ($code >= 400 || $checkoutId === '' || $checkoutUrl === '') {
            error_log('chargily.php: Checkout fehlgeschlagen (HTTP ' . $code . '): ' . json_encode($checkout));
            return null;
        }
        $pdo->prepare('UPDATE kaeufe SET externe_id = :eid WHERE id = :id')
            ->execute(['eid' => $checkoutId, 'id' => $kaufId]);
        return $checkoutUrl;
    } catch (Throwable $e) {
        error_log('chargily.php: chargilyCheckoutStarten: ' . $e->getMessage());
        return null;
    }
}

/** Status eines Checkouts bei Chargily abfragen: 'paid', 'pending', ... oder null. */
function chargilyCheckoutStatus(string $checkoutId): ?string
{
    if (!chargilyAktiv() || $checkoutId === '') {
        return null;
    }
    [$code, $checkout] = chargilyApi('GET', 'checkouts/' . urlencode($checkoutId));
    if ($code >= 400) {
        return null;
    }
    $status = $checkout['status'] ?? null;
    return is_string($status) ? $status : null;
}

/** Webhook-Signatur pruefen (HMAC-SHA256 mit dem Secret Key). */
function chargilySignaturGueltig(string $roheDaten, string $signatur): bool
{
    if ($signatur === '' || chargilySecret() === '') {
        return false;
    }
    $erwartet = hash_hmac('sha256', $roheDaten, chargilySecret());
    return hash_equals($erwartet, $signatur);
}
