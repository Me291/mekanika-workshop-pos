<?php
// frontend/user/profil.php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/user/profil_data.php';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil &amp; Garasi — <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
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
  <link rel="stylesheet" href="../assets/css/profil.css">
  <style>
    .container-fluent {
      max-width: none;
      width: 100%;
      padding-inline: clamp(1.25rem, 3vw, 3.5rem);
    }
  </style>
  <noscript>
    <style>
      .js .reveal {
        opacity: 1;
        transform: none;
      }
    </style>
  </noscript>
</head>

<body class="flex min-h-[100dvh] flex-col bg-base text-ink antialiased selection:bg-primary selection:text-white">
  <svg class="hidden" aria-hidden="true">
    <symbol id="ic-motor" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="5.5" cy="17" r="2.5" />
      <circle cx="18.5" cy="17" r="2.5" />
      <path d="M8 17h7l-2.5-6H8M13 11l2-4h3" />
    </symbol>
    <symbol id="ic-jam" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </symbol>
    <symbol id="ic-kalender" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="ic-hadiah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M4 11h16v10H4ZM3 7h18v4H3ZM12 7v14" />
    </symbol>
    <symbol id="ic-hitung" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M5 3h14v18H5ZM8 7h8v3H8Z" />
    </symbol>
    <symbol id="ic-user" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="8" r="4" />
      <path d="M5 21a7 7 0 0 1 14 0" />
    </symbol>
    <symbol id="ic-kunci" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M14 6a4 4 0 0 0 5 5l-9 9a2.8 2.8 0 0 1-4-4l9-9Z" />
    </symbol>
    <symbol id="ic-cetak" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7Z" />
    </symbol>
    <symbol id="ic-edit" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4ZM12 20h9" />
    </symbol>
    <symbol id="ic-hapus" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
    </symbol>
    <symbol id="ic-tambah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 5v14M5 12h14" />
    </symbol>
    <symbol id="ic-salin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M9 9h11v11H9ZM5 15H4V4h11v1" />
    </symbol>
    <symbol id="ic-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="m6 9 6 6 6-6" />
    </symbol>
    <symbol id="ic-speedo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 18a9 9 0 1 1 18 0M12 18l4-6" />
    </symbol>
    <symbol id="ic-dompet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 7h18v13H3ZM3 7l13-4v4" />
    </symbol>
    <symbol id="ic-cek" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="m5 12 4.5 4.5L19 7" />
    </symbol>
    <symbol id="ic-telepon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M7 2h10v20H7ZM11 18h2" />
    </symbol>
    <symbol id="ic-surat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 5h18v14H3ZM3 7l9 6 9-6" />
    </symbol>
    <symbol id="ic-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 22s7-7 7-12a7 7 0 0 0-14 0c0 5 7 12 7 12Z" />
    </symbol>
  </svg>

  <?php if ($notif): ?>
    <div id="notifToast" role="status" class="toast <?= ($notif['tipe'] ?? 'ok') === 'error' ? 'error' : '' ?>">
      <span><?= e((string) ($notif['pesan'] ?? '')) ?></span>
      <button id="tutup-notif-toast" type="button" class="text-xs font-semibold" style="color: var(--primary-text);">Tutup</button>
    </div>
  <?php endif; ?>

  <div id="progres" class="fixed inset-x-0 top-0 h-[2px] origin-left scale-x-0" style="z-index: calc(var(--z-nav) + 1); background: linear-gradient(90deg, var(--primary), var(--secondary));" aria-hidden="true"></div>

  <div class="topbar-wrap acrylic-bar sticky top-0 border-b border-line" style="z-index: var(--z-nav);">
    <header class="container-fluent flex h-16 items-center justify-between gap-4">
      <a href="dashboard.php" class="flex items-center gap-2.5 text-base font-bold text-ink">
        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-primary text-sm text-white">M</span>
        <span><?= e((string) $cfgBengkel['nama_bengkel']) ?></span>
      </a>
      <div class="flex items-center gap-2">
        <a href="dashboard.php" class="btn-ghost px-3 py-1.5 text-xs">Dashboard</a>
        <a href="booking.php" class="btn-ghost hidden px-3 py-1.5 text-xs sm:inline-flex">Booking</a>
        <a href="riwayat.php" class="btn-ghost hidden px-3 py-1.5 text-xs sm:inline-flex">Riwayat</a>
        <a href="nota.php" class="btn-ghost hidden px-3 py-1.5 text-xs sm:inline-flex">Nota</a>
        <button id="theme-toggle" type="button" aria-label="Ganti tema tampilan" title="Ganti tema terang atau gelap" class="inline-flex h-8 w-8 items-center justify-center rounded-md border border-line bg-surface text-ink-secondary transition-colors hover:border-line-strong hover:bg-subtle hover:text-ink">
          <svg aria-hidden="true" class="icon-moon h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />
          </svg>
          <svg aria-hidden="true" class="icon-sun h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="12" cy="12" r="4" />
            <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
          </svg>
        </button>
      </div>
    </header>

    <nav class="subnav border-t border-line" aria-label="Navigasi profil">
      <div class="container-fluent subnav-scroll flex gap-6">
        <a href="#ringkasan" class="aktif"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-jam" />
          </svg>Ringkasan</a>
        <a href="#motor-saya"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-motor" />
          </svg>Motor saya</a>
        <a href="#riwayat"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-kunci" />
          </svg>Riwayat servis</a>
        <a href="#estimasi"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-hitung" />
          </svg>Estimasi</a>
        <a href="#voucher"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-hadiah" />
          </svg>Voucher</a>
        <a href="#data-diri"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-user" />
          </svg>Data diri</a>
        <a href="#panduan"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
            <use href="#ic-cek" />
          </svg>Panduan</a>
      </div>
    </nav>
  </div>

  <section class="hero-ambient border-b border-white/10 py-10 text-[#F2F2F2]">
    <div class="container-fluent">
      <div class="flex flex-wrap items-center justify-between gap-6">
        <div class="flex min-w-0 items-center gap-4">
          <div class="avatar-ring" style="--p:<?= (int) $kelengkapan ?>">
            <span><?= e($inisial) ?></span>
          </div>
          <div class="min-w-0">
            <h1 class="truncate text-2xl font-bold tracking-tight text-[#FFFFFF] sm:text-3xl"><?= e((string) $user['nama']) ?></h1>
            <p class="mt-0.5 font-mono text-xs text-[#CCCCCC]">Profil <?= (int) $kelengkapan ?>% lengkap</p>
          </div>
        </div>
        <div class="no-print flex flex-wrap gap-2.5">
          <button type="button" class="btn-ghost-dark" data-buka="modal-tambah-motor"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
              <use href="#ic-tambah" />
            </svg><span>Tambah motor</span></button>
          <a href="booking.php<?= $jadwalTerdekat ? '?motor=' . (int) $jadwalTerdekat['motor_id'] : '' ?>" class="btn-primary"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
              <use href="#ic-kalender" />
            </svg><span>Booking servis</span></a>
        </div>
      </div>

      <dl class="mt-8 grid grid-cols-2 gap-4 border-t border-white/15 pt-6 lg:grid-cols-12">
        <div class="col-span-2 rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-6">
          <dt class="flex items-center gap-2 text-xs text-[#CCCCCC]"><svg class="h-4 w-4 text-[#60A5FA]" aria-hidden="true">
              <use href="#ic-dompet" />
            </svg>Total biaya tercatat</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#FFFFFF]" data-hitung="<?= (int) $totalBiaya ?>" data-rp><?= e(rupiah((int) $totalBiaya)) ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="flex items-center gap-2 text-xs text-[#CCCCCC]"><svg class="h-4 w-4 text-[#34D399]" aria-hidden="true">
              <use href="#ic-motor" />
            </svg>Motor terdaftar</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#FFFFFF]" data-hitung="<?= count($motors) ?>"><?= count($motors) ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="flex items-center gap-2 text-xs text-[#CCCCCC]"><svg class="h-4 w-4 text-[#A5B4FC]" aria-hidden="true">
              <use href="#ic-cek" />
            </svg>Servis selesai</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#FFFFFF]" data-hitung="<?= (int) $servisSelesai ?>"><?= (int) $servisSelesai ?></dd>
        </div>
      </dl>
    </div>
  </section>

  <div class="no-print overflow-hidden border-b border-line bg-surface py-2.5" aria-hidden="true">
    <div class="animate-pita flex w-max items-center text-xs font-medium text-muted">
      <?php for ($u = 0; $u < 2; $u++): foreach (array_keys($tarifAcuan) as $nama): ?>
          <span class="flex items-center gap-2 whitespace-nowrap px-5"><span class="h-1.5 w-1.5 rounded-full bg-primary"></span><?= e($nama) ?></span>
      <?php endforeach;
      endfor; ?>
    </div>
  </div>

  <main class="flex-1" style="z-index: var(--z-base);">
    <section id="ringkasan" class="section-space border-b border-line bg-base">
      <div class="container-fluent grid gap-6 md:grid-cols-12">
        <div class="reveal fluent-card flex flex-wrap items-center gap-6 p-6 md:col-span-7">
          <?php if ($jadwalTerdekat !== null): ?>
            <?php
            $sisa      = (int) $jadwalTerdekat['sisa_hari'];
            $terlewat  = $sisa < 0;
            $angkaHari = $sisa === 0 ? '0' : (string) abs($sisa);
            ?>
            <div class="cincin <?= $terlewat ? 'overdue' : '' ?>" style="--p:<?= max(0, min(100, (int) round(abs($sisa) / max(1, (int) $siklusHari) * 100))) ?>">
              <strong style="color: <?= $terlewat ? 'var(--danger-text)' : 'var(--primary-text)' ?>;"><?= $angkaHari ?></strong>
            </div>
            <div class="min-w-0 flex-1">
              <p class="text-xs font-medium tracking-wider uppercase" style="color: <?= $terlewat ? 'var(--danger-text)' : 'var(--primary-text)' ?>;">Pengingat Servis</p>
              <h2 class="mt-1 text-xl font-bold text-ink"><?= $terlewat ? 'hari lewat jadwal servis' : ($sisa === 0 ? 'jadwal servis hari ini' : 'hari menuju servis rutin') ?></h2>
              <p class="mt-1 text-sm text-muted"><?= e((string) $jadwalTerdekat['nama_motor']) ?> (<span class="font-mono text-ink-secondary"><?= e((string) $jadwalTerdekat['plat_nomor']) ?></span>) &middot; target <span class="font-mono"><?= e(tanggalIndo($jadwalTerdekat['jatuh_tempo'])) ?></span>.</p>
              <a class="btn-primary no-print mt-4 px-4 py-2 text-xs" href="booking.php?motor=<?= (int) $jadwalTerdekat['motor_id'] ?>"><svg class="h-3.5 w-3.5" aria-hidden="true">
                  <use href="#ic-kalender" />
                </svg>Jadwalkan servis</a>
            </div>
          <?php else: ?>
            <div>
              <h2 class="text-xl font-bold text-ink">Belum ada pengingat servis</h2>
              <p class="mt-1 text-sm text-muted">Isi tanggal servis terakhir pada data motor agar pengingat otomatis aktif.</p>
              <button type="button" class="btn-primary no-print mt-4 px-4 py-2 text-xs" data-buka="modal-tambah-motor"><svg class="h-3.5 w-3.5" aria-hidden="true">
                  <use href="#ic-tambah" />
                </svg>Tambah atau lengkapi motor</button>
            </div>
          <?php endif; ?>
        </div>

        <div class="reveal fluent-card flex flex-col justify-center p-6 md:col-span-5" style="--d:80ms">
          <div class="flex items-center gap-3">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--purple-soft); color: var(--purple-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-hadiah" />
              </svg></span>
            <div>
              <p class="text-xs font-medium text-muted uppercase">Poin Member</p>
              <h2 class="font-mono text-xl font-bold text-ink"><span data-hitung="<?= (int) $poin ?>"><?= (int) $poin ?></span> poin</h2>
            </div>
          </div>
          <div class="mt-4 h-2 overflow-hidden rounded-full bg-subtle" aria-label="Progres poin member">
            <div class="h-full rounded-full" style="width:<?= (int) $persenPoin ?>%; background: linear-gradient(90deg, var(--primary), var(--purple));"></div>
          </div>
          <p class="mt-2.5 text-xs text-muted">
            <?php if ($poin >= $targetPoin): ?>
              Level Gold tercapai berdasarkan total transaksi tercatat.
            <?php else: ?>
              <strong class="font-mono text-ink"><?= (int) ($targetPoin - $poin) ?></strong> poin lagi menuju level Gold (1 poin per Rp1.000 nota).
            <?php endif; ?>
          </p>
        </div>
      </div>
    </section>

    <section id="motor-saya" class="section-space border-b border-line bg-surface">
      <div class="container-fluent">
        <div class="reveal flex flex-col justify-between gap-4 md:flex-row md:items-end">
          <div class="flex items-center gap-3.5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-motor" />
              </svg></span>
            <div>
              <h2 class="text-xl font-bold text-ink">Motor saya (<span class="font-mono"><?= count($motors) ?></span>)</h2>
              <p class="text-sm text-muted">Kelola data kendaraan, odometer, dan catatan servis terakhir.</p>
            </div>
          </div>
          <div class="no-print flex flex-col gap-2.5 sm:flex-row sm:items-end">
            <?php if ($motors !== []): ?>
              <div>
                <label for="cari-motor" class="block text-xs font-medium text-muted">Cari motor</label>
                <input id="cari-motor" type="search" placeholder="Merk, tipe, plat..." class="fluent-input mt-1 w-full sm:w-52">
              </div>
            <?php endif; ?>
            <button type="button" class="btn-primary" data-buka="modal-tambah-motor"><svg class="h-4 w-4 shrink-0" aria-hidden="true">
                <use href="#ic-tambah" />
              </svg>Tambah motor</button>
          </div>
        </div>

        <?php if ($errorMotor !== ''): ?>
          <div class="mt-5 rounded-lg border px-4 py-3 text-sm" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);"><?= e($errorMotor) ?></div>
        <?php endif; ?>

        <?php if ($motors === []): ?>
          <div class="fluent-card mt-6 p-8 text-center">
            <p class="text-sm text-muted">Belum ada motor terdaftar di akun Anda.</p>
            <button type="button" class="btn-primary no-print mt-4" data-buka="modal-tambah-motor">Tambah motor pertama</button>
          </div>
        <?php else: ?>
          <ul class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($motors as $m): ?>
              <?php $namaMotor = trim((string) $m['merk'] . ' ' . (string) $m['tipe']);
              $jmlSelesai = $servisPerMotor[(int) $m['id']] ?? 0; ?>
              <li class="reveal fluent-card fluent-card-hover flex flex-col justify-between gap-4 p-5" data-cari-motor="<?= e(strtolower($namaMotor . ' ' . $m['plat_nomor'])) ?>">
                <div class="flex items-start justify-between gap-3">
                  <div class="flex items-center gap-3">
                    <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary"><svg class="h-5 w-5" aria-hidden="true">
                        <use href="#ic-motor" />
                      </svg></span>
                    <div>
                      <h3 class="text-base font-semibold text-ink"><?= e($namaMotor) ?></h3>
                      <span class="mt-0.5 inline-block rounded-md bg-subtle px-2 py-0.5 font-mono text-xs font-semibold text-ink"><?= e((string) $m['plat_nomor']) ?></span>
                    </div>
                  </div>
                  <span class="badge badge-secondary"><?= (int) $jmlSelesai ?> selesai</span>
                </div>
                <dl class="flex flex-wrap gap-x-8 gap-y-2 border-y border-line py-3 text-xs">
                  <div>
                    <dt class="text-muted">Odometer</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink"><?= number_format((int) $m['odometer'], 0, ',', '.') ?> km</dd>
                  </div>
                  <div>
                    <dt class="text-muted">Servis terakhir</dt>
                    <dd class="mt-0.5 font-mono font-semibold text-ink"><?= e(tanggalIndo($m['servis_terakhir'] ?? null)) ?></dd>
                  </div>
                </dl>
                <div class="no-print flex flex-wrap gap-2">
                  <a class="btn-primary flex-1 px-3 py-2 text-xs" href="booking.php?motor=<?= (int) $m['id'] ?>"><svg class="h-3.5 w-3.5" aria-hidden="true">
                      <use href="#ic-kalender" />
                    </svg>Booking</a>
                  <button type="button" class="btn-ghost px-3 py-2 text-xs" data-edit-motor data-id="<?= (int) $m['id'] ?>" data-merk="<?= e((string) $m['merk']) ?>" data-tipe="<?= e((string) $m['tipe']) ?>" data-plat="<?= e((string) $m['plat_nomor']) ?>" data-km="<?= (int) $m['odometer'] ?>" data-servis="<?= e((string) ($m['servis_terakhir'] ?? '')) ?>"><svg class="h-3.5 w-3.5" aria-hidden="true">
                      <use href="#ic-edit" />
                    </svg>Edit</button>
                  <button type="button" class="btn-danger-outline" data-hapus-motor data-id="<?= (int) $m['id'] ?>" data-nama="<?= e($namaMotor . ' (' . $m['plat_nomor'] . ')') ?>"><svg class="h-3.5 w-3.5" aria-hidden="true">
                      <use href="#ic-hapus" />
                    </svg>Hapus</button>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </div>
    </section>

    <section id="riwayat" class="section-space border-b border-line bg-base">
      <div class="container-fluent">
        <div class="reveal flex flex-wrap items-end justify-between gap-4">
          <div class="flex items-center gap-3.5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--secondary-soft); color: var(--secondary-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-kunci" />
              </svg></span>
            <div>
              <h2 class="text-xl font-bold text-ink">Riwayat servis (<span class="font-mono"><?= count($riwayat) ?></span>)</h2>
              <p class="text-sm text-muted">Data diambil dari booking dan nota bengkel. Klik baris untuk melihat rincian.</p>
            </div>
          </div>
          <button type="button" class="btn-ghost no-print px-3.5 py-2 text-xs" onclick="window.print()"><svg class="h-3.5 w-3.5" aria-hidden="true">
              <use href="#ic-cetak" />
            </svg>Cetak halaman</button>
        </div>

        <?php if ($errorRiwayat !== ''): ?>
          <div class="mt-5 rounded-lg border px-4 py-3 text-sm" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);"><?= e($errorRiwayat) ?></div>
        <?php endif; ?>

        <?php if ($riwayat === [] && $errorRiwayat === ''): ?>
          <div class="fluent-card mt-6 p-8 text-center">
            <p class="text-sm text-muted">Belum ada riwayat booking atau servis pada akun ini.</p>
            <a href="booking.php" class="btn-primary no-print mt-4">Buat booking pertama</a>
          </div>
        <?php elseif ($riwayat !== []): ?>
          <div class="no-print mt-6 flex flex-wrap gap-2" role="group" aria-label="Filter riwayat berdasarkan motor">
            <button type="button" class="chip" data-filter="semua" aria-pressed="true">Semua motor</button>
            <?php foreach ($motors as $m): ?>
              <button type="button" class="chip" data-filter="<?= (int) $m['id'] ?>" aria-pressed="false"><?= e(trim((string) $m['merk'] . ' ' . (string) $m['tipe'])) ?></button>
            <?php endforeach; ?>
          </div>

          <ol class="mt-5 space-y-3">
            <?php foreach ($riwayat as $r): ?>
              <?php
              $tsBooking  = !empty($r['tanggal']) ? strtotime((string) $r['tanggal']) : false;
              $labelMotor = !empty($r['merk']) ? trim((string) $r['merk'] . ' ' . (string) $r['tipe']) : 'Motor telah dihapus';
              $labelPlat  = !empty($r['plat_nomor']) ? ' (' . $r['plat_nomor'] . ')' : '';
              $invoiceId  = (int) ($r['invoice_id'] ?? 0);
              $items      = $invoiceId > 0 ? ($itemsByInvoice[$invoiceId] ?? []) : [];
              $adaNota    = $invoiceId > 0 && $r['total_biaya'] !== null;
              $judulRow   = !empty($r['ringkasan_layanan']) ? (string) $r['ringkasan_layanan'] : (string) ($r['layanan'] ?? 'Servis motor');
              $statusRow  = (string) ($r['status'] ?? 'Menunggu');
              ?>
              <li class="history-item reveal fluent-card px-5" data-motor="<?= (int) ($r['motor_id'] ?? 0) ?>">
                <details>
                  <summary class="flex cursor-pointer list-none flex-wrap items-center gap-4 py-4 [&::-webkit-details-marker]:hidden">
                    <span class="w-16 shrink-0 font-mono text-lg font-bold leading-tight text-ink"><?= $tsBooking ? date('d', $tsBooking) : '-' ?><small class="block font-sans text-[11px] font-medium text-muted"><?= e(bulanTahunIndo($r['tanggal'] ?? null)) ?></small></span>
                    <span class="min-w-0 flex-1"><strong class="block truncate text-sm font-semibold text-ink"><?= e($judulRow) ?></strong><span class="block truncate text-xs text-muted"><?= e($labelMotor . $labelPlat) ?></span></span>
                    <span class="badge <?= kelasStatus($statusRow) ?>"><?= e($statusRow) ?></span>
                    <?php if ($adaNota): ?><strong class="font-mono text-sm font-bold text-ink"><?= e(rupiah((int) $r['total_biaya'])) ?></strong><?php else: ?><span class="text-xs text-muted">Belum ada nota</span><?php endif; ?>
                    <svg class="chev h-4 w-4 shrink-0 text-muted" aria-hidden="true">
                      <use href="#ic-chevron" />
                    </svg>
                  </summary>
                  <div class="space-y-4 border-t border-line pb-5 pt-4">
                    <dl class="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-4">
                      <div>
                        <dt class="text-xs text-muted">Kode booking</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-ink"><?= e((string) ($r['kode_booking'] ?? '-')) ?></dd>
                      </div>
                      <div>
                        <dt class="text-xs text-muted">Kode nota</dt>
                        <dd class="mt-0.5 font-mono font-semibold text-ink"><?= e((string) ($r['kode_nota'] ?? 'Belum terbit')) ?></dd>
                      </div>
                      <div>
                        <dt class="text-xs text-muted">Mekanik</dt>
                        <dd class="mt-0.5 font-medium text-ink"><?= !empty($r['nama_mekanik']) ? e((string) $r['nama_mekanik']) : 'Belum ditugaskan' ?></dd>
                      </div>
                      <div>
                        <dt class="text-xs text-muted">Jadwal</dt>
                        <dd class="mt-0.5 font-mono text-xs font-medium text-ink"><?= e(tanggalIndo($r['tanggal'] ?? null)) ?><?= !empty($r['jam']) ? ' · ' . e(substr((string) $r['jam'], 0, 5)) . ' WIB' : '' ?></dd>
                      </div>
                    </dl>
                    <?php if ($items !== []): ?>
                      <table class="w-full max-w-md border-collapse text-sm">
                        <thead>
                          <tr class="border-b border-line text-left text-xs text-muted">
                            <th class="py-1.5 font-medium">Rincian item nota</th>
                            <th class="py-1.5 text-right font-medium">Biaya</th>
                          </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                          <?php foreach ($items as $it): ?><tr>
                              <td class="py-2 text-ink-secondary"><?= e((string) $it['nama_item']) ?></td>
                              <td class="py-2 text-right font-mono text-ink"><?= e(rupiah((int) $it['harga'])) ?></td>
                            </tr><?php endforeach; ?>
                        </tbody>
                        <tfoot>
                          <tr class="border-t border-line-strong font-bold">
                            <td class="pt-2.5 text-ink">Total nota</td>
                            <td class="pt-2.5 text-right font-mono" style="color: var(--primary-text);"><?= e(rupiah((int) $r['total_biaya'])) ?></td>
                          </tr>
                        </tfoot>
                      </table>
                    <?php endif; ?>
                  </div>
                </details>
              </li>
            <?php endforeach; ?>
          </ol>
          <p id="riwayatKosong" class="fluent-card mt-4 p-6 text-center text-sm text-muted" hidden>Belum ada riwayat servis untuk motor yang dipilih.</p>
        <?php endif; ?>
      </div>
    </section>

    <section id="estimasi" class="no-print section-space border-b border-line bg-surface">
      <div class="container-fluent">
        <div class="reveal flex items-center gap-3.5">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" aria-hidden="true">
              <use href="#ic-hitung" />
            </svg></span>
          <div>
            <h2 class="text-xl font-bold text-ink">Estimasi biaya layanan</h2>
            <p class="text-sm text-muted">Pilih jenis pekerjaan untuk menghitung perkiraan biaya awal.</p>
          </div>
        </div>
        <div class="mt-6 grid gap-3 md:grid-cols-2 xl:grid-cols-3">
          <?php foreach ($tarifAcuan as $nama => $harga): ?>
            <label class="fluent-card flex cursor-pointer items-center justify-between gap-4 px-4 py-3.5 text-sm transition-colors hover:border-primary has-[:checked]:border-primary has-[:checked]:bg-[var(--primary-soft)]">
              <span class="flex items-center gap-3 font-medium text-ink"><input type="checkbox" class="layanan-check h-4 w-4 accent-[#0066FF]" data-nama="<?= e($nama) ?>" value="<?= (int) $harga ?>"><span><?= e($nama) ?></span></span>
              <strong class="font-mono font-bold text-ink"><?= e(rupiah((int) $harga)) ?></strong>
            </label>
          <?php endforeach; ?>
        </div>
        <div class="mt-6 flex flex-wrap items-center justify-between gap-4 border-t border-line pt-5">
          <div>
            <p class="text-xs text-muted">Perkiraan total awal</p><b id="totalEstimasi" class="font-mono text-2xl font-bold tabular-nums" style="color: var(--primary-text);">Rp0</b>
          </div>
          <a id="btnLanjutBooking" href="booking.php" class="btn-primary">Lanjut booking &rarr;</a>
        </div>
      </div>
    </section>

    <section id="voucher" class="no-print section-space border-b border-line bg-base">
      <div class="container-fluent">
        <div class="reveal flex items-center gap-3.5">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--warning-soft); color: var(--warning-text);"><svg class="h-5 w-5" aria-hidden="true">
              <use href="#ic-hadiah" />
            </svg></span>
          <div>
            <h2 class="text-xl font-bold text-ink">Voucher aktif (<span class="font-mono"><?= count($voucher) ?></span>)</h2>
            <p class="text-sm text-muted">Voucher yang diaktifkan admin dan masih berlaku hari ini.</p>
          </div>
        </div>
        <?php if ($voucher === []): ?>
          <p class="fluent-card mt-6 p-6 text-sm text-muted">Belum ada voucher aktif saat ini.</p>
        <?php else: ?>
          <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-3">
            <?php foreach ($voucher as $idx => $v): ?>
              <article class="reveal fluent-card fluent-card-hover flex flex-col justify-between gap-4 border-l-4 p-6" style="border-left-color: <?= $idx % 2 === 1 ? 'var(--purple)' : 'var(--primary)' ?>;">
                <div>
                  <h3 class="text-base font-bold text-ink"><?= e((string) $v['judul']) ?></h3>
                  <p class="mt-1 text-sm text-muted"><?= e((string) $v['syarat']) ?></p>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-dashed border-line-strong pt-4">
                  <small class="font-mono text-xs text-muted"><?= !empty($v['berlaku_sampai']) ? 'Berlaku s.d. ' . e(tanggalIndo($v['berlaku_sampai'])) : 'Tanpa batas waktu' ?></small>
                  <button type="button" class="btn-ghost px-3 py-1.5 font-mono text-xs" data-salin="<?= e((string) $v['kode']) ?>"><svg class="h-3.5 w-3.5" aria-hidden="true">
                      <use href="#ic-salin" />
                    </svg><?= e((string) $v['kode']) ?></button>
                </div>
              </article>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </section>

    <section id="data-diri" class="section-space border-b border-line bg-surface">
      <div class="container-fluent">
        <div class="reveal flex flex-wrap items-end justify-between gap-4">
          <div class="flex items-center gap-3.5">
            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--primary-soft); color: var(--primary-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-user" />
              </svg></span>
            <div>
              <h2 class="text-xl font-bold text-ink">Data diri</h2>
              <p class="text-sm text-muted">Informasi akun untuk konfirmasi antrean dan nota servis.</p>
            </div>
          </div>
          <button type="button" class="btn-ghost no-print px-3.5 py-2 text-xs" data-buka="modal-profil"><svg class="h-3.5 w-3.5" aria-hidden="true">
              <use href="#ic-edit" />
            </svg>Ubah data diri</button>
        </div>
        <dl class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
          <div class="reveal fluent-card flex items-center gap-3.5 p-5"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary"><svg class="h-4 w-4" aria-hidden="true">
                <use href="#ic-user" />
              </svg></span>
            <div class="min-w-0">
              <dt class="text-xs text-muted">Nama lengkap</dt>
              <dd class="mt-0.5 truncate text-sm font-semibold text-ink"><?= !empty($user['nama']) ? e((string) $user['nama']) : 'Belum diisi' ?></dd>
            </div>
          </div>
          <div class="reveal fluent-card flex items-center gap-3.5 p-5"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary"><svg class="h-4 w-4" aria-hidden="true">
                <use href="#ic-telepon" />
              </svg></span>
            <div class="min-w-0">
              <dt class="text-xs text-muted">Nomor WhatsApp</dt>
              <dd class="mt-0.5 truncate font-mono text-sm font-semibold text-ink"><?= !empty($user['whatsapp']) ? e((string) $user['whatsapp']) : 'Belum diisi' ?></dd>
            </div>
          </div>
          <div class="reveal fluent-card flex items-center gap-3.5 p-5"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary"><svg class="h-4 w-4" aria-hidden="true">
                <use href="#ic-surat" />
              </svg></span>
            <div class="min-w-0">
              <dt class="text-xs text-muted">Email</dt>
              <dd class="mt-0.5 truncate text-sm font-semibold text-ink"><?= !empty($user['email']) ? e((string) $user['email']) : 'Belum diisi' ?></dd>
            </div>
          </div>
          <div class="reveal fluent-card flex items-center gap-3.5 p-5"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary"><svg class="h-4 w-4" aria-hidden="true">
                <use href="#ic-pin" />
              </svg></span>
            <div class="min-w-0">
              <dt class="text-xs text-muted">Alamat</dt>
              <dd class="mt-0.5 truncate text-sm font-semibold text-ink"><?= !empty($user['alamat']) ? e((string) $user['alamat']) : 'Belum diisi' ?></dd>
            </div>
          </div>
        </dl>
      </div>
    </section>

    <section id="panduan" class="no-print section-space bg-base">
      <div class="container-fluent">
        <div class="reveal flex items-center gap-3.5">
          <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-md" style="background-color: var(--success-soft); color: var(--success-text);"><svg class="h-5 w-5" aria-hidden="true">
              <use href="#ic-cek" />
            </svg></span>
          <div>
            <h2 class="text-xl font-bold text-ink">Panduan akun dan garasi</h2>
            <p class="text-sm text-muted">Kebiasaan kecil agar data motor Anda bermanfaat.</p>
          </div>
        </div>
        <div class="mt-6 grid gap-4 md:grid-cols-2 xl:grid-cols-4">
          <article class="reveal fluent-card flex gap-4 p-5" style="--d:0ms"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle" style="color: var(--primary-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-speedo" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Perbarui odometer</h3>
              <p class="mt-1 text-xs text-muted">Catat angka terbaru agar riwayat kendaraan Anda tetap akurat.</p>
            </div>
          </article>
          <article class="reveal fluent-card flex gap-4 p-5" style="--d:60ms"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle" style="color: var(--secondary-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-telepon" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Nomor WhatsApp aktif</h3>
              <p class="mt-1 text-xs text-muted">Pastikan nomornya benar supaya bengkel mudah menghubungi Anda.</p>
            </div>
          </article>
          <article class="reveal fluent-card flex gap-4 p-5" style="--d:120ms"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle" style="color: var(--purple-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-surat" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Simpan nota</h3>
              <p class="mt-1 text-xs text-muted">Rincian nota membantu melacak pekerjaan yang sudah dilakukan.</p>
            </div>
          </article>
          <article class="reveal fluent-card flex gap-4 p-5" style="--d:180ms"><span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-md bg-subtle" style="color: var(--warning-text);"><svg class="h-5 w-5" aria-hidden="true">
                <use href="#ic-kunci" />
              </svg></span>
            <div>
              <h3 class="text-sm font-semibold text-ink">Catat keluhan</h3>
              <p class="mt-1 text-xs text-muted">Tulis kapan dan bagaimana keluhan muncul saat membuat booking.</p>
            </div>
          </article>
        </div>
        <div class="mt-8 border-t border-line">
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Bagaimana poin member dihitung?</span><svg class="chev h-4 w-4 shrink-0 text-muted" aria-hidden="true">
                <use href="#ic-chevron" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Setiap Rp1.000 pada nota tercatat sebagai 1 poin. Level Gold tercapai pada 750 poin.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Kenapa pengingat servis belum muncul?</span><svg class="chev h-4 w-4 shrink-0 text-muted" aria-hidden="true">
                <use href="#ic-chevron" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Isi tanggal servis terakhir lewat tombol Edit pada data motor.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Bagaimana memakai voucher?</span><svg class="chev h-4 w-4 shrink-0 text-muted" aria-hidden="true">
                <use href="#ic-chevron" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Salin kodenya, lalu tunjukkan atau sebutkan ke petugas bengkel. Periksa syarat dan masa berlakunya.</p>
          </details>
          <details class="border-b border-line">
            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Bisakah mendaftarkan lebih dari satu motor?</span><svg class="chev h-4 w-4 shrink-0 text-muted" aria-hidden="true">
                <use href="#ic-chevron" />
              </svg></summary>
            <p class="pb-3.5 text-sm text-ink-secondary">Bisa. Gunakan tombol Tambah motor untuk setiap kendaraan.</p>
          </details>
        </div>
      </div>
    </section>
  </main>

  <footer class="border-t border-line bg-surface py-6 text-xs text-muted">
    <div class="container-fluent flex flex-wrap items-center justify-between gap-4">
      <span><?= e((string) $cfgBengkel['nama_bengkel']) ?> Bengkel Motor</span>
      <a href="dashboard.php" class="hover:text-ink">Kembali ke Dashboard</a>
    </div>
  </footer>

  <dialog id="modal-profil" aria-labelledby="judul-modal-profil">
    <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
      <h2 id="judul-modal-profil" class="text-base font-bold text-ink">Ubah data diri</h2><button type="button" class="text-xs font-semibold hover:underline" style="color: var(--primary-text);" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php" class="space-y-4">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="aksi" value="profil">
      <div><label for="prof-nama" class="block text-xs font-medium text-ink">Nama lengkap</label><input id="prof-nama" type="text" name="nama" value="<?= e((string) $user['nama']) ?>" required class="fluent-input mt-1"></div>
      <div><label for="prof-tel" class="block text-xs font-medium text-ink">Nomor WhatsApp</label><input id="prof-tel" type="tel" name="telepon" value="<?= e((string) $user['whatsapp']) ?>" required class="fluent-input mt-1 font-mono"></div>
      <div><label for="prof-email" class="block text-xs font-medium text-ink">Email</label><input id="prof-email" type="email" name="email" value="<?= e((string) $user['email']) ?>" class="fluent-input mt-1"></div>
      <div><label for="prof-alamat" class="block text-xs font-medium text-ink">Alamat</label><input id="prof-alamat" type="text" name="alamat" value="<?= e((string) $user['alamat']) ?>" class="fluent-input mt-1"></div>
      <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn-ghost" data-tutup>Batal</button><button type="submit" class="btn-primary">Simpan profil</button></div>
    </form>
  </dialog>

  <dialog id="modal-tambah-motor" aria-labelledby="judul-modal-tambah">
    <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
      <h2 id="judul-modal-tambah" class="text-base font-bold text-ink">Tambah motor</h2><button type="button" class="text-xs font-semibold hover:underline" style="color: var(--primary-text);" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php" class="space-y-4">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="aksi" value="motor">
      <div><label for="add-merk" class="block text-xs font-medium text-ink">Merek</label><input id="add-merk" name="merk" list="daftar-merk" maxlength="30" required placeholder="Honda" class="fluent-input mt-1"></div>
      <datalist id="daftar-merk">
        <option value="Honda"></option>
        <option value="Yamaha"></option>
        <option value="Suzuki"></option>
        <option value="Kawasaki"></option>
      </datalist>
      <div><label for="add-tipe" class="block text-xs font-medium text-ink">Tipe</label><input id="add-tipe" name="tipe" maxlength="40" required placeholder="Vario 160" class="fluent-input mt-1"></div>
      <div><label for="add-plat" class="block text-xs font-medium text-ink">Plat nomor</label><input id="add-plat" name="plat" maxlength="15" required value="<?= count($motors) === 0 ? e((string) $user['plat_nomor']) : '' ?>" placeholder="B 1234 XYZ" class="fluent-input mt-1 font-mono uppercase"></div>
      <div><label for="add-km" class="block text-xs font-medium text-ink">Odometer (km)</label><input id="add-km" name="km" type="number" inputmode="numeric" min="0" max="999999" required placeholder="12000" class="fluent-input mt-1 font-mono"></div>
      <div><label for="add-servis" class="block text-xs font-medium text-ink">Tanggal servis terakhir <span class="font-normal text-muted">(opsional)</span></label><input id="add-servis" name="servis_terakhir" type="date" max="<?= date('Y-m-d') ?>" class="fluent-input mt-1 font-mono"></div>
      <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn-ghost" data-tutup>Batal</button><button type="submit" class="btn-primary">Simpan motor</button></div>
    </form>
  </dialog>

  <dialog id="modal-edit-motor" aria-labelledby="judul-modal-edit">
    <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
      <h2 id="judul-modal-edit" class="text-base font-bold text-ink">Edit data motor</h2><button type="button" class="text-xs font-semibold hover:underline" style="color: var(--primary-text);" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php" class="space-y-4">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="aksi" value="edit_motor"><input type="hidden" name="motor_id" id="edit-motor-id" value="">
      <div><label for="edit-merk" class="block text-xs font-medium text-ink">Merek</label><input id="edit-merk" name="merk" list="daftar-merk" maxlength="30" required class="fluent-input mt-1"></div>
      <div><label for="edit-tipe" class="block text-xs font-medium text-ink">Tipe</label><input id="edit-tipe" name="tipe" maxlength="40" required class="fluent-input mt-1"></div>
      <div><label for="edit-plat" class="block text-xs font-medium text-ink">Plat nomor</label><input id="edit-plat" name="plat" maxlength="15" required class="fluent-input mt-1 font-mono uppercase"></div>
      <div><label for="edit-km" class="block text-xs font-medium text-ink">Odometer (km)</label><input id="edit-km" name="km" type="number" inputmode="numeric" min="0" max="999999" required class="fluent-input mt-1 font-mono"></div>
      <div><label for="edit-servis" class="block text-xs font-medium text-ink">Tanggal servis terakhir <span class="font-normal text-muted">(opsional)</span></label><input id="edit-servis" name="servis_terakhir" type="date" max="<?= date('Y-m-d') ?>" class="fluent-input mt-1 font-mono"></div>
      <div class="flex justify-end gap-2 pt-2"><button type="button" class="btn-ghost" data-tutup>Batal</button><button type="submit" class="btn-primary">Simpan perubahan</button></div>
    </form>
  </dialog>

  <dialog id="modal-hapus-motor" aria-labelledby="judul-modal-hapus">
    <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
      <h2 id="judul-modal-hapus" class="text-base font-bold text-ink">Hapus motor</h2><button type="button" class="text-xs font-semibold hover:underline" style="color: var(--primary-text);" data-tutup>Tutup</button>
    </div>
    <p class="text-sm text-ink-secondary">Anda yakin ingin menghapus data <strong id="hapus-motor-nama" class="text-ink"></strong> dari garasi Anda?</p>
    <form method="post" action="../../backend/config/profil.php" class="mt-6 flex justify-end gap-2">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>"><input type="hidden" name="aksi" value="hapus_motor"><input type="hidden" name="motor_id" id="hapus-motor-id" value="">
      <button type="button" class="btn-ghost" data-tutup>Batal</button><button type="submit" class="btn-danger-outline">Ya, hapus motor</button>
    </form>
  </dialog>

  <script src="../assets/js/profil.js" defer></script>
</body>

</html>