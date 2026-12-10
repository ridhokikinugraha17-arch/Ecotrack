<?php
/* Pelaporan masyarakat: form (GPS, peta, foto), tracking tiket, dan penyajian foto. */
require_once __DIR__.'/../layout.php';

function public_steps(string $st):array{ /* 4 langkah visual; 'Ditolak' ditangani terpisah */
 $idx=['Menunggu'=>0,'Diverifikasi'=>1,'Ditugaskan'=>2,'Dalam Proses'=>2,'Selesai'=>3,'Ditolak'=>0][$st]??0;
 $L=['Diterima','Diverifikasi','Ditangani','Selesai'];$o=[];foreach($L as $i=>$l)$o[]=[$l,$i<$idx||($st==='Selesai')?'done':($i===$idx?'cur':'')];return $o;}

function h_lapor(){
 if(($_GET['tab']??'')==='cek')redirect('/cek'.(!empty($_GET['tiket'])?'?tiket='.rawurlencode((string)$_GET['tiket']):''));
 $u=user();$errs=[];$cats=q('SELECT id,name FROM report_categories ORDER BY id')->fetchAll();
 $me=$u?q('SELECT name,phone FROM users WHERE id=?',[$u['id']])->fetch():null;
 $v=['name'=>$me['name']??'','phone'=>$me['phone']??'','cat'=>'','urgency'=>'sedang','title'=>'','description'=>'','kab'=>'','kec'=>'','addr'=>'','lat'=>'','lng'=>''];
 if(is_post()){chk();$ip=client_ip();
  foreach(['name'=>100,'phone'=>20,'title'=>150,'description'=>2000,'kab'=>60,'kec'=>60,'addr'=>255,'lat'=>20,'lng'=>20] as $k=>$m)$v[$k]=inp($k,$m);$v['cat']=(int)($_POST['cat']??0);$v['urgency']=in_array($_POST['urgency']??'',['rendah','sedang','tinggi'],true)?$_POST['urgency']:'sedang';
  if(inp('website',50)!=='')redirect('/'); /* honeypot */
  if(rl_count("lapor:$ip",3600)>=6||rl_count("lapor:$ip",86400)>=20)$errs['_']='Terlalu banyak laporan dari jaringan ini. Silakan coba lagi nanti.';
  if(mb_strlen($v['name'])<3)$errs['name']='Nama minimal 3 karakter.';
  if(!valid_phone($v['phone']))$errs['phone']='Nomor telepon/WhatsApp tidak valid (contoh 081234567890).';
  if(!in_array($v['cat'],array_column($cats,'id')))$errs['cat']='Pilih kategori masalah.';
  if(mb_strlen($v['title'])<8)$errs['title']='Judul minimal 8 karakter.';
  if(mb_strlen($v['description'])<20)$errs['description']='Deskripsi minimal 20 karakter agar petugas dapat memahami masalahnya.';
  if(!in_array($v['kab'],KAB,true))$errs['kab']='Pilih kabupaten/kota.';
  if($v['lat']===''||$v['lng']==='')$errs['lat']='Tentukan titik lokasi: gunakan GPS, klik peta, atau isi koordinat manual.';
  elseif(!in_lampung($v['lat'],$v['lng']))$errs['lat']='Koordinat berada di luar wilayah Provinsi Lampung.';
  $files=files_of('photos');if(count($files)>3)$errs['photos']='Maksimal 3 foto.';
  foreach($files as $f){if($f['error']===UPLOAD_ERR_OK){$i=@getimagesize($f['tmp_name']);if(!$i||!in_array($i['mime'],IMG_OK,true)){$errs['photos']='Format foto harus JPG, PNG, atau WebP.';break;}if($f['size']>4194304){$errs['photos']='Ukuran tiap foto maksimal 4 MB.';break;}}elseif($f['error']!==UPLOAD_ERR_NO_FILE){$errs['photos']='Unggahan foto gagal (ukuran total terlalu besar?).';break;}}
  if(!$errs){rl_hit("lapor:$ip");
   $photoErr=[];$refs=[];foreach($files as $f){[$ref,$er]=media_save($f);if($ref)$refs[]=$ref;else $photoErr[]=$er;}
   $t=new_ticket();
   $rid=tx(function()use($v,$u,$t,$refs){
    q('INSERT INTO locations(kabupaten,kecamatan,address,lat,lng) VALUES(?,?,?,?,?)',[$v['kab'],$v['kec']?:null,$v['addr']?:null,round((float)$v['lat'],7),round((float)$v['lng'],7)]);$lid=(int)db()->lastInsertId();
    q('INSERT INTO reports(ticket,user_id,category_id,location_id,title,description,reporter_name,phone,urgency,status) VALUES(?,?,?,?,?,?,?,?,?,?)',[$t,$u['id']??null,$v['cat'],$lid,$v['title'],$v['description'],$v['name'],$v['phone'],$v['urgency'],'Menunggu']);$rid=(int)db()->lastInsertId();
    foreach($refs as $r)q("INSERT INTO report_images(report_id,file,kind,uploaded_by) VALUES(?,?,'laporan',?)",[$rid,$r,$u['id']??null]);
    q('INSERT INTO report_updates(report_id,user_id,status,note) VALUES(?,?,?,?)',[$rid,$u['id']??null,'Menunggu','Laporan diterima dan menunggu verifikasi petugas.']);return $rid;});
   audit('report.create','report',$rid,"$t | {$v['kab']} | ".count($refs).' foto');
   notify_role('admin',"Laporan baru {$t}: ".mb_strimwidth($v['title'],0,70,'…').($v['urgency']==='tinggi'?' (URGENSI TINGGI)':''),'/admin/laporan/'.$rid,'baru');
   if($photoErr)flash('warning','Sebagian foto tidak dapat disimpan: '.implode(' ',array_unique($photoErr)));
   redirect('/cek?tiket='.$t.'&baru=1');}}
 page_start('Laporkan Masalah Lingkungan',['shell'=>'pub','active'=>'lapor','page'=>'lapor','libs'=>['leaflet'],'js'=>['mapkit.js','photos.js','lapor.js'],'desc'=>'Laporkan tumpukan sampah, pencemaran, atau pembakaran sampah di Lampung. Dapatkan nomor tiket dan pantau penanganannya.']);?>
 <section class="lapor-hero"><div class="bg" style="background-image:url(/assets/img/sungai.webp)" role="img" aria-label="Ilustrasi aksi bersih sungai"></div>
  <div class="wrap"><span class="eyebrow" style="color:#A7F3D0">Pelaporan Masyarakat</span><h1 class="mt-2">Temukan timbunan liar? Laporkan dalam tiga langkah.</h1><p>Isi formulir, tandai lokasi, lampirkan foto. Anda akan menerima nomor tiket untuk memantau penanganan hingga selesai.</p></div></section>
 <div class="wrap"><div class="lapor-wrap">
  <form class="card-eco lapor-form" method="post" enctype="multipart/form-data" id="laporForm" novalidate data-maxphotos="3"><?=csrf_field()?>
   <?php foreach(flashes() as [$t,$m]):?><div class="alert alert-<?=e($t)?>"><div><?=e($m)?></div></div><?php endforeach?>
   <?php if(!empty($errs['_'])):?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><?=e($errs['_'])?></div></div><?php elseif($errs):?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div>Periksa kembali isian yang ditandai merah.<?=isset($errs['photos'])?'':' Foto perlu dipilih ulang.'?></div></div><?php endif?>
   <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
   <h2>Formulir laporan</h2><p class="text-muted small mb-2">Kolom bertanda <span class="text-danger">*</span> wajib diisi. Selesai dalam tiga tahap.</p>
   <ol class="wz-steps" id="stepper" aria-label="Tahapan pelaporan"><li class="on" data-s="1"><span>1</span><b>Informasi masalah</b></li><li data-s="2"><span>2</span><b>Lokasi &amp; bukti</b></li><li data-s="3"><span>3</span><b>Data pelapor</b></li></ol>
   <div class="wz-bar" aria-hidden="true"><i id="stepFill"></i></div>
   <fieldset class="wz-step on" data-step="1"><legend>Tahap 1 — Informasi masalah</legend>
   <div class="form-grid">
    <div class="field"><label class="req" for="cat">Kategori</label><select id="cat" name="cat" required class="<?=isset($errs['cat'])?'is-invalid':''?>"><option value="">Pilih kategori…</option><?php foreach($cats as $c):?><option value="<?=$c['id']?>" <?=$v['cat']==$c['id']?'selected':''?>><?=e($c['name'])?></option><?php endforeach?></select><?=field_err($errs,'cat')?></div>
    <div class="field"><label>Tingkat urgensi</label><div class="urg"><label><input type="radio" name="urgency" value="rendah" <?=$v['urgency']==='rendah'?'checked':''?>>Rendah</label><label><input type="radio" name="urgency" value="sedang" <?=$v['urgency']==='sedang'?'checked':''?>>Sedang</label><label class="u-high"><input type="radio" name="urgency" value="tinggi" <?=$v['urgency']==='tinggi'?'checked':''?>>Tinggi</label></div></div>
    <div class="field full"><label class="req" for="title">Judul laporan</label><input id="title" name="title" required maxlength="150" placeholder="Contoh: Tumpukan sampah menutup saluran air" value="<?=e($v['title'])?>" class="<?=isset($errs['title'])?'is-invalid':''?>"><?=field_err($errs,'title')?></div>
    <div class="field full"><label class="req" for="description">Deskripsi</label><textarea id="description" name="description" required maxlength="2000" rows="4" placeholder="Jelaskan kondisi, perkiraan volume, sudah berapa lama, dan dampaknya." class="<?=isset($errs['description'])?'is-invalid':''?>"><?=e($v['description'])?></textarea><?=field_err($errs,'description')?></div>
   </div>
   </fieldset>
   <fieldset class="wz-step" data-step="2"><legend>Tahap 2 — Lokasi dan bukti</legend>
   <div class="form-grid">
    <div class="field"><label class="req" for="kab">Kabupaten/Kota</label><select id="kab" name="kab" required class="<?=isset($errs['kab'])?'is-invalid':''?>"><option value="">Pilih…</option><?php foreach(KAB as $k):?><option <?=$v['kab']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select><?=field_err($errs,'kab')?></div>
    <div class="field"><label for="kec">Kecamatan</label><input id="kec" name="kec" maxlength="60" value="<?=e($v['kec'])?>"></div>
    <div class="field full"><label for="addr">Alamat / patokan</label><input id="addr" name="addr" maxlength="255" placeholder="Contoh: Dekat jembatan, Jl. Teuku Umar" value="<?=e($v['addr'])?>"></div>
   </div>
   <div class="gps-row"><button class="btn btn-outline-success btn-sm" type="button" id="btnGps"><i class="bi bi-crosshair"></i> Gunakan lokasi saya</button><span class="gps-state" id="gpsState">Izin lokasi hanya diminta saat Anda menekan tombol ini.</span></div>
   <div class="pick-map" id="pickMap" role="application" aria-label="Peta pemilih lokasi: klik untuk menandai"></div>
   <p class="help">Klik peta atau seret penanda untuk menentukan titik. Jika GPS gagal, isi koordinat secara manual.</p>
   <div class="form-grid"><div class="field"><label class="req" for="lat">Latitude</label><input id="lat" name="lat" inputmode="decimal" placeholder="-5.4295" value="<?=e($v['lat'])?>" class="<?=isset($errs['lat'])?'is-invalid':''?>"></div><div class="field"><label class="req" for="lng">Longitude</label><input id="lng" name="lng" inputmode="decimal" placeholder="105.2610" value="<?=e($v['lng'])?>" class="<?=isset($errs['lat'])?'is-invalid':''?>"></div></div><?=field_err($errs,'lat')?>
   <h4 class="sub-t">Foto bukti <small class="text-muted">(maks. 3 foto, JPG/PNG/WebP, otomatis dikecilkan)</small></h4>
   <label class="dropzone" id="dz" for="photos"><i class="bi bi-cloud-arrow-up"></i><b>Tarik foto ke sini atau klik untuk memilih</b><small>Foto dikecilkan otomatis di perangkat Anda sebelum dikirim.</small><input id="photos" name="photos[]" type="file" accept="image/jpeg,image/png,image/webp" multiple></label>
   <div class="previews" id="previews" aria-live="polite"></div><?=field_err($errs,'photos')?>
   </fieldset>
   <fieldset class="wz-step" data-step="3"><legend>Tahap 3 — Data pelapor dan konfirmasi</legend>
   <div class="form-grid">
    <div class="field"><label class="req" for="name">Nama pelapor</label><input id="name" name="name" required maxlength="100" autocomplete="name" value="<?=e($v['name'])?>" class="<?=isset($errs['name'])?'is-invalid':''?>"><?=field_err($errs,'name')?></div>
    <div class="field"><label class="req" for="phone">Kontak (telepon/WhatsApp)</label><input id="phone" name="phone" type="tel" required maxlength="20" autocomplete="tel" placeholder="081234567890" value="<?=e($v['phone'])?>" class="<?=isset($errs['phone'])?'is-invalid':''?>"><?=field_err($errs,'phone')?></div>
   </div>
    <div class="review" id="review" aria-live="polite"></div>
    <label class="confirm"><input type="checkbox" id="confirm"> <span>Saya menyatakan data di atas benar. Nama dan kontak hanya dilihat petugas dan tidak ditampilkan ke publik.</span></label><div class="field-err" id="confirmErr" hidden>Centang pernyataan untuk melanjutkan.</div>
   </fieldset>
   <div class="wz-nav"><a class="btn btn-ghost" href="/" id="btnCancel">Batal</a><span class="grow"></span><button class="btn btn-outline-success" type="button" id="btnBack" hidden><i class="bi bi-arrow-left"></i> Kembali</button><button class="btn btn-eco" type="button" id="btnNext">Lanjut <i class="bi bi-arrow-right"></i></button><button class="btn btn-eco" type="submit" id="btnSend" hidden><i class="bi bi-send-fill"></i> Kirim laporan</button></div>
  </form>
  <aside class="side-stack">
   <div class="card-eco p-card"><h3>Cek status laporan</h3><p class="text-muted small">Sudah punya nomor tiket?</p><form action="/cek" method="get" class="d-flex gap-2"><input name="tiket" placeholder="ECO-20261128-ABC123" maxlength="30" aria-label="Nomor tiket" required><button class="btn btn-eco" type="submit"><i class="bi bi-search"></i></button></form></div>
   <div class="card-eco p-card"><h3>Bagaimana alurnya?</h3><div class="hier"><div><b>1</b> Laporan diterima &amp; mendapat nomor tiket</div><div><b>2</b> Admin memverifikasi dan menugaskan petugas</div><div><b>3</b> Petugas menangani &amp; melampirkan bukti</div><div><b>4</b> Selesai — Anda dapat melihat riwayatnya</div></div></div>
   <div class="card-eco p-card"><h3><i class="bi bi-shield-lock-fill text-success"></i> Privasi Anda</h3><p class="text-muted small mb-0">Nama dan kontak hanya dapat dilihat admin dan petugas yang menangani laporan. Halaman publik hanya menampilkan judul, kategori, lokasi, dan status.</p></div>
  </aside></div></div>
 <?php page_end();}

/* Timeline publik 6 tahap. $hist = riwayat status (terbaru dulu). Waktu tiap tahap diambil dari riwayat nyata, tidak diisi/dikarang. */
function public_timeline(array $r,array $hist):array{
 $idx=['Menunggu'=>2,'Diverifikasi'=>3,'Ditugaskan'=>4,'Dalam Proses'=>5,'Selesai'=>6][$r['status']]??2;
 $stages=[[1,'Laporan diterima',null],[2,'Menunggu verifikasi','Menunggu'],[3,'Diverifikasi','Diverifikasi'],[4,'Ditugaskan kepada petugas','Ditugaskan'],[5,'Dalam penanganan','Dalam Proses'],[6,'Selesai','Selesai']];
 $when=[];foreach(array_reverse($hist) as $h)if(!isset($when[$h['status']]))$when[$h['status']]=$h['created_at'];
 $out=[];foreach($stages as [$n,$l,$st]){
  $state=$r['status']==='Selesai'?'done':($n<$idx?'done':($n===$idx?'now':'todo'));if($n===1)$state='done';
  $t=$n===1?$r['created_at']:($st?($when[$st]??null):null);$out[]=['n'=>$n,'l'=>$l,'s'=>$state,'t'=>$t];}
 return $out;}
function next_step_text(string $st):string{return ['Menunggu'=>'Laporan Anda sudah masuk dan menunggu verifikasi administrator. Biasanya diperiksa dalam beberapa hari kerja.','Diverifikasi'=>'Laporan telah diverifikasi. Administrator akan menugaskannya kepada petugas wilayah.','Ditugaskan'=>'Laporan sudah ditugaskan kepada petugas dan menunggu penanganan di lapangan.','Dalam Proses'=>'Petugas sedang menangani laporan Anda. Bukti penanganan akan dilampirkan setelah selesai.','Selesai'=>'Penanganan selesai. Terima kasih sudah ikut menjaga lingkungan Lampung.','Ditolak'=>'Laporan tidak dapat ditindaklanjuti. Alasannya tercantum pada riwayat di bawah.'][$st]??'';}

function h_cek(){
 $t=strtoupper(inp('tiket',30,'get'));$r=null;$msg='';
 if($t!==''){ $ip=client_ip();
  if(rl_count("cek:$ip",600)>=40)$msg='Terlalu banyak pencarian. Coba lagi beberapa menit lagi.';
  elseif(!preg_match('/^ECO-[A-Z0-9-]{4,24}$/',$t))$msg='Format nomor tiket tidak valid. Contoh: ECO-20261128-AB12CD.';
  else{rl_hit("cek:$ip");
   $r=q('SELECT r.id,r.ticket,r.title,r.description,r.status,r.urgency,r.created_at,r.updated_at,r.is_demo,c.name cat,l.kabupaten,l.kecamatan,l.lat,l.lng FROM reports r LEFT JOIN report_categories c ON c.id=r.category_id LEFT JOIN locations l ON l.id=r.location_id WHERE r.ticket=?',[$t])->fetch();
   if(!$r)$msg='Tiket tidak ditemukan. Periksa kembali nomor tiket Anda.';}}
 $hist=$imgs=[];if($r){$hist=q('SELECT status,note,created_at FROM report_updates WHERE report_id=? ORDER BY id DESC',[$r['id']])->fetchAll();$imgs=q('SELECT file,kind FROM report_images WHERE report_id=? ORDER BY id',[$r['id']])->fetchAll();}
 page_start($r?'Tiket '.$r['ticket']:'Cek Status Laporan',['shell'=>'pub','solid'=>true,'active'=>'lapor','page'=>'cek','libs'=>$r?['leaflet']:[],'js'=>$r?['mapkit.js','cek.js']:[],'desc'=>'Lacak status dan riwayat penanganan laporan Anda dengan nomor tiket.']);?>
 <div class="wrap narrow" style="padding-top:2rem;padding-bottom:2rem">
  <?php foreach(flashes() as [$ty,$m]):?><div class="alert alert-<?=e($ty)?>"><div><?=e($m)?></div></div><?php endforeach?>
  <?php if($r&&!empty($_GET['baru'])):?><div class="tick fade-in mb-3"><i class="bi bi-check-circle-fill" style="font-size:2.2rem;color:var(--mint)"></i><h2 class="mt-1 mb-0">Laporan berhasil dikirim</h2><p class="text-muted small mb-0">Simpan nomor tiket berikut untuk memantau penanganan:</p><div class="code" id="tcode"><?=e($r['ticket'])?></div><button class="btn btn-outline-success btn-sm" type="button" data-copy="#tcode"><i class="bi bi-clipboard"></i> Salin nomor tiket</button></div><?php endif?>
  <div class="card-eco p-card mb-3"><h1 style="font-size:1.35rem"><i class="bi bi-search text-success"></i> Cek status laporan</h1>
   <form method="get" action="/cek" class="d-flex gap-2 flex-wrap"><input name="tiket" value="<?=e($t)?>" placeholder="ECO-20261128-AB12CD" maxlength="30" required style="flex:1;min-width:220px" aria-label="Nomor tiket"><button class="btn btn-eco" type="submit">Lacak</button></form>
   <?php if($msg):?><div class="alert alert-warning mt-3 mb-0"><i class="bi bi-info-circle-fill"></i><div><?=e($msg)?></div></div><?php endif?></div>
  <?php if($r):$steps=public_steps($r['status']);?>
  <article class="card-eco track-card fade-in">
   <div class="track-head"><div><span class="tag"><?=e($r['cat']??'Umum')?></span><h2 class="mt-2 mb-1" style="font-size:1.25rem"><?=e($r['title'])?></h2><div class="mono text-muted"><?=e($r['ticket'])?> · dikirim <?=e(dt($r['created_at']))?></div></div><div class="text-end"><?=badge($r['status'])?><?php if($r['urgency']==='tinggi'):?><div class="mt-1"><span class="badge st-menunggu">Urgensi tinggi</span></div><?php endif?></div></div>
   <?php if($r['status']==='Ditolak'):?><div class="alert alert-warning"><i class="bi bi-slash-circle-fill"></i><div>Laporan ini tidak dapat ditindaklanjuti. Lihat alasannya pada riwayat di bawah.</div></div>
   <?php else:?><ol class="ptl" aria-label="Progres penanganan laporan"><?php foreach(public_timeline($r,$hist) as $s):?><li class="<?=$s['s']?>"<?=$s['s']==='now'?' aria-current="step"':''?>><span class="dot"><?=$s['s']==='done'?'<i class="bi bi-check-lg"></i>':$s['n']?></span><b><?=e($s['l'])?></b><small><?=$s['t']?e(dt($s['t'])):($s['s']==='todo'?'Belum':'')?></small></li><?php endforeach?></ol><?php endif?>
   <?php if(next_step_text($r['status'])):?><div class="next-step"><i class="bi bi-info-circle-fill"></i><div><b>Apa selanjutnya?</b> <?=e(next_step_text($r['status']))?></div></div><?php endif?>
   <?php if($r['is_demo']):?><div class="alert alert-info"><i class="bi bi-info-circle-fill"></i><div>Laporan ini adalah <b>data simulasi</b> untuk demonstrasi.</div></div><?php endif?>
   <div class="grid cols-2" style="gap:1.2rem">
    <div><h3 class="mini-h">Deskripsi</h3><p class="small"><?=nl2br(e($r['description']))?></p>
     <h3 class="mini-h mt-3">Lokasi</h3><p class="small mb-2"><i class="bi bi-geo-alt-fill text-success"></i> <?=e(trim(($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?></p>
     <?php if($r['lat']!==null):?><div class="pick-map" id="trackMap" style="height:200px" data-lat="<?=e($r['lat'])?>" data-lng="<?=e($r['lng'])?>" data-color="<?=e(color($r['status']))?>"></div><a class="btn btn-outline-success btn-sm mt-2" target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?=e($r['lat'])?>&amp;mlon=<?=e($r['lng'])?>#map=16/<?=e($r['lat'])?>/<?=e($r['lng'])?>"><i class="bi bi-box-arrow-up-right"></i> Buka di OpenStreetMap</a><?php endif?></div>
    <div><h3 class="mini-h">Riwayat status</h3><ol class="timeline"><?php foreach($hist as $h):?><li><?=badge($h['status'])?><time><?=e(dt($h['created_at']))?></time><?php if($h['note']):?><p><?=e($h['note'])?></p><?php endif?></li><?php endforeach?></ol></div></div>
   <?php $own=array_filter($imgs,fn($i)=>$i['kind']!=='lapangan');$proof=array_filter($imgs,fn($i)=>$i['kind']==='lapangan');?>
   <?php if($own):?><h3 class="mini-h mt-4">Foto laporan</h3><div class="photos"><?php foreach($own as $im):?><a href="<?=e(img_url($im['file']))?>" target="_blank" rel="noopener"><img loading="lazy" src="<?=e(img_url($im['file']))?>" alt="Foto laporan"></a><?php endforeach?></div><?php endif?>
   <?php if($proof):?><h3 class="mini-h mt-4">Bukti penanganan oleh petugas</h3><div class="photos"><?php foreach($proof as $im):?><a href="<?=e(img_url($im['file']))?>" target="_blank" rel="noopener"><img loading="lazy" src="<?=e(img_url($im['file']))?>" alt="Foto penanganan lapangan"></a><?php endforeach?></div><?php elseif($r['status']==='Selesai'):?><p class="small text-muted mt-3 mb-0"><i class="bi bi-camera"></i> Bukti foto penyelesaian belum dilampirkan petugas.</p><?php endif?>
  </article><?php endif?>
 </div>
 <?php page_end();}

function h_media(array $m){
 $r=q('SELECT mime,data FROM media WHERE token=?',[$m[0]])->fetch();if(!$r){http_response_code(404);exit('Not found');}
 if(!in_array($r['mime'],IMG_OK,true)){http_response_code(404);exit;}
 while(ob_get_level())ob_end_clean();
 header('Content-Type: '.$r['mime']);header('Content-Length: '.strlen($r['data']));header('X-Content-Type-Options: nosniff');header("Content-Security-Policy: default-src 'none'; sandbox");header('Cache-Control: public, max-age=31536000, immutable');header('Content-Disposition: inline');
 echo $r['data'];exit;}
