<?php
// رسالة اليوم من الفريق: طلب واحد لـ Claude باليوم لكل الأنشطة (عشان التكلفة)
require_once __DIR__.'/db.php';
const DAILY_TYPES=['cafe'=>'مطعم أو كافيه','store'=>'متجر إلكتروني','realestate'=>'عقار','creator'=>'صانع محتوى','sport'=>'نادي أو رياضة','events'=>'فعاليات وترفيه','corp'=>'شركة أو جهة حكومية','media'=>'إعلام وأخبار','edu'=>'تعليم وأطفال','podcast'=>'بودكاست','other'=>'مشروع عام'];
function riyadh_day($offset=0){$d=new DateTime('now',new DateTimeZone('Asia/Riyadh'));if($offset)$d->modify("$offset day");return $d->format('Y-m-d');}
// يرجّع [نوع => رسالة] أو [] لو ما فيه
function daily_messages(){
  $day=riyadh_day();$pdo=db();
  $s=$pdo->prepare('SELECT data FROM daily WHERE day=?');$s->execute([$day]);$r=$s->fetchColumn();
  if($r!==false)return json_decode($r,true)?:[];
  if(ANTHROPIC_API_KEY===''||!budget_ok())return [];
  if(!is_dir(DATA))@mkdir(DATA,0750,true);
  $lock=fopen(DATA.'/daily.lock','c');if(!$lock||!flock($lock,LOCK_EX|LOCK_NB))return [];
  $s->execute([$day]);$r=$s->fetchColumn();
  // محاولتين باليوم بالكثير حتى لو فشل
  if($r===false&&counter('daily'.$day,2,86400)){
    $tom=riyadh_day(1);
    $sys='أنت فريق صنّاع محتوى سعودي يرسل رسالة واتساب قصيرة لصاحب مشروع. ابحث في النت عن أهم شي يصير في السعودية بكرا ('.$tom.') أو خلال يومين: مباراة كبيرة، يوم وطني أو عالمي، حدث أو موسم، ترند. '
      .'لا تذكر أي مباراة أو موعد أو خبر إلا إذا لقيته في البحث بتاريخ مطابق. إذا ما لقيت شي مؤكد، اكتب فكرة ذكية مرتبطة بيوم الأسبوع ووقت السنة بدون ما تدّعي حدث. لا سياسة ولا دين ولا أخبار حزينة.';
    $list='';foreach(DAILY_TYPES as $k=>$n)$list.="$k = $n\n";
    $ask="اليوم $day. اكتب رسالة وحدة لكل نشاط من هذي:\n$list\nكل رسالة: تبدأ بـ«ترا يا {name}» أو صيغة قريبة، وفيها {name} مرة وحدة، وش اللي بيصير بكرا، ووش ينزّل بالضبط (فكرة محددة تناسب النشاط)، من سطرين لثلاثة، بلهجة سعودية بيضاء، بدون markdown وبدون روابط.\nرجّع JSON فقط، مفاتيحه أسماء الأنشطة بالإنجليزي.";
    $res=claude($sys,[['role'=>'user','content'=>$ask]],true,3000);
    $out=[];
    if(isset($res['text'])&&preg_match('/\{.*\}/su',preg_replace('/\{name\}/','@@N@@',$res['text']),$m)){
      $j=json_decode($m[0],true);
      if(is_array($j))foreach(DAILY_TYPES as $k=>$n)if(!empty($j[$k])&&is_string($j[$k]))$out[$k]=clean(str_replace('@@N@@','{name}',$j[$k]),500);
    }
    if($out){$pdo->prepare('INSERT OR REPLACE INTO daily(day,data,created) VALUES(?,?,?)')->execute([$day,json_encode($out,JSON_UNESCAPED_UNICODE),time()]);$r=json_encode($out,JSON_UNESCAPED_UNICODE);}
  }
  flock($lock,LOCK_UN);fclose($lock);
  return $r===false?[]:(json_decode($r,true)?:[]);
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;

require_once __DIR__.'/push.php';
if(PHP_SAPI==='cli'){ // الجدولة اليومية في cPanel: نجهّز الرسائل ونرسل الإشعارات
  $m=daily_messages();echo 'messages: '.count($m)."\n";echo 'pushed: '.push_daily($m)."\n";exit;
}
if(!counter('dl'.ip(),40,3600))out(429,['error'=>'rate_limited']);
$type=(string)($_GET['type']??'other');if(!isset(DAILY_TYPES[$type]))$type='other';
$m=daily_messages();
out(200,['day'=>riyadh_day(),'text'=>$m[$type]??null]);
