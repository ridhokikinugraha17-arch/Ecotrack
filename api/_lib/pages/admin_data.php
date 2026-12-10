<?php
/* Admin: kelola bank sampah (CRUD + foto), fasilitas pengolahan, dan komposisi sampah. Semua dicatat di audit log. */
require_once __DIR__.'/../layout.php';
require_once __DIR__.'/api.php';
require_once __DIR__.'/bank.php';

const BANK_STATUS=['Buka','Tutup Sementara','Nonaktif'];
const FAC_KIND=['TPA','TPST','TPS3R','RDF','Bank Sampah Induk','Lainnya'];
const FAC_STATUS=['Beroperasi','Tidak Beroperasi','Dalam Pembangunan'];
const MATERIAL=['Organik (sisa makanan)','Kayu/ranting/daun','Kertas/karton','Plastik','Logam','Kaca','Karet/kulit','Kain','Lainnya'];

function h_admin_banks(){
 $u=need(['admin']);
 if(is_post()){chk();if(inp('act',10)==='delete'){$id=(int)($_POST['id']??0);$r=q('SELECT name FROM waste_banks WHERE id=?',[$id])->fetch();if($r){q('DELETE FROM waste_banks WHERE id=?',[$id]);audit('bank.delete','waste_bank',$id,$r['name']);flash('success','Bank sampah “'.$r['name'].'” dihapus.');}}redirect('/admin/banksampah');}
 $qq=inp('q',60,'get');$st=inp('status',20,'get');$w=['1=1'];$p=[];if($qq!==''){$w[]='(b.name LIKE ? OR b.kabupaten LIKE ? OR b.manager LIKE ?)';$l='%'.str_replace(['%','_'],['\%','\_'],$qq).'%';array_push($p,$l,$l,$l);}if(in_array($st,BANK_STATUS,true)){$w[]='b.status=?';$p[]=$st;}
 $per=12;$pg=page_no();$tot=(int)q('SELECT COUNT(*) FROM waste_banks b WHERE '.implode(' AND ',$w),$p)->fetchColumn();
 $rows=q('SELECT b.* FROM waste_banks b WHERE '.implode(' AND ',$w)." ORDER BY b.id DESC LIMIT $per OFFSET ".(($pg-1)*$per),$p)->fetchAll();
 if($rows){$ids=implode(',',array_map('intval',array_column($rows,'id')));$cnts=[];
  foreach(q("SELECT waste_bank_id,COUNT(*) c FROM waste_bank_categories WHERE waste_bank_id IN ($ids) GROUP BY waste_bank_id")->fetchAll() as $c)$cnts[(int)$c['waste_bank_id']]=(int)$c['c'];
  foreach($rows as &$rb)$rb['njenis']=$cnts[(int)$rb['id']]??0;unset($rb);}
 page_start('Kelola Bank Sampah',['active'=>'a-bank','page'=>'admin','js'=>[],'h1'=>'Kelola bank sampah','sub'=>'Tambah, ubah, dan nonaktifkan bank sampah yang tampil di direktori publik dan peta.','actions'=>'<a class="btn btn-eco" href="/admin/banksampah/baru"><i class="bi bi-plus-lg"></i> Tambah bank sampah</a>']);
 ?>
 <section class="card-eco p-card"><form class="toolbar" method="get"><input class="grow" name="q" value="<?=e($qq)?>" placeholder="Cari nama, kab/kota, pengelola" maxlength="60"><select name="status"><option value="">Semua status</option><?php foreach(BANK_STATUS as $s):?><option <?=$st===$s?'selected':''?>><?=e($s)?></option><?php endforeach?></select><button class="btn btn-eco btn-sm">Cari</button></form>
 <div class="table-responsive"><table class="eco-table"><thead><tr><th>Bank sampah</th><th>Lokasi</th><th>Kontak</th><th>Jenis diterima</th><th>Status</th><th></th></tr></thead><tbody>
 <?php if(!$rows):?><tr><td colspan="6"><div class="empty"><i class="bi bi-shop"></i><span>Belum ada bank sampah. <a href="/admin/banksampah/baru">Tambah yang pertama</a>.</span></div></td></tr><?php endif?>
 <?php foreach($rows as $b):$stt=$b['status']??'Buka';?><tr><td><b><?=e($b['name'])?></b><?=$b['is_demo']?' <span class="tag">demo</span>':''?><div class="small text-muted"><?=e($b['manager'])?></div></td><td><?=e($b['kabupaten'])?><div class="small text-muted"><?=e($b['kecamatan']??'')?></div></td><td class="small"><?=e($b['phone']?:'—')?></td><td class="small"><?=(int)$b['njenis']?> jenis</td><td><span class="badge <?=$stt==='Buka'?'st-aktif':($stt==='Nonaktif'?'st-nonaktif':'st-ditugaskan')?>"><?=e($stt)?></span></td>
  <td class="tbl-act"><a class="btn btn-outline-success btn-sm" href="/admin/banksampah/<?=$b['id']?>"><i class="bi bi-pencil"></i> Edit</a><a class="btn btn-ghost btn-sm" href="/banksampah/<?=$b['id']?>" target="_blank" title="Lihat publik"><i class="bi bi-box-arrow-up-right"></i></a>
  <form method="post"><?=csrf_field()?><input type="hidden" name="act" value="delete"><input type="hidden" name="id" value="<?=$b['id']?>"><button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Bank sampah “<?=e($b['name'])?>” beserta daftar jenis sampahnya akan dihapus permanen." data-title="Hapus bank sampah?" data-ok="Ya, hapus" data-danger="1"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach?></tbody></table></div><?=pager($tot,$per,$pg,'/admin/banksampah')?></section>
 <?php page_end();}

function h_admin_bank_form(array $m){
 $u=need(['admin']);$new=$m[0]==='baru';$id=$new?0:(int)$m[0];$errs=[];
 $b=$new?['name'=>'','manager'=>'','phone'=>'','kabupaten'=>'','kecamatan'=>'','address'=>'','lat'=>'','lng'=>'','hours'=>'','status'=>'Buka','services'=>'','description'=>'','photo'=>null]:q('SELECT * FROM waste_banks WHERE id=?',[$id])->fetch();
 if(!$b)error_page(404,'Bank sampah tidak ditemukan','Data tidak ada.');
 $types=$new?[]:q('SELECT waste_type,price FROM waste_bank_categories WHERE waste_bank_id=? ORDER BY waste_type',[$id])->fetchAll();
 if(is_post()){chk();
  $v=['name'=>inp('name',120),'manager'=>inp('manager',100),'phone'=>inp('phone',20),'kabupaten'=>inp('kabupaten',60),'kecamatan'=>inp('kecamatan',60),'address'=>inp('address',255),'lat'=>inp('lat',20),'lng'=>inp('lng',20),'hours'=>inp('hours',80),'status'=>inp('status',20),'description'=>inp('description',1500)];
  $sv=array_values(array_intersect(SERVICES,(array)($_POST['services']??[])));$v['services']=implode(', ',$sv);
  if(mb_strlen($v['name'])<3)$errs['name']='Nama minimal 3 karakter.';
  if(!in_array($v['kabupaten'],KAB,true))$errs['kabupaten']='Pilih kabupaten/kota.';
  if($v['phone']!==''&&!valid_phone($v['phone']))$errs['phone']='Nomor telepon tidak valid.';
  if(!in_array($v['status'],BANK_STATUS,true))$errs['status']='Status tidak valid.';
  if($v['lat']!==''||$v['lng']!==''){if(!in_lampung($v['lat'],$v['lng']))$errs['lat']='Koordinat harus berada di wilayah Lampung.';}
  $tn=(array)($_POST['wt_name']??[]);$tp=(array)($_POST['wt_price']??[]);$newTypes=[];foreach($tn as $i=>$n){$n=clean($n,60);if($n==='')continue;$pr=(int)preg_replace('/\D/','',(string)($tp[$i]??0));if($pr<0||$pr>10000000){$errs['types']='Harga tidak wajar.';continue;}$newTypes[$n]=$pr;}
  $photo=$b['photo'];$file=files_of('photo')[0]??null;
  if($file&&$file['error']===UPLOAD_ERR_OK){[$ref,$er]=media_save($file);if($ref)$photo=$ref;else $errs['photo']=$er;}if(!empty($_POST['rm_photo']))$photo=null;
  if(!$errs){
   $lat=$v['lat']!==''?round((float)$v['lat'],7):null;$lng=$v['lng']!==''?round((float)$v['lng'],7):null;$act=$v['status']!=='Nonaktif'?1:0;
   $saved=tx(function()use($new,$id,$v,$lat,$lng,$act,$photo,$newTypes){
    if($new){q('INSERT INTO waste_banks(name,address,manager,phone,kabupaten,kecamatan,lat,lng,hours,active,status,services,description,photo) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,?)',[$v['name'],$v['address']?:null,$v['manager']?:null,$v['phone']?:null,$v['kabupaten'],$v['kecamatan']?:null,$lat,$lng,$v['hours']?:null,$act,$v['status'],$v['services']?:null,$v['description']?:null,$photo]);$id=(int)db()->lastInsertId();}
    else{q('UPDATE waste_banks SET name=?,address=?,manager=?,phone=?,kabupaten=?,kecamatan=?,lat=?,lng=?,hours=?,active=?,status=?,services=?,description=?,photo=?,is_demo=0 WHERE id=?',[$v['name'],$v['address']?:null,$v['manager']?:null,$v['phone']?:null,$v['kabupaten'],$v['kecamatan']?:null,$lat,$lng,$v['hours']?:null,$act,$v['status'],$v['services']?:null,$v['description']?:null,$photo,$id]);}
    q('DELETE FROM waste_bank_categories WHERE waste_bank_id=?',[$id]);foreach($newTypes as $n=>$pr)q('INSERT INTO waste_bank_categories(waste_bank_id,waste_type,price) VALUES(?,?,?)',[$id,$n,$pr]);return $id;});
   audit($new?'bank.create':'bank.update','waste_bank',$saved,$v['name'].' — '.$v['status']);flash('success','Bank sampah “'.$v['name'].'” disimpan.');redirect('/admin/banksampah');}
  $b=array_merge($b,$v);$types=[];foreach($newTypes as $n=>$pr)$types[]=['waste_type'=>$n,'price'=>$pr];
 }
 $cur=array_filter(array_map('trim',explode(',',(string)($b['services']??''))));
 page_start($new?'Tambah Bank Sampah':'Edit Bank Sampah',['active'=>'a-bank','page'=>'admin','libs'=>['leaflet'],'js'=>['mapkit.js','adminbank.js'],'h1'=>$new?'Tambah bank sampah':'Edit bank sampah','sub'=>$new?'Data akan tampil di direktori publik dan peta setelah disimpan.':$b['name'],'actions'=>'<a class="btn btn-outline-success" href="/admin/banksampah"><i class="bi bi-arrow-left"></i> Kembali</a>']);?>
 <form method="post" enctype="multipart/form-data" class="card-eco p-card narrow" style="margin:0" novalidate><?=csrf_field()?>
  <?php if($errs):?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div>Periksa isian yang ditandai.</div></div><?php endif?>
  <div class="form-grid">
   <div class="field full"><label class="req" for="name">Nama bank sampah</label><input id="name" name="name" required maxlength="120" value="<?=e($b['name'])?>" class="<?=isset($errs['name'])?'is-invalid':''?>"><?=field_err($errs,'name')?></div>
   <div class="field"><label for="manager">Pengelola</label><input id="manager" name="manager" maxlength="100" value="<?=e($b['manager'])?>"></div>
   <div class="field"><label for="phone">Telepon / WhatsApp</label><input id="phone" name="phone" type="tel" maxlength="20" value="<?=e($b['phone'])?>" class="<?=isset($errs['phone'])?'is-invalid':''?>"><?=field_err($errs,'phone')?></div>
   <div class="field"><label class="req" for="kabupaten">Kabupaten/Kota</label><select id="kabupaten" name="kabupaten" class="<?=isset($errs['kabupaten'])?'is-invalid':''?>"><option value="">Pilih…</option><?php foreach(KAB as $k):?><option <?=$b['kabupaten']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select><?=field_err($errs,'kabupaten')?></div>
   <div class="field"><label for="kecamatan">Kecamatan</label><input id="kecamatan" name="kecamatan" maxlength="60" value="<?=e($b['kecamatan']??'')?>"></div>
   <div class="field full"><label for="address">Alamat</label><input id="address" name="address" maxlength="255" value="<?=e($b['address'])?>"></div>
   <div class="field"><label for="hours">Jam operasional</label><input id="hours" name="hours" maxlength="80" placeholder="Senin–Jumat 08.00–15.00" value="<?=e($b['hours'])?>"></div>
   <div class="field"><label for="status">Status operasional</label><select id="status" name="status"><?php foreach(BANK_STATUS as $s):?><option <?=($b['status']??'Buka')===$s?'selected':''?>><?=e($s)?></option><?php endforeach?></select><div class="help">“Nonaktif” menyembunyikan dari direktori publik.</div></div>
   <div class="field full"><label>Jenis layanan</label><div class="chips"><?php foreach(SERVICES as $s):?><label class="chip" style="margin:0;cursor:pointer"><input type="checkbox" name="services[]" value="<?=e($s)?>" <?=in_array($s,$cur)?'checked':''?> style="margin-right:.35rem"><?=e($s)?></label><?php endforeach?></div></div>
   <div class="field full"><label for="description">Deskripsi</label><textarea id="description" name="description" rows="3" maxlength="1500"><?=e($b['description']??'')?></textarea></div>
  </div>
  <div class="fs-t">Lokasi di peta</div>
  <div class="pick-map" id="pickMap" style="height:280px"></div><p class="help">Klik peta atau seret penanda; atau isi koordinat manual.</p>
  <div class="form-grid"><div class="field"><label for="lat">Latitude</label><input id="lat" name="lat" inputmode="decimal" value="<?=e($b['lat'])?>" class="<?=isset($errs['lat'])?'is-invalid':''?>"></div><div class="field"><label for="lng">Longitude</label><input id="lng" name="lng" inputmode="decimal" value="<?=e($b['lng'])?>" class="<?=isset($errs['lat'])?'is-invalid':''?>"></div></div><?=field_err($errs,'lat')?>
  <div class="fs-t">Jenis sampah yang diterima &amp; harga</div>
  <div id="wtRows"><?php foreach($types?:[['waste_type'=>'','price'=>'']] as $t):?><div class="form-grid mb-2" data-wt><input name="wt_name[]" maxlength="60" placeholder="Jenis (mis. Botol plastik PET)" value="<?=e($t['waste_type'])?>" aria-label="Jenis sampah"><div class="d-flex gap-2"><input name="wt_price[]" inputmode="numeric" placeholder="Harga Rp/kg" value="<?=e($t['price'])?>" aria-label="Harga per kg"><button class="btn btn-ghost btn-sm" type="button" data-wt-rm aria-label="Hapus baris"><i class="bi bi-x-lg"></i></button></div></div><?php endforeach?></div><?=field_err($errs,'types')?>
  <button class="btn btn-outline-success btn-sm" type="button" id="wtAdd"><i class="bi bi-plus"></i> Tambah jenis</button>
  <div class="fs-t">Foto</div>
  <?php if(!empty($b['photo'])):?><div class="d-flex gap-3 align-items-center mb-2"><img src="<?=e(img_url($b['photo']))?>" alt="Foto saat ini" style="height:90px;border-radius:12px"><label class="check"><input type="checkbox" name="rm_photo" value="1"><span>Hapus foto</span></label></div><?php endif?>
  <input type="file" name="photo" accept="image/jpeg,image/png,image/webp"><?=field_err($errs,'photo')?><div class="help">JPG/PNG/WebP, maks 4 MB. Foto diproses ulang otomatis.</div>
  <div class="d-flex gap-2 mt-4"><button class="btn btn-eco btn-lg" type="submit"><i class="bi bi-check-lg"></i> Simpan</button><a class="btn btn-ghost btn-lg" href="/admin/banksampah">Batal</a></div></form>
 <?php page_end();}

function h_admin_facilities(){
 $u=need(['admin']);$errs=[];$edit=null;
 if(is_post()){chk();$act=inp('act',12);
  try{
   if($act==='fac_save'){$id=(int)($_POST['id']??0);$v=['kind'=>inp('kind',20),'name'=>inp('name',140),'kab'=>inp('kab',60),'kec'=>inp('kec',60),'addr'=>inp('addr',255),'lat'=>inp('lat',20),'lng'=>inp('lng',20),'cap'=>inp('cap',12),'op'=>inp('op',120),'status'=>inp('status',20),'notes'=>inp('notes',800),'source'=>inp('source',150)];
    if(!in_array($v['kind'],FAC_KIND,true)||mb_strlen($v['name'])<3)throw new RuntimeException('Jenis dan nama fasilitas (min. 3 karakter) wajib diisi.');if(!in_array($v['status'],FAC_STATUS,true))throw new RuntimeException('Status tidak valid.');
    if(($v['lat']!==''||$v['lng']!=='')&&!in_lampung($v['lat'],$v['lng']))throw new RuntimeException('Koordinat harus di wilayah Lampung.');
    $cap=$v['cap']!==''?(float)str_replace(',','.',$v['cap']):null;if($cap!==null&&($cap<0||$cap>100000))throw new RuntimeException('Kapasitas tidak wajar.');
    $a=[$v['kind'],$v['name'],$v['kab']?:null,$v['kec']?:null,$v['addr']?:null,$v['lat']!==''?round((float)$v['lat'],7):null,$v['lng']!==''?round((float)$v['lng'],7):null,$cap,$v['op']?:null,$v['status'],$v['notes']?:null,$v['source']?:null];
    if($id){q('UPDATE facilities SET kind=?,name=?,kabupaten=?,kecamatan=?,address=?,lat=?,lng=?,capacity_ton_day=?,operator=?,status=?,notes=?,source=? WHERE id=?',[...$a,$id]);audit('facility.update','facility',$id,$v['name']);}
    else{q('INSERT INTO facilities(kind,name,kabupaten,kecamatan,address,lat,lng,capacity_ton_day,operator,status,notes,source) VALUES(?,?,?,?,?,?,?,?,?,?,?,?)',$a);audit('facility.create','facility',db()->lastInsertId(),$v['name']);}
    flash('success','Fasilitas “'.$v['name'].'” disimpan.');}
   elseif($act==='fac_del'){$id=(int)($_POST['id']??0);$r=q('SELECT name FROM facilities WHERE id=?',[$id])->fetch();if($r){q('DELETE FROM facilities WHERE id=?',[$id]);audit('facility.delete','facility',$id,$r['name']);flash('success','Fasilitas dihapus.');}}
   elseif($act==='comp_save'){$t=(int)($_POST['tahun']??0);$wil=inp('wilayah',80);$mat=inp('material',40);$pc=(float)str_replace(',','.',inp('persen',8));
    if($t<2000||$t>2100||$wil===''||$mat===''||$pc<=0||$pc>100)throw new RuntimeException('Tahun, wilayah, material, dan persentase (0–100) wajib valid.');
    $sum=(float)q('SELECT COALESCE(SUM(persen),0) FROM waste_composition WHERE tahun=? AND wilayah=? AND material<>?',[$t,$wil,$mat])->fetchColumn();if($sum+$pc>100.01)throw new RuntimeException("Total persentase $wil $t akan menjadi ".nf($sum+$pc,1).'% (>100%).');
    q('INSERT INTO waste_composition(tahun,wilayah,material,persen,source) VALUES(?,?,?,?,?) ON DUPLICATE KEY UPDATE persen=VALUES(persen),source=VALUES(source)',[$t,$wil,$mat,$pc,inp('source',150)?:null]);audit('composition.save','composition',"$t/$wil",$mat.' '.$pc.'%');flash('success','Komposisi disimpan.');}
   elseif($act==='comp_del'){$id=(int)($_POST['id']??0);q('DELETE FROM waste_composition WHERE id=?',[$id]);audit('composition.delete','composition',$id);flash('success','Baris komposisi dihapus.');}
  }catch(RuntimeException $x){flash('danger',$x->getMessage());}catch(PDOException $x){flash('danger','Tabel belum tersedia. Jalankan php tools/migrate.php.');}
  redirect('/admin/fasilitas');}
 $fac=[];$comp=[];try{$fac=q('SELECT * FROM facilities ORDER BY kind,name')->fetchAll();$comp=q('SELECT * FROM waste_composition ORDER BY tahun DESC,wilayah,persen DESC')->fetchAll();}catch(Throwable $x){}
 if(isset($_GET['edit']))foreach($fac as $f)if($f['id']==(int)$_GET['edit'])$edit=$f;
 $e0=$edit??['id'=>0,'kind'=>'TPS3R','name'=>'','kabupaten'=>'','kecamatan'=>'','address'=>'','lat'=>'','lng'=>'','capacity_ton_day'=>'','operator'=>'','status'=>'Beroperasi','notes'=>'','source'=>''];
 page_start('Fasilitas & Komposisi',['active'=>'a-fas','page'=>'admin','h1'=>'Fasilitas pengolahan & komposisi sampah','sub'=>'Data ini dimasukkan manual dari sumber resmi (mis. DLH, SIPSN). EcoTrack tidak menampilkan angka yang tidak berasal dari data yang Anda isi.']);?>
 <div class="split s15"><section class="card-eco p-card"><div class="card-h"><h3>Fasilitas (TPA / TPST / TPS3R / RDF)</h3><span class="tag"><?=count($fac)?> unit</span></div>
  <div class="table-responsive"><table class="eco-table"><thead><tr><th>Fasilitas</th><th>Lokasi</th><th class="num">Kapasitas<small>ton/hari</small></th><th>Status</th><th></th></tr></thead><tbody>
  <?php if(!$fac):?><tr><td colspan="5"><div class="empty"><i class="bi bi-buildings"></i><span>Belum ada fasilitas. Tambahkan lewat formulir di samping.</span></div></td></tr><?php endif?>
  <?php foreach($fac as $f):?><tr><td><b><?=e($f['name'])?></b><div class="small text-muted"><?=e($f['kind'])?><?=$f['source']?' · sumber: '.e($f['source']):''?></div></td><td class="small"><?=e($f['kabupaten'])?><?=$f['lat']===null?'<div class="text-danger">tanpa koordinat</div>':''?></td><td class="num"><?=$f['capacity_ton_day']!==null?nf($f['capacity_ton_day'],1):'–'?></td><td><span class="badge <?=$f['status']==='Beroperasi'?'st-aktif':'st-ditugaskan'?>"><?=e($f['status'])?></span></td>
   <td class="tbl-act"><a class="btn btn-outline-success btn-sm" href="?edit=<?=$f['id']?>#form"><i class="bi bi-pencil"></i></a><form method="post"><?=csrf_field()?><input type="hidden" name="act" value="fac_del"><input type="hidden" name="id" value="<?=$f['id']?>"><button class="btn btn-outline-danger btn-sm" type="submit" data-confirm="Hapus fasilitas “<?=e($f['name'])?>”?" data-danger="1" data-ok="Hapus"><i class="bi bi-trash"></i></button></form></td></tr><?php endforeach?></tbody></table></div></section>
  <section class="card-eco p-card" id="form"><div class="card-h"><h3><?=$edit?'Edit fasilitas':'Tambah fasilitas'?></h3><?php if($edit):?><a href="/admin/fasilitas">Batal</a><?php endif?></div>
   <form method="post"><?=csrf_field()?><input type="hidden" name="act" value="fac_save"><input type="hidden" name="id" value="<?=(int)$e0['id']?>">
    <div class="form-grid"><div class="field"><label for="fk">Jenis</label><select id="fk" name="kind"><?php foreach(FAC_KIND as $k):?><option <?=$e0['kind']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select></div><div class="field"><label for="fs">Status</label><select id="fs" name="status"><?php foreach(FAC_STATUS as $k):?><option <?=$e0['status']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select></div></div>
    <div class="field"><label class="req" for="fn">Nama</label><input id="fn" name="name" required maxlength="140" value="<?=e($e0['name'])?>"></div>
    <div class="form-grid"><div class="field"><label for="fb">Kabupaten/Kota</label><select id="fb" name="kab"><option value="">—</option><?php foreach(KAB as $k):?><option <?=$e0['kabupaten']===$k?'selected':''?>><?=e($k)?></option><?php endforeach?></select></div><div class="field"><label for="fc">Kecamatan</label><input id="fc" name="kec" maxlength="60" value="<?=e($e0['kecamatan'])?>"></div></div>
    <div class="field"><label for="fa">Alamat</label><input id="fa" name="addr" maxlength="255" value="<?=e($e0['address'])?>"></div>
    <div class="form-grid"><div class="field"><label for="flat">Latitude</label><input id="flat" name="lat" inputmode="decimal" value="<?=e($e0['lat'])?>"></div><div class="field"><label for="flng">Longitude</label><input id="flng" name="lng" inputmode="decimal" value="<?=e($e0['lng'])?>"></div><div class="field"><label for="fcap">Kapasitas (ton/hari)</label><input id="fcap" name="cap" inputmode="decimal" value="<?=e($e0['capacity_ton_day'])?>"></div><div class="field"><label for="fo">Pengelola</label><input id="fo" name="op" maxlength="120" value="<?=e($e0['operator'])?>"></div></div>
    <div class="field"><label for="fsrc">Sumber data</label><input id="fsrc" name="source" maxlength="150" placeholder="mis. DLH Prov. Lampung 2025" value="<?=e($e0['source'])?>"></div><div class="field"><label for="fno">Catatan</label><textarea id="fno" name="notes" rows="2" maxlength="800"><?=e($e0['notes'])?></textarea></div>
    <button class="btn btn-eco btn-block" type="submit">Simpan fasilitas</button></form></section></div>
 <div class="split s15 mt-3"><section class="card-eco p-card"><div class="card-h"><h3>Komposisi sampah</h3><span class="tag"><?=count($comp)?> baris</span></div>
  <div class="table-responsive"><table class="eco-table"><thead><tr><th>Tahun</th><th>Wilayah</th><th>Material</th><th class="num">%</th><th>Sumber</th><th></th></tr></thead><tbody>
  <?php if(!$comp):?><tr><td colspan="6"><div class="empty"><i class="bi bi-pie-chart"></i><span>Belum ada data komposisi.</span></div></td></tr><?php endif?>
  <?php foreach($comp as $c):?><tr><td><?=$c['tahun']?></td><td><?=e($c['wilayah'])?></td><td><?=e($c['material'])?></td><td class="num"><?=nf($c['persen'],1)?></td><td class="small"><?=e($c['source'])?></td><td><form method="post"><?=csrf_field()?><input type="hidden" name="act" value="comp_del"><input type="hidden" name="id" value="<?=$c['id']?>"><button class="btn btn-ghost btn-sm" type="submit" aria-label="Hapus"><i class="bi bi-x-lg"></i></button></form></td></tr><?php endforeach?></tbody></table></div></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Tambah komposisi</h3></div><form method="post"><?=csrf_field()?><input type="hidden" name="act" value="comp_save">
   <div class="form-grid"><div class="field"><label for="ct">Tahun</label><input id="ct" name="tahun" type="number" min="2000" max="2100" required value="<?=date('Y')?>"></div><div class="field"><label for="cw">Wilayah</label><input id="cw" name="wilayah" required maxlength="80" value="Provinsi Lampung"></div></div>
   <div class="form-grid"><div class="field"><label for="cm">Material</label><input id="cm" name="material" list="matl" required maxlength="40"><datalist id="matl"><?php foreach(MATERIAL as $mm):?><option value="<?=e($mm)?>"><?php endforeach?></datalist></div><div class="field"><label for="cpc">Persentase (%)</label><input id="cpc" name="persen" inputmode="decimal" required></div></div>
   <div class="field"><label for="cs">Sumber data</label><input id="cs" name="source" maxlength="150" placeholder="mis. SIPSN 2025 / Jakstrada"></div><button class="btn btn-eco btn-block" type="submit">Simpan</button></form></section></div>
 <?php page_end();}
