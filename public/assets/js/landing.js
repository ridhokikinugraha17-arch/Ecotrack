/* Landing: grafik tren dan peta mini dari data aktual (JSON tertanam + /sipsn?format=json). */
(function () {
  'use strict';
  const { $, esc } = UI;
  let D = {}; try { const node = $('#landData'); if (node) D = JSON.parse(node.textContent || '{}'); } catch (e) {}
  const nf = (v, d = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

  /* --- tren per tahun: gunakan JSON tertanam, lalu fallback ke API SIPSN aktual --- */
  const cv = $('#lcTrend');
  async function renderTrend() {
    if (!cv) return;
    try {
      if (!Array.isArray(D.years) || !D.years.length) {
        const response = await fetch('/sipsn?format=json', { headers: { Accept: 'application/json' }, cache: 'no-store' });
        if (!response.ok) throw new Error('API SIPSN HTTP ' + response.status);
        const payload = await response.json();
        if (!payload.ok || !Array.isArray(payload.data)) throw new Error('Format API SIPSN tidak sesuai');
        const groups = new Map();
        payload.data.forEach(row => {
          const year = Number(row.tahun);
          if (!Number.isFinite(year)) return;
          const item = groups.get(year) || { tahun: year, n: 0, tahunan: 0, harian: 0 };
          item.n += 1; item.tahunan += Number(row.tahunan) || 0; item.harian += Number(row.harian) || 0;
          groups.set(year, item);
        });
        D.years = [...groups.values()].sort((a, b) => a.tahun - b.tahun);
      }
      if (!window.Chart) {
        await new Promise((resolve, reject) => {
          const script = document.createElement('script');
          script.src = '/assets/vendor/chartjs/chart.umd.min.js?v=4.4.3';
          script.onload = resolve; script.onerror = () => reject(new Error('Chart.js gagal dimuat'));
          document.head.appendChild(script);
        });
      }
      if (!D.years.length) throw new Error('Dataset SIPSN kosong');
      Chart.defaults.font.family = "'Plus Jakarta Sans',system-ui,sans-serif"; Chart.defaults.color = '#64748B';
      new Chart(cv, { type: 'bar',
        data: { labels: D.years.map(y => y.tahun), datasets: [{ label: 'Timbulan (ton/tahun)', data: D.years.map(y => Math.round(y.tahunan)), backgroundColor: D.years.map((y, i) => i === D.years.length - 1 ? '#14532D' : '#A7F3D0'), borderRadius: 8, maxBarThickness: 56 }] },
        options: { responsive: true, maintainAspectRatio: false, animation: UI.reduce ? false : { duration: 900, easing: 'easeOutQuart' },
          plugins: { legend: { display: false }, tooltip: { callbacks: { label: c => nf(c.parsed.y) + ' ton/tahun', afterLabel: c => D.years[c.dataIndex].n + ' kab/kota terdata' } } },
          scales: { y: { beginAtZero: true, grid: { color: '#F1F5F9' }, ticks: { callback: v => nf(v / 1000) + ' rb' } }, x: { grid: { display: false } } } } });
    } catch (error) {
      console.error('[EcoTrack] Grafik tren gagal dimuat:', error);
      const box = cv.closest('.chart-h');
      if (box) box.innerHTML = '<div class="empty"><i class="bi bi-bar-chart"></i><span>Grafik belum dapat dimuat. Muat ulang halaman atau periksa koneksi data.</span></div>';
    }
  }
  renderTrend();

  /* --- peta mini choropleth --- */
  const el = $('#lcMap'); if (!el || !window.L) return;
  const map = MapKit.base(el, { zoomControl: true, scrollWheelZoom: false, dragging: true }); MapKit.wheelOnFocus(map);
  const PAL = ['#D1FAE5', '#6EE7B7', '#10B981', '#065F46'], NODATA = '#E2E8F0';
  Promise.all([fetch('/assets/data/lampung-kabkota.geojson').then(r => r.json()), D.latest ? fetch('/sipsn?format=json&tahun=' + D.latest).then(r => r.json()) : Promise.resolve({ data: [] })]).then(([geo, s]) => {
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
})();
