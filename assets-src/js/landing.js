/* Landing: grafik tren dan peta mini (lazy-init saat mendekati viewport; pakai data tertanam untuk hemat request). */
(function () {
  'use strict';
  const { $, esc } = UI;
  let D = {}; try { D = JSON.parse($('#landData').textContent); } catch (e) {}
  const nf = (v, d = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

  /* --- tren per tahun --- */
  const cv = $('#lcTrend');
  if (cv && window.Chart && D.years && D.years.length) {
    Chart.defaults.font.family = "'Plus Jakarta Sans',system-ui,sans-serif"; Chart.defaults.color = '#64748B';
    new Chart(cv, { type: 'bar',
      data: { labels: D.years.map(y => y.tahun), datasets: [{ label: 'Timbulan (ton/tahun)', data: D.years.map(y => Math.round(y.tahunan)), backgroundColor: D.years.map((y, i) => i === D.years.length - 1 ? '#14532D' : '#A7F3D0'), borderRadius: 8, maxBarThickness: 56 }] },
      options: { responsive: true, maintainAspectRatio: false, animation: UI.reduce ? false : { duration: 750, easing: 'easeOutQuart' },
        plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => nf(c.parsed.y) + ' ton/tahun', afterLabel: c => D.years[c.dataIndex].n + ' kab/kota terdata' } } },
        scales: { y: { beginAtZero: true, grid: { color: '#F1F5F9' }, ticks: { callback: v => nf(v / 1000) + ' rb' } }, x: { grid: { display: false } } } } });
  } else if (cv) cv.closest('.chart-h').innerHTML = '<div class="empty"><i class="bi bi-bar-chart"></i><span>Belum ada data untuk ditampilkan.</span></div>';

  /* --- peta mini choropleth (tidak memblokir render awal; pakai latestRows tertanam bila tersedia) --- */
  const el = $('#lcMap'); if (!el || !window.L) return;
  let mapInit = false;
  const initMap = () => {
    if (mapInit) return; mapInit = true;
    const map = MapKit.base(el, { zoomControl: true, scrollWheelZoom: false, dragging: true }); MapKit.wheelOnFocus(map);
    const PAL = ['#D1FAE5', '#6EE7B7', '#10B981', '#065F46'], NODATA = '#E2E8F0';
    const dataP = Array.isArray(D.latestRows) ? Promise.resolve({ data: D.latestRows }) : (D.latest ? fetch('/sipsn?format=json&tahun=' + D.latest).then(r => r.json()) : Promise.resolve({ data: [] }));
    Promise.all([fetch('/assets/data/lampung-kabkota.geojson').then(r => r.json()), dataP]).then(([geo, s]) => {
      const by = {}; (s.data || []).forEach(r => (by[r.kode] = r));
      const vals = (s.data || []).map(r => r.tahunan).sort((a, b) => a - b), q = p => vals.length ? vals[Math.min(vals.length - 1, Math.floor(p * vals.length))] : 0;
      const br = [q(.25), q(.5), q(.75)], cls = v => (v <= br[0] ? 0 : v <= br[1] ? 1 : v <= br[2] ? 2 : 3);
      const layer = L.geoJSON(geo, {
        style: f => { const r = by[f.properties.kode]; return { color: '#fff', weight: 1.2, fillOpacity: .92, fillColor: r ? PAL[cls(r.tahunan)] : NODATA }; },
        onEachFeature: (f, l) => { const r = by[f.properties.kode]; l.bindTooltip('<b>' + esc(f.properties.nama) + '</b><br>' + (r ? nf(r.tahunan) + ' ton/tahun · ' + nf(r.harian, 1) + ' ton/hari' : 'Data tidak tersedia'), { sticky: true });
          l.on({ mouseover: () => l.setStyle({ weight: 2.5, color: '#14532D' }), mouseout: () => layer.resetStyle(l) }); l.on('click', () => (location.href = '/peta')); } }).addTo(map);
      map.fitBounds(layer.getBounds(), { padding: [10, 10] });
      const lg = $('#lcLeg'); if (lg) lg.innerHTML = vals.length ? ['≤ ' + nf(br[0]), nf(br[0]) + '–' + nf(br[1]), nf(br[1]) + '–' + nf(br[2]), '> ' + nf(br[2])].map((t, i) => '<div><i style="background:' + PAL[i] + '"></i>' + t + '</div>').join('') + '<div><i style="background:' + NODATA + '"></i>Tidak ada data</div><small>ton/tahun · ' + D.latest + '</small>' : '<small>Belum ada data</small>';
    }).catch(() => { el.innerHTML = '<div class="empty"><i class="bi bi-wifi-off"></i><span>Peta tidak dapat dimuat.</span></div>'; });
  };
  if ('IntersectionObserver' in window) {
    const io = new IntersectionObserver(es => { if (es[0].isIntersecting) { io.disconnect(); initMap(); } }, { rootMargin: '250px' });
    io.observe(el);
  } else initMap();
})();
