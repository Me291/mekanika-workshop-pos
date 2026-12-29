<?php
declare(strict_types=1);

require_once __DIR__ . '/../../backend/user/nota_data.php';
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nota Digital — <?= e((string) ($cfgBengkel['nama_bengkel'] ?? 'Mekanika')) ?></title>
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
  <link rel="stylesheet" href="../assets/css/nota.css">
</head>

<body class="flex min-h-[100dvh] flex-col bg-base text-ink antialiased selection:bg-primary selection:text-white">
  <?php require_once __DIR__ . '/partials/navbar.php'; ?>

  <section class="hero-ambient border-b border-line pt-24 pb-10 text-[#F2F2F2] lg:pt-28">
    <div class="container-fluent">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <a href="dashboard.php" class="mb-2 inline-flex items-center gap-1.5 text-xs text-[#CCCCCC] transition-colors hover:text-[#FFFFFF]">Kembali ke Beranda</a>
          <h1 class="text-2xl font-bold tracking-tight text-[#FFFFFF] sm:text-3xl">Nota Digital</h1>
          <p class="mt-1 text-sm text-[#CCCCCC]">Cek rincian biaya jasa, sparepart, dan cetak atau simpan nota sebagai PDF.</p>
        </div>
        <a href="riwayat.php" class="btn-ghost-dark text-xs">Lihat Riwayat Servis</a>
      </div>

      <dl class="mt-7 grid grid-cols-2 gap-4 lg:grid-cols-12">
        <div class="col-span-2 rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-6">
          <dt class="text-xs text-[#CCCCCC]">Total nilai nota</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#60A5FA]"><?= rupiah($totalBiaya) ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="text-xs text-[#CCCCCC]">Jumlah nota</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#FFFFFF]"><?= (int) $totalNota ?></dd>
        </div>
        <div class="rounded-lg border border-white/10 bg-white/5 p-4 lg:col-span-3">
          <dt class="text-xs text-[#CCCCCC]">Nota lunas</dt>
          <dd class="mt-1 font-mono text-2xl font-bold tabular-nums text-[#34D399]"><?= (int) $totalLunas ?></dd>
        </div>
      </dl>
    </div>
  </section>

  <main class="container-fluent flex-1 space-y-6 py-8" style="z-index: var(--z-base);">
    <?php if ($errorDb !== ''): ?>
      <div role="alert" class="rounded-lg border px-4 py-3 text-sm" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);"><?= e($errorDb) ?></div>
    <?php endif; ?>

    <form method="GET" action="nota.php" class="fluent-card p-5">
      <div class="grid items-end gap-4 md:grid-cols-12">
        <div class="md:col-span-5">
          <label for="q" class="block text-xs font-medium text-ink">Cari kode nota, layanan, atau plat</label>
          <input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Contoh: INV-003, kampas rem, B 1234 XYZ" class="fluent-input mt-1.5 font-mono text-xs">
        </div>
        <div class="md:col-span-3">
          <label for="motor" class="block text-xs font-medium text-ink">Motor</label>
          <select id="motor" name="motor" class="fluent-input mt-1.5 text-xs">
            <option value="0">Semua motor</option>
            <?php foreach ($motors as $m): ?>
              <option value="<?= (int) $m['id'] ?>" <?= $motorId === (int) $m['id'] ? 'selected' : '' ?>><?= e((string) $m['merk'] . ' ' . (string) $m['tipe']) ?> (<?= e((string) $m['plat_nomor']) ?>)</option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="md:col-span-2">
          <label for="status" class="block text-xs font-medium text-ink">Status bayar</label>
          <select id="status" name="status" class="fluent-input mt-1.5 text-xs">
            <option value="">Semua status</option>
            <option value="Lunas" <?= $status === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
            <option value="Belum Lunas" <?= $status === 'Belum Lunas' ? 'selected' : '' ?>>Belum Lunas</option>
          </select>
        </div>
        <div class="flex gap-2 md:col-span-2">
          <button type="submit" class="btn-primary flex-1 px-4 py-2 text-xs">Filter</button>
          <?php if ($adaFilter): ?><a href="nota.php" class="btn-ghost px-3 py-2 text-xs">Reset</a><?php endif; ?>
        </div>
      </div>
    </form>

    <?php if ($notaList === []): ?>
      <div class="fluent-card p-12 text-center">
        <h2 class="text-base font-semibold text-ink"><?= $adaFilter ? 'Nota tidak ditemukan' : 'Belum ada nota digital' ?></h2>
        <p class="mt-1 text-sm text-muted"><?= $adaFilter ? 'Coba ubah filter atau kata kunci pencarian Anda.' : 'Nota akan otomatis tersedia di sini setelah servis selesai.' ?></p>
        <div class="mt-5">
          <?php if ($adaFilter): ?><a href="nota.php" class="btn-ghost">Reset filter</a><?php else: ?><a href="booking.php" class="btn-primary">Booking servis</a><?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
        <?php foreach ($notaList as $r): ?>
          <?php
          $items = $invoiceItems[(int) $r['id']] ?? [];
          $isLunas = (($r['status_bayar'] ?? '') === 'Lunas');
          $kodeNota = (string) $r['kode_nota'];
          $dialogId = 'nota-' . preg_replace('/[^A-Za-z0-9_-]/', '', $kodeNota);
          $labelMotor = trim((string) ($r['merk'] ?? '') . ' ' . (string) ($r['tipe'] ?? ''));
          if ($labelMotor === '') {
            $labelMotor = 'Motor';
          }
          ?>
          <article class="fluent-card fluent-card-hover flex flex-col overflow-hidden border-l-4" style="border-left-color: <?= $isLunas ? 'var(--success)' : 'var(--warning)' ?>;">
            <div class="flex items-start justify-between gap-3 border-b border-line bg-subtle/60 px-5 py-4">
              <div>
                <p class="text-[11px] font-medium tracking-wide text-muted uppercase">Nota Digital</p>
                <h2 class="mt-0.5 font-mono text-base font-bold text-ink"><?= e($kodeNota) ?></h2>
                <p class="mt-0.5 font-mono text-xs text-muted"><?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'Belum dibayar' ?></p>
              </div>
              <span class="badge <?= $isLunas ? 'badge-success' : 'badge-warning' ?>"><?= e((string) $r['status_bayar']) ?></span>
            </div>

            <div class="flex flex-1 flex-col p-5">
              <p class="text-sm font-semibold text-ink"><?= e($labelMotor) ?> <span class="font-mono text-xs font-normal text-muted">&middot; <?= e((string) ($r['plat_nomor'] ?? '-')) ?></span></p>
              <p class="mt-1 text-xs text-muted"><?= e((string) $r['ringkasan_layanan']) ?></p>

              <div class="mt-4 flex-1 space-y-2 border-t border-dashed border-line-strong pt-3 text-xs">
                <?php if ($items !== []): ?>
                  <?php foreach (array_slice($items, 0, 3) as $it): ?>
                    <div class="flex justify-between gap-2 text-ink-secondary">
                      <span class="truncate"><?= e((string) $it['nama_item']) ?></span>
                      <span class="shrink-0 font-mono font-medium text-ink"><?= rupiah((int) $it['harga']) ?></span>
                    </div>
                  <?php endforeach; ?>
                  <?php if (count($items) > 3): ?><p class="text-[11px] text-muted">+ <?= count($items) - 3 ?> item lainnya</p><?php endif; ?>
                <?php endif; ?>
              </div>

              <div class="mt-5 flex items-center justify-between gap-3 border-t border-line pt-4">
                <div>
                  <p class="text-[11px] text-muted">Total biaya</p>
                  <p class="font-mono text-lg font-bold tabular-nums" style="color: var(--primary-text);"><?= rupiah((int) $r['total_biaya']) ?></p>
                </div>
                <button type="button" data-nota="<?= e($dialogId) ?>" class="btn-primary px-4 py-2 text-xs">Cetak / PDF</button>
              </div>
            </div>
          </article>

          <dialog id="<?= e($dialogId) ?>" class="p-6">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-4">
              <div class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-md bg-primary text-sm font-bold text-white">M</span>
                <div>
                  <h3 class="text-base font-bold leading-tight text-ink">Nota <span class="font-mono"><?= e($kodeNota) ?></span></h3>
                  <p class="font-mono text-xs text-muted">Mekanika &middot; <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : '-' ?></p>
                </div>
              </div>
              <span class="badge <?= $isLunas ? 'badge-success' : 'badge-warning' ?>"><?= e((string) $r['status_bayar']) ?></span>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-3 text-xs">
              <div>
                <p class="text-muted">Pelanggan</p>
                <p class="mt-0.5 font-semibold text-ink"><?= e($namaUser) ?></p>
              </div>
              <div>
                <p class="text-muted">Motor</p>
                <p class="mt-0.5 font-semibold text-ink"><?= e($labelMotor) ?> (<span class="font-mono"><?= e((string) ($r['plat_nomor'] ?? '-')) ?></span>)</p>
              </div>
              <?php if (!empty($r['kode_booking'])): ?>
                <div>
                  <p class="text-muted">Kode Booking</p>
                  <p class="mt-0.5 font-mono font-semibold text-ink"><?= e((string) $r['kode_booking']) ?></p>
                </div>
              <?php endif; ?>
              <?php if (!empty($r['nama_mekanik'])): ?>
                <div>
                  <p class="text-muted">Mekanik</p>
                  <p class="mt-0.5 font-semibold text-ink"><?= e((string) $r['nama_mekanik']) ?></p>
                </div>
              <?php endif; ?>
            </div>

            <dl class="mt-4 border-t border-line pt-2 text-xs">
              <?php if ($items !== []): ?>
                <?php foreach ($items as $item): ?>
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
                <dt class="text-ink">Total Pembayaran</dt>
                <dd class="font-mono text-base" style="color: var(--primary-text);"><?= rupiah((int) $r['total_biaya']) ?></dd>
              </div>
            </dl>

            <?php if (!empty($r['catatan_mekanik'])): ?>
              <p class="mt-4 rounded-md border border-line bg-subtle p-3 text-xs text-ink-secondary"><strong class="font-semibold text-ink">Catatan mekanik:</strong> <?= e((string) $r['catatan_mekanik']) ?></p>
            <?php endif; ?>

            <p class="mt-4 text-center text-[11px] text-muted">Terima kasih telah mempercayakan perawatan motor Anda di Mekanika.</p>

            <div class="tanpa-cetak mt-5 flex gap-2.5">
              <button type="button" data-cetak-nota class="btn-primary flex-1 text-xs">Cetak / simpan PDF</button>
              <button type="button" data-tutup-nota class="btn-ghost px-4 text-xs">Tutup</button>
            </div>
          </dialog>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <footer class="tanpa-cetak border-t border-line bg-surface py-6 text-xs text-muted">
    <div class="container-fluent flex flex-wrap items-center justify-between gap-4">
      <span>&copy; <?= date('Y') ?> <strong class="text-ink">Mekanika</strong> &middot; Nota Digital</span>
      <a href="dashboard.php" class="hover:text-ink">Kembali ke Beranda</a>
    </div>
  </footer>

  <script src="../assets/js/nota.js" defer></script>
</body>

</html>