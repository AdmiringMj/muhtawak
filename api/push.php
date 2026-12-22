<?php
// إشعارات آبل (APNs). تشتغل بس إذا صاحب الموقع حط المفتاح في مجلد apns خارج public_html:
//   ~/apns/AuthKey_XXXXXXXXXX.p8   و   ~/apns/team.txt (فيه Team ID فقط)
require_once __DIR__.'/db.php';
const APNS_TOPIC='cc.muhtwak.app';
function b64u($s){return rtrim(strtr(base64_encode($s),'+/','-_'),'=');}
// توقيع ES256 من openssl (DER) إلى r||s
function der_to_raw($der){$o=3;if(ord($der[1])&0x80)$o++;$rl=ord($der[$o]);$r=substr($der,$o+1,$rl);$o+=1+$rl+1;$sl=ord($der[$o]);$s=substr($der,$o+1,$sl);
  return str_pad(ltrim($r,"\0"),32,"\0",STR_PAD_LEFT).str_pad(ltrim($s,"\0"),32,"\0",STR_PAD_LEFT);}
function apns_jwt(){
  $dir=defined('APNS_DIR')?APNS_DIR:dirname(__DIR__,2).'/apns';
  $keys=glob($dir.'/AuthKey_*.p8')?:[];$team=trim((string)@file_get_contents($dir.'/team.txt'));
  if(!$keys||$team===''||!preg_match('/AuthKey_([A-Z0-9]+)\.p8$/',$keys[0],$m))return null;
  $in=b64u(json_encode(['alg'=>'ES256','kid'=>$m[1]])).'.'.b64u(json_encode(['iss'=>$team,'iat'=>time()]));
  $k=openssl_pkey_get_private(file_get_contents($keys[0]));if(!$k||!openssl_sign($in,$sig,$k,OPENSSL_ALGO_SHA256))return null;
  return $in.'.'.b64u(der_to_raw($sig));
}
function apns_send($jwt,$token,$title,$body,$data){
  foreach(['api.push.apple.com','api.sandbox.push.apple.com'] as $host){ // نسخ Xcode التجريبية على sandbox
    $ch=curl_init("https://$host/3/device/$token");
    curl_setopt_array($ch,[CURLOPT_HTTP_VERSION=>CURL_HTTP_VERSION_2_0,CURLOPT_POST=>true,CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15,
      CURLOPT_HTTPHEADER=>["authorization: bearer $jwt",'apns-topic: '.APNS_TOPIC,'apns-push-type: alert'],
      CURLOPT_POSTFIELDS=>json_encode(['aps'=>['alert'=>['title'=>$title,'body'=>$body],'sound'=>'default','thread-id'=>$title]]+$data,JSON_UNESCAPED_UNICODE)]);
    $r=(string)curl_exec($ch);$code=curl_getinfo($ch,CURLINFO_HTTP_CODE);curl_close($ch);
    if($code===200)return 200;
    if(strpos($r,'BadDeviceToken')===false)return $code;
  }
  return 400;
}
function push_daily($m){
  $jwt=apns_jwt();if(!$jwt||!$m)return 0;
  $pdo=db();$day=riyadh_day();$n=0;
  $s=$pdo->prepare('SELECT token,type,nick,agents FROM devices WHERE sent<>? AND updated>? LIMIT 2000');$s->execute([$day,time()-60*86400]);
  foreach($s->fetchAll() as $d){
    $text=$m[$d['type']]??($m['other']??null);if(!$text)continue;
    $ag=json_decode((string)$d['agents'],true)?:['دانة'];$who=$ag[(int)date('z')%count($ag)];
    $code=apns_send($jwt,$d['token'],$who,str_replace('{name}',$d['nick']?:'مولاي',$text),['agent'=>$who]);
    if($code===200){$n++;$pdo->prepare('UPDATE devices SET sent=? WHERE token=?')->execute([$day,$d['token']]);}
    elseif($code===410)$pdo->prepare('DELETE FROM devices WHERE token=?')->execute([$d['token']]);
  }
  return $n;
}
