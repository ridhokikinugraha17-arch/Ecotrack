<?php
/* Autentikasi: login, registrasi (role selalu 'masyarakat'), lupa/reset sandi, logout, akun saya. */
require_once __DIR__.'/../layout.php';

function auth_open(string $title,string $h1,string $sub,string $img='hutan'){
 page_start($title,['shell'=>'auth','page'=>'auth','js'=>['auth.js']]);?>
 <div class="auth">
  <section class="auth-art"><div class="bg" style="background-image:url(/assets/img/<?=e($img)?>.webp)" role="img" aria-label="Ilustrasi hutan tropis Lampung"></div>
   <a class="pn-brand" href="/"><?=logo_svg(38)?><span><b>Eco<span>Track</span></b><small>Lampung</small></span></a>
   <h2>Bersama menjaga Lampung tetap hijau.</h2><p>Satu akun untuk memantau data lingkungan, melacak laporan Anda, dan berkontribusi pada pengelolaan sampah yang lebih baik.</p>
   <ul><li><i class="bi bi-check-circle-fill"></i> Lacak status laporan secara real-time</li><li><i class="bi bi-check-circle-fill"></i> Notifikasi saat laporan diproses petugas</li><li><i class="bi bi-check-circle-fill"></i> Data pribadi pelapor dilindungi</li></ul></section>
  <section class="auth-form"><a class="btn btn-ghost btn-sm auth-top" href="/"><i class="bi bi-arrow-left"></i> Beranda</a>
   <div class="auth-card fade-in"><h1><?=e($h1)?></h1><p class="sub"><?=e($sub)?></p>
   <?php foreach(flashes() as [$t,$m]):?><div class="alert alert-<?=e($t)?>" role="alert"><div><?=e($m)?></div></div><?php endforeach;
}
function auth_close(){echo '</div></section></div>';page_end();}
function pw_field(string $id,string $label,string $auto='current-password',bool $meter=false){?>
 <div class="field"><label for="<?=$id?>"><?=e($label)?></label><div class="pw"><input id="<?=$id?>" name="<?=$id?>" type="password" autocomplete="<?=$auto?>" required minlength="8" maxlength="72"><button type="button" data-toggle-pw="<?=$id?>" aria-label="Tampilkan sandi"><i class="bi bi-eye"></i></button></div><?php if($meter):?><div class="pw-meter"><i data-pw-meter="<?=$id?>"></i></div><div class="help">Minimal 8 karakter, kombinasi huruf dan angka.</div><?php endif?></div>
<?php }

function h_login(){
 if($u=user())redirect(home_for($u['role']));
 $err='';$next=safe_next($_GET['next']??($_POST['next']??''));$email='';
 if(is_post()){chk();$email=mb_strtolower(inp('email',120));$pw=(string)($_POST['password']??'');$ip=client_ip();
  if(rl_count("login:ip:$ip",900)>=25||rl_count("login:em:$email",900)>=6){$err='Terlalu banyak percobaan masuk. Coba lagi dalam 15 menit.';audit('auth.blocked','user',$email);}
  else{
   $r=$email!==''?q('SELECT * FROM users WHERE email=?',[$email])->fetch():false;
   $hash=$r['password']??'$2y$10$xbI.h62C/bxNyVRgkA4EH.IAxrpq04ML1w1fnJ1Wvjg6Ap33zZ87S'; /* hash tiruan: waktu verifikasi sama walau email tak ada */
   $ok=password_verify($pw,$hash)&&$r;
   if($ok&&isset($r['is_active'])&&!(int)$r['is_active']){$err='Akun ini dinonaktifkan. Hubungi administrator.';audit('auth.inactive','user',$r['id']);}
   elseif($ok){
    if(password_needs_rehash($r['password'],PASSWORD_DEFAULT))q('UPDATE users SET password=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$r['id']]);
    login_user($r);try{q('UPDATE users SET last_login_at=NOW() WHERE id=?',[$r['id']]);}catch(Throwable $x){}
    audit('auth.login','user',$r['id'],$r['role']);
    redirect($next?:home_for($r['role']));}
   else{rl_hit("login:ip:$ip");rl_hit("login:em:$email");audit('auth.fail','user',$email);$err='Email atau kata sandi salah. Periksa lagi lalu coba masuk.';}
  }}
 auth_open('Masuk','Selamat datang kembali','Masuk untuk melacak laporan, mengelola data, atau melanjutkan tugas lapangan.');?>
  <?php if($err):?><div class="alert alert-danger" role="alert"><i class="bi bi-exclamation-octagon-fill"></i><div><?=e($err)?></div></div><?php endif?>
  <form method="post" novalidate><?=csrf_field()?><input type="hidden" name="next" value="<?=e($next)?>">
   <div class="field"><label for="email">Email</label><input id="email" name="email" type="email" autocomplete="username" required maxlength="120" value="<?=e($email)?>" placeholder="nama@email.com" autofocus></div>
   <?php pw_field('password','Kata sandi')?>
   <div class="d-flex justify-content-between align-items-center mb-3"><span></span><a class="small fw-semibold" href="/lupa-sandi">Lupa kata sandi?</a></div>
   <button class="btn btn-eco btn-lg btn-block" type="submit">Masuk <i class="bi bi-arrow-right"></i></button>
  </form>
  <p class="alt">Belum punya akun? <a class="fw-bold" href="/daftar">Daftar sekarang</a></p>
 <?php auth_close();}

function h_register(){
 if($u=user())redirect(home_for($u['role']));
 $errs=[];$v=['name'=>'','email'=>'','phone'=>''];
 if(is_post()){chk();$ip=client_ip();
  $v=['name'=>inp('name',100),'email'=>mb_strtolower(inp('email',120)),'phone'=>inp('phone',20)];$pw=(string)($_POST['password']??'');$pw2=(string)($_POST['password2']??'');
  if(inp('website',50)!=='')redirect('/'); /* honeypot */
  if(rl_count("reg:$ip",3600)>=5)$errs['_']='Terlalu banyak pendaftaran dari jaringan ini. Coba lagi nanti.';
  if(mb_strlen($v['name'])<3)$errs['name']='Nama lengkap minimal 3 karakter.';
  if(!valid_email($v['email']))$errs['email']='Format email tidak valid.';
  if($v['phone']!==''&&!valid_phone($v['phone']))$errs['phone']='Nomor telepon tidak valid (contoh 081234567890).';
  if($e=pw_ok($pw))$errs['password']=$e;elseif($pw!==$pw2)$errs['password2']='Konfirmasi kata sandi tidak sama.';
  if(empty($_POST['consent']))$errs['consent']='Anda perlu menyetujui ketentuan penggunaan data.';
  if(!$errs&&q('SELECT 1 FROM users WHERE email=?',[$v['email']])->fetch())$errs['email']='Email ini sudah terdaftar. Silakan masuk.';
  if(!$errs){rl_hit("reg:$ip");
   q("INSERT INTO users(name,email,password,phone,role) VALUES(?,?,?,?, 'masyarakat')",[$v['name'],$v['email'],password_hash($pw,PASSWORD_DEFAULT),$v['phone']?:null]);
   $id=(int)db()->lastInsertId();$row=q('SELECT * FROM users WHERE id=?',[$id])->fetch();login_user($row);audit('auth.register','user',$id);
   notify_user($id,'Selamat datang di EcoTrack Lampung! Laporan Anda akan tersimpan di akun ini.','/lapor','info');
   flash('success','Akun berhasil dibuat. Selamat datang, '.$v['name'].'!');redirect('/akun');}}
 auth_open('Daftar Akun','Buat akun baru','Gratis. Akun warga memungkinkan Anda melacak seluruh laporan di satu tempat.','komunitas');?>
  <?php if(!empty($errs['_'])):?><div class="alert alert-danger"><div><?=e($errs['_'])?></div></div><?php endif?>
  <form method="post" novalidate><?=csrf_field()?>
   <div class="hp" aria-hidden="true"><label>Website<input name="website" tabindex="-1" autocomplete="off"></label></div>
   <div class="field"><label class="req" for="name">Nama lengkap</label><input id="name" name="name" required maxlength="100" autocomplete="name" value="<?=e($v['name'])?>" class="<?=isset($errs['name'])?'is-invalid':''?>"><?=field_err($errs,'name')?></div>
   <div class="field"><label class="req" for="email">Email</label><input id="email" name="email" type="email" required maxlength="120" autocomplete="email" value="<?=e($v['email'])?>" class="<?=isset($errs['email'])?'is-invalid':''?>"><?=field_err($errs,'email')?></div>
   <div class="field"><label for="phone">Telepon / WhatsApp <small class="text-muted">(opsional)</small></label><input id="phone" name="phone" type="tel" maxlength="20" autocomplete="tel" placeholder="081234567890" value="<?=e($v['phone'])?>" class="<?=isset($errs['phone'])?'is-invalid':''?>"><?=field_err($errs,'phone')?></div>
   <?php pw_field('password','Kata sandi','new-password',true);echo field_err($errs,'password');pw_field('password2','Ulangi kata sandi','new-password');echo field_err($errs,'password2')?>
   <div class="field"><label class="check"><input type="checkbox" name="consent" value="1" <?=!empty($_POST['consent'])?'checked':''?>><span>Saya setuju data saya digunakan untuk keperluan pelaporan lingkungan dan tidak dibagikan kepada pihak ketiga.</span></label><?=field_err($errs,'consent')?></div>
   <button class="btn btn-eco btn-lg btn-block" type="submit">Daftar <i class="bi bi-arrow-right"></i></button>
  </form>
  <p class="alt">Sudah punya akun? <a class="fw-bold" href="/login">Masuk</a></p>
  <p class="help text-center">Akun petugas dan administrator dibuat oleh administrator sistem.</p>
 <?php auth_close();}

/* ---- Email: aktif hanya bila RESEND_API_KEY + MAIL_FROM diisi. Tanpa itu, reset dilakukan lewat administrator. ---- */
function mail_ready():bool{return (bool)(env('RESEND_API_KEY')&&env('MAIL_FROM'));}
function mail_send(string $to,string $subject,string $html):bool{if(!mail_ready())return false;$ch=curl_init('https://api.resend.com/emails');
 curl_setopt_array($ch,[CURLOPT_POST=>1,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>12,CURLOPT_HTTPHEADER=>['Authorization: Bearer '.env('RESEND_API_KEY'),'Content-Type: application/json'],CURLOPT_POSTFIELDS=>json_encode(['from'=>env('MAIL_FROM'),'to'=>[$to],'subject'=>$subject,'html'=>$html])]);
 curl_exec($ch);$c=curl_getinfo($ch,CURLINFO_HTTP_CODE);return $c>=200&&$c<300;}
function base_url():string{$h=$_SERVER['HTTP_X_FORWARDED_HOST']??($_SERVER['HTTP_HOST']??'localhost');$p=(is_prod()||($_SERVER['HTTP_X_FORWARDED_PROTO']??'')==='https'||($_SERVER['HTTPS']??'')==='on')?'https':'http';return env('APP_URL')?:"$p://".preg_replace('/[^a-z0-9.:\-]/i','',$h);}
function make_reset_token(int $uid):string{$t=bin2hex(random_bytes(32));q('DELETE FROM password_resets WHERE user_id=? AND (used_at IS NOT NULL OR expires_at<NOW())',[$uid]);
 q('INSERT INTO password_resets(user_id,token_hash,expires_at,ip) VALUES(?,?,DATE_ADD(NOW(),INTERVAL 1 HOUR),?)',[$uid,hash('sha256',$t),client_ip()]);return $t;}

function h_forgot(){
 $done=false;$noMail=!mail_ready();
 if(is_post()){chk();$em=mb_strtolower(inp('email',120));$ip=client_ip();
  if(rl_count("forgot:ip:$ip",3600)>=8||rl_count("forgot:em:$em",3600)>=3){flash('warning','Terlalu banyak permintaan. Coba lagi nanti.');redirect('/lupa-sandi');}
  rl_hit("forgot:ip:$ip");rl_hit("forgot:em:$em");
  if(valid_email($em)&&!$noMail){$r=q('SELECT id,name FROM users WHERE email=? AND is_active=1',[$em])->fetch();
   if($r){$t=make_reset_token((int)$r['id']);$link=base_url().'/reset-sandi?token='.$t;
    mail_send($em,'Atur ulang kata sandi EcoTrack Lampung','<p>Halo '.e($r['name']).',</p><p>Klik tautan berikut untuk mengatur ulang kata sandi (berlaku 1 jam):</p><p><a href="'.e($link).'">'.e($link).'</a></p><p>Abaikan email ini jika Anda tidak memintanya.</p>');audit('auth.reset_request','user',$r['id']);}}
  $done=true;}
 auth_open('Lupa Kata Sandi','Lupa kata sandi?','Masukkan email akun Anda. Kami akan mengirim tautan untuk mengatur ulang.');?>
  <?php if($noMail):?><div class="alert alert-warning"><i class="bi bi-info-circle-fill"></i><div><b>Pengiriman email belum diaktifkan di server ini.</b> Hubungi administrator EcoTrack untuk mendapatkan tautan reset sekali pakai.</div></div>
  <?php elseif($done):?><div class="alert alert-success"><i class="bi bi-check-circle-fill"></i><div>Jika email terdaftar, tautan pengaturan ulang telah dikirim. Periksa kotak masuk dan folder spam. Tautan berlaku 1 jam.</div></div><?php endif?>
  <?php if(!$noMail):?><form method="post"><?=csrf_field()?><div class="field"><label for="email">Email</label><input id="email" name="email" type="email" required maxlength="120" autofocus></div><button class="btn btn-eco btn-lg btn-block" type="submit">Kirim tautan reset</button></form><?php endif?>
  <p class="alt"><a class="fw-bold" href="/login"><i class="bi bi-arrow-left"></i> Kembali ke halaman masuk</a></p>
 <?php auth_close();}

function h_reset(){
 $tok=(string)($_GET['token']??($_POST['token']??''));$row=null;
 if(preg_match('/^[a-f0-9]{64}$/',$tok))$row=q('SELECT pr.id,pr.user_id FROM password_resets pr JOIN users u ON u.id=pr.user_id WHERE pr.token_hash=? AND pr.used_at IS NULL AND pr.expires_at>NOW() AND u.is_active=1',[hash('sha256',$tok)])->fetch();
 $err='';
 if($row&&is_post()){chk();$pw=(string)($_POST['password']??'');
  if($e=pw_ok($pw))$err=$e;elseif($pw!==(string)($_POST['password2']??''))$err='Konfirmasi kata sandi tidak sama.';
  else{tx(function()use($row,$pw){q('UPDATE users SET password=? WHERE id=?',[password_hash($pw,PASSWORD_DEFAULT),$row['user_id']]);q('UPDATE password_resets SET used_at=NOW() WHERE id=?',[$row['id']]);q('DELETE FROM password_resets WHERE user_id=? AND id<>?',[$row['user_id'],$row['id']]);});
   q('DELETE FROM rate_limits');audit('auth.reset_done','user',$row['user_id']);flash('success','Kata sandi berhasil diubah. Silakan masuk.');redirect('/login');}}
 auth_open('Atur Ulang Sandi','Atur ulang kata sandi','Buat kata sandi baru untuk akun Anda.');
 if(!$row):?><div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div>Tautan tidak valid atau sudah kedaluwarsa. Mintalah tautan baru.</div></div><a class="btn btn-eco btn-block" href="/lupa-sandi">Minta tautan baru</a>
 <?php else:?><?php if($err):?><div class="alert alert-danger"><div><?=e($err)?></div></div><?php endif?>
  <form method="post"><?=csrf_field()?><input type="hidden" name="token" value="<?=e($tok)?>"><?php pw_field('password','Kata sandi baru','new-password',true);pw_field('password2','Ulangi kata sandi baru','new-password')?><button class="btn btn-eco btn-lg btn-block" type="submit">Simpan kata sandi</button></form><?php endif;
 auth_close();}

function h_logout(){if($u=user())audit('auth.logout','user',$u['id']);logout_user();redirect('/');}

function h_account(){
 $u=need();$errs=[];
 if(is_post()){chk();$act=inp('act',20);
  if($act==='profile'){$n=inp('name',100);$ph=inp('phone',20);
   if(mb_strlen($n)<3)$errs['name']='Nama minimal 3 karakter.';if($ph!==''&&!valid_phone($ph))$errs['phone']='Nomor telepon tidak valid.';
   if(!$errs){q('UPDATE users SET name=?,phone=? WHERE id=?',[$n,$ph?:null,$u['id']]);$_SESSION['u']['name']=$n;audit('account.profile','user',$u['id']);flash('success','Profil diperbarui.');redirect('/akun');}}
  if($act==='password'){$cur=(string)($_POST['cur']??'');$new=(string)($_POST['password']??'');$row=q('SELECT password FROM users WHERE id=?',[$u['id']])->fetch();
   if(!password_verify($cur,$row['password']))$errs['cur']='Kata sandi saat ini salah.';elseif($e=pw_ok($new))$errs['password']=$e;elseif($new!==(string)($_POST['password2']??''))$errs['password2']='Konfirmasi tidak sama.';
   if(!$errs){q('UPDATE users SET password=? WHERE id=?',[password_hash($new,PASSWORD_DEFAULT),$u['id']]);session_regenerate_id(true);audit('account.password','user',$u['id']);flash('success','Kata sandi berhasil diubah.');redirect('/akun');}}}
 $me=q('SELECT name,email,phone,role,created_at,last_login_at FROM users WHERE id=?',[$u['id']])->fetch();
 $mine=q('SELECT r.id,r.ticket,r.title,r.status,r.created_at,l.kabupaten FROM reports r LEFT JOIN locations l ON l.id=r.location_id WHERE r.user_id=? ORDER BY r.id DESC LIMIT 20',[$u['id']])->fetchAll();
 page_start('Akun Saya',['active'=>'','page'=>'akun','h1'=>'Akun saya','sub'=>'Kelola profil, keamanan akun, dan pantau laporan Anda.']);?>
 <div class="split">
  <div class="grid">
   <section class="card-eco p-card"><div class="card-h"><h3>Laporan saya</h3><a href="/lapor">+ Buat laporan</a></div>
    <?php if(!$mine):?><div class="empty"><i class="bi bi-inbox"></i><span>Belum ada laporan yang tertaut ke akun ini.</span><a class="btn btn-eco btn-sm" href="/lapor">Buat laporan pertama</a></div>
    <?php else:?><div class="table-responsive"><table class="eco-table"><thead><tr><th>Tiket</th><th>Judul</th><th>Wilayah</th><th>Status</th><th>Dikirim</th></tr></thead><tbody>
     <?php foreach($mine as $r):?><tr><td><a class="mono fw-bold" href="/cek?tiket=<?=e($r['ticket'])?>"><?=e($r['ticket'])?></a></td><td><?=e($r['title'])?></td><td><?=e($r['kabupaten'])?></td><td><?=badge($r['status'])?></td><td class="text-muted"><?=e(dt($r['created_at'],false))?></td></tr><?php endforeach?></tbody></table></div><?php endif?></section>
  </div>
  <div class="grid">
   <section class="card-eco p-card"><div class="card-h"><h3>Profil</h3><span class="tag"><?=e(strtoupper($me['role']))?></span></div>
    <form method="post"><?=csrf_field()?><input type="hidden" name="act" value="profile">
     <div class="field"><label>Email</label><input value="<?=e($me['email'])?>" readonly></div>
     <div class="field"><label for="name">Nama</label><input id="name" name="name" required maxlength="100" value="<?=e($me['name'])?>"><?=field_err($errs,'name')?></div>
     <div class="field"><label for="phone">Telepon</label><input id="phone" name="phone" type="tel" maxlength="20" value="<?=e($me['phone']??'')?>"><?=field_err($errs,'phone')?></div>
     <p class="help">Terdaftar sejak <?=e(dt($me['created_at'],false))?><?=$me['last_login_at']?' · masuk terakhir '.e(dt($me['last_login_at'])):''?></p>
     <button class="btn btn-eco" type="submit">Simpan profil</button></form></section>
   <section class="card-eco p-card"><div class="card-h"><h3>Ubah kata sandi</h3></div>
    <form method="post"><?=csrf_field()?><input type="hidden" name="act" value="password">
     <?php pw_field('cur','Kata sandi saat ini');echo field_err($errs,'cur');pw_field('password','Kata sandi baru','new-password',true);echo field_err($errs,'password');pw_field('password2','Ulangi kata sandi baru','new-password');echo field_err($errs,'password2')?>
     <button class="btn btn-outline-success" type="submit">Ubah kata sandi</button></form></section>
  </div></div>
 <?php page_end();}
