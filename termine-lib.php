<?php
declare(strict_types=1);

/**
 * Termine – gemeinsame Funktionen für admin-termine.php (verwalten) und termine.php (buchen).
 *
 * Tabelle: termine (siehe database/termine.sql). Status: frei | gebucht | abgesagt.
 * Zeiten sind DATETIME ohne Zeitzone und gelten als Serverzeit. "Jetzt" kommt immer aus der
 * Datenbank (NOW()), damit Vergleiche zu den gespeicherten Zeiten stimmen.
 *
 * Buchen und Stornieren sind jeweils EIN atomares UPDATE mit Bedingung – zwei Schüler können
 * dieselbe Zeit nie gleichzeitig bekommen.
 */

const TERMIN_ABSAGE_STUNDEN = 24;   // Schüler dürfen bis so viele Stunden vorher selbst absagen
const TERMIN_MAX_AKTIV      = 2;    // so viele kommende gebuchte Termine pro Schüler
const TERMIN_MAX_SERIE      = 12;   // höchstens so viele Wochen pro Serie
const TERMIN_DAUERN         = [15, 30, 45, 60, 90];
const TERMIN_WOCHENTAGE     = ['', 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

function terminHtml(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------ Sitzung: CSRF + Meldungen */

function terminSession(): void
{
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

function terminCsrfToken(): string
{
    terminSession();
    if (empty($_SESSION['termin_csrf']) || !is_string($_SESSION['termin_csrf'])) {
        $_SESSION['termin_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['termin_csrf'];
}

function terminCsrfFeld(): string
{
    return '<input type="hidden" name="csrf" value="' . terminHtml(terminCsrfToken()) . '">';
}

function terminCsrfOk(): bool
{
    terminSession();
    $gesendet = $_POST['csrf'] ?? null;
    $erwartet = $_SESSION['termin_csrf'] ?? null;
    return is_string($gesendet) && is_string($erwartet) && $erwartet !== '' && hash_equals($erwartet, $gesendet);
}

function terminFlashSetzen(string $art, string $text): void
{
    terminSession();
    $_SESSION['termin_flash'] = ['art' => $art, 'text' => $text];
}

/** @return array{art:string, text:string}|null */
function terminFlashHolen(): ?array
{
    terminSession();
    $flash = $_SESSION['termin_flash'] ?? null;
    unset($_SESSION['termin_flash']);
    return is_array($flash) && isset($flash['art'], $flash['text']) ? $flash : null;
}

/* ------------------------------------------------------------------ Grundlagen */

function terminTabelleDa(PDO $pdo): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = :t'
        );
        $stmt->execute(['t' => 'termine']);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

function terminJetzt(PDO $pdo): DateTimeImmutable
{
    return new DateTimeImmutable((string) $pdo->query('SELECT NOW()')->fetchColumn());
}

/** users.id des angemeldeten Nutzers (aus currentUser(), sonst über die E-Mail). */
function terminUserId(PDO $pdo, array $user): int
{
    foreach (['id', 'user_id'] as $key) {
        if (isset($user[$key]) && is_numeric($user[$key]) && (int) $user[$key] > 0) {
            return (int) $user[$key];
        }
    }
    $mail = (string) ($user['email'] ?? '');
    if ($mail === '') {
        return 0;
    }
    $stmt = $pdo->prepare('SELECT id FROM users WHERE email = :e LIMIT 1');
    $stmt->execute(['e' => $mail]);
    return (int) $stmt->fetchColumn();
}

function terminTagLabel(string $datum): string
{
    try {
        $d = new DateTimeImmutable($datum);
        return TERMIN_WOCHENTAGE[(int) $d->format('N')] . ', ' . $d->format('d.m.Y');
    } catch (Throwable $e) {
        return $datum;
    }
}

/** "18:00–18:30" */
function terminZeitSpanne(string $startAt, int $dauerMin): string
{
    try {
        $start = new DateTimeImmutable($startAt);
        return $start->format('H:i') . '–' . $start->modify('+' . $dauerMin . ' minutes')->format('H:i');
    } catch (Throwable $e) {
        return $startAt;
    }
}

function terminText(array $post, string $name): string
{
    $wert = $post[$name] ?? null;
    return is_string($wert) ? trim($wert) : '';
}

/** @return array{ok:bool, text:string} */
function terminErgebnis(bool $ok, string $text): array
{
    return ['ok' => $ok, 'text' => $text];
}

/* ------------------------------------------------------------------ Admin */

/**
 * @return array{frei:int, gebucht:int, heute:int, abgesagt:int}
 */
function terminAdminZahlen(PDO $pdo): array
{
    $row = $pdo->query(
        "SELECT
            COALESCE(SUM(status = 'frei'     AND start_at >= NOW()), 0) AS frei,
            COALESCE(SUM(status = 'gebucht'  AND start_at >= NOW()), 0) AS gebucht,
            COALESCE(SUM(status = 'gebucht'  AND DATE(start_at) = CURDATE()), 0) AS heute,
            COALESCE(SUM(status = 'abgesagt' AND start_at >= NOW()), 0) AS abgesagt
         FROM termine"
    )->fetch() ?: [];
    return [
        'frei'     => (int) ($row['frei'] ?? 0),
        'gebucht'  => (int) ($row['gebucht'] ?? 0),
        'heute'    => (int) ($row['heute'] ?? 0),
        'abgesagt' => (int) ($row['abgesagt'] ?? 0),
    ];
}

/**
 * Termine für die Admin-Liste. $ansicht: kommend | gebucht | frei | vergangen
 *
 * @return list<array<string, mixed>>
 */
function terminAdminListe(PDO $pdo, string $ansicht, int $limit = 200): array
{
    $bedingung = match ($ansicht) {
        'gebucht'   => "t.start_at >= NOW() AND t.status = 'gebucht'",
        'frei'      => "t.start_at >= NOW() AND t.status = 'frei'",
        'vergangen' => 't.start_at < NOW()',
        default     => 't.start_at >= NOW()',
    };
    $richtung = $ansicht === 'vergangen' ? 'DESC' : 'ASC';

    $stmt = $pdo->query(
        'SELECT t.id, t.start_at, t.dauer_min, t.notiz, t.status, t.user_id, t.gebucht_at,
                u.name AS schueler, u.email AS schueler_email
         FROM termine t
         LEFT JOIN users u ON u.id = t.user_id
         WHERE ' . $bedingung . '
         ORDER BY t.start_at ' . $richtung . ', t.id ' . $richtung . '
         LIMIT ' . (int) $limit
    );
    return $stmt->fetchAll();
}

/**
 * Legt eine freie Zeit an – oder eine wöchentliche Serie. Überschneidungen werden übersprungen.
 *
 * @param array<string, mixed> $post
 * @return array{ok:bool, text:string}
 */
/**
 * Alle Startzeiten für das Anlegen in einem Rutsch (Gustavo, 2026-12-10):
 * von $zeit bis $zeitBis (leer = nur eine Zeit) in Schritten von Dauer + Pause,
 * an den gewählten Wochentagen (1=Mo … 7=So, leer = nur $datum),
 * wiederholt über $wochen Wochen ab der Woche von $datum.
 *
 * @param list<int> $tage
 * @return list<DateTimeImmutable>
 */
/** Uhrzeiten an einem Tag: eine, oder von-bis in Schritten von Dauer + Pause. @return list<string> */
function terminUhrzeiten(string $zeit, string $zeitBis, int $dauer, int $pause): array
{
    if ($zeitBis === '' || $zeitBis <= $zeit) {
        return [$zeit];
    }
    $out    = [];
    $cursor = DateTimeImmutable::createFromFormat('!H:i', $zeit);
    $grenze = DateTimeImmutable::createFromFormat('!H:i', $zeitBis);
    if ($cursor === false || $grenze === false) {
        return [$zeit];
    }
    while ($cursor->modify('+' . $dauer . ' minutes') <= $grenze) {
        $out[]  = $cursor->format('H:i');
        $cursor = $cursor->modify('+' . ($dauer + $pause) . ' minutes');
    }
    return $out === [] ? [$zeit] : $out;
}

/**
 * Slots aus im Kalender angeklickten Tagen (Gustavo, 2026-12-10):
 * jeder gewählte Tag × Uhrzeiten, optional über mehrere Wochen wiederholt.
 *
 * @param list<string> $daten Y-m-d
 * @return list<DateTimeImmutable>
 */
function terminSlotsAusDaten(array $daten, string $zeit, string $zeitBis, int $dauer, int $pause, int $wochen): array
{
    $uhrzeiten = terminUhrzeiten($zeit, $zeitBis, $dauer, $pause);
    $slots = [];
    for ($w = 0; $w < max(1, $wochen); $w++) {
        foreach ($daten as $d) {
            foreach ($uhrzeiten as $u) {
                $s = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $d . ' ' . $u);
                if ($s !== false) {
                    $slots[] = $s->modify('+' . $w . ' weeks');
                }
            }
        }
    }
    usort($slots, static fn ($a, $b) => $a <=> $b);
    return $slots;
}

function terminSlotsErzeugen(string $datum, string $zeit, string $zeitBis, int $dauer, int $pause, array $tage, int $wochen): array
{
    $erster = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $datum . ' ' . $zeit);
    if ($erster === false) {
        return [];
    }
    $uhrzeiten = terminUhrzeiten($zeit, $zeitBis, $dauer, $pause);
    // Tage: gewählte Wochentage ab Montag der Startwoche, sonst nur das Datum
    $daten = [$datum];
    $tage = array_values(array_unique(array_filter($tage, static fn ($d) => $d >= 1 && $d <= 7)));
    if ($tage !== []) {
        sort($tage);
        $montag = $erster->modify('-' . ((int) $erster->format('N') - 1) . ' days');
        $daten = [];
        foreach ($tage as $tag) {
            $daten[] = $montag->modify('+' . ($tag - 1) . ' days')->format('Y-m-d');
        }
    }
    $slots = [];
    for ($w = 0; $w < max(1, $wochen); $w++) {
        foreach ($daten as $d) {
            foreach ($uhrzeiten as $u) {
                $s = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $d . ' ' . $u);
                if ($s !== false) {
                    $slots[] = $s->modify('+' . $w . ' weeks');
                }
            }
        }
    }
    usort($slots, static fn ($a, $b) => $a <=> $b);
    return $slots;
}

function terminAnlegen(PDO $pdo, array $post): array
{
    $datum = terminText($post, 'datum');
    $zeit  = terminText($post, 'zeit');
    $dauer = (int) terminText($post, 'dauer');
    $notiz = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', terminText($post, 'notiz')) ?? '';
    $notiz = mb_substr(trim($notiz), 0, 255, 'UTF-8');

    $woechentlich = terminText($post, 'wiederholen') === 'woechentlich';
    $anzahl       = $woechentlich ? max(2, min(TERMIN_MAX_SERIE, (int) terminText($post, 'anzahl'))) : 1;
    $zeitBis      = terminText($post, 'zeit_bis');
    $pause        = in_array((int) terminText($post, 'pause'), [0, 5, 10, 15, 30], true) ? (int) terminText($post, 'pause') : 0;
    $tage         = [];
    if (is_array($post['tage'] ?? null)) {
        foreach ($post['tage'] as $tag) {
            $tage[] = (int) $tag;
        }
    }

    $daten = [];
    if (is_array($post['daten'] ?? null)) {
        foreach ($post['daten'] as $d) {
            if (is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1) {
                $daten[] = $d;
            }
        }
        $daten = array_values(array_unique($daten));
    }
    if ($daten === [] && $datum === '') {
        return terminErgebnis(false, 'Bitte mindestens einen Tag im Kalender anklicken.');
    }
    if ($daten !== []) {
        $datum = $daten[0];
    }
    $start = DateTimeImmutable::createFromFormat('!Y-m-d H:i', $datum . ' ' . $zeit);
    if ($start === false || $start->format('Y-m-d H:i') !== $datum . ' ' . $zeit) {
        return terminErgebnis(false, 'Bitte Datum und Uhrzeit prüfen.');
    }
    if (!in_array($dauer, TERMIN_DAUERN, true)) {
        return terminErgebnis(false, 'Bitte eine gültige Dauer wählen.');
    }
    if ($zeitBis !== '' && $zeitBis <= $zeit) {
        return terminErgebnis(false, 'Die Bis-Uhrzeit muss nach der Start-Uhrzeit liegen.');
    }

    $slots = $daten !== []
        ? terminSlotsAusDaten($daten, $zeit, $zeitBis, $dauer, $pause, $anzahl)
        : terminSlotsErzeugen($datum, $zeit, $zeitBis, $dauer, $pause, $tage, $anzahl);
    if (count($slots) > 400) {
        return terminErgebnis(false, 'Das wären ' . count($slots) . ' Zeiten auf einmal – bitte weniger Wochen oder Tage wählen (höchstens 400).');
    }
    $jetzt = terminJetzt($pdo);
    $slots = array_values(array_filter($slots, static fn ($s) => $s > $jetzt));
    if ($slots === []) {
        return terminErgebnis(false, 'Diese Zeit liegt in der Vergangenheit.');
    }

    $serie = count($slots) > 1 ? bin2hex(random_bytes(8)) : null;

    $pruefen = $pdo->prepare(
        "SELECT COUNT(*) FROM termine t
         WHERE t.status <> 'abgesagt'
           AND t.start_at < :ende
           AND DATE_ADD(t.start_at, INTERVAL t.dauer_min MINUTE) > :start"
    );
    $einfuegen = $pdo->prepare(
        "INSERT INTO termine (start_at, dauer_min, notiz, status, serie)
         VALUES (:start, :dauer, :notiz, 'frei', :serie)"
    );

    $neu = 0;
    $uebersprungen = 0;
    $pdo->beginTransaction();
    try {
        foreach ($slots as $s) {
            $ende = $s->modify('+' . $dauer . ' minutes');
            $pruefen->execute([':ende' => $ende->format('Y-m-d H:i:s'), ':start' => $s->format('Y-m-d H:i:s')]);
            if ((int) $pruefen->fetchColumn() > 0) {
                $uebersprungen++;
                continue;
            }
            $einfuegen->execute([
                ':start' => $s->format('Y-m-d H:i:s'),
                ':dauer' => $dauer,
                ':notiz' => $notiz,
                ':serie' => $serie,
            ]);
            $neu++;
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    if ($neu === 0) {
        return terminErgebnis(false, 'Nichts angelegt: Zu dieser Zeit gibt es schon einen Termin.');
    }
    $text = $neu . ($neu === 1 ? ' freie Zeit angelegt.' : ' freie Zeiten angelegt.');
    if ($uebersprungen > 0) {
        $text .= ' ' . $uebersprungen . ' übersprungen (Überschneidung mit einem vorhandenen Termin).';
    }
    return terminErgebnis(true, $text);
}

/** Admin: Termin absagen (bleibt sichtbar, Schüler sieht "abgesagt") oder löschen. */
function terminAdminAktion(PDO $pdo, string $aktion, int $id): array
{
    if ($id <= 0) {
        return terminErgebnis(false, 'Termin nicht gefunden.');
    }
    if ($aktion === 'absagen') {
        $stmt = $pdo->prepare("UPDATE termine SET status = 'abgesagt' WHERE id = :id AND status IN ('frei', 'gebucht') AND start_at >= NOW()");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1
            ? terminErgebnis(true, 'Termin abgesagt.')
            : terminErgebnis(false, 'Dieser Termin kann nicht mehr abgesagt werden.');
    }
    if ($aktion === 'loeschen') {
        // Ein kommender gebuchter Termin muss erst abgesagt werden – der Schüler soll es erfahren.
        $stmt = $pdo->prepare("DELETE FROM termine WHERE id = :id AND (status <> 'gebucht' OR start_at < NOW())");
        $stmt->execute([':id' => $id]);
        return $stmt->rowCount() === 1
            ? terminErgebnis(true, 'Termin gelöscht.')
            : terminErgebnis(false, 'Ein gebuchter Termin muss erst abgesagt werden.');
    }
    return terminErgebnis(false, 'Unbekannte Aktion.');
}

/* ------------------------------------------------------------------ Schüler */

/**
 * Freie Zeiten der nächsten Tage.
 *
 * @return list<array<string, mixed>>
 */
function terminFreieZeiten(PDO $pdo, int $tage = 30): array
{
    $stmt = $pdo->query(
        "SELECT id, start_at, dauer_min, notiz
         FROM termine
         WHERE status = 'frei' AND start_at > NOW() AND start_at <= (NOW() + INTERVAL " . (int) $tage . ' DAY)
         ORDER BY start_at ASC, id ASC
         LIMIT 300'
    );
    return $stmt->fetchAll();
}

/**
 * Kommende Termine eines Schülers (gebucht, und vom Admin abgesagte, damit er es sieht).
 *
 * @return list<array<string, mixed>>
 */
function terminMeine(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        "SELECT id, start_at, dauer_min, notiz, status
         FROM termine
         WHERE user_id = :u AND status IN ('gebucht', 'abgesagt') AND start_at >= NOW()
         ORDER BY start_at ASC, id ASC"
    );
    $stmt->execute([':u' => $userId]);
    return $stmt->fetchAll();
}

/** @return array{ok:bool, text:string} */
function terminBuchen(PDO $pdo, int $userId, int $id): array
{
    if ($userId <= 0 || $id <= 0) {
        return terminErgebnis(false, 'Termin nicht gefunden.');
    }

    $stmt = $pdo->prepare("SELECT COUNT(*) FROM termine WHERE user_id = :u AND status = 'gebucht' AND start_at >= NOW()");
    $stmt->execute([':u' => $userId]);
    if ((int) $stmt->fetchColumn() >= TERMIN_MAX_AKTIV) {
        return terminErgebnis(false, 'Du hast schon ' . TERMIN_MAX_AKTIV . ' kommende Termine. Sage zuerst einen ab, um einen neuen zu buchen.');
    }

    // Ein einziges UPDATE mit Bedingung: Wer zuerst kommt, bekommt die Zeit.
    $stmt = $pdo->prepare(
        "UPDATE termine
         SET status = 'gebucht', user_id = :u, gebucht_at = NOW()
         WHERE id = :id AND status = 'frei' AND start_at > NOW()"
    );
    $stmt->execute([':u' => $userId, ':id' => $id]);

    return $stmt->rowCount() === 1
        ? terminErgebnis(true, 'Dein Termin ist gebucht.')
        : terminErgebnis(false, 'Diese Zeit ist leider nicht mehr frei.');
}

/** @return array{ok:bool, text:string} */
function terminStornieren(PDO $pdo, int $userId, int $id): array
{
    if ($userId <= 0 || $id <= 0) {
        return terminErgebnis(false, 'Termin nicht gefunden.');
    }
    $stmt = $pdo->prepare(
        "UPDATE termine
         SET status = 'frei', user_id = NULL, gebucht_at = NULL
         WHERE id = :id AND user_id = :u AND status = 'gebucht'
           AND start_at > (NOW() + INTERVAL " . (int) TERMIN_ABSAGE_STUNDEN . ' HOUR)'
    );
    $stmt->execute([':id' => $id, ':u' => $userId]);

    return $stmt->rowCount() === 1
        ? terminErgebnis(true, 'Dein Termin wurde abgesagt. Die Zeit ist wieder frei für andere.')
        : terminErgebnis(false, 'Absagen ist nur bis ' . TERMIN_ABSAGE_STUNDEN . ' Stunden vorher möglich.');
}

/* ------------------------------------------------------------------ Kalender (Monatsansicht) */

const TERMIN_MONATE = ['', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

/** ?monat=YYYY-MM prüfen. Gibt den Text zurück oder null. */
function terminMonatKey(mixed $roh): ?string
{
    return is_string($roh) && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $roh) === 1 ? $roh : null;
}

/** ?tag=YYYY-MM-DD prüfen (echtes Datum). Gibt den Text zurück oder null. */
function terminTagParam(mixed $roh): ?string
{
    if (!is_string($roh) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $roh) !== 1) {
        return null;
    }
    $d = DateTimeImmutable::createFromFormat('!Y-m-d', $roh);
    return ($d !== false && $d->format('Y-m-d') === $roh) ? $roh : null;
}

/**
 * Monat (erster Tag, 00:00) für die Anzeige. Ungültig oder außerhalb des erlaubten Bereichs
 * (Monate zurück / voraus ab jetzt) → der aktuelle Monat.
 */
function terminMonat(?string $key, DateTimeImmutable $jetzt, int $monateZurueck, int $monateVor): DateTimeImmutable
{
    $aktuell = $jetzt->modify('first day of this month')->setTime(0, 0);
    if ($key !== null) {
        $m = DateTimeImmutable::createFromFormat('!Y-m-d', $key . '-01');
        if ($m !== false
            && $m >= $aktuell->modify('-' . $monateZurueck . ' months')
            && $m <= $aktuell->modify('+' . $monateVor . ' months')) {
            return $m;
        }
    }
    return $aktuell;
}

/** Versteckte Felder, damit Monat/Tag nach einer Aktion erhalten bleiben. */
function terminNavFelder(?string $monatKey, ?string $tag): string
{
    $h = '';
    if ($monatKey !== null) {
        $h .= '<input type="hidden" name="monat" value="' . terminHtml($monatKey) . '">';
    }
    if ($tag !== null) {
        $h .= '<input type="hidden" name="tag" value="' . terminHtml($tag) . '">';
    }
    return $h;
}

/**
 * Anzahl Termine pro Tag und Status in einem Monat.
 * $userId === null → Admin (alles). Sonst Schüler: freie Zeiten + eigene Termine, nur in der Zukunft.
 *
 * @return array<string, array{frei:int, gebucht:int, abgesagt:int}>  Schlüssel = 'YYYY-MM-DD'
 */
function terminKalenderZahlen(PDO $pdo, DateTimeImmutable $monat, ?int $userId): array
{
    $von = $monat->format('Y-m-d 00:00:00');
    $bis = $monat->modify('+1 month')->format('Y-m-d 00:00:00');

    if ($userId === null) {
        $stmt = $pdo->prepare(
            'SELECT DATE(start_at) AS tag, status, COUNT(*) AS n
             FROM termine
             WHERE start_at >= :von AND start_at < :bis
             GROUP BY DATE(start_at), status'
        );
        $stmt->execute([':von' => $von, ':bis' => $bis]);
    } else {
        $stmt = $pdo->prepare(
            "SELECT DATE(start_at) AS tag, status, COUNT(*) AS n
             FROM termine
             WHERE start_at >= :von AND start_at < :bis AND start_at > NOW()
               AND (status = 'frei' OR (user_id = :u AND status IN ('gebucht', 'abgesagt')))
             GROUP BY DATE(start_at), status"
        );
        $stmt->execute([':von' => $von, ':bis' => $bis, ':u' => $userId]);
    }

    $out = [];
    foreach ($stmt->fetchAll() as $row) {
        $tag    = (string) $row['tag'];
        $status = (string) $row['status'];
        if (!isset($out[$tag])) {
            $out[$tag] = ['frei' => 0, 'gebucht' => 0, 'abgesagt' => 0];
        }
        if (isset($out[$tag][$status])) {
            $out[$tag][$status] = (int) $row['n'];
        }
    }
    return $out;
}

/**
 * Alle Termine eines Tages für die Admin-Liste (gleiche Spalten wie terminAdminListe).
 *
 * @return list<array<string, mixed>>
 */
function terminAdminTag(PDO $pdo, string $tag): array
{
    $von = $tag . ' 00:00:00';
    $bis = (new DateTimeImmutable($tag))->modify('+1 day')->format('Y-m-d 00:00:00');
    $stmt = $pdo->prepare(
        'SELECT t.id, t.start_at, t.dauer_min, t.notiz, t.status, t.user_id, t.gebucht_at,
                u.name AS schueler, u.email AS schueler_email
         FROM termine t
         LEFT JOIN users u ON u.id = t.user_id
         WHERE t.start_at >= :von AND t.start_at < :bis
         ORDER BY t.start_at ASC, t.id ASC'
    );
    $stmt->execute([':von' => $von, ':bis' => $bis]);
    return $stmt->fetchAll();
}

/**
 * Freie Zeiten eines einzelnen Tages (Schüler).
 *
 * @return list<array<string, mixed>>
 */
function terminFreieZeitenTag(PDO $pdo, string $tag): array
{
    $von = $tag . ' 00:00:00';
    $bis = (new DateTimeImmutable($tag))->modify('+1 day')->format('Y-m-d 00:00:00');
    $stmt = $pdo->prepare(
        "SELECT id, start_at, dauer_min, notiz
         FROM termine
         WHERE status = 'frei' AND start_at > NOW() AND start_at >= :von AND start_at < :bis
         ORDER BY start_at ASC, id ASC"
    );
    $stmt->execute([':von' => $von, ':bis' => $bis]);
    return $stmt->fetchAll();
}

/**
 * Monatskalender als HTML (reine Links, kein JavaScript nötig).
 *
 * @param array<string, array{frei:int, gebucht:int, abgesagt:int}> $zahlen
 * @param string $basis   Seite, auf die die Links zeigen (z. B. 'termine.php')
 * @param string $anker   Sprungziel nach Klick auf einen Tag (z. B. '#termine')
 * @param bool   $admin   true: alle Tage anklickbar, Zahlen = frei/gebucht/abgesagt;
 *                        false: nur Tage mit Einträgen, "gebucht" = eigener Termin
 */
function terminKalenderHtml(
    DateTimeImmutable $monat,
    array $zahlen,
    string $basis,
    ?string $gewaehlt,
    DateTimeImmutable $jetzt,
    bool $admin,
    bool $hatZurueck,
    bool $hatVor,
    string $anker
): string {
    $heute    = $jetzt->format('Y-m-d');
    $monatKey = $monat->format('Y-m');
    $vorher   = $monat->modify('-1 month')->format('Y-m');
    $danach   = $monat->modify('+1 month')->format('Y-m');
    $link     = static function (string $m, ?string $tag, string $ziel) use ($basis): string {
        return terminHtml($basis . '?monat=' . $m . ($tag !== null ? '&tag=' . $tag : '') . $ziel);
    };

    $h  = '<div class="tm-kal">';
    $h .= '<div class="tm-kal-kopf">';
    $h .= $hatZurueck
        ? '<a class="tm-btn tm-btn-ghost tm-kal-nav" href="' . $link($vorher, null, '#kalender') . '" aria-label="Vorheriger Monat">&#8249;</a>'
        : '<span class="tm-btn tm-btn-ghost tm-kal-nav is-aus" aria-hidden="true">&#8249;</span>';
    $h .= '<div class="tm-kal-titel">' . terminHtml(TERMIN_MONATE[(int) $monat->format('n')] . ' ' . $monat->format('Y')) . '</div>';
    $h .= $hatVor
        ? '<a class="tm-btn tm-btn-ghost tm-kal-nav" href="' . $link($danach, null, '#kalender') . '" aria-label="Nächster Monat">&#8250;</a>'
        : '<span class="tm-btn tm-btn-ghost tm-kal-nav is-aus" aria-hidden="true">&#8250;</span>';
    $h .= '</div>';

    $h .= '<div class="tm-kal-raster">';
    foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $wt) {
        $h .= '<div class="tm-kal-wt" aria-hidden="true">' . $wt . '</div>';
    }
    $versatz = (int) $monat->format('N') - 1;
    for ($i = 0; $i < $versatz; $i++) {
        $h .= '<div class="tm-kal-leer" aria-hidden="true"></div>';
    }

    $tageImMonat = (int) $monat->format('t');
    for ($d = 1; $d <= $tageImMonat; $d++) {
        $key     = $monatKey . '-' . sprintf('%02d', $d);
        $z       = $zahlen[$key] ?? ['frei' => 0, 'gebucht' => 0, 'abgesagt' => 0];
        $frei    = (int) $z['frei'];
        $gebucht = (int) $z['gebucht'];
        $abges   = (int) $z['abgesagt'];
        $hat     = ($frei + $gebucht + $abges) > 0;

        $klassen = 'tm-kal-tag';
        if ($key === $heute) {
            $klassen .= ' tm-kal-heute';
        }
        if ($key === $gewaehlt) {
            $klassen .= ' tm-kal-gewaehlt';
        }
        if ($key < $heute) {
            $klassen .= ' tm-kal-vorbei';
        }

        $marken = '';
        $teile  = [];
        if ($frei > 0) {
            $marken .= '<span class="tm-kal-b tm-kal-b-frei">' . $frei . '</span>';
            $teile[] = $frei . ' frei';
        }
        if ($gebucht > 0) {
            $marken .= '<span class="tm-kal-b tm-kal-b-gebucht">' . $gebucht . '</span>';
            $teile[] = $admin ? $gebucht . ' gebucht' : 'dein Termin';
        }
        if ($abges > 0) {
            $marken .= '<span class="tm-kal-b tm-kal-b-abgesagt">' . $abges . '</span>';
            $teile[] = $admin ? $abges . ' abgesagt' : 'abgesagter Termin';
        }
        $label  = terminTagLabel($key) . ': ' . ($teile !== [] ? implode(', ', $teile) : 'keine Termine');
        $inhalt = '<span class="tm-kal-nr">' . $d . '</span><span class="tm-kal-marken">' . $marken . '</span>';

        if ($admin || $hat) {
            $h .= '<a class="' . $klassen . '" href="' . $link($monatKey, $key, $anker) . '" aria-label="' . terminHtml($label) . '"'
                . ($key === $gewaehlt ? ' aria-current="true"' : '') . '>' . $inhalt . '</a>';
        } else {
            $h .= '<div class="' . $klassen . ' is-leer">' . $inhalt . '</div>';
        }
    }
    $h .= '</div>';

    $h .= '<ul class="tm-kal-legende">';
    $h .= '<li><span class="tm-kal-b tm-kal-b-frei">n</span> ' . ($admin ? 'Frei' : 'Freie Zeiten') . '</li>';
    $h .= '<li><span class="tm-kal-b tm-kal-b-gebucht">n</span> ' . ($admin ? 'Gebucht' : 'Dein Termin') . '</li>';
    $h .= '<li><span class="tm-kal-b tm-kal-b-abgesagt">n</span> Abgesagt</li>';
    $h .= '</ul>';
    $h .= '</div>';

    return $h;
}

/* ------------------------------------------------------------------ Einrichtung */

/**
 * Legt die Tabelle "termine" an (gleiches Schema wie database/termine.sql). Ändert keine bestehende Tabelle.
 *
 * @return array{ok:bool, text:string}
 */
function terminTabelleAnlegen(PDO $pdo): array
{
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS termine (
          id          INT UNSIGNED      NOT NULL AUTO_INCREMENT,
          start_at    DATETIME          NOT NULL,
          dauer_min   SMALLINT UNSIGNED NOT NULL DEFAULT 30,
          notiz       VARCHAR(255)      NOT NULL DEFAULT '',
          status      ENUM('frei','gebucht','abgesagt') NOT NULL DEFAULT 'frei',
          user_id     BIGINT UNSIGNED   NULL DEFAULT NULL,
          gebucht_at  DATETIME          NULL DEFAULT NULL,
          serie       CHAR(16)          NULL DEFAULT NULL,
          created_at  TIMESTAMP         NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (id),
          KEY idx_start (start_at),
          KEY idx_status_start (status, start_at),
          KEY idx_user_start (user_id, start_at)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );
    return terminTabelleDa($pdo)
        ? terminErgebnis(true, 'Die Tabelle „termine“ wurde angelegt. Der Kalender ist jetzt bereit.')
        : terminErgebnis(false, 'Die Tabelle konnte nicht angelegt werden.');
}
