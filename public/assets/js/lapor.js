/* Form laporan: GPS (dengan izin eksplisit), pemilih titik di peta, input manual, preview + kompresi foto. */
(function () {
  'use strict';
  const { $, esc } = UI, MK = window.MapKit;
  const latI = $('#lat'), lngI = $('#lng'), st = $('#gpsState');
  const inBox = (la, ln) => la >= -6.3 && la <= -3.6 && ln >= 103.5 && ln <= 106.3;
  const say = (t, bad) => { st.textContent = t; st.style.color = bad ? 'var(--danger-ink)' : 'var(--muted)'; };

  /* ---- peta pemilih ---- */
  const map = MK.base('pickMap'); MK.wheelOnFocus(map); let mk = null;
  const put = (la, ln, zoom) => {
    la = +(+la).toFixed(7); ln = +(+ln).toFixed(7);
    if (!mk) { mk = L.marker([la, ln], { draggable: true, icon: MK.pin('#EF4444') }).addTo(map); mk.on('dragend', () => { const p = mk.getLatLng(); fill(p.lat, p.lng, true); }); } else mk.setLatLng([la, ln]);
    if (zoom) map.setView([la, ln], zoom);
  };
  const fill = (la, ln, fromMap) => { latI.value = (+la).toFixed(7); lngI.value = (+ln).toFixed(7); latI.classList.remove('is-invalid'); lngI.classList.remove('is-invalid'); if (!fromMap) put(la, ln, 16); else put(la, ln); };
  map.on('click', e => { if (!inBox(e.latlng.lat, e.latlng.lng)) return say('Titik di luar wilayah Lampung.', true); fill(e.latlng.lat, e.latlng.lng, true); say('Titik dipilih dari peta.'); });
  const manual = () => { const la = parseFloat(latI.value.replace(',', '.')), ln = parseFloat(lngI.value.replace(',', '.')); if (isNaN(la) || isNaN(ln)) return; if (!inBox(la, ln)) return say('Koordinat di luar wilayah Lampung.', true); put(la, ln, 15); say('Koordinat manual dipakai.'); };
  latI.addEventListener('change', manual); lngI.addEventListener('change', manual);
  if (latI.value && lngI.value) manual();

  /* ---- GPS: hanya setelah klik tombol (persetujuan pengguna) ---- */
  const btn = $('#btnGps');
  btn.addEventListener('click', () => {
    if (!('geolocation' in navigator)) return say('Peramban tidak mendukung GPS. Pilih titik di peta atau isi manual.', true);
    btn.disabled = true; say('Meminta izin & mencari lokasi…');
    navigator.geolocation.getCurrentPosition(p => {
      btn.disabled = false; const { latitude: la, longitude: ln, accuracy } = p.coords;
      if (!inBox(la, ln)) return say('Lokasi Anda berada di luar Lampung. Silakan pilih titik kejadian di peta.', true);
      fill(la, ln); say('Lokasi ditemukan (akurasi ±' + Math.round(accuracy) + ' m). Geser penanda bila perlu.'); UI.toast('Lokasi berhasil diambil');
    }, err => {
      btn.disabled = false;
      say(err.code === 1 ? 'Izin lokasi ditolak. Pilih titik di peta atau isi koordinat manual.' : err.code === 3 ? 'Waktu pencarian lokasi habis. Coba lagi atau pilih manual.' : 'Lokasi tidak tersedia. Pilih titik di peta atau isi manual.', true);
    }, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 });
  });

  /* ---- foto: validasi, preview, kompresi di perangkat ---- */
  const input = $('#photos'), box = $('#previews'), dz = $('#dz'), form = $('#laporForm'), MAX = +form.dataset.maxphotos || 3;
  let files = [];
  const OK = ['image/jpeg', 'image/png', 'image/webp'];
  const toBlob = (cv, q) => new Promise(r => cv.toBlob(r, 'image/jpeg', q));
  async function compress(f, maxDim = 1600, q = .82) {
    let bmp; try { bmp = await createImageBitmap(f, { imageOrientation: 'from-image' }); } catch (e) { bmp = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = URL.createObjectURL(f); }); }
    const w = bmp.width || bmp.naturalWidth, h = bmp.height || bmp.naturalHeight, r = Math.min(1, maxDim / Math.max(w, h));
    const cv = document.createElement('canvas'); cv.width = Math.round(w * r); cv.height = Math.round(h * r);
    const x = cv.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.drawImage(bmp, 0, 0, cv.width, cv.height);
    const b = await toBlob(cv, q); return new File([b], (f.name.replace(/\.[^.]+$/, '') || 'foto') + '.jpg', { type: 'image/jpeg' });
  }
  function sync() {
    const dt = new DataTransfer(); files.forEach(f => dt.items.add(f)); input.files = dt.files;
    box.innerHTML = '';
    files.forEach((f, i) => {
      const d = document.createElement('div'); d.className = 'preview'; const u = URL.createObjectURL(f);
      d.innerHTML = '<img alt="Pratinjau foto ' + (i + 1) + '" src="' + u + '"><button type="button" aria-label="Hapus foto ' + (i + 1) + '">&times;</button><small>' + Math.round(f.size / 1024) + ' KB</small>';
      d.querySelector('button').addEventListener('click', () => { files.splice(i, 1); sync(); });
      box.appendChild(d);
    });
    dz.style.display = files.length >= MAX ? 'none' : '';
  }
  async function add(list) {
    for (const f of list) {
      if (files.length >= MAX) { UI.toast('Maksimal ' + MAX + ' foto.', 'warn'); break; }
      if (!OK.includes(f.type)) { UI.toast('“' + f.name + '” bukan JPG/PNG/WebP.', 'err'); continue; }
      if (f.size > 20 * 1048576) { UI.toast('“' + f.name + '” terlalu besar (maks 20 MB).', 'err'); continue; }
      try { files.push(await compress(f)); } catch (e) { UI.toast('Foto “' + f.name + '” tidak dapat dibaca.', 'err'); }
    }
    let tot = files.reduce((s, f) => s + f.size, 0), q = .7; /* batas body serverless ±4,5 MB */
    while (tot > 3.8 * 1048576 && q > .35) { files = await Promise.all(files.map(f => compress(f, 1400, q))); tot = files.reduce((s, f) => s + f.size, 0); q -= .12; }
    sync();
  }
  input.addEventListener('change', () => { const l = [...input.files]; input.value = ''; files.length ? add(l) : add(l); });
  ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add('over'); }));
  ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove('over'); }));
  dz.addEventListener('drop', e => add([...e.dataTransfer.files]));

  /* ---- kirim ---- */
  form.addEventListener('submit', e => {
    let bad = null; const need = (el, c) => { if (c) { el.classList.add('is-invalid'); bad = bad || el; } else el.classList.remove('is-invalid'); };
    ['name', 'phone', 'cat', 'title', 'description', 'kab'].forEach(id => { const el = $('#' + id); need(el, !el.value.trim()); });
    const la = parseFloat(latI.value.replace(',', '.')), ln = parseFloat(lngI.value.replace(',', '.'));
    need(latI, isNaN(la) || !inBox(la, ln)); need(lngI, isNaN(ln) || !inBox(la, ln));
    if (bad) { e.preventDefault(); bad.scrollIntoView({ behavior: 'smooth', block: 'center' }); bad.focus(); UI.toast('Lengkapi isian yang ditandai.', 'err'); return; }
    const b = $('#btnSend'); setTimeout(() => { b.disabled = true; b.innerHTML = '<span class="spinner"></span> Mengirim…'; }, 0);
  });
})();
