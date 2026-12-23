<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';

$istAr = currentLanguage() === 'ar';
$T = $istAr ? [
    'titel' => 'نسيت كلمة المرور', 'unter' => 'أدخل بريدك الإلكتروني وسنرسل لك رابطًا لتعيين كلمة مرور جديدة.',
    'email' => 'البريد الإلكتروني', 'knopf' => 'إرسال رابط إعادة التعيين',
    'ok' => 'إذا كان هذا البريد مسجلًا عندنا، ستصلك رسالة فيها رابط إعادة التعيين. تحقق أيضًا من مجلد الرسائل غير المرغوبة.',
    'zurueck' => 'العودة إلى تسجيل الدخول',
] : [
    'titel' => 'Passwort vergessen', 'unter' => 'Gib deine E-Mail-Adresse ein, wir senden dir einen Link für ein neues Passwort.',
    'email' => 'E-Mail-Adresse', 'knopf' => 'Link zum Zurücksetzen senden',
    'ok' => 'Wenn diese E-Mail bei uns registriert ist, erhältst du eine Nachricht mit dem Link. Prüfe auch den Spam-Ordner.',
    'zurueck' => 'Zurück zur Anmeldung',
];
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$gesendet = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_validate();
    $email = strtolower(trim((string) ($_POST['email'] ?? '')));
    if (isValidEmail($email)) {
        try {
            $pdo = db();
            $pdo->exec('CREATE TABLE IF NOT EXISTS passwort_resets (
                id INT AUTO_INCREMENT PRIMARY KEY,
                user_id INT NOT NULL,
                token_hash CHAR(64) NOT NULL,
                laeuft_ab DATETIME NOT NULL,
                benutzt TINYINT(1) NOT NULL DEFAULT 0,
                erstellt_am DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_token (token_hash)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            $stmt = $pdo->prepare('SELECT id, name FROM users WHERE email = :email LIMIT 1');
            $stmt->execute(['email' => $email]);
            $user = $stmt->fetch();
            if ($user) {
                $token = bin2hex(random_bytes(32));
                $ins = $pdo->prepare('INSERT INTO passwort_resets (user_id, token_hash, laeuft_ab)
                                      VALUES (:uid, :hash, DATE_ADD(NOW(), INTERVAL 1 HOUR))');
                $ins->execute(['uid' => (int) $user['id'], 'hash' => hash('sha256', $token)]);
                $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                    || (string) ($_SERVER['SERVER_PORT'] ?? '') === '443'
                    || strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
                $basis = ($https ? 'https' : 'http') . '://' . (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
                $pfad = rtrim(str_replace('\\', '/', dirname((string) ($_SERVER['SCRIPT_NAME'] ?? '/'))), '/');
                $link = $basis . $pfad . '/passwort-neu.php?token=' . $token;
                $betreff = 'Deutsch Bac – Passwort zurücksetzen / إعادة تعيين كلمة المرور';
                $text = "Hallo " . $user['name'] . ",\n\n"
                    . "du hast ein neues Passwort für Deutsch Bac angefordert.\n"
                    . "Klicke auf diesen Link (1 Stunde gültig):\n$link\n\n"
                    . "Wenn du das nicht warst, ignoriere diese E-Mail.\n\n"
                    . "مرحبًا، طلبت كلمة مرور جديدة في Deutsch Bac. الرابط صالح لمدة ساعة واحدة:\n$link\n";
                @mail($email, '=?UTF-8?B?' . base64_encode($betreff) . '?=', $text,
                    "From: Deutsch Bac <noreply@" . preg_replace('/^www\./', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost')) . ">\r\n"
                    . "Content-Type: text/plain; charset=UTF-8\r\n");
            }
        } catch (Throwable $ex) {
            // Immer dieselbe Antwort zeigen, damit man keine E-Mails erraten kann
        }
    }
    $gesendet = true;
}
?>
<!DOCTYPE html>
<html lang="<?= $istAr ? 'ar' : 'de' ?>" dir="<?= $istAr ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $e($T['titel']) ?> — Deutsch Bac</title>
<style>
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:Inter,system-ui,-apple-system,"Segoe UI",sans-serif; background:#EEF2F8; color:#16283F;
  min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:32px 16px; }
.brand{ display:flex; align-items:center; gap:12px; margin-bottom:28px; text-decoration:none; color:#16283F; }
.brand-mark{ width:44px; height:44px; border-radius:12px; background:#0A53FF; position:relative; flex:none; }
.brand-mark::before{ content:""; position:absolute; top:9px; left:9px; width:9px; height:9px; border-radius:50%; background:#F5B301; }
.brand-mark::after{ content:""; position:absolute; left:9px; bottom:11px; width:26px; height:5px; border-radius:99px; background:#fff; transform:rotate(-18deg); }
.brand-name{ font-size:26px; font-weight:800; letter-spacing:-.02em; }
.card{ width:100%; max-width:440px; background:#fff; border-radius:24px; padding:40px 36px;
  box-shadow:0 24px 60px rgba(22,40,63,.12); }
h1{ font-size:27px; font-weight:800; text-align:center; letter-spacing:-.02em; }
.sub{ text-align:center; color:#55677E; margin:10px 0 28px; font-size:15px; line-height:1.55; }
label{ display:block; font-size:13.5px; font-weight:700; margin:0 0 8px; }
input{ width:100%; padding:15px 16px; border:1.5px solid #D8E1EE; border-radius:14px; font-size:15.5px;
  background:#F7FAFF; outline:none; transition:border-color .15s ease, background .15s ease; }
input:focus{ border-color:#0A66C2; background:#fff; }
.btn{ width:100%; padding:17px; border:none; border-radius:999px; margin-top:22px;
  background:#0A66C2; color:#fff; font-size:16px; font-weight:700; cursor:pointer; transition:background .15s ease; }
.btn:hover{ background:#004182; }
.ok{ background:#EAF7EE; border:1px solid #BFE6CC; color:#14532D; border-radius:14px;
  padding:16px; font-size:14.5px; line-height:1.6; text-align:center; }
.foot{ margin-top:28px; text-align:center; font-size:15px; }
.foot a{ color:#0A66C2; font-weight:700; text-decoration:none; }
.foot a:hover{ text-decoration:underline; }
</style>
</head>
<body>
<a class="brand" href="index.php"><span class="brand-mark"></span><span class="brand-name">Deutsch Bac</span></a>
<main class="card">
  <h1><?= $e($T['titel']) ?></h1>
  <p class="sub"><?= $e($T['unter']) ?></p>
  <?php if ($gesendet): ?>
    <div class="ok"><?= $e($T['ok']) ?></div>
  <?php else: ?>
    <form method="post" action="passwort-vergessen.php">
      <?= csrf_field() ?>
      <label for="email"><?= $e($T['email']) ?></label>
      <input id="email" name="email" type="email" required autocomplete="email" placeholder="name@beispiel.com">
      <button type="submit" class="btn"><?= $e($T['knopf']) ?></button>
    </form>
  <?php endif; ?>
  <p class="foot"><a href="login.php"><?= $e($T['zurueck']) ?></a></p>
</main>
</body>
</html>
