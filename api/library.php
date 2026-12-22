<?php
// مكتبة الأسبوع: تتولد مرة بالأسبوع بالجملة (Batch بنص السعر)، والزوار يتصفحونها مجانًا
require __DIR__.'/db.php';
const LIB=DATA.'/library.json';const LIB_JOB=DATA.'/library_job.json';const LIB_TICK=DATA.'/library_tick';
const SECTORS=[
 'cafe'=>['مطعم أو كافيه','أريج'],'store'=>['متجر أو منتج','لمى'],'realestate'=>['عقار','ياسر'],'creator'=>['صانع محتوى','فهد'],
 'sport'=>['نادي أو رياضة','تركي'],'events'=>['فعاليات وسياحة','لين'],'corp'=>['شركة أو جهة','خالد'],'media'=>['حساب أخبار','سارة'],
 'edu'=>['تعليم وتدريب','حمد'],'other'=>['مشروع ثاني','لمى'],
];
function lib_read(){return is_file(LIB)?(json_decode(file_get_contents(LIB),true)?:null):null;}
function lib_tick(){
  if(ANTHROPIC_API_KEY==='')return;
  if(is_file(LIB_TICK)&&filemtime(LIB_TICK)>time()-600)return; // نفحص كل ١٠ دقايق بالكثير
  @touch(LIB_TICK);
  $job=is_file(LIB_JOB)?json_decode(file_get_contents(LIB_JOB),true):null;
  if($job){
    $b=batch_get($job['id']);
    if(($b['processing_status']??'')!=='ended'){if(time()-($job['t']??0)>2*86400)@unlink(LIB_JOB);return;}
    $agents=json_decode(file_get_contents(__DIR__.'/agents.json'),true);$items=[];
    foreach(batch_results($b['results_url']) as $r){
      $sec=$r['custom_id']??'';$m=$r['result']['message']??null;if(!$m)continue;
      add_spend($m['usage']??null,0.5);
      $txt='';foreach($m['content']??[] as $c)if(($c['type']??'')==='text')$txt.=$c['text'];
      if(preg_match('/\\[[\\s\\S]*\\]/u',$txt,$mm)){$arr=json_decode($mm[0],true);if(is_array($arr)){$clean=[];foreach($arr as $x){if(!is_array($x)||empty($x['text']))continue;$clean[]=['type'=>clean($x['type']??'',20),'title'=>clean($x['title']??'',80),'text'=>clean($x['text'],1200)];}if($clean)$items[$sec]=['label'=>SECTORS[$sec][0]??$sec,'agent'=>SECTORS[$sec][1]??'','items'=>$clean];}}
    }
    if($items)file_put_contents(LIB,json_encode(['built'=>time(),'week'=>$job['week'],'sectors'=>$items],JSON_UNESCAPED_UNICODE),LOCK_EX);
    @unlink(LIB_JOB);return;
  }
  $lib=lib_read();
  if($lib&&($lib['built']??0)>time()-7*86400)return;
  if(!budget_ok())return;
  $agents=json_decode(file_get_contents(__DIR__.'/agents.json'),true);$by=[];foreach($agents as $a)$by[$a['name']]=$a;
  $week=date('Y-m-d');$reqs=[];
  foreach(SECTORS as $sec=>[$label,$name]){
    $a=$by[$name]??['name'=>$name,'role'=>'','brief'=>''];
    $sys='أنت '.$a['name'].'، '.$a['role'].' في «محتواك»، فريق صنّاع محتوى سعودي. '.$a['brief']."\nقواعد: اللهجة السعودية البيضاء، جاهز للنشر، بدون Markdown، التنوين على الحرف قبل الألف (مجانًا)، التزم بقواعد هيئة الإعلام السعودية، ولا تخترع أرقام أو أخبار.";
    $user='اليوم '.$week.'. اكتب «مكتبة الأسبوع» لقطاع: '.$label.'. ١٢ قطعة جاهزة للنشر هذا الأسبوع في السعودية، مربوطة بالموسم والطقس والمناسبات المعروفة لهالفترة، ومتنوعة: كابشنات، تغريدات، أفكار ريلز، أسئلة تفاعلية. اكتبها بحيث تنفع لأي براند في القطاع، وحط ‹البراند› مكان الاسم. لا تذكر نتائج أو أخبار محددة ما تعرفها يقينًا. رجّع JSON فقط بدون أي كلام قبله أو بعده: [{"type":"كابشن|تغريدة|فكرة ريلز|سؤال تفاعلي","title":"عنوان قصير","text":"النص"}]';
    $reqs[]=['custom_id'=>$sec,'params'=>['model'=>CLAUDE_MODEL,'max_tokens'=>5000,'system'=>$sys."\n\n".STYLE_RULES."\n\n".SAFETY_RULES,'messages'=>[['role'=>'user','content'=>$user]]]];
  }
  $b=batch_create($reqs);
  if($b)file_put_contents(LIB_JOB,json_encode(['id'=>$b['id'],'t'=>time(),'week'=>$week]),LOCK_EX);
}
lib_tick();
$lib=lib_read();
header('Cache-Control: public, max-age=300');
out(200,$lib?:['building'=>true]);
