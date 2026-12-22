<?php
// تسجيل جهاز للإشعارات
require __DIR__.'/db.php';
same_origin();
if(!counter('dv'.ip(),30,3600))out(429,['error'=>'rate_limited']);
$b=body();$t=(string)($b['token']??'');
if(!preg_match('/^[a-f0-9]{64,200}$/',$t))out(400,['error'=>'token']);
if(!empty($b['remove'])){db()->prepare('DELETE FROM devices WHERE token=?')->execute([$t]);out(200,['ok'=>true]);}
$agents=array_values(array_filter(array_map(fn($a)=>clean($a,30),array_slice((array)($b['agents']??[]),0,6))));
db()->prepare('INSERT INTO devices(token,account_id,type,nick,agents,updated) VALUES(?,?,?,?,?,?) ON CONFLICT(token) DO UPDATE SET account_id=excluded.account_id,type=excluded.type,nick=excluded.nick,agents=excluded.agents,updated=excluded.updated')
  ->execute([$t,uid()?:null,clean($b['type']??'',20),clean($b['nick']??'',30),json_encode($agents,JSON_UNESCAPED_UNICODE),time()]);
out(200,['ok'=>true]);
