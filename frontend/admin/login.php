<?php
// frontend/admin/login.php: tampilan masuk admin. Proses data ada di ../../backend/config/auth_admin.php.
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Jika admin sudah login, langsung arahkan ke dashboard admin
if (!empty($_SESSION['admin_id'])) {
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

// Pesan hanya diambil dari daftar tetap, bukan teks dari URL
$pesan = [
    'gagal'    => 'Username/email atau kata sandi tidak cocok.',
    'nonaktif' => 'Akun admin ini sedang dinonaktifkan.',
    'lengkap'  => 'Mohon lengkapi username/email dan kata sandi.',
    'csrf'     => 'Sesi formulir tidak valid. Silakan coba lagi.',
    'akses'    => 'Silakan masuk terlebih dahulu untuk membuka halaman admin.',
    'sistem'   => 'Terjadi gangguan saat memverifikasi akun.',
];
$kode  = $_GET['error'] ?? '';
$error = is_string($kode) ? ($pesan[$kode] ?? '') : '';

// Ambil notifikasi pop-up gaya Android (flash message sekali tampil)
$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Login Admin — Mekanika</title>
  <meta name="description" content="Halaman masuk panel admin bengkel motor Mekanika.">
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: Object.fromEntries(
            ['canvas', 'surface', 'ink', 'ink-soft', 'muted', 'line', 'accent', 'accent-hover'].map(n => [n, `var(--${n})`])
          ),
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
      animation: naik 0.65s cubic-bezier(0.2, 0.8, 0.2, 1) both;
      animation-delay: var(--d, 0ms);
    }

    @keyframes naik {
      from {
        opacity: 0;
        translate: 0 18px;
      }
    }

    .layer {
      translate: var(--px, 0px) var(--py, 0px);
      transition: translate 0.3s ease-out;
    }

    .bar-pulse {
      transform-origin: left center;
      animation: barPulse 2.4s ease-in-out infinite alternate;
    }

    @keyframes barPulse {
      from {
        transform: scaleX(0.78);
      }
      to {
        transform: scaleX(1);
      }
    }

    .goyang {
      animation: goyang 0.38s 2;
    }

    @keyframes goyang {
      25% {
        translate: -6px 0;
      }
      75% {
        translate: 6px 0;
      }
    }

    /* Tiket panel: garis tegas, bayangan solid, sobekan */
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
      transition: border-color 0.2s, box-shadow 0.2s, translate 0.2s;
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
      opacity: 0.5;
    }

    .kolom label {
      position: absolute;
      left: 0;
      top: 14px;
      color: var(--muted);
      pointer-events: none;
      transition: top 0.2s, font-size 0.2s, color 0.2s;
    }

    .kolom input:focus + label,
    .kolom input:not(:placeholder-shown) + label {
      top: 4px;
      font-size: 10px;
      color: var(--accent);
      font-weight: 600;
    }

    /* Pop-up Toast / Snackbar Gaya Android */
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
      max-width: calc(100% - 32px);
      padding: 12px 16px;
      border-radius: 28px;
      background: #1C1B1F;
      color: #F4EFF4;
      box-shadow: 0 8px 24px rgba(0, 0, 0, 0.28);
      font-size: 13px;
      font-weight: 500;
      opacity: 0;
      transition: transform 0.35s cubic-bezier(0.2, 0.9, 0.3, 1.15), opacity 0.25s ease;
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
    <?php $isErr = ($notif['tipe'] ?? 'ok') === 'error'; ?>
    <div id="androidToast" role="status" class="android-toast">
      <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full <?= $isErr ? 'bg-red-500' : 'bg-emerald-500' ?> text-white">
        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round">
          <?php if ($isErr): ?>
            <path d="M18 6 6 18M6 6l12 12" />
          <?php else: ?>
            <path d="m5 12 4 4L19 6" />
          <?php endif; ?>
        </svg>
      </span>
      <span class="flex-1"><?= htmlspecialchars((string) ($notif['pesan'] ?? ''), ENT_QUOTES, 'UTF-8') ?></span>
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

    <aside class="relative isolate flex flex-col justify-between gap-8 overflow-hidden bg-ink px-6 py-6 text-white lg:px-12">
      <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
        <div class="layer absolute -bottom-20 -right-20" data-depth="18">
          <svg aria-hidden="true" class="h-80 w-80 animate-[spin_42s_linear_infinite] text-ink-soft">
            <use href="#gear" />
          </svg>
        </div>
        <div class="layer absolute right-16 top-24 hidden lg:block" data-depth="-28">
          <svg aria-hidden="true" class="h-16 w-16 animate-[spin_16s_linear_infinite_reverse] text-accent opacity-50">
            <use href="#gear" />
          </svg>
        </div>
      </div>

      <a href="../../index.php" class="flex items-center gap-2 self-start">
        <span class="flex h-7 w-7 items-center justify-center rounded bg-accent font-display text-sm font-bold">M</span>
        <span class="font-display text-base font-bold">Mekanika Admin</span>
      </a>

      <div>
        <!-- Ilustrasi papan kontrol antrean bengkel -->
        <div class="naik mx-auto mb-3 max-w-[270px] lg:mx-0 lg:mb-8 lg:max-w-sm">
          <svg aria-hidden="true" viewBox="0 0 320 176" class="w-full">
            <rect x="20" y="18" width="280" height="140" rx="12" fill="#27272A" stroke="#3F3F46" stroke-width="2" />
            <rect x="20" y="18" width="280" height="30" rx="12" fill="#18181B" />
            <rect x="20" y="36" width="280" height="12" fill="#18181B" />
            <rect x="36" y="30" width="68" height="6" rx="3" fill="#52525B" />
            <rect x="242" y="28" width="42" height="10" rx="5" fill="#C2410C" />

            <!-- Baris antrean -->
            <rect x="36" y="64" width="248" height="22" rx="6" fill="#18181B" />
            <rect x="46" y="72" width="52" height="6" rx="3" fill="#F5F4F0" />
            <rect x="114" y="72" width="120" height="6" rx="3" fill="#C2410C" class="bar-pulse" />
            <rect x="248" y="72" width="26" height="6" rx="3" fill="#22C55E" />

            <rect x="36" y="96" width="248" height="22" rx="6" fill="#18181B" />
            <rect x="46" y="104" width="44" height="6" rx="3" fill="#F5F4F0" />
            <rect x="114" y="104" width="88" height="6" rx="3" fill="#71717A" class="bar-pulse" style="animation-delay:0.4s" />
            <rect x="248" y="104" width="26" height="6" rx="3" fill="#F59E0B" />

            <rect x="36" y="128" width="248" height="22" rx="6" fill="#18181B" />
            <rect x="46" y="136" width="60" height="6" rx="3" fill="#F5F4F0" />
            <rect x="114" y="136" width="104" height="6" rx="3" fill="#52525B" class="bar-pulse" style="animation-delay:0.8s" />
            <rect x="248" y="136" width="26" height="6" rx="3" fill="#52525B" />
          </svg>
        </div>

        <div class="hidden lg:block">
          <h2 class="naik max-w-sm font-display text-3xl font-bold leading-tight">Kelola operasional bengkel dari satu panel.</h2>
          <p class="naik mt-3 max-w-sm text-zinc-300" style="--d:80ms">Akses khusus untuk admin dan staf mekanik Mekanika.</p>
          <ul class="mt-6 space-y-3 text-xs">
            <li class="naik flex items-center gap-2.5" style="--d:150ms">
              <span class="text-accent">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              Atur antrean dan progres servis harian
            </li>
            <li class="naik flex items-center gap-2.5" style="--d:250ms">
              <span class="text-accent">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              Kelola data pelanggan, motor, dan sparepart
            </li>
            <li class="naik flex items-center gap-2.5" style="--d:350ms">
              <span class="text-accent">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              Terbitkan nota digital dan atur voucher aktif
            </li>
          </ul>
        </div>
      </div>

      <p class="hidden text-[11px] text-zinc-400 lg:block">Area terbatas untuk personel internal bengkel</p>
    </aside>

    <main class="flex min-w-0 items-center justify-center px-6 py-10">
      <div class="naik w-full max-w-sm tiket <?= $error ? 'goyang' : '' ?>">
        <div class="kepala flex items-start justify-between gap-4 px-6 py-5">
          <div>
            <h1 class="font-display text-xl font-bold tracking-tight">Masuk Panel Admin</h1>
            <p class="mt-1 text-xs text-zinc-300">Gunakan username atau email internal.</p>
          </div>
          <svg aria-hidden="true" class="h-10 w-10 shrink-0 animate-[spin_12s_linear_infinite] text-accent">
            <use href="#gear" />
          </svg>
        </div>

        <div class="sobek" aria-hidden="true"></div>

        <div class="px-6 pb-6 pt-2">
          <?php if ($error): ?>
            <p role="alert" aria-live="polite" class="mt-4 rounded-lg border border-accent bg-surface px-3 py-2 text-xs text-accent">
              <?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?>
            </p>
          <?php endif; ?>

          <form action="../../backend/config/auth_admin.php" method="POST" class="mt-5 space-y-4">
            <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="aksi" value="login_admin">

            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted">
                  <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="4" />
                    <path d="M4 21a8 8 0 0 1 16 0" />
                  </svg>
                </span>
                <div class="relative min-w-0 flex-1">
                  <input
                    id="username"
                    name="username"
                    type="text"
                    autocomplete="username"
                    autocapitalize="none"
                    spellcheck="false"
                    maxlength="120"
                    required
                    placeholder=" "
                    class="text-base sm:text-[13px]"
                  >
                  <label for="username" class="text-xs">Username atau Email</label>
                </div>
              </div>
            </div>

            <div>
              <div class="kolom flex items-center gap-3 px-3">
                <span class="text-muted">
                  <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect x="4" y="11" width="16" height="10" rx="2" />
                    <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                  </svg>
                </span>
                <div class="relative min-w-0 flex-1">
                  <input
                    id="password"
                    name="password"
                    type="password"
                    autocomplete="current-password"
                    required
                    placeholder=" "
                    class="text-base sm:text-[13px]"
                  >
                  <label for="password" class="text-xs">Kata sandi</label>
                </div>
                <button
                  type="button"
                  data-lihat="password"
                  aria-pressed="false"
                  class="shrink-0 text-[11px] font-semibold text-muted hover:text-accent active:scale-95"
                >Lihat</button>
              </div>
            </div>

            <button
              type="submit"
              class="w-full rounded-[10px] border-2 border-ink bg-accent py-3 text-xs font-semibold text-white shadow-[4px_4px_0_var(--ink)] transition-[translate,box-shadow,background-color] hover:-translate-x-0.5 hover:-translate-y-0.5 hover:bg-accent-hover hover:shadow-[6px_6px_0_var(--ink)] active:translate-x-1 active:translate-y-1 active:shadow-none disabled:opacity-60"
            >Masuk Panel Admin</button>
          </form>

          <p class="mt-5 text-center text-xs text-muted">
            Bukan admin?
            <a href="../user/login.php" class="font-semibold text-accent hover:underline">Masuk sebagai pelanggan</a>
          </p>
          <p class="mt-4 text-center text-[11px]">
            <a href="../../index.php" class="text-muted underline underline-offset-4 hover:text-accent">Kembali ke beranda</a>
          </p>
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
      const form  = document.querySelector('form');
      const kirim = form.querySelector('[type=submit]');

      form.addEventListener('submit', () => {
        kirim.disabled = true;
        kirim.textContent = 'Memverifikasi...';
      });

      addEventListener('pageshow', e => {
        if (e.persisted) location.reload();
      });

      document.querySelectorAll('[data-lihat]').forEach(b => {
        b.addEventListener('click', () => {
          const i    = document.getElementById(b.dataset.lihat);
          const buka = i.type === 'password';
          i.type     = buka ? 'text' : 'password';
          b.textContent = buka ? 'Tutup' : 'Lihat';
          b.setAttribute('aria-pressed', String(buka));
        });
      });

      if (matchMedia('(hover: hover)').matches && !matchMedia('(prefers-reduced-motion: reduce)').matches) {
        addEventListener('pointermove', e => {
          const x = e.clientX / innerWidth * 2 - 1;
          const y = e.clientY / innerHeight * 2 - 1;
          document.querySelectorAll('.layer').forEach(l => {
            l.style.setProperty('--px', x * l.dataset.depth + 'px');
            l.style.setProperty('--py', y * l.dataset.depth + 'px');
          });
        }, { passive: true });
      }
    })();
  </script>
</body>

</html>