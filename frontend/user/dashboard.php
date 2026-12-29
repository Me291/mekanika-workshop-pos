<?php
// frontend/user/dashboard.php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../../backend/user/dashboard_data.php';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Beranda | <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
  <script>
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
          xl: '1280px'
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
            lg: '12px'
          },
          boxShadow: {
            card: 'var(--shadow-card)',
            hover: 'var(--shadow-hover)'
          },
        }
      }
    };
  </script>
  <link rel="stylesheet" href="../assets/css/dashboard.css">
</head>

<body data-csrf="<?= e((string) ($_SESSION['csrf'] ?? '')) ?>" class="min-h-[100dvh] bg-base text-ink antialiased selection:bg-primary selection:text-white">

  <!-- Icon Sprite -->
  <svg class="hidden" aria-hidden="true">
    <symbol id="i-oli" viewBox="0 0 24 24">
      <path d="M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11ZM9 14a3 3 0 0 0 3 3" />
    </symbol>
    <symbol id="i-rem" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <circle cx="12" cy="12" r="3" />
      <path d="M12 5v1M12 18v1M5 12h1M18 12h1" />
    </symbol>
    <symbol id="i-ban" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <circle cx="12" cy="12" r="5" />
      <path d="M12 3v4M12 17v4M3 12h4M17 12h4" />
    </symbol>
    <symbol id="i-gir" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="6" />
      <circle cx="12" cy="12" r="2" />
      <path d="M12 2v4M12 18v4M2 12h4M18 12h4M5 5l3 3M16 16l3 3M19 5l-3 3M8 16l-3 3" />
    </symbol>
    <symbol id="i-aki" viewBox="0 0 24 24">
      <path d="M3 8h18v12H3ZM6 8V5h3v3M15 8V5h3v3M7 14h4M15 12v4M13 14h4" />
    </symbol>
    <symbol id="i-lampu" viewBox="0 0 24 24">
      <path d="M9 18h6M10 21h4M8 14a6 6 0 1 1 8 0c-1 1-1 2-1 4H9c0-2 0-3-1-4Z" />
    </symbol>
    <symbol id="i-info" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 11v6M12 7h.01" />
    </symbol>
    <symbol id="i-awas" viewBox="0 0 24 24">
      <path d="M12 3 2 21h20ZM12 10v5M12 18h.01" />
    </symbol>
    <symbol id="i-home" viewBox="0 0 24 24">
      <path d="M3 11 12 4l9 7M5 10v10h5v-6h4v6h5V10" />
    </symbol>
    <symbol id="i-wrench" viewBox="0 0 24 24">
      <path d="M14.5 6.5a4 4 0 0 0-5.3 5L3 17.7 6.3 21l6.2-6.2a4 4 0 0 0 5-5.3l-2.7 2.7-3-.5-.5-3Z" />
    </symbol>
    <symbol id="i-moto" viewBox="0 0 24 24">
      <circle cx="5.5" cy="16.5" r="3" />
      <circle cx="18.5" cy="16.5" r="3" />
      <path d="M5.5 16.5 9 11h6l3.5 5.5M9 11 7 9H4M15 11l-1.5-4H17" />
    </symbol>
    <symbol id="i-receipt" viewBox="0 0 24 24">
      <path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
    </symbol>
    <symbol id="i-bell" viewBox="0 0 24 24">
      <path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9M10 21h4" />
    </symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="i-user" viewBox="0 0 24 24">
      <circle cx="12" cy="8" r="4" />
      <path d="M4 21c1-5 4-7 8-7s7 2 8 7" />
    </symbol>
    <symbol id="i-logout" viewBox="0 0 24 24">
      <path d="M10 4H4v16h6M15 8l4 4-4 4M19 12H9" />
    </symbol>
    <symbol id="i-clock" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </symbol>
    <symbol id="i-check" viewBox="0 0 24 24">
      <path d="m5 12 4.5 4.5L19 7" />
    </symbol>
    <symbol id="i-plus" viewBox="0 0 24 24">
      <path d="M12 5v14M5 12h14" />
    </symbol>
    <symbol id="i-box" viewBox="0 0 24 24">
      <path d="m3 7 9-4 9 4v10l-9 4-9-4ZM3 7l9 4 9-4M12 11v10" />
    </symbol>
    <symbol id="i-wallet" viewBox="0 0 24 24">
      <path d="M3 7h16v13H3ZM3 7l12-4v4M15 13.5h6" />
    </symbol>
    <symbol id="i-gauge" viewBox="0 0 24 24">
      <path d="M4 18a9 9 0 1 1 16 0M12 14l4-4" />
    </symbol>
    <symbol id="i-chevron-l" viewBox="0 0 24 24">
      <path d="m15 18-6-6 6-6" />
    </symbol>
    <symbol id="i-chevron-r" viewBox="0 0 24 24">
      <path d="m9 18 6-6-6-6" />
    </symbol>
  </svg>

  <?php if ($notif): ?>
    <div id="androidToast" role="status" aria-live="polite" class="fluent-toast">
      <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);">
        <?= ikon('check', 'h-3.5 w-3.5') ?>
      </span>
      <span class="flex-1"><?= e((string) ($notif['pesan'] ?? '')) ?></span>
      <button type="button" onclick="tutupToast()" class="rounded-sm px-2 py-1 text-xs font-semibold hover:bg-subtle" style="color: var(--primary-text);">OK</button>
    </div>
  <?php endif; ?>

  <!-- Scroll Progress Indicator -->
  <div id="progres" class="fixed inset-x-0 top-0 h-[2px] origin-left scale-x-0" style="z-index: calc(var(--z-nav) + 1); background: linear-gradient(90deg, var(--primary), var(--secondary));" aria-hidden="true"></div>

  <!-- STICKY ACRYLIC NAVBAR (z-index: 100) -->
  <?php require_once __DIR__ . '/partials/navbar.php'; ?>

  <main id="beranda" class="pt-16" style="z-index: var(--z-base);">
    <!-- HERO: Split-Screen Fluent Portal -->
    <section class="hero-ambient border-b border-line py-12 lg:py-16">
      <div class="container-fluent grid items-center gap-10 md:grid-cols-12">
        <div class="reveal parallax-layer md:col-span-6 lg:col-span-7" data-parallax="0.1">
          <div class="mb-4 flex flex-wrap items-center gap-2.5">
            <span class="badge <?= $sedangBuka ? 'badge-success' : 'badge-danger' ?>">
              <span class="h-1.5 w-1.5 rounded-full" style="background-color: <?= $sedangBuka ? 'var(--success)' : 'var(--danger)' ?>;"></span>
              <?= $sedangBuka ? 'Sedang buka' : 'Di luar jam operasional' ?>
            </span>
            <span class="font-mono text-xs text-muted"><?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</span>
          </div>

          <h1 class="hero-title text-ink">
            Halo, <?= e(trim($namaUser)) ?>. Motor terawat, jalan tenang.
          </h1>
          <p class="mt-3 max-w-xl text-base text-ink-secondary">
            Pantau servis aktif, setujui estimasi biaya tambahan, cek jadwal perawatan, dan buka nota digital dalam satu halaman.
          </p>

          <div class="mt-7 flex flex-wrap gap-3">
            <a href="booking.php" class="btn-primary"><?= ikon('calendar') ?><span>Booking servis</span></a>
            <a href="profil.php#tambah-motor" class="btn-ghost"><?= ikon('plus') ?><span>Tambah motor</span></a>
            <a href="nota.php" class="btn-ghost"><?= ikon('receipt') ?><span>Semua nota</span></a>
          </div>
        </div>

        <!-- Tabbed Acrylic Summary Card -->
        <div class="reveal md:col-span-6 lg:col-span-5" style="--d:80ms">
          <div class="acrylic-card overflow-hidden rounded-md">
            <div class="ph-tabs relative grid grid-cols-3 border-b border-line bg-subtle/60" role="group" aria-label="Ringkasan">
              <button type="button" data-ph="motor" aria-pressed="true" class="flex items-center justify-center gap-1.5 px-2 py-3 text-xs font-semibold text-ink transition-colors hover:bg-subtle"><?= ikon('moto', 'h-3.5 w-3.5') ?><span>Motor Anda</span></button>
              <button type="button" data-ph="antre" aria-pressed="false" class="flex items-center justify-center gap-1.5 px-2 py-3 text-xs font-semibold text-muted transition-colors hover:bg-subtle hover:text-ink"><?= ikon('clock', 'h-3.5 w-3.5') ?><span>Antrean</span></button>
              <button type="button" data-ph="jam" aria-pressed="false" class="flex items-center justify-center gap-1.5 px-2 py-3 text-xs font-semibold text-muted transition-colors hover:bg-subtle hover:text-ink"><?= ikon('calendar', 'h-3.5 w-3.5') ?><span>Jam layanan</span></button>
              <i class="ph-tab-indicator" aria-hidden="true"></i>
            </div>

            <div class="ph-isi p-6" id="ph-motor">
              <?php if ($servisAktif): ?>
                <div class="flex items-start justify-between gap-3">
                  <div>
                    <p class="text-xs font-medium text-muted"><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?></p>
                    <p class="mt-0.5 font-mono text-2xl font-bold text-ink"><?= e((string) $servisAktif['plat_nomor']) ?></p>
                  </div>
                  <span class="badge <?= statusBadge($statusKini) ?>"><?= e($statusKini) ?></span>
                </div>
                <p class="mt-2 text-sm text-ink-secondary"><?= e($pesanBay) ?></p>
                <ol class="mt-4 grid grid-cols-4 gap-2 text-[11px]" aria-label="Tahap <?= $stepAktif ?> dari 4">
                  <?php foreach (['Menunggu', 'Dikerjakan', 'Sparepart', 'Selesai'] as $i => $lbl): ?>
                    <li class="border-t-2 pt-1.5 <?= $stepAktif > $i ? 'font-semibold text-ink' : 'text-muted' ?>" style="border-color: <?= $stepAktif > $i ? 'var(--primary)' : 'var(--border-strong)' ?>;"><?= $lbl ?></li>
                  <?php endforeach; ?>
                </ol>
                <a href="#aktif" class="btn-ghost mt-5 w-full">Lihat detail servis</a>
              <?php elseif ($urutJadwal !== []): $dekat = $urutJadwal[0]; ?>
                <p class="text-xs font-medium text-muted">Jadwal servis paling dekat</p>
                <p class="mt-1 font-mono text-2xl font-bold text-ink"><?= e((string) ($dekat['m']['plat_nomor'] ?? '')) ?></p>
                <p class="mt-1 text-sm text-ink-secondary"><?= e($labelSisa($dekat['sisa'])) ?></p>
                <a href="booking.php?motor=<?= (int) $dekat['m']['id'] ?>" class="btn-primary mt-5 w-full">Booking motor ini</a>
              <?php else: ?>
                <p class="text-lg font-bold text-ink">Belum ada motor</p>
                <p class="mt-1 text-sm text-muted">Tambahkan motor agar jadwal servis dan pengingat oli bisa dihitung otomatis.</p>
                <a href="profil.php#tambah-motor" class="btn-primary mt-5 w-full">Tambah motor</a>
              <?php endif; ?>
            </div>

            <div class="ph-isi p-6" id="ph-antre" hidden>
              <div class="grid grid-cols-2 gap-3">
                <div class="col-span-2 rounded-sm border border-line bg-subtle p-4">
                  <p class="text-xs text-muted uppercase">Perkiraan tunggu</p>
                  <p class="mt-1 font-mono text-2xl font-bold text-ink" data-antre="estimasi"><?= $antre['menunggu'] * 20 ?> mnt</p>
                </div>
                <div class="rounded-sm border border-line bg-surface p-3.5">
                  <p class="text-xs text-muted">Menunggu</p>
                  <p class="mt-1 font-mono text-xl font-bold text-ink" data-antre="menunggu"><?= $antre['menunggu'] ?></p>
                </div>
                <div class="rounded-sm border border-line bg-surface p-3.5">
                  <p class="text-xs text-muted">Dikerjakan</p>
                  <p class="mt-1 font-mono text-xl font-bold text-ink" data-antre="dikerjakan"><?= $antre['dikerjakan'] ?></p>
                </div>
              </div>
              <a href="#antrean" class="btn-ghost mt-4 w-full">Cek kendaraan lain</a>
            </div>

            <div class="ph-isi p-6" id="ph-jam" hidden>
              <span class="badge <?= $sedangBuka ? 'badge-success' : 'badge-danger' ?>"><?= $sedangBuka ? 'Sedang buka' : 'Sedang tutup' ?></span>
              <p class="mt-3 font-mono text-3xl font-bold text-ink"><?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?></p>
              <p class="mt-1 text-sm text-muted">Senin sampai Sabtu (WIB). Minggu tutup.</p>
              <a href="booking.php" class="btn-primary mt-5 w-full">Booking servis</a>
            </div>
          </div>
        </div>
      </div>
    </section>

    <?php if ($perluKonfirmasi > 0): ?>
      <div class="border-b" style="background-color: var(--warning-soft); border-color: var(--warning);">
        <div class="container-fluent flex flex-wrap items-center justify-between gap-3 py-3 text-sm">
          <p class="flex items-center gap-2 font-medium text-ink">
            <span style="color: var(--warning-text);"><?= ikon('wallet') ?></span>
            <span><strong><?= $perluKonfirmasi ?> biaya tambahan</strong> menunggu persetujuan Anda.</span>
          </p>
          <a href="#notifikasi" class="btn-primary px-3.5 py-1.5 text-xs">Tinjau sekarang</a>
        </div>
      </div>
    <?php endif; ?>

    <!-- KPI Strip (4 Metrics) -->
    <section class="border-b border-line bg-surface py-6">
      <dl class="container-fluent grid grid-cols-2 gap-4 lg:grid-cols-4">
        <div class="flex items-center gap-3.5 rounded-sm border border-line bg-base p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);"><?= ikon('moto', 'h-5 w-5') ?></span>
          <div>
            <dt class="text-xs text-muted">Motor terdaftar</dt>
            <dd class="font-mono text-xl font-bold tabular-nums text-ink" data-hitung="<?= $totalMotor ?>"><?= $totalMotor ?></dd>
            <p class="text-[11px] text-muted">di akun Anda</p>
          </div>
        </div>
        <div class="flex items-center gap-3.5 rounded-sm border border-line bg-base p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--warning-soft); color: var(--warning-text);"><?= ikon('wrench', 'h-5 w-5') ?></span>
          <div>
            <dt class="text-xs text-muted">Servis aktif</dt>
            <dd class="font-mono text-xl font-bold tabular-nums text-ink" data-hitung="<?= $totalAktif ?>"><?= $totalAktif ?></dd>
            <p class="text-[11px] text-muted">antre atau dikerjakan</p>
          </div>
        </div>
        <div class="flex items-center gap-3.5 rounded-sm border border-line bg-base p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);"><?= ikon('receipt', 'h-5 w-5') ?></span>
          <div>
            <dt class="text-xs text-muted">Total nota</dt>
            <dd class="font-mono text-xl font-bold tabular-nums text-ink" data-hitung="<?= $totalRiwayat ?>"><?= $totalRiwayat ?></dd>
            <p class="text-[11px] text-muted">rata-rata <?= e(rupiah($rataNota)) ?></p>
          </div>
        </div>
        <div class="flex items-center gap-3.5 rounded-sm border border-line bg-base p-4">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);"><?= ikon('wallet', 'h-5 w-5') ?></span>
          <div>
            <dt class="text-xs text-muted">Akumulasi biaya</dt>
            <dd class="font-mono text-xl font-bold tabular-nums text-ink" data-hitung="<?= (int) $totalPengeluaran ?>" data-awalan="Rp"><?= e(rupiah($totalPengeluaran)) ?></dd>
            <p class="text-[11px] text-muted">dari semua nota</p>
          </div>
        </div>
      </dl>
    </section>

    <?php if ($daftarLayanan !== []): ?>
      <div class="overflow-hidden border-b border-line bg-surface py-3" aria-hidden="true">
        <div class="animate-marquee flex w-max items-center text-xs font-medium text-muted">
          <?php for ($u = 0; $u < 2; $u++): foreach ($daftarLayanan as $l): ?>
              <span class="flex items-center gap-2 whitespace-nowrap px-5">
                <span class="h-1.5 w-1.5 rounded-full bg-primary"></span>
                <?= e((string) $l['nama']) ?>
              </span>
          <?php endforeach;
          endfor; ?>
        </div>
      </div>
    <?php endif; ?>

    <!-- ANTREAN & MEKANIK (Asymmetric 7/5 Grid) -->
    <section class="section-space border-b border-line bg-base" id="antrean">
      <div class="container-fluent grid gap-10 md:grid-cols-12">
        <div class="reveal md:col-span-7">
          <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--secondary-text);">Pantauan Langsung</p>
          <h2 class="h2-fluent mt-1.5 text-ink">Antrean bengkel sekarang</h2>
          <p class="mt-1.5 text-sm text-muted">Diperbarui otomatis tiap 30 detik. Kuota harian: <span class="font-mono font-medium text-ink"><?= (int) $cfgBengkel['kuota_harian'] ?></span> unit.</p>

          <dl class="mt-6 grid grid-cols-2 gap-4">
            <div class="fluent-card col-span-2 flex items-center justify-between border-l-4 p-5" style="border-left-color: var(--secondary);">
              <div>
                <dt class="text-xs font-medium text-muted uppercase">Perkiraan tunggu</dt>
                <dd class="mt-1 font-mono text-3xl font-bold tabular-nums text-ink" id="antre-estimasi"><?= $antre['menunggu'] * 20 ?> mnt</dd>
              </div>
              <span class="flex h-11 w-11 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);"><?= ikon('gauge', 'h-5 w-5') ?></span>
            </div>
            <div class="fluent-card border-t-2 p-4" style="border-top-color: var(--warning);">
              <dt class="flex items-center justify-between text-xs font-medium text-muted">Menunggu <span style="color: var(--warning-text);"><?= ikon('clock') ?></span></dt>
              <dd class="mt-2 font-mono text-2xl font-bold tabular-nums text-ink" id="antre-menunggu"><?= $antre['menunggu'] ?></dd>
            </div>
            <div class="fluent-card border-t-2 p-4" style="border-top-color: var(--primary);">
              <dt class="flex items-center justify-between text-xs font-medium text-muted">Dikerjakan <span style="color: var(--primary-text);"><?= ikon('wrench') ?></span></dt>
              <dd class="mt-2 font-mono text-2xl font-bold tabular-nums text-ink" id="antre-dikerjakan"><?= $antre['dikerjakan'] ?></dd>
            </div>
          </dl>

          <form method="get" action="../../index.php#cek-status" class="fluent-card mt-5 p-5">
            <label for="q" class="block text-sm font-medium text-ink">Cek status kendaraan lain</label>
            <div class="mt-2 flex flex-col gap-2.5 sm:flex-row">
              <input id="q" name="q" required minlength="3" maxlength="30" placeholder="Kode booking atau plat nomor" class="fluent-input font-mono">
              <button type="submit" class="btn-primary shrink-0 px-5"><?= ikon('gauge') ?><span>Cek</span></button>
            </div>
          </form>
        </div>

        <div class="reveal md:col-span-5" style="--d:80ms">
          <?php if ($mekanikList !== []): ?>
            <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Tim Aktif</p>
            <h3 class="mt-1.5 text-lg font-bold text-ink">Mekanik bertugas</h3>
            <ul class="mt-5 grid grid-cols-2 gap-3.5">
              <?php foreach ($mekanikList as $mk): ?>
                <li class="fluent-card fluent-card-hover p-4">
                  <span class="flex h-10 w-10 items-center justify-center rounded-sm bg-primary font-mono text-sm font-bold text-white">
                    <?= e(strtoupper(mb_substr((string) $mk['nama'], 0, 1))) ?>
                  </span>
                  <p class="mt-3 text-sm font-semibold text-ink"><?= e((string) $mk['nama']) ?></p>
                  <p class="text-xs text-muted"><?= e((string) ($mk['spesialisasi'] ?? 'Umum')) ?></p>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- SERVIS AKTIF (Asymmetric 5/7) -->
    <section class="section-space border-b border-line bg-surface" id="aktif">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Status Pengerjaan</p>
          <h2 class="h2-fluent mt-1.5 text-ink">Servis Anda saat ini</h2>
          <p class="mt-1.5 text-sm text-muted">Tiket, tahapan pengerjaan, dan catatan mekanik.</p>
        </div>

        <div class="mt-8 grid gap-6 md:grid-cols-12">
          <!-- Ticket Card -->
          <div class="reveal fluent-card flex flex-col border-l-4 p-6 md:col-span-5" style="border-left-color: var(--primary);">
            <?php if ($servisAktif): ?>
              <div class="flex items-center justify-between gap-2">
                <h3 class="text-base font-semibold text-ink">Tiket servis</h3>
                <span class="badge <?= statusBadge($statusKini) ?>"><?= e($statusKini) ?></span>
              </div>
              <p class="mt-3 inline-flex self-start rounded-sm bg-subtle px-3 py-1 font-mono text-xl font-bold text-ink"><?= e((string) $servisAktif['plat_nomor']) ?></p>
              <dl class="mt-4 space-y-2 text-sm text-ink-secondary">
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('moto') ?></span>
                  <dd><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?></dd>
                </div>
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('receipt') ?></span>
                  <dd>Kode <span class="font-mono font-medium text-ink"><?= e((string) $servisAktif['kode_booking']) ?></span></dd>
                </div>
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('calendar') ?></span>
                  <dd class="font-mono text-xs"><?= date('d-m-Y', strtotime((string) $servisAktif['tanggal'])) ?> &middot; <?= e(substr((string) $servisAktif['jam'], 0, 5)) ?> WIB</dd>
                </div>
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('wrench') ?></span>
                  <dd><?= e((string) $servisAktif['layanan']) ?></dd>
                </div>
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('user') ?></span>
                  <dd>Mekanik: <?= !empty($servisAktif['nama_mekanik']) ? e((string) $servisAktif['nama_mekanik']) : 'Menunggu penugasan' ?></dd>
                </div>
              </dl>
              <div class="mt-auto pt-5">
                <div class="mb-1.5 flex items-center justify-between text-xs">
                  <span class="text-muted">Progres</span>
                  <span class="font-mono font-semibold text-ink"><?= $persenAktif ?>%</span>
                </div>
                <div class="h-1.5 overflow-hidden rounded-sm bg-subtle">
                  <div class="meter-fill meter-anim h-full w-full rounded-sm bg-primary" style="--p:<?= $persenAktif / 100 ?>;"></div>
                </div>
              </div>
            <?php else: ?>
              <h3 class="text-base font-semibold text-ink">Tidak ada servis aktif</h3>
              <p class="mt-2 text-sm text-muted">Jadwalkan servis rutin, ganti oli, atau cek keluhan motor Anda.</p>
              <dl class="mt-4 space-y-2 text-sm text-ink-secondary">
                <div class="flex items-center gap-2.5"><span style="color: var(--primary-text);"><?= ikon('clock') ?></span>
                  <dd>Jam layanan <span class="font-mono"><?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</span></dd>
                </div>
                <?php if ($urutJadwal !== []): ?>
                  <div class="flex items-center gap-2.5"><span style="color: var(--warning-text);"><?= ikon('calendar') ?></span>
                    <dd>Paling mendesak: <span class="font-mono font-medium text-ink"><?= e((string) ($urutJadwal[0]['m']['plat_nomor'] ?? '')) ?></span>, <?= e($labelSisa($urutJadwal[0]['sisa'])) ?></dd>
                  </div>
                <?php endif; ?>
              </dl>
              <a href="booking.php" class="btn-primary mt-6 self-start"><?= ikon('calendar') ?><span>Buat booking baru</span></a>
            <?php endif; ?>
          </div>

          <!-- Progress Timeline -->
          <div class="reveal fluent-card p-6 md:col-span-7" style="--d:80ms">
            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-4">
              <h3 class="flex items-center gap-2 text-base font-semibold text-ink"><span style="color: var(--primary-text);"><?= ikon('gauge') ?></span>Progres servis aktif</h3>
              <?php if ($servisAktif): ?><span class="font-mono text-xs text-muted">Kode <?= e((string) $servisAktif['kode_booking']) ?></span><?php endif; ?>
            </div>
            <?php if ($servisAktif): ?>
              <p class="mt-4 text-sm font-medium text-ink"><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?> &middot; <span class="font-mono"><?= e((string) $servisAktif['plat_nomor']) ?></span></p>
              <ol class="mt-6 grid grid-cols-2 gap-4 sm:grid-cols-4" aria-label="Tahap <?= $stepAktif ?> dari 4">
                <?php foreach ([1 => ['Menunggu', 'clock'], 2 => ['Dikerjakan', 'wrench'], 3 => ['Sparepart', 'box'], 4 => ['Selesai', 'check']] as $idx => [$lbl, $ik]):
                  $done = $stepAktif >= $idx;
                  $curr = $stepAktif === $idx;
                ?>
                  <li class="flex flex-col items-center gap-2 rounded-sm border p-3 text-center text-xs <?= $curr ? 'border-primary font-semibold text-ink' : ($done ? 'border-line font-medium text-ink' : 'border-line text-muted') ?>" style="background-color: <?= $curr ? 'var(--primary-soft)' : ($done ? 'var(--surface-subtle)' : 'var(--surface-card)') ?>;" <?= $curr ? 'aria-current="step"' : '' ?>>
                    <span class="flex h-9 w-9 items-center justify-center rounded-sm" style="background-color: <?= $curr ? 'var(--primary)' : ($done ? 'var(--success-soft)' : 'var(--surface-subtle)') ?>; color: <?= $curr ? '#FFFFFF' : ($done ? 'var(--success-text)' : 'var(--text-muted)') ?>;"><?= ikon($ik) ?></span>
                    <span><?= $lbl ?></span>
                  </li>
                <?php endforeach; ?>
              </ol>
              <p class="mt-6 flex items-start gap-2.5 rounded-sm border border-line bg-subtle p-4 text-sm text-ink-secondary">
                <span class="mt-0.5" style="color: var(--primary-text);"><?= ikon('wrench') ?></span>
                <span><strong class="font-semibold text-ink">Catatan:</strong> <?= !empty($servisAktif['catatan_mekanik']) ? e((string) $servisAktif['catatan_mekanik']) : 'Layanan: ' . e((string) $servisAktif['layanan']) ?></span>
              </p>
            <?php else: ?>
              <div class="flex flex-col items-start justify-center py-10 text-sm text-muted">
                <p>Belum ada servis aktif saat ini.</p>
                <a href="booking.php" class="mt-2 font-semibold underline underline-offset-4" style="color: var(--primary-text);">Booking sekarang</a>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </section>

    <!-- KEUNGGULAN (4-Col / 2x2 Responsive Grid) -->
    <section class="section-space border-b border-line bg-base" id="unggul">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Kenapa servis rutin itu penting</h2>
          <p class="mt-1.5 text-sm text-muted">Perawatan kecil yang teratur mencegah kerusakan besar.</p>
        </div>
        <div class="mt-8 grid gap-5 sm:grid-cols-2 lg:grid-cols-4">
          <?php foreach (
            [
              ['gauge', 'Bensin lebih hemat', 'Filter udara bersih, busi sehat, dan tekanan ban pas membantu konsumsi bahan bakar tetap wajar.', 'primary'],
              ['check', 'Berkendara lebih aman', 'Rem, ban, dan lampu yang diperiksa berkala mengurangi risiko di jalan.', 'success'],
              ['wrench', 'Mesin lebih awet', 'Oli yang diganti tepat waktu mengurangi gesekan dan panas berlebih.', 'secondary'],
              ['wallet', 'Biaya lebih terkendali', 'Gejala yang ditangani sejak awal biasanya lebih murah daripada menunggu rusak.', 'purple'],
            ] as $i => [$ik, $jd, $ket, $tone]
          ): ?>
            <article class="reveal fluent-card fluent-card-hover p-5" style="--d:<?= $i * 60 ?>ms">
              <span class="flex h-10 w-10 items-center justify-center rounded-sm" style="background-color: var(--<?= $tone ?>-soft); color: var(--<?= $tone ?>-text);"><?= ikon($ik, 'h-5 w-5') ?></span>
              <h3 class="mt-4 text-sm font-semibold text-ink"><?= $jd ?></h3>
              <p class="mt-1.5 text-xs leading-relaxed text-muted"><?= $ket ?></p>
            </article>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- JADWAL PERAWATAN -->
    <section class="section-space border-b border-line bg-surface" id="perawatan">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Jadwal perawatan</h2>
          <p class="mt-1.5 text-sm text-muted">Acuan bengkel: servis tiap <span class="font-mono font-medium text-ink"><?= $intervalBln ?> bulan</span>, ganti oli tiap <span class="font-mono font-medium text-ink"><?= number_format($intervalKm, 0, ',', '.') ?> km</span>.</p>
        </div>

        <?php if ($urutJadwal === []): ?>
          <p class="fluent-card mt-6 p-6 text-sm text-muted">Tambahkan motor untuk melihat estimasi jatuh tempo servis.</p>
        <?php else: ?>
          <ul class="mt-8 grid gap-5 md:grid-cols-2">
            <?php foreach (array_slice($urutJadwal, 0, 4) as $j): $m = $j['m'];
              $barColor = $j['sisa'] !== null && $j['sisa'] < 0 ? 'var(--danger)' : ($j['porsi'] >= .8 ? 'var(--warning)' : 'var(--success)');
              $badgeCls = $j['sisa'] !== null && $j['sisa'] < 0 ? 'badge-danger' : ($j['porsi'] >= .8 ? 'badge-warning' : 'badge-success');
            ?>
              <li class="reveal fluent-card flex gap-4 p-5">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><?= ikon('moto', 'h-5 w-5') ?></span>
                <div class="min-w-0 flex-1">
                  <div class="flex flex-wrap items-center justify-between gap-2">
                    <strong class="text-sm font-semibold text-ink"><?= e((string) ($m['merk'] . ' ' . $m['tipe'])) ?></strong>
                    <span class="badge <?= $badgeCls ?>"><?= e($labelSisa($j['sisa'])) ?></span>
                  </div>
                  <p class="mt-1 text-xs text-muted"><?= $j['tempo'] ? 'Estimasi ' . date('d-m-Y', $j['tempo']) : 'Segera dijadwalkan' ?> &middot; Odometer <span class="font-mono"><?= number_format((int) ($m['odometer'] ?? 0), 0, ',', '.') ?> km</span></p>
                  <?php if ($j['tempo']): ?>
                    <div class="mt-3 h-1.5 overflow-hidden rounded-sm bg-subtle">
                      <div class="meter-fill meter-anim h-full w-full rounded-sm" style="--p:<?= round($j['porsi'], 3) ?>; background-color: <?= $barColor ?>;"></div>
                    </div>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <!-- MOTOR SAYA (2-Col Garage) -->
    <section id="motor" class="section-space border-b border-line bg-base">
      <div class="container-fluent">
        <div class="reveal flex flex-col justify-between gap-4 md:flex-row md:items-end">
          <div>
            <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Garasi Akun</p>
            <h2 class="h2-fluent mt-1.5 text-ink">Motor saya</h2>
          </div>
          <div class="flex flex-col gap-2.5 sm:flex-row sm:items-end">
            <div>
              <label for="filter-motor" class="block text-xs font-medium text-muted">Cari motor</label>
              <input id="filter-motor" type="search" placeholder="Plat atau tipe..." class="fluent-input mt-1 w-full sm:w-56">
            </div>
            <a href="profil.php#tambah-motor" class="btn-primary"><?= ikon('plus') ?><span>Tambah</span></a>
          </div>
        </div>

        <?php if ($motors === []): ?>
          <div class="fluent-card mt-8 p-10 text-center">
            <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-sm bg-subtle text-muted"><?= ikon('moto', 'h-6 w-6') ?></span>
            <p class="mt-3 text-sm font-medium text-ink">Belum ada motor terdaftar</p>
            <a href="profil.php#tambah-motor" class="btn-primary mt-4">Tambah motor sekarang</a>
          </div>
        <?php else: ?>
          <div class="mt-8 grid gap-5 md:grid-cols-2">
            <?php foreach ($motors as $idx => $m): $j = $jadwal[(int) $m['id']]; ?>
              <article class="reveal motor-card fluent-card fluent-card-hover flex flex-col justify-between gap-5 p-6" style="--d:<?= ($idx % 2) * 70 ?>ms" data-motor="<?= e(strtolower(($m['merk'] ?? '') . ' ' . ($m['tipe'] ?? '') . ' ' . ($m['plat_nomor'] ?? ''))) ?>">
                <div class="flex items-start justify-between gap-3">
                  <div class="flex items-center gap-3.5">
                    <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);"><?= ikon('moto', 'h-5 w-5') ?></span>
                    <div>
                      <h3 class="text-base font-semibold text-ink"><?= e((string) ($m['merk'] . ' ' . $m['tipe'])) ?></h3>
                      <p class="font-mono text-xs text-muted"><?= e((string) $m['plat_nomor']) ?></p>
                    </div>
                  </div>
                  <span class="badge <?= $j['sisa'] !== null && $j['sisa'] < 0 ? 'badge-danger' : 'badge-secondary' ?>"><?= e($labelSisa($j['sisa'])) ?></span>
                </div>
                <dl class="grid grid-cols-2 gap-3 border-y border-line py-3 text-xs">
                  <div>
                    <dt class="text-muted">Odometer</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink"><?= number_format((int) ($m['odometer'] ?? 0), 0, ',', '.') ?> km</dd>
                  </div>
                  <div>
                    <dt class="text-muted">Servis terakhir</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink"><?= !empty($m['servis_terakhir']) ? date('d-m-Y', strtotime((string) $m['servis_terakhir'])) : 'Belum ada' ?></dd>
                  </div>
                </dl>
                <a href="booking.php?motor=<?= (int) $m['id'] ?>" class="btn-primary w-full"><?= ikon('calendar') ?><span>Booking motor ini</span></a>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- LAYANAN DAN HARGA (2-Col Grid) -->
    <section class="section-space border-b border-line bg-surface" id="layanan">
      <div class="container-fluent">
        <div class="reveal flex flex-col justify-between gap-4 md:flex-row md:items-end">
          <div>
            <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Katalog Bengkel</p>
            <h2 class="h2-fluent mt-1.5 text-ink">Layanan dan harga</h2>
            <p class="mt-1 text-sm text-muted">Pilih layanan untuk langsung menghitung estimasi biaya dan durasi.</p>
          </div>
          <div class="flex flex-col gap-2.5 sm:flex-row sm:items-end">
            <div>
              <label for="cari-layanan" class="block text-xs font-medium text-muted">Cari layanan</label>
              <input id="cari-layanan" type="search" placeholder="Cari layanan..." class="fluent-input mt-1 w-full sm:w-56">
            </div>
            <button type="button" class="btn-ghost" id="urut-harga"><?= ikon('wallet') ?><span>Urutkan harga</span></button>
          </div>
        </div>

        <?php if ($daftarLayanan === []): ?>
          <p class="fluent-card mt-8 p-8 text-sm text-muted">Belum ada layanan aktif.</p>
        <?php else: ?>
          <div class="mt-8 grid gap-5 md:grid-cols-2">
            <?php foreach ($daftarLayanan as $i => $l): ?>
              <article class="reveal layanan fluent-card fluent-card-hover flex flex-col justify-between gap-4 p-6 sm:flex-row sm:items-center" style="--d:<?= ($i % 2) * 60 ?>ms" data-i="<?= $i ?>" data-cari="<?= e(strtolower($l['nama'] . ' ' . $l['deskripsi'])) ?>" data-harga="<?= (float) $l['harga'] ?>">
                <div class="flex gap-4">
                  <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><?= ikon(['wrench', 'gauge', 'box'][$i % 3], 'h-5 w-5') ?></span>
                  <div>
                    <h3 class="text-base font-semibold text-ink"><?= e((string) $l['nama']) ?></h3>
                    <p class="mt-0.5 text-xs text-muted"><?= e((string) $l['deskripsi']) ?></p>
                    <?php if ((int) $l['durasi'] > 0): ?><p class="mt-1.5 font-mono text-xs text-muted">± <?= (int) $l['durasi'] ?> menit</p><?php endif; ?>
                  </div>
                </div>
                <div class="flex shrink-0 items-center justify-between gap-3 border-t border-line pt-3 sm:flex-col sm:items-end sm:border-t-0 sm:pt-0">
                  <strong class="font-mono text-lg font-bold tabular-nums text-ink"><?= e(rupiah((float) $l['harga'])) ?></strong>
                  <div class="flex gap-2">
                    <button type="button" class="tambah btn-ghost px-3 py-1.5 text-xs" aria-pressed="false" data-i="<?= $i ?>"><?= ikon('plus', 'h-3.5 w-3.5') ?><span>Hitung</span></button>
                    <a class="btn-primary px-3 py-1.5 text-xs" href="booking.php?layanan=<?= rawurlencode((string) $l['nama']) ?>">Booking</a>
                  </div>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
          <div id="layanan-kosong" class="fluent-card mt-6 p-10 text-center" hidden>
            <p class="text-sm font-medium text-ink">Tidak ada layanan yang cocok.</p>
            <p class="mt-1 text-xs text-muted">Coba ubah kata kunci pencarian.</p>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <!-- KALKULATOR ESTIMASI (Dark Charcoal Fluent Band, 7/5 Asymmetric) -->
    <section class="dark-band-ambient section-space text-[#F2F2F2]" id="estimasi">
      <div class="container-fluent grid gap-8 md:grid-cols-12">
        <div class="reveal md:col-span-7">
          <p class="text-xs font-medium tracking-wider text-[#5AAFF2] uppercase">Simulasi Biaya</p>
          <h2 class="h2-fluent mt-1.5 text-[#FFFFFF]">Kalkulator estimasi</h2>
          <p class="mt-1.5 text-sm text-[#CCCCCC]">Centang layanan untuk melihat perkiraan total biaya dan waktu pengerjaan.</p>
          <div class="mt-6 grid gap-3 sm:grid-cols-2">
            <?php foreach ($daftarLayanan as $i => $l): ?>
              <label class="flex cursor-pointer items-center gap-3 rounded-sm border border-white/15 bg-white/5 px-4 py-3 text-sm transition-colors hover:bg-white/10 has-[:checked]:border-[#0078D4] has-[:checked]:bg-[#0078D4]/20">
                <input type="checkbox" class="calc h-4 w-4 accent-[#0078D4]" data-i="<?= $i ?>" data-nama="<?= e((string) $l['nama']) ?>" data-harga="<?= (float) $l['harga'] ?>" data-durasi="<?= (int) $l['durasi'] ?>">
                <span class="flex-1 text-[#F2F2F2]"><?= e((string) $l['nama']) ?></span>
                <em class="font-mono text-xs not-italic text-[#CCCCCC]"><?= e(rupiah((float) $l['harga'])) ?></em>
              </label>
            <?php endforeach; ?>
            <?php if ($daftarLayanan === []): ?><p class="text-sm text-[#CCCCCC]">Belum ada layanan untuk dihitung.</p><?php endif; ?>
          </div>
        </div>

        <div class="reveal md:col-span-5" style="--d:80ms">
          <div class="sticky top-24 rounded-md border border-white/15 bg-surface p-6 text-ink shadow-hover" aria-live="polite">
            <h3 class="text-base font-semibold text-ink">Perkiraan Anda</h3>
            <ul id="struk-isi" class="mt-4 divide-y divide-line text-sm">
              <li class="py-2 text-muted">Belum ada layanan dipilih.</li>
            </ul>
            <div class="mt-4 flex items-center justify-between border-t border-line-strong pt-4">
              <span class="text-sm font-semibold text-ink">Total estimasi</span>
              <span class="font-mono text-xl font-bold tabular-nums" style="color: var(--primary-text);" id="calc-total">Rp0</span>
            </div>
            <p class="mt-1 font-mono text-xs text-muted" id="calc-durasi">Estimasi waktu: 0 menit</p>
            <div class="mt-5 flex flex-wrap gap-2.5">
              <a href="booking.php" class="btn-primary flex-1"><?= ikon('calendar') ?><span>Lanjut booking</span></a>
              <?php if ($waDigits !== ''): ?>
                <a class="btn-ghost flex-1" target="_blank" rel="noopener noreferrer" href="<?= e('https://wa.me/' . $waDigits . '?text=' . rawurlencode('Halo ' . $cfgBengkel['nama_bengkel'] . ', saya ingin bertanya tentang servis motor.')) ?>">WhatsApp</a>
              <?php endif; ?>
            </div>
          </div>
        </div>
      </div>
    </section>

    <!-- RIWAYAT & NOTIFIKASI (Asymmetric 7/5) -->
    <section class="section-space border-b border-line bg-base" id="riwayat">
      <div class="container-fluent grid gap-8 lg:grid-cols-12">
        <div class="reveal fluent-card p-6 lg:col-span-7">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <h2 class="flex items-center gap-2 text-lg font-bold text-ink"><span style="color: var(--primary-text);"><?= ikon('receipt', 'h-5 w-5') ?></span>Riwayat &amp; nota terakhir</h2>
            <a href="riwayat.php" class="btn-ghost px-3 py-1.5 text-xs">Lihat semua</a>
          </div>

          <?php if ($riwayat === []): ?>
            <p class="py-8 text-sm text-muted">Belum ada riwayat servis atau nota digital.</p>
          <?php else: ?>
            <ul class="mt-6 flex h-32 items-end gap-3 border-b border-line pb-2" aria-label="Biaya <?= count($grafik) ?> nota terakhir">
              <?php foreach ($grafik as $idx => $r):
                $ratio = round((int) $r['total_biaya'] / $maksGrafik, 3);
                $isLast = $idx === count($grafik) - 1;
              ?>
                <li class="flex h-full flex-1 flex-col items-center justify-end gap-1" title="<?= e((string) $r['kode_nota']) ?>: <?= e(rupiah((int) $r['total_biaya'])) ?>">
                  <span class="font-mono text-[10px] text-muted"><?= number_format((int) $r['total_biaya'] / 1000, 0, ',', '.') ?>rb</span>
                  <div class="bar-fill w-full max-w-[44px] rounded-t-sm" style="--p:<?= max(0.08, $ratio) ?>; height: 84px; background-color: <?= $isLast ? 'var(--primary)' : 'var(--border-strong)' ?>;"></div>
                </li>
              <?php endforeach; ?>
            </ul>

            <ul class="mt-4 divide-y divide-line">
              <?php foreach ($riwayat as $r): $jumlahItem = count($invoiceItems[(int) $r['id']] ?? []); ?>
                <li class="flex flex-wrap items-center gap-3 py-3.5">
                  <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><?= ikon('receipt') ?></span>
                  <div class="min-w-0 flex-1">
                    <p class="text-sm font-semibold text-ink"><?= e((string) $r['ringkasan_layanan']) ?></p>
                    <p class="text-xs text-muted"><?= e((string) ($r['merk'] . ' ' . $r['tipe'])) ?> &middot; <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'menunggu bayar' ?><?= $jumlahItem > 0 ? ' &middot; ' . $jumlahItem . ' item' : '' ?></p>
                  </div>
                  <strong class="font-mono text-sm font-bold text-ink"><?= e(rupiah((int) $r['total_biaya'])) ?></strong>
                  <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-nota="<?= e((string) $r['kode_nota']) ?>">Rincian</button>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>

        <div class="reveal fluent-card scroll-mt-24 p-6 lg:col-span-5" id="notifikasi" style="--d:80ms">
          <div class="flex flex-wrap items-center justify-between gap-3 border-b border-line pb-4">
            <h2 class="flex items-center gap-2 text-lg font-bold text-ink"><span style="color: var(--primary-text);"><?= ikon('bell', 'h-5 w-5') ?></span>Notifikasi</h2>
            <?php if ($jumlahNotif > 0): ?><span class="badge badge-warning"><?= $jumlahNotif ?> belum dibaca</span><?php endif; ?>
          </div>
          <?php if ($notifikasiList === []): ?>
            <p class="py-8 text-sm text-muted">Belum ada notifikasi baru.</p>
          <?php else: ?>
            <ul class="mt-2 divide-y divide-line">
              <?php foreach ($notifikasiList as $n): $biaya = ($n['tipe'] ?? '') === 'konfirmasi_biaya'; ?>
                <li class="flex gap-3 py-3.5 <?= empty($n['sudah_dibaca']) ? 'border-l-2 border-primary pl-3' : '' ?>">
                  <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><?= ikon($biaya ? 'wallet' : 'bell') ?></span>
                  <div class="min-w-0 flex-1 text-sm">
                    <p class="font-semibold text-ink"><?= e((string) $n['judul']) ?></p>
                    <p class="mt-0.5 text-xs text-ink-secondary"><?= e((string) $n['pesan']) ?></p>
                    <?php if (!empty($n['created_at'])): ?><p class="mt-1 font-mono text-[11px] text-muted"><?= date('d-m-Y H:i', strtotime((string) $n['created_at'])) ?></p><?php endif; ?>
                    <?php if ($biaya): ?>
                      <?php if (($n['status_konfirmasi'] ?? 'pending') === 'pending'): ?>
                        <div class="konfirmasi mt-2.5 flex gap-2">
                          <button type="button" class="btn-primary px-3 py-1.5 text-xs" data-notif-id="<?= (int) $n['id'] ?>" data-jawab="disetujui"><?= ikon('check', 'h-3.5 w-3.5') ?><span>Setujui</span></button>
                          <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-notif-id="<?= (int) $n['id'] ?>" data-jawab="ditolak">Tolak</button>
                        </div>
                      <?php else: ?>
                        <p class="mt-2 text-xs font-semibold text-ink">Biaya telah <?= e((string) $n['status_konfirmasi']) ?>.</p>
                      <?php endif; ?>
                    <?php endif; ?>
                  </div>
                </li>
              <?php endforeach; ?>
            </ul>
          <?php endif; ?>
        </div>
      </div>
    </section>

    <!-- ALUR SERVIS (5 Steps) -->
    <section class="dark-band-ambient section-space text-[#F2F2F2]" id="alur">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-[#FFFFFF]">Dari booking sampai nota</h2>
          <p class="mt-1.5 text-sm text-[#CCCCCC]">Alur servis dari awal sampai selesai.</p>
        </div>
        <ol class="jalur mt-8 grid gap-4 md:grid-cols-5">
          <?php foreach (
            [
              ['calendar', 'Booking', 'Pilih motor, layanan, tanggal, dan jam.'],
              ['clock', 'Menunggu', 'Booking tercatat dan menunggu giliran.'],
              ['wrench', 'Dikerjakan', 'Mekanik menangani motor Anda.'],
              ['box', 'Sparepart', 'Status berubah bila menunggu suku cadang.'],
              ['receipt', 'Selesai', 'Rincian biaya tersimpan sebagai nota.'],
            ] as $i => [$ik, $jd, $ket]
          ): ?>
            <li class="jalur-item reveal cursor-pointer rounded-sm border border-white/15 bg-white/5 p-5 transition-colors" style="--d:<?= $i * 60 ?>ms" tabindex="0">
              <span class="flex h-9 w-9 items-center justify-center rounded-sm bg-white/10 text-[#6FB9F5]"><?= ikon($ik) ?></span>
              <h3 class="mt-4 text-sm font-semibold text-[#FFFFFF]"><?= $jd ?></h3>
              <p class="mt-1 text-xs leading-relaxed text-[#CCCCCC]"><?= $ket ?></p>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
    </section>

    <!-- KENALI BAGIAN MOTOR -->
    <?php
    $bagianMotor = [
      'oli'   => ['Oli mesin', 'Melumasi, mendinginkan, dan membersihkan bagian dalam mesin.', 'Suara mesin kasar, oli hitam pekat, atau volumenya berkurang.', 'Cek volume lewat dipstick saat motor tegak. Ganti sesuai jarak acuan.'],
      'rem'   => ['Rem', 'Memperlambat dan menghentikan motor.', 'Berdecit, tuas terasa dalam, atau pengereman bergetar.', 'Periksa kampas tiap servis. Minyak rem umumnya diganti tiap 2 tahun.'],
      'ban'   => ['Ban', 'Satu-satunya bagian motor yang menyentuh jalan.', 'Retak, benjol, atau alur sudah rata dengan penanda keausan (TWI).', 'Cek tekanan angin saat ban dingin, minimal 2 minggu sekali.'],
      'cvt'   => ['CVT atau rantai', 'Menyalurkan tenaga mesin ke roda belakang.', 'Tarikan tersendat, bergetar saat mulai jalan, atau rantai berisik.', 'Bersihkan CVT berkala. Lumasi rantai tiap 500 sampai 1.000 km.'],
      'aki'   => ['Aki', 'Sumber listrik untuk starter, lampu, dan klakson.', 'Starter lemah, klakson sember, atau lampu redup.', 'Jaga terminal tetap bersih. Panaskan atau pakai motor secara teratur.'],
      'lampu' => ['Lampu', 'Membuat Anda melihat dan terlihat.', 'Lampu redup, berkedip tidak normal, atau sein mati.', 'Cek lampu depan, rem, dan sein sebelum berangkat.'],
    ];
    ?>
    <section class="section-space border-b border-line bg-surface" id="bagian">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Kenali bagian motor Anda</h2>
          <p class="mt-1.5 text-sm text-muted">Pilih bagian untuk melihat fungsi, tanda masalah, dan cara merawatnya.</p>
        </div>
        <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Bagian motor">
          <?php foreach ($bagianMotor as $k => $b): ?>
            <button type="button" class="btn-ghost px-3.5 py-2 text-xs" data-bag="<?= $k ?>" aria-pressed="<?= $k === 'oli' ? 'true' : 'false' ?>"><?= ikon(['cvt' => 'gir'][$k] ?? $k) ?><span><?= $b[0] ?></span></button>
          <?php endforeach; ?>
        </div>
        <?php foreach ($bagianMotor as $k => [$nm, $fungsi, $tanda, $rawat]): ?>
          <div class="isi-tab fluent-card mt-5 grid gap-6 bg-subtle p-6 md:grid-cols-12" id="bag-<?= $k ?>" <?= $k === 'oli' ? '' : 'hidden' ?>>
            <div class="md:col-span-5">
              <h3 class="text-lg font-bold text-ink"><?= $nm ?></h3>
              <p class="mt-2 flex items-start gap-2.5 text-sm text-ink-secondary"><span class="mt-0.5" style="color: var(--primary-text);"><?= ikon('info') ?></span><span><strong class="font-semibold text-ink">Fungsi:</strong> <?= $fungsi ?></span></p>
            </div>
            <div class="space-y-4 md:col-span-7">
              <p class="flex items-start gap-2.5 text-sm text-ink-secondary"><span class="mt-0.5" style="color: var(--warning-text);"><?= ikon('awas') ?></span><span><strong class="font-semibold text-ink">Tanda perlu diperiksa:</strong> <?= $tanda ?></span></p>
              <p class="flex items-start gap-2.5 text-sm text-ink-secondary"><span class="mt-0.5" style="color: var(--success-text);"><?= ikon('wrench') ?></span><span><strong class="font-semibold text-ink">Perawatan:</strong> <?= $rawat ?></span></p>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- PERAWATAN MENURUT JARAK TEMPUH -->
    <section class="section-space border-b border-line bg-base" id="kilometer">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Perawatan menurut jarak tempuh</h2>
          <p class="mt-1.5 text-sm text-muted">Panduan umum. Untuk jadwal pasti, ikuti buku manual motor Anda.</p>
        </div>
        <div class="mt-6 flex flex-wrap gap-2" role="group" aria-label="Jarak tempuh">
          <?php foreach (['2.500', '8.000', '12.000', '24.000'] as $i => $kmv): ?>
            <button type="button" class="btn-ghost font-mono text-xs" data-jarak="<?= $i ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>">± <?= $kmv ?> km</button>
          <?php endforeach; ?>
        </div>
        <ul id="km-daftar" aria-live="polite" class="mt-6 grid gap-3 sm:grid-cols-2">
          <li class="fluent-card border-l-4 p-4 text-sm font-medium text-ink" style="border-left-color: var(--primary);">Ganti oli mesin</li>
          <li class="fluent-card border-l-4 p-4 text-sm font-medium text-ink" style="border-left-color: var(--primary);">Cek tekanan dan kondisi ban</li>
          <li class="fluent-card border-l-4 p-4 text-sm font-medium text-ink" style="border-left-color: var(--primary);">Cek rem dan lampu</li>
        </ul>
      </div>
    </section>

    <!-- ALAT INTERAKTIF: GEJALA & SISA OLI (7/5 Asymmetric) -->
    <section class="section-space border-b border-line bg-surface" id="alat">
      <div class="container-fluent grid gap-6 md:grid-cols-12">
        <div class="reveal fluent-card p-6 md:col-span-7">
          <h2 class="text-xl font-bold text-ink">Cek gejala motor</h2>
          <p class="mt-1 text-sm text-muted">Panduan umum, bukan diagnosis. Mekanik tetap perlu memeriksa langsung.</p>
          <div class="mt-4 flex flex-wrap gap-2" role="group" aria-label="Pilih gejala">
            <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-gejala="0" aria-pressed="true">Susah hidup</button>
            <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-gejala="1" aria-pressed="false">Rem berdecit</button>
            <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-gejala="2" aria-pressed="false">Tarikan berat</button>
            <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-gejala="3" aria-pressed="false">Motor bergetar</button>
            <button type="button" class="btn-ghost px-3 py-1.5 text-xs" data-gejala="4" aria-pressed="false">Mesin cepat panas</button>
          </div>
          <ul id="hasil-gejala" aria-live="polite" class="mt-5 space-y-2">
            <li class="flex items-center gap-2.5 rounded-sm border border-line bg-subtle px-4 py-2.5 text-sm text-ink"><span class="h-1.5 w-1.5 rounded-full bg-primary"></span>Aki dan sambungan kabelnya</li>
            <li class="flex items-center gap-2.5 rounded-sm border border-line bg-subtle px-4 py-2.5 text-sm text-ink"><span class="h-1.5 w-1.5 rounded-full bg-primary"></span>Busi</li>
            <li class="flex items-center gap-2.5 rounded-sm border border-line bg-subtle px-4 py-2.5 text-sm text-ink"><span class="h-1.5 w-1.5 rounded-full bg-primary"></span>Aliran bahan bakar</li>
          </ul>
          <a href="booking.php" class="btn-primary mt-5"><?= ikon('calendar') ?><span>Booking untuk diperiksa</span></a>
        </div>

        <div class="reveal fluent-card p-6 md:col-span-5" style="--d:80ms">
          <h2 class="text-xl font-bold text-ink">Hitung sisa jarak oli</h2>
          <p class="mt-1 text-sm text-muted">Acuan bengkel: ganti tiap <span class="font-mono font-medium text-ink"><?= number_format($intervalKm, 0, ',', '.') ?> km</span>.</p>
          <label for="km-oli" class="mt-5 block text-sm font-medium text-ink">Jarak sejak ganti oli terakhir: <strong class="font-mono" id="km-nilai">1.000 km</strong></label>
          <input type="range" id="km-oli" min="0" max="<?= (int) round($intervalKm * 1.5) ?>" step="50" value="1000" data-batas="<?= $intervalKm ?>" class="mt-2.5 w-full accent-[#0078D4]">
          <div class="relative mt-4 h-24 w-full overflow-hidden rounded-sm border border-line bg-subtle">
            <div id="drum-isi" class="bar-fill absolute inset-0" style="transform: scaleY(0.6); background-color: var(--success);"></div>
          </div>
          <p class="mt-4 font-mono text-2xl font-bold text-ink" id="km-sisa" aria-live="polite">Sisa <?= number_format(max(0, $intervalKm - 1000), 0, ',', '.') ?> km</p>
        </div>
      </div>
    </section>

    <!-- KESIAPAN PERJALANAN JAUH -->
    <section class="section-space border-b border-line bg-base" id="siap">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Cek kesiapan sebelum perjalanan jauh</h2>
          <p class="mt-1.5 text-sm text-muted">Centang item yang sudah Anda periksa.</p>
        </div>
        <div class="mt-6 h-2 overflow-hidden rounded-sm bg-subtle" role="progressbar" aria-label="Kesiapan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="siap-batang">
          <div class="meter-fill h-full w-full rounded-sm bg-primary" style="transform: scaleX(0);"></div>
        </div>
        <div class="mt-5 grid gap-3 sm:grid-cols-2">
          <?php foreach (['Oli mesin cukup dan belum lewat jadwal', 'Tekanan ban sesuai anjuran', 'Rem depan dan belakang pakem', 'Semua lampu dan klakson berfungsi', 'Rantai atau CVT terasa normal', 'Aki kuat untuk starter', 'STNK dan SIM dibawa', 'Helm dan jas hujan siap'] as $i => $c): ?>
            <label class="fluent-card flex cursor-pointer items-center gap-3 px-4 py-3 text-sm text-ink transition-colors hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-[var(--primary-soft)]">
              <input type="checkbox" class="siap-cek h-4 w-4 accent-[#0078D4]" data-i="<?= $i ?>">
              <span><?= $c ?></span>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="mt-5 flex flex-wrap items-center justify-between gap-3">
          <strong id="siap-teks" role="status" class="text-sm font-semibold text-ink">0 dari 8 sudah diperiksa</strong>
          <button type="button" class="btn-ghost px-4 py-1.5 text-xs" id="siap-ulang">Ulangi</button>
        </div>
      </div>
    </section>

    <!-- MITOS ATAU FAKTA (2x2 Grid) -->
    <section class="section-space border-b border-line bg-surface" id="mitos">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Mitos atau fakta?</h2>
          <p class="mt-1.5 text-sm text-muted">Ketuk kartu untuk melihat penjelasannya.</p>
        </div>
        <div class="mt-8 grid gap-4 md:grid-cols-2">
          <?php foreach (
            [
              ['Motor harus dipanaskan lama setiap pagi.', 'Mitos', 'Untuk motor injeksi, sekitar 30 detik sampai 1 menit umumnya cukup, lalu jalan pelan.'],
              ['Tekanan ban perlu dicek saat ban dingin.', 'Fakta', 'Ban panas membuat angka tekanan terbaca lebih tinggi.'],
              ['Oli yang menghitam pasti sudah rusak.', 'Mitos', 'Warna gelap bisa berarti oli membersihkan mesin. Jadikan jarak dan waktu ganti sebagai acuan.'],
              ['Mencampur merek ban depan dan belakang selalu berbahaya.', 'Mitos', 'Yang utama adalah ukuran, jenis, dan spesifikasi sesuai anjuran pabrikan.'],
            ] as $i => [$tanya, $jwb, $ket]
          ): ?>
            <button type="button" class="mitos reveal fluent-card fluent-card-hover min-h-[132px] p-6 text-left transition-colors" aria-pressed="false" style="--d:<?= $i * 60 ?>ms">
              <span class="depan flex flex-col gap-3">
                <span class="text-sm font-semibold text-ink"><?= $tanya ?></span>
                <span class="badge badge-primary self-start">Ketuk untuk jawaban</span>
              </span>
              <span class="belakang">
                <span class="badge <?= $jwb === 'Fakta' ? 'badge-success' : 'badge-danger' ?> self-start"><?= $jwb ?></span>
                <span class="text-sm text-ink-secondary"><?= $ket ?></span>
              </span>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </section>

    <!-- ULASAN & FORM -->
    <section class="section-space border-b border-line bg-base" id="ulasan">
      <div class="container-fluent">
        <div class="reveal flex flex-wrap items-end justify-between gap-4">
          <div>
            <h2 class="h2-fluent text-ink">Ulasan pelanggan</h2>
            <p class="mt-1 text-sm text-muted">Enam ulasan terbaru yang sudah dipublikasikan.</p>
          </div>
          <?php if ($daftarUlasan !== []): ?>
            <div class="flex gap-2">
              <button type="button" class="geser-ul btn-ghost h-9 w-9 p-0" data-arah="-1" aria-label="Sebelumnya"><?= ikon('chevron-l') ?></button>
              <button type="button" class="geser-ul btn-ghost h-9 w-9 p-0" data-arah="1" aria-label="Berikutnya"><?= ikon('chevron-r') ?></button>
            </div>
          <?php endif; ?>
        </div>

        <?php if ($daftarUlasan === []): ?>
          <p class="fluent-card mt-6 p-6 text-sm text-muted">Belum ada ulasan yang dipublikasikan.</p>
        <?php else: ?>
          <div class="review-strip mt-6" id="geser-ulasan" tabindex="0">
            <?php foreach ($daftarUlasan as $u): $rt = max(0, min(5, (int) ($u['rating'] ?? 5))); ?>
              <figure class="fluent-card flex flex-col gap-3 p-6">
                <?= renderStars($rt) ?>
                <blockquote class="flex-1 text-sm leading-relaxed text-ink-secondary"><?= e((string) $u['komentar']) ?></blockquote>
                <?php if (!empty($u['balasan_admin'])): ?>
                  <p class="rounded-sm border border-line bg-subtle p-3 text-xs text-ink-secondary"><strong class="font-semibold text-ink">Balasan bengkel:</strong> <?= e((string) $u['balasan_admin']) ?></p>
                <?php endif; ?>
                <figcaption class="border-t border-line pt-3 text-xs text-muted">
                  <?= e((string) ($u['nama_pelanggan'] ?? 'Pelanggan')) ?><?= !empty($u['created_at']) ? ' &middot; <span class="font-mono">' . date('d-m-Y', strtotime((string) $u['created_at'])) . '</span>' : '' ?>
                </figcaption>
              </figure>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <form id="form-ulasan" class="reveal fluent-card mt-8 grid gap-4 p-6 md:grid-cols-12" method="post" action="../../index.php#ulasan">
          <input type="hidden" name="csrf" value="<?= e((string) ($_SESSION['csrf_index'] ?? '')) ?>">
          <input type="hidden" name="aksi" value="kirim_ulasan">
          <div class="md:col-span-12">
            <h3 class="text-base font-bold text-ink">Tulis ulasan Anda</h3>
          </div>
          <div class="md:col-span-4">
            <label for="ul-nama" class="block text-sm font-medium text-ink">Nama</label>
            <input id="ul-nama" name="nama_pelanggan" required minlength="2" maxlength="120" value="<?= e($namaUser) ?>" class="fluent-input mt-1">
          </div>
          <div class="md:col-span-4">
            <label for="ul-layanan" class="block text-sm font-medium text-ink">Layanan</label>
            <select id="ul-layanan" name="layanan" class="fluent-input mt-1">
              <option value="">Umum</option>
              <?php foreach ($daftarLayanan as $l): ?><option value="<?= e((string) $l['nama']) ?>"><?= e((string) $l['nama']) ?></option><?php endforeach; ?>
            </select>
          </div>
          <fieldset class="md:col-span-4">
            <legend class="block text-sm font-medium text-ink">Rating</legend>
            <div class="star-picker mt-2">
              <?php for ($n = 5; $n >= 1; $n--): ?>
                <input type="radio" name="rating" id="r<?= $n ?>" value="<?= $n ?>" <?= $n === 5 ? 'checked' : '' ?>>
                <label for="r<?= $n ?>" aria-label="<?= $n ?> bintang">
                  <svg class="h-6 w-6" viewBox="0 0 24 24" stroke-width="1.75" stroke-linejoin="round" aria-hidden="true">
                    <path d="M12 2.5 14.9 8.4l6.5.9-4.7 4.6 1.1 6.5L12 17.3l-5.8 3.1 1.1-6.5-4.7-4.6 6.5-.9L12 2.5Z" />
                  </svg>
                </label>
              <?php endfor; ?>
            </div>
          </fieldset>
          <div class="md:col-span-12">
            <label for="ul-komentar" class="block text-sm font-medium text-ink">Komentar</label>
            <textarea id="ul-komentar" name="komentar" rows="3" required minlength="8" maxlength="600" placeholder="Ceritakan pengalaman servis Anda..." class="fluent-input mt-1"></textarea>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-3 md:col-span-12">
            <p id="ul-status" role="status" class="text-xs text-muted">Ulasan tampil setelah disetujui admin.</p>
            <button type="submit" class="btn-primary">Kirim ulasan</button>
          </div>
        </form>
      </div>
    </section>

    <!-- FAQ (Asymmetric 4/8) -->
    <section class="section-space border-b border-line bg-surface" id="tanya">
      <div class="container-fluent grid gap-8 md:grid-cols-12">
        <div class="reveal md:col-span-4">
          <h2 class="h2-fluent text-ink">Pertanyaan umum</h2>
          <p class="mt-1.5 text-sm text-muted">Cara memakai halaman portal pelanggan ini.</p>
        </div>
        <div class="reveal border-t border-line md:col-span-8">
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
              <span>Bagaimana cara menyetujui biaya tambahan?</span>
              <svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg>
            </summary>
            <p class="pb-4 text-sm text-ink-secondary">Buka bagian Notifikasi, lalu pilih Setujui atau Tolak pada permintaan biaya.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
              <span>Di mana melihat rincian nota?</span>
              <svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg>
            </summary>
            <p class="pb-4 text-sm text-ink-secondary">Pada Riwayat dan nota, pilih Rincian. Dari sana nota bisa dicetak atau disimpan sebagai PDF.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
              <span>Bagaimana tanggal servis berikutnya dihitung?</span>
              <svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg>
            </summary>
            <p class="pb-4 text-sm text-ink-secondary">Dari tanggal servis terakhir motor ditambah <?= $intervalBln ?> bulan. Ini estimasi.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
              <span>Bagaimana menambah motor?</span>
              <svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg>
            </summary>
            <p class="pb-4 text-sm text-ink-secondary">Pilih Tambah motor, lalu isi datanya di halaman Profil.</p>
          </details>
        </div>
      </div>
    </section>

    <!-- JAM BUKA BENGKEL -->
    <section class="section-space bg-base" id="jam">
      <div class="container-fluent">
        <div class="reveal max-w-2xl">
          <h2 class="h2-fluent text-ink">Jam buka bengkel</h2>
          <p class="mt-1.5 text-sm text-muted"><?= $sedangBuka ? 'Sedang buka sekarang.' : 'Sedang tutup sekarang.' ?><?= !empty($cfgBengkel['alamat']) ? ' ' . e((string) $cfgBengkel['alamat']) : '' ?></p>
        </div>
        <ol class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-4 lg:grid-cols-7">
          <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $i => $h):
            $today = (int) date('N') === $i + 1;
            $tutup = $i === 6;
          ?>
            <li class="reveal fluent-card flex flex-col items-center gap-1.5 p-4 text-center <?= $today ? 'border-primary' : '' ?>" style="--d:<?= $i * 40 ?>ms; <?= $today ? 'background-color: var(--primary-soft);' : '' ?>">
              <span style="color: <?= $tutup ? 'var(--danger-text)' : ($today ? 'var(--primary-text)' : 'var(--success-text)') ?>;"><?= ikon($tutup ? 'awas' : ($today ? 'clock' : 'check'), 'h-5 w-5') ?></span>
              <strong class="text-sm font-semibold text-ink"><?= $h ?></strong>
              <span class="font-mono text-xs <?= $tutup ? 'font-medium' : 'text-muted' ?>" style="<?= $tutup ? 'color: var(--danger-text);' : '' ?>"><?= $tutup ? 'Tutup' : e($jamBukaFmt . '–' . $jamTutupFmt) ?></span>
            </li>
          <?php endforeach; ?>
        </ol>
      </div>
    </section>

    <!-- CTA -->
    <section class="pb-16 pt-2">
      <div class="container-fluent">
        <div class="reveal dark-band-ambient flex flex-wrap items-center justify-between gap-6 rounded-lg border border-white/10 p-8 text-[#F2F2F2] md:p-10">
          <div>
            <h2 class="h2-fluent text-[#FFFFFF]">Ada keluhan di motor Anda?</h2>
            <p class="mt-1.5 text-sm text-[#CCCCCC]">Pilih jadwal, lalu pantau pengerjaannya langsung dari halaman ini.</p>
          </div>
          <a href="booking.php" class="btn-primary px-6 py-3"><?= ikon('calendar') ?><span>Buat booking</span></a>
        </div>
      </div>
    </section>
  </main>

  <footer class="border-t border-line bg-surface py-7 text-xs text-muted">
    <div class="container-fluent flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
      <div class="flex items-center gap-2.5">
        <span class="flex h-7 w-7 items-center justify-center rounded-sm bg-primary text-xs font-bold text-white"><?= e($inisial) ?></span>
        <strong class="text-sm font-semibold text-ink"><?= e((string) $cfgBengkel['nama_bengkel']) ?></strong>
        <span class="font-mono">&middot; <?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</span>
      </div>
      <div class="flex flex-wrap gap-5">
        <a href="dashboard.php" class="hover:text-ink">Dashboard</a>
        <a href="booking.php" class="hover:text-ink">Booking</a>
        <a href="riwayat.php" class="hover:text-ink">Riwayat</a>
        <a href="nota.php" class="hover:text-ink">Nota</a>
        <a href="profil.php" class="hover:text-ink">Profil</a>
      </div>
    </div>
  </footer>

  <!-- Invoice Detail Dialogs (z-index: 300) -->
  <?php foreach ($riwayat as $r): $itemsNota = $invoiceItems[(int) $r['id']] ?? []; ?>
    <dialog id="<?= e((string) $r['kode_nota']) ?>">
      <div class="flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 class="text-lg font-bold text-ink">Nota <span class="font-mono"><?= e((string) $r['kode_nota']) ?></span></h2>
          <p class="text-xs text-muted"><?= e((string) $cfgBengkel['nama_bengkel']) ?> &middot; <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'belum dibayar' ?></p>
        </div>
        <span class="badge <?= statusBadge((string) ($r['status_bayar'] ?? 'Belum Lunas')) ?>"><?= e((string) ($r['status_bayar'] ?? 'Belum Lunas')) ?></span>
      </div>
      <p class="mt-4 text-sm text-ink-secondary">
        Pelanggan: <strong class="text-ink"><?= e($namaUser) ?></strong><br>
        Motor: <strong class="text-ink"><?= e((string) ($r['merk'] . ' ' . $r['tipe'])) ?> (<span class="font-mono"><?= e((string) $r['plat_nomor']) ?></span>)</strong>
      </p>
      <h3 class="mt-5 text-sm font-semibold text-ink">Daftar yang dipesan</h3>
      <ul class="mt-2 divide-y divide-line text-sm">
        <?php if (!empty($r['layanan_booking'])): ?>
          <li class="flex items-start justify-between gap-4 py-2.5">
            <div><strong class="text-ink">Layanan servis</strong>
              <p class="text-xs text-muted"><?= e((string) $r['layanan_booking']) ?></p>
            </div>
            <span class="text-xs text-muted">Termasuk</span>
          </li>
        <?php endif; ?>
        <?php if ($itemsNota !== []): ?>
          <?php foreach ($itemsNota as $item):
            $qtyItem   = max(1, (int) ($item['qty'] ?? 1));
            $hargaItem = (int) ($item['harga'] ?? 0);
            $subItem   = !empty($item['subtotal']) ? (int) $item['subtotal'] : ($qtyItem * $hargaItem); ?>
            <li class="flex items-start justify-between gap-4 py-2.5">
              <div><strong class="text-ink"><?= e((string) $item['nama_item']) ?></strong>
                <p class="font-mono text-xs text-muted"><?= $qtyItem ?> &times; <?= e(rupiah($hargaItem)) ?></p>
              </div>
              <strong class="font-mono text-ink"><?= e(rupiah($subItem)) ?></strong>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="flex items-center justify-between gap-4 py-2.5"><span class="text-ink-secondary"><?= e((string) $r['ringkasan_layanan']) ?></span><strong class="font-mono text-ink"><?= e(rupiah((int) $r['total_biaya'])) ?></strong></li>
        <?php endif; ?>
      </ul>
      <div class="mt-4 flex items-center justify-between border-t border-line-strong pt-4">
        <span class="text-sm font-semibold text-ink">Total tagihan</span>
        <span class="font-mono text-xl font-bold" style="color: var(--primary-text);"><?= e(rupiah((int) $r['total_biaya'])) ?></span>
      </div>
      <div class="tanpa-cetak mt-5 flex gap-2.5">
        <button type="button" class="btn-primary flex-1" onclick="window.print()">Cetak / PDF</button>
        <button type="button" class="btn-ghost flex-1" onclick="this.closest('dialog').close()">Tutup</button>
      </div>
    </dialog>
  <?php endforeach; ?>

  <!-- Mobile Bottom Navigation (Acrylic, z-index: 100) -->
  <nav class="acrylic-nav fixed inset-x-0 bottom-0 grid grid-cols-5 border-t border-line py-2 md:hidden" style="z-index: var(--z-nav); padding-bottom: calc(0.5rem + env(safe-area-inset-bottom));" aria-label="Menu bawah">
    <a href="dashboard.php" class="bottom-link aktif flex flex-col items-center gap-0.5 text-[11px] text-muted"><?= ikon('home') ?><span>Dashboard</span></a>
    <a href="booking.php" class="bottom-link flex flex-col items-center gap-0.5 text-[11px] text-muted"><?= ikon('calendar') ?><span>Booking</span></a>
    <a href="riwayat.php" class="bottom-link flex flex-col items-center gap-0.5 text-[11px] text-muted"><?= ikon('receipt') ?><span>Riwayat</span></a>
    <a href="nota.php" class="bottom-link flex flex-col items-center gap-0.5 text-[11px] text-muted"><?= ikon('wallet') ?><span>Nota</span></a>
    <a href="profil.php" class="bottom-link flex flex-col items-center gap-0.5 text-[11px] text-muted"><?= ikon('user') ?><span>Profil</span></a>
  </nav>
  <script src="../assets/js/dashboard.js" defer></script>
</body>

</html>