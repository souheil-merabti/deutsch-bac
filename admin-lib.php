<?php
declare(strict_types=1);

/**
 * Admin-Bereich – Hilfsfunktionen (nur LESEN, nichts wird verändert).
 *
 * Wer Admin ist, steht in der Datei .env im Projektordner:
 *     ADMIN_EMAILS=deine@mail.de, zweite@mail.de
 * Ist ADMIN_EMAILS leer oder fehlt, ist niemand Admin (Seite bleibt gesperrt).
 *
 * Datenquellen (alle bestehen schon, es gibt keine Schema-Änderung):
 *   users             id, name, email, created_at
 *   user_profiles     user_id, wilaya            (falls die Tabelle fehlt: Wilaya leer)
 *   exercise_results  user_id, best_score        (falls die Tabelle fehlt: 0 Punkte)
 * Punkte = Summe der besten Ergebnisse (wie in points.php). Nur 3AS-Übungen liegen in der
 * Datenbank; 2AS-Übungen und Vokabeltrainer werden bisher nur im Browser gespeichert.
 *
 * Admin-Konten selbst werden bei Zahlen und Liste nicht mitgezählt.
 */

function adminHtml(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/** @return list<string> kleingeschriebene Admin-E-Mail-Adressen aus .env */
function adminEmails(): array
{
    static $liste = null;
    if ($liste === null) {
        $roh   = (string) db_env('ADMIN_EMAILS', '');
        $teile = preg_split('/[\s,;]+/', $roh);
        $liste = [];
        foreach (is_array($teile) ? $teile : [] as $teil) {
            $teil = mb_strtolower(trim($teil), 'UTF-8');
            if ($teil !== '') {
                $liste[] = $teil;
            }
        }
        $liste = array_values(array_unique($liste));
    }
    return $liste;
}

/** @param array<string, mixed>|null $user Ergebnis von currentUser() */
function istAdmin(?array $user): bool
{
    if ($user === null) {
        return false;
    }
    $mail = mb_strtolower(trim((string) ($user['email'] ?? '')), 'UTF-8');
    return $mail !== '' && in_array($mail, adminEmails(), true);
}

/** Nach so vielen Sekunden ohne Admin-Aktivität muss man sich neu einloggen (2 Stunden). */
const ADMIN_IDLE_SEKUNDEN = 7200;

/**
 * Zentrale Zugriffsprüfung für JEDE Admin-Seite. Ganz oben in der Seite aufrufen:
 *     $user = requireAdmin();
 * - nicht eingeloggt  -> weiter zu login.php
 * - eingeloggt, aber nicht in ADMIN_EMAILS -> 403 (Seite wird nicht ausgeführt)
 * - Admin, aber seit 2 Stunden inaktiv -> abgemeldet, zurück zu login.php
 * Setzt außerdem no-store / noindex. $alsText = true für Downloads (z. B. CSV): 403 als reiner Text.
 *
 * @return array<string, mixed> der eingeloggte Admin (currentUser())
 */
function requireAdmin(bool $alsText = false): array
{
    requireAuth('login.php');

    // Persönliche Daten: nicht zwischenspeichern, nicht indexieren.
    header('Cache-Control: no-store');
    header('X-Robots-Tag: noindex, nofollow');

    $jetzt  = time();
    $letzte = (int) ($_SESSION['admin_letzte_aktivitaet'] ?? 0);
    if ($letzte > 0 && ($jetzt - $letzte) > ADMIN_IDLE_SEKUNDEN) {
        logoutUser();
        header('Location: login.php');
        exit;
    }

    $user = currentUser();
    if (!istAdmin($user)) {
        http_response_code(403);
        if (adminEmails() === []) {
            error_log('Admin-Seite: ADMIN_EMAILS ist in .env nicht gesetzt – niemand hat Zugriff.');
        }
        if ($alsText) {
            header('Content-Type: text/plain; charset=UTF-8');
            echo 'Kein Zugriff';
            exit;
        }
        // Auf dem eigenen Rechner (XAMPP) einen Hinweis zur Einrichtung zeigen, sonst neutral bleiben.
        $lokal = in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
        $css   = (int) @filemtime(__DIR__ . '/admin.css');
        ?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Kein Zugriff</title>
<link rel="stylesheet" href="admin.css?v=<?= $css ?>">
</head>
<body class="ad-body">
  <main class="ad-denied">
    <h1>Kein Zugriff</h1>
    <p>Diese Seite ist nur für Administratoren.</p>
    <?php if ($lokal && adminEmails() === []): ?>
      <p class="ad-hint">Einrichtung: Trage in der Datei <code>.env</code> im Projektordner eine Zeile
        <code>ADMIN_EMAILS=deine@mail.de</code> ein (die E-Mail-Adresse deines Kontos).</p>
    <?php endif; ?>
    <p><a href="dashboard.php">Zurück zum Dashboard</a></p>
  </main>
</body>
</html>
        <?php
        exit;
    }

    $_SESSION['admin_letzte_aktivitaet'] = $jetzt;
    return $user;
}

function adminTabelleDa(PDO $pdo, string $tabelle): bool
{
    try {
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) FROM information_schema.tables
             WHERE table_schema = DATABASE() AND table_name = :t'
        );
        $stmt->execute(['t' => $tabelle]);
        return (int) $stmt->fetchColumn() > 0;
    } catch (Throwable $e) {
        return false;
    }
}

/** Gibt es die Spalte users.stufe schon? (Anlegen: php database/add-stufe.php) */
function adminHatStufe(PDO $pdo): bool
{
    static $da = null;
    if ($da === null) {
        try {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'stufe'"
            );
            $stmt->execute();
            $da = (int) $stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            $da = false;
        }
    }
    return $da;
}

/**
 * Erlaubte Stufen-Filter (Schlüssel => Beschriftung). Kein Eintrag (leer) = alle Schüler.
 *
 * @return array<string, string>
 */
function adminStufen(): array
{
    return ['2as' => '2AS', '3as' => '3AS', 'offen' => 'Ohne Stufe'];
}

/** SQL-Teil für den Stufen-Filter (feste Werte, nie Fremdtext). Alias der users-Tabelle: u. */
function adminStufeSql(string $stufe): string
{
    switch ($stufe) {
        case '2as':
            return " AND u.stufe = '2AS'";
        case '3as':
            return " AND u.stufe = '3AS'";
        case 'offen':
            return ' AND u.stufe IS NULL';
    }
    return '';
}

/**
 * Anzahl der Schüler pro Stufe (ohne Admin-Konten) für den Umschalter.
 *
 * @param list<string> $admins
 * @return array{alle:int, '2as':int, '3as':int, offen:int}
 */
function adminStufeZaehler(PDO $pdo, array $admins): array
{
    $z = ['alle' => 0, '2as' => 0, '3as' => 0, 'offen' => 0];
    if (!adminHatStufe($pdo)) {
        return $z;
    }
    [$ausschluss, $params] = adminAusschlussSql($admins);
    $stmt = $pdo->prepare(
        "SELECT COUNT(*) AS alle,
                COALESCE(SUM(u.stufe = '2AS'), 0) AS s2,
                COALESCE(SUM(u.stufe = '3AS'), 0) AS s3,
                COALESCE(SUM(u.stufe IS NULL), 0) AS offen
         FROM users u
         WHERE 1 = 1" . $ausschluss
    );
    $stmt->execute($params);
    $row = $stmt->fetch() ?: [];
    return [
        'alle'  => (int) ($row['alle'] ?? 0),
        '2as'   => (int) ($row['s2'] ?? 0),
        '3as'   => (int) ($row['s3'] ?? 0),
        'offen' => (int) ($row['offen'] ?? 0),
    ];
}

/** Setzt die Stufe eines Schülers ('2as', '3as' oder 'offen' = keine). false, wenn ungültig oder Spalte fehlt. */
function adminSetzeStufe(PDO $pdo, int $userId, string $stufe): bool
{
    $werte = ['2as' => '2AS', '3as' => '3AS', 'offen' => null];
    if ($userId < 1 || !array_key_exists($stufe, $werte) || !adminHatStufe($pdo)) {
        return false;
    }
    $pdo->prepare('UPDATE users SET stufe = :s WHERE id = :id')->execute(['s' => $werte[$stufe], 'id' => $userId]);
    return true;
}

/**
 * Umschalter "Alle | 2AS | 3AS | Ohne Stufe" (HTML). Such-/Filtereinstellungen bleiben erhalten.
 *
 * @param array<string, string|int> $zustand
 * @param array<string, int> $zaehler Ergebnis von adminStufeZaehler()
 */
function adminStufenLeiste(array $zustand, array $zaehler): string
{
    $punkte = ['' => ['Alle', (int) ($zaehler['alle'] ?? 0)]];
    foreach (adminStufen() as $k => $label) {
        $punkte[$k] = [$label, (int) ($zaehler[$k] ?? 0)];
    }
    $html = '<nav class="ad-filterleiste ad-stufen" aria-label="Stufe wählen">';
    foreach ($punkte as $k => [$label, $n]) {
        $aktiv = ((string) ($zustand['stufe'] ?? '') === (string) $k);
        $url   = adminUrl(array_merge($zustand, ['stufe' => (string) $k, 'seite' => 1]));
        $html .= '<a class="ad-chip-link' . ($aktiv ? ' is-active' : '') . '" href="' . adminHtml($url) . '"'
            . ($aktiv ? ' aria-current="true"' : '') . '>' . adminHtml($label) . ' (' . $n . ')</a>';
    }
    return $html . '</nav>';
}

/** Gibt es diese Spalte in users? (nur feste, selbst gewählte Spaltennamen übergeben) */
function adminHatUsersSpalte(PDO $pdo, string $spalte): bool
{
    static $cache = [];
    if (!isset($cache[$spalte])) {
        try {
            $stmt = $pdo->prepare(
                'SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = \'users\' AND column_name = :c'
            );
            $stmt->execute(['c' => $spalte]);
            $cache[$spalte] = (int) $stmt->fetchColumn() > 0;
        } catch (Throwable $e) {
            $cache[$spalte] = false;
        }
    }
    return $cache[$spalte];
}

/**
 * Welche Werte bedeuten in users.account_status "aktiv" und "gesperrt"? Wird aus dem Spaltentyp
 * (ENUM-Werte oder Text) abgeleitet. null = nicht eindeutig, dann bietet die Admin kein Sperren an.
 *
 * @return array{aktiv: ?string, gesperrt: ?string, typ: string, werte: list<string>}
 */
function adminKontoStatusWerte(PDO $pdo): array
{
    static $cache = null;
    if ($cache !== null) {
        return $cache;
    }
    $aus = ['aktiv' => null, 'gesperrt' => null, 'typ' => '', 'werte' => []];
    try {
        $row = $pdo->query("SHOW COLUMNS FROM users LIKE 'account_status'")->fetch();
    } catch (Throwable $e) {
        return $cache = $aus;
    }
    if (!is_array($row)) {
        return $cache = $aus;
    }

    $typ     = (string) ($row['Type'] ?? '');
    $default = isset($row['Default']) && is_string($row['Default']) ? $row['Default'] : null;
    $aus['typ'] = $typ;

    if (stripos($typ, 'enum(') === 0) {
        preg_match_all("/'((?:[^']|'')*)'/", $typ, $m);
        $werte = array_map(static fn (string $v): string => str_replace("''", "'", $v), $m[1] ?? []);
        $aus['werte'] = $werte;
        foreach ($werte as $w) {
            if ($aus['gesperrt'] === null && kontoStatusGesperrt($w)) {
                $aus['gesperrt'] = $w;
            }
            if ($aus['aktiv'] === null && in_array(strtolower($w), ['active', 'aktiv', 'enabled'], true)) {
                $aus['aktiv'] = $w;
            }
        }
        if ($aus['aktiv'] === null && $default !== null && in_array($default, $werte, true) && !kontoStatusGesperrt($default)) {
            $aus['aktiv'] = $default;
        }
    } elseif (preg_match('/^(var)?char/i', $typ) === 1) {
        $aus['aktiv']    = ($default !== null && !kontoStatusGesperrt($default)) ? $default : 'active';
        $aus['gesperrt'] = 'disabled';
    }
    return $cache = $aus;
}

/** Sperrt ein Konto ($sperren = true) oder gibt es wieder frei. false, wenn der Statuswert nicht eindeutig ist. */
function adminSetzeKontoSperre(PDO $pdo, int $id, bool $sperren): bool
{
    $w    = adminKontoStatusWerte($pdo);
    $wert = $sperren ? $w['gesperrt'] : $w['aktiv'];
    if ($id < 1 || $wert === null) {
        return false;
    }
    $pdo->prepare('UPDATE users SET account_status = :s WHERE id = :id')->execute(['s' => $wert, 'id' => $id]);
    return true;
}

/**
 * Löscht ein Konto endgültig: erst alle Zeilen mit user_id dieses Schülers in allen Tabellen der Datenbank
 * (Profil, Übungsergebnisse, Buchungen, ...), dann den Benutzer selbst. Alles in einer Transaktion:
 * geht etwas schief (z. B. Fremdschlüssel), wird nichts gelöscht und die Ausnahme geworfen.
 */
function adminKontoLoeschen(PDO $pdo, int $id): void
{
    if ($id < 1) {
        throw new InvalidArgumentException('Ungültige ID');
    }
    $stmt = $pdo->prepare(
        "SELECT DISTINCT c.table_name
         FROM information_schema.columns c
         JOIN information_schema.tables t
           ON t.table_schema = c.table_schema AND t.table_name = c.table_name AND t.table_type = 'BASE TABLE'
         WHERE c.table_schema = DATABASE() AND c.column_name = 'user_id'"
    );
    $stmt->execute();
    $tabellen = array_values(array_filter(
        array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)),
        static fn (string $t): bool => preg_match('/^[A-Za-z0-9_]+$/', $t) === 1 && strtolower($t) !== 'users'
    ));

    $pdo->beginTransaction();
    try {
        foreach ($tabellen as $t) {
            $pdo->prepare('DELETE FROM `' . $t . '` WHERE user_id = :id')->execute(['id' => $id]);
        }
        $pdo->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $id]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }
}

/**
 * SQL-Teil, der Admin-Konten ausschließt (Alias der users-Tabelle: u).
 *
 * @param list<string> $admins
 * @return array{0:string, 1:array<string,string>}
 */
function adminAusschlussSql(array $admins, string $stufe = ''): array
{
    $sql         = '';
    $params      = [];
    $platzhalter = [];
    foreach (array_values($admins) as $i => $mail) {
        $name          = ':ad' . $i;
        $platzhalter[] = $name;
        $params[$name] = $mail;
    }
    if ($platzhalter !== []) {
        $sql = ' AND LOWER(u.email) NOT IN (' . implode(', ', $platzhalter) . ')';
    }
    return [$sql . adminStufeSql($stufe), $params];
}

/**
 * Kennzahlen für die Karten oben.
 *
 * @param list<string> $admins
 * @return array{gesamt:int, neu7:int, vor7:int, neu30:int, vor30:int, mitErgebnis:int}
 */
function adminKennzahlen(PDO $pdo, array $admins, string $stufe = ''): array
{
    if ($stufe !== '' && !adminHatStufe($pdo)) {
        $stufe = '';
    }
    [$ausschluss, $params] = adminAusschlussSql($admins, $stufe);

    $stmt = $pdo->prepare(
        'SELECT COUNT(*) AS gesamt,
                COALESCE(SUM(u.created_at >= (NOW() - INTERVAL 7 DAY)), 0)  AS neu7,
                COALESCE(SUM(u.created_at >= (NOW() - INTERVAL 14 DAY) AND u.created_at < (NOW() - INTERVAL 7 DAY)), 0) AS vor7,
                COALESCE(SUM(u.created_at >= (NOW() - INTERVAL 30 DAY)), 0) AS neu30,
                COALESCE(SUM(u.created_at >= (NOW() - INTERVAL 60 DAY) AND u.created_at < (NOW() - INTERVAL 30 DAY)), 0) AS vor30
         FROM users u
         WHERE 1 = 1' . $ausschluss
    );
    $stmt->execute($params);
    $row = $stmt->fetch() ?: [];

    $mitErgebnis = 0;
    if (adminTabelleDa($pdo, 'exercise_results')) {
        $stmt = $pdo->prepare(
            'SELECT COUNT(DISTINCT r.user_id)
             FROM exercise_results r
             JOIN users u ON u.id = r.user_id
             WHERE 1 = 1' . $ausschluss
        );
        $stmt->execute($params);
        $mitErgebnis = (int) $stmt->fetchColumn();
    }

    return [
        'gesamt'      => (int) ($row['gesamt'] ?? 0),
        'neu7'        => (int) ($row['neu7'] ?? 0),
        'vor7'        => (int) ($row['vor7'] ?? 0),
        'neu30'       => (int) ($row['neu30'] ?? 0),
        'vor30'       => (int) ($row['vor30'] ?? 0),
        'mitErgebnis' => $mitErgebnis,
    ];
}

/**
 * Neue Registrierungen pro Kalenderwoche (Montag–Sonntag), älteste Woche zuerst.
 * Wochen ohne Registrierung stehen mit 0 in der Liste.
 *
 * @param list<string> $admins
 * @return list<array{von:string, bis:string, kw:int, n:int}>
 */
function adminWochen(PDO $pdo, array $admins, int $anzahl = 12, string $stufe = ''): array
{
    if ($stufe !== '' && !adminHatStufe($pdo)) {
        $stufe = '';
    }
    [$ausschluss, $params] = adminAusschlussSql($admins, $stufe);

    // "Heute" kommt aus der Datenbank, damit es zu created_at passt (gleiche Zeitzone).
    $heute  = new DateTimeImmutable((string) $pdo->query('SELECT CURDATE()')->fetchColumn());
    $montag = $heute->modify('monday this week');
    $start  = $montag->modify('-' . ($anzahl - 1) . ' weeks');

    $wochen = [];
    for ($i = 0; $i < $anzahl; $i++) {
        $m = $start->modify('+' . $i . ' weeks');
        $wochen[$m->format('Y-m-d')] = [
            'von' => $m->format('Y-m-d'),
            'bis' => $m->modify('+6 days')->format('Y-m-d'),
            'kw'  => (int) $m->format('W'),
            'n'   => 0,
        ];
    }

    $stmt = $pdo->prepare(
        'SELECT DATE(u.created_at) AS tag, COUNT(*) AS n
         FROM users u
         WHERE u.created_at >= :start' . $ausschluss . '
         GROUP BY DATE(u.created_at)'
    );
    $stmt->execute($params + [':start' => $start->format('Y-m-d') . ' 00:00:00']);

    foreach ($stmt->fetchAll() as $row) {
        $tag = new DateTimeImmutable((string) $row['tag']);
        $key = $tag->modify('monday this week')->format('Y-m-d');
        if (isset($wochen[$key])) {
            $wochen[$key]['n'] += (int) $row['n'];
        }
    }

    return array_values($wochen);
}

/**
 * Nutzerliste mit Suche (Name, E-Mail, Wilaya), Sortierung und Seiten.
 *
 * @param list<string> $admins
 * @return array{zeilen:list<array<string,mixed>>, gesamt:int, seite:int, seiten:int, hatLetzte:bool}
 */
function adminNutzer(PDO $pdo, array $admins, string $q, string $sort, string $dir, int $seite, int $proSeite, string $filter = '', string $wilaya = '', string $stufe = ''): array
{
    $hatProfil = adminTabelleDa($pdo, 'user_profiles');
    $hatErgeb  = adminTabelleDa($pdo, 'exercise_results');
    $hatStufe  = adminHatStufe($pdo);
    $hatStatus = adminHatUsersSpalte($pdo, 'account_status');
    // Zeitstempel-Spalte für "Letzte Aktivität" (automatisch erkannt, siehe adminAktivitaetsSpalte).
    $letzteSpalte = $hatErgeb ? adminAktivitaetsSpalte($pdo) : null;
    $hatLetzte    = $letzteSpalte !== null;

    if ($stufe !== '' && !adminHatStufe($pdo)) {
        $stufe = '';
    }
    [$ausschluss, $params] = adminAusschlussSql($admins, $stufe);

    $from = ' FROM users u';
    if ($hatProfil) {
        $from .= ' LEFT JOIN user_profiles p ON p.user_id = u.id';
    }
    if ($hatErgeb) {
        $from .= ' LEFT JOIN (SELECT user_id, SUM(best_score) AS punkte'
            . ($hatLetzte ? ', MAX(' . $letzteSpalte . ') AS letzte' : '')
            . ' FROM exercise_results GROUP BY user_id) r ON r.user_id = u.id';
    }

    $where = ' WHERE 1 = 1' . $ausschluss;
    switch ($filter) {
        case 'neu7':
            $where .= ' AND u.created_at >= (NOW() - INTERVAL 7 DAY)';
            break;
        case 'neu30':
            $where .= ' AND u.created_at >= (NOW() - INTERVAL 30 DAY)';
            break;
        case 'ergebnis':
            $where .= $hatErgeb ? ' AND r.user_id IS NOT NULL' : ' AND 1 = 0';
            break;
        case 'ohne':
            $where .= $hatErgeb ? ' AND r.user_id IS NULL' : '';
            break;
        case 'eingeschlafen':
            $where .= $hatLetzte ? ' AND r.letzte < (NOW() - INTERVAL 14 DAY)' : ' AND 1 = 0';
            break;
    }
    if ($wilaya !== '' && $hatProfil) {
        $where .= ' AND TRIM(p.wilaya) = :wil';
        $params[':wil'] = $wilaya;
    }
    if ($q !== '') {
        // % _ und | im Suchtext sind normale Zeichen (Escape-Zeichen für LIKE ist "|").
        $muster = '%' . strtr($q, ['|' => '||', '%' => '|%', '_' => '|_']) . '%';
        $teile  = ["u.name LIKE :q1 ESCAPE '|'", "u.email LIKE :q2 ESCAPE '|'"];
        $params[':q1'] = $muster;
        $params[':q2'] = $muster;
        if ($hatProfil) {
            $teile[]       = "p.wilaya LIKE :q3 ESCAPE '|'";
            $params[':q3'] = $muster;
        }
        $where .= ' AND (' . implode(' OR ', $teile) . ')';
    }

    $stmt = $pdo->prepare('SELECT COUNT(*)' . $from . $where);
    $stmt->execute($params);
    $gesamt = (int) $stmt->fetchColumn();

    $seiten = max(1, (int) ceil($gesamt / $proSeite));
    $seite  = min(max(1, $seite), $seiten);
    $offset = ($seite - 1) * $proSeite;

    $spalten = [
        'registriert' => 'u.created_at',
        'name'        => 'u.name',
        'wilaya'      => 'wilaya',
        'punkte'      => 'punkte',
        'aktivitaet'  => $hatLetzte ? 'letzte' : 'u.created_at',
    ];
    $orderSpalte = $spalten[$sort] ?? $spalten['registriert'];
    $orderRicht  = strtolower($dir) === 'asc' ? 'ASC' : 'DESC';

    $select = 'SELECT u.id, u.name, u.email, u.created_at, '
        . ($hatStufe ? 'u.stufe' : 'NULL') . ' AS stufe, '
        . ($hatStatus ? 'u.account_status' : 'NULL') . ' AS konto, '
        . ($hatProfil ? 'p.wilaya' : 'NULL') . ' AS wilaya, '
        . ($hatErgeb ? 'COALESCE(r.punkte, 0)' : '0') . ' AS punkte, '
        . ($hatLetzte ? 'r.letzte' : 'NULL') . ' AS letzte';

    $sql = $select . $from . $where
        . ' ORDER BY ' . $orderSpalte . ' ' . $orderRicht . ', u.id DESC'
        . ' LIMIT ' . (int) $proSeite . ' OFFSET ' . (int) $offset;

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $zeilen = [];
    foreach ($stmt->fetchAll() as $row) {
        $zeilen[] = [
            'id'      => (int) $row['id'],
            'name'    => (string) $row['name'],
            'email'   => (string) $row['email'],
            'wilaya'  => trim((string) ($row['wilaya'] ?? '')),
            'stufe'   => (string) ($row['stufe'] ?? ''),
            'gesperrt' => kontoStatusGesperrt(isset($row['konto']) ? (string) $row['konto'] : null),
            'punkte'  => (int) $row['punkte'],
            'created' => (string) $row['created_at'],
            'letzte'  => (string) ($row['letzte'] ?? ''),
        ];
    }

    return ['zeilen' => $zeilen, 'gesamt' => $gesamt, 'seite' => $seite, 'seiten' => $seiten, 'hatLetzte' => $hatLetzte];
}

/**
 * Adresse der Admin-Seite mit Such-/Sortier-Parametern (nur Abweichungen vom Standard).
 *
 * @param array<string, string|int> $p
 */
function adminUrl(array $p): string
{
    $query = [];
    if (($p['q'] ?? '') !== '') {
        $query['q'] = (string) $p['q'];
    }
    if (($p['filter'] ?? '') !== '') {
        $query['filter'] = (string) $p['filter'];
    }
    if (($p['wilaya'] ?? '') !== '') {
        $query['wilaya'] = (string) $p['wilaya'];
    }
    if (($p['stufe'] ?? '') !== '') {
        $query['stufe'] = (string) $p['stufe'];
    }
    if (($p['sort'] ?? 'registriert') !== 'registriert' || ($p['dir'] ?? 'desc') !== 'desc') {
        $query['sort'] = (string) ($p['sort'] ?? 'registriert');
        $query['dir']  = (string) ($p['dir'] ?? 'desc');
    }
    if ((int) ($p['seite'] ?? 1) > 1) {
        $query['seite'] = (int) $p['seite'];
    }
    return 'admin.php' . ($query ? '?' . http_build_query($query) : '');
}

/**
 * Erlaubte Filter der Nutzerliste (Schlüssel => kurze Beschriftung). Alles andere wird ignoriert.
 * "Eingeschlafen" gibt es nur, wenn die Ergebnis-Tabelle einen Zeitstempel hat.
 *
 * @return array<string, string>
 */
function adminFilter(bool $mitAktivitaet = true): array
{
    $filter = [
        'neu7'     => 'Neu (7 Tage)',
        'neu30'    => 'Neu (30 Tage)',
        'ergebnis' => 'Mit Ergebnis',
        'ohne'     => 'Ohne Ergebnis',
    ];
    if ($mitAktivitaet) {
        $filter['eingeschlafen'] = 'Eingeschlafen (14+ Tage)';
    }
    return $filter;
}

/**
 * Trend-Text für eine Kennzahlkarte (Pfeil + Text, nicht nur Farbe).
 *
 * @return array{klasse:string, text:string}
 */
function adminTrend(int $neu, int $vorher, string $vergleich): array
{
    $diff = $neu - $vorher;
    if ($diff > 0) {
        return ['klasse' => 'up', 'text' => '▲ +' . $diff . ' ' . $vergleich];
    }
    if ($diff < 0) {
        return ['klasse' => 'down', 'text' => '▼ −' . abs($diff) . ' ' . $vergleich];
    }
    return ['klasse' => 'flat', 'text' => '● unverändert ' . $vergleich];
}

/**
 * Name der Zeitstempel-Spalte in exercise_results (erste vorhandene aus der Liste), sonst null.
 * Nur diese festen Namen kommen in Frage – so landet nie Fremdtext im SQL.
 */
function adminAktivitaetsSpalte(PDO $pdo): ?string
{
    static $fertig = false;
    static $spalte = null;
    if ($fertig) {
        return $spalte;
    }
    $fertig = true;
    if (!adminTabelleDa($pdo, 'exercise_results')) {
        return null;
    }
    $kandidaten = ['updated_at', 'last_attempt_at', 'last_played_at', 'created_at'];
    try {
        $stmt = $pdo->prepare(
            "SELECT column_name FROM information_schema.columns
             WHERE table_schema = DATABASE() AND table_name = 'exercise_results'
               AND column_name IN ('updated_at', 'last_attempt_at', 'last_played_at', 'created_at')"
        );
        $stmt->execute();
        $da = array_map('strtolower', $stmt->fetchAll(PDO::FETCH_COLUMN));
        foreach ($kandidaten as $k) {
            if (in_array($k, $da, true)) {
                return $spalte = $k;
            }
        }
    } catch (Throwable $e) {
        return null;
    }
    return null;
}

/**
 * Wilayas, die bei Nutzern (ohne Admin-Konten) eingetragen sind – für das Dropdown.
 *
 * @param list<string> $admins
 * @return list<string>
 */
function adminWilayen(PDO $pdo, array $admins, string $stufe = ''): array
{
    if (!adminTabelleDa($pdo, 'user_profiles')) {
        return [];
    }
    if ($stufe !== '' && !adminHatStufe($pdo)) {
        $stufe = '';
    }
    [$ausschluss, $params] = adminAusschlussSql($admins, $stufe);
    $stmt = $pdo->prepare(
        "SELECT DISTINCT TRIM(p.wilaya) AS w
         FROM users u JOIN user_profiles p ON p.user_id = u.id
         WHERE p.wilaya IS NOT NULL AND TRIM(p.wilaya) <> ''" . $ausschluss . '
         ORDER BY w'
    );
    $stmt->execute($params);
    return array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN));
}

/**
 * Liest und prüft die Such-/Filter-/Sortier-Parameter (gemeinsam für admin.php und admin-export.php).
 *
 * @param list<string> $admins
 * @param array<string, mixed> $get meist $_GET
 * @return array{q:string, filter:string, wilaya:string, stufe:string, sort:string, dir:string, seite:int}
 */
function adminZustand(PDO $pdo, array $admins, array $get): array
{
    $text = static function (string $name, string $standard = '') use ($get): string {
        $wert = $get[$name] ?? null;
        return is_string($wert) ? $wert : $standard;
    };

    $hatLetzte = adminAktivitaetsSpalte($pdo) !== null;

    $q = mb_substr(trim($text('q')), 0, 100, 'UTF-8');

    $sortErlaubt = ['registriert', 'name', 'wilaya', 'punkte'];
    if ($hatLetzte) {
        $sortErlaubt[] = 'aktivitaet';
    }
    $sort = $text('sort', 'registriert');
    if (!in_array($sort, $sortErlaubt, true)) {
        $sort = 'registriert';
    }
    $dir = $text('dir', 'desc') === 'asc' ? 'asc' : 'desc';

    $filter = $text('filter');
    if (!isset(adminFilter($hatLetzte)[$filter])) {
        $filter = '';
    }

    $wilaya = trim($text('wilaya'));
    if ($wilaya !== '' && !in_array($wilaya, adminWilayen($pdo, $admins), true)) {
        $wilaya = '';
    }

    $stufe = strtolower($text('stufe'));
    if (!isset(adminStufen()[$stufe]) || !adminHatStufe($pdo)) {
        $stufe = '';
    }

    $seite = max(1, (int) $text('seite', '1'));

    return ['q' => $q, 'filter' => $filter, 'wilaya' => $wilaya, 'stufe' => $stufe, 'sort' => $sort, 'dir' => $dir, 'seite' => $seite];
}

/** Adresse des CSV-Exports mit denselben Filtern wie die Liste (ohne Seitenzahl). */
function adminExportUrl(array $p): string
{
    return 'admin-export.php' . substr(adminUrl($p + ['seite' => 1]), strlen('admin.php'));
}

/** Relative Zeitangabe für die Aktivität: "heute", "gestern", "vor 5 Tagen", sonst Datum. */
function adminVor(string $mysqlZeit): string
{
    try {
        $zeit = new DateTimeImmutable($mysqlZeit);
        $tage = (int) (new DateTimeImmutable('today'))->diff($zeit->setTime(0, 0))->days;
        if ($tage === 0) {
            return 'heute';
        }
        if ($tage === 1) {
            return 'gestern';
        }
        if ($tage < 30) {
            return 'vor ' . $tage . ' Tagen';
        }
        return $zeit->format('d.m.Y');
    } catch (Throwable $e) {
        return $mysqlZeit;
    }
}

/**
 * Adresse des Schülerprofils; Suche/Filter/Sortierung der Liste reisen mit,
 * damit das Profil "Zurück" und "Vorheriger/Nächster" in derselben Reihenfolge kennt.
 *
 * @param array<string, string|int> $zustand
 */
function adminSchuelerUrl(int $id, array $zustand): string
{
    $query = substr(adminUrl(array_merge($zustand, ['seite' => 1])), strlen('admin.php'));
    return 'admin-schueler.php?id=' . $id . ($query !== '' ? '&' . substr($query, 1) : '');
}
