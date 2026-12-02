<?php
/* Front controller tunggal. Seluruh URL diarahkan ke sini oleh vercel.json (hanya 1 function Vercel terpakai,
   sehingga batas 12 function paket Hobby tidak lagi menjadi kendala). Handler ada di api/_lib/pages/*.php. */
require __DIR__.'/_lib/core.php';

$path=(string)($_GET['__p']??parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH));unset($_GET['__p']);
$path='/'.trim(rawurldecode($path),'/');if(strlen($path)>200||preg_match('/[\x00-\x1F]/',$path)){http_response_code(400);exit('Bad request');}
$GLOBALS['REQ_PATH']=$path;
$M=$_SERVER['REQUEST_METHOD']??'GET';
if(in_array($path,['/register','/signup'],true))redirect('/daftar',301); /* URL lama (v2) */

/* [pola regex, berkas, fungsi, metode yang diizinkan] */
const ROUTES=[
 ['/','public','h_home'],['/dashboard','analytics','h_dashboard'],['/sipsn','analytics','h_sipsn'],['/analisis','analytics','h_analisis'],['/statistik','analytics','h_statistik'],['/peta','analytics','h_peta'],
 ['/lingkungan','public','h_info'],['/tentang','public','h_info'],
 ['/banksampah','bank','h_bank_list'],['/banksampah/(\d+)','bank','h_bank_detail'],
 ['/lapor','report','h_lapor',['GET','POST']],['/cek','report','h_cek'],['/media/([a-f0-9]{24})','report','h_media'],
 ['/login','auth','h_login',['GET','POST']],['/daftar','auth','h_register',['GET','POST']],['/lupa-sandi','auth','h_forgot',['GET','POST']],['/reset-sandi','auth','h_reset',['GET','POST']],['/logout','auth','h_logout',['GET','POST']],['/akun','auth','h_account',['GET','POST']],
 ['/admin','admin','h_admin_home'],['/admin/laporan','admin','h_admin_reports'],['/admin/laporan/(\d+)','admin','h_admin_report',['GET','POST']],
 ['/admin/banksampah','admin_data','h_admin_banks',['GET','POST']],['/admin/banksampah/(baru|\d+)','admin_data','h_admin_bank_form',['GET','POST']],
 ['/admin/fasilitas','admin_data','h_admin_facilities',['GET','POST']],['/admin/sipsn','sipsn_admin','h_admin_sipsn',['GET','POST']],['/admin/kualitas-data','sipsn_admin','h_admin_dq'],
 ['/admin/pengguna','admin','h_admin_users',['GET','POST']],['/admin/audit','admin','h_admin_audit'],
 ['/petugas','petugas','h_petugas_home'],['/petugas/tugas/(\d+)','petugas','h_petugas_task',['GET','POST']],
 ['/api/notifikasi','api','h_api_notif',['GET','POST']],['/api/peta/laporan','api','h_api_map_reports'],['/api/banksampah','api','h_api_banks'],['/api/fasilitas','api','h_api_facilities'],
 ['/api/komposisi','api','h_api_composition'],['/api/health','api','h_api_health'],['/api/admin/laporan','api','h_api_admin_reports'],['/export/laporan.csv','api','h_export_reports_csv'],['/export/spasial.geojson','api','h_export_geojson'],
];
try{
 foreach(ROUTES as $r){
  if(!preg_match('#^'.$r[0].'$#',$path,$m))continue;
  if(!in_array($M,$r[3]??['GET','HEAD'],true)){header('Allow: '.implode(', ',$r[3]??['GET','HEAD']));http_response_code(405);exit('Metode tidak didukung');}
  require __DIR__.'/_lib/pages/'.$r[1].'.php';array_shift($m);$r[2]($m);
  if(ob_get_level())ob_end_flush();exit;
 }
 error_page(404,'Halaman tidak ditemukan','Alamat yang Anda buka tidak tersedia atau sudah dipindahkan.');
}catch(PDOException $x){
 error_log('[ecotrack] DB: '.$x->getMessage());
 $miss=str_contains($x->getMessage(),"doesn't exist")||str_contains($x->getMessage(),'Unknown column');
 error_page(503,$miss?'Database belum diperbarui':'Database tidak dapat diakses',$miss?'Struktur database belum sesuai. Administrator perlu menjalankan: php tools/migrate.php':'Periksa variabel lingkungan DB_* dan koneksi database, lalu muat ulang halaman.');
}catch(Throwable $x){
 error_log('[ecotrack] '.get_class($x).': '.$x->getMessage().' @'.$x->getFile().':'.$x->getLine());
 error_page(500,'Terjadi kesalahan','Server mengalami masalah saat memproses permintaan. Silakan coba lagi sebentar lagi.');
}
