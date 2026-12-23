<?php
declare(strict_types=1);

/**
 * Admin – Termine (einfach).
 *
 * Die Seite beantwortet nur drei Fragen, in dieser Reihenfolge:
 *   1. Wer kommt heute?   2. Wer kommt morgen?   3. Freie Zeiten hinzufügen.
 * Alles andere (Kalender, alle Termine, Statistiken, viele Tage auf einmal)
 * ist eingeklappt. Die Logik ist unverändert: Tabelle "termine", jede
 * Änderung ein POST mit CSRF-Token, danach Redirect.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/termine-lib.php';

$user = requireAdmin();

$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$activePage  = null;

$pdo = db();

$ansichten = ['kommend' => 'Kommend', 'gebucht' => 'Gebucht', 'frei' => 'Frei', 'vergangen' => 'Vergangen'];
$ansicht   = $_GET['ansicht'] ?? ($_POST['ansicht'] ?? 'kommend');
if (!is_string($ansicht) || !isset($ansichten[$ansicht])) {
    $ansicht = 'kommend';
}
$tag      = terminTagParam($_GET['tag'] ?? ($_POST['tag'] ?? null));
$monatKey = terminMonatKey($_GET['monat'] ?? ($_POST['monat'] ?? null)) ?? ($tag !== null ? substr($tag, 0, 7) : null);

$zurueckQuery = [];
if ($ansicht !== 'kommend') {
    $zurueckQuery['ansicht'] = $ansicht;
}
if ($monatKey !== null) {
    $zurueckQuery['monat'] = $monatKey;
}
if ($tag !== null) {
    $zurueckQuery['tag'] = $tag;
}
$zurueckUrl = 'admin-termine.php' . ($zurueckQuery !== [] ? '?' . http_build_query($zurueckQuery) : '') . '#termine';

$eingerichtet = terminTabelleDa($pdo);

/** Gespeicherte Wochen-Vorlage laden (null, wenn keine da ist). Defensiv. */
function atVorlageLaden(PDO $pdo): ?array
{
    try {
        if (!adminTabelleDa($pdo, 'termin_vorlage')) {
            return null;
        }
        $row = $pdo->query('SELECT tage, zeit, zeit_bis, dauer FROM termin_vorlage WHERE id = 1')->fetch();
        if (!is_array($row)) {
            return null;
        }
        $tage = array_values(array_filter(array_map('intval', explode(',', (string) $row['tage'])), static fn ($d) => $d >= 1 && $d <= 7));
        return [
            'tage'     => $tage,
            'zeit'     => substr((string) $row['zeit'], 0, 5),
            'zeit_bis' => substr((string) $row['zeit_bis'], 0, 5),
            'dauer'    => in_array((int) $row['dauer'], TERMIN_DAUERN, true) ? (int) $row['dauer'] : 30,
        ];
    } catch (Throwable $e) {
        return null;
    }
}

/** Wochen-Vorlage speichern (Tabelle wird bei Bedarf angelegt). Defensiv. */
function atVorlageSpeichern(PDO $pdo, array $tage, string $zeit, string $zeitBis, int $dauer): void
{
    try {
        $pdo->exec(
            'CREATE TABLE IF NOT EXISTS termin_vorlage (
                id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
                tage VARCHAR(20) NOT NULL DEFAULT \'\',
                zeit VARCHAR(5) NOT NULL DEFAULT \'18:00\',
                zeit_bis VARCHAR(5) NOT NULL DEFAULT \'\',
                dauer SMALLINT UNSIGNED NOT NULL DEFAULT 30
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4'
        );
        $stmt = $pdo->prepare(
            'INSERT INTO termin_vorlage (id, tage, zeit, zeit_bis, dauer) VALUES (1, :tage, :zeit, :bis, :dauer)
             ON DUPLICATE KEY UPDATE tage = VALUES(tage), zeit = VALUES(zeit), zeit_bis = VALUES(zeit_bis), dauer = VALUES(dauer)'
        );
        $stmt->execute([':tage' => implode(',', $tage), ':zeit' => $zeit, ':bis' => $zeitBis, ':dauer' => $dauer]);
    } catch (Throwable $e) {
        error_log('admin-termine.php (Vorlage): ' . $e->getMessage());
    }
}

// ---- Einrichtung: Tabelle per Knopfdruck anlegen (nur Admin, nur wenn sie fehlt) -----
if (!$eingerichtet && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!terminCsrfOk()) {
        terminFlashSetzen('fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.');
    } elseif ((is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '') === 'einrichten') {
        try {
            $erg = terminTabelleAnlegen($pdo);
            terminFlashSetzen($erg['ok'] ? 'ok' : 'fehler', $erg['text']);
        } catch (Throwable $e) {
            error_log('admin-termine.php (Einrichtung): ' . $e->getMessage());
            terminFlashSetzen('fehler', 'Die Tabelle konnte nicht angelegt werden (fehlen Rechte?). Details stehen im PHP-Fehlerprotokoll.');
        }
    }
    header('Location: admin-termine.php');
    exit;
}

// ---- Änderungen (POST) ------------------------------------------------------
if ($eingerichtet && ($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!terminCsrfOk()) {
        terminFlashSetzen('fehler', 'Die Sitzung ist abgelaufen. Bitte versuche es noch einmal.');
    } else {
        $aktion = is_string($_POST['aktion'] ?? null) ? $_POST['aktion'] : '';
        try {
            if ($aktion === 'anlegen') {
                $erg = terminAnlegen($pdo, $_POST);
            } elseif ($aktion === 'vorlage') {
                // Feste Zeiten jede Woche: Vorlage speichern + nächste 4 Wochen erzeugen.
                $tage = [];
                if (is_array($_POST['tage'] ?? null)) {
                    foreach ($_POST['tage'] as $t) {
                        $n = (int) $t;
                        if ($n >= 1 && $n <= 7) {
                            $tage[] = $n;
                        }
                    }
                }
                $tage = array_values(array_unique($tage));
                sort($tage);
                if ($tage === []) {
                    $erg = terminErgebnis(false, 'Bitte mindestens einen Wochentag anklicken.');
                } else {
                    $zeit    = terminText($_POST, 'zeit');
                    $zeitBis = terminText($_POST, 'zeit_bis');
                    $dauer   = (int) terminText($_POST, 'dauer');
                    atVorlageSpeichern($pdo, $tage, $zeit, $zeitBis, $dauer);
                    $erg = terminAnlegen($pdo, [
                        'datum'       => terminJetzt($pdo)->format('Y-m-d'),
                        'zeit'        => $zeit,
                        'zeit_bis'    => $zeitBis,
                        'dauer'       => (string) $dauer,
                        'pause'       => '0',
                        'tage'        => $tage,
                        'wiederholen' => 'woechentlich',
                        'anzahl'      => '4',
                        'notiz'       => '',
                    ]);
                }
            } elseif ($aktion === 'absagen' || $aktion === 'loeschen') {
                $erg = terminAdminAktion($pdo, $aktion, (int) terminText($_POST, 'id'));
            } else {
                $erg = terminErgebnis(false, 'Unbekannte Aktion.');
            }
            terminFlashSetzen($erg['ok'] ? 'ok' : 'fehler', $erg['text']);
        } catch (Throwable $e) {
            error_log('admin-termine.php: ' . $e->getMessage());
            terminFlashSetzen('fehler', 'Das hat nicht geklappt. Details stehen im PHP-Fehlerprotokoll.');
        }
    }
    header('Location: ' . $zurueckUrl);
    exit;
}

$flash = terminFlashHolen();

/**
 * Gebuchte Termine eines Tages mit Klasse und Telefon (falls vorhanden).
 *
 * @return list<array<string, mixed>>
 */
function atTagesTermine(PDO $pdo, string $datum): array
{
    $stufeSql = adminHatStufe($pdo) ? 'u.stufe AS stufe' : "NULL AS stufe";
    $join     = '';
    $telSql   = 'NULL AS telefon';
    try {
        if (adminTabelleDa($pdo, 'user_profiles')) {
            $stmt = $pdo->prepare(
                "SELECT COUNT(*) FROM information_schema.columns
                 WHERE table_schema = DATABASE() AND table_name = 'user_profiles' AND column_name = 'phone'"
            );
            $stmt->execute();
            if ((int) $stmt->fetchColumn() > 0) {
                $join   = ' LEFT JOIN user_profiles p ON p.user_id = u.id';
                $telSql = 'p.phone AS telefon';
            }
        }
    } catch (Throwable $e) {
        $join = '';
    }
    $stmt = $pdo->prepare(
        'SELECT t.id, t.start_at, t.dauer_min, t.notiz, t.user_id,
                u.name AS schueler, ' . $stufeSql . ', ' . $telSql . '
         FROM termine t
         LEFT JOIN users u ON u.id = t.user_id' . $join . "
         WHERE t.status = 'gebucht' AND t.start_at >= :von AND t.start_at < :bis
         ORDER BY t.start_at ASC, t.id ASC"
    );
    $stmt->execute([
        ':von' => $datum . ' 00:00:00',
        ':bis' => (new DateTimeImmutable($datum))->modify('+1 day')->format('Y-m-d 00:00:00'),
    ]);
    return $stmt->fetchAll();
}

/** Telefonnummer für wa.me bereinigen ('' = keine brauchbare Nummer). */
function atWhatsappNummer(?string $roh): string
{
    $n = preg_replace('/\D+/', '', (string) $roh) ?? '';
    if (str_starts_with($n, '00')) {
        $n = substr($n, 2);
    }
    if (str_starts_with($n, '0') && strlen($n) === 10) {
        $n = '213' . substr($n, 1); // Algerien: 05… -> 2135…
    }
    return (strlen($n) >= 9 && strlen($n) <= 15) ? $n : '';
}

// ---- Daten ------------------------------------------------------------------
$fehler = null;
$zahlen = ['frei' => 0, 'gebucht' => 0, 'heute' => 0, 'abgesagt' => 0];
$liste  = [];
$heuteListe  = [];
$morgenListe = [];
$vorlage     = null;
$jetzt  = new DateTimeImmutable('now');
$monat     = $jetzt->modify('first day of this month')->setTime(0, 0);
$kalZahlen = [];
if ($eingerichtet) {
    try {
        $jetzt       = terminJetzt($pdo);
        $monat       = terminMonat($monatKey, $jetzt, 12, 12);
        $zahlen      = terminAdminZahlen($pdo);
        $kalZahlen   = terminKalenderZahlen($pdo, $monat, null);
        $liste       = $tag !== null ? terminAdminTag($pdo, $tag) : terminAdminListe($pdo, $ansicht);
        $heuteListe  = atTagesTermine($pdo, $jetzt->format('Y-m-d'));
        $morgenListe = atTagesTermine($pdo, $jetzt->modify('+1 day')->format('Y-m-d'));
        $vorlage     = atVorlageLaden($pdo);
    } catch (Throwable $e) {
        error_log('admin-termine.php: ' . $e->getMessage());
        $fehler = 'Die Daten konnten nicht geladen werden. Details stehen im PHP-Fehlerprotokoll.';
    }
}
$jetztText = $jetzt->format('Y-m-d H:i:s');

$aktMonat   = $jetzt->modify('first day of this month')->setTime(0, 0);
$hatZurueck = $monat > $aktMonat->modify('-12 months');
$hatVor     = $monat < $aktMonat->modify('+12 months');
$vorbelegt  = ($tag !== null && $tag >= $jetzt->format('Y-m-d')) ? $tag : '';
$navFelder  = terminNavFelder($monat->format('Y-m'), $tag);

$tage = [];
foreach ($liste as $t) {
    $tage[substr((string) $t['start_at'], 0, 10)][] = $t;
}

$statusText = ['frei' => 'Frei', 'gebucht' => 'Gebucht', 'abgesagt' => 'Abgesagt'];

// Eingeklappte Bereiche öffnen, wenn man über Kalender/Filter dorthin kommt.
$kalOffen  = isset($_GET['monat']) || $tag !== null;
$alleOffen = $tag !== null || isset($_GET['ansicht']);

/** Kleines POST-Formular für eine Aktion (Absagen / Löschen) mit Rückfrage. */
function tmAktionForm(string $aktion, int $id, string $ansicht, string $label, string $klasse, string $frage, string $navFelder = ''): string
{
    return '<form method="post" action="admin-termine.php" data-confirm="' . terminHtml($frage) . '">'
        . terminCsrfFeld()
        . '<input type="hidden" name="aktion" value="' . terminHtml($aktion) . '">'
        . '<input type="hidden" name="id" value="' . $id . '">'
        . '<input type="hidden" name="ansicht" value="' . terminHtml($ansicht) . '">'
        . $navFelder
        . '<button type="submit" class="tm-btn ' . terminHtml($klasse) . '">' . terminHtml($label) . '</button>'
        . '</form>';
}

/** Eine Zeile „Wer kommt …?": Uhrzeit, Name, Klasse, WhatsApp, Absagen. */
function atTagesZeile(array $t, string $jetztText): string
{
    $stufe = strtoupper(trim((string) ($t['stufe'] ?? '')));
    $badge = '';
    if ($stufe === '3AS') {
        $badge = '<span class="at2-klasse at2-klasse-3as">3AS · Bac</span>';
    } elseif ($stufe === '2AS') {
        $badge = '<span class="at2-klasse at2-klasse-2as">2AS</span>';
    }
    $wa = atWhatsappNummer(isset($t['telefon']) ? (string) $t['telefon'] : null);
    $vorbei = (string) $t['start_at'] < $jetztText;

    $html  = '<li class="at2-zeile' . ($vorbei ? ' is-vorbei' : '') . '">';
    $html .= '<div class="at2-uhr">' . terminHtml(substr((string) $t['start_at'], 11, 5)) . '</div>';
    $html .= '<div class="at2-wer">';
    if ($t['user_id'] !== null && $t['schueler'] !== null) {
        $html .= '<a class="at2-name" href="admin-schueler.php?id=' . (int) $t['user_id'] . '">' . terminHtml((string) $t['schueler']) . '</a>';
    } else {
        $html .= '<span class="at2-name">Nutzer gelöscht</span>';
    }
    $html .= $badge;
    $html .= '<span class="at2-dauer">' . (int) $t['dauer_min'] . ' Minuten</span>';
    if ((string) $t['notiz'] !== '') {
        $html .= '<span class="at2-notiz">' . terminHtml((string) $t['notiz']) . '</span>';
    }
    $html .= '</div>';
    $html .= '<div class="at2-aktionen">';
    if ($wa !== '') {
        $html .= '<a class="at2-wa" href="https://wa.me/' . terminHtml($wa) . '" target="_blank" rel="noopener">WhatsApp</a>';
    }
    if (!$vorbei) {
        $html .= tmAktionForm('absagen', (int) $t['id'], 'kommend', 'Absagen', 'tm-btn-ghost at2-absagen', 'Diesen gebuchten Termin absagen? Der Schüler sieht ihn dann als abgesagt.');
    }
    $html .= '</div></li>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin – Termine — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
<link rel="stylesheet" href="termine.css?v=<?= (int) @filemtime(__DIR__ . '/termine.css') ?>">
<style>
/* Admin Termine, einfach: nur 3 Teile, Rest eingeklappt. Klassen at2-. */
.at2-titel{margin:6px 0 4px;font-size:28px;color:#0B1F3A;letter-spacing:-.02em}
.at2-satz{margin:0 0 22px;color:#475569;font-size:16px;line-height:1.55}
.at2-teil{background:#fff;border:1px solid #E2E8F0;border-radius:18px;padding:24px 26px;margin-bottom:18px}
.at2-teil h2{margin:0 0 6px;font-size:22px;color:#0B1F3A}
.at2-teil .at2-unter{margin:0 0 16px;color:#64748B;font-size:15px;line-height:1.55}
.at2-leer{margin:8px 0 4px;color:#64748B;font-size:17px}
.at2-liste{list-style:none;margin:0;padding:0}
.at2-zeile{display:flex;align-items:center;gap:16px;padding:14px 2px;border-top:1px solid #EEF2F8}
.at2-zeile:first-child{border-top:0}
.at2-zeile.is-vorbei{opacity:.55}
.at2-uhr{flex:0 0 auto;font-size:21px;font-weight:800;color:#0B1F3A;font-variant-numeric:tabular-nums;min-width:64px}
.at2-wer{flex:1 1 auto;display:flex;align-items:center;flex-wrap:wrap;gap:8px 10px;min-width:0}
.at2-name{font-size:17px;font-weight:700;color:#1D4ED8;text-decoration:none}
.at2-name:hover{text-decoration:underline}
.at2-klasse{font-size:12.5px;font-weight:800;border-radius:999px;padding:3px 10px}
.at2-klasse-3as{background:#E3EBFC;color:#1D4ED8}
.at2-klasse-2as{background:#E2F2E8;color:#14663C}
.at2-dauer,.at2-notiz{font-size:13.5px;color:#94A3B8}
.at2-aktionen{flex:0 0 auto;display:flex;align-items:center;gap:8px}
.at2-wa{display:inline-flex;align-items:center;min-height:40px;padding:0 16px;border-radius:12px;background:#1E7A4F;color:#fff;font-weight:700;font-size:14.5px;text-decoration:none}
.at2-wa:hover{background:#14663C}
.at2-wrap .at2-absagen{min-height:40px}
/* Zwei ruhige Optionen beim Hinzufügen */
.at2-option{border-top:1px solid #EEF2F8;padding-top:18px;margin-top:18px}
.at2-option:first-of-type{border-top:0;padding-top:0;margin-top:0}
.at2-option h3{margin:0 0 4px;font-size:17px;color:#0B1F3A}
.at2-option p{margin:0 0 14px;color:#64748B;font-size:14.5px;line-height:1.55}
.at2-form{display:flex;flex-wrap:wrap;gap:14px;align-items:flex-end}
.at2-feld{display:flex;flex-direction:column;gap:6px}
.at2-feld label{font-size:14px;font-weight:700;color:#334155}
.at2-feld input,.at2-feld select{min-height:46px;padding:0 12px;border:1.5px solid #D8DEEA;border-radius:12px;font-size:16px;color:#1E293B;background:#fff}
.at2-feld input:focus-visible,.at2-feld select:focus-visible{outline:2px solid #1D4ED8;outline-offset:1px}
.at2-knopf{min-height:48px;padding:0 26px;border:0;border-radius:12px;background:#1D4ED8;color:#fff;font-size:16px;font-weight:800;cursor:pointer}
.at2-knopf:hover{background:#0B1F3A}
.at2-wochentage{display:flex;flex-wrap:wrap;gap:8px}
.at2-tag{position:relative}
.at2-tag input{position:absolute;opacity:0;inset:0;cursor:pointer}
.at2-tag span{display:inline-flex;align-items:center;justify-content:center;min-width:52px;min-height:46px;padding:0 12px;border:1.5px solid #D8DEEA;border-radius:12px;background:#fff;font-size:15px;font-weight:700;color:#334155}
.at2-tag input:checked+span{background:#1D4ED8;border-color:#1D4ED8;color:#fff}
.at2-tag input:focus-visible+span{outline:2px solid #1D4ED8;outline-offset:2px}
/* Eingeklappte Bereiche */
.at2-mehr{background:#fff;border:1px solid #E2E8F0;border-radius:18px;margin-bottom:14px}
.at2-mehr>summary{cursor:pointer;list-style:none;padding:18px 26px;font-size:16px;font-weight:700;color:#334155}
.at2-mehr>summary::-webkit-details-marker{display:none}
.at2-mehr>summary::after{content:"▾";float:right;color:#94A3B8}
.at2-mehr[open]>summary::after{content:"▴"}
.at2-mehr-inhalt{padding:0 26px 24px}
.at2-stats{margin:0;color:#475569;font-size:15.5px;line-height:1.7}
.at2-stats strong{color:#0B1F3A}
/* Bestehende Bausteine (Kalender, Liste, Bulk-Formular) ruhig angleichen */
.at2-wrap .tm-flash{margin:0 0 18px;border-radius:14px;font-weight:700}
.at2-wrap .tm-flash-ok{background:#E2F2E8;color:#14663C;border-color:rgba(30,122,79,.35)}
.at2-wrap .tm-flash-fehler{background:#FDECEC;color:#B42318;border-color:rgba(180,35,24,.3)}
.at2-wrap .ad-error{margin:0 0 18px}
.at2-wrap .tm-kal-kopf{margin:12px 0 8px}
.at2-wrap .tm-kal-titel{color:#0B1F3A;font-weight:800}
.at2-wrap .tm-kal-raster{gap:5px}
.at2-wrap .tm-kal-wt{padding:2px 0;color:#64748B}
.at2-wrap .tm-kal-tag{min-height:52px;padding:5px 6px;border-color:#E2E8F0;border-radius:10px;color:#1E293B}
.at2-wrap a.tm-kal-tag:hover{background:#EEF2F8;border-color:#1D4ED8}
.at2-wrap .tm-kal-tag.is-leer{background:#F5F7FB;color:#94A3B8}
.at2-wrap .tm-kal-gewaehlt{border-color:#1D4ED8;box-shadow:0 0 0 2px #1D4ED8 inset}
.at2-wrap .tm-kal-heute .tm-kal-nr{background:#1D4ED8}
.at2-wrap .tm-kal-b-frei{color:#14663C;background:#E2F2E8}
.at2-wrap .tm-kal-b-gebucht{color:#1D4ED8;background:#E3EBFC}
.at2-wrap .tm-kal-b-abgesagt{color:#B42318;background:#FDECEC}
.at2-wrap .tm-kal-legende{color:#64748B}
.at2-wrap .tm-wahl{max-width:460px}
.at2-wrap .tm-wahl-tag{padding:7px 0;border-color:#D8DEEA;border-radius:9px;color:#1E293B}
.at2-wrap .tm-chip{border:1.5px solid #D8DEEA;color:#334155;font-weight:700}
.at2-wrap .tm-chip:hover{border-color:#1D4ED8;color:#1D4ED8}
.at2-wrap .tm-chip-leeren:hover{border-color:#B42318;color:#B42318}
.at2-wrap .tm-btn{border-radius:12px;font-weight:700;border-color:#1D4ED8;background:#1D4ED8}
.at2-wrap .tm-btn:hover{background:#0B1F3A;border-color:#0B1F3A}
.at2-wrap .tm-btn-ghost{background:#fff;color:#0B1F3A;border-color:#C7D2E4}
.at2-wrap .tm-btn-ghost:hover{background:#EEF2F8;border-color:#C7D2E4}
.at2-wrap .tm-btn-warn{background:#fff;color:#B42318;border-color:#F1B8B2}
.at2-wrap .tm-btn-warn:hover{background:#FFF5F4;border-color:#F1B8B2}
.at2-wrap .tm-kal-nav{min-height:40px}
.at2-wrap #tmAnlegenBtn{min-height:48px;padding:0 26px;font-size:15px;font-weight:800;border:0;background:#1D4ED8}
.at2-wrap .tm-feld label{color:#334155;font-weight:700}
.at2-wrap .tm-feld input,.at2-wrap .tm-feld select{border:1.5px solid #D8DEEA;border-radius:12px;color:#1E293B}
.at2-wrap .tm-tag{color:#0B1F3A}
.at2-wrap .tm-tag-link{color:#1D4ED8;font-weight:700;text-decoration:none}
.at2-wrap .tm-item{border-color:#E2E8F0;border-radius:14px}
.at2-wrap .tm-item-abgesagt{background:#F5F7FB}
.at2-wrap .tm-info a{color:#1D4ED8;font-weight:700}
.at2-wrap .tm-status-frei{color:#14663C;background:#E2F2E8}
.at2-wrap .tm-status-gebucht{color:#1D4ED8;background:#E3EBFC}
.at2-wrap .tm-status-abgesagt{color:#B42318;background:#FDECEC}
@media(max-width:700px){
  .at2-teil{padding:20px}
  .at2-mehr>summary{padding:16px 20px}
  .at2-mehr-inhalt{padding:0 20px 20px}
  .at2-zeile{flex-wrap:wrap}
  .at2-wrap .tm-kal-tag{min-height:46px}
}
</style>
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap at2-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'termine'; include __DIR__ . '/admin-nav.php'; ?>

  <h1 class="at2-titel">Termine</h1>
  <p class="at2-satz">Hier siehst du, wer heute und morgen kommt, und kannst freie Zeiten hinzufügen. Schüler buchen selbst auf der Seite <a href="termine.php">Termin buchen</a>.</p>

  <?php if ($flash !== null): ?>
    <p class="tm-flash tm-flash-<?= $flash['art'] === 'ok' ? 'ok' : 'fehler' ?>" role="<?= $flash['art'] === 'ok' ? 'status' : 'alert' ?>"><?= terminHtml($flash['text']) ?></p>
  <?php endif; ?>
  <?php if ($fehler !== null): ?>
    <p class="ad-error" role="alert"><?= adminHtml($fehler) ?></p>
  <?php endif; ?>

  <?php if (!$eingerichtet): ?>
    <section class="at2-teil">
      <h2>Einrichtung nötig</h2>
      <p class="at2-unter">Die Tabelle <code>termine</code> fehlt noch. Der Knopf unten legt sie automatisch an. Bestehende Tabellen werden nicht verändert.</p>
      <form method="post" action="admin-termine.php">
        <?= terminCsrfFeld() ?>
        <input type="hidden" name="aktion" value="einrichten">
        <button type="submit" class="at2-knopf">Tabelle jetzt anlegen</button>
      </form>
    </section>
  <?php else: ?>

  <section class="at2-teil" aria-labelledby="at2HeuteTitel">
    <h2 id="at2HeuteTitel">Wer kommt heute?</h2>
    <?php if ($heuteListe === []): ?>
      <p class="at2-leer">Heute keine Termine.</p>
    <?php else: ?>
      <ul class="at2-liste">
        <?php foreach ($heuteListe as $t): ?><?= atTagesZeile($t, $jetztText) ?><?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="at2-teil" aria-labelledby="at2MorgenTitel">
    <h2 id="at2MorgenTitel">Wer kommt morgen?</h2>
    <?php if ($morgenListe === []): ?>
      <p class="at2-leer">Morgen keine Termine.</p>
    <?php else: ?>
      <ul class="at2-liste">
        <?php foreach ($morgenListe as $t): ?><?= atTagesZeile($t, $jetztText) ?><?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <section class="at2-teil" aria-labelledby="at2NeuTitel">
    <h2 id="at2NeuTitel">Freie Zeiten hinzufügen</h2>

    <div class="at2-option">
      <h3>Ein Tag</h3>
      <p>Datum und Uhrzeit wählen. „Bis“ leer lassen = nur eine Zeit. Mit „Bis“ entstehen mehrere Zeiten hintereinander.</p>
      <form class="at2-form" method="post" action="admin-termine.php">
        <?= terminCsrfFeld() ?>
        <input type="hidden" name="aktion" value="anlegen">
        <div class="at2-feld">
          <label for="at2Datum">Datum</label>
          <input type="date" id="at2Datum" name="datum" required min="<?= terminHtml($jetzt->format('Y-m-d')) ?>" value="<?= terminHtml($vorbelegt !== '' ? $vorbelegt : $jetzt->format('Y-m-d')) ?>">
        </div>
        <div class="at2-feld">
          <label for="at2Zeit">Von</label>
          <input type="time" id="at2Zeit" name="zeit" required value="18:00">
        </div>
        <div class="at2-feld">
          <label for="at2Bis">Bis (optional)</label>
          <input type="time" id="at2Bis" name="zeit_bis" value="">
        </div>
        <div class="at2-feld">
          <label for="at2Dauer">Dauer</label>
          <select id="at2Dauer" name="dauer">
            <?php foreach (TERMIN_DAUERN as $d): ?>
              <option value="<?= (int) $d ?>"<?= $d === 30 ? ' selected' : '' ?>><?= (int) $d ?> Minuten</option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="at2-knopf">Hinzufügen</button>
      </form>
    </div>

    <div class="at2-option">
      <h3>Meine festen Zeiten jede Woche</h3>
      <p>Wochentage anklicken und Uhrzeit wählen. Ein Klick erzeugt die freien Zeiten für die nächsten 4 Wochen. Deine Auswahl wird gespeichert<?= $vorlage !== null ? ' — du musst sie nicht neu eingeben' : '' ?>.</p>
      <form class="at2-form" method="post" action="admin-termine.php">
        <?= terminCsrfFeld() ?>
        <input type="hidden" name="aktion" value="vorlage">
        <div class="at2-feld">
          <label>Wochentage</label>
          <div class="at2-wochentage">
            <?php foreach ([1 => 'Mo', 2 => 'Di', 3 => 'Mi', 4 => 'Do', 5 => 'Fr', 6 => 'Sa', 7 => 'So'] as $nr => $kurz): ?>
              <label class="at2-tag"><input type="checkbox" name="tage[]" value="<?= $nr ?>"<?= $vorlage !== null && in_array($nr, $vorlage['tage'], true) ? ' checked' : '' ?>><span><?= $kurz ?></span></label>
            <?php endforeach; ?>
          </div>
        </div>
        <div class="at2-feld">
          <label for="at2WZeit">Von</label>
          <input type="time" id="at2WZeit" name="zeit" required value="<?= terminHtml($vorlage['zeit'] ?? '18:00') ?>">
        </div>
        <div class="at2-feld">
          <label for="at2WBis">Bis</label>
          <input type="time" id="at2WBis" name="zeit_bis" value="<?= terminHtml($vorlage['zeit_bis'] ?? '20:00') ?>">
        </div>
        <div class="at2-feld">
          <label for="at2WDauer">Dauer</label>
          <select id="at2WDauer" name="dauer">
            <?php foreach (TERMIN_DAUERN as $d): ?>
              <option value="<?= (int) $d ?>"<?= $d === ($vorlage['dauer'] ?? 30) ? ' selected' : '' ?>><?= (int) $d ?> Minuten</option>
            <?php endforeach; ?>
          </select>
        </div>
        <button type="submit" class="at2-knopf"><?= $vorlage !== null ? 'Wieder erzeugen (nächste 4 Wochen)' : 'Für die nächsten 4 Wochen erzeugen' ?></button>
      </form>
    </div>

    <details class="at2-mehr" style="border:0;margin:18px 0 0">
      <summary style="padding:6px 0">Mehrere Tage auf einmal</summary>
      <div style="padding-top:10px">
        <p class="at2-unter">Tage im Kalender anklicken, Uhrzeit von–bis wählen, anlegen. Überschneidungen werden automatisch übersprungen.</p>
    <form class="tm-form" method="post" action="admin-termine.php">
      <?= terminCsrfFeld() ?>
      <input type="hidden" name="aktion" value="anlegen">
      <input type="hidden" name="ansicht" value="<?= terminHtml($ansicht) ?>">
      <?= $navFelder ?>

      <div class="tm-feld tm-feld-breit">
        <label>Tage wählen (anklicken, mehrere möglich)</label>
        <div class="tm-schnellwahl">
          <button type="button" class="tm-chip" data-tage="6,7">Sa + So</button>
          <button type="button" class="tm-chip" data-tage="6,7,1">Sa + So + Mo</button>
          <button type="button" class="tm-chip" data-tage="1,2,3,4,5">Mo–Fr</button>
          <button type="button" class="tm-chip" data-tage="1,2,3,4,5,6,7">Alle Tage</button>
          <button type="button" class="tm-chip tm-chip-leeren" data-tage="">Auswahl löschen</button>
        </div>
        <p class="ad-note">Tipp: Ersten Tag anklicken, dann mit gedrückter <strong>Umschalt-Taste (Shift)</strong> den letzten Tag anklicken – alle Tage dazwischen werden gewählt.</p>
        <div class="tm-wahl" id="tmWahl">
          <?php for ($mi = 0; $mi < 3; $mi++):
            $mStart = $jetzt->modify('first day of this month')->setTime(0, 0)->modify('+' . $mi . ' months');
            $mTage  = (int) $mStart->format('t');
            $leer   = (int) $mStart->format('N') - 1;
          ?>
          <div class="tm-wahl-monat"<?= $mi > 0 ? ' hidden' : '' ?>>
            <div class="tm-kal-kopf">
              <button type="button" class="tm-btn tm-btn-ghost tm-kal-nav tm-wahl-zurueck"<?= $mi === 0 ? ' disabled' : '' ?> aria-label="Voriger Monat">‹</button>
              <div class="tm-kal-titel"><?= terminHtml(TERMIN_MONATE[(int) $mStart->format('n')] . ' ' . $mStart->format('Y')) ?></div>
              <button type="button" class="tm-btn tm-btn-ghost tm-kal-nav tm-wahl-vor"<?= $mi === 2 ? ' disabled' : '' ?> aria-label="Nächster Monat">›</button>
            </div>
            <div class="tm-kal-raster">
              <?php foreach (['Mo', 'Di', 'Mi', 'Do', 'Fr', 'Sa', 'So'] as $wt): ?><div class="tm-kal-wt"><?= $wt ?></div><?php endforeach; ?>
              <?php for ($e = 0; $e < $leer; $e++): ?><div></div><?php endfor; ?>
              <?php for ($d = 1; $d <= $mTage; $d++):
                $datumTag = $mStart->modify('+' . ($d - 1) . ' days')->format('Y-m-d');
                $vorbei   = $datumTag < $jetzt->format('Y-m-d');
              ?>
              <button type="button" class="tm-wahl-tag<?= $datumTag === $jetzt->format('Y-m-d') ? ' is-heute' : '' ?><?= $datumTag === $vorbelegt ? ' is-gewaehlt' : '' ?>"
                      data-datum="<?= terminHtml($datumTag) ?>"<?= $vorbei ? ' disabled' : '' ?>><?= $d ?></button>
              <?php endfor; ?>
            </div>
          </div>
          <?php endfor; ?>
        </div>
        <div id="tmDatenInputs"></div>
        <p class="ad-note" id="tmVorschau">Noch kein Tag gewählt.</p>
      </div>
      <div class="tm-feld">
        <label for="tmZeit">Uhrzeit</label>
        <input type="time" id="tmZeit" name="zeit" required value="18:00">
      </div>
      <div class="tm-feld">
        <label for="tmZeitBis">Bis (optional)</label>
        <input type="time" id="tmZeitBis" name="zeit_bis" value="">
      </div>
      <div class="tm-feld">
        <label for="tmDauer">Dauer pro Termin</label>
        <select id="tmDauer" name="dauer">
          <?php foreach (TERMIN_DAUERN as $d): ?>
            <option value="<?= (int) $d ?>"<?= $d === 30 ? ' selected' : '' ?>><?= (int) $d ?> Minuten</option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="tm-feld">
        <label for="tmWdh">Wiederholung</label>
        <select id="tmWdh" name="wiederholen">
          <option value="">Einmalig</option>
          <option value="woechentlich">Jede Woche</option>
        </select>
      </div>
      <div class="tm-feld" id="tmAnzahlFeld">
        <label for="tmAnzahl">Wochen insgesamt</label>
        <input type="number" id="tmAnzahl" name="anzahl" min="2" max="<?= (int) TERMIN_MAX_SERIE ?>" value="4">
      </div>
      <div class="tm-feld">
        <label for="tmPause">Pause dazwischen</label>
        <select id="tmPause" name="pause">
          <option value="0" selected>Keine</option>
          <option value="5">5 Minuten</option>
          <option value="10">10 Minuten</option>
          <option value="15">15 Minuten</option>
          <option value="30">30 Minuten</option>
        </select>
      </div>
      <div class="tm-feld tm-feld-breit">
        <label for="tmNotiz">Notiz (optional)</label>
        <input type="text" id="tmNotiz" name="notiz" maxlength="255" placeholder="z. B. Sprechstunde Schreiben, Online">
      </div>
      <div class="tm-feld-breit">
        <button type="submit" class="tm-btn" id="tmAnlegenBtn">Freie Zeiten anlegen</button>
      </div>
    </form>
      </div>
    </details>
  </section>

  <details class="at2-mehr" id="kalender"<?= $kalOffen ? ' open' : '' ?>>
    <summary>Kalender anzeigen</summary>
    <div class="at2-mehr-inhalt">
      <p class="at2-unter">Klicke auf einen Tag, um seine Termine zu sehen.</p>
      <?= terminKalenderHtml($monat, $kalZahlen, 'admin-termine.php', $tag, $jetzt, true, $hatZurueck, $hatVor, '#termine') ?>
    </div>
  </details>

  <details class="at2-mehr" id="termine"<?= $alleOffen ? ' open' : '' ?>>
    <summary><?= $tag !== null ? 'Termine am ' . terminHtml(terminTagLabel($tag)) : 'Alle kommenden Termine' ?></summary>
    <div class="at2-mehr-inhalt">
      <?php if ($tag !== null): ?>
        <p class="at2-unter"><a class="tm-tag-link" href="admin-termine.php?monat=<?= terminHtml($monat->format('Y-m')) ?>#termine">Alle Termine anzeigen</a></p>
      <?php endif; ?>
    <nav class="ad-filterleiste" aria-label="Ansicht wählen">
      <?php foreach ($ansichten as $key => $titel): $akt = ($ansicht === $key); ?>
        <a class="ad-chip-link<?= $akt ? ' is-active' : '' ?>" href="admin-termine.php<?= $key !== 'kommend' ? '?ansicht=' . terminHtml($key) : '' ?>#termine"<?= $akt ? ' aria-current="true"' : '' ?>><?= terminHtml($titel) ?></a>
      <?php endforeach; ?>
    </nav>

    <?php if ($tage === []): ?>
      <p class="ad-empty"><?= $tag !== null ? 'An diesem Tag gibt es noch keine Termine.' : 'Keine Termine in dieser Ansicht.' ?></p>
    <?php else: ?>
      <?php foreach ($tage as $datum => $tagListe): ?>
        <h3 class="tm-tag"><?= terminHtml(terminTagLabel($datum)) ?></h3>
        <ul class="tm-liste">
          <?php foreach ($tagListe as $t):
            $status  = (string) $t['status'];
            $vorbei  = (string) $t['start_at'] < $jetztText;
            $id      = (int) $t['id'];
            $kannAbsagen  = !$vorbei && ($status === 'frei' || $status === 'gebucht');
            $kannLoeschen = $status !== 'gebucht' || $vorbei;
          ?>
            <li class="tm-item tm-item-<?= terminHtml($status) ?>">
              <div class="tm-zeit">
                <strong><?= terminHtml(terminZeitSpanne((string) $t['start_at'], (int) $t['dauer_min'])) ?></strong>
                <span><?= (int) $t['dauer_min'] ?> Min.</span>
              </div>
              <div class="tm-info">
                <span class="tm-status tm-status-<?= terminHtml($status) ?>"><span aria-hidden="true">●</span> <?= terminHtml($statusText[$status] ?? $status) ?></span>
                <?php if ($t['user_id'] !== null): ?>
                  <span class="tm-schueler">
                    <?php if ($t['schueler'] !== null): ?>
                      <a href="admin-schueler.php?id=<?= (int) $t['user_id'] ?>"><?= terminHtml((string) $t['schueler']) ?></a>
                    <?php else: ?>
                      <span class="ad-leer">Nutzer gelöscht</span>
                    <?php endif; ?>
                    <?php if (!empty($t['gebucht_at'])): ?><span class="tm-klein">· gebucht am <?= terminHtml((new DateTimeImmutable((string) $t['gebucht_at']))->format('d.m., H:i')) ?></span><?php endif; ?>
                  </span>
                <?php endif; ?>
                <?php if ((string) $t['notiz'] !== ''): ?><span class="tm-notiz"><?= terminHtml((string) $t['notiz']) ?></span><?php endif; ?>
              </div>
              <div class="tm-aktionen">
                <?php if ($kannAbsagen): ?>
                  <?= tmAktionForm('absagen', $id, $ansicht, 'Absagen', 'tm-btn-ghost', $status === 'gebucht' ? 'Diesen gebuchten Termin absagen? Der Schüler sieht ihn dann als abgesagt.' : 'Diese freie Zeit absagen?', $navFelder) ?>
                <?php endif; ?>
                <?php if ($kannLoeschen): ?>
                  <?= tmAktionForm('loeschen', $id, $ansicht, 'Löschen', 'tm-btn-warn', 'Diesen Termin endgültig löschen?', $navFelder) ?>
                <?php endif; ?>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endforeach; ?>
      <?php if (count($liste) >= 200): ?>
        <p class="ad-note">Es werden höchstens 200 Termine angezeigt.</p>
      <?php endif; ?>
    <?php endif; ?>
    </div>
  </details>

  <details class="at2-mehr">
    <summary>Statistiken</summary>
    <div class="at2-mehr-inhalt">
      <p class="at2-stats">
        Freie Zeiten (kommend): <strong><?= (int) $zahlen['frei'] ?></strong> ·
        Gebuchte Termine (kommend): <strong><?= (int) $zahlen['gebucht'] ?></strong> ·
        Heute gebucht: <strong><?= (int) $zahlen['heute'] ?></strong> ·
        Abgesagt (kommend): <strong><?= (int) $zahlen['abgesagt'] ?></strong>
      </p>
    </div>
  </details>

  <?php endif; ?>
</main>
<script>
(function () {
  // Rückfrage vor Absagen/Löschen
  document.querySelectorAll('form[data-confirm]').forEach(function (f) {
    f.addEventListener('submit', function (e) {
      if (!window.confirm(f.getAttribute('data-confirm'))) { e.preventDefault(); }
    });
  });
  // "Wochen insgesamt" nur bei wöchentlicher Wiederholung
  var wdh = document.getElementById('tmWdh'), anzahl = document.getElementById('tmAnzahl'), feld = document.getElementById('tmAnzahlFeld');
  if (wdh && anzahl && feld) {
    var sync = function () {
      var an = wdh.value === 'woechentlich';
      anzahl.disabled = !an;
      feld.classList.toggle('is-aus', !an);
    };
    wdh.addEventListener('change', sync);
    sync();
  }
  // Kalender-Auswahl: Tage anklicken, Vorschau zählt die entstehenden Zeiten
  var wahl = document.getElementById('tmWahl');
  if (wahl) {
    var monate = wahl.querySelectorAll('.tm-wahl-monat'), aktuell = 0;
    var zeigeMonat = function (i) {
      aktuell = Math.max(0, Math.min(monate.length - 1, i));
      monate.forEach(function (m, j) { m.hidden = j !== aktuell; });
    };
    wahl.querySelectorAll('.tm-wahl-zurueck').forEach(function (b) { b.addEventListener('click', function () { zeigeMonat(aktuell - 1); }); });
    wahl.querySelectorAll('.tm-wahl-vor').forEach(function (b) { b.addEventListener('click', function () { zeigeMonat(aktuell + 1); }); });
    var inputs = document.getElementById('tmDatenInputs'), vorschau = document.getElementById('tmVorschau');
    var zeit = document.getElementById('tmZeit'), bis = document.getElementById('tmZeitBis'),
        dauer = document.getElementById('tmDauer'), pause = document.getElementById('tmPause');
    var minuten = function (v) { var t = (v || '').split(':'); return t.length === 2 ? (+t[0]) * 60 + (+t[1]) : null; };
    var aktualisieren = function () {
      var tage = wahl.querySelectorAll('.tm-wahl-tag.is-gewaehlt');
      inputs.innerHTML = '';
      tage.forEach(function (b) {
        var i = document.createElement('input');
        i.type = 'hidden'; i.name = 'daten[]'; i.value = b.getAttribute('data-datum');
        inputs.appendChild(i);
      });
      var von = minuten(zeit.value), ende = minuten(bis.value), proTag = 1;
      if (von !== null && ende !== null && ende > von) {
        proTag = 0;
        for (var c = von; c + (+dauer.value) <= ende; c += (+dauer.value) + (+pause.value)) { proTag++; }
      }
      var wochen = (wdh && wdh.value === 'woechentlich') ? Math.max(2, Math.min(12, +anzahl.value || 2)) : 1;
      var gesamt = tage.length * proTag * wochen;
      vorschau.textContent = tage.length === 0
        ? 'Noch kein Tag gewählt.'
        : tage.length + (tage.length === 1 ? ' Tag' : ' Tage') + ' × ' + proTag + (proTag === 1 ? ' Zeit' : ' Zeiten')
          + (wochen > 1 ? ' × ' + wochen + ' Wochen' : '') + ' = ' + gesamt + (gesamt === 1 ? ' freie Zeit' : ' freie Zeiten') + ' werden angelegt.';
    };
    var letzterKlick = null;
    wahl.querySelectorAll('.tm-wahl-tag').forEach(function (b) {
      b.addEventListener('click', function (e) {
        if (e.shiftKey && letzterKlick) {
          var von = letzterKlick.getAttribute('data-datum'), bisTag = b.getAttribute('data-datum');
          if (von > bisTag) { var tmp = von; von = bisTag; bisTag = tmp; }
          wahl.querySelectorAll('.tm-wahl-tag:not(:disabled)').forEach(function (t) {
            var d = t.getAttribute('data-datum');
            if (d >= von && d <= bisTag) { t.classList.add('is-gewaehlt'); }
          });
        } else {
          b.classList.toggle('is-gewaehlt');
        }
        letzterKlick = b;
        aktualisieren();
      });
    });
    document.querySelectorAll('.tm-schnellwahl .tm-chip').forEach(function (chip) {
      chip.addEventListener('click', function () {
        var tage = chip.getAttribute('data-tage');
        var sichtbar = monate[aktuell];
        if (tage === '') {
          wahl.querySelectorAll('.tm-wahl-tag.is-gewaehlt').forEach(function (t) { t.classList.remove('is-gewaehlt'); });
        } else {
          var wunsch = tage.split(',').map(Number);
          sichtbar.querySelectorAll('.tm-wahl-tag:not(:disabled)').forEach(function (t) {
            var d = new Date(t.getAttribute('data-datum') + 'T12:00:00');
            var wt = d.getDay() === 0 ? 7 : d.getDay();
            t.classList.toggle('is-gewaehlt', wunsch.indexOf(wt) !== -1);
          });
        }
        aktualisieren();
      });
    });
    [zeit, bis, dauer, pause, wdh, anzahl].forEach(function (el) {
      if (el) { el.addEventListener('change', aktualisieren); el.addEventListener('input', aktualisieren); }
    });
    aktualisieren();
  }
})();
</script>
</body>
</html>
