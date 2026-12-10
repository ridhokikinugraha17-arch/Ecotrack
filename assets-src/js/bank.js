/* Direktori bank sampah: peta + clustering + interaksi kartu. Semua teks popup di-escape. */
(function () {
  'use strict';
  const { $, $$, esc } = UI; const el = $('#bankMap'); if (!el || !window.L) return;
  let rows = []; try { rows = JSON.parse($('#bankData').textContent); } catch (e) {}
  const map = MapKit.base(el, { scrollWheelZoom: false }); MapKit.wheelOnFocus(map);
  const pts = [], mk = {}, items = [];
  rows.filter(r => r.lat != null && r.lng != null).forEach(r => {
    const m = L.marker([r.lat, r.lng], { icon: MapKit.pin(r.status === 'Buka' ? '#059669' : '#F59E0B', 'sq'), title: r.name });
    m.bindPopup('<div class="pop"><b>' + esc(r.name) + '</b><div class="pop-sub">' + esc(r.addr || '') + '</div><a href="/banksampah/' + r.id + '">Lihat detail →</a></div>');
    m.on('click', () => { $$('.bank-card.on').forEach(c => c.classList.remove('on')); const c = $('.bank-card[data-id="' + r.id + '"]'); if (c) { c.classList.add('on'); c.scrollIntoView({ block: 'nearest', behavior: 'smooth' }); } });
    mk[r.id] = m; pts.push([r.lat, r.lng]); items.push({ lat: r.lat, lng: r.lng, marker: m });
  });
  const grp = MapKit.clusterGroup(map, { threshold: 20, color: '#059669' });
  grp.setItems(items); grp.addTo(map);
  if (pts.length > 1) map.fitBounds(pts, { padding: [40, 40], maxZoom: 13 }); else if (pts.length === 1) map.setView(pts[0], 14);
  $$('.bank-card').forEach(c => { const go = () => { const m = mk[c.dataset.id]; if (m) { map.setView(m.getLatLng(), Math.max(map.getZoom(), 14)); m.openPopup(); } }; c.addEventListener('click', e => { if (!e.target.closest('a')) go(); }); c.addEventListener('keydown', e => { if (e.key === 'Enter' && !e.target.closest('a')) go(); }); });
})();
