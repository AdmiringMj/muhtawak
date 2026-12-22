<?php
// بلاغ عن رد، أو رسالة دعم
require __DIR__.'/db.php';
same_origin();
if(!counter('rp'.ip(),8,3600))out(429,['error'=>'rate_limited']);
$b=body();$kind=($b['kind']??'')==='content'?'content':'support';$text=clean($b['text']??'',2000);
if($text==='')out(400,['error'=>'text']);
db()->prepare('INSERT INTO reports(account_id,kind,email,agent,text,created) VALUES(?,?,?,?,?,?)')->execute([uid()?:null,$kind,clean($b['email']??'',120),clean($b['agent']??'',30),$text,time()]);
out(200,['ok'=>true]);
