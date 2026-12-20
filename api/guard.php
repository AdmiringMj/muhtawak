<?php
// حارس الألقاب: إذا العميل نادي، ما نسمح بلقب نادي ثاني في الرد
const CLUB_NICKS=[
 'الهلال'=>['الزعيم','زعماء'],'النصر'=>['العالمي','فارس نجد'],'الاتحاد'=>['العميد','النمور','نمورنا'],
 'الأهلي'=>['الراقي','قلعة الكؤوس'],'القادسية'=>['الفرسان','فرساننا','فرسان'],'الاتفاق'=>['فارس الدهناء'],
 'الشباب'=>['الليوث','ليوث','ليوثنا','العرين','شيخ الأندية'],'التعاون'=>['الذئاب','ذيابه','سكري القصيم','نحن_الذئاب'],
 'الفتح'=>['النموذجي'],'الخليج'=>['الدانة'],'الفيحاء'=>['الفهود'],'الرياض'=>['مدرسة الوسطى'],
 'ضمك'=>['فارس الجنوب'],'الحزم'=>['حزم_الصمود','حزم الصمود'],'الخلود'=>['بين_أهلنا'],'النجمة'=>['نجمة_عنيزة'],
];
function client_club($sys){
  if(mb_strpos($sys,'النوع: نادي أو رياضة')===false)return null;
  if(!preg_match('/المشروع: ([^.]+)\./u',$sys,$m))return null;
  foreach(array_keys(CLUB_NICKS) as $c)if(mb_strpos($m[1],$c)!==false)return $c;
  foreach(['الأخدود','نيوم'] as $c)if(mb_strpos($m[1],$c)!==false)return $c;
  return null;
}
function foreign_nicks($text,$club){
  $hits=[];
  foreach(CLUB_NICKS as $c=>$ns){if($c===$club)continue;foreach($ns as $n)if(mb_strpos($text,$n)!==false)$hits[$n]=$c;}
  // كلمة "فرسان" داخل "فارس" ما تنحسب؛ ونشيل التكرار لو لقب داخل لقب
  return $hits;
}
function guard_club_reply($sys,$msgs,$r){
  $club=client_club($sys);if(!$club||empty($r['text']))return $r;
  $hits=foreign_nicks($r['text'],$club);if(!$hits)return $r;
  $list=[];foreach($hits as $n=>$c)$list[]='«'.$n.'» لقب '.$c;
  $fix=$msgs;$fix[]=['role'=>'assistant','content'=>$r['text']];
  $fix[]=['role'=>'user','content'=>'مراجعة قبل النشر: كتبت '.implode('، ',$list).'، ونحن '.$club.'. هذا خطأ ما ينقبل. أعد نفس الرد بالضبط، وصحّح هذا بس: احذف أي لقب أو هاشتاق مو لنا، وإذا تقصد المنافس اكتب اسمه الرسمي. لا تضيف ولا تشرح شي ثاني.'];
  $r2=claude($sys,$fix,false,4000);
  if(empty($r2['error'])&&!foreign_nicks($r2['text'],$club))return ['text'=>$r2['text'],'sources'=>$r['sources']??[]];
  // آخر حل: نشيل السطور اللي فيها اللقب
  $lines=array_filter(explode("\n",$r['text']),function($l)use($club){return !foreign_nicks($l,$club);});
  return ['text'=>trim(implode("\n",$lines)),'sources'=>$r['sources']??[]];
}
