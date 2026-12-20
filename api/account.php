<?php
require __DIR__.'/db.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET'){
  $id=uid();if(!$id)out(401,['error'=>'signed_out']);
  $a=db()->prepare('SELECT email,brand,phone,profile,created FROM accounts WHERE id=?');$a->execute([$id]);$acc=$a->fetch();
  if(!$acc){session_destroy();out(401,['error'=>'signed_out']);}
  $prof=json_decode($acc['profile'],true)?:[];unset($acc['profile']);
  $m=strtotime(gmdate('Y-m-01'));
  $q=db()->prepare('SELECT COUNT(*) n, COUNT(DISTINCT agent) a FROM work WHERE account_id=? AND created>=?');$q->execute([$id,$m]);$u=$q->fetch();
  $t=db()->prepare('SELECT COUNT(*) FROM work WHERE account_id=?');$t->execute([$id]);
  $w=db()->prepare('SELECT id,agent,request,reply,created FROM work WHERE account_id=? ORDER BY id DESC LIMIT 40');$w->execute([$id]);
  $l=db()->prepare('SELECT id,agent,lesson,created FROM lessons WHERE account_id=? ORDER BY agent,id');$l->execute([$id]);
  out(200,['account'=>$acc,'profile'=>$prof,'usage'=>['month'=>(int)$u['n'],'agents'=>(int)$u['a'],'total'=>(int)$t->fetchColumn()],'work'=>$w->fetchAll(),'lessons'=>$l->fetchAll()]);
}
same_origin();
$b=body();$act=$b['a']??'';
if($act==='signup'){
  if(!counter('su'.ip(),6,3600))out(429,['error'=>'rate_limited']);
  $email=mb_strtolower(clean($b['email']??'',120));$pass=(string)($b['password']??'');$brand=clean($b['brand']??'',80);$phone=clean($b['phone']??'',30);
  if(!filter_var($email,FILTER_VALIDATE_EMAIL))out(400,['error'=>'email']);
  if(mb_strlen($brand)<2)out(400,['error'=>'brand']);
  if(strlen($pass)<8||strlen($pass)>200)out(400,['error'=>'password']);
  $prof=clean_profile($b['profile']??[]);if(empty($prof['name']))$prof['name']=$brand;
  try{$s=db()->prepare('INSERT INTO accounts(email,pass,brand,phone,profile,created) VALUES(?,?,?,?,?,?)');$s->execute([$email,password_hash($pass,PASSWORD_DEFAULT),$brand,$phone,json_encode($prof,JSON_UNESCAPED_UNICODE),time()]);}
  catch(PDOException $e){out(409,['error'=>'exists']);}
  sess();session_regenerate_id(true);$_SESSION['uid']=(int)db()->lastInsertId();
  out(200,['ok'=>true]);
}
if($act==='login'){
  $email=mb_strtolower(clean($b['email']??'',120));
  if(!counter('li'.ip(),12,900)||!counter('le'.$email,8,900))out(429,['error'=>'rate_limited']);
  $s=db()->prepare('SELECT id,pass FROM accounts WHERE email=?');$s->execute([$email]);$r=$s->fetch();
  if(!$r||!password_verify((string)($b['password']??''),$r['pass']))out(401,['error'=>'wrong']);
  sess();session_regenerate_id(true);$_SESSION['uid']=(int)$r['id'];
  out(200,['ok'=>true]);
}
if($act==='logout'){sess();$_SESSION=[];session_destroy();setcookie('mk_sess','',['expires'=>time()-3600,'path'=>'/']);out(200,['ok'=>true]);}
$id=uid();if(!$id)out(401,['error'=>'signed_out']);
if($act==='profile'){
  $prof=clean_profile($b['profile']??[]);if(empty($prof['name']))out(400,['error'=>'name']);
  db()->prepare('UPDATE accounts SET profile=?,brand=? WHERE id=?')->execute([json_encode($prof,JSON_UNESCAPED_UNICODE),$prof['name'],$id]);
  out(200,['ok'=>true,'profile'=>$prof]);
}
if($act==='del_lesson'){db()->prepare('DELETE FROM lessons WHERE id=? AND account_id=?')->execute([(int)($b['id']??0),$id]);out(200,['ok'=>true]);}
if($act==='del_work'){db()->prepare('DELETE FROM work WHERE id=? AND account_id=?')->execute([(int)($b['id']??0),$id]);out(200,['ok'=>true]);}
if($act==='delete_account'){
  $s=db()->prepare('SELECT pass FROM accounts WHERE id=?');$s->execute([$id]);
  if(!password_verify((string)($b['password']??''),(string)$s->fetchColumn()))out(401,['error'=>'wrong']);
  db()->prepare('DELETE FROM accounts WHERE id=?')->execute([$id]);$_SESSION=[];session_destroy();out(200,['ok'=>true]);
}
out(400,['error'=>'action']);
