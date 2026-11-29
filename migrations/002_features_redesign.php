<?php
/* Fitur redesign: audit log, media, reset password, rate-limit, notifikasi lengkap, bank sampah lengkap,
   fasilitas (TPA/TPS3R), komposisi sampah, versioning impor SIPSN, GPS/foto lapangan, indeks.
   ADITIF: hanya menambah tabel/kolom/indeks. Data lama tidak disentuh. */
return ['up'=>function(PDO $d){
 /* users */
 add_col($d,'users','is_active','TINYINT(1) NOT NULL DEFAULT 1');
 add_col($d,'users','last_login_at','DATETIME NULL');
 /* reports */
 add_col($d,'reports','urgency',"ENUM('rendah','sedang','tinggi') NOT NULL DEFAULT 'sedang'");
 add_col($d,'reports','verified_by','INT NULL');
 add_col($d,'reports','verified_at','DATETIME NULL');
 add_col($d,'reports','resolved_at','DATETIME NULL');
 add_idx($d,'reports','idx_reports_status','status');
 add_idx($d,'reports','idx_reports_created','created_at');
 add_idx($d,'locations','idx_loc_kab','kabupaten');
 /* foto lapangan & GPS petugas */
 add_col($d,'report_images','kind',"ENUM('laporan','lapangan') NOT NULL DEFAULT 'laporan'");
 add_col($d,'report_images','uploaded_by','INT NULL');
 add_col($d,'report_images','created_at','TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP');
 add_col($d,'report_updates','lat','DECIMAL(10,7) NULL');
 add_col($d,'report_updates','lng','DECIMAL(10,7) NULL');
 /* notifikasi */
 add_col($d,'notifications','link','VARCHAR(190) NULL');
 add_col($d,'notifications','kind','VARCHAR(20) NULL');
 add_col($d,'notifications','is_read','TINYINT(1) NOT NULL DEFAULT 0');
 add_idx($d,'notifications','idx_notif_user','user_id,is_read,id');
 /* bank sampah */
 add_col($d,'waste_banks','kecamatan','VARCHAR(60) NULL');
 add_col($d,'waste_banks','services','VARCHAR(255) NULL');
 add_col($d,'waste_banks','description','TEXT NULL');
 add_col($d,'waste_banks','photo','VARCHAR(255) NULL');
 add_col($d,'waste_banks','status',"ENUM('Buka','Tutup Sementara','Nonaktif') NOT NULL DEFAULT 'Buka'");
 add_col($d,'waste_banks','updated_at','TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
 $d->exec("UPDATE waste_banks SET status='Nonaktif' WHERE active=0 AND status='Buka'");
 add_idx($d,'waste_banks','idx_wb_kab','kabupaten,kecamatan');
 /* SIPSN: versioning impor */
 add_col($d,'sipsn_imports','version','INT NULL');
 add_col($d,'sipsn_imports','rows_new','INT NULL');
 add_col($d,'sipsn_imports','rows_updated','INT NULL');
 add_col($d,'sipsn_imports','rows_unchanged','INT NULL');
 add_col($d,'sipsn_imports','checksum','CHAR(64) NULL');
 add_col($d,'sipsn_imports','status',"VARCHAR(12) NOT NULL DEFAULT 'applied'");
 add_col($d,'sipsn_imports','note','VARCHAR(255) NULL');
 add_col($d,'waste_generation_sipsn','updated_at','TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP');
 add_col($d,'waste_generation_sipsn','source_import_id','INT NULL');
 mk($d,'sipsn_changes',"CREATE TABLE sipsn_changes(id BIGINT AUTO_INCREMENT PRIMARY KEY,import_id INT NOT NULL,tahun SMALLINT NOT NULL,periode VARCHAR(10) NOT NULL,nama_kabkota VARCHAR(80) NOT NULL,action ENUM('insert','update') NOT NULL,old_harian DECIMAL(14,4) NULL,old_tahunan DECIMAL(16,4) NULL,old_provinsi VARCHAR(60) NULL,new_harian DECIMAL(14,4) NOT NULL,new_tahunan DECIMAL(16,4) NOT NULL,INDEX idx_chg_import(import_id),INDEX idx_chg_key(tahun,nama_kabkota))");
 /* audit log (tanpa FK agar jejak tetap ada walau pengguna dihapus) */
 mk($d,'audit_log',"CREATE TABLE audit_log(id BIGINT AUTO_INCREMENT PRIMARY KEY,user_id INT NULL,user_name VARCHAR(100) NULL,role VARCHAR(20) NULL,action VARCHAR(40) NOT NULL,entity VARCHAR(40) NULL,entity_id VARCHAR(40) NULL,detail TEXT NULL,ip VARCHAR(45) NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,INDEX idx_audit_created(created_at),INDEX idx_audit_action(action),INDEX idx_audit_user(user_id))");
 /* media (foto tersimpan di DB bila Cloudinary tidak dikonfigurasi). token acak mencegah penebakan URL berurutan. */
 mk($d,'media',"CREATE TABLE media(id INT AUTO_INCREMENT PRIMARY KEY,token CHAR(24) NOT NULL UNIQUE,mime VARCHAR(40) NOT NULL,size INT NOT NULL,width SMALLINT NULL,height SMALLINT NULL,data MEDIUMBLOB NOT NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP)");
 /* reset sandi: hanya hash token disimpan */
 mk($d,'password_resets',"CREATE TABLE password_resets(id INT AUTO_INCREMENT PRIMARY KEY,user_id INT NOT NULL,token_hash CHAR(64) NOT NULL UNIQUE,expires_at DATETIME NOT NULL,used_at DATETIME NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,ip VARCHAR(45) NULL,FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE)");
 mk($d,'rate_limits',"CREATE TABLE rate_limits(k CHAR(40) NOT NULL,ts INT NOT NULL,INDEX idx_rl(k,ts))");
 /* fasilitas pengolahan: dibuat KOSONG; diisi admin dari sumber resmi (tidak ada data karangan) */
 mk($d,'facilities',"CREATE TABLE facilities(id INT AUTO_INCREMENT PRIMARY KEY,kind ENUM('TPA','TPST','TPS3R','RDF','Bank Sampah Induk','Lainnya') NOT NULL,name VARCHAR(140) NOT NULL,kabupaten VARCHAR(60) NULL,kecamatan VARCHAR(60) NULL,address VARCHAR(255) NULL,lat DECIMAL(10,7) NULL,lng DECIMAL(10,7) NULL,capacity_ton_day DECIMAL(10,2) NULL,operator VARCHAR(120) NULL,status ENUM('Beroperasi','Tidak Beroperasi','Dalam Pembangunan') NOT NULL DEFAULT 'Beroperasi',notes TEXT NULL,source VARCHAR(150) NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,updated_at TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,INDEX idx_fac_kind(kind),INDEX idx_fac_kab(kabupaten))");
 mk($d,'waste_composition',"CREATE TABLE waste_composition(id INT AUTO_INCREMENT PRIMARY KEY,tahun SMALLINT NOT NULL,wilayah VARCHAR(80) NOT NULL DEFAULT 'Provinsi Lampung',material VARCHAR(40) NOT NULL,persen DECIMAL(5,2) NOT NULL,source VARCHAR(150) NULL,created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,UNIQUE KEY uq_comp(tahun,wilayah,material))");
},'down'=>function(PDO $d){
 foreach(['waste_composition','facilities','rate_limits','password_resets','media','audit_log','sipsn_changes'] as $t){if(has_table($d,$t)){$d->exec("DROP TABLE `$t`");echo "  - tabel $t\n";}}
 foreach([['waste_generation_sipsn','source_import_id'],['waste_generation_sipsn','updated_at'],['sipsn_imports','note'],['sipsn_imports','status'],['sipsn_imports','checksum'],['sipsn_imports','rows_unchanged'],['sipsn_imports','rows_updated'],['sipsn_imports','rows_new'],['sipsn_imports','version'],
  ['waste_banks','updated_at'],['waste_banks','status'],['waste_banks','photo'],['waste_banks','description'],['waste_banks','services'],['waste_banks','kecamatan'],
  ['notifications','is_read'],['notifications','kind'],['notifications','link'],['report_updates','lng'],['report_updates','lat'],['report_images','created_at'],['report_images','uploaded_by'],['report_images','kind'],
  ['reports','resolved_at'],['reports','verified_at'],['reports','verified_by'],['reports','urgency'],['users','last_login_at'],['users','is_active']] as [$t,$c])drop_col($d,$t,$c);
}];
