<?php
declare(strict_types=1);

/**
 * Punkte-Helfer für Deutsch Bac — Punkte getrennt nach 3AS und 2AS.
 *
 * Quelle: Tabelle exercise_results (pro User, Bereich und Lektion wird die
 * BESTE Punktzahl gespeichert). Die Spalte `bereich` ('3as' / '2as') wird
 * automatisch angelegt, falls sie noch fehlt (alte Einträge = '3as'),
 * damit nichts von Hand in phpMyAdmin gemacht werden muss.
 *
 * Alle Funktionen geben immer gültige Werte zurück (auch wenn die Tabelle
 * noch nicht existiert), damit Header und Profil niemals abstürzen.
 */

/** Nur '3as' oder '2as' zulassen, sonst null (= alle Bereiche). */
function punkteBereichNormalisieren(?string $bereich): ?string
{
    $bereich = strtolower(trim((string) $bereich));
    return in_array($bereich, ['3as', '2as'], true) ? $bereich : null;
}

/**
 * Stellt sicher, dass exercise_results die Spalte `bereich` hat und dass
 * 3AS-Lektion 1 und 2AS-Lektion 1 sich nicht überschreiben
 * (Unique-Key auf user_id + bereich + lektion).
 *
 * Läuft nur auf MySQL; Fehler werden abgefangen (Seite stürzt nie ab).
 * Rückgabe: true, wenn die Spalte danach vorhanden ist.
 */
function punkteBereichSpalteSichern(PDO $pdo): bool
{
    static $ergebnis = null;
    if ($ergebnis !== null) {
        return $ergebnis;
    }
    $ergebnis = false;

    try {
        if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
            return $ergebnis; // Tests/andere DB: nichts migrieren
        }

        // Tabelle fehlt ganz? Dann gleich richtig anlegen.
        $stmt = $pdo->query("SHOW TABLES LIKE 'exercise_results'");
        if (!$stmt || $stmt->fetchColumn() === false) {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS exercise_results (
                    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
                    user_id INT UNSIGNED NOT NULL,
                    bereich VARCHAR(4) NOT NULL DEFAULT '3as',
                    thema VARCHAR(100) NOT NULL DEFAULT '',
                    lektion INT NOT NULL,
                    best_score INT NOT NULL DEFAULT 0,
                    max_score INT NOT NULL DEFAULT 0,
                    attempts INT NOT NULL DEFAULT 0,
                    PRIMARY KEY (id),
                    UNIQUE KEY uniq_user_bereich_lektion (user_id, bereich, lektion)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4"
            );
            return $ergebnis = true;
        }

        // Spalte bereich anlegen, falls sie fehlt (alte Einträge werden '3as').
        $stmt = $pdo->query("SHOW COLUMNS FROM exercise_results LIKE 'bereich'");
        if (!$stmt || $stmt->fetchColumn() === false) {
            $pdo->exec("ALTER TABLE exercise_results ADD COLUMN bereich VARCHAR(4) NOT NULL DEFAULT '3as'");
        }
        // Sicherheit: leere/ungültige Werte als 3as zählen.
        $pdo->exec("UPDATE exercise_results SET bereich = '3as' WHERE bereich NOT IN ('3as', '2as')");

        // Unique-Keys prüfen.
        $keys = []; // Key_name => ['unique' => bool, 'cols' => [..]]
        $stmt = $pdo->query('SHOW INDEX FROM exercise_results');
        foreach (($stmt ? $stmt->fetchAll() : []) as $idx) {
            $name = (string) $idx['Key_name'];
            $keys[$name]['unique'] = ((int) $idx['Non_unique'] === 0);
            $keys[$name]['cols'][(int) $idx['Seq_in_index']] = (string) $idx['Column_name'];
        }
        foreach ($keys as $name => $key) {
            ksort($keys[$name]['cols']);
            $keys[$name]['cols'] = array_values($keys[$name]['cols']);
        }

        $hatBereichUnique = false;
        foreach ($keys as $key) {
            if ($key['unique'] && $key['cols'] === ['user_id', 'bereich', 'lektion']) {
                $hatBereichUnique = true;
            }
        }

        // Zusammengesetzter Primary Key ohne bereich (z. B. user_id+lektion):
        // durch user_id+bereich+lektion ersetzen, sonst überschreibt 2AS die 3AS.
        if (isset($keys['PRIMARY'])
            && in_array('user_id', $keys['PRIMARY']['cols'], true)
            && in_array('lektion', $keys['PRIMARY']['cols'], true)
            && !in_array('bereich', $keys['PRIMARY']['cols'], true)
        ) {
            try {
                $pdo->exec('ALTER TABLE exercise_results DROP PRIMARY KEY, ADD PRIMARY KEY (user_id, bereich, lektion)');
                $hatBereichUnique = true;
                unset($keys['PRIMARY']);
            } catch (Throwable $e) {
                // Weiter unten wird es mit einem Unique-Key versucht.
            }
        }

        if (!$hatBereichUnique) {
            try {
                $pdo->exec('ALTER TABLE exercise_results ADD UNIQUE KEY uniq_user_bereich_lektion (user_id, bereich, lektion)');
                $hatBereichUnique = true;
            } catch (Throwable $e) {
                // Z. B. doppelte Zeilen: dann bleibt der alte Key; save-score.php
                // speichert 2AS mit thema='2as', damit nichts überschrieben wird.
            }
        }

        // Alte Unique-Keys ohne bereich entfernen, die 2AS sonst auf die
        // 3AS-Zeile umlenken würden (z. B. nur user_id+lektion).
        if ($hatBereichUnique) {
            foreach ($keys as $name => $key) {
                if ($name === 'PRIMARY' || !$key['unique']) {
                    continue;
                }
                if (in_array('user_id', $key['cols'], true)
                    && in_array('lektion', $key['cols'], true)
                    && !in_array('bereich', $key['cols'], true)
                ) {
                    try {
                        $pdo->exec('ALTER TABLE exercise_results DROP INDEX `' . str_replace('`', '', $name) . '`');
                    } catch (Throwable $e) {
                        // Nicht schlimm: thema='2as' trennt die Zeilen trotzdem,
                        // solange der alte Key thema enthält.
                    }
                }
            }
        }

        $ergebnis = true;
    } catch (Throwable $e) {
        $ergebnis = false;
    }

    return $ergebnis;
}

/**
 * Baut die Zusammenfassung aus DB-Zeilen (reine Logik, testbar).
 * Zeilen ohne bereich zählen als '3as'.
 *
 * @param list<array<string,mixed>> $rows
 * @return array{total:int, max:int, lessons:int, items:list<array{thema:string, lektion:int, bereich:string, best:int, max:int, attempts:int}>}
 */
function punkteSummaryAusZeilen(array $rows, ?string $bereich = null): array
{
    $bereich = punkteBereichNormalisieren($bereich);
    $summary = ['total' => 0, 'max' => 0, 'lessons' => 0, 'items' => []];

    foreach ($rows as $row) {
        $rowBereich = punkteBereichNormalisieren((string) ($row['bereich'] ?? '3as')) ?? '3as';
        if ($bereich !== null && $rowBereich !== $bereich) {
            continue;
        }
        $best = (int) ($row['best_score'] ?? 0);
        $max  = (int) ($row['max_score'] ?? 0);
        $summary['items'][] = [
            'thema'    => (string) ($row['thema'] ?? ''),
            'lektion'  => (int) ($row['lektion'] ?? 0),
            'bereich'  => $rowBereich,
            'best'     => $best,
            'max'      => $max,
            'attempts' => (int) ($row['attempts'] ?? 0),
        ];
        $summary['total'] += $best;
        $summary['max']   += $max;
    }
    $summary['lessons'] = count($summary['items']);
    return $summary;
}

/**
 * Punkte eines Users. Mit $bereich ('3as'/'2as') nur dieser Bereich,
 * ohne Bereich wie bisher die Gesamtpunkte (3AS + 2AS).
 *
 * @return array{total:int, max:int, lessons:int, items:list<array{thema:string, lektion:int, bereich:string, best:int, max:int, attempts:int}>}
 */
function getUserPointsSummary(PDO $pdo, int $userId, ?string $bereich = null): array
{
    try {
        punkteBereichSpalteSichern($pdo);
        try {
            $stmt = $pdo->prepare(
                'SELECT thema, lektion, bereich, best_score, max_score, attempts
                 FROM exercise_results
                 WHERE user_id = :uid
                 ORDER BY bereich ASC, lektion ASC'
            );
            $stmt->execute(['uid' => $userId]);
            $rows = $stmt->fetchAll();
        } catch (Throwable $e) {
            // Spalte bereich fehlt noch (Migration nicht möglich): alte Abfrage,
            // alle Zeilen zählen als 3AS.
            $stmt = $pdo->prepare(
                'SELECT thema, lektion, best_score, max_score, attempts
                 FROM exercise_results
                 WHERE user_id = :uid
                 ORDER BY lektion ASC'
            );
            $stmt->execute(['uid' => $userId]);
            $rows = $stmt->fetchAll();
        }
        return punkteSummaryAusZeilen(is_array($rows) ? $rows : [], $bereich);
    } catch (Throwable $e) {
        return ['total' => 0, 'max' => 0, 'lessons' => 0, 'items' => []];
    }
}

/**
 * Punkte getrennt für beide Bereiche (für das Profil).
 *
 * @return array{'3as':array, '2as':array}
 */
function getUserPointsByBereich(PDO $pdo, int $userId): array
{
    return [
        '3as' => getUserPointsSummary($pdo, $userId, '3as'),
        '2as' => getUserPointsSummary($pdo, $userId, '2as'),
    ];
}

/**
 * Platz eines Users in der Rangliste eines Bereichs (1 = Erster).
 * null, wenn er in diesem Bereich noch keine Punkte hat oder ein Fehler auftritt.
 */
function punkteRangImBereich(PDO $pdo, int $userId, string $bereich): ?int
{
    $bereich = punkteBereichNormalisieren($bereich);
    if ($bereich === null) {
        return null;
    }
    try {
        punkteBereichSpalteSichern($pdo);
        $stmt = $pdo->prepare(
            'SELECT COALESCE(SUM(best_score), 0) FROM exercise_results
             WHERE user_id = :uid AND bereich = :bereich'
        );
        $stmt->execute(['uid' => $userId, 'bereich' => $bereich]);
        $meine = (int) $stmt->fetchColumn();
        if ($meine <= 0) {
            return null;
        }
        $stmt = $pdo->prepare(
            'SELECT COUNT(*) + 1 FROM (
                 SELECT user_id, SUM(best_score) AS punkte
                 FROM exercise_results WHERE bereich = :bereich GROUP BY user_id
             ) AS t WHERE t.punkte > :meine'
        );
        $stmt->bindValue(':bereich', $bereich);
        $stmt->bindValue(':meine', $meine, PDO::PARAM_INT);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    } catch (Throwable $e) {
        return null;
    }
}
