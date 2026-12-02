<?php
/* Validator data timbulan SIPSN (hanya membaca). Pakai: php tools/validate-data.php [--json]
   Kode keluar: 0 = tidak ada galat, 1 = ada galat. Memakai DB_HOST/DB_USER/DB_PASS/DB_NAME (atau koneksi TiDB dari env) seperti aplikasi. */
require __DIR__.'/../api/_lib/core.php'; require __DIR__.'/../api/_lib/dataquality.php';
$R=dq_run();
if(in_array('--json',$argv,true)){echo json_encode($R,JSON_UNESCAPED_UNICODE|JSON_PRETTY_PRINT),"\n";exit($R['summary']['err']?1:0);}
$S=$R['summary'];$ic=['ok'=>'[ OK ]','warn'=>'[WARN]','err'=>'[GALAT]','info'=>'[INFO]'];
echo "Kualitas data SIPSN — {$S['rows']} baris, {$S['years']} tahun, {$S['regions']} kab/kota\n",str_repeat('=',70),"\n";
foreach($R['checks'] as $c){echo sprintf("%-8s %s\n",$ic[$c['status']],$c['title']);
 if($c['status']!=='ok'){echo "         ",$c['desc'],"\n         Kemungkinan penyebab: ",$c['cause'],"\n";foreach(array_slice($c['items'],0,12) as $r)echo "           - ",implode(' | ',array_map('strval',$r)),"\n";if(count($c['items'])>12)echo "           … +",count($c['items'])-12," baris lain\n";}}
echo str_repeat('=',70),"\nGalat: {$S['err']}  Peringatan: {$S['warn']}  Informasi: {$S['info']}  Lolos: {$S['ok']}\n";
exit($S['err']?1:0);
