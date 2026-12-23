<?php
declare(strict_types=1);
require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/config/zugang.php';
require_once __DIR__ . '/pruefungen-2as-lib.php';
requireAuth('login.php');
$user = currentUser(); $currentLang = currentLanguage(); $ar = $currentLang==='ar';
$bereich='2as'; $activePage='as2-pruefungen';
$pdo=db(); $ok=p2asTabellen($pdo);
$darf = hatAktivenKauf(is_array($user)?$user:null,'2as');
$t = $ar ? ['title'=>'امتحانات السنة الثانية','sub'=>'في كل فصل: فرض واحد وامتحان واحد. المحاولة الأولى تُحسب في نقاطك، والتكرار للتدريب فقط.',
 'sem'=>[1=>'الفصل الأول',2=>'الفصل الثاني'],'nr'=>[1=>'فرض',2=>'امتحان'],'min'=>'دقيقة','fragen'=>'أسئلة',
 'start'=>'ابدأ','again'=>'التدريب مرة أخرى (بدون نقاط)','soon'=>'قريبًا','done'=>'أنجزت — علامتك','submit'=>'إرسال الإجابات',
 'result'=>'نتيجتك','correct'=>'صحيح','wrong'=>'خطأ','right'=>'الإجابة الصحيحة','yours'=>'إجابتك','back'=>'رجوع إلى الامتحانات',
 'lock'=>'هذه الامتحانات للمشتركين في دورة السنة الثانية فقط.','buy'=>'عرض الدورات والأسعار','counted'=>'حُسبت في نقاط السنة الثانية.',
 'practice'=>'هذه محاولة تدريب — لم تتغير نقاطك.','time'=>'الوقت المتبقي']
: ['title'=>'Prüfungen 2AS','sub'=>'Pro Semester: 1 Devoir (فرض) und 1 Examen (امتحان). Der erste Versuch zählt für deine Punkte, Wiederholen ist nur Üben.',
 'sem'=>[1=>'Semester 1',2=>'Semester 2'],'nr'=>[1=>'Prüfung 1 · Devoir (فرض)',2=>'Prüfung 2 · Examen (امتحان)'],'min'=>'Minuten','fragen'=>'Fragen',
 'start'=>'Prüfung starten','again'=>'Nochmal üben (ohne Punkte)','soon'=>'Folgt in Kürze','done'=>'Fertig — deine Note','submit'=>'Antworten abgeben',
 'result'=>'Dein Ergebnis','correct'=>'Richtig','wrong'=>'Falsch','right'=>'Richtige Antwort','yours'=>'Deine Antwort','back'=>'Zurück zu den Prüfungen',
 'lock'=>'Diese Prüfungen sind nur für Käufer des 2AS-Kurses.','buy'=>'Kurse / Preise ansehen','counted'=>'Zählt für deine 2AS-Punkte.',
 'practice'=>'Übungsversuch — deine Punkte ändern sich nicht.','time'=>'Restzeit'];
$h=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
$ergebnis=null; $aktive=null; $fragen=[];
if ($darf && $ok && ($_SERVER['REQUEST_METHOD']??'')==='POST' && csrf_validate($_POST['csrf_token']??null)) {
    $aktive=p2asEine($pdo,(int)($_POST['pruefung_id']??0));
    if ($aktive && (int)$aktive['aktiv']===1) {
        $fragen=p2asFragen($pdo,(int)$aktive['id']);
        $antworten=is_array($_POST['antwort']??null)?$_POST['antwort']:[];
        $ergebnis=p2asBewerten($fragen,$antworten);
        $ergebnis['zaehlt']=p2asSpeichern($pdo,(int)$user['id'],$aktive,$ergebnis);
    }
} elseif ($darf && $ok && isset($_GET['pruefung'])) {
    $aktive=p2asEine($pdo,(int)$_GET['pruefung']);
    if ($aktive && (int)$aktive['aktiv']===1) $fragen=p2asFragen($pdo,(int)$aktive['id']); else $aktive=null;
}
$alle=$ok?p2asAlle($pdo):[];
?>
<!DOCTYPE html><html lang="<?=$h($currentLang)?>"<?=$ar?' dir="rtl"':''?>><head><meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1"><title><?=$h($t['title'])?> — Deutsch Bac</title>
<style>
body{font-family:system-ui,sans-serif;background:#F5F7FB;color:#0B1F3A;margin:0}.wrap{max-width:920px;margin:0 auto;padding:32px 20px 60px}
h1{font-size:27px}.sub{color:#4B5563;line-height:1.6}.grid{display:grid;grid-template-columns:repeat(2,1fr);gap:14px;margin-top:14px}
.card{background:#fff;border:1px solid #E2E8F0;border-radius:16px;padding:20px}.badge{display:inline-block;background:#E8F5EE;color:#1E7A4F;font-weight:700;border-radius:999px;padding:3px 10px;font-size:13px}
.meta{color:#64748B;font-size:14px;margin:8px 0}.btn{display:inline-flex;align-items:center;min-height:44px;padding:0 18px;border-radius:11px;background:#1D4ED8;color:#fff;border:0;font:inherit;font-weight:700;text-decoration:none;cursor:pointer}
.btn.ghost{background:#fff;color:#1D4ED8;border:1px solid #1D4ED8}.note{font-size:34px;font-weight:800;color:#1D4ED8}
.q{background:#fff;border:1px solid #E2E8F0;border-radius:14px;padding:18px;margin-top:14px}.q label{display:block;padding:8px 0}
.q input[type=text]{width:100%;padding:11px;border:1px solid #CBD5E1;border-radius:10px;font:inherit;box-sizing:border-box}
.ok{color:#1E7A4F;font-weight:700}.bad{color:#C2410C;font-weight:700}.lock{background:#FFF7E6;border:1px solid #D9A441;border-radius:16px;padding:24px}
#timer{position:sticky;top:70px;background:#0B1F3A;color:#fff;padding:10px 16px;border-radius:12px;font-weight:700;display:inline-block}
@media(max-width:640px){.grid{grid-template-columns:1fr}}
</style></head><body>
<?php include __DIR__.'/header.php'; ?>
<main class="wrap"><h1><?=$h($t['title'])?></h1><p class="sub"><?=$h($t['sub'])?></p>
<?php if(!$darf): ?><div class="lock"><p><?=$h($t['lock'])?></p><p><a class="btn" href="kurse.php"><?=$h($t['buy'])?></a></p></div>
<?php elseif($ergebnis!==null && $aktive): ?>
 <div class="card"><h2><?=$h($t['result'])?></h2><div class="note"><?=number_format($ergebnis['note'],2,',','.')?> / 20</div>
 <p><?=number_format($ergebnis['punkte'],1,',','.')?> / <?=number_format($ergebnis['max'],1,',','.')?> · <?=$h($ergebnis['zaehlt']?$t['counted']:$t['practice'])?></p></div>
 <?php foreach($ergebnis['details'] as $d): ?><div class="q"><p><strong><?=$h($d['frage']['frage'])?></strong></p>
  <p class="<?=$d['ok']?'ok':'bad'?>"><?=$h($d['ok']?$t['correct']:$t['wrong'])?> · <?=$h($t['yours'])?>: <?=$h($d['gegeben']!==''?$d['gegeben']:'—')?></p>
  <?php if(!$d['ok']):?><p><?=$h($t['right'])?>: <strong><?=$h($d['frage']['richtig'])?></strong></p><?php endif;?></div><?php endforeach;?>
 <p style="margin-top:20px"><a class="btn ghost" href="2as-pruefungen.php"><?=$h($t['back'])?></a></p>
<?php elseif($aktive): ?>
 <h2><?=$h($t['sem'][(int)$aktive['semester']])?> · <?=$h($t['nr'][(int)$aktive['nr']])?></h2>
 <?php if(trim((string)$aktive['titel'])!==''):?><p class="sub"><?=$h($aktive['titel'])?></p><?php endif;?>
 <p id="timer"><?=$h($t['time'])?>: <span id="zeit"></span></p>
 <form method="post" id="form"><?=csrf_field()?><input type="hidden" name="pruefung_id" value="<?=(int)$aktive['id']?>">
 <?php foreach($fragen as $i=>$f):?><div class="q"><p><strong><?=$i+1?>. <?=$h($f['frage'])?></strong> <span class="meta">(<?=number_format((float)$f['punkte'],1,',','.')?>)</span></p>
  <?php if($f['typ']==='luecke'):?><input type="text" name="antwort[<?=(int)$f['id']?>]" autocomplete="off">
  <?php else: foreach(array_filter(array_map('trim',explode("\n",(string)$f['optionen']))) as $opt):?>
   <label><input type="radio" name="antwort[<?=(int)$f['id']?>]" value="<?=$h($opt)?>"> <?=$h($opt)?></label>
  <?php endforeach; endif;?></div><?php endforeach;?>
 <p style="margin-top:20px"><button class="btn" type="submit"><?=$h($t['submit'])?></button></p></form>
 <script>let s=<?=(int)$aktive['dauer_min']*60?>;const z=document.getElementById('zeit');
 function tick(){z.textContent=String(Math.floor(s/60)).padStart(2,'0')+':'+String(s%60).padStart(2,'0');
  if(s<=0){document.getElementById('form').submit();return;}s--;setTimeout(tick,1000);}tick();</script>
<?php else: foreach([1,2] as $sem):?><h2 style="margin-top:28px"><?=$h($t['sem'][$sem])?></h2><div class="grid">
 <?php foreach($alle as $p): if((int)$p['semester']!==$sem)continue;
   $erst=p2asErstesErgebnis($pdo,(int)$user['id'],(int)$p['id']); ?>
  <div class="card"><span class="badge"><?=$h($t['nr'][(int)$p['nr']])?></span>
   <h3><?=$h(trim((string)$p['titel'])!==''?$p['titel']:$t['nr'][(int)$p['nr']])?></h3>
   <p class="meta"><?=(int)$p['dauer_min']?> <?=$h($t['min'])?> · <?=(int)$p['fragen']?> <?=$h($t['fragen'])?></p>
   <?php if($erst):?><p class="ok"><?=$h($t['done'])?>: <?=number_format((float)$erst['note'],2,',','.')?> / 20</p><?php endif;?>
   <?php if((int)$p['aktiv']===1 && (int)$p['fragen']>0):?>
    <a class="btn<?=$erst?' ghost':''?>" href="2as-pruefungen.php?pruefung=<?=(int)$p['id']?>"><?=$h($erst?$t['again']:$t['start'])?></a>
   <?php else:?><span class="meta"><?=$h($t['soon'])?></span><?php endif;?></div>
 <?php endforeach;?></div><?php endforeach; endif;?>
</main></body></html>
