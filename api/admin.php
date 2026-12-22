<?php
// لوحة الأدمن: تشوف البراندات وتفعّل الاشتراك
require __DIR__.'/db.php';
$id=uid();if(!$id)out(401,['error'=>'signed_out']);if(!is_admin($id))out(403,['error'=>'forbidden']);
if(($_SERVER['REQUEST_METHOD']??'GET')==='GET'){
  $rows=db()->query("SELECT a.id,a.brand,a.email,a.phone,a.created,a.verified,a.plan,a.sub_requested,a.sub_plan,a.plan_used,a.plan_since,(SELECT COUNT(*) FROM work w WHERE w.account_id=a.id) AS works FROM accounts a ORDER BY a.sub_requested DESC,a.id DESC LIMIT 500")->fetchAll();
  $trials=(int)db()->query('SELECT COUNT(*) FROM trials')->fetchColumn();
  $reps=db()->query("SELECT r.kind,r.agent,r.text,r.created,COALESCE(NULLIF(r.email,''),a.email) AS email FROM reports r LEFT JOIN accounts a ON a.id=r.account_id ORDER BY r.id DESC LIMIT 100")->fetchAll();
  out(200,['reports'=>$reps,'plans'=>PLANS,'days'=>PLAN_DAYS,'accounts'=>$rows,'trials'=>$trials,'spent'=>round(spent(),2),'budget'=>MONTHLY_BUDGET_USD]);
}
same_origin();$b=body();
if(($b['a']??'')==='set_plan'){$p=(string)($b['plan']??'');if($p!=='pro'&&!isset(PLANS[$p]))$p='none';
  // كل تفعيل يبدأ ٣٠ يوم جديدة برصيد كامل
  db()->prepare("UPDATE accounts SET plan=?,plan_end=0,plan_since=?,plan_used=0,plan_agents='[]',sub_requested=CASE WHEN ?='none' THEN sub_requested ELSE 0 END WHERE id=?")->execute([$p,time(),$p,(int)($b['id']??0)]);out(200,['ok'=>true]);}
out(400,['error'=>'action']);
