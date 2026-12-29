// frontend/assets/js/profil.js
(() => {
  const root = document.documentElement;
  const themeBtn = document.getElementById('theme-toggle');
  themeBtn?.addEventListener('click', () => {
    const next = root.getAttribute('data-theme') === 'dark' ? 'light' : 'dark';
    root.setAttribute('data-theme', next);
    try {
      localStorage.setItem('mekanika-theme', next);
    } catch {}
    themeBtn.setAttribute('aria-label', next === 'dark' ? 'Aktifkan mode terang' : 'Aktifkan mode gelap');
  });

  const diam = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const muncul = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && !diam) {
    const io = new IntersectionObserver(
      (es) => es.forEach((x) => {
        if (!x.isIntersecting) return;
        x.target.classList.add('tampil');
        io.unobserve(x.target);
      }),
      { threshold: 0.05 }
    );
    muncul.forEach((el) => io.observe(el));
  } else {
    muncul.forEach((el) => el.classList.add('tampil'));
  }
  addEventListener('beforeprint', () => muncul.forEach((el) => el.classList.add('tampil')));

  if (!diam) {
    document.querySelectorAll('[data-hitung]').forEach((el) => {
      const target = Number(el.dataset.hitung);
      const rp = el.hasAttribute('data-rp');
      let mulai;
      requestAnimationFrame(function langkah(t) {
        mulai ??= t;
        const p = Math.min((t - mulai) / 900, 1);
        const n = Math.round(target * (1 - Math.pow(1 - p, 3)));
        el.textContent = rp ? 'Rp' + n.toLocaleString('id-ID') : String(n);
        if (p < 1) requestAnimationFrame(langkah);
      });
    });
  }

  const garis = document.getElementById('progres');
  addEventListener(
    'scroll',
    () => {
      const maks = document.documentElement.scrollHeight - innerHeight;
      if (garis) garis.style.transform = `scaleX(${maks > 0 ? Math.min(1, Math.max(0, scrollY / maks)) : 0})`;
    },
    { passive: true }
  );

  const notifToast = document.getElementById('notifToast');
  function tutupToast() {
    notifToast?.classList.remove('tampil');
  }
  document.getElementById('tutup-notif-toast')?.addEventListener('click', tutupToast);
  if (notifToast) {
    requestAnimationFrame(() => notifToast.classList.add('tampil'));
    setTimeout(tutupToast, 4200);
  }

  function tampilToast(teks, error = false) {
    const el = document.createElement('div');
    el.className = 'toast' + (error ? ' error' : '');
    el.setAttribute('role', 'status');
    el.textContent = teks;
    document.body.appendChild(el);
    requestAnimationFrame(() => el.classList.add('tampil'));
    setTimeout(() => {
      el.classList.remove('tampil');
      setTimeout(() => el.remove(), 300);
    }, 2600);
  }

  document.querySelectorAll('[data-buka]').forEach((btn) => {
    btn.addEventListener('click', () => document.getElementById(btn.dataset.buka)?.showModal());
  });
  document.querySelectorAll('[data-tutup]').forEach((btn) => {
    btn.addEventListener('click', () => btn.closest('dialog')?.close());
  });
  document.querySelectorAll('dialog').forEach((dlg) => {
    dlg.addEventListener('mousedown', (ev) => {
      if (ev.target !== dlg) return;
      const r = dlg.getBoundingClientRect();
      if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) dlg.close();
    });
  });

  const modalEdit = document.getElementById('modal-edit-motor');
  document.querySelectorAll('[data-edit-motor]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById('edit-motor-id').value = btn.dataset.id || '';
      document.getElementById('edit-merk').value = btn.dataset.merk || '';
      document.getElementById('edit-tipe').value = btn.dataset.tipe || '';
      document.getElementById('edit-plat').value = btn.dataset.plat || '';
      document.getElementById('edit-km').value = btn.dataset.km || '0';
      document.getElementById('edit-servis').value = btn.dataset.servis || '';
      modalEdit?.showModal();
    });
  });

  const modalHapus = document.getElementById('modal-hapus-motor');
  document.querySelectorAll('[data-hapus-motor]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.getElementById('hapus-motor-id').value = btn.dataset.id || '';
      document.getElementById('hapus-motor-nama').textContent = btn.dataset.nama || 'motor ini';
      modalHapus?.showModal();
    });
  });

  document.getElementById('cari-motor')?.addEventListener('input', (ev) => {
    const q = ev.target.value.trim().toLowerCase();
    document.querySelectorAll('[data-cari-motor]').forEach((li) => {
      li.style.display = (li.dataset.cariMotor || '').includes(q) ? '' : 'none';
    });
  });

  const navLinks = document.querySelectorAll('.subnav a');
  if ('IntersectionObserver' in window) {
    const observer = new IntersectionObserver(
      (entries) => {
        entries.forEach((entry) => {
          if (entry.isIntersecting) {
            navLinks.forEach((a) => a.classList.toggle('aktif', a.hash === '#' + entry.target.id));
          }
        });
      },
      { rootMargin: '-30% 0px -60% 0px' }
    );
    document.querySelectorAll('main section[id]').forEach((sec) => observer.observe(sec));
  }

  document.querySelectorAll('[data-filter]').forEach((btn) => {
    btn.addEventListener('click', () => {
      document.querySelectorAll('[data-filter]').forEach((x) => x.setAttribute('aria-pressed', x === btn ? 'true' : 'false'));
      let jumlah = 0;
      document.querySelectorAll('.history-item').forEach((li) => {
        const cocok = btn.dataset.filter === 'semua' || li.dataset.motor === btn.dataset.filter;
        li.hidden = !cocok;
        if (cocok) jumlah++;
      });
      const kosong = document.getElementById('riwayatKosong');
      if (kosong) kosong.hidden = jumlah > 0;
    });
  });

  const cekLayanan = document.querySelectorAll('.layanan-check');
  const totalEl = document.getElementById('totalEstimasi');
  const bookingBtn = document.getElementById('btnLanjutBooking');
  cekLayanan.forEach((input) =>
    input.addEventListener('change', () => {
      const terpilih = [...cekLayanan].filter((x) => x.checked);
      const total = terpilih.reduce((acc, x) => acc + Number(x.value), 0);
      if (totalEl) totalEl.textContent = 'Rp' + total.toLocaleString('id-ID');
      if (bookingBtn) {
        bookingBtn.href =
          terpilih.length > 0
            ? 'booking.php?layanan=' + encodeURIComponent(terpilih.map((x) => x.dataset.nama).join(', '))
            : 'booking.php';
      }
    })
  );

  document.querySelectorAll('[data-salin]').forEach((btn) =>
    btn.addEventListener('click', async () => {
      const kode = btn.dataset.salin || '';
      try {
        await navigator.clipboard.writeText(kode);
        tampilToast('Kode ' + kode + ' berhasil disalin.');
      } catch {
        tampilToast('Salin manual kode: ' + kode, true);
      }
    })
  );
})();