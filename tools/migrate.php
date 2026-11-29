<?php
/* Runner migrasi EcoTrack. Jalankan dari komputer Anda (bukan di Vercel), atur DB_* dulu:
     php tools/migrate.php            -> terapkan semua migrasi yang belum dijalankan
     php tools/migrate.php status     -> lihat status
     php tools/migrate.php down       -> batalkan migrasi TERAKHIR (rollback; menghapus data fitur baru!)
   Aman dijalankan berulang kali (idempoten) dan TIDAK menghapus tabel/data lama pada arah "up". */
$e=fn($k,$d='')=>getenv($k)!==false?getenv($k):$d;
function mdb():PDO{static $p=null;if($p)return $p;$e=fn($k,$d='')=>getenv($k)!==false?getenv($k):$d;
 $o=[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC];
 if($e('DB_SSL'))$o[PDO::MYSQL_ATTR_SSL_CA]=$e('DB_SSL_CA','/etc/ssl/certs/ca-certificates.crt');
 return $p=new PDO('mysql:host='.$e('DB_HOST','localhost').';port='.$e('DB_PORT',3306).';dbname='.$e('DB_NAME','ecotrack').';charset=utf8mb4',$e('DB_USER','root'),$e('DB_PASS'),$o);}
/* ---- helper skema (dipakai berkas migrasi) ---- */
function has_table(PDO $d,string $t):bool{$s=$d->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?');$s->execute([$t]);return (bool)$s->fetchColumn();}
function has_col(PDO $d,string $t,string $c):bool{$s=$d->prepare('SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name=? AND column_name=?');$s->execute([$t,$c]);return (bool)$s->fetchColumn();}
function has_idx(PDO $d,string $t,string $i):bool{$s=$d->prepare('SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema=DATABASE() AND table_name=? AND index_name=?');$s->execute([$t,$i]);return (bool)$s->fetchColumn();}
function add_col(PDO $d,string $t,string $c,string $def){if(has_table($d,$t)&&!has_col($d,$t,$c)){$d->exec("ALTER TABLE `$t` ADD COLUMN `$c` $def");echo "  + $t.$c\n";}}
function drop_col(PDO $d,string $t,string $c){if(has_col($d,$t,$c)){$d->exec("ALTER TABLE `$t` DROP COLUMN `$c`");echo "  - $t.$c\n";}}
function add_idx(PDO $d,string $t,string $i,string $cols){if(has_table($d,$t)&&!has_idx($d,$t,$i)){$d->exec("ALTER TABLE `$t` ADD INDEX `$i` ($cols)");echo "  + index $t.$i\n";}}
function mk(PDO $d,string $t,string $sql){if(!has_table($d,$t)){$d->exec($sql);echo "  + tabel $t\n";}}

if(realpath($_SERVER['SCRIPT_FILENAME']??'')!==__FILE__)return; /* di-include saja = hanya helper */
$cmd=$argv[1]??'up';$d=mdb();
$d->exec('CREATE TABLE IF NOT EXISTS schema_migrations(version VARCHAR(40) PRIMARY KEY,applied_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)');
$files=glob(__DIR__.'/../migrations/*.php');sort($files);
$done=$d->query('SELECT version FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
if($cmd==='status'){foreach($files as $f){$v=basename($f,'.php');printf("%-34s %s\n",$v,in_array($v,$done)?'terapkan':'BELUM');}exit;}
if($cmd==='down'){$last=end($done);if(!$last){echo "Tidak ada migrasi.\n";exit;}$m=require __DIR__."/../migrations/$last.php";echo "Rollback $last ...\n";$m['down']($d);$d->prepare('DELETE FROM schema_migrations WHERE version=?')->execute([$last]);echo "Selesai.\n";exit;}
$n=0;foreach($files as $f){$v=basename($f,'.php');if(in_array($v,$done))continue;echo "Terapkan $v ...\n";$m=require $f;$m['up']($d);$d->prepare('INSERT INTO schema_migrations(version) VALUES(?)')->execute([$v]);$n++;}
echo $n?"Selesai: $n migrasi diterapkan.\n":"Database sudah terbaru.\n";
