<?php
declare(strict_types=1);

/**
 * Termin buchen – für Schüler.
 *
 * Einfache Version (2026-12-19, von Gustavo freigegeben): nur EIN Weg in 2 Schritten –
 * Schritt 1 Tag wählen (Chips der nächsten 14 Tage), Schritt 2 Uhrzeit wählen (Zeilen mit
 * Buchen-Button). Keine zweite Liste, Monatskalender nur eingeklappt als „Anderer Monat?",
 * „Meine Termine" kompakt unten. Buchen und Absagen
 * sind POST-Aktionen mit CSRF-Token; die eigentliche Logik (atomares UPDATE, Limits,
 * 24-Stunden-Regel) steht unverändert in termine-lib.php.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/termine-lib.php';
require_once __DIR__ . '/config/zugang.php';

requireAuth('login.php');

$user = currentUser();

header('Cache-Control: no-store');

$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$istAr       = $currentLang === 'ar';
terminSession();
$bereich     = (($_SESSION['bereich'] ?? '3as') === '2as') ? '2as' : '3as'; // Bereich nicht wechseln
$activePage  = 'termine';                                                    // Menüpunkt markieren

// ---- Texte DE/AR -------------------------------------------------------------
$T = $istAr ? [
    'titel' => 'حجز موعد',
    'sub' => 'اختر يومًا ووقتًا.',
    'meine' => 'مواعيدي', 'keine' => 'لم تحجز أي موعد بعد.',
    'gebucht' => 'محجوز', 'abgesagt' => 'ملغي',
    'abgesagtText' => 'تم إلغاء هذا الموعد. يمكنك حجز وقت جديد بالأسفل.',
    'absagen' => 'إلغاء', 'absageBis' => 'الإلغاء ممكن حتى 24 ساعة قبل الموعد فقط',
    'absagenFrage' => 'إلغاء هذا الموعد؟',
    'schritt1' => 'الخطوة 1 · اختر يومًا', 'schritt2' => 'الخطوة 2 · اختر الوقت',
    'buchen' => 'احجز', 'minuten' => 'دقيقة', 'uhr' => '',
    'heute' => 'اليوم', 'morgen' => 'غدًا',
    'andererMonat' => 'شهر آخر؟',
    'keineZeitenTag' => 'لا توجد أوقات فارغة في هذا اليوم.',
    'keineZeiten' => 'لا توجد أوقات فارغة حاليًا. عد لاحقًا من فضلك.',
    'kalenderSub' => 'الأيام التي فيها أوقات فارغة قابلة للضغط. يمكنك الحجز حتى 3 أشهر مقدمًا.',
    'limit' => 'لديك موعدان قادمان بالفعل. ألغِ واحدًا لحجز موعد جديد.',
    'sperreTitel' => 'المواعيد للمشتركين فقط',
    'sperreText' => 'يمكنك حجز موعد مع الأستاذ بعد شراء دورة (BAC ‏%s DZD أو 2AS ‏%s DZD). الفيديو الأول من كل درس يبقى مجانيًا لك.',
    'kaufen' => 'شراء دورة', 'preise' => 'عرض الدورات / الأسعار',
    'nichtDa' => 'غير متاح بعد',
    'nichtDaText' => 'حجز المواعيد غير مهيأ بعد. حاول لاحقًا من فضلك.',
    'ladefehler' => 'تعذر تحميل المواعيد. حاول لاحقًا من فضلك.',
    'frei' => 'فارغ',
] : [
    'titel' => 'Termin buchen',
    'sub' => 'Wähle einen Tag und eine Uhrzeit.',
    'meine' => 'Meine Termine', 'keine' => 'Du hast noch keinen Termin gebucht.',
    'gebucht' => 'Gebucht', 'abgesagt' => 'Abgesagt',
    'abgesagtText' => 'Dieser Termin wurde abgesagt. Du kannst unten eine neue Zeit buchen.',
    'absagen' => 'Absagen', 'absageBis' => 'Absage nur bis 24 Std. vorher',
    'absagenFrage' => 'Diesen Termin absagen?',
    'schritt1' => 'Schritt 1 · Tag wählen', 'schritt2' => 'Schritt 2 · Uhrzeit wählen',
    'buchen' => 'Buchen', 'minuten' => 'Minuten', 'uhr' => 'Uhr',
    'heute' => 'Heute', 'morgen' => 'Morgen',
    'andererMonat' => 'Anderer Monat?',
    'keineZeitenTag' => 'An diesem Tag gibt es keine freien Zeiten.',
    'keineZeiten' => 'Gerade sind keine freien Zeiten eingetragen. Schau später noch einmal vorbei.',
    'kalenderSub' => 'Tage mit freien Zeiten sind anklickbar. Du kannst bis zu 3 Monate im Voraus buchen.',
    'limit' => 'Du hast schon 2 kommende Termine. Sage einen ab, um einen neuen zu buchen.',
    'sperreTitel' => 'Termine nur für Kursteilnehmer',
    'sperreText' => 'Einen Termin beim Lehrer kannst du buchen, sobald du einen Kurs gekauft hast (BAC %s DZD oder 2AS %s DZD). Video 1 jeder Lektion bleibt für dich gratis.',
    'kaufen' => 'Kurs kaufen', 'preise' => 'Kurse / Preise ansehen',
    'nichtDa' => 'Noch nicht verfügbar',
    'nichtDaText' => 'Die Terminbuchung ist noch nicht eingerichtet. Bitte versuche es später noch einmal.',
    'ladefehler' => 'Die Termine konnten nicht geladen werden. Bitte versuche es später noch einmal.',
    'frei' => 'frei',
];

// Wochentage kurz/lang DE + AR (Index 1 = Montag … 7 = Sonntag)
$wtKurz = $istAr ? ['', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد']
                 : ['', 'Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'];
$wtLang = $istAr ? ['', 'الاثنين', 'الثلاثاء', 'الأربعاء', 'الخميس', 'الجمعة', 'السبت', 'الأحد']
                 : TERMIN_WOCHENTAGE;

$tagLabel = static function (string $datum) use ($wtLang): string {
    try {
        $d = new DateTimeImmutable($datum);
        return $wtLang[(int) $d->format('N')] . ', ' . $d->format('d.m.Y');
    } catch (Throwable $e) {
        return $datum;
    }
};

$pdo          = db();
// Regel (Gustavo, 2026-12-10): Termine buchen dürfen nur Schüler mit gekauftem Kurs.
$darfBuchen   = hatAktivenKauf(is_array($user) ? $user : null, 'bac')
             || hatAktivenKauf(is_array($user) ? $user : null, '2as');
$userId       = terminUserId($pdo, is_array($user) ? $user : []);
$eingerichtet = terminTabelleDa($pdo);

// Kalender: gewählter Monat/Tag (nur geprüfte Werte aus ?monat= / ?tag=, auch nach POST erhalten)
$tag      = terminTagParam($_GET['tag'] ?? ($_POST['tag'] ?? null));
$monatKey = terminMonatKey($_GET['monat'] ?? ($_POST['monat'] ?? null)) ?? ($tag !== null ? substr($tag, 0, 7) : null);
$navQuery = [];
if ($monatKey !== null) {
    $navQuery['monat'] = $monatKey;
}
if ($tag !== null) {
    $navQuery['tag'] = $tag;
}

// ---- Buchen / Absagen (POST) ------------------------------------------------
if ($eingerichtet && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!terminCsrfOk()) {
        terminFlashSetzen('fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.');
    } else {
        $aktion = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
        $id     = (int) terminText($_POST, 'id');
        try {
            if ($aktion === 'buchen' && !$darfBuchen) {
                $erg = terminErgebnis(false, 'Termine können nur Schüler mit gekauftem Kurs buchen. Bitte kaufe zuerst einen Kurs.');
            } elseif ($aktion === 'buchen') {
                $erg = terminBuchen($pdo, $userId, $id);
            } elseif ($aktion === 'stornieren') {
                $erg = terminStornieren($pdo, $userId, $id);
            } else {
                $erg = terminErgebnis(false, 'Unbekannte Aktion.');
            }
            terminFlashSetzen($erg['ok'] ? 'ok' : 'fehler', $erg['text']);
        } catch (Throwable $e) {
            error_log('termine.php: ' . $e->getMessage());
            terminFlashSetzen('fehler', 'Das hat nicht geklappt. Bitte versuche es später noch einmal.');
        }
    }
    header('Location: termine.php' . ($navQuery !== [] ? '?' . http_build_query($navQuery) : '') . '#meine');
    exit;
}

$flash = terminFlashHolen();
if ($flash !== null && $istAr) {
    // Bekannte Meldungen aus termine-lib.php auf Arabisch anzeigen
    $flash['text'] = strtr($flash['text'], [
        'Dein Termin ist gebucht.' => 'تم حجز موعدك.',
        'Diese Zeit ist leider nicht mehr frei.' => 'هذا الوقت لم يعد فارغًا للأسف.',
        'Dein Termin wurde abgesagt. Die Zeit ist wieder frei für andere.' => 'تم إلغاء موعدك. أصبح الوقت فارغًا للآخرين.',
        'Absagen ist nur bis 24 Stunden vorher möglich.' => 'الإلغاء ممكن حتى 24 ساعة قبل الموعد فقط.',
        'Termin nicht gefunden.' => 'الموعد غير موجود.',
        'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.' => 'انتهت الجلسة. حاول مرة أخرى من فضلك.',
        'Das hat nicht geklappt. Bitte versuche es später noch einmal.' => 'لم ينجح الأمر. حاول لاحقًا من فضلك.',
    ]);
}

// ---- Daten ------------------------------------------------------------------
$fehler = null;
$meine  = [];
$freiAlle = [];   // alle freien Zeiten der nächsten 90 Tage (Karten + Tages-Chips)
$jetzt  = new DateTimeImmutable('now');
$monat     = $jetzt->modify('first day of this month')->setTime(0, 0);
$kalZahlen = [];
if ($eingerichtet) {
    try {
        $jetzt     = terminJetzt($pdo);
        $monat     = terminMonat($monatKey, $jetzt, 0, 3);
        $meine     = terminMeine($pdo, $userId);
        $kalZahlen = terminKalenderZahlen($pdo, $monat, $userId);
        $freiAlle  = terminFreieZeiten($pdo, 90);
    } catch (Throwable $e) {
        error_log('termine.php: ' . $e->getMessage());
        $fehler = $T['ladefehler'];
    }
}

$aktiv = 0;
foreach ($meine as $m) {
    if ($m['status'] === 'gebucht') {
        $aktiv++;
    }
}
$limitErreicht = $aktiv >= TERMIN_MAX_AKTIV;

$aktMonat   = $jetzt->modify('first day of this month')->setTime(0, 0);
$hatZurueck = $monat > $aktMonat;
$hatVor     = $monat < $aktMonat->modify('+3 months');
$navFelder  = terminNavFelder($monat->format('Y-m'), $tag);
$absageGrenze  = $jetzt->modify('+' . TERMIN_ABSAGE_STUNDEN . ' hours');

// Freie Zeiten nach Tag gruppieren (für Chips + Schritt 2)
$freiNachTag = [];
foreach ($freiAlle as $t) {
    $freiNachTag[substr((string) $t['start_at'], 0, 10)][] = $t;
}

// Tages-Chips: heute + 13 Tage; gewählter Tag = ?tag= oder erster Tag mit freien Zeiten
$chipTage = [];
for ($i = 0; $i < 14; $i++) {
    $chipTage[] = $jetzt->modify('+' . $i . ' days')->format('Y-m-d');
}
$gewaehlterTag = $tag;
if ($gewaehlterTag === null) {
    foreach ($chipTage as $d) {
        if (!empty($freiNachTag[$d])) {
            $gewaehlterTag = $d;
            break;
        }
    }
    $gewaehlterTag ??= $chipTage[0];
}
$zeitenTag = $freiNachTag[$gewaehlterTag] ?? [];
if ($zeitenTag === [] && $eingerichtet && !in_array($gewaehlterTag, $chipTage, true)) {
    // Tag weit in der Zukunft (über Kalender gewählt): gezielt laden
    try {
        $zeitenTag = terminFreieZeitenTag($pdo, $gewaehlterTag);
    } catch (Throwable $e) {
        error_log('termine.php: ' . $e->getMessage());
    }
}
$heuteKey  = $jetzt->format('Y-m-d');
$morgenKey = $jetzt->modify('+1 day')->format('Y-m-d');

$relativ = static function (string $datum) use ($heuteKey, $morgenKey, $T): string {
    return $datum === $heuteKey ? $T['heute'] : ($datum === $morgenKey ? $T['morgen'] : '');
};

// Buchen-Formular (eine Stelle für Karten + Uhrzeit-Buttons)
$buchenForm = static function (array $t, string $klasse, ?string $label = null) use ($navFelder, $limitErreicht, $T): string {
    return '<form method="post" action="termine.php">'
        . terminCsrfFeld()
        . '<input type="hidden" name="aktion" value="buchen">'
        . $navFelder
        . '<input type="hidden" name="id" value="' . (int) $t['id'] . '">'
        . '<button type="submit" class="' . $klasse . '"' . ($limitErreicht ? ' disabled' : '') . '>'
        . terminHtml($label ?? $T['buchen']) . '</button></form>';
};
?>
<!DOCTYPE html>
<html lang="<?= terminHtml($currentLang) ?>"<?= $istAr ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= terminHtml($T['titel']) ?> — Deutsch Bac</title>
<link rel="stylesheet" href="termine.css?v=<?= (int) @filemtime(__DIR__ . '/termine.css') ?>">
</head>
<body class="tm-seite">
<?php include __DIR__ . '/header.php'; ?>

<main class="tm-wrap" dir="<?= $istAr ? 'rtl' : 'ltr' ?>" lang="<?= terminHtml($currentLang) ?>">
  <header class="tm2-kopf">
    <h1><?= terminHtml($T['titel']) ?></h1>
    <p class="tm-sub"><?= terminHtml($T['sub']) ?></p>
  </header>

  <?php if ($flash !== null): ?>
    <p class="tm-flash tm-flash-<?= $flash['art'] === 'ok' ? 'ok' : 'fehler' ?>" role="<?= $flash['art'] === 'ok' ? 'status' : 'alert' ?>"><?= terminHtml($flash['text']) ?></p>
  <?php endif; ?>
  <?php if ($fehler !== null): ?>
    <p class="tm-flash tm-flash-fehler" role="alert"><?= terminHtml($fehler) ?></p>
  <?php endif; ?>

  <?php if (!$eingerichtet): ?>
    <section class="tm-panel">
      <h2><?= terminHtml($T['nichtDa']) ?></h2>
      <p class="tm-note"><?= terminHtml($T['nichtDaText']) ?></p>
    </section>
  <?php else: ?>

  <?php if (!$darfBuchen): ?>
  <section class="tm-panel tm-sperre" aria-labelledby="tmSperreTitel">
    <h2 id="tmSperreTitel"><?= terminHtml($T['sperreTitel']) ?></h2>
    <p class="tm-note"><?= terminHtml(sprintf(
        $T['sperreText'],
        number_format(kursKatalog()['bac']['preis'], 0, ',', ' '),
        number_format(kursKatalog()['2as']['preis'], 0, ',', ' ')
    )) ?></p>
    <p class="tm-sperre-aktionen">
      <a class="tm-btn" href="kaufen.php"><?= terminHtml($T['kaufen']) ?></a>
      <a class="tm-btn tm-btn-ghost" href="kurse.php"><?= terminHtml($T['preise']) ?></a>
    </p>
  </section>
  <?php else: ?>

  <section class="tm-panel tm2-panel tm4-panel" id="zeiten" aria-labelledby="tmSchritt1Titel">
    <?php if ($limitErreicht): ?>
      <p class="tm-flash tm-flash-hinweis tm4-limit" role="status"><?= terminHtml($T['limit']) ?></p>
    <?php endif; ?>

    <h2 id="tmSchritt1Titel" class="tm4-schritt"><?= terminHtml($T['schritt1']) ?></h2>
    <div class="tm2-chips" role="list">
      <?php foreach ($chipTage as $d):
        $anzahl = count($freiNachTag[$d] ?? []);
        $dt = new DateTimeImmutable($d);
        $rel = $relativ($d);
        $klassen = 'tm2-chip' . ($anzahl > 0 ? ' hat-frei' : ' leer') . ($d === $gewaehlterTag ? ' aktiv' : '');
      ?>
        <?php if ($anzahl > 0): ?>
          <a class="<?= $klassen ?>" role="listitem" href="termine.php?tag=<?= terminHtml($d) ?>#zeiten"<?= $d === $gewaehlterTag ? ' aria-current="true"' : '' ?>>
            <span class="tm2-chip-wt"><?= terminHtml($rel !== '' ? $rel : $wtKurz[(int) $dt->format('N')]) ?></span>
            <span class="tm2-chip-nr"><?= terminHtml($dt->format('d.m.')) ?></span>
            <span class="tm2-chip-anzahl"><?= $anzahl ?> <?= terminHtml($T['frei']) ?></span>
          </a>
        <?php else: ?>
          <span class="<?= $klassen ?>" role="listitem" aria-disabled="true">
            <span class="tm2-chip-wt"><?= terminHtml($rel !== '' ? $rel : $wtKurz[(int) $dt->format('N')]) ?></span>
            <span class="tm2-chip-nr"><?= terminHtml($dt->format('d.m.')) ?></span>
            <span class="tm2-chip-anzahl">–</span>
          </span>
        <?php endif; ?>
      <?php endforeach; ?>
    </div>

    <h2 class="tm4-schritt tm4-schritt2"><?= terminHtml($T['schritt2']) ?></h2>
    <p class="tm4-datum"><?= terminHtml($tagLabel($gewaehlterTag)) ?><?php $relTag = $relativ($gewaehlterTag); if ($relTag !== ''): ?> · <span class="tm3-rel"><?= terminHtml($relTag) ?></span><?php endif; ?></p>
    <?php if ($zeitenTag === []): ?>
      <p class="tm-leer"><?= terminHtml($freiAlle === [] ? $T['keineZeiten'] : $T['keineZeitenTag']) ?></p>
    <?php else: ?>
      <ul class="tm4-zeiten">
        <?php foreach ($zeitenTag as $t): ?>
          <li class="tm4-zeile">
            <div class="tm4-zeile-text">
              <span class="tm4-zeit"><?= terminHtml(terminZeitSpanne((string) $t['start_at'], (int) $t['dauer_min'])) ?><?= $T['uhr'] !== '' ? ' ' . terminHtml($T['uhr']) : '' ?></span>
              <span class="tm-klein"><?= (int) $t['dauer_min'] ?> <?= terminHtml($T['minuten']) ?><?php if ((string) $t['notiz'] !== ''): ?> · <?= terminHtml((string) $t['notiz']) ?><?php endif; ?></span>
            </div>
            <?= $buchenForm($t, 'tm-btn tm3-buchen') ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>

    <details class="tm2-kalender tm4-monat" id="kalender"<?= $monatKey !== null && $tag === null ? ' open' : '' ?>>
    <summary class="tm4-monat-link"><?= terminHtml($T['andererMonat']) ?></summary>
    <p class="tm-note"><?= terminHtml($T['kalenderSub']) ?></p>
    <?php
      $kalHtml = terminKalenderHtml($monat, $kalZahlen, 'termine.php', $tag, $jetzt, false, $hatZurueck, $hatVor, '#zeiten');
      if ($istAr) {
          $kalHtml = strtr($kalHtml, [
              'Januar' => 'يناير', 'Februar' => 'فبراير', 'März' => 'مارس', 'April' => 'أبريل',
              'Mai' => 'مايو', 'Juni' => 'يونيو', 'Juli' => 'يوليو', 'August' => 'أغسطس',
              'September' => 'سبتمبر', 'Oktober' => 'أكتوبر', 'November' => 'نوفمبر', 'Dezember' => 'ديسمبر',
              '>Mo<' => '>الاثنين<', '>Di<' => '>الثلاثاء<', '>Mi<' => '>الأربعاء<', '>Do<' => '>الخميس<',
              '>Fr<' => '>الجمعة<', '>Sa<' => '>السبت<', '>So<' => '>الأحد<',
              'Freie Zeiten' => 'أوقات فارغة', 'Dein Termin' => 'موعدك', 'Abgesagt' => 'ملغي',
              'Vorheriger Monat' => 'الشهر السابق', 'Nächster Monat' => 'الشهر التالي',
          ]);
      }
      echo $kalHtml;
    ?>
    </details>
  </section>
  <?php endif; ?>

  <section class="tm-panel tm2-panel tm4-meine" id="meine" aria-labelledby="tmMeineTitel">
    <h2 id="tmMeineTitel"><?= terminHtml($T['meine']) ?></h2>
    <?php if ($meine === []): ?>
      <p class="tm-leer"><?= terminHtml($T['keine']) ?></p>
    <?php else: ?>
      <ul class="tm-liste">
        <?php foreach ($meine as $m):
          $status     = (string) $m['status'];
          $kannAbsagen = $status === 'gebucht' && (new DateTimeImmutable((string) $m['start_at'])) > $absageGrenze;
        ?>
          <li class="tm-item tm2-mein tm-item-<?= terminHtml($status) ?>">
            <div class="tm-zeit">
              <strong><?= terminHtml($tagLabel(substr((string) $m['start_at'], 0, 10))) ?></strong>
              <span><?= terminHtml(terminZeitSpanne((string) $m['start_at'], (int) $m['dauer_min'])) ?><?= $T['uhr'] !== '' ? ' ' . terminHtml($T['uhr']) : '' ?></span>
            </div>
            <div class="tm-info">
              <?php if ($status === 'abgesagt'): ?>
                <span class="tm-status tm-status-abgesagt"><span aria-hidden="true">●</span> <?= terminHtml($T['abgesagt']) ?></span>
                <span class="tm-notiz"><?= terminHtml($T['abgesagtText']) ?></span>
              <?php else: ?>
                <span class="tm-status tm-status-gebucht"><span aria-hidden="true">●</span> <?= terminHtml($T['gebucht']) ?></span>
                <?php if ((string) $m['notiz'] !== ''): ?><span class="tm-notiz"><?= terminHtml((string) $m['notiz']) ?></span><?php endif; ?>
              <?php endif; ?>
            </div>
            <div class="tm-aktionen">
              <?php if ($kannAbsagen): ?>
                <form method="post" action="termine.php" data-confirm="<?= terminHtml($T['absagenFrage']) ?>">
                  <?= terminCsrfFeld() ?>
                  <input type="hidden" name="aktion" value="stornieren">
                  <?= $navFelder ?>
                  <input type="hidden" name="id" value="<?= (int) $m['id'] ?>">
                  <button type="submit" class="tm-btn tm-btn-warn"><?= terminHtml($T['absagen']) ?></button>
                </form>
              <?php elseif ($status === 'gebucht'): ?>
                <span class="tm-klein"><?= terminHtml($T['absageBis']) ?></span>
              <?php endif; ?>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <?php endif; ?>
</main>
<script>
document.querySelectorAll('form[data-confirm]').forEach(function (f) {
  f.addEventListener('submit', function (e) {
    if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
  });
});
</script>
</body>
</html>
