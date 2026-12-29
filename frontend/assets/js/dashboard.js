// frontend/assets/js/dashboard.js
const csrfToken = document.body?.dataset.csrf || '';
const toast = document.getElementById('androidToast');

function tutupToast() {
  toast?.classList.remove('tampil');
  toast?.classList.add('hide');
}
window.tutupToast = tutupToast;

if (toast) {
  requestAnimationFrame(() => toast.classList.add('tampil'));
  setTimeout(tutupToast, 4000);
}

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

  const tenang = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const reveals = document.querySelectorAll('.reveal');
  if ('IntersectionObserver' in window && !tenang) {
    const io = new IntersectionObserver((es) => es.forEach((e) => {
      if (!e.isIntersecting) return;
      e.target.classList.add('tampil', 'in');
      io.unobserve(e.target);
    }), { threshold: 0.06 });
    reveals.forEach((el) => io.observe(el));
  } else {
    reveals.forEach((el) => el.classList.add('tampil', 'in'));
  }

  // Count-up KPI metrics
  if (!tenang) {
    document.querySelectorAll('[data-hitung]').forEach((el) => {
      const target = Number(el.dataset.hitung);
      const awalan = el.dataset.awalan || '';
      let mulai;
      requestAnimationFrame(function langkah(t) {
        mulai ??= t;
        const p = Math.min(1, (t - mulai) / 900);
        el.textContent = awalan + Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('id-ID');
        if (p < 1) requestAnimationFrame(langkah);
      });
    });
  }

  // Scroll progress, active nav indicator & parallax ala index.php
  const bar = document.getElementById('progres');
  const tautan = document.querySelectorAll('.nav-link[href^="#"], .bottom-link[href^="#"]');
  const parallaxLayers = [...document.querySelectorAll('[data-parallax]')];
  let scrollTicking = false;
  const onScroll = () => {
    const y = scrollY || pageYOffset || 0;
    const max = document.documentElement.scrollHeight - innerHeight;
    if (bar) bar.style.transform = `scaleX(${max > 0 ? Math.min(1, Math.max(0, y / max)) : 0})`;
    if (!tenang && parallaxLayers.length) {
      parallaxLayers.forEach((el) => {
        const speed = parseFloat(el.getAttribute('data-parallax') || '0.12');
        const offset = Math.max(-48, Math.min(48, y * speed));
        el.style.setProperty('--py', `${offset.toFixed(1)}px`);
      });
    }
    let kini = 'beranda';
    ['antrean', 'aktif', 'motor', 'layanan', 'estimasi', 'riwayat', 'ulasan', 'jam'].forEach((id) => {
      const rect = document.getElementById(id)?.getBoundingClientRect();
      if (rect && rect.top < innerHeight * 0.4) kini = id;
    });
    tautan.forEach((a) => a.classList.toggle('aktif', a.hash === '#' + kini));
    scrollTicking = false;
  };
  addEventListener('scroll', () => {
    if (!scrollTicking) {
      requestAnimationFrame(onScroll);
      scrollTicking = true;
    }
  }, { passive: true });
  onScroll();

  // Motor search filter
  document.getElementById('filter-motor')?.addEventListener('input', (ev) => {
    const q = ev.target.value.trim().toLowerCase();
    document.querySelectorAll('.motor-card').forEach((card) => {
      card.style.display = (card.dataset.motor || '').includes(q) ? '' : 'none';
    });
  });

  // Invoice modals
  document.querySelectorAll('[data-nota]').forEach((btn) => {
    btn.addEventListener('click', () => document.getElementById(btn.dataset.nota)?.showModal());
  });
  document.querySelectorAll('dialog').forEach((dlg) => {
    dlg.addEventListener('click', (ev) => {
      if (ev.target === dlg) dlg.close();
    });
  });

  // Notification cost approval actions (BE user terpisah)
  document.querySelectorAll('[data-jawab]').forEach((btn) => {
    btn.addEventListener('click', async () => {
      const wadah = btn.closest('.konfirmasi');
      const fd = new FormData();
      fd.append('csrf', csrfToken);
      fd.append('notif_id', btn.dataset.notifId);
      fd.append('jawab', btn.dataset.jawab);
      try {
        const res = await fetch('../../backend/user/notifikasi.php', {
          method: 'POST',
          body: fd,
        });
        const data = await res.json();
        if (wadah) wadah.textContent = data.pesan || ('Biaya telah ' + btn.dataset.jawab + '.');
      } catch {
        if (wadah) wadah.textContent = 'Gagal mengirim konfirmasi. Coba lagi.';
      }
    });
  });

  // Hero tabs
  const heroTabs = document.querySelectorAll('[data-ph]');
  const tabIndicator = document.querySelector('.ph-tab-indicator');
  heroTabs.forEach((b, idx) => b.addEventListener('click', () => {
    heroTabs.forEach((x) => {
      const active = x === b;
      x.setAttribute('aria-pressed', String(active));
      x.classList.toggle('text-ink', active);
      x.classList.toggle('text-muted', !active);
    });
    if (tabIndicator) tabIndicator.style.transform = `translateX(${idx * 100}%)`;
    document.querySelectorAll('.ph-isi').forEach((p) => {
      p.hidden = p.id !== 'ph-' + b.dataset.ph;
    });
  }));

  // Gejala diagnostic helper
  const gejala = [
    ['Aki dan sambungan kabelnya', 'Busi', 'Aliran bahan bakar'],
    ['Ketebalan kampas rem', 'Permukaan cakram atau tromol', 'Kotoran pada kaliper'],
    ['Filter udara', 'CVT atau rantai', 'Busi dan oli mesin'],
    ['Tekanan dan keausan ban', 'Keseimbangan velg', 'Dudukan mesin'],
    ['Volume dan kondisi oli', 'Sistem pendingin', 'Kipas atau sirip pendingin'],
  ];
  const tombolGejala = document.querySelectorAll('[data-gejala]');
  tombolGejala.forEach((b) => b.addEventListener('click', () => {
    tombolGejala.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    document.getElementById('hasil-gejala')?.replaceChildren(...gejala[b.dataset.gejala].map((t) => {
      const li = document.createElement('li');
      li.className = 'flex items-center gap-2.5 rounded-sm border border-line bg-subtle px-4 py-2.5 text-sm text-ink';
      const dot = document.createElement('span');
      dot.className = 'h-1.5 w-1.5 rounded-full bg-primary';
      li.append(dot, document.createTextNode(t));
      return li;
    }));
  }));

  // Oil interval estimator
  const km = document.getElementById('km-oli');
  if (km) {
    const hitungOli = () => {
      const batas = +km.dataset.batas;
      const v = +km.value;
      const sisa = batas - v;
      const rasio = Math.max(0, sisa / batas);
      document.getElementById('km-nilai').textContent = v.toLocaleString('id-ID') + ' km';
      document.getElementById('km-sisa').textContent = sisa > 0 ? 'Sisa ' + sisa.toLocaleString('id-ID') + ' km' : 'Waktunya ganti oli';
      const d = document.getElementById('drum-isi');
      if (d) {
        d.style.transform = `scaleY(${Math.max(0.05, Math.min(1, rasio))})`;
        d.style.backgroundColor = `var(--${rasio > 0.35 ? 'success' : rasio > 0.1 ? 'warning' : 'danger'})`;
      }
    };
    km.addEventListener('input', hitungOli);
    hitungOli();
  }

  // Service cost calculator
  const kotak = [...document.querySelectorAll('.calc')];
  const rp = (n) => 'Rp' + n.toLocaleString('id-ID');
  const hitungBiaya = () => {
    const dipilih = kotak.filter((c) => c.checked);
    const baris = dipilih.map((c) => {
      const li = document.createElement('li');
      li.className = 'flex items-center justify-between gap-3 py-2';
      const a = document.createElement('span');
      a.className = 'text-ink-secondary';
      a.textContent = c.dataset.nama;
      const b = document.createElement('strong');
      b.className = 'font-mono text-ink';
      b.textContent = rp(+c.dataset.harga);
      li.append(a, b);
      return li;
    });
    if (!baris.length) {
      const li = document.createElement('li');
      li.className = 'py-2 text-muted';
      li.textContent = 'Belum ada layanan dipilih.';
      baris.push(li);
    }
    document.getElementById('struk-isi')?.replaceChildren(...baris);
    document.getElementById('calc-total').textContent = rp(dipilih.reduce((t, c) => t + +c.dataset.harga, 0));
    document.getElementById('calc-durasi').textContent = 'Estimasi waktu: ' + dipilih.reduce((t, c) => t + +c.dataset.durasi, 0) + ' menit';
    document.querySelectorAll('.tambah').forEach((b) => {
      const on = !!kotak[b.dataset.i]?.checked;
      b.setAttribute('aria-pressed', String(on));
      b.querySelector('span').textContent = on ? 'Dipilih' : 'Hitung';
      b.closest('.layanan')?.classList.toggle('border-primary', on);
    });
  };
  kotak.forEach((c) => c.addEventListener('change', hitungBiaya));
  document.querySelectorAll('.tambah').forEach((b) => b.addEventListener('click', () => {
    if (!kotak[b.dataset.i]) return;
    kotak[b.dataset.i].checked = !kotak[b.dataset.i].checked;
    hitungBiaya();
  }));
  hitungBiaya();

  // Service search & sort
  const cari = document.getElementById('cari-layanan');
  const kartu = [...document.querySelectorAll('.layanan')];
  cari?.addEventListener('input', () => {
    const q = cari.value.trim().toLowerCase();
    let ada = 0;
    kartu.forEach((k) => {
      const ok = (k.dataset.cari || '').includes(q);
      k.style.display = ok ? '' : 'none';
      if (ok) {
        ada++;
        k.classList.add('tampil', 'in');
      }
    });
    const kosong = document.getElementById('layanan-kosong');
    if (kosong) kosong.hidden = ada > 0;
  });
  let arah = 1;
  document.getElementById('urut-harga')?.addEventListener('click', () => {
    [...kartu].sort((a, b) => (a.dataset.harga - b.dataset.harga) * arah).forEach((k) => {
      k.parentNode.append(k);
      k.classList.add('tampil', 'in');
    });
    arah *= -1;
  });

  // Review strip scroll buttons
  const rel = document.getElementById('geser-ulasan');
  document.querySelectorAll('.geser-ul').forEach((b) => b.addEventListener('click', () => {
    rel?.scrollBy({ left: b.dataset.arah * rel.clientWidth * 0.8, behavior: 'smooth' });
  }));

  // Review submission via AJAX
  const formUlasan = document.getElementById('form-ulasan');
  formUlasan?.addEventListener('submit', async (ev) => {
    ev.preventDefault();
    const st = document.getElementById('ul-status');
    st.textContent = 'Mengirim ulasan...';
    try {
      const res = await fetch('../../index.php', {
        method: 'POST',
        headers: { 'X-Requested-With': 'XMLHttpRequest' },
        body: new FormData(formUlasan),
      });
      const d = await res.json();
      st.textContent = d.message;
      if (d.ok) formUlasan.reset();
    } catch {
      st.textContent = 'Koneksi bermasalah saat mengirim ulasan.';
    }
  });

  // Live queue polling
  const antreIds = ['menunggu', 'dikerjakan', 'estimasi'];
  let firstLoad = true;
  const segarkan = async () => {
    if (firstLoad) {
      antreIds.forEach((k) => document.getElementById('antre-' + k)?.classList.add('skeleton-active'));
    }
    try {
      const res = await fetch('../../api/antrean.php', { cache: 'no-store' });
      if (!res.ok) return;
      const a = (await res.json())?.antrean;
      if (!a) return;
      const m = Number(a.menunggu ?? 0);
      document.getElementById('antre-menunggu').textContent = m;
      document.getElementById('antre-dikerjakan').textContent = Number(a.dikerjakan ?? 0);
      document.getElementById('antre-estimasi').textContent = Number(a.estimasi ?? m * 20) + ' mnt';
      antreIds.forEach((k) => {
        const txt = document.getElementById('antre-' + k)?.textContent || '';
        const mirror = document.querySelector(`[data-antre="${k}"]`);
        if (mirror) mirror.textContent = txt;
      });
    } catch {} finally {
      antreIds.forEach((k) => document.getElementById('antre-' + k)?.classList.remove('skeleton-active'));
      firstLoad = false;
    }
  };
  segarkan();
  setInterval(segarkan, 30000);

  // Parts tabs
  const bag = document.querySelectorAll('[data-bag]');
  bag.forEach((b) => b.addEventListener('click', () => {
    bag.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    document.querySelectorAll('.isi-tab').forEach((p) => {
      p.hidden = p.id !== 'bag-' + b.dataset.bag;
    });
  }));

  // Distance maintenance tabs
  const jadwalKm = [
    ['Ganti oli mesin', 'Cek tekanan dan kondisi ban', 'Cek rem dan lampu'],
    ['Ganti oli gardan (motor matik)', 'Bersihkan dan periksa CVT', 'Periksa atau ganti busi', 'Bersihkan throttle body bila perlu'],
    ['Periksa atau ganti filter udara', 'Periksa kampas rem', 'Periksa aki dan pengisian', 'Periksa cairan pendingin (bila ada)'],
    ['Periksa atau ganti V-belt dan roller (matik)', 'Periksa rantai dan gir (manual)', 'Periksa suspensi dan bearing roda'],
  ];
  const jarak = document.querySelectorAll('[data-jarak]');
  jarak.forEach((b) => b.addEventListener('click', () => {
    jarak.forEach((x) => x.setAttribute('aria-pressed', String(x === b)));
    document.getElementById('km-daftar')?.replaceChildren(...jadwalKm[b.dataset.jarak].map((t) => {
      const li = document.createElement('li');
      li.className = 'fluent-card border-l-4 p-4 text-sm font-medium text-ink';
      li.style.borderLeftColor = 'var(--primary)';
      li.textContent = t;
      return li;
    }));
  }));

  // Pre-trip checklist
  const cek = [...document.querySelectorAll('.siap-cek')];
  const perbarui = () => {
    const n = cek.filter((c) => c.checked).length;
    const p = cek.length ? n / cek.length : 0;
    const fill = document.querySelector('#siap-batang > div');
    if (fill) fill.style.transform = `scaleX(${p})`;
    document.getElementById('siap-batang')?.setAttribute('aria-valuenow', String(Math.round(p * 100)));
    document.getElementById('siap-teks').textContent = n === cek.length ? 'Siap berangkat. Hati-hati di jalan.' : `${n} dari ${cek.length} sudah diperiksa`;
  };
  cek.forEach((c) => c.addEventListener('change', perbarui));
  document.getElementById('siap-ulang')?.addEventListener('click', () => {
    cek.forEach((c) => (c.checked = false));
    perbarui();
  });
  perbarui();

  // Myth or fact toggle cards
  document.querySelectorAll('.mitos').forEach((k) => k.addEventListener('click', () => {
    k.setAttribute('aria-pressed', String(k.getAttribute('aria-pressed') !== 'true'));
  }));

  // Service flow auto highlight
  const tahap = [...document.querySelectorAll('.jalur li')];
  let ke = 0;
  let jeda = false;
  const pilih = (i) => {
    ke = i;
    tahap.forEach((t, n) => t.classList.toggle('aktif', n === i));
  };
  tahap.forEach((t, i) => ['click', 'pointerenter', 'focus'].forEach((ev) => t.addEventListener(ev, () => {
    jeda = true;
    pilih(i);
  })));
  document.querySelector('.jalur')?.addEventListener('pointerleave', () => (jeda = false));
  if (tahap.length) {
    pilih(0);
    if (!tenang) {
      setInterval(() => {
        if (!jeda) pilih((ke + 1) % tahap.length);
      }, 2500);
    }
  }

  // Quick status check form
  const form = document.querySelector('#antrean form');
  if (!form) return;

  const tombol = form.querySelector('button[type="submit"]');
  const label = tombol.querySelector('span');
  const hasil = document.createElement('div');
  hasil.className = 'mt-4';
  hasil.setAttribute('role', 'status');
  form.after(hasil);

  const galat = (teks) => '<p class="text-sm font-medium" style="color: var(--danger-text);">' + teks + '</p>';

  form.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (tombol.disabled) return;

    tombol.disabled = true;
    label.textContent = 'Mencari…';
    hasil.innerHTML =
      '<div class="fluent-card space-y-3 p-5">' +
      '<div class="skeleton-active h-4 w-1/2"></div>' +
      '<div class="skeleton-active h-4 w-full"></div>' +
      '<div class="skeleton-active h-4 w-2/3"></div>' +
      '</div>';

    try {
      const q = encodeURIComponent(form.elements.q.value.trim());
      const [res] = await Promise.all([
        fetch('../../index.php?q=' + q, { cache: 'no-store' }),
        new Promise((selesai) => setTimeout(selesai, 400)),
      ]);
      if (!res.ok) throw new Error('HTTP ' + res.status);

      const doc = new DOMParser().parseFromString(await res.text(), 'text/html');
      const pesan = doc.querySelector('#cek-status [role="alert"]');
      const data = doc.querySelector('#cek-status div[role="status"]');
      if (!data) throw new Error('Respons tidak sesuai');

      hasil.innerHTML = pesan ? galat(pesan.innerHTML) : data.innerHTML;
    } catch {
      hasil.innerHTML = galat('Gagal memeriksa status. Coba lagi.');
    } finally {
      tombol.disabled = false;
      label.textContent = 'Cek';
    }
  });
})();