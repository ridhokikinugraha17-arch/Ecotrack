#!/bin/bash
# Uji RBAC dan alur penanganan laporan: admin verifikasi -> disposisi -> petugas mulai -> selesai. Server di :8080.
B=${B:-http://127.0.0.1:8080}; PASS=0; FAIL=0; SQL="mariadb -uroot -h127.0.0.1 ecotrack -N -e"
ok(){ if [ "$2" = "1" ]; then echo "  PASS  $1"; PASS=$((PASS+1)); else echo "  FAIL  $1  ($3)"; FAIL=$((FAIL+1)); fi; }
tok(){ curl -s -m 10 -b $1 -c $1 "$B$2" | grep -o 'name="t" value="[a-f0-9]*"' | head -1 | sed 's/.*value="//;s/"//'; }
login(){ rm -f $1; T=$(tok $1 /login); curl -s -m 10 -b $1 -c $1 -o /dev/null -d "t=$T&email=$2&password=${3:-password123}" $B/login; }
code(){ curl -s -m 10 -b $1 -o /dev/null -w %{http_code} "$B$2"; }
post(){ J=$1; P=$2; shift 2; T=$(tok $J "$P"); curl -s -m 20 -b $J -c $J -o /dev/null -w "%{http_code}" -F "t=$T" "$@" "$B$P"; }
A=/tmp/ja.txt; P1=/tmp/jp1.txt; P2=/tmp/jp2.txt; W=/tmp/jw.txt; N=/tmp/jn.txt; rm -f $N
login $A admin@ecotrack.test; login $P1 petugas@ecotrack.test; login $P2 petugas2@ecotrack.test; login $W warga@ecotrack.test
echo "[RBAC]"
for pth in /admin /admin/laporan /admin/banksampah /admin/sipsn /admin/pengguna /admin/audit /admin/fasilitas /export/laporan.csv /api/admin/laporan; do
  ok "anonim ditolak $pth" "$([[ $(code $N $pth) =~ ^(302|401)$ ]] && echo 1)" "$(code $N $pth)"; done
for pth in /admin /admin/laporan /admin/sipsn /admin/pengguna /admin/audit /export/laporan.csv /petugas; do
  c=$(code $W $pth); ok "warga ditolak $pth" "$([[ $c == 403 ]] && echo 1)" "$c"; done
for pth in /admin /admin/pengguna /admin/audit /admin/sipsn /admin/banksampah; do c=$(code $P1 $pth); ok "petugas ditolak $pth" "$([[ $c == 403 ]] && echo 1)" "$c"; done
ok "admin tidak masuk /petugas" "$([[ $(code $A /petugas) == 403 ]] && echo 1)"
ok "admin akses /admin" "$([[ $(code $A /admin) == 200 ]] && echo 1)"
for pth in /admin/laporan /admin/banksampah /admin/banksampah/baru /admin/fasilitas /admin/sipsn /admin/pengguna /admin/audit /akun; do c=$(code $A $pth); ok "admin 200 $pth" "$([[ $c == 200 ]] && echo 1)" "$c"; done
ok "petugas akses /petugas" "$([[ $(code $P1 /petugas) == 200 ]] && echo 1)"
echo "[ALUR LAPORAN]"
rm -f /tmp/jw0.txt; T=$(tok /tmp/jw0.txt /lapor)
R=$(curl -s -m 20 -b /tmp/jw0.txt -c /tmp/jw0.txt -o /dev/null -w "%{redirect_url}" -F "t=$T" -F "name=Warga Pelapor" -F "phone=081298765432" -F "cat=1" -F "urgency=tinggi" --form-string "title=Alur penanganan uji otomatis" --form-string "description=Laporan untuk menguji alur verifikasi hingga selesai secara otomatis dan menyeluruh." -F "kab=Metro" -F "kec=Metro Pusat" -F "lat=-5.1130" -F "lng=105.3067" $B/lapor)
TK=$(echo $R | grep -o 'ECO-[0-9]*-[A-F0-9]*'); RID=$($SQL "SELECT id FROM reports WHERE ticket='$TK'"); echo "     tiket $TK (id $RID)"
ok "notifikasi laporan baru ke admin" "$([[ $($SQL "SELECT COUNT(*) FROM notifications WHERE user_id=1 AND message LIKE '%$TK%'") -ge 1 ]] && echo 1)"
ok "petugas TIDAK bisa buka laporan belum ditugaskan" "$([[ $(code $P1 /petugas/tugas/$RID) == 404 ]] && echo 1)" "$(code $P1 /petugas/tugas/$RID)"
c=$(post $A /admin/laporan/$RID -F act=assign -F officer=1); ok "disposisi sebelum verifikasi ditolak (status tetap Menunggu)" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Menunggu ]] && echo 1)"
post $A /admin/laporan/$RID -F act=verify -F "note=Sudah diperiksa" >/dev/null; ok "verifikasi -> Diverifikasi" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Diverifikasi ]] && echo 1)"
OFF1=$($SQL "SELECT id FROM officers WHERE user_id=2"); post $A /admin/laporan/$RID -F act=assign -F officer=$OFF1 >/dev/null
ok "disposisi -> Ditugaskan" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Ditugaskan ]] && echo 1)"
ok "notifikasi penugasan ke petugas" "$([[ $($SQL "SELECT COUNT(*) FROM notifications WHERE user_id=2 AND message LIKE '%$TK%'") -ge 1 ]] && echo 1)"
ok "petugas#1 melihat tugasnya" "$([[ $(code $P1 /petugas/tugas/$RID) == 200 ]] && echo 1)"
ok "petugas#2 DITOLAK (bukan tugasnya)" "$([[ $(code $P2 /petugas/tugas/$RID) == 404 ]] && echo 1)" "$(code $P2 /petugas/tugas/$RID)"
post $P2 /petugas/tugas/$RID -F act=finish -F "note=Mencoba menyelesaikan laporan orang lain" >/dev/null; ok "petugas#2 tak bisa mengubah status" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Ditugaskan ]] && echo 1)"
post $P1 /petugas/tugas/$RID -F act=finish -F "note=Terlalu cepat selesai tanpa mulai" >/dev/null; ok "lompat Ditugaskan->Selesai ditolak" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Ditugaskan ]] && echo 1)"
post $P1 /petugas/tugas/$RID -F act=start -F glat=-5.1131 -F glng=105.3068 -F photos[]=@/tmp/test_small.png >/dev/null; ok "petugas mulai -> Dalam Proses" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == 'Dalam Proses' ]] && echo 1)"
ok "foto lapangan tersimpan (kind=lapangan)" "$([[ $($SQL "SELECT COUNT(*) FROM report_images WHERE report_id=$RID AND kind='lapangan'") == 1 ]] && echo 1)"
ok "GPS petugas tersimpan di riwayat" "$([[ $($SQL "SELECT COUNT(*) FROM report_updates WHERE report_id=$RID AND lat IS NOT NULL") == 1 ]] && echo 1)"
post $P1 /petugas/tugas/$RID -F act=finish -F "note=pendek" >/dev/null; ok "selesai tanpa catatan memadai ditolak" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == 'Dalam Proses' ]] && echo 1)"
post $P1 /petugas/tugas/$RID -F act=finish -F "note=Sampah telah diangkut dan area dibersihkan oleh tim." -F glat=-5.1130 -F glng=105.3067 >/dev/null; ok "selesai -> Selesai" "$([[ $($SQL "SELECT status FROM reports WHERE id=$RID") == Selesai ]] && echo 1)"
ok "resolved_at terisi" "$([[ $($SQL "SELECT resolved_at IS NOT NULL FROM reports WHERE id=$RID") == 1 ]] && echo 1)"
ok "notifikasi selesai ke admin" "$([[ $($SQL "SELECT COUNT(*) FROM notifications WHERE user_id=1 AND message LIKE '%$TK%diselesaikan%'") -ge 1 ]] && echo 1)"
ok "riwayat lengkap (>=5 entri)" "$([[ $($SQL "SELECT COUNT(*) FROM report_updates WHERE report_id=$RID") -ge 5 ]] && echo 1)" "$($SQL "SELECT COUNT(*) FROM report_updates WHERE report_id=$RID")"
ok "audit: status, assign, photos tercatat" "$([[ $($SQL "SELECT COUNT(DISTINCT action) FROM audit_log WHERE entity_id=$RID AND action IN ('report.status','report.assign','report.photos')") == 3 ]] && echo 1)"
PUB=$(curl -s -m 10 "$B/cek?tiket=$TK"); ok "publik: status Selesai + catatan petugas" "$([[ $PUB == *'Sampah telah diangkut'* && $PUB == *Selesai* ]] && echo 1)"
ok "publik: nama petugas TIDAK bocor" "$([[ $PUB != *'Petugas Lapangan'* ]] && echo 1)"
ok "publik: telepon pelapor TIDAK bocor" "$([[ $PUB != *081298765432* ]] && echo 1)"
ok "BA cetak (petugas)" "$([[ $(curl -s -m 10 -b $P1 "$B/petugas/tugas/$RID?cetak=1") == *'BERITA ACARA'* ]] && echo 1)"
ok "BA cetak (admin)" "$([[ $(curl -s -m 10 -b $A "$B/admin/laporan/$RID?cetak=1") == *'BERITA ACARA'* ]] && echo 1)"
echo "[HAPUS + CSRF]"
c=$(curl -s -m 10 -b $A -o /dev/null -w %{http_code} -d "act=delete&confirm=HAPUS" $B/admin/laporan/$RID); ok "hapus tanpa CSRF ditolak (419)" "$([[ $c == 419 ]] && echo 1)" "$c"
post $A /admin/laporan/$RID -F act=delete -F confirm=salah >/dev/null; ok "hapus tanpa konfirmasi HAPUS gagal" "$([[ $($SQL "SELECT COUNT(*) FROM reports WHERE id=$RID") == 1 ]] && echo 1)"
post $A /admin/laporan/$RID -F act=delete -F confirm=HAPUS >/dev/null; ok "hapus dengan konfirmasi berhasil (+cascade)" "$([[ $($SQL "SELECT COUNT(*) FROM reports WHERE id=$RID")$($SQL "SELECT COUNT(*) FROM report_updates WHERE report_id=$RID") == 00 ]] && echo 1)"
ok "audit report.delete tercatat" "$([[ $($SQL "SELECT COUNT(*) FROM audit_log WHERE action='report.delete' AND detail LIKE '$TK%'") == 1 ]] && echo 1)"
echo; echo "HASIL: $PASS lulus, $FAIL gagal"
