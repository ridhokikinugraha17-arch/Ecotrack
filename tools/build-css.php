<?php
/* Gabungkan assets-src/css/*.css -> public/assets/app.css (minify ringan). Jalankan: php tools/build-css.php
   Hasil di-commit, jadi Vercel tidak membutuhkan langkah build. */
$src=glob(__DIR__.'/../assets-src/css/*.css');sort($src);$o='';
foreach($src as $f){$c=file_get_contents($f);
 $c=preg_replace('~/\*.*?\*/~s','',$c);            // komentar
 $c=preg_replace('~\s+~',' ',$c);                 // spasi
 $c=preg_replace('~\s*([{};,>])\s*~','$1',$c);    // sekitar tanda
 $c=preg_replace('~;}~','}',$c);
 $o.=trim($c)."\n";}
file_put_contents(__DIR__.'/../public/assets/app.css',$o);
printf("app.css: %d KB dari %d berkas\n",strlen($o)/1024,count($src));
