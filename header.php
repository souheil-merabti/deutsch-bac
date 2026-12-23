<?php
declare(strict_types=1);

/**
 * Gemeinsamer Header + einklappbare Seitenleiste (Learning Dashboard) für alle
 * geschützten Lernseiten.
 *
 * Erwartet, dass VOR dem Include bereits gesetzt sind:
 *   $user       – Array aus currentUser(), enthält mind. 'id' und 'name'
 *   $activePage – Slug des aktuellen Menüpunkts (z.B. 'wiederholung-2as'),
 *                 muss einem 'slug' aus nav-config.php entsprechen.
 *
 * Pfade sind relativ zum Projekt-Root, da alle Lernseiten (inkl. dieser
 * Datei selbst) aktuell direkt im Root liegen — kein dashboard/- oder
 * includes/-Unterordner.
 *
 * Beispiel-Einbindung in einer Lernseite:
 *
 *   $activePage = 'wiederholung-2as';
 *   include __DIR__ . '/header.php';
 */

require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/points.php';
require_once __DIR__ . '/lern-kontext.php';

$activePage = $activePage ?? null;

/**
 * Bereich bestimmen: '2as' (Learning Dashboard 2AS) oder '3as' (bisheriger Bereich).
 *  - Eine 2AS-Seite setzt VOR dem Include $bereich = '2as'.
 *  - Klassen-Seiten mit $activePage ohne $bereich gehören zu 3AS.
 *  - Neutrale Seiten behalten den zuletzt benutzten Bereich: Profil/Punkte
 *    ($activePage = null) und alle „Mein Bereich"-Punkte. Sonst würde z.B.
 *    ein 2AS-Schüler bei „Herausforderung" plötzlich das 3AS-Menü sehen.
 */
$neutraleSeiten = ['punkte', 'herausforderungen', 'termine', 'kaufen', 'individuelles-lernen'];
$bereichAktiv = (isset($bereich) && ($bereich === '2as' || $bereich === '3as')) ? $bereich : null;
if ($bereichAktiv === null) {
    if ($activePage !== null && !in_array($activePage, $neutraleSeiten, true)) {
        $bereichAktiv = '3as';
    } else {
        $bereichAktiv = (($_SESSION['bereich'] ?? '3as') === '2as') ? '2as' : '3as';
    }
}
if (isset($bereich) || $activePage !== null) {
    $_SESSION['bereich'] = $bereichAktiv;
}

$navItems   = require __DIR__ . ($bereichAktiv === '2as' ? '/nav-2as-config.php' : '/nav-config.php');
$logoutUrl  = 'logout.php?csrf_token=' . urlencode(csrf_token());

/**
 * Sprachumschalter (DE/AR) — serverseitig über die PHP-Session.
 *
 * currentLanguage() (aus config/language.php) liest den aktuell
 * gespeicherten Wert aus $_SESSION['lang'] (Fallback 'de'). Die
 * eigentliche Umschaltung passiert NICHT hier, sondern zentral in
 * config/language.php: Klick auf einen Sprachlink unten löst einen
 * echten Seiten-Reload mit ?lang=de/?lang=ar aus, config/language.php
 * fängt den Parameter ab, schreibt ihn in die Session und leitet auf
 * die saubere URL um.
 *
 * Übersetzt wird hier bewusst nur das, was header.php selbst rendert:
 * Drawer-Titel, Menüpunkte aus nav-config.php, "Abmelden" sowie die
 * Aria-Labels von Hamburger/Schließen/Profil. Der restliche Inhalt
 * jeder Lernseite ist NICHT Teil dieser Datei.
 */
$currentLang = currentLanguage();

$headerStrings = [
    'de' => [
        'menuTitle'  => 'Menü',
        'menuOpen'   => 'Menü öffnen',
        'menuClose'  => 'Menü schließen',
        'profile'    => 'Profil',
        'logout'     => 'Abmelden',
        'langGroup'  => 'Sprache',
        'points'     => 'Punkte',
        'sidebar'    => 'Hauptnavigation',
        'toggle'     => 'Menü ein-/ausklappen',
        'moreTitle'  => 'Mein Bereich',
        'currentLesson' => 'Aktuelle Lektion',
        'allExercises'  => 'Alle Übungen',
        'lessonWord'    => 'Lektion',
        'exercisesOf'   => 'Übungen zu dieser Lektion',
    ],
    'ar' => [
        'menuTitle'  => 'القائمة',
        'menuOpen'   => 'فتح القائمة',
        'menuClose'  => 'إغلاق القائمة',
        'profile'    => 'الملف الشخصي',
        'logout'     => 'تسجيل الخروج',
        'langGroup'  => 'اللغة',
        'points'     => 'النقاط',
        'sidebar'    => 'التنقل الرئيسي',
        'toggle'     => 'فتح/طيّ القائمة',
        'moreTitle'  => 'مجالي',
        'currentLesson' => 'الدرس الحالي',
        'allExercises'  => 'كل التمارين',
        'lessonWord'    => 'الدرس',
        'exercisesOf'   => 'تمارين هذا الدرس',
    ],
];
$t = $headerStrings[$currentLang] ?? $headerStrings['de'];

/**
 * Profilbild des aktuell eingeloggten Users (user_profiles.avatar_url),
 * mit Initialen-Fallback. Identische Logik wie zuvor individuell in
 * video-erklaerung.php und wiederholung-2as.php — jetzt zentral hier,
 * damit jede Seite, die diesen Header einbindet, automatisch profitier.
 */
$headerAvatarUrl = null;
try {
    $pdo = db();
    $stmt = $pdo->prepare(
        'SELECT avatar_url
         FROM user_profiles
         WHERE user_id = :user_id
         LIMIT 1'
    );
    $stmt->execute(['user_id' => $user['id']]);
    $profileRow = $stmt->fetch();
    $headerAvatarUrl = $profileRow['avatar_url'] ?? null;
} catch (Throwable $e) {
    // Kein Profilbild verfügbar — es wird unten auf den Initialen-Fallback zurückgefallen.
    $headerAvatarUrl = null;
}

$initial = mb_strtoupper(mb_substr((string) ($user['name'] ?? '?'), 0, 1));

/**
 * Punkte des Users in der aktiven Klasse (3AS oder 2AS, getrennt gezählt),
 * angezeigt als Badge neben dem Sprachumschalter.
 */
$headerPoints = 0;
try {
    $headerPoints = getUserPointsSummary(db(), (int) ($user['id'] ?? 0), $bereichAktiv)['total'];
} catch (Throwable $e) {
    $headerPoints = 0;
}
$headerBereichLabel = $bereichAktiv === '2as' ? '2AS' : '3AS';

/* Admin: offene Kauf-Anfragen (neue Belege) als Abzeichen in der Kopfzeile. */
$headerOffeneKaeufe = 0;
try {
    require_once __DIR__ . '/config/zugang.php';
    if (zugangIstAdmin($user)) {
        $headerOffeneKaeufe = offeneKaufAnfragen();
    }
} catch (Throwable $e) {
    $headerOffeneKaeufe = 0;
}

/**
 * Aktuell geöffnete Lektion (siehe lern-kontext.php) — bestimmt, wohin der
 * Menüpunkt "Übungen" führt und ob der Block "Aktuelle Lektion" erscheint.
 */
if ($bereichAktiv === '2as') {
    require_once __DIR__ . '/2as-helfer.php';
    $kontext2as  = leseKontext2as();
    $lernKontext = $kontext2as === null ? null : [
        'thema'        => '',
        'lektion'      => $kontext2as['lektion'],
        'nummer'       => $kontext2as['lektion'],
        'titel'        => $kontext2as['titel'],
        'themaTitel'   => '',
        'themaTitelAr' => '',
        'uebungenHref' => '2as-uebungen.php?lektion=' . $kontext2as['lektion'],
        'lektionHref'  => '2as-lektion.php?lektion=' . $kontext2as['lektion'],
    ];
} else {
    $lernKontext = leseLernKontext();
}

$mainItems = [];
$moreItems = [];
foreach ($navItems as $navItem) {
    if (($navItem['group'] ?? 'main') === 'more') {
        $moreItems[] = $navItem;
    } else {
        $mainItems[] = $navItem;
    }
}

if (!function_exists('sbIcon')) {
    /** Kleine Inline-SVG-Icons (kein externer Icon-Font nötig). */
    function sbIcon(string $name): string
    {
        $paths = [
            'menu'         => '<path d="M4 6h16M4 12h16M4 18h16"/>',
            'uebungen'     => '<path d="M9 5H7a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V7a2 2 0 0 0-2-2h-2"/><rect x="9" y="3" width="6" height="4" rx="1"/><path d="m9 14 2 2 4-4"/>',
            'pdf'          => '<path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8z"/><path d="M14 3v5h5"/><path d="M9 13h6M9 17h6"/>',
            'examen'       => '<rect x="3" y="4" width="18" height="12" rx="2"/><path d="M8 20h8M12 16v4"/><path d="m9 10 2 2 4-4"/>',
            'punkte'       => '<path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.2 6.4 20.2l1.1-6.2L3 9.6l6.2-.9z"/>',
            'lektionen'    => '<path d="M3 5.5A1.5 1.5 0 0 1 4.5 4H11v15H4.5A1.5 1.5 0 0 0 3 20.5z"/><path d="M21 5.5A1.5 1.5 0 0 0 19.5 4H13v15h6.5a1.5 1.5 0 0 1 1.5 1.5z"/>',
            'wiederholung' => '<path d="M3 12a9 9 0 0 1 15.5-6.2L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-15.5 6.2L3 16"/><path d="M3 21v-5h5"/>',
            'ziel'         => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>',
            'person'       => '<circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/>',
            'kalender'     => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 10h18"/>',
            'kaufen'       => '<circle cx="9" cy="20" r="1"/><circle cx="17" cy="20" r="1"/><path d="M2 3h3l2.6 12.5a1.5 1.5 0 0 0 1.5 1.2h7.9a1.5 1.5 0 0 0 1.5-1.2L20.5 7H6"/>',
            'logout'       => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5"/><path d="M21 12H9"/>',
        ];
        $inner = $paths[$name] ?? '<circle cx="12" cy="12" r="3"/>';
        return '<svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" focusable="false">' . $inner . '</svg>';
    }
}

if (!function_exists('sbRenderItem')) {
    /** Rendert einen Menüpunkt der Seitenleiste (inkl. Lektions-Kontext unter "Übungen"). */
    function sbRenderItem(array $item, ?string $activePage, string $lang, ?array $kontext, array $t): void
    {
        $label      = $lang === 'ar' ? ($item['label_ar'] ?? $item['label']) : $item['label'];
        $href       = (string) $item['href'];
        $aktiv      = $item['slug'] === $activePage;
        $hatKontext = !empty($item['kontext']) && $kontext !== null;
        $titelAttr  = $label;
        $lektionHref = '';

        if ($hatKontext) {
            $href        = $kontext['uebungenHref']
                ?? ('uebung.php?thema=' . urlencode($kontext['thema']) . '&lektion=' . (int) $kontext['lektion']);
            $lektionHref = $kontext['lektionHref']
                ?? ('bac-erklaerung.php?thema=' . urlencode($kontext['thema']) . '&lektion=' . (int) $kontext['lektion']);
            $titelAttr   = $label . ' – ' . $t['lessonWord'] . ' ' . (int) $kontext['nummer'];
        }
        ?>
        <a
          class="sb-item<?= $aktiv ? ' active' : '' ?>"
          href="<?= htmlspecialchars($href, ENT_QUOTES, 'UTF-8') ?>"
          data-slug="<?= htmlspecialchars((string) $item['slug'], ENT_QUOTES, 'UTF-8') ?>"
          title="<?= htmlspecialchars($titelAttr, ENT_QUOTES, 'UTF-8') ?>"
          <?= $aktiv ? 'aria-current="page"' : '' ?>
        >
          <span class="sb-icon" aria-hidden="true"><?= sbIcon((string) ($item['icon'] ?? '')) ?></span>
          <span class="sb-label"><?= htmlspecialchars($label, ENT_QUOTES, 'UTF-8') ?></span>
        </a>
        <?php if ($hatKontext): ?>
          <?php
            $kontextTitel = $kontext['titel'] !== ''
                ? $kontext['titel']
                : ($lang === 'ar' ? $kontext['themaTitelAr'] : $kontext['themaTitel']);
          ?>
          <div class="sb-kontext">
            <span class="sb-kontext-kicker"><?= htmlspecialchars($t['currentLesson'], ENT_QUOTES, 'UTF-8') ?></span>
            <a class="sb-kontext-link" href="<?= htmlspecialchars($lektionHref, ENT_QUOTES, 'UTF-8') ?>">
              <span class="sb-kontext-nr"><?= htmlspecialchars($t['lessonWord'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $kontext['nummer'] ?></span>
              <span class="sb-kontext-title"><?= htmlspecialchars($kontextTitel, ENT_QUOTES, 'UTF-8') ?></span>
            </a>
            <a class="sb-kontext-alle" href="<?= htmlspecialchars((string) $item['href'], ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($t['allExercises'], ENT_QUOTES, 'UTF-8') ?></a>
          </div>
        <?php endif; ?>
        <?php
    }
}
?>
<script>
/* Gespeicherten Zustand der Seitenleiste sofort setzen (verhindert Flackern). */
try { if (localStorage.getItem('db_sidebar') === 'collapsed') { document.documentElement.setAttribute('data-sb', 'collapsed'); } } catch (e) {}
</script>

<header class="app-header">
  <div class="app-header-inner">
    <div class="app-header-start">
      <button
        type="button"
        class="sb-toggle"
        id="sbToggle"
        data-label-open="<?= htmlspecialchars($t['menuOpen'], ENT_QUOTES, 'UTF-8') ?>"
        data-label-close="<?= htmlspecialchars($t['menuClose'], ENT_QUOTES, 'UTF-8') ?>"
        aria-label="<?= htmlspecialchars($t['toggle'], ENT_QUOTES, 'UTF-8') ?>"
        aria-controls="appSidebar"
        aria-expanded="true"
      ><?= sbIcon('menu') ?></button>
      <a href="index.php" class="app-logo">
        <span class="app-logo-mark" aria-hidden="true"></span>
        <span class="app-logo-text">Deutsch Bac</span>
      </a>
    </div>
    <div class="app-header-actions">
      <?php if ($headerOffeneKaeufe > 0): ?>
      <a href="admin-kaeufe.php" class="app-points" title="Offene Kauf-Anfragen – neue Belege prüfen" style="background:#FDECEA;color:#B3261E;">
        <span aria-hidden="true">&#128276;</span> <span><?= (int) $headerOffeneKaeufe ?></span>
      </a>
      <?php endif; ?>
      <a href="profile.php#points" class="app-points" title="<?= htmlspecialchars($t['points'] . ' ' . $headerBereichLabel, ENT_QUOTES, 'UTF-8') ?>" aria-label="<?= htmlspecialchars($t['points'] . ' ' . $headerBereichLabel, ENT_QUOTES, 'UTF-8') ?>">
        <span aria-hidden="true">&#11088;</span> <span id="headerPoints"><?= (int) $headerPoints ?></span> <span><?= htmlspecialchars($headerBereichLabel, ENT_QUOTES, 'UTF-8') ?></span>
      </a>
      <div class="app-lang-switcher" role="group" dir="ltr" aria-label="<?= htmlspecialchars($t['langGroup'], ENT_QUOTES, 'UTF-8') ?>">
        <a
          class="app-lang-option<?= $currentLang === 'de' ? ' active' : '' ?>"
          href="?lang=de"
          <?= $currentLang === 'de' ? 'aria-current="true"' : '' ?>
        >DE</a>
        <a
          class="app-lang-option<?= $currentLang === 'ar' ? ' active' : '' ?>"
          href="?lang=ar"
          <?= $currentLang === 'ar' ? 'aria-current="true"' : '' ?>
        >AR</a>
      </div>
      <a href="profile.php" class="app-avatar-link" aria-label="<?= htmlspecialchars($t['profile'], ENT_QUOTES, 'UTF-8') ?>">
        <?php if (!empty($headerAvatarUrl)): ?>
          <img class="app-avatar-img" src="<?= htmlspecialchars($headerAvatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="">
        <?php else: ?>
          <span class="app-avatar"><?= htmlspecialchars($initial, ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </a>
    </div>
  </div>
</header>

<div class="sb-overlay" id="sbOverlay"></div>

<aside class="app-sidebar" id="appSidebar" aria-label="<?= htmlspecialchars($t['sidebar'], ENT_QUOTES, 'UTF-8') ?>">
  <div class="sb-bereich" role="group" aria-label="3AS / 2AS">
    <a href="bac-erklaerung.php" class="sb-bereich-btn<?= $bereichAktiv === '3as' ? ' aktiv' : '' ?>">3AS · Bac</a>
    <a href="2as-lektionen.php" class="sb-bereich-btn<?= $bereichAktiv === '2as' ? ' aktiv' : '' ?>">2AS</a>
  </div>
  <nav class="sb-nav">
    <?php foreach ($mainItems as $navItem): ?>
      <?php sbRenderItem($navItem, $activePage, $currentLang, $lernKontext, $t); ?>
    <?php endforeach; ?>

    <?php if (!empty($moreItems)): ?>
      <div class="sb-divider"><span class="sb-divider-text"><?= htmlspecialchars($t['moreTitle'], ENT_QUOTES, 'UTF-8') ?></span></div>
      <?php foreach ($moreItems as $navItem): ?>
        <?php sbRenderItem($navItem, $activePage, $currentLang, null, $t); ?>
      <?php endforeach; ?>
    <?php endif; ?>
  </nav>

  <div class="sb-foot">
    <span class="sb-user"><?= htmlspecialchars((string) ($user['name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
    <a href="<?= htmlspecialchars($logoutUrl, ENT_QUOTES, 'UTF-8') ?>" class="sb-logout" title="<?= htmlspecialchars($t['logout'], ENT_QUOTES, 'UTF-8') ?>">
      <span class="sb-icon" aria-hidden="true"><?= sbIcon('logout') ?></span>
      <span class="sb-label"><?= htmlspecialchars($t['logout'], ENT_QUOTES, 'UTF-8') ?></span>
    </a>
  </div>
</aside>
<button id="db-hilfe-knopf" onclick="if(window.dbAnweisungZeigen)dbAnweisungZeigen()" title="Hilfe / Anleitung" aria-label="Hilfe / Anleitung" style="position:fixed;right:18px;bottom:18px;z-index:190;width:54px;height:54px;border-radius:50%;border:0;background:#1D4ED8;color:#fff;font-size:26px;font-weight:800;cursor:pointer;box-shadow:0 8px 24px rgba(29,78,216,.45)">?</button>
<div id="db-hand" style="display:none;position:fixed;z-index:210;font-size:64px;pointer-events:none;filter:drop-shadow(0 6px 12px rgba(0,0,0,.4))">👆</div>
<div id="db-anweisung" style="display:none;position:fixed;left:50%;transform:translateX(-50%);bottom:86px;z-index:205;width:min(460px,94vw);background:#ffffff;border:2px solid #1D4ED8;border-radius:22px;padding:26px;text-align:center;box-shadow:0 18px 50px rgba(7,17,36,.35);font-family:inherit">
  <h3 id="db-anw-titel" style="margin:0 0 6px;color:#0B1F3A;font-size:20px"></h3>
  <p id="db-anw-text" style="margin:0 0 8px;color:#1E293B;font-size:17px;font-weight:600;line-height:1.6"></p>
  <p id="db-anw-text-ar" dir="rtl" style="margin:0 0 16px;color:#1E293B;font-size:17px;font-weight:600;line-height:1.8"></p>
  <div id="db-anw-punkte" style="margin-bottom:14px;letter-spacing:6px;color:#1D4ED8;font-size:12px"></div>
  <button id="db-anw-weiter" style="background:#1D4ED8;color:#fff;border:0;border-radius:14px;padding:12px 32px;font-size:16px;font-weight:800;cursor:pointer"></button>
  <div style="margin-top:10px"><button id="db-anw-skip" style="background:none;border:0;color:#94A3B8;cursor:pointer;font-size:14px"></button></div>
</div>
<style>
@keyframes dbHand{0%,100%{transform:translateY(0) rotate(-8deg)}50%{transform:translateY(-16px) rotate(4deg)}}
#db-hand{animation:dbHand 1s ease-in-out infinite}
.db-zeig{outline:4px solid #F5A623 !important;outline-offset:3px;border-radius:14px}
</style>
<script>
(function(){
  var gesehen=false; try{ gesehen=!!localStorage.getItem('db_anweisung_gesehen'); }catch(e){}
  var ar=document.documentElement.lang==='ar';
  var schritte=[
    {ziel:'.sb-bereich', de:['👋 Willkommen bei Deutsch Bac','Hier wählst du deine Klasse: 3AS für das Bac oder 2AS. Klicke auf deine Klasse.'], ar:['👋 مرحبًا بك في Deutsch Bac','هنا تختار سنتك الدراسية: 3AS للبكالوريا أو 2AS. اضغط على سنتك.']},
    {ziel:'a[data-slug="bac-erklaerung"],a[data-slug="as2-lektionen"]', de:['📚 Lektionen und Videos','Hier sind deine Lektionen. Video 1 ist in jeder Lektion gratis.'], ar:['📚 الدروس والفيديوهات','هنا دروسك. الفيديو 1 مجاني في كل درس.']},
    {ziel:'a[data-slug="uebungen"],a[data-slug="as2-uebungen"]', de:['✍️ Übungen und Punkte','Nach jeder Lektion machst du hier die Übungen und sammelst Punkte.'], ar:['✍️ التمارين والنقاط','بعد كل درس حلّ التمارين هنا واجمع النقاط.']},
    {ziel:'a[data-slug="pdf"],a[data-slug="as2-pdf"]', de:['📄 PDF / Bac-Aufgaben','3AS: Bac-Aufgabe herunterladen, lösen, deine Lösung hochladen — dann kommt die Musterlösung. 2AS: PDF-Dateien zum Herunterladen.'], ar:['📄 PDF / مواضيع البكالوريا','3AS: حمّل موضوع البكالوريا، حلّه، ارفع حلّك — ثم يظهر الحل النموذجي. 2AS: ملفات PDF للتحميل.']},
    {ziel:'a[data-slug="digital-examen"],a[data-slug="as2-digital-examen"]', de:['💻 Digital Examen','Hier machst du eine Prüfung wie im echten Bac, mit Zeit und Note.'], ar:['💻 الامتحان الرقمي','هنا تجتاز امتحانًا مثل البكالوريا الحقيقي، بالوقت والعلامة.']},
    {ziel:'a[data-slug="punkte"]', de:['⭐ Meine Punkte','Hier siehst du deine Punkte und dein Niveau — 3AS und 2AS getrennt.'], ar:['⭐ نقاطي','هنا ترى نقاطك ومستواك — 3AS و2AS منفصلتان.']},
    {ziel:'a[data-slug="herausforderungen"]', de:['🎯 Herausforderung','Hier ist die Rangliste deiner Klasse — 3AS und 2AS haben getrennte Ranglisten.'], ar:['🎯 التحدي','هنا ترتيب سنتك — 3AS و2AS لكل واحدة ترتيبها الخاص.']},
    {ziel:'a[data-slug="termine"]', de:['📅 Termin buchen','Hier buchst du einen Termin mit dem Lehrer. Nur für Käufer.'], ar:['📅 حجز موعد','هنا تحجز موعدًا مع الأستاذ. للمشترين فقط.']},
    {ziel:'a[data-slug="kaufen"]', de:['🎓 Alle Lektionen freischalten','Hier kaufst du den Kurs: BAC 8000 DA, 2AS 6000 DA. Viel Erfolg!'], ar:['🎓 فتح كل الدروس','هنا تشتري الدورة: البكالوريا 8000 دج، السنة الثانية 6000 دج. بالتوفيق!']},
    {ziel:'#db-hilfe-knopf', de:['❓ Hilfe','Wenn du etwas nicht verstanden hast, klicke hier und die Anleitung kommt wieder.'], ar:['❓ مساعدة','إذا لم تفهم شيئًا، اضغط هنا وسيظهر الشرح من جديد.']}
  ];
  var i=0, box=document.getElementById('db-anweisung'), hand=document.getElementById('db-hand'), markiert=null;
  function oeffneMenue(){ var sb=document.getElementById('appSidebar'); if(sb&&window.innerWidth<900){ sb.classList.add('open'); var ov=document.getElementById('sbOverlay'); if(ov)ov.classList.add('show'); } }
  function zeigen(){
    oeffneMenue();
    if(markiert){ markiert.classList.remove('db-zeig'); markiert=null; }
    var s=schritte[i], txt=ar?s.ar:s.de;
    document.getElementById('db-anw-titel').textContent=s.de[0]+'  ·  '+s.ar[0].replace(/^[\u{1F300}-\u{1FAFF}\u2600-\u27BF]\s*/u,'');
    document.getElementById('db-anw-text').textContent=s.de[1];
    document.getElementById('db-anw-text-ar').textContent=s.ar[1];
    document.getElementById('db-anw-punkte').textContent=schritte.map(function(_,j){return j===i?'●':'○';}).join('');
    document.getElementById('db-anw-weiter').textContent=i===schritte.length-1?(ar?'ابدأ الآن':'Jetzt starten'):(ar?'التالي':'Weiter');
    document.getElementById('db-anw-skip').textContent=ar?'تخطي':'Überspringen';
    var el=document.querySelector(s.ziel);
    if(el){ markiert=el; el.classList.add('db-zeig'); var r=el.getBoundingClientRect();
      hand.style.display='block'; hand.style.left=(r.left+r.width/2-26)+'px'; hand.style.top=(r.bottom+6)+'px';
    } else { hand.style.display='none'; }
  }
  function ende(){ try{localStorage.setItem('db_anweisung_gesehen','1');}catch(e){}
    box.style.display='none'; hand.style.display='none';
    if(markiert){ markiert.classList.remove('db-zeig'); markiert=null; } }
  document.getElementById('db-anw-weiter').onclick=function(){ i++; if(i>=schritte.length){ende();}else{zeigen();} };
  document.getElementById('db-anw-skip').onclick=ende;
  window.dbAnweisungZeigen=function(){ i=0; box.style.display='block'; zeigen(); };
  if(!gesehen){ setTimeout(function(){ box.style.display='block'; zeigen(); },600); }
})();
</script>

<style>
:root{ --hd-h:60px; --sb-w:248px; --sb-w-collapsed:70px; }
html[data-sb="collapsed"]{ --sb-w:var(--sb-w-collapsed); }

/* Platz für die feste Kopfzeile und die Seitenleiste (alle Lernseiten mit diesem Header). */
body{
  padding-top:var(--hd-h);
  padding-inline-start:var(--sb-w);
  transition:padding-inline-start .25s ease;
}

/* ---------- Kopfzeile (fest, schlank) ---------- */
.app-header{
  position:fixed;
  top:0; left:0; right:0;
  height:var(--hd-h);
  background:var(--white);
  border-bottom:1px solid var(--line);
  z-index:60;
}
.app-header-inner{
  height:100%;
  padding:0 16px;
  display:flex;
  align-items:center;
  justify-content:space-between;
  gap:12px;
}
.app-header-start{ display:flex; align-items:center; gap:10px; min-width:0; }
.app-header-actions{ display:flex; align-items:center; gap:14px; }

.sb-toggle{
  display:inline-flex; align-items:center; justify-content:center;
  width:38px; height:38px; padding:0;
  background:none; border:1px solid transparent; border-radius:10px;
  color:var(--ink); cursor:pointer;
  transition:background .15s ease;
}
.sb-toggle:hover{ background:rgba(30,58,95,0.07); }
.sb-toggle:focus-visible, .sb-item:focus-visible, .sb-kontext a:focus-visible, .sb-logout:focus-visible{
  outline:2px solid var(--prussian); outline-offset:2px;
}

.app-logo{
  display:inline-flex; align-items:center; gap:9px;
  color:var(--prussian); text-decoration:none; font-weight:700; font-size:17px; letter-spacing:.01em;
}
.app-logo-mark{ width:40px; height:40px; border-radius:11px; background:#0A53FF; position:relative; flex-shrink:0; }
.app-logo-mark::before{ content:""; position:absolute; top:10px; left:10px; width:10px; height:10px; background:#F5A623; border-radius:50%; }
.app-logo-mark::after{ content:""; position:absolute; bottom:10px; left:10px; width:16px; height:4px; background:#fff; border-radius:2px; }

.app-points{
  display:inline-flex; align-items:center; gap:4px;
  padding:4px 10px; border-radius:999px;
  background:rgba(217,164,65,0.16); border:1px solid rgba(217,164,65,0.45);
  color:var(--ink); font-size:12.5px; font-weight:700; text-decoration:none; white-space:nowrap;
}
.app-points:hover{ background:rgba(217,164,65,0.26); }

.app-lang-switcher{ display:flex; align-items:center; gap:2px; font-size:12.5px; font-weight:700; }
.app-lang-option{ padding:4px 7px; border-radius:4px; color:var(--ink-soft); text-decoration:none; display:inline-block; }
.app-lang-option:hover{ background:rgba(30,58,95,0.05); color:var(--ink); }
.app-lang-option.active{ color:var(--prussian); background:rgba(30,58,95,0.08); }

.app-avatar-link{ text-decoration:none; line-height:0; }
.app-avatar{
  display:flex; align-items:center; justify-content:center;
  width:34px; height:34px; border-radius:50%;
  background:var(--prussian); color:var(--white); font-size:14px; font-weight:700;
}
.app-avatar-img{ display:block; width:34px; height:34px; border-radius:50%; object-fit:cover; border:1px solid var(--line); }

.sb-bereich{ display:flex; gap:4px; margin:14px 14px 6px; padding:4px; background:#EEF2F8; border-radius:14px; }
.sb-bereich-btn{ flex:1; text-align:center; padding:11px 6px; border-radius:11px; font-weight:800; font-size:15px; color:#5B6B82; text-decoration:none; }
.sb-bereich-btn.aktiv{ background:#1D4ED8; color:#fff; box-shadow:0 4px 14px rgba(29,78,216,.35); }
/* Eingeklappt bleibt der Klassen-Umschalter sichtbar (untereinander, klein). */
html[data-sb="collapsed"] .sb-bereich{ flex-direction:column; margin:10px 8px 4px; }
html[data-sb="collapsed"] .sb-bereich-btn{ padding:7px 2px; font-size:12px; }
/* ---------- Seitenleiste ---------- */
.app-sidebar{
  position:fixed;
  top:var(--hd-h); bottom:0;
  inset-inline-start:0;
  width:var(--sb-w);
  background:var(--white);
  border-inline-end:1px solid var(--line);
  display:flex; flex-direction:column;
  z-index:50;
  overflow:hidden;
  transition:width .25s ease, transform .25s ease;
}
.sb-nav{ flex:1; overflow-y:auto; overflow-x:hidden; padding:12px 10px; display:flex; flex-direction:column; gap:2px; }

.sb-item{
  position:relative;
  display:flex; align-items:center; gap:12px;
  min-height:44px; padding:0 13px;
  border-radius:10px;
  color:var(--ink); text-decoration:none;
  font-size:14.5px; font-weight:600;
  transition:background .15s ease, color .15s ease;
}
.sb-item:hover{ background:rgba(30,58,95,0.06); }
.sb-item.active{ background:rgba(30,58,95,0.09); color:var(--prussian); }
.sb-item.active::before{
  content:""; position:absolute; inset-block:9px; inset-inline-start:0;
  width:3px; border-radius:3px; background:var(--brick);
}
.sb-icon{ flex:0 0 20px; display:inline-flex; align-items:center; justify-content:center; width:20px; height:20px; }
.sb-label{
  white-space:nowrap; overflow:hidden; text-overflow:ellipsis;
  max-width:200px; opacity:1;
  transition:opacity .2s ease, max-width .25s ease;
}

.sb-divider{ margin:14px 6px 6px; padding-top:12px; border-top:1px solid var(--line); }
.sb-divider-text{ font-size:11px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--ink-soft); white-space:nowrap; }

/* Block "Aktuelle Lektion" unter Übungen */
.sb-kontext{
  margin:2px 6px 8px; padding:9px 11px;
  background:rgba(30,58,95,0.045);
  border:1px solid var(--line); border-radius:10px;
  display:flex; flex-direction:column; gap:4px;
}
.sb-kontext-kicker{ font-size:10.5px; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--ink-soft); }
.sb-kontext-link{ display:flex; flex-direction:column; gap:1px; text-decoration:none; color:var(--ink); }
.sb-kontext-nr{ font-size:11.5px; font-weight:700; color:var(--brick); }
.sb-kontext-title{ font-size:13px; font-weight:600; line-height:1.3; color:var(--prussian); }
.sb-kontext-link:hover .sb-kontext-title{ text-decoration:underline; }
.sb-kontext-alle{ font-size:12px; color:var(--ink-soft); text-decoration:none; }
.sb-kontext-alle:hover{ color:var(--prussian); text-decoration:underline; }

.sb-foot{
  padding:12px 10px 14px; border-top:1px solid var(--line);
  display:flex; flex-direction:column; gap:4px;
}
.sb-user{ padding:0 13px; font-size:12.5px; color:var(--ink-soft); white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.sb-logout{
  display:flex; align-items:center; gap:12px;
  min-height:40px; padding:0 13px; border-radius:10px;
  color:var(--prussian); text-decoration:none; font-size:13.5px; font-weight:600;
}
.sb-logout:hover{ background:rgba(30,58,95,0.06); }

.sb-overlay{
  position:fixed; inset:0; top:var(--hd-h);
  background:rgba(27,36,48,0.4);
  opacity:0; pointer-events:none; transition:opacity .2s ease;
  z-index:48;
}

/* ---------- Eingeklappt (nur Desktop/Tablet breit): nur Icons ---------- */
@media (min-width:901px){
  html[data-sb="collapsed"] .sb-label{ max-width:0; opacity:0; }
  html[data-sb="collapsed"] .sb-kontext,
  html[data-sb="collapsed"] .sb-user{ display:none; }
  html[data-sb="collapsed"] .sb-divider-text{ display:none; }
  html[data-sb="collapsed"] .sb-divider{ margin:10px 12px 8px; padding-top:0; }
  html[data-sb="collapsed"] .sb-item,
  html[data-sb="collapsed"] .sb-logout{ gap:0; }
}

/* ---------- Smartphone/Tablet: Seitenleiste als ausklappbares Menü ---------- */
@media (max-width:900px){
  body{ padding-inline-start:0; }
  .app-sidebar{ width:272px; max-width:86vw; transform:translateX(-100%); box-shadow:none; }
  html[dir="rtl"] .app-sidebar{ transform:translateX(100%); }
  .app-sidebar.open{ transform:none; box-shadow:0 10px 30px rgba(27,36,48,0.25); }
  .sb-overlay.open{ opacity:1; pointer-events:auto; }
  html[data-sb="collapsed"] .sb-bereich{ flex-direction:row; margin:14px 14px 6px; }
  html[data-sb="collapsed"] .sb-bereich-btn{ padding:11px 6px; font-size:15px; }
}
@media (max-width:600px){
  .app-header-inner{ padding:0 10px; }
  .app-header-actions{ gap:8px; }
  .app-logo-text{ display:none; }
}
@media (prefers-reduced-motion:reduce){
  body, .app-sidebar, .sb-label, .sb-overlay{ transition:none; }
}
</style>

<script>
(function(){
  var root    = document.documentElement;
  var sidebar = document.getElementById('appSidebar');
  var toggle  = document.getElementById('sbToggle');
  var overlay = document.getElementById('sbOverlay');
  var mq      = window.matchMedia('(max-width: 900px)');

  function isMobile(){ return mq.matches; }

  function setMobileOpen(open){
    sidebar.classList.toggle('open', open);
    overlay.classList.toggle('open', open);
    toggle.setAttribute('aria-expanded', open ? 'true' : 'false');
    toggle.setAttribute('aria-label', toggle.getAttribute(open ? 'data-label-close' : 'data-label-open'));
  }
  function setCollapsed(collapsed){
    root.setAttribute('data-sb', collapsed ? 'collapsed' : 'expanded');
    toggle.setAttribute('aria-expanded', collapsed ? 'false' : 'true');
    try { localStorage.setItem('db_sidebar', collapsed ? 'collapsed' : 'expanded'); } catch (e) {}
  }
  function syncState(){
    if (isMobile()) {
      setMobileOpen(false);
    } else {
      sidebar.classList.remove('open');
      overlay.classList.remove('open');
      toggle.setAttribute('aria-expanded', root.getAttribute('data-sb') === 'collapsed' ? 'false' : 'true');
    }
  }

  toggle.addEventListener('click', function(){
    if (isMobile()) {
      setMobileOpen(!sidebar.classList.contains('open'));
    } else {
      setCollapsed(root.getAttribute('data-sb') !== 'collapsed');
    }
  });
  overlay.addEventListener('click', function(){ setMobileOpen(false); });
  document.addEventListener('keydown', function(e){
    if (e.key === 'Escape' && isMobile()) setMobileOpen(false);
  });
  sidebar.addEventListener('click', function(e){
    if (isMobile() && e.target.closest && e.target.closest('a')) setMobileOpen(false);
  });
  if (mq.addEventListener) { mq.addEventListener('change', syncState); } else if (mq.addListener) { mq.addListener(syncState); }
  syncState();

  /* "Die Punkte" zeigt auf profile.php#points: dort als aktiv markieren. */
  function markPoints(){
    var link = sidebar.querySelector('a[data-slug="punkte"]');
    if (!link) return;
    var onPoints = /profile\.php$/.test(location.pathname) && location.hash === '#points';
    link.classList.toggle('active', onPoints);
    if (onPoints) { link.setAttribute('aria-current', 'page'); } else { link.removeAttribute('aria-current'); }
  }
  markPoints();
  window.addEventListener('hashchange', markPoints);
})();
</script>
