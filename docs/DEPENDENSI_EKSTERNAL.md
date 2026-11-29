# Fitur yang membutuhkan layanan / data eksternal

Prinsip: integrasi dibuat **hanya bila prasyaratnya tersedia**. Selebihnya arsitektur disiapkan dan ketergantungannya dijelaskan di sini.

| Fitur | Status | Yang dibutuhkan | Catatan |
|-------|--------|-----------------|---------|
| Email reset kata sandi | Kode siap, **nonaktif** sampai dikonfigurasi | akun Resend + domain pengirim: `RESEND_API_KEY`, `MAIL_FROM` | Sementara itu admin membuat tautan reset sekali pakai di **Admin → Pengguna** (ikon kunci). Halaman "Lupa sandi" menjelaskan hal ini apa adanya |
| Foto di Cloudinary | Opsional | `CLOUDINARY_CLOUD/KEY/SECRET` | Tanpa ini foto tersimpan di tabel `media` (berfungsi penuh). Untuk volume besar, Cloudinary lebih hemat DB |
| Sinkronisasi API SIPSN/KLHK | **Tidak dibuat** | endpoint resmi terdokumentasi + kredensial instansi | Tidak ada API publik resmi yang dapat diverifikasi. Pipeline impor (validasi → pratinjau → versi) siap dipanggil adapter bila tersedia. UI tidak menampilkan tombol sinkronisasi palsu |
| Google OAuth | **Tidak dibuat** | Client ID/Secret OAuth Google + redirect URI terdaftar | Sesuai ketentuan: tanpa kredensial valid tidak ditambahkan |
| WhatsApp (notifikasi/bot) | **Tidak dibuat** | WhatsApp Business API / penyedia gateway berbayar | Tautan `wa.me` ke nomor pengelola bank sampah ditampilkan bila nomor ada di data |
| QR scanner (bank sampah) | **Tidak dibuat** | keputusan produk: skema kode QR anggota/setoran; tabel anggota & transaksi | Direktori tidak memiliki konsep anggota/setoran, sehingga tidak ada yang bisa dipindai secara bermakna |
| Prediksi/proyeksi timbulan | **Sengaja tidak ditampilkan** | cakupan wilayah seragam antar tahun (saat ini 4–12 dari 15 kab/kota per tahun) | Halaman Analisis menjelaskan alasannya dan akan mengaktifkan modul bila data memenuhi syarat |
| Komposisi material, TPA/TPS3R/RDF, kapasitas | Skema + form admin siap, **data kosong** | data resmi (SIPSN/DLH) dimasukkan admin | Tidak ada data karangan; tampil sebagai *empty state* |
| Tile peta | OpenStreetMap publik | koneksi internet pengguna | Untuk trafik tinggi gunakan penyedia tile berbayar sesuai kebijakan OSM |
| Library `xlsx` (SheetJS) 0.18.5 | Terpasang lokal | — | Versi npm publik memiliki advisori keamanan (prototype pollution/ReDoS) saat mem-parse berkas jahat; dipakai hanya di browser admin untuk berkas yang ia unggah sendiri. Pertimbangkan SheetJS ≥ 0.20 dari cdn.sheetjs.com |
