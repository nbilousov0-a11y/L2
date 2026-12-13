<?php
declare(strict_types=1);
define('BASE_PATH',dirname(__DIR__));define('APP_PATH',BASE_PATH.'/app');require APP_PATH.'/autoload.php';require APP_PATH.'/helpers.php';
$db=App\Core\Database::connection();$offers=$db->query('SELECT * FROM offers')->fetchAll();$users=$db->query("SELECT id FROM users WHERE role<>'manager'")->fetchAll();$manager=$db->query("SELECT id FROM users WHERE role='manager' LIMIT 1")->fetchColumn();if(!$offers||!$users||!$manager)exit(1);
mt_srand(14);$s=$db->prepare('INSERT INTO events(occurred_at,type,category,user_id,entity_type,entity_id,description,details) VALUES (?,?,?,?,?,?,?,?)');$db->beginTransaction();
for($i=0;$i<20000;$i++){ $o=$offers[array_rand($offers)];$u=$users[array_rand($users)]['id'];$t=['offer_view','offer_view','offer_view','offer_search','booking_created','booking_confirmed','booking_cancelled'][mt_rand(0,6)];if(in_array($t,['booking_confirmed','booking_cancelled']))$u=$manager;$s->execute([gmdate('Y-m-d H:i:s+00',time()-mt_rand(0,30*86400)),$t,$t==='offer_search'?'search':'data',$u,str_starts_with($t,'booking')?'booking':'offer',$o['id'],$t,json_encode(['synthetic'=>true,'destination'=>$o['destination'],'offer_id'=>$o['id'],'q'=>$o['destination'],'found'=>1],JSON_UNESCAPED_UNICODE)]); }
$db->commit();App\Core\Events::scheduleExport();echo "Создано 20000 синтетических туристических событий\n";
