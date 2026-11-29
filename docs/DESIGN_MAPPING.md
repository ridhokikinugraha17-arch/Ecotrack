# DESIGN MAPPING — Stitch → EcoTrack Lampung

Stitch dipakai sebagai referensi **tampilan & alur**, bukan sumber data. Kolom "Sumber data" menyebut tabel/endpoint
yang sudah ada. Kolom "Tidak dipakai dari Stitch" menyebut elemen yang di desain berisi angka/entitas karangan.

## Pola layout

| Konteks | Layout | Alasan |
|---------|--------|--------|
| Landing, lapor, direktori bank sampah, login/daftar | **Top navbar** + footer (seperti Stitch) | halaman publik/pemasaran |
| Dashboard, SIPSN, analisis, statistik, peta | **Sidebar collapsible** + topbar (sidebar → drawer di mobile) | brief §H; sudah ada di v2 |
| Admin & Petugas | Sidebar per-role + topbar + notifikasi | RBAC |

## Pemetaan halaman

| # | Folder Stitch | Rute baru | Akses | Sumber data nyata | Yang ditambahkan | Tidak dipakai dari Stitch (karangan / tanpa sumber) |
|---|---------------|-----------|-------|-------------------|------------------|-----------------------------------------------------|
| 1 | `landing_page_utama` | `/` | publik | `waste_generation_sipsn`, `reports`, `waste_banks` | hero slider + parallax + partikel; statistik dihitung dari DB; preview peta & dashboard; CTA | "1.688.000 ton", "64,2% terkelola", "318 unit", "komposisi sampah" 4 bar, "Katalog harga" statis, "Tabungan sampah digital" (tidak ada fitur) |
| 2 | `dashboard_utama_animated_nature` | `/dashboard` (publik) | publik | SIPSN + `reports` | kartu KPI, tren, ranking, laporan lapangan terbaru, matriks kinerja wilayah, filter, ekspor PDF (jsPDF sudah ada) | "Realisasi terkelola", "Kapasitas olah", "Indeks residu", "TPA Bakung kritis 89%", "Node v4.2 / 99,9% telemetri", nama "Dr. Hendra Wijaya", foto fasilitas RDF/BSI sebagai fakta |
| 3 | `data_timbulan_sampah_2026` | `/sipsn` | publik; impor = admin | `waste_generation_sipsn` | filter tahun/wilayah, cari, sort, paginasi, detail baris (drawer), ekspor CSV/XLSX/PDF | kolom "status validasi" & "kode wilayah" bila tak ada di DB (kode wilayah **ada** via `WILAYAH`) |
| 4 | `analisis_data_2026` | `/analisis` | publik | SIPSN | insight otomatis, perbandingan wilayah, tren, YoY, ekspor dataset; **API riset** = endpoint JSON read-only publik yang sudah ada (`/sipsn?format=json`), tanpa token | komposisi material, sirkularitas Q1, model prediktif 2025–2030, indeks kinerja RDF/TPS3R, "kredensial API riset" |
| 5 | `statistik_tahunan_2026` | `/statistik` | publik | SIPSN | ringkasan/tahun, YoY wilayah sebanding, heatmap wilayah×tahun, ranking, temuan otomatis, ekspor | "sampah terkelola 2021–2025", "efisiensi pengelolaan", "kepatuhan validasi 100%", "disparitas urban–rural" (klaim tanpa data) |
| 6 | `peta_persebaran_spasial_2026` | `/peta` | publik | GeoJSON + SIPSN + `reports` + `waste_banks` + (baru) `facilities` | layer: timbulan, laporan, **bank sampah** (koordinat sudah ada), **TPA/TPS3R** (tabel baru, kosong sampai admin mengisi); filter tahun, popup, legend, ekspor GeoJSON | marker/lokasi TPA & angka kapasitas Stitch |
| 7 | `directory_bank_sampah` | `/banksampah`, `/banksampah/{id}` | publik; kelola = admin | `waste_banks`, `waste_bank_categories` | filter kab/kota, kecamatan, layanan, status; detail; foto; peta; tombol Petunjuk Arah (Google Maps/OSM URL dari koordinat); admin CRUD | 6 bank sampah contoh ("Emersia", "Sahabat Alam Metro", dsb.), nomor WhatsApp `6281279348821`, "Sentra BSF" |
| 8 | `pelaporan_masyarakat` | `/lapor`, `/cek` | publik | `reports`, `locations`, `report_images`, `report_updates` | GPS (izin eksplisit) + klik peta + input manual, preview foto, tiket, timeline status, peta laporan | telepon/WA hotline (`1500354`, `628117200333`), "Aduan terverifikasi" contoh (#LPR-2025-0842), tingkat urgensi bila tak disimpan (**dibuat** sebagai kolom baru) |
| 9 | `autentikasi` + `pendaftaran_akun_baru` | `/login`, `/daftar`, `/lupa-sandi`, `/reset-sandi` | publik | `users` | registrasi (role selalu `masyarakat`), reset via token, validasi, throttle | pilihan role "Petugas/Admin" saat daftar (**tidak diizinkan** — eskalasi hak akses), Google OAuth, "SSO instansi" |
| 10 | `dashboard_administrator` | `/admin` | admin | `reports`, `report_updates`, `officers`, SIPSN, `waste_banks`, `audit_log` | overview, monitoring & verifikasi laporan, disposisi, bank sampah, SIPSN, audit log, pengguna, pengaturan | "Gateway KLHK SLA 99,8%", "integritas sensor 99,98%", "142 aduan", "TPS 3R", armada "DT-04", "Berita Acara SIPSN 71 disahkan" |
| 11 | `dashboard_petugas_lapangan` | `/petugas` | petugas | `report_assignments`, `reports` | daftar tugas, detail, update status, GPS petugas, navigasi ke lokasi, foto lapangan, riwayat, BA ringkas | nama "Ahmad Fadhil", tel `112`, koordinat contoh, bukti foto #TK-8821 |
| 12 | `manajemen_sipsn` | `/admin/sipsn` | admin | SIPSN + `sipsn_imports` + (baru) `sipsn_import_rows` | dropzone CSV/XLSX, validasi, **pratinjau**, deteksi duplikat vs DB, impor, versioning, riwayat, ekspor | "Integritas neraca", "tonase dikelola" (kolom tak ada di dataset), sinkronisasi API KLHK |
| — | `ecotrack_lampung_design_system`, `luminous_ecological_intelligence` (DESIGN.md) | `public/assets/css/tokens.css` | — | — | token warna, tipografi, radius, bayangan, motion | — |

## Pemakaian aset foto

| Foto (ilustrasi AI) | Pemakaian | Catatan |
|--------------------|-----------|---------|
| hutan hujan tropis | hero slide 1, latar auth | kompres ke WebP ≤ 180 KB |
| petugas berompi | hero slide 2, halaman petugas | |
| komunitas daur ulang | hero slide 3, bank sampah | |
| depot bank sampah | direktori bank sampah, header peta | |
| shredder/pelletizer, TPA, BSF, bersih sungai | seksi "Fitur", CTA | **ilustrasi** — diberi `alt` & caption "Ilustrasi", bukan klaim fasilitas nyata |

## Token desain (gabungan dua DESIGN.md + brief)

Forest `#14532D` · Emerald `#059669` · Mint `#10B981` · Lime `#A3E635` · Bg `#F8FAFC` · Surface `#FFFFFF` · Border `#E2E8F0` · Text `#0F172A`
· Sinyal: sukses `#10B981`, peringatan `#F59E0B`, bahaya `#EF4444`, info `#0284C7`
· Radius kartu 16–20 px, input 10 px, pil 9999 px · Font Plus Jakarta Sans (di-host lokal, tabular-nums untuk angka)
· Motion: `prefers-reduced-motion` mematikan slider, parallax, partikel, dan counter.

## Deviasi dari Stitch (disengaja)

| Stitch | Implementasi | Alasan |
|--------|--------------|--------|
| Tailwind CDN + Material Symbols | CSS variabel sendiri + Bootstrap Icons lokal | Tailwind CDN tidak layak produksi; token terpusat; bebas CDN, CSP ketat |
| Navigasi atas pada halaman dashboard | Sidebar collapsible (→ drawer di mobile) pada dashboard/analitik/admin/petugas | Diminta brief §H; navigasi per peran |
| Angka/entitas contoh (lihat tabel di atas) | Dihitung dari database atau *empty state* | Larangan menampilkan data contoh sebagai data asli |
| Kartu "Tabungan sampah digital", "Katalog harga", "Prediktif Jakstrada", "Audit jejak karbon", "Node telemetri" | Tidak dibuat | Tidak ada fitur/data pendukung di project original |
| Pilihan role saat mendaftar | Role selalu *masyarakat* | Mencegah eskalasi hak akses |
| Foto fasilitas (RDF/BSI/TPA) sebagai fakta | Ilustrasi berlabel / tidak dipakai sebagai klaim | Foto Stitch buatan AI, bukan dokumentasi nyata |
