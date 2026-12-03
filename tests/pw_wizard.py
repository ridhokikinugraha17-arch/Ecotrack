from playwright.sync_api import sync_playwright
import re,subprocess
B='http://127.0.0.1:8080'; ok=0; bad=0
def T(n,c,x=''):
    global ok,bad
    if c: ok+=1; print('  OK  ',n)
    else: bad+=1; print('  GAGAL',n,x)
"""Uji form laporan 3 tahap end-to-end (validasi per tahap, peta, foto, ringkasan, kirim, tiket)."""
import zlib,struct
def make_png(w=24,h=24):
    raw=b''.join(b'\x00'+bytes([40,140,70])*w for _ in range(h)); c=lambda t,d: struct.pack('>I',len(d))+t+d+struct.pack('>I',zlib.crc32(t+d)&0xffffffff)
    return b'\x89PNG\r\n\x1a\n'+c(b'IHDR',struct.pack('>IIBBBBB',w,h,8,2,0,0,0))+c(b'IDAT',zlib.compress(raw))+c(b'IEND',b'')
open('/tmp/ok.png','wb').write(make_png())
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(viewport={'width':1440,'height':900}); errs=[]
    pg.on('pageerror',lambda e: errs.append(str(e)))
    pg.goto(B+'/lapor',wait_until='networkidle'); pg.wait_for_timeout(600)
    vis=lambda n: pg.evaluate(f"getComputedStyle(document.querySelector('[data-step=\"{n}\"]')).display!=='none'")
    T('awal: hanya tahap 1 tampil',vis(1) and not vis(2) and not vis(3))
    T('honeypot Website tidak terlihat pengguna',pg.evaluate("(()=>{const r=document.querySelector('.hp').getBoundingClientRect();return r.right<0||r.left<-1000})()"))
    # validasi tahap 1
    pg.click('#btnNext'); T('tahap 1 kosong: tidak lanjut + pesan galat',vis(1) and pg.locator('.field-err.js').count()>=3)
    pg.select_option('#cat',index=1); pg.fill('#title','abc'); pg.fill('#description','pendek'); pg.click('#btnNext'); T('judul/deskripsi pendek ditolak',vis(1) and 'minimal 8' in pg.inner_text('[data-step="1"]'))
    pg.fill('#title','Tumpukan sampah menutup saluran air'); pg.fill('#description','Sampah rumah tangga menumpuk selama dua minggu dan menutup saluran air di tepi jalan.')
    pg.click('#btnNext'); pg.wait_for_timeout(400); T('lanjut ke tahap 2',vis(2) and not vis(1))
    T('indikator progres: tahap 1 selesai, tahap 2 aktif',pg.evaluate("document.querySelector('[data-s=\"1\"]').classList.contains('done')&&document.querySelector('[data-s=\"2\"]').classList.contains('on')"))
    # tahap 2: lokasi wajib
    pg.click('#btnNext'); T('tahap 2 tanpa lokasi ditolak',vis(2) and pg.locator('[data-step="2"] .field-err.js').count()>=1)
    pg.select_option('#kab',index=1); pg.fill('#lat','-5.4295'); pg.fill('#lng','105.2610'); pg.dispatch_event('#lat','change')
    sz=pg.evaluate("document.getElementById('pickMap').getBoundingClientRect().width"); T(f'peta pemilih berukuran benar di tahap 2 ({round(sz)}px)',sz>300)
    pg.fill('#lat','-1.0'); pg.click('#btnNext'); T('koordinat di luar Lampung ditolak',vis(2) and 'luar wilayah' in pg.inner_text('[data-step="2"]'))
    pg.fill('#lat','-5.4295'); pg.fill('#lng','105.2610')
    # foto: format salah ditolak, foto valid diterima (png kecil)
    import base64
    open('/tmp/bad.txt','w').write('bukan gambar')
    pg.set_input_files('#photos','/tmp/bad.txt'); pg.wait_for_timeout(500); n0=pg.locator('#previews .preview').count(); T('berkas non-gambar tidak masuk pratinjau',n0==0)
    pg.set_input_files('#photos','/tmp/ok.png'); pg.wait_for_timeout(1200); T('foto PNG valid tampil di pratinjau',pg.locator('#previews .preview').count()==1)
    pg.click('#btnNext'); pg.wait_for_timeout(400); T('lanjut ke tahap 3 + ringkasan',vis(3) and 'Tumpukan sampah' in pg.inner_text('#review') and '1 foto' in pg.inner_text('#review'))
    T('tombol Kirim tampil, Lanjut tersembunyi',pg.is_visible('#btnSend') and not pg.is_visible('#btnNext'))
    pg.fill('#name','Al'); pg.fill('#phone','123'); pg.click('#btnSend'); pg.wait_for_timeout(300); T('tahap 3: nama/telepon salah & belum konfirmasi ditolak',pg.locator('[data-step="3"] .field-err.js').count()>=2 and pg.is_visible('#confirmErr'))
    pg.fill('#name','Budi Santoso'); pg.fill('#phone','081234567890'); pg.check('#confirm')
    pg.click('#btnBack'); pg.wait_for_timeout(300); T('tombol Kembali ke tahap 2 (data terjaga)',vis(2) and pg.input_value('#lat')=='-5.4295'); pg.click('#btnNext'); pg.wait_for_timeout(300)
    n_before=int(subprocess.run(['mysql','-uroot','-N','ecotrack','-e',"SELECT COUNT(*) FROM reports"],capture_output=True,text=True).stdout)
    pg.click('#btnSend'); pg.wait_for_url('**/cek?tiket=*',timeout=15000); pg.wait_for_load_state('networkidle')
    tk=re.search(r'tiket=([A-Z0-9\-]+)',pg.url).group(1)
    n_after=int(subprocess.run(['mysql','-uroot','-N','ecotrack','-e',"SELECT COUNT(*) FROM reports"],capture_output=True,text=True).stdout)
    T(f'laporan terkirim & tiket dibuat ({tk})',n_after==n_before+1 and tk.startswith('ECO-'))
    imgs=subprocess.run(['mysql','-uroot','-N','ecotrack','-e',f"SELECT COUNT(*) FROM report_images ri JOIN reports r ON r.id=ri.report_id WHERE r.ticket='{tk}'"],capture_output=True,text=True).stdout.strip(); T('foto tersimpan untuk laporan',imgs=='1',imgs)
    pg.screenshot(path='/home/claude/shots/cek_after_lapor.png',full_page=True)
    # server-side error -> buka tahap yang bermasalah (kirim tanpa JS validasi)
    print('galat JS:',errs); T('tanpa galat JS',not errs)
    print(f'\nHASIL: {ok} lulus, {bad} gagal'); b.close()
