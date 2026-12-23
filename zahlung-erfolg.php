<?php
declare(strict_types=1);

/**
 * Rueckkehr von Chargily nach der Online-Zahlung.
 * Prueft den Zahlungsstatus per API und schaltet den Kurs SOFORT frei,
 * wenn bezahlt wurde. (Der Webhook macht dasselbe auf dem Server –
 * diese Seite sorgt dafuer, dass es auch auf localhost funktioniert.)
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/chargily.php';

requireAuth('login.php');

$user   = currentUser();
$userId = (int) ($user['id'] ?? 0);
$kaufId = (int) ($_GET['kauf'] ?? 0);

$bezahlt = false;
$kurs    = '';
try {
    $pdo = db();
    if (kaeufeTabelleBereit($pdo) && $kaufId > 0) {
        $st = $pdo->prepare('SELECT * FROM kaeufe WHERE id = :id AND user_id = :uid LIMIT 1');
        $st->execute(['id' => $kaufId, 'uid' => $userId]);
        $kauf = $st->fetch(PDO::FETCH_ASSOC);
        if ($kauf !== false) {
            $kurs = (string) $kauf['kurs'];
            if (($kauf['status'] ?? '') === 'bezahlt') {
                $bezahlt = true;
            } elseif (!empty($kauf['externe_id'])) {
                $status = chargilyCheckoutStatus((string) $kauf['externe_id']);
                if ($status === 'paid') {
                    kaufAlsBezahltSetzen($kaufId);
                    $bezahlt = true;
                }
            }
        }
    }
} catch (Throwable $e) {
    error_log('zahlung-erfolg.php: ' . $e->getMessage());
}

$ziel = $kurs === '2as' ? '2as-lektionen.php' : 'bac-erklaerung.php';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Zahlung — Deutsch Bac</title>
<script src="assets/theme-init.js"></script>
<link rel="stylesheet" href="assets/style.css">
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --green:#0E4A2F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); }
.box{ max-width:520px; margin:48px auto; background:#fff; border:1px solid var(--line); border-radius:16px; padding:32px 26px; text-align:center; line-height:1.6; }
.icon{ font-size:44px; margin-bottom:10px; }
h1{ font-size:21px; margin-bottom:8px; }
p{ color:var(--ink-soft); font-size:15px; }
.btn{ display:inline-block; margin-top:20px; background:var(--prussian); color:#fff; font-weight:700; padding:12px 22px; border-radius:10px; text-decoration:none; }
.btn:hover{ background:var(--prussian-2); }
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="box">
  <?php if ($bezahlt): ?>
    <div class="icon">✅</div>
    <h1>Zahlung erhalten – Kurs freigeschaltet!</h1>
    <p>Alle Videos, Erklärungen und Übungen deines Kurses sind jetzt für 12 Monate offen. Viel Erfolg beim Lernen!</p>
    <a class="btn" href="<?= htmlspecialchars($ziel, ENT_QUOTES, 'UTF-8') ?>">Zu den Lektionen</a>
  <?php else: ?>
    <div class="icon">⏳</div>
    <h1>Zahlung wird noch geprüft</h1>
    <p>Deine Zahlung ist bei uns noch nicht als „bezahlt“ angekommen. Warte einen Moment und lade diese Seite neu. Falls du abgebrochen hast, kannst du es auf der Kaufseite erneut versuchen.</p>
    <a class="btn" href="kaufen.php">Zur Kaufseite</a>
  <?php endif; ?>
</div>
</body>
</html>
