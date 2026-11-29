# Deploy ke Vercel

## 0. Periksa dulu: Root Directory
ZIP original berisi dua generasi aplikasi (root = v1, folder `ev/` = v2). Dari ZIP **tidak dapat diketahui** mana yang aktif di Vercel Anda.
Hasil redesign ini adalah project mandiri: **root repository = isi folder `ecotrack-lampung/`** (ada `vercel.json` dan `api/index.php` di root).
Di Vercel → Settings → General → **Root Directory** harus kosong (`./`) bila Anda menaruh isi folder ini di root repo, atau
isi dengan nama sub-folder bila Anda menaruhnya di sub-folder. Jangan membuat Root Directory menunjuk `ev/` lagi.

## 1. Database
Gunakan MySQL-kompatibel yang dapat diakses dari internet (mis. TiDB Cloud Serverless, Aiven, PlanetScale-kompatibel).
1. **Cadangkan** database yang ada.
2. Dari komputer Anda (bukan Vercel), dengan `DB_*` mengarah ke database produksi:
   ```bash
   php tools/migrate.php status
   php tools/migrate.php          # aditif; data lama tidak disentuh
   ```
   Database baru/kosong: `php tools/install.php` (+ `--sipsn` untuk dataset 2021–2025).
3. **Jalankan migrasi SEBELUM deploy kode baru.** Tanpa itu, form lapor/halaman admin menampilkan "Database belum diperbarui".

## 2. Variabel lingkungan
Lihat [ENVIRONMENT.md](ENVIRONMENT.md). Minimum: `DB_HOST`, `DB_PORT`, `DB_USER`, `DB_PASS`, `DB_NAME` (+ `DB_SSL=1` bila perlu TLS).

## 3. Deploy
- Impor repository ke Vercel (framework: *Other*, tanpa build command). `vercel.json` sudah berisi runtime `vercel-php@0.9.0`, aturan cache aset, dan pengalihan semua URL ke `api/index.php`.
- `.vercelignore` mengecualikan `tools/`, `migrations/`, `docs/`, `assets-src/`, `legacy-v1/`, `tests/` dari paket function.
- Hanya **1 serverless function** terpakai (batas Hobby = 12).

## 4. Pasca-deploy (checklist 10 menit)
1. `https://DOMAIN/api/health` → `{"ok":true,"db":true,"schema_current":true}`.
2. Buka `/`, `/dashboard`, `/peta`, `/banksampah` — angka tampil dan peta termuat (tile OpenStreetMap membutuhkan internet pengguna).
3. Buat akun admin (`php tools/install.php` lokal terhadap DB produksi, atau buat via SQL), masuk `/login`, buka `/admin`.
4. **Ganti sandi akun demo / hapus data demo** bila Anda memasang dengan `--demo`.
5. Kirim satu laporan dengan foto dari ponsel; lacak di `/cek`; pastikan foto tampil.
6. Periksa header respons `/login`: `Content-Security-Policy`, `X-Frame-Options`, `Strict-Transport-Security`.

## 5. Batasan platform yang perlu diketahui
| Batasan | Dampak / penanganan |
|---------|---------------------|
| Body request ≤ 4,5 MB | form lapor mengecilkan foto di perangkat (≈100–400 KB/foto) dan membatasi total ±3,8 MB |
| Filesystem tidak permanen | foto disimpan di database (`media`) atau Cloudinary; tidak ada penulisan ke disk |
| Ekstensi PHP runtime | `gd` dipakai untuk re-encode foto. Bila tidak ada di runtime, server menyimpan foto apa adanya (maks 1,5 MB) dengan validasi MIME ketat; foto warga sudah di-re-encode di browser |
| Cold start | halaman publik tetap tampil walau DB lambat (koneksi dibuat lazy) |
| Cache CDN | endpoint publik (`/sipsn?format=…`, `/api/*`) memakai `s-maxage` 30–120 dtk |

## 6. Rollback
- Kode: *Redeploy* deployment sebelumnya di Vercel.
- Skema: `php tools/migrate.php down` hanya bila perlu (menghapus data fitur baru) — lihat [MIGRASI.md](MIGRASI.md).
