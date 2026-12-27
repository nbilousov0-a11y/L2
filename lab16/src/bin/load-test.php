<?php
// Повышенная сложность: локальный нагрузочный эксперимент, только GET.
declare(strict_types=1);
$base='http://127.0.0.1:8000';
$login=curl_init($base.'/api/auth/login');
curl_setopt_array($login,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_POST=>true,CURLOPT_HTTPHEADER=>['Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['email'=>'anna@example.com','password'=>'123456']),CURLOPT_TIMEOUT=>10]);
$body=curl_exec($login);
$token=json_decode((string)$body,true)['token']??'';
curl_close($login);
if ($token==='') { fwrite(STDERR,"Не удалось войти в локальный стенд на порту 8000\n"); exit(1); }
echo "Параллельно | Всего | HTTP 200 | Ошибок | p95 мс | запросов/с\n";
foreach ([1,10,25,50,100] as $n) {
    $ok=0; $times=[]; $count=100; $wall=microtime(true);
    for ($batch=0;$batch<$count;$batch+=$n) {
        $mh=curl_multi_init(); $hs=[];
        for ($j=0;$j<min($n,$count-$batch);$j++) {
            $ch=curl_init($base.'/api/travel/bookings?limit=20');
            curl_setopt_array($ch,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.$token],CURLOPT_CONNECTTIMEOUT=>5,CURLOPT_TIMEOUT=>30]);
            curl_multi_add_handle($mh,$ch); $hs[]=$ch;
        }
        do {
            $rc=curl_multi_exec($mh,$running);
            if ($running && $rc===CURLM_OK && curl_multi_select($mh,1.0)===-1) { usleep(1000); }
        } while ($running && $rc===CURLM_OK);
        foreach ($hs as $ch) {
            $times[]=curl_getinfo($ch,CURLINFO_TOTAL_TIME)*1000;
            if (curl_errno($ch)===0 && curl_getinfo($ch,CURLINFO_HTTP_CODE)===200) { $ok++; }
            curl_multi_remove_handle($mh,$ch); curl_close($ch);
        }
        curl_multi_close($mh);
    }
    sort($times,SORT_NUMERIC); $p95=$times[(int)ceil(.95*count($times))-1];
    printf("%11d | %5d | %8d | %6d | %6.1f | %.1f\n",$n,$count,$ok,$count-$ok,$p95,$count/max(.001,microtime(true)-$wall));
    if ($ok<$count) { echo "Обнаружена деградация: дальнейшее увеличение остановлено.\n"; break; }
}
