<?php
declare(strict_types=1);

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';

requireAuth('/login.php');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$user        = currentUser();
$currentLang = currentLanguage(); // 'de' oder 'ar'
$activePage  = 'pdf'; // Seitenleiste: Menüpunkt "PDF"

/* ------------------------------------------------------------------
 * Einstellungen
 * ------------------------------------------------------------------ */
const BAC_MAX_BYTES = 10 * 1024 * 1024; // 10 MB
const BAC_ALLOWED   = [                 // erlaubte Dateitypen (echter MIME-Typ, nicht nur Endung)
    'application/pdf' => 'pdf',
    'image/jpeg'      => 'jpg',
    'image/png'       => 'png',
];
$abgabenDir = __DIR__ . '/bac-aufgaben/abgaben';

$aufgaben = require __DIR__ . '/bac-aufgaben-config.php';
$bacPruefungen = require __DIR__ . '/config/bac-pruefungen.php';
$byKey = [];
foreach ($aufgaben as $a) {
    $byKey[$a['key']] = $a;
}

/**
 * Benutzerkennung für die Zuordnung der Abgaben. Es wird nur ein Hash benutzt.
 * Falls currentUser() kein bekanntes Feld liefert, gilt die Freischaltung
 * nur für die laufende Sitzung (siehe bacUserHash()).
 */
function bacUserHash(?array $user): ?string
{
    if (!is_array($user)) {
        return null;
    }
    foreach (['id', 'user_id', 'email', 'username'] as $field) {
        if (!empty($user[$field])) {
            return substr(hash('sha256', (string) $user[$field]), 0, 12);
        }
    }
    return null;
}
$userHash = bacUserHash(is_array($user) ? $user : null);

/** Hat dieser Schüler für die Aufgabe schon eine Lösung hochgeladen? */
function bacUnlocked(string $key, ?string $userHash, string $abgabenDir): bool
{
    if (!empty($_SESSION['bac_unlocked'][$key])) {
        return true;
    }
    if ($userHash !== null) {
        $files = glob($abgabenDir . '/' . $key . '_' . $userHash . '_*');
        if (is_array($files) && count($files) > 0) {
            $_SESSION['bac_unlocked'][$key] = true;
            return true;
        }
    }
    return false;
}

/* ------------------------------------------------------------------
 * Texte
 * ------------------------------------------------------------------ */
$pageStrings = [
    'de' => [
        'pageTitle'  => 'Bac-Aufgaben — Deutsch Bac',
        'backLink'   => 'Zurück zu Übungen',
        'eyebrow'    => '3. Klasse',
        'heading'    => 'Bac-Aufgaben',
        'sub'        => 'Oben stehen die offiziellen Bac-Prüfungen 2014–2026. Darunter stehen erwartete Prüfungen zur Vorbereitung.',
        'expectedTitle' => 'Erwartete Prüfungen',
        'expectedSub'   => 'Das sind keine offiziellen Bac-Prüfungen. Das sind erwartete Prüfungen (مواضيع متوقعة) zur Vorbereitung — lade die Prüfung herunter, löse sie, lade deine Lösung hoch und öffne dann die Musterlösung.',
        'step1'      => 'Prüfung herunterladen',
        'step2'      => 'Meine Lösung hochladen',
        'step3'      => 'Musterlösung',
        'chooseFile' => 'Datei wählen (PDF, JPG oder PNG, max. 10 MB)',
        'upload'     => 'Hochladen und Lösung anzeigen',
        'locked'     => 'Die Musterlösung wird freigeschaltet, sobald du deine Lösung hochgeladen hast.',
        'unlocked'   => 'Die Musterlösung ist freigeschaltet.',
        'openSol'    => 'Musterlösung öffnen',
        'reupload'   => 'Neue Lösung hochladen',
        'download'   => 'Prüfung als PDF',
        'okMsg'      => 'Deine Lösung wurde hochgeladen. Die Musterlösung ist jetzt freigeschaltet.',
        'hint'       => 'Hinweis: Die Seite korrigiert deine Lösung nicht automatisch. Du vergleichst sie selbst mit der Musterlösung. Eigene Formulierungen können trotzdem richtig sein.',
        'e_csrf'     => 'Die Sitzung ist abgelaufen. Bitte lade die Seite neu und versuche es erneut.',
        'e_task'     => 'Unbekannte Aufgabe.',
        'e_nofile'   => 'Bitte wähle eine Datei aus.',
        'e_size'     => 'Die Datei ist zu groß (max. 10 MB).',
        'e_type'     => 'Dateityp nicht erlaubt. Erlaubt sind PDF, JPG und PNG.',
        'e_upload'   => 'Der Upload ist fehlgeschlagen. Bitte versuche es erneut.',
        'e_save'     => 'Die Datei konnte nicht gespeichert werden. Bitte informiere den Administrator.',
        'e_forbid'   => 'Lade zuerst deine Lösung hoch.',
        'e_missing'  => 'Die Datei wurde nicht gefunden.',
        'noTasks'    => 'Noch keine Aufgaben verfügbar.',
        'examsTitle' => 'Bac-Prüfungen 2014–2026',
        'examsSub'   => 'Alle offiziellen Deutsch-Prüfungen (لغات أجنبية) als PDF hier in der Plattform. Klicke auf ein Jahr, löse die Prüfung und vergleiche mit der Musterlösung.',
        'examOpen'   => 'Prüfung als PDF öffnen',
        'solOpen'    => 'Musterlösung als PDF',
        'noSol'      => 'Musterlösung noch nicht verfügbar',
        'withSol'    => 'Mit Musterlösung',
    ],
    'ar' => [
        'pageTitle'  => 'مواضيع البكالوريا — Deutsch Bac',
        'backLink'   => 'العودة إلى التمارين',
        'eyebrow'    => 'السنة الثالثة ثانوي',
        'heading'    => 'مواضيع البكالوريا',
        'sub'        => 'في الأعلى توجد مواضيع البكالوريا الرسمية 2014–2026، وأسفلها مواضيع متوقّعة للتحضير.',
        'expectedTitle' => 'مواضيع متوقّعة',
        'expectedSub'   => 'هذه ليست مواضيع بكالوريا رسمية. هذه مواضيع متوقّعة للتحضير — حمّل الموضوع، حلّه، ارفع حلّك، ثم افتح الحلّ النموذجي.',
        'step1'      => 'تحميل الموضوع المتوقّع',
        'step2'      => 'رفع حلّي',
        'step3'      => 'الحلّ النموذجي',
        'chooseFile' => 'اختر ملفًا (PDF أو JPG أو PNG، الحد الأقصى 10 ميغابايت)',
        'upload'     => 'رفع الحلّ وعرض الحلّ النموذجي',
        'locked'     => 'يُفتح الحلّ النموذجي بعد أن ترفع حلّك.',
        'unlocked'   => 'الحلّ النموذجي متاح الآن.',
        'openSol'    => 'فتح الحلّ النموذجي',
        'reupload'   => 'رفع حلّ جديد',
        'download'   => 'الموضوع المتوقّع بصيغة PDF',
        'okMsg'      => 'تم رفع حلّك. الحلّ النموذجي متاح الآن.',
        'hint'       => 'تنبيه: لا يصحّح الموقع حلّك تلقائيًا، بل تقارنه أنت بالحلّ النموذجي. وقد تكون صياغتك الخاصة صحيحة أيضًا.',
        'e_csrf'     => 'انتهت الجلسة. أعد تحميل الصفحة وحاول مجددًا.',
        'e_task'     => 'موضوع غير معروف.',
        'e_nofile'   => 'اختر ملفًا من فضلك.',
        'e_size'     => 'الملف كبير جدًا (الحد الأقصى 10 ميغابايت).',
        'e_type'     => 'نوع الملف غير مسموح. المسموح: PDF وJPG وPNG.',
        'e_upload'   => 'فشل الرفع. حاول مجددًا.',
        'e_save'     => 'تعذّر حفظ الملف. أبلغ المسؤول.',
        'e_forbid'   => 'ارفع حلّك أولًا.',
        'e_missing'  => 'الملف غير موجود.',
        'noTasks'    => 'لا توجد مواضيع متاحة بعد.',
        'examsTitle' => 'مواضيع البكالوريا 2014–2026',
        'examsSub'   => 'كل مواضيع اللغة الألمانية الرسمية (شعبة لغات أجنبية) مع الحل النموذجي. اضغط على السنة، حمّل الموضوع، حلّه وقارنه بالحل.',
        'examOpen'   => 'فتح الموضوع PDF',
        'solOpen'    => 'الحل النموذجي PDF',
        'noSol'      => 'الحل النموذجي غير متوفر بعد',
        'withSol'    => 'مع الحل النموذجي',
    ],
];
$tt = $pageStrings[$currentLang] ?? $pageStrings['de'];

function h(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

/* ------------------------------------------------------------------
 * 1) Musterlösung ausliefern (nur nach Upload freigegeben)
 * ------------------------------------------------------------------ */
if (isset($_GET['loesung'])) {
    $key = (string) $_GET['loesung'];
    if (!isset($byKey[$key])) {
        http_response_code(404);
        exit(h($tt['e_task']));
    }
    if (!bacUnlocked($key, $userHash, $abgabenDir)) {
        http_response_code(403);
        exit(h($tt['e_forbid']));
    }
    $file = __DIR__ . '/' . $byKey[$key]['loesung_pdf'];
    if (!is_file($file)) {
        http_response_code(404);
        exit(h($tt['e_missing']));
    }
    header('Content-Type: application/pdf');
    header('Content-Disposition: inline; filename="' . $key . '-loesung.pdf"');
    header('Content-Length: ' . (string) filesize($file));
    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: private, no-store');
    readfile($file);
    exit;
}

/* ------------------------------------------------------------------
 * 2) Upload verarbeiten (POST → speichern → Redirect)
 * ------------------------------------------------------------------ */
if (empty($_SESSION['bac_csrf'])) {
    $_SESSION['bac_csrf'] = bin2hex(random_bytes(32));
}
$csrf  = (string) $_SESSION['bac_csrf'];
$error = null;
$errKey = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $key    = (string) ($_POST['aufgabe'] ?? '');
    $errKey = isset($byKey[$key]) ? $key : null;

    if (!hash_equals($csrf, (string) ($_POST['csrf'] ?? ''))) {
        $error = $tt['e_csrf'];
    } elseif (!isset($byKey[$key])) {
        $error = $tt['e_task'];
    } else {
        $f = $_FILES['loesung'] ?? null;
        if (!is_array($f) || ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $error = $tt['e_nofile'];
        } elseif (in_array($f['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true) || (int) $f['size'] > BAC_MAX_BYTES) {
            $error = $tt['e_size'];
        } elseif ($f['error'] !== UPLOAD_ERR_OK || !is_uploaded_file((string) $f['tmp_name'])) {
            $error = $tt['e_upload'];
        } else {
            $tmp   = (string) $f['tmp_name'];
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = (string) $finfo->file($tmp);
            $ok    = isset(BAC_ALLOWED[$mime]);
            if ($ok && $mime === 'application/pdf') {
                $head = (string) file_get_contents($tmp, false, null, 0, 5);
                $ok   = ($head === '%PDF-');
            }
            if (!$ok) {
                $error = $tt['e_type'];
            } else {
                if (!is_dir($abgabenDir) && !@mkdir($abgabenDir, 0775, true)) {
                    $error = $tt['e_save'];
                } else {
                    $ht = $abgabenDir . '/.htaccess';
                    if (!is_file($ht)) {
                        @file_put_contents($ht, "Require all denied\n<IfModule !mod_authz_core.c>\nDeny from all\n</IfModule>\n");
                    }
                    $name = $key . '_' . ($userHash ?? 'anon') . '_' . date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.' . BAC_ALLOWED[$mime];
                    if (!move_uploaded_file($tmp, $abgabenDir . '/' . $name)) {
                        $error = $tt['e_save'];
                    } else {
                        $_SESSION['bac_unlocked'][$key] = true;
                        $_SESSION['bac_flash'] = $key;
                        header('Location: bac-aufgaben.php#' . rawurlencode($key));
                        exit;
                    }
                }
            }
        }
    }
}

$flashKey = null;
if (!empty($_SESSION['bac_flash'])) {
    $flashKey = (string) $_SESSION['bac_flash'];
    unset($_SESSION['bac_flash']);
}
?>
<!DOCTYPE html>
<html lang="<?= h($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= h($tt['pageTitle']) ?></title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; --green:#2E7D4F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }
.wrap{ max-width:960px; margin:0 auto; padding:40px 24px 64px; }
.back-link{ display:inline-block; margin-bottom:14px; font-size:13px; font-weight:600; color:var(--ink-soft); text-decoration:none; }
.back-link:hover{ color:var(--prussian); }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
h1{ font-size:26px; line-height:1.25; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; max-width:720px; line-height:1.55; }

.task-list{ display:flex; flex-direction:column; gap:16px; margin-top:28px; }
.task{ background:var(--white); border:1px solid var(--line); border-radius:16px; padding:20px; scroll-margin-top:80px; }
.task-title{ font-size:16.5px; font-weight:700; }
.task-info{ font-size:13px; color:var(--ink-soft); margin-top:2px; }

.steps{ display:grid; grid-template-columns:repeat(3,1fr); gap:12px; margin-top:16px; }
.step{ border:1px solid var(--line); border-radius:12px; background:var(--paper); padding:14px; display:flex; flex-direction:column; gap:10px; }
.step-head{ display:flex; align-items:center; gap:8px; font-size:13px; font-weight:700; color:var(--prussian); }
.step-num{ width:24px; height:24px; border-radius:50%; background:var(--prussian); color:var(--white); display:inline-flex; align-items:center; justify-content:center; font-size:12px; }
.btn{ display:inline-flex; align-items:center; justify-content:center; padding:9px 14px; border-radius:9px; font-size:13px; font-weight:600; text-decoration:none; border:1px solid var(--prussian); background:var(--prussian); color:var(--white); cursor:pointer; font-family:inherit; text-align:center; }
.btn.secondary{ background:var(--white); color:var(--prussian); }
.btn.green{ background:var(--green); border-color:var(--green); }
.btn[disabled]{ opacity:.5; cursor:not-allowed; }
form.upload{ display:flex; flex-direction:column; gap:8px; }
form.upload label{ font-size:12.5px; color:var(--ink-soft); }
form.upload input[type=file]{ font-size:12.5px; max-width:100%; }
.lock-note{ font-size:12.5px; color:var(--ink-soft); line-height:1.5; }
.msg{ margin-top:14px; padding:10px 14px; border-radius:10px; font-size:13.5px; }
.msg.ok{ background:rgba(46,125,79,.1); border:1px solid rgba(46,125,79,.35); color:var(--green); }
.msg.err{ background:rgba(179,73,47,.08); border:1px solid rgba(179,73,47,.35); color:var(--brick); }
.hint{ margin-top:24px; background:rgba(30,58,95,0.06); border:1px solid rgba(30,58,95,0.2); border-radius:14px; padding:14px 16px; font-size:13.5px; color:var(--ink-soft); line-height:1.55; }
.exam-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:12px;margin-top:16px}
.exam-card{background:var(--white);border:1px solid var(--line);border-radius:14px;padding:16px;display:flex;flex-direction:column;gap:6px}
.exam-year{font-size:22px;font-weight:800;color:var(--prussian)}
.exam-thema{font-size:13px;color:var(--ink-soft);line-height:1.45;flex:1}
.exam-sol{font-size:12px;font-weight:700;color:var(--green)}
.exams-head{margin-top:8px}
@media (max-width:760px){ .steps{ grid-template-columns:1fr; } .wrap{ padding:28px 16px 48px; } }
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="wrap">
  <a href="uebungen.php" class="back-link"><?= $currentLang === 'ar' ? '&rarr;' : '&larr;' ?> <?= h($tt['backLink']) ?></a>
  <div class="eyebrow"><?= h($tt['eyebrow']) ?></div>
  <h1><?= h($tt['heading']) ?></h1>
  <p class="sub"><?= h($tt['sub']) ?></p>

  <section class="exams-head">
    <h1><?= h($tt['examsTitle']) ?></h1>
    <p class="sub"><?= h($tt['examsSub']) ?></p>
    <div class="exam-grid">
    <?php foreach ($bacPruefungen as $bp): ?>
      <div class="exam-card">
        <div class="exam-year">Bac <?= (int) $bp['jahr'] ?></div>
        <?php if (!empty($bp['thema'])): ?><div class="exam-thema"><?= h($bp['thema']) ?></div><?php else: ?><div class="exam-thema">Deutsch · لغات أجنبية</div><?php endif; ?>
        <?php if (!empty($bp['loesung'])): ?><div class="exam-sol">✓ <?= h($tt['withSol']) ?></div><?php endif; ?>
        <a class="btn" href="bac-pruefung-datei.php?jahr=<?= (int) $bp['jahr'] ?>&amp;typ=pruefung" target="_blank" rel="noopener"><?= h($tt['examOpen']) ?></a>
        <?php if (!empty($bp['loesung'])): ?>
        <a class="btn green" href="bac-pruefung-datei.php?jahr=<?= (int) $bp['jahr'] ?>&amp;typ=loesung" target="_blank" rel="noopener"><?= h($tt['solOpen']) ?></a>
        <?php else: ?>
        <span class="lock-note"><?= h($tt['noSol']) ?></span>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
    </div>
  </section>

  <section class="exams-head" style="margin-top:36px">
    <h1><?= h($tt['expectedTitle']) ?></h1>
    <p class="sub"><?= h($tt['expectedSub']) ?></p>
  </section>

  <div class="task-list">
  <?php if (!$aufgaben): ?>
    <p class="sub"><?= h($tt['noTasks']) ?></p>
  <?php endif; ?>

  <?php foreach ($aufgaben as $a):
    $key      = $a['key'];
    $title    = $currentLang === 'ar' ? ($a['title_ar'] ?? $a['title']) : $a['title'];
    $info     = $currentLang === 'ar' ? ($a['info_ar'] ?? ($a['info'] ?? '')) : ($a['info'] ?? '');
    $unlocked = bacUnlocked($key, $userHash, $abgabenDir);
    $pdfExists = is_file(__DIR__ . '/' . $a['aufgabe_pdf']);
  ?>
    <section class="task" id="<?= h($key) ?>">
      <div class="task-title"><?= h($title) ?></div>
      <?php if ($info !== ''): ?><div class="task-info"><?= h($info) ?></div><?php endif; ?>

      <?php if ($flashKey === $key): ?>
        <div class="msg ok"><?= h($tt['okMsg']) ?></div>
      <?php endif; ?>
      <?php if ($error !== null && $errKey === $key): ?>
        <div class="msg err"><?= h($error) ?></div>
      <?php endif; ?>

      <div class="steps">
        <div class="step">
          <div class="step-head"><span class="step-num">1</span><?= h($tt['step1']) ?></div>
          <?php if ($pdfExists): ?>
            <a class="btn" href="<?= h($a['aufgabe_pdf']) ?>" download><?= h($tt['download']) ?></a>
          <?php else: ?>
            <span class="lock-note"><?= h($tt['e_missing']) ?></span>
          <?php endif; ?>
        </div>

        <div class="step">
          <div class="step-head"><span class="step-num">2</span><?= h($tt['step2']) ?></div>
          <form class="upload" method="post" action="bac-aufgaben.php#<?= h($key) ?>" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?= h($csrf) ?>">
            <input type="hidden" name="aufgabe" value="<?= h($key) ?>">
            <label for="f-<?= h($key) ?>"><?= h($tt['chooseFile']) ?></label>
            <input type="file" id="f-<?= h($key) ?>" name="loesung" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" required>
            <button type="submit" class="btn secondary"><?= h($unlocked ? $tt['reupload'] : $tt['upload']) ?></button>
          </form>
        </div>

        <div class="step">
          <div class="step-head"><span class="step-num">3</span><?= h($tt['step3']) ?></div>
          <?php if ($unlocked): ?>
            <span class="lock-note"><?= h($tt['unlocked']) ?></span>
            <a class="btn green" href="bac-aufgaben.php?loesung=<?= urlencode($key) ?>" target="_blank" rel="noopener"><?= h($tt['openSol']) ?></a>
          <?php else: ?>
            <span class="lock-note"><?= h($tt['locked']) ?></span>
            <button type="button" class="btn" disabled><?= h($tt['openSol']) ?></button>
          <?php endif; ?>
        </div>
      </div>
    </section>
  <?php endforeach; ?>
  </div>

  <div class="hint"><?= h($tt['hint']) ?></div>
</main>
</body>
</html>
