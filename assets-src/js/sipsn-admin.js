/* Manajemen SIPSN: baca CSV/XLSX di browser -> kirim ke server untuk validasi & pratinjau -> terapkan -> riwayat/rollback. */
(function () {
  'use strict';
  const { $, $$, esc } = UI, nf = (v, d = 0) => new Intl.NumberFormat('id-ID', { maximumFractionDigits: d }).format(v);
  const show = n => { ['Upload', 'Preview', 'Done'].forEach((k, i) => ($('#step' + k).hidden = i + 1 !== n)); $$('#stepper span').forEach((s, i) => s.className = i + 1 < n ? 'ok' : i + 1 === n ? 'on' : ''); };
  const SYN = { tahun: ['tahun', 'year'], periode: ['periode', 'period'], provinsi: ['namaprovinsi', 'provinsi', 'province'], kabkota: ['namakabkota', 'kabkota', 'kabupatenkota', 'kabupaten', 'kota', 'wilayah'], harian: ['jmltimbulanharian', 'timbulanharian', 'harian', 'tonhari'], tahunan: ['jmltimbulantahun', 'jmltimbulantahunan', 'timbulantahunan', 'timbulantahun', 'tahunan', 'tonhtahun', 'tontahun'] };
  const slug = s => String(s).toLowerCase().replace(/[^a-z]/g, '');

  /* parser CSV (kutip, deteksi pemisah , ; tab) */
  function parseCsv(t) {
    t = t.replace(/^\uFEFF/, ''); const first = t.split(/\r?\n/, 1)[0]; const d = [',', ';', '\t'].map(c => [c, first.split(c).length]).sort((a, b) => b[1] - a[1])[0][0];
    const rows = []; let row = [], f = '', q = false;
    for (let i = 0; i < t.length; i++) { const c = t[i];
      if (q) { if (c === '"') { if (t[i + 1] === '"') { f += '"'; i++; } else q = false; } else f += c; }
      else if (c === '"') q = true; else if (c === d) { row.push(f); f = ''; } else if (c === '\n' || c === '\r') { if (c === '\r' && t[i + 1] === '\n') i++; row.push(f); rows.push(row); row = []; f = ''; } else f += c; }
    if (f !== '' || row.length) { row.push(f); rows.push(row); } return rows.filter(r => r.some(x => String(x).trim() !== ''));
  }
  function toObjects(matrix) {
    if (matrix.length < 2) throw new Error('Berkas kosong atau hanya berisi judul kolom.');
    const head = matrix[0].map(slug), idx = {}, miss = [];
    Object.keys(SYN).forEach(k => { const i = head.findIndex(h => SYN[k].includes(h)); i < 0 ? miss.push(k) : (idx[k] = i); });
    if (miss.length) throw new Error('Kolom wajib tidak ditemukan: ' + miss.join(', ') + '. Gunakan: tahun, periode, nama_provinsi, nama_kabkota, jml_timbulan_harian, jml_timbulan_tahun.');
    return matrix.slice(1).map(r => Object.fromEntries(Object.keys(idx).map(k => [k, r[idx[k]] ?? ''])));
  }
  async function readFile(f) {
    if (f.size > 8 * 1048576) throw new Error('Ukuran berkas maksimal 8 MB.');
    if (/\.xlsx?$/i.test(f.name)) { await UI.lib('xlsx'); const wb = XLSX.read(await f.arrayBuffer(), { type: 'array' }); const ws = wb.Sheets[wb.SheetNames[0]]; return toObjects(XLSX.utils.sheet_to_json(ws, { header: 1, raw: true, defval: '' })); }
    if (/\.csv$|\.txt$/i.test(f.name) || f.type.includes('csv') || f.type === 'text/plain') return toObjects(parseCsv(await f.text()));
    throw new Error('Format berkas harus CSV atau XLSX.');
  }

  let token = null;
  const post = body => UI.fetchJSON('/admin/sipsn', { method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify(body) });
  const ST = { baru: ['Baru', 'st-aktif'], ubah: ['Diubah', 'st-ditugaskan'], sama: ['Sama', 'st-nonaktif'], error: ['Galat', 'st-menunggu'] };

  async function handle(f) {
    if (!f) return; const dz = $('#dz'); dz.style.opacity = .6;
    try {
      const rows = await readFile(f); if (rows.length > 5000) throw new Error('Maksimal 5.000 baris per impor (berkas berisi ' + nf(rows.length) + ').');
      const j = await post({ act: 'preview', source: f.name, rows }); token = j.token; const s = j.summary;
      $('#sumBox').innerHTML = [['Baris dibaca', s.total, ''], ['Baru', s.baru, ''], ['Diubah', s.ubah, ''], ['Sama (dilewati)', s.sama, ''], ['Galat', s.error, s.error ? 'hot' : '']].map(([l, v, c]) => '<div class="kpi ' + c + '"><div class="l">' + l + '</div><div class="v">' + nf(v) + '</div></div>').join('');
      $('#errBox').innerHTML = s.error ? '<div class="alert alert-danger"><i class="bi bi-exclamation-octagon-fill"></i><div><b>' + s.error + ' baris bermasalah.</b> Tidak ada yang dapat diterapkan sampai berkas diperbaiki. Perbaiki lalu unggah ulang.</div></div>' : (s.warn ? '<div class="alert alert-warning"><i class="bi bi-exclamation-triangle-fill"></i><div>' + s.warn + ' baris memiliki peringatan (tidak menghalangi impor).</div></div>' : '<div class="alert alert-success"><i class="bi bi-check-circle-fill"></i><div>Semua baris valid.</div></div>');
      $('#prevBody').innerHTML = j.rows.map(r => '<tr class="' + (r.st === 'error' ? 'diff-bad' : r.st === 'baru' ? 'diff-add' : r.st === 'ubah' ? 'diff-dup' : '') + '"><td>' + r.line + '</td><td>' + esc(r.tahun ?? '–') + '</td><td>' + esc(r.kab || '–') + '</td><td class="num">' + (r.h == null ? '–' : nf(r.h, 2)) + '</td><td class="num">' + (r.t == null ? '–' : nf(r.t, 2)) + '</td><td><span class="badge ' + ST[r.st][1] + '">' + ST[r.st][0] + '</span></td><td class="small' + (r.warn ? ' text-warning' : '') + '">' + esc(r.msg) + '</td></tr>').join('') + (j.truncated ? '<tr><td colspan="7" class="nd">Menampilkan 300 baris pertama; seluruh baris tetap diproses.</td></tr>' : '');
      $('#btnCommit').disabled = !j.can_commit; if (!j.can_commit && !s.error) $('#errBox').innerHTML += '<div class="alert alert-info"><div>Tidak ada perubahan: seluruh baris sudah identik dengan database.</div></div>'; show(2);
    } catch (e) { UI.toast(e.message, 'err', 7000); } finally { dz.style.opacity = 1; $('#file').value = ''; }
  }
  const inp = $('#file'); inp.addEventListener('change', () => handle(inp.files[0]));
  const dz = $('#dz'); ['dragenter', 'dragover'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.add('over'); })); ['dragleave', 'drop'].forEach(ev => dz.addEventListener(ev, e => { e.preventDefault(); dz.classList.remove('over'); }));
  dz.addEventListener('drop', e => handle(e.dataTransfer.files[0]));
  $('#btnCancel').addEventListener('click', () => { token = null; show(1); });
  $('#btnCommit').addEventListener('click', async () => {
    const ok = await UI.confirm({ title: 'Terapkan impor?', text: 'Data akan ditulis ke database dan tercatat sebagai versi baru. Anda dapat membatalkan impor terakhir dari riwayat.', ok: 'Terapkan' }); if (!ok) return;
    const b = $('#btnCommit'); b.disabled = true; b.innerHTML = '<span class="spinner"></span> Menyimpan…';
    try { const j = await post({ act: 'commit', token }); const r = j.result;
      $('#stepDone').innerHTML = '<div class="success-box"><i class="bi bi-check-circle-fill"></i><h3>Impor berhasil — versi v' + r.version + '</h3><p class="text-muted">' + nf(r.new) + ' baris baru · ' + nf(r.upd) + ' diubah · ' + nf(r.same) + ' sama (dilewati)</p><div class="d-flex gap-2 justify-content-center flex-wrap"><a class="btn btn-eco" href="/sipsn">Lihat data</a><a class="btn btn-outline-success" href="/admin/sipsn">Impor lagi</a></div></div>'; show(3);
    } catch (e) { UI.toast(e.message, 'err', 7000); b.disabled = false; b.innerHTML = '<i class="bi bi-check2-circle"></i> Terapkan impor'; }
  });

  /* riwayat */
  $$('[data-changes]').forEach(b => b.addEventListener('click', async () => {
    try { const j = await UI.fetchJSON('/admin/sipsn?changes=' + b.dataset.changes); const body = UI.drawer('Perubahan versi v' + b.dataset.ver, j.data.length ? '<div class="table-responsive"><table class="eco-table"><thead><tr><th>Tahun</th><th>Kab/Kota</th><th>Aksi</th><th class="num">Tahunan lama</th><th class="num">Tahunan baru</th></tr></thead><tbody>' + j.data.map(c => '<tr><td>' + esc(c.tahun) + '</td><td>' + esc(c.nama_kabkota) + '</td><td><span class="badge ' + (c.action === 'insert' ? 'st-aktif' : 'st-ditugaskan') + '">' + (c.action === 'insert' ? 'Baru' : 'Diubah') + '</span></td><td class="num">' + (c.old_tahunan == null ? '–' : nf(c.old_tahunan, 2)) + '</td><td class="num">' + nf(c.new_tahunan, 2) + '</td></tr>').join('') + '</tbody></table></div>' : '<div class="empty"><i class="bi bi-inbox"></i><span>Impor ini tidak mengubah baris apa pun.</span></div>'); } catch (e) { UI.toast(e.message, 'err'); }
  }));
  $$('[data-rollback]').forEach(b => b.addEventListener('click', async () => {
    const ok = await UI.confirm({ title: 'Batalkan impor v' + b.dataset.ver + '?', text: 'Baris yang ditambahkan akan dihapus dan nilai yang diubah dikembalikan ke nilai sebelumnya.', ok: 'Ya, batalkan', danger: true }); if (!ok) return;
    try { const j = await post({ act: 'rollback', id: +b.dataset.rollback }); UI.toast('Dibatalkan: ' + j.result.dihapus + ' dihapus, ' + j.result.dipulihkan + ' dipulihkan.'); setTimeout(() => location.reload(), 900); } catch (e) { UI.toast(e.message, 'err', 7000); }
  }));
})();
