# Catatan Redesain UI/UX — EcoTrack Lampung (3 Des 2026)

## Dikerjakan
| Area | Perubahan |
|---|---|
| Navbar (C) | Satu komponen `pub_nav()`: Beranda · Dashboard · **Data▾** (Data Timbulan, Statistik Tahunan) · Peta Persebaran · **Layanan▾** (Lapor, Cek Status, Bank Sampah) · Analisis · Informasi Lingkungan. Menu aktif otomatis dari URL (induk dropdown ikut menyala), hover + klik + keyboard (Esc), mobile = hamburger. Strip tab duplikat di halaman data dihapus. |
| Bank Sampah (G) | Data berlabel demo tidak lagi membawa telepon/alamat/pengelola/jam palsu ke publik (API publik dan HTML); label "Belum diverifikasi"; tombol arah/WhatsApp disembunyikan; beranda menghitung hanya bank terverifikasi. Panel admin tetap melihat data apa adanya; menyimpan entri di admin = verifikasi. |
| Lapor (K) | Form 3 tahap (Informasi masalah → Lokasi & bukti → Data pelapor & konfirmasi): progres, validasi per tahap (aturan sama dengan server), ringkasan konfirmasi, lompat ke tahap bermasalah bila server menolak. Honeypot "Website" sudah tersembunyi (di luar layar, aria-hidden). |
| Cek Status (L) | Timeline 6 tahap dengan waktu dari riwayat nyata, panduan "Apa selanjutnya?", foto laporan dipisah dari bukti penanganan petugas. Data pribadi pelapor tidak tampil. |
| Dashboard (E, O) | 4 kartu KPI; hanya grafik tren + 5 wilayah tertinggi (donut, batang, perbandingan harian-tahunan, daftar "terendah" dihapus karena menduplikasi); matriks kinerja dipindah ke Analisis; bagian "Timbulan sampah" dipisah dari "Laporan masyarakat & layanan"; ditambah kartu Bank Sampah & Fasilitas. Tinggi halaman 3.178 → 2.508 px. |
| Laporan simulasi | Beranda, dashboard, dan matriks tidak lagi menghitung laporan `is_demo` sebagai laporan nyata (jumlah simulasi ditampilkan terpisah). |
| Analisis (H, O) | Matriks kinerja wilayah ditambahkan; kotak "Proyeksi/prediksi" kosong diganti "Keterbatasan data"; komposisi menampilkan total dan sumber (peringatan bila ≠ 100%). |
| Beranda (D) | Seksi Tren+Komposisi dihapus (duplikat Dashboard/Analisis): 4.939 → 4.296 px. |
| Halaman data (I) | Sumber, satuan, dan tanggal pembaruan (dari riwayat impor) di Data Timbulan, Statistik, Analisis, Dashboard. |

## Belum dikerjakan / perlu keputusan
- **Insight terstruktur (H)**: format judul–temuan–angka–wilayah–periode–interpretasi–rekomendasi belum diterapkan; insight masih berupa teks ringkas dari mesin insight yang ada.
- **Peta (F)**: tidak diubah; perlu audit tersendiri (panel detail fasilitas, filter, legenda).
- **Informasi Lingkungan (N)** dan **Statistik/Data Timbulan (I/J)**: struktur tidak diubah selain meta sumber.
- **Panel admin/petugas (M)**: tetap sidebar (dibangun pada tahap sebelumnya atas permintaan Anda); prompt ini meminta top bar horizontal — perlu konfirmasi apakah panel juga harus dipindah.
- Foto bank sampah, harga beli, dan tanggal verifikasi belum ada di skema (`waste_banks` hanya punya kolom `photo`, `is_demo`); menambah kolom butuh migrasi dan persetujuan.
