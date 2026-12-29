// frontend/assets/js/booking.js
const cfgEl = document.getElementById('booking-config');
const VOUCHERS = JSON.parse(cfgEl?.dataset.vouchers || '[]');
const QRIS_IMG = cfgEl?.dataset.qrisImg || '';
const CFG_BAYAR = {
  transfer_bank: cfgEl?.dataset.transferMsg || '',
  qris: cfgEl?.dataset.qrisMsg || '',
};
const LABEL_METODE = {
  bayar_di_bengkel: 'Bayar di Bengkel',
  transfer_bank: 'Transfer Bank',
  qris: 'QRIS',
};

const form = document.getElementById('form');
const $ = (id) => document.getElementById(id);
const pilihan = (n) => form?.querySelector(`[name="${n}"]:checked`);
let selisih = 0;
let voucherAktif = null;

function fmtRp(n) {
  return 'Rp' + Math.max(0, Math.round(n)).toLocaleString('id-ID');
}

function hitungDiskon(subtotal) {
  if (!voucherAktif) return 0;
  if (typeof voucherAktif.diskon_tetap === 'number') {
    return Math.min(subtotal, Math.max(0, voucherAktif.diskon_tetap));
  }
  if (subtotal < Number(voucherAktif.minimal_transaksi || 0)) return 0;
  const nilai = Number(voucherAktif.nilai_diskon || 0);
  return voucherAktif.tipe_diskon === 'persen'
    ? Math.round(subtotal * (nilai / 100))
    : Math.min(subtotal, nilai);
}

function hitungSubtotal() {
  if (!form) {
    return { layanan: [], sparepartDipakai: [], subtotalLayanan: 0, subtotalSparepart: 0, subtotal: 0 };
  }
  const layanan = [...form.querySelectorAll('[name="layanan[]"]:checked')];
  const sparepartDipakai = [...form.querySelectorAll('input[name^="sparepart["]')]
    .map((el) => {
      const max = parseInt(el.max || '0', 10);
      let qty = parseInt(el.value || '0', 10);
      if (Number.isNaN(qty) || qty < 0) qty = 0;
      if (max > 0 && qty > max) {
        qty = max;
        el.value = String(max);
      }
      return {
        nama: el.dataset.nama || '',
        qty,
        harga: Number(el.dataset.harga || 0),
      };
    })
    .filter((x) => x.qty > 0);

  const subtotalLayanan = layanan.reduce((acc, el) => acc + Number(el.dataset.harga || 0), 0);
  const subtotalSparepart = sparepartDipakai.reduce((acc, x) => acc + (x.qty * x.harga), 0);
  return {
    layanan,
    sparepartDipakai,
    subtotalLayanan,
    subtotalSparepart,
    subtotal: subtotalLayanan + subtotalSparepart,
  };
}

function perbarui() {
  if (!form) return;
  const t = pilihan('tanggal');
  const now = new Date(Date.now() + selisih);
  form.querySelectorAll('[name="jam"]').forEach((j) => {
    j.disabled = !!t && new Date(`${t.value}T${j.value}:00+07:00`) < now;
    if (j.disabled) j.checked = false;
  });

  const {
    layanan,
    sparepartDipakai,
    subtotalLayanan,
    subtotalSparepart,
    subtotal,
  } = hitungSubtotal();
  const diskon = hitungDiskon(subtotal);
  const total = Math.max(0, subtotal - diskon);

  if ($('input-total-layanan')) $('input-total-layanan').value = String(subtotalLayanan);
  if ($('input-total-sparepart')) $('input-total-sparepart').value = String(subtotalSparepart);
  if ($('input-total-estimasi')) $('input-total-estimasi').value = String(total);

  const m = pilihan('motor');
  const j = pilihan('jam');
  const met = pilihan('metode_bayar')?.value || 'bayar_di_bengkel';

  const panel = $('panel-instruksi-bayar');
  const panelQris = $('panel-qris');
  if (met === 'bayar_di_bengkel') {
    panel?.classList.add('hidden');
    panelQris?.classList.add('hidden');
  } else {
    panel?.classList.remove('hidden');
    if ($('teks-instruksi-bayar')) $('teks-instruksi-bayar').textContent = CFG_BAYAR[met] || '';
    if (met === 'qris') {
      panelQris?.classList.remove('hidden');
      if ($('img-qris')) $('img-qris').src = QRIS_IMG;
      if ($('link-unduh-qris')) $('link-unduh-qris').href = QRIS_IMG;
      if ($('qris-nominal')) $('qris-nominal').textContent = fmtRp(total);
    } else {
      panelQris?.classList.add('hidden');
    }
  }

  if ($('qris-modal-nominal')) $('qris-modal-nominal').textContent = fmtRp(total);

  const itemRingkasan = [
    ...layanan.map((x) => x.value),
    ...sparepartDipakai.map((x) => `${x.nama} x${x.qty}`),
  ];

  if ($('r-motor')) $('r-motor').textContent = m ? m.dataset.teks : 'Belum dipilih';
  if ($('r-layanan')) $('r-layanan').textContent = itemRingkasan.length ? itemRingkasan.join(', ') : 'Belum dipilih';
  if ($('r-jadwal')) $('r-jadwal').textContent = (t && j) ? `${t.dataset.teks} · ${j.value} WIB` : 'Belum lengkap';
  if ($('r-metode')) $('r-metode').textContent = LABEL_METODE[met] || met;
  if ($('r-subtotal-layanan')) $('r-subtotal-layanan').textContent = fmtRp(subtotalLayanan);
  if ($('r-subtotal-sparepart')) $('r-subtotal-sparepart').textContent = fmtRp(subtotalSparepart);
  if ($('r-subtotal')) $('r-subtotal').textContent = fmtRp(subtotal);
  if ($('r-diskon')) $('r-diskon').textContent = '-' + fmtRp(diskon);
  if ($('r-harga')) $('r-harga').textContent = fmtRp(total);

  const ringkasHarga = $('ringkas-harga') || $('bar-harga');
  if (ringkasHarga) ringkasHarga.textContent = fmtRp(total);

  const ringkasTeks = $('ringkas-teks');
  if (ringkasTeks) {
    const infoDiskon = diskon > 0 ? `hemat ${fmtRp(diskon)}` : (LABEL_METODE[met] || 'tanpa diskon');
    const bagian = [
      m ? m.dataset.teks : 'Belum pilih motor',
      itemRingkasan.length ? `${itemRingkasan.length} item` : 'Belum pilih layanan',
      (t && j) ? `${t.dataset.teks} ${j.value}` : 'Belum pilih jadwal',
      infoDiskon,
    ];
    ringkasTeks.textContent = bagian.join(' · ');
  }

  if ($('bar-diskon-info')) {
    $('bar-diskon-info').textContent = diskon > 0 ? `hemat ${fmtRp(diskon)}` : (LABEL_METODE[met] || 'tanpa diskon');
  }
}

function kurang() {
  if (!pilihan('motor')) return ['k-motor', 'Pilih motor terlebih dahulu.'];
  const { layanan, sparepartDipakai } = hitungSubtotal();
  if (!layanan.length && !sparepartDipakai.length) return ['k-servis', 'Pilih minimal satu layanan atau sparepart.'];
  if (!pilihan('tanggal')) return ['k-hari', 'Pilih tanggal servis.'];
  if (!pilihan('jam')) return ['k-jam', 'Pilih jam servis.'];
  return null;
}

async function muatTanggal() {
  if (!form) return;
  try {
    const res = await fetch(form.dataset.api, { cache: 'no-store' });
    if (!res.ok) throw new Error(res.status);
    const data = await res.json();
    selisih = Date.parse(data.sekarang) - Date.now();
    if ($('info-waktu')) $('info-waktu').textContent = 'Jadwal realtime dari server (WIB)';
  } catch {
    if ($('info-waktu')) $('info-waktu').textContent = 'Jadwal aktif berdasarkan tanggal server (WIB)';
  }
  perbarui();
}

$('btn-zoom-qris')?.addEventListener('click', () => $('modal-qris')?.showModal());
$('tutup-qris')?.addEventListener('click', () => $('modal-qris')?.close());
$('modal-qris')?.addEventListener('click', (ev) => {
  if (ev.target === $('modal-qris')) $('modal-qris').close();
});

$('btn-cek-voucher')?.addEventListener('click', async () => {
  const kode = $('input-voucher').value.trim().toUpperCase();
  const { subtotal } = hitungSubtotal();
  const st = $('status-voucher');
  if (!kode) {
    voucherAktif = null;
    st.style.color = 'var(--text-muted)';
    st.textContent = 'Voucher dikosongkan.';
    perbarui();
    return;
  }
  if (subtotal <= 0) {
    st.style.color = 'var(--warning-text)';
    st.textContent = 'Pilih minimal satu layanan atau sparepart dulu sebelum menerapkan voucher.';
    return;
  }
  try {
    const res = await fetch(
      `../../backend/user/booking_data.php?action=cek_voucher&kode=${encodeURIComponent(kode)}&subtotal=${subtotal}`,
      { cache: 'no-store' }
    );
    const raw = await res.text();
    let data;
    try {
      data = JSON.parse(raw);
    } catch {
      throw new Error(`HTTP ${res.status}: ${raw.replace(/\s+/g, ' ').trim().slice(0, 140)}`);
    }
    if (!res.ok || !data.ok) {
      voucherAktif = null;
      st.style.color = 'var(--danger-text)';
      st.textContent = data.pesan || 'Voucher tidak dapat digunakan.';
      perbarui();
      return;
    }
    const found = VOUCHERS.find((v) => String(v.kode).toUpperCase() === kode);
    voucherAktif = found || {
      kode: data.kode,
      judul: data.pesan,
      diskon_tetap: Number(data.diskon || 0),
    };
    st.style.color = 'var(--success-text)';
    st.textContent = data.pesan;
    perbarui();
  } catch (err) {
    st.style.color = 'var(--danger-text)';
    st.textContent = `Gagal memvalidasi voucher (${err?.message || 'koneksi'}).`;
  }
});

form?.addEventListener('change', () => {
  if ($('bar-pesan')) $('bar-pesan').hidden = true;
  perbarui();
});
form?.addEventListener('input', (ev) => {
  if (ev.target.matches('input[name^="sparepart["]')) {
    if ($('bar-pesan')) $('bar-pesan').hidden = true;
    perbarui();
  }
});

function bukaRingkasan() {
  perbarui();
  const k = kurang();
  if (k) {
    const barPesan = $('bar-pesan') || $('ringkas-teks');
    if (barPesan) {
      barPesan.textContent = k[1];
      if ($('bar-pesan')) $('bar-pesan').hidden = false;
    }
    $(k[0])?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    return;
  }
  if ($('bar-pesan')) $('bar-pesan').hidden = true;
  if ($('pesan')) $('pesan').textContent = '';
  if ($('link-riwayat')) $('link-riwayat').hidden = true;
  if ($('kirim')) {
    $('kirim').hidden = false;
    $('kirim').disabled = false;
    $('kirim').textContent = 'Konfirmasi & buat tiket';
  }
  $('tiket')?.showModal();
}

$('buka')?.addEventListener('click', bukaRingkasan);
$('btn-tinjau')?.addEventListener('click', bukaRingkasan);

document.querySelectorAll('[data-tutup]').forEach((b) => b.addEventListener('click', () => $('tiket')?.close()));
$('tiket')?.addEventListener('click', (ev) => {
  if (ev.target === $('tiket')) $('tiket').close();
});

form?.addEventListener('submit', async (ev) => {
  ev.preventDefault();
  if (!$('tiket')?.open) return bukaRingkasan();
  const k = kurang();
  if (k) {
    $('pesan').style.color = 'var(--danger-text)';
    $('pesan').textContent = k[1];
    return;
  }
  const btn = $('kirim');
  btn.disabled = true;
  btn.textContent = 'Memproses...';
  $('pesan').textContent = '';
  try {
    const res = await fetch(form.action, {
      method: 'POST',
      body: new FormData(form),
    });
    const raw = await res.text();
    let data;
    try {
      data = JSON.parse(raw);
    } catch {
      throw new Error(`HTTP ${res.status}: ${raw.replace(/\s+/g, ' ').trim().slice(0, 140)}`);
    }
    if (!res.ok || !data.ok) {
      $('pesan').style.color = 'var(--danger-text)';
      $('pesan').textContent = data.pesan || 'Gagal memproses booking.';
      btn.disabled = false;
      btn.textContent = 'Konfirmasi & buat tiket';
      return;
    }
    btn.hidden = true;
    $('pesan').style.color = 'var(--success-text)';
    $('pesan').textContent = data.pesan || 'Booking berhasil dibuat.';
    $('link-riwayat').hidden = false;
  } catch (err) {
    $('pesan').style.color = 'var(--danger-text)';
    $('pesan').textContent = `Terjadi kesalahan koneksi ke server (${err?.message || 'network'}).`;
    btn.disabled = false;
    btn.textContent = 'Konfirmasi & buat tiket';
  }
});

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

  document.querySelectorAll('input[name^="sparepart["]').forEach((input) => {
    const bungkus = document.createElement('div');
    bungkus.className = 'jumlah';
    input.replaceWith(bungkus);
    const tombol = (teks, arah) => {
      const b = document.createElement('button');
      b.type = 'button';
      b.textContent = teks;
      b.disabled = input.disabled;
      b.setAttribute('aria-label', (arah > 0 ? 'Tambah ' : 'Kurangi ') + input.dataset.nama);
      b.addEventListener('click', () => {
        input.value = String(Math.max(0, Math.min(Number(input.max), Number(input.value || 0) + arah)));
        input.dispatchEvent(new Event('input', { bubbles: true }));
      });
      return b;
    };
    bungkus.append(tombol('−', -1), input, tombol('+', 1));
    input.addEventListener('input', () => bungkus.closest('.sp-item')?.classList.toggle('dipakai', Number(input.value) > 0));
  });

  document.querySelectorAll('.cari').forEach((c) => {
    c.addEventListener('input', () => {
      const q = c.value.trim().toLowerCase();
      document.querySelectorAll(c.dataset.cari + ' .daftar > *').forEach((x) => {
        x.style.display = x.textContent.toLowerCase().includes(q) ? '' : 'none';
      });
    });
    c.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter') ev.preventDefault();
    });
  });

  document.querySelectorAll('.chip-voucher').forEach((b) => b.addEventListener('click', () => {
    $('input-voucher').value = b.dataset.kode;
    $('btn-cek-voucher').click();
  }));

  const stepLinks = document.querySelectorAll('[data-langkah]');
  stepLinks.forEach((a) => {
    const use = a.querySelector('use');
    if (use) a.dataset.ikon = use.getAttribute('href').slice(3);
  });
  const tandai = () => {
    if (!form) return;
    const sub = hitungSubtotal();
    const isi = {
      'k-motor': !!pilihan('motor'),
      'k-servis': sub.layanan.length + sub.sparepartDipakai.length > 0,
      'k-hari': !!pilihan('tanggal'),
      'k-jam': !!pilihan('jam'),
      'k-bayar': !!pilihan('metode_bayar'),
    };
    stepLinks.forEach((a) => {
      const ok = isi[a.dataset.langkah];
      a.classList.toggle('selesai', ok);
      a.querySelector('use')?.setAttribute('href', ok ? '#i-cek' : '#i-' + a.dataset.ikon);
    });
    const line = $('langkah-garis');
    if (line) line.style.transform = `scaleX(${Object.values(isi).filter(Boolean).length / 5})`;
  };
  form?.addEventListener('change', tandai);
  form?.addEventListener('input', tandai);
  tandai();

  const hargaEl = $('ringkas-harga') || $('bar-harga');
  let lama = hargaEl?.textContent;
  if (hargaEl) {
    new MutationObserver(() => {
      if (hargaEl.textContent === lama) return;
      lama = hargaEl.textContent;
      hargaEl.classList.remove('denyut');
      void hargaEl.offsetWidth;
      hargaEl.classList.add('denyut');
    }).observe(hargaEl, { childList: true });
  }

  const tenang = matchMedia('(prefers-reduced-motion: reduce)').matches;
  const targets = document.querySelectorAll('.muncul');
  if ('IntersectionObserver' in window && !tenang) {
    const io = new IntersectionObserver((es) => es.forEach((x) => {
      if (!x.isIntersecting) return;
      x.target.classList.add('tampil', 'in');
      io.unobserve(x.target);
    }), { threshold: 0.05 });
    targets.forEach((el) => io.observe(el));
  } else {
    targets.forEach((el) => el.classList.add('tampil', 'in'));
  }

  perbarui();
  muatTanggal();
})();