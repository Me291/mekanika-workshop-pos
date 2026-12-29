<?php
// frontend/user/login.php: tampilan masuk pelanggan. Proses data ada di ../../backend/config/auth.php.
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

// Ambil notifikasi pop-up (flash message sekali tampil)
$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Masuk: Mekanika</title>
  <meta name="description" content="Masuk ke akun pelanggan Mekanika.">
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script>
    // Sinkronisasi tema dengan beranda sebelum render
    (() => {
      try {
        const saved = localStorage.getItem('mekanika-theme');
        const prefersDark = matchMedia('(prefers-color-scheme: dark)').matches;
        const theme = saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light');
        document.documentElement.setAttribute('data-theme', theme);
      } catch {
        document.documentElement.setAttribute('data-theme', 'light');
      }
      document.documentElement.classList.add('js');
    })();
  </script>
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        screens: {
          sm: '640px',
          md: '768px',
          lg: '1024px',
          xl: '1280px',
        },
        extend: {
          colors: {
            primary: 'var(--primary)',
            'primary-hover': 'var(--primary-hover)',
            secondary: 'var(--secondary)',
            success: 'var(--success)',
            purple: 'var(--purple)',
            warning: 'var(--warning)',
            danger: 'var(--danger)',
            canvas: 'var(--surface-base)',
            surface: 'var(--surface-card)',
            subtle: 'var(--surface-subtle)',
            ink: 'var(--text-primary)',
            'ink-secondary': 'var(--text-secondary)',
            muted: 'var(--text-muted)',
            line: 'var(--border-subtle)',
            'line-strong': 'var(--border-strong)',
          },
          fontFamily: {
            sans: ['Segoe UI', 'system-ui', '-apple-system', 'BlinkMacSystemFont', 'sans-serif'],
            mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'],
          },
          borderRadius: {
            sm: '4px',
            md: '8px',
            lg: '12px',
          },
          boxShadow: {
            card: 'var(--shadow-card)',
            hover: 'var(--shadow-hover)',
          },
        }
      }
    };
  </script>
  <link rel="stylesheet" href="../assets/css/auth.css">
</head>

<body class="min-h-[100dvh] bg-base text-ink antialiased selection:bg-primary selection:text-white">

  <?php if ($notif): ?>
    <div id="androidToast" role="status" aria-live="polite" class="fluent-toast">
      <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);">
        <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
          <path d="m5 12 4 4L19 6" />
        </svg>
      </span>
      <span class="flex-1"><?= htmlspecialchars($notif['pesan'], ENT_QUOTES, 'UTF-8') ?></span>
      <button id="tutupToastBtn" type="button" class="rounded-sm px-2 py-1 text-xs font-semibold transition-colors hover:bg-subtle" style="color: var(--primary-text);">OK</button>
    </div>
  <?php endif; ?>

  <!-- Split-Screen Layout (min-h-[100dvh], collapses below 768px) -->
  <div class="grid min-h-[100dvh] grid-cols-1 md:grid-cols-12" style="z-index: var(--z-base);">

    <!-- Left Brand Panel -->
    <aside class="panel-brand flex flex-col justify-between gap-10 px-6 py-8 text-[#F2F2F2] md:col-span-5 lg:col-span-6 lg:px-14 lg:py-10">
      <div class="auth-blob auth-blob-1" aria-hidden="true"></div>
      <div class="auth-blob auth-blob-2" aria-hidden="true"></div>

      <div class="relative flex items-center justify-between gap-4">
        <a href="../../index.php" class="inline-flex items-center gap-2.5 self-start transition-opacity hover:opacity-90">
          <span class="flex h-8 w-8 items-center justify-center rounded-sm bg-primary text-white">
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-3-3 2.5-2.5Z" />
            </svg>
          </span>
          <span class="text-sm font-bold tracking-tight text-[#FFFFFF]">Mekanika</span>
        </a>
        <span class="rounded-sm border border-white/15 bg-white/5 px-2.5 py-1 font-mono text-[11px] text-[#D4D4D4]">Portal Pelanggan</span>
      </div>

      <div class="relative my-auto max-w-md space-y-5">
        <div class="enter">
          <h2 class="text-xl font-bold leading-snug tracking-tight text-[#FFFFFF] lg:text-2xl">
            Pantau motor Anda dari satu akun.
          </h2>
          <p class="mt-2 text-xs leading-relaxed text-[#CCCCCC] sm:text-sm">
            Masuk untuk mengatur jadwal servis, melihat progres pengerjaan, dan membuka nota digital kapan saja.
          </p>
        </div>

        <!-- Layered Liquid Glass Preview Card -->
        <div class="enter acrylic-dark hidden rounded-lg p-5 md:block" style="--d:80ms">
          <div class="flex items-center justify-between border-b border-white/10 pb-3">
            <span class="font-mono text-xs font-medium text-[#E0E0E0]">Ringkasan Akun</span>
            <span class="inline-flex items-center gap-1.5 rounded-full bg-[#10B981]/20 px-2.5 py-0.5 text-[11px] font-medium text-[#6EE7B7]">
              <span class="h-1.5 w-1.5 rounded-full bg-[#34D399]"></span>
              Aktif
            </span>
          </div>
          <ul class="mt-3.5 space-y-2.5 text-xs text-[#E5E5E5] sm:text-sm">
            <li class="flex items-center gap-3">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-sm bg-[#0066FF]/25 text-[#60A5FA]">
                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              <span>Booking jadwal servis</span>
            </li>
            <li class="flex items-center gap-3">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-sm bg-[#10B981]/20 text-[#6EE7B7]">
                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              <span>Cek progres pengerjaan</span>
            </li>
            <li class="flex items-center gap-3">
              <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-sm bg-[#9333EA]/25 text-[#D8B4FE]">
                <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                  <path d="m5 12 4 4L19 6" />
                </svg>
              </span>
              <span>Lihat riwayat dan nota digital</span>
            </li>
          </ul>
        </div>
      </div>

      <p class="relative hidden font-mono text-xs text-[#B8B8B8] md:block">Senin sampai Sabtu &middot; 08.00–17.00 WIB</p>
    </aside>

    <!-- Right Form Panel -->
    <main class="panel-form relative flex min-w-0 flex-col items-center justify-center px-6 py-12 md:col-span-7 lg:col-span-6">
      <!-- Top-right Utility Bar -->
      <div class="absolute right-6 top-6 flex items-center gap-2" style="z-index: var(--z-nav);">
        <button id="theme-toggle" type="button" aria-label="Ganti tema tampilan" title="Ganti tema terang atau gelap" class="inline-flex h-9 w-9 items-center justify-center rounded-lg border border-line bg-surface text-ink-secondary shadow-card transition-colors hover:border-line-strong hover:bg-subtle hover:text-ink">
          <svg aria-hidden="true" class="icon-moon h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />
          </svg>
          <svg aria-hidden="true" class="icon-sun h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
          </svg>
        </button>
      </div>

      <div class="enter fluent-card relative w-full max-w-[390px] overflow-hidden p-6 sm:p-7 <?= $error ? 'shake' : '' ?>" style="--d:100ms">
        <!-- Shimmer bar saat submit -->
        <div id="submitProgress" class="submit-progress" aria-hidden="true"></div>

        <div>
          <h1 class="text-xl font-bold tracking-tight text-ink">Masuk ke akun</h1>
          <p class="mt-1 text-xs text-muted sm:text-sm">Gunakan nomor WhatsApp yang sudah terdaftar.</p>
        </div>

        <?php if ($error): ?>
          <div role="alert" class="mt-4 flex items-start gap-2.5 rounded-lg border px-3.5 py-2.5 text-xs sm:text-sm" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);">
            <svg aria-hidden="true" class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <circle cx="12" cy="12" r="9" />
              <path d="M12 8v4M12 16h.01" />
            </svg>
            <span><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        <?php endif; ?>

        <form action="../../backend/user/auth.php" method="POST" class="mt-5 space-y-4">
          <input type="hidden" name="csrf" value="<?= htmlspecialchars($_SESSION['csrf'], ENT_QUOTES, 'UTF-8') ?>">
          <input type="hidden" name="aksi" value="login">

          <!-- WhatsApp Input (Label Above) -->
          <div>
            <label for="whatsapp" class="block text-xs font-medium text-ink sm:text-sm">Nomor WhatsApp</label>
            <div class="relative mt-1.5">
              <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="7" y="2" width="10" height="20" rx="2" />
                  <path d="M11 18h2" />
                </svg>
              </span>
              <input
                id="whatsapp"
                name="whatsapp"
                type="tel"
                autocomplete="tel"
                inputmode="tel"
                pattern="(\+62|62|0)8[0-9]{7,12}"
                title="Contoh: 081234567890"
                maxlength="15"
                required
                placeholder="081234567890"
                class="fluent-input pl-10 font-mono text-xs sm:text-sm">
            </div>
            <p class="mt-1 text-[11px] text-muted">Format: 08xx atau +628xx</p>
          </div>

          <!-- Password Input (Label Above) -->
          <div>
            <label for="password" class="block text-xs font-medium text-ink sm:text-sm">Kata sandi</label>
            <div class="relative mt-1.5">
              <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <rect x="4" y="11" width="16" height="10" rx="2" />
                  <path d="M8 11V7a4 4 0 0 1 8 0v4" />
                </svg>
              </span>
              <input
                id="password"
                name="password"
                type="password"
                autocomplete="current-password"
                required
                placeholder="Masukkan kata sandi"
                class="fluent-input pl-10 pr-16 text-xs sm:text-sm">
              <button
                type="button"
                data-lihat="password"
                aria-pressed="false"
                aria-label="Tampilkan kata sandi"
                class="absolute inset-y-1.5 right-1.5 inline-flex items-center rounded-md px-2.5 text-xs font-medium text-muted transition-colors hover:bg-subtle hover:text-ink">
                Lihat
              </button>
            </div>
          </div>

          <button type="submit" class="btn-primary">
            <span id="submitLabel">Masuk</span>
            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="M5 12h14M13 6l6 6-6 6" />
            </svg>
          </button>
        </form>

        <div class="mt-5 border-t border-line pt-4 text-center text-xs text-muted sm:text-sm">
          Belum punya akun?
          <a href="daftar.php" class="font-semibold hover:underline" style="color: var(--primary-text);">Daftar</a>
        </div>
      </div>

      <p class="mt-5 text-center text-xs">
        <a href="../../index.php" class="inline-flex items-center gap-1.5 text-muted transition-colors hover:text-ink">
          <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="m15 18-6-6 6-6" />
          </svg>
          Kembali ke beranda
        </a>
      </p>
    </main>
  </div>

  <script src="../assets/js/auth.js" defer></script>
</body>

</html>