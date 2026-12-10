<?php
/* Landing page + Informasi Lingkungan + Tentang. Seluruh angka dihitung dari database; tidak ada angka karangan. */
require_once __DIR__.'/../layout.php';

function landing_stats():array{
 $o=['years'=>[],'latest'=>null,'prev'=>null,'top'=>[],'yoy'=>null,'latestRows'=>[],'ok'=>false];
 try{
  $rows=q('SELECT tahun,nama_kabkota,jml_timbulan_harian h,jml_timbulan_tahun t FROM waste_generation_sipsn ORDER BY tahun,jml_timbulan_tahun DESC')->fetchAll();
  if(!$rows)return $o;
  $byY=[];
  foreach($rows as $r){
   $y=(int)$r['tahun'];$k=$r['nama_kabkota'];$h=(float)$r['h'];$t=(float)$r['t'];
   if(!isset($byY[$y]))$byY[$y]=['tahun'=>$y,'n'=>0,'tahunan'=>0.0,'harian'=>0.0,'rows'=>[]];
   $byY[$y]['n']++;$byY[$y]['tahunan']+=$t;$byY[$y]['harian']+=$h;
   $byY[$y]['rows'][$k]=['nama'=>$k,'kode'=>WILAYAH[$k]??null,'kabkota'=>$k,'tahunan'=>$t,'harian'=>$h];
  }
  ksort($byY);
  $o['years']=array_map(fn($x)=>['tahun'=>$x['tahun'],'n'=>$x['n'],'tahunan'=>$x['tahunan'],'harian'=>$x['harian']],array_values($byY));
  $o['ok']=true;
  $last=end($byY);
  $o['latest']=['tahun'=>$last['tahun'],'n'=>$last['n'],'tahunan'=>$last['tahunan'],'harian'=>$last['harian']];
  $o['top']=array_map(fn($x)=>['nama'=>$x['nama'],'tahunan'=>$x['tahunan'],'harian'=>$x['harian']],array_slice(array_values($last['rows']),0,6));
  $o['latestRows']=array_map(fn($x)=>['kode'=>$x['kode'],'kabkota'=>$x['kabkota'],'harian'=>$x['harian'],'tahunan'=>$x['tahunan']],array_values($last['rows']));
  if(count($byY)>1){
   $keys=array_keys($byY);$py=$keys[count($keys)-2];$prevRows=$byY[$py]['rows'];
   $cur=0.0;$prev=0.0;$n=0;
   foreach($last['rows'] as $k=>$lr){if(isset($prevRows[$k])){$cur+=$lr['tahunan'];$prev+=$prevRows[$k]['tahunan'];$n++;}}
   if($n&&$prev>0)$o['yoy']=['pct'=>($cur-$prev)/$prev*100,'n'=>$n,'from'=>$py,'to'=>$last['tahun']];
  }
 }catch(Throwable $x){}
 return $o;}

function h_home(){
 $S=landing_stats();$rep=['total'=>0,'selesai'=>0,'proses'=>0];$banks=[];$nb=0;$nbv=0;$comp=[];
 try{
  $agg=q("SELECT r.t,r.s,r.p,w.nb,w.nbv FROM (SELECT COUNT(*) t,COALESCE(SUM(status='Selesai'),0) s,COALESCE(SUM(status IN ('Diverifikasi','Ditugaskan','Dalam Proses')),0) p FROM reports WHERE status<>'Ditolak' AND is_demo=0) r,(SELECT COUNT(*) nb,COALESCE(SUM(is_demo=0),0) nbv FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif') w")->fetch();
  $rep=['total'=>(int)$agg['t'],'selesai'=>(int)$agg['s'],'proses'=>(int)$agg['p']];
  $nb=(int)$agg['nb'];$nbv=(int)$agg['nbv'];
 }catch(Throwable $x){
  try{$r=q("SELECT COUNT(*) t,SUM(status='Selesai') s,SUM(status IN ('Diverifikasi','Ditugaskan','Dalam Proses')) p FROM reports WHERE status<>'Ditolak' AND is_demo=0")->fetch();$rep=['total'=>(int)$r['t'],'selesai'=>(int)$r['s'],'proses'=>(int)$r['p']];}catch(Throwable $y){}
  try{$nb=(int)q("SELECT COUNT(*) FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif'")->fetchColumn();$nbv=(int)q("SELECT COUNT(*) FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif' AND is_demo=0")->fetchColumn();}catch(Throwable $y){}
 }
 try{
  $banks=q("SELECT id,name,kabupaten,kecamatan,hours,is_demo FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif' ORDER BY kabupaten,name LIMIT 3")->fetchAll();
  foreach($banks as &$b){if(!empty($b['is_demo']))$b['hours']=null;}unset($b);
 }catch(Throwable $x){try{$banks=array_slice(bank_rows_safe(),0,3);}catch(Throwable $y){}}
 try{$comp=q('SELECT material,persen,tahun FROM waste_composition WHERE tahun=(SELECT MAX(tahun) FROM waste_composition) AND wilayah=\'Provinsi Lampung\' ORDER BY persen DESC')->fetchAll();}catch(Throwable $x){}
 $L=$S['latest'];
 $data=['years'=>$S['years'],'top'=>$S['top'],'latest'=>$L['tahun']??null,'latestRows'=>$S['latestRows'],'comp'=>$comp];
 page_start('Pantau Lingkungan Lampung',['shell'=>'pub','active'=>'home','page'=>'home','libs'=>['leaflet'],'js'=>['mapkit.js','landing.js'],'desc'=>'EcoTrack Lampung: pantau timbulan sampah 15 kabupaten/kota, jelajahi peta persebaran, temukan bank sampah, dan laporkan masalah lingkungan.']);?>
 <section class="hero" aria-label="Pengantar EcoTrack Lampung">
  <div class="hero-slides" aria-hidden="true">
   <div class="hs" data-src="/assets/img/hutan.webp" data-cap="Ilustrasi hutan tropis Lampung"></div>
   <div class="hs" data-src="/assets/img/mangrove.webp" data-cap="Akar mangrove pesisir"></div>
   <div class="hs" data-src="/assets/img/jalur-hutan.webp" data-cap="Jalur hutan tropis"></div>
   <div class="hs" data-src="/assets/img/komunitas.webp" data-cap="Ilustrasi komunitas daur ulang"></div>
   <div class="hs" data-src="/assets/img/bersih-bersih.webp" data-cap="Aksi bersih-bersih lingkungan"></div></div>
  <canvas class="ptc" aria-hidden="true"></canvas>
  <div class="hero-in">
   <div class="fade-in"><span class="eyebrow">Platform data lingkungan Provinsi Lampung</span>
    <h1>Pantau lingkungan, pahami perubahan, <em>ciptakan masa depan</em> berkelanjutan.</h1>
    <p class="lead">EcoTrack menghimpun data timbulan sampah SIPSN 15 kabupaten/kota, memetakan persebarannya, dan menghubungkan warga dengan petugas melalui pelaporan yang bisa dilacak.</p>
    <div class="hero-cta"><a class="btn btn-lime btn-lg" href="/dashboard">Jelajahi dashboard <i class="bi bi-arrow-right"></i></a><a class="btn btn-glass btn-lg" href="/lapor"><i class="bi bi-megaphone-fill"></i> Buat laporan</a></div></div>
   <div class="hero-stats">
    <div class="hero-stat"><i class="bi bi-trash3-fill"></i><div><b <?=$L?'data-count="'.round($L['tahunan']).'"':''?>><?=$L?nf($L['tahunan']):'—'?></b><span><?=$L?'ton timbulan '.$L['tahun'].' ('.$L['n'].' dari '.count(WILAYAH).' kab/kota terdata)':'Data SIPSN belum tersedia'?></span></div></div>
    <div class="hero-stat"><i class="bi bi-clipboard2-check-fill"></i><div><b data-count="<?=$rep['total']?>"><?=nf($rep['total'])?></b><span>laporan masyarakat nyata · <?=nf($rep['selesai'])?> selesai</span></div></div>
    <div class="hero-stat"><i class="bi bi-recycle"></i><div><b data-count="<?=$nbv?>"><?=nf($nbv)?></b><span>bank sampah terverifikasi<?=$nb>$nbv?' · '.nf($nb-$nbv).' menunggu verifikasi':' di direktori'?></span></div></div></div>
  </div>
  <div class="hero-dots" aria-label="Pilih slide"></div><div class="hero-cap"></div>
 </section>

 <section class="sec" id="statistik"><div class="sec-h rv"><div><span class="eyebrow">Statistik &amp; neraca timbulan</span><h2>Ringkasan timbulan sampah regional</h2><p>Angka bersumber dari SIPSN KLHK dan dihitung langsung dari basis data EcoTrack.<?=$L&&$L['n']<count(WILAYAH)?' Pada '.$L['tahun'].' baru '.$L['n'].' dari '.count(WILAYAH).' kab/kota yang datanya tersedia.':''?></p></div><a class="btn btn-outline-success" href="/statistik">Statistik lengkap <i class="bi bi-arrow-right"></i></a></div>
  <div class="sec-in"><?php if(!$L):?><div class="card-eco p-card"><div class="empty"><i class="bi bi-database-x"></i><b>Data timbulan belum tersedia</b><span>Administrator dapat mengimpor data SIPSN pada menu Manajemen SIPSN.</span></div></div><?php else:?>
   <div class="grid cols-4">
    <div class="stat-card rv"><div class="sc-i"><i class="bi bi-trash3-fill"></i></div><div class="sc-b"><div class="sc-t">Timbulan tahunan <?=$L['tahun']?></div><div class="sc-v" data-count="<?=round($L['tahunan'])?>"><?=nf($L['tahunan'])?><small>ton/thn</small></div><div class="sc-d">Jumlah <?=$L['n']?> kab/kota terdata</div></div></div>
    <div class="stat-card rv" style="--d:.07s"><div class="sc-i bl"><i class="bi bi-calendar-day-fill"></i></div><div class="sc-b"><div class="sc-t">Timbulan harian <?=$L['tahun']?></div><div class="sc-v" data-count="<?=round($L['harian'])?>"><?=nf($L['harian'])?><small>ton/hari</small></div><div class="sc-d">Penjumlahan harian wilayah terdata</div></div></div>
    <div class="stat-card rv" style="--d:.14s"><div class="sc-i am"><i class="bi bi-arrow-left-right"></i></div><div class="sc-b"><div class="sc-t">Perubahan tahunan</div><?php if($S['yoy']):?><div class="sc-v"><?=($S['yoy']['pct']>=0?'+':'').nf($S['yoy']['pct'],1)?><small>%</small></div><div class="sc-d"><?=$S['yoy']['from']?>→<?=$S['yoy']['to']?>, <?=$S['yoy']['n']?> wilayah sebanding</div><?php else:?><div class="sc-v sm">Belum tersedia</div><div class="sc-d">Butuh ≥ 2 tahun data</div><?php endif?></div></div>
    <div class="stat-card rv" style="--d:.21s"><div class="sc-i dg"><i class="bi bi-geo-alt-fill"></i></div><div class="sc-b"><div class="sc-t">Cakupan wilayah</div><div class="sc-v" data-count="<?=$L['n']?>"><?=$L['n']?><small>/ <?=count(WILAYAH)?></small></div><div class="sc-d">kab/kota pada tahun terbaru</div></div></div>
   </div><?php endif?></div></section>

  <section class="sec alt"><div class="sec-h rv"><div><span class="eyebrow">Peta interaktif sebaran</span><h2>Sebaran timbulan sampah se-Lampung</h2><p>Warna wilayah menunjukkan kelas timbulan (kuartil). Wilayah tanpa data ditampilkan abu-abu, bukan nol.</p></div><a class="btn btn-outline-success" href="/peta">Buka peta lengkap <i class="bi bi-arrow-right"></i></a></div>
  <div class="sec-in"><div class="preview-grid"><div class="card-eco p-3 rv"><div class="mini-map" id="lcMap" style="height:420px" role="application" aria-label="Peta mini timbulan sampah Lampung"></div><div class="mini-leg" id="lcLeg"></div></div>
   <div class="card-eco p-card rv" style="--d:.1s"><div class="card-h"><h3>Wilayah dengan timbulan tertinggi<?=$L?' · '.$L['tahun']:''?></h3></div>
    <?php if($S['top']):$mx=max(array_column($S['top'],'tahunan'))?:1;foreach($S['top'] as $i=>$t):?><div class="rk"><span class="rk-n"><?=$i+1?></span><div class="rk-t"><b><?=e($t['nama'])?></b><small><?=nf($t['harian'],1)?> ton/hari</small><div class="bar-i mt-1"><i style="width:<?=round($t['tahunan']/$mx*100)?>%"></i></div></div><b><?=nf($t['tahunan'])?></b></div><?php endforeach?><p class="note">Satuan: ton/tahun.</p>
    <?php else:?><div class="empty"><i class="bi bi-bar-chart"></i><span>Belum ada data.</span></div><?php endif?></div></div></div></section>

 <section class="sec"><div class="sec-h rv"><div><span class="eyebrow">Fitur analisis data</span><h2>Dari angka mentah menjadi wawasan</h2></div></div>
  <div class="sec-in"><div class="feat3">
   <div class="feat rv"><div class="f-ico"><i class="bi bi-lightbulb-fill"></i></div><h3>Insight otomatis</h3><p>Pola kenaikan, wilayah dominan, dan anomali dirangkum otomatis dari data SIPSN yang tersedia.</p><a class="more" href="/analisis">Lihat analisis <i class="bi bi-arrow-right"></i></a></div>
   <div class="feat lime rv" style="--d:.08s"><div class="f-ico"><i class="bi bi-graph-up-arrow"></i></div><h3>Perbandingan antar tahun</h3><p>Year-over-year dihitung hanya pada wilayah yang sebanding, agar kenaikan semu akibat cakupan tidak menyesatkan.</p><a class="more" href="/statistik">Lihat statistik <i class="bi bi-arrow-right"></i></a></div>
   <div class="feat rv" style="--d:.16s"><div class="f-ico"><i class="bi bi-map-fill"></i></div><h3>Peta spasial berlapis</h3><p>Timbulan, laporan warga, bank sampah, dan fasilitas pengolahan dalam satu peta yang dapat diekspor.</p><a class="more" href="/peta">Jelajahi peta <i class="bi bi-arrow-right"></i></a></div></div></div></section>

 <section class="sec alt"><div class="sec-in"><div class="preview-grid pg-rev">
  <div class="rv"><span class="eyebrow">Pelaporan masyarakat</span><h2 class="mt-2">Temukan timbunan liar? Laporkan dalam tiga langkah.</h2><p class="text-muted">Tanpa perlu akun. Setiap laporan mendapat nomor tiket sehingga Anda bisa memantau penanganannya.</p>
   <div class="d-flex gap-2 flex-wrap mb-3"><a class="btn btn-eco btn-lg" href="/lapor">Buat laporan sekarang</a><a class="btn btn-outline-success btn-lg" href="/cek">Lacak tiket</a></div>
   <p class="small text-muted mb-0"><b><?=nf($rep['total'])?></b> laporan diterima · <b><?=nf($rep['proses'])?></b> sedang ditangani · <b><?=nf($rep['selesai'])?></b> selesai</p></div>
  <div class="steps3 rv" style="--d:.1s;grid-template-columns:1fr"><div class="step-c"><h4>Ambil foto &amp; tag lokasi</h4><p>Lampirkan foto, gunakan GPS atau tandai titik di peta.</p></div><div class="step-c"><h4>Verifikasi &amp; disposisi</h4><p>Admin memeriksa laporan lalu menugaskan petugas wilayah.</p></div><div class="step-c"><h4>Tindakan lapangan</h4><p>Petugas menangani, melampirkan bukti, dan menutup laporan.</p></div></div></div></div></section>

 <section class="sec"><div class="sec-h rv"><div><span class="eyebrow">Ekonomi sirkular berbasis warga</span><h2>Ubah sampah menjadi nilai manfaat</h2></div><a class="btn btn-outline-success" href="/banksampah">Direktori lengkap <i class="bi bi-arrow-right"></i></a></div>
  <div class="sec-in"><?php if($banks):?><div class="feat3"><?php foreach($banks as $i=>$b):?><a class="feat lift rv" style="--d:<?=$i*.08?>s;color:inherit;display:block" href="/banksampah/<?=$b['id']?>"><div class="f-ico"><i class="bi bi-recycle"></i></div><h3><?=e($b['name'])?></h3><p><i class="bi bi-geo-alt"></i> <?=e(trim(($b['kecamatan']?$b['kecamatan'].', ':'').$b['kabupaten']))?></p><p class="small mt-1"><?=e($b['hours']?:'Jam operasional belum dicantumkan')?></p><?php if($b['is_demo']):?><span class="tag tag-warn mt-2"><i class="bi bi-exclamation-triangle-fill"></i> Belum diverifikasi</span><?php endif?></a><?php endforeach?></div>
   <?php else:?><div class="card-eco p-card"><div class="empty"><i class="bi bi-shop"></i><b>Belum ada bank sampah terdaftar</b><span>Administrator dapat menambahkannya dari panel admin.</span></div></div><?php endif?></div></section>

 <section class="sec" style="padding-top:2rem"><div class="wrap"><div class="cta-band rv" data-bg="/assets/img/jalur-hutan.webp"><h2>Mulai langkah kecil untuk Lampung yang lebih bersih.</h2><p>Setiap laporan, setiap kilogram sampah yang dipilah, dan setiap data yang dibuka adalah kontribusi nyata.</p><div class="d-flex gap-2 justify-content-center flex-wrap"><a class="btn btn-lime btn-lg" href="/lapor">Buat laporan</a><a class="btn btn-glass btn-lg" href="/banksampah">Temukan bank sampah</a></div></div>
  <p class="text-center text-muted small mt-3">Foto latar adalah foto stok dan ilustrasi dekoratif, bukan dokumentasi fasilitas tertentu.</p></div></section>
 <script type="application/json" id="landData"><?=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
 <?php page_end();}

/* bank_rows() ada di api.php; muat bila perlu */
function bank_rows_safe():array{if(!function_exists('bank_rows'))require_once __DIR__.'/api.php';return bank_rows();}

function h_info(){
 $tentang=req_path()==='/tentang';
 page_start($tentang?'Tentang EcoTrack':'Informasi Lingkungan',['shell'=>'pub','solid'=>true,'active'=>'','page'=>'info','desc'=>'Informasi pengelolaan sampah, sumber data, dan metodologi EcoTrack Lampung.']);?>
 <div class="wrap narrow" style="padding-top:2rem">
 <?php if($tentang):?>
  <span class="eyebrow">Tentang</span><h1 class="mt-2">Apa itu EcoTrack Lampung?</h1>
  <p class="lead text-muted">EcoTrack Lampung adalah platform visualisasi dan analisis data lingkungan Provinsi Lampung. Data timbulan sampah kabupaten/kota dari SIPSN KLHK diolah menjadi dashboard, peta, grafik, dan insight otomatis.</p>
  <p>EcoTrack juga mempertemukan warga dan petugas: warga melaporkan sampah dan pencemaran tanpa perlu akun, petugas menindaklanjuti, dan semua orang dapat memantau perkembangannya. Tujuannya sederhana: pengelolaan lingkungan yang transparan, berbasis data, dan mudah diikuti masyarakat.</p>
  <div class="d-flex gap-2 flex-wrap mb-4"><a class="btn btn-eco" href="/dashboard">Buka dashboard</a><a class="btn btn-outline-success" href="/lapor">Mulai melapor</a></div>
  <section class="card-eco p-card mb-3"><h2 class="h5">Sumber data &amp; metodologi</h2><ul class="mb-0">
   <li><b>Timbulan sampah:</b> SIPSN – KLHK (kolom tahun, periode, provinsi, kabupaten/kota, timbulan harian, timbulan tahunan).</li>
   <li>Jumlah kab/kota terdata berbeda tiap tahun; perbandingan antar tahun memakai <b>wilayah sebanding</b>.</li>
   <li>Wilayah tanpa data ditampilkan “tidak tersedia”, <b>tidak pernah dianggap nol</b>.</li>
   <li>Kategori peta memakai kuartil seluruh data (tetap untuk semua tahun).</li>
   <li><b>Batas wilayah:</b> data batas administrasi kabupaten/kota Kemendagri; peta dasar © OpenStreetMap.</li>
   <li>Foto latar sebagian adalah ilustrasi buatan AI dan foto stok; bersifat dekoratif dan bukan dokumentasi fasilitas.</li></ul></section>
  <section class="card-eco p-card mb-3"><h2 class="h5">Privasi pelapor</h2><p class="mb-0">Nama dan kontak pelapor hanya dapat dilihat administrator dan petugas yang menangani. Halaman publik hanya menampilkan judul, kategori, lokasi, dan status laporan. Foto diproses ulang untuk menghapus metadata lokasi bawaan kamera.</p></section>
  <section class="card-eco p-card"><h2 class="h5">Kontak</h2><p class="mb-0">Bandar Lampung, Lampung<?=env('CONTACT_EMAIL')?' · <a href="mailto:'.e(env('CONTACT_EMAIL')).'">'.e(env('CONTACT_EMAIL')).'</a>':''?></p></section>
 <?php else:?>
  <span class="eyebrow">Informasi lingkungan</span><h1 class="mt-2">Mengapa data timbulan sampah penting?</h1>
  <p class="lead text-muted">Timbulan sampah menggambarkan banyaknya sampah yang dihasilkan suatu wilayah. Data ini menjadi dasar perencanaan sarana pengangkutan, TPS/TPS3R, TPA, dan program pengurangan sampah dari sumber.</p>
  <p>Dengan memantau angka dari tahun ke tahun, pemerintah daerah dan masyarakat dapat menilai apakah upaya pengelolaan berjalan efektif.</p>
  <div class="grid cols-2 mb-4"><section class="card-eco p-card"><h2 class="h5">Hierarki pengelolaan sampah</h2><div class="hier"><div><b>1</b> Hindari &amp; kurangi dari sumber</div><div><b>2</b> Gunakan ulang (reuse)</div><div><b>3</b> Daur ulang (recycle)</div><div><b>4</b> Olah (kompos, bank sampah, TPS3R)</div><div><b>5</b> Residu ke TPA yang dikelola baik</div></div></section>
   <section class="card-eco p-card"><h2 class="h5">Yang bisa dilakukan warga</h2><ul class="mb-0"><li>Pilah sampah organik, anorganik, dan residu di rumah.</li><li>Setorkan sampah anorganik ke <a href="/banksampah">bank sampah</a> terdekat.</li><li>Olah sisa makanan menjadi kompos.</li><li>Kurangi plastik sekali pakai; bawa tas dan botol sendiri.</li><li>Laporkan penumpukan sampah liar melalui <a href="/lapor">EcoTrack</a>.</li><li>Jangan membakar sampah; asapnya mencemari udara.</li></ul></section></div>
  <section class="card-eco p-card mb-3"><h2 class="h5">Kerangka hukum</h2><p class="mb-0">UU No. 18 Tahun 2008 tentang Pengelolaan Sampah membedakan pengurangan dan penanganan sampah; Perpres No. 97 Tahun 2017 (Jakstranas) menetapkan target nasional pengurangan 30% dan penanganan 70% pada 2025.</p></section>
  <div class="gallery mb-4"><figure><img loading="lazy" src="/assets/img/bersih-bersih-sm.webp" alt="Relawan memungut sampah di jalur hutan"><figcaption>Aksi bersih-bersih</figcaption></figure><figure><img loading="lazy" src="/assets/img/komunitas-sm.webp" alt="Ilustrasi komunitas daur ulang"><figcaption>Ilustrasi komunitas</figcaption></figure><figure><img loading="lazy" src="/assets/img/daur-ulang-sm.webp" alt="Ilustrasi fasilitas daur ulang plastik"><figcaption>Ilustrasi daur ulang</figcaption></figure><figure><img loading="lazy" src="/assets/img/sungai-sm.webp" alt="Ilustrasi pembersihan sungai"><figcaption>Ilustrasi bersih sungai</figcaption></figure></div>
  <div class="cta-card" style="--img:url(/assets/img/jalur-hutan.webp)"><h3>Lihat kondisi di wilayah Anda</h3><p>Buka dashboard untuk melihat timbulan sampah per kabupaten/kota.</p><a class="btn btn-lime" href="/dashboard">Buka Dashboard</a></div>
 <?php endif?></div>
 <?php page_end();}
