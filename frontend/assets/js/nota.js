// frontend/assets/js/nota.js
(() => {
  const root = document.documentElement;
  const themeBtn = document.getElementById('theme-toggle');

  if (themeBtn && !themeBtn.dataset.themeBound) {
    themeBtn.dataset.themeBound = '1';
    themeBtn.addEventListener('click', () => {
      const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
      root.setAttribute('data-theme', next);
      try {
        localStorage.setItem('mekanika-theme', next);
      } catch {}
      themeBtn.setAttribute('aria-label', next === 'dark' ? 'Aktifkan mode terang' : 'Aktifkan mode gelap');
    });
  }

  document.querySelectorAll('[data-nota]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const dlg = document.getElementById(btn.dataset.nota || '');
      if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
    });
  });

  document.querySelectorAll('[data-tutup-nota]').forEach((btn) => {
    btn.addEventListener('click', () => btn.closest('dialog')?.close());
  });

  document.querySelectorAll('[data-cetak-nota]').forEach((btn) => {
    btn.addEventListener('click', () => window.print());
  });

  document.querySelectorAll('dialog').forEach((dlg) => {
    dlg.addEventListener('click', (e) => {
      if (e.target === dlg) dlg.close();
    });
  });
})();