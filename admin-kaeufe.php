<?php
declare(strict_types=1);

/**
 * Admin – Kaeufe / Freischaltungen (Bezahlschranke).
 *
 * - Offene Kauf-Anfragen pruefen: freischalten (bezahlt) oder ablehnen.
 * - Bezahlte Kaeufe entziehen (stornieren).
 * - Einen Schueler direkt freischalten (z. B. bar bezahlt): unten im
 *   Formular Nutzer-ID + Kurs waehlen. Die Nutzer-ID steht in admin.php
 *   bzw. in der URL von admin-schueler.php?id=...
 *
 * Zugriff nur fuer ADMIN_EMAILS (.env), wie alle Admin-Seiten.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/config/zugang.php';

$user = requireAdmin();

$currentLang = currentLanguage();
$activePage  = null;
$pdo         = db();
$katalog     = kursKatalog();

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!csrf_validate($_POST['csrf_token'] ?? null)) {
        $_SESSION['admin_flash'] = ['fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.'];
    } else {
        $aktion = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
        try {
            if ($aktion === 'freischalten' || $aktion === 'direkt') {
                $zielId = (int) ($_POST['user_id'] ?? 0);
                $kurs   = is_string($_POST['kurs'] ?? null) ? $_POST['kurs'] : '';
                $kaufId = (int) ($_POST['kauf_id'] ?? 0);
                if ($aktion === 'freischalten' && $kaufId > 0) {
                    // Offene Anfrage: Nutzer + Kurs kommen aus der Anfrage selbst.
                    $st = $pdo->prepare('SELECT user_id, kurs FROM kaeufe WHERE id = :id LIMIT 1');
                    $st->execute(['id' => $kaufId]);
                    $row = $st->fetch();
                    if ($row) {
                        $zielId = (int) $row['user_id'];
                        $kurs   = (string) $row['kurs'];
                    }
                }
                $ok = $zielId > 0 && kursIstGueltig($kurs) && kaufFreischalten($zielId, $kurs, 365);
                $_SESSION['admin_flash'] = $ok
                    ? ['ok', 'Kurs wurde freigeschaltet (12 Monate).']
                    : ['fehler', 'Freischaltung nicht moeglich (Nutzer/Kurs pruefen).'];
            } elseif ($aktion === 'ablehnen' || $aktion === 'stornieren') {
                $kaufId = (int) ($_POST['kauf_id'] ?? 0);
                $ok = kaufSetzeStatus($kaufId, $aktion === 'ablehnen' ? 'abgelehnt' : 'storniert');
                $_SESSION['admin_flash'] = $ok
                    ? ['ok', $aktion === 'ablehnen' ? 'Anfrage abgelehnt.' : 'Kauf storniert – Videos sind wieder gesperrt.']
                    : ['fehler', 'Das hat nicht geklappt.'];
            } else {
                $_SESSION['admin_flash'] = ['fehler', 'Unbekannte Aktion.'];
            }
        } catch (Throwable $e) {
            error_log('admin-kaeufe.php: ' . $e->getMessage());
            $_SESSION['admin_flash'] = ['fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.'];
        }
    }
    header('Location: admin-kaeufe.php');
    exit;
}

// ---- Statistiken, Filter, Schuelerliste (Anzeige) ----
$alleNutzer = [];
try {
    $stN = $pdo->query('SELECT id, name, email FROM users ORDER BY name ASC LIMIT 1000');
    $alleNutzer = $stN ? ($stN->fetchAll() ?: []) : [];
} catch (Throwable $e) {
    error_log('admin-kaeufe.php (nutzerliste): ' . $e->getMessage());
}
$filterStatus = is_string($_GET['status'] ?? null) && in_array($_GET['status'], ['offen', 'bezahlt', 'abgelehnt', 'storniert'], true) ? $_GET['status'] : 'alle';
$suche = is_string($_GET['suche'] ?? null) ? trim($_GET['suche']) : '';
$filterKlasse = is_string($_GET['klasse'] ?? null) && in_array($_GET['klasse'], ['3as', '2as', 'bundle'], true) ? $_GET['klasse'] : 'alle';

$meldung = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

$kaeufe = [];
$fehler = null;
try {
    kaeufeTabelleBereit($pdo);
    $stufeSql = function_exists('adminHatStufe') && adminHatStufe($pdo) ? ', u.stufe AS nutzer_stufe' : ', NULL AS nutzer_stufe';
    $st = $pdo->query(
        'SELECT k.*, u.name AS nutzer_name, u.email AS nutzer_email' . $stufeSql . '
         FROM kaeufe k JOIN users u ON u.id = k.user_id
         ORDER BY (k.status = \'offen\') DESC, k.created_at DESC
         LIMIT 200'
    );
    $kaeufe = $st ? ($st->fetchAll() ?: []) : [];
} catch (Throwable $e) {
    error_log('admin-kaeufe.php (laden): ' . $e->getMessage());
    $fehler = 'Die Kaeufe konnten nicht geladen werden.';
}

$statOffen = 0; $statAktiv = 0; $statEinnahmen = 0;
foreach ($kaeufe as $k) {
    if (($k['status'] ?? '') === 'offen') { $statOffen++; }
    if (($k['status'] ?? '') === 'bezahlt') {
        $statEinnahmen += (int) $k['betrag_dzd'];
        if (empty($k['laeuft_bis']) || strtotime((string) $k['laeuft_bis']) > time()) { $statAktiv++; }
    }
}
$klasseVonKurs = static function ($kurs): string {
    return match ((string) $kurs) { 'bac' => '3as', '2as' => '2as', 'bundle' => 'bundle', default => '' };
};
$klasseBadge = [
    '3as'    => ['3AS · Bac', 'klasse-3as'],
    '2as'    => ['2AS', 'klasse-2as'],
    'bundle' => ['Bundle 3AS+2AS', 'klasse-bundle'],
];
$gefiltert = array_values(array_filter($kaeufe, static function ($k) use ($filterStatus, $suche, $filterKlasse, $klasseVonKurs) {
    if ($filterKlasse !== 'alle' && $klasseVonKurs($k['kurs'] ?? '') !== $filterKlasse) { return false; }
    if ($filterStatus !== 'alle' && ($k['status'] ?? '') !== $filterStatus) { return false; }
    if ($suche !== '') {
        $text = mb_strtolower((string) ($k['nutzer_name'] ?? '') . ' ' . (string) ($k['nutzer_email'] ?? ''));
        if (!str_contains($text, mb_strtolower($suche))) { return false; }
    }
    return true;
}));
$zahlartText = ['ccp' => 'CCP', 'baridimob' => 'BaridiMob', 'chargily' => 'Karte (Chargily)', 'manuell' => 'Manuell / bar'];
$statusText  = ['offen' => 'offen – wartet', 'bezahlt' => 'freigeschaltet', 'abgelehnt' => 'abgelehnt', 'storniert' => 'storniert'];
$wartetSeit = static function ($k): string {
    if (($k['status'] ?? '') !== 'offen') { return ''; }
    $stunden = (int) floor((time() - strtotime((string) $k['created_at'])) / 3600);
    if ($stunden < 1) { return 'wartet seit < 1 Std.'; }
    if ($stunden < 48) { return 'wartet seit ' . $stunden . ' Std.'; }
    return 'wartet seit ' . (int) floor($stunden / 24) . ' Tagen';
};
?>
<!DOCTYPE html>
<html lang="de">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Käufe – Admin — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
<style>
.kf-hero{background:linear-gradient(135deg,#0B1F3A,#14315E 60%,#1D4ED8);border-radius:22px;padding:28px 28px 24px;color:#fff;box-shadow:0 18px 40px rgba(11,31,58,.28);margin-bottom:18px}
.kf-hero h1{margin:0;font-size:30px;letter-spacing:-.02em}
.kf-hero p{margin:6px 0 0;color:#BFD2F2;font-size:14.5px}
.kf-stats{display:grid;grid-template-columns:repeat(4,1fr);gap:14px;margin-top:22px}
.kf-stat{background:rgba(255,255,255,.08);border:1px solid rgba(255,255,255,.16);border-radius:16px;padding:16px;backdrop-filter:blur(4px)}
.kf-stat .kf-ico{width:38px;height:38px;border-radius:11px;display:flex;align-items:center;justify-content:center;background:rgba(255,255,255,.12);color:#E9C46A;margin-bottom:10px}
.kf-stat .zahl{font-size:28px;font-weight:800;line-height:1.1}
.kf-stat .lbl{font-size:12.5px;color:#BFD2F2;margin-top:3px;line-height:1.4}
.kf-stat.warnung{background:linear-gradient(135deg,rgba(217,164,65,.32),rgba(217,164,65,.14));border-color:#D9A441}
.kf-stat.warnung .zahl{color:#FFE3A3}
.kf-toolbar{display:flex;gap:10px;flex-wrap:wrap;align-items:center;margin:18px 0}
.kf-chip{padding:9px 16px;border-radius:999px;border:1.5px solid #D8DEEA;background:#fff;color:#334155;text-decoration:none;font-size:13.5px;font-weight:700;transition:.15s}
.kf-chip:hover{border-color:#1D4ED8;color:#1D4ED8}
.kf-chip.aktiv{background:#0B1F3A;border-color:#0B1F3A;color:#fff}
.kf-suche{display:flex;gap:8px;margin-left:auto}
.kf-suche-box{position:relative}
.kf-suche-box svg{position:absolute;left:12px;top:50%;transform:translateY(-50%);color:#94A3B8}
.kf-suche input{padding:11px 14px 11px 38px;border:1.5px solid #D8DEEA;border-radius:12px;font-size:14px;background:#fff;min-width:240px}
.kf-suche button{background:#1D4ED8;color:#fff;border:0;border-radius:12px;padding:0 20px;font-weight:800;cursor:pointer}
.kf-liste{display:grid;gap:12px;margin-bottom:30px}
.kf-karte{background:#fff;border:1px solid #E2E8F0;border-radius:18px;padding:18px 20px;display:grid;grid-template-columns:2.2fr 1.4fr 1fr 1.2fr 1.1fr auto;gap:16px;align-items:center;transition:.15s}
.kf-karte:hover{box-shadow:0 12px 30px rgba(11,31,58,.10);transform:translateY(-1px)}
.kf-karte.offen{border:1.5px solid #D9A441;background:linear-gradient(90deg,#FFF9EC,#fff 45%)}
.kf-person{display:flex;gap:13px;align-items:center;min-width:0}
.kf-avatar{width:48px;height:48px;flex:0 0 48px;border-radius:50%;background:linear-gradient(135deg,#1D4ED8,#0B1F3A);color:#fff;display:flex;align-items:center;justify-content:center;font-weight:800;font-size:19px}
.kf-person a{font-weight:800;color:#0B1F3A;text-decoration:none;font-size:15.5px}
.kf-person small{display:block;color:#64748B;font-size:12.5px;overflow-wrap:anywhere}
.kf-kurs{font-weight:700;color:#1E293B;font-size:14px}
.kf-kurs small{display:block;color:#64748B;font-weight:600;margin-top:2px}
.kf-betrag{font-size:20px;font-weight:800;color:#0B1F3A;white-space:nowrap}
.kf-betrag small{font-size:12px;color:#64748B}
.kf-meta{font-size:13px;color:#475569;line-height:1.55}
.kf-meta small{color:#94A3B8}
.kf-beleg{display:inline-flex;align-items:center;gap:7px;color:#1D4ED8;font-weight:800;text-decoration:none;font-size:13.5px}
.kf-beleg img{width:52px;height:40px;object-fit:cover;border-radius:8px;border:1px solid #E2E8F0}
.kf-pill{display:inline-block;font-weight:800;font-size:12px;padding:5px 12px;border-radius:999px;white-space:nowrap}
.kf-pill.offen{background:#FBF0DA;color:#8A5A00}
.kf-pill.bezahlt{background:#E2F2E8;color:#14663C}
.kf-pill.nein{background:#FDECEC;color:#B42318}
.kf-wartet{display:block;font-size:12px;color:#8A5A00;font-weight:800;margin-top:5px}
.kf-aktionen{display:flex;flex-direction:column;gap:8px}
.kf-btn{border-radius:11px;padding:11px 18px;font-weight:800;font-size:14px;cursor:pointer;white-space:nowrap}
.kf-btn.ok{background:#1E7A4F;color:#fff;border:0;box-shadow:0 6px 16px rgba(30,122,79,.3)}
.kf-btn.ok:hover{background:#17663F}
.kf-btn.nein{background:#fff;color:#B42318;border:1.5px solid #F1B8B2}
.kf-btn.nein:hover{background:#FFF5F4}
.kf-klasse{display:inline-block;font-weight:800;font-size:13px;padding:6px 14px;border-radius:999px;margin-bottom:6px;white-space:nowrap}
.kf-klasse.klasse-3as{background:#1D4ED8;color:#fff}
.kf-klasse.klasse-2as{background:#1E7A4F;color:#fff}
.kf-klasse.klasse-bundle{background:linear-gradient(135deg,#D9A441,#B7791F);color:#fff}
.kf-profil-stufe{display:block;font-size:12.5px;color:#64748B;font-weight:700;margin-top:2px}
.kf-achtung{display:block;background:#FFF4D6;border:1px solid #D9A441;color:#8A5A00;font-weight:800;font-size:12.5px;border-radius:10px;padding:7px 10px;margin-top:7px;line-height:1.4}
.kf-btn.profil{display:block;text-align:center;text-decoration:none;background:#EEF2F8;color:#0B1F3A;border:1.5px solid #C7D2E4}
.kf-btn.profil:hover{background:#E2EAF6}
.kf-toolbar-label{font-size:12.5px;font-weight:800;color:#64748B;text-transform:uppercase;letter-spacing:.04em}
.kf-leer{background:#fff;border:1.5px dashed #CBD5E1;border-radius:18px;padding:34px;text-align:center;color:#64748B;margin-bottom:30px}
.kf-form{background:#fff;border:1px solid #E2E8F0;border-radius:20px;padding:24px;max-width:620px;box-shadow:0 10px 28px rgba(11,31,58,.07)}
.kf-form h2{margin:0 0 4px;color:#0B1F3A}
.kf-form p{margin:0 0 8px;color:#64748B;font-size:14px}
.kf-form label{display:block;font-size:13px;font-weight:800;color:#334155;margin:14px 0 6px}
.kf-form select{width:100%;padding:12px 14px;border:1.5px solid #D8DEEA;border-radius:12px;font-size:14.5px;background:#fff}
.kf-form button{margin-top:18px;background:linear-gradient(135deg,#1D4ED8,#0B1F3A);color:#fff;border:0;border-radius:12px;padding:13px 24px;font-weight:800;font-size:15px;cursor:pointer}
.kf-meldung{border-radius:14px;padding:14px 18px;font-weight:700;margin-bottom:16px}
.kf-meldung.ok{background:#E2F2E8;color:#14663C}
.kf-meldung.fehler{background:#FDECEC;color:#B42318}
@media(max-width:1000px){.kf-stats{grid-template-columns:repeat(2,1fr)}.kf-karte{grid-template-columns:1fr 1fr}.kf-aktionen{flex-direction:row}}
@media(max-width:600px){.kf-stats{grid-template-columns:1fr 1fr}.kf-karte{grid-template-columns:1fr}.kf-suche{margin-left:0;width:100%}.kf-suche input{min-width:0;width:100%}.kf-suche-box{flex:1}}
</style>
</head>
<body>
  <?php include __DIR__ . '/header.php'; ?>
  <main class="ad-wrap" dir="ltr" lang="de">
    <?php $adminTab = 'kaeufe'; include __DIR__ . '/admin-nav.php'; ?>

    <section class="kf-hero">
      <h1>Käufe &amp; Freischaltungen</h1>
      <p>Belege prüfen, Schüler freischalten und Einnahmen im Blick behalten.</p>
      <div class="kf-stats">
        <div class="kf-stat<?= $statOffen > 0 ? ' warnung' : '' ?>"><div class="kf-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></div><div class="zahl"><?= $statOffen ?></div><div class="lbl">Offene Anfragen – warten auf deine Prüfung</div></div>
        <div class="kf-stat"><div class="kf-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 6 9 17l-5-5"/></svg></div><div class="zahl"><?= $statAktiv ?></div><div class="lbl">Aktive Käufe (freigeschaltet)</div></div>
        <div class="kf-stat"><div class="kf-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="2" y="6" width="20" height="12" rx="2"/><circle cx="12" cy="12" r="2.5"/></svg></div><div class="zahl"><?= adminHtml(number_format($statEinnahmen, 0, ',', ' ')) ?> DZD</div><div class="lbl">Einnahmen gesamt (freigeschaltete Käufe)</div></div>
        <div class="kf-stat"><div class="kf-ico"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="9" cy="20" r="1"/><circle cx="17" cy="20" r="1"/><path d="M2 3h3l2.6 12.5a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.2L20.5 7H6"/></svg></div><div class="zahl"><?= count($kaeufe) ?></div><div class="lbl">Käufe / Anfragen gesamt</div></div>
      </div>
    </section>

    <?php if ($meldung !== null): ?>
      <p class="kf-meldung <?= ($meldung[0] ?? '') === 'ok' ? 'ok' : 'fehler' ?>" role="status"><?= adminHtml((string) $meldung[1]) ?></p>
    <?php endif; ?>
    <?php if ($fehler !== null): ?>
      <p class="kf-meldung fehler" role="alert"><?= adminHtml(str_replace('Kaeufe', 'Käufe', $fehler)) ?></p>
    <?php endif; ?>

    <div class="kf-toolbar">
      <?php foreach (['alle' => 'Alle', 'offen' => 'Offen', 'bezahlt' => 'Freigeschaltet', 'abgelehnt' => 'Abgelehnt', 'storniert' => 'Storniert'] as $wert => $text): ?>
        <a class="kf-chip<?= $filterStatus === $wert ? ' aktiv' : '' ?>" href="admin-kaeufe.php?status=<?= $wert ?>&klasse=<?= $filterKlasse ?><?= $suche !== '' ? '&suche=' . urlencode($suche) : '' ?>"><?= $text ?></a>
      <?php endforeach; ?>
      <span class="kf-toolbar-label">Klasse:</span>
      <?php foreach (['alle' => 'Alle Klassen', '3as' => '3AS · Bac', '2as' => '2AS', 'bundle' => 'Bundle'] as $wert => $text): ?>
        <a class="kf-chip<?= $filterKlasse === $wert ? ' aktiv' : '' ?>" href="admin-kaeufe.php?status=<?= $filterStatus ?>&klasse=<?= $wert ?><?= $suche !== '' ? '&suche=' . urlencode($suche) : '' ?>"><?= $text ?></a>
      <?php endforeach; ?>
      <form class="kf-suche" method="get" action="admin-kaeufe.php">
        <input type="hidden" name="status" value="<?= adminHtml($filterStatus) ?>">
        <input type="hidden" name="klasse" value="<?= adminHtml($filterKlasse) ?>">
        <span class="kf-suche-box"><svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg><input type="search" name="suche" value="<?= adminHtml($suche) ?>" placeholder="Schüler suchen (Name / E-Mail)"></span>
        <button type="submit">Suchen</button>
      </form>
    </div>

    <?php if ($kaeufe === []): ?>
      <div class="kf-leer">Noch keine Käufe oder Anfragen vorhanden.</div>
    <?php elseif ($gefiltert === []): ?>
      <div class="kf-leer">Für diesen Filter gibt es keine Einträge.</div>
    <?php else: ?>
      <div class="kf-liste">
        <?php foreach ($gefiltert as $kauf): ?>
          <article class="kf-karte<?= ($kauf['status'] ?? '') === 'offen' ? ' offen' : '' ?>">
            <div class="kf-person">
              <span class="kf-avatar"><?= adminHtml(mb_strtoupper(mb_substr((string) $kauf['nutzer_name'], 0, 1))) ?></span>
              <span><a href="admin-schueler.php?id=<?= (int) $kauf['user_id'] ?>"><?= adminHtml((string) $kauf['nutzer_name']) ?></a>
              <small><?= adminHtml((string) $kauf['nutzer_email']) ?> · ID <?= (int) $kauf['user_id'] ?></small></span>
            </div>
            <div class="kf-kurs">
              <?php $klasse = $klasseVonKurs($kauf['kurs'] ?? ''); $profilStufe = strtoupper(trim((string) ($kauf['nutzer_stufe'] ?? ''))); ?>
              <?php if ($klasse !== ''): ?><span class="kf-klasse <?= $klasseBadge[$klasse][1] ?>"><?= $klasseBadge[$klasse][0] ?></span><br><?php endif; ?>
              <?= adminHtml($katalog[$kauf['kurs']]['titel'] ?? (string) $kauf['kurs']) ?>
              <?php if ($profilStufe === '3AS' || $profilStufe === '2AS'): ?><span class="kf-profil-stufe">Profil: <?= $profilStufe ?></span><?php endif; ?>
              <?php if (($klasse === '3as' && $profilStufe === '2AS') || ($klasse === '2as' && $profilStufe === '3AS')): ?><span class="kf-achtung">⚠ Achtung: Profil sagt <?= $profilStufe ?>, Kauf ist <?= strtoupper($klasse) ?></span><?php endif; ?>
              <small><?= adminHtml($zahlartText[$kauf['zahlart'] ?? ''] ?? (string) $kauf['zahlart']) ?><?php if (!empty($kauf['referenz'])): ?> · Ref.: <?= adminHtml((string) $kauf['referenz']) ?><?php endif; ?></small>
            </div>
            <div class="kf-betrag"><?= adminHtml(number_format((int) $kauf['betrag_dzd'], 0, ',', ' ')) ?> <small>DZD</small></div>
            <div class="kf-meta">
              <?php if (!empty($kauf['beleg'])): ?>
                <a class="kf-beleg" href="admin-beleg.php?id=<?= (int) $kauf['id'] ?>" target="_blank" rel="noopener"><img src="admin-beleg.php?id=<?= (int) $kauf['id'] ?>" alt="Beleg" onerror="this.style.display='none'">Beleg ansehen</a>
              <?php else: ?><small>kein Beleg</small><?php endif; ?>
              <br><small>Erstellt: <?= adminHtml(date('d.m.Y H:i', strtotime((string) $kauf['created_at']) ?: time())) ?></small>
              <br><small>Gültig bis: <?= !empty($kauf['laeuft_bis']) ? adminHtml(date('d.m.Y', strtotime((string) $kauf['laeuft_bis']) ?: time())) : '–' ?></small>
            </div>
            <div>
              <span class="kf-pill <?= ($kauf['status'] ?? '') === 'offen' ? 'offen' : (($kauf['status'] ?? '') === 'bezahlt' ? 'bezahlt' : 'nein') ?>"><?= adminHtml($statusText[$kauf['status'] ?? ''] ?? (string) $kauf['status']) ?></span>
              <?php $w = $wartetSeit($kauf); if ($w !== ''): ?><span class="kf-wartet"><?= adminHtml($w) ?></span><?php endif; ?>
            </div>
            <div class="kf-aktionen">
              <a class="kf-btn profil" href="admin-schueler.php?id=<?= (int) $kauf['user_id'] ?>">👤 Profil ansehen</a>
              <?php if (($kauf['status'] ?? '') === 'offen'): ?>
                <form method="post" action="admin-kaeufe.php" style="display:contents">
                  <?= csrf_field() ?>
                  <input type="hidden" name="kauf_id" value="<?= (int) $kauf['id'] ?>">
                  <button type="submit" name="aktion" value="freischalten" class="kf-btn ok">✓ Freischalten</button>
                  <button type="submit" name="aktion" value="ablehnen" class="kf-btn nein" onclick="return confirm('Diese Anfrage ablehnen?');">Ablehnen</button>
                </form>
              <?php elseif (($kauf['status'] ?? '') === 'bezahlt'): ?>
                <form method="post" action="admin-kaeufe.php" style="display:contents">
                  <?= csrf_field() ?>
                  <input type="hidden" name="kauf_id" value="<?= (int) $kauf['id'] ?>">
                  <button type="submit" name="aktion" value="stornieren" class="kf-btn nein" onclick="return confirm('Diesen Kauf stornieren? Die Videos werden wieder gesperrt.');">Stornieren</button>
                </form>
              <?php endif; ?>
            </div>
          </article>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>

    <form class="kf-form" method="post" action="admin-kaeufe.php">
      <h2>Schüler direkt freischalten</h2>
      <p>Zum Beispiel, wenn ein Schüler bar bezahlt hat.</p>
      <?= csrf_field() ?>
      <label for="user_id">Schüler auswählen (Name – E-Mail)</label>
      <select id="user_id" name="user_id" required>
        <option value="">– bitte wählen –</option>
        <?php foreach ($alleNutzer as $n): ?>
          <option value="<?= (int) $n['id'] ?>"><?= adminHtml((string) $n['name']) ?> – <?= adminHtml((string) $n['email']) ?></option>
        <?php endforeach; ?>
      </select>
      <label for="kurs">Kurs</label>
      <select id="kurs" name="kurs" required>
        <?php foreach ($katalog as $kursKey => $kursInfo): ?>
          <option value="<?= adminHtml($kursKey) ?>"><?= adminHtml($kursInfo['titel']) ?> – <?= adminHtml(number_format((int) $kursInfo['preis'], 0, ',', ' ')) ?> DZD</option>
        <?php endforeach; ?>
      </select>
      <button type="submit" name="aktion" value="direkt" onclick="return confirm('Diesen Schüler jetzt für 12 Monate freischalten?');">Freischalten (12 Monate)</button>
    </form>
  </main>
</body>
</html>
