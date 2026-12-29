<?php
// frontend/user/booking.php
declare(strict_types=1);
session_start();
date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/../../backend/user/booking_data.php';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Booking &amp; Pembayaran — <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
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
            base: 'var(--surface-base)',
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
  <link rel="stylesheet" href="../assets/css/booking.css">
  <style>
    .container-fluent {
      max-width: none;
      width: 100%;
      padding-inline: clamp(1.25rem, 3vw, 3.5rem);
    }

    .pilih {
      cursor: pointer;
      border-radius: 12px;
      border: 1px solid var(--border-subtle);
      background: var(--surface-card);
      backdrop-filter: blur(18px) saturate(170%);
      -webkit-backdrop-filter: blur(18px) saturate(170%);
      transition: transform 240ms cubic-bezier(0.22, 1, 0.36, 1), border-color 200ms ease, box-shadow 240ms ease;
    }

    .pilih:hover {
      transform: translateY(-1px);
      border-color: var(--border-strong);
      box-shadow: var(--shadow-card);
    }

    .pilih:has(input:checked) {
      border-color: var(--primary);
      background: var(--primary-soft);
      box-shadow: 0 0 0 1px var(--primary), var(--shadow-hover);
    }

    .pilih:has(input:disabled) {
      cursor: not-allowed;
      opacity: 0.5;
    }

    .chip-voucher {
      border-radius: 9999px;
      border: 1px solid var(--border-strong);
      background: var(--surface-subtle);
      padding: 0.25rem 0.75rem;
      font-family: 'JetBrains Mono', ui-monospace, monospace;
      font-size: 0.75rem;
      font-weight: 600;
      color: var(--ink);
      transition: border-color 180ms ease, background-color 180ms ease;
    }

    .chip-voucher:hover {
      border-color: var(--primary);
      background: var(--primary-soft);
      color: var(--primary-text);
    }

    #langkah a[aria-current="step"] {
      color: var(--primary-text);
      font-weight: 700;
    }

    #langkah-garis {
      position: absolute;
      bottom: 0;
      left: 0;
      height: 2px;
      width: 20%;
      background: var(--primary);
      transition: transform 280ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    .muncul {
      opacity: 0;
      transform: translateY(14px);
      transition: opacity 460ms cubic-bezier(0.22, 1, 0.36, 1), transform 460ms cubic-bezier(0.22, 1, 0.36, 1);
    }

    .muncul.tampil,
    .muncul.in {
      opacity: 1;
      transform: translateY(0);
    }
  </style>
</head>

<body class="flex min-h-[100dvh] flex-col bg-base pb-28 text-ink antialiased selection:bg-primary selection:text-white lg:pb-24">
  <svg class="hidden" aria-hidden="true">
    <symbol id="i-moto" viewBox="0 0 24 24">
      <circle cx="5.5" cy="16.5" r="3" />
      <circle cx="18.5" cy="16.5" r="3" />
      <path d="M5.5 16.5 9 11h6l3.5 5.5M9 11 7 9H4M15 11l-1.5-4H17" />
    </symbol>
    <symbol id="i-wrench" viewBox="0 0 24 24">
      <path d="M14.5 6.5a4 4 0 0 0-5.3 5L3 17.7 6.3 21l6.2-6.2a4 4 0 0 0 5-5.3l-2.7 2.7-3-.5-.5-3Z" />
    </symbol>
    <symbol id="i-box" viewBox="0 0 24 24">
      <path d="m3 7 9-4 9 4v10l-9 4-9-4ZM3 7l9 4 9-4M12 11v10" />
    </symbol>
    <symbol id="i-kal" viewBox="0 0 24 24">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="i-jam" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </symbol>
    <symbol id="i-dompet" viewBox="0 0 24 24">
      <path d="M3 7h18v13H3ZM3 7l13-4v4M15 13.5h6" />
    </symbol>
    <symbol id="i-cek" viewBox="0 0 24 24">
      <path d="m5 12 4.5 4.5L19 7" />
    </symbol>
    <symbol id="i-pesan" viewBox="0 0 24 24">
      <path d="M4 4h16v12H9l-5 4Z" />
    </symbol>
    <symbol id="i-hp" viewBox="0 0 24 24">
      <path d="M7 2h10v20H7ZM11 18h2" />
    </symbol>
    <symbol id="i-nota" viewBox="0 0 24 24">
      <path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
    </symbol>
    <symbol id="i-home" viewBox="0 0 24 24">
      <path d="M3 11 12 4l9 7M5 10v10h5v-6h4v6h5V10" />
    </symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="i-receipt" viewBox="0 0 24 24">
      <path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
    </symbol>
    <symbol id="i-wallet" viewBox="0 0 24 24">
      <path d="M3 7h18v13H3ZM3 7l13-4v4M15 13.5h6" />
    </symbol>
    <symbol id="i-user" viewBox="0 0 24 24">
      <circle cx="12" cy="8" r="4" />
      <path d="M4 21c1-5 4-7 8-7s7 2 8 7" />
    </symbol>
    <symbol id="i-bell" viewBox="0 0 24 24">
      <path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9M10 21h4" />
    </symbol>
    <symbol id="i-logout" viewBox="0 0 24 24">
      <path d="M10 4H4v16h6M15 8l4 4-4 4M19 12H9" />
    </symbol>
  </svg>

  <div
    id="booking-config"
    hidden
    data-vouchers="<?= e((string) json_encode($vouchers, JSON_UNESCAPED_UNICODE)) ?>"
    data-qris-img="<?= e((string) $cfgBengkel['qris_image']) ?>"
    data-transfer-msg="<?= e('Transfer ke ' . $cfgBengkel['bank_nama'] . ' ' . $cfgBengkel['bank_rek'] . ' a.n. ' . $cfgBengkel['bank_an'] . '.') ?>"
    data-qris-msg="<?= e('Pembayaran ' . $cfgBengkel['qris_label'] . ' — scan QR di bawah atau upload bukti transfer/scan.') ?>"></div>

  <?php require_once __DIR__ . '/partials/navbar.php'; ?>

  <!-- Stepper Booking (di bawah navbar fixed h-16) -->
  <nav id="langkah" class="acrylic-nav sticky top-16 relative border-b border-line" style="z-index: calc(var(--z-nav) - 1);" aria-label="Langkah booking">
    <div class="container-fluent grid grid-cols-5">
      <a href="#k-motor" data-langkah="k-motor" class="flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium text-muted transition-colors hover:bg-subtle sm:flex-row sm:gap-2 sm:text-xs"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <use href="#i-moto" />
        </svg><span>Motor</span></a>
      <a href="#k-servis" data-langkah="k-servis" class="flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium text-muted transition-colors hover:bg-subtle sm:flex-row sm:gap-2 sm:text-xs"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <use href="#i-wrench" />
        </svg><span>Layanan</span></a>
      <a href="#k-hari" data-langkah="k-hari" class="flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium text-muted transition-colors hover:bg-subtle sm:flex-row sm:gap-2 sm:text-xs"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <use href="#i-kal" />
        </svg><span>Tanggal</span></a>
      <a href="#k-jam" data-langkah="k-jam" class="flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium text-muted transition-colors hover:bg-subtle sm:flex-row sm:gap-2 sm:text-xs"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <use href="#i-jam" />
        </svg><span>Jam</span></a>
      <a href="#k-bayar" data-langkah="k-bayar" class="flex flex-col items-center justify-center gap-1 py-2.5 text-[11px] font-medium text-muted transition-colors hover:bg-subtle sm:flex-row sm:gap-2 sm:text-xs"><svg class="h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
          <use href="#i-dompet" />
        </svg><span>Bayar</span></a>
    </div>
    <i id="langkah-garis" aria-hidden="true"></i>
  </nav>

  <header class="hero-ambient border-b border-line pt-24 pb-12 lg:pt-28 lg:pb-14">
    <div class="container-fluent parallax-layer flex flex-col justify-between gap-6 lg:flex-row lg:items-end" data-parallax="0.08">
      <div>
        <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Reservasi Servis</p>
        <h1 class="hero-title mt-1.5 text-ink">Booking servis &amp; pembayaran</h1>
        <p class="mt-2 max-w-3xl text-sm text-ink-secondary sm:text-base">
          Jam operasional <span class="font-mono font-medium text-ink"><?= e((string) $cfgBengkel['jam_buka']) ?>–<?= e((string) $cfgBengkel['jam_tutup']) ?> WIB</span> &middot; Pilih motor, layanan, sparepart tambahan, metode pembayaran, dan voucher aktif bila tersedia.
        </p>
      </div>
      <div class="flex shrink-0 flex-wrap items-center gap-2.5">
        <span class="badge badge-primary font-mono">5 Langkah Cepat</span>
        <span class="badge badge-secondary font-mono">Kuota <?= (int) $cfgBengkel['kuota_harian'] ?> Unit/Hari</span>
      </div>
    </div>
  </header>

  <main class="flex-1" style="z-index: var(--z-base);">
    <form id="form" data-api="../../backend/user/booking_data.php?action=jadwal" action="../../backend/user/booking_data.php?action=checkout" method="POST" enctype="multipart/form-data" class="min-w-0">
      <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="total_layanan" id="input-total-layanan" value="0">
      <input type="hidden" name="total_sparepart" id="input-total-sparepart" value="0">
      <input type="hidden" name="total_estimasi" id="input-total-estimasi" value="0">

      <fieldset id="k-motor" class="muncul border-b border-line bg-base py-12">
        <legend class="container-fluent mb-6 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-moto" />
            </svg></span>
          <span>Motor yang mana?</span>
        </legend>
        <div class="container-fluent">
          <?php if ($motors === []): ?>
            <div class="fluent-card p-6 text-sm text-ink-secondary">Belum ada motor terdaftar. <a href="profil.php#motor-saya" class="font-semibold underline underline-offset-4" style="color: var(--primary-text);">Tambah motor di Profil</a>.</div>
          <?php else: ?>
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
              <?php foreach ($motors as $i => $m): $checked = ($motorTerpilih === (int) $m['id']) || ($motorTerpilih === 0 && $i === 0); ?>
                <label class="pilih flex items-center gap-4 p-5">
                  <input type="radio" name="motor" value="<?= (int) $m['id'] ?>" data-teks="<?= e($m['plat_nomor'] . ' · ' . $m['merk'] . ' ' . $m['tipe']) ?>" required class="sr-only" <?= $checked ? 'checked' : '' ?>>
                  <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                      <use href="#i-moto" />
                    </svg></span>
                  <span class="min-w-0"><span class="block text-sm font-semibold text-ink"><?= e($m['merk'] . ' ' . $m['tipe']) ?></span><small class="block font-mono text-xs text-muted"><?= e($m['plat_nomor']) ?></small></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </fieldset>

      <fieldset id="k-servis" class="muncul border-b border-line bg-surface py-12">
        <legend class="container-fluent mb-6 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-wrench" />
            </svg></span>
          <span>Pilih layanan (boleh lebih dari satu)</span>
        </legend>
        <div class="container-fluent">
          <?php if ($layanans === []): ?>
            <p class="text-sm text-muted">Belum ada katalog layanan aktif di database.</p>
          <?php else: ?>
            <div class="mb-6 max-w-md">
              <label for="cari-layanan" class="block text-xs font-medium text-muted">Cari layanan</label>
              <input id="cari-layanan" type="search" class="cari fluent-input mt-1" data-cari="#k-servis" placeholder="Contoh: oli, rem, CVT">
            </div>
            <div class="daftar grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              <?php foreach ($layanans as $lay):
                $preChecked = in_array($lay['nama'], $layananAwal, true);
                $stokInfo   = $stokLayanan[$lay['nama']] ?? null;
                $habisStok  = ($stokInfo !== null && $stokInfo <= 0);
              ?>
                <label class="pilih flex items-center justify-between gap-4 p-5">
                  <span class="flex min-w-0 items-center gap-3">
                    <input type="checkbox" name="layanan[]" value="<?= e($lay['nama']) ?>" data-harga="<?= (int) $lay['harga'] ?>" class="sr-only" <?= ($preChecked && !$habisStok) ? 'checked' : '' ?> <?= $habisStok ? 'disabled' : '' ?>>
                    <span class="min-w-0"><span class="block text-sm font-semibold text-ink"><?= e($lay['nama']) ?></span><small class="block text-xs text-muted"><?= e($lay['deskripsi']) ?><?php if ($stokInfo !== null): ?> &middot; Stok: <span class="font-mono"><?= (int) $stokInfo ?></span><?php endif; ?></small></span>
                  </span>
                  <span class="shrink-0 font-mono text-sm font-bold text-ink"><?= e(rupiah($lay['harga'])) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </fieldset>

      <fieldset id="k-sparepart" class="muncul border-b border-line bg-base py-12">
        <legend class="container-fluent mb-6 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--purple-soft); color: var(--purple-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-box" />
            </svg></span>
          <span>Sparepart tambahan <span class="font-normal text-muted">(opsional)</span></span>
        </legend>
        <div class="container-fluent">
          <?php if ($spareparts === []): ?>
            <p class="text-sm text-muted">Belum ada data sparepart aktif di database.</p>
          <?php else: ?>
            <div class="mb-6 max-w-md">
              <label for="cari-sparepart" class="block text-xs font-medium text-muted">Cari sparepart</label>
              <input id="cari-sparepart" type="search" class="cari fluent-input mt-1" data-cari="#k-sparepart" placeholder="Nama atau kode part">
            </div>
            <div class="daftar grid gap-4 md:grid-cols-2 xl:grid-cols-3">
              <?php foreach ($spareparts as $sp): $habis = $sp['stok'] <= 0; ?>
                <div class="sp-item fluent-card flex items-center justify-between gap-3 p-4 <?= $habis ? 'opacity-50' : '' ?>">
                  <div class="min-w-0">
                    <p class="truncate text-sm font-semibold text-ink"><?= e($sp['nama']) ?></p>
                    <small class="block font-mono text-xs text-muted"><?= $sp['kode'] !== '' ? e($sp['kode']) . ' · ' : '' ?><?= e(rupiah($sp['harga'])) ?> / <?= e($sp['satuan']) ?> · Stok: <?= (int) $sp['stok'] ?></small>
                  </div>
                  <input type="number" name="sparepart[<?= (int) $sp['id'] ?>]" data-harga="<?= (int) $sp['harga'] ?>" data-nama="<?= e($sp['nama']) ?>" min="0" max="<?= (int) $sp['stok'] ?>" value="0" <?= $habis ? 'disabled' : '' ?> aria-label="Jumlah <?= e($sp['nama']) ?>" class="w-16 rounded-sm border border-line-strong bg-surface px-1.5 py-1.5 text-center font-mono text-sm font-semibold text-ink focus:border-primary">
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </fieldset>

      <fieldset id="k-hari" class="muncul border-b border-line bg-surface py-12">
        <legend class="container-fluent mb-3 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-kal" />
            </svg></span>
          <span>Hari apa?</span>
        </legend>
        <div class="container-fluent">
          <p id="info-waktu" class="mb-4 text-xs text-muted" role="status">Memuat jadwal...</p>
          <div id="daftar-tanggal" class="grid grid-cols-4 gap-3 sm:grid-cols-7 lg:grid-cols-14">
            <?php foreach ($daftarTanggal as $t): ?>
              <label class="pilih block px-2 py-3.5 text-center">
                <input type="radio" name="tanggal" value="<?= e($t['nilai']) ?>" data-teks="<?= e($t['hari'] . ', ' . $t['tgl'] . ' ' . $t['bulan']) ?>" required class="sr-only" <?= $t['ket'] !== '' ? 'disabled' : '' ?>>
                <small class="block text-[11px] font-medium text-muted"><?= e($t['hari']) ?></small>
                <span class="mt-0.5 block font-mono text-base font-bold text-ink"><?= e($t['tgl']) ?></span>
                <small class="block text-[11px] <?= $t['ket'] !== '' ? 'font-semibold' : 'text-muted' ?>" style="<?= $t['ket'] !== '' ? 'color: var(--danger-text);' : '' ?>"><?= e($t['ket'] !== '' ? $t['ket'] : $t['bulan']) ?></small>
              </label>
            <?php endforeach; ?>
          </div>
        </div>
      </fieldset>

      <fieldset id="k-jam" class="muncul border-b border-line bg-base py-12">
        <legend class="container-fluent mb-6 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--warning-soft); color: var(--warning-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-jam" />
            </svg></span>
          <span>Jam berapa?</span>
        </legend>
        <div class="container-fluent grid grid-cols-2 gap-3 text-center sm:grid-cols-4 lg:grid-cols-8">
          <?php foreach ($slotJam as $jam): ?>
            <label class="pilih block py-3.5 font-mono text-sm font-semibold"><input type="radio" name="jam" value="<?= e($jam) ?>" required class="sr-only"><?= e($jam) ?></label>
          <?php endforeach; ?>
        </div>
      </fieldset>

      <fieldset id="k-bayar" class="muncul border-b border-line bg-surface py-12">
        <legend class="container-fluent mb-6 flex items-center gap-3 text-lg font-bold text-ink">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
              <use href="#i-dompet" />
            </svg></span>
          <span>Metode pembayaran &amp; voucher</span>
        </legend>
        <div class="container-fluent grid gap-6 lg:grid-cols-12">
          <div class="space-y-4 lg:col-span-7">
            <div class="grid gap-3 sm:grid-cols-2">
              <label class="pilih flex items-start gap-3 p-4 sm:col-span-2"><input type="radio" name="metode_bayar" value="bayar_di_bengkel" checked class="mt-1 h-4 w-4 accent-[#0066FF]"><span><span class="block text-sm font-semibold text-ink">Bayar di Bengkel</span><small class="block text-xs text-muted">Tunai / EDC setelah servis selesai</small></span></label>
              <label class="pilih flex items-start gap-3 p-4"><input type="radio" name="metode_bayar" value="transfer_bank" class="mt-1 h-4 w-4 accent-[#0066FF]"><span><span class="block text-sm font-semibold text-ink">Transfer Bank</span><small class="block font-mono text-xs text-muted"><?= e((string) $cfgBengkel['bank_nama']) ?> · <?= e((string) $cfgBengkel['bank_rek']) ?></small></span></label>
              <label class="pilih flex items-start gap-3 p-4"><input type="radio" name="metode_bayar" value="qris" class="mt-1 h-4 w-4 accent-[#0066FF]"><span><span class="block text-sm font-semibold text-ink">QRIS</span><small class="block text-xs text-muted">Scan QR saat konfirmasi tiket</small></span></label>
            </div>

            <div id="panel-instruksi-bayar" class="fluent-card hidden bg-subtle p-5">
              <p id="teks-instruksi-bayar" class="text-sm font-semibold text-ink"></p>
              <div id="panel-qris" class="mt-4 hidden rounded-sm border border-dashed border-line-strong bg-surface p-4">
                <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                  <img id="img-qris" src="" alt="Kode QRIS Mekanika" class="h-40 w-40 shrink-0 rounded-sm border border-line bg-white object-contain p-2">
                  <div class="min-w-0 space-y-2">
                    <p class="text-sm font-semibold text-ink">Scan QRIS Mekanika</p>
                    <p class="text-sm text-muted">Nominal: <strong id="qris-nominal" class="font-mono text-ink">Rp0</strong></p>
                    <div class="flex flex-wrap gap-2 pt-1">
                      <a id="link-unduh-qris" href="" download="qris-mekanika.png" class="btn-ghost px-3.5 py-1.5 text-xs">Unduh QR</a>
                      <button type="button" id="btn-zoom-qris" class="btn-primary px-3.5 py-1.5 text-xs">Perbesar</button>
                    </div>
                  </div>
                </div>
              </div>
              <div class="mt-4">
                <label for="bukti_bayar" class="block text-xs font-medium text-ink">Upload bukti pembayaran <span class="font-normal text-muted">(JPG/PNG/WEBP, maks 2MB — opsional saat booking)</span></label>
                <input id="bukti_bayar" type="file" name="bukti_bayar" accept="image/jpeg,image/png,image/webp" class="mt-1.5 block w-full text-xs text-muted file:mr-3 file:rounded-sm file:border file:border-line-strong file:bg-surface file:px-3 file:py-1.5 file:text-xs file:font-semibold file:text-ink hover:file:bg-subtle">
              </div>
            </div>
          </div>

          <div class="fluent-card h-fit bg-base p-5 lg:col-span-5">
            <div class="flex flex-col gap-3 sm:flex-row sm:items-end">
              <div class="flex-1">
                <label for="input-voucher" class="block text-sm font-medium text-ink">Kode voucher <span class="font-normal text-muted">(opsional)</span></label>
                <input id="input-voucher" name="kode_voucher" list="list-voucher" maxlength="32" placeholder="Contoh: SERVIS10" class="fluent-input mt-1.5 font-mono uppercase">
                <datalist id="list-voucher">
                  <?php foreach ($vouchers as $v): ?><option value="<?= e((string) $v['kode']) ?>"><?= e((string) $v['judul']) ?></option><?php endforeach; ?>
                </datalist>
              </div>
              <button type="button" id="btn-cek-voucher" class="btn-ghost shrink-0">Terapkan voucher</button>
            </div>
            <?php if ($vouchers !== []): ?>
              <div class="mt-3 flex flex-wrap gap-2" aria-label="Voucher tersedia">
                <?php foreach ($vouchers as $v): ?><button type="button" class="chip-voucher" data-kode="<?= e((string) $v['kode']) ?>" title="<?= e((string) $v['judul']) ?>"><?= e((string) $v['kode']) ?></button><?php endforeach; ?>
              </div>
            <?php endif; ?>
            <p id="status-voucher" class="mt-2.5 text-xs font-semibold" style="color: var(--primary-text);" role="status"></p>
          </div>
        </div>
      </fieldset>

      <section class="muncul border-b border-line bg-base py-12">
        <div class="container-fluent">
          <label for="keluhan" class="flex items-center gap-3 text-lg font-bold text-ink">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <use href="#i-pesan" />
              </svg></span>
            <span>Keluhan tambahan <span class="font-normal text-muted">(boleh kosong)</span></span>
          </label>
          <textarea id="keluhan" name="keluhan" rows="3" maxlength="500" placeholder="Contoh: rem depan berdecit atau tarikan terasa berat" class="fluent-input mt-4 w-full"></textarea>
        </div>
      </section>
    </form>

    <section id="info" class="muncul bg-surface py-14">
      <div class="container-fluent">
        <h2 class="h2-fluent text-ink">Sebelum datang ke bengkel</h2>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
          <article class="fluent-card flex gap-4 p-5"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <use href="#i-nota" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Siapkan STNK</h3>
              <p class="mt-1 text-xs text-muted">Bawa STNK agar data kendaraan mudah dicocokkan.</p>
            </div>
          </article>
          <article class="fluent-card flex gap-4 p-5"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <use href="#i-pesan" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Tulis keluhan jelas</h3>
              <p class="mt-1 text-xs text-muted">Sebutkan kapan gejala muncul, misalnya saat mengerem atau saat mesin dingin.</p>
            </div>
          </article>
          <article class="fluent-card flex gap-4 p-5"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--warning-soft); color: var(--warning-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <use href="#i-jam" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Datang lebih awal</h3>
              <p class="mt-1 text-xs text-muted">Tiba sekitar 10 menit sebelum jam yang dipilih.</p>
            </div>
          </article>
          <article class="fluent-card flex gap-4 p-5"><span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);"><svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <use href="#i-hp" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Simpan bukti bayar</h3>
              <p class="mt-1 text-xs text-muted">Untuk transfer atau QRIS, simpan bukti pembayarannya.</p>
            </div>
          </article>
        </div>
        <div class="mt-8 border-t border-line">
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Apakah bukti bayar wajib diunggah sekarang?</span><svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Tidak. Unggah bukti bersifat opsional saat booking.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Apa yang dimaksud total estimasi?</span><svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Jumlah layanan dan sparepart yang dipilih setelah diskon voucher. Ini tagihan awal.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Di mana melihat booking saya?</span><svg aria-hidden="true" class="accordion-icon h-4 w-4 shrink-0 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
                <path d="M12 5v14M5 12h14" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Buka menu Riwayat &amp; Nota di bagian atas halaman.</p>
          </details>
        </div>
      </div>
    </section>
  </main>

  <!-- Bar Ringkasan Full-Screen (di bawah agar tidak menutupi konten utama) -->
  <div id="bar-ringkas" class="acrylic-nav fixed inset-x-0 bottom-0 border-t border-line" style="z-index: var(--z-nav); padding-bottom: env(safe-area-inset-bottom);">
    <div class="container-fluent flex flex-wrap items-center justify-between gap-3 py-3">
      <div class="min-w-0">
        <p id="ringkas-teks" class="truncate text-xs text-muted">Pilih motor, layanan, tanggal, dan jam</p>
        <p class="font-mono text-base font-bold text-ink">Estimasi: <span id="ringkas-harga" style="color: var(--primary-text);">Rp0</span></p>
      </div>
      <button type="button" id="btn-tinjau" class="btn-primary shrink-0 px-5">Tinjau &amp; booking</button>
    </div>
  </div>

  <dialog id="tiket" aria-labelledby="judul-tiket">
    <div class="relative border-b border-line bg-subtle p-5">
      <button type="button" data-tutup aria-label="Tutup" class="absolute right-4 top-4 inline-flex h-8 w-8 items-center justify-center rounded-sm border border-line bg-surface text-base text-muted transition-colors hover:text-ink">&times;</button>
      <p id="judul-tiket" class="text-base font-bold text-ink">Ringkasan booking &amp; pembayaran</p>
      <p id="r-motor" class="mt-1 font-mono text-xs text-muted">Belum dipilih</p>
    </div>
    <dl class="space-y-3 p-5 text-sm">
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Layanan &amp; sparepart</dt>
        <dd id="r-layanan" class="text-right font-semibold text-ink">-</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Jadwal</dt>
        <dd id="r-jadwal" class="font-mono font-semibold text-ink">-</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Metode bayar</dt>
        <dd id="r-metode" class="font-semibold text-ink">-</dd>
      </div>
      <div class="flex justify-between gap-4 border-t border-line pt-3">
        <dt class="text-muted">Subtotal jasa</dt>
        <dd id="r-subtotal-layanan" class="font-mono font-semibold text-ink">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Subtotal sparepart</dt>
        <dd id="r-subtotal-sparepart" class="font-mono font-semibold text-ink">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Subtotal</dt>
        <dd id="r-subtotal" class="font-mono font-semibold text-ink">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Diskon voucher</dt>
        <dd id="r-diskon" class="font-mono font-semibold" style="color: var(--success-text);">-Rp0</dd>
      </div>
    </dl>
    <div class="border-t border-line-strong bg-base p-5">
      <p class="text-xs text-muted">Total tagihan awal</p>
      <p id="r-harga" class="font-mono text-2xl font-bold" style="color: var(--primary-text);">Rp0</p>
      <button form="form" id="kirim" class="btn-primary mt-4 w-full">Konfirmasi &amp; buat tiket</button>
      <p id="pesan" role="status" class="mt-3 text-center text-sm font-semibold text-ink"></p>
      <a id="link-riwayat" href="profil.php#riwayat" hidden class="btn-ghost mt-3 w-full">Lihat di Riwayat &amp; Nota</a>
      <button type="button" data-tutup class="mt-2 w-full py-2 text-xs font-semibold text-muted transition-colors hover:text-ink">Ubah pilihan</button>
    </div>
  </dialog>

  <dialog id="modal-qris" class="p-6 text-center">
    <p class="text-sm font-bold text-ink"><?= e((string) $cfgBengkel['qris_label']) ?></p>
    <p id="qris-modal-nominal" class="mt-1 font-mono text-lg font-bold" style="color: var(--primary-text);">Rp0</p>
    <img src="<?= e((string) $cfgBengkel['qris_image']) ?>" alt="QRIS Mekanika" class="mx-auto mt-4 h-64 w-64 rounded-sm border border-line bg-white object-contain p-2">
    <button type="button" id="tutup-qris" class="btn-primary mt-5 w-full">Tutup</button>
  </dialog>

  <script src="../assets/js/index-parallax.js" defer></script>
  <script src="../assets/js/booking.js" defer></script>
</body>

</html>