<?php
// frontend/daftar.php: tampilan daftar pelanggan. Proses data ada di ../backend/proses_daftar.php.
session_start();
if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Pesan hanya diambil dari daftar tetap, bukan teks dari URL
$pesan = [
  'gagal'   => 'Data yang dimasukkan tidak cocok.',
  'ada'     => 'Nomor WhatsApp ini sudah terdaftar.',
  'lengkap' => 'Mohon lengkapi semua data wajib.',
];
$kode  = $_GET['error'] ?? '';
$error = is_string($kode) ? ($pesan[$kode] ?? '') : '';

// Ambil notifikasi pop-up gaya Android dari session lalu hapus (flash message)
$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Daftar: Mekanika</title>
  <meta name="description" content="Buat akun pelanggan Mekanika.">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: Object.fromEntries(['canvas', 'surface', 'ink', 'ink-soft', 'muted', 'line', 'accent', 'accent-hover'].map(n => [n, `var(--${n})`])),
          fontFamily: {
            display: ['var(--font-display)'],
            sans: ['var(--font-body)']
          },
        }
      }
    };
  </script>
  <style>
    :root {
      --canvas: #F5F4F0;
      --surface: #FFFFFF;
      --ink: #18181B;
      --ink-soft: #27272A;
      --muted: #52525B;
      --line: #E4E4E0;
      --accent: #C2410C;
      --accent-hover: #9A3412;
      --font-display: 'Space Grotesk', system-ui, sans-serif;
      --font-body: 'Inter', system-ui, sans-serif;
    }

    html,
    body {
      overflow-x: clip;
    }

    :focus-visible {
      outline: 2px solid var(--accent);
      outline-offset: 2px;
    }

    .naik {
      animation: naik .7s cubic-bezier(.2, .8, .2, 1) both;
      animation-delay: var(--d, 0ms);
    }

    @keyframes naik {
      from {
        opacity: 0;
        translate: 0 20px;
      }
    }

    .layer {
      translate: var(--px, 0px) var(--py, 0px);
      transition: translate .3s ease-out;
    }

    .putar {
      animation: putar .9s linear infinite;
    }

    @keyframes putar {
      to {
        rotate: 360deg;
      }
    }

    .motor {
      animation: getar .45s ease-in-out infinite alternate;
    }

    @keyframes getar {
      to {
        translate: 0 -2px;
      }
    }

    .jalan {
      animation: jalan .5s linear infinite;
    }

    @keyframes jalan {
      to {
        stroke-dashoffset: 40;
      }
    }

    .kota {
      animation: kota 14s linear infinite;
    }

    @keyframes kota {
      to {
        translate: -320px 0;
      }
    }

    .angin {
      animation: angin .8s ease-in infinite;
    }

    @keyframes angin {
      from {
        translate: 24px 0;
        opacity: 1;
      }

      to {
        translate: -20px 0;
        opacity: 0;
      }
    }

    .pil {
      animation: pil .45s cubic-bezier(.3, 1.3, .5, 1);
    }

    @keyframes pil {
      from {
        translate: var(--dari) 0;
      }
    }

    .goyang {
      animation: goyang .4s 2;
    }

    @keyframes goyang {
      25% {
        translate: -6px 0;
      }

      75% {
        translate: 6px 0;
      }
    }

    .masuk-kanan {
      animation: naik .4s ease both;
    }

    /* Tiket servis: garis tegas, bayangan solid, sobekan */
    .tiket {
      border: 2px solid var(--ink);
      border-radius: 16px;
      background: var(--surface);
      box-shadow: 8px 8px 0 var(--accent);
    }

    .kepala {
      background: var(--ink);
      color: #fff;
      border-radius: 13px 13px 0 0;
    }

    .sobek {
      position: relative;
      border-top: 2px dashed var(--ink);
    }

    .sobek::before,
    .sobek::after {
      content: '';
      position: absolute;
      top: -11px;
      width: 20px;
      height: 20px;
      border-radius: 50%;
      background: var(--canvas);
      border: 2px solid var(--ink);
    }

    .sobek::before {
      left: -13px;
      clip-path: inset(0 0 0 50%);
    }

    .sobek::after {
      right: -13px;
      clip-path: inset(0 50% 0 0);
    }

    .kolom {
      position: relative;
      border: 1.5px solid var(--line);
      border-radius: 10px;
      transition: border-color .2s, box-shadow .2s, translate .2s;
    }

    .kolom:hover {
      border-color: var(--muted);
    }

    .kolom:focus-within {
      border-color: var(--ink);
      box-shadow: 3px 3px 0 var(--ink);
      translate: -2px -2px;
    }

    .kolom:has(input:user-valid) {
      border-color: var(--ink);
    }

    .kolom:has(input:user-invalid) {
      border-color: var(--accent);
    }

    .kolom input {
      width: 100%;
      padding: 20px 0 6px;
      background: transparent;
      outline: none;
    }

    .kolom input:disabled {
      cursor: not-allowed;
      opacity: .5;
    }

    .kolom label {
      position: absolute;
      left: 0;
      top: 14px;
      color: var(--muted);
      pointer-events: none;
      transition: top .2s, font-size .2s, color .2s;
    }

    .kolom input:focus+label,
    .kolom input:not(:placeholder-shown)+label {
      top: 4px;
      font-size: 10px;
      color: var(--accent);
      font-weight: 600;
    }

    /* Pop-up Toast / Snackbar Gaya Android (Material 3) */
    .android-toast {
      position: fixed;
      top: 16px;
      left: 50%;
      transform: translateX(-50%) translateY(-140%);
      z-index: 9999;
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 280px;
      max-width: calc(100vw - 32px);
      padding: 12px 16px;
      border-radius: 28px;
      background: #1C1B1F;
      color: #F4EFF4;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.28);
      font-size: 13px;
      font-weight: 500;
      opacity: 0;
      transition: transform .35s cubic-bezier(.2, .9, .3, 1.15), opacity .25s ease;
    }

    .android-toast.tampil {
      transform: translateX(-50%) translateY(0);
      opacity: 1;
    }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important;
      }

      .layer {
        translate: none;
      }
    }
  </style>
</head>

<body class="bg-canvas font-sans text-[13px] text-ink antialiased">

  <?php if ($notif): ?>
    <div id="androidToast" role="status" class="android-toast">
      <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-emerald-500 text-white">
        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
          <path d="m5 12 4 4L19 6" />
        </svg>
      </span>
      <span class="flex-1"><?= htmlspecialchars($notif['pesan'], ENT_QUOTES, 'UTF-8') ?></span>
      <button type="button" onclick="tutupToast()" class="text-[11px] font-semibold text-orange-400 hover:text-orange-300">OK</button>
    </div>
  <?php endif; ?>

  <svg aria-hidden="true" class="hidden">
    <symbol id="gear" viewBox="0 0 100 100">
      <g fill="none" stroke="currentColor">
        <circle cx="50" cy="50" r="38" stroke-width="9" stroke-dasharray="7 7.92" />
        <circle cx="50" cy="50" r="32" stroke-width="3" />
        <circle cx="50" cy="50" r="10" stroke-width="3" />
        <path d="M50 18v22M50 60v22M18 50h22M60 50h22" stroke-width="3" />
      </g>
    </symbol>
  </svg>
  <div class="grid min-h-screen grid-cols-1 grid-rows-[auto_1fr] lg:grid-cols-2 lg:grid-rows-1">

    <aside class="lg:order-2 relative isolate flex flex-col justify-between gap-8 overflow-hidden bg-ink px-6 py-6 text-white lg:px-12">
      <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
        <div class="layer absolute -bottom-20 -right-20" data-depth="18"><svg aria-hidden="true" class="h-80 w-80 animate-[spin_40s_linear_infinite] text-ink-soft">
            <use href="#gear" />
          </svg></div>
        <div class="layer absolute right-16 top-24 hidden lg:block" data-depth="-30"><svg aria-hidden="true" class="h-16 w-16 animate-[spin_16s_linear_infinite_reverse] text-accent opacity-50">
            <use href="#gear" />
          </svg></div>
      </div>
      <a href="../../index.php" class="flex items-center gap-2 self-start">
        <span class="flex h-7 w-7 items-center justify-center rounded bg-accent font-display text-sm font-bold">M</span>
        <span class="font-display text-base font-bold">Mekanika</span>
      </a>
      <div>
        <div class="naik mx-auto mb-2 max-w-[260px] lg:mx-0 lg:mb-8 lg:max-w-sm"><svg aria-hidden="true" viewBox="0 0 320 170" class="w-full max-w-sm">
            <g class="kota" fill="#27272A">
              <rect x="8" y="90" width="34" height="60" rx="3" />
              <rect x="58" y="60" width="34" height="90" rx="3" />
              <rect x="120" y="105" width="34" height="45" rx="3" />
              <rect x="176" y="45" width="34" height="105" rx="3" />
              <rect x="232" y="80" width="34" height="70" rx="3" />
              <rect x="278" y="100" width="34" height="50" rx="3" />
              <rect x="328" y="90" width="34" height="60" rx="3" />
              <rect x="378" y="60" width="34" height="90" rx="3" />
              <rect x="440" y="105" width="34" height="45" rx="3" />
              <rect x="496" y="45" width="34" height="105" rx="3" />
              <rect x="552" y="80" width="34" height="70" rx="3" />
              <rect x="598" y="100" width="34" height="50" rx="3" />
            </g>
            <g class="angin" stroke="#C2410C" stroke-width="3" stroke-linecap="round">
              <path d="M14 72h34M4 92h26M22 112h18" />
            </g>
            <g class="motor">
              <g transform="translate(94 118)">
                <circle r="27" fill="#18181B" stroke="#F5F4F0" stroke-width="7" />
                <g class="putar" stroke="#F5F4F0" stroke-width="2">
                  <path d="M0-23V23M-23 0H23M-16-16 16 16M-16 16 16-16" />
                </g>
                <circle r="5" fill="#C2410C" />
              </g>
              <g transform="translate(236 118)">
                <circle r="27" fill="#18181B" stroke="#F5F4F0" stroke-width="7" />
                <g class="putar" stroke="#F5F4F0" stroke-width="2">
                  <path d="M0-23V23M-23 0H23M-16-16 16 16M-16 16 16-16" />
                </g>
                <circle r="5" fill="#C2410C" />
              </g>
              <g fill="none" stroke="#F5F4F0" stroke-width="7" stroke-linecap="round" stroke-linejoin="round">
                <path d="M94 118h52l20-24M236 118l-26-62h-18" />
              </g>
              <path d="M74 82q30-16 74-4l22 16h18l16-28h14l8 30-22 26h-54l-16-30z" fill="#C2410C" />
              <path d="M80 74h62q10 0 8 9l-62 2z" fill="#F5F4F0" />
              <circle cx="220" cy="66" r="6" fill="#F5F4F0" />
            </g>
            <path class="jalan" d="M-40 150H360" stroke="#F5F4F0" stroke-width="3" stroke-dasharray="24 16" />
          </svg></div>
        <div class="hidden lg:block">
          <h2 class="naik max-w-sm font-display text-3xl font-bold leading-tight">Daftar sekali, servis berikutnya lebih mudah.</h2>
          <p class="naik mt-3 max-w-sm text-zinc-300" style="--d:80ms">Data motor dan riwayat servis tersimpan di akun Anda.</p>
          <ul class="mt-6 space-y-3 text-xs">
            <li class="naik flex items-center gap-2.5" style="--d:150ms"><span class="text-accent"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg></span>Isi nama dan nomor WhatsApp</li>
            <li class="naik flex items-center gap-2.5" style="--d:250ms"><span class="text-accent"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg></span>Buat kata sandi</li>
            <li class="naik flex items-center gap-2.5" style="--d:350ms"><span class="text-accent"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg></span>Masuk lalu booking servis</li>
          </ul>
        </div>
      </div>
      <p class="hidden text-[11px] text-zinc-400 lg:block">Senin sampai Sabtu, 08.00 sampai 17.00 WIB</p>
    </aside>

    <main class="flex min-w-0 items-center justify-center px-6 py-10">
      <div class="naik w-full max-w-sm tiket <?= $error ? 'goyang' : '' ?>">
        <div class="kepala flex items-start justify-between gap-4 px-6 py-5">
          <div>
            <h1 class="font-display text-xl font-bold tracking-tight">Buat akun</h1>
            <p class="mt-1 text-xs text-zinc-300">Semua wajib diisi, kecuali plat nomor.</p>
          </div>
          <svg aria-hidden="true" class="h-10 w-10 shrink-0 animate-[spin_12s_linear_infinite] text-accent">
            <use href="#gear" />
          </svg>
        </div>
        <div class="sobek" aria-hidden="true"></div>
        <div class="px-6 pb-6 pt-2">
          <?php if ($error): ?>
            <p role="alert" class="mt-4 rounded-lg border border-accent bg-surface px-3 py-2 text-xs text-accent"><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></p>
          <?php endif; ?>
          <form action="../../backend/config/auth.php" method="POST" class="mt-5 space-y-4">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="aksi" value="daftar">
            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4" />
                    <path d="M5 21a7 7 0 0 1 14 0" />
                  </svg></span>
                <div class="relative min-w-0 flex-1"><input id="nama" name="nama" type="text" autocomplete="name" maxlength="100" required placeholder=" " class="text-base sm:text-[13px]"><label for="nama" class="text-xs">Nama lengkap</label></div>
              </div>
            </div>
            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="7" y="2" width="10" height="20" rx="2" />
                    <path d="M11 18h2" />
                  </svg></span>
                <div class="relative min-w-0 flex-1"><input id="whatsapp" name="whatsapp" type="tel" autocomplete="tel" inputmode="tel" pattern="(\+62|62|0)8[0-9]{7,12}" title="Contoh: 081234567890" maxlength="15" required placeholder=" " class="text-base sm:text-[13px]"><label for="whatsapp" class="text-xs">Nomor WhatsApp</label></div>
              </div>
              <p class="mt-1 text-[11px] text-muted">Contoh: 081234567890</p>
            </div>
            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="5" cy="17" r="3" />
                    <circle cx="19" cy="17" r="3" />
                    <path d="M5 17l4-6h6l4 6M9 11 7 8H4M14 11l2-5h3" />
                  </svg></span>
                <div class="relative min-w-0 flex-1"><input id="plat" name="plat" type="text" autocomplete="off" maxlength="12" placeholder=" " class="text-base sm:text-[13px]"><label for="plat" class="text-xs">Plat nomor (opsional)</label></div>
              </div>
            </div>
            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="11" width="16" height="10" rx="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                  </svg></span>
                <div class="relative min-w-0 flex-1"><input id="password" name="password" type="password" autocomplete="new-password" minlength="8" required placeholder=" " class="text-base sm:text-[13px]"><label for="password" class="text-xs">Kata sandi</label></div><button type="button" data-lihat="password" aria-pressed="false" class="shrink-0 text-[11px] font-semibold text-muted hover:text-accent active:scale-95">Lihat</button>
              </div>
              <p class="mt-1 text-[11px] text-muted">Minimal 8 karakter.</p>
            </div>
            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted"><svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="11" width="16" height="10" rx="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                  </svg></span>
                <div class="relative min-w-0 flex-1"><input id="konfirmasi" name="konfirmasi" type="password" autocomplete="new-password" minlength="8" required placeholder=" " class="text-base sm:text-[13px]"><label for="konfirmasi" class="text-xs">Ulangi kata sandi</label></div><button type="button" data-lihat="konfirmasi" aria-pressed="false" class="shrink-0 text-[11px] font-semibold text-muted hover:text-accent active:scale-95">Lihat</button>
              </div>
            </div>
            <button type="submit" class="w-full rounded-[10px] border-2 border-ink bg-accent py-3 text-xs font-semibold text-white shadow-[4px_4px_0_var(--ink)] transition-[translate,box-shadow,background-color] hover:-translate-x-0.5 hover:-translate-y-0.5 hover:bg-accent-hover hover:shadow-[6px_6px_0_var(--ink)] active:translate-x-1 active:translate-y-1 active:shadow-none disabled:opacity-60">Daftar</button>
          </form>
          <p class="mt-5 text-center text-xs text-muted">Sudah punya akun? <a href="login.php" class="font-semibold text-accent hover:underline">Masuk</a></p>
          <p class="mt-6 text-center text-[11px]"><a href="../../index.php" class="text-muted underline underline-offset-4 hover:text-accent">Kembali ke beranda</a></p>
        </div>
      </div>
    </main>
  </div>

  <script>
    const toast = document.getElementById('androidToast');

    function tutupToast() {
      if (toast) toast.classList.remove('tampil');
    }
    if (toast) {
      requestAnimationFrame(() => toast.classList.add('tampil'));
      setTimeout(tutupToast, 4000);
    }

    (() => {
      const form = document.querySelector('form'),
        kirim = form.querySelector('[type=submit]');
      const plat = document.getElementById('plat');
      if (plat) {
        plat.addEventListener('input', () => plat.value = plat.value.toUpperCase());
        const baris = id => document.getElementById(id).closest('.space-y-4 > div');
        const satu = ['nama', 'whatsapp', 'plat'],
          dua = ['password', 'konfirmasi'];
        const info = document.createElement('div');
        info.innerHTML = '<p class="text-[11px] font-semibold text-muted"></p><div class="mt-1.5 h-1 rounded-full bg-line"><div class="isi h-1 origin-left rounded-full bg-accent transition-transform duration-500"></div></div>';
        form.prepend(info);
        const meter = document.createElement('div');
        meter.innerHTML = '<div class="h-1 rounded-full bg-line"><div class="isi h-1 origin-left scale-x-0 rounded-full bg-accent transition-transform duration-300"></div></div><p aria-live="polite" class="mt-1 text-[11px] text-muted"></p>';
        baris('password').append(meter);
        const balik = document.createElement('button');
        balik.type = 'button';
        balik.textContent = 'Kembali';
        balik.className = 'w-full text-xs font-semibold text-muted hover:text-accent active:scale-95';
        kirim.after(balik);
        let langkah = 1;

        function tampil(n) {
          langkah = n;
          [
            [satu, 1],
            [dua, 2]
          ].forEach(([ids, k]) => ids.forEach(id => {
            const el = baris(id);
            el.hidden = k !== n;
            el.classList.add('masuk-kanan');
          }));
          info.querySelector('p').textContent = 'Langkah ' + n + ' dari 2: ' + (n === 1 ? 'data diri' : 'kata sandi');
          info.querySelector('.isi').style.transform = 'scaleX(' + n / 2 + ')';
          kirim.textContent = n === 1 ? 'Lanjut' : 'Daftar';
          balik.hidden = n === 1;
        }
        const periksa = () => satu.every(id => document.getElementById(id).reportValidity());
        // Kolom langkah 2 dinonaktifkan dulu supaya Enter di langkah 1 bisa lanjut
        const kunci = v => dua.forEach(id => document.getElementById(id).disabled = v);
        form.addEventListener('submit', e => {
          if (langkah === 1) {
            e.preventDefault();
            e.stopImmediatePropagation();
            if (periksa()) {
              kunci(false);
              tampil(2);
              document.getElementById('password').focus();
            }
          }
        });
        balik.addEventListener('click', () => {
          kunci(true);
          tampil(1);
        });
        kunci(true);
        tampil(1);
        const p = document.getElementById('password');
        p.addEventListener('input', () => {
          const v = p.value;
          const skor = v ? [v.length >= 8, v.length >= 12, /[0-9]/.test(v), /[^A-Za-z0-9]/.test(v) || (/[a-z]/.test(v) && /[A-Z]/.test(v))].filter(Boolean).length : 0;
          meter.querySelector('.isi').style.transform = 'scaleX(' + skor / 4 + ')';
          meter.querySelector('p').textContent = !v ? '' : 'Kekuatan: ' + (skor < 2 ? 'lemah' : skor < 4 ? 'cukup' : 'kuat');
        });
      }
      form.addEventListener('submit', () => {
        kirim.disabled = true;
        kirim.textContent = 'Memproses...';
      });
      addEventListener('pageshow', e => {
        if (e.persisted) location.reload();
      });
      document.querySelectorAll('[data-lihat]').forEach(b => b.addEventListener('click', () => {
        const i = document.getElementById(b.dataset.lihat),
          buka = i.type === 'password';
        i.type = buka ? 'text' : 'password';
        b.textContent = buka ? 'Tutup' : 'Lihat';
        b.setAttribute('aria-pressed', buka);
      }));
      const a = document.getElementById('password'),
        k = document.getElementById('konfirmasi');
      if (k) {
        const cocok = () => k.setCustomValidity(k.value && k.value !== a.value ? 'Kata sandi belum sama.' : '');
        a.addEventListener('input', cocok);
        k.addEventListener('input', cocok);
      }
      if (matchMedia('(hover: hover)').matches && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        addEventListener('pointermove', e => {
          const x = e.clientX / innerWidth * 2 - 1,
            y = e.clientY / innerHeight * 2 - 1;
          document.querySelectorAll('.layer').forEach(l => {
            l.style.setProperty('--px', x * l.dataset.depth + 'px');
            l.style.setProperty('--py', y * l.dataset.depth + 'px');
          });
        }, {
          passive: true
        });
      }
    })();
  </script>
</body>

</html>