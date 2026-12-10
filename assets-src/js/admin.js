/* Panel admin: grafik ringkasan, peta hotspot + clustering, ekspor laporan (Excel/PDF dari data aktual). */
(function () {
  'use strict';
  const { $, $$, esc } = UI;
  const nf = (v, d = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);

  /* ---- ringkasan ---- */
  const dEl = $('#adminData');
  if (dEl) {
    let D = {}; try { D = JSON.parse(dEl.textContent); } catch (e) {}
    const COL = { Menunggu: '#EF4444', Diverifikasi: '#0284C7', Ditugaskan: '#F59E0B', 'Dalam Proses': '#EA580C', Selesai: '#059669', Ditolak: '#94A3B8' };
    if (window.Chart) {
      Chart.defaults.font.family = "'Plus Jakarta Sans',system-ui,sans-serif"; Chart.defaults.color = '#64748B';
      const k = Object.keys(D.status || {}), tot = k.reduce((a, x) => a + D.status[x], 0);
      if ($('#chSt')) tot ? new Chart($('#chSt'), { type: 'doughnut', data: { labels: k, datasets: [{ data: k.map(x => D.status[x]), backgroundColor: k.map(x => COL[x]), borderWidth: 2, borderColor: '#fff' }] }, options: { responsive: true, maintainAspectRatio: false, cutout: '62%', animation: UI.reduce ? false : undefined, plugins: { legend: { position: 'right', labels: { boxWidth: 10, usePointStyle: true } } } } }) : ($('#chSt').parentElement.innerHTML = '<div class="empty"><i class="bi bi-pie-chart"></i><span>Belum ada laporan.</span></div>');
      if ($('#chMon')) (D.bulan || []).length ? new Chart($('#chMon'), { type: 'bar', data: { labels: D.bulan.map(m => m.m), datasets: [{ label: 'Laporan', data: D.bulan.map(m => +m.n), backgroundColor: '#10B981', borderRadius: 8, maxBarThickness: 44 }] }, options: { responsive: true, maintainAspectRatio: false, animation: UI.reduce ? false : undefined, plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 }, grid: { color: '#F1F5F9' } }, x: { grid: { display: false } } } } }) : ($('#chMon').parentElement.innerHTML = '<div class="empty"><i class="bi bi-bar-chart"></i><span>Belum ada data.</span></div>');
    }
    const el = $('#admMap');
    if (el && window.L) {
      const m = MapKit.base(el); MapKit.wheelOnFocus(m); const pts = [], items = [];
      (D.pts || []).forEach(p => { const x = +p.lat, y = +p.lng; if (isNaN(x)) return; pts.push([x, y]); const mk = L.marker([x, y], { icon: MapKit.pin(COL[p.status] || '#64748B') }).bindPopup('<div class="pop"><b>' + esc(p.title) + '</b><div class="pop-sub">' + esc(p.kabupaten || '') + ' · ' + esc(p.status) + '</div><a href="/admin/laporan/' + (+p.id) + '">Kelola →</a></div>'); items.push({ lat: x, lng: y, marker: mk }); });
      const grp = MapKit.clusterGroup(m, { threshold: 20, color: '#EF4444' }); grp.setItems(items); grp.addTo(m);
      pts.length ? m.fitBounds(pts, { padding: [30, 30], maxZoom: 12 }) : el.insertAdjacentHTML('beforeend', '<div class="empty" style="position:absolute;inset:0;z-index:500;background:rgba(255,255,255,.7)"><i class="bi bi-geo"></i><span>Tidak ada laporan aktif.</span></div>');
    }
  }

  /* ---- ekspor laporan ---- */
  const HEAD = ['Tiket', 'Judul', 'Kategori', 'Urgensi', 'Status', 'Kabupaten/Kota', 'Kecamatan', 'Alamat', 'Lat', 'Lng', 'Pelapor', 'Kontak', 'Petugas', 'Dibuat', 'Diverifikasi', 'Selesai'];
  const KEYS = ['ticket', 'title', 'kategori', 'urgensi', 'status', 'kabupaten', 'kecamatan', 'alamat', 'lat', 'lng', 'pelapor', 'kontak', 'petugas', 'dibuat', 'diverifikasi', 'selesai'];
  $$('[data-export]').forEach(b => b.addEventListener('click', async () => {
    const kind = b.dataset.export; b.disabled = true;
    try {
      const [j] = await Promise.all([UI.fetchJSON('/api/admin/laporan' + (b.dataset.qs || '')), UI.lib(kind)]); const rows = j.data || [];
      if (!rows.length) return UI.toast('Tidak ada data untuk diekspor.', 'warn');
      const stamp = new Date().toISOString().slice(0, 10);
      if (kind === 'xlsx') {
        const ws = XLSX.utils.aoa_to_sheet([HEAD, ...rows.map(r => KEYS.map(k => r[k] ?? ''))]); ws['!cols'] = HEAD.map((h, i) => ({ wch: [18, 40, 18, 9, 13, 18, 16, 28, 11, 11, 20, 16, 18, 18, 18, 18][i] }));
        const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, ws, 'Laporan'); XLSX.writeFile(wb, 'laporan_ecotrack_' + stamp + '.xlsx');
      } else {
        const doc = new jspdf.jsPDF({ orientation: 'landscape', unit: 'pt', format: 'a4' });
        doc.setFontSize(15); doc.setTextColor(6, 78, 59); doc.text('EcoTrack Lampung – Laporan Masyarakat', 40, 40); doc.setFontSize(9); doc.setTextColor(100, 116, 139); doc.text('Dibuat ' + new Date().toLocaleString('id-ID') + ' · ' + rows.length + ' laporan · data pribadi pelapor tidak disertakan pada PDF', 40, 56);
        doc.autoTable({ head: [['Tiket', 'Judul', 'Kategori', 'Urgensi', 'Status', 'Kab/Kota', 'Petugas', 'Dibuat']], body: rows.map(r => [r.ticket, r.title, r.kategori, r.urgensi, r.status, r.kabupaten, r.petugas || '-', (r.dibuat || '').slice(0, 10)]), startY: 68, styles: { fontSize: 8, cellPadding: 3 }, headStyles: { fillColor: [5, 150, 105] }, alternateRowStyles: { fillColor: [248, 250, 252] } });
        doc.save('laporan_ecotrack_' + stamp + '.pdf');
      }
      UI.toast('Ekspor ' + kind.toUpperCase() + ' selesai (' + nf(rows.length) + ' baris).');
    } catch (e) { UI.toast(e.message, 'err'); } finally { b.disabled = false; }
  }));
})();
