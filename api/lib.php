<?php
require __DIR__.'/config.php';
require_once __DIR__.'/safety.php';
const DATA = __DIR__.'/data';

function out($code,$arr){http_response_code($code);header('Content-Type: application/json; charset=utf-8');header('Cache-Control: no-store');echo json_encode($arr,JSON_UNESCAPED_UNICODE);exit;}
function body(){$raw=file_get_contents('php://input',false,null,0,12*1024*1024);$j=json_decode($raw?:'',true);if(!is_array($j))out(400,['error'=>'bad_json']);return $j;}
function same_origin(){ // نقبل الطلب من نفس الموقع بس
  $o=$_SERVER['HTTP_ORIGIN']??'';$h=$_SERVER['HTTP_HOST']??'';
  if($o!==''&&parse_url($o,PHP_URL_HOST)!==preg_replace('/:\d+$/','',$h))out(403,['error'=>'origin']);
  if(($_SERVER['REQUEST_METHOD']??'')!=='POST')out(405,['error'=>'method']);
}
function counter($key,$limit,$window){ // عدّاد بسيط بالملفات
  if(!is_dir(DATA))@mkdir(DATA,0750,true);
  $f=DATA.'/rl_'.sha1($key).'.json';$now=time();$fp=fopen($f,'c+');if(!$fp)return true;flock($fp,LOCK_EX);
  $d=json_decode(stream_get_contents($fp)?:'[]',true)?:[];$d=array_values(array_filter($d,fn($t)=>$t>$now-$window));
  $ok=count($d)<$limit;if($ok)$d[]=$now;ftruncate($fp,0);rewind($fp);fwrite($fp,json_encode($d));flock($fp,LOCK_UN);fclose($fp);return $ok;
}
function ip(){return $_SERVER['HTTP_CF_CONNECTING_IP']??$_SERVER['REMOTE_ADDR']??'0';}
function http_json($url,$headers,$payload,$timeout=120){
  $ch=curl_init($url);curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>$timeout,CURLOPT_HTTPHEADER=>array_merge(['Content-Type: application/json'],$headers),CURLOPT_POSTFIELDS=>json_encode($payload,JSON_UNESCAPED_UNICODE)]);
  $r=curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);$err=curl_error($ch);curl_close($ch);
  return [$code,$r===false?null:json_decode($r,true),$err?:($r===false?'':substr((string)$r,0,500))];
}

// ===== سقف الصرف الشهري =====
function spend_file(){return DATA.'/spend_'.gmdate('Y-m').'.json';}
function spent(){$f=spend_file();if(!is_file($f))return 0.0;$d=json_decode(file_get_contents($f),true);return (float)($d['usd']??0);}
function budget_ok(){return spent() < MONTHLY_BUDGET_USD - 0.5;} // نخلي هامش نص دولار
function add_spend($u,$mult=1.0){
  if(!is_array($u))return;
  $usd=$mult*(($u['input_tokens']??0)*PRICE_IN+($u['output_tokens']??0)*PRICE_OUT+($u['cache_creation_input_tokens']??0)*PRICE_CACHE_WRITE+($u['cache_read_input_tokens']??0)*PRICE_CACHE_READ)/1e6+(($u['server_tool_use']['web_search_requests']??0)*PRICE_SEARCH/$mult);
  if(!is_dir(DATA))@mkdir(DATA,0750,true);
  $fp=fopen(spend_file(),'c+');if(!$fp)return;flock($fp,LOCK_EX);
  $d=json_decode(stream_get_contents($fp)?:'{}',true)?:[];$d['usd']=round(($d['usd']??0)+$usd,6);$d['calls']=($d['calls']??0)+1;$d['updated']=gmdate('c');
  ftruncate($fp,0);rewind($fp);fwrite($fp,json_encode($d));flock($fp,LOCK_UN);fclose($fp);
}

// ===== Claude =====
function claude($system,$messages,$web=true,$maxTokens=8000,$extra=''){
  $last=[];
  $tools=$web?[['type'=>'web_search_20250305','name'=>'web_search','max_uses'=>2]]:[];
  if(!budget_ok())return ['error'=>'budget'];
  $text='';$sources=[];
  for($turn=0;$turn<4;$turn++){
    if($turn>0&&!budget_ok())break;
    // تعليمات الموظف تتخزن مؤقتًا: الرسائل اللي بعدها في نفس المحادثة تقرأها بسعر أقل بكثير
    $p=['model'=>CLAUDE_MODEL,'max_tokens'=>$maxTokens,'system'=>$system!==''?[['type'=>'text','text'=>$system,'cache_control'=>['type'=>'ephemeral']]]:[],'messages'=>$messages];
    if($extra!=='')$p['system'][]=['type'=>'text','text'=>$extra]; // أمثلة المختبر تتغير مع كل طلب، فما تدخل الكاش
    $p['system'][]=['type'=>'text','text'=>STYLE_RULES];
    $p['system'][]=['type'=>'text','text'=>SAFETY_RULES]; // دايمًا آخر شي
    if($tools)$p['tools']=$tools;
    [$code,$j,$err]=http_json('https://api.anthropic.com/v1/messages',['x-api-key: '.ANTHROPIC_API_KEY,'anthropic-version: 2023-06-01'],$p,180);
    if($code===429)return ['error'=>'rate_limited'];
    if($code!==200||!$j)return ['error'=>'upstream','detail'=>$code.' '.$err];
    add_spend($j['usage']??null);
    $lf=DATA.'/claude_log.jsonl';if(is_file($lf)&&filesize($lf)>200000)@unlink($lf);
    @file_put_contents($lf,json_encode(['t'=>gmdate('c'),'turn'=>$turn,'stop'=>$j['stop_reason']??null,'blocks'=>array_map(fn($b)=>($b['type']??'?').(isset($b['text'])?':'.mb_strlen($b['text']):''),$j['content']??[]),'usage'=>$j['usage']??null],JSON_UNESCAPED_UNICODE)."\n",FILE_APPEND|LOCK_EX);
    foreach($j['content']??[] as $b){
      if(($b['type']??'')==='text')$text.=$b['text'];
      if(($b['type']??'')==='web_search_tool_result'&&is_array($b['content']??null))foreach($b['content'] as $r)if(!empty($r['url']))$sources[$r['url']]=['url'=>$r['url'],'title'=>$r['title']??$r['url']];
    }
    $last=$j;
    if(($j['stop_reason']??'')!=='pause_turn')break;
    $messages[]=['role'=>'assistant','content'=>$j['content']]; // كمّل الدور
  }
  // لو خلص الحد قبل ما يكتب: نطلب الرد النهائي من اللي لقاه، بدون بحث جديد
  if(trim($text)===''&&budget_ok()){
    $ctx='';foreach(($last['content']??[]) as $b){if(($b['type']??'')==='web_search_tool_result'&&is_array($b['content']??null))foreach($b['content'] as $r)$ctx.='- '.($r['title']??'').' ('.($r['url']??'').")\n";}
    $m2=$messages;$lastU=count($m2)-1;
    $m2[]=['role'=>'assistant','content'=>'بحثت ولقيت هالمصادر:'."\n".($ctx?:'-')];
    $m2[]=['role'=>'user','content'=>'اكتب الرد النهائي الحين مباشرة، جاهز للنشر، بدون بحث إضافي وبدون مقدمات.'];
    [$code,$j2,$err]=http_json('https://api.anthropic.com/v1/messages',['x-api-key: '.ANTHROPIC_API_KEY,'anthropic-version: 2023-06-01'],['model'=>CLAUDE_MODEL,'max_tokens'=>$maxTokens,'system'=>$system.($extra!==''?"\n\n".$extra:'')."\n\n".STYLE_RULES."\n\n".SAFETY_RULES,'messages'=>$m2],180);
    if($code===200&&$j2){add_spend($j2['usage']??null);foreach($j2['content']??[] as $b)if(($b['type']??'')==='text')$text.=$b['text'];}
  }
  if(trim($text)==='')return ['error'=>'empty'];
  return ['text'=>saudi_words(trim($text)),'sources'=>array_values($sources)];
}


// ===== Batch (نص السعر): للمكتبة الأسبوعية =====
function batch_create($requests){
  [$code,$j,$err]=http_json('https://api.anthropic.com/v1/messages/batches',['x-api-key: '.ANTHROPIC_API_KEY,'anthropic-version: 2023-06-01'],['requests'=>$requests],60);
  return $code===200&&!empty($j['id'])?$j:null;
}
function batch_get($id){
  $ch=curl_init('https://api.anthropic.com/v1/messages/batches/'.rawurlencode($id));
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>30,CURLOPT_HTTPHEADER=>['x-api-key: '.ANTHROPIC_API_KEY,'anthropic-version: 2023-06-01']]);
  $r=curl_exec($ch);curl_close($ch);return json_decode((string)$r,true);
}
function batch_results($url){
  $ch=curl_init($url);
  curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>['x-api-key: '.ANTHROPIC_API_KEY,'anthropic-version: 2023-06-01']]);
  $r=(string)curl_exec($ch);curl_close($ch);$out=[];
  foreach(explode("\n",trim($r)) as $line){$j=json_decode($line,true);if($j)$out[]=$j;}
  return $out;
}
