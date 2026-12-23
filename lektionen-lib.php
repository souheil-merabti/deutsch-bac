<?php
declare(strict_types=1);

/**
 * Gemeinsame Hilfsfunktionen für die Lernseite (bac-erklaerung.php) UND die Admin-Seite
 * admin-lektionen.php. Die drei Funktionen teileInLernabschnitte(), anzahlLernabschnitte()
 * und videoQuelle() standen früher direkt in bac-erklaerung.php; sie liegen jetzt nur noch HIER,
 * damit Lernseite und Admin garantiert dieselbe Abschnitts-Nummerierung benutzen
 * (die Nummer eines Lernabschnitts ist zugleich die Nummer seines Video-Platzes).
 *
 * Videos aus der Admin liegen in der Tabelle lektion_videos (lektion 0 = "Finale Wiederholung")
 * und überschreiben die Einträge aus video-config.php.
 */

require_once __DIR__ . '/config/database.php';

/**
 * Gliedert die Absatz-Liste einer Lektion (erklaerung.abschnitte) in kleine
 * Lernabschnitte. Es wird nichts verändert, ergänzt oder gelöscht — die
 * Bausteine werden nur in Gruppen sortiert (Reihenfolge bleibt exakt):
 *
 *  - Hat die Lektion 'abschnittstitel'-Bausteine (Grammatik-Lektionen), beginnt
 *    bei jedem Abschnittstitel ein neuer Lernabschnitt.
 *  - Sonst (Landeskunde-Lektionen) beginnt bei jedem 'text'-Baustein ein neuer
 *    Lernabschnitt; Tabellen usw. bleiben beim vorangehenden Text.
 *  - Ein Titel ohne eigenen Inhalt (z.B. "TEIL 1 – ...", direkt gefolgt vom
 *    nächsten Titel) bleibt beim folgenden Lernabschnitt und bekommt kein
 *    eigenes (leeres) Video.
 *
 * Die laufende Nummer (1, 2, 3 ...) eines Lernabschnitts ist zugleich die
 * Nummer seines Video-Platzes in video-config.php.
 *
 * @param list<array> $abschnitte
 * @return list<list<array>>
 */
function teileInLernabschnitte(array $abschnitte): array
{
    $hatTitel = false;
    foreach ($abschnitte as $a) {
        if (($a['typ'] ?? 'text') === 'abschnittstitel') {
            $hatTitel = true;
            break;
        }
    }
    $startTyp = $hatTitel ? 'abschnittstitel' : 'text';

    $gruppen   = [];
    $aktuell   = [];
    $hatInhalt = false;
    foreach ($abschnitte as $a) {
        $typ = $a['typ'] ?? 'text';
        if ($typ === $startTyp && $aktuell !== [] && $hatInhalt) {
            $gruppen[] = $aktuell;
            $aktuell   = [];
            $hatInhalt = false;
        }
        $aktuell[] = $a;
        if ($typ !== 'abschnittstitel') {
            $hatInhalt = true;
        }
    }
    if ($aktuell !== []) {
        $gruppen[] = $aktuell;
    }
    return $gruppen;
}


/**
 * Anzahl der Lernabschnitte (= Anzahl der Videos) einer Lektion; 0, wenn
 * die Lektion (noch) keine Erklärung im Absatz-Format hat.
 */
function anzahlLernabschnitte(?array $inhalt): int
{
    $abschnitte = $inhalt['erklaerung']['abschnitte'] ?? null;
    if (!is_array($abschnitte) || $abschnitte === []) {
        return 0;
    }
    return count(teileInLernabschnitte($abschnitte));
}


/**
 * Wandelt einen Eintrag aus video-config.php in eine abspielbare Quelle um.
 * Erlaubt: YouTube-Link, Vimeo-Link, direkter https-Link auf .mp4/.webm/.ogg
 * oder ein Dateiname im Ordner videos/ (z.B. 'lektion-05-abschnitt-01.mp4').
 * Alles andere (auch leer/null) ergibt null = Platzhalter.
 *
 * @param mixed $eintrag
 * @return array{typ:string, src:string}|null
 */
function videoQuelle($eintrag, string $basisPfad): ?array
{
    if (!is_string($eintrag)) {
        return null;
    }
    $eintrag = trim($eintrag);
    if ($eintrag === '') {
        return null;
    }
    if (preg_match('~^https?://(?:www\.|m\.)?(?:youtube\.com/(?:watch\?(?:[^#]*&)?v=|embed/|shorts/)|youtu\.be/)([A-Za-z0-9_-]{11})~', $eintrag, $m) === 1) {
        return ['typ' => 'iframe', 'src' => 'https://www.youtube-nocookie.com/embed/' . $m[1]];
    }
    if (preg_match('~^https?://(?:www\.)?vimeo\.com/(?:video/)?([0-9]+)~', $eintrag, $m) === 1) {
        return ['typ' => 'iframe', 'src' => 'https://player.vimeo.com/video/' . $m[1]];
    }
    if (preg_match('~^https://[^\s"\'<>]+\.(?:mp4|webm|ogg)(?:\?[^\s"\'<>]*)?$~i', $eintrag) === 1) {
        return ['typ' => 'datei', 'src' => $eintrag];
    }
    if (preg_match('~^[A-Za-z0-9._/-]+\.(?:mp4|webm|ogg)$~i', $eintrag) === 1 && strpos($eintrag, '..') === false) {
        return ['typ' => 'datei', 'src' => $basisPfad . ltrim($eintrag, '/')];
    }
    return null;
}


/* ------------------------------------------------------------------ Videos aus der Datenbank */

/** Legt die Tabelle lektion_videos an, falls sie fehlt. false = nicht möglich. */
function lektionenVideoTabelle(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS lektion_videos (
                lektion SMALLINT UNSIGNED NOT NULL,
                abschnitt SMALLINT UNSIGNED NOT NULL,
                url VARCHAR(500) NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (lektion, abschnitt)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        return $bereit = true;
    } catch (Throwable $e) {
        error_log('lektionen-lib.php: lektion_videos nicht verfügbar: ' . $e->getMessage());
        return $bereit = false;
    }
}

/**
 * Alle in der Admin gespeicherten Videos: [lektion => [abschnitt => url]] (lektion 0 = Finale).
 * Fehlt die Tabelle oder gibt es einen Fehler, kommt einfach ein leeres Array zurück.
 *
 * @return array<int, array<int, string>>
 */
function lektionenVideosLaden(PDO $pdo): array
{
    $aus = [];
    try {
        foreach ($pdo->query('SELECT lektion, abschnitt, url FROM lektion_videos') as $row) {
            $aus[(int) $row['lektion']][(int) $row['abschnitt']] = (string) $row['url'];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $aus;
}

/**
 * Legt die Videos aus der Datenbank über $videoConfig (= video-config.php).
 * Ein Eintrag aus der Admin gewinnt gegen den Eintrag aus der Datei.
 *
 * @param array<string, mixed> $videoConfig
 * @return array<string, mixed>
 */
function lektionenVideosMergen(array $videoConfig): array
{
    try {
        $db = lektionenVideosLaden(db());
    } catch (Throwable $e) {
        return $videoConfig;
    }
    foreach ($db as $lektion => $abschnitte) {
        foreach ($abschnitte as $nr => $url) {
            if ($lektion === 0) {
                $videoConfig['finale'][$nr] = $url;
            } else {
                $videoConfig['lektionen'][$lektion][$nr] = $url;
            }
        }
    }
    return $videoConfig;
}

/**
 * Speichert die Video-Links einer Lektion (oder der Finalen Wiederholung mit $lektion = 0).
 * Leeres Feld = Video entfernen. Nur Plätze aus $erlaubteNrn werden angenommen; jeder Link muss
 * von videoQuelle() als YouTube-/Vimeo-/Datei-Link erkannt werden.
 *
 * @param array<mixed> $urls  Eingaben, Schlüssel = Abschnittsnummer
 * @param list<int> $erlaubteNrn
 * @return array{gespeichert:int, entfernt:int, fehler:list<string>}
 */
function lektionenVideosSpeichern(PDO $pdo, int $lektion, array $urls, string $basisPfad, array $erlaubteNrn): array
{
    $erg = ['gespeichert' => 0, 'entfernt' => 0, 'fehler' => []];
    foreach ($erlaubteNrn as $nr) {
        $roh = $urls[$nr] ?? '';
        $url = is_string($roh) ? trim($roh) : '';

        if ($url === '') {
            $st = $pdo->prepare('DELETE FROM lektion_videos WHERE lektion = :l AND abschnitt = :a');
            $st->execute(['l' => $lektion, 'a' => $nr]);
            $erg['entfernt'] += $st->rowCount();
            continue;
        }
        if (mb_strlen($url, 'UTF-8') > 500 || videoQuelle($url, $basisPfad) === null) {
            $erg['fehler'][] = 'Platz ' . $nr . ': Das ist kein gültiger Video-Link (erlaubt: YouTube, Vimeo, https-Link auf .mp4/.webm oder ein Dateiname aus dem Ordner videos/).';
            continue;
        }
        $pdo->prepare(
            'INSERT INTO lektion_videos (lektion, abschnitt, url) VALUES (:l, :a, :u)
             ON DUPLICATE KEY UPDATE url = VALUES(url)'
        )->execute(['l' => $lektion, 'a' => $nr, 'u' => $url]);
        $erg['gespeichert']++;
    }
    return $erg;
}

/* ------------------------------------------------------------------ Lernabschnitte für die Admin */

/** Kurze Beschriftung eines Lernabschnitts (Abschnittstitel, sonst erste Zeile des Textes). */
function lektionenAbschnittLabel(array $gruppe): string
{
    $titel = [];
    foreach ($gruppe as $block) {
        if (($block['typ'] ?? 'text') === 'abschnittstitel' && is_string($block['de'] ?? null) && trim($block['de']) !== '') {
            $titel[] = trim($block['de']);
        }
    }
    if ($titel !== []) {
        return implode(' / ', $titel);
    }
    foreach ($gruppe as $block) {
        if (is_string($block['de'] ?? null) && trim($block['de']) !== '') {
            $zeile = strtok(trim($block['de']), "\n");
            return mb_strimwidth(is_string($zeile) ? trim($zeile) : '', 0, 90, '…', 'UTF-8');
        }
    }
    return '';
}

/**
 * Die Lernabschnitte (= Video-Plätze) einer Lektion: Nummer + Beschriftung.
 * Lektionen ohne Absatz-Format haben keine.
 *
 * @return list<array{nr:int, label:string}>
 */
function lektionenLernabschnitte(?array $inhalt): array
{
    $abschnitte = $inhalt['erklaerung']['abschnitte'] ?? null;
    if (!is_array($abschnitte) || $abschnitte === []) {
        return [];
    }
    $aus = [];
    foreach (teileInLernabschnitte($abschnitte) as $i => $gruppe) {
        $aus[] = ['nr' => $i + 1, 'label' => lektionenAbschnittLabel($gruppe)];
    }
    return $aus;
}


/* ------------------------------------------------------------------ Videodateien (Upload vom Computer) */

/** Absoluter Pfad des Video-Ordners (z. B. .../BAC_Application/videos). */
function lektionenVideoOrdner(string $basisPfad): string
{
    return __DIR__ . '/' . trim($basisPfad, '/');
}

/**
 * Dateinamen der Videos, die schon im Ordner videos/ liegen (für die Auswahlliste).
 *
 * @return list<string>
 */
function lektionenVideoDateien(string $basisPfad): array
{
    $ordner = lektionenVideoOrdner($basisPfad);
    if (!is_dir($ordner)) {
        return [];
    }
    $aus = [];
    foreach (scandir($ordner) ?: [] as $name) {
        if (preg_match('~^[A-Za-z0-9._-]+\.(?:mp4|webm|ogg)$~i', $name) === 1) {
            $aus[] = $name;
        }
    }
    sort($aus, SORT_NATURAL | SORT_FLAG_CASE);
    return $aus;
}

/**
 * Nimmt EINE hochgeladene Videodatei an und legt sie im Ordner videos/ ab, unter einem festen Namen
 * (lektion-05-abschnitt-02.mp4 bzw. finale-01.mp4). Erlaubt: .mp4 und .webm, und der Inhalt muss
 * auch wirklich ein Video sein. Eine vorhandene Datei mit demselben Namen wird ersetzt.
 *
 * @param array<string, mixed> $f  ein Eintrag aus $_FILES (name, tmp_name, error, size)
 * @return array{name:string, fehler:string}
 */
function lektionenVideoHochladen(int $lektion, int $nr, array $f, string $basisPfad): array
{
    $fehler = static fn (string $text): array => ['name' => '', 'fehler' => $text];
    $err    = (int) ($f['error'] ?? UPLOAD_ERR_NO_FILE);

    if ($err !== UPLOAD_ERR_OK) {
        if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
            return $fehler('Die Datei ist größer als der Server erlaubt (upload_max_filesize = ' . ini_get('upload_max_filesize') . ').');
        }
        if ($err === UPLOAD_ERR_PARTIAL) {
            return $fehler('Der Upload wurde unterbrochen. Bitte noch einmal versuchen.');
        }
        return $fehler('Der Upload ist fehlgeschlagen (Fehlercode ' . $err . ').');
    }

    $tmp = (string) ($f['tmp_name'] ?? '');
    if ($tmp === '' || !is_uploaded_file($tmp)) {
        return $fehler('Ungültiger Upload.');
    }

    $ext = strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION));
    if ($ext !== 'mp4' && $ext !== 'webm') {
        return $fehler('Nur .mp4 oder .webm ist erlaubt.');
    }

    if (class_exists('finfo')) {
        $mime   = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $erlaubt = $ext === 'mp4'
            ? ['video/mp4', 'video/x-m4v', 'video/quicktime']
            : ['video/webm'];
        if (!in_array($mime, $erlaubt, true)) {
            return $fehler('Die Datei ist kein gültiges ' . strtoupper($ext) . '-Video (erkannt: ' . ($mime !== '' ? $mime : 'unbekannt') . ').');
        }
    }

    $ordner = lektionenVideoOrdner($basisPfad);
    if (!is_dir($ordner) && !@mkdir($ordner, 0755, true) && !is_dir($ordner)) {
        return $fehler('Der Ordner ' . trim($basisPfad, '/') . '/ konnte nicht angelegt werden.');
    }

    // Im Video-Ordner darf nie Code ausgeführt oder der Ordnerinhalt aufgelistet werden.
    $schutz = $ordner . '/.htaccess';
    if (!is_file($schutz)) {
        @file_put_contents(
            $schutz,
            "Options -Indexes\n<FilesMatch \"\\.(php|phtml|phar|php[0-9])$\">\n  Require all denied\n</FilesMatch>\n"
        );
    }

    $name = $lektion === 0
        ? sprintf('finale-%02d.%s', $nr, $ext)
        : sprintf('lektion-%02d-abschnitt-%02d.%s', $lektion, $nr, $ext);

    if (!move_uploaded_file($tmp, $ordner . '/' . $name)) {
        return $fehler('Die Datei konnte nicht in den Ordner ' . trim($basisPfad, '/') . '/ gespeichert werden (Schreibrechte?).');
    }
    return ['name' => $name, 'fehler' => ''];
}


/* ------------------------------------------------------------------ Lektions-Inhalte in der Datenbank */

/** Gehört die Lektionsnummer zum Lehrplan (lehrplan-config.php)? */
function adminLektionImLehrplan(int $nr, array $lehrplan): bool
{
    foreach ($lehrplan['teile'] ?? [] as $teil) {
        foreach ($teil['themen'] ?? [] as $thema) {
            [$von, $bis] = $thema['lessons'] ?? [0, 0];
            if ($nr >= (int) $von && $nr <= (int) $bis) {
                return true;
            }
        }
    }
    return false;
}

/** Legt die Tabelle lektionen_inhalt an, falls sie fehlt. false = nicht möglich. */
function lektionenInhaltTabelle(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS lektionen_inhalt (
                lektion SMALLINT UNSIGNED NOT NULL PRIMARY KEY,
                daten LONGTEXT NOT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        return $bereit = true;
    } catch (Throwable $e) {
        error_log('lektionen-lib.php: lektionen_inhalt nicht verfügbar: ' . $e->getMessage());
        return $bereit = false;
    }
}

/**
 * In der Admin gespeicherte Lektionen: [lektion => Lektionsdaten]. Defekte Einträge werden übersprungen.
 *
 * @return array<int, array<string, mixed>>
 */
function lektionenInhaltLaden(PDO $pdo): array
{
    $aus = [];
    try {
        foreach ($pdo->query('SELECT lektion, daten FROM lektionen_inhalt') as $row) {
            $daten = json_decode((string) $row['daten'], true);
            if (is_array($daten) && isset($daten['title']) && is_string($daten['title']) && trim($daten['title']) !== '') {
                $aus[(int) $row['lektion']] = $daten;
            }
        }
    } catch (Throwable $e) {
        return [];
    }
    return $aus;
}

/**
 * Legt die Lektionen aus der Datenbank über die aus erklaerung-config.php.
 * Eine Lektion aus der Admin ersetzt die Datei-Version der gleichen Nummer komplett.
 *
 * @param array<int, array<string, mixed>> $inhalte
 * @return array<int, array<string, mixed>>
 */
function lektionenInhaltMergen(array $inhalte): array
{
    try {
        $db = lektionenInhaltLaden(db());
    } catch (Throwable $e) {
        return $inhalte;
    }
    foreach ($db as $nr => $daten) {
        $inhalte[$nr] = $daten;
    }
    return $inhalte;
}

/** Speichert (oder ersetzt) eine komplette Lektion. */
function lektionenInhaltSpeichern(PDO $pdo, int $lektion, array $daten): void
{
    $json = json_encode($daten, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $pdo->prepare(
        'INSERT INTO lektionen_inhalt (lektion, daten) VALUES (:l, :d)
         ON DUPLICATE KEY UPDATE daten = VALUES(daten)'
    )->execute(['l' => $lektion, 'd' => $json]);
}

/** Entfernt die Admin-Version einer Lektion; danach gilt wieder die aus erklaerung-config.php. */
function lektionenInhaltLoeschen(PDO $pdo, int $lektion): void
{
    $pdo->prepare('DELETE FROM lektionen_inhalt WHERE lektion = :l')->execute(['l' => $lektion]);
}

/** Leeres Gerüst für eine neue Lektion (Blockformat, damit Video-Plätze entstehen). */
function lektionenLeereLektion(): array
{
    return [
        'title'           => '',
        'lernziele'       => null,
        'wichtigeWoerter' => null,
        'erklaerung'      => ['abschnitte' => []],
        'beispiele'       => null,
        'merke'           => null,
    ];
}

/** Ein neuer, leerer Erklärungs-Baustein vom Typ abschnittstitel | text | merkkasten | tabelle. */
function lektionenNeuerBlock(string $typ): array
{
    switch ($typ) {
        case 'abschnittstitel':
            return ['typ' => 'abschnittstitel', 'de' => '', 'ar' => null];
        case 'merkkasten':
            return ['typ' => 'merkkasten', 'de' => '', 'ar' => null];
        case 'tabelle':
            return ['typ' => 'tabelle', 'spalten' => ['Spalte 1', 'Spalte 2'], 'zeilen' => [['', '']], 'letzteSpalteAr' => false];
        default:
            return ['typ' => 'text', 'de' => '', 'ar' => null];
    }
}

/** Kann eine Tabelle im Editor als "a | b | c"-Text bearbeitet werden, ohne dass etwas verloren geht? */
function lektionenTabelleBearbeitbar(array $b): bool
{
    if (!is_array($b['spalten'] ?? null) || !is_array($b['zeilen'] ?? null) || $b['spalten'] === []) {
        return false;
    }
    $n = count($b['spalten']);
    $zeilen = array_merge([$b['spalten']], $b['zeilen']);
    foreach ($zeilen as $zeile) {
        if (!is_array($zeile) || count($zeile) !== $n) {
            return false;
        }
        foreach ($zeile as $zelle) {
            if (!is_string($zelle) || strpbrk($zelle, "|\n\r") !== false) {
                return false;
            }
        }
    }
    return true;
}
