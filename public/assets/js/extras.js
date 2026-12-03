/* Fitur tambahan di atas modul pages.js: matriks wilayah (dashboard), ringkasan PDF, drawer detail baris, ekspor statistik. */
(function () {
  'use strict';
  const { $, $$, esc } = UI, E = () => window.Eco, fmt = (v, d = 0) => E().fmt(v, d);
  const norm = s => String(s || '').replace(/^(Kab\.|Kota)\s+/i, '').trim().toLowerCase();
  const getJ = u => fetch(u, { headers: { Accept: 'application/json' } }).then(r => r.json()).then(j => j.data || []).catch(() => []);
  let ext = null; const load = () => (ext = ext || Promise.all([getJ('/api/peta/laporan'), getJ('/api/banksampah')]).then(([r, b]) => ({ r, b })));
  const filterText = () => { const s = E().state; return 'Tahun: ' + (s.tahun === 'all' ? 'semua' : s.tahun) + ' · Wilayah: ' + (s.kab === 'all' ? 'semua kab/kota' : s.kab) + (s.q ? ' · Cari: ' + s.q : ''); };

  /* ---------- Dashboard: matriks kinerja wilayah ---------- */
  async function matrix() {
    const body = $('#matrixBody'); if (!body) return;
    const agg = E().regionAgg(E().filtered()).sort((a, b) => b.harian - a.harian), x = await load();
    const cnt = (list, f) => { const m = {}; list.forEach(i => { const k = norm(f(i)); m[k] = (m[k] || 0) + 1; }); return m; };
    const real = x.r.filter(i => !i.is_demo), rep = cnt(real, i => i.kabupaten), done = cnt(real.filter(i => i.status === 'Selesai'), i => i.kabupaten), bank = cnt(x.b.filter(i => i.verified !== false), i => i.kabupaten); /* hanya laporan nyata & bank sampah terverifikasi */
    body.innerHTML = agg.length ? agg.map(r => { const k = norm(r.nama); return `<tr><td><b>${esc(E().short ? E().short(r.nama) : r.nama)}</b></td><td class="num">${fmt(r.harian, 1)}</td><td class="num">${rep[k] || '–'}</td><td class="num">${done[k] || '–'}</td><td class="num">${bank[k] || '–'}</td></tr>`; }).join('') : '<tr><td colspan="5" class="nd">Data tidak tersedia untuk filter ini</td></tr>';
  }

  /* ---------- Dashboard: ringkasan PDF ---------- */
  async function summaryPdf(btn) {
    btn.disabled = true;
    try {
      await UI.lib('pdf'); const rows = E().filtered(), agg = E().regionAgg(rows).sort((a, b) => b.tahunan - a.tahunan);
      if (!agg.length) return UI.toast('Tidak ada data untuk diringkas.', 'warn');
      const sumT = agg.reduce((a, r) => a + r.sumT, 0), sumH = agg.reduce((a, r) => a + r.harian, 0), y = [...new Set(rows.map(r => r.tahun))].sort();
      const doc = new jspdf.jsPDF({ unit: 'pt', format: 'a4' }); const W = doc.internal.pageSize.getWidth();
      doc.setFillColor(20, 83, 45); doc.rect(0, 0, W, 70, 'F'); doc.setTextColor(255); doc.setFontSize(18); doc.text('EcoTrack Lampung', 40, 34); doc.setFontSize(10); doc.text('Ringkasan Timbulan Sampah Provinsi Lampung (SIPSN KLHK)', 40, 52);
      doc.setTextColor(60, 70, 90); doc.setFontSize(9); doc.text(filterText(), 40, 92); doc.text('Dibuat: ' + new Date().toLocaleString('id-ID'), 40, 105);
      doc.autoTable({ startY: 120, theme: 'grid', styles: { fontSize: 9 }, headStyles: { fillColor: [5, 150, 105] }, head: [['Indikator', 'Nilai']], body: [['Total timbulan tahunan (ton/tahun)', fmt(sumT, 0)], ['Jumlah timbulan harian wilayah terdata (ton/hari)', fmt(sumH, 1)], ['Kab/kota terdata', agg.length + ' dari 15'], ['Rentang tahun', y.length ? y[0] + '–' + y[y.length - 1] : '-'], ['Wilayah tertinggi', agg[0].nama + ' (' + fmt(agg[0].tahunan, 0) + ' ton/tahun)'], ['Wilayah terendah', agg[agg.length - 1].nama + ' (' + fmt(agg[agg.length - 1].tahunan, 0) + ' ton/tahun)']] });
      doc.autoTable({ startY: doc.lastAutoTable.finalY + 16, theme: 'striped', styles: { fontSize: 8.5 }, headStyles: { fillColor: [20, 83, 45] }, head: [['#', 'Kabupaten/Kota', 'Harian (ton/hari)', 'Tahunan (ton/tahun)', 'Kategori']], body: agg.map((r, i) => [i + 1, r.nama, fmt(r.harian, 2), fmt(r.tahunan, 0), E().CLASSES[E().classOf(r.tahunan)].k]) });
      doc.setFontSize(8); doc.setTextColor(100, 116, 139); const n = doc.splitTextToSize('Catatan: jumlah kab/kota yang melapor berbeda tiap tahun; total antar tahun tidak sebanding langsung. Kategori berdasarkan kuartil seluruh data SIPSN. Satuan mengikuti SIPSN.', W - 80); doc.text(n, 40, doc.lastAutoTable.finalY + 24);
      doc.save('ringkasan_ecotrack_' + new Date().toISOString().slice(0, 10) + '.pdf'); UI.toast('Ringkasan PDF dibuat.');
    } catch (e) { UI.toast(e.message || 'Gagal membuat PDF', 'err'); } finally { btn.disabled = false; }
  }

  /* ---------- Data: drawer detail baris ---------- */
  function detail(key) {
    const [kab, th] = key.split('|'), r = E().key[kab + '|' + th]; if (!r) return;
    const same = E().rows.filter(x => x.tahun === r.tahun).sort((a, b) => b.tahunan - a.tahunan), rank = same.findIndex(x => x === r) + 1, tot = same.reduce((a, x) => a + x.tahunan, 0);
    const prev = E().key[kab + '|' + (r.tahun - 1)], cl = E().CLASSES[E().classOf(r.tahunan)];
    const chg = prev ? ((r.tahunan - prev.tahunan) / prev.tahunan) * 100 : null;
    UI.drawer(kab, `<dl class="detail-grid"><dt>Tahun / periode</dt><dd>${r.tahun} · periode ${esc(r.periode)}</dd><dt>Provinsi</dt><dd>${esc(r.provinsi)}</dd><dt>Kode wilayah</dt><dd>${esc(r.kode || '–')}</dd><dt>Timbulan harian</dt><dd><b>${fmt(r.harian, 2)}</b> ton/hari</dd><dt>Timbulan tahunan</dt><dd><b>${fmt(r.tahunan, 2)}</b> ton/tahun</dd><dt>Kategori</dt><dd><span class="cls" style="--c:${cl.c}">${esc(cl.k)}</span></dd><dt>Peringkat ${r.tahun}</dt><dd>${rank} dari ${same.length} wilayah terdata</dd><dt>Kontribusi</dt><dd>${fmt((r.tahunan / tot) * 100, 1)}% dari total wilayah terdata ${r.tahun}</dd><dt>vs ${r.tahun - 1}</dt><dd>${prev ? `<span class="${chg >= 0 ? 'up' : 'dn'}">${chg >= 0 ? '+' : ''}${fmt(chg, 1)}%</span> (dari ${fmt(prev.tahunan, 0)})` : '<span class="text-muted">Data tahun sebelumnya tidak tersedia</span>'}</dd></dl><div class="d-flex gap-2 flex-wrap mt-3"><a class="btn btn-eco" href="/peta?tahun=${r.tahun}&kab=${encodeURIComponent(kab)}"><i class="bi bi-map"></i> Lihat di peta</a><a class="btn btn-outline-success" href="/analisis?tahun=${r.tahun}&kab=${encodeURIComponent(kab)}">Analisis</a></div><p class="note">${esc(window.__unitNote || 'Satuan mengikuti SIPSN: ton/hari dan ton/tahun.')}</p>`);
  }

  /* ---------- Statistik: ekspor ringkasan tahunan (dari tabel yang tampil) ---------- */
  const tbl = () => { const t = $('#yrTbl'); const head = $$('thead th', t).map(h => h.childNodes[0].textContent.trim()); const body = $$('tbody tr', t).map(tr => $$('td', tr).map(td => td.textContent.replace(/\s+/g, ' ').trim())); return { head, body }; };
  async function yrExport(kind) {
    const { head, body } = tbl(); if (!body.length) return UI.toast('Tidak ada data.', 'warn'); const d = new Date().toISOString().slice(0, 10);
    if (kind === 'csv') { const q = v => '"' + String(v).replace(/"/g, '""') + '"', csv = '\uFEFF' + [head, ...body].map(r => r.map(q).join(',')).join('\r\n'); const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8' })); a.download = 'statistik_tahunan_' + d + '.csv'; a.click(); return; }
    try { await UI.lib(kind); if (kind === 'xlsx') { const wb = XLSX.utils.book_new(); XLSX.utils.book_append_sheet(wb, XLSX.utils.aoa_to_sheet([head, ...body]), 'Statistik'); XLSX.writeFile(wb, 'statistik_tahunan_' + d + '.xlsx'); } else { const doc = new jspdf.jsPDF({ orientation: 'landscape', unit: 'pt' }); doc.setFontSize(14); doc.text('Statistik Tahunan Timbulan Sampah – EcoTrack Lampung', 40, 40); doc.setFontSize(9); doc.text(filterText(), 40, 56); doc.autoTable({ startY: 70, head: [head], body, styles: { fontSize: 8 }, headStyles: { fillColor: [5, 150, 105] } }); doc.save('statistik_tahunan_' + d + '.pdf'); } UI.toast('Ekspor selesai.'); } catch (e) { UI.toast(e.message, 'err'); }
  }

  window.EcoExtras = {
    init(page) {
      if (page === 'dash') $('#btnSummary') && $('#btnSummary').addEventListener('click', e => summaryPdf(e.currentTarget));
      if (page === 'data') { const b = $('#tblBody'), go = tr => tr && tr.dataset.k && detail(tr.dataset.k); b.addEventListener('click', e => go(e.target.closest('tr'))); b.addEventListener('keydown', e => { if (e.key === 'Enter') go(e.target.closest('tr')); }); }
      if (page === 'stat') [['Csv', 'csv'], ['Xlsx', 'xlsx'], ['Pdf', 'pdf']].forEach(([i, k]) => $('#btnYr' + i) && $('#btnYr' + i).addEventListener('click', () => yrExport(k)));
    },
    render(page) { if (page === 'dash' || page === 'analisis') matrix(); }
  };
  /* render pertama dipicu Eco.start -> mod.render(); pastikan matriks terisi pada pemuatan awal juga */
})();
