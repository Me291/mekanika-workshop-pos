// frontend/assets/js/riwayat.js
(() => {
  document.querySelectorAll('[data-nota]').forEach((btn) => {
    btn.addEventListener('click', () => {
      const dlg = document.getElementById(btn.dataset.nota || '');
      if (dlg && typeof dlg.showModal === 'function') dlg.showModal();
    });
  });

  document.querySelectorAll('[data-tutup-nota]').forEach((btn) => {
    btn.addEventListener('click', () => btn.closest('dialog')?.close());
  });

  document.querySelectorAll('.btn-cetak-nota').forEach((btn) => {
    btn.addEventListener('click', () => {
      window.print();
    });
  });

  document.querySelectorAll('dialog').forEach((dlg) => {
    dlg.addEventListener('click', (e) => {
      if (e.target === dlg) dlg.close();
    });
  });
})();