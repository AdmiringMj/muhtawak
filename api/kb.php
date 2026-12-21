<?php
// مختبر محتواك: مخزون المعرفة اللي تعبّيه الجولات المجدولة
// - الجولة ترفع أمثلة حقيقية + قاموس لهجة + ترندات (برمز المختبر)
// - المحادثة تسحب أقرب الأمثلة لكل طلب (kb_context)
// - الأدمن يشوف ويحذف
require_once __DIR__.'/db.php';
require_once __DIR__.'/guard.php';
const KB_KINDS=['example','dialect','trend','rule'];
const KB_MAX_PER_AGENT=400;

function kb_db(){
  static $ok=false;$pdo=db();if($ok)return $pdo;
  $pdo->exec("CREATE TABLE IF NOT EXISTS kb(id INTEGER PRIMARY KEY,agent TEXT NOT NULL,kind TEXT NOT NULL,platform TEXT,text TEXT NOT NULL,why TEXT,tags TEXT,src TEXT,score INTEGER NOT NULL DEFAULT 0,created INTEGER NOT NULL,UNIQUE(agent,kind,text));
   CREATE INDEX IF NOT EXISTS kb_ag ON kb(agent,kind,created);
   CREATE TABLE IF NOT EXISTS lab_runs(id INTEGER PRIMARY KEY,created INTEGER NOT NULL,focus TEXT,added INTEGER NOT NULL DEFAULT 0,note TEXT);
   CREATE TABLE IF NOT EXISTS lab_reports(id INTEGER PRIMARY KEY,created INTEGER NOT NULL,text TEXT NOT NULL);");
  $ok=true;return $pdo;
}
function lab_token_ok(){
  $f=DATA.'/lab_token.sha';if(!is_file($f))return false;
  $t=(string)($_SERVER['HTTP_X_LAB_TOKEN']??'');
  return strlen($t)>=32&&hash_equals(trim(file_get_contents($f)),hash('sha256',$t));
}
function kb_words($s){
  $s=preg_replace('/[^\p{Arabic}\p{L}\p{N}\s#]/u',' ',mb_strtolower((string)$s));
  $s=str_replace(['أ','إ','آ','ة','ى'],['ا','ا','ا','ه','ي'],$s);
  $w=preg_split('/\s+/u',$s,-1,PREG_SPLIT_NO_EMPTY);
  return array_values(array_unique(array_filter($w,fn($x)=>mb_strlen($x)>2)));
}
// أقرب الأمثلة لطلب العميل + لهجة + ترندات: يرجع نص يتحط بعد تعليمات الموظف
function kb_context($agent,$query,$sys=''){
  try{$pdo=kb_db();}catch(Throwable $e){return '';}
  if($agent==='')return '';
  $club=$sys!==''?client_club($sys):null;
  $s=$pdo->prepare("SELECT kind,platform,text,why,tags,score,created FROM kb WHERE agent=? AND kind IN('example','rule') ORDER BY created DESC LIMIT 400");$s->execute([$agent]);$rows=$s->fetchAll();
  $q=kb_words($query);$now=time();$ex=[];$rules=[];
  foreach($rows as $r){
    if($r['kind']==='rule'){if(count($rules)<6)$rules[]=$r['text'];continue;}
    if($club&&foreign_nicks($r['text'],$club))continue; // ما نعطي تركي مثال فيه لقب نادي ثاني
    $w=kb_words($r['text'].' '.$r['tags'].' '.$r['why']);$hit=count(array_intersect($q,$w));
    $r['_s']=$hit*3+log(1+max(0,(int)$r['score']))/3-($now-(int)$r['created'])/(86400*60);
    $ex[]=$r;
  }
  usort($ex,fn($a,$b)=>$b['_s']<=>$a['_s']);$ex=array_slice($ex,0,4);
  if(count($rules)<6)foreach($pdo->query("SELECT text FROM kb WHERE agent='*' AND kind='rule' ORDER BY id DESC LIMIT 4")->fetchAll(PDO::FETCH_COLUMN) as $x)if(count($rules)<8)$rules[]=$x;
  $d=$pdo->query("SELECT text,why FROM kb WHERE agent='*' AND kind='dialect' ORDER BY RANDOM() LIMIT 8")->fetchAll();
  $t=$pdo->prepare("SELECT text FROM kb WHERE kind='trend' AND (agent='*' OR agent=?) AND created>? ORDER BY created DESC LIMIT 5");$t->execute([$agent,$now-2*86400]);$tr=$t->fetchAll();
  if(!$ex&&!$rules&&!$d&&!$tr)return '';
  $o="### من مختبر محتواك (محتوى سعودي حقيقي مدروس، يتحدّث كل يوم)\nاستلهم الآلية والإيقاع واللهجة، ولا تنسخ أي جملة منها.\n";
  if($ex){$o.="\nأمثلة نجحت فعلًا، ومع كل واحد ليش نجح:\n";foreach($ex as $i=>$r)$o.=($i+1).'. ['.($r['platform']?:'-')."] ".$r['text']."\n   ليش نجح: ".$r['why']."\n";}
  if($rules){$o.="\nقواعد تعلّمها المختبر:\n";foreach($rules as $x)$o.='- '.$x."\n";}
  if($d){$o.="\nمن قاموس اللهجة:\n";foreach($d as $r)$o.='- '.$r['text'].' — '.$r['why']."\n";}
  if($tr){$o.="\nالرائج هالأيام (استخدمه بس لو يخدم الطلب):\n";foreach($tr as $r)$o.='- '.$r['text']."\n";}
  return $o;
}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return; // مضمّن من chat.php

$m=$_SERVER['REQUEST_METHOD']??'GET';
// ===== الجولة المجدولة (برمز المختبر) =====
if(isset($_SERVER['HTTP_X_LAB_TOKEN'])){
  if(!lab_token_ok())out(403,['error'=>'token']);
  $pdo=kb_db();
  if($m==='GET'){
    $c=$pdo->query("SELECT agent,kind,COUNT(*) n,MAX(created) last FROM kb GROUP BY agent,kind")->fetchAll();
    $runs=$pdo->query("SELECT created,focus,added,note FROM lab_runs ORDER BY id DESC LIMIT 12")->fetchAll();
    $ag=clean($_GET['agent']??'',30);$recent=[];
    if($ag!==''){$s=$pdo->prepare("SELECT kind,substr(text,1,90) t FROM kb WHERE agent=? ORDER BY id DESC LIMIT 60");$s->execute([$ag]);$recent=$s->fetchAll();}
    $wk=$pdo->prepare("SELECT agent,kind,COUNT(*) n FROM kb WHERE created>? GROUP BY agent,kind");$wk->execute([time()-7*86400]);
    out(200,['counts'=>$c,'runs'=>$runs,'recent'=>$recent,'week'=>$wk->fetchAll()]);
  }
  $b=body();$a=$b['a']??'';
  if($a==='add'){
    $items=array_slice((array)($b['items']??[]),0,150);$n=0;
    $ins=$pdo->prepare('INSERT OR IGNORE INTO kb(agent,kind,platform,text,why,tags,src,score,created) VALUES(?,?,?,?,?,?,?,?,?)');
    foreach($items as $it){
      if(!is_array($it))continue;$kind=in_array($it['kind']??'',KB_KINDS,true)?$it['kind']:'example';
      $agent=clean($it['agent']??'',30);$text=clean($it['text']??'',700);$why=clean($it['why']??'',400);
      if($agent===''||mb_strlen($text)<3)continue;
      if($kind==='example'&&mb_strlen($why)<8)continue; // مثال بدون تحليل ما يدخل
      $ins->execute([$agent,$kind,clean($it['platform']??'',20),$text,$why,clean($it['tags']??'',200),clean($it['src']??'',300),max(0,min(100000000,(int)($it['score']??0))),time()]);
      $n+=$ins->rowCount();
    }
    // نحافظ على حجم معقول لكل موظف: نشيل الأقدم والأضعف
    foreach($pdo->query("SELECT agent FROM kb GROUP BY agent HAVING COUNT(*)>".KB_MAX_PER_AGENT)->fetchAll(PDO::FETCH_COLUMN) as $ag)
      $pdo->prepare("DELETE FROM kb WHERE id IN(SELECT id FROM kb WHERE agent=? ORDER BY (score>0) ASC, created ASC LIMIT (SELECT COUNT(*)-? FROM kb WHERE agent=?))")->execute([$ag,KB_MAX_PER_AGENT,$ag]);
    $pdo->prepare('INSERT INTO lab_runs(created,focus,added,note) VALUES(?,?,?,?)')->execute([time(),clean($b['focus']??'',200),$n,clean($b['note']??'',1500)]);
    out(200,['ok'=>true,'added'=>$n,'sent'=>count($items)]);
  }
  if($a==='report'){$t=clean($b['text']??'',20000);if($t==='')out(400,['error'=>'empty']);$pdo->prepare('INSERT INTO lab_reports(created,text) VALUES(?,?)')->execute([time(),$t]);out(200,['ok'=>true]);}
  out(400,['error'=>'action']);
}
// ===== الأدمن =====
$id=uid();if(!$id)out(401,['error'=>'signed_out']);if(!is_admin($id))out(403,['error'=>'forbidden']);
$pdo=kb_db();
if($m==='GET'){
  $c=$pdo->query("SELECT agent,SUM(kind='example') ex,SUM(kind='rule') ru,MAX(created) last FROM kb WHERE agent<>'*' GROUP BY agent ORDER BY ex DESC")->fetchAll();
  $g=$pdo->query("SELECT SUM(kind='dialect') dialect,SUM(kind='trend' AND created>".(time()-2*86400).") trends FROM kb WHERE agent='*'")->fetch();
  $ag=clean($_GET['agent']??'',30);
  $s=$ag!==''?$pdo->prepare("SELECT id,agent,kind,platform,text,why,src,score,created FROM kb WHERE agent=? ORDER BY id DESC LIMIT 80"):$pdo->prepare("SELECT id,agent,kind,platform,text,why,src,score,created FROM kb WHERE ?='' ORDER BY id DESC LIMIT 60");
  $s->execute([$ag]);
  $runs=$pdo->query("SELECT created,focus,added,note FROM lab_runs ORDER BY id DESC LIMIT 16")->fetchAll();
  $rep=$pdo->query("SELECT created,text FROM lab_reports ORDER BY id DESC LIMIT 1")->fetch()?:null;
  out(200,['agents'=>$c,'global'=>$g,'items'=>$s->fetchAll(),'runs'=>$runs,'report'=>$rep,'paired'=>is_file(DATA.'/lab_token.sha')]);
}
same_origin();$b=body();
if(($b['a']??'')==='del'){$pdo->prepare('DELETE FROM kb WHERE id=?')->execute([(int)($b['id']??0)]);out(200,['ok'=>true]);}
out(400,['error'=>'action']);
