<?php
/* Pemasangan database baru. Jalankan SEKALI dari komputer Anda (bukan di Vercel); atur DB_* dulu.
     php tools/install.php                    -> skema (migrasi) + 1 akun admin (ADMIN_EMAIL, ADMIN_PASSWORD atau acak)
     php tools/install.php --demo             -> + data DEMO: 3 akun contoh, laporan & bank sampah contoh (bertanda is_demo), dataset SIPSN
     php tools/install.php --sipsn            -> + hanya dataset SIPSN 2021–2025 (tools/sipsn.sql)
   Kata sandi TIDAK pernah dibakukan: bila tidak diberikan lewat ENV, dibuat acak dan ditampilkan SEKALI di layar. */
require __DIR__.'/migrate.php'; /* hanya memuat helper + mdb() */
$d=mdb();$demo=in_array('--demo',$argv);$sip=$demo||in_array('--sipsn',$argv);
$d->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version VARCHAR(40) PRIMARY KEY,applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$done=$d->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);$files=glob(__DIR__.'/../migrations/*.php');sort($files);
foreach($files as $f){$v=basename($f,'.php');if(in_array($v,$done))continue;echo "Migrasi $v ...\n";$m=require $f;$m['up']($d);$d->prepare('INSERT INTO schema_migrations(version) VALUES(?)')->execute([$v]);}
$rnd=fn()=>getenv('DEMO_PASSWORD')?:substr(str_replace(['+','/','='],'',base64_encode(random_bytes(12))),0,11).'7a'; /* DEMO_PASSWORD: HANYA untuk pengujian otomatis lokal */
$out=[];
$has=fn($em)=>(bool)$d->query("SELECT 1 FROM users WHERE email=".$d->quote($em))->fetch();
$mk=function($name,$em,$role,$pw)use($d,&$out,$has){if($has($em)){echo "  (lewati, sudah ada: $em)\n";return null;}$d->prepare('INSERT INTO users(name,email,password,role) VALUES(?,?,?,?)')->execute([$name,$em,password_hash($pw,PASSWORD_DEFAULT),$role]);$out[]=[$role,$em,$pw];return (int)$d->lastInsertId();};
$adminEmail=getenv('ADMIN_EMAIL')?:'admin@ecotrack.test';$adminPw=getenv('ADMIN_PASSWORD')?:$rnd();
if(!$demo){$mk('Administrator',$adminEmail,'admin',$adminPw);}
if($demo){
 if((int)$d->query('SELECT COUNT(*) FROM users')->fetchColumn()===0){ /* seed.sql merujuk user id 1..4 & officers 1..2 */
  $d->exec("ALTER TABLE users AUTO_INCREMENT=1");
  $mk('Admin EcoTrack',$adminEmail,'admin',$adminPw);$p1=$mk('Petugas Lapangan','petugas@ecotrack.test','petugas',$rnd());$p2=$mk('Petugas 2','petugas2@ecotrack.test','petugas',$rnd());$mk('Warga Demo','warga@ecotrack.test','masyarakat',$rnd());
  $d->exec("INSERT INTO officers(id,user_id,area) VALUES(1,$p1,'Bandar Lampung'),(2,$p2,'Lampung Selatan')");
  $d->exec(file_get_contents(__DIR__.'/seed.sql'));$d->exec("UPDATE waste_banks SET kecamatan=NULL WHERE is_demo=1");echo "Data demo dimuat.\n";
 }else echo "Data demo dilewati: tabel users sudah berisi.\n";
}
if($sip){if((int)$d->query('SELECT COUNT(*) FROM waste_generation_sipsn')->fetchColumn()===0){$d->exec(file_get_contents(__DIR__.'/sipsn.sql'));echo "Dataset SIPSN dimuat.\n";}else echo "Dataset SIPSN dilewati: tabel sudah berisi.\n";}
echo "\nSelesai.\n";
if($out){echo "\n=== AKUN YANG DIBUAT (catat sekarang; sandi tidak akan ditampilkan lagi) ===\n";foreach($out as [$r,$e,$p])printf("  %-11s %-28s %s\n",$r,$e,$p);echo "Ganti sandi lewat menu Akun setelah masuk pertama kali.\n";}
