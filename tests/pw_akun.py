import subprocess, re
from playwright.sync_api import sync_playwright
B='http://127.0.0.1:8080'; ok=0; bad=0
"""Uji halaman /akun untuk tiga peran (profil, validasi, sandi, CSRF, isolasi data). Butuh DB demo (sandi uji password123)."""
def T(name,cond,extra=''):
    global ok,bad
    if cond: ok+=1; print('  OK  ',name)
    else: bad+=1; print('  GAGAL',name,extra)
def sql(q): return subprocess.run(['mysql','-uroot','-N','ecotrack','-e',q],capture_output=True,text=True).stdout.strip()
def login(ctx,em,pw='password123'):
    pg=ctx.new_page(); pg.goto(B+'/login',wait_until='networkidle'); pg.fill('input[name=email]',em); pg.fill('input[name=password]',pw); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle'); return pg
with sync_playwright() as p:
    b=p.chromium.launch()
    # ---- tanpa login
    c0=b.new_context(); r=c0.request.get(B+'/akun',max_redirects=0); T('tanpa login /akun diarahkan ke login',r.status in (301,302,303) and 'login' in r.headers.get('location',''))
    # ---- MASYARAKAT
    print('MASYARAKAT'); c=b.new_context(); pg=login(c,'warga@ecotrack.test'); pg.goto(B+'/akun',wait_until='networkidle')
    T('judul "Akun Saya" + breadcrumb',pg.inner_text('h1')=='Akun Saya' and 'Pengaturan Akun' in pg.inner_text('.crumbs'))
    n_db=int(sql("SELECT COUNT(*) FROM reports r JOIN users u ON u.id=r.user_id WHERE u.email='warga@ecotrack.test'")); 
    T(f'KPI total laporan = DB ({n_db})',pg.inner_text('.kpi-row .kpi:nth-child(1) .v').strip()==str(n_db))
    tick=pg.eval_on_selector_all('.eco-table tbody tr td:first-child','e=>e.map(x=>x.textContent.trim())')
    T('daftar laporan hanya milik sendiri',all(sql(f"SELECT u.email FROM reports r JOIN users u ON u.id=r.user_id WHERE r.ticket='{t}'")=='warga@ecotrack.test' for t in tick) and len(tick)>0)
    # validasi nama pendek
    pg.fill('#name','Al'); pg.click('#profil button[type=submit]'); pg.wait_for_load_state('networkidle')
    T('nama < 3 karakter ditolak + pesan',  'minimal 3' in pg.inner_text('#profil') and sql("SELECT name FROM users WHERE email='warga@ecotrack.test'")=='Warga Demo')
    T('input yang salah tidak hilang (nama "Al" tetap di formulir)',pg.input_value('#name')=='Al')
    pg.fill('#name','Warga Demo Baru'); pg.fill('#phone','abc'); pg.click('#profil button[type=submit]'); pg.wait_for_load_state('networkidle')
    T('telepon tidak valid ditolak',  'tidak valid' in pg.inner_text('#profil'))
    pg.fill('#name','Warga Demo Baru'); pg.fill('#phone','081234567890'); pg.click('#profil button[type=submit]'); pg.wait_for_load_state('networkidle')
    T('simpan profil berhasil + flash',  'Profil diperbarui' in pg.inner_text('.alert-success') and sql("SELECT CONCAT(name,'|',phone) FROM users WHERE email='warga@ecotrack.test'")=='Warga Demo Baru|081234567890')
    T('nama baru tampil di topbar & sidebar','Warga Demo Baru' in pg.inner_text('.eco-top') and 'Warga Demo Baru' in pg.inner_text('.side-user'))
    T('audit account.profile tercatat',int(sql("SELECT COUNT(*) FROM audit_log WHERE action='account.profile'"))>=1)
    # tamper: role & email lewat POST biasa harus diabaikan
    tok=pg.get_attribute('body','data-csrf')
    pg.evaluate("""async(t)=>{const f=new URLSearchParams({act:'profile',name:'Warga Demo Baru',phone:'081234567890',role:'admin',email:'hacker@x.id',is_active:'0'});f.append('_csrf',t);f.append('csrf',t);f.append('csrf_token',t);await fetch('/akun',{method:'POST',body:f,headers:{'X-CSRF-Token':t}})}""",tok)
    T('role & email tidak bisa diubah via POST',sql("SELECT CONCAT(role,'|',email,'|',is_active) FROM users WHERE email='warga@ecotrack.test'")=='masyarakat|warga@ecotrack.test|1')
    # CSRF: POST tanpa token tidak mengubah apa pun
    r=c.request.post(B+'/akun',form={'act':'profile','name':'TanpaCSRF','phone':''},max_redirects=0)
    T('POST tanpa CSRF ditolak dan data tak berubah',sql("SELECT name FROM users WHERE email='warga@ecotrack.test'")=='Warga Demo Baru',f'status {r.status}')
    # password
    def pw(cur,new,conf):
        pg.goto(B+'/akun',wait_until='networkidle'); pg.fill('#cur',cur); pg.fill('#password',new); pg.fill('#password2',conf); pg.click('#keamanan button[type=submit]'); pg.wait_for_load_state('networkidle')
    pw('salahsandi1','BaruKuat123','BaruKuat123'); T('sandi lama salah ditolak','saat ini salah' in pg.inner_text('#keamanan'))
    pw('password123','BaruKuat123','Beda12345'); T('konfirmasi tidak sama ditolak','Konfirmasi tidak sama' in pg.inner_text('#keamanan'))
    pg.goto(B+'/akun',wait_until='networkidle'); pg.fill('#cur','password123'); pg.fill('#password','abc'); pg.fill('#password2','abc'); pg.evaluate("document.querySelector('#keamanan form').noValidate=true"); pg.click('#keamanan button[type=submit]'); pg.wait_for_load_state('networkidle')
    T('sandi lemah ditolak server (minimal 8 karakter)','minimal 8' in pg.inner_text('#keamanan'))
    h0=sql("SELECT password FROM users WHERE email='warga@ecotrack.test'")
    pw('password123','BaruKuat123','BaruKuat123'); T('ganti sandi berhasil',  'berhasil diubah' in pg.inner_text('.alert-success') and sql("SELECT password FROM users WHERE email='warga@ecotrack.test'")!=h0)
    pw('BaruKuat123','password123','password123'); T('kembali ke sandi awal (uji ulang login)', 'berhasil diubah' in pg.inner_text('.alert-success'))
    # tampil/sembunyi sandi & meter
    pg.goto(B+'/akun',wait_until='networkidle'); pg.click('[data-toggle-pw=cur]'); T('tombol tampilkan sandi bekerja',pg.get_attribute('#cur','type')=='text')
    pg.click('[data-toggle-pw=cur]'); T('tombol sembunyikan sandi kembali',pg.get_attribute('#cur','type')=='password')
    w0=pg.evaluate("getComputedStyle(document.querySelector('[data-pw-meter=password]')).width"); pg.fill('#password','Abcdef123!xyz'); pg.wait_for_timeout(250)
    w1=pg.evaluate("getComputedStyle(document.querySelector('[data-pw-meter=password]')).width"); T('indikator kekuatan sandi berubah saat mengetik',w0!=w1,f'{w0}->{w1}')
    # akses silang
    for path in ['/admin','/admin/audit','/admin/pengguna','/admin/kualitas-data','/petugas']:
        r=c.request.get(B+path,max_redirects=0); T(f'masyarakat dilarang {path}',r.status in (302,303,403,404) and r.status!=200,str(r.status))
    # ---- PETUGAS
    print('PETUGAS'); c2=b.new_context(); pg=login(c2,'petugas@ecotrack.test'); pg.goto(B+'/akun',wait_until='networkidle')
    T('judul petugas',pg.inner_text('h1')=='Akun Saya — Petugas Lapangan')
    mine=sql("SELECT COUNT(*) FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN users u ON u.id=o.user_id WHERE u.email='petugas@ecotrack.test'")
    T(f'KPI total tugas = DB ({mine})',pg.inner_text('.kpi-row .kpi:nth-child(1) .v').strip()==mine)
    tick=pg.eval_on_selector_all('.eco-table tbody tr td:first-child','e=>e.map(x=>x.textContent.trim())')
    foreign=[t for t in tick if sql(f"SELECT u.email FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN users u ON u.id=o.user_id JOIN reports r ON r.id=ra.report_id WHERE r.ticket='{t}'")!='petugas@ecotrack.test']
    T('hanya tugas milik petugas ini',len(tick)>0 and not foreign,str(foreign))
    other=sql("SELECT r.id FROM report_assignments ra JOIN officers o ON o.id=ra.officer_id JOIN users u ON u.id=o.user_id JOIN reports r ON r.id=ra.report_id WHERE u.email<>'petugas@ecotrack.test' LIMIT 1")
    if other:
        r=c2.request.get(B+f'/petugas/tugas/{other}'); T('tugas petugas lain tidak dapat dibuka (404)',r.status==404,str(r.status))
    T('wilayah kerja read-only',pg.get_attribute('#profil input[value="Bandar Lampung"]','readonly') is not None)
    T('link Detail tugas valid',pg.eval_on_selector('.eco-table tbody a.btn','a=>a.getAttribute("href")').startswith('/petugas/tugas/'))
    # ---- ADMIN
    print('ADMIN'); c3=b.new_context(); pg=login(c3,'admin@ecotrack.test'); pg.goto(B+'/akun',wait_until='networkidle')
    T('judul admin',pg.inner_text('h1')=='Akun Saya — Administrator DLH Provinsi Lampung')
    links=pg.eval_on_selector_all('#otorisasi a.perm','e=>e.map(x=>x.getAttribute("href"))')
    codes=[c3.request.get(B+l).status for l in links]
    T(f'{len(links)} modul hak akses: semua tautan 200',len(links)==8 and all(x==200 for x in codes),str(codes))
    T('tombol Lihat Semua Aktivitas → /admin/audit',pg.get_attribute('a[href="/admin/audit"]','href')=='/admin/audit' and c3.request.get(B+'/admin/audit').status==200)
    nu=sql("SELECT COUNT(*) FROM users"); T(f'KPI pengguna = DB ({nu})',pg.inner_text('.kpi-row .kpi:nth-child(1) .v').strip()==nu)
    T('tidak ada token/rahasia di halaman admin',not re.search(r'(secret|token=|api[_-]?key|DB_PASS)',pg.content(),re.I))
    pg.goto(B+'/admin/kualitas-data',wait_until='networkidle'); T('halaman Kualitas Data tampil untuk admin (8 pemeriksaan)',pg.inner_text('h1').startswith('Kualitas data')and pg.eval_on_selector_all('section.dq','e=>e.length')==8)
    T('Kualitas Data: data demo tanpa galat',pg.query_selector('section.dq-err') is None)
    print(f'\nHASIL: {ok} lulus, {bad} gagal'); b.close()
    sql("UPDATE users SET name='Warga Demo',phone=NULL WHERE email='warga@ecotrack.test'")
