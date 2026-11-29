"""Muat halaman di Chromium headless: catat error JS, request gagal (selain tile OSM), dan ambil screenshot."""
import asyncio, sys, json
from playwright.async_api import async_playwright
B='http://127.0.0.1:8080'
PAGES=sys.argv[1].split(',') if len(sys.argv)>1 else ['/','/dashboard']
VIEW=sys.argv[2] if len(sys.argv)>2 else 'desktop'
OUT='/home/claude/work/shots'
async def main():
    async with async_playwright() as p:
        b=await p.chromium.launch()
        vp={'desktop':{'width':1440,'height':900},'mobile':{'width':390,'height':844},'tablet':{'width':820,'height':1100}}[VIEW]
        ctx=await b.new_context(viewport=vp,device_scale_factor=1)
        bad=0
        import os
        if os.environ.get('LOGIN'):
            lp=await ctx.new_page(); await lp.goto(B+'/login'); await lp.fill('#email',os.environ['LOGIN']); await lp.fill('#password','password123'); await lp.click('button[type=submit]'); await lp.wait_for_load_state('load'); await lp.close()
        for path in PAGES:
            pg=await ctx.new_page(); errs=[]; fails=[]
            pg.on('pageerror',lambda e:errs.append('PAGEERROR '+str(e)[:200]))
            pg.on('console',lambda m:errs.append('CONSOLE '+m.text[:200]) if m.type=='error' and 'tile.openstreetmap' not in m.text and 'ERR_' not in m.text else None)
            pg.on('requestfailed',lambda r:fails.append(r.url[:90]) if 'tile.openstreetmap' not in r.url else None)
            pg.on('response',lambda r:fails.append(f'{r.status} {r.url[:90]}') if r.status>=400 and 'tile.openstreetmap' not in r.url else None)
            await pg.goto(B+path,wait_until='load'); await pg.wait_for_timeout(1800)
            # scroll untuk memicu reveal
            h=await pg.evaluate('document.body.scrollHeight')
            for y in range(0,h,500): await pg.evaluate(f'scrollTo(0,{y})'); await pg.wait_for_timeout(60)
            await pg.evaluate('scrollTo(0,0)'); await pg.wait_for_timeout(500)
            ovf=await pg.evaluate('document.documentElement.scrollWidth>document.documentElement.clientWidth+1')
            name=path.strip('/').replace('/','_').replace('?','_').replace('=','_') or 'home'
            await pg.screenshot(path=f'{OUT}/{name}_{VIEW}.png',full_page=True)
            status='OK ' if not errs and not fails and not ovf else 'ISSUE'
            if status!='OK ': bad+=1
            print(f'{status} {path:34} h={h}px overflowX={ovf}')
            for e in errs[:4]+fails[:4]: print('     ',e)
            await pg.close()
        await b.close(); print('issues:',bad)
asyncio.run(main())
