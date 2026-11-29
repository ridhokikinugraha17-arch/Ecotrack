<?php
/* Manajemen SIPSN (admin): impor CSV/XLSX -> validasi -> PRATINJAU -> terapkan (versi) -> riwayat & rollback.
   Berkas diurai di browser menjadi baris JSON; server memvalidasi ULANG semuanya dan menyimpan hasil validasi di sesi
   sehingga yang diterapkan persis yang dipratinjau (klien tidak bisa mengubahnya setelah pratinjau). Semua-atau-tidak-sama-sekali. */
require_once __DIR__.'/../layout.php';

const SIPSN_MAX_ROWS=5000;

function norm_wilayah(string $s):?string{
 $s=trim(preg_replace('/\s+/',' ',$s));if($s==='')return null;
 foreach(WILAYAH as $n=>$k){if(mb_strtolower($n)===mb_strtolower($s))return $n;}
 foreach(['Kab. ','Kota ','Kabupaten ','Kab '] as $pre){foreach(WILAYAH as $n=>$k){if(mb_strtolower($n)===mb_strtolower($pre.preg_replace('/^(Kab\. |Kota )/','',$s)))return $n;}}
 $base=mb_strtolower(preg_replace('/^(kab\.?|kabupaten|kota)\s+/i','',$s));
 foreach(WILAYAH as $n=>$k)if(mb_strtolower(preg_replace('/^(Kab\. |Kota )/','',$n))===$base)return $n;
 return null;}
function to_num($v):?float{
 if(is_int($v)||is_float($v))return (float)$v;$s=trim(str_replace(["\xC2\xA0",' '],'',(string)$v));if($s==='')return null;
 if(preg_match('/^\d{1,3}(\.\d{3})+(,\d+)?$/',$s))return (float)str_replace(',','.',str_replace('.','',$s));
 if(preg_match('/^\d+,\d+$/',$s))return (float)str_replace(',','.',$s);
 if(preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/',$s))return (float)str_replace(',','',$s);
 if(preg_match('/^\d+(\.\d+)?$/',$s))return (float)$s;return null;}

/* Validasi seluruh baris. Mengembalikan [barisValid, daftarRingkasPerBaris, ringkasan] */
function sipsn_validate(array $in):array{
 $seen=[];$out=[];$det=[];$err=0;$warn=0;
 $db=[];foreach(q('SELECT tahun,periode,nama_kabkota,jml_timbulan_harian h,jml_timbulan_tahun t FROM waste_generation_sipsn')->fetchAll() as $r)$db[$r['tahun'].'|'.$r['periode'].'|'.$r['nama_kabkota']]=[(float)$r['h'],(float)$r['t']];
 $new=$upd=$same=0;
 foreach($in as $i=>$r){$line=$i+2;$m=[];$w=[];$r=is_array($r)?$r:[];
  $tahun=isset($r['tahun'])&&preg_match('/^\d{4}$/',trim((string)$r['tahun']))?(int)$r['tahun']:null;if($tahun===null||$tahun<2000||$tahun>2100)$m[]='tahun harus 4 digit (2000–2100)';
  $per=clean($r['periode']??'',10);if($per==='')$m[]='periode kosong';
  $prov=clean($r['provinsi']??'',60);if($prov===''||mb_stripos($prov,'lampung')===false)$m[]='provinsi harus Lampung';
  $kab=norm_wilayah((string)($r['kabkota']??''));if($kab===null)$m[]='kabupaten/kota “'.mb_substr(clean($r['kabkota']??'',60),0,40).'” tidak dikenal (harus salah satu dari 15 kab/kota Lampung)';
  $h=to_num($r['harian']??null);$t=to_num($r['tahunan']??null);
  if($h===null||$h<0||$h>1000000)$m[]='timbulan harian tidak valid';if($t===null||$t<0||$t>400000000)$m[]='timbulan tahunan tidak valid';
  if(!$m){$key="$tahun|$per|$kab";if(isset($seen[$key]))$m[]="duplikat dalam berkas (sama dengan baris {$seen[$key]})";else $seen[$key]=$line;}
  if(!$m&&$h>0&&$t>0&&abs($h*365-$t)/$t>0.05)$w[]='harian×365 berbeda >5% dari tahunan (periksa satuan)';
  $st='error';
  if(!$m){$key="$tahun|$per|$kab";if(!isset($db[$key])){$st='baru';$new++;}elseif(abs($db[$key][0]-$h)<0.00005&&abs($db[$key][1]-$t)<0.00005){$st='sama';$same++;}else{$st='ubah';$upd++;}
   $out[]=['tahun'=>$tahun,'periode'=>$per,'prov'=>'Lampung','kab'=>$kab,'h'=>$h,'t'=>$t,'st'=>$st,'old'=>$db[$key]??null];}
  if($m)$err++;if($w)$warn++;
  $det[]=['line'=>$line,'tahun'=>$tahun,'kab'=>$kab?:clean($r['kabkota']??'',40),'h'=>$h,'t'=>$t,'st'=>$m?'error':$st,'msg'=>implode('; ',array_merge($m,$w)),'warn'=>(bool)$w];
 }
 return [$out,$det,['total'=>count($in),'baru'=>$new,'ubah'=>$upd,'sama'=>$same,'error'=>$err,'warn'=>$warn]];}

function sipsn_commit(array $rows,string $source,array $user):array{
 $checksum=hash('sha256',json_encode($rows));
 return tx(function()use($rows,$source,$user,$checksum){
  $ver=(int)q('SELECT COALESCE(MAX(version),0)+1 FROM sipsn_imports')->fetchColumn();
  q("INSERT INTO sipsn_imports(source,rows_read,rows_saved,rows_rejected,user_id,version,rows_new,rows_updated,rows_unchanged,checksum,status) VALUES(?,?,?,?,?,?,?,?,?,?,'applied')",[mb_substr($source,0,150),count($rows),0,0,$user['id'],$ver,0,0,0,$checksum]);$iid=(int)db()->lastInsertId();
  $n=$u=$s=0;
  foreach($rows as $r){
   if($r['st']==='sama'){$s++;continue;}
   if($r['st']==='baru'){q('INSERT INTO waste_generation_sipsn(tahun,periode,nama_provinsi,nama_kabkota,jml_timbulan_harian,jml_timbulan_tahun,source_import_id) VALUES(?,?,?,?,?,?,?)',[$r['tahun'],$r['periode'],$r['prov'],$r['kab'],$r['h'],$r['t'],$iid]);
    q("INSERT INTO sipsn_changes(import_id,tahun,periode,nama_kabkota,action,new_harian,new_tahunan) VALUES(?,?,?,?,'insert',?,?)",[$iid,$r['tahun'],$r['periode'],$r['kab'],$r['h'],$r['t']]);$n++;}
   else{$old=q('SELECT jml_timbulan_harian h,jml_timbulan_tahun t,nama_provinsi p FROM waste_generation_sipsn WHERE tahun=? AND periode=? AND nama_kabkota=?',[$r['tahun'],$r['periode'],$r['kab']])->fetch();
    q('UPDATE waste_generation_sipsn SET jml_timbulan_harian=?,jml_timbulan_tahun=?,nama_provinsi=?,source_import_id=? WHERE tahun=? AND periode=? AND nama_kabkota=?',[$r['h'],$r['t'],$r['prov'],$iid,$r['tahun'],$r['periode'],$r['kab']]);
    q("INSERT INTO sipsn_changes(import_id,tahun,periode,nama_kabkota,action,old_harian,old_tahunan,old_provinsi,new_harian,new_tahunan) VALUES(?,?,?,?,'update',?,?,?,?,?)",[$iid,$r['tahun'],$r['periode'],$r['kab'],$old['h'],$old['t'],$old['p'],$r['h'],$r['t']]);$u++;}}
  q('UPDATE sipsn_imports SET rows_saved=?,rows_new=?,rows_updated=?,rows_unchanged=? WHERE id=?',[$n+$u,$n,$u,$s,$iid]);
  return ['id'=>$iid,'version'=>$ver,'new'=>$n,'upd'=>$u,'same'=>$s];});}

function sipsn_rollback(int $iid):array{
 $last=q("SELECT id,version,status FROM sipsn_imports WHERE COALESCE(status,'applied')='applied' ORDER BY id DESC LIMIT 1")->fetch();
 if(!$last||(int)$last['id']!==$iid)throw new RuntimeException('Hanya impor terakhir yang masih berlaku yang dapat dibatalkan (agar riwayat tetap konsisten).');
 return tx(function()use($iid){$del=$res=0;
  foreach(q('SELECT * FROM sipsn_changes WHERE import_id=?',[$iid])->fetchAll() as $c){
   if($c['action']==='insert'){q('DELETE FROM waste_generation_sipsn WHERE tahun=? AND periode=? AND nama_kabkota=?',[$c['tahun'],$c['periode'],$c['nama_kabkota']]);$del++;}
   else{q('UPDATE waste_generation_sipsn SET jml_timbulan_harian=?,jml_timbulan_tahun=?,nama_provinsi=COALESCE(?,nama_provinsi) WHERE tahun=? AND periode=? AND nama_kabkota=?',[$c['old_harian'],$c['old_tahunan'],$c['old_provinsi'],$c['tahun'],$c['periode'],$c['nama_kabkota']]);$res++;}}
  q("UPDATE sipsn_imports SET status='rolled_back' WHERE id=?",[$iid]);return ['dihapus'=>$del,'dipulihkan'=>$res];});}

function h_admin_sipsn(){
 $u=need(['admin']);boot_session();
 /* --- API JSON (fetch dari browser) --- */
 if(is_post()&&wants_json()){chk();$b=json_decode(file_get_contents('php://input'),true);if(!is_array($b))json_out(['ok'=>false,'error'=>'Permintaan tidak valid.'],400);$act=$b['act']??'';
  if($act==='preview'){$rows=$b['rows']??null;if(!is_array($rows)||!$rows)json_out(['ok'=>false,'error'=>'Berkas tidak berisi baris data.'],422);if(count($rows)>SIPSN_MAX_ROWS)json_out(['ok'=>false,'error'=>'Maksimal '.SIPSN_MAX_ROWS.' baris per impor.'],422);
   [$ok,$det,$sum]=sipsn_validate($rows);$tok=bin2hex(random_bytes(12));
   $_SESSION['sipsn_prev']=['tok'=>$tok,'rows'=>$sum['error']?[]:$ok,'src'=>clean($b['source']??'berkas',150),'sum'=>$sum,'at'=>time()];
   audit('sipsn.preview','sipsn','',clean($b['source']??'',100).' — '.json_encode($sum));
   json_out(['ok'=>true,'token'=>$tok,'summary'=>$sum,'rows'=>array_slice($det,0,300),'truncated'=>count($det)>300,'can_commit'=>$sum['error']===0&&($sum['baru']+$sum['ubah'])>0]);}
  if($act==='commit'){$p=$_SESSION['sipsn_prev']??null;if(!$p||!hash_equals($p['tok'],(string)($b['token']??''))||time()-$p['at']>1800)json_out(['ok'=>false,'error'=>'Pratinjau kedaluwarsa. Unggah ulang berkas.'],409);
   if(!$p['rows'])json_out(['ok'=>false,'error'=>'Tidak ada baris valid untuk diterapkan.'],422);
   try{$r=sipsn_commit($p['rows'],$p['src'],$u);}catch(Throwable $x){error_log('[sipsn] '.$x->getMessage());json_out(['ok'=>false,'error'=>'Gagal menyimpan: '.(str_contains($x->getMessage(),'Unknown column')?'jalankan migrasi database (php tools/migrate.php).':'kesalahan database.')],500);}
   unset($_SESSION['sipsn_prev']);audit('sipsn.import','sipsn',$r['id'],"v{$r['version']} {$p['src']}: +{$r['new']} baru, {$r['upd']} diubah, {$r['same']} sama");
   json_out(['ok'=>true,'result'=>$r]);}
  if($act==='rollback'){try{$r=sipsn_rollback((int)($b['id']??0));audit('sipsn.rollback','sipsn',(int)$b['id'],json_encode($r));json_out(['ok'=>true,'result'=>$r]);}catch(RuntimeException $x){json_out(['ok'=>false,'error'=>$x->getMessage()],409);}}
  json_out(['ok'=>false,'error'=>'Aksi tidak dikenal.'],400);}
 if(isset($_GET['changes'])){$iid=(int)$_GET['changes'];$c=q('SELECT tahun,periode,nama_kabkota,action,old_harian,old_tahunan,new_harian,new_tahunan FROM sipsn_changes WHERE import_id=? ORDER BY tahun,nama_kabkota LIMIT 500',[$iid])->fetchAll();json_out(['ok'=>true,'data'=>$c]);}
 /* --- halaman --- */
 $hist=[];try{$hist=q("SELECT i.id,i.version,i.source,i.imported_at,i.rows_read,i.rows_new,i.rows_updated,i.rows_unchanged,COALESCE(i.status,'applied') status,u.name uname FROM sipsn_imports i LEFT JOIN users u ON u.id=i.user_id ORDER BY i.id DESC LIMIT 30")->fetchAll();}catch(Throwable $x){}
 $latestId=null;foreach($hist as $h)if($h['status']==='applied'){$latestId=(int)$h['id'];break;}
 $cov=coverage_info_admin();
 page_start('Manajemen SIPSN',['active'=>'a-sipsn','page'=>'sipsn-admin','js'=>['sipsn-admin.js'],'h1'=>'Manajemen data SIPSN','sub'=>'Impor data timbulan sampah dari CSV atau Excel, periksa hasil validasi sebelum disimpan, dan telusuri setiap perubahan.']);
 if(schema_version()<SCHEMA_REQUIRED)echo '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><div><b>Migrasi database belum lengkap.</b> Jalankan <code>php tools/migrate.php</code> sebelum mengimpor agar versi & riwayat tercatat.</div></div>';?>
 <div class="kpi-row k4"><div class="kpi"><div class="l">Baris di database</div><div class="v"><?=nf($cov['rows'])?></div><div class="s"><?=count($cov['years'])?> tahun</div></div><div class="kpi"><div class="l">Tahun tersedia</div><div class="v" style="font-size:1.2rem"><?=e($cov['years']?min($cov['years']).'–'.max($cov['years']):'—')?></div><div class="s"><?=$cov['years']?implode(', ',$cov['years']):'belum ada data'?></div></div><div class="kpi"><div class="l">Cakupan kab/kota</div><div class="v"><?=$cov['min']?>–<?=$cov['max']?></div><div class="s">dari <?=count(WILAYAH)?> per tahun</div></div><div class="kpi"><div class="l">Versi impor terakhir</div><div class="v"><?=$latestId?'v'.e($hist[array_search($latestId,array_column($hist,'id'))]['version']):'—'?></div><div class="s"><?=count($hist)?> impor tercatat</div></div></div>
 <div class="split s16"><div class="grid">
  <section class="card-eco p-card"><div class="stepper" id="stepper"><span class="on" data-s="1">1 · Unggah</span><span data-s="2">2 · Pratinjau</span><span data-s="3">3 · Selesai</span></div>
   <div id="stepUpload"><label class="dropzone" id="dz" for="file"><i class="bi bi-file-earmark-spreadsheet"></i><b>Tarik berkas CSV / XLSX ke sini, atau klik untuk memilih</b><small>Kolom: tahun, periode, nama_provinsi, nama_kabkota, jml_timbulan_harian, jml_timbulan_tahun · maks <?=nf(SIPSN_MAX_ROWS)?> baris</small><input id="file" type="file" accept=".csv,.xlsx,.xls,text/csv"></label>
    <p class="help mt-2"><a href="/assets/data/contoh_sipsn.csv" download><i class="bi bi-download"></i> Unduh contoh format CSV</a> · Nama kabupaten/kota harus salah satu dari 15 wilayah Lampung. Seluruh berkas divalidasi; bila ada baris salah, <b>tidak ada yang disimpan</b>.</p></div>
   <div id="stepPreview" hidden><div id="sumBox" class="kpi-row k5"></div><div id="errBox"></div><div class="table-responsive" style="max-height:340px"><table class="eco-table"><thead><tr><th>Baris</th><th>Tahun</th><th>Kab/Kota</th><th class="num">Harian</th><th class="num">Tahunan</th><th>Status</th><th>Keterangan</th></tr></thead><tbody id="prevBody"></tbody></table></div>
    <div class="d-flex gap-2 mt-3 flex-wrap"><button class="btn btn-eco" id="btnCommit" type="button" disabled><i class="bi bi-check2-circle"></i> Terapkan impor</button><button class="btn btn-outline-secondary" id="btnCancel" type="button">Batal</button></div></div>
   <div id="stepDone" hidden></div></section>
  <section class="card-eco p-card"><div class="card-h"><h3>Riwayat impor &amp; versi</h3><a href="/admin/audit?aksi=sipsn">Audit trail</a></div>
   <div class="table-responsive"><table class="eco-table"><thead><tr><th>Versi</th><th>Berkas</th><th>Waktu · oleh</th><th class="num">Baru</th><th class="num">Diubah</th><th class="num">Sama</th><th>Status</th><th></th></tr></thead><tbody>
   <?php if(!$hist):?><tr><td colspan="8"><div class="empty"><i class="bi bi-clock-history"></i><span>Belum ada riwayat impor.</span></div></td></tr><?php endif?>
   <?php foreach($hist as $h):?><tr><td><b><?=$h['version']?'v'.e($h['version']):'—'?></b></td><td class="small"><?=e($h['source'])?></td><td class="small text-muted"><?=e(dt($h['imported_at']))?><br><?=e($h['uname']?:'—')?></td><td class="num"><?=nf($h['rows_new']??0)?></td><td class="num"><?=nf($h['rows_updated']??0)?></td><td class="num"><?=nf($h['rows_unchanged']??0)?></td><td><span class="badge <?=$h['status']==='applied'?'st-aktif':'st-nonaktif'?>"><?=$h['status']==='applied'?'Berlaku':'Dibatalkan'?></span></td>
    <td class="tbl-act"><button class="btn btn-outline-success btn-sm" type="button" data-changes="<?=$h['id']?>" data-ver="<?=e($h['version'])?>">Perubahan</button><?php if((int)$h['id']===$latestId):?><button class="btn btn-outline-danger btn-sm" type="button" data-rollback="<?=$h['id']?>" data-ver="<?=e($h['version'])?>">Batalkan</button><?php endif?></td></tr><?php endforeach?></tbody></table></div><p class="note">Hanya impor terakhir yang masih berlaku yang dapat dibatalkan; nilai lama dipulihkan dan baris yang ditambahkan dihapus.</p></section></div>
  <div class="grid"><section class="card-eco p-card"><div class="card-h"><h3>Ekspor data</h3></div><div class="grid" style="gap:.5rem"><a class="btn btn-outline-success btn-block" href="/sipsn?format=csv"><i class="bi bi-filetype-csv"></i> Ekspor seluruh dataset (CSV)</a><a class="btn btn-outline-success btn-block" href="/sipsn?format=json"><i class="bi bi-filetype-json"></i> Ekspor JSON</a><a class="btn btn-outline-success btn-block" href="/sipsn"><i class="bi bi-table"></i> Tabel &amp; ekspor Excel/PDF</a></div></section>
   <section class="card-eco p-card"><div class="card-h"><h3>Sinkronisasi otomatis</h3><span class="tag" style="background:var(--warn-bg);color:var(--warn-ink)">belum aktif</span></div><p class="small text-muted mb-2">SIPSN KLHK tidak menyediakan API publik resmi yang terdokumentasi, dan sinkronisasi memerlukan kredensial instansi. Karena itu tombol “Sinkronisasi” <b>tidak ditampilkan sebagai fitur palsu</b>.</p><p class="small text-muted mb-0">Arsitektur siap: pipeline <i>validasi → pratinjau → terapkan → versi</i> di halaman ini dapat dipanggil oleh adapter sinkronisasi bila endpoint resmi dan kredensial sudah tersedia.</p></section></div></div>
 <?php page_end();}

function coverage_info_admin():array{try{$r=q('SELECT tahun,COUNT(*) n FROM waste_generation_sipsn GROUP BY tahun ORDER BY tahun')->fetchAll();}catch(Throwable $x){return ['years'=>[],'min'=>0,'max'=>0,'rows'=>0];}$n=array_map('intval',array_column($r,'n'));return ['years'=>array_map('intval',array_column($r,'tahun')),'min'=>$n?min($n):0,'max'=>$n?max($n):0,'rows'=>array_sum($n)];}
