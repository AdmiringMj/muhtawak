<?php
require_once __DIR__.'/db.php';
require_once __DIR__.'/guard.php';
require_once __DIR__.'/kb.php';
// تصحيح إملائي ثابت: «يخذ» ← «ياخذ» (وكذلك تاخذ وناخذ مع السوابق واللواحق)
function fix_spelling($t){
  return preg_replace('/(?<![\p{Arabic}])((?:[وف])?(?:[بهح])?[يتن])خذ(?=(?:ها|هم|ه|ك|كم|ني|نا|ون|ين|وا|ي)?(?![\p{Arabic}]))/u','$1اخذ',$t)??$t;
}
if(($_SERVER['REQUEST_METHOD']??'')==='GET'){ // حالة التجربة والاشتراك
  $id=uid();$plan=account_plan($id);out(200,['plan'=>$plan,'signed_in'=>(bool)$id,'trial'=>$plan==='pro'?null:trial_status(),'per_trial'=>TRIAL_MESSAGES]);
}
same_origin();
if(ANTHROPIC_API_KEY==='')out(503,['error'=>'not_configured']);
if(!budget_ok())out(402,['error'=>'budget']);
if(!counter('c'.ip(),CHAT_PER_HOUR,3600)||!counter('c_all',CHAT_PER_DAY_TOTAL,86400))out(429,['error'=>'rate_limited']);
$b=body();$msgs=$b['messages']??null;
$agentName=clean($b['agent']??'',30);
$paid=account_plan(uid())==='pro';
if(!$paid){$block=trial_check($agentName);if($block){$t=trial_status();out(402,['error'=>$block,'trial'=>$t]);}}
if(!is_array($msgs)||!$msgs||count($msgs)>40)out(400,['error'=>'bad_messages']);
$clean=[];$total=0;
foreach($msgs as $m){$r=($m['role']??'')==='assistant'?'assistant':'user';$c=(string)($m['content']??'');$total+=mb_strlen($c);$clean[]=['role'=>$r,'content'=>$c];}
if($total>120000)out(413,['error'=>'too_long']);
// أول رسالة فيها تعليمات الموظف + الطلب، نفصل التعليمات للـ system
$first=$clean[0]['content'];$sys='';
if(($k=mb_strpos($first,"\n\n---\nطلب العميل:\n"))!==false){$sys=mb_substr($first,0,$k);$clean[0]['content']=mb_substr($first,$k+mb_strlen("\n\n---\nطلب العميل:\n"));}
// صور مرفقة على آخر رسالة
$imgs=array_slice((array)($b['images']??[]),0,2);
if($imgs){$last=count($clean)-1;$parts=[];foreach($imgs as $i){if(!is_string($i)||strlen($i)>8e6)continue;$parts[]=['type'=>'image','source'=>['type'=>'base64','media_type'=>'image/jpeg','data'=>$i]];}$parts[]=['type'=>'text','text'=>$clean[$last]['content']];$clean[$last]['content']=$parts;}
// أمثلة المختبر: أقرب محتوى حقيقي مدروس لهالطلب
$lastTxt=$clean[count($clean)-1]['content'];if(is_array($lastTxt))$lastTxt=end($lastTxt)['text']??'';
$kb=$sys!==''?kb_context($agentName,$lastTxt.' '.mb_substr($clean[0]['content']??'',0,400),$sys):'';
$r=claude($sys,$clean,!empty($b['webSearch']),8000,$kb);
if(!isset($r['error']))$r=guard_club_reply($sys,$clean,$r);
if(!isset($r['error']))$r['text']=fix_spelling($r['text']);
// حفظ الشغل في حساب البراند لو مسجّل
if(!isset($r['error'])&&($id=uid())){
  try{
    $agent=clean($b['agent']??'',30);$req=$clean[count($clean)-1]['content'];if(is_array($req)){$req=end($req)['text']??'';}
    db()->prepare('INSERT INTO work(account_id,agent,request,reply,created) VALUES(?,?,?,?,?)')->execute([$id,$agent,clean($req,2000),clean($r['text'],12000),time()]);
    if($agent!==''&&preg_match_all('/^\s*تعل+ّ?مت\s*:\s*(.+)$/mu',$r['text'],$mm))foreach($mm[1] as $ln)db()->prepare('INSERT OR IGNORE INTO lessons(account_id,agent,lesson,created) VALUES(?,?,?,?)')->execute([$id,$agent,clean(str_replace(['«','»'],'',$ln),200),time()]);
  }catch(Throwable $e){}
}
if(isset($r['error']))out($r['error']==='rate_limited'?429:($r['error']==='budget'?402:502),['error'=>$r['error']]);
if(!$paid){trial_use($agentName);$r['trial']=trial_status();}
out(200,$r);
