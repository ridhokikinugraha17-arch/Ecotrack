/* Petugas: urutkan tugas terdekat & catat lokasi (keduanya hanya setelah tombol ditekan = persetujuan pengguna). */
(function () {
  'use strict';
  const { $, $$ } = UI;
  const hav = (a, b, c, d) => { const R = 6371, p = Math.PI / 180, x = Math.sin((c - a) * p / 2) ** 2 + Math.cos(a * p) * Math.cos(c * p) * Math.sin((d - b) * p / 2) ** 2; return 2 * R * Math.asin(Math.sqrt(x)); };
  const geo = (ok, bad) => { if (!('geolocation' in navigator)) return bad({ code: 2 }); navigator.geolocation.getCurrentPosition(ok, bad, { enableHighAccuracy: true, timeout: 12000, maximumAge: 30000 }); };
  const msg = e => e.code === 1 ? 'Izin lokasi ditolak.' : e.code === 3 ? 'Waktu pencarian lokasi habis.' : 'Lokasi tidak tersedia.';

  const near = $('#btnNearest');
  near && near.addEventListener('click', () => { near.disabled = true; geo(p => { near.disabled = false; const L = $('#taskList'), cards = $$('.task', L).map(c => ({ c, d: c.dataset.lat ? hav(p.coords.latitude, p.coords.longitude, +c.dataset.lat, +c.dataset.lng) : 1e9 })).sort((a, b) => a.d - b.d); cards.forEach(({ c, d }) => { L.appendChild(c); const s = $('.dist', c); if (d < 1e9) { s.hidden = false; s.textContent = ' · ' + d.toFixed(1).replace('.', ',') + ' km dari Anda'; } }); UI.toast('Diurutkan dari yang terdekat.'); }, e => { near.disabled = false; UI.toast(msg(e), 'warn'); }); });

  const g = $('#btnGps');
  g && g.addEventListener('click', () => { const st = $('#gpsState'); g.disabled = true; st.textContent = 'Mencari lokasi…'; geo(p => { g.disabled = false; $('#glat').value = p.coords.latitude.toFixed(7); $('#glng').value = p.coords.longitude.toFixed(7); st.textContent = 'Lokasi dicatat (±' + Math.round(p.coords.accuracy) + ' m) dan akan disimpan bersama pembaruan.'; st.style.color = 'var(--ok-ink)'; }, e => { g.disabled = false; st.textContent = msg(e) + ' Anda tetap dapat menyimpan tanpa lokasi.'; st.style.color = 'var(--danger-ink)'; }); });

  if ($('#photos') && window.Photos) Photos.init({ input: $('#photos'), box: $('#previews'), dz: $('#dz'), max: 3 });
  const f = $('#taskForm'); f && f.addEventListener('submit', e => { const n = $('#note'); if (e.submitter && e.submitter.value === 'finish' && n.value.trim().length < 10) { e.preventDefault(); n.classList.add('is-invalid'); n.focus(); UI.toast('Catatan penyelesaian wajib diisi (min. 10 karakter).', 'err'); } else n && n.classList.remove('is-invalid'); });
})();
