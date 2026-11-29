#!/bin/bash
# Uji alur auth + laporan via curl. Butuh server di :8080 dan /tmp/test_big.jpg, test_small.png, evil.jpg, fake.png
B=${B:-http://127.0.0.1:8080}; J=/tmp/tj.txt; rm -f $J; PASS=0; FAIL=0
ok(){ if [ "$2" = "1" ]; then echo "  PASS  $1"; PASS=$((PASS+1)); else echo "  FAIL  $1  ($3)"; FAIL=$((FAIL+1)); fi; }
tok(){ curl -s -m 10 -b $J -c $J "$B$1" | grep -o 'name="t" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
EM="uji$RANDOM@example.com"
echo "[REGISTRASI]"
T=$(tok /daftar)
R=$(curl -s -m 10 -b $J -c $J -o /dev/null -w "%{http_code} %{redirect_url}" -d "t=$T&name=Warga Uji&email=$EM&phone=081234567890&password=sandi12345&password2=sandi12345&consent=1" $B/daftar)
ok "daftar sukses -> redirect /akun" "$([[ $R == 302*akun ]] && echo 1)" "$R"
ROLE=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT role FROM users WHERE email='$EM'")
ok "role otomatis masyarakat" "$([[ $ROLE == masyarakat ]] && echo 1)" "$ROLE"
HASH=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT LEFT(password,4) FROM users WHERE email='$EM'")
ok "sandi tersimpan sebagai hash bcrypt" "$([[ $HASH == '$2y$' ]] && echo 1)" "$HASH"
ok "/akun terbuka setelah daftar" "$([[ $(curl -s -m 10 -b $J -o /dev/null -w %{http_code} $B/akun) == 200 ]] && echo 1)"
curl -s -m 10 -b $J -c $J -o /dev/null $B/logout
ok "/akun setelah logout -> redirect login" "$([[ $(curl -s -m 10 -b $J -o /dev/null -w '%{http_code} %{redirect_url}' $B/akun) == 302*login* ]] && echo 1)"
echo "[REGISTRASI NEGATIF]"
T=$(tok /daftar); R=$(curl -s -m 10 -b $J -c $J -d "t=$T&name=X&email=bukan-email&password=abc&password2=abd" $B/daftar)
ok "validasi server menolak data buruk" "$([[ $R == *'Format email tidak valid'* && $R == *'minimal 3'* ]] && echo 1)"
T=$(tok /daftar); R=$(curl -s -m 10 -b $J -c $J -d "t=$T&name=Dup User&email=$EM&password=sandi12345&password2=sandi12345&consent=1" $B/daftar)
ok "email duplikat ditolak" "$([[ $R == *'sudah terdaftar'* ]] && echo 1)"
R=$(curl -s -m 10 -b $J -c $J -o /dev/null -w %{http_code} -d "name=X&email=a@b.co" $B/daftar)
ok "POST tanpa CSRF ditolak (419)" "$([[ $R == 419 ]] && echo 1)" "$R"
echo "[LOGIN]"
T=$(tok /login); R=$(curl -s -m 10 -b $J -c $J -o /dev/null -w "%{http_code} %{redirect_url}" -d "t=$T&email=$EM&password=sandi12345" $B/login)
ok "login benar -> /akun" "$([[ $R == 302*akun ]] && echo 1)" "$R"
curl -s -m 10 -b $J -c $J -o /dev/null $B/logout
T=$(tok /login); R=$(curl -s -m 10 -b $J -c $J -d "t=$T&email=$EM&password=salah123" $B/login)
ok "login salah -> pesan generik" "$([[ $R == *'Email atau kata sandi salah'* ]] && echo 1)"
T=$(tok /login); R=$(curl -s -m 10 -b $J -c $J -o /dev/null -w "%{redirect_url}" -d "t=$T&email=admin@ecotrack.test&password=password123&next=//evil.com" $B/login)
ok "open-redirect ?next=//evil.com diabaikan" "$([[ $R != *evil* ]] && echo 1)" "$R"
curl -s -m 10 -b $J -c $J -o /dev/null $B/logout
echo "[RBAC]"
T=$(tok /login); curl -s -m 10 -b $J -c $J -o /dev/null -d "t=$T&email=$EM&password=sandi12345" $B/login
echo "  (rute admin/petugas dicek setelah modulnya dibuat)"
curl -s -m 10 -b $J -c $J -o /dev/null $B/logout
echo "[LAPOR]"
T=$(tok /lapor)
R=$(curl -s -m 20 -b $J -c $J -o /dev/null -w "%{http_code} %{redirect_url}" -F "t=$T" -F "name=Pelapor Uji" -F "phone=081234567890" -F "cat=2" -F "urgency=tinggi" --form-string "title=Tumpukan sampah di bantaran sungai" --form-string "description=Sampah menumpuk sudah dua minggu dan menutup aliran air sungai kecil." -F "kab=Metro" -F "kec=Metro Pusat" -F "addr=Dekat jembatan" -F "lat=-5.1130" -F "lng=105.3067" -F "photos[]=@/tmp/test_big.jpg;type=image/jpeg" -F "photos[]=@/tmp/test_small.png;type=image/png" $B/lapor)
ok "laporan + 2 foto terkirim -> /cek?tiket=" "$([[ $R == 302*'/cek?tiket=ECO-'*baru=1 ]] && echo 1)" "$R"
TK=$(echo $R | grep -o 'ECO-[0-9]*-[A-F0-9]*')
echo "     tiket: $TK"
N=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COUNT(*) FROM report_images ri JOIN reports r ON r.id=ri.report_id WHERE r.ticket='$TK'")
ok "2 foto tersimpan di DB" "$([[ $N == 2 ]] && echo 1)" "$N"
SZ=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT MAX(size)/1024 FROM media")
echo "     foto 93KB 2400x1800 -> terbesar di DB: ${SZ%.*} KB"
MT=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT GROUP_CONCAT(mime) FROM media ORDER BY id DESC LIMIT 2")
ok "semua media dire-encode ke JPEG" "$([[ $(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COUNT(*) FROM media WHERE mime<>'image/jpeg'") == 0 ]] && echo 1)"
UID_=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COALESCE(user_id,'NULL') FROM reports WHERE ticket='$TK'")
ok "laporan anonim: user_id NULL" "$([[ $UID_ == NULL ]] && echo 1)" "$UID_"
H=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COUNT(*) FROM report_updates u JOIN reports r ON r.id=u.report_id WHERE r.ticket='$TK'")
ok "riwayat status awal tercatat" "$([[ $H == 1 ]] && echo 1)" "$H"
A=$(mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COUNT(*) FROM audit_log WHERE action='report.create' AND detail LIKE '$TK%'")
ok "audit log report.create tercatat" "$([[ $A == 1 ]] && echo 1)" "$A"
echo "[TRACKING]"
P=$(curl -s -m 10 $B/cek?tiket=$TK)
ok "halaman tiket tampil + judul" "$([[ $P == *'Tumpukan sampah di bantaran sungai'* ]] && echo 1)"
ok "PII pelapor TIDAK tampil publik" "$([[ $P != *'Pelapor Uji'* && $P != *081234567890* ]] && echo 1)"
IMG=$(echo "$P" | grep -o '/media/[a-f0-9]\{24\}' | head -1)
ok "foto disajikan dari /media/<token>" "$([[ $(curl -s -m 10 -o /dev/null -w %{http_code} $B$IMG) == 200 ]] && echo 1)" "$IMG"
CT=$(curl -s -m 10 -D - -o /dev/null $B$IMG | grep -i '^content-type' | tr -d '\r')
ok "Content-Type image/jpeg" "$([[ $CT == *image/jpeg* ]] && echo 1)" "$CT"
ok "tiket palsu -> pesan tidak ditemukan" "$([[ $(curl -s -m 10 "$B/cek?tiket=ECO-00000000-AAAAAA") == *'tidak ditemukan'* ]] && echo 1)"
ok "format tiket aneh ditolak" "$([[ $(curl -s -m 10 "$B/cek?tiket=1'OR'1'='1") == *'Format nomor tiket'* ]] && echo 1)"
echo "[UPLOAD BERBAHAYA]"
T=$(tok /lapor); BASE=(-F "t=$T" -F "name=Pelapor Uji" -F "phone=081234567890" -F "cat=2" --form-string "title=Uji unggah berbahaya" --form-string "description=Menguji penolakan berkas yang bukan gambar asli dengan sungguh-sungguh." -F "kab=Metro" -F "lat=-5.11" -F "lng=105.30")
R=$(curl -s -m 20 -b $J -c $J "${BASE[@]}" -F "photos[]=@/tmp/evil.jpg;type=image/jpeg" $B/lapor)
ok "PHP berekstensi .jpg ditolak" "$([[ $R == *'Format foto harus'* ]] && echo 1)"
T=$(tok /lapor); BASE[0]="t=$T"; BASE=(-F "${BASE[@]:0:1}" "${BASE[@]:2}")
R=$(curl -s -m 20 -b $J -c $J -F "t=$T" -F "name=Pelapor Uji" -F "phone=081234567890" -F "cat=2" --form-string "title=Uji unggah berbahaya 2" --form-string "description=Menguji penolakan berkas yang bukan gambar asli dengan sungguh-sungguh." -F "kab=Metro" -F "lat=-5.11" -F "lng=105.30" -F "photos[]=@/tmp/fake.png;type=image/png" $B/lapor)
ok "GIF+script berlabel PNG: tidak lolos sbg PNG polos" "$([[ $R == *'Format foto harus'* || $R == *'tidak dapat diproses'* ]] && echo 1)"
echo "[VALIDASI LOKASI]"
T=$(tok /lapor); R=$(curl -s -m 20 -b $J -c $J -F "t=$T" -F "name=Pelapor Uji" -F "phone=081234567890" -F "cat=2" --form-string "title=Lokasi di luar Lampung" --form-string "description=Menguji koordinat di luar provinsi Lampung dengan sungguh-sungguh." -F "kab=Metro" -F "lat=-6.2" -F "lng=106.8" $B/lapor)
ok "koordinat Jakarta ditolak" "$([[ $R == *'luar wilayah Provinsi Lampung'* ]] && echo 1)"
echo; echo "HASIL: $PASS lulus, $FAIL gagal"
