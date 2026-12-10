<?php
/* Halaman analitik publik: Dashboard, Data Timbulan (SIPSN) + API JSON/CSV, Analisis, Statistik, Peta.
   Perhitungan grafik dilakukan di browser (eco.js/pages.js) dari satu dataset JSON agar semua halaman konsisten. */
require_once __DIR__.'/../layout.php';

const SORTS=['tahun_desc','tahun_asc','harian_desc','harian_asc','tahunan_desc','tahunan_asc','nama'];
const SIPSN_COLS=['tahun','periode','nama_provinsi','nama_kabkota','jml_timbulan_harian','jml_timbulan_tahun'];

function coverage_info():array{
 try{$r=q('SELECT tahun,COUNT(*) n FROM waste_generation_sipsn GROUP BY tahun ORDER BY tahun')->fetchAll();}catch(Throwable $x){return ['years'=>[],'min'=>0,'max'=>0];}
 $n=array_map('intval',array_column($r,'n'));return ['years'=>array_column($r,'tahun'),'min'=>$n?min($n):0,'max'=>$n?max($n):0,'n'=>$n];}

/* Keterangan sumber, satuan, dan tanggal pembaruan data (dari riwayat impor yang tercatat; tidak dikarang) */
function src_meta(?string $t=null,bool $query=true):string{
 if($query&&$t===null){try{$t=q('SELECT imported_at FROM sipsn_imports WHERE status<>? ORDER BY id DESC LIMIT 1',['rolled_back'])->fetchColumn()?:null;}catch(Throwable $x){}}
 return '<span class="pill"><i class="bi bi-patch-check-fill"></i> Sumber: SIPSN KLHK</span><span class="pill"><i class="bi bi-rulers"></i> Satuan: ton/hari &amp; ton/tahun</span><span class="pill"><i class="bi bi-clock-history"></i> '.($t?'Data diperbarui '.e(dt($t,false)):'Tanggal pembaruan tidak tercatat').'</span>';}

function h_dashboard(){
 $rep=null;$bk=0;$bkv=0;$fac=null;$recent=[];$demoN=0;$impAt=null;
 try{
  $agg=q("SELECT r.a,r.b,r.c,r.d,r.demo,w.bk,w.bkv,(SELECT imported_at FROM sipsn_imports WHERE COALESCE(status,'applied')<>'rolled_back' ORDER BY id DESC LIMIT 1) imp_at FROM (SELECT SUM(status<>'Ditolak' AND is_demo=0) a,SUM(status='Selesai' AND is_demo=0) b,SUM(status IN ('Diverifikasi','Ditugaskan','Dalam Proses') AND is_demo=0) c,SUM(status='Menunggu' AND is_demo=0) d,SUM(status<>'Ditolak' AND is_demo=1) demo FROM reports) r,(SELECT COUNT(*) bk,COALESCE(SUM(is_demo=0),0) bkv FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif') w")->fetch();
  $rep=['a'=>(int)$agg['a'],'b'=>(int)$agg['b'],'c'=>(int)$agg['c'],'d'=>(int)$agg['d']];
  $demoN=(int)$agg['demo'];$bk=(int)$agg['bk'];$bkv=(int)$agg['bkv'];$impAt=$agg['imp_at']?:null;
 }catch(Throwable $x){
  try{$r=q("SELECT COUNT(*) a,SUM(status='Selesai') b,SUM(status IN ('Diverifikasi','Ditugaskan','Dalam Proses')) c,SUM(status='Menunggu') d FROM reports WHERE status<>'Ditolak' AND is_demo=0")->fetch();$rep=$r;
   $demoN=(int)q("SELECT COUNT(*) FROM reports WHERE status<>'Ditolak' AND is_demo=1")->fetchColumn();
   $bk=(int)q("SELECT COUNT(*) FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif'")->fetchColumn();$bkv=(int)q("SELECT COUNT(*) FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif' AND is_demo=0")->fetchColumn();}catch(Throwable $y){}
 }
 try{$fac=q("SELECT COUNT(*) n,COALESCE(SUM(status='Beroperasi'),0) ops FROM facilities")->fetch();}catch(Throwable $x){}
 try{$recent=q("SELECT r.ticket,r.title,r.status,r.urgency,r.created_at,c.name cat,l.kabupaten FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id WHERE r.status<>'Ditolak' AND r.is_demo=0 ORDER BY r.id DESC LIMIT 4")->fetchAll();}catch(Throwable $x){}
 $u=user();
 $act='<div class="d-flex gap-2 flex-wrap"><button class="btn btn-eco" type="button" id="btnSummary"><i class="bi bi-file-earmark-pdf"></i> Unduh ringkasan (PDF)</button>'.($u&&$u['role']==='admin'?'<a class="btn btn-outline-success" href="/admin/sipsn"><i class="bi bi-arrow-repeat"></i> Kelola data SIPSN</a>':'').'</div>';
 page_start('Dashboard Lingkungan Lampung',['shell'=>'data','meta'=>src_meta($impAt,$impAt===null),'active'=>'dash','page'=>'dash','filters'=>true,'nature'=>true,'dataset'=>true,'libs'=>['chart','leaflet'],'js'=>['extras.js','pages.js'],'h1'=>'Selamat datang di EcoTrack Lampung','sub'=>'Pusat pemantauan timbulan sampah 15 kabupaten/kota Provinsi Lampung berbasis data SIPSN, lengkap dengan peta, insight otomatis, dan laporan warga.','actions'=>$act]);?>
 <div class="stat-grid" id="cards" data-skel><?php for($i=0;$i<4;$i++):?><div class="stat-card skel"><div class="sc-i"></div><div class="sc-b"><div class="sk l1"></div><div class="sk l2"></div></div></div><?php endfor?></div>
 <h2 class="dash-sec">Timbulan sampah <small>Sumber: SIPSN KLHK</small></h2>
 <div class="dash-grid">
  <section class="card-eco p-card g-trend"><div class="card-h"><h3>Tren Timbulan Sampah</h3></div><div class="chart-h"><canvas id="cTrend"></canvas></div><p class="note" id="trendNote"></p></section>
  <section class="card-eco p-card g-rank"><div class="card-h"><h3>5 Wilayah Tertinggi</h3><a href="/analisis">Perbandingan lengkap</a></div><div id="rankBox" data-skel></div></section>
  <section class="card-eco p-card g-map"><div class="card-h"><h3>Peta Sebaran Timbulan Sampah</h3><a href="/peta">Buka peta</a></div><div id="miniMap" class="mini-map" data-skel></div><div class="mini-leg" id="miniLeg"></div><p class="note mb-0">Kategori berdasarkan kuartil seluruh data SIPSN. Wilayah abu-abu = data tidak tersedia, bukan nol.</p></section>
  <section class="card-eco p-card g-ins"><div class="card-h"><h3>Insight Utama</h3><a href="/analisis">Lihat semua</a></div><div id="insBox" data-skel></div></section>
 </div>
 <h2 class="dash-sec">Laporan masyarakat &amp; layanan <small>Terpisah dari data SIPSN</small></h2>
 <div class="dash-grid dash-grid-b">
  <section class="card-eco p-card g-svc"><div class="card-h"><h3>Laporan Masyarakat</h3><a href="/lapor">Buat laporan</a></div>
   <?php if($rep):?><div class="svc-stats"><div><b><?=(int)$rep['a']?></b><small>Total laporan</small></div><div><b><?=(int)$rep['d']?></b><small>Menunggu</small></div><div><b><?=(int)$rep['c']?></b><small>Diproses</small></div><div><b><?=(int)$rep['b']?></b><small>Selesai</small></div></div>
   <?php if($demoN>0):?><p class="note"><i class="bi bi-info-circle"></i> <?=$demoN?> laporan simulasi untuk demonstrasi tidak dihitung pada angka di atas.</p><?php endif;else:?><p class="note">Statistik laporan belum tersedia.</p><?php endif?>
   <div class="d-flex gap-2 flex-wrap mt-2"><a class="btn btn-eco btn-sm" href="/lapor"><i class="bi bi-megaphone"></i> Laporkan</a><a class="btn btn-outline-success btn-sm" href="/cek"><i class="bi bi-search"></i> Cek status</a></div></section>
  <section class="card-eco p-card g-fac"><div class="card-h"><h3>Bank Sampah &amp; Fasilitas</h3><a href="/banksampah">Direktori</a></div>
   <div class="svc-stats"><div><b><?=$bkv?></b><small>Bank sampah terverifikasi</small></div><div><b><?=max(0,$bk-$bkv)?></b><small>Menunggu verifikasi</small></div><div><b><?=(int)($fac['n']??0)?></b><small>Fasilitas pengolahan</small></div><div><b><?=(int)($fac['ops']??0)?></b><small>Beroperasi</small></div></div>
   <?php if(!$fac||!(int)$fac['n']):?><p class="note"><i class="bi bi-info-circle"></i> Data TPA, TPST, dan TPS3R belum dimasukkan administrator.</p><?php endif?></section>
  <section class="card-eco p-card g-recent"><div class="card-h"><h3>Laporan lapangan terbaru</h3><a href="/peta">Lihat di peta</a></div>
   <?php if(!$recent):?><div class="empty"><i class="bi bi-inbox"></i><span>Belum ada laporan masyarakat yang diverifikasi.</span></div><?php endif?>
   <?php foreach($recent as $r):?><div class="rep-i"><div class="d-flex justify-content-between gap-2"><b><?=e($r['title'])?></b><?=badge($r['status'])?></div><small><?=e($r['cat']??'Umum')?> · <?=e($r['kabupaten'])?> · <?=e(ago($r['created_at']))?></small></div><?php endforeach?></section>
 </div>
 <section class="strip"><b>EcoTrack Lampung – data lingkungan yang mudah dipahami untuk keputusan yang lebih baik</b><div class="strip-g">
  <div><i class="bi bi-database-check"></i><span><b>Data resmi</b>Bersumber dari SIPSN KLHK</span></div><div><i class="bi bi-funnel"></i><span><b>Filter interaktif</b>Tahun &amp; wilayah memperbarui semua grafik</span></div><div><i class="bi bi-map"></i><span><b>Peta persebaran</b>Kategori berdasar kuartil data aktual</span></div><div><i class="bi bi-lightbulb"></i><span><b>Insight otomatis</b>Dihitung dari data, sadar cakupan</span></div><div><i class="bi bi-download"></i><span><b>Ekspor data</b>CSV, Excel, dan PDF</span></div></div></section>
 <?php page_end();}

/* ---------------- Data Timbulan + API ---------------- */
function h_sipsn(){
 $fmt=$_GET['format']??'';
 if($fmt!==''){
  if(!in_array($_SERVER['REQUEST_METHOD'],['GET','HEAD']))json_out(['ok'=>false,'error'=>'Metode tidak didukung'],405);
  if(!in_array($fmt,['json','csv'],true))json_out(['ok'=>false,'error'=>'Parameter format harus json atau csv'],400);
  $lim=0;$pg=1;$bad=[];
  if(isset($_GET['limit'])){if(ctype_digit((string)$_GET['limit'])&&$_GET['limit']>=1&&$_GET['limit']<=500)$lim=(int)$_GET['limit'];else $bad[]='limit';}
  if(isset($_GET['page'])){if(ctype_digit((string)$_GET['page'])&&$_GET['page']>=1)$pg=(int)$_GET['page'];else $bad[]='page';}
  $so=(string)($_GET['urut']??'tahun_desc');if(!in_array($so,SORTS,true)){$bad[]='urut';$so='tahun_desc';}
  $t=trim((string)($_GET['tahun']??''));
  $k=trim((string)($_GET['kab']??''));
  $qq=mb_substr(trim(preg_replace('/[\x00-\x1F\x7F]/u','',(string)($_GET['q']??''))),0,60);
  if($lim>0){
   try{
    $idxRows=q('SELECT tahun,periode,nama_kabkota FROM waste_generation_sipsn')->fetchAll();
   }catch(Throwable $x){json_out(['ok'=>false,'error'=>'Database tidak dapat diakses. Periksa variabel DB_* dan migrasi database.'],503);}
   $cov=[];$pers=[];$kabs=[];$last=sipsn_last_import();
   foreach($idxRows as $ir){$cov[(int)$ir['tahun']][$ir['nama_kabkota']]=1;$pers[$ir['periode']]=1;$kabs[$ir['nama_kabkota']]=1;}
   ksort($cov);$yrs=array_map('intval',array_keys($cov));
   $wList=[];foreach(WILAYAH as $n=>$kd)$wList[]=['nama'=>$n,'kode'=>$kd];
   $meta=['sumber'=>'Sistem Informasi Pengelolaan Sampah Nasional (SIPSN) - KLHK','provinsi'=>'Lampung','satuan'=>['harian'=>'ton/hari','tahunan'=>'ton/tahun'],'catatan_satuan'=>UNIT_NOTE,
    'tahun'=>$yrs,'periode'=>array_keys($pers),'jumlah_baris'=>count($idxRows),'jumlah_wilayah_terdata'=>count($kabs),'jumlah_wilayah_provinsi'=>count(WILAYAH),
    'cakupan'=>array_map('count',$cov),'wilayah'=>$wList,'import_terakhir'=>$last];
   $f=[];
   if($t!==''&&$t!=='all'){if(ctype_digit($t)&&in_array((int)$t,$yrs,true))$f['tahun']=(int)$t;else $bad[]='tahun';}
   if($k!==''&&$k!=='all'){if(isset($kabs[$k])||isset(WILAYAH[$k]))$f['kab']=$k;else $bad[]='kab';}
   if($bad)json_out(['ok'=>false,'error'=>'Parameter tidak valid: '.implode(', ',$bad),'tahun_tersedia'=>$yrs],400);
   $w=['1=1'];$p=[];
   if(isset($f['tahun'])){$w[]='tahun=?';$p[]=$f['tahun'];}
   if(isset($f['kab'])){$w[]='nama_kabkota=?';$p[]=$f['kab'];}
   if($qq!==''){$w[]='(nama_kabkota LIKE ? OR CAST(tahun AS CHAR) LIKE ?)';$lk='%'.str_replace(['%','_'],['\%','\_'],$qq).'%';array_push($p,$lk,$lk);}
   $ord=match($so){'tahun_asc'=>'tahun ASC,nama_kabkota ASC','harian_desc'=>'jml_timbulan_harian DESC,tahun DESC,nama_kabkota ASC','harian_asc'=>'jml_timbulan_harian ASC,tahun ASC,nama_kabkota ASC','tahunan_desc'=>'jml_timbulan_tahun DESC,tahun DESC,nama_kabkota ASC','tahunan_asc'=>'jml_timbulan_tahun ASC,tahun ASC,nama_kabkota ASC','nama'=>'nama_kabkota ASC,tahun ASC',default=>'tahun DESC,nama_kabkota ASC'};
   $W=implode(' AND ',$w);$off=($pg-1)*$lim;
   $total=(int)q("SELECT COUNT(*) FROM waste_generation_sipsn WHERE $W",$p)->fetchColumn();
   $raw=q("SELECT tahun,periode,nama_provinsi p,nama_kabkota k,jml_timbulan_harian h,jml_timbulan_tahun t FROM waste_generation_sipsn WHERE $W ORDER BY $ord LIMIT $lim OFFSET $off",$p)->fetchAll();
   $out=array_map(fn($x)=>['tahun'=>(int)$x['tahun'],'periode'=>(string)$x['periode'],'provinsi'=>$x['p'],'kabkota'=>$x['k'],'kode'=>WILAYAH[$x['k']]??null,'harian'=>(float)$x['h'],'tahunan'=>(float)$x['t']],$raw);
  }else{
   try{$rows=sipsn_all();}catch(Throwable $x){json_out(['ok'=>false,'error'=>'Database tidak dapat diakses. Periksa variabel DB_* dan migrasi database.'],503);}
   $meta=sipsn_meta($rows);$f=[];
   if($t!==''&&$t!=='all'){if(ctype_digit($t)&&in_array((int)$t,$meta['tahun'],true))$f['tahun']=(int)$t;else $bad[]='tahun';}
   if($k!==''&&$k!=='all'){if(in_array($k,array_column($rows,'kabkota'),true)||isset(WILAYAH[$k]))$f['kab']=$k;else $bad[]='kab';}
   if($bad)json_out(['ok'=>false,'error'=>'Parameter tidak valid: '.implode(', ',$bad),'tahun_tersedia'=>$meta['tahun']],400);
   $out=array_values(array_filter($rows,fn($r)=>(!isset($f['tahun'])||$r['tahun']===$f['tahun'])&&(!isset($f['kab'])||$r['kabkota']===$f['kab'])&&($qq===''||mb_stripos($r['kabkota'].' '.$r['tahun'],$qq)!==false)));
   usort($out,match($so){'tahun_asc'=>fn($a,$b)=>[$a['tahun'],$a['kabkota']]<=>[$b['tahun'],$b['kabkota']],'harian_desc'=>fn($a,$b)=>$b['harian']<=>$a['harian'],'harian_asc'=>fn($a,$b)=>$a['harian']<=>$b['harian'],'tahunan_desc'=>fn($a,$b)=>$b['tahunan']<=>$a['tahunan'],'tahunan_asc'=>fn($a,$b)=>$a['tahunan']<=>$b['tahunan'],'nama'=>fn($a,$b)=>[$a['kabkota'],$a['tahun']]<=>[$b['kabkota'],$b['tahun']],default=>fn($a,$b)=>[$b['tahun'],$a['kabkota']]<=>[$a['tahun'],$b['kabkota']]});
   $total=count($out);
  }
  if($fmt==='csv'){while(ob_get_level())ob_end_clean();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="timbulan_sampah_sipsn.csv"');header('Cache-Control: public, max-age=0, s-maxage=120, stale-while-revalidate=600');echo "\xEF\xBB\xBF";$o=fopen('php://output','w');fputcsv($o,SIPSN_COLS);foreach($out as $r)fputcsv($o,[$r['tahun'],$r['periode'],$r['provinsi'],$r['kabkota'],$r['harian'],$r['tahunan']]);exit;}
  json_out(['ok'=>true,'meta'=>$meta+['filter'=>$f+['q'=>$qq,'urut'=>$so],'total'=>$total,'halaman'=>$lim?$pg:null,'per_halaman'=>$lim?:null],'data'=>$out],200,'public, max-age=0, s-maxage=120, stale-while-revalidate=600');}
 $u=user();$adm=$u&&$u['role']==='admin';
 $act=$adm?'<a class="btn btn-eco" href="/admin/sipsn"><i class="bi bi-upload"></i> Impor &amp; kelola dataset</a>':'';
 page_start('Data Timbulan Sampah',['shell'=>'data','meta'=>src_meta(),'active'=>'data','page'=>'data','filters'=>true,'dataset'=>true,'js'=>['extras.js','pages.js'],'h1'=>'Data Timbulan Sampah','sub'=>'Tabel data timbulan sampah kabupaten/kota Provinsi Lampung dari SIPSN KLHK. Gunakan filter, pencarian, dan urutan untuk menelusuri data; klik baris untuk melihat detail.','actions'=>$act]);?>
 <section class="card-eco p-card mb-3">
  <div class="tbl-tools"><div class="tt-search"><i class="bi bi-search"></i><input id="tSearch" type="search" class="form-control form-control-sm" placeholder="Cari kabupaten/kota atau tahun…" aria-label="Cari di tabel" maxlength="60"></div>
   <div class="tt-right"><label class="small text-muted" for="tPer">Baris</label><select id="tPer" class="form-select form-select-sm"><option>10</option><option selected>15</option><option>25</option><option>50</option></select>
    <div class="btn-group" role="group" aria-label="Ekspor data"><button class="btn btn-outline-success btn-sm" id="btnCsv" type="button"><i class="bi bi-filetype-csv"></i> CSV</button><button class="btn btn-outline-success btn-sm" id="btnXlsx" type="button"><i class="bi bi-file-earmark-excel"></i> Excel</button><button class="btn btn-outline-success btn-sm" id="btnPdf" type="button"><i class="bi bi-file-earmark-pdf"></i> PDF</button></div></div></div>
  <div class="table-responsive"><table class="table eco-table" id="tbl"><thead><tr><th data-k="no">No</th><th data-k="tahun" class="sortable">Tahun</th><th data-k="periode" class="sortable">Periode</th><th data-k="provinsi" class="sortable">Provinsi</th><th data-k="kabkota" class="sortable">Kabupaten/Kota</th><th data-k="harian" class="sortable num">Timbulan harian<small>ton/hari</small></th><th data-k="tahunan" class="sortable num">Timbulan tahunan<small>ton/tahun</small></th></tr></thead><tbody id="tblBody"><tr><td colspan="7" class="text-center text-muted" style="padding:2.5rem"><span class="spinner"></span> Memuat data…</td></tr></tbody></table></div>
  <div class="tbl-foot"><small class="text-muted" id="tblInfo"></small><nav aria-label="Halaman tabel"><ul class="pagination" id="tblPager"></ul></nav></div>
  <p class="note"><i class="bi bi-info-circle"></i> <?=e(UNIT_NOTE)?></p></section>
 <section class="card-eco p-card mb-3" id="missBox" hidden></section>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3><i class="bi bi-code-slash"></i> API data terbuka</h3><span class="tag">tanpa token · baca-saja</span></div>
  <p class="small text-muted">Dataset yang sama tersedia sebagai JSON/CSV untuk riset. Parameter: <code>tahun</code>, <code>kab</code>, <code>q</code>, <code>urut</code>, <code>limit</code> (1–500), <code>page</code>.</p>
  <pre class="mono" style="background:var(--bg);padding:.8rem;border-radius:10px;overflow:auto;margin:0">GET /sipsn?format=json&amp;tahun=2025&amp;limit=50
GET /sipsn?format=csv&amp;kab=Kota Metro</pre></section>
 <?php page_end();}

/* ---------------- Analisis ---------------- */
function h_analisis(){
 $cov=coverage_info();$comp=[];$fac=[];
 try{$comp=q("SELECT tahun,wilayah,material,persen,source FROM waste_composition WHERE tahun=(SELECT MAX(tahun) FROM waste_composition) ORDER BY wilayah,persen DESC")->fetchAll();}catch(Throwable $x){}
 try{$fac=q("SELECT kind,COUNT(*) n,SUM(capacity_ton_day) cap,SUM(status='Beroperasi') ops FROM facilities GROUP BY kind ORDER BY kind")->fetchAll();}catch(Throwable $x){}
 page_start('Analisis Data',['shell'=>'data','meta'=>src_meta(),'active'=>'analisis','page'=>'analisis','filters'=>true,'dataset'=>true,'libs'=>['chart'],'js'=>['extras.js','pages.js'],'h1'=>'Analisis Data Timbulan Sampah','sub'=>'Temuan, perhatian, dan saran pengelolaan yang dihitung otomatis dari data SIPSN dengan memperhatikan perbedaan cakupan wilayah.']);?>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Insight &amp; Rekomendasi</h3><span class="tag">dihitung dari data aktual</span></div><div class="grid cols-3" id="insFull" data-skel></div></section>
 <div class="split mb-3" style="align-items:stretch">
  <section class="card-eco p-card"><div class="card-h"><h3>Perbandingan Antarwilayah</h3><span class="tag" id="cmpBasis"></span></div><div class="table-responsive"><table class="eco-table"><thead><tr><th>#</th><th>Kabupaten/Kota</th><th class="num">Harian<small>ton/hari</small></th><th class="num">Tahunan<small>ton/tahun</small></th><th class="num">Kontribusi</th><th class="num">vs rata-rata</th><th>Kategori</th></tr></thead><tbody id="cmpBody"></tbody></table></div></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Tren per Wilayah</h3></div><div id="regTrendBox" class="chart-h"><canvas id="cReg"></canvas></div><p class="note mb-0" id="regTrendNote"></p></section></div>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Perubahan Nilai Tiap Wilayah dari Tahun ke Tahun</h3><span class="tag">ton/tahun · % vs tahun sebelumnya</span></div><div class="table-responsive"><table class="eco-table"><thead><tr id="chgHead"></tr></thead><tbody id="chgBody"></tbody></table></div><p class="note mb-0">Persentase hanya dihitung bila data tahun sebelumnya (berurutan) tersedia. “Tidak tersedia” berarti wilayah tidak melapor pada tahun itu dan tidak dianggap nol.</p></section>
<section class="card-eco p-card mb-3"><div class="card-h"><h3>Matriks Kinerja Wilayah</h3><span class="tag">timbulan · laporan · bank sampah</span></div><div class="table-responsive" style="max-height:420px"><table class="eco-table"><thead><tr><th>Kab/Kota</th><th class="num">Timbulan harian<small>ton/hari</small></th><th class="num">Laporan</th><th class="num">Selesai</th><th class="num">Bank sampah</th></tr></thead><tbody id="matrixBody"><tr><td colspan="5" class="nd">Memuat…</td></tr></tbody></table></div><p class="note mb-0">Laporan nyata (tanpa data simulasi) dan bank sampah terverifikasi dihitung dari basis data EcoTrack per kabupaten/kota; “–” berarti tidak ada.</p></section>
  <div class="grid cols-3 mb-3">
  <section class="card-eco p-card"><div class="card-h"><h3>Komposisi material</h3><?php if($comp):?><span class="tag"><?=e($comp[0]['tahun'])?></span><?php endif?></div>
   <?php if($comp):foreach($comp as $c):?><div class="mb-2"><div class="d-flex justify-content-between small"><span><?=e($c['material'])?> <small class="text-muted">· <?=e($c['wilayah'])?></small></span><b><?=nf($c['persen'],1)?>%</b></div><div class="bar-i"><i style="width:<?=min(100,(float)$c['persen'])?>%"></i></div></div><?php endforeach;$sum=array_sum(array_map(fn($c)=>(float)$c['persen'],$comp));$srcs=array_unique(array_filter(array_column($comp,'source')));?><p class="note mb-0">Total <?=nf($sum,1)?>%<?=abs($sum-100)>1?' — belum mencapai 100%, komposisi belum lengkap':''?> · Sumber: <?=$srcs?e(implode('; ',$srcs)):'belum dicantumkan administrator'?></p><?php else:?><div class="empty"><i class="bi bi-pie-chart"></i><b>Belum ada data komposisi</b><span>Distribusi material (organik, plastik, kertas, dst.) belum tersedia di dataset SIPSN yang diimpor. Admin dapat memasukkannya di menu Fasilitas &amp; Komposisi.</span></div><?php endif?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Fasilitas pengolahan</h3></div>
   <?php if($fac):?><table class="eco-table"><thead><tr><th>Jenis</th><th class="num">Unit</th><th class="num">Beroperasi</th><th class="num">Kapasitas<small>ton/hari</small></th></tr></thead><tbody><?php foreach($fac as $f):?><tr><td><?=e($f['kind'])?></td><td class="num"><?=(int)$f['n']?></td><td class="num"><?=(int)$f['ops']?></td><td class="num"><?=$f['cap']!==null?nf($f['cap'],1):'–'?></td></tr><?php endforeach?></tbody></table><a class="btn btn-outline-success btn-sm mt-2" href="/peta">Lihat di peta</a>
   <?php else:?><div class="empty"><i class="bi bi-buildings"></i><b>Belum ada data fasilitas</b><span>TPA, TPST, TPS3R, dan RDF belum dimasukkan. Data diisi administrator dari sumber resmi.</span></div><?php endif?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Keterbatasan data</h3></div><div class="empty" style="align-items:flex-start;text-align:left"><i class="bi bi-exclamation-circle"></i><b>Cakupan wilayah belum seragam</b><span>Kab/kota terdata berbeda tiap tahun (<?=$cov['min']?>–<?=$cov['max']?> dari <?=count(WILAYAH)?>). Karena itu total antar tahun tidak sebanding langsung, perubahan hanya dihitung pada wilayah yang terdata di kedua tahun, dan EcoTrack tidak menampilkan proyeksi/prediksi.</span></div></section></div>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Ekspor dataset</h3></div><div class="d-flex gap-2 flex-wrap"><a class="btn btn-outline-success" href="/sipsn?format=csv"><i class="bi bi-filetype-csv"></i> CSV lengkap</a><a class="btn btn-outline-success" href="/sipsn?format=json"><i class="bi bi-filetype-json"></i> JSON lengkap</a><a class="btn btn-outline-success" href="/api/komposisi"><i class="bi bi-pie-chart"></i> Komposisi (JSON)</a><a class="btn btn-outline-success" href="/sipsn"><i class="bi bi-table"></i> Tabel &amp; Excel/PDF</a></div></section>
 <?php page_end();}

/* ---------------- Statistik ---------------- */
function h_statistik(){
 page_start('Statistik Tahunan',['shell'=>'data','meta'=>src_meta(),'active'=>'stat','page'=>'stat','filters'=>true,'dataset'=>true,'libs'=>['chart'],'js'=>['extras.js','pages.js'],'h1'=>'Statistik Tahunan','sub'=>'Ringkasan timbulan sampah per tahun beserta cakupan pelaporan, sehingga perbandingan antar tahun dapat dibaca dengan adil.','actions'=>'<div class="btn-group"><button class="btn btn-outline-success btn-sm" id="btnYrCsv" type="button"><i class="bi bi-filetype-csv"></i> CSV</button><button class="btn btn-outline-success btn-sm" id="btnYrXlsx" type="button"><i class="bi bi-file-earmark-excel"></i> Excel</button><button class="btn btn-outline-success btn-sm" id="btnYrPdf" type="button"><i class="bi bi-file-earmark-pdf"></i> PDF</button></div>']);?>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Ringkasan per Tahun</h3><span class="tag">mengikuti filter wilayah &amp; pencarian</span></div><div class="table-responsive"><table class="eco-table" id="yrTbl"><thead><tr><th>Tahun</th><th class="num">Kab/kota terdata</th><th class="num">Total tahunan<small>ton/tahun</small></th><th class="num">Total harian<small>ton/hari</small></th><th class="num">Rata-rata/wilayah<small>ton/tahun</small></th><th class="num">Median<small>ton/tahun</small></th><th>Tertinggi</th><th>Terendah</th></tr></thead><tbody id="yrBody"></tbody></table></div><p class="note mb-0">Jumlah wilayah yang melapor berbeda tiap tahun, sehingga total antar tahun tidak sebanding secara langsung.</p></section>
 <div class="split even mb-3" style="align-items:stretch">
  <section class="card-eco p-card"><div class="card-h"><h3>Total Terlapor &amp; Cakupan Wilayah</h3></div><div class="chart-h"><canvas id="cTot"></canvas></div><p class="note mb-0">Dua sumbu berbeda satuan: batang = ton/tahun (kiri), garis = jumlah kab/kota (kanan).</p></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Perubahan pada Wilayah Sebanding (Year-over-Year)</h3></div><div id="lflBox" class="chart-h"><canvas id="cLfl"></canvas></div>
   <div class="table-responsive mt-2"><table class="eco-table"><thead><tr><th>Pasangan</th><th class="num">Wilayah</th><th class="num">Total awal</th><th class="num">Total akhir</th><th class="num">Perubahan</th></tr></thead><tbody id="lflBody"></tbody></table></div></section></div>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Matriks Wilayah × Tahun (heatmap)</h3><span class="tag">timbulan tahunan (ton/tahun)</span></div><div class="table-responsive"><table class="eco-table heat-t"><thead><tr id="heatHead"></tr></thead><tbody id="heatBody"></tbody></table></div><div class="heat-leg" id="heatLeg"></div></section>
 <section class="card-eco p-card mb-3"><div class="card-h"><h3>Ringkasan temuan</h3></div><div id="insBox" data-skel></div></section>
 <?php page_end();}

/* ---------------- Peta ---------------- */
function h_peta(){
 page_start('Peta Persebaran',['shell'=>'data','active'=>'peta','page'=>'peta','filters'=>true,'dataset'=>true,'libs'=>['leaflet'],'js'=>['mapkit.js','pages.js'],'h1'=>'Peta Persebaran Timbulan Sampah','sub'=>'Sebaran timbulan sampah kabupaten/kota Provinsi Lampung berdasarkan data SIPSN, dilengkapi layer bank sampah, fasilitas pengolahan, dan laporan masyarakat.']);?>
 <div class="map-grid">
  <section class="card-eco p-card"><div class="card-h"><h3>Peta Timbulan Sampah</h3><span class="tag" id="mapBasis"></span></div>
   <div class="layer-tg" role="group" aria-label="Layer peta"><label><input type="checkbox" id="layerRep" checked> Laporan warga <small class="text-muted" id="repCount"></small></label><label><input type="checkbox" id="layerBank" checked> Bank sampah <small class="text-muted" id="bankCount"></small></label><label><input type="checkbox" id="layerFac" checked> TPA/TPS3R <small class="text-muted" id="facCount"></small></label></div>
   <div id="bigMap" class="big-map" data-skel></div><div class="class-box" id="classBox"></div>
   <p class="note">Klasifikasi: kuartil (25/50/75%) dari seluruh nilai timbulan tahunan SIPSN sehingga kategori konsisten antar tahun. Wilayah tanpa data ditampilkan abu-abu (bukan nol). Batas wilayah: Kemendagri; peta dasar © OpenStreetMap.</p>
   <div class="d-flex gap-2 flex-wrap"><span class="small text-muted align-self-center">Ekspor spasial (GeoJSON):</span><a class="btn btn-outline-success btn-sm" href="/export/spasial.geojson?layer=bank">Bank sampah</a><a class="btn btn-outline-success btn-sm" href="/export/spasial.geojson?layer=fasilitas">Fasilitas</a><a class="btn btn-outline-success btn-sm" href="/export/spasial.geojson?layer=laporan">Laporan</a></div></section>
  <aside class="map-side">
   <section class="card-eco p-card"><div class="card-h"><h3>Peringkat Wilayah</h3><span class="tag">ton/tahun</span></div><ul class="reg-list" id="regList"></ul></section>
   <section class="card-eco p-card"><div class="card-h"><h3>Laporan Masyarakat</h3></div>
    <div class="d-flex gap-2 align-items-center flex-wrap mb-2"><select id="repStatus" class="form-select form-select-sm" style="width:auto" aria-label="Status laporan"><option value="">Semua status</option><?php foreach(STATUS as $s):if($s==='Ditolak')continue;?><option><?=e($s)?></option><?php endforeach?></select></div>
    <div class="rep-list" id="repList"></div><a class="btn btn-eco btn-sm mt-2" href="/lapor"><i class="bi bi-megaphone"></i> Laporkan permasalahan</a></section></aside></div>
 <?php page_end();}
