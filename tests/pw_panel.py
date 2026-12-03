"""Uji navigasi horizontal panel (admin/petugas/masyarakat) dan halaman auth: tanpa sidebar, tanpa overflow, menu aktif, sticky, dropdown, hamburger."""
from playwright.sync_api import sync_playwright
B='http://127.0.0.1:8080'; ok=0; bad=0
def T(n,c,x=''):
    global ok,bad
    if c: ok+=1; print('  OK  ',n)
    else: bad+=1; print('  GAGAL',n,x)
USERS={'admin':('admin@ecotrack.test',['/admin','/admin/laporan','/admin/banksampah','/admin/pengguna','/admin/audit','/admin/kualitas-data','/akun'],['Ringkasan','Laporan','Bank Sampah','Fasilitas','SIPSN','Kualitas Data','Pengguna','Audit Log','Akun Saya']),
 'petugas':('petugas@ecotrack.test',['/petugas','/akun'],['Tugas Saya','Akun Saya']),'masyarakat':('warga@ecotrack.test',['/akun'],['Akun Saya','Buat Laporan','Cek Status'])}
W=[(1920,1080),(1440,900),(1366,768),(768,1024),(430,932),(375,812)]
with sync_playwright() as p:
    b=p.chromium.launch(); pg=b.new_page(); print('AUTH')
    for path in ['/login','/daftar','/lupa-sandi']:
        res=[]
        for w,h in W:
            pg.set_viewport_size({'width':w,'height':h}); pg.goto(B+path,wait_until='domcontentloaded'); pg.wait_for_timeout(120)
            res.append(pg.evaluate("document.documentElement.scrollWidth-innerWidth")==0 and pg.locator('#pubNav').count()==1 and pg.locator('.eco-side').count()==0)
        T(f'{path}: navbar global, tanpa sidebar & overflow di 6 lebar',all(res))
    for role,(em,paths,menu) in USERS.items():
        print(role.upper()); c=b.new_context(); pg=c.new_page(); errs=[]; pg.on('pageerror',lambda e: errs.append(str(e)))
        pg.goto(B+'/login',wait_until='networkidle'); pg.fill('input[name=email]',em); pg.fill('input[name=password]','password123'); pg.click('button[type=submit]'); pg.wait_for_load_state('networkidle')
        pg.set_viewport_size({'width':1440,'height':900}); pg.goto(B+paths[0],wait_until='networkidle')
        T('menu panel lengkap & berurutan',pg.eval_on_selector_all('.pb-i','e=>e.map(x=>x.textContent.trim())')==menu)
        T('tanpa sidebar kiri',pg.locator('.eco-side,.side-nav').count()==0 and pg.evaluate("getComputedStyle(document.querySelector('main')).marginLeft")=='0px')
        T('profil + peran di navbar, tombol Keluar tersedia',pg.locator('#pubNav .top-user').count()==1 and pg.locator('#pubNav a[href="/logout"]').count()>=1)
        bad_pages=[]
        for path in paths:
            for w,h in W:
                pg.set_viewport_size({'width':w,'height':h}); pg.goto(B+path,wait_until='networkidle'); pg.wait_for_timeout(150)
                r=pg.evaluate("""()=>({o:document.documentElement.scrollWidth-innerWidth,top:Math.round(document.querySelector('.panel-bar').getBoundingClientRect().top),on:document.querySelectorAll('.pb-i.on').length,tap:Math.min(...[...document.querySelectorAll('.pb-i')].map(e=>e.getBoundingClientRect().height))|0})""")
                if r['o']>0 or r['top']!=68 or (path in ('/admin','/petugas','/akun') and r['on']!=1) or (w<=430 and r['tap']<44): bad_pages.append((path,w,r))
        T(f'{len(paths)} halaman x 6 lebar: tanpa overflow, bar tepat di bawah navbar, menu aktif tunggal, target sentuh >=44px (mobile)',not bad_pages,str(bad_pages[:2]))
        pg.set_viewport_size({'width':1440,'height':900}); pg.goto(B+paths[0],wait_until='networkidle'); pg.evaluate("scrollTo(0,600)"); pg.wait_for_timeout(250)
        T('bar panel sticky di bawah navbar saat scroll',pg.evaluate("Math.round(document.querySelector('.panel-bar').getBoundingClientRect().top)")==68)
        pg.hover('.pn-dd:nth-of-type(1) .pn-dd-btn'); pg.wait_for_timeout(350); T('dropdown navbar tampil di atas bar panel',pg.evaluate("(()=>{const m=document.querySelector('.pn-dd-card a').getBoundingClientRect();return !!document.elementFromPoint(m.x+20,m.y+10).closest('.pn-dd-card')})()"))
        pg.set_viewport_size({'width':390,'height':800}); pg.goto(B+paths[0],wait_until='networkidle'); pg.click('#pnBurger'); pg.wait_for_timeout(350); ls=pg.eval_on_selector_all('#pnMenu a','e=>e.map(x=>x.getAttribute("href"))')
        T('hamburger mobile: tautan publik + Panel saya + Keluar',all(x in ls for x in ['/dashboard','/lapor','/logout']) and any(x in ls for x in ('/admin','/petugas','/akun')))
        T('tanpa galat JS',not errs,str(errs[:1])); c.close()
    print(f'\nHASIL: {ok} lulus, {bad} gagal'); b.close()
