<?php
require __DIR__.'/lib.php';
same_origin();
if(ANTHROPIC_API_KEY==='')out(503,['error'=>'not_configured']);
if(!budget_ok())out(402,['error'=>'budget']);
if(!counter('c'.ip(),CHAT_PER_HOUR,3600)||!counter('c_all',CHAT_PER_DAY_TOTAL,86400))out(429,['error'=>'rate_limited']);
$b=body();$msgs=$b['messages']??null;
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
$r=claude($sys,$clean,!empty($b['webSearch']));
if(isset($r['error']))out($r['error']==='rate_limited'?429:($r['error']==='budget'?402:502),['error'=>$r['error']]);
out(200,$r);
