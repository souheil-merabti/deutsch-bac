<?php
declare(strict_types=1);
/** 2AS Semester-Prüfungen: 2 pro Semester (1=فرض/Devoir, 2=امتحان/Examen). Tabellen auto-anlegen. */
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/points.php';

function p2asTabellen(PDO $pdo): bool {
    static $ok = null; if ($ok !== null) return $ok;
    try {
        $pdo->exec("CREATE TABLE IF NOT EXISTS pruefungen_2as (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, semester TINYINT UNSIGNED NOT NULL,
            nr TINYINT UNSIGNED NOT NULL, titel VARCHAR(200) NOT NULL DEFAULT '',
            dauer_min INT UNSIGNED NOT NULL DEFAULT 60, aktiv TINYINT(1) NOT NULL DEFAULT 0,
            UNIQUE KEY uq_p2as_slot (semester, nr)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pruefungen_2as_fragen (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, pruefung_id INT UNSIGNED NOT NULL,
            typ VARCHAR(10) NOT NULL DEFAULT 'mc', frage TEXT NOT NULL, optionen TEXT NOT NULL,
            richtig VARCHAR(500) NOT NULL DEFAULT '', punkte DECIMAL(5,2) NOT NULL DEFAULT 1,
            sortierung INT NOT NULL DEFAULT 0, KEY idx_p2as_fragen (pruefung_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        $pdo->exec("CREATE TABLE IF NOT EXISTS pruefungen_2as_ergebnisse (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY, user_id INT UNSIGNED NOT NULL,
            pruefung_id INT UNSIGNED NOT NULL, punkte DECIMAL(6,2) NOT NULL DEFAULT 0,
            max_punkte DECIMAL(6,2) NOT NULL DEFAULT 0, note DECIMAL(5,2) NOT NULL DEFAULT 0,
            zaehlt TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            KEY idx_p2as_erg (user_id, pruefung_id)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4");
        // 4 Plätze sichern
        $ins = $pdo->prepare("INSERT IGNORE INTO pruefungen_2as (semester,nr,titel,dauer_min,aktiv) VALUES (?,?,?,60,0)");
        foreach ([1,2] as $s) foreach ([1,2] as $n) $ins->execute([$s,$n,'']);
        // Beispiel nur wenn noch keine Fragen existieren
        if ((int)$pdo->query("SELECT COUNT(*) FROM pruefungen_2as_fragen")->fetchColumn() === 0) {
            $id = (int)$pdo->query("SELECT id FROM pruefungen_2as WHERE semester=1 AND nr=1")->fetchColumn();
            if ($id > 0) {
                $pdo->prepare("UPDATE pruefungen_2as SET titel=?, dauer_min=15, aktiv=1 WHERE id=?")
                    ->execute(['BEISPIEL – zum Testen (im Admin ändern/löschen)', $id]);
                $f = $pdo->prepare("INSERT INTO pruefungen_2as_fragen (pruefung_id,typ,frage,optionen,richtig,punkte,sortierung) VALUES (?,?,?,?,?,1,?)");
                $beispiele = [
                    ['mc','Wie heißt es richtig? „Ich ___ in Constantine."',"wohne\nwohnst\nwohnt",'wohne'],
                    ['mc','Was ist der Artikel von „Schule"?',"der\ndie\ndas",'die'],
                    ['rf','„Er geht zur Schule" ist richtig.',"Richtig\nFalsch",'Richtig'],
                    ['luecke','Ergänze: Wir ___ Deutsch. (lernen)','', 'lernen'],
                    ['mc','Gestern ___ ich zu Hause.',"bin\nwar\nist",'war'],
                ];
                foreach ($beispiele as $i=>$b) $f->execute([$id,$b[0],$b[1],$b[2],$b[3],$i+1]);
            }
        }
        return $ok = true;
    } catch (Throwable $e) { error_log('pruefungen-2as: '.$e->getMessage()); return $ok = false; }
}
function p2asAlle(PDO $pdo): array {
    try { return $pdo->query("SELECT p.*, (SELECT COUNT(*) FROM pruefungen_2as_fragen f WHERE f.pruefung_id=p.id) AS fragen
        FROM pruefungen_2as p ORDER BY semester, nr")->fetchAll() ?: []; } catch (Throwable $e) { return []; }
}
function p2asEine(PDO $pdo, int $id): ?array {
    try { $st=$pdo->prepare("SELECT * FROM pruefungen_2as WHERE id=?"); $st->execute([$id]);
        $r=$st->fetch(); return is_array($r)?$r:null; } catch (Throwable $e) { return null; }
}
function p2asFragen(PDO $pdo, int $pid): array {
    try { $st=$pdo->prepare("SELECT * FROM pruefungen_2as_fragen WHERE pruefung_id=? ORDER BY sortierung,id");
        $st->execute([$pid]); return $st->fetchAll() ?: []; } catch (Throwable $e) { return []; }
}
function p2asNormal(string $s): string {
    $s = mb_strtolower(trim($s),'UTF-8');
    return trim(preg_replace('/\s+/u',' ', $s) ?? $s, " \t\n\r\0\x0B.,!?;:");
}
/** Reine Logik: Antworten bewerten. @return array{punkte:float,max:float,note:float,details:array} */
function p2asBewerten(array $fragen, array $antworten): array {
    $punkte=0.0; $max=0.0; $details=[];
    foreach ($fragen as $f) {
        $p=(float)$f['punkte']; $max+=$p;
        $gegeben=(string)($antworten[(int)$f['id']] ?? '');
        $ok = p2asNormal($gegeben) !== '' && p2asNormal($gegeben) === p2asNormal((string)$f['richtig']);
        if ($ok) $punkte+=$p;
        $details[]=['frage'=>$f,'gegeben'=>$gegeben,'ok'=>$ok];
    }
    $note = $max>0 ? round($punkte/$max*20,2) : 0.0;
    return ['punkte'=>$punkte,'max'=>$max,'note'=>$note,'details'=>$details];
}
function p2asErstesErgebnis(PDO $pdo,int $uid,int $pid): ?array {
    try { $st=$pdo->prepare("SELECT * FROM pruefungen_2as_ergebnisse WHERE user_id=? AND pruefung_id=? AND zaehlt=1 ORDER BY id LIMIT 1");
        $st->execute([$uid,$pid]); $r=$st->fetch(); return is_array($r)?$r:null; } catch (Throwable $e){return null;}
}
/** Ergebnis speichern; nur erster Versuch zählt für 2AS-Punkte. */
function p2asSpeichern(PDO $pdo,int $uid,array $pruefung,array $bew): bool {
    $erst = p2asErstesErgebnis($pdo,$uid,(int)$pruefung['id']) === null;
    $pdo->prepare("INSERT INTO pruefungen_2as_ergebnisse (user_id,pruefung_id,punkte,max_punkte,note,zaehlt) VALUES (?,?,?,?,?,?)")
        ->execute([$uid,(int)$pruefung['id'],$bew['punkte'],$bew['max'],$bew['note'],$erst?1:0]);
    if ($erst) {
        punkteBereichSpalteSichern($pdo);
        $lektion = 900 + (int)$pruefung['semester']*10 + (int)$pruefung['nr'];
        try { $pdo->prepare("INSERT INTO exercise_results (user_id,bereich,thema,lektion,best_score,max_score,attempts)
                VALUES (?,'2as','pruefung-2as',?,?,?,1)
                ON DUPLICATE KEY UPDATE best_score=VALUES(best_score), max_score=VALUES(max_score), attempts=attempts+1")
            ->execute([$uid,$lektion,(int)round($bew['punkte']*10),(int)round($bew['max']*10)]); }
        catch (Throwable $e) { error_log('p2as Punkte: '.$e->getMessage()); }
    }
    return $erst;
}
