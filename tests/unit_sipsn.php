<?php
/* Uji unit parser angka & validasi impor SIPSN. Butuh DB lokal (untuk sipsn_validate). Jalankan: php tests/unit_sipsn.php */
require __DIR__.'/../api/_lib/core.php'; require_once __DIR__.'/../api/_lib/pages/sipsn_admin.php';
$ok=0;$bad=0;function T($n,$c,$x=''){global $ok,$bad;if($c){$ok++;echo "  OK   $n\n";}else{$bad++;echo "  GAGAL $n $x\n";}}
$near=fn($a,$b)=>$a!==null&&abs($a-$b)<1e-6;
/* 1) Kasus nyata yang salah di produksi */
[$h,$t,$note,$err]=resolve_pair('375.424','137029.76'); T('Tanggamus 2025: harian "375.424" dibaca 375,424 (bukan 375424)',$near($h,375.424)&&$near($t,137029.76)&&!$err&&$note,json_encode([$h,$t,$err]));
[$h,$t,$note,$err]=resolve_pair('176.016','64245.84');  T('Tulang Bawang 2025: harian "176.016" dibaca 176,016',$near($h,176.016)&&$near($t,64245.84)&&!$err);
[$h,$t,$note,$err]=resolve_pair('375.424','137.030');    T('kedua kolom ambigu: dipilih pasangan yang konsisten (375,424 & 137.030)',$near($h,375.424)&&$near($t,137030)&&!$err,json_encode([$h,$t,$err]));
/* 2) Ambigu tanpa jalan keluar harus DITOLAK, bukan ditebak */
[$h,$t,$note,$err]=resolve_pair('1.234','450.410');       T('pasangan ambigu dengan dua tafsiran konsisten ditolak',$err&&str_contains($err,'lebih dari satu tafsiran'),(string)$err);
[$h,$t,$note,$err]=resolve_pair('375.424','999.999');     T('ambigu & tidak ada tafsiran konsisten ditolak',(bool)$err);
/* 3) Format tak ambigu tetap benar */
T('"1.387.500" = 1387500 (titik ribuan pasti)',$near(to_num('1.387.500'),1387500));
T('"1.234,56" = 1234,56',$near(to_num('1.234,56'),1234.56));
T('"137029.76" = desimal',$near(to_num('137029.76'),137029.76));
T('"250495.704" (4+ digit sebelum titik) = desimal',$near(to_num('250495.704'),250495.704));
T('"69,48" = desimal koma',$near(to_num('69,48'),69.48));
T('angka numerik (xlsx) lolos apa adanya',$near(to_num(375.424),375.424));
T('"375.424" sendirian: to_num() menolak menebak (null)',to_num('375.424')===null);
T('teks sampah ditolak',to_num('abc')===null&&to_num('')===null);
/* 4) Regresi: seluruh CSV sebagai TEKS (seperti dikirim browser) harus terbaca identik dengan sumbernya */
$rows=[];$f=fopen(__DIR__.'/../tools/sipsn.csv','r');$hd=fgetcsv($f);while(($r=fgetcsv($f))!==false)$rows[]=['tahun'=>$r[0],'periode'=>$r[1],'provinsi'=>$r[2],'kabkota'=>$r[3],'harian'=>$r[4],'tahunan'=>$r[5]];
[$valid,$det,$sum]=sipsn_validate($rows);
T('45 baris CSV: 0 galat',$sum['error']===0 && count($valid)===count($rows),json_encode($sum));
$diff=0;foreach($valid as $i=>$v){if(!$near($v['h'],(float)$rows[$i]['harian'])||!$near($v['t'],(float)$rows[$i]['tahunan']))$diff++;}
T('semua nilai harian & tahunan terbaca identik dengan berkas sumber',$diff===0,"$diff baris berbeda");
$mx=0;foreach($valid as $v)$mx=max($mx,abs($v['h']*365-$v['t'])/$v['t']);T('rasio tahunan/harian = 365 pada semua baris (selisih maks '.round($mx*100,4).'%)',$mx<0.0001);
/* 5) Baris dengan nilai ×1000 salah (simulasi produksi) harus terdeteksi sebagai galat */
$r40=$rows[40]; $r40["harian"]="375424"; $r40["tahunan"]="137029.76"; [$v2,$d2,$s2]=sipsn_validate([$r40]); T('harian 375424 vs tahunan 137029,76 ditolak (rasio ≠ 365)',$s2['error']===1&&str_contains($d2[0]['msg'],'ditolak'),$d2[0]['msg']??'');
echo "\nHASIL: $ok lulus, $bad gagal\n"; exit($bad?1:0);
