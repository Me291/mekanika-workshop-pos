// Simulasi tampilan: belum ada data yang dikirim ke server.
const form = document.getElementById('form'), $ = id => document.getElementById(id);
const pilihan = n => form.querySelector(`[name=${n}]:checked`);
let selisih = 0; // selisih jam server dengan jam perangkat (ms)
const sekarang = () => new Date(Date.now() + selisih);

function perbarui() {
  const t = pilihan('tanggal');
  form.querySelectorAll('[name=jam]').forEach(j => {
    j.disabled = !!t && new Date(`${t.value}T${j.value}:00+07:00`) < sekarang();
    if (j.disabled) j.checked = false;
  });
  const l = [...form.querySelectorAll('[name=layanan]:checked')], j = pilihan('jam'), m = pilihan('motor');
  $('r-motor').textContent = m ? m.dataset.teks : 'Belum dipilih';
  $('r-layanan').textContent = l.length ? l.map(x => x.value).join(', ') : 'Belum dipilih';
  $('r-harga').textContent = 'Rp' + l.reduce((n, x) => n + Number(x.dataset.harga), 0).toLocaleString('id-ID');
  $('r-tanggal').textContent = t ? t.dataset.teks : 'Belum dipilih';
  $('r-jam').textContent = j ? j.value + ' WIB' : 'Belum dipilih';
  $('bar-harga').textContent = $('r-harga').textContent;
}

// Bagian pertama yang belum diisi: [id kartu, pesan]
function kurang() {
  if (!pilihan('motor')) return ['k-motor', 'Pilih motor dulu.'];
  if (!pilihan('layanan')) return ['k-servis', 'Pilih minimal satu servis.'];
  if (!pilihan('tanggal')) return ['k-hari', 'Pilih hari dulu.'];
  if (!pilihan('jam')) return ['k-jam', 'Pilih jam dulu.'];
  return null;
}

// Ambil tanggal terbaru dari API. Jika gagal, daftar dari PHP tetap dipakai.
async function muatTanggal() {
  try {
    const res = await fetch(form.dataset.api, { cache: 'no-store' });
    if (!res.ok) throw new Error(res.status);
    const data = await res.json();
    selisih = Date.parse(data.sekarang) - Date.now();

    const wadah = $('daftar-tanggal'), contoh = wadah.querySelector('label');
    const lama = pilihan('tanggal')?.value;
    const sama = [...wadah.querySelectorAll('input')].map(i => i.value + i.disabled).join() === data.tanggal.map(t => t.nilai + !!t.ket).join();
    if (!sama && contoh) {
      wadah.replaceChildren(...data.tanggal.map(t => {
        const el = contoh.cloneNode(true), input = el.querySelector('input');
        input.value = t.nilai;
        input.disabled = !!t.ket;
        input.checked = !t.ket && t.nilai === lama;
        input.dataset.teks = `${t.hari}, ${t.tgl} ${t.bulan}`;
        el.querySelector('.t-hari').textContent = t.hari;
        el.querySelector('.t-tgl').textContent = t.tgl;
        el.querySelector('.t-bulan').textContent = t.ket || t.bulan;
        return el;
      }));
    }
    $('info-waktu').textContent = 'Jadwal realtime dari server (WIB)';
  } catch {
    $('info-waktu').textContent = 'Jadwal belum bisa diperbarui otomatis';
  }
  perbarui();
}

form.addEventListener('change', () => { $('bar-pesan').hidden = true; perbarui(); });

$('buka').addEventListener('click', () => {
  perbarui();
  const k = kurang();
  if (k) {
    $('bar-pesan').textContent = k[1];
    $('bar-pesan').hidden = false;
    $(k[0]).scrollIntoView({ behavior: 'smooth', block: 'center' });
    return;
  }
  $('bar-pesan').hidden = true;
  $('cap').hidden = true;
  $('pesan').textContent = '';
  $('kirim').hidden = false;
  $('tiket').showModal();
});
document.querySelectorAll('[data-tutup]').forEach(b => b.addEventListener('click', () => $('tiket').close()));
$('tiket').addEventListener('click', ev => { if (ev.target === $('tiket')) $('tiket').close(); });

form.addEventListener('submit', ev => {
  ev.preventDefault();
  if (!$('tiket').open) return $('buka').click();
  perbarui(); // jam bisa saja sudah lewat saat pop-up terbuka
  const k = kurang();
  if (k) return $('pesan').textContent = k[1];
  $('kirim').hidden = true;
  $('cap').hidden = false;
  $('pesan').textContent = 'Contoh berhasil. Data belum disimpan.';
});

perbarui();
muatTanggal();
setInterval(muatTanggal, 60000);
document.addEventListener('visibilitychange', () => { if (!document.hidden) muatTanggal(); });