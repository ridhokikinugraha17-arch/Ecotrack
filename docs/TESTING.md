# Pengujian

Dijalankan pada **database bersih** (`tools/install.php --demo`) dengan kode final: `bash tests/run_all.sh`
(lint → build CSS → DB bersih → uji curl → uji browser → sapuan responsif).
Lingkungan uji: PHP 8.3, MariaDB 10.11, Chromium (Playwright), `php -S` multi-worker.

## Ringkasan hasil

| Rangkaian | Lulus | Gagal | Cakupan |
|-----------|:----:|:----:|---------|
| `smoke_auth_report.sh` | 26 | 0 | registrasi (+negatif, CSRF), login/logout, open-redirect, laporan + 2 foto, re-encode JPEG, tracking, **PII tidak bocor**, upload berbahaya ditolak, koordinat luar Lampung |
| `smoke_roles.sh` | 60 | 0 | RBAC 30+ rute × peran; alur verifikasi → disposisi → mulai → selesai; notifikasi; petugas lain/ lompat status ditolak; foto & GPS lapangan; audit; berita acara; hapus + CSRF + cascade |
| `smoke_admin_data.sh` | 49 | 0 | CRUD bank sampah (+foto, jenis, status, koordinat), fasilitas, komposisi (>100% ditolak), **impor SIPSN** (galat, duplikat, format angka ID, pratinjau tak mengubah DB, token salah, commit, rollback memulihkan DB persis), pengguna, sandi sementara, reset sandi sekali pakai, akun nonaktif, ekspor CSV (BOM, formula-injection), GeoJSON tanpa PII |
| `pw_flows.py` (browser) | 34 | 0 | form lapor: GPS diizinkan/ditolak, klik peta, koordinat luar Lampung, kompresi foto (<500 KB, JPEG), file palsu ditolak, submit + tiket; **uji XSS popup** di peta/dashboard/admin; UI admin: grafik, ekspor Excel & PDF, **impor SIPSN via UI + modal + rollback**, form bank sampah, logout; petugas mobile: sidebar → drawer |
| `pw_extras.py` (browser) | 21 | 0 | matriks wilayah, ringkasan PDF, filter, drawer detail, sorting/pencarian, ekspor CSV/Excel/PDF (tabel & statistik), layer peta, **prefers-reduced-motion** |
| `pw_pages.py` | 15 hal. publik × 3 viewport, 10 hal. admin × 3, 3 hal. petugas | 0 masalah | tanpa error JS/konsol, tanpa aset 4xx/5xx, **tanpa overflow horizontal** |
| **Total assertion** | **190** | **0** | |

Pengujian keamanan tambahan (manual, terdokumentasi di sini): throttle login (percobaan ke-7 diblokir; sandi benar tetap diblokir), throttle laporan (6/8 diterima), injeksi SQL pada parameter `/sipsn` (400/aman, tabel utuh), path traversal (404), metode tak diizinkan (405), cookie `HttpOnly; SameSite=Lax`.

Pengujian migrasi: upgrade dari database original (9 laporan, 44 baris SIPSN utuh), idempotensi, rollback + migrasi ulang, instalasi pada database kosong.

## Fitur yang berhasil diuji (ringkas)
Landing, dashboard, data timbulan (filter/cari/sort/paginasi/detail/ekspor), analisis, statistik, peta + layer, direktori bank sampah (+detail, petunjuk arah), form laporan (GPS/peta/foto), tracking tiket, login, registrasi, logout, lupa/reset sandi (via tautan admin), akun saya, RBAC admin/petugas/warga, monitoring & penanganan laporan, CRUD bank sampah/fasilitas/komposisi/pengguna, manajemen SIPSN (impor, pratinjau, versi, rollback), audit log, notifikasi, ekspor CSV/Excel/PDF/GeoJSON, responsif, reduced-motion.

## Performa (lokal, tanpa kompresi server; "estimasi gzip" = gzip level 6 pada teks)
| Halaman | Request | Mentah | Estimasi gzip | FCP |
|---------|:------:|:------:|:-------------:|:---:|
| `/` desktop | 22 | 1,6 MB | 1,1 MB (gambar 0,78 MB) | ≈ 0,2 s |
| `/` mobile | 23 | 1,3 MB | 0,8 MB | ≈ 0,2 s |
| `/dashboard` | 23 | 1,0 MB | 0,5 MB | ≈ 0,35 s |
Foto: 8+3 gambar ±15 MB PNG/JPG → 2,0 MB WebP (+ varian kecil). Aset vendor `immutable` 1 tahun. Ini bukan audit Lighthouse.

## Yang TIDAK teruji / batasan (jujur)
- **Belum diuji di Vercel sungguhan** dan **tanpa database produksi Anda** (tidak ada kredensial). Rute memakai `?__p=` seperti pola `vercel.json` original, tetapi perilaku `vercel-php` (ekstensi PHP, `REQUEST_URI`) belum diverifikasi — jalankan checklist pasca-deploy di DEPLOYMENT_VERCEL.md.
- Diuji pada **MariaDB 10.11**, bukan MySQL 8 / TiDB. Migrasi sengaja tidak memakai sintaks khusus MariaDB, tetapi belum dijalankan di sana.
- Hanya **Chromium** (desktop & emulasi mobile). Safari iOS/Firefox, perangkat sentuh nyata, dan **GPS perangkat keras** belum diuji (GPS diuji dengan geolokasi tiruan).
- **Tile peta OpenStreetMap tidak termuat di sandbox** (tanpa internet untuk browser), sehingga tampilan dasar peta (jalan/label) belum terlihat di screenshot; lapisan data, penanda, dan interaksi teruji.
- Jalur **tanpa ekstensi GD** (fallback upload) dan **Cloudinary**, serta **email Resend**, tidak diuji (tanpa kredensial/runtime).
- Fidelitas visual terhadap Stitch adalah **reinterpretasi** (token, komposisi, komponen), bukan salinan piksel.
- Tidak ada uji beban, audit aksesibilitas formal (WCAG), atau uji penetrasi pihak ketiga. Navigasi keyboard, `aria-*`, fokus terlihat, dan kontras token telah dijaga tetapi tidak diaudit alat.
- Pembatalan sesi aktif akibat penonaktifan akun berlaku ≤ 5 menit (interval validasi ulang), tidak seketika.
