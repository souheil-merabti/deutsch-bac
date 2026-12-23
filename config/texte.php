<?php
declare(strict_types=1);

/**
 * Lektions-Texte (neues Lektions-Modell ab 2026-12-06):
 *
 * Eine Lektion kann EINEN Lesetext haben (statt Lernziele / Woerter /
 * 5 Abschnitte / Beispiele / Merke). Dazu gehoeren genau 2 Videos:
 *   Video 1 = Text lesen + Wortschatz erklaeren
 *   Video 2 = Fragen zum Text beantworten (siehe Textverstaendnis-Uebungen)
 *
 * Die Texte liegen in der Datenbank (Tabelle "lektionstexte"), damit der
 * Lehrer sie im Admin-Bereich selbst bearbeiten kann (admin-texte.php).
 * Gibt es fuer eine Lektion keinen Datenbank-Text, gilt der alte Inhalt
 * aus erklaerung-config.php weiter – ausser Lektion 1: Fuer sie ist der
 * Wirtschafts-Text als Standard hinterlegt (lektionTextStandard()).
 */

require_once __DIR__ . '/database.php';

function texteTabelleBereit(PDO $pdo): bool
{
    static $bereit = null;
    if ($bereit !== null) {
        return $bereit;
    }
    try {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS lektionstexte (
                lektion INT NOT NULL PRIMARY KEY,
                titel VARCHAR(255) NOT NULL DEFAULT '',
                text MEDIUMTEXT NOT NULL,
                aktualisiert_am TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
        );
        $bereit = true;
    } catch (Throwable $e) {
        error_log('texte.php: Tabelle lektionstexte nicht bereit: ' . $e->getMessage());
        $bereit = false;
    }
    return $bereit;
}

/**
 * Fest hinterlegter Standard-Text (greift nur, solange kein Text in der
 * Datenbank gespeichert ist). Lektion 1: "Die deutsche Wirtschaft"
 * (von Lucas am 2026-12-06 so festgelegt – ersetzt den Geografie-Inhalt).
 *
 * @return array{titel:string, text:string}|null
 */
function lektionTextStandard(int $lektion): ?array
{
    if ($lektion !== 1) {
        return null;
    }
    return [
        'titel' => 'Die deutsche Wirtschaft',
        'text'  => "Deutschland ist die größte Volkswirtschaft in der Europäischen Union und die drittgrößte der Welt.\n\n"
            . "Deutschland ist Exportweltmeister: Das Warenexportvolumen liegt bei 786 Milliarden Euro (2005). Wichtigste Handelspartner: Frankreich (10,3%), USA (8,8%), Großbritannien (8,3%), Italien (7,1%).\n\n"
            . "Die wichtigsten Industriebranchen sind: Automobilbau, Maschinenbau, Elektrotechnik, Chemie, Umwelttechnologie, Feinmechanik, Optik, Medizintechnik, Biotechnologie, Luft- und Raumfahrt, Logistik.\n\n"
            . "Deutschland ist ein attraktiver Standort für ausländische Investoren. Die 500 größten Firmen der Welt sind präsent, insgesamt 22000 ausländische Firmen mit 2,7 Millionen Mitarbeitern.\n\n"
            . "Deutschland verfügt über eine hoch entwickelte und dynamisch wachsende Infrastruktur. Das Schienennetz der Bahn umfasst 36000 km, das Straßennetz 230000 km. Das Land verfügt über eins der weltweit modernsten Telefon- und Kommunikationsnetze.\n\n"
            . "Etwa zwei Drittel aller global führenden Branchenmessen finden in Deutschland statt (ca. 140 internationale Messen).",
    ];
}

/**
 * Wirksamer Text einer Lektion: Datenbank zuerst, sonst Standard, sonst null.
 *
 * @return array{titel:string, text:string, quelle:string}|null
 */
function lektionsText(int $lektion): ?array
{
    try {
        $pdo = db();
        if (texteTabelleBereit($pdo)) {
            $st = $pdo->prepare('SELECT titel, text FROM lektionstexte WHERE lektion = :l LIMIT 1');
            $st->execute(['l' => $lektion]);
            $row = $st->fetch();
            if ($row && trim((string) $row['text']) !== '') {
                return ['titel' => (string) $row['titel'], 'text' => (string) $row['text'], 'quelle' => 'datenbank'];
            }
        }
    } catch (Throwable $e) {
        error_log('texte.php: Text laden fehlgeschlagen: ' . $e->getMessage());
    }
    $standard = lektionTextStandard($lektion);
    if ($standard !== null) {
        return $standard + ['quelle' => 'standard'];
    }
    return null;
}

/** Steht fuer die Lektion ein Text in der DATENBANK? (Admin-Status) */
function lektionsTextInDatenbank(int $lektion): bool
{
    try {
        $pdo = db();
        if (!texteTabelleBereit($pdo)) {
            return false;
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM lektionstexte WHERE lektion = :l');
        $st->execute(['l' => $lektion]);
        return (int) $st->fetchColumn() > 0;
    } catch (Throwable $e) {
        error_log('texte.php: Status-Pruefung fehlgeschlagen: ' . $e->getMessage());
        return false;
    }
}

function lektionsTextSpeichern(int $lektion, string $titel, string $text): bool
{
    try {
        $pdo = db();
        if (!texteTabelleBereit($pdo)) {
            return false;
        }
        $st = $pdo->prepare(
            'INSERT INTO lektionstexte (lektion, titel, text) VALUES (:l, :t, :x)
             ON DUPLICATE KEY UPDATE titel = VALUES(titel), text = VALUES(text)'
        );
        return $st->execute(['l' => $lektion, 't' => $titel, 'x' => $text]);
    } catch (Throwable $e) {
        error_log('texte.php: Text speichern fehlgeschlagen: ' . $e->getMessage());
        return false;
    }
}

function lektionsTextLoeschen(int $lektion): bool
{
    try {
        $pdo = db();
        if (!texteTabelleBereit($pdo)) {
            return false;
        }
        $st = $pdo->prepare('DELETE FROM lektionstexte WHERE lektion = :l');
        return $st->execute(['l' => $lektion]);
    } catch (Throwable $e) {
        error_log('texte.php: Text loeschen fehlgeschlagen: ' . $e->getMessage());
        return false;
    }
}
