"""Uji UI: navbar dropdown, kejujuran bank sampah (data demo), timeline cek status, struktur dashboard/analisis/beranda."""
import json,re,subprocess,urllib.request
from playwright.sync_api import sync_playwright
B='http://127.0.0.1:8080'; ok=0; bad=0
def T(n,c,x=''):
    global ok,bad
    if c: ok+=1; print('  OK  ',n)
    else: bad+=1; print('  GAGAL',n,x)
sql=lambda q: subprocess.run(['mysql','-uroot','-N','ecotrack','-e',q],capture_output=True,text=True).stdout.strip()
get=lambda path: urllib.request.urlopen(B+path).read().decode()
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(viewport={'width':1440,'height':900}); errs=[]; pg.on('pageerror',lambda e: errs.append(str(e)))
    print('NAVBAR')
    exp={'/':'Beranda','/dashboard':'Dashboard','/sipsn':'Data','/statistik':'Data','/peta':'Peta Persebaran','/lapor':'Layanan','/cek':'Layanan','/banksampah':'Layanan','/analisis':'Analisis','/lingkungan':'Informasi Lingkungan'}
    for path,label in exp.items():
        pg.goto(B+path,wait_until='domcontentloaded'); on=pg.eval_on_selector_all('.pn-links>a.on,.pn-links>.pn-dd>.on','e=>e.map(x=>x.textContent.trim())')
        T(f'menu aktif {path} = {label}',on==[label],str(on))
    labels=pg.eval_on_selector_all('.pn-links>a,.pn-links>.pn-dd>button','e=>e.map(x=>x.textContent.trim())'); T('7 menu utama sesuai spesifikasi',labels==['Beranda','Dashboard','Data','Peta Persebaran','Layanan','Analisis','Informasi Lingkungan'],str(labels))
    T('submenu Data & Layanan lengkap',pg.eval_on_selector_all('.pn-dd-card a b','e=>e.map(x=>x.textContent)')==['Data Timbulan Sampah','Statistik Tahunan','Lapor','Cek Status Laporan','Bank Sampah'])
    pg.hover('.pn-dd:nth-of-type(1) .pn-dd-btn'); pg.wait_for_timeout(350); T('dropdown terbuka saat hover',pg.evaluate("getComputedStyle(document.querySelector('.pn-dd-menu')).visibility")=='visible')
    pg.mouse.move(700,600); pg.click('.pn-dd:nth-of-type(2) .pn-dd-btn'); pg.wait_for_timeout(300); T('dropdown terbuka saat klik',pg.evaluate("getComputedStyle(document.querySelectorAll('.pn-dd-menu')[1]).visibility")=='visible')
    pg.keyboard.press('Escape'); pg.wait_for_timeout(300); T('Esc menutup dropdown',pg.evaluate("getComputedStyle(document.querySelectorAll('.pn-dd-menu')[1]).visibility")=='hidden')
    pg.set_viewport_size({'width':390,'height':844}); pg.goto(B+'/',wait_until='domcontentloaded'); pg.click('#pnBurger'); pg.wait_for_timeout(400)
    T('menu mobile memuat semua tautan',pg.eval_on_selector_all('#pnMenu a.l','e=>e.map(x=>x.getAttribute("href"))')[:8]==['/','/dashboard','/sipsn','/statistik','/peta','/lapor','/cek','/banksampah'])
    print('BANK SAMPAH')
    d=json.loads(get('/api/banksampah'))['data']; demo=[x for x in d if x['verified'] is False]
    T('API publik: entri demo tanpa telepon/alamat/jam/pengelola',all(not(x['phone'] or x['address'] or x['hours'] or x['manager']) for x in demo) and len(demo)>0)
    h=get('/banksampah'); T('direktori: tanpa nomor placeholder & tanpa tautan arah untuk data belum terverifikasi',not re.search(r'0813000000\d\d',h) and 'google.com/maps' not in h and 'Belum diverifikasi' in h)
    T('beranda: tanpa label "Data contoh"',get('/').count('Data contoh')==0)
    print('CEK STATUS')
    for st,exp6 in [('Dalam Proses',['done']*4+['now','todo']),('Selesai',['done']*6),('Menunggu',['done','now']+['todo']*4)]:
        tk=sql(f"SELECT ticket FROM reports WHERE status='{st}' LIMIT 1")
        if not tk: print('  (lewati, tak ada tiket',st,')'); continue
        pg.set_viewport_size({'width':1100,'height':900}); pg.goto(f'{B}/cek?tiket={tk}',wait_until='networkidle'); cls=pg.eval_on_selector_all('.ptl li','e=>e.map(x=>x.className)'); T(f'timeline 6 tahap untuk status {st}',cls==exp6,str(cls))
    T('halaman tiket tidak menampilkan nomor telepon pelapor',not re.search(r'08\d{9,}',pg.inner_text('body')))
    print('DASHBOARD / ANALISIS / BERANDA')
    pg.goto(B+'/dashboard',wait_until='networkidle'); pg.wait_for_timeout(1800)
    T('dashboard: 4 kartu KPI',pg.locator('#cards .stat-card').count()==4)
    T('dashboard: hanya grafik tren + 5 tertinggi (tanpa duplikat)',pg.eval_on_selector_all('canvas','e=>e.map(x=>x.id)')==['cTrend','cTop'])
    T('dashboard: matriks kinerja dipindah dari dashboard',pg.locator('#matrixBody').count()==0)
    T('dashboard: bagian timbulan & laporan dipisah',pg.eval_on_selector_all('.dash-sec','e=>e.length')==2)
    pg.goto(B+'/analisis',wait_until='networkidle'); pg.wait_for_timeout(1800)
    T('analisis: matriks kinerja wilayah tampil',pg.locator('#matrixBody tr').count()>=10)
    T('analisis: tanpa kotak proyeksi/prediksi',pg.locator('text=Proyeksi / prediksi').count()==0 and pg.locator('text=Keterbatasan data').count()==1)
    pg.goto(B+'/sipsn',wait_until='networkidle'); T('data timbulan: sumber & satuan & pembaruan tampil',all(t in pg.inner_text('.ph-meta') for t in ['Sumber: SIPSN KLHK','ton/hari','diperbarui']) or 'Tanggal pembaruan' in pg.inner_text('.ph-meta'))
    T('tanpa galat JS',not errs,str(errs[:2]))
    print(f'\nHASIL: {ok} lulus, {bad} gagal'); b.close()
