<?php
declare(strict_types=1);

/**
 * Startseite. Fuer Gaeste UND eingeloggte Benutzer erreichbar - deshalb hier
 * bewusst KEIN requireAuth() und KEIN requireGuest(). Nur der Header/die
 * Navigation aendert sich je nach Login-Status; Hero, Sections, Footer,
 * Texte, i18n, Fonts und das restliche Design bleiben unveraendert.
 */

require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/language.php';

$user        = currentUser(); // null = Gast, sonst eingeloggter Benutzer
$currentLang = currentLanguage(); // 'de' oder 'ar' fuer <html lang>, Fallback 'de' (aus config/language.php)

/**
 * Nur fuer die JS-Inhaltsuebersetzung unten: ob der Besucher die
 * Sprache bereits AKTIV ueber den Umschalter gewaehlt hat (dann hat
 * das Vorrang vor der Browser-Spracherkennung), oder ob noch nichts
 * in der Session steht (dann bleibt das bisherige Verhalten -
 * Browser-Sprache, sonst Franzoesisch - unveraendert erhalten).
 */
$explicitLang = (isset($_SESSION['lang']) && in_array($_SESSION['lang'], SUPPORTED_LANGUAGES, true))
    ? $_SESSION['lang']
    : '';

/**
 * Profilbild des eingeloggten Users (user_profiles.avatar_url), mit
 * Initialen-Fallback - identische Logik wie in header.php.
 */
$headerAvatarUrl = null;
if ($user !== null) {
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
        // Kein Profilbild verfuegbar - unten wird auf den Initialen-Fallback zurueckgefallen.
        $headerAvatarUrl = null;
    }
}

$homeLogoutUrl     = 'logout.php?csrf_token=' . urlencode(csrf_token());
$homeNewAccountUrl = 'logout.php?next=registration.php&csrf_token=' . urlencode(csrf_token());

/**
 * Kurzer Erfolgshinweis nach dem Speichern des Profils (profile.php -> index.php).
 * Rein visuell, keine Session/kein neuer State nötig - nur für eingeloggte Benutzer.
 */
$showProfileSavedNotice = $user !== null && (($_GET['profile_saved'] ?? '') === '1');

/**
 * Hauptmenue der eingeloggten Startseite. Seiten, die es noch nicht gibt,
 * werden mit href = null deaktiviert ("Bald verfuegbar") dargestellt statt
 * als kaputte Links eingebaut zu werden.
 */
$homePoints = 0;
if ($user !== null) {
    try {
        require_once __DIR__ . '/points.php';
        $homePoints = (int) getUserPointsSummary(db(), (int) $user['id'])['total'];
    } catch (Throwable $e) {
        $homePoints = 0;
    }
}
$istArMenu = $currentLang === 'ar';
$menuIcons = [
    'play'   => '<path d="M8 5v14l11-7z"/>',
    'grid'   => '<rect x="3" y="3" width="8" height="8" rx="2"/><rect x="13" y="3" width="8" height="8" rx="2"/><rect x="3" y="13" width="8" height="8" rx="2"/><rect x="13" y="13" width="8" height="8" rx="2"/>',
    'pen'    => '<path d="M12 20h9"/><path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z"/>',
    'doc'    => '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8Z"/><path d="M14 2v6h6"/><path d="M9 13h6M9 17h6"/>',
    'clock'  => '<circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/>',
    'star'   => '<path d="m12 2 3.1 6.3 6.9 1-5 4.9 1.2 6.8L12 17.8 5.8 21 7 14.2 2 9.3l6.9-1Z"/>',
    'target' => '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1.2" fill="currentColor"/>',
    'cal'    => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M3 10h18M8 3v4M16 3v4"/>',
    'cart'   => '<circle cx="9" cy="20" r="1.6"/><circle cx="17" cy="20" r="1.6"/><path d="M2 3h3l2.6 12.5a1 1 0 0 0 1 .5h8.9a1 1 0 0 0 1-.8L20.5 7H6"/>',
    'user'   => '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 3.6-6 8-6s8 2 8 6"/>',
    'logout' => '<path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"/><path d="m16 17 5-5-5-5M21 12H9"/>',
];
$homeMenuItems = [
    // Gruppe, Symbol, Titel DE, Titel AR, Beschreibung DE, Beschreibung AR, Ziel
    ['gruppe' => 'lernen', 'icon' => 'play', 'farbe' => '#0A66C2,#378FE9', 'label' => 'BAC-Lektionen (3AS)', 'label_ar' => 'دروس الباكالوريا (3AS)', 'text' => '53 Lektionen · Video 1 gratis', 'text_ar' => '53 درسًا · الفيديو 1 مجانًا', 'href' => 'bac-erklaerung.php'],
    ['gruppe' => 'lernen', 'icon' => 'grid', 'farbe' => '#057642,#0E9F6E', 'label' => '2AS-Lektionen', 'label_ar' => 'دروس السنة الثانية (2AS)', 'text' => '26 Einheiten · Video 1 gratis', 'text_ar' => '26 وحدة · الفيديو 1 مجانًا', 'href' => '2as-lektionen.php'],
    ['gruppe' => 'lernen', 'icon' => 'pen', 'farbe' => '#7C3AED,#A855F7', 'label' => 'Übungen', 'label_ar' => 'تمارين', 'text' => 'Mit Punkten und Korrektur', 'text_ar' => 'مع النقاط والتصحيح', 'href' => 'uebungen.php'],
    ['gruppe' => 'lernen', 'icon' => 'doc', 'farbe' => '#E11D48,#F43F5E', 'label' => 'PDF-Aufgaben', 'label_ar' => 'تمارين PDF', 'text' => 'Alte Bac-Prüfungen als PDF', 'text_ar' => 'مواضيع باكالوريا سابقة PDF', 'href' => 'bac-aufgaben.php'],
    ['gruppe' => 'lernen', 'icon' => 'clock', 'farbe' => '#0284C7,#38BDF8', 'label' => 'Digital Examen', 'label_ar' => 'الامتحان الرقمي', 'text' => 'Prüfung wie im Bac', 'text_ar' => 'امتحان مثل الباكالوريا', 'href' => 'digital-examen.php'],
    ['gruppe' => 'mehr', 'icon' => 'star', 'farbe' => '#D97706,#F59E0B', 'label' => 'Herausforderung', 'label_ar' => 'التحدي', 'text' => 'Bestenliste aller Schüler', 'text_ar' => 'قائمة أوائل التلاميذ', 'href' => 'herausforderungen.php'],
    ['gruppe' => 'mehr', 'icon' => 'target', 'farbe' => '#0891B2,#22D3EE', 'label' => 'Individuelles Lernen', 'label_ar' => 'تعلم فردي', 'text' => 'Dein eigener Lernplan', 'text_ar' => 'خطة تعلمك الخاصة', 'href' => 'Individuelles_lernen.php'],
    ['gruppe' => 'mehr', 'icon' => 'cal', 'farbe' => '#4F46E5,#818CF8', 'label' => 'Termin buchen', 'label_ar' => 'حجز موعد', 'text' => '1:1 mit dem Lehrer', 'text_ar' => 'موعد فردي مع الأستاذ', 'href' => 'termine.php'],
    ['gruppe' => 'mehr', 'icon' => 'cart', 'farbe' => '#B45309,#F59E0B', 'label' => 'Kurse / Preise', 'label_ar' => 'الدورات / الأسعار', 'text' => 'BAC 8.000 · 2AS 6.000 DZD', 'text_ar' => 'الباكالوريا 8000 · الثانية 6000 دج', 'href' => 'kurse.php', 'highlight' => true],
];
?>
<!DOCTYPE html>
<html lang="<?= htmlspecialchars($currentLang, ENT_QUOTES, 'UTF-8') ?>"<?= $currentLang === 'ar' ? ' dir="rtl"' : '' ?>>
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Deutsch Bac — Prépare ton Bac d'allemand avec méthode</title>
<meta name="description" content="Deutsch Bac est la plateforme de préparation au Bac algérien, section langues étrangères — allemand. Cours, exercices et sujets du Bac, réunis dans un parcours structuré.">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Space+Grotesk:wght@500;600;700&family=IBM+Plex+Sans:ital,wght@0,400;0,500;0,600;1,400&family=IBM+Plex+Mono:wght@500;600&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap" rel="stylesheet">
<style>

.h1{

    background-color:green;
    padding: 21px;
    width: 100%;
    

}

/* ===========<=================================================
   TOKENS
   ============================================================ */
:root{

    --surface:#FFFFFF;
    --surface-2:#E8EEFB;
    --ink:#16233A;
    --ink-soft:#55677E;
    --line:rgba(19,17,15,.12);
    --green:#1D4ED8;
    --green-2:#15663F;
    --green-deep:#08291A;
    --green-soft:rgba(14,74,47,.12);
    --terra:#C2410C;
    --terra-soft:rgba(194,65,12,.13);
    --gold:#1D4ED8;
    --gold-ink:#9C6B1B;
    --gold-soft:rgba(217,164,65,.18);
    --radius:18px;
    --shadow:0 18px 50px -18px rgba(11,31,58,.25);

  --font-display: 'Space Grotesk', sans-serif;
  --font-body:    'IBM Plex Sans', sans-serif;
  --font-mono:    'IBM Plex Mono', monospace;
  --font-arabic:  'IBM Plex Sans Arabic', 'IBM Plex Sans', sans-serif;

  --radius-s: 8px;
  --radius-m: 14px;
  --radius-l: 22px;

  --shadow-s: 0 2px 10px rgba(27,36,48,0.06);
  --shadow-m: 0 10px 30px rgba(27,36,48,0.09);

  --container: 1160px;
}

*{ box-sizing:border-box; margin:0; padding:0; }
html{ scroll-behavior:smooth; }
body{
  font-family:var(--font-body);
  background:var(--surface);
  color:var(--ink);
  line-height:1.55;
  overflow-x:hidden;
  -webkit-font-smoothing:antialiased;
}
img,svg{ display:block; max-width:100%; }
a{ color:inherit; text-decoration:none; }
ul{ list-style:none; }
button{ font-family:inherit; cursor:pointer; }

@media (prefers-reduced-motion: reduce){
  *{ animation-duration:0.01ms !important; animation-iteration-count:1 !important; transition-duration:0.01ms !important; scroll-behavior:auto !important; }
}

/* Arabic: swap in a script that actually covers Arabic glyphs */
html[lang="ar"] body,
html[lang="ar"] h1, html[lang="ar"] h2, html[lang="ar"] h3, html[lang="ar"] h4,
html[lang="ar"] .eyebrow, html[lang="ar"] .brand,
html[lang="ar"] .btn, html[lang="ar"] .bh-pill, html[lang="ar"] .step-num,
html[lang="ar"] .mobile-tag, html[lang="ar"] .flow-step,
html[lang="ar"] .hero-meta, html[lang="ar"] .lang-switch button{
  font-family:var(--font-arabic);
}
html[lang="ar"] .eyebrow::before{ order:2; }

.wrap{
  max-width:var(--container);
  margin:0 auto;
  padding:0 24px;
}
.eyebrow{
  font-family:var(--font-mono);
  font-size:12.5px;
  font-weight:600;
  letter-spacing:0.14em;
  text-transform:uppercase;
  color:var(--prussian);
  display:inline-flex;
  align-items:center;
  gap:8px;
}
.eyebrow::before{
  content:"";
  width:16px; height:2px;
  background:var(--ochre);
  display:inline-block;

}
h1,h2,h3,h4{
  font-family:var(--font-display);
  font-weight:600;
  letter-spacing:-0.01em;
  color:var(--ink);
}
.section-head{
  max-width:640px;
  margin-bottom:48px;
}
.section-head h2{
  font-size:clamp(28px,3.6vw,40px);
  line-height:1.15;
  margin-top:14px;
}
.section-head p{
  margin-top:14px;
  color:var(--ink-soft);
  font-size:17px;
}
section{ position:relative; padding:88px 0; }
.reveal{
  opacity:0;
  transform:translateY(22px);
  transition:opacity 0.7s ease, transform 0.7s ease;
}
.reveal.is-visible{ opacity:1; transform:translateY(0); }

a:focus-visible, button:focus-visible{
  outline:2.5px solid var(--prussian);
  outline-offset:3px;
  border-radius:4px;
}

/* ============================================================
   NAVBAR
   ============================================================ */
.navbar{
  position:sticky; top:0; z-index:100;
  background:rgba(244,245,241,0.85);
  backdrop-filter:blur(10px) saturate(1.1);
  border-bottom:1px solid var(--line);
}
.navbar .wrap{
  display:flex; align-items:center; justify-content:space-between;
  height:76px;
  gap:20px;
}
.brand{
  display:flex; align-items:center; gap:10px;
  font-family:var(--font-display);
  font-weight:700;
  font-size:19px;
  color:var(--ink);
  flex-shrink:0;
}
.brand-mark{
  width:34px; height:34px;
  border-radius:8px;
  background:#0A53FF;
  position:relative;
  flex-shrink:0;
}
.brand-mark::before{
  content:"";
  position:absolute; top:9px; left:9px;
  width:9px; height:9px;
  background:var(--ochre);
  border-radius:50%;
}
.brand-mark::after{
  content:"";
  position:absolute; bottom:7px; right:7px;
  width:12px; height:2px;
  background:var(--white);
}
.nav-links{
  display:flex; align-items:center; gap:36px;
  font-size:15px; font-weight:500;
}
.nav-links a{
  color:var(--ink-soft);
  transition:color 0.2s ease;
  position:relative;
}
.nav-links a:hover{ color:var(--ink); }
.nav-links a::after{
  content:"";
  position:absolute; left:0; bottom:-6px;
  width:0; height:2px;
  background:var(--ochre);
  transition:width 0.25s ease;
}
.nav-links a:hover::after{ width:100%; }

.nav-actions{ display:flex; align-items:center; gap:14px; }
.btn{
  font-family:var(--font-body);
  font-weight:600;
  font-size:14.5px;
  padding:11px 22px;
  border-radius:10px;
  border:1.5px solid transparent;
  display:inline-flex;
  align-items:center;
  gap:8px;
  transition:transform 0.18s ease, box-shadow 0.18s ease, background 0.18s ease, border-color 0.18s ease;
  white-space:nowrap;
}
.btn:active{ transform:translateY(1px); }
.btn-ghost{
  color:var(--ink);
  border-color:var(--line);
  background:transparent;
  
}
.btn-ghost:hover{ border-color:var(--prussian); }
.btn-primary{
  background:#0A53FF;
  color:var(--white);
  box-shadow:var(--shadow-s);
}
.btn-primary:hover{ background:var(--prussian-2); box-shadow:var(--shadow-m); transform:translateY(-1px); }
.btn-accent{
  background:var(--ochre);
  color:var(--ink);
}
.btn-accent:hover{ background:var(--ochre-2); transform:translateY(-1px); box-shadow:var(--shadow-m); }
.btn-lg{ padding:14px 28px; font-size:15.5px; border-radius:12px; }

/* Language switcher */
.lang-switch{
  display:inline-flex;
  align-items:center;
  background:var(--paper-2);
  border:1px solid var(--line);
  border-radius:10px;
  padding:3px;
  gap:2px;
  flex-shrink:0;
}
.lang-switch button,
.lang-switch a{
  border:none;
  background:transparent;
  font-family:var(--font-mono);
  font-size:12px;
  font-weight:600;
  letter-spacing:0.03em;
  color:var(--ink-soft);
  padding:7px 10px;
  border-radius:7px;
  transition:background 0.18s ease, color 0.18s ease;
  text-decoration:none;
  display:inline-block;
}
.lang-switch button:hover,
.lang-switch a:hover{ color:var(--ink); }
.lang-switch button.active,
.lang-switch a.active{
  background:#0A53FF;
  color:var(--white);
}

.burger{
  display:none;
  width:40px; height:40px;
  border:none; background:none;
  position:relative;
  flex-shrink:0;
}
.burger span{
  position:absolute; left:8px; right:8px;
  height:2px; background:var(--ink);
  transition:transform 0.25s ease, opacity 0.25s ease, top 0.25s ease;
}
.burger span:nth-child(1){ top:14px; }
.burger span:nth-child(2){ top:20px; }
.burger span:nth-child(3){ top:26px; }
.burger.open span:nth-child(1){ top:20px; transform:rotate(45deg); }
.burger.open span:nth-child(2){ opacity:0; }
.burger.open span:nth-child(3){ top:20px; transform:rotate(-45deg); }

.mobile-menu{
  display:none;
  max-height:0;
  overflow:hidden;
  background:var(--paper);
  border-bottom:1px solid var(--line);
  transition:max-height 0.35s ease;
}
.mobile-menu.open{ max-height:420px; }
.mobile-menu .wrap{
  padding:18px 24px 26px;
  display:flex; flex-direction:column; gap:18px;
}
.mobile-menu a{ font-size:16px; font-weight:500; color:var(--ink); }
.mobile-menu .btn{ justify-content:center; width:100%; }
.mobile-menu .lang-switch{ align-self:flex-start; }

/* ============================================================
   HERO
   ============================================================ */
.hero{
  padding:76px 0 100px;
  position:relative;
  overflow:hidden;
}
.hero-bg-shape{
  position:absolute;
  border-radius:50%;
  z-index:0;
}
.shape-a{ width:420px; height:420px; top:-160px; right:-120px; background:var(--ochre); opacity:0.16; }
.shape-b{ width:180px; height:180px; bottom:20px; right:22%; background:#0A53FF; opacity:0.08; }
html[lang="ar"] .shape-a{ right:auto; left:-120px; }
html[lang="ar"] .shape-b{ right:auto; left:22%; }

.hero .wrap{
  display:grid;
  grid-template-columns:1.15fr 0.85fr;
  gap:56px;
  align-items:center;
  position:relative; z-index:1;
}
.hero h1{
  font-size:clamp(34px,4.6vw,54px);
  line-height:1.15;
  margin-top:18px;
}
.hero h1 em{
  font-style:normal;
  color:var(--prussian);
  position:relative;
}


.hero h1 em::after{
  content:"";
  position:absolute; left:0; right:0; bottom:4px;
  height:0.32em;
  background:var(--ochre);
  opacity:0.45;
  z-index:-1;
}
.hero-lede{
  margin-top:22px;
  font-size:17.5px;
  color:var(--ink-soft);
  max-width:480px;
}
.hero-actions{
  margin-top:34px;
  display:flex; gap:14px; flex-wrap:wrap;
}
.hero-meta{
  margin-top:38px;
  display:flex; gap:28px;
  font-family:var(--font-mono);
  font-size:13px;
  color:var(--ink-soft);
}
.hero-meta strong{
  display:block;
  font-family:var(--font-display);
  font-size:20px;
  color:var(--ink);
  font-weight:600;
}


.hero-visual{ position:relative; }
.bh-card{
  background:var(--white);
  border-radius:var(--radius-l);
  box-shadow:var(--shadow-m);
  padding:26px;
  position:relative;
  z-index:2;
}
.bh-card-head{
  display:flex; align-items:center; justify-content:space-between;
  margin-bottom:20px;
}
.bh-card-head .tag{
  font-family:var(--font-mono);
  font-size:12px;
  letter-spacing:0.06em;
  color:var(--ink-soft);
  text-transform:uppercase;
}
.bh-progress-ring{
  width:64px; height:64px;
  position:relative;
}
.bh-progress-ring svg{ transform:rotate(-90deg); }
.bh-progress-ring .pct{
  position:absolute; inset:0;
  display:flex; align-items:center; justify-content:center;
  font-family:var(--font-mono);
  font-weight:600;
  font-size:14px;
}
.bh-row{
  display:flex; align-items:center; gap:12px;
  padding:12px 0;
  border-top:1px solid var(--paper-2);
}
.bh-row:first-of-type{ border-top:none; }
.bh-dot{ width:9px; height:9px; border-radius:50%; flex-shrink:0; }
.bh-row-text{ flex:1; }
.bh-row-title{ font-size:14.5px; font-weight:600; }
.bh-row-sub{ font-size:12.5px; color:var(--ink-soft); margin-top:2px; }
.bh-pill{
  font-family:var(--font-mono);
  font-size:11.5px;
  font-weight:600;
  padding:4px 9px;
  border-radius:20px;
  white-space:nowrap;
}
.pill-ochre{ background:rgba(217,164,65,0.18); color:var(--ochre-2); }
.pill-sage{ background:rgba(76,122,99,0.16); color:var(--sage); }

.hero-floating-tri{
  position:absolute;
  top:-26px; left:-26px;
  width:70px; height:70px;
  background:#0A53FF;
  z-index:1;
  clip-path:polygon(0 0, 100% 0, 0 100%);
  border-radius:10px;
}
html[lang="ar"] .hero-floating-tri{
  left:auto; right:-26px;
  clip-path:polygon(100% 0, 0 0, 100% 100%);
}
.hero-floating-circle{
  position:absolute;
  bottom:-22px; right:26px;
  width:52px; height:52px;
  border-radius:50%;
  background:var(--brick);
  z-index:3;
  display:flex; align-items:center; justify-content:center;
  box-shadow:var(--shadow-m);
}
html[lang="ar"] .hero-floating-circle{ right:auto; left:26px; }

@media (max-width:900px){
  .hero .wrap{ grid-template-columns:1fr; }
  .hero-visual{ max-width:420px; margin:0 auto; }
  .hero-meta{ flex-wrap:wrap; row-gap:16px; }
}

/* ============================================================
   FEATURES
   ============================================================ */
.features{ background:var(--paper-2); }
.feature-grid{
  display:grid;
  grid-template-columns:repeat(3,1fr);
  gap:20px;
}
.feature-card{
  background:var(--white);
  border-radius:var(--radius-m);
  padding:28px 26px;
  border:1px solid var(--line);
  transition:transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
}
.feature-card:hover{
  transform:translateY(-4px);
  box-shadow:var(--shadow-m);
  border-color:transparent;
}
.feature-icon{
  width:44px; height:44px;
  border-radius:10px;
  display:flex; align-items:center; justify-content:center;
  font-size:20px;
  margin-bottom:18px;
}
.icon-1{ background:rgba(30,58,95,0.1); }
.icon-2{ background:rgba(217,164,65,0.18); }
.icon-3{ background:rgba(179,73,47,0.12); }
.icon-4{ background:rgba(76,122,99,0.14); }
.icon-5{ background:rgba(30,58,95,0.1); }
.icon-6{ background:rgba(217,164,65,0.18); }
.feature-card h3{ font-size:18px; margin-bottom:8px; }
.feature-card p{ font-size:14.5px; color:var(--ink-soft); }

@media (max-width:900px){
  .feature-grid{ grid-template-columns:repeat(2,1fr); }
}
@media (max-width:600px){
  .feature-grid{ grid-template-columns:1fr; }
}

/* ============================================================
   STEPS
   ============================================================ */
.steps{ position:relative; }
.steps-track{
  display:grid;
  grid-template-columns:repeat(4,1fr);
  gap:0;
  position:relative;
  margin-top:16px;
}
.steps-track::before{
  content:"";
  position:absolute;
  top:26px; left:6%; right:6%;
  height:2px;
  background:repeating-linear-gradient(to right, var(--line) 0 8px, transparent 8px 14px);
}
.step-item{
  position:relative;
  padding:0 18px;
  text-align:start;
}
.step-num{
  width:52px; height:52px;
  border-radius:50%;
  background:var(--white);
  border:2px solid var(--prussian);
  color:var(--prussian);
  font-family:var(--font-mono);
  font-weight:600;
  font-size:16px;
  display:flex; align-items:center; justify-content:center;
  position:relative; z-index:1;
  margin-bottom:20px;
}
.step-item:nth-child(2) .step-num{ border-color:var(--ochre-2); color:var(--ochre-2); }
.step-item:nth-child(3) .step-num{ border-color:var(--brick); color:var(--brick); }
.step-item:nth-child(4) .step-num{ background:#0A53FF; border-color:var(--prussian); color:var(--white); }
.step-item h3{ font-size:17px; margin-bottom:8px; }
.step-item p{ font-size:14.5px; color:var(--ink-soft); }

@media (max-width:800px){
  .steps-track{ grid-template-columns:1fr; gap:32px; }
  .steps-track::before{ display:none; }
}

/* ============================================================
   BAC SECTION
   ============================================================ */
.bac-section{
  background:#0A53FF;
  color:var(--white);
  border-radius:var(--radius-l);
  margin:0 24px;
  max-width:calc(var(--container) - 0px);
  margin-left:auto; margin-right:auto;
  padding:64px 48px;
  overflow:hidden;
  position:relative;
}
.bac-section::before{
  content:"";
  position:absolute;
  width:300px; height:300px;
  border-radius:50%;
  background:var(--ochre);
  opacity:0.12;
  top:-100px; left:-80px;
}
html[lang="ar"] .bac-section::before{ left:auto; right:-80px; }
.bac-grid{
  display:grid;
  grid-template-columns:1fr 1fr;
  gap:48px;
  align-items:center;
  position:relative; z-index:1;
}
.bac-section .eyebrow{ color:var(--ochre); }
.bac-section .eyebrow::before{ background:var(--white); }
.bac-section h2{
  color:var(--white);
  font-size:clamp(26px,3.2vw,34px);
  margin-top:14px;
  line-height:1.25;
}
.bac-section p{
  margin-top:16px;
  color:rgba(255,255,255,0.78);
  font-size:16px;
  max-width:460px;
}
.bac-flow{
  display:flex; flex-direction:column; gap:0;
}
.flow-step{
  display:flex; align-items:center; gap:16px;
  padding:14px 18px;
  background:rgba(255,255,255,0.06);
  border:1px solid rgba(255,255,255,0.14);
  border-radius:12px;
  font-family:var(--font-mono);
  font-size:14px;
  font-weight:500;
  color:var(--white);
}
.flow-step .fs-dot{
  width:8px; height:8px; border-radius:50%;
  background:var(--ochre); flex-shrink:0;
}
.flow-arrow{
  align-self:center;
  color:rgba(255,255,255,0.4);
  font-size:16px;
  padding:6px 0;
}

@media (max-width:800px){
  .bac-section{ margin:0 16px; padding:44px 26px; }
  .bac-grid{ grid-template-columns:1fr; gap:32px; }
}

/* ============================================================
   MOTIVATION
   ============================================================ */
.motivation .wrap{ text-align:center; }
.motivation .section-head{ margin:0 auto 52px; text-align:center; }
.motivation .eyebrow{ justify-content:center; }
.motiv-grid{
  display:grid;
  grid-template-columns:repeat(4,1fr);
  gap:18px;
}
.motiv-card{
  padding:30px 20px;
  border-radius:var(--radius-m);
  background:var(--white);
  border:1px solid var(--line);
}
.motiv-glyph{
  width:46px; height:46px;
  margin:0 auto 16px;
  border-radius:50%;
  display:flex; align-items:center; justify-content:center;
  font-size:20px;
}
.motiv-card h4{ font-size:15.5px; margin-bottom:6px; }
.motiv-card p{ font-size:13px; color:var(--ink-soft); }

@media (max-width:800px){
  .motiv-grid{ grid-template-columns:repeat(2,1fr); }
}

/* ============================================================
   MOBILE SHOWCASE
   ============================================================ */
.mobile-section .wrap{
  display:grid;
  grid-template-columns:0.85fr 1.15fr;
  gap:56px;
  align-items:center;
}
.phone-mock{
  width:240px; height:490px;
  background:var(--ink);
  border-radius:36px;
  padding:12px;
  margin:0 auto;
  box-shadow:var(--shadow-m);
  position:relative;
}
.phone-screen{
  background:var(--paper);
  width:100%; height:100%;
  border-radius:26px;
  overflow:hidden;
  padding:20px 16px;
}
.phone-notch{
  position:absolute;
  top:12px; left:50%; transform:translateX(-50%);
  width:70px; height:18px;
  background:var(--ink);
  border-radius:0 0 12px 12px;
}
.phone-header{
  font-family:var(--font-mono);
  font-size:11px;
  color:var(--ink-soft);
  margin-bottom:14px;
}
.phone-card{
  background:var(--white);
  border-radius:12px;
  padding:14px;
  margin-bottom:10px;
  border:1px solid var(--line);
}
.phone-card-title{ font-size:12.5px; font-weight:600; margin-bottom:6px; }
.phone-bar{
  height:6px; border-radius:4px;
  background:var(--paper-2);
  overflow:hidden;
}
.phone-bar span{
  display:block; height:100%;
  background:var(--ochre);
  border-radius:4px;
}
.mobile-copy h2{ font-size:clamp(26px,3.4vw,36px); margin-top:14px; }
.mobile-copy p{ margin-top:16px; color:var(--ink-soft); font-size:16.5px; max-width:440px; }
.mobile-tags{ display:flex; gap:10px; flex-wrap:wrap; margin-top:24px; }
.mobile-tag{
  font-family:var(--font-mono);
  font-size:12.5px;
  padding:7px 13px;
  border-radius:20px;
  background:var(--paper-2);
  border:1px solid var(--line);
  color:var(--ink-soft);
}

@media (max-width:800px){
  .mobile-section .wrap{ grid-template-columns:1fr; }
}

/* ============================================================
   FINAL CTA
   ============================================================ */
.final-cta{
  text-align:center;
  padding:96px 0;
}
.final-cta h2{
  font-size:clamp(28px,4vw,42px);
  max-width:640px;
  margin:14px auto 0;
}
.final-cta p{
  margin:16px auto 0;
  color:var(--ink-soft);
  font-size:17px;
  max-width:460px;
}
.final-actions{
  margin-top:32px;
  display:flex; gap:14px; justify-content:center; flex-wrap:wrap;
}

/* ============================================================
   FOOTER
   ============================================================ */
footer{
  background:var(--ink);
  color:rgba(255,255,255,0.7);
  padding:56px 0 28px;
}
.footer-top{
  display:flex; justify-content:space-between; flex-wrap:wrap; gap:40px;
  padding-bottom:36px;
  border-bottom:1px solid rgba(255,255,255,0.12);
}
.footer-brand .brand{ color:var(--white); }
.footer-brand p{
  margin-top:14px; max-width:280px;
  font-size:14px; color:rgba(255,255,255,0.55);
}
.footer-links{ display:flex; gap:64px; flex-wrap:wrap; }
.footer-col h5{
  font-family:var(--font-mono);
  font-size:12px;
  letter-spacing:0.08em;
  text-transform:uppercase;
  color:rgba(255,255,255,0.45);
  margin-bottom:16px;
}
.footer-col ul{ display:flex; flex-direction:column; gap:11px; }
.footer-col a{
  font-size:14.5px; color:rgba(255,255,255,0.75);
  transition:color 0.2s ease;
}
.footer-col a:hover{ color:var(--ochre); }
.footer-bottom{
  padding-top:26px;
  display:flex; justify-content:space-between; flex-wrap:wrap; gap:12px;
  font-size:13px; color:rgba(255,255,255,0.4);
}

@media (max-width:900px){
  .navbar .nav-links{ display:none; }
  .navbar .nav-actions{ display:none; }
  .burger{ display:block; }
  .mobile-menu{ display:block; }
}

/* ============================================================
   EINGELOGGTE NAVIGATION (Startseite mit aktiver Session)
   ============================================================ */
.app-header-actions{ display:flex; align-items:center; gap:16px; }

.app-avatar-link{ text-decoration:none; line-height:0; }
.app-avatar{
  display:flex;
  align-items:center;
  justify-content:center;
  width:40px;
  height:40px;
  border-radius:50%;
  background:var(--green);
  color:var(--surface);
  font-family:var(--font-display);
  font-size:15px;
  font-weight:700;
}
.app-avatar-img{
  display:block;
  width:40px;
  height:40px;
  border-radius:50%;
  object-fit:cover;
  object-position:center center;
  image-rendering:auto;
  border:1px solid var(--line);
}

.app-hamburger{
  display:flex;
  flex-direction:column;
  justify-content:center;
  gap:5px;
  width:36px;
  height:36px;
  padding:0;
  background:none;
  border:none;
  cursor:pointer;
  flex-shrink:0;
}
.app-hamburger span{
  display:block;
  width:22px;
  height:2px;
  background:var(--ink);
  border-radius:2px;
  transition:transform 0.2s ease, opacity 0.2s ease, top 0.2s ease;
}
.app-hamburger[aria-expanded="true"] span:nth-child(1){ transform:translateY(7px) rotate(45deg); }
.app-hamburger[aria-expanded="true"] span:nth-child(2){ opacity:0; }
.app-hamburger[aria-expanded="true"] span:nth-child(3){ transform:translateY(-7px) rotate(-45deg); }

.app-nav-overlay{
  position:fixed;
  inset:0;
  background:rgba(19,17,15,0.42);
  opacity:0;
  pointer-events:none;
  transition:opacity 0.2s ease;
  z-index:150;
}
.app-nav-overlay.open{ opacity:1; pointer-events:auto; }

.app-nav-drawer{
  position:fixed;
  top:0;
  right:0;
  height:100%;
  width:320px;
  max-width:88vw;
  background:var(--surface);
  border-left:1px solid var(--line);
  transform:translateX(100%);
  transition:transform 0.25s ease;
  z-index:160;
  display:flex;
  flex-direction:column;
}
.app-nav-drawer.open{ transform:translateX(0); }

.app-nav-drawer-head{
  display:flex;
  align-items:center;
  justify-content:space-between;
  padding:20px 22px;
  border-bottom:1px solid var(--line);
}
.app-nav-drawer-title{
  font-family:var(--font-display);
  font-size:13px;
  font-weight:700;
  color:var(--ink-soft);
  text-transform:uppercase;
  letter-spacing:0.05em;
}
.app-nav-close{
  background:none;
  border:none;
  font-size:24px;
  line-height:1;
  color:var(--ink-soft);
  cursor:pointer;
  padding:4px 8px;
}
.app-nav-close:hover{ color:var(--ink); }

.app-nav-drawer-list{
  display:flex;
  flex-direction:column;
  padding:10px 0;
}
.app-nav-drawer-item{
  padding:14px 22px;
  font-size:15px;
  font-weight:600;
  color:var(--ink);
  text-decoration:none;
  border-left:3px solid transparent;
  transition:background 0.15s ease, color 0.15s ease;
}
a.app-nav-drawer-item:hover{
  background:var(--surface-2);
  border-left-color:var(--gold);
}
.app-nav-drawer-item.is-disabled{
  display:flex;
  align-items:center;
  gap:8px;
  color:var(--ink-soft);
  cursor:default;
}
.app-nav-drawer-item.is-disabled em{
  font-style:normal;
  font-size:11.5px;
  font-weight:600;
  color:var(--ink-soft);
  background:var(--surface-2);
  border:1px solid var(--line);
  border-radius:20px;
  padding:2px 9px;
  white-space:nowrap;
}
.app-nav-drawer-item--logout{ color:var(--terra); }
.app-nav-drawer{ width:350px; overflow-y:auto; }
.app-nav-user{ display:flex; align-items:center; gap:13px; text-decoration:none; color:var(--ink); min-width:0; }
.app-nav-avatar{ width:52px; height:52px; border-radius:50%; object-fit:cover; flex-shrink:0;
  border:2px solid #0A66C2; background:#EAF3FC; }
.app-nav-avatar--initial{ display:flex; align-items:center; justify-content:center;
  font-size:22px; font-weight:700; color:#004182; }
.app-nav-user-text{ display:flex; flex-direction:column; min-width:0; }
.app-nav-user-text strong{ font-size:16.5px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
.app-nav-user-text small{ color:var(--ink-soft); font-size:13px; margin-top:2px; }
.app-nav-group{ padding:16px 22px 6px; font-size:12px; font-weight:700; letter-spacing:.06em;
  text-transform:uppercase; color:var(--ink-soft); }
.app-nav-drawer-item{ display:flex; align-items:center; gap:14px; padding:11px 18px; margin:2px 10px;
  border-radius:12px; border-left:none; }
a.app-nav-drawer-item:hover{ background:#EEF4FC; border-left-color:transparent; }
.app-nav-icon{ width:46px; height:46px; border-radius:14px; flex-shrink:0;
  display:flex; align-items:center; justify-content:center; color:#fff;
  box-shadow:0 8px 18px rgba(11,31,58,.22), inset 0 1px 0 rgba(255,255,255,.35); }
.app-nav-icon svg{ width:23px; height:23px; }
.app-nav-drawer{ box-shadow:-24px 0 60px rgba(11,31,58,.25); }
.app-nav-drawer-head{ background:linear-gradient(120deg,#0B1F3A,#0A66C2); border-bottom:none; padding:22px; }
.app-nav-user{ color:#fff; }
.app-nav-user-text small{ color:#B9D6F2; }
.app-nav-avatar{ border-color:rgba(255,255,255,.85); }
.app-nav-close{ color:#fff; background:rgba(255,255,255,.14); border-radius:50%;
  width:36px; height:36px; padding:0; }
.app-nav-drawer-item{ padding:12px 16px; transition:background .15s ease, transform .15s ease; }
a.app-nav-drawer-item:hover{ background:#EEF4FC; transform:translateX(3px); }
html[dir="rtl"] a.app-nav-drawer-item:hover{ transform:translateX(-3px); }
.app-nav-item-text strong{ font-size:16px; }
.app-nav-drawer-item.is-highlight{ background:linear-gradient(120deg,#FEF3C7,#FDE68A);
  box-shadow:0 10px 24px rgba(245,158,11,.28); }
a.app-nav-drawer-item.is-highlight:hover{ background:linear-gradient(120deg,#FDE68A,#FCD34D); }
.app-nav-drawer-item--logout .app-nav-icon{ background:linear-gradient(145deg,#E11D48,#F43F5E); color:#fff; }
.app-nav-item-text{ flex:1; display:flex; flex-direction:column; min-width:0; }
.app-nav-item-text strong{ font-size:15.5px; }
.app-nav-item-text small{ font-size:12.5px; font-weight:400; color:var(--ink-soft); margin-top:1px; }
.app-nav-arrow{ color:#B6C2D4; font-size:20px; font-weight:400; }
.app-nav-drawer-item.is-highlight{ background:#FEF6E0; }
.app-nav-drawer-item.is-highlight .app-nav-icon{ background:#F59E0B; color:#fff; }
a.app-nav-drawer-item.is-highlight:hover{ background:#FDEFC4; }
.app-nav-drawer-item--logout .app-nav-icon{ background:#FDECEA; color:var(--terra); }
html[dir="rtl"] .app-nav-drawer{ right:auto; left:0; border-left:none; border-right:1px solid var(--line);
  transform:translateX(-100%); }
html[dir="rtl"] .app-nav-drawer.open{ transform:translateX(0); }

.app-nav-drawer-sep{
  height:1px;
  background:var(--line);
  margin:6px 22px;
}

.profile-saved-notice{
  max-width:var(--container);
  margin:16px auto 0;
  padding:12px 20px;
  border-radius:var(--radius-s);
  background:var(--green-soft);
  color:var(--green-deep);
  font-size:14px;
  font-weight:600;
  text-align:center;
}
@media (max-width:700px){
  .profile-saved-notice{ margin:12px 16px 0; }
}

@media (max-width:700px){
  section{ padding:64px 0; }
  .bac-section{ padding:38px 22px; }
  .final-cta{ padding:72px 0; }
}
.brand-logo{ width:46px; height:46px; border-radius:13px; object-fit:cover; box-shadow:0 8px 20px rgba(11,31,58,.28); }
</style>
</head>
<body>

<!-- ============================================================
     NAVBAR
     ============================================================ -->
<header class="navbar">
  <div class="wrap">
    <a href="<?= $user ? 'index.php' : '#' ?>" class="brand"><span class="brand-mark" aria-hidden="true"></span>Deutsch Bac</a>

    <?php if ($user === null): ?>
    <nav class="nav-links" aria-label="Navigation principale">
      <a href="#accueil" data-i18n="nav.accueil">Accueil</a>
      <a href="#a-propos" data-i18n="nav.apropos">À propos</a>
      <a href="#fonctionnalites" data-i18n="nav.fonctionnalites">Fonctionnalités</a>
    </nav>

    <div class="nav-actions">
      <div class="lang-switch" role="group" dir="ltr" aria-label="Sprache / اللغة">
        <a class="<?= $currentLang === 'de' ? 'active' : '' ?>" href="?lang=de"<?= $currentLang === 'de' ? ' aria-current="true"' : '' ?>>DE</a>
        <a class="<?= $currentLang === 'ar' ? 'active' : '' ?>" href="?lang=ar"<?= $currentLang === 'ar' ? ' aria-current="true"' : '' ?>>AR</a>
      </div>
      <a href="login.php" class="btn btn-ghost" data-i18n="nav.login">Se connecter</a>
      <a href="registration.php" class="btn btn-primary" data-i18n="nav.signup">Créer un compte</a>
    </div>

    <button class="burger" id="burgerBtn" data-i18n-aria="aria.burger_open" aria-label="Ouvrir le menu" aria-expanded="false" aria-controls="mobileMenu">
      <span></span><span></span><span></span>
    </button>
    <?php else: ?>
    <div class="app-header-actions">
      <div class="lang-switch" role="group" dir="ltr" aria-label="Sprache / اللغة">
        <a class="<?= $currentLang === 'de' ? 'active' : '' ?>" href="?lang=de"<?= $currentLang === 'de' ? ' aria-current="true"' : '' ?>>DE</a>
        <a class="<?= $currentLang === 'ar' ? 'active' : '' ?>" href="?lang=ar"<?= $currentLang === 'ar' ? ' aria-current="true"' : '' ?>>AR</a>
      </div>
      <a href="profile.php" class="app-avatar-link" aria-label="Profil">
        <?php if (!empty($headerAvatarUrl)): ?>
          <img class="app-avatar-img" src="<?= htmlspecialchars($headerAvatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="">
        <?php else: ?>
          <span class="app-avatar"><?= htmlspecialchars(mb_strtoupper(mb_substr((string) ($user['name'] ?? '?'), 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
        <?php endif; ?>
      </a>
      <button
        type="button"
        class="app-hamburger"
        id="appNavToggle"
        aria-label="Menü öffnen"
        aria-expanded="false"
        aria-controls="appNavDrawer"
      >
        <span></span><span></span><span></span>
      </button>
    </div>
    <?php endif; ?>
  </div>
</header>

<?php if ($user === null): ?>
<div class="mobile-menu" id="mobileMenu">
  <div class="wrap">
    <div class="lang-switch" role="group" dir="ltr" aria-label="Sprache / اللغة">
      <a class="<?= $currentLang === 'de' ? 'active' : '' ?>" href="?lang=de"<?= $currentLang === 'de' ? ' aria-current="true"' : '' ?>>DE</a>
      <a class="<?= $currentLang === 'ar' ? 'active' : '' ?>" href="?lang=ar"<?= $currentLang === 'ar' ? ' aria-current="true"' : '' ?>>AR</a>
    </div>
    <a href="#accueil" data-i18n="nav.accueil">Accueil</a>
    <a href="#a-propos" data-i18n="nav.apropos">À propos</a>
    <a href="#fonctionnalites" data-i18n="nav.fonctionnalites">Fonctionnalités</a>
    <a href="#" class="btn btn-ghost" data-i18n="nav.login">Se connecter</a>
    <a href="#" class="btn btn-primary" data-i18n="nav.signup">Créer un compte</a>
  </div>
</div>
<?php else: ?>
<div class="app-nav-overlay" id="appNavOverlay"></div>
<aside class="app-nav-drawer" id="appNavDrawer" aria-hidden="true">
  <div class="app-nav-drawer-head">
    <a class="app-nav-user" href="profile.php">
      <?php if ($headerAvatarUrl): ?>
        <img class="app-nav-avatar" src="<?= htmlspecialchars($headerAvatarUrl, ENT_QUOTES, 'UTF-8') ?>" alt="">
      <?php else: ?>
        <span class="app-nav-avatar app-nav-avatar--initial"><?= htmlspecialchars(mb_strtoupper(mb_substr((string) $user['name'], 0, 1)), ENT_QUOTES, 'UTF-8') ?></span>
      <?php endif; ?>
      <span class="app-nav-user-text">
        <strong><?= htmlspecialchars((string) $user['name'], ENT_QUOTES, 'UTF-8') ?></strong>
        <small>★ <?= (int) $homePoints ?> <?= $istArMenu ? 'نقطة (3AS+2AS)' : 'Punkte gesamt (3AS+2AS)' ?> · <?= $istArMenu ? 'الملف الشخصي' : 'Mein Profil' ?></small>
      </span>
    </a>
    <button type="button" class="app-nav-close" id="appNavClose" aria-label="<?= $istArMenu ? 'إغلاق القائمة' : 'Menü schließen' ?>">&times;</button>
  </div>

  <nav class="app-nav-drawer-list" aria-label="<?= $istArMenu ? 'التنقل الرئيسي' : 'Hauptnavigation' ?>">
    <?php $letzteGruppe = ''; ?>
    <?php foreach ($homeMenuItems as $item): ?>
      <?php if ($item['gruppe'] !== $letzteGruppe): $letzteGruppe = $item['gruppe']; ?>
        <div class="app-nav-group"><?= $item['gruppe'] === 'lernen' ? ($istArMenu ? 'التعلم' : 'Lernen') : ($istArMenu ? 'المزيد' : 'Mehr') ?></div>
      <?php endif; ?>
      <a class="app-nav-drawer-item<?= !empty($item['highlight']) ? ' is-highlight' : '' ?>" href="<?= htmlspecialchars($item['href'], ENT_QUOTES, 'UTF-8') ?>">
        <span class="app-nav-icon" aria-hidden="true" style="background:linear-gradient(145deg,<?= $item['farbe'] ?>)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $menuIcons[$item['icon']] ?? '' ?></svg></span>
        <span class="app-nav-item-text">
          <strong><?= htmlspecialchars($istArMenu ? $item['label_ar'] : $item['label'], ENT_QUOTES, 'UTF-8') ?></strong>
          <small><?= htmlspecialchars($istArMenu ? $item['text_ar'] : $item['text'], ENT_QUOTES, 'UTF-8') ?></small>
        </span>
        <span class="app-nav-arrow" aria-hidden="true"><?= $istArMenu ? '‹' : '›' ?></span>
      </a>
    <?php endforeach; ?>
  </nav>

  <div class="app-nav-drawer-sep"></div>

  <nav class="app-nav-drawer-list" aria-label="<?= $istArMenu ? 'الحساب' : 'Konto' ?>">
    <a class="app-nav-drawer-item" href="profile.php">
      <span class="app-nav-icon" aria-hidden="true" style="background:linear-gradient(145deg,#0A66C2,#378FE9)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $menuIcons['user'] ?></svg></span>
      <span class="app-nav-item-text"><strong><?= $istArMenu ? 'الملف الشخصي' : 'Mein Profil' ?></strong>
      <small><?= $istArMenu ? 'نقاطي وإنجازاتي وبياناتي' : 'Punkte, Erfolge und meine Daten' ?></small></span>
      <span class="app-nav-arrow" aria-hidden="true"><?= $istArMenu ? '‹' : '›' ?></span>
    </a>
    <a class="app-nav-drawer-item app-nav-drawer-item--logout" href="<?= htmlspecialchars($homeLogoutUrl, ENT_QUOTES, 'UTF-8') ?>">
      <span class="app-nav-icon" aria-hidden="true" style="background:linear-gradient(145deg,#E11D48,#F43F5E)"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $menuIcons['logout'] ?></svg></span>
      <span class="app-nav-item-text"><strong><?= $istArMenu ? 'تسجيل الخروج' : 'Abmelden' ?></strong></span>
    </a>
  </nav>
</aside>
<?php endif; ?>

<?php if ($showProfileSavedNotice): ?>
<div class="profile-saved-notice">Profil erfolgreich gespeichert.</div>
<?php endif; ?>

<!-- ============================================================
     HERO
     ============================================================ -->
<section class="hero" id="accueil">
  <div class="hero-bg-shape shape-a" aria-hidden="true"></div>
  <div class="hero-bg-shape shape-b" aria-hidden="true"></div>
  <div class="wrap">
    <div class="hero-copy reveal">
      <span class="eyebrow" data-i18n="hero.eyebrow">Bac 2026 · Langues étrangères · Allemand</span>
      <h1 data-i18n="hero.title">Prépare ton <em>Bac d'allemand</em> avec méthode.</h1>
      <p class="hero-lede" data-i18n="hero.lede">
        Deutsch Bac accompagne les élèves de la filière langues étrangères tout au long de leur préparation :
        cours structurés, vidéos, exercices interactifs et sujets du Bac des années précédentes,
        réunis dans un seul parcours.
      </p>
      <div class="hero-actions">
        <a href="#" class="btn btn-accent btn-lg" data-i18n="hero.cta1">Commencer maintenant</a>
        <a href="#fonctionnalites" class="btn btn-ghost btn-lg" data-i18n="hero.cta2">Découvrir la plateforme</a>
      </div>
      <div class="hero-meta">
        <div><strong data-i18n="hero.meta1_num">100%</strong><span data-i18n="hero.meta1_label">Programme officiel</span></div>
        <div><strong data-i18n="hero.meta2_num">Bac</strong><span data-i18n="hero.meta2_label">Sujets des années précédentes</span></div>
        <div><strong data-i18n="hero.meta3_num"></strong><span data-i18n="hero.meta3_label">Accessible sur mobile</span></div>
      </div>
    </div>

    <div class="hero-visual reveal">
      <div class="stage3d">
        <div class="video3d">
          <video autoplay muted loop playsinline controls preload="auto" poster="assets/video/deutsch-bac-reel-poster.jpg"><source src="assets/video/deutsch-bac-reel-minimal.mp4" type="video/mp4"><source src="deutsch-bac-reel-minimal.mp4" type="video/mp4"></video>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     VORGESCHLAGENE LEKTIONEN (Udemy-Stil: erst Karten, dann Kurs)
     ============================================================ -->
<style>
.vorschlag-grid{ display:grid; grid-template-columns:repeat(auto-fit,minmax(230px,1fr)); gap:16px; margin-top:26px; }
.vorschlag-card{ display:flex; flex-direction:column; background:#fff; border:1px solid #D8D9D2; border-radius:16px; overflow:hidden; text-decoration:none; color:#1B2430; transition:box-shadow .15s ease, transform .15s ease; }
.vorschlag-card:hover{ box-shadow:0 10px 26px rgba(27,36,48,.14); transform:translateY(-3px); }
.vorschlag-cover{ position:relative; height:120px; display:flex; align-items:center; justify-content:center; }
.vorschlag-cover.c1{ background:linear-gradient(135deg,#12315E,#2E5FA3); }
.vorschlag-cover.c2{ background:linear-gradient(135deg,#14532D,#1E7A4F); }
.vorschlag-cover.c3{ background:linear-gradient(135deg,#7A4A10,#C98A1E); }
.vorschlag-cover.c4{ background:linear-gradient(135deg,#3B2A63,#6D5BA6); }
.vorschlag-cover img{ z-index:0; } .vorschlag-kurs, .vorschlag-play{ z-index:1; } .vorschlag-play{ position:relative; width:50px; height:50px; border-radius:50%; background:rgba(255,255,255,.94); color:#1D4ED8; display:flex; align-items:center; justify-content:center; font-size:18px; padding-left:4px; box-shadow:0 4px 12px rgba(0,0,0,.25); }
.vorschlag-kurs{ position:absolute; top:10px; left:10px; background:rgba(27,36,48,.88); color:#fff; font-size:11.5px; font-weight:700; padding:3px 10px; border-radius:999px; }
.vorschlag-body{ padding:14px 16px 16px; display:flex; flex-direction:column; gap:4px; }
.vorschlag-body strong{ font-size:15.5px; line-height:1.35; }
.vorschlag-body span{ font-size:13px; color:#4B5563; }
.vorschlag-gratis{ color:#1E7A4F !important; font-weight:700; }
</style>
<section class="vorschlag" id="vorschlag">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow">Direkt loslernen</span>
      <h2>Starte mit diesen Lektionen – Video 1 ist gratis</h2>
      <p>Tippe auf eine Karte und sieh dir das erste Video an, ganz ohne Kauf. Alle weiteren Videos gibt es im Kurs. <span dir="rtl">اضغط على بطاقة وشاهد الفيديو الأول مجانًا.</span></p>
    </div>
    <div class="vorschlag-grid">
      <a class="vorschlag-card" href="bac-erklaerung.php?thema=deutschland-algerien-heute&amp;lektion=1">
        <span class="vorschlag-cover c1"><img src="assets/lektionen/lektion-1.webp" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"><span class="vorschlag-kurs">3AS · BAC</span><span class="vorschlag-play">&#9654;</span></span>
        <span class="vorschlag-body"><strong>Deutschland, ein geografischer Überblick</strong><span>Lektion 1 · Deutschland und Algerien heute</span><span class="vorschlag-gratis">&#9654; Video 1 gratis ansehen</span></span>
      </a>
      <a class="vorschlag-card" href="bac-erklaerung.php?thema=deutschland-algerien-heute&amp;lektion=2">
        <span class="vorschlag-cover c3"><img src="assets/lektionen/lektion-2.webp" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"><span class="vorschlag-kurs">3AS · BAC</span><span class="vorschlag-play">&#9654;</span></span>
        <span class="vorschlag-body"><strong>Verben mit festen Präpositionen</strong><span>Lektion 2 · Deutschland und Algerien heute</span><span class="vorschlag-gratis">&#9654; Video 1 gratis ansehen</span></span>
      </a>
      <a class="vorschlag-card" href="bac-erklaerung.php?thema=die-deutsche-wirtschaft&amp;lektion=3">
        <span class="vorschlag-cover c2"><img src="assets/lektionen/lektion-3.webp" alt="" loading="lazy" style="position:absolute;inset:0;width:100%;height:100%;object-fit:cover;"><span class="vorschlag-kurs">3AS · BAC</span><span class="vorschlag-play">&#9654;</span></span>
        <span class="vorschlag-body"><strong>Das Passiv</strong><span>Lektion 3 · Die deutsche Wirtschaft</span><span class="vorschlag-gratis">&#9654; Video 1 gratis ansehen</span></span>
      </a>
      <a class="vorschlag-card" href="2as-lektion.php?lektion=1">
        <span class="vorschlag-cover c4"><span class="vorschlag-kurs">2AS · Gymnasium</span><span class="vorschlag-play">&#9654;</span></span>
        <span class="vorschlag-body"><strong>Persönliches Leben – Meine erste Unterrichtsstunde</strong><span>2AS Lektion 1 · Einheit 1: Das Alphabet</span><span class="vorschlag-gratis">&#9654; Video 1 gratis ansehen</span></span>
      </a>
    </div>
    <p style="margin-top:22px; display:flex; gap:10px; flex-wrap:wrap;">
      <a href="bac-erklaerung.php" style="background:#1D4ED8; color:#fff; font-weight:700; padding:11px 20px; border-radius:10px; text-decoration:none;">Alle 3AS-Lektionen (BAC) ansehen</a>
      <a href="2as-lektionen.php" style="background:#fff; color:#1D4ED8; border:1.5px solid #1D4ED8; font-weight:700; padding:11px 20px; border-radius:10px; text-decoration:none;">Alle 2AS-Lektionen ansehen</a>
      <a href="kurse.php" style="background:#fff; color:#1D4ED8; border:1.5px solid #D8D9D2; font-weight:700; padding:11px 20px; border-radius:10px; text-decoration:none;">Kurse / Preise</a>
    </p>
  </div>
</section>

<!-- ============================================================
     FEATURES
     ============================================================ -->
<section class="features" id="fonctionnalites">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow" data-i18n="features.eyebrow">La plateforme</span>
      <h2 data-i18n="features.title">Tout ce dont tu as besoin pour réussir ton Bac</h2>
    </div>

    <div class="feature-grid">
      <div class="feature-card reveal">
        <h3 data-i18n="features.f1.title">Vidéos &amp; cours</h3>
        <p data-i18n="features.f1.desc">Des leçons claires et organisées, alignées sur le programme officiel de la filière langues étrangères.</p>
      </div>
      <div class="feature-card reveal">
        
        <h3 data-i18n="features.f2.title">Exercices interactifs</h3>
        <p data-i18n="features.f2.desc">Des exercices variés pour t'entraîner régulièrement et fixer durablement ce que tu apprends.</p>
      </div>
      <div class="feature-card reveal">
       
        <h3 data-i18n="features.f3.title">Sujets du Bac</h3>
        <p data-i18n="features.f3.desc">Un accès direct aux sujets des sessions précédentes, à traiter dans les conditions de l'examen.</p>
      </div>
      <div class="feature-card reveal">
        
        <h3 data-i18n="features.f4.title">Exercices recommandés</h3>
        <p data-i18n="features.f4.desc">Des suggestions ciblées pour continuer à progresser là où tu en as le plus besoin.</p>
      </div>
      <div class="feature-card reveal">
    
        <h3 data-i18n="features.f5.title">Suivi de progression</h3>
        <p data-i18n="features.f5.desc">Une vue claire de ton avancement, pour repérer tes points forts et ce qui reste à travailler.</p>
      </div>
      <div class="feature-card reveal">
        
        <h3 data-i18n="features.f6.title">Motivation</h3>
        <p data-i18n="features.f6.desc">Un parcours pensé pour t'aider à garder le rythme jusqu'au jour de l'examen.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     STEPS
     ============================================================ -->
<section class="steps">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow" data-i18n="steps.eyebrow">Le parcours</span>
      <h2 data-i18n="steps.title">Comment fonctionne la plateforme ?</h2>
    </div>

    <div class="steps-track">
      <div class="step-item reveal">
        <div class="step-num">01</div>
        <h3 data-i18n="steps.s1.title">Crée ton compte</h3>
        <p data-i18n="steps.s1.desc">Un profil personnel pour retrouver tes cours et ton avancement à chaque connexion.</p>
      </div>
      <div class="step-item reveal">
        <div class="step-num">02</div>
        <h3 data-i18n="steps.s2.title">Apprends</h3>
        <p data-i18n="steps.s2.desc">Suis les cours et vidéos du programme, dans l'ordre qui te convient.</p>
      </div>
      <div class="step-item reveal">
        <div class="step-num">03</div>
        <h3 data-i18n="steps.s3.title">Entraîne-toi</h3>
        <p data-i18n="steps.s3.desc">Résous des exercices pour vérifier et renforcer ta compréhension.</p>
      </div>
      <div class="step-item reveal">
        <div class="step-num">04</div>
        <h3 data-i18n="steps.s4.title">Prépare ton Bac</h3>
        <p data-i18n="steps.s4.desc">Travaille sur les sujets du Bac et suis ta progression jusqu'à l'examen.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     BAC-FOCUSED SECTION
     ============================================================ -->
<section id="a-propos">
  <div class="wrap">
    <div class="bac-section reveal">
      <div class="bac-grid">
        <div>
          <span class="eyebrow" data-i18n="bac.eyebrow">Notre approche</span>
          <h2 data-i18n="bac.title">Une préparation pensée pour le Bac</h2>
          <p data-i18n="bac.text">
            Deutsch Bac n'est pas un parcours général d'apprentissage de l'allemand.
            Chaque cours et chaque exercice est construit autour du programme officiel
            de la filière langues étrangères, avec un seul objectif : t'amener prêt
            le jour de l'examen.
          </p>
        </div>
        <div class="bac-flow">
          <div class="flow-step"><span class="fs-dot"></span><span data-i18n="bac.flow1">Cours</span></div>
          <div class="flow-arrow">↓</div>
          <div class="flow-step"><span class="fs-dot"></span><span data-i18n="bac.flow2">Exercices</span></div>
          <div class="flow-arrow">↓</div>
          <div class="flow-step"><span class="fs-dot"></span><span data-i18n="bac.flow3">Entraînement</span></div>
          <div class="flow-arrow">↓</div>
          <div class="flow-step"><span class="fs-dot"></span><span data-i18n="bac.flow4">Bac</span></div>
        </div>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     MOTIVATION
     ============================================================ -->
<section class="motivation">
  <div class="wrap">
    <div class="section-head reveal">
      <span class="eyebrow" data-i18n="motivation.eyebrow">Progression</span>
      <h2 data-i18n="motivation.title">Apprends. Entraîne-toi. Progresse.</h2>
      <p data-i18n="motivation.sub">Un parcours structuré, pas un apprentissage au hasard.</p>
    </div>

    <div class="motiv-grid">
      <div class="motiv-card reveal">
        
        <h4 data-i18n="motivation.m1.title">XP</h4>
        <p data-i18n="motivation.m1.desc">Une progression mesurable à chaque leçon terminée.</p>
      </div>
      <div class="motiv-card reveal">
        <h4 data-i18n="motivation.m2.title">Streak</h4>
        <p data-i18n="motivation.m2.desc">Garde le rythme jour après jour.</p>
      </div>
      <div class="motiv-card reveal">
        <h4 data-i18n="motivation.m3.title">Objectifs</h4>
        <p data-i18n="motivation.m3.desc">Des étapes claires vers le jour du Bac.</p>
      </div>
      <div class="motiv-card reveal">
         <h4 data-i18n="motivation.m4.title">Progression</h4>
        <p data-i18n="motivation.m4.desc">Visualise ce que tu as acquis et ce qu'il reste à travailler.</p>
      </div>
    </div>
  </div>
</section>

<!-- ============================================================
     MOBILE SHOWCASE
     ============================================================ 
<section class="mobile-section">
  <div class="wrap">
    <div class="reveal">
      <div class="phone-mock">
        <div class="phone-notch" aria-hidden="true"></div>
        <div class="phone-screen">
          <div class="phone-header" data-i18n="mobile.phone_header">Aujourd'hui</div>
          <div class="phone-card">
            <div class="phone-card-title" data-i18n="mobile.phone_c1">Grammaire — Verbes modaux</div>
            <div class="phone-bar"><span style="width:80%"></span></div>
          </div>
          <div class="phone-card">
            <div class="phone-card-title" data-i18n="mobile.phone_c2">Compréhension orale</div>
            <div class="phone-bar"><span style="width:45%"></span></div>
          </div>
          <div class="phone-card">
            <div class="phone-card-title" data-i18n="mobile.phone_c3">Sujet Bac — Session 2022</div>
            <div class="phone-bar"><span style="width:10%"></span></div>
          </div>
        </div>
      </div>
    </div>

    <div class="mobile-copy reveal">
      <span class="eyebrow" data-i18n="mobile.eyebrow">Toujours avec toi</span>
      <h2 data-i18n="mobile.title">Ton apprentissage, partout avec toi.</h2>
      <p data-i18n="mobile.text">Pensée dès le départ pour le mobile, la plateforme te suit où que tu sois — au lycée, à la maison, ou en révision de dernière minute.</p>
      <div class="mobile-tags">
        <span class="mobile-tag" data-i18n="mobile.tag1">Interface mobile-first</span>
        <span class="mobile-tag" data-i18n="mobile.tag2">Bientôt en application</span>
        <span class="mobile-tag" data-i18n="mobile.tag3">Sans installation</span>
      </div>
    </div>
  </div>
</section>
-->

<!-- ============================================================
     FINAL CTA
     ============================================================ -->
<section class="final-cta">
  <div class="wrap reveal">
    <span class="eyebrow" style="justify-content:center;" data-i18n="cta.eyebrow">Prêt à commencer ?</span>
    <h2 data-i18n="cta.title">Prêt à commencer ta préparation ?</h2>
    <p data-i18n="cta.text">Rejoins une préparation structurée pour le Bac d'allemand, du premier cours jusqu'au jour de l'examen.</p>
    <div class="final-actions">
      <a href="#" class="btn btn-accent btn-lg" data-i18n="cta.btn1">Créer mon compte</a>
      <a href="#" class="btn btn-ghost btn-lg" data-i18n="cta.btn2">Se connecter</a>
    </div>
  </div>
</section>

<!-- ============================================================
     FOOTER
     ============================================================ -->
<footer>
  <div class="wrap">
    <div class="footer-top">
      <div class="footer-brand">
        <a href="#" class="brand"><span class="brand-mark" aria-hidden="true"></span>Deutsch Bac</a>
        <p data-i18n="footer.desc">La plateforme de préparation au Bac algérien pour la filière langues étrangères — allemand.</p>
      </div>

      <div class="footer-links">
        <div class="footer-col">
          <h5 data-i18n="footer.nav_heading">Navigation</h5>
          <ul>
            <li><a href="#accueil" data-i18n="nav.accueil">Accueil</a></li>
            <li><a href="#a-propos" data-i18n="nav.apropos">À propos</a></li>
            <li><a href="#" data-i18n="footer.contact">Contact</a></li>
          </ul>
        </div>
        <div class="footer-col">
          <h5 data-i18n="footer.legal_heading">Légal</h5>
          <ul>
            <li><a href="#" data-i18n="footer.privacy">Politique de confidentialité</a></li>
            <li><a href="#" data-i18n="footer.terms">Conditions d'utilisation</a></li>
          </ul>
        </div>
      </div>
    </div>

    <div class="footer-bottom">
      <span data-i18n="footer.copyright">© 2026 Deutsch Bac. Tous droits réservés.</span>
      <span data-i18n="footer.tagline">Fait pour les élèves de la filière langues étrangères.</span>
    </div>
  </div>
</footer>

<script>
/* ============================================================
   TRANSLATIONS
   ============================================================ */
const translations = {
  fr: {
    nav:{ accueil:"Accueil", apropos:"À propos", fonctionnalites:"Fonctionnalités", login:"Se connecter", signup:"Créer un compte" },
    hero:{
      eyebrow:"Bac 2027 · Langues étrangères · Allemand",
      title:"Prépare ton <em>Bac d'allemand</em> avec méthode.",
      lede:"Deutsch Bac accompagne les élèves de la filière langues étrangères tout au long de leur préparation : cours structurés, vidéos, exercices interactifs et sujets du Bac des années précédentes, réunis dans un seul parcours.",
      cta1:"Commencer maintenant", cta2:"Découvrir la plateforme",
      meta1_num:"100%", meta1_label:"Programme officiel",
      meta2_num:"Bac", meta2_label:"Sujets des années précédentes",
      meta3_num:"", meta3_label:"Accessible sur mobile",
      card:{ tag:"Mon parcours",
        course1_title:"Grammaire — Präteritum", course1_sub:"Cours + exercices", status1:"Terminé",
        course2_title:"Compréhension écrite", course2_sub:"Texte + questions", status2:"En cours",
        course3_title:"Sujet Bac 2023", course3_sub:"Entraînement chronométré", status3:"À faire" }
    },
    features:{
      eyebrow:"La plateforme", title:"Tout ce dont tu as besoin pour réussir ton Bac",
      f1:{title:"Vidéos & cours", desc:"Des leçons claires et organisées, alignées sur le programme officiel de la filière langues étrangères."},
      f2:{title:"Exercices interactifs", desc:"Des exercices variés pour t'entraîner régulièrement et fixer durablement ce que tu apprends."},
      f3:{title:"Sujets du Bac", desc:"Un accès direct aux sujets des sessions précédentes, à traiter dans les conditions de l'examen."},
      f4:{title:"Exercices recommandés", desc:"Des suggestions ciblées pour continuer à progresser là où tu en as le plus besoin."},
      f5:{title:"Suivi de progression", desc:"Une vue claire de ton avancement, pour repérer tes points forts et ce qui reste à travailler."},
      f6:{title:"Motivation", desc:"Un parcours pensé pour t'aider à garder le rythme jusqu'au jour de l'examen."}
    },
    steps:{
      eyebrow:"Le parcours", title:"Comment fonctionne la plateforme ?",
      s1:{title:"Crée ton compte", desc:"Un profil personnel pour retrouver tes cours et ton avancement à chaque connexion."},
      s2:{title:"Apprends", desc:"Suis les cours et vidéos du programme, dans l'ordre qui te convient."},
      s3:{title:"Entraîne-toi", desc:"Résous des exercices pour vérifier et renforcer ta compréhension."},
      s4:{title:"Prépare ton Bac", desc:"Travaille sur les sujets du Bac et suis ta progression jusqu'à l'examen."}
    },
    bac:{
      eyebrow:"Notre approche", title:"Une préparation pensée pour le Bac",
      text:"Deutsch Bac n'est pas un parcours général d'apprentissage de l'allemand. Chaque cours et chaque exercice est construit autour du programme officiel de la filière langues étrangères, avec un seul objectif : t'amener prêt le jour de l'examen.",
      flow1:"Cours", flow2:"Exercices", flow3:"Entraînement", flow4:"Bac"
    },
    motivation:{
      eyebrow:"Progression", title:"Apprends. Entraîne-toi. Progresse.", sub:"Un parcours structuré, pas un apprentissage au hasard.",
      m1:{title:"XP", desc:"Une progression mesurable à chaque leçon terminée."},
      m2:{title:"Streak", desc:"Garde le rythme jour après jour."},
      m3:{title:"Objectifs", desc:"Des étapes claires vers le jour du Bac."},
      m4:{title:"Progression", desc:"Visualise ce que tu as acquis et ce qu'il reste à travailler."}
    },
    
    cta:{
      eyebrow:"Prêt à commencer ?", title:"Prêt à commencer ta préparation ?",
      text:"Rejoins une préparation structurée pour le Bac d'allemand, du premier cours jusqu'au jour de l'examen.",
      btn1:"Créer mon compte", btn2:"Se connecter"
    },
    footer:{
      desc:"La plateforme de préparation au Bac algérien pour la filière langues étrangères — allemand.",
      nav_heading:"Navigation", legal_heading:"Légal", contact:"Contact",
      privacy:"Politique de confidentialité", terms:"Conditions d'utilisation",
      copyright:"© 2026 Deutsch Bac. Tous droits réservés.", tagline:"Fait pour les élèves de la filière langues étrangères."
    },
    aria:{ burger_open:"Ouvrir le menu", burger_close:"Fermer le menu", lang:"Langue" }
  },

  en: {
    nav:{ accueil:"Home", apropos:"About", fonctionnalites:"Features", login:"Log in", signup:"Create account" },
    hero:{
      eyebrow:"Bac 2026 · Foreign Languages · German",
      title:"Prepare for your <em>German Bac</em> with a method.",
      lede:"Deutsch Bac supports foreign-language-track students throughout their exam preparation: structured lessons, videos, interactive exercises, and past Bac exam papers, all in one learning path.",
      cta1:"Get started", cta2:"Explore the platform",
      meta1_num:"100%", meta1_label:"Official curriculum",
      meta2_num:"Bac", meta2_label:"Past exam papers",
      meta3_num:"", meta3_label:"Available on mobile",
      card:{ tag:"My progress",
        course1_title:"Grammar — Präteritum", course1_sub:"Lesson + exercises", status1:"Done",
        course2_title:"Reading comprehension", course2_sub:"Text + questions", status2:"In progress",
        course3_title:"2023 Bac paper", course3_sub:"Timed practice", status3:"To do" }
    },
    features:{
      eyebrow:"The platform", title:"Everything you need to pass your Bac",
      f1:{title:"Videos & lessons", desc:"Clear, organised lessons aligned with the official foreign-language-track curriculum."},
      f2:{title:"Interactive exercises", desc:"A variety of exercises to practise regularly and make what you learn stick."},
      f3:{title:"Bac exam papers", desc:"Direct access to past exam papers, to work through under real exam conditions."},
      f4:{title:"Recommended exercises", desc:"Targeted suggestions to keep improving exactly where you need it most."},
      f5:{title:"Progress tracking", desc:"A clear view of your progress, to spot your strengths and what still needs work."},
      f6:{title:"Motivation", desc:"A learning path designed to help you keep up the pace until exam day."}
    },
    steps:{
      eyebrow:"The path", title:"How the platform works",
      s1:{title:"Create your account", desc:"A personal profile to pick up your lessons and progress every time you log in."},
      s2:{title:"Learn", desc:"Follow the curriculum's lessons and videos, at your own pace."},
      s3:{title:"Practise", desc:"Work through exercises to check and strengthen your understanding."},
      s4:{title:"Prepare for your Bac", desc:"Train on past Bac exam papers and track your progress up to the exam."}
    },
    bac:{
      eyebrow:"Our approach", title:"Preparation built for the Bac",
      text:"Deutsch Bac isn't a general German-learning course. Every lesson and exercise is built around the official foreign-language-track curriculum, with a single goal: getting you ready for exam day.",
      flow1:"Lessons", flow2:"Exercises", flow3:"Practice", flow4:"Bac"
    },
    motivation:{
      eyebrow:"Progress", title:"Learn. Practise. Progress.", sub:"A structured path, not random learning.",
      m1:{title:"XP", desc:"Measurable progress with every lesson you complete."},
      m2:{title:"Streak", desc:"Keep up the pace, day after day."},
      m3:{title:"Goals", desc:"Clear milestones on the way to Bac day."},
      m4:{title:"Progress", desc:"See what you've mastered and what still needs work."}
    },
    
    cta:{
      eyebrow:"Ready to start?", title:"Ready to start your preparation?",
      text:"Join a structured German Bac preparation, from your first lesson to exam day.",
      btn1:"Create my account", btn2:"Log in"
    },
    footer:{
      desc:"The preparation platform for the Algerian Bac, foreign-language track — German.",
      nav_heading:"Navigation", legal_heading:"Legal", contact:"Contact",
      privacy:"Privacy policy", terms:"Terms of use",
      copyright:"© 2026 Deutsch Bac. All rights reserved.", tagline:"Built for foreign-language-track students."
    },
    aria:{ burger_open:"Open menu", burger_close:"Close menu", lang:"Language" }
  },

  de: {
    nav:{ accueil:"Startseite", apropos:"Über uns", fonctionnalites:"Funktionen", login:"Anmelden", signup:"Konto erstellen" },
    hero:{
      eyebrow:"Bac 2027 · Fremdsprachenzweig · Deutsch",
      title:"Bereite dein <em>Deutsch-Bac</em> mit Methode vor.  ",
      lede:"Deutsch Bac begleitet Schülerinnen und Schüler des Fremdsprachenzweigs während ihrer gesamten Prüfungsvorbereitung: strukturierte Lektionen, Videos, interaktive Übungen und Prüfungsaufgaben früherer Jahrgänge — alles in einem einzigen Lernpfad.",
      cta1:"Jetzt starten", cta2:"Plattform entdecken",
    "meta1_num":"100%", meta1_label:"Offizieller Lehrplan",
    "meta2_num":"Bac", meta2_label:"Frühere Prüfungen",
    "meta3_num":"", meta3_label:"Auf Mobilgeräten verfügbar",
      card:{ tag:"Mein Lernpfad",
        course1_title:"Grammatik — Präteritum", course1_sub:"Lektion + Übungen", status1:"Abgeschlossen",
        course2_title:"Leseverständnis", course2_sub:"Text + Fragen", status2:"In Bearbeitung",
        course3_title:"Bac-Prüfung 2023", course3_sub:"Zeitlich begrenztes Training", status3:"Offen" }
    },

    features:{
      eyebrow:"Die Plattform", title:"Alles, was du für dein Bac brauchst",
      f1:{title:"Videos & Lektionen", desc:"Klare, gut strukturierte Lektionen, die genau auf den offiziellen Lehrplan des Fremdsprachenzweigs abgestimmt sind."},
      f2:{title:"Interaktive Übungen", desc:"Vielfältige Übungen, um regelmäßig zu trainieren und das Gelernte dauerhaft zu festigen."},
      f3:{title:"Bac-Prüfungsaufgaben", desc:"Direkter Zugriff auf Aufgaben früherer Prüfungssitzungen — zum Üben unter realen Prüfungsbedingungen."},
      f4:{title:"Empfohlene Übungen", desc:"Gezielte Vorschläge, um genau dort weiterzukommen, wo du es am meisten brauchst."},
      f5:{title:"Fortschrittsübersicht", desc:"Ein klarer Überblick über deinen Lernstand — erkenne deine Stärken und woran du noch arbeiten solltest."},
      f6:{title:"Motivation", desc:"Ein Lernpfad, der dir hilft, bis zum Prüfungstag am Ball zu bleiben."}
    },
    steps:{
      eyebrow:"Der Lernpfad", title:"Wie funktioniert die Plattform?",
      s1:{title:"Konto erstellen", desc:"Ein persönliches Profil, mit dem du bei jeder Anmeldung deine Lektionen und deinen Fortschritt wiederfindest."},
      s2:{title:"Lernen", desc:"Folge den Lektionen und Videos des Lehrplans — in deinem eigenen Tempo."},
      s3:{title:"Üben", desc:"Löse Übungen, um dein Verständnis zu überprüfen und zu festigen."},
      s4:{title:"Dein Bac vorbereiten", desc:"Trainiere mit Bac-Prüfungsaufgaben und verfolge deinen Fortschritt bis zur Prüfung."}
    },
    bac:{
      eyebrow:"Unser Ansatz", title:"Eine Vorbereitung, die für das Bac gemacht ist",
      text:"Deutsch Bac ist kein allgemeiner Deutschkurs. Jede Lektion und jede Übung ist rund um den offiziellen Lehrplan des Fremdsprachenzweigs aufgebaut — mit einem einzigen Ziel: dich bis zum Prüfungstag bereit zu machen.",
      flow1:"Lektionen", flow2:"Übungen", flow3:"Training", flow4:"Bac"
    },
    motivation:{
      eyebrow:"Fortschritt", title:"Lernen. Üben. Fortschreiten.", sub:"Ein strukturierter Lernpfad statt Lernen auf gut Glück.",
      m1:{title:"XP", desc:"Messbarer Fortschritt bei jeder abgeschlossenen Lektion."},
      m2:{title:"Streak", desc:"Bleib Tag für Tag am Ball."},
      m3:{title:"Ziele", desc:"Klare Etappen auf dem Weg zum Prüfungstag."},
      m4:{title:"Fortschritt", desc:"Sieh, was du schon beherrschst und woran noch zu arbeiten ist."}
    },
   
    cta:{
      eyebrow:"Bereit anzufangen?", title:"Bereit, mit deiner Vorbereitung zu beginnen?",
      text:"Starte eine strukturierte Vorbereitung für dein Deutsch-Bac — von der ersten Lektion bis zum Prüfungstag.",
      btn1:"Konto erstellen", btn2:"Anmelden"
    },
    footer:{
      desc:"Die Vorbereitungsplattform für das algerische Bac, Fremdsprachenzweig — Deutsch.",
      nav_heading:"Navigation", legal_heading:"Rechtliches", contact:"Kontakt",
      privacy:"Datenschutzerklärung", terms:"Nutzungsbedingungen",
      copyright:"© 2027 Deutsch Bac. Alle Rechte vorbehalten.", tagline:"Gemacht für Schülerinnen und Schüler des Fremdsprachenzweigs."
    },
    aria:{ burger_open:"Menü öffnen", burger_close:"Menü schließen", lang:"Sprache" }
  },

  ar: {
    nav:{ accueil:"الرئيسية", apropos:"من نحن", fonctionnalites:"المميزات", login:"تسجيل الدخول", signup:"إنشاء حساب" },
    hero:{
      eyebrow:"بكالوريا 2027 · لغات أجنبية · الألمانية",
      title:"حضّر <em>بكالوريا اللغة الألمانية</em> بمنهجية.",
      lede:"منصة Deutsch Bac ترافق تلاميذ شعبة اللغات الأجنبية طوال مسار تحضيرهم للامتحان: دروس منظمة، فيديوهات، تمارين تفاعلية، ومواضيع البكالوريا للسنوات السابقة، كلها في مسار تعليمي واحد.",
      cta1:"ابدأ الآن", cta2:"اكتشف المنصة",
      meta1_num:"100%", meta1_label:"البرنامج الرسمي",
      meta2_num:"البكالوريا", meta2_label:"مواضيع السنوات السابقة",
      meta3_num:"", meta3_label:"متاحة على الهاتف",
      card:{ tag:"مساري",
        course1_title:"القواعد — الماضي البسيط (Präteritum)", course1_sub:"درس + تمارين", status1:"مكتمل",
        course2_title:"فهم المكتوب", course2_sub:"نص + أسئلة", status2:"قيد الإنجاز",
        course3_title:"موضوع بكالوريا 2023", course3_sub:"تدريب محدد بالوقت", status3:"لم يُنجز بعد" }
    },
    features:{
      eyebrow:"المنصة", title:"كل ما تحتاجه للنجاح في البكالوريا",
      f1:{title:"فيديوهات ودروس", desc:"دروس واضحة ومنظمة، متوافقة مع البرنامج الرسمي لشعبة اللغات الأجنبية."},
      f2:{title:"تمارين تفاعلية", desc:"تمارين متنوعة للتدرب بانتظام وتثبيت ما تتعلمه."},
      f3:{title:"مواضيع البكالوريا", desc:"وصول مباشر إلى مواضيع الدورات السابقة، للتدرب عليها في ظروف مشابهة للامتحان."},
      f4:{title:"تمارين مقترحة", desc:"اقتراحات موجهة لمواصلة التقدم في النقاط التي تحتاج إليها أكثر."},
      f5:{title:"متابعة التقدم", desc:"رؤية واضحة لتقدمك، لتحديد نقاط قوتك وما يحتاج إلى مزيد من العمل."},
      f6:{title:"التحفيز", desc:"مسار تعليمي مصمم لمساعدتك على الاستمرار بنفس الوتيرة حتى يوم الامتحان."}
    },
    steps:{
      eyebrow:"المسار", title:"كيف تعمل المنصة؟",
      s1:{title:"أنشئ حسابك", desc:"ملف شخصي يتيح لك استرجاع دروسك وتقدمك في كل مرة تسجّل فيها الدخول."},
      s2:{title:"تعلّم", desc:"تابع دروس وفيديوهات البرنامج، بالوتيرة التي تناسبك."},
      s3:{title:"تدرّب", desc:"حل التمارين للتحقق من فهمك وتعزيزه."},
      s4:{title:"حضّر بكالوريتك", desc:"تدرّب على مواضيع البكالوريا وتابع تقدمك حتى يوم الامتحان."}
    },
    bac:{
      eyebrow:"منهجيتنا", title:"تحضير مصمم خصيصًا للبكالوريا",
      text:"منصة Deutsch Bac ليست مسارًا عامًا لتعلم اللغة الألمانية. كل درس وكل تمرين مبني حول البرنامج الرسمي لشعبة اللغات الأجنبية، بهدف واحد: أن تكون جاهزًا يوم الامتحان.",
      flow1:"الدروس", flow2:"التمارين", flow3:"التدريب", flow4:"البكالوريا"
    },
    motivation:{
      eyebrow:"التقدم", title:"تعلّم. تدرّب. تقدّم.", sub:"مسار منظم، وليس تعلمًا عشوائيًا.",
      m1:{title:"نقاط الخبرة", desc:"تقدم قابل للقياس مع كل درس تُنهيه."},
      m2:{title:"سلسلة المواظبة", desc:"حافظ على وتيرتك يومًا بعد يوم."},
      m3:{title:"الأهداف", desc:"مراحل واضحة في طريقك نحو يوم البكالوريا."},
      m4:{title:"التقدم", desc:"تابع ما اكتسبته وما يحتاج إلى مزيد من العمل."}
    },
    
    cta:{
      eyebrow:"مستعد للبدء؟", title:"مستعد لبدء تحضيرك؟",
      text:"انضم إلى تحضير منظم لبكالوريا اللغة الألمانية، من أول درس إلى يوم الامتحان.",
      btn1:"إنشاء حسابي", btn2:"تسجيل الدخول"
    },
    footer:{
      desc:"منصة التحضير لبكالوريا الجزائر، شعبة اللغات الأجنبية — الألمانية.",
      nav_heading:"التصفح", legal_heading:"قانوني", contact:"اتصل بنا",
      privacy:"سياسة الخصوصية", terms:"شروط الاستخدام",
      copyright:"© 2027 Deutsch Bac. جميع الحقوق محفوظة.", tagline:"صُممت لتلاميذ شعبة اللغات الأجنبية."
    },
    aria:{ burger_open:"فتح القائمة", burger_close:"إغلاق القائمة", lang:"اللغة" }
  }
};

function getTranslation(lang, keyPath){
  let obj = translations[lang];
  for (const part of keyPath.split('.')){
    if (obj == null) return undefined;
    obj = obj[part];
  }
  return obj;
}

function setLanguage(lang){
  if (!translations[lang]) lang = 'fr';

  document.documentElement.lang = lang;
  document.documentElement.dir = (lang === 'ar') ? 'rtl' : 'ltr';

  document.querySelectorAll('[data-i18n]').forEach(el => {
    const val = getTranslation(lang, el.getAttribute('data-i18n'));
    if (val !== undefined) el.innerHTML = val;
  });

  document.querySelectorAll('[data-i18n-aria]').forEach(el => {
    const val = getTranslation(lang, el.getAttribute('data-i18n-aria'));
    if (val !== undefined) el.setAttribute('aria-label', val);
  });

  document.querySelectorAll('[data-lang]').forEach(btn => {
    btn.classList.toggle('active', btn.getAttribute('data-lang') === lang);
  });

  /* burgerBtn/mobileMenu existieren nur im Gast-Header (nicht eingeloggt) -
     daher hier absichern, damit setLanguage() im eingeloggten Zustand nicht bricht. */
  if (burgerBtn && mobileMenu) {
    burgerBtn.setAttribute(
      'data-i18n-aria',
      mobileMenu.classList.contains('open') ? 'aria.burger_close' : 'aria.burger_open'
    );
  }
}

document.querySelectorAll('[data-lang]').forEach(btn => {
  btn.addEventListener('click', () => setLanguage(btn.getAttribute('data-lang')));
});

/* Mobile menu toggle (nur im Gast-Header vorhanden) */
const burgerBtn = document.getElementById('burgerBtn');
const mobileMenu = document.getElementById('mobileMenu');
if (burgerBtn && mobileMenu) {
  burgerBtn.addEventListener('click', () => {
    const isOpen = mobileMenu.classList.toggle('open');
    burgerBtn.classList.toggle('open');
    burgerBtn.setAttribute('aria-expanded', isOpen ? 'true' : 'false');
  });
  mobileMenu.querySelectorAll('a').forEach(link => {
    link.addEventListener('click', () => {
      mobileMenu.classList.remove('open');
      burgerBtn.classList.remove('open');
      burgerBtn.setAttribute('aria-expanded', 'false');
    });
  });
}

/* Eingeloggte Navigation: Drawer-Menü (nur vorhanden, wenn Benutzer eingeloggt ist) */
const appNavToggle  = document.getElementById('appNavToggle');
const appNavDrawer  = document.getElementById('appNavDrawer');
const appNavOverlay = document.getElementById('appNavOverlay');
const appNavClose   = document.getElementById('appNavClose');

if (appNavToggle && appNavDrawer && appNavOverlay) {
  const openAppDrawer = () => {
    appNavDrawer.classList.add('open');
    appNavOverlay.classList.add('open');
    appNavToggle.setAttribute('aria-expanded', 'true');
    appNavDrawer.setAttribute('aria-hidden', 'false');
  };
  const closeAppDrawer = () => {
    appNavDrawer.classList.remove('open');
    appNavOverlay.classList.remove('open');
    appNavToggle.setAttribute('aria-expanded', 'false');
    appNavDrawer.setAttribute('aria-hidden', 'true');
  };

  appNavToggle.addEventListener('click', () => {
    if (appNavDrawer.classList.contains('open')) {
      closeAppDrawer();
    } else {
      openAppDrawer();
    }
  });

  if (appNavClose) {
    appNavClose.addEventListener('click', closeAppDrawer);
  }

  /* Klick außerhalb (Overlay) schließt das Menü */
  appNavOverlay.addEventListener('click', closeAppDrawer);

  /* Escape schließt das Menü */
  document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape' && appNavDrawer.classList.contains('open')) {
      closeAppDrawer();
    }
  });
}

/* Scroll reveal */
const revealEls = document.querySelectorAll('.reveal');
const io = new IntersectionObserver((entries) => {
  entries.forEach(entry => {
    if (entry.isIntersecting) {
      entry.target.classList.add('is-visible');
      io.unobserve(entry.target);
    }
  });
}, { threshold: 0.15, rootMargin: '0px 0px -60px 0px' });
revealEls.forEach(el => io.observe(el));

/* Initial language: Session-Sprache (Sprachumschalter) hat Vorrang,
   wenn der Besucher aktiv gewaehlt hat; ohne Auswahl wie bisher
   Browser-Sprache, sonst Franzoesisch. */
const supported = ['fr','en','de','ar'];
const sessionLang = "<?= htmlspecialchars($explicitLang, ENT_QUOTES, 'UTF-8') ?>";
const browserLang = (navigator.language || 'fr').slice(0,2).toLowerCase();
setLanguage(
  supported.includes(sessionLang)
    ? sessionLang
    : (supported.includes(browserLang) ? browserLang : 'fr')
);
</script>

<!-- 3D-DESIGN: Anfang -->
<style>
:root{ --prussian:#12315E; --ochre:#D9A441; --ochre-2:#C98A1E; --brick:#C2410C; }
.hero{ background:radial-gradient(900px 600px at 80% 20%,#DCE7FA,transparent 70%),linear-gradient(180deg,#F5F7FB,#fff); }
.hero-visual{ perspective:1100px; }
.stage3d{ position:relative; padding:130px 20px 90px; transform-style:preserve-3d; transform:rotateY(var(--ry,-10deg)) rotateX(var(--rx,5deg)); transition:transform .25s ease-out; }
html[dir="rtl"] .stage3d{ --ry:10deg; }
.stage3d .bh-card{ position:relative; transform:translateZ(60px); box-shadow:0 40px 70px -25px rgba(8,41,26,.45); }
.p3d{ position:absolute; width:58%; aspect-ratio:4/3; border:6px solid #fff; border-radius:16px; overflow:hidden; background:linear-gradient(135deg,#1D4ED8,#3B82F6); box-shadow:0 30px 50px -20px rgba(8,41,26,.5); }
.p3d img{ width:100%; height:100%; object-fit:cover; }
.p3d.p1{ top:0; left:-4%; transform:translateZ(-60px) rotate(-7deg); }
.p3d.p2{ top:10px; right:-4%; transform:translateZ(-20px) rotate(6deg); }
.p3d.p3{ bottom:0; right:6%; transform:translateZ(110px) rotate(-4deg); width:44%; }
.feature-card,.motiv-card,.step-item,.vorschlag-card{ transform-style:preserve-3d; }
.feature-card,.motiv-card{ background:#fff; border:1px solid var(--line); border-top:5px solid var(--green); border-radius:var(--radius); padding:26px; box-shadow:0 8px 0 -2px #DCE7FA, var(--shadow); }
.feature-card:nth-child(3n+2){ border-top-color:var(--gold); }
.feature-card:nth-child(3n){ border-top-color:var(--terra); }
.features{ background:#F5F7FB; }
.vorschlag-cover{ height:160px !important; }
@media (max-width:600px){ .stage3d{ padding:100px 6px 70px; --ry:0deg; --rx:0deg; } .p3d.p1{ left:0; } .p3d.p2{ right:0; } }
</style>
<script>
(function(){
  if (!matchMedia('(hover:hover) and (prefers-reduced-motion:no-preference)').matches) return;
  const hero=document.querySelector('.hero'), stage=document.querySelector('.stage3d');
  if (hero && stage) {
    hero.addEventListener('pointermove', e => {
      const r=hero.getBoundingClientRect();
      stage.style.setProperty('--ry', ((e.clientX-r.left)/r.width-.5)*22+'deg');
      stage.style.setProperty('--rx', (.5-(e.clientY-r.top)/r.height)*14+'deg');
    });
    hero.addEventListener('pointerleave', () => { stage.style.removeProperty('--ry'); stage.style.removeProperty('--rx'); });
  }
  document.querySelectorAll('.feature-card,.motiv-card,.vorschlag-card').forEach(c => {
    c.addEventListener('pointermove', e => {
      const r=c.getBoundingClientRect(), x=(e.clientX-r.left)/r.width-.5, y=(e.clientY-r.top)/r.height-.5;
      c.style.transform=`perspective(700px) rotateY(${x*12}deg) rotateX(${-y*12}deg) translateY(-6px)`;
    });
    c.addEventListener('pointerleave', () => c.style.transform='');
  });
})();
</script>
<style>
:root{ --prussian:#1D4ED8; --prussian-2:#1E40AF; --ochre:#D9A441; --ochre-2:#C98A1E; --brick:#C2410C;
  --paper:#FFFFFF; --paper-2:#F5F7FB; --white:#FFFFFF; --sage:#1E7A4F;
  --green:#1D4ED8; --green-2:#1E40AF; --green-deep:#0B1F3A; --green-soft:rgba(29,78,216,.1);
  --gold:#D9A441; --gold-ink:#9C6B1B; --gold-soft:rgba(217,164,65,.18); --terra:#C2410C; --surface-2:#F5F7FB; --ink:#0B1F3A; --ink-soft:#4A4F5E; }
.navbar{ background:#fff; }
.btn-primary,.btn-accent,.lang-switch .active{ background:#1D4ED8 !important; color:#fff !important; }
.hero{ background:#0B1F3A; }
.hero-bg-shape{ display:none; }
.hero h1,.hero-meta strong{ color:#fff; }
.hero h1 em{ color:#E9C46A; }
.hero .eyebrow,.hero-lede,.hero-meta span{ color:#B9C8E2; }
.hero .btn-ghost{ color:#fff; border-color:rgba(255,255,255,.35); background:transparent; }
.stage3d{ padding:0; display:flex; justify-content:center; }
.video3d{ width:min(300px,80vw); aspect-ratio:9/16; padding:8px; border-radius:30px; background:#12294D; box-shadow:-22px 26px 0 -6px #1D4ED8, 0 40px 90px rgba(29,78,216,.45); }
.video3d video{ width:100%; height:100%; object-fit:cover; border-radius:23px; display:block; }
.features{ background:#F5F7FB; }
.feature-card,.motiv-card{ box-shadow:0 8px 0 -2px #DCE7FA, 0 18px 40px -22px rgba(29,78,216,.4); }
.feature-card:nth-child(3n+1){ border-top-color:var(--green); }
.feature-card:nth-child(3n+2){ border-top-color:var(--gold); }
.feature-card:nth-child(3n){ border-top-color:var(--terra); }
</style>
<!-- 3D-DESIGN: Ende -->

</body>
</html>