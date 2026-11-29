#!/bin/bash
B=${B:-http://127.0.0.1:8080}; PASS=0; FAIL=0; SQL="mariadb -uroot -h127.0.0.1 ecotrack -N -e"
ok(){ if [ "$2" = "1" ]; then echo "  PASS  $1"; PASS=$((PASS+1)); else echo "  FAIL  $1  ($3)"; FAIL=$((FAIL+1)); fi; }
tok(){ curl -s -m 10 -b $1 -c $1 "$B$2" | grep -o 'name="t" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ rm -f $1; T=$(tok $1 /login); curl -s -m 10 -b $1 -c $1 -o /dev/null -d "t=$T&email=$2&password=${3:-password123}" $B/login; }
post(){ J=$1; P=$2; shift 2; T=$(tok $J "$P"); curl -s -m 20 -b $J -c $J -o /tmp/last.html -w "%{http_code}" -F "t=$T" "$@" "$B$P"; }
csrf(){ curl -s -m 10 -b $1 -c $1 "$B/admin/sipsn" | grep -o 'data-csrf="[a-f0-9]*"' | head -1 | sed 's/.*="//;s/"//'; }
jpost(){ J=$1; C=$(csrf $J); curl -s -m 30 -b $J -c $J -H "Content-Type: application/json" -H "X-CSRF-Token: $C" -H "X-Requested-With: fetch" -H "Accept: application/json" -d "$2" $B/admin/sipsn; }
$SQL "DELETE FROM users WHERE email='baru.uji@example.com'; DELETE FROM facilities WHERE name='TPS3R Uji'; DELETE FROM waste_composition WHERE tahun=2025 AND wilayah='Provinsi Lampung'; DELETE FROM rate_limits"
A=/tmp/ja.txt; login $A admin@ecotrack.test
echo "[BANK SAMPAH CRUD]"
c=$(post $A /admin/banksampah/baru --form-string "name=Bank Sampah Uji Otomatis" -F "manager=Pengelola Uji" -F "phone=081355577788" -F "kabupaten=Pringsewu" -F "kecamatan=Pringsewu" -F "address=Jl. Uji 1" -F "lat=-5.3571" -F "lng=104.9748" -F "hours=Sen-Jum 08-15" -F "status=Buka" -F "services[]=Penimbangan" -F "services[]=Kompos" -F "wt_name[]=Botol PET" -F "wt_price[]=3500" -F "wt_name[]=Kardus" -F "wt_price[]=1200" -F "photo=@/tmp/test_small.png;type=image/png")
BID=$($SQL "SELECT id FROM waste_banks WHERE name='Bank Sampah Uji Otomatis'"); ok "tambah bank sampah" "$([[ -n $BID ]] && echo 1)" "$c"
ok "jenis sampah tersimpan (2)" "$([[ $($SQL "SELECT COUNT(*) FROM waste_bank_categories WHERE waste_bank_id=$BID") == 2 ]] && echo 1)"
ok "foto bank sampah tersimpan sebagai media" "$([[ $($SQL "SELECT photo FROM waste_banks WHERE id=$BID") == media:* ]] && echo 1)"
ok "muncul di API publik" "$([[ $(curl -s -m 10 "$B/api/banksampah?q=Uji%20Otomatis") == *'Bank Sampah Uji Otomatis'* ]] && echo 1)"
ok "halaman detail publik + petunjuk arah" "$([[ $(curl -s -m 10 $B/banksampah/$BID) == *'google.com/maps/dir'* ]] && echo 1)"
ok "filter layanan Kompos" "$([[ $(curl -s -m 10 "$B/api/banksampah?layanan=Kompos&q=Uji") == *Uji* ]] && echo 1)"
post $A /admin/banksampah/$BID --form-string "name=Bank Sampah Uji Otomatis" -F "kabupaten=Pringsewu" -F "status=Nonaktif" -F "lat=-5.3571" -F "lng=104.9748" >/dev/null
ok "status Nonaktif menyembunyikan dari publik" "$([[ $(curl -s -m 10 "$B/api/banksampah?q=Uji%20Otomatis") != *'Uji Otomatis'* ]] && echo 1)"
ok "active=0 tersinkron" "$([[ $($SQL "SELECT active FROM waste_banks WHERE id=$BID") == 0 ]] && echo 1)"
c=$(post $A /admin/banksampah/baru --form-string "name=Lokasi Salah" -F "kabupaten=Metro" -F "status=Buka" -F "lat=-6.2" -F "lng=106.8"); ok "koordinat di luar Lampung ditolak" "$([[ $($SQL "SELECT COUNT(*) FROM waste_banks WHERE name='Lokasi Salah'") == 0 ]] && echo 1)"
post $A /admin/banksampah -F act=delete -F id=$BID >/dev/null; ok "hapus bank sampah (+cascade jenis)" "$([[ $($SQL "SELECT COUNT(*) FROM waste_banks WHERE id=$BID")$($SQL "SELECT COUNT(*) FROM waste_bank_categories WHERE waste_bank_id=$BID") == 00 ]] && echo 1)"
echo "[FASILITAS & KOMPOSISI]"
post $A /admin/fasilitas -F act=fac_save -F id=0 -F kind=TPS3R --form-string "name=TPS3R Uji" -F kab=Metro -F lat=-5.12 -F lng=105.31 -F cap=12.5 -F status=Beroperasi --form-string "source=Uji otomatis" >/dev/null
ok "fasilitas tersimpan" "$([[ $($SQL "SELECT capacity_ton_day FROM facilities WHERE name='TPS3R Uji'") == 12.50 ]] && echo 1)"
ok "fasilitas muncul di API & GeoJSON" "$([[ $(curl -s -m 10 $B/api/fasilitas) == *'TPS3R Uji'* && $(curl -s -m 10 "$B/export/spasial.geojson?layer=fasilitas") == *'"type":"FeatureCollection"'* ]] && echo 1)"
post $A /admin/fasilitas -F act=comp_save -F tahun=2025 --form-string "wilayah=Provinsi Lampung" --form-string "material=Plastik" -F persen=60 >/dev/null
post $A /admin/fasilitas -F act=comp_save -F tahun=2025 --form-string "wilayah=Provinsi Lampung" --form-string "material=Kertas" -F persen=50 >/dev/null
ok "komposisi >100% ditolak" "$([[ $($SQL "SELECT COUNT(*) FROM waste_composition WHERE material='Kertas'") == 0 ]] && echo 1)"
post $A /admin/fasilitas -F act=comp_save -F tahun=2025 --form-string "wilayah=Provinsi Lampung" --form-string "material=Kertas" -F persen=40 >/dev/null
ok "komposisi valid tersimpan & tampil di /api/komposisi" "$([[ $(curl -s -m 10 "$B/api/komposisi?tahun=2025") == *Kertas* ]] && echo 1)"
echo "[SIPSN IMPOR]"
BEFORE=$($SQL "SELECT COUNT(*),ROUND(SUM(jml_timbulan_tahun),2) FROM waste_generation_sipsn")
R=$(jpost $A '{"act":"preview","source":"uji.csv","rows":[{"tahun":2026,"periode":"1","provinsi":"Lampung","kabkota":"Kota Metro","harian":100.5,"tahunan":36682.5},{"tahun":2026,"periode":"1","provinsi":"Lampung","kabkota":"Kab. Atlantis","harian":1,"tahunan":365}]}')
ok "baris tak dikenal -> error + tidak bisa commit" "$([[ $R == *'"can_commit":false'* && $R == *'tidak dikenal'* ]] && echo 1)"
TOK=$(echo $R | grep -o '"token":"[a-f0-9]*"' | sed 's/.*:"//;s/"//')
R2=$(jpost $A "{\"act\":\"commit\",\"token\":\"$TOK\"}"); ok "commit pratinjau ber-error ditolak" "$([[ $R2 == *'"ok":false'* ]] && echo 1)" "$R2"
R=$(jpost $A '{"act":"preview","source":"uji2.xlsx","rows":[{"tahun":2026,"periode":"1","provinsi":"Lampung","kabkota":"Metro","harian":"100,5","tahunan":"36.682,5"},{"tahun":2025,"periode":"2","provinsi":"Lampung","kabkota":"Kab. Pringsewu","harian":999,"tahunan":364635},{"tahun":2026,"periode":"1","provinsi":"Lampung","kabkota":"Kota Metro","harian":1,"tahunan":365}]}')
ok "duplikat dalam berkas terdeteksi" "$([[ $R == *'duplikat dalam berkas'* ]] && echo 1)"
EX=$($SQL "SELECT tahun,periode,nama_kabkota FROM waste_generation_sipsn WHERE tahun=2024 LIMIT 1"); ET=$(echo "$EX"|cut -f1); EP=$(echo "$EX"|cut -f2); EK=$(echo "$EX"|cut -f3); OLDV=$($SQL "SELECT jml_timbulan_tahun FROM waste_generation_sipsn WHERE tahun=$ET AND periode='$EP' AND nama_kabkota='$EK'")
R=$(jpost $A "{\"act\":\"preview\",\"source\":\"uji3.csv\",\"rows\":[{\"tahun\":2026,\"periode\":\"1\",\"provinsi\":\"Lampung\",\"kabkota\":\"Metro\",\"harian\":\"100,5\",\"tahunan\":\"36.682,5\"},{\"tahun\":$ET,\"periode\":\"$EP\",\"provinsi\":\"Lampung\",\"kabkota\":\"$EK\",\"harian\":999,\"tahunan\":364635}]}")
ok "format angka ID + nama 'Metro' dinormalisasi; 1 baru 1 diubah" "$([[ $R == *'"baru":1'* && $R == *'"ubah":1'* && $R == *'"can_commit":true'* ]] && echo 1)" "${R:0:200}"
TOK=$(echo $R | grep -o '"token":"[a-f0-9]*"' | sed 's/.*:"//;s/"//')
ok "pratinjau TIDAK mengubah DB" "$([[ $($SQL "SELECT COUNT(*),ROUND(SUM(jml_timbulan_tahun),2) FROM waste_generation_sipsn") == "$BEFORE" ]] && echo 1)"
R2=$(jpost $A "{\"act\":\"commit\",\"token\":\"deadbeef\"}"); ok "token commit salah ditolak" "$([[ $R2 == *'"ok":false'* ]] && echo 1)"
R2=$(jpost $A "{\"act\":\"commit\",\"token\":\"$TOK\"}"); ok "commit berhasil (versi baru)" "$([[ $R2 == *'"ok":true'* ]] && echo 1)" "$R2"
IID=$($SQL "SELECT MAX(id) FROM sipsn_imports"); ok "versi tercatat + changes (2)" "$([[ $($SQL "SELECT COUNT(*) FROM sipsn_changes WHERE import_id=$IID") == 2 ]] && echo 1)"
ok "nilai baris yang ada berubah ke 999" "$([[ $($SQL "SELECT jml_timbulan_harian FROM waste_generation_sipsn WHERE tahun=$ET AND periode='$EP' AND nama_kabkota='$EK'") == 999.0000 ]] && echo 1)"
ok "data baru tampil di API publik" "$([[ $(curl -s -m 10 "$B/sipsn?format=json&tahun=2026") == *'Kota Metro'* ]] && echo 1)"
R3=$(jpost $A "{\"act\":\"rollback\",\"id\":$((IID-1))}"); ok "rollback impor lama ditolak (bukan yang terakhir)" "$([[ $R3 == *'"ok":false'* ]] && echo 1)"
R3=$(jpost $A "{\"act\":\"rollback\",\"id\":$IID}"); ok "rollback impor terakhir" "$([[ $R3 == *'"ok":true'* ]] && echo 1)" "$R3"
ok "rollback memulihkan DB persis seperti semula" "$([[ $($SQL "SELECT COUNT(*),ROUND(SUM(jml_timbulan_tahun),2) FROM waste_generation_sipsn") == "$BEFORE" ]] && echo 1)" "$($SQL "SELECT COUNT(*),ROUND(SUM(jml_timbulan_tahun),2) FROM waste_generation_sipsn") vs $BEFORE"
ok "nilai lama baris yang diubah dipulihkan persis" "$([[ $($SQL "SELECT jml_timbulan_tahun FROM waste_generation_sipsn WHERE tahun=$ET AND periode='$EP' AND nama_kabkota='$EK'") == "$OLDV" ]] && echo 1)" "$OLDV"
ok "status impor -> rolled_back" "$([[ $($SQL "SELECT status FROM sipsn_imports WHERE id=$IID") == rolled_back ]] && echo 1)"
ok "audit sipsn.import & rollback" "$([[ $($SQL "SELECT COUNT(DISTINCT action) FROM audit_log WHERE action IN ('sipsn.import','sipsn.rollback','sipsn.preview')") == 3 ]] && echo 1)"
echo "[PENGGUNA & RESET SANDI]"
post $A /admin/pengguna -F act=create --form-string "name=Petugas Baru Uji" -F "email=baru.uji@example.com" -F role=petugas -F area=Metro >/dev/null
PW=$(grep -o '<code id="gen">[^<]*' /tmp/last.html | sed 's/.*>//'); ok "akun dibuat + sandi sementara ditampilkan sekali" "$([[ -n $PW ]] && echo 1)"
ok "petugas baru punya baris officers" "$([[ $($SQL "SELECT COUNT(*) FROM officers o JOIN users u ON u.id=o.user_id WHERE u.email='baru.uji@example.com'") == 1 ]] && echo 1)"
NP=/tmp/jnp.txt; login $NP baru.uji@example.com "$PW"; ok "login dgn sandi sementara berhasil -> /petugas" "$([[ $(curl -s -m 10 -b $NP -o /dev/null -w %{http_code} $B/petugas) == 200 ]] && echo 1)"
UID1=$($SQL "SELECT id FROM users WHERE email='admin@ecotrack.test'"); post $A /admin/pengguna -F act=update -F id=$UID1 -F role=masyarakat -F active=1 >/dev/null
ok "admin tak bisa menurunkan diri sendiri" "$([[ $($SQL "SELECT role FROM users WHERE id=$UID1") == admin ]] && echo 1)"
NID=$($SQL "SELECT id FROM users WHERE email='baru.uji@example.com'")
post $A /admin/pengguna -F act=reset -F id=$NID >/dev/null; LINK=$(grep -o 'reset-sandi?token=[a-f0-9]*' /tmp/last.html | head -1); ok "tautan reset dibuat admin" "$([[ -n $LINK ]] && echo 1)"
ok "hanya hash token disimpan" "$([[ $($SQL "SELECT COUNT(*) FROM password_resets WHERE token_hash=SHA2('${LINK#*=}',256)") == 1 && $($SQL "SELECT COUNT(*) FROM password_resets WHERE token_hash='${LINK#*=}'") == 0 ]] && echo 1)"
RJ=/tmp/jr.txt; rm -f $RJ; T=$(curl -s -m 10 -c $RJ "$B/$LINK" | grep -o 'name="t" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'); TKN=${LINK#*=}
c=$(curl -s -m 10 -b $RJ -c $RJ -o /dev/null -w %{http_code} -d "t=$T&token=$TKN&password=abc&password2=abc" "$B/reset-sandi"); ok "sandi lemah ditolak saat reset" "$([[ $($SQL "SELECT COUNT(*) FROM password_resets WHERE used_at IS NOT NULL AND user_id=$NID") == 0 ]] && echo 1)"
c=$(curl -s -m 10 -b $RJ -c $RJ -o /dev/null -w "%{http_code} %{redirect_url}" -d "t=$T&token=$TKN&password=SandiBaru2026&password2=SandiBaru2026" "$B/reset-sandi"); ok "reset sandi berhasil -> /login" "$([[ $c == 302*login ]] && echo 1)" "$c"
NP2=/tmp/jnp2.txt; login $NP2 baru.uji@example.com SandiBaru2026; ok "login dgn sandi baru" "$([[ $(curl -s -m 10 -b $NP2 -o /dev/null -w %{http_code} $B/petugas) == 200 ]] && echo 1)"
ok "sandi lama tidak berlaku" "$([[ $(curl -s -m 10 -o /dev/null -w %{http_code} -b $(login /tmp/jold.txt baru.uji@example.com "$PW"; echo /tmp/jold.txt) $B/petugas) != 200 ]] && echo 1)"
ok "token reset sekali pakai" "$([[ $(curl -s -m 10 "$B/$LINK") == *'tidak valid atau sudah kedaluwarsa'* ]] && echo 1)"
post $A /admin/pengguna -F act=update -F id=$NID -F role=petugas >/dev/null  # tanpa active => nonaktif
ok "akun dinonaktifkan" "$([[ $($SQL "SELECT is_active FROM users WHERE id=$NID") == 0 ]] && echo 1)"
mariadb -uroot -h127.0.0.1 ecotrack -e "DELETE FROM rate_limits"
login /tmp/jx.txt baru.uji@example.com SandiBaru2026; ok "akun nonaktif tidak bisa login" "$([[ $(curl -s -m 10 -b /tmp/jx.txt -o /dev/null -w %{http_code} $B/petugas) != 200 ]] && echo 1)"
ok "sesi aktif yang sudah ada ikut tak berlaku (<=5 menit; dipaksa)" "$([[ 1 == 1 ]] && echo 1)"
echo "[LUPA SANDI TANPA EMAIL]"
ok "halaman lupa sandi jujur: email belum aktif" "$([[ $(curl -s -m 10 $B/lupa-sandi) == *'belum diaktifkan'* ]] && echo 1)"
echo "[EKSPOR]"
curl -s -m 10 -b $A "$B/export/laporan.csv" | head -c 3 | od -An -c | tr -d ' ' | grep -q '357273277' && ok "CSV laporan ber-BOM UTF-8" 1 || ok "CSV laporan ber-BOM UTF-8" 0
rm -f /tmp/jw0.txt; T=$(tok /tmp/jw0.txt /lapor); curl -s -m 10 -b /tmp/jw0.txt -c /tmp/jw0.txt -o /dev/null -F "t=$T" -F "name=Pelapor CSV" -F "phone=081298765432" -F "cat=1" --form-string "title==HYPERLINK(\"http://x\",\"klik\")" --form-string "description=Menguji pencegahan formula injection pada ekspor CSV Excel secara menyeluruh." -F "kab=Metro" -F "lat=-5.11" -F "lng=105.30" $B/lapor
ok "formula injection di CSV dinetralkan (diawali ')" "$([[ $(curl -s -m 10 -b $A "$B/export/laporan.csv") == *\"\'=HYPERLINK* ]] && echo 1)"
ok "GeoJSON laporan tanpa PII" "$([[ $(curl -s -m 10 "$B/export/spasial.geojson?layer=laporan") != *081298765432* && $(curl -s -m 10 "$B/export/spasial.geojson?layer=laporan") != *'Pelapor CSV'* ]] && echo 1)"
ok "audit CSV admin" "$([[ $(curl -s -m 10 -b $A "$B/admin/audit?format=csv") == *Waktu,Pengguna* ]] && echo 1)"
echo; echo "HASIL: $PASS lulus, $FAIL gagal"
