/* Pemilih foto: validasi tipe/ukuran, kompresi di perangkat (canvas), pratinjau, batas jumlah. Dipakai form lapor & petugas. */
(function () {
  'use strict';
  const OK = ['image/jpeg', 'image/png', 'image/webp'];
  const toBlob = (cv, q) => new Promise(r => cv.toBlob(r, 'image/jpeg', q));
  async function compress(f, maxDim, q) {
    let bmp; try { bmp = await createImageBitmap(f, { imageOrientation: 'from-image' }); } catch (e) { bmp = await new Promise((res, rej) => { const i = new Image(); i.onload = () => res(i); i.onerror = rej; i.src = URL.createObjectURL(f); }); }
    const w = bmp.width || bmp.naturalWidth, h = bmp.height || bmp.naturalHeight, r = Math.min(1, maxDim / Math.max(w, h));
    const cv = document.createElement('canvas'); cv.width = Math.round(w * r); cv.height = Math.round(h * r); const x = cv.getContext('2d'); x.fillStyle = '#fff'; x.fillRect(0, 0, cv.width, cv.height); x.drawImage(bmp, 0, 0, cv.width, cv.height);
    return new File([await toBlob(cv, q)], (f.name.replace(/\.[^.]+$/, '') || 'foto') + '.jpg', { type: 'image/jpeg' });
  }
  window.Photos = {
    init({ input, box, dz, max = 3, onChange }) {
      let files = [];
      const sync = () => {
        const dt = new DataTransfer(); files.forEach(f => dt.items.add(f)); input.files = dt.files; box.innerHTML = '';
        files.forEach((f, i) => {
          const d = document.createElement('div'); d.className = 'preview';
          d.innerHTML = '<img alt="Pratinjau foto ' + (i + 1) + '" src="' + URL.createObjectURL(f) + '"><button type="button" aria-label="Hapus foto ' + (i + 1) + '">&times;</button><small>' + Math.round(f.size / 1024) + ' KB</small>';
          d.querySelector('button').addEventListener('click', () => { files.splice(i, 1); sync(); });
          box.appendChild(d);
        });
        dz.style.display = files.length >= max ? 'none' : '';
        onChange && onChange(files);
      };
      const add = async list => {
        for (const f of list) {
          if (files.length >= max) { UI.toast('Maksimal ' + max + ' foto.', 'warn'); break; }
          if (!OK.includes(f.type)) { UI.toast('“' + f.name + '” bukan JPG/PNG/WebP.', 'err'); continue; }
          if (f.size > 20 * 1048576) { UI.toast('“' + f.name + '” terlalu besar (maks 20 MB).', 'err'); continue; }
          try { files.push(await compress(f, 1600, .82)); } catch (e) { UI.toast('Foto “' + f.name + '” tidak dapat dibaca.', 'err'); }
        }
        let tot = files.reduce((s, f) => s + f.size, 0), q = .7;
        while (tot > 3.8 * 1048576 && q > .35) { files = await Promise.all(files.map(f => compress(f, 1400, q))); tot = files.reduce((s, f) => s + f.size, 0); q -= .12; }
        sync();
      };
      input.addEventListener('change', () => { const l = [...input.files]; input.value = ''; add(l); });
      ['dragenter', 'dragover'].forEach(e => dz.addEventListener(e, ev => { e.preventDefault(); dz.classList.add('over'); }));
      ['dragleave', 'drop'].forEach(e => dz.addEventListener(e, ev => { e.preventDefault(); dz.classList.remove('over'); }));
      dz.addEventListener('drop', ev => add([...ev.dataTransfer.files]));
      return { files: () => files };
    }
  };
})();
