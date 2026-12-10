<?php
/* Panel administrator: ringkasan, monitoring & penanganan laporan, pengguna, audit log. Semua rute memakai need(['admin']). */
require_once __DIR__.'/../layout.php';
require_once __DIR__.'/api.php';
require_once __DIR__.'/bank.php';

function adm(string $title,string $active,array $o=[]){page_start($title,$o+['active'=>$active,'page'=>'admin']);}
/* Peringatan data: tampil di Ringkasan Admin bila pemeriksaan kualitas data menemukan galat */
function dq_alert(){require_once __DIR__.'/../dataquality.php';try{$S=dq_run()['summary'];}catch(Throwable $e){return;}if($S['err'])echo '<div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><b>Data timbulan SIPSN memiliki '.$S['err'].' pemeriksaan bergalat.</b> Angka di dashboard dapat menyesatkan. <a href="/admin/kualitas-data">Lihat detail kualitas data</a>.</div></div>';}
function schema_warn(){if(schema_version()<SCHEMA_REQUIRED)echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><div><b>Migrasi database belum lengkap.</b> Jalankan <code>php tools/migrate.php</code> agar fitur baru berfungsi penuh.</div></div>';}

function h_admin_home(){
 $u=need(['admin']);
 $k=q("SELECT r.*,w.bk,w.us FROM (SELECT COUNT(*) total,COALESCE(SUM(status='Menunggu'),0) w,COALESCE(SUM(status='Diverifikasi'),0) v,COALESCE(SUM(status='Ditugaskan'),0) t,COALESCE(SUM(status='Dalam Proses'),0) p,COALESCE(SUM(status='Selesai'),0) s,COALESCE(SUM(status='Ditolak'),0) x,COALESCE(SUM(urgency='tinggi' AND status NOT IN ('Selesai','Ditolak')),0) hot FROM reports) r,(SELECT (SELECT COUNT(*) FROM waste_banks WHERE COALESCE(status,'Buka')<>'Nonaktif') bk,(SELECT COUNT(*) FROM users WHERE is_active=1) us) w")->fetch();
 $bk=(int)$k['bk'];$us=(int)$k['us'];
 $wait=q("SELECT r.id,r.ticket,r.title,r.urgency,r.created_at,l.kabupaten FROM reports r LEFT JOIN locations l ON l.id=r.location_id WHERE r.status='Menunggu' ORDER BY FIELD(r.urgency,'tinggi','sedang','rendah'),r.id LIMIT 6")->fetchAll();
 $mon=q("SELECT DATE_FORMAT(created_at,'%Y-%m') m,COUNT(*) n FROM reports WHERE created_at>=DATE_SUB(CURDATE(),INTERVAL 5 MONTH) GROUP BY m ORDER BY m")->fetchAll();
 $log=q('SELECT user_name,role,action,entity,entity_id,detail,created_at FROM audit_log ORDER BY id DESC LIMIT 8')->fetchAll();
 $pts=q("SELECT r.id,r.ticket,r.title,r.status,l.lat,l.lng,l.kabupaten FROM reports r JOIN locations l ON l.id=r.location_id WHERE l.lat IS NOT NULL AND r.status NOT IN ('Selesai','Ditolak') ORDER BY r.id DESC LIMIT 100")->fetchAll();
 $data=['status'=>['Menunggu'=>(int)$k['w'],'Diverifikasi'=>(int)$k['v'],'Ditugaskan'=>(int)$k['t'],'Dalam Proses'=>(int)$k['p'],'Selesai'=>(int)$k['s'],'Ditolak'=>(int)$k['x']],'bulan'=>$mon,'pts'=>$pts];
 adm('Ringkasan Admin','a-home',['libs'=>['chart','leaflet'],'js'=>['mapkit.js','admin.js'],'h1'=>'Pusat kendali data & laporan','sub'=>'Selamat datang, '.$u['name'].'. Pantau laporan masyarakat, kelola data, dan telusuri aktivitas sistem.']);schema_warn();dq_alert();?>
 <div class="kpi-row"><div class="kpi"><div class="l">Total laporan</div><div class="v"><?=nf($k['total'])?></div><div class="s">seluruh status</div></div>
  <div class="kpi<?=$k['w']?' hot':''?>"><div class="l">Menunggu verifikasi</div><div class="v"><?=nf($k['w'])?></div><div class="s"><?=nf($k['hot'])?> urgensi tinggi aktif</div></div>
  <div class="kpi"><div class="l">Diverifikasi/Ditugaskan</div><div class="v"><?=nf($k['v']+$k['t'])?></div><div class="s">menunggu penanganan</div></div>
  <div class="kpi"><div class="l">Dalam proses</div><div class="v"><?=nf($k['p'])?></div><div class="s">ditangani petugas</div></div>
  <div class="kpi"><div class="l">Selesai</div><div class="v"><?=nf($k['s'])?></div><div class="s"><?=$k['total']?round($k['s']/$k['total']*100):0?>% dari total</div></div>
  <div class="kpi"><div class="l">Bank sampah · pengguna</div><div class="v"><?=nf($bk)?> · <?=nf($us)?></div><div class="s">aktif</div></div></div>
 <div class="split even mb-3" style="align-items:stretch">
  <section class="card-eco p-card"><div class="card-h"><h3>Laporan perlu tindakan</h3><a href="/admin/laporan?status=Menunggu">Lihat semua</a></div>
   <?php if(!$wait):?><div class="empty"><i class="bi bi-check2-circle"></i><span>Tidak ada laporan yang menunggu verifikasi.</span></div><?php endif?>
   <?php foreach($wait as $r):?><a class="rep-i d-block" style="color:inherit" href="/admin/laporan/<?=$r['id']?>"><div class="d-flex justify-content-between gap-2"><b><?=e($r['title'])?></b><?=$r['urgency']==='tinggi'?'<span class="badge st-menunggu">Urgensi tinggi</span>':''?></div><small><?=e($r['ticket'])?> · <?=e($r['kabupaten'])?> · <?=e(ago($r['created_at']))?></small></a><?php endforeach?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Hotspot laporan aktif</h3><a href="/peta">Peta publik</a></div><div class="mini-map" id="admMap" style="height:300px"></div></section></div>
 <div class="split even mb-3" style="align-items:stretch">
  <section class="card-eco p-card"><div class="card-h"><h3>Distribusi status</h3></div><div class="chart-h" style="height:240px"><canvas id="chSt"></canvas></div></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Laporan masuk 6 bulan terakhir</h3></div><div class="chart-h" style="height:240px"><canvas id="chMon"></canvas></div></section></div>
 <div class="split even">
  <section class="card-eco p-card"><div class="card-h"><h3>Aksi cepat</h3></div><div class="grid" style="gap:.6rem"><a class="btn btn-outline-success btn-block" href="/admin/sipsn"><i class="bi bi-upload"></i> Impor data SIPSN (CSV/Excel)</a><a class="btn btn-outline-success btn-block" href="/admin/laporan"><i class="bi bi-clipboard2-pulse"></i> Monitoring laporan</a><a class="btn btn-outline-success btn-block" href="/admin/banksampah/baru"><i class="bi bi-shop"></i> Tambah bank sampah</a><a class="btn btn-outline-success btn-block" href="/export/laporan.csv"><i class="bi bi-filetype-csv"></i> Ekspor semua laporan (CSV)</a></div></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Aktivitas terbaru</h3><a href="/admin/audit">Audit log</a></div>
   <?php if(!$log):?><div class="empty"><i class="bi bi-clock-history"></i><span>Belum ada aktivitas tercatat.</span></div><?php endif?>
   <?php foreach($log as $l):?><div class="log-i"><i class="bi bi-activity"></i><div><b><?=e($l['user_name']?:'Sistem')?></b> · <?=e($l['action'])?><small><?=e(mb_strimwidth((string)$l['detail'],0,90,'…'))?> · <?=e(ago($l['created_at']))?></small></div></div><?php endforeach?></section></div>
 <script type="application/json" id="adminData"><?=json_encode($data,JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
 <?php page_end();}

function report_filters():array{$w=['1=1'];$p=[];
 $st=inp('status',20,'get');if(in_array($st,STATUS,true)){$w[]='r.status=?';$p[]=$st;}
 $k=inp('kab',60,'get');if($k!==''){$w[]='l.kabupaten=?';$p[]=$k;}
 $ur=inp('urgensi',10,'get');if(in_array($ur,['rendah','sedang','tinggi'],true)){$w[]='r.urgency=?';$p[]=$ur;}
 $qq=inp('q',60,'get');if($qq!==''){$w[]='(r.ticket LIKE ? OR r.title LIKE ? OR r.reporter_name LIKE ?)';$l='%'.str_replace(['%','_'],['\%','\_'],$qq).'%';array_push($p,$l,$l,$l);}
 $a=inp('dari',10,'get');if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$a)){$w[]='r.created_at>=?';$p[]=$a;}$b=inp('sampai',10,'get');if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$b)){$w[]='r.created_at<?';$p[]=date('Y-m-d',strtotime($b.' +1 day'));}
 return [implode(' AND ',$w),$p];}

function h_admin_reports(){
 need(['admin']);[$w,$p]=report_filters();$per=15;$pg=page_no();
 $tot=(int)q("SELECT COUNT(*) FROM reports r LEFT JOIN locations l ON l.id=r.location_id WHERE $w",$p)->fetchColumn();
 $rows=q("SELECT r.id,r.ticket,r.title,r.status,r.urgency,r.reporter_name,r.created_at,r.is_demo,c.name cat,l.kabupaten,l.kecamatan FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id WHERE $w ORDER BY r.id DESC LIMIT $per OFFSET ".(($pg-1)*$per),$p)->fetchAll();
 if($rows){$ids=implode(',',array_map('intval',array_column($rows,'id')));$asg=[];
  foreach(q("SELECT ra.report_id,u.name FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN users u ON u.id=o.user_id WHERE ra.report_id IN ($ids) ORDER BY ra.id ASC")->fetchAll() as $a)$asg[(int)$a['report_id']]=$a['name'];
  foreach($rows as &$rr)$rr['petugas']=$asg[(int)$rr['id']]??null;unset($rr);}
 $cnt=[];foreach(q('SELECT status,COUNT(*) n FROM reports GROUP BY status')->fetchAll() as $r)$cnt[$r['status']]=(int)$r['n'];
 adm('Monitoring Laporan','a-lap',['libs'=>[],'js'=>['admin.js'],'h1'=>'Monitoring laporan masyarakat','sub'=>'Verifikasi, disposisikan ke petugas, dan pantau penyelesaian setiap laporan.']);schema_warn();?>
 <div class="chips mb-3"><a class="chip<?=empty($_GET['status'])?' on':''?>" href="/admin/laporan">Semua <em><?=array_sum($cnt)?></em></a><?php foreach(STATUS as $s):?><a class="chip<?=($_GET['status']??'')===$s?' on':''?>" href="/admin/laporan<?=e(qs(['status'=>$s,'hal'=>null]))?>"><?=e($s)?> <em><?=$cnt[$s]??0?></em></a><?php endforeach?></div>
 <form class="filter-bar" method="get"><input type="hidden" name="status" value="<?=e($_GET['status']??'')?>">
  <div class="fb-item fb-grow" style="flex:2"><label for="q">Cari</label><input id="q" name="q" value="<?=e($_GET['q']??'')?>" placeholder="Tiket, judul, atau nama pelapor" maxlength="60"></div>
  <div class="fb-item"><label for="kab">Kab/Kota</label><select id="kab" name="kab"><option value="">Semua</option><?php foreach(KAB as $k):?><option <?=($_GET['kab']??'')===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select></div>
  <div class="fb-item"><label for="urgensi">Urgensi</label><select id="urgensi" name="urgensi"><option value="">Semua</option><?php foreach(['tinggi','sedang','rendah'] as $x):?><option <?=($_GET['urgensi']??'')===$x?'selected':''?>><?=$x?></option><?php endforeach?></select></div>
  <div class="fb-item"><label for="dari">Dari</label><input id="dari" type="date" name="dari" value="<?=e($_GET['dari']??'')?>"></div><div class="fb-item"><label for="sampai">Sampai</label><input id="sampai" type="date" name="sampai" value="<?=e($_GET['sampai']??'')?>"></div>
  <button class="btn btn-eco btn-sm" type="submit"><i class="bi bi-funnel"></i> Terapkan</button><a class="btn btn-ghost btn-sm" href="/admin/laporan">Atur ulang</a></form>
 <section class="card-eco p-card"><div class="tbl-tools"><b><?=nf($tot)?> laporan</b><div class="btn-group"><a class="btn btn-outline-success btn-sm" href="/export/laporan.csv<?=e(qs([]))?>"><i class="bi bi-filetype-csv"></i> CSV</a><button class="btn btn-outline-success btn-sm" type="button" data-export="xlsx" data-qs="<?=e(qs([]))?>"><i class="bi bi-file-earmark-excel"></i> Excel</button><button class="btn btn-outline-success btn-sm" type="button" data-export="pdf" data-qs="<?=e(qs([]))?>"><i class="bi bi-file-earmark-pdf"></i> PDF</button></div></div>
  <div class="table-responsive"><table class="eco-table"><thead><tr><th>Tiket</th><th>Laporan</th><th>Lokasi</th><th>Urgensi</th><th>Status</th><th>Petugas</th><th>Masuk</th><th></th></tr></thead><tbody>
  <?php if(!$rows):?><tr><td colspan="8"><div class="empty"><i class="bi bi-inbox"></i><span>Tidak ada laporan yang cocok dengan filter.</span></div></td></tr><?php endif?>
  <?php foreach($rows as $r):?><tr><td class="mono text-nowrap"><?=e($r['ticket'])?></td><td style="min-width:220px"><b><?=e($r['title'])?></b><div class="small text-muted"><?=e($r['cat'])?> · <?=e($r['reporter_name'])?><?=$r['is_demo']?' · <span class="tag">demo</span>':''?></div></td><td><?=e($r['kabupaten'])?><div class="small text-muted"><?=e($r['kecamatan'])?></div></td><td><?=$r['urgency']==='tinggi'?'<span class="badge st-menunggu">Tinggi</span>':'<span class="small text-muted">'.e(ucfirst($r['urgency'])).'</span>'?></td><td><?=badge($r['status'])?></td><td class="small"><?=e($r['petugas']?:'—')?></td><td class="small text-muted text-nowrap"><?=e(dt($r['created_at'],false))?></td><td><a class="btn btn-eco btn-sm" href="/admin/laporan/<?=$r['id']?>">Kelola</a></td></tr><?php endforeach?></tbody></table></div><?=pager($tot,$per,$pg,'/admin/laporan')?></section>
 <?php page_end();}

function h_admin_report(array $m){
 $u=need(['admin']);$id=(int)$m[0];
 $r=q("SELECT r.*,c.name cat,l.kabupaten,l.kecamatan,l.address,l.lat,l.lng FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id WHERE r.id=?",[$id])->fetch();
 if(!$r)error_page(404,'Laporan tidak ditemukan','Laporan yang Anda cari tidak ada atau telah dihapus.');
 if(is_post()){chk();$act=inp('act',20);$note=inp('note',1000);
  try{
   if($act==='verify'){set_report_status($id,'Diverifikasi',$note?:'Laporan diverifikasi oleh admin.',$u);flash('success','Laporan diverifikasi.');}
   elseif($act==='reject'){set_report_status($id,'Ditolak',$note,$u);flash('success','Laporan ditolak.');}
   elseif($act==='assign'){assign_report($id,(int)($_POST['officer']??0),$u);flash('success','Laporan ditugaskan kepada petugas.');}
   elseif($act==='status'){set_report_status($id,inp('status',20),$note,$u);flash('success','Status diperbarui.');}
   elseif($act==='delete'){if(inp('confirm',10)!=='HAPUS')throw new RuntimeException('Ketik HAPUS untuk mengonfirmasi.');q('DELETE FROM reports WHERE id=?',[$id]);audit('report.delete','report',$id,$r['ticket'].' — '.$r['title']);flash('success','Laporan '.$r['ticket'].' dihapus.');redirect('/admin/laporan');}
   else throw new RuntimeException('Aksi tidak dikenal.');
  }catch(RuntimeException $x){flash('danger',$x->getMessage());}
  redirect('/admin/laporan/'.$id);}
 $hist=q('SELECT u.*,us.name by_name,us.role by_role FROM report_updates u LEFT JOIN users us ON us.id=u.user_id WHERE u.report_id=? ORDER BY u.id DESC',[$id])->fetchAll();
 $imgs=q('SELECT file,kind FROM report_images WHERE report_id=? ORDER BY id',[$id])->fetchAll();
 $off=q("SELECT o.id,u.name,o.area,(SELECT COUNT(*) FROM report_assignments ra JOIN reports rr ON rr.id=ra.report_id WHERE ra.officer_id=o.id AND rr.status IN ('Ditugaskan','Dalam Proses')) aktif FROM officers o JOIN users u ON u.id=o.user_id WHERE u.is_active=1 ORDER BY u.name")->fetchAll();
 $cur=q('SELECT o.id,u.name FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN users u ON u.id=o.user_id WHERE ra.report_id=? ORDER BY ra.id DESC LIMIT 1',[$id])->fetch();
 $next=FLOW[$r['status']]??[];
 if(isset($_GET['cetak']))return ba_print($r,$hist,$imgs,$cur);
 adm('Laporan '.$r['ticket'],'a-lap',['libs'=>['leaflet'],'js'=>['mapkit.js','cek.js','admin.js'],'h1'=>$r['title'],'sub'=>$r['ticket'].' · '.$r['cat'].' · dikirim '.dt($r['created_at']),'actions'=>'<div class="d-flex gap-2 flex-wrap">'.badge($r['status']).'<a class="btn btn-outline-success btn-sm" href="/admin/laporan"><i class="bi bi-arrow-left"></i> Daftar</a><a class="btn btn-outline-success btn-sm" target="_blank" href="?cetak=1"><i class="bi bi-printer"></i> Berita acara</a></div>']);?>
 <div class="split s14"><div class="grid">
  <section class="card-eco p-card"><div class="card-h"><h3>Rincian laporan</h3><?=$r['urgency']==='tinggi'?'<span class="badge st-menunggu">Urgensi tinggi</span>':'<span class="tag">Urgensi '.e($r['urgency']).'</span>'?></div>
   <dl class="detail-grid"><dt>Deskripsi</dt><dd><?=nl2br(e($r['description']))?></dd><dt>Pelapor</dt><dd><?=e($r['reporter_name'])?><?=$r['user_id']?' <span class="tag">akun terdaftar</span>':''?></dd><dt>Kontak</dt><dd><?=$r['phone']?'<a href="tel:'.e($r['phone']).'">'.e($r['phone']).'</a>'.(wa_link($r['phone'])?' · <a target="_blank" rel="noopener" href="'.e(wa_link($r['phone'])).'">WhatsApp</a>':''):'—'?> <small class="text-muted">(rahasia, hanya admin &amp; petugas)</small></dd><dt>Lokasi</dt><dd><?=e(trim(($r['address']?$r['address'].', ':'').($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?><br><small class="mono text-muted"><?=e($r['lat'])?>, <?=e($r['lng'])?></small></dd><dt>Petugas</dt><dd><?=e($cur['name']??'Belum ditugaskan')?></dd></dl>
   <?php if($r['lat']!==null):?><div class="pick-map mt-3" id="trackMap" style="height:240px" data-lat="<?=e($r['lat'])?>" data-lng="<?=e($r['lng'])?>" data-color="<?=e(color($r['status']))?>"></div><?php endif?>
   <?php if($imgs):?><h3 class="mini-h mt-4">Foto</h3><div class="photos"><?php foreach($imgs as $im):?><a href="<?=e(img_url($im['file']))?>" target="_blank" rel="noopener"><img loading="lazy" src="<?=e(img_url($im['file']))?>" alt="Foto <?=e($im['kind'])?>" title="<?=e($im['kind'])?>"></a><?php endforeach?></div><?php endif?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Riwayat status</h3></div><ol class="timeline"><?php foreach($hist as $h):?><li><?=badge($h['status'])?> <small class="text-muted">oleh <?=e($h['by_name']?:'pelapor/sistem')?></small><time><?=e(dt($h['created_at']))?><?=$h['lat']!==null?' · GPS '.e(round($h['lat'],5)).','.e(round($h['lng'],5)):''?></time><?php if($h['note']):?><p><?=e($h['note'])?></p><?php endif?></li><?php endforeach?></ol></section></div>
  <div class="grid">
   <section class="card-eco p-card"><div class="card-h"><h3>Tindakan</h3></div>
    <?php if($r['status']==='Menunggu'):?><form method="post" class="mb-3"><?=csrf_field()?><input type="hidden" name="act" value="verify"><div class="field"><label for="n1">Catatan verifikasi <small class="text-muted">(opsional)</small></label><textarea id="n1" name="note" rows="2" maxlength="500"></textarea></div><button class="btn btn-eco btn-block" type="submit"><i class="bi bi-patch-check"></i> Verifikasi laporan</button></form><?php endif?>
    <?php if(in_array($r['status'],['Diverifikasi','Ditugaskan'])):?><form method="post" class="mb-3"><?=csrf_field()?><input type="hidden" name="act" value="assign"><div class="field"><label for="of"><?=$cur?'Ganti petugas':'Disposisi ke petugas'?></label><select id="of" name="officer" required><option value="">Pilih petugas…</option><?php foreach($off as $o):?><option value="<?=$o['id']?>" <?=($cur['id']??0)==$o['id']?'selected':''?>><?=e($o['name'])?><?=$o['area']?' · '.e($o['area']):''?> (<?=(int)$o['aktif']?> tugas aktif)</option><?php endforeach?></select><?php if(!$off):?><div class="help text-danger">Belum ada petugas. Buat akun petugas di menu Pengguna.</div><?php endif?></div><button class="btn btn-emerald btn-block" type="submit"><i class="bi bi-person-check"></i> Tugaskan</button></form><?php endif?>
    <?php if($next):?><form method="post" class="mb-3"><?=csrf_field()?><input type="hidden" name="act" value="status"><div class="field"><label for="st">Ubah status</label><select id="st" name="status"><?php foreach($next as $s):?><option><?=e($s)?></option><?php endforeach?></select></div><div class="field"><label for="n2">Catatan <small class="text-muted">(wajib untuk Ditolak/Selesai; terlihat oleh pelapor)</small></label><textarea id="n2" name="note" rows="2" maxlength="500"></textarea></div><button class="btn btn-outline-success btn-block" type="submit">Simpan status</button></form><?php endif?>
    <?php if(!$next&&!in_array($r['status'],['Menunggu','Diverifikasi','Ditugaskan'])):?><p class="text-muted small">Tidak ada tindakan lanjutan untuk status ini.</p><?php endif?>
    <hr><form method="post"><?=csrf_field()?><input type="hidden" name="act" value="delete"><div class="field"><label for="cf">Hapus permanen <small class="text-muted">— ketik HAPUS</small></label><input id="cf" name="confirm" autocomplete="off" placeholder="HAPUS"></div><button class="btn btn-outline-danger btn-block" type="submit" data-confirm="Laporan <?=e($r['ticket'])?>, riwayat, dan fotonya akan dihapus permanen. Tindakan ini tidak dapat dibatalkan." data-title="Hapus laporan?" data-ok="Ya, hapus" data-danger="1"><i class="bi bi-trash"></i> Hapus laporan</button></form></section>
   <section class="card-eco p-card"><div class="card-h"><h3>Pelacakan publik</h3></div><p class="small text-muted">Pelapor dapat memantau di:</p><a class="mono small" href="/cek?tiket=<?=e($r['ticket'])?>">/cek?tiket=<?=e($r['ticket'])?></a></section></div></div>
 <?php page_end();}

/* Berita acara penanganan (cetak) — dipakai admin & petugas. Data murni dari database. */
function ba_print(array $r,array $hist,array $imgs,?array $cur){
 header('Content-Type: text/html; charset=utf-8');secure_headers();$done=array_values(array_filter($hist,fn($h)=>$h['status']==='Selesai'));
 ?><!doctype html><html lang="id"><head><meta charset="utf-8"><title>Berita Acara <?=e($r['ticket'])?></title><link rel="stylesheet" href="/assets/app.css?v=<?=ASSET_V?>"><style>body{background:#fff;padding:2rem;max-width:820px;margin:auto;font-size:13px}h1{font-size:1.3rem;text-align:center;margin:0}.sig{display:grid;grid-template-columns:1fr 1fr;gap:2rem;margin-top:3rem;text-align:center}.sig div{height:110px;border-bottom:1px solid #333}</style></head><body>
 <h1>BERITA ACARA PENANGANAN LAPORAN LINGKUNGAN</h1><p class="text-center text-muted">EcoTrack Lampung · Nomor tiket <?=e($r['ticket'])?></p><hr>
 <dl class="detail-grid"><dt>Judul</dt><dd><?=e($r['title'])?></dd><dt>Kategori</dt><dd><?=e($r['cat'])?></dd><dt>Lokasi</dt><dd><?=e(trim(($r['address']?$r['address'].', ':'').($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?> (<?=e($r['lat'])?>, <?=e($r['lng'])?>)</dd><dt>Diterima</dt><dd><?=e(dt($r['created_at']))?></dd><dt>Petugas</dt><dd><?=e($cur['name']??'—')?></dd><dt>Status akhir</dt><dd><?=e($r['status'])?><?=$r['resolved_at']?' pada '.e(dt($r['resolved_at'])):''?></dd><dt>Deskripsi laporan</dt><dd><?=nl2br(e($r['description']))?></dd><dt>Catatan penyelesaian</dt><dd><?=$done?nl2br(e($done[0]['note'])):'<i>Belum diselesaikan</i>'?></dd></dl>
 <h3 class="mini-h">Riwayat</h3><table class="eco-table"><tbody><?php foreach(array_reverse($hist) as $h):?><tr><td><?=e(dt($h['created_at']))?></td><td><?=e($h['status'])?></td><td><?=e($h['note'])?></td></tr><?php endforeach?></tbody></table>
 <?php if($imgs):?><h3 class="mini-h mt-3">Dokumentasi</h3><div class="photos"><?php foreach($imgs as $im):?><img src="<?=e(img_url($im['file']))?>" alt="Foto <?=e($im['kind'])?>"><?php endforeach?></div><?php endif?>
 <div class="sig"><div>Petugas Lapangan</div><div>Mengetahui, Administrator</div></div>
 <p class="text-center mt-4 no-print"><button class="btn btn-eco" id="pr">Cetak</button></p><script nonce="<?=nonce()?>">document.getElementById('pr').onclick=function(){print()}</script></body></html><?php exit;}

/* ---------------- Pengguna ---------------- */
function h_admin_users(){
 $me=need(['admin']);$gen=null;
 if(is_post()){chk();$act=inp('act',20);
  try{
   if($act==='create'){$n=inp('name',100);$em=mb_strtolower(inp('email',120));$ph=inp('phone',20);$ro=inp('role',12);$ar=inp('area',60);
    if(mb_strlen($n)<3||!valid_email($em)||!in_array($ro,['admin','petugas','masyarakat'],true))throw new RuntimeException('Nama, email, dan role harus valid.');if($ph!==''&&!valid_phone($ph))throw new RuntimeException('Nomor telepon tidak valid.');
    if(q('SELECT 1 FROM users WHERE email=?',[$em])->fetch())throw new RuntimeException('Email sudah terdaftar.');
    $pw=substr(str_replace(['+','/','='],'',base64_encode(random_bytes(12))),0,10).'7a';
    $uid=tx(function()use($n,$em,$ph,$ro,$ar,$pw){q('INSERT INTO users(name,email,password,phone,role) VALUES(?,?,?,?,?)',[$n,$em,password_hash($pw,PASSWORD_DEFAULT),$ph?:null,$ro]);$id=(int)db()->lastInsertId();if($ro==='petugas')q('INSERT INTO officers(user_id,area) VALUES(?,?)',[$id,$ar?:null]);return $id;});
    audit('user.create','user',$uid,"$em ($ro)");$gen=['email'=>$em,'pw'=>$pw];}
   elseif($act==='update'){$id=(int)($_POST['id']??0);$ro=inp('role',12);$ac=!empty($_POST['active'])?1:0;$ar=inp('area',60);
    if(!in_array($ro,['admin','petugas','masyarakat'],true))throw new RuntimeException('Role tidak valid.');
    if($id===$me['id']&&($ro!=='admin'||!$ac))throw new RuntimeException('Anda tidak dapat menurunkan peran atau menonaktifkan akun sendiri.');
    $old=q('SELECT role,is_active,email FROM users WHERE id=?',[$id])->fetch();if(!$old)throw new RuntimeException('Pengguna tidak ditemukan.');
    tx(function()use($id,$ro,$ac,$ar){q('UPDATE users SET role=?,is_active=? WHERE id=?',[$ro,$ac,$id]);if($ro==='petugas'){if(q('SELECT 1 FROM officers WHERE user_id=?',[$id])->fetch())q('UPDATE officers SET area=? WHERE user_id=?',[$ar?:null,$id]);else q('INSERT INTO officers(user_id,area) VALUES(?,?)',[$id,$ar?:null]);}});
    audit('user.update','user',$id,"{$old['email']}: role {$old['role']}→$ro, aktif {$old['is_active']}→$ac");flash('success','Pengguna diperbarui.');}
   elseif($act==='reset'){$id=(int)($_POST['id']??0);$row=q('SELECT email FROM users WHERE id=?',[$id])->fetch();if(!$row)throw new RuntimeException('Pengguna tidak ditemukan.');
    require_once __DIR__.'/auth.php';$t=make_reset_token($id);audit('user.reset_link','user',$id,$row['email']);$gen=['email'=>$row['email'],'link'=>base_url().'/reset-sandi?token='.$t];}
   else throw new RuntimeException('Aksi tidak dikenal.');
  }catch(RuntimeException $x){flash('danger',$x->getMessage());redirect('/admin/pengguna');}
  if(!$gen)redirect('/admin/pengguna');}
 $f=inp('role',12,'get');$qq=inp('q',60,'get');$w=['1=1'];$p=[];if(in_array($f,['admin','petugas','masyarakat'],true)){$w[]='u.role=?';$p[]=$f;}if($qq!==''){$w[]='(u.name LIKE ? OR u.email LIKE ?)';$l='%'.str_replace(['%','_'],['\%','\_'],$qq).'%';array_push($p,$l,$l);}
 $per=15;$pg=page_no();$tot=(int)q('SELECT COUNT(*) FROM users u WHERE '.implode(' AND ',$w),$p)->fetchColumn();
 $rows=q('SELECT u.id,u.name,u.email,u.phone,u.role,u.is_active,u.last_login_at,u.created_at,o.area FROM users u LEFT JOIN officers o ON o.user_id=u.id WHERE '.implode(' AND ',$w)." ORDER BY u.id DESC LIMIT $per OFFSET ".(($pg-1)*$per),$p)->fetchAll();
 adm('Manajemen Pengguna','a-user',['js'=>['admin.js'],'h1'=>'Manajemen pengguna','sub'=>'Kelola akun admin, petugas lapangan, dan warga. Pendaftaran publik hanya menghasilkan akun warga.']);
 if($gen):?><div class="alert alert-success"><i class="bi bi-key-fill"></i><div><b>Akun/tautan dibuat untuk <?=e($gen['email'])?>.</b> Salin sekarang — nilai ini <u>tidak akan ditampilkan lagi</u>.<br><?php if(isset($gen['pw'])):?>Kata sandi sementara: <code id="gen"><?=e($gen['pw'])?></code> <button class="btn btn-outline-success btn-sm" data-copy="#gen" type="button">Salin</button><br><small>Minta pengguna menggantinya di menu Akun setelah masuk.</small><?php else:?>Tautan reset (berlaku 1 jam, sekali pakai): <code id="gen" style="word-break:break-all"><?=e($gen['link'])?></code> <button class="btn btn-outline-success btn-sm" data-copy="#gen" type="button">Salin</button><?php endif?></div></div><?php endif?>
 <div class="split s17"><section class="card-eco p-card">
  <form class="toolbar" method="get"><input class="grow" name="q" value="<?=e($qq)?>" placeholder="Cari nama/email" maxlength="60"><select name="role"><option value="">Semua role</option><?php foreach(['admin','petugas','masyarakat'] as $x):?><option <?=$f===$x?'selected':''?>><?=$x?></option><?php endforeach?></select><button class="btn btn-eco btn-sm">Cari</button></form>
  <div class="table-responsive"><table class="eco-table"><thead><tr><th>Pengguna</th><th>Role</th><th>Status</th><th>Terakhir masuk</th><th></th></tr></thead><tbody>
  <?php foreach($rows as $r):?><tr><td><b><?=e($r['name'])?></b><div class="small text-muted"><?=e($r['email'])?><?=$r['phone']?' · '.e($r['phone']):''?></div></td><td><span class="tag"><?=e($r['role'])?></span><?=$r['area']?'<div class="small text-muted">'.e($r['area']).'</div>':''?></td><td><?=$r['is_active']?'<span class="badge st-aktif">Aktif</span>':'<span class="badge st-nonaktif">Nonaktif</span>'?></td><td class="small text-muted"><?=e($r['last_login_at']?ago($r['last_login_at']):'belum pernah')?></td>
   <td class="tbl-act"><form method="post" class="d-flex gap-1 align-items-center"><?=csrf_field()?><input type="hidden" name="act" value="update"><input type="hidden" name="id" value="<?=$r['id']?>"><select name="role" style="width:auto;min-height:32px;padding:.2rem 1.6rem .2rem .5rem;font-size:.78rem" aria-label="Role"><?php foreach(['admin','petugas','masyarakat'] as $x):?><option <?=$r['role']===$x?'selected':''?>><?=$x?></option><?php endforeach?></select><input name="area" value="<?=e($r['area'])?>" placeholder="wilayah" style="width:90px;min-height:32px;font-size:.78rem" aria-label="Wilayah petugas"><label class="check" style="margin:0"><input type="checkbox" name="active" value="1" <?=$r['is_active']?'checked':''?>><span class="small">aktif</span></label><button class="btn btn-outline-success btn-sm" type="submit">Simpan</button></form>
   <form method="post"><?=csrf_field()?><input type="hidden" name="act" value="reset"><input type="hidden" name="id" value="<?=$r['id']?>"><button class="btn btn-ghost btn-sm" type="submit" title="Buat tautan reset sandi" data-confirm="Buat tautan reset sandi sekali pakai untuk <?=e($r['email'])?>?" data-ok="Buat tautan"><i class="bi bi-key"></i></button></form></td></tr><?php endforeach?></tbody></table></div><?=pager($tot,$per,$pg,'/admin/pengguna')?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Tambah pengguna</h3></div><form method="post"><?=csrf_field()?><input type="hidden" name="act" value="create">
   <div class="field"><label class="req" for="cn">Nama</label><input id="cn" name="name" required maxlength="100"></div><div class="field"><label class="req" for="ce">Email</label><input id="ce" name="email" type="email" required maxlength="120"></div><div class="field"><label for="cp">Telepon</label><input id="cp" name="phone" type="tel" maxlength="20"></div>
   <div class="form-grid"><div class="field"><label for="cr">Role</label><select id="cr" name="role"><option>petugas</option><option>admin</option><option>masyarakat</option></select></div><div class="field"><label for="ca">Wilayah tugas</label><input id="ca" name="area" maxlength="60" placeholder="mis. Metro"></div></div>
   <p class="help">Kata sandi sementara dibuat otomatis dan ditampilkan sekali.</p><button class="btn btn-eco btn-block" type="submit"><i class="bi bi-person-plus"></i> Buat akun</button></form></section></div>
 <?php page_end();}

/* ---------------- Audit log ---------------- */
function h_admin_audit(){
 need(['admin']);$w=['1=1'];$p=[];$a=inp('aksi',30,'get');if($a!==''){$w[]='action LIKE ?';$p[]=str_replace(['%','_'],['\%','\_'],$a).'%';}$qq=inp('q',60,'get');if($qq!==''){$w[]='(user_name LIKE ? OR detail LIKE ? OR entity_id=?)';$l='%'.str_replace(['%','_'],['\%','\_'],$qq).'%';array_push($p,$l,$l,$qq);}
 $d1=inp('dari',10,'get');if(preg_match('/^\d{4}-\d{2}-\d{2}$/',$d1)){$w[]='created_at>=?';$p[]=$d1;}
 if(($_GET['format']??'')==='csv'){$rows=q('SELECT created_at,user_name,role,action,entity,entity_id,detail,ip FROM audit_log WHERE '.implode(' AND ',$w).' ORDER BY id DESC LIMIT 5000',$p)->fetchAll();audit('export.audit','audit','',count($rows).' baris');
  while(ob_get_level())ob_end_clean();header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="audit_log_'.date('Ymd').'.csv"');echo "\xEF\xBB\xBF";$o=fopen('php://output','w');fputcsv($o,['Waktu','Pengguna','Role','Aksi','Entitas','ID','Detail','IP']);foreach($rows as $r)fputcsv($o,array_map(fn($v)=>is_string($v)&&preg_match('/^[=+\-@]/',$v)?"'".$v:$v,array_values($r)));exit;}
 $per=25;$pg=page_no();$tot=(int)q('SELECT COUNT(*) FROM audit_log WHERE '.implode(' AND ',$w),$p)->fetchColumn();
 $rows=q('SELECT * FROM audit_log WHERE '.implode(' AND ',$w)." ORDER BY id DESC LIMIT $per OFFSET ".(($pg-1)*$per),$p)->fetchAll();
 $acts=q('SELECT DISTINCT SUBSTRING_INDEX(action,\'.\',1) a FROM audit_log ORDER BY a')->fetchAll(PDO::FETCH_COLUMN);
 adm('Audit Log','a-audit',['h1'=>'Audit log sistem','sub'=>'Jejak aktivitas penting: login, perubahan data, verifikasi laporan, impor, dan aksi administrator. Catatan tidak dapat diubah dari aplikasi.']);?>
 <form class="filter-bar" method="get"><div class="fb-item fb-grow"><label for="q">Cari</label><input id="q" name="q" value="<?=e($qq)?>" placeholder="Nama pengguna, detail, atau ID" maxlength="60"></div><div class="fb-item"><label for="aksi">Kelompok aksi</label><select id="aksi" name="aksi"><option value="">Semua</option><?php foreach($acts as $x):?><option <?=$a===$x?'selected':''?>><?=e($x)?></option><?php endforeach?></select></div><div class="fb-item"><label for="dari">Sejak</label><input id="dari" type="date" name="dari" value="<?=e($d1)?>"></div><button class="btn btn-eco btn-sm">Terapkan</button><a class="btn btn-outline-success btn-sm" href="/admin/audit<?=e(qs(['format'=>'csv']))?>"><i class="bi bi-filetype-csv"></i> CSV</a></form>
 <section class="card-eco p-card"><div class="table-responsive"><table class="eco-table"><thead><tr><th>Waktu</th><th>Pengguna</th><th>Aksi</th><th>Entitas</th><th>Detail</th><th>IP</th></tr></thead><tbody>
 <?php if(!$rows):?><tr><td colspan="6"><div class="empty"><i class="bi bi-clock-history"></i><span>Belum ada catatan.</span></div></td></tr><?php endif?>
 <?php foreach($rows as $r):?><tr><td class="small text-nowrap"><?=e(dt($r['created_at']))?></td><td><?=e($r['user_name']?:'—')?><div class="small text-muted"><?=e($r['role'])?></div></td><td><code><?=e($r['action'])?></code></td><td class="small"><?=e($r['entity'])?> <?=e($r['entity_id'])?></td><td class="small" style="max-width:380px;word-break:break-word"><?=e($r['detail'])?></td><td class="small mono"><?=e($r['ip'])?></td></tr><?php endforeach?></tbody></table></div><?=pager($tot,$per,$pg,'/admin/audit')?></section>
 <?php page_end();}
