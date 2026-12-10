/* Form laporan: GPS (dengan izin eksplisit), pemilih titik di peta, input manual, wizard 3 tahap, memakai Photos.init. */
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

  /* ---- GPS: hanya setelah klik tombol ---- */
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

  /* ---- foto (berbagi modul dengan Photos) ---- */
  const form = $('#laporForm'), MAX = +form.dataset.maxphotos || 3;
  const photoCtl = window.Photos ? Photos.init({ input: $('#photos'), box: $('#previews'), dz: $('#dz'), max: MAX }) : { files: () => [] };

  /* ---- Wizard 3 tahap ---- */
  form.classList.add('is-wizard');
  const steps = [...form.querySelectorAll('.wz-step')], lis = [...$('#stepper').children], barFill = $('#stepFill');
  const bNext = $('#btnNext'), bBack = $('#btnBack'), bSend = $('#btnSend'), conf = $('#confirm'), confErr = $('#confirmErr');
  let cur = 1;
  const PHONE = /^(\+62|62|0)8[0-9]{7,12}$/;
  const clearErr = el => { el.classList.remove('is-invalid'); const n = el.closest('.field')?.querySelector('.field-err.js'); if (n) n.remove(); };
  const setErr = (el, msg) => { el.classList.add('is-invalid'); const f = el.closest('.field'); if (f && !f.querySelector('.field-err.js')) { const d = document.createElement('div'); d.className = 'field-err js'; d.textContent = msg; f.appendChild(d); } };
  const rules = {
    1: () => { const bad = []; const chk = (id, ok, msg) => { const el = $('#' + id); clearErr(el); if (!ok(el.value.trim())) { setErr(el, msg); bad.push(el); } };
      chk('cat', v => v !== '', 'Pilih kategori masalah.'); chk('title', v => v.length >= 8, 'Judul minimal 8 karakter.'); chk('description', v => v.length >= 20, 'Deskripsi minimal 20 karakter agar petugas memahami masalahnya.'); return bad; },
    2: () => { const bad = []; const kab = $('#kab'); clearErr(kab); if (!kab.value) { setErr(kab, 'Pilih kabupaten/kota.'); bad.push(kab); }
      const la = parseFloat(latI.value.replace(',', '.')), ln = parseFloat(lngI.value.replace(',', '.')); [latI, lngI].forEach(clearErr);
      if (isNaN(la) || isNaN(ln)) { setErr(latI, 'Tentukan titik lokasi: gunakan GPS, klik peta, atau isi koordinat.'); lngI.classList.add('is-invalid'); bad.push(latI); }
      else if (!inBox(la, ln)) { setErr(latI, 'Koordinat berada di luar wilayah Provinsi Lampung.'); lngI.classList.add('is-invalid'); bad.push(latI); }
      return bad; },
    3: () => { const bad = []; const nm = $('#name'), ph = $('#phone'); clearErr(nm); clearErr(ph);
      if (nm.value.trim().length < 3) { setErr(nm, 'Nama minimal 3 karakter.'); bad.push(nm); }
      if (!PHONE.test(ph.value.replace(/[\s\-]/g, ''))) { setErr(ph, 'Nomor telepon/WhatsApp tidak valid (contoh 081234567890).'); bad.push(ph); }
      confErr.hidden = conf.checked; if (!conf.checked) bad.push(conf); return bad; }
  };
  function review() {
    const v = id => ($('#' + id).value || '').trim(), sel = $('#cat'), urg = (form.querySelector('input[name=urgency]:checked') || {}).value || 'sedang';
    const loc = [v('addr'), v('kec'), v('kab')].filter(Boolean).join(', '), files = photoCtl.files();
    const rows = [['Kategori', sel.options[sel.selectedIndex]?.text || '—'], ['Judul', v('title')], ['Urgensi', urg.charAt(0).toUpperCase() + urg.slice(1)], ['Lokasi', loc + ' (' + latI.value + ', ' + lngI.value + ')'], ['Foto bukti', files.length ? files.length + ' foto' : 'Tanpa foto']];
    $('#review').innerHTML = '<h4 class="sub-t">Ringkasan laporan</h4><dl>' + rows.map(r => '<dt>' + esc(r[0]) + '</dt><dd>' + esc(r[1]) + '</dd>').join('') + '</dl>';
  }
  function go(n, focus = true) {
    cur = n; steps.forEach(st => st.classList.toggle('on', +st.dataset.step === n));
    lis.forEach(li => { const k = +li.dataset.s; li.classList.toggle('on', k === n); li.classList.toggle('done', k < n); if (k === n) li.setAttribute('aria-current', 'step'); else li.removeAttribute('aria-current'); });
    barFill.style.width = (n / 3 * 100) + '%'; bBack.hidden = n === 1; bNext.hidden = n === 3; bSend.hidden = n !== 3;
    if (n === 2) setTimeout(() => map.invalidateSize(), 60);
    if (n === 3) review();
    if (focus) { $('#stepper').scrollIntoView({ behavior: 'smooth', block: 'start' }); const f = steps[n - 1].querySelector('input:not([type=hidden]):not([type=radio]):not([type=file]),select,textarea'); f && setTimeout(() => f.focus({ preventScroll: true }), 250); }
  }
  const invalidAt = n => rules[n]();
  bNext.addEventListener('click', () => { const bad = invalidAt(cur); if (bad.length) { bad[0].focus(); UI.toast('Lengkapi isian yang ditandai.', 'err'); return; } go(cur + 1); });
  bBack.addEventListener('click', () => go(cur - 1));
  lis.forEach(li => li.addEventListener('click', () => { const k = +li.dataset.s; if (k < cur) go(k); }));
  form.addEventListener('keydown', e => { if (e.key === 'Enter' && e.target.tagName === 'INPUT' && e.target.type !== 'checkbox' && cur < 3) { e.preventDefault(); bNext.click(); } });
  [['cat', 'change'], ['title', 'input'], ['description', 'input'], ['kab', 'change'], ['name', 'input'], ['phone', 'input']].forEach(([id, ev]) => $('#' + id).addEventListener(ev, e => { if (e.target.classList.contains('is-invalid')) clearErr(e.target); }));
  conf.addEventListener('change', () => { confErr.hidden = conf.checked; });
  const firstBad = form.querySelector('.is-invalid, .field-err:not(.js):not([hidden])');
  go(firstBad ? +firstBad.closest('.wz-step').dataset.step : 1, false);
  if (firstBad) setTimeout(() => firstBad.scrollIntoView({ block: 'center' }), 200);

  form.addEventListener('submit', e => {
    for (let n = 1; n <= 3; n++) { const bad = invalidAt(n); if (bad.length) { e.preventDefault(); go(n, false); bad[0].focus(); UI.toast('Lengkapi isian yang ditandai.', 'err'); return; } }
    setTimeout(() => { bSend.disabled = true; bSend.innerHTML = '<span class="spinner"></span> Mengirim…'; }, 0);
  });
})();
