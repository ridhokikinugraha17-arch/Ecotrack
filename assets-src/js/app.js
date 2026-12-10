/* EcoTrack Lampung - UI global: sidebar, menu, toast, modal/drawer, reveal, counter, hero, lazy bg, notifikasi. */
(function () {
  'use strict';
  const $ = (s, r = document) => r.querySelector(s), $$ = (s, r = document) => [...r.querySelectorAll(s)];
  const body = document.body;
  const reduce = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const esc = s => String(s).replace(/[&<>"']/g, c => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]));
  const UI = (window.UI = { $, $$, esc, reduce });

  /* ---------- fetch dengan CSRF ---------- */
  UI.fetchJSON = async (url, opt = {}) => {
    const o = Object.assign({ headers: {} }, opt);
    o.headers = Object.assign({ Accept: 'application/json', 'X-Requested-With': 'fetch' }, o.headers);
    if (o.method && o.method !== 'GET') o.headers['X-CSRF-Token'] = body.dataset.csrf || '';
    const r = await fetch(url, o);
    let j = null; try { j = await r.json(); } catch (e) {}
    if (!r.ok) throw new Error((j && j.error) || 'Permintaan gagal (HTTP ' + r.status + ')');
    return j;
  };

  /* ---------- Pemuat pustaka ekspor (lazy, dari server sendiri) ---------- */
  const LIBS = { xlsx: ['/assets/vendor/xlsx/xlsx.full.min.js'], pdf: ['/assets/vendor/jspdf/jspdf.umd.min.js', '/assets/vendor/jspdf/jspdf.plugin.autotable.min.js'] }, done = {};
  UI.lib = n => (done[n] = done[n] || LIBS[n].reduce((p, src) => p.then(() => new Promise((res, rej) => { const s = document.createElement('script'); s.src = src + '?v=1'; s.onload = res; s.onerror = () => rej(new Error('Gagal memuat pustaka ekspor')); document.head.appendChild(s); })), Promise.resolve()));

  /* ---------- Toast ---------- */
  UI.toast = (msg, type = 'ok', ms = 4500) => {
    const box = $('#toasts'); if (!box) return;
    const ic = { ok: 'check-circle-fill', err: 'exclamation-octagon-fill', warn: 'exclamation-triangle-fill' }[type] || 'info-circle-fill';
    const t = document.createElement('div'); t.className = 'toast ' + type; t.setAttribute('role', type === 'err' ? 'alert' : 'status');
    t.innerHTML = '<i class="bi bi-' + ic + '"></i><div>' + esc(msg) + '</div><button type="button" aria-label="Tutup">&times;</button>';
    const close = () => { t.classList.add('out'); setTimeout(() => t.remove(), 260); };
    $('button', t).addEventListener('click', close); box.appendChild(t); setTimeout(close, ms);
  };

  /* ---------- Modal & drawer ---------- */
  const scrim = $('#scrim'); let openEl = null, lastFocus = null;
  const lock = on => { body.style.overflow = on ? 'hidden' : ''; scrim && scrim.classList.toggle('on', on); };
  UI.close = () => { if (openEl) { openEl.classList.remove('on'); const el = openEl; openEl = null; setTimeout(() => el.dataset.tmp && el.remove(), 320); lock(false); lastFocus && lastFocus.focus && lastFocus.focus(); } };
  UI.open = el => { UI.close(); lastFocus = document.activeElement; openEl = el; requestAnimationFrame(() => el.classList.add('on')); lock(true); const f = $('button,[href],input,select,textarea', el); f && setTimeout(() => f.focus(), 60); };
  scrim && scrim.addEventListener('click', UI.close);
  UI.confirm = ({ title = 'Konfirmasi', text = '', ok = 'Ya, lanjutkan', cancel = 'Batal', danger = false } = {}) => new Promise(res => {
    const m = document.createElement('div'); m.className = 'modal'; m.dataset.tmp = 1; m.setAttribute('role', 'alertdialog'); m.setAttribute('aria-modal', 'true');
    m.innerHTML = '<h3>' + esc(title) + '</h3><p class="text-muted mb-0">' + esc(text) + '</p><div class="modal-f"><button class="btn btn-outline-secondary" data-r="0" type="button">' + esc(cancel) + '</button><button class="btn ' + (danger ? 'btn-danger' : 'btn-eco') + '" data-r="1" type="button">' + esc(ok) + '</button></div>';
    document.body.appendChild(m); UI.open(m);
    m.addEventListener('click', e => { const b = e.target.closest('[data-r]'); if (b) { const v = b.dataset.r === '1'; UI.close(); res(v); } });
    scrim.addEventListener('click', () => res(false), { once: true });
  });
  UI.drawer = (title, html) => {
    let d = $('#uiDrawer'); if (!d) { d = document.createElement('aside'); d.id = 'uiDrawer'; d.className = 'drawer'; d.setAttribute('role', 'dialog'); d.setAttribute('aria-modal', 'true'); document.body.appendChild(d); }
    d.innerHTML = '<div class="drawer-h"><h3>' + esc(title) + '</h3><button class="icon-btn" type="button" data-close aria-label="Tutup"><i class="bi bi-x-lg"></i></button></div><div class="drawer-b">' + html + '</div>';
    $('[data-close]', d).addEventListener('click', UI.close); UI.open(d); return $('.drawer-b', d);
  };
  document.addEventListener('keydown', e => {
    if (e.key !== 'Escape') return;
    UI.close(); body.classList.remove('drawer-open', 'menu-open'); $$('.menu.on').forEach(m => m.classList.remove('on'));
  });

  /* konfirmasi deklaratif */
  let bypass = false;
  document.addEventListener('submit', async e => {
    const f = e.target; if (bypass || !f.matches('form')) return;
    const sub = e.submitter, msg = (sub && sub.dataset.confirm) || f.dataset.confirm; if (!msg) return;
    e.preventDefault();
    const ok = await UI.confirm({ title: (sub && sub.dataset.title) || f.dataset.title || 'Konfirmasi', text: msg, ok: (sub && sub.dataset.ok) || f.dataset.ok || 'Ya, lanjutkan', danger: !!((sub && sub.dataset.danger) || f.dataset.danger) });
    if (ok) { bypass = true; f.requestSubmit(sub || undefined); bypass = false; }
  }, true);

  /* ---------- Menu dropdown ---------- */
  document.addEventListener('click', e => {
    const b = e.target.closest('[data-menu-btn]');
    $$('.menu.on').forEach(m => { if (!b || !m.parentElement.contains(b)) m.classList.remove('on'); });
    if (b) { const m = $('.menu', b.closest('[data-menu]')); const on = m.classList.toggle('on'); b.setAttribute('aria-expanded', on); }
    const cp = e.target.closest('[data-copy]');
    if (cp) { const t = $(cp.dataset.copy); if (t) navigator.clipboard.writeText(t.textContent.trim()).then(() => UI.toast('Disalin ke papan klip'), () => UI.toast('Gagal menyalin', 'err')); }
  });

  /* ---------- Bar menu panel ---------- */
  const pb = $('#pbLinks'), pbOn = pb && $('.pb-i.on', pb);
  if (pbOn) pb.scrollLeft = Math.max(0, pbOn.offsetLeft - (pb.clientWidth - pbOn.offsetWidth) / 2);

  /* ---------- Navbar global ---------- */
  const nav = $('#pubNav');
  if (nav) {
    if (nav.classList.contains('solid')) nav.dataset.solid = '1';
    const bg = $('#pnBurger');
    const setMenu = o => {
      body.classList.toggle('menu-open', o);
      if (bg) { bg.setAttribute('aria-expanded', o); bg.setAttribute('aria-label', o ? 'Tutup menu' : 'Buka menu'); bg.firstElementChild.className = 'bi ' + (o ? 'bi-x-lg' : 'bi-list'); }
      nav.classList.toggle('solid', o || nav.dataset.solid === '1');
    };
    const on = () => nav.classList.toggle('scrolled', scrollY > 24); on(); addEventListener('scroll', on, { passive: true });
    bg && bg.addEventListener('click', () => setMenu(!body.classList.contains('menu-open')));
    $$('#pnMenu a').forEach(a => a.addEventListener('click', () => setMenu(false)));
    const dds = $$('.pn-dd', nav);
    const closeDD = except => dds.forEach(d => { if (d !== except) { d.classList.remove('open'); d.querySelector('.pn-dd-btn').setAttribute('aria-expanded', 'false'); } });
    dds.forEach(d => {
      const btn = d.querySelector('.pn-dd-btn');
      btn.addEventListener('click', e => { e.stopPropagation(); const o = !d.classList.contains('open'); closeDD(d); d.classList.toggle('open', o); btn.setAttribute('aria-expanded', o); });
      d.addEventListener('keydown', e => { if (e.key === 'Escape') { closeDD(); d.classList.add('nohover'); btn.focus(); } if (e.key === 'ArrowDown' && !d.classList.contains('open')) { e.preventDefault(); btn.click(); d.querySelector('.pn-dd-card a').focus(); } });
    });
    dds.forEach(d => d.addEventListener('mouseleave', () => d.classList.remove('nohover')));
    document.addEventListener('click', e => { if (!e.target.closest('.pn-dd')) closeDD(); });
    addEventListener('resize', () => { if (innerWidth > 1180 && body.classList.contains('menu-open')) setMenu(false); });
    document.addEventListener('keydown', e => { if (e.key === 'Escape' && body.classList.contains('menu-open')) setMenu(false); });
  }

  /* ---------- Scroll reveal & lazy background images ---------- */
  const rv = $$('.rv');
  if (rv.length) {
    if (reduce || !('IntersectionObserver' in window)) rv.forEach(n => n.classList.add('in'));
    else { const io = new IntersectionObserver(es => es.forEach(x => { if (x.isIntersecting) { x.target.classList.add('in'); io.unobserve(x.target); } }), { threshold: .12, rootMargin: '0px 0px -40px 0px' }); rv.forEach(n => io.observe(n)); }
  }
  const lazyBg = $$('[data-bg]:not(.nature i)');
  if (lazyBg.length) {
    const setLazyBg = el => { if (el.dataset.bg && !el.style.backgroundImage) { const u = innerWidth <= 760 ? el.dataset.bg.replace('.webp', '-sm.webp') : el.dataset.bg; el.style.backgroundImage = 'url(' + u + ')'; } };
    if ('IntersectionObserver' in window) {
      const bio = new IntersectionObserver(es => es.forEach(x => { if (x.isIntersecting) { setLazyBg(x.target); bio.unobserve(x.target); } }), { rootMargin: '250px' });
      lazyBg.forEach(el => bio.observe(el));
    } else lazyBg.forEach(setLazyBg);
  }

  /* ---------- Counter animasi ---------- */
  const parse = t => /^\d{1,3}(\.\d{3})*(,\d+)?$|^\d+(,\d+)?$/.test(t) ? parseFloat(t.replace(/\./g, '').replace(',', '.')) : null;
  const fmtN = (v, d) => new Intl.NumberFormat('id-ID', { minimumFractionDigits: d, maximumFractionDigits: d }).format(v);
  UI.count = (el, to, dec = 0) => {
    if (reduce) { el.textContent = fmtN(to, dec); return; }
    const t0 = performance.now(), D = 900; const step = t => { const p = Math.min(1, (t - t0) / D), k = 1 - Math.pow(1 - p, 3); el.textContent = fmtN(to * k, dec); if (p < 1) requestAnimationFrame(step); }; requestAnimationFrame(step);
  };
  UI.counters = (root = document) => {
    $$('[data-count]', root).forEach(el => { const to = parseFloat(el.dataset.count); if (isNaN(to)) return; const d = +(el.dataset.dec || 0); const go = () => UI.count(el, to, d);
      if ('IntersectionObserver' in window && !reduce) { const io = new IntersectionObserver(es => es.forEach(x => { if (x.isIntersecting) { go(); io.disconnect(); } })); io.observe(el); } else el.textContent = fmtN(to, d); });
    $$('.sc-v', root).forEach(el => { const n = el.firstChild; if (!n || n.nodeType !== 3 || el.dataset.done) return; const t = n.nodeValue.trim(), v = parse(t); if (v === null) return; el.dataset.done = 1; const d = (t.split(',')[1] || '').length; const sp = document.createElement('span'); n.replaceWith(sp); UI.count(sp, v, d); });
  };
  UI.counters();

  /* ---------- Hero: slider crossfade + parallax + partikel (dioptimalkan) ---------- */
  const hero = $('.hero');
  if (hero) {
    const slides = $$('.hs', hero); let i = 0, timer;
    const src = s => (innerWidth <= 760 ? s.dataset.src.replace('.webp', '-sm.webp') : s.dataset.src);
    const setBg = s => { if (s && !s.style.backgroundImage) s.style.backgroundImage = 'url(' + src(s) + ')'; };
    const pre = s => { if (s && !s.dataset.pre) { s.dataset.pre = 1; const im = new Image(); im.src = src(s); } };
    slides[0] && (setBg(slides[0]), slides[0].classList.add('on'));
    const dots = $('.hero-dots', hero);
    if (dots) slides.forEach((s, k) => { const b = document.createElement('button'); b.type = 'button'; b.setAttribute('aria-label', 'Slide ' + (k + 1)); b.addEventListener('click', () => { go(k); restart(); }); dots.appendChild(b); });
    const cap = $('.hero-cap', hero);
    const go = k => { slides[i].classList.remove('on'); i = k; setBg(slides[i]); slides[i].classList.add('on'); pre(slides[(i + 1) % slides.length]); if (dots) $$('button', dots).forEach((b, x) => b.classList.toggle('on', x === i)); if (cap && slides[i].dataset.cap) cap.textContent = slides[i].dataset.cap; };
    const restart = () => { clearInterval(timer); if (!reduce && slides.length > 1) timer = setInterval(() => go((i + 1) % slides.length), 7500); };
    if (dots) $$('button', dots)[0].classList.add('on');
    addEventListener('load', () => { if (slides[1]) setTimeout(() => pre(slides[1]), 1200); }, { once: true });
    document.addEventListener('visibilitychange', () => document.hidden ? clearInterval(timer) : restart()); restart();
    const layer = $('.hero-slides', hero);
    if (layer && !reduce) { let tick = false; addEventListener('scroll', () => { if (tick) return; tick = true; requestAnimationFrame(() => { const y = scrollY; if (y < hero.offsetHeight) layer.style.transform = 'translate3d(0,' + (y * .22).toFixed(1) + 'px,0)'; tick = false; }); }, { passive: true }); }
    const cv = $('canvas.ptc', hero);
    if (cv && !reduce) {
      const ctx = cv.getContext('2d'); let W, H, P = [], raf, vis = true, lastT = 0; const dpr = Math.min(devicePixelRatio || 1, 1.5);
      const size = () => { W = cv.clientWidth; H = cv.clientHeight; cv.width = W * dpr; cv.height = H * dpr; ctx.setTransform(dpr, 0, 0, dpr, 0, 0); const n = W < 700 ? 12 : 24; while (P.length < n) P.push(mk(true)); P.length = n; };
      const mk = init => ({ x: Math.random() * (W || 800), y: init ? Math.random() * (H || 600) : (H || 600) + 10, r: 1 + Math.random() * 2.4, v: .18 + Math.random() * .35, a: .12 + Math.random() * .35, s: Math.random() * 6.28, c: Math.random() > .55 ? '163,230,53' : '255,255,255' });
      const draw = now => {
        if (!vis) return;
        raf = requestAnimationFrame(draw);
        if (now - lastT < 33) return;
        lastT = now;
        ctx.clearRect(0, 0, W, H);
        for (let j = 0; j < P.length; j++) { const p = P[j]; p.y -= p.v; p.s += .016; p.x += Math.sin(p.s) * .35; if (p.y < -10) Object.assign(p, mk(false), { x: Math.random() * W }); ctx.beginPath(); ctx.fillStyle = 'rgba(' + p.c + ',' + p.a + ')'; ctx.arc(p.x, p.y, p.r, 0, 6.283); ctx.fill(); }
      };
      size(); addEventListener('resize', size, { passive: true });
      if ('IntersectionObserver' in window) new IntersectionObserver(es => { vis = es[0].isIntersecting; cancelAnimationFrame(raf); if (vis && !document.hidden) raf = requestAnimationFrame(draw); }).observe(hero); else raf = requestAnimationFrame(draw);
      document.addEventListener('visibilitychange', () => { cancelAnimationFrame(raf); if (!document.hidden && vis) raf = requestAnimationFrame(draw); });
    }
  }

  /* ---------- Latar alam dashboard (lazy + hemat GPU) ---------- */
  const nat = $$('.nature i');
  if (nat.length) {
    const loadNat = el => { if (el && !el.style.backgroundImage) el.style.backgroundImage = 'url(' + el.dataset.bg.replace('.webp', '-sm.webp') + ')'; };
    loadNat(nat[0]); nat[0].classList.add('on');
    if (!reduce && nat.length > 1) {
      let k = 0;
      setInterval(() => {
        if (document.hidden) return;
        nat[k].classList.remove('on');
        k = (k + 1) % nat.length;
        loadNat(nat[k]);
        nat[k].classList.add('on');
      }, 15000);
    }
  }

  /* ---------- Notifikasi ---------- */
  const bell = $('[data-notif]');
  if (bell) {
    const dot = $('.dot', bell), list = $('[data-notif-list]');
    let lastAt = 0;
    const load = async (force = false) => {
      if (!force && Date.now() - lastAt < 10000) return;
      lastAt = Date.now();
      try {
        const j = await UI.fetchJSON('/api/notifikasi'); dot.hidden = !j.unread; dot.textContent = j.unread > 9 ? '9+' : j.unread;
        list.innerHTML = j.items.length ? j.items.map(n => '<a class="notif-i ' + (n.is_read ? '' : 'unread') + '" href="' + esc(n.link || '#') + '">' + esc(n.message) + '<small>' + esc(n.ago) + '</small></a>').join('') : '<div class="empty" style="padding:1.2rem"><i class="bi bi-bell-slash"></i><span>Belum ada notifikasi</span></div>';
      } catch (e) { list.innerHTML = '<div class="empty">Gagal memuat</div>'; }
    };
    bell.addEventListener('click', () => load(false)); setTimeout(() => load(true), 1200); setInterval(() => !document.hidden && load(true), 60000);
    $('[data-notif-read]') && $('[data-notif-read]').addEventListener('click', async () => { try { await UI.fetchJSON('/api/notifikasi', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: '{"act":"read"}' }); load(true); } catch (e) {} });
  }
})();
