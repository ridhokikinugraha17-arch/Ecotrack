<?php
/* Layout EcoTrack: shell 'pub' (navbar atas), 'app' (sidebar + topbar), 'auth' (split), 'bare'.
   Semua <script> inline memakai nonce CSP. Tidak ada onclick= inline; interaksi lewat data-atribut di app.js. */

function logo_svg(int $s=34):string{return '<svg width="'.$s.'" height="'.$s.'" viewBox="0 0 40 40" aria-hidden="true"><defs><linearGradient id="lg" x1="0" y1="0" x2="1" y2="1"><stop offset="0" stop-color="#A3E635"/><stop offset="1" stop-color="#10B981"/></linearGradient></defs><rect width="40" height="40" rx="11" fill="url(#lg)"/><path d="M11 27c0-10 6-15 18-15 0 10-5 16-15 16" fill="#14532D"/><path d="M13 29c3-6 7-9 12-11" stroke="#ECFDF5" stroke-width="2" fill="none" stroke-linecap="round"/></svg>';}
function icon($n):string{return '<i class="bi '.e($n).'" aria-hidden="true"></i>';}

/* Struktur menu navbar (satu sumber): item tunggal ['k','l','h','i'] atau grup dropdown ['k','l','i','c'=>[[key,href,label,icon,deskripsi]...]] */
function pub_menu():array{return [
 ['k'=>'home','l'=>'Beranda','h'=>'/','i'=>'bi-house-fill'],
 ['k'=>'dash','l'=>'Dashboard','h'=>'/dashboard','i'=>'bi-grid-1x2-fill'],
 ['k'=>'data','l'=>'Data','i'=>'bi-table','c'=>[['data','/sipsn','Data Timbulan Sampah','bi-table','Tabel data mentah SIPSN + ekspor'],['stat','/statistik','Statistik Tahunan','bi-bar-chart-line-fill','Tren dan perbandingan antar tahun']]],
 ['k'=>'peta','l'=>'Peta Persebaran','h'=>'/peta','i'=>'bi-map-fill'],
 ['k'=>'layanan','l'=>'Layanan','i'=>'bi-megaphone-fill','c'=>[['lapor','/lapor','Lapor','bi-megaphone-fill','Laporkan masalah lingkungan'],['cek','/cek','Cek Status Laporan','bi-search','Lacak laporan dengan nomor tiket'],['bank','/banksampah','Bank Sampah','bi-recycle','Cari bank sampah di sekitar Anda']]],
 ['k'=>'analisis','l'=>'Analisis','h'=>'/analisis','i'=>'bi-graph-up-arrow'],
 ['k'=>'info','l'=>'Informasi Lingkungan','h'=>'/lingkungan','i'=>'bi-tree-fill']];}
function pub_leaf_keys():array{$k=[];foreach(pub_menu() as $m){if(isset($m['c']))foreach($m['c'] as $c)$k[]=$c[0];else $k[]=$m['k'];}return $k;}
function pub_parent(string $leaf):string{foreach(pub_menu() as $m)if(isset($m['c'])&&in_array($leaf,array_column($m['c'],0),true))return $m['k'];return $leaf;}

/* Menu aktif navbar ditentukan otomatis dari URL yang sedang dibuka (satu sumber kebenaran untuk semua halaman).
   Mengembalikan kunci daun (mis. 'stat'); induk dropdown ikut menyala lewat pub_parent(). */
function pub_active(array $o=[]):string{
 $p=req_path();
 $map=['/'=>'home','/dashboard'=>'dash','/sipsn'=>'data','/statistik'=>'stat','/peta'=>'peta','/analisis'=>'analisis','/lapor'=>'lapor','/cek'=>'cek','/lingkungan'=>'info'];
 if(isset($map[$p]))return $map[$p];
 if(str_starts_with($p,'/banksampah'))return 'bank';
 $k=(string)($o['active']??'');$alias=['dash'=>'dash','stat'=>'stat'];$k=$alias[$k]??$k;
 return in_array($k,pub_leaf_keys(),true)&&!preg_match('#^/(admin|petugas|akun)#',$p)?$k:'';}

function nav_groups(?array $u):array{
 $g=[['Data & Analitik',[['dash','/dashboard','Dashboard','bi-grid-1x2-fill'],['data','/sipsn','Data Timbulan Sampah','bi-table'],['peta','/peta','Peta Persebaran','bi-map-fill'],['analisis','/analisis','Analisis Data','bi-graph-up-arrow'],['stat','/statistik','Statistik Tahunan','bi-bar-chart-line-fill']]],
 ['Layanan Masyarakat',[['lapor','/lapor','Laporkan Masalah','bi-megaphone-fill'],['cek','/cek','Cek Status Laporan','bi-search'],['bank','/banksampah','Bank Sampah','bi-recycle'],['info','/lingkungan','Informasi Lingkungan','bi-tree-fill']]]];
 if($u&&$u['role']==='admin')array_unshift($g,['Administrasi',[['a-home','/admin','Ringkasan Admin','bi-speedometer2'],['a-lap','/admin/laporan','Monitoring Laporan','bi-clipboard2-pulse-fill'],['a-bank','/admin/banksampah','Kelola Bank Sampah','bi-shop'],['a-fas','/admin/fasilitas','Fasilitas & Komposisi','bi-buildings-fill'],['a-sipsn','/admin/sipsn','Manajemen SIPSN','bi-database-fill-gear'],['a-dq','/admin/kualitas-data','Kualitas Data','bi-patch-check-fill'],['a-user','/admin/pengguna','Pengguna','bi-people-fill'],['a-audit','/admin/audit','Audit Log','bi-shield-check']]]);
 if($u&&$u['role']==='petugas')array_unshift($g,['Petugas Lapangan',[['p-home','/petugas','Tugas Saya','bi-clipboard2-check-fill']]]);
 if($u){$acc=['Akun',[['akun','/akun','Akun Saya','bi-person-circle']]];if($u['role']==='masyarakat')array_unshift($g,$acc);else array_splice($g,1,0,[$acc]);}
 return $g;}

function field_err(array $errs,string $k){return isset($errs[$k])?'<div class="field-err">'.e($errs[$k]).'</div>':'';}
function js(string $code){$GLOBALS['_js'][]=$code;}
function page_start(string $title,array $o=[]){
 $o+=['shell'=>'app','active'=>'','page'=>'','libs'=>[],'js'=>[],'desc'=>'EcoTrack Lampung — platform pemantauan sampah dan lingkungan Provinsi Lampung berbasis data SIPSN, peta spasial, dan pelaporan masyarakat.','h1'=>'','sub'=>'','filters'=>false,'solid'=>false,'nature'=>false,'bodyclass'=>'','actions'=>'','crumbs'=>null,'meta'=>''];
 $GLOBALS['_o']=$o;$GLOBALS['_js']=[];secure_headers();header('Content-Type: text/html; charset=utf-8');$priv=preg_match('#^/(admin|petugas|akun|login|daftar|lupa-sandi|reset-sandi)#',req_path());if($priv)header('X-Robots-Tag: noindex, nofollow');header('Cache-Control: '.($priv||preg_match('#^/(lapor|cek)#',req_path())?'private, no-store':'private, no-cache'));
 $u=user();$GLOBALS['_u']=$u;$v=ASSET_V;$sh=$o['shell'];
 $cls=trim(($sh==='app'?'panel-pg ':'').(in_array($sh,['pub','data','app','auth'],true)?'pub ':'').($sh==='data'?'data-pg ':'').($o['nature']?'has-nature ':'').$o['bodyclass']);
 ?><!doctype html><html lang="id"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1,viewport-fit=cover">
<title><?=e($title)?> | EcoTrack Lampung</title><meta name="description" content="<?=e($o['desc'])?>"><meta name="theme-color" content="#14532D">
<meta property="og:title" content="<?=e($title)?> | EcoTrack Lampung"><meta property="og:description" content="<?=e($o['desc'])?>"><meta property="og:type" content="website"><meta property="og:image" content="/assets/img/hutan.webp">
<link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 40 40'%3E%3Crect width='40' height='40' rx='11' fill='%2310B981'/%3E%3Cpath d='M11 27c0-10 6-15 18-15 0 10-5 16-15 16' fill='%2314532D'/%3E%3C/svg%3E">
<link rel="preload" href="/assets/vendor/fonts/plus-jakarta-sans-latin-400-normal.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/vendor/fonts/plus-jakarta-sans-latin-500-normal.woff2" as="font" type="font/woff2" crossorigin><link rel="preload" href="/assets/vendor/fonts/plus-jakarta-sans-latin-700-normal.woff2" as="font" type="font/woff2" crossorigin>
<?php if(!empty($o['dataset'])):?><link rel="preload" href="/sipsn?format=json" as="fetch" crossorigin="anonymous"><?php endif?>
<link rel="stylesheet" href="/assets/vendor/icons/bootstrap-icons.min.css?v=1.11.3">
<?php if(in_array('leaflet',$o['libs'])):?><link rel="stylesheet" href="/assets/vendor/leaflet/leaflet.css?v=1.9.4"><?php endif?>
<link rel="stylesheet" href="/assets/app.css?v=<?=$v?>"></head>
<body class="<?=e($cls)?>" data-page="<?=e($o['page'])?>" data-csrf="<?=e(csrf_safe())?>"><a class="skip" href="#main">Lewati ke konten</a>
<script nonce="<?=nonce()?>">try{if(localStorage.getItem('eco.side')==='1'&&innerWidth>1023)document.body.classList.add('collapsed')}catch(e){}</script>
<?php
 if($sh==='pub')pub_nav($u,$o);
 elseif($sh==='data'){pub_nav($u,['solid'=>true]+$o);data_open($u,$o);}
 elseif($sh==='app'){pub_nav($u,['solid'=>true]+$o);app_open($u,$o);}
 elseif($sh==='auth')pub_nav($u,['solid'=>true]+$o);
 else echo '<main id="main">';
}

/* Token CSRF untuk fetch(); hanya bila sesi sudah ada, agar halaman anonim tidak memaksa cookie */
function csrf_safe():string{if(session_status()===PHP_SESSION_ACTIVE||isset($_COOKIE[session_name()])){try{return csrf();}catch(Throwable $x){}}return '';}

/* ---- Komponen bersama panel (dipakai ketiga peran) ---- */
function role_label(string $r):string{return ['admin'=>'Administrator','petugas'=>'Petugas Lapangan','masyarakat'=>'Masyarakat'][$r]??ucfirst($r);}
function panel_label(string $r):string{return ['admin'=>'Panel Administrator','petugas'=>'Panel Petugas Lapangan','masyarakat'=>'Panel Masyarakat'][$r]??'Panel';}
function initials(string $n):string{$p=preg_split('/\s+/',trim($n))?:[];$a=mb_strtoupper(mb_substr($p[0]??'?',0,1));$b=count($p)>1?mb_strtoupper(mb_substr(end($p),0,1)):'';return $a.$b;}
function avatar_html(string $name,string $size=''):string{return '<span class="avatar'.($size?' avatar-'.$size:'').'" aria-hidden="true">'.e(initials($name)).'</span>';}
function crumbs_html(array $c):string{
 if(!$c)return '';$h='<nav class="crumbs" aria-label="Breadcrumb"><ol>';$n=count($c);
 foreach($c as $i=>[$l,$u]){$h.='<li'.($i===$n-1?' aria-current="page"':'').'>'.($u&&$i<$n-1?'<a href="'.e($u).'">'.e($l).'</a>':'<span>'.e($l).'</span>').'</li>';}
 return $h.'</ol></nav>';}
/* Kartu KPI bersama (akun, kualitas data, dll.) */
function kpi(string $label,$val,string $sub,string $tone=''):string{return '<div class="kpi'.($tone?' t-'.$tone:'').'"><div class="l">'.e($label).'</div><div class="v">'.e((string)$val).'</div><div class="s">'.e($sub).'</div></div>';}
function role_pill(string $r):string{return '<span class="role-pill role-'.e($r).'">'.icon(['admin'=>'bi-shield-lock-fill','petugas'=>'bi-person-badge-fill','masyarakat'=>'bi-people-fill'][$r]??'bi-person-fill').' '.e(role_label($r)).'</span>';}

function user_menu(?array $u,bool $dark=false):string{
 if(!$u)return '<a class="btn btn-glass btn-sm hide-m" href="/login">Masuk</a>';
 $home=home_for($u['role']);
 return '<div class="pn-user" data-menu><button class="top-user btn-ghost" type="button" data-menu-btn aria-haspopup="true" aria-expanded="false" style="border:0;background:none;cursor:pointer">'.avatar_html($u['name']).'<span class="lh-sm text-start"><b style="font-size:.82rem;color:inherit;display:block">'.e(mb_strimwidth($u['name'],0,22,'…')).'</b><small style="font-size:.68rem;opacity:.75">'.e(role_label($u['role'])).'</small></span></button>'
 .'<div class="menu" role="menu">'.($home!=='/akun'?'<a href="'.e($home).'">'.icon('bi-speedometer2').' Panel saya</a>':'').'<a href="/akun">'.icon('bi-person-gear').' Akun saya</a><hr><a href="/logout" data-logout>'.icon('bi-box-arrow-right').' Keluar</a></div></div>';}

/* Lonceng notifikasi (dipakai navbar global untuk pengguna yang sudah masuk) */
function notif_bell():string{
 return '<div class="pn-user pn-bell" data-menu><button class="icon-btn" type="button" data-menu-btn data-notif aria-label="Notifikasi" aria-haspopup="true" aria-expanded="false"><i class="bi bi-bell" aria-hidden="true"></i><span class="dot" hidden>0</span></button>'
 .'<div class="menu" style="min-width:320px" role="menu"><div class="notif-list" data-notif-list><div class="empty">Memuat…</div></div><hr><button type="button" data-notif-read>'.icon('bi-check2-all').' Tandai semua dibaca</button></div></div>';}

/* NAVBAR GLOBAL — satu-satunya sumber markup navbar publik. Dipakai shell 'pub' (beranda, bank sampah, lapor, cek, info, error)
   dan shell 'data' (dashboard, data, peta, analisis, statistik). Varian warna diatur CSS: transparan di atas hero,
   hijau gelap semi-transparan pada halaman terang ('solid') dan setelah halaman digulir ('scrolled'). */
function pub_nav(?array $u,array $o){$solid=!empty($o['solid'])?' solid':'';$act=pub_active($o);
 ?>
<a class="skip-link" href="#main">Lewati ke konten</a>
<header class="pub-nav<?=$solid?>" id="pubNav"><div class="pn-in">
 <a class="pn-brand" href="/" aria-label="EcoTrack Lampung — Beranda"><?=logo_svg(36)?><span><b>Eco<span>Track</span></b><small>Lampung</small></span></a>
 <nav class="pn-links" aria-label="Navigasi utama"><?php $actP=pub_parent($act);foreach(pub_menu() as $m):if(isset($m['c'])):$on=$actP===$m['k'];?>
  <div class="pn-dd" data-dd><button class="pn-dd-btn<?=$on?' on':''?>" type="button" aria-haspopup="true" aria-expanded="false"<?=$on?' aria-current="page"':''?>><?=e($m['l'])?> <i class="bi bi-chevron-down" aria-hidden="true"></i></button>
   <div class="pn-dd-menu" role="menu"><div class="pn-dd-card"><?php foreach($m['c'] as [$ck,$ch,$cl,$ci,$cd]):?><a role="menuitem" href="<?=$ch?>"<?=$act===$ck?' class="on" aria-current="page"':''?>><span class="di"><i class="bi <?=$ci?>"></i></span><span><b><?=e($cl)?></b><small><?=e($cd)?></small></span></a><?php endforeach?></div></div></div>
  <?php else:?><a href="<?=$m['h']?>"<?=$act===$m['k']?' class="on" aria-current="page"':''?>><?=e($m['l'])?></a><?php endif;endforeach?></nav>
 <div class="pn-act">
  <?php if($u):?><a class="btn btn-lime btn-sm hide-m" href="/lapor"><?=icon('bi-megaphone-fill')?> Buat Laporan</a><?=notif_bell()?><?=user_menu($u)?>
  <?php else:?><a class="btn btn-glass btn-sm hide-m" href="/login">Masuk</a><a class="btn btn-lime btn-sm" href="/lapor"><?=icon('bi-megaphone-fill')?> <span class="hide-m">Buat </span>Laporan</a><?php endif?>
  <button class="icon-btn pn-burger" type="button" id="pnBurger" aria-label="Buka menu" aria-controls="pnMenu" aria-expanded="false"><i class="bi bi-list"></i></button>
 </div></div>
 <div class="pn-menu" id="pnMenu"><?php foreach(pub_menu() as $m):if(isset($m['c'])):?><div class="pm-h"><?=e($m['l'])?></div><?php foreach($m['c'] as [$ck,$ch,$cl,$ci]):?><a class="l<?=$act===$ck?' on':''?>" href="<?=$ch?>"<?=$act===$ck?' aria-current="page"':''?>><?=icon($ci)?> <?=e($cl)?></a><?php endforeach;else:?><a class="l<?=$act===$m['k']?' on':''?>" href="<?=$m['h']?>"<?=$act===$m['k']?' aria-current="page"':''?>><?=icon($m['i'])?> <?=e($m['l'])?></a><?php endif;endforeach?>
  <div class="btns"><?php if($u):?><a class="btn btn-lime" href="<?=e(home_for($u['role']))?>">Panel saya</a><a class="btn btn-glass" href="/logout" data-logout>Keluar</a><?php else:?><a class="btn btn-lime" href="/login">Masuk</a><a class="btn btn-glass" href="/daftar">Daftar akun</a><?php endif?></div></div>
</header><main id="main" class="pub-main<?=!empty($o['solid'])?' pad':''?>">
<?php }

/* Pembuka konten halaman data: sub-navigasi, flash, judul, filter. Navbar-nya tetap pub_nav() yang sama. */
function data_open(?array $u,array $o){
 if($o['nature'])echo '<div class="nature" aria-hidden="true"><i data-bg="/assets/img/hutan.webp"></i><i data-bg="/assets/img/jalur-hutan.webp"></i><i data-bg="/assets/img/mangrove.webp"></i></div>';
 echo '<div class="eco-content data-content">';
 foreach(flashes() as [$t,$m])echo '<div class="alert alert-'.e($t).'" role="alert"><i class="bi bi-'.($t==='success'?'check-circle-fill':($t==='danger'?'exclamation-octagon-fill':'info-circle-fill')).'"></i><div>'.e($m).'</div></div>';
 if($o['h1']){echo '<div class="page-head"><div class="ph-row"><div><h1>'.e($o['h1']).'</h1>'.($o['sub']?'<p>'.e($o['sub']).'</p>':'').($o['meta']?'<div class="ph-meta">'.$o['meta'].'</div>':'').'</div>'.$o['actions'].'</div></div>';}
 echo '<div id="ecoNotice" role="status" aria-live="polite"></div>';
 if($o['filters'])filter_bar();}

/* Footer publik (dipakai shell 'pub' dan 'data') */
function pub_footer(){?>
 <footer class="pub-foot"><div class="pf-grid">
  <div><a class="pn-brand" href="/" style="margin-bottom:.8rem"><?=logo_svg(38)?><span><b>Eco<span>Track</span></b><small>Lampung</small></span></a><p>Platform data lingkungan Provinsi Lampung: memantau timbulan sampah, memetakan fasilitas, dan menghubungkan warga dengan petugas.</p></div>
  <div><h4>Jelajahi</h4><a href="/dashboard">Dashboard</a><a href="/sipsn">Data Timbulan Sampah</a><a href="/peta">Peta Persebaran</a><a href="/statistik">Statistik Tahunan</a><a href="/analisis">Analisis Data</a></div>
  <div><h4>Layanan</h4><a href="/lapor">Buat Laporan</a><a href="/cek">Cek Status Laporan</a><a href="/banksampah">Direktori Bank Sampah</a><a href="/lingkungan">Informasi Lingkungan</a></div>
  <div><h4>Akun</h4><a href="/login">Masuk</a><a href="/daftar">Daftar</a><a href="/tentang">Tentang EcoTrack</a></div></div>
  <div class="pf-copy"><span>© <?=date('Y')?> EcoTrack Lampung. Seluruh angka bersumber dari basis data; ilustrasi foto bersifat dekoratif.</span><span>Data timbulan: SIPSN KLHK · Peta: Kemendagri &amp; OpenStreetMap</span></div></footer>
<?php }

/* Menu panel (horizontal, di bawah navbar global). Menu publik (Dashboard, Peta, dll.) sudah ada di navbar global,
   jadi bar ini hanya memuat menu khusus peran + Akun Saya. Sumber item tetap nav_groups() agar tidak ada menu yang hilang. */
function panel_items(?array $u):array{
 if(!$u)return [];
 $short=['a-home'=>'Ringkasan','a-lap'=>'Laporan','a-bank'=>'Bank Sampah','a-fas'=>'Fasilitas','a-sipsn'=>'SIPSN','a-dq'=>'Kualitas Data','a-user'=>'Pengguna','a-audit'=>'Audit Log','p-home'=>'Tugas Saya','akun'=>'Akun Saya'];
 $out=[];foreach(nav_groups($u) as [$gl,$its])if(in_array($gl,['Administrasi','Petugas Lapangan','Akun'],true))foreach($its as [$k,$h,$l,$ic])$out[]=[$k,$h,$short[$k]??$l,$ic,$l];
 if($u['role']==='masyarakat'){$out[]=['m-lapor','/lapor','Buat Laporan','bi-megaphone-fill','Buat laporan baru'];$out[]=['m-cek','/cek','Cek Status','bi-search','Cek status laporan'];}
 return $out;}
function panel_bar(?array $u,array $o):string{
 $it=panel_items($u);if(!$it)return '';
 $h='<nav class="panel-bar" aria-label="Menu '.e(strtolower(panel_label($u['role']))).'"><div class="pb-in"><span class="pb-ctx">'.e(panel_label($u['role'])).'</span><div class="pb-links" id="pbLinks">';
 foreach($it as [$k,$href,$lb,$ic,$title])$h.='<a class="pb-i'.($o['active']===$k?' on':'').'" href="'.e($href).'" title="'.e($title).'"'.($o['active']===$k?' aria-current="page"':'').'>'.icon($ic).'<span>'.e($lb).'</span></a>';
 return $h.'</div></div></nav>';}

function app_open(?array $u,array $o){
 /* Breadcrumb otomatis: Beranda / <Panel peran> / <halaman>, kecuali halaman menentukan sendiri ($o['crumbs']) */
 $c=$o['crumbs'];
 if($c===null&&$u&&$o['h1']){$home=in_array($o['active'],['a-home','p-home'],true);$c=[['Beranda','/'],[panel_label($u['role']),$home?null:home_for($u['role'])]];if(!$home)$c[]=[$o['h1'],null];}
 echo panel_bar($u,$o);?>
 <div class="eco-content panel-content">
 <?php foreach(flashes() as [$t,$m]):?><div class="alert alert-<?=e($t)?>" role="alert"><i class="bi bi-<?=$t==='success'?'check-circle-fill':($t==='danger'?'exclamation-octagon-fill':'info-circle-fill')?>"></i><div><?=e($m)?></div></div><?php endforeach?>
 <?=crumbs_html($c?:[])?>
 <?php if($o['h1']):?><div class="page-head"><div class="ph-row"><div><h1><?=e($o['h1'])?></h1><?php if($o['sub']):?><p><?=e($o['sub'])?></p><?php endif?><?=$o['meta']?'<div class="ph-meta">'.$o['meta'].'</div>':''?></div><?=$o['actions']?></div></div><?php endif?>
 <div id="ecoNotice" role="status" aria-live="polite"></div>
<?php if($o['filters'])filter_bar();
}

function filter_bar(){?>
<section class="filter-bar" id="ecoFilters" aria-label="Filter data">
 <div class="fb-item"><label for="fTahun">Tahun</label><select id="fTahun" class="form-select form-select-sm"><option>Memuat…</option></select></div>
 <div class="fb-item"><label for="fKab">Kabupaten/Kota</label><select id="fKab" class="form-select form-select-sm"><option>Memuat…</option></select></div>
 <form class="fb-item fb-search" id="ecoSearch" role="search"><label for="ecoQ">Cari wilayah</label><div class="fb-sbox"><i class="bi bi-search" aria-hidden="true"></i><input id="ecoQ" class="form-control form-control-sm" type="search" placeholder="Cari kabupaten/kota…" aria-label="Cari kabupaten/kota" maxlength="60" autocomplete="off"></div></form>
 <button class="btn btn-outline-success btn-sm" id="fReset" type="button"><i class="bi bi-arrow-counterclockwise"></i> Atur ulang</button>
 <div class="fb-grow fb-info" id="fInfo" aria-live="polite"></div>
</section>
<?php }

function page_end(){$o=$GLOBALS['_o']??[];$sh=$o['shell']??'app';$v=ASSET_V;$N=nonce();
 if($sh==='app'):?>
 </div></main>
 <?php pub_footer()?>
<?php elseif($sh==='pub'):?>
 </main>
 <?php pub_footer()?>
<?php elseif($sh==='data'):?>
 <aside class="data-src" aria-label="Sumber data dan catatan"><div><b>Sumber data</b><p>Sistem Informasi Pengelolaan Sampah Nasional (SIPSN), batas wilayah Kemendagri, dan laporan masyarakat.</p></div><div><b>Catatan</b><p><?=e(UNIT_NOTE)?></p></div></aside>
 </div></main>
 <?php pub_footer()?>
<?php else:?></main><?php endif;
 echo '<div class="toasts" id="toasts" aria-live="polite" role="status"></div><div class="scrim" id="scrim"></div>';
 $L=$o['libs']??[];
 if(in_array('leaflet',$L))echo '<script defer src="/assets/vendor/leaflet/leaflet.js?v=1.9.4"></script>';
 if(in_array('chart',$L))echo '<script defer src="/assets/vendor/chartjs/chart.umd.min.js?v=4.4.3"></script>';
 echo '<script defer src="/assets/js/app.js?v='.$v.'"></script>';
 if(!empty($o['dataset']))echo '<script defer src="/assets/js/eco.js?v='.$v.'"></script>';
 foreach(($o['js']??[]) as $f)echo '<script defer src="/assets/js/'.e($f).'?v='.$v.'"></script>';
 foreach($GLOBALS['_js']??[] as $c)echo '<script nonce="'.$N.'">'.$c.'</script>';
 echo '</body></html>';}

/* ---------- Pembantu daftar: query string & paginasi server-side ---------- */
function qs(array $o,array $base=null):string{$b=$base??$_GET;unset($b['__p']);$m=array_filter($o+$b,fn($v)=>$v!==''&&$v!==null);return $m?'?'.http_build_query($m):'?';}
function pager(int $total,int $per,int $pg,string $path):string{$pages=max(1,(int)ceil($total/$per));if($pages<=1)return '';$h='<nav class="tbl-foot" aria-label="Halaman"><small class="text-muted">'.nf($total).' data · halaman '.$pg.' dari '.$pages.'</small><ul class="pagination">';
 $link=fn($i,$l,$c='')=>'<li class="page-item'.$c.'"><a class="page-link" href="'.e($path.qs(['hal'=>$i>1?$i:null])).'">'.$l.'</a></li>';
 $h.=$link(max(1,$pg-1),'‹',$pg<=1?' disabled':'');$from=max(1,$pg-2);$to=min($pages,$pg+2);if($from>1)$h.=$link(1,'1').($from>2?'<li class="page-item disabled"><span class="page-link">…</span></li>':'');
 for($i=$from;$i<=$to;$i++)$h.=$link($i,(string)$i,$i===$pg?' active':'');if($to<$pages)$h.=($to<$pages-1?'<li class="page-item disabled"><span class="page-link">…</span></li>':'').$link($pages,(string)$pages);
 return $h.$link(min($pages,$pg+1),'›',$pg>=$pages?' disabled':'').'</ul></nav>';}
function page_no():int{return max(1,(int)($_GET['hal']??1));}
