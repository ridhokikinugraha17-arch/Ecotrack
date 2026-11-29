# PROJECT AUDIT — EcoTrack Lampung

Audit dilakukan sebelum satu baris pun source code diubah. Semua klaim di bawah berasal dari pembacaan
kode atau dari pengujian langsung di lingkungan lokal (PHP 8.3 + MariaDB 10.11). Setiap temuan diberi
status **TERUJI** (dijalankan) atau **DARI KODE** (dibaca, belum dijalankan).

---

## 1. Ringkasan temuan yang memengaruhi keputusan

| # | Temuan | Dampak |
|---|--------|--------|
| 1 | ZIP berisi **dua generasi aplikasi**: `api/`+`public/` di root (v1, dashboard petugas + bank sampah) dan folder `ev/` (v2, dashboard analitik SIPSN + semua fitur v1). `ev/` adalah commit terbaru (`3dce9d3`, 25 Nov 21:30). | **Basis redesign = `ev/`** (superset v1). v1 diarsipkan di `legacy-v1/`, tidak ikut deploy. |
| 2 | `vercel.json` di root menunjuk ke v1; `ev/README.md` menyebut "root = folder ini" untuk v2. Dari ZIP **tidak bisa diketahui** Root Directory mana yang aktif di Vercel Anda. | Hasil akhir dibuat sebagai project mandiri yang root-nya langsung bisa di-deploy. **Mohon cek Root Directory di Vercel** (lihat `DEPLOYMENT.md`). |
| 3 | Vercel Hobby membatasi **12 serverless function**. Riwayat git menunjukkan file sengaja dihapus/digabung agar muat (`register.php`, `logout.php`, `cek.php` digabung). | Menambah halaman satu-file-satu-endpoint tidak mungkin. Solusi: **satu front controller** (`api/index.php`) + handler di `api/_lib/`. |
| 4 | Vercel **tidak punya filesystem permanen**. Upload foto hanya jalan jika `CLOUDINARY_*` diisi; tanpa itu `save_img()` gagal **diam-diam** (foto dibuang, pelapor tidak diberi tahu). | Perlu penyimpanan foto yang selalu bekerja (lihat keputusan D4). |
| 5 | **Tidak ada kredensial database di ZIP** (baik, `.env` di-ignore). Database produksi Anda tidak bisa saya akses. | Saya tidak menyentuh data produksi. Semua migrasi dibuat **aditif & idempoten** dan dijalankan Anda. |
| 6 | Desain Stitch memuat **banyak angka karangan** (1.688.000 ton, 318 unit bank sampah, TPA Bakung 89%, "Dr. Hendra Wijaya", "Node v4.2 99,9%") yang **tidak ada di database**. Database hanya berisi: timbulan SIPSN (44 baris), laporan, bank sampah, pengguna. | Angka-angka itu **tidak boleh tampil sebagai data asli**. Elemen tanpa sumber data → empty state / input admin. Lihat `DESIGN_MAPPING.md`. |
| 7 | 8 foto di ZIP Stitch adalah **gambar buatan AI** (nama file berisi prompt, mis. "breathtaking_lush_tropical_rainforest…"), bukan foto dokumentasi nyata. Ukuran ±1,9 MB/file. | Boleh dipakai sebagai ilustrasi dekoratif; **tidak boleh** diberi keterangan seolah foto fasilitas/lokasi nyata. Akan dikompres ke WebP. |

---

## 2. Teknologi (TERUJI)

- **Backend:** PHP 8.x prosedural + PDO MySQL, runtime `vercel-php@0.9.0`.
- **Database:** MySQL/MariaDB-kompatibel (README menyarankan TiDB Cloud/Aiven). Sesi disimpan di tabel `sessions` (handler kustom `DbSess`).
- **Frontend:** Bootstrap 5.3 + Bootstrap Icons + Leaflet 1.9 + Chart.js 4.4 + SheetJS + jsPDF, **semua dari CDN**; font Plus Jakarta Sans dari Google Fonts.
- **Data flow v2:** `GET /sipsn?format=json` → satu array di browser → kartu, grafik, peta, tabel, insight dihitung client-side (`pages.js`, `eco.js`).
- **Peta:** Leaflet + `lampung-kabkota.geojson` (15 kab/kota, kode Kemendagri, 82 KB, MultiPolygon). **Dipertahankan.**
- **Build/lint/test:** tidak ada (`package.json`, composer, PHPUnit tidak ada). Pengujian yang tersedia hanya manual.

## 3. Struktur & routing v2 (`ev/`)

```
api/_lib/app.php   DB lazy, sesi, CSRF, helper, dataset SIPSN, layout sidebar
api/index.php      Dashboard analitik           api/lapor.php   Lapor + cek tiket
api/sipsn.php      Tabel + API JSON/CSV + import api/banksampah.php
api/peta.php       Choropleth + layer laporan   api/login.php   Login + logout
api/analisis.php   api/statistik.php             api/dashboard.php  Panel admin/petugas
api/info.php       Informasi + Tentang
```
10 endpoint + 1 lib = 11 berkas (batas 12). `vercel.json` memetakan URL bersih (`/lapor`, `/cek`, `/logout`, …) ke file.

## 4. Database

Skema sumber: `tools/database.sql` (12 tabel) + `waste_generation_sipsn`, `sipsn_imports`, `sessions` (dibuat otomatis).

| Tabel | PK | FK | Catatan |
|-------|----|----|---------|
| `users` | id | — | `email` UNIQUE; role ENUM(admin, petugas, masyarakat); bcrypt (`password_hash`) |
| `report_categories` | id | — | 8 kategori |
| `locations` | id | — | kabupaten, kecamatan, alamat, **lat/lng DECIMAL(10,7)** |
| `reports` | id | user_id→users (SET NULL), category_id, location_id | `ticket` UNIQUE; status ENUM 6 nilai; `is_demo` |
| `report_images` | id | report_id→reports (CASCADE) | kolom `file` = nama file lokal **atau URL Cloudinary** |
| `officers` | id | user_id→users (CASCADE), UNIQUE | `area` |
| `report_assignments` | id | report_id, officer_id (CASCADE) | |
| `report_updates` | id | report_id (CASCADE) | **riwayat status** (sudah ada, dipertahankan) |
| `waste_banks` | id | — | name, address, manager, phone, kabupaten, lat/lng, hours, active, is_demo |
| `waste_bank_categories` | id | waste_bank_id (CASCADE) | jenis sampah + harga/kg |
| `notifications` | id | user_id (CASCADE) | **praktis tidak pernah terisi** (lihat §6) |
| `waste_generation_sipsn` | id | — | UNIQUE(tahun, periode, nama_kabkota); DECIMAL harian/tahunan |
| `sipsn_imports` | id | — | log impor sederhana |
| `sessions` | id | — | INDEX(ts) |

**Index:** hanya PK + UNIQUE di atas; tidak ada index pada `reports.status`, `reports.created_at`, `locations.kabupaten`.
**Data baseline (TERUJI):** SIPSN 44 baris — 2021: 4 wilayah, 2022: 6, 2023: 12, 2024: 10, 2025: 12 (**cakupan tidak seragam**; total antartahun tidak sebanding). Laporan demo 8, bank sampah demo 4, pengguna demo 4.

**Tidak ada di database (diminta fitur Stitch/brief):** audit log, reset password, komposisi material, fasilitas (TPA/TPS3R/RDF), kapasitas pengolahan, volume terkelola, riwayat versi dataset, kecamatan/foto/jenis layanan bank sampah, data pengguna anggota bank sampah.

## 5. Hasil uji baseline v2 (TERUJI, sebelum perubahan apa pun)

- 12 rute publik + 5 aset → semua **HTTP 200** (<5 ms lokal); `/dashboard` tanpa login → 302 ke `/login`.
- `/sipsn?format=json` valid; login admin → `/dashboard` memuat 8 laporan demo; logout → sesi dihancurkan; akses ulang → 302; password salah → pesan error; 5 sesi tercatat di DB.
- Tidak ada error PHP di log server.

## 6. Temuan keamanan

| Sev. | Temuan | Status | Perbaikan |
|------|--------|--------|-----------|
| **Tinggi** | `dashboard.php`: `bindPopup('<b>'+r.title+…)` memasukkan judul laporan **publik anonim** sebagai HTML mentah → stored XSS terhadap admin/petugas saat klik marker. Pola sama di v1 `index.php`/`peta.php` (**publik**). | DARI KODE + PoC data masuk ke DB & JSON (`<img onerror>` tersimpan utuh). Eksekusi browser **belum teruji** (CDN Leaflet tak terjangkau di sandbox) — akan diuji ulang setelah library di-vendor. | Escape semua output popup; vendor library; CSP. |
| Sedang | Tidak ada pembatasan percobaan login (brute force). | DARI KODE | Throttle berbasis tabel DB per email+IP. |
| Sedang | Tidak ada rate-limit pada `/lapor` (hanya honeypot) → spam laporan. | DARI KODE | Throttle per IP. |
| Sedang | Tidak ada header keamanan (CSP, X-Frame-Options, Referrer-Policy, nosniff pada HTML). | DARI KODE | Kirim di `vercel.json` + `app.php`. |
| Sedang | `reports.user_id` selalu NULL untuk laporan anonim ⇒ `notifications` tidak pernah terkirim; petugas tidak diberi notifikasi penugasan. | DARI KODE | Notifikasi untuk admin (laporan baru) & petugas (penugasan). |
| Sedang | Tidak ada audit log; hapus laporan = hard delete tanpa jejak. | DARI KODE | Tabel `audit_log`. |
| Rendah | Akun demo `password123` dibuat `install.php`. | DARI KODE | Installer baru meminta/menghasilkan password acak; peringatan di docs. |
| Rendah | Sesi: cookie `Secure/HttpOnly/SameSite=Lax` sudah benar; `session_regenerate_id` saat login sudah ada. **Baik.** | DARI KODE | Dipertahankan. |
| Rendah | Query memakai prepared statement di seluruh kode; `$where` di panel petugas hanya menyisipkan `(int)`. **Baik.** | DARI KODE | Dipertahankan. |
| Info | Validasi upload memakai `getimagesize` + whitelist MIME + batas 1,2 MB. **Baik**, tapi nama file asli dibuang & EXIF/GPS tidak dibersihkan. | DARI KODE | Re-encode via GD (membuang EXIF & payload tersembunyi). |

## 7. Matriks fitur: brief vs project original

Legenda: ✅ ada dan berfungsi · 🟡 sebagian · ❌ belum ada · 🔌 butuh layanan eksternal

| Fitur | Status | Catatan |
|-------|:------:|---------|
| Data SIPSN: filter, cari, sort, paginasi, ekspor CSV/XLSX/PDF | ✅ | client-side dari JSON |
| Import SIPSN CSV (validasi, tanpa duplikat, upsert) | ✅ | tanpa pratinjau/versioning/XLSX |
| Preview import, deteksi duplikat vs DB, versioning, riwayat perubahan | ❌ | akan dibuat |
| Import XLSX | 🟡 | hanya script Python offline |
| Sinkronisasi API KLHK/SIPSN | 🔌 | tidak ada API resmi publik terdokumentasi; **tidak dibuat** |
| Dashboard analitik, tren, ranking, heatmap, insight otomatis | ✅ | dipertahankan, restyling |
| Perbandingan YoY wilayah sebanding | ✅ | |
| Komposisi material, kapasitas pengolahan, prediksi | ❌ | **tidak ada data & metode** → empty state + input admin (lihat mapping) |
| Peta choropleth + layer laporan | ✅ | |
| Layer TPA/TPS3R, layer bank sampah | ❌ | butuh tabel fasilitas; bank sampah sudah punya koordinat |
| Form laporan, nomor tiket, cek tiket, riwayat status | ✅ | |
| GPS browser, fallback manual, preview foto | ❌ | akan dibuat |
| Upload foto permanen | 🟡 | hanya via Cloudinary |
| Login / logout / role | ✅ | |
| Registrasi, lupa/reset password | ❌ | registrasi sengaja dialihkan di `vercel.json`; akan dibuat |
| 🔌 Kirim email reset | 🔌 | butuh SMTP/API email; arsitektur siap, aktif jika dikonfigurasi |
| Panel admin: laporan, disposisi, ubah status, hapus | ✅ | |
| Manajemen pengguna, audit log, pengaturan akun | ❌ | akan dibuat |
| CRUD bank sampah | 🟡 | hanya "tambah"; tanpa edit/hapus/foto/layanan |
| Dashboard petugas: tugas, status, GPS, foto lapangan, navigasi | 🟡 | status ✅; lainnya ❌ |
| Berita acara (BA) | ❌ | dibuat sederhana (catatan + foto + cetak) |
| Notifikasi | 🟡 | tabel ada, tidak terpakai |
| Export laporan CSV/Excel/PDF | 🟡 | hanya data SIPSN |
| QR scanner, WhatsApp, Google OAuth | 🔌 | **tidak dibuat** (tanpa kredensial) |

## 8. Keputusan arsitektur

- **D1 — Basis = `ev/`.** Semua fitur v1 sudah ada di sana.
- **D2 — Satu front controller.** `api/index.php` me-routing semua URL ke handler `api/_lib/pages/*.php`. Hanya 1 function Vercel terpakai, sehingga batas 12 tidak lagi menjadi kendala. Teknologi tetap PHP + MySQL.
- **D3 — Design system sendiri berbasis CSS variables**, bukan menyalin Tailwind CDN dari Stitch (Tailwind CDN dilarang untuk produksi, lambat, dan melanggar kebutuhan token terpusat). Bootstrap dihapus; library (Leaflet, Chart.js, ikon, font) **di-vendor lokal** sehingga tidak bergantung CDN dan bisa diuji.
- **D4 — Foto: Cloudinary bila dikonfigurasi, jika tidak disimpan di database** (tabel `media`, MEDIUMBLOB, di-re-encode & dikecilkan, dilayani lewat `/media/{id}`). Dengan begitu upload **selalu berfungsi** di Vercel tanpa layanan tambahan; batas ukuran dijaga kecil.
- **D5 — Migrasi PHP bergaris-versi** (`tools/migrate.php`, tabel `schema_migrations`) yang mengecek `information_schema` sebelum `ALTER`, karena `ADD COLUMN IF NOT EXISTS` tidak didukung MySQL 8/TiDB. Setiap migrasi punya `down()`.
- **D6 — Data yang tidak punya sumber tidak dikarang.** Fitur dibuat lengkap (skema + form input admin + tampilan) tetapi menampilkan "Belum ada data" sampai diisi.

---

## 9. Status temuan setelah implementasi

| Temuan | Status |
|--------|--------|
| XSS via popup peta (judul laporan publik) | **Diperbaiki.** Semua output di-escape/`JSON_HEX_TAG`; uji browser: judul PoC `</script><img onerror=alert(1)>` tersimpan di database dan tampil sebagai teks biasa di peta publik, dashboard, dashboard admin; tidak ada dialog yang terpicu. (Eksekusi eksploit pada kode *lama* tidak dibuktikan di browser — hanya dari pembacaan kode.) |
| Brute force login | **Diperbaiki** (throttle teruji: blokir pada percobaan ke-7, sandi benar tetap diblokir) |
| Spam laporan | **Diperbaiki** (honeypot + 6 laporan/jam/IP, teruji) |
| Header keamanan | **Diperbaiki** (CSP nonce, XFO, nosniff, referrer, permissions, HSTS) |
| Notifikasi tidak terkirim | **Diperbaiki** (admin & petugas & pelapor yang memiliki akun) |
| Audit log | **Ditambahkan** |
| Foto hilang diam-diam tanpa Cloudinary | **Diperbaiki** (fallback database + pesan galat; foto di-re-encode) |
| Akun demo `password123` | **Diperbaiki** (installer: sandi acak/ENV; `DEMO_PASSWORD` hanya untuk uji) |
| Batas 12 function Vercel | **Diatasi** (1 function) |
| Dua generasi kode / Root Directory ambigu | **Perlu konfirmasi Anda** — lihat DEPLOYMENT_VERCEL.md §0 |
