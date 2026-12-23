<?php
declare(strict_types=1);

/**
 * Übersicht "Die Lektionen" für 2AS: drei Semester-Spalten mit nummerierten
 * Lektionskarten und Suchfeld. Wird in wiederholung-2as.php eingebunden.
 * Zeigt Häkchen und Fortschrittsbalken je Semester (Daten: localStorage, 2as-fortschritt.js).
 * Erwartet: $currentLang (aus der Seite) und die Funktionen aus 2as-lib.php.
 */

$zL   = zweiAsTexte($currentLang);
$zCfg = zweiAsConfig();

// "Weiterlernen": zuletzt geöffnete 2AS-Lektion aus dem Lern-Kontext, sonst Lektion 1.
$zWeiter = lese2asKontext();
if ($zWeiter !== null) {
    $zWeiterId    = (int) $zWeiter['lektion'];
    $zWeiterLabel = $zL['continue'] . ': ' . $zL['lessonWord'] . ' ' . $zWeiterId . ' – ' . $zWeiter['titel'];
} else {
    $zWeiterId    = 1;
    $zWeiterLabel = $zL['startFirst'];
}
?>
<div class="lk-head">
  <div class="lk-eyebrow"><?= zweiAsH($zL['eyebrow']) ?></div>
  <h1 class="lk-title"><?= zweiAsH($zL['pageTitle']) ?></h1>
</div>

<div class="lk-continue">
  <a class="lk-btn" href="2as-lektion.php?id=<?= (int) $zWeiterId ?>"><?= zweiAsH($zWeiterLabel) ?></a>
</div>

<section class="lk-intro" aria-labelledby="lkListTitle">
  <div class="lk-eyebrow"><?= zweiAsH($zL['eyebrow']) ?></div>
  <h2 id="lkListTitle"><?= zweiAsH($zL['listTitle']) ?></h2>
  <p class="lk-sub"><?= zweiAsH($zL['listIntro']) ?></p>

  <div class="lk-search">
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
    <input
      type="search"
      id="lkSearch"
      autocomplete="off"
      placeholder="<?= zweiAsH($zL['searchPlaceholder']) ?>"
      aria-label="<?= zweiAsH($zL['searchLabel']) ?>"
    >
  </div>
</section>

<div class="lk-grid" id="lkGrid" data-progress-tpl="<?= zweiAsH($zL['progressTpl']) ?>">
  <?php foreach ($zCfg['semester'] as $semNr => $sem): ?>
    <?php
      $semTitel = $currentLang === 'ar' ? (string) $sem['title_ar'] : (string) $sem['title'];
      $anzahl   = $sem['bis'] - $sem['von'] + 1;
    ?>
    <section class="lk-col" data-semester="<?= (int) $semNr ?>" aria-label="<?= zweiAsH($semTitel) ?>">
      <div class="lk-sem-head">
        <h3><?= zweiAsH($semTitel) ?></h3>
        <span class="lk-sem-count"><?= (int) $anzahl ?> <?= zweiAsH($zL['lessonWord']) ?></span>
      </div>

      <div class="lk-prog">
        <span class="lk-prog-text" id="lkProgText<?= (int) $semNr ?>"><?= zweiAsH(str_replace(['{done}', '{total}'], ['0', (string) $anzahl], $zL['progressTpl'])) ?></span>
        <div class="lk-prog-track" role="progressbar" aria-label="<?= zweiAsH($zL['progressLabel'] . ': ' . $semTitel) ?>" aria-valuemin="0" aria-valuemax="<?= (int) $anzahl ?>" aria-valuenow="0" aria-valuetext="<?= zweiAsH(str_replace(['{done}', '{total}'], ['0', (string) $anzahl], $zL['progressTpl'])) ?>">
          <span class="lk-prog-fill" style="width:0%"></span>
        </div>
      </div>

      <?php for ($id = (int) $sem['von']; $id <= (int) $sem['bis']; $id++): ?>
        <?php
          $l = zweiAsLektion($id);
          if ($l === null) { continue; }
          $untertitel = implode(' · ', array_slice($l['ressourcen'], 0, 2));
          if ($untertitel === '') {
              $untertitel = implode(' · ', array_slice($l['ziele'], 0, 2));
          }
          $suche = mb_strtolower(
              implode(' ', array_merge(
                  [$l['titel'], $l['thema_titel'], 'lektion ' . $id],
                  $l['ziele'], $l['stuetzen'], $l['ressourcen']
              )),
              'UTF-8'
          );
        ?>
        <a class="lk-card" href="2as-lektion.php?id=<?= (int) $id ?>" data-id="<?= (int) $id ?>" data-suche="<?= zweiAsH($suche) ?>">
          <span class="lk-nr" aria-hidden="true"><?= (int) $id ?></span>
          <span class="lk-card-body">
            <span class="lk-card-title"><span class="sr-only"><?= zweiAsH($zL['lessonWord']) ?> <?= (int) $id ?>: </span><?= zweiAsH((string) $l['titel']) ?></span>
            <?php if ($untertitel !== ''): ?>
              <span class="lk-card-sub"><?= zweiAsH($untertitel) ?></span>
            <?php endif; ?>
            <span class="lk-card-tag"><?= zweiAsH((string) $l['thema_titel']) ?></span>
          </span>
          <span class="lk-done" hidden><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m5 12.5 4.5 4.5L19 7.5"/></svg><span class="sr-only"><?= zweiAsH($zL['doneBadge']) ?></span></span>
        </a>
      <?php endfor; ?>

      <div class="lk-empty-col" hidden><?= zweiAsH($zL['noneInSemester']) ?></div>
    </section>
  <?php endforeach; ?>
</div>

<p class="lk-none" id="lkNone" hidden><?= zweiAsH($zL['noResults']) ?></p>

<style>
.sr-only{ position:absolute; width:1px; height:1px; padding:0; margin:-1px; overflow:hidden; clip:rect(0,0,0,0); white-space:nowrap; border:0; }
</style>

<script src="2as-fortschritt.js?v=<?= (int) @filemtime(__DIR__ . '/2as-fortschritt.js') ?>" defer></script>
<script>
(function () {
  var input = document.getElementById('lkSearch');
  var grid  = document.getElementById('lkGrid');
  var none  = document.getElementById('lkNone');
  if (!input || !grid) { return; }

  function norm(s) {
    return String(s || '').toLowerCase()
      .replace(/ß/g, 'ss')
      .normalize('NFD').replace(/[\u0300-\u036f]/g, '')
      .replace(/\s+/g, ' ').trim();
  }

  var cards = Array.prototype.slice.call(grid.querySelectorAll('.lk-card'));
  cards.forEach(function (c) { c._hay = norm(c.getAttribute('data-suche')); });

  function filter() {
    var words = norm(input.value).split(' ').filter(Boolean);
    var total = 0;

    cards.forEach(function (c) {
      var ok = words.every(function (w) { return c._hay.indexOf(w) !== -1; });
      c.hidden = !ok;
      if (ok) { total++; }
    });

    Array.prototype.forEach.call(grid.querySelectorAll('.lk-col'), function (col) {
      var sichtbar = col.querySelectorAll('.lk-card:not([hidden])').length;
      col.querySelector('.lk-empty-col').hidden = !(words.length && sichtbar === 0);
    });

    none.hidden = !(words.length && total === 0);
    grid.hidden = !!(words.length && total === 0);
  }

  input.addEventListener('input', filter);
})();
</script>
