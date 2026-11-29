# Variabel lingkungan

Atur di Vercel → Project → Settings → Environment Variables (Production & Preview). **Jangan commit nilainya.**

| Variabel | Wajib | Keterangan |
|----------|:----:|------------|
| `DB_HOST`, `DB_PORT` (3306), `DB_USER`, `DB_PASS`, `DB_NAME` | ✅ | koneksi MySQL/MariaDB/TiDB |
| `DB_SSL` | bila DB mewajibkan TLS (TiDB Cloud, Aiven) | isi `1` |
| `DB_SSL_CA` | opsional | default `/etc/ssl/certs/ca-certificates.crt` |
| `CLOUDINARY_CLOUD`, `CLOUDINARY_KEY`, `CLOUDINARY_SECRET` | opsional | bila diisi, foto diunggah ke Cloudinary; bila kosong, foto disimpan di tabel `media` (database) |
| `RESEND_API_KEY`, `MAIL_FROM` | opsional | mengaktifkan email reset kata sandi (Resend). Tanpa ini, reset dilakukan admin lewat tautan sekali pakai |
| `APP_URL` | opsional | basis URL untuk tautan reset (mis. `https://ecotrack.vercel.app`); default dari header host |
| `CONTACT_EMAIL` | opsional | tampil di halaman Tentang bila diisi |
| `ADMIN_EMAIL`, `ADMIN_PASSWORD` | hanya saat `tools/install.php` (lokal) | akun admin awal; bila kosong sandi acak dicetak |
| `DEMO_PASSWORD` | **hanya uji lokal** | sandi tetap untuk akun demo (dipakai `tests/run_all.sh`). Jangan dipakai di produksi |

`VERCEL` diisi otomatis oleh Vercel; aplikasi memakainya untuk mengaktifkan cookie `Secure` dan HSTS.
Versi aset: ubah konstanta `ASSET_V` di `api/_lib/core.php` setiap kali JS/CSS berubah agar cache browser diperbarui.
