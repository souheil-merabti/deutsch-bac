<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';

$istAr = currentLanguage() === 'ar';
$T = $istAr ? [
    'titel' => 'كلمة مرور جديدة', 'unter' => 'اختر كلمة مرور جديدة لحسابك (8 أحرف على الأقل).',
    'neu' => 'كلمة المرور الجديدة', 'wieder' => 'تكرار كلمة المرور', 'knopf' => 'حفظ كلمة المرور',
    'ungueltig' => 'هذا الرابط غير صالح أو انتهت مدته. اطلب رابطًا جديدًا.',
    'kurz' => 'كلمة المرور قصيرة جدًا (8 أحرف على الأقل).', 'gleich' => 'كلمتا المرور غير متطابقتين.',
    'ok' => 'تم تغيير كلمة المرور ✓ يمكنك الآن تسجيل الدخول.',
    'anmelden' => 'تسجيل الدخول', 'nochmal' => 'طلب رابط جديد',
] : [
    'titel' => 'Neues Passwort', 'unter' => 'Wähle ein neues Passwort für dein Konto (mindestens 8 Zeichen).',
    'neu' => 'Neues Passwort', 'wieder' => 'Passwort wiederholen', 'knopf' => 'Passwort speichern',
    'ungueltig' => 'Dieser Link ist ungültig oder abgelaufen. Fordere einen neuen Link an.',
    'kurz' => 'Das Passwort ist zu kurz (mindestens 8 Zeichen).', 'gleich' => 'Die Passwörter stimmen nicht überein.',
    'ok' => 'Passwort geändert ✓ Du kannst dich jetzt anmelden.',
    'anmelden' => 'Anmelden', 'nochmal' => 'Neuen Link anfordern',
];
$e = static fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$token = (string) ($_REQUEST['token'] ?? '');
$fehler = null;
$fertig = false;
$reset = null;

try {
    if (preg_match('/^[a-f0-9]{64}$/', $token)) {
        $stmt = db()->prepare('SELECT id, user_id FROM passwort_resets
                               WHERE token_hash = :hash AND benutzt = 0 AND laeuft_ab > NOW() LIMIT 1');
        $stmt->execute(['hash' => hash('sha256', $token)]);
        $reset = $stmt->fetch() ?: null;
    }
} catch (Throwable $ex) {
    $reset = null;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    csrf_validate();
    $neu = (string) ($_POST['password'] ?? '');
    $wieder = (string) ($_POST['password_confirm'] ?? '');
    if (mb_strlen($neu) < 8) {
        $fehler = $T['kurz'];
    } elseif ($neu !== $wieder) {
        $fehler = $T['gleich'];
    } else {
        $pdo = db();
        $upd = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $upd->execute(['hash' => password_hash($neu, PASSWORD_DEFAULT), 'id' => (int) $reset['user_id']]);
        $pdo->prepare('UPDATE passwort_resets SET benutzt = 1 WHERE user_id = :uid')
            ->execute(['uid' => (int) $reset['user_id']]);
        $fertig = true;
    }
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
label{ display:block; font-size:13.5px; font-weight:700; margin:18px 0 8px; }
label:first-of-type{ margin-top:0; }
input{ width:100%; padding:15px 16px; border:1.5px solid #D8E1EE; border-radius:14px; font-size:15.5px;
  background:#F7FAFF; outline:none; transition:border-color .15s ease, background .15s ease; }
input:focus{ border-color:#0A66C2; background:#fff; }
.btn{ width:100%; padding:17px; border:none; border-radius:999px; margin-top:24px;
  background:#0A66C2; color:#fff; font-size:16px; font-weight:700; cursor:pointer; transition:background .15s ease; }
.btn:hover{ background:#004182; }
.ok{ background:#EAF7EE; border:1px solid #BFE6CC; color:#14532D; border-radius:14px;
  padding:16px; font-size:14.5px; line-height:1.6; text-align:center; }
.fehler{ background:#FDECEC; border:1px solid #F5C2C2; color:#7F1D1D; border-radius:14px;
  padding:14px 16px; font-size:14.5px; line-height:1.55; margin-bottom:20px; text-align:center; }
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
  <?php if ($fertig): ?>
    <div class="ok"><?= $e($T['ok']) ?></div>
    <p class="foot"><a href="login.php"><?= $e($T['anmelden']) ?></a></p>
  <?php elseif (!$reset): ?>
    <div class="fehler"><?= $e($T['ungueltig']) ?></div>
    <p class="foot"><a href="passwort-vergessen.php"><?= $e($T['nochmal']) ?></a></p>
  <?php else: ?>
    <?php if ($fehler): ?><div class="fehler"><?= $e($fehler) ?></div><?php endif; ?>
    <form method="post" action="passwort-neu.php">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= $e($token) ?>">
      <label for="password"><?= $e($T['neu']) ?></label>
      <input id="password" name="password" type="password" required minlength="8" autocomplete="new-password">
      <label for="password_confirm"><?= $e($T['wieder']) ?></label>
      <input id="password_confirm" name="password_confirm" type="password" required minlength="8" autocomplete="new-password">
      <button type="submit" class="btn"><?= $e($T['knopf']) ?></button>
    </form>
  <?php endif; ?>
</main>
</body>
</html>
