#!/bin/bash
# Menjalankan seluruh pengujian pada database LOKAL bersih. Butuh: php, mariadb/mysql, python3+playwright, server dev (tools/dev-router.php) di :8080.
#   DB_HOST=127.0.0.1 DB_USER=root DB_NAME=ecotrack bash tests/run_all.sh
set -u; cd "$(dirname "$0")/.."
export DB_HOST=${DB_HOST:-127.0.0.1} DB_USER=${DB_USER:-root} DB_PASS=${DB_PASS:-} DB_NAME=${DB_NAME:-ecotrack}
FAIL=0
echo "== 1. Lint PHP & JS"; for f in $(find api tools migrations -name '*.php'); do php -l $f >/dev/null || { echo "PHP error: $f"; FAIL=1; }; done
for f in public/assets/js/*.js; do node --check $f || { echo "JS error: $f"; FAIL=1; }; done; echo "   selesai"
echo "== 2. Build CSS"; php tools/build-css.php
echo "== 3. Instal ulang DB uji + migrasi + demo (sandi uji: password123)"
mariadb -u$DB_USER -h$DB_HOST ${DB_PASS:+-p$DB_PASS} -e "DROP DATABASE IF EXISTS $DB_NAME; CREATE DATABASE $DB_NAME CHARACTER SET utf8mb4" && DEMO_PASSWORD=password123 php tools/install.php --demo | tail -3
python3 - <<'PY'
from PIL import Image, ImageDraw
im=Image.new('RGB',(2400,1800),(40,120,70)); d=ImageDraw.Draw(im)
for i in range(0,2400,120): d.rectangle([i,i%900,i+200,i%900+200],fill=(200,180,60))
im.save('/tmp/test_big.jpg',quality=95); Image.new('RGB',(800,600),(10,90,140)).save('/tmp/test_small.png')
open('/tmp/evil.jpg','wb').write(b'<?php echo "pwn"; ?>'); open('/tmp/fake.png','wb').write(b'GIF89a<script>alert(1)</script>')
PY
echo "== unit_sipsn.php (parser angka & validasi impor)"; php tests/unit_sipsn.php | tee /tmp/out_unit.txt | grep -E "GAGAL|HASIL"; grep -q " 0 gagal" /tmp/out_unit.txt || FAIL=1
echo "== validate-data.php (kualitas data SIPSN di DB)"; php tools/validate-data.php | tail -2; php tools/validate-data.php >/dev/null || FAIL=1
curl -s -m 5 -o /dev/null http://127.0.0.1:8080/api/health || { echo "Server dev :8080 belum hidup"; exit 2; }
for t in smoke_auth_report.sh smoke_roles.sh smoke_admin_data.sh; do echo "== $t"; bash tests/$t | tee /tmp/out_$t.txt | grep -E "FAIL|HASIL"; grep -q " 0 gagal" /tmp/out_$t.txt || FAIL=1; done
for t in pw_flows.py pw_extras.py pw_akun.py pw_wizard.py pw_ui.py pw_panel.py; do echo "== $t"; python3 tests/$t | tee /tmp/out_$t.txt | grep -E "FAIL|HASIL"; grep -q " 0 gagal" /tmp/out_$t.txt || FAIL=1; done
echo "== pw_pages (responsif, tanpa error JS / aset gagal)"
PUB="/,/dashboard,/sipsn,/analisis,/statistik,/peta,/banksampah,/banksampah/1,/lapor,/cek?tiket=ECO-DEMO-002,/login,/daftar,/lupa-sandi,/lingkungan,/tentang"
for v in desktop tablet mobile; do python3 tests/pw_pages.py "$PUB" $v | tail -1 | sed "s/^/   publik $v: /"; done
ADM="/admin,/admin/laporan,/admin/laporan/1,/admin/banksampah,/admin/banksampah/baru,/admin/fasilitas,/admin/sipsn,/admin/kualitas-data,/admin/pengguna,/admin/audit,/akun"
for v in desktop tablet mobile; do LOGIN=admin@ecotrack.test python3 tests/pw_pages.py "$ADM" $v | tail -1 | sed "s/^/   admin $v: /"; done
LOGIN=petugas@ecotrack.test python3 tests/pw_pages.py "/petugas,/akun" mobile | tail -1 | sed "s/^/   petugas mobile: /"
[ $FAIL -eq 0 ] && echo "SEMUA PENGUJIAN LULUS" || echo "ADA PENGUJIAN GAGAL"; exit $FAIL
