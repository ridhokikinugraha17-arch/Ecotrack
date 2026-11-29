# Migrasi database

Prinsip: **aditif** (hanya menambah tabel/kolom/indeks), **idempoten** (aman dijalankan berulang), tanpa menghapus data lama.
Runner: `tools/migrate.php`. Riwayat disimpan di tabel `schema_migrations`.

```bash
export DB_HOST=... DB_USER=... DB_PASS=... DB_NAME=... [DB_SSL=1]
php tools/migrate.php status   # lihat status
php tools/migrate.php          # terapkan
php tools/migrate.php down     # rollback migrasi TERAKHIR (menghapus data fitur baru di migrasi itu!)
```
**Wajib cadangkan database sebelum migrasi produksi.** Runner memeriksa `information_schema` sebelum `ALTER` karena `ADD COLUMN IF NOT EXISTS` tidak didukung MySQL 8/TiDB.

## 001_baseline
Membuat tabel inti **hanya bila belum ada** (users, report_categories, locations, reports, report_images, officers, report_assignments,
report_updates, waste_banks, waste_bank_categories, notifications, sessions, waste_generation_sipsn, sipsn_imports). Pada database original Anda
migrasi ini tidak mengubah apa pun. Rollback: tidak dilakukan (data aman).

## 002_features_redesign
| Perubahan | Tujuan |
|-----------|--------|
| `users` + `is_active`, `last_login_at` | menonaktifkan akun, jejak login |
| `reports` + `urgency`, `verified_by/at`, `resolved_at`; indeks `status`, `created_at` | urgensi, SLA, performa daftar |
| `report_images` + `kind` (laporan/lapangan), `uploaded_by`, `created_at` | foto lapangan petugas |
| `report_updates` + `lat`, `lng` | GPS petugas saat memperbarui |
| `notifications` + `link`, `kind`, `is_read`; indeks | notifikasi nyata |
| `waste_banks` + `kecamatan`, `services`, `description`, `photo`, `status`, `updated_at`; indeks | direktori & CRUD lengkap. Baris `active=0` otomatis → `status='Nonaktif'`; kolom `active` tetap disinkronkan |
| `sipsn_imports` + `version`, `rows_new/updated/unchanged`, `checksum`, `status`, `note`; `waste_generation_sipsn` + `updated_at`, `source_import_id` | versioning impor |
| **tabel baru** `sipsn_changes` | riwayat perubahan per baris + dasar rollback |
| **tabel baru** `audit_log` | jejak aktivitas (tanpa FK agar tetap ada walau pengguna dihapus) |
| **tabel baru** `media` | foto di DB bila Cloudinary tidak dikonfigurasi; token acak 24 hex |
| **tabel baru** `password_resets` | hanya hash token (SHA-256), kedaluwarsa 1 jam, sekali pakai |
| **tabel baru** `rate_limits` | throttle login/lapor/lupa sandi |
| **tabel baru** `facilities`, `waste_composition` | TPA/TPST/TPS3R/RDF dan komposisi sampah — **dibuat KOSONG** |

Rollback 002 mengembalikan skema ke kondisi 001 (data pada kolom/tabel baru hilang; data lama utuh — teruji).

## Instalasi baru
`php tools/install.php` (admin saja), `--sipsn` (+dataset 2021–2025), `--demo` (+akun/laporan/bank sampah demo bertanda `is_demo`). Sandi dibuat acak dan dicetak sekali.
