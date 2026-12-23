<?php
declare(strict_types=1);

/**
 * Bezahlschranke (Paywall) fuer Deutsch Bac – wie bei Udemy:
 *
 *   - Das 1. Video jeder Lektion / Einheit ist GRATIS (Vorschau).
 *   - Alle weiteren Videos (Nr. 2, 3, 4 ...) sieht nur, wer den Kurs
 *     gekauft hat: 'bac', '2as' oder 'bundle' (beides).
 *   - Admins (ADMIN_EMAILS in .env) sehen immer alles.
 *
 * Ein Kauf steht in der Tabelle `kaeufe` (wird von dieser Datei bei
 * Bedarf selbst angelegt, siehe auch database/paywall.sql):
 *   status = 'bezahlt'  +  (laeuft_bis IS NULL ODER laeuft_bis > NOW())
 *
 * Ablauf fuer den Schueler:
 *   1. kaufen.php oeffnen, Kurs waehlen, per CCP / BaridiMob zahlen,
 *      Ueberweisungs-Referenz eintragen  ->  Kauf mit status 'offen'
 *   2. Admin prueft den Zahlungseingang und schaltet in
 *      admin-kaeufe.php frei  ->  status 'bezahlt'
 *
 * PREISE: hier unten anpassen (Betraege in DZD) oder in .env setzen:
 *   KURS_PREIS_BAC=8000
 *   KURS_PREIS_2AS=6000
 *   KURS_PREIS_BUNDLE=12000
 * ZAHLUNGS-INFOS fuer kaufen.php in .env setzen:
 *   ZAHLUNG_CCP=...          (z. B. CCP-Nummer / RIP)
 *   ZAHLUNG_BARIDIMOB=...    (z. B. RIP BaridiMob)
 *   ZAHLUNG_NAME=...         (Name des Empfaengers)
 */

if (!function_exists('db')) {
    require_once __DIR__ . '/database.php';
}

/** @return array<string, array{titel:string, preis:int}> */
function kursKatalog(): array
{
    $preis = static function (string $envKey, int $standard): int {
        $wert = (int) (db_env($envKey, (string) $standard) ?? $standard);
        return $wert > 0 ? $wert : $standard;
    };
    return [
        'bac'    => ['titel' => 'Deutsch BAC komplett (3AS)', 'preis' => $preis('KURS_PREIS_BAC', 8000)],
        '2as'    => ['titel' => 'Deutsch 2AS komplett (Gymnasium)', 'preis' => $preis('KURS_PREIS_2AS', 6000)],
        'bundle' => ['titel' => 'Bundle: BAC + 2AS', 'preis' => $preis('KURS_PREIS_BUNDLE', 12000)],
    ];
}

function kursIstGueltig(string $kurs): bool
{
    return isset(kursKatalog()[$kurs]);
}

/** Legt die Tabelle `kaeufe` an, falls sie fehlt. false = nicht moeglich. */
function kaeufeTabelleBereit(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS kaeufe (
                id          INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                user_id     INT UNSIGNED NOT NULL,
                kurs        ENUM('bac','2as','bundle') NOT NULL,
                betrag_dzd  INT NOT NULL DEFAULT 0,
                zahlart     VARCHAR(30) NOT NULL DEFAULT 'manuell',
                referenz    VARCHAR(120) NULL,
                externe_id  VARCHAR(80) NULL,
                status      ENUM('offen','bezahlt','abgelehnt','storniert') NOT NULL DEFAULT 'offen',
                bezahlt_am  DATETIME NULL,
                laeuft_bis  DATETIME NULL,
                created_at  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                KEY idx_kaeufe_user (user_id, status),
                KEY idx_kaeufe_status (status, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
        try { $pdo->exec("ALTER TABLE kaeufe ADD COLUMN externe_id VARCHAR(80) NULL"); } catch (Throwable $ign) {}
        try { $pdo->exec("ALTER TABLE kaeufe ADD COLUMN beleg VARCHAR(190) NULL"); } catch (Throwable $ign) {}
        return $bereit = true;
    } catch (Throwable $e) {
        // Anlegen fehlgeschlagen – vielleicht existiert die Tabelle schon
        // (z. B. per database/paywall.sql angelegt): dann einfach nutzen.
        try {
            $pdo->query('SELECT 1 FROM kaeufe LIMIT 1');
            return $bereit = true;
        } catch (Throwable $e2) {
            error_log('zugang.php: Tabelle kaeufe nicht verfuegbar: ' . $e->getMessage());
            return $bereit = false;
        }
    }
}

/** Ist diese E-Mail eine Admin-Adresse? (gleiche Quelle wie admin-lib.php: ADMIN_EMAILS in .env) */
function zugangIstAdmin(?array $user): bool
{
    if ($user === null || empty($user['email'])) {
        return false;
    }
    $roh   = (string) db_env('ADMIN_EMAILS', '');
    $teile = preg_split('/[\s,;]+/', $roh);
    $mail  = mb_strtolower(trim((string) $user['email']), 'UTF-8');
    foreach (is_array($teile) ? $teile : [] as $teil) {
        if ($teil !== '' && mb_strtolower(trim($teil), 'UTF-8') === $mail) {
            return true;
        }
    }
    return false;
}

/**
 * Hat der Nutzer einen aktiven (bezahlten, nicht abgelaufenen) Kauf
 * fuer diesen Kurs? 'bundle' schaltet beide Kurse frei.
 */
function hatAktivenKauf(?array $user, string $kurs): bool
{
    if ($user === null || empty($user['id']) || !kursIstGueltig($kurs)) {
        return false;
    }
    if (zugangIstAdmin($user)) {
        return true;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return false;
        }
        $st = $pdo->prepare(
            "SELECT COUNT(*) FROM kaeufe
             WHERE user_id = :uid
               AND status = 'bezahlt'
               AND (kurs = :kurs OR kurs = 'bundle')
               AND (laeuft_bis IS NULL OR laeuft_bis > :jetzt)"
        );
        $st->execute(['uid' => (int) $user['id'], 'kurs' => $kurs, 'jetzt' => date('Y-m-d H:i:s')]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('zugang.php: Kauf-Pruefung fehlgeschlagen: ' . $e->getMessage());
        return false;
    }
}

/**
 * DIE zentrale Regel der Bezahlschranke:
 * Video Nr. 1 = gratis fuer jeden Eingeloggten, ab Nr. 2 nur mit Kauf.
 */
function darfVideoSehen(?array $user, string $kurs, int $videoNr): bool
{
    if ($videoNr <= 1) {
        return true; // Gratis-Vorschau
    }
    return hatAktivenKauf($user, $kurs);
}

/** @return list<array<string,mixed>> alle Kaeufe eines Nutzers, neueste zuerst */
function kaeufeFuerNutzer(int $userId): array
{
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return [];
        }
        $st = $pdo->prepare('SELECT * FROM kaeufe WHERE user_id = :uid ORDER BY created_at DESC, id DESC');
        $st->execute(['uid' => $userId]);
        return $st->fetchAll() ?: [];
    } catch (Throwable $e) {
        error_log('zugang.php: kaeufeFuerNutzer: ' . $e->getMessage());
        return [];
    }
}

/** Schueler stellt eine Kauf-Anfrage (nach Ueberweisung), status 'offen'. */
function kaufAnfrageStellen(int $userId, string $kurs, string $zahlart, string $referenz, ?string $beleg = null): bool
{
    if (!kursIstGueltig($kurs)) {
        return false;
    }
    $zahlart  = in_array($zahlart, ['ccp', 'baridimob', 'chargily', 'manuell'], true) ? $zahlart : 'manuell';
    $referenz = mb_substr(trim($referenz), 0, 120, 'UTF-8');
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return false;
        }
        // Keine doppelte offene Anfrage fuer denselben Kurs.
        $st = $pdo->prepare("SELECT COUNT(*) FROM kaeufe WHERE user_id = :uid AND kurs = :kurs AND status = 'offen'");
        $st->execute(['uid' => $userId, 'kurs' => $kurs]);
        if ((int) $st->fetchColumn() > 0) {
            return true;
        }
        $st = $pdo->prepare(
            "INSERT INTO kaeufe (user_id, kurs, betrag_dzd, zahlart, referenz, beleg, status)
             VALUES (:uid, :kurs, :betrag, :zahlart, :referenz, :beleg, 'offen')"
        );
        $st->execute([
            'uid'      => $userId,
            'kurs'     => $kurs,
            'betrag'   => kursKatalog()[$kurs]['preis'],
            'zahlart'  => $zahlart,
            'referenz' => $referenz !== '' ? $referenz : null,
            'beleg'    => $beleg,
        ]);
        return true;
    } catch (Throwable $e) {
        error_log('zugang.php: kaufAnfrageStellen: ' . $e->getMessage());
        return false;
    }
}

/**
 * Admin schaltet einen Kurs frei: setzt eine offene Anfrage auf 'bezahlt'
 * oder legt direkt einen bezahlten Kauf an. Standard-Laufzeit: 365 Tage.
 */
function kaufFreischalten(int $userId, string $kurs, int $laufzeitTage = 365, string $zahlart = 'manuell', string $referenz = ''): bool
{
    if (!kursIstGueltig($kurs) || $userId < 1) {
        return false;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return false;
        }
        $bis = $laufzeitTage > 0
            ? date('Y-m-d H:i:s', time() + $laufzeitTage * 86400)
            : null;
        $st = $pdo->prepare(
            "SELECT id FROM kaeufe WHERE user_id = :uid AND kurs = :kurs AND status = 'offen'
             ORDER BY created_at ASC LIMIT 1"
        );
        $st->execute(['uid' => $userId, 'kurs' => $kurs]);
        $offenId = $st->fetchColumn();
        if ($offenId !== false) {
            $up = $pdo->prepare(
                "UPDATE kaeufe SET status = 'bezahlt', bezahlt_am = NOW(), laeuft_bis = :bis WHERE id = :id"
            );
            $up->execute(['bis' => $bis, 'id' => (int) $offenId]);
        } else {
            $ins = $pdo->prepare(
                "INSERT INTO kaeufe (user_id, kurs, betrag_dzd, zahlart, referenz, status, bezahlt_am, laeuft_bis)
                 VALUES (:uid, :kurs, :betrag, :zahlart, :referenz, 'bezahlt', NOW(), :bis)"
            );
            $ins->execute([
                'uid'      => $userId,
                'kurs'     => $kurs,
                'betrag'   => kursKatalog()[$kurs]['preis'],
                'zahlart'  => $zahlart,
                'referenz' => trim($referenz) !== '' ? mb_substr(trim($referenz), 0, 120, 'UTF-8') : null,
                'bis'      => $bis,
            ]);
        }
        return true;
    } catch (Throwable $e) {
        error_log('zugang.php: kaufFreischalten: ' . $e->getMessage());
        return false;
    }
}

/** Admin: Kauf ablehnen (offene Anfrage) oder entziehen (bezahlten Kauf stornieren). */
function kaufSetzeStatus(int $kaufId, string $status): bool
{
    if (!in_array($status, ['abgelehnt', 'storniert'], true) || $kaufId < 1) {
        return false;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return false;
        }
        $st = $pdo->prepare('UPDATE kaeufe SET status = :status WHERE id = :id');
        $st->execute(['status' => $status, 'id' => $kaufId]);
        return $st->rowCount() > 0;
    } catch (Throwable $e) {
        error_log('zugang.php: kaufSetzeStatus: ' . $e->getMessage());
        return false;
    }
}

/**
 * Komplette Sperr-Box fuer eine ganze Lektionsseite (wenn der Schueler
 * den Kurs nicht gekauft hat): Erklaerung, Preis und Kauf-Button.
 * Enthaelt KEINE Kursinhalte und KEINE Video-URL.
 */
/**
 * Video-Wasserzeichen: Name + E-Mail des eingeloggten Schuelers als
 * halbtransparentes Zeichen UEBER dem Player (nicht entfernbar, ohne
 * die Steuerung zu blockieren). Ein kleines Script laedt die Position
 * alle 7 Sekunden in eine andere Ecke - so kann man es nicht einfach
 * mit einem Sticker/Logo abdecken. Wer ein Video aufnimmt und teilt,
 * zeigt damit, wessen Konto es war.
 */
function videoWasserzeichenHtml(?array $user): string
{
    if ($user === null) {
        return '';
    }
    $name  = trim((string) ($user['name'] ?? ''));
    $email = trim((string) ($user['email'] ?? ''));
    $text  = trim($name . ($email !== '' ? ' · ' . $email : ''));
    if ($text === '') {
        return '';
    }
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

    static $scriptDrin = false;
    $script = '';
    if (!$scriptDrin) {
        $scriptDrin = true;
        $script = '<script>(function(){var pos=[{top:"10px",left:"12px",right:"auto",bottom:"auto"},{top:"10px",right:"12px",left:"auto",bottom:"auto"},{bottom:"36px",right:"12px",top:"auto",left:"auto"},{bottom:"36px",left:"12px",top:"auto",right:"auto"}],i=0;setInterval(function(){i=(i+1)%pos.length;var p=pos[i];document.querySelectorAll(".wm-badge").forEach(function(b){b.style.top=p.top;b.style.left=p.left;b.style.right=p.right;b.style.bottom=p.bottom;});},7000);})();</script>';
    }
    return '<span class="wm-badge" aria-hidden="true">' . $h($text) . '</span>' . $script;
}

function paywallBoxHtml(string $kurs): string
{
    $katalog = kursKatalog();
    $titel   = $katalog[$kurs]['titel'] ?? $kurs;
    $preis   = number_format((int) ($katalog[$kurs]['preis'] ?? 0), 0, ',', ' ');
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    return '<div style="border:1.5px dashed #D8D9D2;border-radius:14px;padding:26px 22px;text-align:center;background:#fff;margin:22px 0;line-height:1.65;">'
        . '<div style="font-size:30px;" aria-hidden="true">&#128274;</div>'
        . '<p style="font-size:17px;"><strong>Der Rest dieser Lektion ist im Kurs enthalten.</strong></p>'
        . '<p>Oben siehst du das <strong>erste Video gratis</strong>. Alle weiteren Videos, alle Erklaerungen und Uebungen von <strong>' . $h($titel) . '</strong> werden nach dem Kauf freigeschaltet (' . $h($preis) . ' DZD, 12 Monate).</p>'
        . '<p><a href="kaufen.php?kurs=' . urlencode($kurs) . '" style="display:inline-block;background:#1E3A5F;color:#fff;font-weight:600;padding:11px 22px;border-radius:8px;text-decoration:none;">Kurs kaufen / freischalten</a></p>'
        . '<p dir="rtl" style="color:#4B5563;">&#1575;&#1604;&#1601;&#1610;&#1583;&#1610;&#1608; &#1575;&#1604;&#1571;&#1608;&#1604; &#1605;&#1580;&#1575;&#1606;&#1610;. &#1576;&#1575;&#1602;&#1610; &#1575;&#1604;&#1583;&#1585;&#1587; &#1610;&#1615;&#1601;&#1578;&#1581; &#1576;&#1593;&#1583; &#1575;&#1604;&#1588;&#1585;&#1575;&#1569;.</p>'
        . '</div>';
}

/**
 * HTML der Sperr-Karte. WICHTIG: Hier wird KEINE Video-URL ausgegeben –
 * die gesperrte Quelle kommt gar nicht erst ins HTML des Schuelers.
 */
function paywallKarteHtml(string $kurs, string $label): string
{
    $katalog = kursKatalog();
    $titel   = $katalog[$kurs]['titel'] ?? $kurs;
    $preis   = number_format((int) ($katalog[$kurs]['preis'] ?? 0), 0, ',', ' ');
    $h = static fn (string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
    return '<div class="video-thumb" aria-hidden="true"><span class="play-icon">&#128274;</span></div>'
        . '<div class="video-title-placeholder">'
        . $h($label) . ' ist Teil von <strong>' . $h($titel) . '</strong> (' . $h($preis) . ' DZD). '
        . 'Das erste Video jeder Lektion ist gratis – alle weiteren Videos werden nach dem Kauf freigeschaltet. '
        . '<a href="kaufen.php?kurs=' . urlencode($kurs) . '"><strong>Kurs kaufen / freischalten &rarr;</strong></a>'
        . ' <span dir="rtl">&#1607;&#1584;&#1575; &#1575;&#1604;&#1601;&#1610;&#1583;&#1610;&#1608; &#1605;&#1583;&#1601;&#1608;&#1593;. &#1575;&#1604;&#1601;&#1610;&#1583;&#1610;&#1608; &#1575;&#1604;&#1571;&#1608;&#1604; &#1605;&#1580;&#1575;&#1606;&#1610;.</span>'
        . '</div>';
}

/* =====================================================================
 * Online-Zahlung (Chargily, CIB / EDAHABIA): automatische Freischaltung
 * ===================================================================== */

/** Ist die Online-Zahlung aktiv? (Schluessel in .env: CHARGILY_SECRET_KEY) */
function chargilyAktiv(): bool
{
    return trim((string) (db_env('CHARGILY_SECRET_KEY', '') ?? '')) !== '';
}

/** Kauf per ID als bezahlt markieren (bezahlt_am + Laufzeit 365 Tage). */
function kaufAlsBezahltSetzen(int $kaufId): bool
{
    if ($kaufId < 1) {
        return false;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return false;
        }
        $bis = date('Y-m-d H:i:s', time() + 365 * 86400);
        $st = $pdo->prepare(
            "UPDATE kaeufe SET status = 'bezahlt', bezahlt_am = :jetzt, laeuft_bis = :bis
             WHERE id = :id AND status = 'offen'"
        );
        $st->execute(['jetzt' => date('Y-m-d H:i:s'), 'bis' => $bis, 'id' => $kaufId]);
        return true; // auch ok, wenn schon bezahlt (Webhook + Erfolgsseite koennen doppelt kommen)
    } catch (Throwable $e) {
        error_log('zugang.php: kaufAlsBezahltSetzen: ' . $e->getMessage());
        return false;
    }
}

/** Offenen Kauf zu einer externen Zahlungs-ID (Chargily-Checkout) finden. */
function kaufNachExterneId(string $externeId): ?array
{
    if ($externeId === '') {
        return null;
    }
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM kaeufe WHERE externe_id = :eid ORDER BY id DESC LIMIT 1');
        $st->execute(['eid' => $externeId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row === false ? null : $row;
    } catch (Throwable $e) {
        error_log('zugang.php: kaufNachExterneId: ' . $e->getMessage());
        return null;
    }
}


/** Anzahl offener Kauf-Anfragen (für das rote Abzeichen im Admin-Bereich). */
function offeneKaufAnfragen(): int
{
    try {
        $pdo = db();
        if (!kaeufeTabelleBereit($pdo)) {
            return 0;
        }
        return (int) $pdo->query("SELECT COUNT(*) FROM kaeufe WHERE status = 'offen'")->fetchColumn();
    } catch (Throwable $e) {
        return 0;
    }
}

/**
 * E-Mail an alle Admin-Adressen (ADMIN_EMAILS in .env), sobald ein Schüler
 * einen Zahlungsbeleg hochgeladen hat. Auf dem lokalen XAMPP-Rechner kann
 * mail() meist nichts senden – online beim Hoster funktioniert es.
 * Das rote Abzeichen in Kopfzeile/Admin funktioniert immer.
 */
function adminBenachrichtigungNeuerBeleg(array $schueler, string $kurs, string $zahlart, string $referenz): void
{
    $roh   = (string) db_env('ADMIN_EMAILS', '');
    $teile = preg_split('/[\s,;]+/', $roh);
    $empfaenger = [];
    foreach (is_array($teile) ? $teile : [] as $teil) {
        $teil = trim($teil);
        if ($teil !== '' && filter_var($teil, FILTER_VALIDATE_EMAIL)) {
            $empfaenger[] = $teil;
        }
    }
    if ($empfaenger === []) {
        return;
    }
    $katalog = kursKatalog();
    $titel   = $katalog[$kurs]['titel'] ?? $kurs;
    $betrag  = number_format((int) ($katalog[$kurs]['preis'] ?? 0), 0, ',', ' ');
    $host    = (string) ($_SERVER['HTTP_HOST'] ?? 'deutsch-bac');
    $betreff = 'Neuer Zahlungsbeleg: ' . (string) ($schueler['name'] ?? 'Schüler') . ' – ' . $titel;
    $text    = "Ein Schüler hat einen Zahlungsbeleg (Reçu) hochgeladen.\n\n"
        . 'Name: ' . (string) ($schueler['name'] ?? '') . "\n"
        . 'E-Mail: ' . (string) ($schueler['email'] ?? '') . "\n"
        . 'Kurs: ' . $titel . ' (' . $betrag . " DZD)\n"
        . 'Zahlart: ' . $zahlart . "\n"
        . 'Referenz: ' . ($referenz !== '' ? $referenz : '–') . "\n\n"
        . 'Beleg ansehen und freischalten oder ablehnen: https://' . $host . "/admin-kaeufe.php\n";
    $kopf = 'From: Deutsch Bac <noreply@' . preg_replace('/[^a-z0-9.\-]/i', '', $host) . ">\r\n"
        . "Content-Type: text/plain; charset=UTF-8\r\n";
    foreach ($empfaenger as $mail) {
        @mail($mail, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $text, $kopf);
    }
}
