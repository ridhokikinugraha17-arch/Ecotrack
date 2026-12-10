/* Auth: tampil/sembunyi sandi, indikator kekuatan sandi, cegah kirim ganda. */
(function () {
  'use strict';
  document.querySelectorAll('[data-toggle-pw]').forEach(b => b.addEventListener('click', () => {
    const i = document.getElementById(b.dataset.togglePw), show = i.type === 'password'; i.type = show ? 'text' : 'password';
    b.firstElementChild.className = 'bi ' + (show ? 'bi-eye-slash' : 'bi-eye'); b.setAttribute('aria-label', show ? 'Sembunyikan sandi' : 'Tampilkan sandi');
  }));
  document.querySelectorAll('[data-pw-meter]').forEach(m => {
    const i = document.getElementById(m.dataset.pwMeter);
    i.addEventListener('input', () => { const v = i.value; let s = 0; if (v.length >= 8) s++; if (v.length >= 12) s++; if (/[A-Za-z]/.test(v) && /\d/.test(v)) s++; if (/[^A-Za-z0-9]/.test(v)) s++; if (/[A-Z]/.test(v) && /[a-z]/.test(v)) s++; m.style.width = Math.min(100, s * 20) + '%'; m.style.background = s < 2 ? '#EF4444' : s < 4 ? '#F59E0B' : '#10B981'; });
  });
  document.querySelectorAll('form').forEach(f => f.addEventListener('submit', () => { const b = f.querySelector('button[type=submit]'); if (b && f.checkValidity()) setTimeout(() => { b.disabled = true; b.innerHTML = '<span class="spinner"></span> Memproses…'; }, 0); }));
})();
