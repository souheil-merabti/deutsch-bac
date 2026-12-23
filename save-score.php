<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/points.php';

header('Content-Type: application/json; charset=utf-8');

function respond(int $code, array $data): void
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Nur POST + JSON (JSON-Content-Type kann von fremden Seiten nicht ohne Preflight gesendet werden)
if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    respond(405, ['ok' => false, 'error' => 'method']);
}
if (stripos($_SERVER['CONTENT_TYPE'] ?? '', 'application/json') !== 0) {
    respond(415, ['ok' => false, 'error' => 'content-type']);
}

$user = currentUser();
if (!$user || empty($user['id'])) {
    respond(401, ['ok' => false, 'error' => 'auth']);
}
$userId = (int) $user['id'];

$body    = json_decode((string) file_get_contents('php://input'), true);
$themaKey = is_array($body) ? (string) ($body['thema'] ?? '') : '';
$lektion  = is_array($body) ? (int) ($body['lektion'] ?? 0) : 0;
$score    = is_array($body) ? (int) ($body['score'] ?? -1) : -1;
// Bereich: nur '3as' / '2as', Standard '3as' (alte Aufrufe ohne bereich).
$bereich  = punkteBereichNormalisieren(is_array($body) ? (string) ($body['bereich'] ?? '3as') : '3as') ?? '3as';
if ($bereich === '2as' && $themaKey === '') {
    $themaKey = '2as';
}

if (!preg_match('/^[a-z0-9\-]{1,100}$/i', $themaKey) || $lektion < 1 || $score < 0) {
    respond(400, ['ok' => false, 'error' => 'input']);
}

// Maximale Punktzahl serverseitig aus der Übungs-Config berechnen.
$max = 0;
if ($bereich === '2as') {
    // Gleiche Zählung wie 2as-uebungen-digital.php: Zuordnung = Anzahl Lösungen,
    // schreiben/selbstkontrolle = keine Punkte, sonst Anzahl der Items.
    $config2as = require __DIR__ . '/uebungen-2as-config.php';
    $uebungen2as = $config2as[$lektion]['uebungen'] ?? null;
    if ($uebungen2as === null) {
        respond(404, ['ok' => false, 'error' => 'lesson']);
    }
    foreach ($uebungen2as as $u) {
        $typ = (string) ($u['typ'] ?? '');
        if ($typ === 'zuordnung') {
            $max += count($u['loesung'] ?? []);
        } elseif ($typ !== 'schreiben' && $typ !== 'selbstkontrolle') {
            $max += count($u['items'] ?? []);
        }
    }
    if ($max <= 0) {
        respond(404, ['ok' => false, 'error' => 'lesson']);
    }
} else {
    // Gleiche Zählung wie uebung.php
    $config = require __DIR__ . '/uebungen-lektion-config.php';
    $ex = $config[$lektion] ?? null;
    if ($ex === null) {
        respond(404, ['ok' => false, 'error' => 'lesson']);
    }
    foreach (['multiple_choice', 'richtig_falsch', 'lueckentext', 'kurze_antwort', 'satzbildung'] as $k) {
        $max += count($ex[$k] ?? []);
    }
    $max += count($ex['zuordnung']['left'] ?? []);
    $max += count($ex['textverstaendnis']['rf'] ?? []) + count($ex['textverstaendnis']['fragen'] ?? []);
    if (!empty($ex['schreibaufgabe']['pruefpunkte'])) {
        $max += count($ex['schreibaufgabe']['pruefpunkte']) + 1; // +1 fuer die Wortzahl
    }
}

if ($score > $max) {
    $score = $max; // nie mehr als das Maximum
}

// PDO-Verbindung aus config/database.php
$pdo = db();

// Spalte bereich + Unique-Key automatisch sichern (alte Punkte = 3as).
punkteBereichSpalteSichern($pdo);

try {
    $stmt = $pdo->prepare(
        'INSERT INTO exercise_results (user_id, bereich, thema, lektion, best_score, max_score, attempts)
         VALUES (:uid, :bereich, :thema, :lektion, :score, :max, 1)
         ON DUPLICATE KEY UPDATE
           attempts   = attempts + 1,
           best_score = GREATEST(best_score, VALUES(best_score)),
           max_score  = VALUES(max_score)'
    );
    $stmt->execute([
        ':uid'     => $userId,
        ':bereich' => $bereich,
        ':thema'   => $themaKey,
        ':lektion' => $lektion,
        ':score'   => $score,
        ':max'     => $max,
    ]);
} catch (Throwable $e) {
    if ($bereich !== '3as') {
        respond(500, ['ok' => false, 'error' => 'db']);
    }
    // Notfall (Spalte bereich konnte nicht angelegt werden): wie früher speichern.
    $stmt = $pdo->prepare(
        'INSERT INTO exercise_results (user_id, thema, lektion, best_score, max_score, attempts)
         VALUES (:uid, :thema, :lektion, :score, :max, 1)
         ON DUPLICATE KEY UPDATE
           attempts   = attempts + 1,
           best_score = GREATEST(best_score, VALUES(best_score)),
           max_score  = VALUES(max_score)'
    );
    $stmt->execute([
        ':uid'     => $userId,
        ':thema'   => $themaKey,
        ':lektion' => $lektion,
        ':score'   => $score,
        ':max'     => $max,
    ]);
}

// Bestes Ergebnis und Gesamtpunkte nur für diesen Bereich.
try {
    $stmt = $pdo->prepare('SELECT best_score FROM exercise_results WHERE user_id = :uid AND bereich = :bereich AND lektion = :lektion');
    $stmt->execute([':uid' => $userId, ':bereich' => $bereich, ':lektion' => $lektion]);
    $best = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(best_score), 0) FROM exercise_results WHERE user_id = :uid AND bereich = :bereich');
    $stmt->execute([':uid' => $userId, ':bereich' => $bereich]);
    $total = (int) $stmt->fetchColumn();
} catch (Throwable $e) {
    $stmt = $pdo->prepare('SELECT best_score FROM exercise_results WHERE user_id = :uid AND lektion = :lektion');
    $stmt->execute([':uid' => $userId, ':lektion' => $lektion]);
    $best = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare('SELECT COALESCE(SUM(best_score), 0) FROM exercise_results WHERE user_id = :uid');
    $stmt->execute([':uid' => $userId]);
    $total = (int) $stmt->fetchColumn();
}

respond(200, [
    'ok'       => true,
    'bereich'  => $bereich,
    'score'    => $score,
    'max'      => $max,
    'best'     => $best,
    'isRecord' => $score >= $best && $score > 0,
    'total'    => $total,
]);