import asyncio, os, re, sys
from playwright.async_api import async_playwright
B='http://127.0.0.1:8080'; OUT='/home/claude/work/shots'; R=[]
def rec(name,ok,info=''):
    R.append(ok); print(('  PASS  ' if ok else '  FAIL  ')+name+(f'  ({info})' if info and not ok else ''))
async def login(pg,email,pw='password123'):
    await pg.goto(B+'/login'); await pg.fill('#email',email); await pg.fill('#password',pw)
    await pg.click('button[type=submit]'); await pg.wait_for_load_state('load'); await pg.wait_for_timeout(300)
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch()
        # ---------- A. Form laporan: GPS diizinkan ----------
        ctx=await b.new_context(viewport={'width':1280,'height':900},permissions=['geolocation'],geolocation={'latitude':-5.1130,'longitude':105.3067,'accuracy':25})
        pg=await ctx.new_page(); errs=[]; pg.on('pageerror',lambda e:errs.append(str(e)[:150]))
        pg.on('console',lambda m:errs.append(m.text[:150]) if m.type=='error' and 'tile' not in m.text and 'ERR_' not in m.text else None)
        print('[FORM LAPOR di browser]')
        await pg.goto(B+'/lapor'); await pg.wait_for_timeout(800)
        rec('peta pemilih dirender (Leaflet)', await pg.evaluate("!!document.querySelector('#pickMap .leaflet-pane')"))
        rec('GPS TIDAK diminta sebelum tombol ditekan', await pg.input_value('#lat')=='')
        await pg.select_option('#cat','2'); await pg.fill('#title','Uji browser tumpukan sampah'); await pg.fill('#description','Menguji pengiriman formulir lengkap dari browser dengan foto dan GPS.'); await pg.click('#btnNext'); await pg.wait_for_timeout(500)  # tahap 1 -> 2
        await pg.click('#btnGps'); await pg.wait_for_timeout(900)
        lat=await pg.input_value('#lat'); rec('GPS terisi setelah klik (izin diberikan)', lat.startswith('-5.113'), lat)
        rec('penanda muncul di peta', await pg.evaluate("document.querySelectorAll('#pickMap .leaflet-marker-icon').length")==1)
        box=await pg.locator('#pickMap').bounding_box(); await pg.mouse.click(box['x']+box['width']*.3,box['y']+box['height']*.4); await pg.wait_for_timeout(300)
        rec('klik peta mengubah koordinat', await pg.input_value('#lat')!=lat)
        await pg.fill('#lat','-6.2'); await pg.fill('#lng','106.8'); await pg.dispatch_event('#lat','change'); await pg.wait_for_timeout(200)
        rec('koordinat luar Lampung ditolak di UI', 'luar wilayah' in (await pg.inner_text('#gpsState')))
        await pg.fill('#lat','-5.4295'); await pg.fill('#lng','105.2610'); await pg.dispatch_event('#lat','change')
        await pg.set_input_files('#photos',['/tmp/test_big.jpg','/tmp/test_small.png','/tmp/evil.jpg']); await pg.wait_for_timeout(1500)
        n=await pg.locator('#previews .preview').count(); rec('pratinjau 2 foto valid (file .jpg palsu ditolak)', n==2, f'{n} pratinjau')
        sz=await pg.evaluate("[...document.querySelector('#photos').files].map(f=>[f.type,f.size])"); rec('foto dikompres ke JPEG <500KB', all(t=='image/jpeg' and s<500000 for t,s in sz), str(sz))
        await pg.click('#previews .preview button'); await pg.wait_for_timeout(200); rec('hapus pratinjau bekerja', await pg.locator('#previews .preview').count()==1)
        await pg.select_option('#kab','Bandar Lampung') if await pg.locator('#kab').input_value()=='' else None
        await pg.click('#btnNext'); await pg.wait_for_timeout(500)  # tahap 2 -> 3
        await pg.fill('#name','Penguji Browser'); await pg.fill('#phone','081234567890'); await pg.check('#confirm')
        await pg.screenshot(path=f'{OUT}/lapor_filled_desktop.png',full_page=True)
        await pg.click('#btnSend'); await pg.wait_for_url('**/cek?tiket=*',timeout=15000); await pg.wait_for_timeout(500)
        rec('submit -> halaman tiket + banner sukses', 'Laporan berhasil dikirim' in await pg.inner_text('body'))
        tk=await pg.inner_text('#tcode'); rec('nomor tiket tampil', bool(re.match(r'ECO-\d{8}-[A-F0-9]{6}',tk)), tk)
        rec('peta tiket dirender', await pg.evaluate("!!document.querySelector('#trackMap .leaflet-pane')"))
        rec('foto tampil di halaman tiket', await pg.locator('.photos img').count()==1)
        rec('tanpa error JS di alur lapor', not errs, str(errs[:3]))
        # validasi klien: submit kosong
        await pg.goto(B+'/lapor'); await pg.click('#btnNext'); await pg.wait_for_timeout(400)
        rec('tahap 1 kosong ditahan + field ditandai', await pg.locator('.is-invalid').count()>=3 and '/lapor' in pg.url)
        await ctx.close()
        # ---------- B. GPS ditolak ----------
        ctx=await b.new_context(viewport={'width':1280,'height':900}); pg=await ctx.new_page(); await pg.goto(B+'/lapor'); await pg.select_option('#cat','2'); await pg.fill('#title','Uji browser tumpukan sampah'); await pg.fill('#description','Menguji GPS ditolak pada formulir laporan.'); await pg.click('#btnNext'); await pg.wait_for_timeout(400); await pg.click('#btnGps'); await pg.wait_for_timeout(1500)
        st=await pg.inner_text('#gpsState'); rec('GPS ditolak -> pesan fallback manual', 'ditolak' in st or 'tidak tersedia' in st or 'habis' in st, st)
        await pg.fill('#lat','-5.4'); await pg.fill('#lng','105.2'); await pg.dispatch_event('#lng','change'); rec('input manual tetap bisa dipakai', await pg.evaluate("document.querySelectorAll('#pickMap .leaflet-marker-icon').length")==1)
        await ctx.close()
        # ---------- C. XSS popup ----------
        ctx=await b.new_context(viewport={'width':1440,'height':900}); pg=await ctx.new_page(); fired=[]
        pg.on('dialog',lambda d:(fired.append(d.message),asyncio.ensure_future(d.dismiss())))
        print('[XSS / popup]')
        for path in ['/peta','/dashboard']:
            await pg.goto(B+path); await pg.wait_for_timeout(1800)
            await pg.evaluate("document.querySelectorAll('.leaflet-marker-icon,.leaflet-interactive').forEach(m=>{try{m.dispatchEvent(new MouseEvent('click',{bubbles:true}))}catch(e){}})"); await pg.wait_for_timeout(600)
        rec('klik semua marker publik: tidak ada alert() XSS', not fired, str(fired))
        poc=await pg.evaluate("document.body.innerHTML.includes('<img src=x onerror')"); rec('judul PoC tidak menjadi elemen <img> di DOM', not poc)
        await login(pg,'admin@ecotrack.test'); await pg.goto(B+'/admin'); await pg.wait_for_timeout(1800)
        await pg.evaluate("document.querySelectorAll('.leaflet-marker-icon').forEach(m=>m.dispatchEvent(new MouseEvent('click',{bubbles:true})))"); await pg.wait_for_timeout(500)
        rec('dashboard admin: popup marker aman dari XSS', not fired, str(fired))
        await ctx.close()
        # ---------- D. Admin UI ----------
        print('[ADMIN UI]'); ctx=await b.new_context(viewport={'width':1440,'height':900}); pg=await ctx.new_page(); errs=[]
        pg.on('pageerror',lambda e:errs.append(str(e)[:150])); pg.on('console',lambda m:errs.append(m.text[:150]) if m.type=='error' and 'tile' not in m.text and 'ERR_' not in m.text else None)
        await login(pg,'admin@ecotrack.test'); await pg.goto(B+'/admin'); await pg.wait_for_timeout(2000)
        rec('ringkasan admin: 2 grafik tergambar', await pg.evaluate("[...document.querySelectorAll('#chSt,#chMon')].every(c=>c.width>0&&c.height>0)"))
        await pg.screenshot(path=f'{OUT}/admin_home_desktop.png',full_page=True)
        await pg.goto(B+'/admin/laporan'); await pg.wait_for_timeout(500); await pg.screenshot(path=f'{OUT}/admin_laporan_desktop.png',full_page=True)
        # ekspor excel
        async with pg.expect_download(timeout=20000) as d: await pg.click('[data-export=xlsx]')
        dl=await d.value; await dl.save_as('/tmp/exp.xlsx'); rec('ekspor Excel laporan terunduh', os.path.getsize('/tmp/exp.xlsx')>3000, dl.suggested_filename)
        async with pg.expect_download(timeout=20000) as d: await pg.click('[data-export=pdf]')
        dl=await d.value; await dl.save_as('/tmp/exp.pdf'); rec('ekspor PDF laporan terunduh (%PDF)', open('/tmp/exp.pdf','rb').read(4)==b'%PDF', dl.suggested_filename)
        # SIPSN import UI
        open('/tmp/imp.csv','w').write('tahun;periode;nama_provinsi;nama_kabkota;jml_timbulan_harian;jml_timbulan_tahun\n2027;1;Lampung;Kota Metro;110,5;40.332,5\n2027;1;Lampung;Kab. Pesawaran;200,25;73.091,25\n')
        open('/tmp/imp_bad.csv','w').write('tahun,periode,nama_provinsi,nama_kabkota,jml_timbulan_harian,jml_timbulan_tahun\n2027,1,Lampung,Kota Mars,1,365\n')
        await pg.goto(B+'/admin/sipsn'); await pg.wait_for_timeout(500)
        await pg.set_input_files('#file','/tmp/imp_bad.csv'); await pg.wait_for_selector('#stepPreview:not([hidden])',timeout=8000)
        rec('berkas salah: pratinjau menandai galat & tombol terapkan nonaktif', await pg.is_disabled('#btnCommit') and 'tidak dikenal' in await pg.inner_text('#prevBody'))
        await pg.click('#btnCancel'); await pg.set_input_files('#file','/tmp/imp.csv'); await pg.wait_for_selector('#stepPreview:not([hidden])',timeout=8000)
        rec('CSV titik-koma + angka ID terbaca (2 baris baru)', 'Baru' in await pg.inner_text('#prevBody') and await pg.locator('#prevBody tr').count()==2)
        await pg.screenshot(path=f'{OUT}/admin_sipsn_preview.png',full_page=True)
        await pg.click('#btnCommit'); await pg.wait_for_selector('.modal.on'); rec('modal konfirmasi muncul', True); await pg.click('.modal.on [data-r="1"]')
        await pg.wait_for_selector('#stepDone:not([hidden])',timeout=10000); rec('impor diterapkan', 'berhasil' in (await pg.inner_text('#stepDone')).lower())
        await pg.goto(B+'/admin/sipsn'); await pg.wait_for_timeout(500)
        await pg.click('[data-rollback]'); await pg.wait_for_selector('.modal.on'); await pg.click('.modal.on [data-r="1"]'); await pg.wait_for_timeout(2000)
        rec('rollback via UI: baris 2027 hilang dari DB', os.popen('mariadb -uroot -h127.0.0.1 ecotrack -N -e "SELECT COUNT(*) FROM waste_generation_sipsn WHERE tahun=2027"').read().strip()=='0')
        await pg.goto(B+'/admin/pengguna'); await pg.wait_for_timeout(300); await pg.screenshot(path=f'{OUT}/admin_users_desktop.png',full_page=True)
        await pg.goto(B+'/admin/banksampah/baru'); await pg.wait_for_timeout(800); rec('form bank sampah: peta & tombol tambah jenis', await pg.evaluate("!!document.querySelector('#pickMap .leaflet-pane')"))
        await pg.click('#wtAdd'); rec('tambah baris jenis sampah', await pg.locator('#wtRows [data-wt]').count()==2)
        await pg.screenshot(path=f'{OUT}/admin_bankform_desktop.png',full_page=True)
        rec('tanpa error JS di UI admin', not errs, str(errs[:3]))
        # logout lewat menu
        await pg.click('.top-user'); await pg.click('[data-logout]'); await pg.wait_for_load_state('load'); rec('logout via menu -> beranda', pg.url.rstrip('/')==B)
        await ctx.close()
        # ---------- E. Petugas UI ----------
        print('[PETUGAS UI]'); ctx=await b.new_context(viewport={'width':390,'height':844},permissions=['geolocation'],geolocation={'latitude':-5.1,'longitude':105.3},is_mobile=True,has_touch=True)
        pg=await ctx.new_page(); await login(pg,'petugas@ecotrack.test'); await pg.goto(B+'/petugas'); await pg.wait_for_timeout(600)
        ov=await pg.evaluate('document.documentElement.scrollWidth>document.documentElement.clientWidth+1'); rec('petugas mobile: tanpa overflow horizontal', not ov)
        await pg.click('#pnBurger'); await pg.wait_for_timeout(400); rec('hamburger membuka menu mobile (tanpa sidebar)', await pg.evaluate("document.body.classList.contains('menu-open')") and await pg.locator('.eco-side').count()==0)
        await pg.screenshot(path=f'{OUT}/petugas_mobile_menu.png'); await pg.keyboard.press('Escape'); await pg.wait_for_timeout(300)
        await pg.screenshot(path=f'{OUT}/petugas_mobile.png',full_page=True)
        await ctx.close(); await b.close()
    print(f'HASIL: {sum(R)} lulus, {len(R)-sum(R)} gagal')
asyncio.run(main())
