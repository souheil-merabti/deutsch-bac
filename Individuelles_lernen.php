<?php
declare(strict_types=1);

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';

requireAuth('/login.php');

$user = currentUser();

/**
 * Slug für die Menü-Hervorhebung im zentralen Header (nav-config.php).
 * Muss exakt einem 'slug' in nav-config.php entsprechen.
 */
$activePage = 'individuelles-lernen';

/**
 * WhatsApp-Kontaktnummer des Lehrers (vom Nutzer bestätigt).
 * Nur Ziffern, kein "+", keine Leerzeichen — so erwartet es die wa.me-URL.
 */
const TEACHER_WHATSAPP_NUMBER = 'DEINE_WHATSAPP_NUMMER';

const PROBLEM_MAX_LENGTH = 800;
const NAME_MAX_LENGTH    = 60;
const PHONE_MAX_LENGTH   = 30;

/**
 * Gleiche Wilaya-Liste wie in profile.php (bewusst hier lokal dupliziert,
 * um profile.php nicht anzufassen — kein Konstanten-Konflikt, da als
 * einfaches Array und nicht als globale `const` definiert).
 */
$wilayas = [
    '01 - Adrar', '02 - Chlef', '03 - Laghouat', '04 - Oum El Bouaghi', '05 - Batna',
    '06 - Béjaïa', '07 - Biskra', '08 - Béchar', '09 - Blida', '10 - Bouira',
    '11 - Tamanrasset', '12 - Tébessa', '13 - Tlemcen', '14 - Tiaret', '15 - Tizi Ouzou',
    '16 - Alger', '17 - Djelfa', '18 - Jijel', '19 - Sétif', '20 - Saïda',
    '21 - Skikda', '22 - Sidi Bel Abbès', '23 - Annaba', '24 - Guelma', '25 - Constantine',
    '26 - Médéa', '27 - Mostaganem', '28 - M\'Sila', '29 - Mascara', '30 - Ouargla',
    '31 - Oran', '32 - El Bayadh', '33 - Illizi', '34 - Bordj Bou Arréridj', '35 - Boumerdès',
    '36 - El Tarf', '37 - Tindouf', '38 - Tissemsilt', '39 - El Oued', '40 - Khenchela',
    '41 - Souk Ahras', '42 - Tipaza', '43 - Mila', '44 - Aïn Defla', '45 - Naâma',
    '46 - Aïn Témouchent', '47 - Ghardaïa', '48 - Relizane', '49 - Timimoun',
    '50 - Bordj Badji Mokhtar', '51 - Ouled Djellal', '52 - Béni Abbès', '53 - In Salah',
    '54 - In Guezzam', '55 - Touggourt', '56 - Djanet', '57 - El M\'Ghair', '58 - El Meniaa',
];

/**
 * Themenbereiche der persönlichen Lernbegleitung (für die Übersichtskarten
 * UND als Auswahlmöglichkeiten im Formular unten).
 */
$helpTopics = [
    ['value' => 'grammatik',        'icon' => '&#128221;', 'title' => 'Grammatik',               'desc' => 'Persönliche Erklärung schwieriger grammatischer Themen.'],
    ['value' => 'wortschatz',       'icon' => '&#128172;', 'title' => 'Wortschatz',               'desc' => 'Hilfe beim Lernen und Anwenden wichtiger Wörter und Ausdrücke.'],
    ['value' => 'lesen',            'icon' => '&#128214;', 'title' => 'Lesen / Textverständnis',  'desc' => 'Unterstützung beim Verstehen deutscher Texte.'],
    ['value' => 'schreiben',        'icon' => '&#9999;',   'title' => 'Schreiben',                'desc' => 'Hilfe beim Schreiben und Verbesserung eigener Texte.'],
    ['value' => 'bac-themen',       'icon' => '&#127919;', 'title' => 'Bac-Themen',               'desc' => 'Hilfe bei bestimmten Themen des Deutsch-Bac-Programms.'],
    ['value' => 'uebungen',         'icon' => '&#128221;', 'title' => 'Übungen',                  'desc' => 'Gemeinsame Bearbeitung und Erklärung von Übungen.'],
    ['value' => 'andere',           'icon' => '&#129309;', 'title' => 'Andere',                   'desc' => 'Etwas anderes? Beschreibe es einfach im Formular.'],
];

/**
 * Ablauf-Schritte der persönlichen Online-Unterstützung — rein informativ.
 */
$processSteps = [
    ['num' => 1, 'title' => 'Formular ausfüllen',            'desc' => 'Du beschreibst kurz, wobei du Unterstützung brauchst.'],
    ['num' => 2, 'title' => 'Anfrage senden',                'desc' => 'Deine Angaben werden für eine WhatsApp-Nachricht vorbereitet.'],
    ['num' => 3, 'title' => 'Kontakt über WhatsApp',         'desc' => 'Wir melden uns bei dir über WhatsApp.'],
    ['num' => 4, 'title' => 'Kurzen Online-Termin vereinbaren', 'desc' => 'Gemeinsam finden wir eine passende Zeit.'],
    ['num' => 5, 'title' => 'Persönliche Erklärung',         'desc' => 'Du bekommst eine kurze, persönliche Online-Unterstützung.'],
];

/**
 * Vorname/Nachname bestmöglich aus dem vollen Namen ableiten (users.name
 * ist ein einzelnes Feld). Der Nutzer kann beides im Formular korrigieren.
 */
$fullName  = trim((string) ($user['name'] ?? ''));
$nameParts = $fullName !== '' ? preg_split('/\s+/', $fullName, 2) : ['', ''];
$prefillFirstName = $nameParts[0] ?? '';
$prefillLastName  = $nameParts[1] ?? '';

/**
 * Telefonnummer & Wilaya aus dem bestehenden Profil vorausfüllen, sofern
 * vorhanden (user_profiles ist bereits vorhanden — keine neue Tabelle,
 * keine Änderung des Schemas, nur ein lesender SELECT wie in header.php).
 */
$prefillPhone  = '';
$prefillWilaya = '';
try {
    $pdo = db();
    $stmt = $pdo->prepare('SELECT phone, wilaya FROM user_profiles WHERE user_id = :user_id LIMIT 1');
    $stmt->execute(['user_id' => $user['id']]);
    $profileRow = $stmt->fetch();
    $prefillPhone  = (string) ($profileRow['phone'] ?? '');
    $prefillWilaya = (string) ($profileRow['wilaya'] ?? '');
} catch (Throwable $e) {
    // Kein Profil vorhanden oder Lesefehler — Felder bleiben leer,
    // der Nutzer kann sie im Formular selbst ausfüllen.
    $prefillPhone  = '';
    $prefillWilaya = '';
}
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Individuelles Lernen — Deutsch Bac</title>
<style>
:root{ --paper:#F4F5F1; --ink:#1B2430; --ink-soft:#4B5563; --prussian:#1E3A5F; --prussian-2:#16304E; --line:#D8D9D2; --white:#FFFFFF; --brick:#B3492F; }
*{ box-sizing:border-box; margin:0; padding:0; }
body{ font-family:system-ui,sans-serif; background:var(--paper); color:var(--ink); min-height:100vh; }

.wrap{ max-width:960px; margin:0 auto; padding:40px 24px 64px; }

.page-head{ margin-bottom:8px; }
.eyebrow{ font-size:13px; font-weight:600; letter-spacing:.04em; text-transform:uppercase; color:var(--prussian); margin-bottom:6px; }
h1{ font-size:26px; line-height:1.25; }
.sub{ margin-top:8px; color:var(--ink-soft); font-size:14.5px; max-width:640px; }

@media (max-width:600px){
  .wrap{ padding:28px 16px 48px; }
}

/* --- "Wobei kann ich dir helfen?" --- */
.help-section{ margin-top:36px; }
.help-section h2{ font-size:19px; margin-bottom:14px; }

.help-grid{
  display:grid;
  grid-template-columns:repeat(2, 1fr);
  gap:14px;
}
@media (max-width:700px){
  .help-grid{ grid-template-columns:1fr; }
}

.help-card{
  background:var(--white);
  border:1px solid var(--line);
  border-radius:16px;
  padding:20px;
  display:flex;
  gap:14px;
  align-items:flex-start;
}

.help-icon{
  flex:0 0 auto;
  width:40px;
  height:40px;
  border-radius:12px;
  background:rgba(30,58,95,0.08);
  color:var(--prussian);
  display:flex;
  align-items:center;
  justify-content:center;
  font-size:18px;
}

.help-card-body{ display:flex; flex-direction:column; gap:4px; min-width:0; }
.help-card-title{ font-size:15px; font-weight:700; color:var(--ink); }
.help-card-desc{ font-size:13.5px; color:var(--ink-soft); line-height:1.45; }

/* --- "Persönliche Online-Unterstützung" (Ablauf-Schritte) --- */
.process-section{ margin-top:36px; }
.process-section h2{ font-size:19px; margin-bottom:6px; }
.process-section .process-intro{ color:var(--ink-soft); font-size:14px; margin-bottom:18px; max-width:600px; }

.process-list{ display:flex; flex-direction:column; gap:10px; }
.process-row{
  display:flex;
  align-items:flex-start;
  gap:14px;
  background:var(--white);
  border:1px solid var(--line);
  border-radius:14px;
  padding:14px 16px;
}
.process-num{
  flex:0 0 auto;
  width:30px;
  height:30px;
  border-radius:50%;
  background:var(--prussian);
  color:var(--white);
  font-size:13.5px;
  font-weight:700;
  display:flex;
  align-items:center;
  justify-content:center;
}
.process-body{ display:flex; flex-direction:column; gap:2px; }
.process-title{ font-size:14.5px; font-weight:700; color:var(--ink); }
.process-desc{ font-size:13px; color:var(--ink-soft); }

/* --- Formular --- */
.cta-section{ margin-top:36px; }
.cta-card{
  background:linear-gradient(180deg, rgba(30,58,95,0.05), var(--white) 90px);
  border:1px solid rgba(30,58,95,0.25);
  border-radius:18px;
  padding:28px 24px 26px;
}
.cta-head{ text-align:center; margin-bottom:24px; }
.cta-badge{
  display:inline-block;
  font-size:11px;
  font-weight:700;
  letter-spacing:.03em;
  text-transform:uppercase;
  color:var(--prussian);
  border:1px solid rgba(30,58,95,0.3);
  border-radius:999px;
  padding:3px 11px;
  margin-bottom:12px;
}
.cta-head h2{ font-size:20px; margin-bottom:10px; }
.cta-head p{
  color:var(--ink-soft);
  font-size:14.5px;
  max-width:520px;
  margin:0 auto;
  line-height:1.55;
}

.wa-form{ max-width:560px; margin:0 auto; }

.field{ margin-bottom:18px; }
.field label{ display:block; font-size:13.5px; font-weight:600; margin-bottom:6px; color:var(--ink); }
.field .hint{ display:block; font-size:12px; color:var(--ink-soft); margin-top:5px; }

.grid-2{ display:grid; grid-template-columns:1fr 1fr; gap:14px; }
@media (max-width:560px){ .grid-2{ grid-template-columns:1fr; } }

input[type="text"], input[type="tel"], select, textarea{
  width:100%;
  padding:11px 13px;
  border:1.5px solid var(--line);
  border-radius:10px;
  font-family:inherit;
  font-size:14.5px;
  background:var(--white);
  color:var(--ink);
}
textarea{ resize:vertical; min-height:120px; }
input:focus, select:focus, textarea:focus{ outline:none; border-color:var(--prussian); }

.field.has-error input,
.field.has-error select,
.field.has-error textarea{ border-color:var(--brick); }
.field-error{
  display:none;
  margin-top:6px;
  font-size:12.5px;
  color:var(--brick);
  font-weight:600;
}
.field.has-error .field-error{ display:block; }

.char-counter{ text-align:right; font-size:12px; color:var(--ink-soft); margin-top:5px; }

.wa-btn{
  width:100%;
  display:inline-flex;
  align-items:center;
  justify-content:center;
  gap:8px;
  padding:14px 24px;
  border-radius:12px;
  font-size:15.5px;
  font-weight:700;
  background:var(--prussian);
  color:var(--white);
  border:1px solid var(--prussian);
  cursor:pointer;
  margin-top:6px;
}
.wa-btn:hover{ background:var(--prussian-2); }
.wa-btn .wa-icon{ font-size:18px; line-height:1; }

.form-note{
  margin-top:12px;
  font-size:12.5px;
  color:var(--ink-soft);
  font-style:italic;
  text-align:center;
}

/* --- Erfolgsmeldung nach dem Absenden --- */
.success-box{
  display:none;
  max-width:560px;
  margin:20px auto 0;
  background:rgba(30,58,95,0.08);
  border:1px solid rgba(30,58,95,0.3);
  border-radius:14px;
  padding:18px 20px;
  text-align:center;
  color:var(--prussian);
  font-size:14.5px;
  line-height:1.55;
}
.success-box.visible{ display:block; }
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>

  <main class="wrap">
    <div class="page-head">
      <div class="eyebrow">Individuelles Lernen</div>
      <h1 class="page-title">Persönliche Unterstützung für deine Deutsch-Bac-Vorbereitung</h1>
      <p class="sub">Du musst nicht alleine lernen. Hier bekommst du eine kurze, persönliche Online-Unterstützung, um dich Schritt für Schritt auf dein Deutsch-Bac vorzubereiten.</p>
    </div>

    <section class="help-section">
      <h2>Wobei kann ich dir helfen?</h2>
      <div class="help-grid">
        <?php foreach ($helpTopics as $topic): ?>
          <div class="help-card">
            <span class="help-icon" aria-hidden="true"><?= $topic['icon'] ?></span>
            <div class="help-card-body">
              <span class="help-card-title"><?= htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8') ?></span>
              <span class="help-card-desc"><?= htmlspecialchars($topic['desc'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="process-section">
      <h2>Persönliche Online-Unterstützung</h2>
      <p class="process-intro">Nach deiner Anfrage kontaktieren wir dich über WhatsApp. Gemeinsam vereinbaren wir einen kurzen Online-Termin, bei dem wir deine Fragen oder Schwierigkeiten besprechen.</p>
      <div class="process-list">
        <?php foreach ($processSteps as $step): ?>
          <div class="process-row">
            <span class="process-num"><?= (int) $step['num'] ?></span>
            <div class="process-body">
              <span class="process-title"><?= htmlspecialchars($step['title'], ENT_QUOTES, 'UTF-8') ?></span>
              <span class="process-desc"><?= htmlspecialchars($step['desc'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="cta-section">
      <div class="cta-card">
        <div class="cta-head">
          <span class="cta-badge">Persönliche Betreuung</span>
          <h2>Du brauchst Unterstützung?</h2>
          <p>Fülle das Formular aus. Wir kontaktieren dich über WhatsApp, um einen kurzen Online-Termin zu vereinbaren.</p>
        </div>

        <form class="wa-form" id="waForm" novalidate>
          <div class="grid-2">
            <div class="field" id="firstNameField">
              <label for="wa_first_name">Vorname</label>
              <input
                type="text"
                id="wa_first_name"
                name="wa_first_name"
                maxlength="<?= NAME_MAX_LENGTH ?>"
                value="<?= htmlspecialchars($prefillFirstName, ENT_QUOTES, 'UTF-8') ?>"
              >
              <span class="field-error">Bitte gib deinen Vornamen ein.</span>
            </div>
            <div class="field" id="lastNameField">
              <label for="wa_last_name">Nachname</label>
              <input
                type="text"
                id="wa_last_name"
                name="wa_last_name"
                maxlength="<?= NAME_MAX_LENGTH ?>"
                value="<?= htmlspecialchars($prefillLastName, ENT_QUOTES, 'UTF-8') ?>"
              >
              <span class="field-error">Bitte gib deinen Nachnamen ein.</span>
            </div>
          </div>

          <div class="grid-2">
            <div class="field" id="phoneField">
              <label for="wa_phone">Handynummer / WhatsApp-Nummer</label>
              <input
                type="tel"
                id="wa_phone"
                name="wa_phone"
                maxlength="<?= PHONE_MAX_LENGTH ?>"
                placeholder="0555 12 34 56"
                value="<?= htmlspecialchars($prefillPhone, ENT_QUOTES, 'UTF-8') ?>"
              >
              <span class="field-error">Bitte gib eine gültige Handynummer ein.</span>
            </div>
            <div class="field" id="wilayaField">
              <label for="wa_wilaya">Wilaya</label>
              <select id="wa_wilaya" name="wa_wilaya">
                <option value="">— Bitte wählen —</option>
                <?php foreach ($wilayas as $w): ?>
                  <option value="<?= htmlspecialchars($w, ENT_QUOTES, 'UTF-8') ?>" <?= $prefillWilaya === $w ? 'selected' : '' ?>>
                    <?= htmlspecialchars($w, ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
              <span class="field-error">Bitte wähle deine Wilaya aus.</span>
            </div>
          </div>

          <div class="field" id="areaField">
            <label for="wa_area">Wobei brauchst du Unterstützung?</label>
            <select id="wa_area" name="wa_area">
              <option value="">— Bitte wählen —</option>
              <?php foreach ($helpTopics as $topic): ?>
                <option value="<?= htmlspecialchars($topic['value'], ENT_QUOTES, 'UTF-8') ?>">
                  <?= htmlspecialchars($topic['title'], ENT_QUOTES, 'UTF-8') ?>
                </option>
              <?php endforeach; ?>
            </select>
            <span class="field-error">Bitte wähle einen Bereich aus.</span>
          </div>

          <div class="field" id="problemField">
            <label for="wa_problem">Beschreibe kurz, wobei du Hilfe brauchst</label>
            <textarea
              id="wa_problem"
              name="wa_problem"
              maxlength="<?= PROBLEM_MAX_LENGTH ?>"
              placeholder="Zum Beispiel: Ich habe Schwierigkeiten mit Grammatik und möchte verstehen, wie ich Nebensätze richtig bilde."
            ></textarea>
            <div class="char-counter"><span id="problemCount">0</span>/<?= PROBLEM_MAX_LENGTH ?></div>
            <span class="field-error">Bitte beschreibe kurz dein Problem.</span>
          </div>

          <button type="submit" class="wa-btn" id="waSubmitBtn">
            <span class="wa-icon" aria-hidden="true">&#9742;</span>
            Unterstützung anfragen
          </button>
          <p class="form-note">Du wirst zu WhatsApp weitergeleitet, die Nachricht ist bereits für dich vorbereitet.</p>
        </form>

        <div class="success-box" id="successBox" role="status">
          Vielen Dank! Deine Anfrage wurde erfolgreich vorbereitet. Wir kontaktieren dich über WhatsApp, um einen passenden kurzen Online-Termin zu vereinbaren.
        </div>
      </div>
    </section>
  </main>

  <script>
  (function () {
    var WHATSAPP_NUMBER    = '<?= TEACHER_WHATSAPP_NUMBER ?>';
    var PROBLEM_MAX_LENGTH = <?= PROBLEM_MAX_LENGTH ?>;
    var NAME_MAX_LENGTH    = <?= NAME_MAX_LENGTH ?>;
    var PHONE_MAX_LENGTH   = <?= PHONE_MAX_LENGTH ?>;

    // Nur einfache, sichere Zeichen für Namen/Handynummer erlaubt.
    var NAME_PATTERN  = /^[\p{L}\p{M} '\-]{2,}$/u;
    var PHONE_PATTERN = /^[0-9+\-\s]{6,30}$/;

    var form  = document.getElementById('waForm');
    var successBox = document.getElementById('successBox');

    var fields = {
      firstName: { input: document.getElementById('wa_first_name'), wrap: document.getElementById('firstNameField') },
      lastName:  { input: document.getElementById('wa_last_name'),  wrap: document.getElementById('lastNameField') },
      phone:     { input: document.getElementById('wa_phone'),      wrap: document.getElementById('phoneField') },
      wilaya:    { input: document.getElementById('wa_wilaya'),     wrap: document.getElementById('wilayaField') },
      area:      { input: document.getElementById('wa_area'),       wrap: document.getElementById('areaField') },
      problem:   { input: document.getElementById('wa_problem'),    wrap: document.getElementById('problemField') }
    };

    var problemTextarea = fields.problem.input;
    var counter = document.getElementById('problemCount');

    problemTextarea.addEventListener('input', function () {
      var len = problemTextarea.value.length;
      if (len > PROBLEM_MAX_LENGTH) {
        problemTextarea.value = problemTextarea.value.slice(0, PROBLEM_MAX_LENGTH);
        len = PROBLEM_MAX_LENGTH;
      }
      counter.textContent = String(len);
    });
    counter.textContent = String(problemTextarea.value.length);

    function clearErrors() {
      Object.keys(fields).forEach(function (key) {
        fields[key].wrap.classList.remove('has-error');
      });
    }

    // Grobe Bereinigung: Steuerzeichen entfernen, trimmen, Länge begrenzen.
    // Kein HTML-Escaping nötig — der Text wird nie als HTML gerendert,
    // sondern ausschließlich URL-kodiert (encodeURIComponent) in die
    // WhatsApp-Nachricht eingesetzt.
    function sanitizePlainText(value, maxLength) {
      return String(value || '')
        .replace(/[\u0000-\u0008\u000B\u000C\u000E-\u001F]/g, '')
        .trim()
        .slice(0, maxLength);
    }

    form.addEventListener('submit', function (e) {
      e.preventDefault();
      clearErrors();
      successBox.classList.remove('visible');

      var firstName = sanitizePlainText(fields.firstName.input.value, NAME_MAX_LENGTH);
      var lastName  = sanitizePlainText(fields.lastName.input.value, NAME_MAX_LENGTH);
      var phone     = sanitizePlainText(fields.phone.input.value, PHONE_MAX_LENGTH);
      var wilaya    = fields.wilaya.input.value;
      var areaValue = fields.area.input.value;
      var areaLabel = fields.area.input.options[fields.area.input.selectedIndex]
        ? fields.area.input.options[fields.area.input.selectedIndex].text
        : '';
      var problem   = sanitizePlainText(problemTextarea.value, PROBLEM_MAX_LENGTH);

      var hasError = false;

      if (!NAME_PATTERN.test(firstName)) {
        fields.firstName.wrap.classList.add('has-error');
        hasError = true;
      }
      if (!NAME_PATTERN.test(lastName)) {
        fields.lastName.wrap.classList.add('has-error');
        hasError = true;
      }
      if (!PHONE_PATTERN.test(phone)) {
        fields.phone.wrap.classList.add('has-error');
        hasError = true;
      }
      if (wilaya === '') {
        fields.wilaya.wrap.classList.add('has-error');
        hasError = true;
      }
      if (areaValue === '') {
        fields.area.wrap.classList.add('has-error');
        hasError = true;
      }
      if (problem === '') {
        fields.problem.wrap.classList.add('has-error');
        hasError = true;
      }

      if (hasError) {
        var firstError = form.querySelector('.has-error');
        if (firstError) {
          firstError.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
        return;
      }

      var message =
        'Hallo,\n' +
        'ich möchte Unterstützung bei der Deutsch-Bac-Vorbereitung.\n\n' +
        'Vorname: ' + firstName + '\n' +
        'Nachname: ' + lastName + '\n' +
        'Handynummer: ' + phone + '\n' +
        'Wilaya: ' + wilaya + '\n' +
        'Bereich: ' + areaLabel + '\n' +
        'Mein Problem: ' + problem;

      var url = 'https://wa.me/' + WHATSAPP_NUMBER + '?text=' + encodeURIComponent(message);
      window.open(url, '_blank', 'noopener,noreferrer');

      successBox.classList.add('visible');
      successBox.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
  })();
  </script>
</body>
</html>