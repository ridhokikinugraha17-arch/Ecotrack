# Audit Akurasi Data — EcoTrack Lampung (2 Des 2026)

## Temuan utama: angka harian Tanggamus & total harian di beranda salah (×1000)

**Gejala (beranda produksi):** Tanggamus tampil "375.424,0 ton/hari" padahal timbulan tahunannya 137.030 ton/tahun
(≈ 375,4 ton/hari); kartu "Timbulan harian 2025" menampilkan 554.690 ton/hari padahal seharusnya ≈ 3.801.

**Penyebab (terbukti, kategori: kesalahan preprocessing/impor — bukan data sumber, query SQL, perhitungan, atau format tampilan):**
`to_num()` di `api/_lib/pages/sipsn_admin.php` membaca teks `375.424` sebagai angka berpemisah ribuan gaya Indonesia
(→ 375424). Berkas CSV dikirim browser sebagai teks, sehingga setiap nilai harian dengan tepat 3 digit desimal dan ≤ 3 digit
sebelum titik ikut ×1000. Pada 2025 itu hanya Tanggamus (375,424) dan Tulang Bawang (176,016). Kolom tahunan lolos hanya
karena angkanya punya ≥ 4 digit sebelum titik. Validasi lama sebenarnya sudah melihat selisih harian×365 vs tahunan,
tetapi hanya sebagai peringatan, sehingga baris salah tetap bisa diterapkan.

**Bukti:** berkas sumber (`tools/sipsn.csv`, 44 baris) bersih (rasio tahunan/harian = 365,000 pada semua baris).
Jika harian Tanggamus dan Tulang Bawang 2025 dikali 1000, total harian = 554.689,9 → persis angka di produksi (554.690).

> Catatan: diagnosis atas data produksi ini disimpulkan dari angka publik di beranda; basis data TiDB produksi tidak
> dapat diakses dari lingkungan audit. Verifikasi dengan SQL di bawah sebelum memperbaiki.

## Perbaikan kode
- `num_candidates()` / `resolve_pair()`: angka ambigu ("375.424") tidak lagi ditebak. Tafsiran dipilih hanya jika satu-satunya
  yang konsisten dengan tahunan = harian × 365 (toleransi 5%); jika ambigu/tidak konsisten, baris ditolak dengan pesan jelas.
- Selisih harian×365 vs tahunan > 5% kini **menolak** baris (sebelumnya hanya peringatan).
- `api/_lib/dataquality.php` + halaman admin **Kualitas Data** (`/admin/kualitas-data`) + CLI `php tools/validate-data.php`:
  nilai kosong, duplikat, nama wilayah, konsistensi satuan, outlier, periode, cakupan, rentang tahun, riwayat impor.
  Hanya membaca; tidak mengubah data. Ringkasan Admin menampilkan peringatan bila ada galat.
- Tes: `tests/unit_sipsn.php` (17 pemeriksaan, termasuk 44 baris CSV sebagai teks) dan `tests/pw_akun.py`.

## Memperbaiki data produksi (tanpa perubahan skema, dapat di-rollback)
1. Deploy kode ini.
2. Diagnosis di DBeaver (hanya membaca):
```sql
SELECT tahun, nama_kabkota, jml_timbulan_harian, jml_timbulan_tahun,
       ROUND(jml_timbulan_tahun/jml_timbulan_harian,3) AS rasio
FROM waste_generation_sipsn
WHERE jml_timbulan_harian>0
  AND ABS(jml_timbulan_harian*365 - jml_timbulan_tahun)/jml_timbulan_tahun > 0.05
ORDER BY tahun, nama_kabkota;
```
Baris yang muncul adalah baris salah (rasio ≈ 0,365 bukan 365).
3. Login admin → **Manajemen SIPSN** → unggah `tools/sipsn.csv` → periksa **pratinjau** (baris salah berstatus "ubah",
   lainnya "sama") → **terapkan**. Impor tercatat sebagai versi baru dan bisa di-**rollback**.
4. Buka **Kualitas Data**: harus 0 galat. Beranda: Tanggamus ≈ 375,4 ton/hari, total harian 2025 ≈ 3.801.

Bila produksi memuat data yang lebih baru dari `tools/sipsn.csv`, impor hanya berkas koreksi untuk baris yang salah.

## Hasil audit area lain
| Area | Hasil |
|---|---|
| Sesi, upload foto, filesystem | Sesi di DB; foto di DB (`media`) atau Cloudinary; tidak memakai filesystem permanen — sesuai Vercel |
| Koneksi TiDB | `DB_HOST/PORT/USER/PASS/NAME`, `DB_SSL` lewat env; kredensial tidak ada di frontend |
| Komponen "Memuat…" tertahan | 0 dari 20 halaman publik & admin |
| Galat JS | 0 |
| Cakupan data sumber | 2021: 4/15 · 2022: 6/15 · 2023: 12/15 · 2024: 10/15 · 2025: 12/15 kab/kota (keterbatasan data sumber, ditampilkan abu-abu, bukan nol) |
| Komposisi sampah | Belum ada data di DB; UI menampilkan "belum tersedia" (benar, tidak mengarang) |
