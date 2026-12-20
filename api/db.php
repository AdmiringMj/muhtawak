<?php
// قاعدة بيانات الحسابات (SQLite) والجلسات
require_once __DIR__.'/lib.php';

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
   CREATE TABLE IF NOT EXISTS lessons(id INTEGER PRIMARY KEY,account_id INTEGER NOT NULL REFERENCES accounts(id) ON DELETE CASCADE,agent TEXT NOT NULL,lesson TEXT NOT NULL,created INTEGER NOT NULL,UNIQUE(account_id,agent,lesson));");
  return $pdo;
}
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
