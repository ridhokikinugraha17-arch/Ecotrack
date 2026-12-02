<?php
/* Pemeriksa kualitas data timbulan SIPSN. Hanya MEMBACA database (tidak mengubah apa pun).
   Dipakai oleh halaman admin "Kualitas Data" dan skrip CLI tools/validate-data.php.
   Setiap pemeriksaan menyebut KEMUNGKINAN PENYEBAB agar sumber kesalahan dapat dibedakan:
   data sumber / preprocessing-impor / query SQL / perhitungan / pemformatan tampilan. */

const DQ_RATIO_ERR=0.05;   /* selisih tahunan vs harian×365 yang dianggap galat (SIPSN: tahunan = harian × 365) */
const DQ_RATIO_WARN=0.005; /* selisih yang hanya diberi peringatan */
const DQ_OUTLIER=3.0;      /* nilai suatu wilayah >3× atau <1/3× median wilayah itu sendiri */

function dq_median(array $a):float{sort($a);$n=count($a);if(!$n)return 0.0;return $n%2?$a[intdiv($n,2)]:($a[$n/2-1]+$a[$n/2])/2;}
function dq_check(string $id,string $title,string $status,string $desc,string $cause,array $items=[],array $cols=[]):array{return compact('id','title','status','desc','cause','items','cols');}

function dq_run():array{
 $rows=q('SELECT id,tahun,periode,nama_kabkota k,jml_timbulan_harian h,jml_timbulan_tahun t FROM waste_generation_sipsn ORDER BY tahun,nama_kabkota')->fetchAll();
 $n=count($rows);$C=[];
 $lim=fn(array $a)=>array_slice($a,0,50);

 /* 1. Nilai kosong / nol / tidak valid */
 $it=[];foreach($rows as $r){if(trim((string)$r['k'])===''||$r['h']===null||$r['t']===null||(float)$r['h']<=0||(float)$r['t']<=0)$it[]=[$r['tahun'],$r['k']?:'(kosong)',$r['h'],$r['t']];}
 $C[]=dq_check('missing','Nilai kosong, nol, atau tidak valid',$it?'err':'ok','Baris dengan nama kosong atau timbulan harian/tahunan ≤ 0 atau NULL.','Data sumber atau impor',$lim($it),['Tahun','Wilayah','Harian','Tahunan']);

 /* 2. Duplikasi */
 $seen=[];$it=[];foreach($rows as $r){$key=$r['tahun'].'|'.$r['periode'].'|'.$r['k'];$seen[$key]=($seen[$key]??0)+1;}
 foreach($seen as $key=>$c)if($c>1){[$y,$p,$k]=explode('|',$key);$it[]=[$y,$p,$k,$c.'×'];}
 $C[]=dq_check('dup','Data duplikat',$it?'err':'ok','Kombinasi tahun + periode + kabupaten/kota yang muncul lebih dari satu kali.','Impor (upsert gagal) atau data sumber',$lim($it),['Tahun','Periode','Wilayah','Jumlah']);

 /* 3. Nama wilayah tidak dikenal */
 $it=[];foreach($rows as $r)if(!isset(WILAYAH[$r['k']]))$it[]=[$r['tahun'],$r['k']];
 $C[]=dq_check('names','Nama kabupaten/kota tidak dikenal',$it?'err':'ok','Nama yang tidak cocok dengan 15 kabupaten/kota Lampung (kode wilayah tidak dapat dipetakan, peta menampilkan abu-abu).','Preprocessing/impor (penulisan nama)',$lim($it),['Tahun','Nama di database']);

 /* 4. Konsistensi satuan: tahunan = harian × 365 */
 $err=[];$warn=[];foreach($rows as $r){$h=(float)$r['h'];$t=(float)$r['t'];if($h<=0||$t<=0)continue;$dev=abs($h*365-$t)/$t;
  $row=[$r['tahun'],$r['k'],$r['h'],$r['t'],round($t/$h,3),round($dev*100,2).'%'];if($dev>DQ_RATIO_ERR)$err[]=$row;elseif($dev>DQ_RATIO_WARN)$warn[]=$row;}
 $C[]=dq_check('ratio','Konsistensi harian × 365 = tahunan (satuan)',$err?'err':($warn?'warn':'ok'),'Rasio tahunan/harian seharusnya 365. Selisih > 5% hampir selalu berarti salah satuan atau salah pemisah desimal (mis. 375,424 terbaca 375.424).','Preprocessing/impor (pemisah desimal-ribuan) — bukan pemformatan tampilan',$lim(array_merge($err,$warn)),['Tahun','Wilayah','Harian','Tahunan','Rasio','Selisih']);

 /* 5. Outlier magnitudo terhadap riwayat wilayah itu sendiri */
 $by=[];foreach($rows as $r)$by[$r['k']][]=(float)$r['t'];$it=[];
 foreach($rows as $r){$s=$by[$r['k']];if(count($s)<3)continue;$m=dq_median($s);if($m<=0)continue;$f=(float)$r['t']/$m;if($f>DQ_OUTLIER||$f<1/DQ_OUTLIER)$it[]=[$r['tahun'],$r['k'],$r['t'],round($m,1),round($f,2).'×'];}
 $C[]=dq_check('outlier','Lonjakan/penurunan tak wajar antar tahun',$it?'warn':'ok','Timbulan tahunan yang lebih dari 3× atau kurang dari 1/3 median wilayah itu sendiri (wilayah dengan ≥ 3 tahun data).','Data sumber atau impor — periksa sebelum dianalisis',$lim($it),['Tahun','Wilayah','Tahunan','Median wilayah','Faktor']);

 /* 6. Konsistensi periode */
 $per=[];foreach($rows as $r)$per[$r['periode']]=($per[$r['periode']]??0)+1;ksort($per);$it=[];foreach($per as $p=>$c)$it[]=[$p===''?'(kosong)':$p,$c.' baris'];
 $C[]=dq_check('period','Konsistensi kode periode',count($per)>1?'warn':'ok','Seluruh baris diharapkan memakai kode periode yang sama. Perbedaan periode membuat total antar tahun tidak sebanding.','Data sumber',$it,['Kode periode','Jumlah']);

 /* 7. Cakupan per tahun (keterbatasan data sumber, bukan galat sistem) */
 $cov=[];foreach($rows as $r)$cov[$r['tahun']][$r['k']]=1;ksort($cov);$all=array_keys(WILAYAH);$it=[];$incomplete=false;
 foreach($cov as $y=>$ks){$miss=array_values(array_diff($all,array_keys($ks)));if($miss)$incomplete=true;$it[]=[$y,count($ks).' / '.count($all),number_format(count($ks)/count($all)*100,0).'%',$miss?implode(', ',array_map(fn($x)=>preg_replace('/^(Kab\. |Kota )/','',$x),$miss)):'Lengkap'];}
 $C[]=dq_check('coverage','Cakupan wilayah per tahun',$incomplete?'info':'ok','Jumlah kabupaten/kota yang memiliki data pada tiap tahun. Wilayah tanpa data ditampilkan abu-abu (bukan nol) dan dikecualikan dari perbandingan antar tahun.','Data sumber (cakupan SIPSN)',$it,['Tahun','Terdata','Cakupan','Wilayah belum terdata']);

 /* 8. Rentang tahun */
 $yrs=array_keys($cov);$gaps=[];if($yrs){for($y=min($yrs);$y<=max($yrs);$y++)if(!isset($cov[$y]))$gaps[]=$y;}
 $C[]=dq_check('years','Rentang tahun',$gaps?'warn':'ok',$yrs?'Data mencakup '.min($yrs).'–'.max($yrs).($gaps?'; tahun tanpa data: '.implode(', ',$gaps).'.':' tanpa celah.'):'Belum ada data.','Data sumber',[],[]);

 /* 9. Riwayat impor */
 $imp=q("SELECT id,source,version,status,rows_read,rows_saved,rows_rejected,rows_new,rows_updated,rows_unchanged,imported_at FROM sipsn_imports ORDER BY id DESC LIMIT 5")->fetchAll();
 $summary=['rows'=>$n,'years'=>count($yrs),'regions'=>count(array_unique(array_column($rows,'k'))),'err'=>0,'warn'=>0,'info'=>0,'ok'=>0];
 foreach($C as $c)$summary[$c['status']]++;
 return ['summary'=>$summary,'checks'=>$C,'imports'=>$imp,'generated'=>date('Y-m-d H:i:s')];}
