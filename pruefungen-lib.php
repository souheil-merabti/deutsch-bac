<?php
declare(strict_types=1);

/**
 * Digital Examen: gemeinsame Funktionen für die Admin-Seite (admin-pruefungen.php), die Schülerseite
 * (digital-examen.php) und den geschützten Datei-Abruf (pruefung-datei.php).
 *
 * Pro Stufe (2AS / 3AS) gibt es genau 8 feste Plätze: Semester 1 und 2, je 2 Devoirs und 2 Examen.
 * Jeder Platz hat einen optionalen Titel, eine Prüfungs-PDF, eine optionale Korrektur-PDF und einen
 * Schalter "für Schüler sichtbar". Die PDFs liegen im Ordner pruefungen/ (per .htaccess gesperrt) und
 * werden nur über pruefung-datei.php an eingeloggte Schüler ausgeliefert.
 */

require_once __DIR__ . '/config/database.php';

const PRUEFUNG_ORDNER    = 'pruefungen';
const PRUEFUNG_MAX_BYTES = 30 * 1024 * 1024; // 30 MB pro PDF

/** @return array<string, string> Schlüssel (URL) => Beschriftung */
function pruefungStufen(): array
{
    return ['2as' => '2AS', '3as' => '3AS'];
}

/**
 * Die 8 Plätze in Anzeige-Reihenfolge: je Semester Devoir 1, Devoir 2, Examen 1, Examen 2.
 *
 * @return list<array{key: string, semester: int, typ: string, nr: int}>
 */
function pruefungSlots(): array
{
    $aus = [];
    foreach ([1, 2] as $semester) {
        foreach (['devoir', 'examen'] as $typ) {
            foreach ([1, 2] as $nr) {
                $aus[] = ['key' => 's' . $semester . '-' . $typ . '-' . $nr, 'semester' => $semester, 'typ' => $typ, 'nr' => $nr];
            }
        }
    }
    return $aus;
}

/** Legt die Tabelle pruefungen an, falls sie fehlt. false = nicht möglich. */
function pruefungenTabelle(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS pruefungen (
                id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                stufe CHAR(3) NOT NULL,
                semester TINYINT UNSIGNED NOT NULL,
                typ VARCHAR(10) NOT NULL,
                nr TINYINT UNSIGNED NOT NULL,
                titel VARCHAR(200) NOT NULL DEFAULT '',
                datei VARCHAR(120) NOT NULL DEFAULT '',
                korrektur VARCHAR(120) NOT NULL DEFAULT '',
                veroeffentlicht TINYINT(1) NOT NULL DEFAULT 0,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                UNIQUE KEY uq_pruefung_slot (stufe, semester, typ, nr)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        return $bereit = true;
    } catch (Throwable $e) {
        error_log('pruefungen-lib.php: Tabelle pruefungen nicht verfügbar: ' . $e->getMessage());
        return $bereit = false;
    }
}

/**
 * Alle gespeicherten Plätze einer Stufe, Schlüssel = "s1-devoir-1" usw. Bei Fehler/fehlender Tabelle: [].
 *
 * @return array<string, array{id:int, titel:string, datei:string, korrektur:string, veroeffentlicht:bool}>
 */
function pruefungenLaden(PDO $pdo, string $stufe): array
{
    $aus = [];
    try {
        $st = $pdo->prepare('SELECT id, semester, typ, nr, titel, datei, korrektur, veroeffentlicht FROM pruefungen WHERE stufe = :s');
        $st->execute(['s' => strtoupper($stufe)]);
        foreach ($st->fetchAll() as $r) {
            $aus['s' . (int) $r['semester'] . '-' . (string) $r['typ'] . '-' . (int) $r['nr']] = [
                'id'              => (int) $r['id'],
                'titel'           => (string) $r['titel'],
                'datei'           => (string) $r['datei'],
                'korrektur'       => (string) $r['korrektur'],
                'veroeffentlicht' => (int) $r['veroeffentlicht'] === 1,
            ];
        }
    } catch (Throwable $e) {
        return [];
    }
    return $aus;
}

/** Eine einzelne Prüfung nach ID (für den Datei-Abruf). @return array<string, mixed>|null */
function pruefungNachId(PDO $pdo, int $id): ?array
{
    try {
        $st = $pdo->prepare('SELECT id, stufe, semester, typ, nr, titel, datei, korrektur, veroeffentlicht FROM pruefungen WHERE id = :id LIMIT 1');
        $st->execute(['id' => $id]);
        $r = $st->fetch();
        return is_array($r) ? $r : null;
    } catch (Throwable $e) {
        return null;
    }
}

/** Speichert (oder ersetzt) einen Platz. */
function pruefungSpeichern(
    PDO $pdo,
    string $stufe,
    int $semester,
    string $typ,
    int $nr,
    string $titel,
    string $datei,
    string $korrektur,
    bool $veroeffentlicht
): void {
    $pdo->prepare(
        'INSERT INTO pruefungen (stufe, semester, typ, nr, titel, datei, korrektur, veroeffentlicht)
         VALUES (:st, :se, :ty, :nr, :ti, :da, :ko, :ve)
         ON DUPLICATE KEY UPDATE titel = VALUES(titel), datei = VALUES(datei), korrektur = VALUES(korrektur),
                                 veroeffentlicht = VALUES(veroeffentlicht)'
    )->execute([
        'st' => strtoupper($stufe), 'se' => $semester, 'ty' => $typ, 'nr' => $nr,
        'ti' => $titel, 'da' => $datei, 'ko' => $korrektur, 've' => $veroeffentlicht ? 1 : 0,
    ]);
}

/** Absoluter Pfad des PDF-Ordners; legt ihn samt Sperre (.htaccess) an. null = nicht möglich. */
function pruefungOrdner(): ?string
{
    $ordner = __DIR__ . '/' . PRUEFUNG_ORDNER;
    if (!is_dir($ordner) && !@mkdir($ordner, 0755, true) && !is_dir($ordner)) {
        return null;
    }
    $schutz = $ordner . '/.htaccess';
    if (!is_file($schutz)) {
        @file_put_contents(
            $schutz,
            "# Kein direkter Zugriff: PDFs gibt es nur über pruefung-datei.php (mit Login).\n"
            . "<IfModule mod_authz_core.c>\n  Require all denied\n</IfModule>\n"
            . "<IfModule !mod_authz_core.c>\n  Deny from all\n</IfModule>\nOptions -Indexes\n"
        );
    }
    return $ordner;
}

/** Absoluter Pfad einer gespeicherten PDF (nur harmlose Dateinamen, Datei muss existieren). */
function pruefungDateiPfad(string $name): ?string
{
    if (preg_match('/^[a-z0-9-]+\.pdf$/', $name) !== 1) {
        return null;
    }
    $pfad = __DIR__ . '/' . PRUEFUNG_ORDNER . '/' . $name;
    return is_file($pfad) ? $pfad : null;
}

/** Löscht eine gespeicherte PDF von der Festplatte (nur gültige Namen). */
function pruefungDateiLoeschen(string $name): void
{
    $pfad = pruefungDateiPfad($name);
    if ($pfad !== null) {
        @unlink($pfad);
    }
}

/**
 * Nimmt EINE hochgeladene PDF an und legt sie unter festem Namen ab (z. B. 2as-s1-devoir-1-aufgabe.pdf).
 * Geprüft werden Upload-Fehler, Endung, Größe, MIME-Typ und der PDF-Anfang (%PDF-).
 *
 * @param array<string, mixed> $f   ein Eintrag aus $_FILES (name, tmp_name, error, size)
 * @param string $teil              'aufgabe' oder 'korrektur'
 * @return array{name: string, fehler: string}
 */
function pruefungPdfHochladen(array $f, string $stufe, int $semester, string $typ, int $nr, string $teil): array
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
    if (strtolower(pathinfo((string) ($f['name'] ?? ''), PATHINFO_EXTENSION)) !== 'pdf') {
        return $fehler('Nur PDF-Dateien (.pdf) sind erlaubt.');
    }
    if ((int) ($f['size'] ?? 0) > PRUEFUNG_MAX_BYTES) {
        return $fehler('Die PDF ist größer als ' . (PRUEFUNG_MAX_BYTES / 1048576) . ' MB.');
    }
    if (class_exists('finfo')) {
        $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        if (!in_array($mime, ['application/pdf', 'application/x-pdf'], true)) {
            return $fehler('Die Datei ist keine gültige PDF (erkannt: ' . ($mime !== '' ? $mime : 'unbekannt') . ').');
        }
    }
    $kopf = @file_get_contents($tmp, false, null, 0, 5);
    if ($kopf !== '%PDF-') {
        return $fehler('Die Datei ist keine gültige PDF.');
    }

    $ordner = pruefungOrdner();
    if ($ordner === null) {
        return $fehler('Der Ordner ' . PRUEFUNG_ORDNER . '/ konnte nicht angelegt werden (Schreibrechte?).');
    }
    $teil = $teil === 'korrektur' ? 'korrektur' : 'aufgabe';
    $name = sprintf('%s-s%d-%s-%d-%s.pdf', strtolower($stufe), $semester, $typ, $nr, $teil);

    if (!move_uploaded_file($tmp, $ordner . '/' . $name)) {
        return $fehler('Die Datei konnte nicht gespeichert werden (Schreibrechte für den Ordner ' . PRUEFUNG_ORDNER . '/?).');
    }
    return ['name' => $name, 'fehler' => ''];
}
