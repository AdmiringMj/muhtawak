<?php
// ويبهوك واتساب: قروب العميل ↔ فريق محتواك
require __DIR__.'/lib.php';

// 1) تأكيد الويبهوك من Meta
if(($_SERVER['REQUEST_METHOD']??'')==='GET'){
  if(WA_VERIFY_TOKEN!==''&&($_GET['hub_mode']??'')==='subscribe'&&hash_equals(WA_VERIFY_TOKEN,(string)($_GET['hub_verify_token']??''))){echo $_GET['hub_challenge']??'';exit;}
  http_response_code(403);exit;
}
$raw=file_get_contents('php://input');
if(WA_APP_SECRET!==''){$sig=$_SERVER['HTTP_X_HUB_SIGNATURE_256']??'';if(!hash_equals('sha256='.hash_hmac('sha256',$raw,WA_APP_SECRET),$sig)){http_response_code(401);exit;}}
// رد سريع لـ Meta، وبعدين نشتغل
http_response_code(200);echo 'ok';
if(function_exists('fastcgi_finish_request'))fastcgi_finish_request();elseif(function_exists('litespeed_finish_request'))litespeed_finish_request();
if(WA_TOKEN===''||WA_PHONE_ID===''||ANTHROPIC_API_KEY==='')exit;
@set_time_limit(300);
$j=json_decode($raw,true)?:[];
foreach($j['entry']??[] as $e)foreach($e['changes']??[] as $c){$v=$c['value']??[];
  foreach($v['messages']??[] as $m){if(($m['type']??'')!=='text')continue;handle($m,$v);}
}

function handle($m,$v){
  $id=$m['id']??'';if($id===''||!counter('seen'.$id,1,86400*3))return; // لا نرد على نفس الرسالة مرتين
  $group=$m['group_id']??($v['group_id']??null);
  $to=$group?:($m['from']??'');if($to==='')return;
  $text=trim($m['text']['body']??'');if($text==='')return;
  if(!counter('wa'.$to,60,3600))return;
  $agents=json_decode(file_get_contents(__DIR__.'/agents.json'),true);
  $agent=null;
  foreach($agents as $a)if(preg_match('/^\s*@?'.preg_quote($a['name'],'/').'\b/u',$text)||mb_strpos($text,'@'.$a['name'])!==false){$agent=$a;break;}
  $mem=load_mem($to);
  if(!$agent){foreach($agents as $a)if($a['name']===($mem['last']??''))$agent=$a;}
  if(!$agent)$agent=$agents[array_search('أريج',array_column($agents,'name'))]??$agents[0];
  $mem['last']=$agent['name'];
  $hist=$mem['hist'][$agent['name']]??[];$hist[]=['role'=>'user','content'=>$text];$hist=array_slice($hist,-12);
  if($hist[0]['role']!=='user')array_shift($hist);
  $r=claude(system_for($agent,$mem),$hist,true,8000);
  if(isset($r['error'])){if($r['error']!=='budget')send_text($to,$group,'*'.$agent['name'].'*'."\nالفريق مضغوط شوي، أرجع لك بعد دقيقة.");return;}
  $reply=$r['text'];
  // تعلّم
  if(preg_match_all('/^\s*تعل+ّ?مت\s*:\s*(.+)$/mu',$reply,$mm)){foreach($mm[1] as $l){$mem['lessons'][$agent['name']][]=trim($l);}$mem['lessons'][$agent['name']]=array_slice(array_values(array_unique($mem['lessons'][$agent['name']])),-15);}
  $hist[]=['role'=>'assistant','content'=>$reply];$mem['hist'][$agent['name']]=array_slice($hist,-12);save_mem($to,$mem);
  // تصميم نورة: البرومبت يوصل نص جاهز للنسخ
  $reply=preg_replace('/<<<PROMPT\s*([\s\S]*?)\s*PROMPT>>>/u',"برومبت Nano Banana (انسخه في Gemini):\n$1",$reply);
  $reply=preg_replace('/^\s*تعل+ّ?مت\s*:\s*(.+)$/mu','✓ تعلّمت: $1',$reply);
  send_text($to,$group,'*'.$agent['name'].'*'."\n".$reply);

}
function system_for($a,$mem){
  $L=$mem['lessons'][$a['name']]??[];
  return 'أنت '.$a['name'].'، '.$a['role'].' في «محتواك»، فريق صنّاع محتوى سعودي، وتشتغل مع العميل في قروب واتساب. '.$a['brief']
  ."\nقواعد: اللهجة السعودية البيضاء. رد واتساب قصير وجاهز للنشر، بدون Markdown (مسموح *نجمة* للخط العريض). ابحث في الويب عن أي شي حاصل الحين أو أي اسم أو براند قبل ما تكتب، ولا تخترع معلومات. التزم بقواعد هيئة الإعلام السعودية. اليوم ".date('Y-m-d').'.'
  ."\nبعد الشغل سطر «ليش كذا:» بجملة. إذا اعترض العميل دافع عن رأيك مرة وحدة واقترح حل وسط، وإذا أصر نفّذ. إذا قال ملاحظة تنفع للجاي، اكتب بآخر ردك «تعلّمت:» والدرس كقاعدة."
  .($L?"\nملاحظات تعلّمتها من العميل (التزم فيها):\n- ".implode("\n- ",$L):'')
  .($a['name']==='نورة'?"\nتصمم عن طريق Nano Banana Pro: سطر الفكرة، ثم البرومبت بالإنجليزي بين <<<PROMPT و PROMPT>>> (4:5 افتراضيًا، النص العربي حرفيًا بين علامات تنصيص، no extra text)، ثم «ليش كذا:».":'');
}
function mem_file($to){return DATA.'/wa_'.sha1($to).'.json';}
function load_mem($to){$f=mem_file($to);return is_file($f)?(json_decode(file_get_contents($f),true)?:[]):[];}
function save_mem($to,$m){if(!is_dir(DATA))@mkdir(DATA,0750,true);file_put_contents(mem_file($to),json_encode($m,JSON_UNESCAPED_UNICODE),LOCK_EX);}
function graph($path,$payload){return http_json('https://graph.facebook.com/'.GRAPH_VERSION.'/'.$path,['Authorization: Bearer '.WA_TOKEN],$payload,60);}
function dest($to,$group){return ['messaging_product'=>'whatsapp','recipient_type'=>$group?'group':'individual','to'=>$to];}
function send_text($to,$group,$body){foreach(str_split_utf8($body,3900) as $chunk)graph(WA_PHONE_ID.'/messages',dest($to,$group)+['type'=>'text','text'=>['body'=>$chunk]]);}
function str_split_utf8($s,$n){$o=[];while(mb_strlen($s)>$n){$o[]=mb_substr($s,0,$n);$s=mb_substr($s,$n);}$o[]=$s;return $o;}
function send_image($to,$group,$bytes,$mime,$caption){
  $tmp=tempnam(sys_get_temp_dir(),'img');file_put_contents($tmp,$bytes);
  $ch=curl_init('https://graph.facebook.com/'.GRAPH_VERSION.'/'.WA_PHONE_ID.'/media');
  curl_setopt_array($ch,[CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>60,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.WA_TOKEN],CURLOPT_POSTFIELDS=>['messaging_product'=>'whatsapp','type'=>$mime,'file'=>new CURLFile($tmp,$mime,'design.png')]]);
  $r=json_decode((string)curl_exec($ch),true);curl_close($ch);@unlink($tmp);
  if(!empty($r['id']))graph(WA_PHONE_ID.'/messages',dest($to,$group)+['type'=>'image','image'=>['id'=>$r['id'],'caption'=>$caption]]);
}
