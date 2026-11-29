# EcoTrack Lampung

Platform pemantauan data persampahan dan lingkungan Provinsi Lampung: dashboard & peta timbulan sampah (data SIPSN KLHK),
direktori bank sampah, pelaporan masyarakat dengan nomor tiket, serta panel admin dan petugas lapangan.

**Teknologi** (tidak diganti dari project original): PHP 8.x + PDO MySQL/MariaDB/TiDB, deploy di Vercel (`vercel-php`).
Frontend: CSS sendiri berbasis variabel (`assets-src/css`), Leaflet, Chart.js, SheetJS, jsPDF — **semua di-host lokal** (tanpa CDN).

## Struktur project

```
api/index.php            Front controller TUNGGAL (satu function Vercel; batas 12 function tidak lagi jadi kendala)
api/_lib/core.php        Konfigurasi, DB, sesi di DB, CSRF, throttle, audit log, notifikasi, upload media, alur status laporan
api/_lib/layout.php      Shell halaman: navbar publik, sidebar aplikasi, layout auth, helper paginasi
api/_lib/pages/*.php     Handler halaman: public, analytics, bank, report, auth, admin, admin_data, sipsn_admin, petugas, api
migrations/              Migrasi skema berversi (up/down), aditif dan idempoten
tools/                   migrate.php, install.php, build-css.php, dev-router.php, data SIPSN (sipsn.sql/csv), skema asli (database.sql)
assets-src/css/          Sumber CSS (tokens, base, components, layout, pages) -> dibangun ke public/assets/app.css
public/assets/           app.css, js/ (app, eco, pages, extras, landing, lapor, ... ), vendor/ (library lokal), img/ (WebP), data/ (GeoJSON)
tests/                   Uji otomatis (curl + Playwright) dan run_all.sh
docs/                    Dokumentasi (lihat daftar di bawah)
legacy-v1/               Arsip generasi v1 dari ZIP original (TIDAK ikut deploy; lihat .vercelignore)
```

## Menjalankan di komputer Anda

Prasyarat: PHP ≥ 8.1 (ekstensi `pdo_mysql`, `gd`, `curl`, `mbstring`), MySQL/MariaDB, (opsional) Python+Playwright untuk uji.

```bash
export DB_HOST=127.0.0.1 DB_USER=root DB_PASS= DB_NAME=ecotrack
mysql -uroot -e "CREATE DATABASE ecotrack CHARACTER SET utf8mb4"

php tools/install.php --demo        # skema + data demo + dataset SIPSN; sandi akun dicetak SEKALI di layar
#   atau, untuk database yang SUDAH berisi data original Anda:  php tools/migrate.php   (aditif, tidak menghapus data)

php -S 127.0.0.1:8080 -t public tools/dev-router.php     # buka http://127.0.0.1:8080
```

Jika Anda mengubah CSS di `assets-src/css/`, jalankan `php tools/build-css.php` (hasilnya di-commit; Vercel tidak perlu langkah build).

## Pengujian

```bash
bash tests/run_all.sh     # lint, build CSS, DB bersih, semua uji curl + browser (Playwright)
```
Hasil dan cakupan: [docs/TESTING.md](docs/TESTING.md).

## Dokumentasi

| Berkas | Isi |
|--------|-----|
| [docs/PROJECT_AUDIT.md](docs/PROJECT_AUDIT.md) | Audit project original, temuan, keputusan arsitektur |
| [docs/DESIGN_MAPPING.md](docs/DESIGN_MAPPING.md) | Pemetaan 13 desain Stitch → rute & data nyata |
| [docs/FITUR.md](docs/FITUR.md) | Daftar fitur lengkap per halaman dan cara kerjanya |
| [docs/MIGRASI.md](docs/MIGRASI.md) | Perubahan database, cara menjalankan, rollback |
| [docs/ENVIRONMENT.md](docs/ENVIRONMENT.md) | Variabel lingkungan |
| [docs/DEPLOYMENT_VERCEL.md](docs/DEPLOYMENT_VERCEL.md) | Panduan deploy Vercel + checklist pasca-deploy |
| [docs/TESTING.md](docs/TESTING.md) | Fitur yang berhasil diuji dan batasan pengujian |
| [docs/DEPENDENSI_EKSTERNAL.md](docs/DEPENDENSI_EKSTERNAL.md) | Fitur yang butuh API/konfigurasi eksternal |

## Catatan penting

- **Perubahan URL:** `/` kini landing page; dashboard analitik publik ada di `/dashboard`; panel staf di `/admin` dan `/petugas`
  (URL lama `/dashboard` untuk staf kini menampilkan dashboard publik; tautan "Panel saya" mengarah ke panel yang tepat). `/register` dialihkan ke `/daftar`.
- **Data tidak dikarang:** angka di UI berasal dari database. Fitur yang butuh data yang belum ada (komposisi sampah, fasilitas
  TPA/TPS3R) tampil sebagai *empty state* sampai admin mengisinya.
- **Ilustrasi:** sebagian foto dari ZIP Stitch adalah gambar buatan AI dan diberi label "Ilustrasi"; foto mangrove, bersih-bersih, dan jalur hutan adalah foto stok.
