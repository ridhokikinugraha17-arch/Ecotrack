<?php
/* Direktori Bank Sampah (publik): daftar + filter + peta, dan halaman detail. Data dari tabel waste_banks. */
require_once __DIR__.'/../layout.php';
require_once __DIR__.'/api.php';

function bank_dir_url(string $base,int $id):string{return $base.'/'.$id;}
function dir_links(array $b):array{ /* tautan petunjuk arah dari koordinat yang tersimpan */
 if($b['lat']===null)return [];$ll=$b['lat'].','.$b['lng'];
 return ['gmaps'=>'https://www.google.com/maps/dir/?api=1&destination='.$ll,'osm'=>'https://www.openstreetmap.org/directions?to='.$ll];}
function wa_link(?string $p):?string{if(!$p)return null;$d=preg_replace('/\D/','',$p);if(str_starts_with($d,'0'))$d='62'.substr($d,1);return preg_match('/^62\d{8,13}$/',$d)?'https://wa.me/'.$d:null;}

function h_bank_list(){
 $f=['q'=>inp('q',60,'get'),'kab'=>inp('kab',60,'get'),'kec'=>inp('kec',60,'get'),'layanan'=>inp('layanan',30,'get'),'jenis'=>inp('jenis',40,'get')];
 if($f['kab']!==''&&!in_array($f['kab'],KAB,true))$f['kab']='';if($f['layanan']!==''&&!in_array($f['layanan'],SERVICES,true))$f['layanan']='';
 $all=bank_rows($f);$per=8;$pg=max(1,(int)($_GET['hal']??1));$tot=count($all);$pages=max(1,(int)ceil($tot/$per));$pg=min($pg,$pages);$rows=array_slice($all,($pg-1)*$per,$per);
 $kecs=[];try{$kecs=q("SELECT DISTINCT kecamatan FROM waste_banks WHERE kecamatan IS NOT NULL AND kecamatan<>'' AND COALESCE(status,'Buka')<>'Nonaktif'".($f['kab']?' AND kabupaten=?':'').' ORDER BY kecamatan',$f['kab']?[$f['kab']]:[])->fetchAll(PDO::FETCH_COLUMN);}catch(Throwable $x){}
 $types=[];try{$types=q('SELECT DISTINCT waste_type FROM waste_bank_categories ORDER BY waste_type')->fetchAll(PDO::FETCH_COLUMN);}catch(Throwable $x){}
 $qs=fn(array $o)=>'?'.http_build_query(array_filter($o+$f,fn($v)=>$v!==''&&$v!==null));
 page_start('Direktori Bank Sampah Lampung',['shell'=>'pub','active'=>'bank','page'=>'bank','libs'=>['leaflet'],'js'=>['mapkit.js','bank.js'],'desc'=>'Temukan bank sampah di Provinsi Lampung: lokasi, jam operasional, jenis sampah yang diterima, dan petunjuk arah.']);?>
 <section class="bank-hero"><div class="bg" style="background-image:url(/assets/img/bank-sampah.webp)" role="img" aria-label="Ilustrasi depo bank sampah"></div>
  <div class="wrap"><span class="eyebrow" style="color:#A7F3D0">Direktori bank sampah</span><h1 class="mt-2">Ubah sampah terpilah menjadi nilai manfaat.</h1><p>Cari bank sampah terdekat, lihat jenis sampah yang diterima, dan dapatkan petunjuk arah.</p>
   <form class="bank-search" method="get" role="search" aria-label="Cari bank sampah">
    <input type="search" name="q" placeholder="Cari nama atau alamat…" value="<?=e($f['q'])?>" maxlength="60" aria-label="Kata kunci">
    <select name="kab" aria-label="Kabupaten/Kota"><option value="">Semua kab/kota</option><?php foreach(KAB as $k):?><option <?=$f['kab']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select>
    <select name="kec" aria-label="Kecamatan"><option value="">Semua kecamatan</option><?php foreach($kecs as $k):?><option <?=$f['kec']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select>
    <select name="layanan" aria-label="Layanan"><option value="">Semua layanan</option><?php foreach(SERVICES as $s):?><option <?=$f['layanan']===$s?'selected':''?>><?=e($s)?></option><?php endforeach?></select>
    <button class="btn btn-lime" type="submit"><i class="bi bi-search"></i> Cari</button></form></div></section>
 <div class="wrap"><?php if(array_filter(array_column($rows,'is_demo'))):?><div class="alert alert-info mt-4 mb-0" role="note"><i class="bi bi-info-circle-fill"></i><div><b>Sebagian data belum diverifikasi.</b> Bank sampah berlabel “Belum diverifikasi” adalah entri contoh: nomor telepon, jam operasional, dan petunjuk arah sengaja tidak ditampilkan sampai administrator memverifikasinya.</div></div><?php endif?><div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mt-4"><div class="text-muted"><b class="text-dark"><?=nf($tot)?></b> bank sampah ditemukan<?=array_filter($f)?' · <a href="/banksampah">atur ulang filter</a>':''?></div>
   <?php if($types):?><div class="chips"><?php foreach(array_slice($types,0,8) as $t):?><a class="chip<?=$f['jenis']===$t?' on':''?>" href="<?=e($qs(['jenis'=>$f['jenis']===$t?'':$t,'hal'=>null]))?>"><?=e($t)?></a><?php endforeach?></div><?php endif?></div>
  <div class="bank-layout"><div><div class="bank-list" id="bankList">
   <?php if(!$rows):?><div class="card-eco p-card"><div class="empty"><i class="bi bi-search"></i><b>Tidak ada bank sampah yang cocok</b><span><?=$tot===0&&!array_filter($f)?'Belum ada bank sampah terdaftar di direktori.':'Coba ubah kata kunci atau longgarkan filter.'?></span></div></div><?php endif?>
   <?php foreach($rows as $b):$st=$b['status'];?>
   <article class="bank-card" data-id="<?=$b['id']?>" tabindex="0"><div class="ph"><?php if($b['photo']):?><img loading="lazy" src="<?=e($b['photo'])?>" alt="Foto <?=e($b['name'])?>"><?php else:?><i class="bi bi-recycle"></i><?php endif?></div>
    <div><div class="d-flex justify-content-between gap-2 align-items-start"><h3><a href="/banksampah/<?=$b['id']?>" style="color:inherit"><?=e($b['name'])?></a></h3><?php if(!$b['is_demo']):?><span class="badge <?=$st==='Buka'?'st-aktif':'st-ditugaskan'?>"><?=e($st)?></span><?php endif?></div>
     <div class="meta"><span><i class="bi bi-geo-alt-fill"></i> <?=e(trim(($b['kecamatan']?$b['kecamatan'].', ':'').$b['kabupaten']))?></span><?php if($b['hours']):?><span><i class="bi bi-clock"></i> <?=e($b['hours'])?></span><?php endif?><?php if($b['phone']):?><span><i class="bi bi-telephone"></i> <?=e($b['phone'])?></span><?php endif?></div>
     <div class="chips"><?php foreach(array_slice($b['services'],0,3) as $s):?><span class="chip"><?=e($s)?></span><?php endforeach?><?php foreach(array_slice($b['accepts'],0,3) as $a):?><span class="chip" style="background:var(--tint)"><?=e($a['jenis'])?></span><?php endforeach?><?php if($b['is_demo']):?><span class="tag tag-warn"><i class="bi bi-exclamation-triangle-fill"></i> Belum diverifikasi</span><?php endif?></div>
     <?php if($b['is_demo']):?><p class="small text-muted mb-1">Kontak dan jam operasional belum tersedia.</p><?php endif?>
     <div class="acts"><a class="btn btn-eco btn-sm" href="/banksampah/<?=$b['id']?>">Detail</a><?php if($b['lat']!==null&&!$b['is_demo']):$d=dir_links($b);?><a class="btn btn-outline-success btn-sm" target="_blank" rel="noopener" href="<?=e($d['gmaps'])?>"><i class="bi bi-sign-turn-right"></i> Petunjuk arah</a><?php endif?></div></div></article><?php endforeach?></div>
   <?php if($pages>1):?><nav class="mt-4" aria-label="Halaman"><ul class="pagination"><li class="page-item<?=$pg<=1?' disabled':''?>"><a class="page-link" href="<?=e($qs(['hal'=>$pg-1]))?>">‹</a></li><?php for($i=1;$i<=$pages;$i++):?><li class="page-item<?=$i===$pg?' active':''?>"><a class="page-link" href="<?=e($qs(['hal'=>$i]))?>"><?=$i?></a></li><?php endfor?><li class="page-item<?=$pg>=$pages?' disabled':''?>"><a class="page-link" href="<?=e($qs(['hal'=>$pg+1]))?>">›</a></li></ul></nav><?php endif?></div>
   <div class="bank-map" id="bankMap" role="application" aria-label="Peta lokasi bank sampah"></div></div></div>
 <script type="application/json" id="bankData"><?=json_encode(array_map(fn($b)=>['id'=>$b['id'],'name'=>$b['name'],'lat'=>$b['lat'],'lng'=>$b['lng'],'addr'=>$b['address'],'status'=>$b['status']],$all),JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
 <?php page_end();}

function h_bank_detail(array $m){
 $id=(int)$m[0];$all=q("SELECT id FROM waste_banks WHERE id=? AND COALESCE(status,'Buka')<>'Nonaktif'",[$id])->fetch();if(!$all)error_page(404,'Bank sampah tidak ditemukan','Bank sampah yang Anda cari tidak tersedia atau sudah dinonaktifkan.');
 $b=null;foreach(bank_rows() as $r)if($r['id']===$id){$b=$r;break;}if(!$b)error_page(404,'Bank sampah tidak ditemukan','Data tidak tersedia.');
 $d=dir_links($b);$wa=wa_link($b['phone']);
 page_start($b['name'],['shell'=>'pub','solid'=>true,'active'=>'bank','page'=>'bank-detail','libs'=>['leaflet'],'js'=>['mapkit.js','bank.js'],'desc'=>'Detail bank sampah '.$b['name'].' — '.$b['kabupaten'].'.']);?>
 <div class="wrap" style="padding-top:2rem"><a class="small fw-semibold" href="/banksampah"><i class="bi bi-arrow-left"></i> Semua bank sampah</a>
  <div class="split s13 mt-3"><div class="grid">
   <section class="card-eco p-0 overflow-hidden"><div class="photo-card" style="min-height:260px;border-radius:0;<?=$b['photo']?'background-image:url('.e($b['photo']).')':'background:linear-gradient(135deg,var(--forest),var(--emerald))'?>"><?php if(!$b['photo']):?><div style="position:absolute;inset:0;display:grid;place-items:center;color:rgba(255,255,255,.5);font-size:4rem"><i class="bi bi-recycle"></i></div><?php endif?></div>
    <div class="p-4"><div class="d-flex justify-content-between gap-2 flex-wrap"><h1 style="font-size:1.6rem" class="mb-1"><?=e($b['name'])?></h1><?php if(!$b['is_demo']):?><span class="badge <?=$b['status']==='Buka'?'st-aktif':'st-ditugaskan'?>"><?=e($b['status'])?></span><?php endif?></div>
     <p class="text-muted"><i class="bi bi-geo-alt-fill text-success"></i> <?=e(trim(($b['address']?$b['address'].', ':'').($b['kecamatan']?$b['kecamatan'].', ':'').$b['kabupaten']))?></p>
     <?php if($b['description']):?><p><?=nl2br(e($b['description']))?></p><?php endif?>
     <dl class="detail-grid"><dt>Pengelola</dt><dd><?=e($b['manager']?:'Belum tersedia')?></dd><dt>Jam operasional</dt><dd><?=e($b['hours']?:'Belum tersedia')?></dd><dt>Telepon</dt><dd><?=$b['phone']?'<a href="tel:'.e(preg_replace('/[^\d+]/','',$b['phone'])).'">'.e($b['phone']).'</a>':'—'?></dd><dt>Layanan</dt><dd><div class="chips"><?php foreach($b['services'] as $s):?><span class="chip"><?=e($s)?></span><?php endforeach;if(!$b['services'])echo '—'?></div></dd></dl>
     <div class="d-flex gap-2 flex-wrap mt-3"><?php if($d&&!$b['is_demo']):?><a class="btn btn-eco" target="_blank" rel="noopener" href="<?=e($d['gmaps'])?>"><i class="bi bi-sign-turn-right-fill"></i> Petunjuk arah (Google Maps)</a><a class="btn btn-outline-success" target="_blank" rel="noopener" href="<?=e($d['osm'])?>">OpenStreetMap</a><?php endif?><?php if($wa):?><a class="btn btn-outline-success" target="_blank" rel="noopener" href="<?=e($wa)?>"><i class="bi bi-whatsapp"></i> WhatsApp</a><?php endif?></div>
     <?php if($b['is_demo']):?><div class="alert alert-info mt-3 mb-0"><i class="bi bi-info-circle-fill"></i><div><b>Data belum diverifikasi.</b> Entri ini adalah contoh, bukan layanan bank sampah yang sudah terverifikasi. Alamat, kontak, jam operasional, dan petunjuk arah belum tersedia.</div></div><?php endif?></div></section></div>
   <div class="grid"><section class="card-eco p-card"><div class="card-h"><h3>Lokasi</h3></div><?php if($b['lat']!==null):?><div class="mini-map" id="bankMap" style="height:300px"></div><?php else:?><div class="empty"><i class="bi bi-geo"></i><span>Koordinat belum diisi.</span></div><?php endif?></section>
    <section class="card-eco p-card"><div class="card-h"><h3>Jenis sampah yang diterima</h3></div><?php if($b['accepts']):?><table class="price-tbl"><?php foreach($b['accepts'] as $a):?><tr><td><?=e($a['jenis'])?></td><td><?=$a['harga']?'Rp '.nf($a['harga']).'/kg':'—'?></td></tr><?php endforeach?></table><p class="note">Harga bersifat indikatif dan dapat berubah; konfirmasi ke pengelola.</p><?php else:?><div class="empty"><i class="bi bi-box-seam"></i><span>Belum ada daftar jenis sampah.</span></div><?php endif?></section></div></div></div>
 <script type="application/json" id="bankData"><?=json_encode([['id'=>$b['id'],'name'=>$b['name'],'lat'=>$b['lat'],'lng'=>$b['lng'],'addr'=>$b['address'],'status'=>$b['status']]],JSON_UNESCAPED_UNICODE|JSON_HEX_TAG|JSON_HEX_AMP)?></script>
 <?php page_end();}
