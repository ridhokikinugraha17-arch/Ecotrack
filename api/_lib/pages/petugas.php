<?php
/* Dashboard petugas lapangan. Petugas HANYA dapat melihat/mengubah laporan yang ditugaskan kepadanya
   (diverifikasi di setiap rute dan di set_report_status()). */
require_once __DIR__.'/../layout.php';
require_once __DIR__.'/admin.php'; /* ba_print() */

function my_officer(array $u):?array{return q('SELECT id,area FROM officers WHERE user_id=?',[$u['id']])->fetch()?:null;}
const TASK_SQL="SELECT r.id,r.ticket,r.title,r.description,r.status,r.urgency,r.created_at,r.reporter_name,r.phone,c.name cat,l.kabupaten,l.kecamatan,l.address,l.lat,l.lng,ra.assigned_at FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN reports r ON r.id=ra.report_id LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id WHERE o.user_id=? AND ra.id=(SELECT MAX(id) FROM report_assignments x WHERE x.report_id=r.id)";

function h_petugas_home(){
 $u=need(['petugas']);$o=my_officer($u);$tab=($_GET['tab']??'aktif')==='selesai'?'selesai':'aktif';
 $all=q(TASK_SQL." ORDER BY FIELD(r.urgency,'tinggi','sedang','rendah'),ra.assigned_at DESC",[$u['id']])->fetchAll();
 $act=array_values(array_filter($all,fn($r)=>in_array($r['status'],['Ditugaskan','Dalam Proses'])));$done=array_values(array_filter($all,fn($r)=>$r['status']==='Selesai'));
 $list=$tab==='aktif'?$act:$done;$new=count(array_filter($act,fn($r)=>$r['status']==='Ditugaskan'));
 page_start('Tugas Saya',['active'=>'p-home','page'=>'petugas','js'=>['petugas.js'],'h1'=>'Tugas lapangan saya','sub'=>'Halo, '.$u['name'].($o&&$o['area']?' · wilayah '.$o['area']:'').'. Berikut laporan yang ditugaskan kepada Anda.']);
 if(!$o)echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><div>Akun Anda belum terdaftar sebagai petugas lapangan. Hubungi administrator.</div></div>';?>
 <div class="kpi-row k4"><div class="kpi<?=$new?' hot':''?>"><div class="l">Tugas baru</div><div class="v"><?=$new?></div><div class="s">belum dimulai</div></div><div class="kpi"><div class="l">Sedang ditangani</div><div class="v"><?=count($act)-$new?></div><div class="s">dalam proses</div></div><div class="kpi"><div class="l">Selesai</div><div class="v"><?=count($done)?></div><div class="s">total</div></div><div class="kpi"><div class="l">Urgensi tinggi aktif</div><div class="v"><?=count(array_filter($act,fn($r)=>$r['urgency']==='tinggi'))?></div><div class="s">prioritaskan</div></div></div>
 <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3"><div class="tabs"><a class="<?=$tab==='aktif'?'on':''?>" href="/petugas">Aktif (<?=count($act)?>)</a><a class="<?=$tab==='selesai'?'on':''?>" href="/petugas?tab=selesai">Selesai (<?=count($done)?>)</a></div>
  <?php if($tab==='aktif'&&count($act)>1):?><button class="btn btn-outline-success btn-sm" type="button" id="btnNearest"><i class="bi bi-crosshair"></i> Urutkan terdekat dari saya</button><?php endif?></div>
 <div class="task-list" id="taskList">
 <?php if(!$list):?><div class="card-eco p-card"><div class="empty"><i class="bi bi-clipboard2-check"></i><b><?=$tab==='aktif'?'Tidak ada tugas aktif':'Belum ada tugas selesai'?></b><span><?=$tab==='aktif'?'Tugas baru akan muncul di sini dan di notifikasi.':''?></span></div></div><?php endif?>
 <?php foreach($list as $r):?><article class="task<?=$r['urgency']==='tinggi'?' urgent':''?>" data-lat="<?=e($r['lat'])?>" data-lng="<?=e($r['lng'])?>"><div class="d-flex justify-content-between gap-2 flex-wrap"><div><span class="mono small text-muted"><?=e($r['ticket'])?></span><h4><?=e($r['title'])?></h4></div><div class="text-end"><?=badge($r['status'])?><?=$r['urgency']==='tinggi'?' <span class="badge st-menunggu">Urgensi tinggi</span>':''?></div></div>
  <div class="meta"><i class="bi bi-tag"></i> <?=e($r['cat'])?> · <i class="bi bi-geo-alt-fill"></i> <?=e(trim(($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?> · ditugaskan <?=e(ago($r['assigned_at']))?><span class="dist" hidden></span></div>
  <div class="d-flex gap-2 flex-wrap"><a class="btn btn-eco btn-sm" href="/petugas/tugas/<?=$r['id']?>"><?=$r['status']==='Selesai'?'Lihat detail':'Buka tugas'?></a><?php if($r['lat']!==null):?><a class="btn btn-outline-success btn-sm" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?=e($r['lat'])?>,<?=e($r['lng'])?>"><i class="bi bi-sign-turn-right"></i> Navigasi</a><?php endif?></div></article><?php endforeach?></div>
 <?php page_end();}

function h_petugas_task(array $m){
 $u=need(['petugas']);$id=(int)$m[0];
 $r=q(str_replace('WHERE o.user_id=?','WHERE o.user_id=? AND r.id=?',TASK_SQL),[$u['id'],$id])->fetch();
 if(!$r)error_page(404,'Tugas tidak ditemukan','Laporan ini tidak ditugaskan kepada Anda atau tidak ada.');
 $hist=q('SELECT u.*,us.name by_name FROM report_updates u LEFT JOIN users us ON us.id=u.user_id WHERE u.report_id=? ORDER BY u.id DESC',[$id])->fetchAll();
 $imgs=q('SELECT file,kind FROM report_images WHERE report_id=? ORDER BY id',[$id])->fetchAll();
 if(isset($_GET['cetak'])){$cur=['name'=>$u['name']];$rr=$r+['resolved_at'=>q('SELECT resolved_at FROM reports WHERE id=?',[$id])->fetchColumn()];return ba_print($rr,$hist,$imgs,$cur);}
 if(is_post()){chk();$act=inp('act',10);$note=inp('note',1000);$lat=inp('glat',20);$lng=inp('glng',20);
  try{
   $files=files_of('photos');if(count($files)>3)throw new RuntimeException('Maksimal 3 foto per pembaruan.');
   if($act==='start')set_report_status($id,'Dalam Proses',$note?:'Petugas mulai menangani laporan.',$u,$lat!==''?$lat:null,$lng!==''?$lng:null);
   elseif($act==='finish')set_report_status($id,'Selesai',$note,$u,$lat!==''?$lat:null,$lng!==''?$lng:null);
   elseif($act==='note'){if($r['status']!=='Dalam Proses'&&$r['status']!=='Ditugaskan')throw new RuntimeException('Catatan progres hanya untuk tugas aktif.');if(mb_strlen($note)<5)throw new RuntimeException('Catatan minimal 5 karakter.');
    $la=$lat!==''&&in_lampung($lat,$lng)?(float)$lat:null;q('INSERT INTO report_updates(report_id,user_id,status,note,lat,lng) VALUES(?,?,?,?,?,?)',[$id,$u['id'],$r['status'],$note,$la,$la!==null?(float)$lng:null]);audit('report.note','report',$id,$r['ticket'].': '.mb_substr($note,0,120));}
   else throw new RuntimeException('Aksi tidak dikenal.');
   $bad=[];foreach($files as $f){if($f['error']!==UPLOAD_ERR_OK)continue;[$ref,$er]=media_save($f);if($ref)q("INSERT INTO report_images(report_id,file,kind,uploaded_by) VALUES(?,?,'lapangan',?)",[$id,$ref,$u['id']]);else $bad[]=$er;}
   if($files)audit('report.photos','report',$id,count($files).' foto lapangan');
   flash($bad?'warning':'success',$bad?'Tersimpan, tetapi sebagian foto gagal: '.implode(' ',array_unique($bad)):($act==='finish'?'Laporan diselesaikan. Terima kasih!':'Tersimpan.'));
  }catch(RuntimeException $x){flash('danger',$x->getMessage());}
  redirect('/petugas/tugas/'.$id);}
 page_start($r['ticket'],['active'=>'p-home','page'=>'petugas','libs'=>['leaflet'],'js'=>['mapkit.js','cek.js','photos.js','petugas.js'],'h1'=>$r['title'],'sub'=>$r['ticket'].' · '.$r['cat'],'actions'=>'<div class="d-flex gap-2 flex-wrap">'.badge($r['status']).'<a class="btn btn-outline-success btn-sm" href="/petugas"><i class="bi bi-arrow-left"></i> Tugas</a></div>']);
 $open=in_array($r['status'],['Ditugaskan','Dalam Proses']);?>
 <div class="split s13"><div class="grid">
  <section class="card-eco p-card"><div class="card-h"><h3>Detail laporan</h3><?=$r['urgency']==='tinggi'?'<span class="badge st-menunggu">Urgensi tinggi</span>':'<span class="tag">Urgensi '.e($r['urgency']).'</span>'?></div>
   <dl class="detail-grid"><dt>Deskripsi</dt><dd><?=nl2br(e($r['description']))?></dd><dt>Lokasi</dt><dd><?=e(trim(($r['address']?$r['address'].', ':'').($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?></dd><dt>Pelapor</dt><dd><?=e($r['reporter_name'])?><?=$r['phone']?' · <a href="tel:'.e($r['phone']).'">'.e($r['phone']).'</a>':''?><br><small class="text-muted">Data pribadi — jangan disebarkan.</small></dd><dt>Ditugaskan</dt><dd><?=e(dt($r['assigned_at']))?></dd></dl>
   <?php if($r['lat']!==null):?><div class="pick-map mt-3" id="trackMap" style="height:240px" data-lat="<?=e($r['lat'])?>" data-lng="<?=e($r['lng'])?>" data-color="<?=e(color($r['status']))?>"></div><div class="d-flex gap-2 flex-wrap mt-2"><a class="btn btn-eco" target="_blank" rel="noopener" href="https://www.google.com/maps/dir/?api=1&amp;destination=<?=e($r['lat'])?>,<?=e($r['lng'])?>"><i class="bi bi-sign-turn-right-fill"></i> Navigasi ke lokasi</a><a class="btn btn-outline-success" target="_blank" rel="noopener" href="https://www.openstreetmap.org/directions?to=<?=e($r['lat'])?>,<?=e($r['lng'])?>">OpenStreetMap</a></div><?php endif?>
   <?php if($imgs):?><h3 class="mini-h mt-4">Foto</h3><div class="photos"><?php foreach($imgs as $im):?><a href="<?=e(img_url($im['file']))?>" target="_blank" rel="noopener"><img loading="lazy" src="<?=e(img_url($im['file']))?>" alt="Foto <?=e($im['kind'])?>" title="<?=e($im['kind'])?>"></a><?php endforeach?></div><?php endif?></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Riwayat penanganan</h3></div><ol class="timeline"><?php foreach($hist as $h):?><li><?=badge($h['status'])?> <small class="text-muted">oleh <?=e($h['by_name']?:'sistem')?></small><time><?=e(dt($h['created_at']))?><?=$h['lat']!==null?' · GPS '.e(round($h['lat'],5)).','.e(round($h['lng'],5)):''?></time><?php if($h['note']):?><p><?=e($h['note'])?></p><?php endif?></li><?php endforeach?></ol></section></div>
  <div class="grid"><?php if($open):?>
   <section class="card-eco p-card"><div class="card-h"><h3><?=$r['status']==='Ditugaskan'?'Mulai tugas':'Perbarui penanganan'?></h3></div>
    <form method="post" enctype="multipart/form-data" id="taskForm"><?=csrf_field()?><input type="hidden" name="glat" id="glat"><input type="hidden" name="glng" id="glng">
     <div class="field"><label for="note">Catatan <small class="text-muted">(terlihat oleh pelapor; wajib ≥10 karakter untuk penyelesaian)</small></label><textarea id="note" name="note" rows="3" maxlength="1000" placeholder="Apa yang sudah dilakukan?"></textarea></div>
     <div class="gps-row"><button class="btn btn-outline-success btn-sm" type="button" id="btnGps"><i class="bi bi-crosshair"></i> Catat lokasi saya</button><span class="gps-state" id="gpsState">Opsional. Izin lokasi hanya diminta saat Anda menekan tombol.</span></div>
     <label class="dropzone" id="dz" for="photos"><i class="bi bi-camera"></i><b>Foto kondisi lapangan</b><small>Maks. 3 foto, dikecilkan otomatis</small><input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" capture="environment" multiple></label><div class="previews" id="previews"></div>
     <div class="grid" style="gap:.5rem;margin-top:1rem">
      <?php if($r['status']==='Ditugaskan'):?><button class="btn btn-emerald btn-lg" type="submit" name="act" value="start"><i class="bi bi-play-fill"></i> Mulai tangani</button>
      <?php else:?><button class="btn btn-outline-success" type="submit" name="act" value="note"><i class="bi bi-chat-left-text"></i> Simpan catatan progres</button><button class="btn btn-eco btn-lg" type="submit" name="act" value="finish" data-confirm="Tandai laporan ini selesai ditangani? Pelapor akan diberi tahu." data-ok="Ya, selesaikan"><i class="bi bi-check2-circle"></i> Selesaikan laporan</button><?php endif?></div></form></section>
  <?php else:?><section class="card-eco p-card"><div class="card-h"><h3>Status akhir</h3></div><p class="text-muted"><?=$r['status']==='Selesai'?'Laporan ini sudah diselesaikan.':'Tidak ada tindakan yang tersedia untuk status ini.'?></p><?php if($r['status']==='Selesai'):?><a class="btn btn-outline-success" target="_blank" href="?cetak=1"><i class="bi bi-printer"></i> Cetak berita acara</a><?php endif?></section><?php endif?></div></div>
 <?php page_end();}
