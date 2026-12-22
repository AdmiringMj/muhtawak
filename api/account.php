<?php
require __DIR__.'/db.php';
$method=$_SERVER['REQUEST_METHOD']??'GET';
if($method==='GET'&&($_GET['a']??'')==='verify'){
  $id=use_token($_GET['t']??'','verify');
  if($id){db()->prepare('UPDATE accounts SET verified=1 WHERE id=?')->execute([$id]);sess();session_regenerate_id(true);$_SESSION['uid']=$id;header('Location: /dashboard.html?verified=1');}
  else header('Location: /dashboard.html?verified=0');
  exit;
}
if($method==='GET'){
  $id=uid();if(!$id)out(401,['error'=>'signed_out']);
  $a=db()->prepare('SELECT email,brand,phone,profile,created,verified,plan,sub_requested,sub_plan FROM accounts WHERE id=?');$a->execute([$id]);$acc=$a->fetch();
  if(!$acc){session_destroy();out(401,['error'=>'signed_out']);}
  $prof=json_decode($acc['profile'],true)?:[];unset($acc['profile']);
  $m=strtotime(gmdate('Y-m-01'));
  $q=db()->prepare('SELECT COUNT(*) n, COUNT(DISTINCT agent) a FROM work WHERE account_id=? AND created>=?');$q->execute([$id,$m]);$u=$q->fetch();
  $t=db()->prepare('SELECT COUNT(*) FROM work WHERE account_id=?');$t->execute([$id]);
  $w=db()->prepare('SELECT id,agent,request,reply,created FROM work WHERE account_id=? ORDER BY id DESC LIMIT 40');$w->execute([$id]);
  $l=db()->prepare('SELECT id,agent,lesson,created FROM lessons WHERE account_id=? ORDER BY agent,id');$l->execute([$id]);
  out(200,['subscription'=>plan_info($id),'plans'=>PLANS,'admin'=>is_admin($id),'account'=>$acc,'profile'=>$prof,'usage'=>['month'=>(int)$u['n'],'agents'=>(int)$u['a'],'total'=>(int)$t->fetchColumn()],'work'=>$w->fetchAll(),'lessons'=>$l->fetchAll()]);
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
  $nid=(int)db()->lastInsertId();sess();session_regenerate_id(true);$_SESSION['uid']=$nid;
  mail_verify($nid,$email);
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
if($act==='forgot'){
  $email=mb_strtolower(clean($b['email']??'',120));
  if(!counter('fp'.ip(),6,3600)||!counter('fe'.$email,3,3600))out(429,['error'=>'rate_limited']);
  if(filter_var($email,FILTER_VALIDATE_EMAIL)){$s=db()->prepare('SELECT id FROM accounts WHERE email=?');$s->execute([$email]);$rid=(int)$s->fetchColumn();
    if($rid){$t=make_token($rid,'reset',3600);send_mail($email,'استعادة كلمة المرور في محتواك','غيّر كلمة المرور','وصلنا طلب تغيير كلمة المرور لحساب براندك. اضغط الزر واختر كلمة جديدة.','اختر كلمة مرور جديدة',SITE_URL.'/#reset-'.$t,'إذا ما طلبت هذا، تجاهل الرسالة وحسابك بأمان. الرابط يشتغل ساعة وحدة.');}}
  out(200,['ok'=>true]); // نفس الرد دايمًا عشان ما نكشف مين مسجّل
}
if($act==='reset'){
  if(!counter('rs'.ip(),10,3600))out(429,['error'=>'rate_limited']);
  $pass=(string)($b['password']??'');if(strlen($pass)<8||strlen($pass)>200)out(400,['error'=>'password']);
  $rid=use_token($b['token']??'','reset');if(!$rid)out(400,['error'=>'token']);
  db()->prepare('UPDATE accounts SET pass=?,verified=1 WHERE id=?')->execute([password_hash($pass,PASSWORD_DEFAULT),$rid]);
  db()->prepare("DELETE FROM tokens WHERE account_id=? AND kind='reset'")->execute([$rid]);
  sess();session_regenerate_id(true);$_SESSION['uid']=$rid;out(200,['ok'=>true]);
}
if($act==='logout'){sess();$_SESSION=[];session_destroy();setcookie('mk_sess','',['expires'=>time()-3600,'path'=>'/']);out(200,['ok'=>true]);}
$id=uid();if(!$id)out(401,['error'=>'signed_out']);
if($act==='profile'){
  $prof=clean_profile($b['profile']??[]);if(empty($prof['name']))out(400,['error'=>'name']);
  db()->prepare('UPDATE accounts SET profile=?,brand=? WHERE id=?')->execute([json_encode($prof,JSON_UNESCAPED_UNICODE),$prof['name'],$id]);
  out(200,['ok'=>true,'profile'=>$prof]);
}
if($act==='request_sub'){
  $want=(string)($b['plan']??'');if(!isset(PLANS[$want]))$want='';
  db()->prepare('UPDATE accounts SET sub_requested=?,sub_plan=? WHERE id=?')->execute([time(),$want,$id]);
  out(200,['ok'=>true]);
}
if($act==='resend_verify'){
  if(!counter('rv'.$id,3,3600))out(429,['error'=>'rate_limited']);
  $s=db()->prepare('SELECT email,verified FROM accounts WHERE id=?');$s->execute([$id]);$r=$s->fetch();
  if($r&&!$r['verified'])mail_verify($id,$r['email']);out(200,['ok'=>true]);
}
if($act==='del_lesson'){db()->prepare('DELETE FROM lessons WHERE id=? AND account_id=?')->execute([(int)($b['id']??0),$id]);out(200,['ok'=>true]);}
if($act==='del_work'){db()->prepare('DELETE FROM work WHERE id=? AND account_id=?')->execute([(int)($b['id']??0),$id]);out(200,['ok'=>true]);}
if($act==='delete_account'){
  $s=db()->prepare('SELECT pass FROM accounts WHERE id=?');$s->execute([$id]);
  if(!password_verify((string)($b['password']??''),(string)$s->fetchColumn()))out(401,['error'=>'wrong']);
  db()->prepare('DELETE FROM accounts WHERE id=?')->execute([$id]);$_SESSION=[];session_destroy();out(200,['ok'=>true]);
}
out(400,['error'=>'action']);
