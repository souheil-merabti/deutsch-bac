<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/config/google.php';

requireGuest('profile.php?registered=1');

$lang  = currentLanguage();
$istAr = $lang === 'ar';
$T = $istAr ? [
    'titel' => 'إنشاء حساب', 'sub' => 'ابدأ التحضير لباكالوريا الألمانية اليوم — التسجيل مجاني.',
    'name' => 'الاسم الكامل', 'namePh' => 'مثال: أمين بن عمر',
    'email' => 'البريد الإلكتروني', 'passwort' => 'كلمة المرور', 'passwort2' => 'تأكيد كلمة المرور',
    'passwortHint' => '8 أحرف على الأقل', 'telefon' => 'رقم الهاتف (اختياري)',
    'wilaya' => 'الولاية', 'waehlen' => '— اختر —', 'richtung' => 'الشعبة',
    'knopf' => 'إنشاء حسابي مجانًا', 'schon' => 'لديك حساب؟', 'login' => 'تسجيل الدخول',
    'gratis' => 'مجاني', 'session' => 'انتهت الجلسة، حاول مرة أخرى.',
    'panelTitel' => 'طريقك إلى الباكالوريا يبدأ هنا',
    'v1' => 'الفيديو 1 من كل درس مجانًا — بدون دفع',
    'v2' => '53 درسًا للباكالوريا + 26 وحدة للسنة الثانية',
    'v3' => 'تمارين مع النقاط والتصحيح الفوري',
    'v4' => 'تحدي وقائمة أوائل بين التلاميذ',
    'v5' => 'مواعيد فردية مع الأستاذ للمشتركين',
    'preise' => 'الدورة الكاملة: الباكالوريا 8000 دج · السنة الثانية 6000 دج · الاثنتان 12000 دج (12 شهرًا)',
    'sicher' => 'حسابك آمن: كلمة المرور مشفرة ولا نشارك بياناتك.',
] : [
    'titel' => 'Konto erstellen', 'sub' => 'Starte heute deine Vorbereitung auf das Deutsch-Bac — die Registrierung ist gratis.',
    'name' => 'Vollständiger Name', 'namePh' => 'z. B. Amine Ben Omar',
    'email' => 'E-Mail-Adresse', 'passwort' => 'Passwort', 'passwort2' => 'Passwort bestätigen',
    'passwortHint' => 'Mindestens 8 Zeichen', 'telefon' => 'Telefonnummer (optional)',
    'wilaya' => 'Wilaya', 'waehlen' => '— Wählen —', 'richtung' => 'Fachrichtung (Filière)',
    'knopf' => 'Mein Konto gratis erstellen', 'schon' => 'Schon registriert?', 'login' => 'Anmelden',
    'gratis' => 'Gratis', 'session' => 'Sitzung abgelaufen, bitte erneut versuchen.',
    'panelTitel' => 'Dein Weg zum Bac beginnt hier',
    'v1' => 'Video 1 jeder Lektion gratis — ohne zu bezahlen',
    'v2' => '53 BAC-Lektionen + 26 Einheiten für 2AS',
    'v3' => 'Übungen mit Punkten und sofortiger Korrektur',
    'v4' => 'Herausforderung und Bestenliste unter Schülern',
    'v5' => '1:1-Termine mit dem Lehrer für Kursteilnehmer',
    'preise' => 'Kompletter Kurs: BAC 8.000 DZD · 2AS 6.000 DZD · Bundle 12.000 DZD (12 Monate)',
    'sicher' => 'Dein Konto ist sicher: Passwort verschlüsselt, keine Weitergabe deiner Daten.',
];
$tracks = $istAr ? [
    'langues_etrangeres' => 'لغات أجنبية', 'lettres_philosophie' => 'آداب وفلسفة',
    'sciences_experimentales' => 'علوم تجريبية', 'mathematiques' => 'رياضيات',
    'techniques_mathematiques' => 'تقني رياضي', 'gestion_economie' => 'تسيير واقتصاد',
    'sciences_islamiques' => 'علوم إسلامية', 'arts' => 'فنون',
] : [
    'langues_etrangeres' => 'Langues étrangères', 'lettres_philosophie' => 'Lettres et philosophie',
    'sciences_experimentales' => 'Sciences expérimentales', 'mathematiques' => 'Mathématiques',
    'techniques_mathematiques' => 'Techniques mathématiques', 'gestion_economie' => 'Gestion et économie',
    'sciences_islamiques' => 'Sciences islamiques', 'arts' => 'Arts',
];
$wilayas = [
    '01 - Adrar','02 - Chlef','03 - Laghouat','04 - Oum El Bouaghi','05 - Batna','06 - Béjaïa',
    '07 - Biskra','08 - Béchar','09 - Blida','10 - Bouira','11 - Tamanrasset','12 - Tébessa',
    '13 - Tlemcen','14 - Tiaret','15 - Tizi Ouzou','16 - Alger','17 - Djelfa','18 - Jijel',
    '19 - Sétif','20 - Saïda','21 - Skikda','22 - Sidi Bel Abbès','23 - Annaba','24 - Guelma',
    '25 - Constantine','26 - Médéa','27 - Mostaganem','28 - M\'Sila','29 - Mascara','30 - Ouargla',
    '31 - Oran','32 - El Bayadh','33 - Illizi','34 - Bordj Bou Arréridj','35 - Boumerdès',
    '36 - El Tarf','37 - Tindouf','38 - Tissemsilt','39 - El Oued','40 - Khenchela',
    '41 - Souk Ahras','42 - Tipaza','43 - Mila','44 - Aïn Defla','45 - Naâma','46 - Aïn Témouchent',
    '47 - Ghardaïa','48 - Relizane','49 - Timimoun','50 - Bordj Badji Mokhtar','51 - Ouled Djellal',
    '52 - Béni Abbès','53 - In Salah','54 - In Guezzam','55 - Touggourt','56 - Djanet',
    '57 - El M\'Ghair','58 - El Meniaa',
];

$errors = [];
$old = ['name' => '', 'email' => '', 'phone' => '', 'wilaya' => '', 'track' => 'langues_etrangeres', 'school' => '', 'birth' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $errors[] = $T['session'];
    } else {
        $old['name']   = trim((string) ($_POST['name'] ?? ''));
        $old['email']  = trim((string) ($_POST['email'] ?? ''));
        $old['phone']  = trim((string) ($_POST['phone'] ?? ''));
        $old['wilaya'] = trim((string) ($_POST['wilaya'] ?? ''));
        $old['track']  = trim((string) ($_POST['track'] ?? 'langues_etrangeres'));
        $old['school'] = trim((string) ($_POST['school'] ?? ''));
        $old['birth']  = trim((string) ($_POST['birth_date'] ?? ''));
        $password        = (string) ($_POST['password'] ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        $result = registerUser($old['name'], $old['email'], $password, $passwordConfirm);

        if ($result->success) {
            // Zusatzangaben direkt ins Profil speichern (optional, Fehler ignorieren).
            try {
                $neu = currentUser();
                if ($neu !== null) {
                    $pdo = db();
                    // Profilfoto (optional) speichern
                    $avatarUrl = null;
                    if (!empty($_FILES['avatar']) && ($_FILES['avatar']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK
                        && is_uploaded_file($_FILES['avatar']['tmp_name'])
                        && $_FILES['avatar']['size'] > 0 && $_FILES['avatar']['size'] <= 5 * 1024 * 1024) {
                        $finfo = finfo_open(FILEINFO_MIME_TYPE);
                        $mime  = $finfo ? finfo_file($finfo, $_FILES['avatar']['tmp_name']) : false;
                        if ($finfo) { finfo_close($finfo); }
                        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
                        if ($mime !== false && isset($extMap[$mime]) && @getimagesize($_FILES['avatar']['tmp_name']) !== false) {
                            $dir = __DIR__ . '/uploads/avatars';
                            if (!is_dir($dir)) { @mkdir($dir, 0775, true); }
                            $datei = bin2hex(random_bytes(16)) . '.' . $extMap[$mime];
                            if (move_uploaded_file($_FILES['avatar']['tmp_name'], $dir . '/' . $datei)) {
                                @chmod($dir . '/' . $datei, 0644);
                                $avatarUrl = 'uploads/avatars/' . $datei;
                            }
                        }
                    }
                    $geburt = null;
                    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $old['birth'])) { $geburt = $old['birth']; }
                    $stmt = $pdo->prepare(
                        'INSERT INTO user_profiles (user_id, avatar_url, phone, wilaya, school_name, birth_date, track, preferred_lang)
                         VALUES (:uid, :avatar, :phone, :wilaya, :school, :birth, :track, :lang)
                         ON DUPLICATE KEY UPDATE avatar_url = VALUES(avatar_url), phone = VALUES(phone),
                             wilaya = VALUES(wilaya), school_name = VALUES(school_name),
                             birth_date = VALUES(birth_date), track = VALUES(track),
                             preferred_lang = VALUES(preferred_lang)'
                    );
                    $stmt->execute([
                        'uid'    => (int) $neu['id'],
                        'avatar' => $avatarUrl,
                        'phone'  => $old['phone'] !== '' ? mb_substr($old['phone'], 0, 30) : null,
                        'wilaya' => in_array($old['wilaya'], $wilayas, true) ? $old['wilaya'] : null,
                        'school' => $old['school'] !== '' ? mb_substr($old['school'], 0, 150) : null,
                        'birth'  => $geburt,
                        'track'  => array_key_exists($old['track'], $tracks) ? $old['track'] : 'langues_etrangeres',
                        'lang'   => $istAr ? 'ar' : 'de',
                    ]);
                }
            } catch (Throwable $e) {
                // Profil kann spaeter in profile.php ergaenzt werden.
            }
            header('Location: profile.php?registered=1');
            exit;
        }

        $errors[] = $result->message;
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
.card{ width:100%; max-width:600px; background:#fff; border-radius:22px; padding:44px 46px 38px;
  box-shadow:0 24px 55px rgba(11,31,58,.13); }
.lang{ display:flex; justify-content:center; gap:6px; margin-bottom:28px; }
.lang a{ padding:7px 18px; border-radius:999px; border:1.5px solid #E2E8F0; color:#55677E; font-size:14px; }
.lang a.aktiv{ background:#0A66C2; border-color:#0A66C2; color:#fff; }
h1{ font-size:28px; text-align:center; letter-spacing:-.01em; }
.sub{ color:#55677E; font-size:15px; text-align:center; margin:10px 0 34px; }
.field{ margin-bottom:20px; }
.foto-wahl{ text-align:center; margin-bottom:28px; }
.foto-kreis{ width:112px; height:112px; border-radius:50%; margin:0 auto; cursor:pointer;
  background:#EAF3FC; border:2.5px dashed #0A66C2; display:flex; align-items:center; justify-content:center;
  font-size:38px; overflow:hidden; transition:background .15s ease; }
.foto-kreis:hover{ background:#DCEBFA; }
.foto-kreis img{ width:100%; height:100%; object-fit:cover; }
.foto-wahl .hint{ margin-top:10px; font-size:13.5px; }
.grid-2{ display:grid; grid-template-columns:1fr 1fr; gap:16px; }
label{ display:block; font-size:14px; font-weight:700; margin-bottom:8px; }
input, select{ width:100%; padding:15px 16px; border:1.5px solid #E2E8F0; border-radius:13px;
  font-family:inherit; font-size:15.5px; background:#FBFBFE; color:#16233A; }
input:focus, select:focus{ outline:none; border-color:#0A66C2; box-shadow:0 0 0 4px #EAF3FC; background:#fff; }
.pass-wrap{ position:relative; }
.pass-wrap button{ position:absolute; inset-inline-end:10px; top:50%; transform:translateY(-50%);
  background:none; border:none; cursor:pointer; font-size:19px; padding:6px; color:#55677E; }
.hint{ font-size:12.5px; color:#55677E; margin-top:6px; }
.staerke{ height:7px; border-radius:999px; background:#EDF1F7; overflow:hidden; margin-top:10px; }
.staerke span{ display:block; height:100%; width:0; border-radius:999px; transition:width .25s ease, background .25s ease; }
.btn{ width:100%; padding:17px; border:none; border-radius:999px; margin-top:8px;
  background:#0A66C2; color:#fff; font-weight:700; font-size:16.5px; cursor:pointer;
  box-shadow:0 14px 30px rgba(10,102,194,.28); }
.btn:hover{ background:#004182; }
.errors{ background:#FDECEA; border:1px solid #F5C6C0; color:#B3261E;
  border-radius:13px; padding:15px 17px; font-size:14px; margin-bottom:24px; line-height:1.5; }
.foot{ margin-top:30px; text-align:center; font-size:15px; color:#55677E; }
@media (max-width:560px){ .card{ padding:36px 26px 32px; } .grid-2{ grid-template-columns:1fr; } }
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
    <p class="sub"><?= $istAr ? 'التسجيل مجاني — ابدأ اليوم.' : 'Die Registrierung ist gratis — starte heute.' ?></p>

    <?php if ($errors): ?>
      <div class="errors"><?= $e(implode(' ', $errors)) ?></div>
    <?php endif; ?>

    <?= googleKnopfHtml($istAr) ?>
    <form method="post" action="registration.php" enctype="multipart/form-data" novalidate>
        <?= csrf_field() ?>

        <div class="foto-wahl">
          <label for="avatar" class="foto-kreis" id="fotoKreis" title="<?= $istAr ? 'اختر صورة' : 'Foto wählen' ?>">
            <span id="fotoPlus">📷</span>
            <img id="fotoVorschau" alt="" hidden>
          </label>
          <input type="file" id="avatar" name="avatar" accept=".jpg,.jpeg,.png,.webp,image/jpeg,image/png,image/webp" hidden>
          <p class="hint" id="fotoHint"><?= $istAr ? 'صورتك (اختياري) — اضغط على الدائرة' : 'Dein Foto (optional) — tippe auf den Kreis' ?></p>
        </div>

        <div class="field">
          <label for="name"><?= $e($T['name']) ?></label>
          <input type="text" id="name" name="name" required minlength="2" maxlength="120"
                 placeholder="<?= $e($T['namePh']) ?>" autocomplete="name"
                 value="<?= $e($old['name']) ?>">
        </div>

        <div class="field">
          <label for="email"><?= $e($T['email']) ?></label>
          <input type="email" id="email" name="email" required maxlength="190"
                 placeholder="name@beispiel.com" autocomplete="email" dir="ltr"
                 value="<?= $e($old['email']) ?>">
        </div>

        <div class="grid-2">
          <div class="field">
            <label for="wilaya"><?= $e($T['wilaya']) ?></label>
            <select id="wilaya" name="wilaya">
              <option value=""><?= $e($T['waehlen']) ?></option>
              <?php foreach ($wilayas as $w): ?>
                <option value="<?= $e($w) ?>" <?= $old['wilaya'] === $w ? 'selected' : '' ?>><?= $e($w) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div class="field">
            <label for="track"><?= $e($T['richtung']) ?></label>
            <select id="track" name="track">
              <?php foreach ($tracks as $wert => $label): ?>
                <option value="<?= $e($wert) ?>" <?= $old['track'] === $wert ? 'selected' : '' ?>><?= $e($label) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid-2">
          <div class="field">
            <label for="school"><?= $istAr ? 'المدرسة (الثانوية)' : 'Schule (Lycée)' ?></label>
            <input type="text" id="school" name="school" maxlength="150"
                   placeholder="<?= $istAr ? 'مثال: ثانوية الأمير عبد القادر' : 'z. B. Lycée Emir Abdelkader' ?>"
                   value="<?= $e($old['school']) ?>">
          </div>
          <div class="field">
            <label for="birth_date"><?= $istAr ? 'تاريخ الميلاد' : 'Geburtsdatum' ?></label>
            <input type="date" id="birth_date" name="birth_date" value="<?= $e($old['birth']) ?>">
          </div>
        </div>

        <div class="field">
          <label for="phone"><?= $e($T['telefon']) ?></label>
          <input type="tel" id="phone" name="phone" maxlength="30" placeholder="05 55 12 34 56"
                 autocomplete="tel" dir="ltr" value="<?= $e($old['phone']) ?>">
        </div>

        <div class="field">
          <label for="password"><?= $e($T['passwort']) ?></label>
          <div class="pass-wrap">
            <input type="password" id="password" name="password" required minlength="8" autocomplete="new-password">
            <button type="button" data-auge="password" aria-label="Passwort anzeigen">👁</button>
          </div>
          <div class="staerke"><span id="staerkeBalken"></span></div>
          <p class="hint"><?= $e($T['passwortHint']) ?></p>
        </div>

        <div class="field">
          <label for="password_confirm"><?= $e($T['passwort2']) ?></label>
          <div class="pass-wrap">
            <input type="password" id="password_confirm" name="password_confirm" required minlength="8" autocomplete="new-password">
            <button type="button" data-auge="password_confirm" aria-label="Passwort anzeigen">👁</button>
          </div>
        </div>

        <button type="submit" class="btn"><?= $e($T['knopf']) ?></button>
      </form>

    <p class="foot"><?= $e($T['schon']) ?> <a href="login.php"><?= $e($T['login']) ?></a></p>
  </main>
<script>
document.querySelectorAll('[data-auge]').forEach(function (knopf) {
  knopf.addEventListener('click', function () {
    var feld = document.getElementById(knopf.getAttribute('data-auge'));
    feld.type = feld.type === 'password' ? 'text' : 'password';
  });
});
var fotoInput = document.getElementById('avatar');
var fotoImg = document.getElementById('fotoVorschau');
var fotoPlus = document.getElementById('fotoPlus');
var fotoHint = document.getElementById('fotoHint');
if (fotoInput) {
  fotoInput.addEventListener('change', function () {
    var datei = fotoInput.files && fotoInput.files[0];
    if (!datei) return;
    var bild = new Image();
    bild.onload = function () {
      var ziel = 900;
      var seite = Math.min(bild.width, bild.height);
      var canvas = document.createElement('canvas');
      canvas.width = ziel; canvas.height = ziel;
      canvas.getContext('2d').drawImage(bild,
        (bild.width - seite) / 2, (bild.height - seite) / 2, seite, seite, 0, 0, ziel, ziel);
      canvas.toBlob(function (blob) {
        if (!blob) return;
        var neu = new File([blob], 'foto.jpg', { type: 'image/jpeg' });
        var dt = new DataTransfer(); dt.items.add(neu); fotoInput.files = dt.files;
        fotoImg.src = URL.createObjectURL(blob);
        fotoImg.hidden = false; fotoPlus.hidden = true;
        fotoHint.textContent = <?= $istAr ? "'الصورة جاهزة ✓'" : "'Bild bereit ✓'" ?>;
      }, 'image/jpeg', 0.92);
    };
    bild.src = URL.createObjectURL(datei);
  });
}
var passwort = document.getElementById('password');
var balken = document.getElementById('staerkeBalken');
if (passwort && balken) {
  passwort.addEventListener('input', function () {
    var w = passwort.value, punkte = 0;
    if (w.length >= 8) punkte++;
    if (w.length >= 12) punkte++;
    if (/[A-Z]/.test(w) && /[a-z]/.test(w)) punkte++;
    if (/\d/.test(w)) punkte++;
    if (/[^A-Za-z0-9]/.test(w)) punkte++;
    var farben = ['#E11D48', '#F59E0B', '#F59E0B', '#84CC16', '#057642'];
    balken.style.width = (punkte * 20) + '%';
    balken.style.background = farben[Math.max(0, punkte - 1)];
  });
}
</script>
</body>
</html>
