/* Formulir bank sampah: pemilih titik di peta + baris jenis sampah dinamis. */
(function () {
  'use strict';
  const { $, $$ } = UI, latI = $('#lat'), lngI = $('#lng');
  const inBox = (a, b) => a >= -6.3 && a <= -3.6 && b >= 103.5 && b <= 106.3;
  const map = MapKit.base('pickMap'); MapKit.wheelOnFocus(map); let mk = null;
  const put = (a, b, z) => { if (!mk) { mk = L.marker([a, b], { draggable: true, icon: MapKit.pin('#059669', 'sq') }).addTo(map); mk.on('dragend', () => { const p = mk.getLatLng(); latI.value = p.lat.toFixed(7); lngI.value = p.lng.toFixed(7); }); } else mk.setLatLng([a, b]); if (z) map.setView([a, b], z); };
  map.on('click', e => { if (!inBox(e.latlng.lat, e.latlng.lng)) return UI.toast('Titik di luar wilayah Lampung.', 'warn'); latI.value = e.latlng.lat.toFixed(7); lngI.value = e.latlng.lng.toFixed(7); put(e.latlng.lat, e.latlng.lng); });
  const man = () => { const a = parseFloat(latI.value.replace(',', '.')), b = parseFloat(lngI.value.replace(',', '.')); if (!isNaN(a) && !isNaN(b) && inBox(a, b)) put(a, b, 15); };
  latI.addEventListener('change', man); lngI.addEventListener('change', man); man();
  const box = $('#wtRows');
  $('#wtAdd').addEventListener('click', () => { const d = box.firstElementChild.cloneNode(true); $$('input', d).forEach(i => (i.value = '')); box.appendChild(d); d.querySelector('input').focus(); });
  box.addEventListener('click', e => { const b = e.target.closest('[data-wt-rm]'); if (!b) return; const row = b.closest('[data-wt]'); if (box.children.length > 1) row.remove(); else $$('input', row).forEach(i => (i.value = '')); });
})();
