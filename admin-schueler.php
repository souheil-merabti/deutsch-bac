<?php
declare(strict_types=1);

/**
 * Admin – Schülerprofil (nur LESEN).
 *
 * Aufruf: admin-schueler.php?id=<users.id>  (Klick auf den Namen in admin.php)
 * Zugriff nur für E-Mail-Adressen aus ADMIN_EMAILS in .env (wie admin.php).
 *
 * Diese Seite führt ausschließlich SELECT-Abfragen aus. Es gibt keine neue Tabelle,
 * keine Schema-Änderung und kein Formular, das etwas schreibt.
 *
 * Datenquellen (alle bestehen schon):
 *   users             id, name, email, created_at
 *   user_profiles     avatar_url, phone, wilaya, school_name, track, preferred_lang  (falls vorhanden)
 *   exercise_results  thema, lektion, best_score, max_score, attempts                (3AS-Übungen)
 *
 * Punkte getrennt nach Bereich (exercise_results.bereich: 3as/2as, fehlt die
 * Spalte, zählt alles als 3AS). Käufe des Schülers aus der kaeufe-Tabelle.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/config/zugang.php';

$user = requireAdmin();

$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$activePage  = null;

$pdo = db();
$id  = (int) (is_string($_GET['id'] ?? null) ? $_GET['id'] : 0);
$hatStufe  = adminHatStufe($pdo);
$hatStatus = adminHatUsersSpalte($pdo, 'account_status');
$hatLogin  = adminHatUsersSpalte($pdo, 'last_login_at');

/* ------------------------------------------------------------------ Stufe ändern (POST) */

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    $aktion = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $_SESSION['admin_flash'] = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.'];
    } elseif ($aktion === 'stufe') {
        $neu = is_string($_POST['stufe'] ?? null) ? strtolower($_POST['stufe']) : '';
        try {
            $ok = adminSetzeStufe($pdo, $id, $neu);
            $_SESSION['admin_flash'] = $ok ? ['ok', 'Die Stufe wurde gespeichert.'] : ['fehler', 'Die Stufe konnte nicht gespeichert werden.'];
        } catch (Throwable $e) {
            error_log('admin-schueler.php (Stufe): ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.'];
        }
    } elseif (in_array($aktion, ['sperren', 'entsperren', 'loeschen'], true)) {
        $zielMail = '';
        try {
            $st = $pdo->prepare('SELECT email FROM users WHERE id = :id LIMIT 1');
            $st->execute(['id' => $id]);
            $zielMail = strtolower((string) $st->fetchColumn());
        } catch (Throwable $e) {
            error_log('admin-schueler.php (Konto): ' . $e->getMessage());
        }
        if ($id < 1 || $zielMail === '') {
            $_SESSION['admin_flash'] = ['fehler', 'Schüler nicht gefunden.'];
        } elseif (in_array($zielMail, adminEmails(), true)) {
            $_SESSION['admin_flash'] = ['fehler', 'Admin-Konten können hier nicht gesperrt oder gelöscht werden.'];
        } else {
            try {
                if ($aktion === 'loeschen') {
                    $eingabe = strtolower(trim(is_string($_POST['bestaetigung'] ?? null) ? $_POST['bestaetigung'] : ''));
                    if ($eingabe !== $zielMail) {
                        $_SESSION['admin_flash'] = ['fehler', 'Nichts gelöscht: Zur Bestätigung musst du die E-Mail-Adresse des Schülers genau eintippen.'];
                    } else {
                        adminKontoLoeschen($pdo, $id);
                        $_SESSION['admin_flash'] = ['ok', 'Der Schüler (' . $zielMail . ') wurde endgültig gelöscht.'];
                        header('Location: admin.php');
                        exit;
                    }
                } else {
                    $ok = adminSetzeKontoSperre($pdo, $id, $aktion === 'sperren');
                    $_SESSION['admin_flash'] = $ok
                        ? ['ok', $aktion === 'sperren' ? 'Das Konto ist jetzt gesperrt. Der Schüler kann sich nicht mehr anmelden.' : 'Das Konto ist wieder freigegeben.']
                        : ['fehler', 'Der Kontostatus ist nicht eindeutig (siehe Hinweis im Bereich „Konto“). Nichts geändert.'];
                }
            } catch (Throwable $e) {
                error_log('admin-schueler.php (Konto): ' . $e->getMessage());
                $_SESSION['admin_flash'] = ['fehler', 'Das hat nicht geklappt (z. B. wegen verknüpfter Daten). Details stehen im PHP-Fehlerprotokoll.'];
            }
        }
    }
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    header('Location: admin-schueler.php' . ($qs !== '' ? '?' . $qs : ''));
    exit;
}
$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

/* ------------------------------------------------------------------ Daten laden */

$schueler = null;
$profil   = [];
$items    = [];
$kaeufe   = [];
$fehler   = null;

try {
    $st = $pdo->prepare('SELECT id, name, email, created_at' . ($hatStufe ? ', stufe' : '') . ($hatStatus ? ', account_status' : '') . ($hatLogin ? ', last_login_at' : '') . ' FROM users WHERE id = :id LIMIT 1');
    $st->execute(['id' => $id]);
    $schueler = $st->fetch() ?: null;

    if ($schueler !== null) {
        if (adminTabelleDa($pdo, 'user_profiles')) {
            $st = $pdo->prepare('SELECT * FROM user_profiles WHERE user_id = :id LIMIT 1');
            $st->execute(['id' => $id]);
            $profil = $st->fetch() ?: [];
        }
        if (adminTabelleDa($pdo, 'exercise_results')) {
            $st = $pdo->prepare('SELECT * FROM exercise_results WHERE user_id = :id ORDER BY lektion ASC');
            $st->execute(['id' => $id]);
            $items = $st->fetchAll();
        }
        try {
            if (function_exists('kaeufeTabelleBereit')) { kaeufeTabelleBereit($pdo); }
            if (adminTabelleDa($pdo, 'kaeufe')) {
                $st = $pdo->prepare('SELECT * FROM kaeufe WHERE user_id = :id ORDER BY (status = \'offen\') DESC, created_at DESC');
                $st->execute(['id' => $id]);
                $kaeufe = $st->fetchAll() ?: [];
            }
        } catch (Throwable $e) {
            error_log('admin-schueler.php (Kaeufe): ' . $e->getMessage());
            $kaeufe = [];
        }
    }
} catch (Throwable $e) {
    error_log('admin-schueler.php: ' . $e->getMessage());
    $fehler = 'Die Daten konnten nicht geladen werden. Details stehen im PHP-Fehlerprotokoll.';
}

if ($schueler === null && $fehler === null) {
    http_response_code(404);
}

/* ------------------------------------------------------------------ Nachbarn in der Nutzerliste */

// Suche/Filter/Sortierung kommen aus der Adresse (von admin.php mitgegeben) – so stimmt die Reihenfolge.
$zustand     = ['q' => '', 'filter' => '', 'wilaya' => '', 'stufe' => '', 'sort' => 'registriert', 'dir' => 'desc', 'seite' => 1];
$vorher      = null;
$nachher     = null;
$position    = 0;
$gesamtListe = 0;
$listeSeite  = 1;
if ($schueler !== null) {
    try {
        $zustand = adminZustand($pdo, adminEmails(), $_GET);
        $alle    = adminNutzer($pdo, adminEmails(), $zustand['q'], $zustand['sort'], $zustand['dir'], 1, 100000, $zustand['filter'], $zustand['wilaya'], $zustand['stufe']);
        $zeilen  = $alle['zeilen'];
        foreach ($zeilen as $i => $zeile) {
            if ($zeile['id'] === $id) {
                $position    = $i + 1;
                $gesamtListe = count($zeilen);
                $vorher      = $zeilen[$i - 1] ?? null;
                $nachher     = $zeilen[$i + 1] ?? null;
                $listeSeite  = intdiv($i, 25) + 1; // 25 = AD_PRO_SEITE in admin.php
                break;
            }
        }
    } catch (Throwable $e) {
        error_log('admin-schueler.php (Nachbarn): ' . $e->getMessage());
    }
}
$zurueck = adminUrl(array_merge($zustand, ['seite' => $listeSeite])) . '#nutzerliste';

/* ------------------------------------------------------------------ Aufbereiten */

/** thema-Schlüssel => Titel (aus lehrplan-config.php, der einen Quelle der Lehrplan-Struktur). */
$themaTitel = [];
try {
    $lehrplan = require __DIR__ . '/lehrplan-config.php';
    foreach ($lehrplan['teile'] ?? [] as $teil) {
        foreach ($teil['themen'] ?? [] as $t) {
            $themaTitel[(string) $t['key']] = (string) $t['title'];
        }
    }
} catch (Throwable $e) {
    $themaTitel = [];
}

$gruppen   = [];   // thema => ['titel'=>, 'zeilen'=>[], 'best'=>, 'max'=>] (nur 3AS)
$items2as  = [];
$bereichSumme = [
    '3as' => ['best' => 0, 'max' => 0, 'versuche' => 0, 'lektionen' => 0],
    '2as' => ['best' => 0, 'max' => 0, 'versuche' => 0, 'lektionen' => 0],
];
$summeBest = 0;
$summeMax  = 0;
$versuche  = 0;
$letzte    = null;

foreach ($items as $row) {
    $bereich = strtolower(trim((string) ($row['bereich'] ?? '3as')));
    if ($bereich !== '2as') { $bereich = '3as'; }
    $bereichSumme[$bereich]['best']     += (int) ($row['best_score'] ?? 0);
    $bereichSumme[$bereich]['max']      += (int) ($row['max_score'] ?? 0);
    $bereichSumme[$bereich]['versuche'] += (int) ($row['attempts'] ?? 0);
    $bereichSumme[$bereich]['lektionen']++;
    if ($bereich === '2as') {
        $items2as[] = $row;
        foreach (['updated_at', 'last_attempt_at', 'last_played_at', 'created_at'] as $spalte) {
            if (!empty($row[$spalte]) && ($letzte === null || (string) $row[$spalte] > $letzte)) {
                $letzte = (string) $row[$spalte];
            }
        }
        continue;
    }
    $thema = (string) ($row['thema'] ?? '');
    $best  = (int) ($row['best_score'] ?? 0);
    $max   = (int) ($row['max_score'] ?? 0);
    $att   = (int) ($row['attempts'] ?? 0);

    $gruppen[$thema]['titel']    = $themaTitel[$thema] ?? $thema;
    $gruppen[$thema]['zeilen'][] = [
        'lektion'  => (int) ($row['lektion'] ?? 0),
        'best'     => $best,
        'max'      => $max,
        'attempts' => $att,
    ];
    $gruppen[$thema]['best'] = ($gruppen[$thema]['best'] ?? 0) + $best;
    $gruppen[$thema]['max']  = ($gruppen[$thema]['max'] ?? 0) + $max;

    $summeBest += $best;
    $summeMax  += $max;
    $versuche  += $att;

    // "Letzte Aktivität": nur, wenn die Tabelle ein Zeitstempel-Feld hat (Spaltenname ist hier nicht festgelegt).
    foreach (['updated_at', 'last_attempt_at', 'last_played_at', 'created_at'] as $spalte) {
        if (!empty($row[$spalte]) && ($letzte === null || (string) $row[$spalte] > $letzte)) {
            $letzte = (string) $row[$spalte];
        }
    }
}

function schuelerProzent(int $best, int $max): int
{
    return $max > 0 ? (int) round($best / $max * 100) : 0;
}

function schuelerDatum(?string $mysqlZeit, bool $mitUhr = false): string
{
    if ($mysqlZeit === null || $mysqlZeit === '') {
        return '–';
    }
    try {
        return (new DateTimeImmutable($mysqlZeit))->format($mitUhr ? 'd.m.Y, H:i' : 'd.m.Y');
    } catch (Throwable $e) {
        return $mysqlZeit;
    }
}

function schuelerFeld(array $profil, string $key): string
{
    return trim((string) ($profil[$key] ?? ''));
}

/** Nur harmlose relative Pfade als Profilbild zulassen (kein "..", kein Schema). */
function schuelerAvatar(array $profil): string
{
    $pfad = schuelerFeld($profil, 'avatar_url');
    if ($pfad !== '' && preg_match('#^[A-Za-z0-9_\-./]+$#', $pfad) && !str_contains($pfad, '..') && !str_starts_with($pfad, '/')) {
        return $pfad;
    }
    return '';
}

// Schwache Lektionen: unter 50 % der Punkte (nur wenn es überhaupt Punkte zu holen gab).
$schwacheLektionen = [];
$schwachProThema   = [];
foreach ($gruppen as $themaKey => $g) {
    foreach ($g['zeilen'] as $zl) {
        if ($zl['max'] > 0 && schuelerProzent($zl['best'], $zl['max']) < 50) {
            $schwacheLektionen[] = [
                'thema'    => $g['titel'],
                'lektion'  => $zl['lektion'],
                'best'     => $zl['best'],
                'max'      => $zl['max'],
                'attempts' => $zl['attempts'],
                'p'        => schuelerProzent($zl['best'], $zl['max']),
            ];
            $schwachProThema[$themaKey] = ($schwachProThema[$themaKey] ?? 0) + 1;
        }
    }
}
usort($schwacheLektionen, static fn(array $a, array $b): int => $a['p'] <=> $b['p']);

// Status wie der Filter "Eingeschlafen" in admin.php: 14 Tage ohne Übung.
$status = null;
if ($items === []) {
    $status = ['klasse' => 'none', 'text' => 'Noch keine Übung'];
} elseif ($letzte !== null) {
    try {
        $tage = (int) (new DateTimeImmutable('today'))->diff((new DateTimeImmutable($letzte))->setTime(0, 0))->days;
    } catch (Throwable $e) {
        $tage = 0;
    }
    $status = $tage > 14
        ? ['klasse' => 'schlaf', 'text' => 'Eingeschlafen – zuletzt ' . adminVor($letzte)]
        : ['klasse' => 'aktiv',  'text' => 'Aktiv – zuletzt ' . adminVor($letzte)];
}

$trackLabel = [
    'langues_etrangeres' => 'Fremdsprachen',
];
$trackRoh = schuelerFeld($profil, 'track');

$katalog = function_exists('kursKatalog') ? kursKatalog() : [];
$klasseVonKurs = static fn($kurs): string => match ((string) $kurs) { 'bac' => '3as', '2as' => '2as', 'bundle' => 'bundle', default => '' };
$klasseBadge = ['3as' => ['3AS · Bac', 'klasse-3as'], '2as' => ['2AS', 'klasse-2as'], 'bundle' => ['Bundle 3AS+2AS', 'klasse-bundle']];
$kaufStatusText = ['offen' => 'offen – wartet', 'bezahlt' => 'freigeschaltet', 'abgelehnt' => 'abgelehnt', 'storniert' => 'storniert'];
$zahlartText = ['ccp' => 'CCP', 'baridimob' => 'BaridiMob', 'chargily' => 'Karte (Chargily)', 'manuell' => 'Manuell / bar'];
$hatAktivenKauf = false; $hatOffenenKauf = false;
foreach ($kaeufe as $k) {
    if (($k['status'] ?? '') === 'offen') { $hatOffenenKauf = true; }
    if (($k['status'] ?? '') === 'bezahlt' && (empty($k['laeuft_bis']) || strtotime((string) $k['laeuft_bis']) > time())) { $hatAktivenKauf = true; }
}

$name     = $schueler !== null ? (string) $schueler['name'] : '';
$initial  = $name !== '' ? mb_strtoupper(mb_substr($name, 0, 1, 'UTF-8'), 'UTF-8') : '?';
$avatar   = schuelerAvatar($profil);
$prozent  = schuelerProzent($summeBest, $summeMax);
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Schülerprofil — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
<style>
.sp2-hero{background:linear-gradient(135deg,#0B1F3A,#14315E 60%,#1D4ED8);border-radius:22px;padding:26px 28px;color:#fff;box-shadow:0 18px 40px rgba(11,31,58,.28);margin-bottom:18px;display:flex;gap:20px;align-items:center;flex-wrap:wrap}
.sp2-avatar{width:96px;height:96px;flex:0 0 96px;border-radius:50%;overflow:hidden;background:linear-gradient(135deg,#1D4ED8,#0B1F3A);border:3px solid rgba(255,255,255,.35);display:flex;align-items:center;justify-content:center;font-size:38px;font-weight:800;color:#fff}
.sp2-avatar img{width:100%;height:100%;object-fit:cover;display:block}
.sp2-hero h1{margin:0;font-size:30px;letter-spacing:-.02em}
.sp2-hero .mail{color:#BFD2F2;text-decoration:none;font-size:14.5px;overflow-wrap:anywhere}
.sp2-badges{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}
.sp2-badge{font-weight:800;font-size:12.5px;padding:6px 14px;border-radius:999px;background:rgba(255,255,255,.14);color:#fff;border:1px solid rgba(255,255,255,.25)}
.sp2-badge.klasse-3as{background:#1D4ED8;border-color:#1D4ED8}
.sp2-badge.klasse-2as{background:#1E7A4F;border-color:#1E7A4F}
.sp2-badge.klasse-bundle{background:linear-gradient(135deg,#D9A441,#B7791F);border-color:#D9A441}
.sp2-badge.gold{background:rgba(217,164,65,.3);border-color:#D9A441;color:#FFE3A3}
.sp2-badge.gruen{background:rgba(30,122,79,.35);border-color:#2FA36B;color:#C9F2DA}
.sp2-badge.rot{background:rgba(180,35,24,.35);border-color:#E0655A;color:#FFD9D4}
.sp2-stats{display:grid;grid-template-columns:repeat(3,1fr);gap:14px;margin-bottom:14px}
.sp2-stat{background:#fff;border:1px solid #E2E8F0;border-radius:18px;padding:18px;box-shadow:0 8px 22px rgba(11,31,58,.06)}
.sp2-stat .kopf{display:flex;align-items:center;gap:9px;font-weight:800;color:#0B1F3A;font-size:14px;margin-bottom:8px}
.sp2-stat .ico{width:36px;height:36px;border-radius:10px;display:flex;align-items:center;justify-content:center;color:#fff}
.sp2-stat .zahl{font-size:32px;font-weight:800;color:#0B1F3A;line-height:1.1}
.sp2-stat .lbl{font-size:12.5px;color:#64748B;margin-top:3px;line-height:1.45}
.sp2-karte{background:#fff;border:1px solid #E2E8F0;border-radius:20px;padding:22px;box-shadow:0 10px 28px rgba(11,31,58,.07);margin-bottom:18px}
.sp2-karte h2{margin:0 0 4px;color:#0B1F3A;font-size:19px}
.sp2-karte .sub{color:#64748B;font-size:13.5px;margin:0 0 14px}
.sp2-kauf{display:flex;gap:14px;align-items:center;flex-wrap:wrap;border:1px solid #E2E8F0;border-radius:16px;padding:14px 16px;margin-bottom:10px}
.sp2-kauf.offen{border:1.5px solid #D9A441;background:linear-gradient(90deg,#FFF9EC,#fff 45%)}
.sp2-kauf .betrag{font-size:20px;font-weight:800;color:#0B1F3A;white-space:nowrap}
.sp2-kauf .betrag small{font-size:12px;color:#64748B}
.sp2-kauf .meta{font-size:13px;color:#475569;line-height:1.55}
.sp2-pill{display:inline-block;font-weight:800;font-size:12px;padding:5px 12px;border-radius:999px;white-space:nowrap}
.sp2-pill.offen{background:#FBF0DA;color:#8A5A00}.sp2-pill.bezahlt{background:#E2F2E8;color:#14663C}.sp2-pill.nein{background:#FDECEC;color:#B42318}
.sp2-klasse{display:inline-block;font-weight:800;font-size:13px;padding:6px 14px;border-radius:999px;color:#fff;white-space:nowrap}
.sp2-klasse.klasse-3as{background:#1D4ED8}.sp2-klasse.klasse-2as{background:#1E7A4F}.sp2-klasse.klasse-bundle{background:linear-gradient(135deg,#D9A441,#B7791F)}
.sp2-beleg{display:inline-flex;align-items:center;gap:7px;color:#1D4ED8;font-weight:800;text-decoration:none;font-size:13.5px}
.sp2-beleg img{width:52px;height:40px;object-fit:cover;border-radius:8px;border:1px solid #E2E8F0}
.sp2-link{display:inline-block;margin-top:6px;color:#1D4ED8;font-weight:800;text-decoration:none;font-size:14px}
.sp2-leer{border:1.5px dashed #CBD5E1;border-radius:16px;padding:22px;text-align:center;color:#64748B}
.sp2-zeile{display:flex;justify-content:space-between;gap:14px;flex-wrap:wrap;padding:10px 0;border-bottom:1px solid #EEF2F8;font-size:14.5px}
.sp2-zeile:last-child{border-bottom:0}
@media(max-width:800px){.sp2-stats{grid-template-columns:1fr}.sp2-hero{padding:22px}}
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'nutzer'; include __DIR__ . '/admin-nav.php'; ?>

  <div class="sp-nav">
    <a class="sp-back" href="<?= adminHtml($zurueck) ?>">← Zurück zur Nutzerliste</a>
    <?php if ($position > 0): ?>
      <nav class="sp-pager" aria-label="Zwischen Schülern wechseln">
        <?php if ($vorher !== null): ?>
          <a class="ad-btn ad-btn-ghost" rel="prev" href="<?= adminHtml(adminSchuelerUrl((int) $vorher['id'], $zustand)) ?>" title="<?= adminHtml((string) $vorher['name']) ?>">‹ Vorheriger</a>
        <?php else: ?>
          <span class="ad-btn ad-btn-ghost is-disabled" aria-disabled="true">‹ Vorheriger</span>
        <?php endif; ?>
        <span class="ad-pager-text">Nr. <?= (int) $position ?> von <?= (int) $gesamtListe ?></span>
        <?php if ($nachher !== null): ?>
          <a class="ad-btn ad-btn-ghost" rel="next" href="<?= adminHtml(adminSchuelerUrl((int) $nachher['id'], $zustand)) ?>" title="<?= adminHtml((string) $nachher['name']) ?>">Nächster ›</a>
        <?php else: ?>
          <span class="ad-btn ad-btn-ghost is-disabled" aria-disabled="true">Nächster ›</span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  </div>

  <?php if ($fehler !== null): ?>
    <p class="ad-error" role="alert"><?= adminHtml($fehler) ?></p>

  <?php elseif ($schueler === null): ?>
    <header class="ad-head">
      <div class="ad-eyebrow">Admin</div>
      <h1>Schüler nicht gefunden</h1>
      <p class="ad-sub">Es gibt keinen Nutzer mit dieser Nummer.</p>
    </header>

  <?php else: ?>
    <?php
      $aktuelleStufe = strtolower((string) ($schueler['stufe'] ?? ''));
      if ($aktuelleStufe === '') {
          $aktuelleStufe = 'offen';
      }
      $stufeLabel  = adminStufen()[$aktuelleStufe] ?? 'Ohne Stufe';
      $statusRoh   = (string) ($schueler['account_status'] ?? '');
      $istGesperrt = kontoStatusGesperrt($statusRoh !== '' ? $statusRoh : null);
      $istAdminKto = in_array(strtolower((string) $schueler['email']), adminEmails(), true);
      $statusWerte = $hatStatus ? adminKontoStatusWerte($pdo) : null;
      $kannSperren = $statusWerte !== null && $statusWerte['gesperrt'] !== null && $statusWerte['aktiv'] !== null;
      $nSchwach    = count($schwacheLektionen);
      $leer        = '<span class="ad-leer">–</span>';
    ?>

    <?php if ($meldung !== null): ?>
      <p class="<?= $meldung[0] === 'ok' ? 'ad-ok' : 'ad-error' ?>" role="status"><?= adminHtml((string) $meldung[1]) ?></p>
    <?php endif; ?>

    <section class="sp2-hero" aria-label="Schüler">
      <span class="sp2-avatar" aria-hidden="true"><?php if ($avatar !== ''): ?><img src="<?= adminHtml($avatar) ?>" alt=""><?php else: ?><?= adminHtml($initial) ?><?php endif; ?></span>
      <div>
        <h1><?= adminHtml($name) ?></h1>
        <a class="mail" href="mailto:<?= adminHtml((string) $schueler['email']) ?>"><?= adminHtml((string) $schueler['email']) ?></a>
        <div class="sp2-badges">
          <?php if ($hatStufe): ?><span class="sp2-badge <?= $aktuelleStufe === '3as' ? 'klasse-3as' : ($aktuelleStufe === '2as' ? 'klasse-2as' : '') ?>"><?= adminHtml($aktuelleStufe === '3as' ? '3AS · Bac' : ($aktuelleStufe === '2as' ? '2AS' : $stufeLabel)) ?></span><?php endif; ?>
          <?php if ($status !== null): ?><span class="sp2-badge <?= $status['klasse'] === 'aktiv' ? 'gruen' : ($status['klasse'] === 'schlaf' ? 'gold' : '') ?>"><?= adminHtml($status['text']) ?></span><?php endif; ?>
          <?php if ($hatOffenenKauf): ?><span class="sp2-badge gold">Offene Kauf-Anfrage</span><?php elseif ($hatAktivenKauf): ?><span class="sp2-badge gruen">Kurs freigeschaltet</span><?php else: ?><span class="sp2-badge">Kein Kauf</span><?php endif; ?>
          <?php if ($hatStatus && $istGesperrt): ?><span class="sp2-badge rot">Konto gesperrt</span><?php endif; ?>
        </div>
      </div>
    </section>

    <div class="pf">

      <!-- ===== Links/oben: wer ist das, und was kann ich tun? ===== -->
      <aside class="pf-side" aria-label="Profil und Verwaltung">
        <div class="pf-ident">
          <span class="sp-avatar pf-avatar" aria-hidden="true">
            <?php if ($avatar !== ''): ?><img src="<?= adminHtml($avatar) ?>" alt=""><?php else: ?><?= adminHtml($initial) ?><?php endif; ?>
          </span>
          <div class="pf-ident-text">
            <h1><?= adminHtml($name) ?></h1>
            <a class="pf-mail" href="mailto:<?= adminHtml((string) $schueler['email']) ?>"><?= adminHtml((string) $schueler['email']) ?></a>
          </div>
        </div>

        <p class="pf-badges">
          <?php if ($hatStufe): ?><span class="ad-stufe-badge"><?= adminHtml($stufeLabel) ?></span><?php endif; ?>
          <?php if ($status !== null): ?>
            <span class="sp-status sp-status-<?= adminHtml($status['klasse']) ?>"><span aria-hidden="true">●</span> <?= adminHtml($status['text']) ?></span>
          <?php endif; ?>
          <?php if ($hatStatus && $istGesperrt): ?>
            <span class="sp-status sp-status-schlaf"><span aria-hidden="true">●</span> Konto gesperrt</span>
          <?php endif; ?>
        </p>

        <dl class="pf-facts">
          <dt>Wilaya</dt><dd><?= schuelerFeld($profil, 'wilaya') !== '' ? adminHtml(schuelerFeld($profil, 'wilaya')) : $leer ?></dd>
          <dt>Schule</dt><dd><?= schuelerFeld($profil, 'school_name') !== '' ? adminHtml(schuelerFeld($profil, 'school_name')) : $leer ?></dd>
          <dt>Telefon</dt><dd><?= schuelerFeld($profil, 'phone') !== '' ? '<a href="tel:' . adminHtml(preg_replace('/[^+0-9]/', '', schuelerFeld($profil, 'phone'))) . '">' . adminHtml(schuelerFeld($profil, 'phone')) . '</a>' : $leer ?></dd>
          <?php if ($trackRoh !== ''): ?><dt>Fachrichtung</dt><dd><?= adminHtml($trackLabel[$trackRoh] ?? $trackRoh) ?></dd><?php endif; ?>
          <?php if (schuelerFeld($profil, 'preferred_lang') !== ''): ?><dt>Sprache</dt><dd><?= adminHtml(strtoupper(schuelerFeld($profil, 'preferred_lang'))) ?></dd><?php endif; ?>
          <dt>Registriert</dt><dd><?= adminHtml(schuelerDatum((string) $schueler['created_at'])) ?></dd>
          <?php if (!empty($schueler['last_login_at'])): ?><dt>Letzte Anmeldung</dt><dd><?= adminHtml(schuelerDatum((string) $schueler['last_login_at'], true)) ?></dd><?php endif; ?>
          <?php if ($letzte !== null): ?><dt>Letzte Übung</dt><dd><?= adminHtml(schuelerDatum($letzte, true)) ?></dd><?php endif; ?>
        </dl>
        <?php if (schuelerFeld($profil, 'bio') !== ''): ?>
          <p class="pf-bio"><?= nl2br(adminHtml(schuelerFeld($profil, 'bio'))) ?></p>
        <?php endif; ?>

        <section class="pf-verwalten" aria-labelledby="pfVerwalten">
          <h2 id="pfVerwalten">Verwalten</h2>

          <?php if ($hatStufe): ?>
            <form method="post" action="" class="pf-form">
              <?= csrf_field() ?>
              <input type="hidden" name="aktion" value="stufe">
              <label class="pf-label" for="spStufeWahl">Stufe</label>
              <div class="pf-zeile">
                <select id="spStufeWahl" name="stufe" class="ad-select">
                  <?php foreach (adminStufen() as $sk => $sl): ?>
                    <option value="<?= adminHtml($sk) ?>"<?= $sk === $aktuelleStufe ? ' selected' : '' ?>><?= adminHtml($sl) ?></option>
                  <?php endforeach; ?>
                </select>
                <button type="submit" class="ad-btn">Speichern</button>
              </div>
            </form>
          <?php endif; ?>

          <?php if ($istAdminKto): ?>
            <p class="ad-note">Das ist ein Admin-Konto. Es kann hier nicht gesperrt oder gelöscht werden.</p>

          <?php else: ?>
            <?php if ($hatStatus && $kannSperren): ?>
              <form method="post" action="" class="pf-form">
                <?= csrf_field() ?>
                <span class="pf-label">Konto</span>
                <?php if ($istGesperrt): ?>
                  <button type="submit" name="aktion" value="entsperren" class="ad-btn pf-voll">Konto freigeben</button>
                  <p class="pf-hilfetext">Gesperrt: Der Schüler kann sich nicht anmelden. Seine Daten und Punkte bleiben erhalten.</p>
                <?php else: ?>
                  <button type="submit" name="aktion" value="sperren" class="ad-btn ad-btn-ghost pf-voll"
                          onclick="return confirm('Dieses Konto sperren? Der Schüler kann sich dann nicht mehr anmelden.');">Konto sperren</button>
                  <p class="pf-hilfetext">Gesperrte Konten können sich nicht anmelden. Daten und Punkte bleiben erhalten.</p>
                <?php endif; ?>
              </form>
            <?php elseif ($hatStatus): ?>
              <p class="ad-hint">Sperren ist ausgeschaltet: Der Kontostatus (<code>account_status</code>, Typ <code><?= adminHtml($statusWerte['typ'] ?? '') ?></code><?= ($statusWerte['werte'] ?? []) !== [] ? ', Werte: ' . adminHtml(implode(', ', $statusWerte['werte'])) : '' ?>)
                hat keinen eindeutigen Wert für „aktiv“ und/oder „gesperrt“.</p>
            <?php else: ?>
              <p class="ad-hint">Sperren ist nicht möglich: Die Spalte <code>account_status</code> gibt es nicht.</p>
            <?php endif; ?>

            <details class="pf-gefahr">
              <summary>Schüler endgültig löschen</summary>
              <p class="pf-hilfetext">Löscht den Schüler mit Profil, Übungsergebnissen und allen anderen Daten, die zu ihm gehören.
                Das lässt sich nicht rückgängig machen. Im Zweifel besser nur sperren.</p>
              <form method="post" action="" class="pf-form">
                <?= csrf_field() ?>
                <label class="pf-label" for="spLoeschenMail">Zur Bestätigung die E-Mail-Adresse eintippen</label>
                <input class="ad-input" type="email" id="spLoeschenMail" name="bestaetigung" autocomplete="off" required
                       placeholder="<?= adminHtml((string) $schueler['email']) ?>">
                <button type="submit" name="aktion" value="loeschen" class="ad-btn is-danger pf-voll"
                        onclick="return confirm('Diesen Schüler ENDGÜLTIG löschen?');">Endgültig löschen</button>
              </form>
            </details>
          <?php endif; ?>
        </section>
      </aside>

      <!-- ===== Rechts/unten: wie läuft es, wo braucht er Hilfe? ===== -->
      <div class="pf-main">

        <section aria-label="Lernstand">
          <div class="sp2-stats">
            <div class="sp2-stat">
              <div class="kopf"><span class="ico" style="background:#1D4ED8"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.2 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/></svg></span>Punkte 3AS · Bac</div>
              <div class="zahl"><?= (int) $bereichSumme['3as']['best'] ?></div>
              <div class="lbl"><?= (int) $bereichSumme['3as']['lektionen'] ?> Lektionen mit Ergebnis · <?= (int) $bereichSumme['3as']['versuche'] ?> Versuche<?= $bereichSumme['3as']['max'] > 0 ? ' · ' . schuelerProzent($bereichSumme['3as']['best'], $bereichSumme['3as']['max']) . ' % Trefferquote' : '' ?></div>
            </div>
            <div class="sp2-stat">
              <div class="kopf"><span class="ico" style="background:#1E7A4F"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.2 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/></svg></span>Punkte 2AS</div>
              <div class="zahl"><?= (int) $bereichSumme['2as']['best'] ?></div>
              <div class="lbl"><?= (int) $bereichSumme['2as']['lektionen'] ?> Einheiten mit Ergebnis · <?= (int) $bereichSumme['2as']['versuche'] ?> Versuche<?= $bereichSumme['2as']['max'] > 0 ? ' · ' . schuelerProzent($bereichSumme['2as']['best'], $bereichSumme['2as']['max']) . ' % Trefferquote' : '' ?></div>
            </div>
            <div class="sp2-stat">
              <div class="kopf"><span class="ico" style="background:linear-gradient(135deg,#D9A441,#B7791F)"><svg width="19" height="19" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="20" r="1"/><circle cx="17" cy="20" r="1"/><path d="M2 3h3l2.6 12.5a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.2L20.5 7H6"/></svg></span>Käufe</div>
              <div class="zahl"><?= count($kaeufe) ?></div>
              <div class="lbl"><?= $hatOffenenKauf ? 'Eine Anfrage wartet auf deine Prüfung' : ($hatAktivenKauf ? 'Kurs ist freigeschaltet' : 'Noch kein Kauf') ?></div>
            </div>
          </div>
          <p class="pf-fussnote">Punkte sind getrennt nach 3AS und 2AS. Pro Lektion zählt das beste Ergebnis.</p>
        </section>

        <section class="sp2-karte" aria-labelledby="sp2Kaeufe">
          <h2 id="sp2Kaeufe">Käufe dieses Schülers</h2>
          <p class="sub">Was er gekauft hat oder kaufen möchte.</p>
          <?php if ($kaeufe === []): ?>
            <p class="sp2-leer">Noch kein Kauf und keine Kauf-Anfrage.</p>
          <?php else: foreach ($kaeufe as $kauf): $klasse = $klasseVonKurs($kauf['kurs'] ?? ''); ?>
            <article class="sp2-kauf<?= ($kauf['status'] ?? '') === 'offen' ? ' offen' : '' ?>">
              <div>
                <?php if ($klasse !== ''): ?><span class="sp2-klasse <?= $klasseBadge[$klasse][1] ?>"><?= $klasseBadge[$klasse][0] ?></span><?php endif; ?>
                <div class="meta"><strong><?= adminHtml($katalog[$kauf['kurs']]['titel'] ?? (string) ($kauf['kurs'] ?? '')) ?></strong><br>
                <?= adminHtml($zahlartText[$kauf['zahlart'] ?? ''] ?? (string) ($kauf['zahlart'] ?? '')) ?><?= !empty($kauf['referenz']) ? ' · Ref. ' . adminHtml((string) $kauf['referenz']) : '' ?></div>
              </div>
              <div class="betrag"><?= adminHtml(number_format((int) ($kauf['betrag_dzd'] ?? 0), 0, ',', ' ')) ?> <small>DZD</small></div>
              <div class="meta">Erstellt: <?= adminHtml(schuelerDatum((string) ($kauf['created_at'] ?? ''), true)) ?>
                <?php if (!empty($kauf['laeuft_bis'])): ?><br>Gültig bis: <?= adminHtml(schuelerDatum((string) $kauf['laeuft_bis'])) ?><?php endif; ?></div>
              <span class="sp2-pill <?= ($kauf['status'] ?? '') === 'offen' ? 'offen' : (($kauf['status'] ?? '') === 'bezahlt' ? 'bezahlt' : 'nein') ?>"><?= adminHtml($kaufStatusText[$kauf['status'] ?? ''] ?? (string) ($kauf['status'] ?? '')) ?></span>
              <?php if (!empty($kauf['beleg'])): ?>
                <a class="sp2-beleg" href="admin-beleg.php?id=<?= (int) $kauf['id'] ?>" target="_blank" rel="noopener"><img src="admin-beleg.php?id=<?= (int) $kauf['id'] ?>" alt="Beleg" onerror="this.style.display='none'">Beleg ansehen</a>
              <?php endif; ?>
            </article>
          <?php endforeach; endif; ?>
          <a class="sp2-link" href="admin-kaeufe.php?suche=<?= urlencode((string) $schueler['email']) ?>">In der Käufe-Seite öffnen →</a>
        </section>

        <section class="pf-hilfe" aria-labelledby="pfHilfe">
          <h2 id="pfHilfe">Wobei der Schüler Hilfe braucht</h2>
          <?php if ($items === []): ?>
            <p class="pf-leer">Noch keine Übung abgeschlossen. Sobald der Schüler eine Übung macht, siehst du hier, wo es hakt.</p>
          <?php elseif ($nSchwach === 0): ?>
            <p class="pf-gut">Keine Lektion liegt unter 50 % der Punkte.</p>
          <?php else: ?>
            <p class="pf-fussnote"><?= $nSchwach ?> <?= $nSchwach === 1 ? 'Lektion liegt' : 'Lektionen liegen' ?> unter 50 % der Punkte, die schwächsten zuerst.</p>
            <ul class="pf-hilfeliste">
              <?php foreach (array_slice($schwacheLektionen, 0, 8) as $w): ?>
                <li>
                  <span class="pf-hilfe-titel"><strong><?= adminHtml($w['thema']) ?></strong>, Lektion <?= (int) $w['lektion'] ?></span>
                  <span class="pf-hilfe-wert"><?= (int) $w['best'] ?> / <?= (int) $w['max'] ?> Punkte · <?= (int) $w['attempts'] ?> <?= (int) $w['attempts'] === 1 ? 'Versuch' : 'Versuche' ?></span>
                  <span class="pf-hilfe-bar" role="img" aria-label="<?= (int) $w['p'] ?> Prozent"><span style="width:<?= (int) $w['p'] ?>%"></span></span>
                </li>
              <?php endforeach; ?>
            </ul>
            <?php if ($nSchwach > 8): ?>
              <p class="pf-fussnote">und <?= $nSchwach - 8 ?> weitere, siehe die Themen unten.</p>
            <?php endif; ?>
          <?php endif; ?>
        </section>

        <section aria-labelledby="pfThemen">
          <h2 id="pfThemen">Ergebnisse nach Thema</h2>
          <?php if (!$gruppen): ?>
            <p class="pf-leer">Noch keine Ergebnisse.</p>
          <?php else: ?>
            <p class="pf-fussnote">Zusammen <?= (int) $summeBest ?> von <?= (int) $summeMax ?> möglichen Punkten. Offen sind die Themen mit schwachen Lektionen.</p>
        <?php $ti = 0; foreach ($gruppen as $themaKey => $g):
          $gp    = schuelerProzent((int) $g['best'], (int) $g['max']);
          $offen = $schwacheLektionen !== [] ? isset($schwachProThema[$themaKey]) : ($ti === 0);
          $ti++;
        ?>
          <details class="sp-thema"<?= $offen ? ' open' : '' ?>>
            <summary class="sp-thema-kopf">
              <span class="sp-thema-titel"><?= adminHtml($g['titel']) ?></span>
              <span class="sp-thema-info">
                <?php if (isset($schwachProThema[$themaKey])): ?><span class="sp-flag"><?= (int) $schwachProThema[$themaKey] ?> schwach</span><?php endif; ?>
                <?= (int) $g['best'] ?> / <?= (int) $g['max'] ?> Punkte (<?= $gp ?>%)
              </span>
            </summary>
            <div class="ad-table-wrap">
              <table class="ad-table">
                <thead><tr><th scope="col">Lektion</th><th scope="col" class="ad-num">Bestes Ergebnis</th><th scope="col">Quote</th><th scope="col" class="ad-num">Versuche</th></tr></thead>
                <tbody>
                <?php foreach ($g['zeilen'] as $z):
                  $p        = schuelerProzent($z['best'], $z['max']);
                  $schwach  = $z['max'] > 0 && $p < 50;
                ?>
                  <tr<?= $schwach ? ' class="is-schwach"' : '' ?>>
                    <td data-label="Lektion">Lektion <?= (int) $z['lektion'] ?></td>
                    <td data-label="Bestes Ergebnis" class="ad-num"><?= (int) $z['best'] ?> / <?= (int) $z['max'] ?></td>
                    <td data-label="Quote"><span class="sp-bar <?= $p >= 80 ? 'gut' : ($p < 50 ? 'schwach' : '') ?>"><span style="width:<?= $p ?>%"></span></span><?= $p ?>%<?php if ($schwach): ?> <span class="sp-flag">schwach</span><?php endif; ?></td>
                    <td data-label="Versuche" class="ad-num"><?= (int) $z['attempts'] ?></td>
                  </tr>
                <?php endforeach; ?>
                </tbody>
              </table>
            </div>
          </details>
        <?php endforeach; ?>
          <?php endif; ?>
        </section>

        <section class="sp2-karte" aria-labelledby="pf2as">
          <h2 id="pf2as">Ergebnisse 2AS</h2>
          <p class="sub">Punkte 2AS: <?= (int) $bereichSumme['2as']['best'] ?> · <?= (int) $bereichSumme['2as']['lektionen'] ?> Einheiten mit Ergebnis.</p>
          <?php if ($items2as === []): ?>
            <p class="sp2-leer">Noch keine 2AS-Ergebnisse. Sobald der Schüler eine 2AS-Übung prüft, erscheinen seine Punkte hier.</p>
          <?php else: foreach ($items2as as $z): $p = schuelerProzent((int) $z['best_score'], (int) $z['max_score']); ?>
            <div class="sp2-zeile">
              <span><strong>Einheit <?= (int) $z['lektion'] ?></strong><?= trim((string) ($z['thema'] ?? '')) !== '' ? ' · ' . adminHtml((string) $z['thema']) : '' ?></span>
              <span><?= (int) $z['best_score'] ?> / <?= (int) $z['max_score'] ?> Punkte · <?= $p ?>% · <?= (int) $z['attempts'] ?> <?= (int) $z['attempts'] === 1 ? 'Versuch' : 'Versuche' ?><?php if ((int) $z['max_score'] > 0 && $p < 50): ?> <span class="sp-flag">schwach</span><?php endif; ?></span>
            </div>
          <?php endforeach; endif; ?>
        </section>

      </div>
    </div>
  <?php endif; ?>
</main>
</body>
</html>
