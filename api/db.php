<?php
// قاعدة بيانات الحسابات (SQLite) والجلسات
require_once __DIR__.'/lib.php';
defined('SITE_URL')||define('SITE_URL','https://muhtwak.cc');
defined('MAIL_FROM')||define('MAIL_FROM','no-reply@muhtwak.cc');
defined('MAIL_NAME')||define('MAIL_NAME','محتواك');
defined('TRIAL_MESSAGES')||define('TRIAL_MESSAGES',3);
defined('ADMIN_EMAILS')||define('ADMIN_EMAILS','');

function db(){
  static $pdo=null;if($pdo)return $pdo;
  if(!is_dir(DATA))@mkdir(DATA,0750,true);
  $pdo=new PDO('sqlite:'.DATA.'/muhtawak.sqlite');
  $pdo->setAttribute(PDO::ATTR_ERRMODE,PDO::ERRMODE_EXCEPTION);
  $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE,PDO::FETCH_ASSOC);
  $pdo->exec('PRAGMA journal_mode=WAL;PRAGMA foreign_keys=ON;PRAGMA busy_timeout=5000;');
  $pdo->exec("CREATE TABLE IF NOT EXISTS accounts(id INTEGER PRIMARY KEY,email TEXT UNIQUE NOT NULL,pass TEXT NOT NULL,brand TEXT NOT NULL,phone TEXT,profile TEXT NOT NULL DEFAULT '{}',created INTEGER NOT NULL);
   CREATE TABLE IF NOT EXISTS work(id INTEGER PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,agent TEXT,request TEXT,reply TEXT,created INTEGER NOT NULL);
   CREATE INDEX IF NOT EXISTS work_acc ON work(account_id,created);
   CREATE TABLE IF NOT EXISTS tokens(id INTEGER PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,kind TEXT NOT NULL,hash TEXT UNIQUE NOT NULL,expires INTEGER NOT NULL,used INTEGER NOT NULL DEFAULT 0);
   CREATE TABLE IF NOT EXISTS trials(ip TEXT PRIMARY KEY,agent TEXT NOT NULL,used INTEGER NOT NULL DEFAULT 0,created INTEGER NOT NULL);
   CREATE TABLE IF NOT EXISTS lessons(id INTEGER PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,agent TEXT NOT NULL,lesson TEXT NOT NULL,created INTEGER NOT NULL,UNIQUE(account_id,agent,lesson));
   CREATE TABLE IF NOT EXISTS reports(id INTEGER PRIMARY KEY,account_id INTEGER REFERENCES accounts(id) ON DELETE CASCADE,kind TEXT NOT NULL,email TEXT,agent TEXT,text TEXT NOT NULL,created INTEGER NOT NULL);
   CREATE TABLE IF NOT EXISTS daily(day TEXT PRIMARY KEY,data TEXT NOT NULL,created INTEGER NOT NULL);
   CREATE TABLE IF NOT EXISTS devices(token TEXT PRIMARY KEY,account_id INTEGER REFERENCES accounts(id) ON DELETE CASCADE,type TEXT,nick TEXT,agents TEXT,sent TEXT NOT NULL DEFAULT '',updated INTEGER NOT NULL);
   CREATE TABLE IF NOT EXISTS iap(orig TEXT PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,tx TEXT NOT NULL,product TEXT,env TEXT,expires INTEGER NOT NULL,updated INTEGER NOT NULL);");
  $cols=array_column($pdo->query('PRAGMA table_info(accounts)')->fetchAll(),'name');
  if(!in_array('verified',$cols,true))$pdo->exec('ALTER TABLE accounts ADD COLUMN verified INTEGER NOT NULL DEFAULT 0');
  if(!in_array('plan',$cols,true))$pdo->exec("ALTER TABLE accounts ADD COLUMN plan TEXT NOT NULL DEFAULT 'none'");
  if(!in_array('sub_requested',$cols,true))$pdo->exec('ALTER TABLE accounts ADD COLUMN sub_requested INTEGER NOT NULL DEFAULT 0');
  foreach(['plan_since'=>'INTEGER NOT NULL DEFAULT 0','plan_used'=>'INTEGER NOT NULL DEFAULT 0','plan_agents'=>"TEXT NOT NULL DEFAULT '[]'",'sub_plan'=>"TEXT NOT NULL DEFAULT ''"] as $c=>$def)if(!in_array($c,$cols,true))$pdo->exec("ALTER TABLE accounts ADD COLUMN $c $def");
  if(!in_array('plan_end',$cols,true))$pdo->exec('ALTER TABLE accounts ADD COLUMN plan_end INTEGER NOT NULL DEFAULT 0'); // نهاية اشتراك آبل
  return $pdo;
}
// رموز التأكيد واستعادة كلمة المرور: نحفظ بصمتها بس
function make_token($id,$kind,$ttl){$t=bin2hex(random_bytes(32));db()->prepare('DELETE FROM tokens WHERE account_id=? AND kind=?')->execute([$id,$kind]);db()->prepare('INSERT INTO tokens(account_id,kind,hash,expires) VALUES(?,?,?,?)')->execute([$id,$kind,hash('sha256',$t),time()+$ttl]);return $t;}
function use_token($t,$kind){if(!preg_match('/^[a-f0-9]{64}$/',(string)$t))return 0;$s=db()->prepare('SELECT id,account_id FROM tokens WHERE hash=? AND kind=? AND used=0 AND expires>?');$s->execute([hash('sha256',$t),$kind,time()]);$r=$s->fetch();if(!$r)return 0;db()->prepare('UPDATE tokens SET used=1 WHERE id=?')->execute([$r['id']]);return (int)$r['account_id'];}
function send_mail($to,$subject,$title,$text,$btn,$url,$foot){
  $e=fn($s)=>htmlspecialchars($s,ENT_QUOTES,'UTF-8');
  $html='<!DOCTYPE html><html lang="ar" dir="rtl"><body style="margin:0;background:#FFF0F5;font-family:Tahoma,Arial,sans-serif;color:#1F1414"><div style="max-width:520px;margin:0 auto;padding:32px 20px"><div style="font-size:26px;color:#C2004E;margin-bottom:18px">محتواك</div><div style="background:#fff;border-radius:24px;padding:28px"><h1 style="margin:0 0 12px;font-size:24px;font-weight:normal">'.$e($title).'</h1><p style="margin:0 0 22px;font-size:16px;line-height:1.8;color:#7A3D57">'.$e($text).'</p><a href="'.$e($url).'" style="display:inline-block;background:#C2004E;color:#fff;text-decoration:none;border-radius:999px;padding:14px 26px;font-size:17px">'.$e($btn).'</a><p style="margin:22px 0 0;font-size:13px;color:#7A3D57;line-height:1.7">'.$e($foot).'<br><span dir="ltr" style="word-break:break-all">'.$e($url).'</span></p></div></div></body></html>';
  $plain=$title."\n\n".$text."\n\n".$btn.': '.$url."\n\n".$foot;
  $b='mk'.bin2hex(random_bytes(8));
  $body="--$b\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($plain))."--$b\r\nContent-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n".chunk_split(base64_encode($html))."--$b--";
  $h="From: =?UTF-8?B?".base64_encode(MAIL_NAME)."?= <".MAIL_FROM.">\r\nMIME-Version: 1.0\r\nContent-Type: multipart/alternative; boundary=\"$b\"";
  if(defined('MAIL_TEST')){file_put_contents(DATA.'/mail_'.time().'_'.mt_rand().'.txt',$to."\n".$subject."\n".$url);return true;}
  return @mail($to,'=?UTF-8?B?'.base64_encode($subject).'?=',$body,$h,'-f'.MAIL_FROM);
}
function mail_verify($id,$email){$t=make_token($id,'verify',7*86400);return send_mail($email,'أكّد إيميلك في محتواك','أكّد إيميلك','ضغطة وحدة ونتأكد إن الإيميل لك، عشان نقدر نرجّع لك حسابك لو نسيت كلمة المرور.','أكّد الإيميل',SITE_URL.'/api/account.php?a=verify&t='.$t,'إذا ما سجّلت في محتواك، تجاهل الرسالة. الرابط يشتغل ٧ أيام.');}
function sess(){
  if(session_status()===PHP_SESSION_ACTIVE)return;
  $dir=DATA.'/sess';if(!is_dir($dir))@mkdir($dir,0700,true);
  session_save_path($dir);
  ini_set('session.gc_maxlifetime',(string)(30*86400));ini_set('session.use_strict_mode','1');
  $https=(!empty($_SERVER['HTTPS'])&&$_SERVER['HTTPS']!=='off')||(($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https');
  session_name('mk_sess');
  session_set_cookie_params(['lifetime'=>30*86400,'path'=>'/','secure'=>$https,'httponly'=>true,'samesite'=>'Lax']);
  session_start();
}
function uid(){sess();return (int)($_SESSION['uid']??0);}
function clean($s,$max){$s=trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',(string)$s));return mb_substr($s,0,$max);}
const PROFILE_KEYS=['name'=>80,'type'=>20,'typeLabel'=>40,'city'=>60,'what'=>400,'audience'=>300,'tone'=>60,'handles'=>200,'avoid'=>300,'colors'=>80,'website'=>120];
function clean_profile($p){$o=[];if(!is_array($p))return $o;foreach(PROFILE_KEYS as $k=>$m)if(isset($p[$k])&&is_scalar($p[$k])){$v=clean($p[$k],$m);if($v!=='')$o[$k]=$v;}return $o;}

// ===== الاشتراك والتجربة المجانية =====
function account_plan($id){if(!$id)return 'none';$s=db()->prepare('SELECT plan FROM accounts WHERE id=?');$s->execute([$id]);return (string)($s->fetchColumn()?:'none');}
function is_admin($id){if(!$id||ADMIN_EMAILS==='')return false;$s=db()->prepare('SELECT email FROM accounts WHERE id=?');$s->execute([$id]);$e=mb_strtolower((string)$s->fetchColumn());return $e!==''&&in_array($e,array_map('trim',explode(',',mb_strtolower(ADMIN_EMAILS))),true);}
function trial_status(){$s=db()->prepare('SELECT agent,used FROM trials WHERE ip=?');$s->execute([ip()]);$r=$s->fetch();return $r?['agent'=>$r['agent'],'left'=>max(0,TRIAL_MESSAGES-(int)$r['used'])]:['agent'=>null,'left'=>TRIAL_MESSAGES];}
// ===== الباقات: السعر بالريال، الردود لكل ٣٠ يوم، وعدد الموظفين (0 = الكل) =====
const PLANS=['start'=>['name'=>'البداية','price'=>99,'replies'=>150,'agents'=>1],
  'team'=>['name'=>'الفريق','price'=>299,'replies'=>600,'agents'=>12], // ١٢ عشان فريقك وموظفين الاستوديو
  'agency'=>['name'=>'الوكالة','price'=>799,'replies'=>2000,'agents'=>0]];
const PLAN_DAYS=30;
// 'pro' = مفتوح بدون حدود (لصاحب الموقع)
function plan_info($id){
  $none=['plan'=>'none','used'=>0,'limit'=>0,'agents'=>[],'ends'=>0];if(!$id)return $none;
  $s=db()->prepare('SELECT plan,plan_since,plan_used,plan_agents,plan_end FROM accounts WHERE id=?');$s->execute([$id]);$r=$s->fetch();if(!$r)return $none;
  if($r['plan']==='pro')return ['plan'=>'pro']+$none;
  if(!isset(PLANS[$r['plan']]))return $none;
  return ['plan'=>$r['plan'],'used'=>(int)$r['plan_used'],'limit'=>PLANS[$r['plan']]['replies'],'agents'=>json_decode($r['plan_agents'],true)?:[],'ends'=>(int)$r['plan_end']?:(int)$r['plan_since']+PLAN_DAYS*86400];
}
// يحجز رد قبل ما نصرف على Claude، ويرجّع null أو كود المنع
function plan_take($id,$agent){
  $db=db();$db->exec('BEGIN IMMEDIATE');
  $i=plan_info($id);$err=null;$max=PLANS[$i['plan']]['agents']??0;
  if($i['ends']<time())$err='plan_expired';
  elseif($i['used']>=$i['limit'])$err='plan_limit';
  elseif($max&&!in_array($agent,$i['agents'],true)&&count($i['agents'])>=$max)$err='plan_agent';
  if(!$err){$a=$i['agents'];if(!in_array($agent,$a,true))$a[]=$agent;$db->prepare('UPDATE accounts SET plan_used=plan_used+1,plan_agents=? WHERE id=?')->execute([json_encode(array_slice($a,0,60),JSON_UNESCAPED_UNICODE),$id]);}
  $db->exec('COMMIT');return $err;
}
// لو فشل الرد نرجّعه للرصيد
function plan_refund($id){db()->prepare('UPDATE accounts SET plan_used=MAX(0,plan_used-1) WHERE id=?')->execute([$id]);}
// يرجّع null إذا مسموح، أو كود المنع
function trial_check($agent){
  $t=trial_status();
  if($t['agent']!==null&&$t['agent']!==$agent)return 'trial_agent';
  if($t['left']<=0)return 'trial_done';
  return null;
}
function trial_use($agent){
  db()->prepare('INSERT INTO trials(ip,agent,used,created) VALUES(?,?,1,?) ON CONFLICT(ip) DO UPDATE SET used=used+1')->execute([ip(),$agent,time()]);
}
