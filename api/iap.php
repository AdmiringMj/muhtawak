<?php
// اشتراكات آبل: التطبيق يرسل المعاملة الموقّعة من StoreKit ونتأكد من توقيعها هنا
require_once __DIR__.'/db.php';
const IAP_BUNDLE='cc.muhtwak.app';
const IAP_PRODUCTS=['cc.muhtwak.app.start'=>'start','cc.muhtwak.app.team'=>'team','cc.muhtwak.app.agency'=>'agency'];
const APPLE_ROOT_G3='63343abfb89a6a03ebb57e9b3f5fa7be7c4f5c756f3017b3a8c488c3653e9179';
function b64u_d($s){return base64_decode(strtr($s,'-_','+/').str_repeat('=',(4-strlen($s)%4)%4));}
function raw_to_der($raw){$int=function($x){$x=ltrim($x,"\0");if($x===''||ord($x[0])&0x80)$x="\0".$x;return "\x02".chr(strlen($x)).$x;};$b=$int(substr($raw,0,32)).$int(substr($raw,32,32));return "\x30".chr(strlen($b)).$b;}
// يرجّع محتوى المعاملة إذا التوقيع والسلسلة من آبل، وإلا null
function apple_verify($jws,$root=APPLE_ROOT_G3){
  $p=explode('.',(string)$jws);if(count($p)!==3)return null;
  $h=json_decode(b64u_d($p[0]),true);$x5c=$h['x5c']??[];
  if(($h['alg']??'')!=='ES256'||count($x5c)!==3)return null;
  $pem=array_map(fn($c)=>"-----BEGIN CERTIFICATE-----\n".chunk_split((string)$c,64,"\n")."-----END CERTIFICATE-----\n",$x5c);
  if(!hash_equals($root,(string)openssl_x509_fingerprint($pem[2],'sha256')))return null;
  if(openssl_x509_verify($pem[0],$pem[1])!==1||openssl_x509_verify($pem[1],$pem[2])!==1)return null;
  foreach($pem as $c){$i=openssl_x509_parse($c);if(!$i||time()>$i['validTo_time_t'])return null;}
  // علامة آبل في الشهادة: الأولى مخصصة لإيصالات المتجر
  $leaf=openssl_x509_parse($pem[0]);if(!isset($leaf['extensions']['1.2.840.113635.100.6.11.1']))return null;
  if(openssl_verify($p[0].'.'.$p[1],raw_to_der(b64u_d($p[2])),$pem[0],OPENSSL_ALGO_SHA256)!==1)return null;
  $j=json_decode(b64u_d($p[1]),true);return is_array($j)?$j:null;
}
function iap_apply($uid,$t){
  if(($t['bundleId']??'')!==IAP_BUNDLE||!isset(IAP_PRODUCTS[$t['productId']??'']))return 'product';
  $exp=intdiv((int)($t['expiresDate']??0),1000);$start=intdiv((int)($t['purchaseDate']??0),1000);
  $orig=(string)($t['originalTransactionId']??'');$tx=(string)($t['transactionId']??'');
  if($orig===''||$tx==='')return 'product';
  if($exp<time()||!empty($t['revocationDate']))return 'expired';
  $pdo=db();$pdo->exec('BEGIN IMMEDIATE');
  $s=$pdo->prepare('SELECT account_id,tx FROM iap WHERE orig=?');$s->execute([$orig]);$old=$s->fetch();
  if($old&&(int)$old['account_id']!==$uid){$pdo->exec('COMMIT');return 'other_account';}
  $pdo->prepare('INSERT INTO iap(orig,account_id,tx,product,env,expires,updated) VALUES(?,?,?,?,?,?,?) ON CONFLICT(orig) DO UPDATE SET tx=excluded.tx,product=excluded.product,env=excluded.env,expires=excluded.expires,updated=excluded.updated')
    ->execute([$orig,$uid,$tx,$t['productId'],(string)($t['environment']??''),$exp,time()]);
  if(account_plan($uid)!=='pro'){
    $plan=IAP_PRODUCTS[$t['productId']];
    // فترة جديدة (تجديد أو ترقية) تصفّر الرصيد، ونفس المعاملة ما تصفّره
    if(!$old||$old['tx']!==$tx)$pdo->prepare("UPDATE accounts SET plan=?,plan_since=?,plan_end=?,plan_used=0,plan_agents='[]' WHERE id=?")->execute([$plan,$start,$exp,$uid]);
  }
  $pdo->exec('COMMIT');return null;
}
if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return;
same_origin();
$uid=uid();if(!$uid)out(401,['error'=>'signed_out']);
if(!counter('iap'.$uid,60,3600))out(429,['error'=>'rate_limited']);
$b=body();$err='invalid';
foreach(array_slice((array)($b['jws']??[]),0,5) as $j){$t=apple_verify($j);if(!$t)continue;$err=iap_apply($uid,$t);if(!$err)out(200,['ok'=>true,'usage'=>plan_info($uid)]);}
out(402,['error'=>$err]);
