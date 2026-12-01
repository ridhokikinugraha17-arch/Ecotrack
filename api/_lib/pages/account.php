<?php
/* Komponen halaman /akun untuk ketiga peran (masyarakat, petugas, admin).
   Semua data berasal dari database; tidak ada angka/teks fiktif. Pemrosesan POST tetap di h_account() (auth.php).
   Kartu-kartu di sini dipakai bersama agar tampilan dan perilakunya identik antar peran. */
require_once __DIR__.'/petugas.php'; /* TASK_SQL: satu-satunya sumber aturan "petugas hanya melihat tugasnya sendiri" */

/* Label ramah untuk kode aksi audit_log */
function audit_label(string $a):array{
 static $m=[
  'auth.login'=>['Masuk ke sistem','bi-box-arrow-in-right'],'auth.logout'=>['Keluar dari sistem','bi-box-arrow-left'],'auth.register'=>['Pendaftaran akun','bi-person-plus'],
  'auth.reset_done'=>['Kata sandi diatur ulang','bi-key'],'account.profile'=>['Memperbarui profil','bi-person-lines-fill'],'account.password'=>['Mengubah kata sandi','bi-key-fill'],
  'report.create'=>['Membuat laporan','bi-megaphone'],'report.status'=>['Memperbarui status laporan','bi-arrow-repeat'],'report.assign'=>['Menugaskan petugas','bi-person-check'],
  'report.note'=>['Menambah catatan progres','bi-chat-left-text'],'report.photos'=>['Mengunggah foto lapangan','bi-camera'],'report.delete'=>['Menghapus laporan','bi-trash'],
  'bank.create'=>['Menambah bank sampah','bi-shop'],'bank.update'=>['Mengubah bank sampah','bi-pencil-square'],'bank.delete'=>['Menghapus bank sampah','bi-trash'],
  'facility.create'=>['Menambah fasilitas','bi-buildings'],'composition.save'=>['Menyimpan komposisi sampah','bi-pie-chart'],
  'sipsn.preview'=>['Pratinjau impor SIPSN','bi-eye'],'sipsn.import'=>['Impor data SIPSN','bi-database-down'],'sipsn.rollback'=>['Rollback data SIPSN','bi-arrow-counterclockwise'],
  'user.create'=>['Membuat pengguna','bi-person-plus-fill'],'user.update'=>['Mengubah pengguna','bi-person-gear'],'user.reset_link'=>['Membuat tautan reset sandi','bi-link-45deg'],
  'export.audit'=>['Ekspor audit log','bi-download'],'export.reports'=>['Ekspor laporan','bi-download']];
 return $m[$a]??[$a,'bi-activity'];}
function audit_module(string $e):string{return ['report'=>'Laporan','bank'=>'Bank Sampah','user'=>'Pengguna','sipsn'=>'Data SIPSN','facility'=>'Fasilitas','composition'=>'Komposisi','audit'=>'Audit Log'][$e]??($e!==''?ucfirst($e):'Sistem');}
function ua_label():string{
 $ua=$_SERVER['HTTP_USER_AGENT']??'';if($ua==='')return 'Perangkat tidak diketahui';
 $b=preg_match('~Edg/~',$ua)?'Edge':(preg_match('~OPR/|Opera~',$ua)?'Opera':(preg_match('~Firefox/~',$ua)?'Firefox':(preg_match('~Chrome/|CriOS/~',$ua)?'Chrome':(preg_match('~Safari/~',$ua)?'Safari':'Peramban'))));
 $o=preg_match('~Windows~',$ua)?'Windows':(preg_match('~Android~',$ua)?'Android':(preg_match('~iPhone|iPad|iOS~',$ua)?'iOS':(preg_match('~Mac OS X|Macintosh~',$ua)?'macOS':(preg_match('~Linux~',$ua)?'Linux':''))));
 return $b.($o?' di '.$o:'');}
function safe_link(?string $l):string{return ($l&&$l[0]==='/'&&!str_starts_with($l,'//'))?$l:'';}

/* ---- Data ---- */
function acc_me(int $id):array{return q('SELECT id,name,email,phone,role,created_at,last_login_at,is_active FROM users WHERE id=?',[$id])->fetch()?:[];}
function acc_report_stats(int $uid):array{
 $r=['total'=>0,'wait'=>0,'proc'=>0,'done'=>0];
 foreach(q('SELECT status,COUNT(*) n FROM reports WHERE user_id=? GROUP BY status',[$uid])->fetchAll() as $x){$n=(int)$x['n'];$r['total']+=$n;
  if($x['status']==='Menunggu')$r['wait']+=$n;elseif(in_array($x['status'],['Diverifikasi','Ditugaskan','Dalam Proses'],true))$r['proc']+=$n;elseif($x['status']==='Selesai')$r['done']+=$n;}
 return $r;}

/* ---- Kartu bersama ---- */
function kpi(string $label,$val,string $sub,string $tone=''):string{return '<div class="kpi'.($tone?' t-'.$tone:'').'"><div class="l">'.e($label).'</div><div class="v">'.e((string)$val).'</div><div class="s">'.e($sub).'</div></div>';}

/* Kartu ringkasan profil (avatar, identitas, atribut) */
function acc_hero(array $me,string $tagsHtml,array $kv,string $actHtml=''):void{?>
 <section class="card-eco acc-hero" aria-label="Ringkasan profil">
  <?=avatar_html($me['name'],'xl')?>
  <div><h2 class="ah-name"><?=e($me['name'])?></h2><p class="ah-sub"><?=e($me['email'])?></p><?php if($tagsHtml):?><div class="ah-tags"><?=$tagsHtml?></div><?php endif?></div>
  <?php if($actHtml):?><div class="ah-act"><?=$actHtml?></div><?php endif?>
  <dl class="kv"><?php foreach($kv as [$k,$v,$nd]):?><div><dt><?=e($k)?></dt><dd<?=$nd?' class="nd"':''?>><?=e($v)?></dd></div><?php endforeach?></dl>
 </section>
<?php }

/* Formulir profil — menyimpan lewat act=profile (validasi & CSRF di h_account) */
function acc_profile_form(array $me,array $errs,array $old,?array $extraRO=null):void{
 $nm=$old['name']??$me['name'];$ph=$old['phone']??($me['phone']??'');?>
 <section class="card-eco p-card" id="profil"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-person-vcard"></i></span>Data profil</h3><?=role_pill($me['role'])?></div>
  <form class="acc-form" method="post" novalidate><?=csrf_field()?><input type="hidden" name="act" value="profile">
   <div class="field"><label for="name">Nama lengkap</label><input id="name" name="name" required minlength="3" maxlength="100" autocomplete="name" value="<?=e($nm)?>"<?=isset($errs['name'])?' aria-invalid="true"':''?>><?=field_err($errs,'name')?></div>
   <div class="field"><label for="email">Email</label><input id="email" type="email" value="<?=e($me['email'])?>" readonly aria-describedby="emailHelp"><div class="lock" id="emailHelp"><i class="bi bi-lock-fill"></i> Email dipakai untuk masuk dan belum dapat diubah sendiri.</div></div>
   <div class="field"><label for="phone">Nomor telepon</label><input id="phone" name="phone" type="tel" inputmode="tel" maxlength="20" autocomplete="tel" placeholder="Contoh: 081234567890" value="<?=e($ph)?>"<?=isset($errs['phone'])?' aria-invalid="true"':''?>><?=field_err($errs,'phone')?></div>
   <?php if($extraRO):foreach($extraRO as [$lb,$vl,$hp]):?><div class="field"><label><?=e($lb)?></label><input value="<?=e($vl)?>" readonly><div class="lock"><i class="bi bi-lock-fill"></i> <?=e($hp)?></div></div><?php endforeach;endif?>
   <div class="actions"><button class="btn btn-eco" type="submit"><i class="bi bi-check2-circle"></i> Simpan perubahan</button></div>
  </form></section>
<?php }

/* Formulir kata sandi — act=password; pemeriksaan sandi lama, kekuatan, dan konfirmasi dilakukan server */
function acc_password_form(array $errs):void{?>
 <section class="card-eco p-card" id="keamanan"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-shield-lock"></i></span>Keamanan akun</h3></div>
  <form class="acc-form" method="post"><?=csrf_field()?><input type="hidden" name="act" value="password">
   <?php pw_field('cur','Kata sandi saat ini');echo field_err($errs,'cur');pw_field('password','Kata sandi baru','new-password',true);echo field_err($errs,'password');pw_field('password2','Konfirmasi kata sandi baru','new-password');echo field_err($errs,'password2')?>
   <div class="actions"><button class="btn btn-eco" type="submit"><i class="bi bi-key-fill"></i> Ubah kata sandi</button></div>
  </form></section>
<?php }

/* Sesi saat ini + riwayat masuk (dari audit_log: waktu & IP yang benar-benar tercatat) */
function acc_sessions(array $me):void{
 $h=q("SELECT created_at,ip FROM audit_log WHERE action='auth.login' AND entity='user' AND entity_id=? ORDER BY id DESC LIMIT 5",[(string)$me['id']])->fetchAll();?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-laptop"></i></span>Sesi &amp; riwayat masuk</h3></div>
  <div class="sess"><span class="si"><i class="bi bi-display"></i></span><div><b><?=e(ua_label())?></b><small>IP <?=e(client_ip())?><?=$me['last_login_at']?' · masuk '.e(dt($me['last_login_at'])):''?></small></div><span class="badge st-aktif">Sesi ini</span></div>
  <?php if(!$h):?><div class="empty"><i class="bi bi-clock-history"></i><span>Belum ada riwayat masuk tercatat.</span></div>
  <?php else:?><ul class="act-list"><?php foreach($h as $x):?><li><span class="ai"><i class="bi bi-box-arrow-in-right"></i></span><div><div class="at">Berhasil masuk</div><div class="ad">IP <?=e($x['ip'])?></div></div><time><?=e(dt($x['created_at']))?></time></li><?php endforeach?></ul><?php endif?>
  <div class="actions mt-2"><a class="btn btn-outline-success btn-sm" href="/logout" data-logout><i class="bi bi-box-arrow-right"></i> Keluar dari sesi ini</a></div>
 </section>
<?php }

/* Aktivitas akun sendiri dari audit_log (selain masuk/keluar) */
function acc_activity(int $uid,string $title,int $limit=8,bool $all=false):void{
 $rows=q("SELECT created_at,action,entity,entity_id,detail FROM audit_log WHERE user_id=? AND action NOT IN ('auth.login','auth.logout') ORDER BY id DESC LIMIT ".(int)$limit,[$uid])->fetchAll();?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-activity"></i></span><?=e($title)?></h3><?php if($all):?><a href="/admin/audit">Lihat semua aktivitas</a><?php endif?></div>
  <?php if(!$rows):?><div class="empty"><i class="bi bi-journal-text"></i><span>Belum ada aktivitas tercatat.</span></div>
  <?php else:?><ul class="act-list"><?php foreach($rows as $x):[$lb,$ic]=audit_label($x['action']);?>
   <li><span class="ai"><i class="bi <?=e($ic)?>"></i></span><div><div class="at"><?=e($lb)?></div><div class="ad"><?=e(audit_module((string)$x['entity']))?><?php $dd=trim(preg_replace('/\s*[—-]\s*\{.*$/us','',(string)$x['detail']));?><?=$dd!==''?' · '.e(mb_strimwidth($dd,0,110,'…')):''?></div></div><time><?=e(dt($x['created_at']))?></time></li><?php endforeach?></ul><?php endif?>
 </section>
<?php }

/* Notifikasi terbaru (tabel notifications milik pengguna) */
function acc_notifs(int $uid):void{
 $rows=q('SELECT message,link,is_read,created_at FROM notifications WHERE user_id=? ORDER BY id DESC LIMIT 6',[$uid])->fetchAll();?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-bell"></i></span>Notifikasi terbaru</h3></div>
  <?php if(!$rows):?><div class="empty"><i class="bi bi-bell-slash"></i><span>Belum ada notifikasi. Pembaruan status laporan Anda akan muncul di sini.</span></div>
  <?php else:?><ul class="act-list"><?php foreach($rows as $x):$l=safe_link($x['link']);?>
   <li><span class="ai"><i class="bi <?=$x['is_read']?'bi-bell':'bi-bell-fill'?>"></i></span><div><div class="at"><?=$l?'<a href="'.e($l).'">'.e($x['message']).'</a>':e($x['message'])?></div></div><time><?=e(ago($x['created_at']))?></time></li><?php endforeach?></ul><?php endif?>
 </section>
<?php }

/* ---- Masyarakat: laporan saya ---- */
function acc_reports(int $uid):void{
 $mine=q('SELECT r.ticket,r.title,r.status,r.created_at,l.kabupaten FROM reports r LEFT JOIN locations l ON l.id=r.location_id WHERE r.user_id=? ORDER BY r.id DESC LIMIT 10',[$uid])->fetchAll();?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-clipboard2-data"></i></span>Laporan saya</h3><a href="/lapor">+ Buat laporan baru</a></div>
  <?php if(!$mine):?><div class="empty"><i class="bi bi-inbox"></i><b>Belum ada laporan</b><span>Temukan timbunan sampah liar atau masalah lingkungan? Laporkan dan pantau penanganannya di sini.</span><a class="btn btn-eco btn-sm" href="/lapor">Buat laporan pertama</a></div>
  <?php else:?><div class="table-responsive"><table class="eco-table"><thead><tr><th>Tiket</th><th>Judul</th><th>Wilayah</th><th>Dikirim</th><th>Status</th><th aria-label="Aksi"></th></tr></thead><tbody>
   <?php foreach($mine as $r):?><tr><td class="nw"><span class="mono fw-bold"><?=e($r['ticket'])?></span></td><td><?=e($r['title'])?></td><td><?=e($r['kabupaten'])?></td><td class="text-muted nw"><?=e(dt($r['created_at'],false))?></td><td class="nw"><?=badge($r['status'])?></td><td class="nw"><a class="btn btn-outline-success btn-sm" href="/cek?tiket=<?=e(rawurlencode($r['ticket']))?>" title="Lihat detail laporan <?=e($r['ticket'])?>"><i class="bi bi-eye"></i> Detail</a></td></tr><?php endforeach?></tbody></table></div><?php endif?>
 </section>
<?php }

/* ---- Admin: modul yang dapat diakses (diambil dari menu admin yang nyata & dijaga need(['admin']) di tiap rute) ---- */
function acc_admin_perms():void{
 $desc=['a-home'=>'Ringkasan statistik sistem dan antrean kerja.','a-lap'=>'Verifikasi, penugasan petugas, dan pembaruan status laporan.','a-bank'=>'Tambah, ubah, dan hapus direktori bank sampah.','a-fas'=>'Kelola fasilitas pengelolaan dan komposisi sampah.','a-sipsn'=>'Pratinjau, impor, dan rollback dataset SIPSN.','a-user'=>'Kelola akun, peran, dan tautan reset kata sandi.','a-audit'=>'Jejak aktivitas sistem dan ekspor CSV.'];
 $items=[];foreach(nav_groups(['role'=>'admin']) as [$gl,$its])if($gl==='Administrasi')$items=$its;?>
 <section class="card-eco p-card" id="otorisasi"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-shield-check"></i></span>Hak akses &amp; otorisasi</h3><span class="pill"><i class="bi bi-info-circle"></i> Hanya informasi</span></div>
  <p class="text-muted" style="font-size:.84rem;margin:-.2rem 0 1rem">Modul berikut dapat diakses oleh peran Administrator. Hak akses ditentukan di server dan tidak dapat diubah dari halaman ini.</p>
  <div class="perm-grid"><?php foreach($items as [$k,$h,$l,$ic]):?><a class="perm" href="<?=e($h)?>"><span class="pi"><i class="bi <?=e($ic)?>"></i></span><span><b><?=e($l)?></b><small><?=e($desc[$k]??'')?></small></span></a><?php endforeach?></div></section>
<?php }

/* ---- Admin: status integrasi SIPSN (riwayat impor di database; tanpa kredensial) ---- */
function acc_admin_sipsn():void{
 $i=q('SELECT source,version,status,rows_read,rows_saved,rows_rejected,imported_at FROM sipsn_imports ORDER BY id DESC LIMIT 1')->fetch();?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-database-check"></i></span>Integrasi data SIPSN</h3><a href="/admin/sipsn">Kelola impor</a></div>
  <?php if(!$i):?><div class="empty"><i class="bi bi-database"></i><span>Belum ada riwayat impor SIPSN.</span></div>
  <?php else:?><dl class="kv" style="margin:0;border:0;padding:0"><div><dt>Impor terakhir</dt><dd><?=e(dt($i['imported_at']))?></dd></div><div><dt>Status</dt><dd><?=e(ucfirst(str_replace('_',' ',(string)$i['status'])))?></dd></div><div><dt>Versi dataset</dt><dd><?=e((string)($i['version']??'—'))?></dd></div><div><dt>Baris dibaca / disimpan</dt><dd><?=e(number_format((int)$i['rows_read'],0,',','.'))?> / <?=e(number_format((int)$i['rows_saved'],0,',','.'))?></dd></div><div><dt>Baris ditolak</dt><dd><?=e(number_format((int)$i['rows_rejected'],0,',','.'))?></dd></div><div><dt>Sumber</dt><dd class="nd"><?=e((string)($i['source']??'—'))?></dd></div></dl><?php endif?>
 </section>
<?php }

/* ---- Petugas: penugasan terbaru milik petugas yang login saja (TASK_SQL memfilter o.user_id) ---- */
function acc_tasks(array $tasks):void{?>
 <section class="card-eco p-card"><div class="card-h"><h3><span class="ch-ico"><i class="bi bi-clipboard2-check"></i></span>Penugasan terbaru</h3><a href="/petugas">Buka semua tugas</a></div>
  <?php if(!$tasks):?><div class="empty"><i class="bi bi-clipboard2-check"></i><b>Belum ada penugasan</b><span>Tugas baru dari administrator akan muncul di sini dan di notifikasi.</span></div>
  <?php else:?><div class="table-responsive"><table class="eco-table"><thead><tr><th>Tiket</th><th>Laporan</th><th>Lokasi</th><th>Ditugaskan</th><th>Status</th><th aria-label="Aksi"></th></tr></thead><tbody>
   <?php foreach($tasks as $r):?><tr><td class="nw"><span class="mono fw-bold"><?=e($r['ticket'])?></span></td><td><?=e($r['title'])?></td><td><?=e(trim(($r['kecamatan']?$r['kecamatan'].', ':'').$r['kabupaten']))?></td><td class="text-muted nw"><?=e(dt($r['assigned_at'],false))?></td><td class="nw"><?=badge($r['status'])?></td><td class="nw"><a class="btn btn-outline-success btn-sm" href="/petugas/tugas/<?=(int)$r['id']?>" title="Lihat detail tugas <?=e($r['ticket'])?>"><i class="bi bi-eye"></i> Detail</a></td></tr><?php endforeach?></tbody></table></div><?php endif?>
 </section>
<?php }
