<?php
// frontend/user/riwayat.php
declare(strict_types=1);
require_once __DIR__ . '/../../backend/user/riwayat_data.php';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Riwayat Servis — <?= e((string) ($cfgBengkel['nama_bengkel'] ?? 'Mekanika')) ?></title>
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
  <link rel="stylesheet" href="../assets/css/riwayat.css">
</head>

<body class="flex min-h-[100dvh] flex-col bg-base text-ink antialiased selection:bg-primary selection:text-white">
  <?php require_once __DIR__ . '/partials/navbar.php'; ?>

  <section class="hero-ambient border-b border-line pt-24 pb-10 text-[#F2F2F2] lg:pt-28">
    <div class="container-fluent">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <a href="dashboard.php" class="mb-2 inline-flex items-center gap-1.5 text-xs text-[#CCCCCC] transition-colors hover:text-[#FFFFFF]">
            <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m15 18-6-6 6-6" />
            </svg>
            Kembali ke Beranda
          </a>
          <h1 class="text-2xl font-bold tracking-tight text-[#FFFFFF] sm:text-3xl">Riwayat Servis</h1>
          <p class="mt-1 text-sm text-[#CCCCCC]">Seluruh catatan pengerjaan dan nota digital untuk akun <?= e($namaUser) ?>.</p>
        </div>
        <a href="booking.php" class="btn-primary text-xs">
          <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round">
            <path d="M12 5v14M5 12h14" />
          </svg>
          <span>Booking servis baru</span>
        </a>
      </div>

      <dl class="mt-7 grid grid-cols-2 gap-4 lg:grid-cols-12">
        <div class="col-span-2 rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-6">
          <dt class="text-xs text-[#CCCCCC]">Total biaya servis</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#60A5FA]"><?= rupiah($totalBiaya) ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="text-xs text-[#CCCCCC]">Total servis tampil</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#FFFFFF]"><?= (int) $totalServis ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="text-xs text-[#CCCCCC]">Servis terakhir</dt>
          <dd class="mt-1 font-mono text-xl font-bold tabular-nums text-[#FFFFFF]"><?= $tglTerakhir ? date('d-m-Y', strtotime((string) $tglTerakhir)) : '-' ?></dd>
        </div>
      </dl>
    </div>
  </section>

  <main class="container-fluent flex-1 space-y-6 py-8" style="z-index: var(--z-base);">
    <?php if (!empty($errorDb)): ?>
      <div role="alert" class="rounded-lg border px-4 py-3 text-sm" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);">
        <?= e((string) $errorDb) ?>
      </div>
    <?php endif; ?>

    <form method="GET" action="riwayat.php" class="fluent-card p-5">
      <div class="grid items-end gap-4 md:grid-cols-12">
        <div class="md:col-span-5">
          <label for="q" class="block text-xs font-medium text-ink">Cari nota, layanan, atau plat</label>
          <input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Contoh: INV-003, oli, B 1234 XYZ" class="fluent-input mt-1.5 font-mono text-xs">
        </div>
        <div class="md:col-span-3">
          <label for="motor" class="block text-xs font-medium text-ink">Motor</label>
          <select id="motor" name="motor" class="fluent-input mt-1.5 text-xs">
            <option value="0">Semua motor</option>
            <?php foreach ($motors as $m): ?>
              <option value="<?= (int) $m['id'] ?>" <?= $motorId === (int) $m['id'] ? 'selected' : '' ?>>
                <?= e((string) $m['merk'] . ' ' . (string) $m['tipe']) ?> (<?= e((string) $m['plat_nomor']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <label for="dari" class="block text-xs font-medium text-ink">Dari tanggal</label>
          <input id="dari" name="dari" type="date" value="<?= e($dari) ?>" class="fluent-input mt-1.5 font-mono text-xs">
        </div>
        <div class="flex gap-2 md:col-span-2">
          <button type="submit" class="btn-primary flex-1 px-4 py-2 text-xs">Filter</button>
          <?php if ($adaFilter): ?>
            <a href="riwayat.php" class="btn-ghost px-3 py-2 text-xs">Reset</a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <?php if ($riwayatList === []): ?>
      <div class="fluent-card p-12 text-center">
        <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-md bg-subtle text-muted">
          <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M3 12a9 9 0 1 0 3-6.7L3 8M3 3v5h5M12 7v5l3 3" />
          </svg>
        </span>
        <h2 class="mt-4 text-base font-semibold text-ink"><?= $adaFilter ? 'Tidak ada riwayat yang cocok' : 'Belum ada riwayat servis' ?></h2>
        <p class="mt-1 text-sm text-muted"><?= $adaFilter ? 'Coba ubah kata kunci atau reset filter pencarian Anda.' : 'Setelah servis selesai dan dibayar, nota digital akan muncul di sini.' ?></p>
        <div class="mt-5">
          <?php if ($adaFilter): ?><a href="riwayat.php" class="btn-ghost">Reset filter</a><?php else: ?><a href="booking.php" class="btn-primary">Booking servis sekarang</a><?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="space-y-3.5">
        <?php foreach ($riwayatList as $r): ?>
          <?php
          $isLunas = (($r['status_bayar'] ?? '') === 'Lunas');
          $kodeNota = (string) $r['kode_nota'];
          $dialogId = 'nota-' . preg_replace('/[^A-Za-z0-9_-]/', '', $kodeNota);
          ?>
          <article class="fluent-card fluent-card-hover flex flex-wrap items-center gap-4 border-l-4 p-5" style="border-left-color: <?= $isLunas ? 'var(--success)' : 'var(--warning)' ?>;">
            <div class="flex h-11 w-11 shrink-0 items-center justify-center rounded-md bg-subtle text-ink-secondary">
              <svg aria-hidden="true" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                <path d="M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
              </svg>
            </div>
            <div class="min-w-0 flex-1">
              <div class="flex flex-wrap items-center gap-2">
                <span class="font-mono text-xs font-bold" style="color: var(--primary-text);"><?= e($kodeNota) ?></span>
                <span class="badge <?= $isLunas ? 'badge-success' : 'badge-warning' ?>"><?= e((string) $r['status_bayar']) ?></span>
                <span class="font-mono text-xs text-muted">&middot; <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'Belum dibayar' ?></span>
              </div>
              <h2 class="mt-1 text-sm font-semibold text-ink"><?= e((string) $r['ringkasan_layanan']) ?></h2>
              <p class="mt-0.5 text-xs text-muted">
                <?= e((string) $r['merk'] . ' ' . (string) $r['tipe']) ?> &middot; <span class="font-mono"><?= e((string) $r['plat_nomor']) ?></span>
                <?php if (!empty($r['nama_mekanik'])): ?>&middot; Mekanik: <?= e((string) $r['nama_mekanik']) ?><?php endif; ?>
              </p>
            </div>
            <div class="flex w-full items-center justify-between gap-4 border-t border-line pt-3 sm:w-auto sm:justify-end sm:border-t-0 sm:pt-0">
              <p class="font-mono text-base font-bold tabular-nums text-ink"><?= rupiah((int) $r['total_biaya']) ?></p>
              <button type="button" data-nota="<?= e($dialogId) ?>" class="btn-ghost px-3.5 py-2 text-xs">
                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                  <path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7Z" />
                </svg>
                <span>Lihat Nota</span>
              </button>
            </div>
          </article>

          <dialog id="<?= e($dialogId) ?>" class="p-6">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-4">
              <div>
                <p class="text-[11px] font-semibold tracking-wide uppercase" style="color: var(--primary-text);">Nota Digital</p>
                <h3 class="mt-0.5 font-mono text-lg font-bold text-ink"><?= e($kodeNota) ?></h3>
                <p class="mt-0.5 font-mono text-xs text-muted">Mekanika &middot; <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : '-' ?></p>
              </div>
              <span class="badge <?= $isLunas ? 'badge-success' : 'badge-warning' ?>"><?= e((string) $r['status_bayar']) ?></span>
            </div>

            <div class="mt-4 space-y-1 text-xs text-muted">
              <p><strong class="text-ink">Pelanggan:</strong> <?= e($namaUser) ?></p>
              <p><strong class="text-ink">Motor:</strong> <?= e((string) $r['merk'] . ' ' . (string) $r['tipe']) ?> (<span class="font-mono"><?= e((string) $r['plat_nomor']) ?></span>)</p>
              <?php if (!empty($r['kode_booking'])): ?><p><strong class="text-ink">Kode Booking:</strong> <span class="font-mono"><?= e((string) $r['kode_booking']) ?></span></p><?php endif; ?>
              <?php if (!empty($r['nama_mekanik'])): ?><p><strong class="text-ink">Mekanik:</strong> <?= e((string) $r['nama_mekanik']) ?></p><?php endif; ?>
            </div>

            <dl class="mt-4 border-t border-line pt-2 text-xs">
              <?php if (!empty($invoiceItems[(int) $r['id']])): ?>
                <?php foreach ($invoiceItems[(int) $r['id']] as $item): ?>
                  <div class="flex justify-between gap-4 border-b border-line py-2">
                    <dt class="text-ink-secondary"><?= e((string) $item['nama_item']) ?></dt>
                    <dd class="font-mono font-medium text-ink"><?= rupiah((int) $item['harga']) ?></dd>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="flex justify-between gap-4 border-b border-line py-2">
                  <dt class="text-ink-secondary"><?= e((string) $r['ringkasan_layanan']) ?></dt>
                  <dd class="font-mono font-medium text-ink"><?= rupiah((int) $r['total_biaya']) ?></dd>
                </div>
              <?php endif; ?>
              <div class="flex items-center justify-between pt-3 text-sm font-bold">
                <dt class="text-ink">Total</dt>
                <dd class="font-mono text-base" style="color: var(--primary-text);"><?= rupiah((int) $r['total_biaya']) ?></dd>
              </div>
            </dl>

            <?php if (!empty($r['catatan_mekanik'])): ?>
              <p class="mt-4 rounded-md border border-line bg-subtle p-3 text-xs text-ink-secondary"><strong class="font-semibold text-ink">Catatan mekanik:</strong> <?= e((string) $r['catatan_mekanik']) ?></p>
            <?php endif; ?>

            <div class="tanpa-cetak mt-5 flex gap-2.5">
              <button type="button" class="btn-cetak-nota btn-primary flex-1 text-xs">Cetak / simpan PDF</button>
              <button type="button" data-tutup-nota class="btn-ghost px-4 text-xs">Tutup</button>
            </div>
          </dialog>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <footer class="tanpa-cetak border-t border-line bg-surface py-6 text-xs text-muted">
    <div class="container-fluent flex flex-wrap items-center justify-between gap-4">
      <span>&copy; <?= date('Y') ?> <strong class="text-ink">Mekanika</strong> &middot; Riwayat Servis</span>
      <a href="dashboard.php" class="hover:text-ink">Kembali ke Beranda</a>
    </div>
  </footer>

  <script src="../assets/js/riwayat.js" defer></script>
</body>

</html>