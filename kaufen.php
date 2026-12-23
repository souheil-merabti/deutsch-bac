<?php
declare(strict_types=1);

/**
 * Kurs kaufen / freischalten lassen.
 *
 * Ablauf (manuelle Zahlung, Startversion ohne Online-Gateway):
 *   1. Schueler waehlt einen Kurs und zahlt per CCP oder BaridiMob
 *      (Zahlungsdaten stehen unten – aus .env: ZAHLUNG_CCP,
 *      ZAHLUNG_BARIDIMOB, ZAHLUNG_NAME).
 *   2. Schueler traegt die Ueberweisungs-Referenz ins Formular ein
 *      -> Kauf-Anfrage mit status 'offen' (Tabelle kaeufe).
 *   3. Admin prueft den Eingang und schaltet in admin-kaeufe.php frei.
 *
 * Das 1. Video jeder Lektion/Einheit bleibt fuer alle gratis.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/zugang.php';

requireAuth('login.php');

$user    = currentUser();
$userId  = (int) ($user['id'] ?? 0);
$katalog = kursKatalog();
$meldung = null;

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $meldung = ['fehler', 'Session expirée, merci de réessayer.'];
    } else {
        $kurs     = is_string($_POST['kurs'] ?? null) ? $_POST['kurs'] : '';
        $zahlart  = is_string($_POST['zahlart'] ?? null) ? $_POST['zahlart'] : 'manuell';
        $referenz = is_string($_POST['referenz'] ?? null) ? trim($_POST['referenz']) : '';

        // Zahlungsbeleg (Reçu) hochladen: Foto oder PDF, max. 5 MB.
        // Gespeichert unter uploads/belege/ mit Zufallsname; der Ordner ist
        // per .htaccess gesperrt, nur der Admin sieht den Beleg (admin-beleg.php).
        $belegName = null;
        $belegFehler = null;
        $datei = $_FILES['beleg'] ?? null;
        if (!is_array($datei) || ($datei['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            $belegFehler = 'Bitte lade deinen Zahlungsbeleg (Reçu) hoch – Foto oder PDF. / يرجى رفع وصل الدفع (صورة أو PDF).';
        } elseif (($datei['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($datei['tmp_name'] ?? ''))) {
            $belegFehler = 'Der Beleg konnte nicht hochgeladen werden. Bitte erneut versuchen.';
        } elseif ((int) ($datei['size'] ?? 0) > 5 * 1024 * 1024) {
            $belegFehler = 'Der Beleg ist zu groß (höchstens 5 MB).';
        } else {
            $mime = (string) (mime_content_type((string) $datei['tmp_name']) ?: '');
            $endungen = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp', 'application/pdf' => 'pdf'];
            if (!isset($endungen[$mime])) {
                $belegFehler = 'Nur Foto (JPG/PNG/WEBP) oder PDF als Beleg erlaubt.';
            } else {
                $ordner = __DIR__ . '/uploads/belege';
                if (!is_dir($ordner)) {
                    @mkdir($ordner, 0775, true);
                    @file_put_contents($ordner . '/.htaccess', "Require all denied\nDeny from all\n");
                    @file_put_contents($ordner . '/index.html', '');
                }
                $belegName = 'beleg_' . $userId . '_' . bin2hex(random_bytes(10)) . '.' . $endungen[$mime];
                if (!move_uploaded_file((string) $datei['tmp_name'], $ordner . '/' . $belegName)) {
                    $belegName = null;
                    $belegFehler = 'Der Beleg konnte nicht gespeichert werden. Bitte erneut versuchen.';
                }
            }
        }

        if (!kursIstGueltig($kurs)) {
            $meldung = ['fehler', 'Bitte wähle einen Kurs aus.'];
        } elseif (hatAktivenKauf($user, $kurs)) {
            $meldung = ['ok', 'Dieser Kurs ist für dich bereits freigeschaltet.'];
        } elseif ($belegFehler !== null) {
            $meldung = ['fehler', $belegFehler];
        } elseif (kaufAnfrageStellen($userId, $kurs, $zahlart, $referenz, $belegName)) {
            adminBenachrichtigungNeuerBeleg($user, $kurs, $zahlart, $referenz);
            $meldung = ['ok', 'Danke! Dein Beleg ist eingegangen. Der Lehrer prüft ihn und schaltet deinen Kurs frei – den Status siehst du unten bei „Meine Käufe“.'];
        } else {
            $meldung = ['fehler', 'Das hat nicht geklappt. Bitte versuche es später noch einmal.'];
        }
    }
}

$meineKaeufe = kaeufeFuerNutzer($userId);
$vorauswahl  = is_string($_GET['kurs'] ?? null) && kursIstGueltig($_GET['kurs']) ? $_GET['kurs'] : 'bac';

/* Zahlungsdaten: .env hat Vorrang, sonst die von Gustavo angegebenen Werte
   (2026-12-14), damit Schueler die Nummer sofort auf der Seite sehen. */
$zahlungCcp       = (string) (db_env('ZAHLUNG_CCP', '') ?? '');
if ($zahlungCcp === '') { $zahlungCcp = 'DEINE_CCP_NUMMER'; }
$zahlungBaridimob = (string) (db_env('ZAHLUNG_BARIDIMOB', '') ?? '');
$zahlungName      = (string) (db_env('ZAHLUNG_NAME', '') ?? '');
if ($zahlungName === '') { $zahlungName = 'Djasou'; }

function kaufenH(string $s): string
{
    return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
}

?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Kurs kaufen — Deutsch Bac</title>
<script src="assets/theme-init.js"></script>
<link rel="stylesheet" href="assets/style.css">
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; --green:#0E4A2F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); line-height:1.55; }
.wrap{ max-width:860px; margin:0 auto; padding:32px 16px 64px; }
.zurueck{ display:inline-block; margin-bottom:16px; font-weight:600; text-decoration:none; }
h1{ font-size:26px; margin-bottom:6px; }
.sub{ color:var(--ink-soft); margin-bottom:22px; font-size:15px; }
.sub .ar{ display:block; margin-top:2px; }

/* Schritte-Uebersicht: so funktioniert der Kauf */
.steps{ display:flex; gap:10px; flex-wrap:wrap; margin-bottom:24px; }
.step{ flex:1 1 200px; display:flex; gap:10px; align-items:flex-start; background:var(--white); border:1px solid var(--line); border-radius:12px; padding:12px 14px; }
.step-nr{ flex:0 0 auto; width:26px; height:26px; border-radius:50%; background:var(--prussian); color:#fff; font-weight:700; font-size:14px; display:flex; align-items:center; justify-content:center; }
.step strong{ display:block; font-size:14.5px; }
.step span{ font-size:13px; color:var(--ink-soft); }

/* Kurs-Karten: direkt anklickbar (Radio), gewaehlt = blau umrandet */
.grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(240px,1fr)); gap:14px; margin-bottom:26px; }
.card{ position:relative; display:block; background:var(--white); border:2px solid var(--line); border-radius:14px; padding:20px; cursor:pointer; transition:border-color .15s ease, box-shadow .15s ease; }
.card:hover{ border-color:var(--prussian); }
.card:has(input:checked){ border-color:var(--prussian); box-shadow:0 4px 16px rgba(30,58,95,.14); }
.card input{ position:absolute; opacity:0; pointer-events:none; }
.card h2{ font-size:17px; margin-bottom:4px; padding-right:26px; }
.card .check{ position:absolute; top:16px; right:16px; width:22px; height:22px; border-radius:50%; border:2px solid var(--line); display:flex; align-items:center; justify-content:center; color:#fff; font-size:13px; font-weight:700; }
.card:has(input:checked) .check{ background:var(--prussian); border-color:var(--prussian); }
.preis{ font-size:24px; font-weight:700; color:var(--prussian); margin:6px 0 10px; }
.preis small{ font-size:13px; font-weight:400; color:var(--ink-soft); }
.card ul{ list-style:none; font-size:13.5px; color:var(--ink-soft); display:grid; gap:4px; }
.card ul li::before{ content:"✓ "; color:var(--green); font-weight:700; }
.badge{ display:inline-block; font-size:12px; font-weight:700; padding:3px 9px; border-radius:20px; background:#E7F0E9; color:var(--green); margin-top:12px; }
.badge.offen{ background:#FBF0DA; color:#7A5510; }
.badge.sparen{ background:var(--brick); color:#fff; }
.card.aktiv{ cursor:default; opacity:.85; }

.zahlung{ background:var(--white); border:1px solid var(--line); border-radius:14px; padding:22px; margin-bottom:26px; }
.zahlung h2{ font-size:17px; margin-bottom:12px; }
.zahl-daten{ background:rgba(30,58,95,.045); border:1px solid var(--line); border-radius:10px; padding:14px 16px; margin-bottom:16px; font-size:15px; display:grid; gap:6px; }
.zahl-daten code{ font-size:16.5px; font-weight:700; letter-spacing:.02em; }
.lehrer-box{ background:#FBF0DA; border:1px solid #E8D48B; border-radius:10px; padding:12px 14px; font-size:14px; margin-bottom:16px; }
label.feld{ display:block; font-size:13.5px; font-weight:600; margin:14px 0 5px; }
.hilfe{ font-size:12.5px; color:var(--ink-soft); margin-top:4px; }
input, select{ width:100%; padding:11px 12px; border:1.5px solid var(--line); border-radius:8px; font-size:14.5px; background:#fff; }
input:focus, select:focus{ border-color:var(--prussian); outline:none; box-shadow:0 0 0 3px rgba(30,58,95,.12); }
.btn{ display:inline-block; width:100%; padding:13px; border:none; border-radius:10px; background:var(--prussian); color:#fff; font-weight:700; cursor:pointer; margin-top:18px; font-size:15.5px; }
.btn:hover{ background:var(--prussian-2); }
.msg{ border-radius:10px; padding:12px 14px; margin-bottom:18px; font-size:14.5px; }
.msg.ok{ background:#E7F0E9; color:var(--green); }
.msg.fehler{ background:rgba(179,73,47,.09); color:var(--brick); }

.status-badge{ display:inline-block; font-size:12.5px; font-weight:700; padding:3px 10px; border-radius:20px; background:#FBF0DA; color:#7A5510; white-space:nowrap; }
.status-badge.ok{ background:#E7F0E9; color:var(--green); }
.status-badge.nein{ background:rgba(179,73,47,.12); color:var(--brick); }
table{ width:100%; border-collapse:collapse; background:var(--white); border:1px solid var(--line); border-radius:14px; overflow:hidden; }
th, td{ text-align:left; padding:10px 12px; font-size:14px; border-bottom:1px solid var(--line); vertical-align:top; }
.leer-box{ background:var(--white); border:1.5px dashed var(--line); border-radius:14px; padding:18px; font-size:14.5px; color:var(--ink-soft); }

details.faq{ background:var(--white); border:1px solid var(--line); border-radius:12px; padding:12px 16px; margin-top:10px; }
details.faq summary{ cursor:pointer; font-weight:600; font-size:14.5px; list-style:none; display:flex; justify-content:space-between; }
details.faq summary::-webkit-details-marker{ display:none; }
details.faq p{ font-size:14px; color:var(--ink-soft); margin-top:8px; }
a{ color:var(--prussian); }
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>
<div class="wrap">
  <a class="zurueck" href="kurse.php">&larr; Zurück zu Kurse / Preise</a>
  <h1>Kurs kaufen</h1>
  <p class="sub">Das <strong>erste Video jeder Lektion ist gratis</strong>. Mit dem Kauf werden <strong>alle Videos, Erklärungen und Übungen</strong> des Kurses für <strong>12 Monate</strong> freigeschaltet.
    <span class="ar" dir="rtl">الفيديو الأول من كل درس مجاني. عند الشراء تُفتح كل فيديوهات الدورة وشروحاتها وتمارينها لمدة 12 شهرًا.</span></p>

  <div class="steps">
    <div class="step"><div class="step-nr">1</div><div><strong>Kurs wählen</strong><span>Unten eine Karte anklicken</span></div></div>
    <div class="step"><div class="step-nr">2</div><div><strong>Bezahlen</strong><span>Per CCP oder BaridiMob überweisen</span></div></div>
    <div class="step"><div class="step-nr">3</div><div><strong>Beleg hochladen</strong><span>Foto/PDF vom Reçu senden – der Lehrer prüft und schaltet dich frei</span></div></div>
  </div>

  <?php if ($meldung !== null): ?>
    <div class="msg <?= kaufenH($meldung[0]) ?>"><?= kaufenH($meldung[1]) ?></div>
  <?php endif; ?>

  <form method="post" action="kaufen.php" enctype="multipart/form-data">
    <?= csrf_field() ?>

    <div class="grid">
      <?php foreach ($katalog as $kursKey => $kursInfo): ?>
        <?php $aktiv = hatAktivenKauf($user, $kursKey); ?>
        <label class="card<?= $aktiv ? ' aktiv' : '' ?>">
          <?php if (!$aktiv): ?>
            <input type="radio" name="kurs" value="<?= kaufenH($kursKey) ?>"<?= $kursKey === $vorauswahl ? ' checked' : '' ?> required>
            <span class="check">✓</span>
          <?php endif; ?>
          <h2><?= kaufenH($kursInfo['titel']) ?></h2>
          <div class="preis"><?= kaufenH(number_format((int) $kursInfo['preis'], 0, ',', ' ')) ?> DZD <small>/ 12 Monate</small></div>
          <ul>
            <li>Alle Videos (nicht nur Video 1)</li>
            <li>Alle Erklärungen und Übungen</li>
            <li>12 Monate Zugang</li>
          </ul>
          <?php if ($aktiv): ?>
            <span class="badge">Bereits freigeschaltet ✓</span>
          <?php elseif ($kursKey === 'bundle'): ?>
            <span class="badge sparen">Beide Kurse zusammen – <?= kaufenH(number_format((int) $katalog['bac']['preis'] + (int) $katalog['2as']['preis'] - (int) $kursInfo['preis'], 0, ',', ' ')) ?> DZD sparen</span>
          <?php else: ?>
            <span class="badge offen">Nur Video 1 gratis</span>
          <?php endif; ?>
        </label>
      <?php endforeach; ?>
    </div>

    <div class="zahlung">
      <h2>So bezahlst du</h2>
      <?php if ($zahlungCcp !== '' || $zahlungBaridimob !== '' || $zahlungName !== ''): ?>
        <div class="zahl-daten">
          <?php if ($zahlungName !== ''): ?><div>Empfänger: <strong><?= kaufenH($zahlungName) ?></strong></div><?php endif; ?>
          <?php if ($zahlungCcp !== ''): ?><div>CCP / RIP: <code><?= kaufenH($zahlungCcp) ?></code></div><?php endif; ?>
          <?php if ($zahlungBaridimob !== ''): ?><div>BaridiMob RIP: <code><?= kaufenH($zahlungBaridimob) ?></code></div><?php endif; ?>
        </div>
      <?php else: ?>
        <div class="lehrer-box"><strong>Zahlungsdaten:</strong> Die CCP-/BaridiMob-Nummer bekommst du direkt von deinem Lehrer (z. B. per WhatsApp). Überweise den Betrag dorthin und trage dann unten die Referenz ein.</div>
      <?php endif; ?>

      <label class="feld" for="zahlart">Wie hast du bezahlt?</label>
      <select id="zahlart" name="zahlart">
        <option value="ccp">CCP</option>
        <option value="baridimob">BaridiMob</option>
        <option value="manuell">Andere / direkt beim Lehrer bezahlt</option>
      </select>

      <label class="feld" for="referenz">Referenz der Überweisung</label>
      <input type="text" id="referenz" name="referenz" maxlength="120" placeholder="z. B. Transaktionsnummer vom Beleg">
      <p class="hilfe">Die Nummer steht auf deinem Überweisungsbeleg oder in der BaridiMob-App bei der Transaktion.</p>

      <label class="feld" for="beleg">Zahlungsbeleg (Reçu) hochladen *</label>
      <input type="file" id="beleg" name="beleg" accept=".jpg,.jpeg,.png,.webp,.pdf,image/jpeg,image/png,image/webp,application/pdf" required>
      <p class="hilfe">Foto oder PDF vom Beleg (höchstens 5 MB). Der Lehrer sieht den Beleg und entscheidet dann: annehmen oder ablehnen.<br>
      <span dir="rtl">صورة أو PDF لوصل الدفع (بحد أقصى 5 MB). الأستاذ يرى الوصل ثم يقرر: القبول أو الرفض.</span></p>

      <button type="submit" class="btn">Ich habe bezahlt – Freischaltung anfragen</button>
      <p class="hilfe" style="text-align:center;">Nach der Prüfung durch den Lehrer wird dein Kurs freigeschaltet – den Status siehst du unten.</p>
    </div>
  </form>

  <?php if (chargilyAktiv()): ?>
    <div class="zahlung" style="border-color:var(--green);">
      <h2>&#9889; Schneller: Mit Karte zahlen (CIB / EDAHABIA)</h2>
      <p style="font-size:14.5px;color:var(--ink-soft);margin-bottom:12px;">Online bezahlen – dein Kurs wird <strong>sofort automatisch freigeschaltet</strong>, ganz ohne Warten und ohne Formular:</p>
      <div style="display:flex;gap:10px;flex-wrap:wrap;">
        <?php foreach ($katalog as $kursKey => $kursInfo): ?>
          <?php if (!hatAktivenKauf($user, $kursKey)): ?>
            <a class="btn" style="width:auto;margin-top:0;padding:11px 18px;" href="zahlung-starten.php?kurs=<?= kaufenH($kursKey) ?>"><?= kaufenH($kursInfo['titel']) ?> – <?= kaufenH(number_format((int) $kursInfo['preis'], 0, ',', ' ')) ?> DZD</a>
          <?php endif; ?>
        <?php endforeach; ?>
      </div>
    </div>
  <?php endif; ?>

  <h2 style="font-size:17px;margin-bottom:10px;">Meine Käufe / Anfragen</h2>
  <?php if ($meineKaeufe !== []): ?>
    <table>
      <tr><th>Kurs</th><th>Betrag</th><th>Status</th><th>Gültig bis</th></tr>
      <?php foreach ($meineKaeufe as $kauf): ?>
        <tr>
          <td><?= kaufenH($katalog[$kauf['kurs']]['titel'] ?? (string) $kauf['kurs']) ?></td>
          <td><?= kaufenH(number_format((int) $kauf['betrag_dzd'], 0, ',', ' ')) ?> DZD</td>
          <td>
            <?php if (($kauf['status'] ?? '') === 'bezahlt'): ?><span class="status-badge ok">Freigeschaltet ✓</span>
            <?php elseif (($kauf['status'] ?? '') === 'offen'): ?><span class="status-badge">Wird geprüft – bitte warten</span>
            <?php else: ?><span class="status-badge nein"><?= kaufenH((string) $kauf['status']) ?> – bitte Lehrer kontaktieren</span><?php endif; ?>
          </td>
          <td><?= kaufenH((string) ($kauf['laeuft_bis'] ?? '–')) ?></td>
        </tr>
      <?php endforeach; ?>
    </table>
  <?php else: ?>
    <div class="leer-box">Du hast noch keinen Kurs gekauft. Du kannst sofort loslegen: <strong>Video 1 jeder Lektion ist gratis</strong> – <a href="bac-erklaerung.php">BAC-Lektionen</a> · <a href="2as-lektionen.php">2AS-Lektionen</a></div>
  <?php endif; ?>

  <h2 style="font-size:17px;margin:28px 0 4px;">Häufige Fragen</h2>
  <details class="faq"><summary>Wie lange dauert die Freischaltung? <span>▾</span></summary>
    <p>Der Lehrer prüft deine Überweisung und schaltet dich frei – in der Regel noch am selben Tag. Oben bei „Meine Käufe“ siehst du den Status: „Wird geprüft“ → „Freigeschaltet ✓“.</p></details>
  <details class="faq"><summary>Was ist gratis, was ist im Kurs? <span>▾</span></summary>
    <p>Von jeder Lektion ist das erste Video gratis – ganz ohne Kauf. Alle weiteren Videos, die Erklärungen und die Übungen gehören zum Kurs.</p></details>
  <details class="faq"><summary>Wie lange gilt mein Kauf? <span>▾</span></summary>
    <p>12 Monate ab der Freischaltung. Das Enddatum steht bei „Meine Käufe“ unter „Gültig bis“.</p></details>

  <p style="margin-top:24px;"><a href="kurse.php">Kurse / Preise</a> · <a href="bac-erklaerung.php">Zu den BAC-Lektionen</a> · <a href="2as-lektionen.php">Zu den 2AS-Lektionen</a></p>
</div>
</body>
</html>
