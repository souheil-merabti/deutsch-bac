<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/config/google.php';

requireGuest('wiederholung-2as.php');

$lang  = currentLanguage();
$istAr = $lang === 'ar';
$T = $istAr ? [
    'titel' => 'تسجيل الدخول', 'sub' => 'مرحبًا بعودتك! سجّل الدخول وواصل التحضير لباكالوريا الألمانية.',
    'email' => 'البريد الإلكتروني', 'passwort' => 'كلمة المرور', 'vergessen' => 'نسيت كلمة المرور؟',
    'knopf' => 'تسجيل الدخول', 'neu' => 'ليس لديك حساب بعد؟', 'registrieren' => 'إنشاء حساب مجانًا',
    'session' => 'انتهت الجلسة، حاول مرة أخرى.',
    'falsch' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة. حاول مرة أخرى.',
    'geraet' => 'تم تسجيل خروجك لأن هذا الحساب سجّل الدخول على جهاز آخر. يُسمح بجهاز واحد فقط لكل حساب.',
    'panelTitel' => 'طريقك إلى الباكالوريا يبدأ هنا',
    'v1' => 'الفيديو 1 من كل درس مجانًا — بدون دفع',
    'v2' => '53 درسًا للباكالوريا + 26 وحدة للسنة الثانية',
    'v3' => 'تمارين مع النقاط والتصحيح الفوري',
    'v4' => 'تحدي وقائمة أوائل بين التلاميذ',
    'v5' => 'مواعيد فردية مع الأستاذ للمشتركين',
    'preise' => 'الدورة الكاملة: الباكالوريا 8000 دج · السنة الثانية 6000 دج · الاثنتان 12000 دج (12 شهرًا)',
    'sicher' => 'حسابك آمن: كلمة المرور مشفرة ولا نشارك بياناتك.',
] : [
    'titel' => 'Anmelden', 'sub' => 'Willkommen zurück! Melde dich an und mache weiter mit deiner Vorbereitung auf das Deutsch-Bac.',
    'email' => 'E-Mail-Adresse', 'passwort' => 'Passwort', 'vergessen' => 'Passwort vergessen?',
    'knopf' => 'Anmelden', 'neu' => 'Noch kein Konto?', 'registrieren' => 'Gratis registrieren',
    'session' => 'Sitzung abgelaufen, bitte erneut versuchen.',
    'falsch' => 'E-Mail oder Passwort ist falsch. Bitte versuche es erneut.',
    'geraet' => 'Du wurdest abgemeldet, weil sich dieses Konto auf einem anderen Gerät angemeldet hat. Pro Konto ist nur ein Gerät gleichzeitig erlaubt.',
    'panelTitel' => 'Dein Weg zum Bac beginnt hier',
    'v1' => 'Video 1 jeder Lektion gratis — ohne zu bezahlen',
    'v2' => '53 BAC-Lektionen + 26 Einheiten für 2AS',
    'v3' => 'Übungen mit Punkten und sofortiger Korrektur',
    'v4' => 'Herausforderung und Bestenliste unter Schülern',
    'v5' => '1:1-Termine mit dem Lehrer für Kursteilnehmer',
    'preise' => 'Kompletter Kurs: BAC 8.000 DZD · 2AS 6.000 DZD · Bundle 12.000 DZD (12 Monate)',
    'sicher' => 'Dein Konto ist sicher: Passwort verschlüsselt, keine Weitergabe deiner Daten.',
];

$errors = [];
if (($_GET['google'] ?? '') === 'fehler') {
    $errors[] = $istAr ? 'فشل الدخول عبر Google، حاول مرة أخرى.' : 'Google-Anmeldung fehlgeschlagen, bitte erneut versuchen.';
}
if (!empty($_SESSION['geraet_hinweis'])) {
    unset($_SESSION['geraet_hinweis']);
    $errors[] = $T['geraet'];
}
$old = ['email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $errors[] = $T['session'];
    } else {
        $old['email'] = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $result = loginUser($old['email'], $password);

        if ($result->success) {
            header('Location: ' . appUrl('wiederholung-2as.php'));
            exit;
        }

        // Französische Standardmeldung aus auth.php in der gewählten Sprache zeigen.
        $errors[] = $result->message === 'Identifiants invalides.' ? $T['falsch'] : $result->message;
    }
}

$e = static fn (string $v): string => htmlspecialchars($v, ENT_QUOTES, 'UTF-8');
?>
<!DOCTYPE html>
<html lang="<?= $istAr ? 'ar' : 'de' ?>" dir="<?= $istAr ? 'rtl' : 'ltr' ?>">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= $e($T['titel']) ?> — Deutsch Bac</title>
<style>
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:'IBM Plex Sans',Arial,sans-serif; background:#EEF2F8; color:#16233A;
  min-height:100vh; display:flex; flex-direction:column; align-items:center; justify-content:center; padding:28px 16px; }
a{ color:#0A66C2; text-decoration:none; font-weight:600; }
.brand{ display:flex; align-items:center; gap:11px; font-weight:700; font-size:23px; color:#0B1F3A; margin-bottom:26px; }
.brand-mark{ width:38px; height:38px; border-radius:11px; background:#0A53FF; position:relative; flex-shrink:0; }
.brand-mark::before{ content:""; position:absolute; top:10px; inset-inline-start:10px; width:10px; height:10px; background:#F59E0B; border-radius:50%; }
.brand-mark::after{ content:""; position:absolute; bottom:9px; inset-inline-start:10px; width:18px; height:4px; background:#fff; border-radius:2px; }
.card{ width:100%; max-width:440px; background:#fff; border-radius:22px; padding:44px 42px 38px;
  box-shadow:0 24px 55px rgba(11,31,58,.13); }
.lang{ display:flex; justify-content:center; gap:6px; margin-bottom:28px; }
.lang a{ padding:7px 18px; border-radius:999px; border:1.5px solid #E2E8F0; color:#55677E; font-size:14px; }
.lang a.aktiv{ background:#0A66C2; border-color:#0A66C2; color:#fff; }
h1{ font-size:28px; text-align:center; letter-spacing:-.01em; }
.sub{ color:#55677E; font-size:15px; text-align:center; margin:10px 0 34px; }
.field{ margin-bottom:22px; }
label{ display:block; font-size:14px; font-weight:700; margin-bottom:8px; }
input{ width:100%; padding:15px 16px; border:1.5px solid #E2E8F0; border-radius:13px;
  font-family:inherit; font-size:15.5px; background:#FBFBFE; color:#16233A; }
input:focus{ outline:none; border-color:#0A66C2; box-shadow:0 0 0 4px #EAF3FC; background:#fff; }
.pass-wrap{ position:relative; }
.pass-wrap button{ position:absolute; inset-inline-end:10px; top:50%; transform:translateY(-50%);
  background:none; border:none; cursor:pointer; font-size:19px; padding:6px; color:#55677E; }
.btn{ width:100%; padding:17px; border:none; border-radius:999px; margin-top:6px;
  background:#0A66C2; color:#fff; font-weight:700; font-size:16.5px; cursor:pointer;
  box-shadow:0 14px 30px rgba(10,102,194,.28); }
.btn:hover{ background:#004182; }
.errors{ background:#FDECEA; border:1px solid #F5C6C0; color:#B3261E;
  border-radius:13px; padding:15px 17px; font-size:14px; margin-bottom:24px; line-height:1.5; }
.foot{ margin-top:30px; text-align:center; font-size:15px; color:#55677E; }
@media (max-width:520px){ .card{ padding:36px 26px 32px; } }
.brand-logo{ width:46px; height:46px; border-radius:13px; object-fit:cover; box-shadow:0 8px 20px rgba(11,31,58,.28); }
<?= googleKnopfCss() ?>
</style>
</head>
<body>
  <a href="index.php" class="brand"><span class="brand-mark" aria-hidden="true"></span>Deutsch Bac</a>
  <main class="card">
    <div class="lang" dir="ltr">
      <a href="?lang=de" class="<?= !$istAr ? 'aktiv' : '' ?>">DE</a>
      <a href="?lang=ar" class="<?= $istAr ? 'aktiv' : '' ?>">AR</a>
    </div>
    <h1><?= $e($T['titel']) ?></h1>
    <p class="sub"><?= $istAr ? 'مرحبًا بعودتك!' : 'Willkommen zurück!' ?></p>

    <?php if ($errors): ?>
      <div class="errors"><?= $e(implode(' ', $errors)) ?></div>
    <?php endif; ?>

    <?= googleKnopfHtml($istAr) ?>
    <form method="post" action="login.php">
      <?= csrf_field() ?>
      <div class="field">
        <label for="email"><?= $e($T['email']) ?></label>
        <input type="email" id="email" name="email" required maxlength="190"
               placeholder="name@beispiel.com" autocomplete="email" dir="ltr"
               value="<?= $e($old['email']) ?>">
      </div>
      <div class="field">
        <label for="password"><?= $e($T['passwort']) ?></label>
        <div class="pass-wrap">
          <input type="password" id="password" name="password" required autocomplete="current-password">
          <button type="button" data-auge="password" aria-label="<?= $istAr ? 'إظهار كلمة المرور' : 'Passwort anzeigen' ?>">👁</button>
        </div>
      </div>
      <p style="text-align:end;margin:10px 2px 0;"><a href="passwort-vergessen.php" style="color:#0A66C2;font-weight:600;font-size:14px;text-decoration:none;"><?= $e($T['vergessen']) ?></a></p>
      <button type="submit" class="btn"><?= $e($T['knopf']) ?></button>
    </form>

    <p class="foot"><?= $e($T['neu']) ?> <a href="registration.php"><?= $e($T['registrieren']) ?></a></p>
  </main>
<script>
document.querySelectorAll('[data-auge]').forEach(function (knopf) {
  knopf.addEventListener('click', function () {
    var feld = document.getElementById(knopf.getAttribute('data-auge'));
    feld.type = feld.type === 'password' ? 'text' : 'password';
  });
});
</script>
</body>
</html>
