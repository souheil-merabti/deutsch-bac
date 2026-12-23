<?php
declare(strict_types=1);

/**
 * Admin – "Wer nutzt meine Plattform?" (nur lesend).
 *
 * Zugriff nur für E-Mail-Adressen aus ADMIN_EMAILS in .env (siehe admin-lib.php).
 * Alle anderen bekommen "403 Kein Zugriff". Diese Seite schreibt nichts in die Datenbank.
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';

$user = requireAdmin();

$currentLang = currentLanguage(); // für die Seitenleiste (header.php)
$activePage  = null;              // neutrale Seite: Seitenleiste behält den zuletzt benutzten Bereich

$pdo    = db();
$admins = adminEmails();

// ---- Eingaben (geprüft in adminZustand) + Daten ----------------------------
const AD_PRO_SEITE = 25;

$q = '';
$filter = '';
$wilaya = '';
$stufe = '';
$sort = 'registriert';
$dir = 'desc';
$seite = 1;
$wilayen = [];
$fehler = null;
$hatStufe = adminHatStufe($pdo);
$stufenZaehler = ['alle' => 0, '2as' => 0, '3as' => 0, 'offen' => 0];
try {
    ['q' => $q, 'filter' => $filter, 'wilaya' => $wilaya, 'stufe' => $stufe, 'sort' => $sort, 'dir' => $dir, 'seite' => $seite]
        = adminZustand($pdo, $admins, $_GET);
    $zahlen  = adminKennzahlen($pdo, $admins, $stufe);
    $wochen  = adminWochen($pdo, $admins, 12, $stufe);
    $wilayen = adminWilayen($pdo, $admins, $stufe);
    $stufenZaehler = adminStufeZaehler($pdo, $admins);
    $liste   = adminNutzer($pdo, $admins, $q, $sort, $dir, $seite, AD_PRO_SEITE, $filter, $wilaya, $stufe);
} catch (Throwable $e) {
    error_log('admin.php: ' . $e->getMessage());
    $fehler = 'Die Daten konnten nicht geladen werden. Details stehen im PHP-Fehlerprotokoll.';
    $zahlen = ['gesamt' => 0, 'neu7' => 0, 'vor7' => 0, 'neu30' => 0, 'vor30' => 0, 'mitErgebnis' => 0];
    $wochen = [];
    $liste  = ['zeilen' => [], 'gesamt' => 0, 'seite' => 1, 'seiten' => 1, 'hatLetzte' => false];
}
$seite       = $liste['seite'];
$filterListe = adminFilter($liste['hatLetzte']);

$maxWoche = 1;
foreach ($wochen as $w) {
    $maxWoche = max($maxWoche, $w['n']);
}
$summeWochen = array_sum(array_column($wochen, 'n'));

// Sortier-Links: gleiche Spalte = Richtung wechseln, neue Spalte = sinnvolle Startrichtung.
$startRichtung = ['name' => 'asc', 'wilaya' => 'asc', 'punkte' => 'desc', 'registriert' => 'desc', 'aktivitaet' => 'desc'];
function adminSortLink(string $spalte, array $zustand, array $startRichtung): string
{
    $neu = ($spalte === $zustand['sort']) ? ($zustand['dir'] === 'asc' ? 'desc' : 'asc') : $startRichtung[$spalte];
    return adminUrl(['sort' => $spalte, 'dir' => $neu, 'seite' => 1] + $zustand) . '#nutzerliste';
}
function adminSortKopf(string $spalte, string $titel, array $zustand, array $startRichtung): void
{
    $aktiv = $spalte === $zustand['sort'];
    $aria  = $aktiv ? ($zustand['dir'] === 'asc' ? 'ascending' : 'descending') : 'none';
    $pfeil = $aktiv ? ($zustand['dir'] === 'asc' ? '▲' : '▼') : '';
    echo '<th scope="col" aria-sort="' . $aria . '"' . ($spalte === 'punkte' ? ' class="ad-num"' : '') . '>';
    echo '<a href="' . adminHtml(adminSortLink($spalte, $zustand, $startRichtung)) . '">';
    echo adminHtml($titel) . ' <span class="ad-pfeil" aria-hidden="true">' . $pfeil . '</span></a></th>';
}

function adminDatum(string $mysqlZeit): string
{
    try {
        return (new DateTimeImmutable($mysqlZeit))->format('d.m.Y');
    } catch (Throwable $e) {
        return $mysqlZeit;
    }
}

$maxPunkte = 1;
foreach ($liste['zeilen'] as $zeile) {
    $maxPunkte = max($maxPunkte, (int) $zeile['punkte']);
}
// Durchschnitt pro Woche als gestrichelte Linie im Diagramm (gleiche Skala wie die Balken).
$schnitt      = count($wochen) > 0 ? $summeWochen / count($wochen) : 0;
$schnittHoehe = $schnitt > 0 ? (int) min(100, round($schnitt / $maxWoche * 100)) : 0;

$basis = ['q' => $q, 'filter' => $filter, 'wilaya' => $wilaya, 'stufe' => $stufe, 'sort' => $sort, 'dir' => $dir];
?>
<!DOCTYPE html>
<html lang="<?= adminHtml($currentLang) ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<meta name="robots" content="noindex, nofollow">
<title>Admin – Nutzer — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?= (int) @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body>
<?php include __DIR__ . '/header.php'; ?>

<main class="ad-wrap" dir="ltr" lang="de">
  <?php $adminTab = 'nutzer'; include __DIR__ . '/admin-nav.php'; ?>

  <header class="ad-head">
    <div class="ad-eyebrow">Admin</div>
    <h1>Wer nutzt die Plattform?</h1>
    <p class="ad-sub">Übersicht über die Nutzer. Klick auf einen Namen öffnet das Schülerprofil. Diese Seite ist nur lesend – hier wird nichts verändert. Admin-Konten sind nicht mitgezählt.</p>
  </header>

  <?php if ($fehler !== null): ?>
    <p class="ad-error" role="alert"><?= adminHtml($fehler) ?></p>
  <?php endif; ?>

  <?php $adminFlash = $_SESSION['admin_flash'] ?? null; unset($_SESSION['admin_flash']); ?>
  <?php if (is_array($adminFlash)): ?>
    <p class="<?= ($adminFlash[0] ?? '') === 'ok' ? 'ad-ok' : 'ad-error' ?>" role="status"><?= adminHtml((string) ($adminFlash[1] ?? '')) ?></p>
  <?php endif; ?>

  <?php if ($hatStufe): ?>
    <?= adminStufenLeiste($basis, $stufenZaehler) ?>
  <?php else: ?>
    <p class="ad-hint">Die Stufe (2AS / 3AS) ist noch nicht eingerichtet. Führe einmal im Projektordner
      <code>php database/add-stufe.php</code> aus, dann erscheint hier der Umschalter.</p>
  <?php endif; ?>

  <?php
    $trend7  = adminTrend((int) $zahlen['neu7'],  (int) $zahlen['vor7'],  'ggü. Vorwoche');
    $trend30 = adminTrend((int) $zahlen['neu30'], (int) $zahlen['vor30'], 'ggü. den 30 Tagen davor');
    $karten  = [
        ['f' => '',         'n' => (int) $zahlen['gesamt'],      'von' => null,                      'l' => 'Nutzer insgesamt',                      't' => null],
        ['f' => 'neu7',     'n' => (int) $zahlen['neu7'],        'von' => null,                      'l' => 'Neu in den letzten 7 Tagen',            't' => $trend7],
        ['f' => 'neu30',    'n' => (int) $zahlen['neu30'],       'von' => null,                      'l' => 'Neu in den letzten 30 Tagen',           't' => $trend30],
        ['f' => 'ergebnis', 'n' => (int) $zahlen['mitErgebnis'], 'von' => (int) $zahlen['gesamt'],   'l' => 'Mit mindestens einem Übungsergebnis',   't' => null],
    ];
  ?>
  <section class="ad-cards" aria-label="Kennzahlen – ein Klick zeigt die passenden Nutzer">
    <?php foreach ($karten as $k): $aktiv = ($filter === $k['f']); ?>
      <a class="ad-card ad-card-link<?= $aktiv ? ' is-active' : '' ?>" href="<?= adminHtml(adminUrl(['filter' => $k['f'], 'stufe' => $stufe]) . '#nutzerliste') ?>"<?= $aktiv ? ' aria-current="true"' : '' ?>>
        <span class="ad-card-n"><?= (int) $k['n'] ?><?php if ($k['von'] !== null): ?><span class="ad-card-von"> / <?= (int) $k['von'] ?></span><?php endif; ?></span>
        <span class="ad-card-l"><?= adminHtml($k['l']) ?></span>
        <?php if ($k['t'] !== null): ?><span class="ad-trend ad-trend-<?= adminHtml($k['t']['klasse']) ?>"><?= adminHtml($k['t']['text']) ?></span><?php endif; ?>
      </a>
    <?php endforeach; ?>
  </section>

  <section class="ad-panel" aria-labelledby="adWochenTitel">
    <h2 id="adWochenTitel">Neue Registrierungen pro Woche</h2>
    <p class="ad-note">Letzte 12 Kalenderwochen (Montag bis Sonntag), zusammen <?= (int) $summeWochen ?>. Gestrichelte Linie: Durchschnitt (Ø <?= adminHtml(number_format((float) $schnitt, 1, ',', '.')) ?> pro Woche). Die laufende Woche ist rot und fett markiert.</p>
    <ol class="ad-wochen"<?= $schnittHoehe > 0 ? ' style="--avg:' . $schnittHoehe . '%"' : '' ?>>
      <?php foreach ($wochen as $wi => $w): ?>
        <?php
          $istAktuell = ($wi === count($wochen) - 1);
          $hoehe = $w['n'] > 0 ? max(4, (int) round($w['n'] / $maxWoche * 100)) : 0;
          $titel = 'KW ' . $w['kw'] . ' (' . adminDatum($w['von']) . ' – ' . adminDatum($w['bis']) . '): ' . $w['n'] . ($istAktuell ? ' (laufende Woche)' : '');
        ?>
        <li class="ad-woche<?= $istAktuell ? ' is-aktuell' : '' ?>" title="<?= adminHtml($titel) ?>">
          <span class="ad-woche-n" aria-hidden="true"><?= (int) $w['n'] ?></span>
          <span class="ad-woche-spalte" aria-hidden="true"><span class="ad-woche-balken" style="height:<?= $hoehe ?>%"></span></span>
          <span class="ad-woche-kw" aria-hidden="true"><span class="ad-kw-wort">KW </span><?= (int) $w['kw'] ?></span>
          <span class="ad-visually-hidden"><?= adminHtml($titel) ?></span>
        </li>
      <?php endforeach; ?>
    </ol>
  </section>

  <section class="ad-panel" id="nutzerliste" aria-labelledby="adListeTitel">
    <h2 id="adListeTitel">Nutzerliste</h2>

    <form class="ad-suche" method="get" action="admin.php#nutzerliste" role="search">
      <label class="ad-visually-hidden" for="adQ">Suche nach Name, E-Mail oder Wilaya</label>
      <input type="search" id="adQ" name="q" value="<?= adminHtml($q) ?>" maxlength="100"
             placeholder="Suche nach Name, E-Mail oder Wilaya" autocomplete="off">
      <?php if ($wilayen !== []): ?>
        <label class="ad-visually-hidden" for="adWilaya">Wilaya</label>
        <select id="adWilaya" name="wilaya" class="ad-select">
          <option value="">Alle Wilayas</option>
          <?php foreach ($wilayen as $wy): ?>
            <option value="<?= adminHtml($wy) ?>"<?= $wy === $wilaya ? ' selected' : '' ?>><?= adminHtml($wy) ?></option>
          <?php endforeach; ?>
        </select>
      <?php endif; ?>
      <?php if ($sort !== 'registriert' || $dir !== 'desc'): ?>
        <input type="hidden" name="sort" value="<?= adminHtml($sort) ?>">
        <input type="hidden" name="dir" value="<?= adminHtml($dir) ?>">
      <?php endif; ?>
      <?php if ($filter !== ''): ?>
        <input type="hidden" name="filter" value="<?= adminHtml($filter) ?>">
      <?php endif; ?>
      <?php if ($stufe !== ''): ?>
        <input type="hidden" name="stufe" value="<?= adminHtml($stufe) ?>">
      <?php endif; ?>
      <button type="submit" class="ad-btn">Suchen</button>
      <?php if ($q !== '' || $wilaya !== ''): ?>
        <a class="ad-btn ad-btn-ghost" href="<?= adminHtml(adminUrl(['filter' => $filter, 'stufe' => $stufe, 'sort' => $sort, 'dir' => $dir]) . '#nutzerliste') ?>">Zurücksetzen</a>
      <?php endif; ?>
    </form>

    <nav class="ad-filterleiste" aria-label="Nutzer filtern">
      <?php foreach (['' => 'Alle'] + $filterListe as $fk => $fl): $akt = ($filter === (string) $fk); ?>
        <a class="ad-chip-link<?= $akt ? ' is-active' : '' ?>" href="<?= adminHtml(adminUrl(['q' => $q, 'wilaya' => $wilaya, 'stufe' => $stufe, 'filter' => (string) $fk, 'sort' => $sort, 'dir' => $dir]) . '#nutzerliste') ?>"<?= $akt ? ' aria-current="true"' : '' ?>><?= adminHtml($fl) ?></a>
      <?php endforeach; ?>
    </nav>

    <div class="ad-listkopf">
      <p class="ad-count" role="status">
        <?= (int) $liste['gesamt'] ?> Nutzer<?= $q !== '' ? ' gefunden für „' . adminHtml($q) . '“' : '' ?>
      </p>
      <?php if ($liste['gesamt'] > 0): ?>
        <a class="ad-btn ad-btn-ghost" href="<?= adminHtml(adminExportUrl($basis)) ?>">CSV exportieren</a>
      <?php endif; ?>
    </div>

    <?php if ($liste['zeilen'] === []): ?>
      <p class="ad-empty">Keine Nutzer gefunden.</p>
    <?php else: ?>
      <div class="ad-table-wrap">
        <table class="ad-table">
          <thead>
            <tr>
              <?php adminSortKopf('name', 'Name', $basis, $startRichtung); ?>
              <th scope="col">E-Mail</th>
              <?php adminSortKopf('wilaya', 'Wilaya', $basis, $startRichtung); ?>
              <?php if ($hatStufe): ?><th scope="col">Stufe</th><?php endif; ?>
              <?php adminSortKopf('punkte', 'Punkte', $basis, $startRichtung); ?>
              <?php if ($liste['hatLetzte']) { adminSortKopf('aktivitaet', 'Letzte Aktivität', $basis, $startRichtung); } ?>
              <?php adminSortKopf('registriert', 'Registriert', $basis, $startRichtung); ?>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($liste['zeilen'] as $z): ?>
              <tr data-href="<?= adminHtml(adminSchuelerUrl((int) $z['id'], $basis)) ?>">
                <td data-label="Name"><a href="<?= adminHtml(adminSchuelerUrl((int) $z['id'], $basis)) ?>"><?= adminHtml($z['name']) ?></a><?= $z['gesperrt'] ? ' <span class="sp-flag">Gesperrt</span>' : '' ?></td>
                <td data-label="E-Mail" class="ad-mail"><?= adminHtml($z['email']) ?></td>
                <td data-label="Wilaya"><?= $z['wilaya'] !== '' ? adminHtml($z['wilaya']) : '<span class="ad-leer">–</span>' ?></td>
                <?php if ($hatStufe): ?><td data-label="Stufe"><?= $z['stufe'] !== '' ? '<span class="ad-stufe-badge">' . adminHtml($z['stufe']) . '</span>' : '<span class="ad-leer">–</span>' ?></td><?php endif; ?>
                <td data-label="Punkte" class="ad-num"><span class="ad-pbar" aria-hidden="true"><span style="width:<?= (int) round($z['punkte'] / $maxPunkte * 100) ?>%"></span></span><span class="ad-pnum"><?= (int) $z['punkte'] ?></span></td>
                <?php if ($liste['hatLetzte']): ?>
                  <td data-label="Letzte Aktivität"<?= $z['letzte'] !== '' ? ' title="' . adminHtml(adminDatum($z['letzte'])) . '"' : '' ?>><?= $z['letzte'] !== '' ? adminHtml(adminVor($z['letzte'])) : '<span class="ad-leer">noch nie</span>' ?></td>
                <?php endif; ?>
                <td data-label="Registriert"><?= adminHtml(adminDatum($z['created'])) ?></td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($liste['seiten'] > 1): ?>
        <nav class="ad-pager" aria-label="Seiten der Nutzerliste">
          <?php if ($seite > 1): ?>
            <a class="ad-btn ad-btn-ghost" href="<?= adminHtml(adminUrl($basis + ['seite' => $seite - 1]) . '#nutzerliste') ?>" rel="prev">‹ Zurück</a>
          <?php else: ?>
            <span class="ad-btn ad-btn-ghost is-disabled" aria-disabled="true">‹ Zurück</span>
          <?php endif; ?>
          <span class="ad-pager-text">Seite <?= (int) $seite ?> von <?= (int) $liste['seiten'] ?></span>
          <?php if ($seite < $liste['seiten']): ?>
            <a class="ad-btn ad-btn-ghost" href="<?= adminHtml(adminUrl($basis + ['seite' => $seite + 1]) . '#nutzerliste') ?>" rel="next">Weiter ›</a>
          <?php else: ?>
            <span class="ad-btn ad-btn-ghost is-disabled" aria-disabled="true">Weiter ›</span>
          <?php endif; ?>
        </nav>
      <?php endif; ?>
    <?php endif; ?>

    <p class="ad-note ad-note-punkte">
      Punkte = Summe der besten Ergebnisse aus den 3AS-Übungen (Datenbank). Die 2AS-Übungen und der
      Vokabeltrainer werden bisher nur im Browser der Schüler gespeichert und sind hier nicht enthalten.
    </p>
  </section>
</main>
<script>
// Ganze Tabellenzeile klickbar (der Name bleibt ein echter Link für Tastatur und Screenreader).
document.querySelectorAll('.ad-table tbody tr[data-href]').forEach(function (tr) {
  tr.addEventListener('click', function (e) {
    if (e.target.closest('a, button, input, select')) { return; }
    window.location.href = tr.getAttribute('data-href');
  });
});
</script>
</body>
</html>
