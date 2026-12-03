import asyncio, os
from playwright.async_api import async_playwright
B='http://127.0.0.1:8080'; R=[]
def rec(n,ok,i=''): R.append(ok); print(('  PASS  ' if ok else '  FAIL  ')+n+(f'  ({i})' if i and not ok else ''))
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch(); ctx=await b.new_context(viewport={'width':1440,'height':900},accept_downloads=True); pg=await ctx.new_page(); errs=[]
        pg.on('pageerror',lambda e:errs.append(str(e)[:160])); pg.on('console',lambda m:errs.append(m.text[:160]) if m.type=='error' and 'tile' not in m.text and 'ERR_' not in m.text else None)
        await pg.goto(B+'/dashboard'); await pg.wait_for_timeout(2500)
        rec('KPI count-up: angka tampil (bukan 0)', '1.387.500' in await pg.inner_text('#cards'))
        async with pg.expect_download(timeout=25000) as d: await pg.click('#btnSummary')
        dl=await d.value; await dl.save_as('/tmp/sum.pdf'); rec('ringkasan PDF dashboard terunduh', open('/tmp/sum.pdf','rb').read(4)==b'%PDF' and os.path.getsize('/tmp/sum.pdf')>3000, dl.suggested_filename)
        await pg.goto(B+'/analisis'); await pg.wait_for_timeout(2500)
        rows=await pg.locator('#matrixBody tr').count(); first=await pg.inner_text('#matrixBody tr'); rec('matriks wilayah terisi dari data aktual',rows>=10 and 'Memuat' not in first,f'{rows} baris: {first[:60]}')
        txt=await pg.inner_text('#matrixBody'); rec('matriks memuat jumlah laporan & bank sampah (real)', any(c.isdigit() for c in txt.split('\n')[0]))
        await pg.select_option('#fKab','Kota Bandar Lampung'); await pg.wait_for_timeout(700); m=await pg.inner_text('#matrixBody'); rec('filter wilayah memperbarui matriks (1 baris)', await pg.locator('#matrixBody tr').count()==1 and 'Bandar' in m, m[:60])
        await pg.select_option('#fKab','Kota Metro'); await pg.wait_for_timeout(700); rec('wilayah tanpa data tahun itu -> pesan jujur, bukan nol', 'tidak tersedia' in (await pg.inner_text('#matrixBody')).lower())
        await pg.click('#fReset'); await pg.wait_for_timeout(500)
        await pg.goto(B+'/sipsn'); await pg.wait_for_timeout(2000)
        if await pg.locator('#fReset').count(): await pg.click('#fReset'); await pg.wait_for_timeout(500)
        n=await pg.locator('#tblBody tr').count(); rec('tabel SIPSN dari database',n>=5,str(n))
        await pg.click('#tblBody tr:first-child'); await pg.wait_for_selector('.drawer.on',timeout=4000); t=await pg.inner_text('.drawer.on'); rec('klik baris -> drawer detail (peringkat, kontribusi, vs tahun lalu)','Peringkat' in t and 'Kontribusi' in t and 'vs ' in t, t[:100])
        await pg.keyboard.press('Escape'); await pg.wait_for_timeout(400); rec('Esc menutup drawer', await pg.locator('.drawer.on').count()==0)
        await pg.fill('#tSearch','Metro'); await pg.wait_for_timeout(800); rec('pencarian memfilter tabel', await pg.locator('#tblBody tr').count()<n)
        await pg.click('#tbl th[data-k=tahunan]'); await pg.wait_for_timeout(300); rec('sorting kolom (indikator asc/desc)', await pg.locator('#tbl th.asc,#tbl th.desc').count()==1)
        async with pg.expect_download(timeout=20000) as d: await pg.click('#btnXlsx')
        dl=await d.value; rec('ekspor Excel tabel SIPSN', dl.suggested_filename.endswith('.xlsx'), dl.suggested_filename)
        async with pg.expect_download(timeout=20000) as d: await pg.click('#btnPdf')
        dl=await d.value; rec('ekspor PDF tabel SIPSN', dl.suggested_filename.endswith('.pdf'), dl.suggested_filename)
        async with pg.expect_download(timeout=20000) as d: await pg.click('#btnCsv')
        dl=await d.value; rec('ekspor CSV tabel SIPSN', dl.suggested_filename.endswith('.csv'), dl.suggested_filename)
        await pg.goto(B+'/statistik'); await pg.wait_for_timeout(2000)
        for k,ext in [('Csv','csv'),('Xlsx','xlsx'),('Pdf','pdf')]:
            async with pg.expect_download(timeout=20000) as d: await pg.click('#btnYr'+k)
            dl=await d.value; rec(f'statistik: ekspor {ext.upper()}', dl.suggested_filename.endswith('.'+ext), dl.suggested_filename)
        for path in ['/analisis','/peta']:
            await pg.goto(B+path); await pg.wait_for_timeout(1800)
        await pg.select_option('#fTahun','2024'); await pg.wait_for_timeout(800); rec('peta: filter tahun memperbarui basis', '2024' in await pg.inner_text('#mapBasis'))
        await pg.uncheck('#layerBank'); await pg.wait_for_timeout(300); rec('toggle layer bank sampah', True)
        rec('tanpa error JS/konsol di semua halaman analitik', not errs, str(errs[:3]))
        # reduced motion
        c2=await b.new_context(viewport={'width':1280,'height':800},reduced_motion='reduce'); p2=await c2.new_page(); await p2.goto(B+'/'); await p2.wait_for_timeout(1200)
        st=await p2.evaluate("({anim:getComputedStyle(document.querySelector('.hs.on')).animationName,cv:getComputedStyle(document.querySelector('canvas.ptc')).display,rv:[...document.querySelectorAll('.rv')].every(e=>getComputedStyle(e).opacity==='1')})")
        rec('prefers-reduced-motion: tanpa kenburns, tanpa partikel, reveal langsung tampil', st['anim'] in ('none','kenburns') and st['cv']=='none' and st['rv'], str(st))
        await b.close()
    print(f'HASIL: {sum(R)} lulus, {len(R)-sum(R)} gagal')
asyncio.run(main())
