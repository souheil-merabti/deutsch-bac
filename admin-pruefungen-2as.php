<?php
declare(strict_types=1);
require_once __DIR__ . '/config/csrf.php';
require_once __DIR__ . '/config/auth.php';
require_once __DIR__ . '/config/language.php';
require_once __DIR__ . '/admin-lib.php';
require_once __DIR__ . '/pruefungen-2as-lib.php';
$user=requireAdmin(); $currentLang=currentLanguage(); $pdo=db(); $ok=p2asTabellen($pdo);
$h=static fn($s)=>htmlspecialchars((string)$s,ENT_QUOTES,'UTF-8');
if(($_SERVER['REQUEST_METHOD']??'')==='POST' && $ok){
  $flash=['fehler','Das hat nicht geklappt.'];
  if(!csrf_validate($_POST['csrf_token']??null)){ $flash=['fehler','Sitzung abgelaufen, bitte erneut.']; }
  else try{
    $aktion=(string)($_POST['aktion']??''); $pid=(int)($_POST['pruefung_id']??0);
    if($aktion==='speichern'){
      $pdo->prepare("UPDATE pruefungen_2as SET titel=?,dauer_min=?,aktiv=? WHERE id=?")
        ->execute([mb_substr(trim((string)($_POST['titel']??'')),0,200),max(1,min(300,(int)($_POST['dauer_min']??60))),
                   !empty($_POST['aktiv'])?1:0,$pid]);
      $flash=['ok','Prüfung gespeichert.'];
    } elseif($aktion==='frage_neu'){
      $typ=in_array($_POST['typ']??'',['mc','rf','luecke'],true)?$_POST['typ']:'mc';
      $opt=trim((string)($_POST['optionen']??'')); if($typ==='rf')$opt="Richtig\nFalsch";
      $sort=(int)$pdo->query("SELECT COALESCE(MAX(sortierung),0)+1 FROM pruefungen_2as_fragen WHERE pruefung_id=".(int)$pid)->fetchColumn();
      $pdo->prepare("INSERT INTO pruefungen_2as_fragen (pruefung_id,typ,frage,optionen,richtig,punkte,sortierung) VALUES (?,?,?,?,?,?,?)")
        ->execute([$pid,$typ,trim((string)($_POST['frage']??'')),$opt,trim((string)($_POST['richtig']??'')),
                   max(0.25,min(20,(float)str_replace(',','.',(string)($_POST['punkte']??'1')))),$sort]);
      $flash=['ok','Frage hinzugefügt.'];
    } elseif($aktion==='frage_loeschen'){
      $pdo->prepare("DELETE FROM pruefungen_2as_fragen WHERE id=?")->execute([(int)($_POST['frage_id']??0)]);
      $flash=['ok','Frage gelöscht.'];
    }
  }catch(Throwable $e){ error_log('admin-pruefungen-2as: '.$e->getMessage()); }
  $_SESSION['admin_flash']=$flash;
  header('Location: admin-pruefungen-2as.php?pruefung='.(int)($_POST['pruefung_id']??0)); exit;
}
$meldung=$_SESSION['admin_flash']??null; unset($_SESSION['admin_flash']);
$alle=$ok?p2asAlle($pdo):[];
$sel=null; foreach($alle as $p){ if((int)$p['id']===(int)($_GET['pruefung']??0))$sel=$p; } $sel=$sel??($alle[0]??null);
$fragen=$sel?p2asFragen($pdo,(int)$sel['id']):[];
$ergebnisse=[];
if($sel){ try{$st=$pdo->prepare("SELECT e.*,u.name,u.email FROM pruefungen_2as_ergebnisse e JOIN users u ON u.id=e.user_id
  WHERE e.pruefung_id=? ORDER BY e.created_at DESC LIMIT 50");$st->execute([(int)$sel['id']]);$ergebnisse=$st->fetchAll()?:[];}catch(Throwable $e){} }
$namen=[1=>'Prüfung 1 · Devoir (فرض)',2=>'Prüfung 2 · Examen (امتحان)'];
?>
<!DOCTYPE html><html lang="<?=$h($currentLang)?>"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="robots" content="noindex,nofollow"><title>Admin – Prüfungen 2AS — Deutsch Bac</title>
<link rel="stylesheet" href="admin.css?v=<?=(int)@filemtime(__DIR__.'/admin.css')?>">
<style>.p2-grid{display:grid;grid-template-columns:repeat(2,1fr);gap:12px}.p2-card{background:#fff;border:1px solid #E2E8F0;border-radius:14px;padding:16px}
.p2-card.aktiv{border-color:#1D4ED8}.p2-feld{width:100%;padding:10px;border:1px solid #CBD5E1;border-radius:10px;font:inherit;box-sizing:border-box;margin:4px 0 12px}
table{width:100%;border-collapse:collapse}td,th{padding:8px;border-bottom:1px solid #E2E8F0;text-align:left}@media(max-width:700px){.p2-grid{grid-template-columns:1fr}}</style>
</head><body><?php include __DIR__.'/header.php'; ?>
<main class="ad-wrap" dir="ltr" lang="de">
<?php $adminTab='pruefungen'; include __DIR__.'/admin-nav.php'; ?>
<header class="ad-head"><div class="ad-eyebrow">Admin · 2AS</div><h1>Prüfungen 2AS — 2 pro Semester</h1>
<p class="ad-sub">Semester 1 und 2, je Prüfung 1 (Devoir/فرض) und Prüfung 2 (Examen/امتحان). Schüler sehen nur aktive Prüfungen mit Fragen. Erster Versuch zählt für 2AS-Punkte.</p></header>
<?php if($meldung):?><p class="<?=$meldung[0]==='ok'?'ad-ok':'ad-error'?>"><?=$h($meldung[1])?></p><?php endif;?>
<div class="p2-grid"><?php foreach($alle as $p):?>
 <div class="p2-card<?= $sel&&(int)$sel['id']===(int)$p['id']?' aktiv':''?>">
  <strong>Semester <?=(int)$p['semester']?> · <?=$h($namen[(int)$p['nr']])?></strong>
  <p><?=$h(trim((string)$p['titel'])!==''?$p['titel']:'(kein Titel)')?><br>
  <?=(int)$p['fragen']?> Fragen · <?=(int)$p['dauer_min']?> Min · <?=(int)$p['aktiv']===1?'✅ aktiv':'⏸ inaktiv'?></p>
  <a class="ad-btn ad-btn-ghost" href="admin-pruefungen-2as.php?pruefung=<?=(int)$p['id']?>">Bearbeiten</a></div>
<?php endforeach;?></div>

<?php if($sel):?>
<section class="ad-panel"><h2>Semester <?=(int)$sel['semester']?> · <?=$h($namen[(int)$sel['nr']])?> bearbeiten</h2>
<form method="post"><?=csrf_field()?><input type="hidden" name="aktion" value="speichern"><input type="hidden" name="pruefung_id" value="<?=(int)$sel['id']?>">
<label>Titel</label><input class="p2-feld" name="titel" maxlength="200" value="<?=$h($sel['titel'])?>" placeholder="z. B. Das Passiv">
<label>Dauer (Minuten)</label><input class="p2-feld" type="number" name="dauer_min" min="1" max="300" value="<?=(int)$sel['dauer_min']?>">
<label><input type="checkbox" name="aktiv" value="1"<?=(int)$sel['aktiv']===1?' checked':''?>> Für Schüler aktiv</label>
<p><button class="ad-btn" type="submit">Speichern</button></p></form></section>

<section class="ad-panel"><h2>Fragen (<?=count($fragen)?>)</h2>
<?php foreach($fragen as $i=>$f):?><p><strong><?=$i+1?>. <?=$h($f['frage'])?></strong>
 <span>(<?=$h($f['typ'])?>, <?=number_format((float)$f['punkte'],1,',','.')?> P.)</span><br>
 <?php if(trim((string)$f['optionen'])!==''):?><?=$h(str_replace("\n",' · ',(string)$f['optionen']))?><br><?php endif;?>
 Richtig: <strong><?=$h($f['richtig'])?></strong></p>
 <form method="post" onsubmit="return confirm('Frage löschen?')"><?=csrf_field()?>
 <input type="hidden" name="aktion" value="frage_loeschen"><input type="hidden" name="pruefung_id" value="<?=(int)$sel['id']?>">
 <input type="hidden" name="frage_id" value="<?=(int)$f['id']?>"><button class="ad-btn ad-btn-ghost" type="submit">Löschen</button></form>
<?php endforeach;?>
<h3>Neue Frage</h3>
<form method="post"><?=csrf_field()?><input type="hidden" name="aktion" value="frage_neu"><input type="hidden" name="pruefung_id" value="<?=(int)$sel['id']?>">
<label>Typ</label><select class="p2-feld" name="typ"><option value="mc">Multiple Choice</option>
<option value="rf">Richtig / Falsch</option><option value="luecke">Lücke (Schüler schreibt)</option></select>
<label>Frage</label><textarea class="p2-feld" name="frage" required rows="2"></textarea>
<label>Antworten (eine pro Zeile, nur Multiple Choice)</label><textarea class="p2-feld" name="optionen" rows="3" placeholder="wohne&#10;wohnst&#10;wohnt"></textarea>
<label>Richtige Antwort (genau wie oben schreiben)</label><input class="p2-feld" name="richtig" required>
<label>Punkte</label><input class="p2-feld" name="punkte" value="1">
<button class="ad-btn" type="submit">Frage hinzufügen</button></form></section>

<section class="ad-panel"><h2>Ergebnisse der Schüler</h2>
<?php if(!$ergebnisse):?><p>Noch keine Ergebnisse.</p><?php else:?><table>
<tr><th>Schüler</th><th>Note /20</th><th>Punkte</th><th>Zählt?</th><th>Datum</th></tr>
<?php foreach($ergebnisse as $e):?><tr><td><?=$h($e['name'])?><br><small><?=$h($e['email'])?></small></td>
<td><?=number_format((float)$e['note'],2,',','.')?></td><td><?=number_format((float)$e['punkte'],1,',','.')?>/<?=number_format((float)$e['max_punkte'],1,',','.')?></td>
<td><?=(int)$e['zaehlt']===1?'Ja (1. Versuch)':'Üben'?></td><td><?=$h($e['created_at'])?></td></tr><?php endforeach;?>
</table><?php endif;?></section>
<?php endif;?>
</main></body></html>
