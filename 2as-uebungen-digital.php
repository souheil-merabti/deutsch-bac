<?php
declare(strict_types=1);

/**
 * Digitale Übungen einer 2AS-Lektion (Markup + Daten für 2as-uebungen-digital.js).
 *
 * Wird von 2as-uebungen.php eingebunden. Erwartet: $lektionNr (int), $currentLang.
 * Gibt nichts aus, wenn es für die Lektion noch keine digitalen Übungen gibt;
 * die Seite zeigt dann wie bisher nur die PDF-Seiten.
 *
 * Datenquelle: uebungen-2as-config.php. Die Korrektur läuft im Browser
 * (wie im 3AS-Übungssystem); Ergebnisse werden nur im Browser gespeichert
 * (localStorage "db_2as_uebungen"). Punkte (nur erstes Prüfen pro Übung
 * und Besuch) gehen zusätzlich an save-score.php mit bereich=2as.
 */

if (!function_exists('dx2asTexte')) {
    /** @return array<string, string> */
    function dx2asTexte(string $lang): array
    {
        $t = [
            'de' => [
                'title'      => 'Übungen online',
                'intro'      => 'Löse die Aufgaben direkt hier. Nach dem Prüfen siehst du sofort, was richtig und was falsch ist.',
                'summary'    => 'Dein Stand in dieser Lektion',
                'points'     => 'Punkte',
                'solved'     => 'Übungen gelöst',
                'check'      => 'Prüfen',
                'retry'      => 'Fehler verbessern',
                'solve'      => 'Lösung zeigen',
                'reset'      => 'Neu starten',
                'showModel'  => 'Musterlösung zeigen',
                'hideModel'  => 'Musterlösung verbergen',
                'ownTry'     => 'Deine Übersetzung (freiwillig)',
                'correct'    => 'Richtig',
                'wrong'      => 'Falsch',
                'fillAll'    => 'Beantworte zuerst alle Aufgaben dieser Übung.',
                'result'     => '{n} von {m} richtig',
                'perfect'    => 'Sehr gut! Alles richtig.',
                'tryAgain'   => 'Verbessere die falschen Antworten und prüfe noch einmal.',
                'spelling'   => 'Richtig geschrieben: {w}',
                'rightIs'    => 'Richtig:',
                'best'       => 'Beste: {n}/{m}',
                'savedPts'   => 'Gespeichert: {n} Punkte 2AS in dieser Lektion · Gesamt 2AS: {m} Punkte',
                'selfCheck'  => 'Selbstkontrolle',
                'choose'     => '— wählen —',
                'pdfTitle'   => 'Übungsheft als PDF',
                'gap'        => 'Lücke',
                'markDone'   => 'Als erledigt markieren',
                'unmarkDone' => 'Erledigt – zurücknehmen',
                'done'       => 'Erledigt',
                'navLabel'   => 'Übungen dieser Lektion',
                'navItem'    => 'Übung {n}',
                'stateDone'  => 'erledigt',
                // Typ "schreiben" (Text schreiben + Fehler suchen)
                'wLabel'     => 'Dein Text',
                'wFind'      => 'Fehler suchen',
                'wClear'     => 'Text löschen',
                'wHint'      => 'Tipp: Strg + Enter startet die Suche.',
                'wWarn'      => 'Wichtig: Dieses Werkzeug findet nicht alle Fehler. Manchmal markiert es auch etwas, das richtig ist. Lies deinen Text danach selbst noch einmal.',
                'wEmpty'     => 'Schreibe zuerst deinen Text.',
                'wCount'     => '{n} Hinweise gefunden',
                'wCountOne'  => '1 Hinweis gefunden',
                'wNone'      => 'Keine Fehler gefunden – aber lies deinen Text trotzdem noch einmal selbst.',
                'wMarked'    => 'Dein Text mit Markierungen',
                'wFindings'  => 'Hinweise',
                'wChecklist' => 'Checkliste',
                'wHave'      => 'gefunden',
                'wMissing'   => 'noch nicht gefunden',
                'wModelNote' => 'Beispiel – dein Text darf anders sein.',
                'wModelShow' => 'Mustertext zeigen',
                'wModelHide' => 'Mustertext verbergen',
                'm_anfang'   => 'Satzanfang: Das erste Wort eines Satzes schreibt man groß: {w} → {s}',
                'm_ende'     => 'Am Satzende fehlt ein Satzzeichen (. ! ?) nach: {w}',
                'm_frage'    => 'Eine Frage endet mit einem Fragezeichen (?), nicht mit einem Punkt: {w}',
                'm_verb'     => 'Verbform: Zu {p} passt {s}, nicht {w}.',
                'm_gross'    => 'Nomen, Länder und Städte schreibt man groß: {w} → {s}',
                'm_name'     => 'Ein Name wird großgeschrieben: {w} → {s}',
                'm_ort'      => 'Länder und Städte schreibt man groß: {w} → {s}',
                'm_sprache'  => 'Sprachen schreibt man groß: {w} → {s}',
                'm_weil'     => 'Im weil-Satz steht das Verb am Ende: {w}',
                'm_refl'     => 'Reflexivpronomen: Zu {p} passt {s}, nicht {w}.',
                'm_wenig'    => 'Schreibe mindestens {n} Sätze (du hast {m}).',
            ],
            'ar' => [
                'title'      => 'تمارين تفاعلية',
                'intro'      => 'حلّ التمارين هنا مباشرة. بعد التحقق ترى فورًا ما هو صحيح وما هو خطأ.',
                'summary'    => 'مستواك في هذا الدرس',
                'points'     => 'نقاط',
                'solved'     => 'تمارين محلولة',
                'check'      => 'تحقق',
                'retry'      => 'صحّح الأخطاء',
                'solve'      => 'أظهر الحل',
                'reset'      => 'ابدأ من جديد',
                'showModel'  => 'أظهر الحل النموذجي',
                'hideModel'  => 'أخفِ الحل النموذجي',
                'ownTry'     => 'ترجمتك (اختياري)',
                'correct'    => 'صحيح',
                'wrong'      => 'خطأ',
                'fillAll'    => 'أجب أولاً عن كل أسئلة هذا التمرين.',
                'result'     => '{n} من {m} صحيحة',
                'perfect'    => 'ممتاز! كل الإجابات صحيحة.',
                'tryAgain'   => 'صحّح الإجابات الخاطئة ثم تحقق مرة أخرى.',
                'spelling'   => 'الكتابة الصحيحة: {w}',
                'rightIs'    => 'الصحيح:',
                'best'       => 'الأفضل: {n}/{m}',
                'savedPts'   => 'تم الحفظ: {n} نقطة (2AS) في هذا الدرس · مجموع 2AS: {m} نقطة',
                'selfCheck'  => 'مراجعة ذاتية',
                'choose'     => '— اختر —',
                'pdfTitle'   => 'كراس التمارين PDF',
                'gap'        => 'فراغ',
                'markDone'   => 'علّم كمنجز',
                'unmarkDone' => 'منجز – إلغاء',
                'done'       => 'منجز',
                'navLabel'   => 'تمارين هذا الدرس',
                'navItem'    => 'التمرين {n}',
                'stateDone'  => 'منجز',
                // Typ "schreiben"
                'wLabel'     => 'نصّك',
                'wFind'      => 'ابحث عن الأخطاء',
                'wClear'     => 'امسح النص',
                'wHint'      => 'نصيحة: Ctrl + Enter يبدأ البحث.',
                'wWarn'      => 'مهم: هذه الأداة لا تجد كل الأخطاء، وأحيانًا تُعلّم شيئًا صحيحًا. بعد ذلك اقرأ نصّك بنفسك مرة أخرى.',
                'wEmpty'     => 'اكتب نصّك أولاً.',
                'wCount'     => 'تم العثور على {n} ملاحظات',
                'wCountOne'  => 'تم العثور على ملاحظة واحدة',
                'wNone'      => 'لم أجد أخطاء – لكن اقرأ نصّك بنفسك مرة أخرى.',
                'wMarked'    => 'نصّك مع العلامات',
                'wFindings'  => 'الملاحظات',
                'wChecklist' => 'قائمة المراجعة',
                'wHave'      => 'موجود',
                'wMissing'   => 'لم أجده بعد',
                'wModelNote' => 'مثال – يمكن أن يكون نصّك مختلفًا.',
                'wModelShow' => 'أظهر النص النموذجي',
                'wModelHide' => 'أخفِ النص النموذجي',
                'm_anfang'   => 'بداية الجملة: الكلمة الأولى في الجملة تُكتب بحرف كبير: {w} ← {s}',
                'm_ende'     => 'تنقص علامة ترقيم (. ! ?) في نهاية الجملة بعد: {w}',
                'm_frage'    => 'السؤال ينتهي بعلامة استفهام (?) وليس بنقطة: {w}',
                'm_verb'     => 'صيغة الفعل: مع {p} يناسب {s} وليس {w}.',
                'm_gross'    => 'الأسماء وأسماء البلدان والمدن تُكتب بحرف كبير: {w} ← {s}',
                'm_name'     => 'الاسم يُكتب بحرف كبير: {w} ← {s}',
                'm_ort'      => 'البلدان والمدن تُكتب بحرف كبير: {w} ← {s}',
                'm_sprache'  => 'أسماء اللغات تُكتب بحرف كبير: {w} ← {s}',
                'm_weil'     => 'في جملة weil يأتي الفعل في آخر الجملة: {w}',
                'm_refl'     => 'الضمير الانعكاسي: مع {p} يناسب {s} وليس {w}.',
                'm_wenig'    => 'اكتب {n} جمل على الأقل (لديك {m}).',
            ],
        ];
        return $t[$lang] ?? $t['de'];
    }
}

if (!function_exists('dx2asUebungen')) {
    /** @return list<array<string, mixed>> */
    function dx2asUebungen(int $lektion): array
    {
        static $cfg = null;
        if ($cfg === null) {
            $cfg = require __DIR__ . '/uebungen-2as-config.php';
        }
        return $cfg[$lektion]['uebungen'] ?? [];
    }
}

$dxUebungen = dx2asUebungen((int) $lektionNr);
if ($dxUebungen === []) {
    return;
}
$dxT = dx2asTexte($currentLang);

// Daten für das Skript (nur was zum Korrigieren nötig ist) + Gesamtpunkte
$dxData   = ['lektion' => (int) $lektionNr, 'lang' => $currentLang, 't' => $dxT, 'ex' => []];
$dxMaxPts = 0;
$dxScored = 0;
foreach ($dxUebungen as $u) {
    $typ = (string) $u['typ'];
    if ($typ === 'zuordnung') {
        $dxData['ex'][$u['id']] = ['typ' => 'zuordnung', 'l' => array_values($u['loesung'])];
        $dxMaxPts += count($u['loesung']);
        $dxScored++;
    } elseif ($typ === 'schreiben') {
        // Freier Text + regelbasierte Fehlersuche (2as-schreiben.js). Keine Punkte; Knopf "Als erledigt markieren".
        $dxData['ex'][$u['id']] = ['typ' => 'schreiben', 'cfg' => $u['schreiben']];
        $dxScored++;
    } elseif ($typ === 'selbstkontrolle') {
        // Keine automatische Korrektur, keine Punkte – zählt aber als Übung (Knopf "Als erledigt markieren").
        $dxData['ex'][$u['id']] = ['typ' => 'selbstkontrolle'];
        $dxScored++;
    } else {
        $items = [];
        foreach ($u['items'] as $it) {
            $items[] = ['t' => (string) ($it['typ'] ?? $typ), 'a' => array_values($it['antworten'])];
        }
        $dxData['ex'][$u['id']] = ['typ' => $typ, 'items' => $items];
        $dxMaxPts += count($items);
        $dxScored++;
    }
}
$dxJson = json_encode(
    $dxData,
    JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR
);
$dxE = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
?>
<section class="dx" id="dx" aria-labelledby="dxTitle" data-max="<?= (int) $dxMaxPts ?>" data-count="<?= (int) $dxScored ?>">
  <h2 class="dx-h2" id="dxTitle"><?= $dxE($dxT['title']) ?></h2>
  <p class="dx-intro"><?= $dxE($dxT['intro']) ?></p>

  <div class="dx-summary" role="group" aria-label="<?= $dxE($dxT['summary']) ?>">
    <div class="dx-summary-row">
      <span><strong id="dxPts">0</strong> / <?= (int) $dxMaxPts ?> <?= $dxE($dxT['points']) ?></span>
      <span><strong id="dxSolved">0</strong> / <?= (int) $dxScored ?> <?= $dxE($dxT['solved']) ?></span>
    </div>
    <div class="dx-bar" aria-hidden="true"><span id="dxBarFill"></span></div>
  </div>

  <?php if (count($dxUebungen) > 1): ?>
    <nav class="dx-nav" aria-label="<?= $dxE($dxT['navLabel']) ?>">
      <ol class="dx-nav-list">
        <?php foreach ($dxUebungen as $u): ?>
          <li>
            <a class="dx-nav-link" href="#dx-<?= $dxE((string) $u['id']) ?>" data-ex="<?= $dxE((string) $u['id']) ?>" data-nr="<?= (int) $u['nr'] ?>"
               aria-label="<?= $dxE(str_replace('{n}', (string) (int) $u['nr'], $dxT['navItem'])) ?>"><?= (int) $u['nr'] ?></a>
          </li>
        <?php endforeach; ?>
      </ol>
    </nav>
  <?php endif; ?>

  <?php foreach ($dxUebungen as $u): ?>
    <?php
      $id  = (string) $u['id'];
      $typ = (string) $u['typ'];
    ?>
    <section class="dx-ex" id="dx-<?= $dxE($id) ?>" data-ex="<?= $dxE($id) ?>" data-typ="<?= $dxE($typ) ?>" aria-labelledby="dx-<?= $dxE($id) ?>-t">
      <header class="dx-ex-head">
        <h3 id="dx-<?= $dxE($id) ?>-t"><span class="dx-ex-nr"><?= (int) $u['nr'] ?></span><?= $dxE((string) $u['titel']) ?></h3>
        <span class="dx-best" hidden></span>
      </header>
      <p class="dx-instr"><?= $dxE((string) $u['anweisung']) ?></p>

      <?php if ($typ === 'zuordnung'): ?>
        <ol class="dx-items">
          <?php foreach ($u['links'] as $i => $links): ?>
            <li class="dx-item" data-i="<?= (int) $i ?>">
              <span class="dx-line" lang="de">
                <span class="dx-text"><?= $dxE((string) $links) ?></span>
                <select class="dx-field" data-i="<?= (int) $i ?>" aria-label="<?= $dxE((string) $links) ?>">
                  <option value=""><?= $dxE($dxT['choose']) ?></option>
                  <?php foreach ($u['rechts'] as $buchstabe => $text): ?>
                    <option value="<?= $dxE((string) $buchstabe) ?>"><?= $dxE((string) $buchstabe) ?>) <?= $dxE((string) $text) ?></option>
                  <?php endforeach; ?>
                </select>
              </span>
              <span class="dx-fb" hidden></span>
            </li>
          <?php endforeach; ?>
        </ol>

      <?php elseif ($typ === 'schreiben'): ?>
        <?php $sc = $u['schreiben']; ?>
        <div class="dx-write">
          <p class="dx-w-warn"><?= $dxE($dxT['wWarn']) ?></p>
          <label class="dx-own-l" for="dx-<?= $dxE($id) ?>-text"><?= $dxE($dxT['wLabel']) ?></label>
          <textarea class="dx-write-text" id="dx-<?= $dxE($id) ?>-text" rows="7" maxlength="1500" lang="de" dir="ltr"
                    autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false"
                    aria-describedby="dx-<?= $dxE($id) ?>-hint"></textarea>
          <p class="dx-w-tip" id="dx-<?= $dxE($id) ?>-hint"><?= $dxE($dxT['wHint']) ?></p>
          <div class="dx-actions">
            <button type="button" class="dx-btn dx-w-find"><?= $dxE($dxT['wFind']) ?></button>
            <button type="button" class="dx-btn dx-btn-ghost dx-w-clear"><?= $dxE($dxT['wClear']) ?></button>
            <button type="button" class="dx-btn dx-btn-ghost dx-model-btn" aria-expanded="false" aria-controls="dx-<?= $dxE($id) ?>-m"><?= $dxE($dxT['wModelShow']) ?></button>
            <button type="button" class="dx-btn dx-btn-ghost dx-done-btn"><?= $dxE($dxT['markDone']) ?></button>
          </div>
          <div class="dx-model dx-model-de" id="dx-<?= $dxE($id) ?>-m" hidden>
            <p class="dx-w-tip"><?= $dxE($dxT['wModelNote']) ?></p>
            <p lang="de" dir="ltr"><?= $dxE((string) $sc['muster']) ?></p>
          </div>
          <div class="dx-w-out" hidden>
            <p class="dx-w-count" role="status" aria-live="polite"></p>
            <div class="dx-w-detail">
              <h4 class="dx-w-h"><?= $dxE($dxT['wMarked']) ?></h4>
              <p class="dx-w-marked" lang="de" dir="ltr"></p>
              <h4 class="dx-w-h dx-w-h-find"><?= $dxE($dxT['wFindings']) ?></h4>
              <ol class="dx-w-list"></ol>
              <h4 class="dx-w-h"><?= $dxE($dxT['wChecklist']) ?></h4>
              <ul class="dx-w-checks"></ul>
            </div>
          </div>
        </div>

      <?php elseif ($typ === 'selbstkontrolle'): ?>
        <ol class="dx-items">
          <?php foreach ($u['items'] as $i => $it): ?>
            <li class="dx-item dx-self" data-i="<?= (int) $i ?>">
              <span class="dx-text" lang="de"><?= $dxE((string) $it['text']) ?></span>
              <label class="dx-own-l" for="dx-<?= $dxE($id) ?>-own-<?= (int) $i ?>"><?= $dxE($dxT['ownTry']) ?></label>
              <textarea class="dx-own" id="dx-<?= $dxE($id) ?>-own-<?= (int) $i ?>" rows="2" lang="ar" dir="rtl"></textarea>
              <button type="button" class="dx-btn dx-btn-ghost dx-model-btn" aria-expanded="false" aria-controls="dx-<?= $dxE($id) ?>-m-<?= (int) $i ?>"><?= $dxE($dxT['showModel']) ?></button>
              <p class="dx-model" id="dx-<?= $dxE($id) ?>-m-<?= (int) $i ?>" lang="ar" dir="rtl" hidden><?= $dxE((string) $it['muster']) ?></p>
            </li>
          <?php endforeach; ?>
        </ol>
        <div class="dx-actions">
          <button type="button" class="dx-btn dx-btn-ghost dx-done-btn"><?= $dxE($dxT['markDone']) ?></button>
        </div>

      <?php else: ?>
        <ol class="dx-items">
          <?php foreach ($u['items'] as $i => $it): ?>
            <?php
              $itTyp   = (string) ($it['typ'] ?? $typ);
              $vor     = (string) ($it['vor'] ?? '');
              $nach    = (string) ($it['nach'] ?? '');
              $name    = trim(($it['frage'] ?? '') . ' ' . $vor . ' … ' . $nach);
              $maxLen  = 0;
              foreach ($it['antworten'] as $a) { $maxLen = max($maxLen, mb_strlen((string) $a, 'UTF-8')); }
            ?>
            <li class="dx-item" data-i="<?= (int) $i ?>">
              <?php if (!empty($it['frage'])): ?><span class="dx-frage" lang="de"><?= $dxE((string) $it['frage']) ?></span><?php endif; ?>
              <span class="dx-line" lang="de">
                <?php if ($vor !== ''): ?><span class="dx-text"><?= $dxE($vor) ?></span><?php endif; ?>
                <?php if ($itTyp === 'auswahl'): ?>
                  <select class="dx-field" data-i="<?= (int) $i ?>" aria-label="<?= $dxE($name) ?>">
                    <option value=""><?= $dxE($dxT['choose']) ?></option>
                    <?php foreach ($it['optionen'] as $opt): ?>
                      <option value="<?= $dxE((string) $opt) ?>"><?= $dxE((string) $opt) ?></option>
                    <?php endforeach; ?>
                  </select>
                <?php else: ?>
                  <input type="text" class="dx-field dx-input" data-i="<?= (int) $i ?>" size="<?= max(7, $maxLen + 3) ?>"
                         autocomplete="off" autocapitalize="off" autocorrect="off" spellcheck="false"
                         aria-label="<?= $dxE($dxT['gap'] . ': ' . $name) ?>">
                <?php endif; ?>
                <?php if ($nach !== ''): ?><span class="dx-text"><?= $dxE($nach) ?></span><?php endif; ?>
              </span>
              <?php if (!empty($it['hinweis'])): ?><span class="dx-hint">(<?= $dxE((string) $it['hinweis']) ?>)</span><?php endif; ?>
              <span class="dx-fb" hidden></span>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>

      <?php if ($typ !== 'selbstkontrolle' && $typ !== 'schreiben'): ?>
        <div class="dx-actions">
          <button type="button" class="dx-btn dx-check"><?= $dxE($dxT['check']) ?></button>
          <button type="button" class="dx-btn dx-btn-ghost dx-retry" hidden><?= $dxE($dxT['retry']) ?></button>
          <button type="button" class="dx-btn dx-btn-ghost dx-solve" hidden><?= $dxE($dxT['solve']) ?></button>
          <button type="button" class="dx-btn dx-btn-ghost dx-reset" hidden><?= $dxE($dxT['reset']) ?></button>
        </div>
        <p class="dx-result" role="status" aria-live="polite"></p>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>

  <script type="application/json" id="dxData"><?= $dxJson ?></script>
  <h2 class="dx-h2 dx-h2-pdf"><?= $dxE($dxT['pdfTitle']) ?></h2>
</section>
