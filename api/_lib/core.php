<?php
/* EcoTrack Lampung - inti backend: konfigurasi, DB (lazy), sesi di DB, CSRF, otorisasi, throttle,
   audit log, notifikasi, upload media aman, dan alur status laporan. Tidak ada output HTML di sini. */
error_reporting(E_ALL&~E_DEPRECATED);ini_set('display_errors','0');
ob_start(); /* SELALU buffer tersarang sendiri: output_buffering server (mis. chunk 4096) tidak boleh membocorkan header lebih awal */

const ASSET_V='20261210a';
const STATUS=['Menunggu','Diverifikasi','Ditugaskan','Dalam Proses','Selesai','Ditolak'];
/* Alur status yang diizinkan (admin). Petugas hanya boleh: Ditugaskan->Dalam Proses->Selesai. */
const FLOW=['Menunggu'=>['Diverifikasi','Ditolak'],'Diverifikasi'=>['Ditugaskan','Ditolak'],'Ditugaskan'=>['Dalam Proses','Diverifikasi','Ditolak'],
 'Dalam Proses'=>['Selesai','Ditugaskan','Ditolak'],'Selesai'=>['Dalam Proses'],'Ditolak'=>['Menunggu']];
const PETUGAS_FLOW=['Ditugaskan'=>['Dalam Proses'],'Dalam Proses'=>['Selesai']];
const KAB=['Bandar Lampung','Lampung Selatan','Lampung Tengah','Lampung Utara','Pesawaran','Metro','Lampung Timur','Lampung Barat','Tanggamus','Way Kanan','Tulang Bawang','Pringsewu','Mesuji','Pesisir Barat','Tulang Bawang Barat'];
/* 15 kabupaten/kota Provinsi Lampung + kode Kemendagri (acuan batas peta). Daftar administratif, bukan data timbulan. */
const WILAYAH=['Kab. Lampung Selatan'=>'1801','Kab. Lampung Tengah'=>'1802','Kab. Lampung Utara'=>'1803','Kab. Lampung Barat'=>'1804','Kab. Tulang Bawang'=>'1805','Kab. Tanggamus'=>'1806','Kab. Lampung Timur'=>'1807','Kab. Way Kanan'=>'1808','Kab. Pesawaran'=>'1809','Kab. Pringsewu'=>'1810','Kab. Mesuji'=>'1811','Kab. Tulang Bawang Barat'=>'1812','Kab. Pesisir Barat'=>'1813','Kota Bandar Lampung'=>'1871','Kota Metro'=>'1872'];
const UNIT_NOTE='Satuan mengikuti SIPSN: ton/hari dan ton/tahun (satuan tidak tertera pada berkas Excel). Kode periode ditampilkan apa adanya.';
const SERVICES=['Penimbangan','Tabungan sampah','Penjemputan','Edukasi','Kompos','Daur ulang','Minyak jelantah'];
const LAMPUNG_BOX=[-6.3,-3.6,103.5,106.3]; /* lat min,max, lng min,max */

function env($k,$d=null){$v=getenv($k);return $v===false?($_SERVER[$k]??$d):$v;}
function e($s){return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function nf($n,$d=0){return number_format((float)$n,$d,',','.');}
function is_prod(){return (bool)env('VERCEL');}

/* ---------- Database (lazy: halaman publik tetap tampil walau DB bermasalah) ---------- */
function db():PDO{static $d=null;if($d)return $d;
 $o=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_TIMEOUT=>8];
 if(env('DB_SSL'))$o[class_exists('Pdo\\Mysql')?Pdo\Mysql::ATTR_SSL_CA:PDO::MYSQL_ATTR_SSL_CA]=env('DB_SSL_CA','/etc/ssl/certs/ca-certificates.crt');
 return $d=new PDO('mysql:host='.env('DB_HOST','localhost').';port='.env('DB_PORT',3306).';dbname='.env('DB_NAME','ecotrack').';charset=utf8mb4',env('DB_USER','root'),env('DB_PASS',''),$o);}
function q($sql,$p=[]){$s=db()->prepare($sql);$s->execute($p);return $s;}
function tx(callable $f){$d=db();$d->beginTransaction();try{$r=$f($d);$d->commit();return $r;}catch(Throwable $x){if($d->inTransaction())$d->rollBack();throw $x;}}
function db_ok():bool{try{db();return true;}catch(Throwable $x){return false;}}
function table_ok(string $t):bool{static $c=[];if(isset($c[$t]))return $c[$t];try{q("SELECT 1 FROM `$t` LIMIT 1");return $c[$t]=true;}catch(Throwable $x){return $c[$t]=false;}}

/* ---------- Sesi (disimpan di DB karena Vercel stateless) ---------- */
class DbSess implements SessionHandlerInterface{function __construct(private PDO $d){}
 private function ensure(){$this->d->exec('CREATE TABLE IF NOT EXISTS sessions(id VARCHAR(128) PRIMARY KEY,data MEDIUMTEXT,ts INT,INDEX(ts))');}
 function open($p,$n):bool{return true;}
 function close():bool{return true;}
 function read($id):string|false{try{$s=$this->d->prepare('SELECT data FROM sessions WHERE id=? AND ts>?');$s->execute([$id,time()-86400]);return (string)$s->fetchColumn();}catch(PDOException $x){if(str_contains($x->getMessage(),"doesn't exist")){$this->ensure();return '';}throw $x;}}
 function write($id,$data):bool{try{$this->d->prepare('REPLACE INTO sessions(id,data,ts) VALUES(?,?,?)')->execute([$id,$data,time()]);return true;}catch(PDOException $x){if(str_contains($x->getMessage(),"doesn't exist")){$this->ensure();$this->d->prepare('REPLACE INTO sessions(id,data,ts) VALUES(?,?,?)')->execute([$id,$data,time()]);return true;}throw $x;}}
 function destroy($id):bool{try{$this->d->prepare('DELETE FROM sessions WHERE id=?')->execute([$id]);}catch(Throwable $x){}return true;}
 function gc($m):int|false{try{$this->d->prepare('DELETE FROM sessions WHERE ts<?')->execute([time()-86400]);}catch(Throwable $x){}return 1;}}
function boot_session(){if(session_status()===PHP_SESSION_ACTIVE)return;
 session_set_save_handler(new DbSess(db()),true);
 ini_set('session.use_strict_mode',1);ini_set('session.use_only_cookies',1);ini_set('session.cookie_httponly',1);ini_set('session.cookie_samesite','Lax');
 if(is_prod()||(($_SERVER['HTTPS']??'')==='on'))ini_set('session.cookie_secure',1);
 session_start();
 if(isset($_SESSION['seen'])&&time()-$_SESSION['seen']>28800){$_SESSION=[];session_regenerate_id(true);} /* idle 8 jam */
 $_SESSION['seen']=time();}
function user(){static $chk=false;
 if(session_status()!==PHP_SESSION_ACTIVE){if(!isset($_COOKIE[session_name()]))return null;try{boot_session();}catch(Throwable $x){return null;}}
 $u=$_SESSION['u']??null;
 if($u&&time()-($_SESSION['vchk']??0)>300){ /* validasi ulang tiap 5 menit: akun dinonaktifkan/diubah role langsung berlaku */
  try{$r=q('SELECT id,name,email,role,is_active FROM users WHERE id=?',[$u['id']])->fetch();
   if(!$r||(isset($r['is_active'])&&!(int)$r['is_active'])){unset($_SESSION['u']);return null;}
   $u=$_SESSION['u']=['id'=>(int)$r['id'],'name'=>$r['name'],'email'=>$r['email'],'role'=>$r['role']];$_SESSION['vchk']=time();}catch(Throwable $x){}}
 return $u;}
function login_user(array $r){boot_session();session_regenerate_id(true);$_SESSION['u']=['id'=>(int)$r['id'],'name'=>$r['name'],'email'=>$r['email'],'role'=>$r['role']];$_SESSION['vchk']=time();unset($_SESSION['t']);}
function logout_user(){boot_session();$_SESSION=[];if(ini_get('session.use_cookies')){$p=session_get_cookie_params();setcookie(session_name(),'',time()-3600,$p['path'],$p['domain'],$p['secure'],$p['httponly']);}session_destroy();}
function home_for($role){return $role==='admin'?'/admin':($role==='petugas'?'/petugas':'/akun');}
function need($roles=null){$u=user();
 if(!$u){redirect('/login?next='.rawurlencode($_SERVER['REQUEST_URI']??'/'));}
 if($roles&&!in_array($u['role'],$roles,true)){http_response_code(403);error_page(403,'Akses ditolak','Akun Anda tidak memiliki izin untuk membuka halaman ini.');}
 return $u;}
function need_api($roles=null){$u=user();if(!$u)json_out(['ok'=>false,'error'=>'Silakan masuk terlebih dahulu.'],401);if($roles&&!in_array($u['role'],$roles,true))json_out(['ok'=>false,'error'=>'Tidak memiliki izin.'],403);return $u;}
function csrf(){boot_session();return $_SESSION['t']??($_SESSION['t']=bin2hex(random_bytes(16)));}
function csrf_field(){return '<input type="hidden" name="t" value="'.e(csrf()).'">';}
function chk(){boot_session();$t=(string)($_SESSION['t']??'');$g=(string)($_POST['t']??($_SERVER['HTTP_X_CSRF_TOKEN']??''));
 if($t===''||!hash_equals($t,$g)){if(wants_json())json_out(['ok'=>false,'error'=>'Token keamanan tidak valid. Muat ulang halaman.'],419);http_response_code(419);error_page(419,'Sesi kedaluwarsa','Token keamanan tidak valid. Muat ulang halaman lalu coba lagi.');}}
function wants_json(){return str_contains($_SERVER['HTTP_ACCEPT']??'','application/json')||($_SERVER['HTTP_X_REQUESTED_WITH']??'')==='fetch'||str_starts_with(req_path(),'/api/');}
function req_path(){return $GLOBALS['REQ_PATH']??'/';}
function is_post(){return ($_SERVER['REQUEST_METHOD']??'')==='POST';}
function redirect(string $to,int $code=302){while(ob_get_level())ob_end_clean();
 if(!preg_match('#^/(?!/)#',$to))$to='/'; /* hanya path internal (cegah open redirect) */
 header('Location: '.$to,true,$code);exit;}
function safe_next(?string $n):string{$n=(string)$n;return (preg_match('#^/(?!/)[A-Za-z0-9/_\-.?=&%]*$#',$n)&&!str_starts_with($n,'/login'))?$n:'';}
function client_ip():string{$f=$_SERVER['HTTP_X_FORWARDED_FOR']??'';if($f){$ip=trim(explode(',',$f)[0]);if(filter_var($ip,FILTER_VALIDATE_IP))return $ip;}return $_SERVER['REMOTE_ADDR']??'0.0.0.0';}
function flash(string $type,string $msg){boot_session();$_SESSION['fl'][]=[$type,$msg];}
function flashes():array{if(session_status()!==PHP_SESSION_ACTIVE){if(!isset($_COOKIE[session_name()]))return [];try{boot_session();}catch(Throwable $x){return [];}}$f=$_SESSION['fl']??[];unset($_SESSION['fl']);return $f;}

/* ---------- Header keamanan & CSP (nonce per request) ---------- */
function nonce():string{static $n=null;return $n??=rtrim(strtr(base64_encode(random_bytes(16)),'+/','-_'),'=');}
function secure_headers(){if(headers_sent())return;
 @header_remove('X-Powered-By');
 header("Content-Security-Policy: default-src 'self'; script-src 'self' 'nonce-".nonce()."'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob: https://tile.openstreetmap.org https://res.cloudinary.com; font-src 'self'; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'");
 header('X-Content-Type-Options: nosniff');header('X-Frame-Options: DENY');header('Referrer-Policy: strict-origin-when-cross-origin');
 header('Permissions-Policy: geolocation=(self), camera=(), microphone=(), payment=()');
 if(is_prod())header('Strict-Transport-Security: max-age=31536000; includeSubDomains');}

/* ---------- Rate limit sederhana berbasis DB ---------- */
function rl_key(string $k):string{return substr(hash('sha256',$k),0,40);}
function rl_count(string $k,int $win):int{try{return (int)q('SELECT COUNT(*) FROM rate_limits WHERE k=? AND ts>?',[rl_key($k),time()-$win])->fetchColumn();}catch(Throwable $x){return 0;}}
function rl_hit(string $k){try{q('INSERT INTO rate_limits(k,ts) VALUES(?,?)',[rl_key($k),time()]);if(random_int(1,40)===1)q('DELETE FROM rate_limits WHERE ts<?',[time()-86400]);}catch(Throwable $x){}}

/* ---------- Audit log & notifikasi ---------- */
function audit(string $action,string $entity='',$id='',string $detail=''){
 try{$u=user();q('INSERT INTO audit_log(user_id,user_name,role,action,entity,entity_id,detail,ip) VALUES(?,?,?,?,?,?,?,?)',[$u['id']??null,$u['name']??null,$u['role']??null,substr($action,0,40),substr($entity,0,40),substr((string)$id,0,40),mb_substr($detail,0,2000),client_ip()]);}catch(Throwable $x){}}
function notify_user(?int $uid,string $msg,string $link='',string $kind=''){if(!$uid)return;try{q('INSERT INTO notifications(user_id,message,link,kind) VALUES(?,?,?,?)',[$uid,mb_substr($msg,0,250),$link?:null,$kind?:null]);}catch(Throwable $x){}}
function notify_role(string $role,string $msg,string $link='',string $kind=''){try{foreach(q("SELECT id FROM users WHERE role=? AND is_active=1",[$role])->fetchAll(PDO::FETCH_COLUMN) as $id)notify_user((int)$id,$msg,$link,$kind);}catch(Throwable $x){}}

/* ---------- Input & validasi ---------- */
function clean($s,int $max=255):string{return mb_substr(trim(preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u','',(string)$s)),0,$max);}
function inp(string $k,int $max=255,string $src='post'):string{$a=$src==='get'?$_GET:$_POST;return clean($a[$k]??'',$max);}
function valid_email(string $s):bool{return strlen($s)<=120&&filter_var($s,FILTER_VALIDATE_EMAIL)!==false;}
function valid_phone(string $s):bool{return (bool)preg_match('/^(\+62|62|0)8[0-9]{7,12}$/',preg_replace('/[\s\-]/','',$s));}
function in_lampung($lat,$lng):bool{return is_numeric($lat)&&is_numeric($lng)&&$lat>=LAMPUNG_BOX[0]&&$lat<=LAMPUNG_BOX[1]&&$lng>=LAMPUNG_BOX[2]&&$lng<=LAMPUNG_BOX[3];}
function pw_ok(string $p):?string{if(strlen($p)<8)return 'Kata sandi minimal 8 karakter.';if(strlen($p)>72)return 'Kata sandi maksimal 72 karakter.';if(!preg_match('/[A-Za-z]/',$p)||!preg_match('/\d/',$p))return 'Kata sandi harus mengandung huruf dan angka.';return null;}
function dt($ts,bool $time=true):string{if(!$ts)return '—';$t=is_numeric($ts)?(int)$ts:strtotime((string)$ts);static $m=['Jan','Feb','Mar','Apr','Mei','Jun','Jul','Agu','Sep','Okt','Nov','Des'];return date('j',$t).' '.$m[(int)date('n',$t)-1].' '.date('Y',$t).($time?', '.date('H:i',$t):'');}
function ago($ts):string{$d=time()-strtotime((string)$ts);if($d<60)return 'baru saja';if($d<3600)return floor($d/60).' mnt lalu';if($d<86400)return floor($d/3600).' jam lalu';if($d<86400*30)return floor($d/86400).' hari lalu';return dt($ts,false);}
function slug_status(string $s):string{return strtolower(str_replace(' ','-',$s));}
function badge(string $s):string{return '<span class="badge st-'.e(slug_status($s)).'">'.e($s).'</span>';}
function color(string $s):string{return ['Menunggu'=>'#EF4444','Diverifikasi'=>'#0284C7','Ditugaskan'=>'#F59E0B','Dalam Proses'=>'#EA580C','Selesai'=>'#059669','Ditolak'=>'#64748B'][$s]??'#64748B';}
function mask_phone(string $p):string{$l=strlen($p);return $l>6?substr($p,0,4).str_repeat('•',$l-7).substr($p,-3):$p;}

/* ---------- JSON & halaman galat ---------- */
function json_out($a,int $code=200,string $cache=''){while(ob_get_level())ob_end_clean();http_response_code($code);@header_remove('X-Powered-By');header('Content-Type: application/json; charset=utf-8');header('Cache-Control: '.($cache?:'no-store'));header('X-Content-Type-Options: nosniff');echo json_encode($a,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES|JSON_HEX_TAG|JSON_HEX_AMP|JSON_PARTIAL_OUTPUT_ON_ERROR);exit;}
function error_page(int $code,string $title,string $msg){if(wants_json())json_out(['ok'=>false,'error'=>$msg],$code);
 require_once __DIR__.'/layout.php';http_response_code($code);page_start($title,['shell'=>'pub','solid'=>true]);
 echo '<section class="wrap narrow-sm" style="padding:8rem 0 3rem;text-align:center"><div class="empty"><i class="bi bi-compass" style="font-size:3rem;color:var(--emerald)"></i><h1>'.e($title).'</h1><p class="text-muted">'.e($msg).'</p><div class="d-flex gap-2 justify-content-center mt-3"><a class="btn btn-eco" href="/">Ke Beranda</a><a class="btn btn-outline-success" href="javascript:history.back()">Kembali</a></div></div></section>';page_end();exit;}

/* ---------- Media: upload foto aman ---------- */
const IMG_OK=['image/jpeg','image/png','image/webp'];
/* Validasi + re-encode (membuang EXIF/GPS & payload tersembunyi) lalu simpan. Mengembalikan referensi: 'media:<token>' atau URL Cloudinary. */
function media_save(array $f,int $maxBytes=4194304):array{ /* [ref|null, errorMsg|null] */
 if(($f['error']??4)!==UPLOAD_ERR_OK)return [null,($f['error']??0)===UPLOAD_ERR_INI_SIZE||($f['error']??0)===UPLOAD_ERR_FORM_SIZE?'Ukuran foto terlalu besar.':'Unggahan foto gagal.'];
 if(!is_uploaded_file($f['tmp_name'])&&!($GLOBALS['ALLOW_TEST_UPLOAD']??false))return [null,'Berkas tidak valid.'];
 if($f['size']>$maxBytes)return [null,'Ukuran foto maksimal '.round($maxBytes/1048576).' MB.'];
 $i=@getimagesize($f['tmp_name']);if(!$i||!in_array($i['mime'],IMG_OK,true))return [null,'Format foto harus JPG, PNG, atau WebP.'];
 [$w,$h]=$i;if($w<16||$h<16||$w*$h>40000000)return [null,'Dimensi foto tidak valid.'];
 $raw=file_get_contents($f['tmp_name']);$mime=$i['mime'];
 if(function_exists('imagecreatefromstring')){
  $im=@imagecreatefromstring($raw);if(!$im)return [null,'Foto tidak dapat diproses (berkas rusak).'];
  if($mime==='image/jpeg'&&function_exists('exif_read_data')){$ex=@exif_read_data($f['tmp_name']);$o=$ex['Orientation']??1;$im=match((int)$o){3=>imagerotate($im,180,0),6=>imagerotate($im,-90,0),8=>imagerotate($im,90,0),default=>$im};}
  $w=imagesx($im);$h=imagesy($im);$max=1600;if(max($w,$h)>$max){$r=$max/max($w,$h);$n=imagecreatetruecolor((int)round($w*$r),(int)round($h*$r));$bg=imagecolorallocate($n,255,255,255);imagefill($n,0,0,$bg);imagecopyresampled($n,$im,0,0,0,0,imagesx($n),imagesy($n),$w,$h);$im=$n;$w=imagesx($im);$h=imagesy($im);}
  else{$n=imagecreatetruecolor($w,$h);imagefill($n,0,0,imagecolorallocate($n,255,255,255));imagecopy($n,$im,0,0,0,0,$w,$h);$im=$n;}
  ob_start();imagejpeg($im,null,82);$raw=ob_get_clean();$mime='image/jpeg';
 }elseif($f['size']>1572864)return [null,'Foto terlalu besar untuk diproses server ini (maks 1,5 MB).'];
 if(env('CLOUDINARY_CLOUD')){$ref=cloud_upload($raw);if($ref)return [$ref,null];}
 $tok=bin2hex(random_bytes(12));
 try{q('INSERT INTO media(token,mime,size,width,height,data) VALUES(?,?,?,?,?,?)',[$tok,$mime,strlen($raw),$w,$h,$raw]);}catch(Throwable $x){return [null,'Penyimpanan foto belum siap (jalankan migrasi database).'];}
 return ['media:'.$tok,null];}
function cloud_upload(string $raw):?string{$c=env('CLOUDINARY_CLOUD');$tmp=tempnam(sys_get_temp_dir(),'eco');file_put_contents($tmp,$raw);$ts=time();$ch=curl_init("https://api.cloudinary.com/v1_1/$c/image/upload");
 curl_setopt_array($ch,[CURLOPT_POST=>1,CURLOPT_RETURNTRANSFER=>1,CURLOPT_TIMEOUT=>25,CURLOPT_POSTFIELDS=>['file'=>new CURLFile($tmp,'image/jpeg','foto.jpg'),'api_key'=>env('CLOUDINARY_KEY'),'timestamp'=>$ts,'signature'=>sha1("timestamp=$ts".env('CLOUDINARY_SECRET'))]]);
 $r=json_decode((string)curl_exec($ch),true);@unlink($tmp);return $r['secure_url']??null;}
function img_url(?string $ref):string{$ref=(string)$ref;if(str_starts_with($ref,'media:'))return '/media/'.substr($ref,6);if(preg_match('#^https://#',$ref))return $ref;return $ref===''?'':'/uploads/'.rawurlencode($ref);}
/* Normalisasi $_FILES['x'] (multiple) menjadi daftar berkas tunggal */
function files_of(string $k):array{$o=[];if(empty($_FILES[$k]))return $o;$f=$_FILES[$k];if(!is_array($f['name']))return $f['error']===UPLOAD_ERR_NO_FILE?[]:[$f];
 foreach($f['name'] as $i=>$n){if($f['error'][$i]===UPLOAD_ERR_NO_FILE)continue;$o[]=['name'=>$n,'type'=>$f['type'][$i],'tmp_name'=>$f['tmp_name'][$i],'error'=>$f['error'][$i],'size'=>$f['size'][$i]];}return $o;}

/* ---------- Laporan: tiket & alur status terpusat ---------- */
function new_ticket():string{for($i=0;$i<6;$i++){$t='ECO-'.date('Ymd').'-'.strtoupper(bin2hex(random_bytes(3)));if(!q('SELECT 1 FROM reports WHERE ticket=?',[$t])->fetch())return $t;}return 'ECO-'.date('YmdHis').'-'.strtoupper(bin2hex(random_bytes(2)));}
/* Ubah status + catat riwayat + notifikasi + audit. $by = user array (role admin|petugas). Melempar RuntimeException bila tidak sah. */
function set_report_status(int $rid,string $new,string $note,array $by,$lat=null,$lng=null):void{
 $r=q('SELECT id,ticket,status,user_id,title FROM reports WHERE id=?',[$rid])->fetch();if(!$r)throw new RuntimeException('Laporan tidak ditemukan.');
 $old=$r['status'];if(!in_array($new,STATUS,true))throw new RuntimeException('Status tidak dikenal.');
 if($old===$new)throw new RuntimeException('Status sudah '.$new.'.');
 $flow=$by['role']==='admin'?FLOW:PETUGAS_FLOW;if(!in_array($new,$flow[$old]??[],true))throw new RuntimeException("Perubahan status dari “$old” ke “$new” tidak diizinkan.");
 if($by['role']==='petugas'){$ok=q('SELECT 1 FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id WHERE ra.report_id=? AND o.user_id=?',[$rid,$by['id']])->fetch();if(!$ok)throw new RuntimeException('Laporan ini bukan tugas Anda.');}
 if(in_array($new,['Ditolak','Selesai'],true)&&mb_strlen($note)<10)throw new RuntimeException($new==='Ditolak'?'Alasan penolakan wajib diisi (min. 10 karakter).':'Catatan penyelesaian/berita acara wajib diisi (min. 10 karakter).');
 $lat=$lat!==null&&in_lampung($lat,$lng??0)?(float)$lat:null;$lng=$lat!==null?(float)$lng:null;
 tx(function()use($rid,$new,$note,$by,$lat,$lng){
  $x='';$p=[$new];if($new==='Diverifikasi'||$new==='Ditolak'){$x=',verified_by=?,verified_at=NOW()';$p[]=$by['id'];}if($new==='Selesai'){$x.=',resolved_at=NOW()';}if($new==='Dalam Proses'||$new==='Ditugaskan'||$new==='Menunggu'){$x.=',resolved_at=NULL';}
  $p[]=$rid;q("UPDATE reports SET status=?$x WHERE id=?",$p);
  q('INSERT INTO report_updates(report_id,user_id,status,note,lat,lng) VALUES(?,?,?,?,?,?)',[$rid,$by['id'],$new,mb_substr($note,0,1000)?:null,$lat,$lng]);});
 audit('report.status','report',$rid,"{$r['ticket']}: $old → $new".($note?" | ".mb_substr($note,0,200):''));
 $msg="Laporan {$r['ticket']} kini berstatus $new.";
 notify_user($r['user_id']?(int)$r['user_id']:null,$msg,'/cek?tiket='.$r['ticket'],'status');
 if($new==='Selesai')notify_role('admin',"Laporan {$r['ticket']} diselesaikan oleh {$by['name']}.",'/admin/laporan/'.$rid,'selesai');
 if($by['role']==='petugas'&&$new==='Dalam Proses')notify_role('admin',"{$by['name']} mulai menangani {$r['ticket']}.",'/admin/laporan/'.$rid,'status');}
function assign_report(int $rid,int $officerId,array $by):void{
 $r=q('SELECT ticket,status FROM reports WHERE id=?',[$rid])->fetch();$o=q('SELECT o.id,o.user_id,u.name FROM officers o JOIN users u ON u.id=o.user_id WHERE o.id=? AND u.is_active=1',[$officerId])->fetch();
 if(!$r||!$o)throw new RuntimeException('Laporan atau petugas tidak ditemukan.');
 if(!in_array($r['status'],['Diverifikasi','Ditugaskan'],true))throw new RuntimeException('Laporan harus diverifikasi sebelum ditugaskan.');
 tx(function()use($rid,$officerId){q('DELETE FROM report_assignments WHERE report_id=?',[$rid]);q('INSERT INTO report_assignments(report_id,officer_id) VALUES(?,?)',[$rid,$officerId]);});
 if($r['status']!=='Ditugaskan')set_report_status($rid,'Ditugaskan','Laporan ditugaskan kepada petugas lapangan.',$by);
 audit('report.assign','report',$rid,$r['ticket'].' → '.$o['name']);
 notify_user((int)$o['user_id'],"Penugasan baru: laporan {$r['ticket']}.",'/petugas/tugas/'.$rid,'tugas');}

/* ---------- Dataset SIPSN (satu-satunya sumber data timbulan sampah) ---------- */
function sipsn_all():array{static $c=null;if($c!==null)return $c;
 $r=q('SELECT tahun,periode,nama_provinsi p,nama_kabkota k,jml_timbulan_harian h,jml_timbulan_tahun t FROM waste_generation_sipsn ORDER BY tahun,nama_kabkota')->fetchAll();
 return $c=array_map(fn($x)=>['tahun'=>(int)$x['tahun'],'periode'=>(string)$x['periode'],'provinsi'=>$x['p'],'kabkota'=>$x['k'],'kode'=>WILAYAH[$x['k']]??null,'harian'=>(float)$x['h'],'tahunan'=>(float)$x['t']],$r);}
function sipsn_last_import():?array{try{return q("SELECT source,imported_at,version FROM sipsn_imports WHERE COALESCE(status,'applied')='applied' ORDER BY id DESC LIMIT 1")->fetch()?:null;}catch(Throwable $x){try{return q('SELECT source,imported_at FROM sipsn_imports ORDER BY id DESC LIMIT 1')->fetch()?:null;}catch(Throwable $y){return null;}}}
function sipsn_meta(array $rows):array{$cov=[];foreach($rows as $r)$cov[$r['tahun']][$r['kabkota']]=1;ksort($cov);
 $last=sipsn_last_import();
 $w=[];foreach(WILAYAH as $n=>$k)$w[]=['nama'=>$n,'kode'=>$k];
 return ['sumber'=>'Sistem Informasi Pengelolaan Sampah Nasional (SIPSN) - KLHK','provinsi'=>'Lampung','satuan'=>['harian'=>'ton/hari','tahunan'=>'ton/tahun'],'catatan_satuan'=>UNIT_NOTE,
  'tahun'=>array_map('intval',array_keys($cov)),'periode'=>array_values(array_unique(array_column($rows,'periode'))),'jumlah_baris'=>count($rows),
  'jumlah_wilayah_terdata'=>count(array_unique(array_column($rows,'kabkota'))),'jumlah_wilayah_provinsi'=>count(WILAYAH),
  'cakupan'=>array_map('count',$cov),'wilayah'=>$w,'import_terakhir'=>$last];}
function schema_version():int{try{return (int)q("SELECT COUNT(*) FROM schema_migrations")->fetchColumn();}catch(Throwable $x){return 0;}}
const SCHEMA_REQUIRED=2;
