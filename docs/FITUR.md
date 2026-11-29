# Daftar fitur

Legenda: ✅ berfungsi & teruji · 🟡 berfungsi, ada batasan (dijelaskan) · 🔌 butuh konfigurasi eksternal ([DEPENDENSI_EKSTERNAL.md](DEPENDENSI_EKSTERNAL.md))

## Publik

| Halaman | Fitur |
|---------|-------|
| `/` Landing | ✅ hero slider crossfade + zoom pelan + parallax + partikel halus (mati otomatis bila `prefers-reduced-motion`); statistik, tren, peta mini, 6 wilayah teratas, bank sampah, CTA — **semua dari database**; ✅ scroll reveal, counter animasi |
| `/dashboard` | ✅ filter tahun/wilayah, KPI, peta, donut, insight otomatis (sadar cakupan), tren, ranking, perbandingan harian/tahunan, laporan terbaru, matriks kinerja wilayah (timbulan + jumlah laporan + bank sampah), ✅ ringkasan PDF; 🟡 latar alam beranimasi (dimatikan saat reduced-motion) |
| `/sipsn` Data Timbulan | ✅ filter, pencarian, sorting, paginasi, drawer detail baris (peringkat, kontribusi, perubahan vs tahun lalu), ekspor CSV/Excel/PDF dari data yang tampil, ✅ API terbuka `GET /sipsn?format=json|csv` (parameter tervalidasi) |
| `/analisis` | ✅ insight & rekomendasi, perbandingan wilayah, tren per wilayah, perubahan antar tahun; 🟡 komposisi & fasilitas tampil bila admin mengisi (kini *empty state*); proyeksi **sengaja tidak ditampilkan** (alasan di halaman); ekspor dataset |
| `/statistik` | ✅ ringkasan per tahun + cakupan, YoY **hanya wilayah sebanding**, heatmap wilayah×tahun, temuan; ✅ ekspor CSV/Excel/PDF |
| `/peta` | ✅ choropleth kuartil dari GeoJSON Kemendagri; layer **laporan warga**, **bank sampah**, **TPA/TPS3R** (kosong sampai diisi); filter tahun, popup (di-escape), legenda, peringkat, ekspor GeoJSON (bank/fasilitas/laporan tanpa PII) |
| `/banksampah` | ✅ pencarian, filter kab/kota, kecamatan, layanan, jenis sampah; peta + kartu saling terhubung; halaman detail (foto, kontak, jam, layanan, jenis & harga, status), **petunjuk arah** (Google Maps/OSM), WhatsApp bila nomor valid |
| `/lapor` | ✅ form lengkap; **GPS hanya setelah tombol ditekan**, pemilih titik di peta, input koordinat manual (fallback), validasi koordinat dalam Lampung; foto: pratinjau, kompresi di perangkat, maks 3; nomor tiket otomatis; honeypot + throttle (6/jam/IP) |
| `/cek` | ✅ pelacakan tiket: progres 4 langkah, riwayat status, peta, foto laporan & foto penanganan; **tanpa data pribadi** |
| `/lingkungan`, `/tentang` | ✅ konten edukasi & metodologi |

## Autentikasi

✅ Login (throttle 6 gagal/15 menit per email, 25 per IP; pesan generik; verifikasi waktu-konstan), ✅ registrasi (role selalu *masyarakat*, validasi server, honeypot, throttle), ✅ logout,
✅ lupa/reset sandi (token acak 256-bit, hanya hash disimpan, 1 jam, sekali pakai), 🔌 pengiriman email, ✅ tautan reset oleh admin, ✅ akun saya (profil, ubah sandi, laporan saya),
✅ RBAC (admin / petugas / masyarakat) di setiap rute, ✅ nonaktifkan akun (berlaku ≤ 5 menit pada sesi aktif), ✅ sesi di DB, idle 8 jam, cookie `HttpOnly; SameSite=Lax; Secure` (produksi).

## Admin (`/admin/*`)

| Menu | Fitur |
|------|-------|
| Ringkasan | KPI, laporan perlu tindakan, peta hotspot, grafik status & bulanan, aksi cepat, aktivitas terbaru |
| Monitoring Laporan | filter (status, kab/kota, urgensi, tanggal, kata kunci), paginasi, ekspor **CSV/Excel/PDF** (data aktual; PDF tanpa data pribadi; CSV kebal formula-injection) |
| Detail laporan | verifikasi, tolak (alasan wajib), **disposisi** ke petugas, ubah status sesuai alur, riwayat+GPS, foto, **berita acara cetak**, hapus permanen (ketik HAPUS) |
| Bank Sampah | ✅ CRUD, foto, layanan, jenis & harga, status operasional, peta pemilih lokasi, hapus dengan konfirmasi |
| Fasilitas & Komposisi | ✅ CRUD fasilitas (TPA/TPST/TPS3R/RDF) dan komposisi (validasi total ≤ 100%) — data dari sumber resmi, bertanda sumber |
| Manajemen SIPSN | ✅ impor **CSV/XLSX** → validasi server → **pratinjau** → deteksi baru/diubah/sama/duplikat → terapkan (semua-atau-tidak-sama-sekali) → **versi** → riwayat perubahan per baris → **rollback** impor terakhir; ekspor. 🔌 sinkronisasi API KLHK tidak tersedia |
| Pengguna | buat akun (sandi sementara tampil sekali), ubah role/status/wilayah, tautan reset; tidak bisa menurunkan diri sendiri |
| Audit Log | filter, paginasi, ekspor CSV. Mencatat: login/gagal/blokir/logout, registrasi, reset sandi, buat/ubah/hapus laporan, status, disposisi, foto, impor/rollback SIPSN, CRUD bank/fasilitas/komposisi/pengguna, ekspor |

## Petugas (`/petugas`)

✅ daftar tugas (aktif/selesai) dengan prioritas urgensi, ✅ urutkan terdekat (GPS atas izin), ✅ detail + kontak pelapor (hanya yang ditugaskan), ✅ navigasi ke lokasi,
✅ mulai tangani → catatan progres → selesaikan (catatan ≥ 10 karakter), ✅ foto lapangan (maks 3, dikompres), ✅ catat lokasi petugas (opsional), ✅ riwayat, ✅ berita acara cetak.
Petugas **tidak dapat** membuka/mengubah laporan yang bukan tugasnya (teruji) dan tidak dapat melompati alur status.

## Notifikasi
✅ Lonceng di topbar (polling 60 dtk): laporan baru → admin; penugasan → petugas; perubahan status → pelapor yang memiliki akun; laporan selesai → admin. 🔌 email/WhatsApp tidak tersedia.

## Keamanan
Prepared statements di seluruh kueri · bcrypt (`password_hash`) · CSRF (form + header `X-CSRF-Token`) · CSP dengan nonce, `X-Frame-Options`, `nosniff`, `Referrer-Policy`, `Permissions-Policy`, HSTS ·
escape output + `JSON_HEX_TAG` · validasi sisi server · upload: MIME via `getimagesize`, batas ukuran/dimensi, **re-encode GD (membuang EXIF & payload)**, token media acak, `Content-Security-Policy: sandbox` saat disajikan ·
throttle · honeypot · redirect internal saja · audit log · data pribadi pelapor hanya untuk admin/petugas penanggung jawab · `noindex` untuk area privat.

## Desain & performa
Token CSS (`assets-src/css/00-tokens.css`) dari DESIGN.md Stitch + brief, font Plus Jakarta Sans lokal, komponen reusable (tombol, kartu, badge status, tabel interaktif, modal, drawer, toast, skeleton, timeline, dropzone),
responsif desktop/tablet/mobile (sidebar → drawer), foto WebP (2 MB total dari ±15 MB PNG), gambar kecil untuk mobile, aset vendor lokal ber-cache 1 tahun, pustaka ekspor dimuat saat dibutuhkan.
