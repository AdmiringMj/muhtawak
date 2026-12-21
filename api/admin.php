<?php
// لوحة الأدمن: تشوف البراندات وتفعّل الاشتراك
require __DIR__.'/db.php';
$id=uid();if(!$id)out(401,['error'=>'signed_out']);if(!is_admin($id))out(403,['error'=>'forbidden']);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
  $rows=db()->query("SELECT a.id,a.brand,a.email,a.phone,a.created,a.verified,a.plan,a.sub_requested,(SELECT COUNT(*) FROM work w WHERE w.account_id=a.id) AS works FROM accounts a ORDER BY a.sub_requested DESC,a.id DESC LIMIT 500")->fetchAll();
  $trials=(int)db()->query('SELECT COUNT(*) FROM trials')->fetchColumn();
  out(200,['accounts'=>$rows,'trials'=>$trials,'spent'=>round(spent(),2),'budget'=>MONTHLY_BUDGET_USD]);
}
same_origin();$b=body();
if(($b['a']??'')==='set_plan'){$p=($b['plan']??'')==='pro'?'pro':'none';db()->prepare('UPDATE accounts SET plan=?,sub_requested=CASE WHEN ?="pro" THEN 0 ELSE sub_requested END WHERE id=?')->execute([$p,$p,(int)($b['id']??0)]);out(200,['ok'=>true]);}
out(400,['error'=>'action']);
