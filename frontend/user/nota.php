<?php
// frontend/user/nota.php
session_start();
require_once __DIR__ . '/../../backend/config/database.php';

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

$userId   = (int) $_SESSION['user_id'];
$namaUser = $_SESSION['nama'] ?? 'Pelanggan';

// Filter dari URL (GET)
$q       = trim($_GET['q'] ?? '');
$status  = trim($_GET['status'] ?? '');
$motorId = (int) ($_GET['motor'] ?? 0);

// Ambil daftar motor milik user untuk dropdown filter
$motors = [];
try {
  $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
  $motors = [];
}

// Bangun query filter
$where  = ['i.user_id = ?'];
$params = [$userId];

if ($motorId > 0) {
  $where[]  = 'i.motor_id = ?';
  $params[] = $motorId;
}

if ($status === 'Lunas' || $status === 'Belum Lunas') {
  $where[]  = 'i.status_bayar = ?';
  $params[] = $status;
}

if ($q !== '') {
  $where[] = '(i.kode_nota LIKE ? OR i.ringkasan_layanan LIKE ? OR m.plat_nomor LIKE ?)';
  $like    = '%' . $q . '%';
  array_push($params, $like, $like, $like);
}

$sqlWhere = implode(' AND ', $where);

$notaList     = [];
$invoiceItems = [];
$totalNota    = 0;
$totalLunas   = 0;
$totalBiaya   = 0;

try {
  $stmt = $pdo->prepare("
        SELECT
            i.*,
            m.merk,
            m.tipe,
            m.plat_nomor,
            b.kode_booking,
            b.nama_mekanik,
            b.catatan_mekanik
        FROM invoices i
        JOIN motors m ON m.id = i.motor_id
        LEFT JOIN bookings b ON b.id = i.booking_id
        WHERE {$sqlWhere}
        ORDER BY i.tanggal_bayar DESC, i.id DESC
    ");
  $stmt->execute($params);
  $notaList = $stmt->fetchAll(PDO::FETCH_ASSOC);

  $totalNota = count($notaList);
  if ($totalNota > 0) {
    $ids = array_column($notaList, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtItems = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
    $stmtItems->execute($ids);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
      $invoiceItems[(int) $item['invoice_id']][] = $item;
    }

    foreach ($notaList as $row) {
      $totalBiaya += (int) $row['total_biaya'];
      if ($row['status_bayar'] === 'Lunas') {
        $totalLunas++;
      }
    }
  }
} catch (PDOException $ex) {
  $notaList = [];
}

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int $angka): string
{
  return 'Rp' . number_format($angka, 0, ',', '.');
}

$adaFilter = ($q !== '' || $status !== '' || $motorId > 0);
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Nota Digital: Mekanika</title>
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

    dialog {
      margin: auto;
      width: min(28rem, calc(100% - 2rem));
    }

    dialog::backdrop {
      background: rgb(24 24 27 / .65);
    }

    @media print {
      body * {
        visibility: hidden;
      }

      dialog[open],
      dialog[open] * {
        visibility: visible;
      }

      dialog[open] {
        position: absolute;
        inset: 0;
        margin: 0 auto;
        border: 0;
        box-shadow: none;
        width: 100%;
        max-width: 100%;
      }

      .tanpa-cetak {
        display: none !important;
      }
    }

    .hero-nota {
      background: radial-gradient(50rem 24rem at 85% 20%, rgb(194 65 12 / .26), transparent 65%), var(--ink);
    }

    .sobek {
      border-top: 2px dashed var(--line);
    }
  </style>
</head>

<body class="bg-canvas font-sans text-[13px] text-ink antialiased min-h-screen flex flex-col">

  <!-- Header -->
  <header class="sticky top-0 z-40 bg-ink text-white border-b border-zinc-800">
    <nav class="mx-auto flex max-w-6xl items-center justify-between px-5 py-3">
      <a href="dashboard.php" class="flex items-center gap-2">
        <span class="flex h-7 w-7 items-center justify-center rounded bg-accent font-display text-sm font-bold">M</span>
        <span class="font-display text-base font-bold">Mekanika</span>
      </a>
      <div class="hidden items-center gap-6 text-xs text-zinc-300 md:flex">
        <a href="dashboard.php" class="hover:text-white">Beranda</a>
        <a href="booking.php" class="hover:text-white">Booking</a>
        <a href="riwayat.php" class="hover:text-white">Riwayat</a>
        <a href="nota.php" class="font-semibold text-white">Nota</a>
        <a href="profil.php" class="hover:text-white">Profil</a>
      </div>
      <div class="flex items-center gap-2">
        <a href="dashboard.php" class="rounded-md border border-zinc-700 px-3 py-1.5 text-xs font-semibold hover:border-white md:hidden">Beranda</a>
        <a href="../../backend/config/auth.php?aksi=logout" class="flex items-center gap-1.5 rounded-md border border-zinc-700 px-3.5 py-2 text-xs font-semibold hover:border-white">
          <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10 4H4v16h6M15 8l4 4-4 4M19 12H9" />
          </svg>
          Keluar
        </a>
      </div>
    </nav>
  </header>

  <!-- Hero & Ringkasan -->
  <section class="hero-nota text-white py-10">
    <div class="mx-auto max-w-6xl px-5">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <a href="dashboard.php" class="inline-flex items-center gap-1.5 text-xs text-zinc-400 hover:text-white mb-2">
            <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
              <path d="m15 18-6-6 6-6" />
            </svg>
            Kembali ke Beranda
          </a>
          <h1 class="font-display text-2xl sm:text-3xl font-bold tracking-tight">Nota Digital</h1>
          <p class="mt-1 text-xs text-zinc-300">Cek rincian biaya jasa, sparepart, dan cetak atau simpan nota sebagai PDF.</p>
        </div>
        <a href="riwayat.php" class="rounded-md border border-zinc-700 px-4 py-2.5 text-xs font-semibold hover:border-white">
          Lihat Riwayat Servis
        </a>
      </div>

      <dl class="mt-7 grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div class="rounded-xl border border-zinc-700/80 bg-white/5 backdrop-blur px-4 py-3.5">
          <dt class="text-[11px] text-zinc-400">Jumlah nota</dt>
          <dd class="mt-1 font-display text-2xl font-bold"><?= $totalNota ?></dd>
        </div>
        <div class="rounded-xl border border-zinc-700/80 bg-white/5 backdrop-blur px-4 py-3.5">
          <dt class="text-[11px] text-zinc-400">Nota lunas</dt>
          <dd class="mt-1 font-display text-2xl font-bold text-emerald-400"><?= $totalLunas ?></dd>
        </div>
        <div class="rounded-xl border border-zinc-700/80 bg-white/5 backdrop-blur px-4 py-3.5">
          <dt class="text-[11px] text-zinc-400">Total nilai nota</dt>
          <dd class="mt-1 font-display text-2xl font-bold text-orange-400"><?= rupiah($totalBiaya) ?></dd>
        </div>
      </dl>
    </div>
  </section>

  <!-- Konten Utama -->
  <main class="mx-auto w-full max-w-6xl flex-1 px-5 py-8 space-y-6">

    <!-- Filter -->
    <form method="GET" action="nota.php" class="rounded-2xl border border-line bg-surface p-4 sm:p-5">
      <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-5 items-end">
        <div class="lg:col-span-2">
          <label for="q" class="block text-[11px] font-semibold text-muted mb-1">Cari kode nota, layanan, atau plat</label>
          <input id="q" name="q" type="text" value="<?= e($q) ?>" placeholder="Contoh: INV-003, kampas rem, B 1234 XYZ"
            class="w-full rounded-lg border border-line bg-canvas px-3 py-2 text-xs focus:border-accent">
        </div>
        <div>
          <label for="motor" class="block text-[11px] font-semibold text-muted mb-1">Motor</label>
          <select id="motor" name="motor" class="w-full rounded-lg border border-line bg-canvas px-3 py-2 text-xs focus:border-accent">
            <option value="0">Semua motor</option>
            <?php foreach ($motors as $m): ?>
              <option value="<?= (int) $m['id'] ?>" <?= $motorId === (int) $m['id'] ? 'selected' : '' ?>>
                <?= e($m['merk'] . ' ' . $m['tipe']) ?> (<?= e($m['plat_nomor']) ?>)
              </option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="status" class="block text-[11px] font-semibold text-muted mb-1">Status bayar</label>
          <select id="status" name="status" class="w-full rounded-lg border border-line bg-canvas px-3 py-2 text-xs focus:border-accent">
            <option value="">Semua status</option>
            <option value="Lunas" <?= $status === 'Lunas' ? 'selected' : '' ?>>Lunas</option>
            <option value="Belum Lunas" <?= $status === 'Belum Lunas' ? 'selected' : '' ?>>Belum Lunas</option>
          </select>
        </div>
        <div class="flex gap-2">
          <button type="submit" class="flex-1 rounded-lg bg-ink px-4 py-2 text-xs font-semibold text-white hover:bg-accent transition-colors">
            Filter
          </button>
          <?php if ($adaFilter): ?>
            <a href="nota.php" class="rounded-lg border border-line px-3 py-2 text-xs font-semibold hover:border-ink">Reset</a>
          <?php endif; ?>
        </div>
      </div>
    </form>

    <!-- Grid Kartu Nota -->
    <?php if (empty($notaList)): ?>
      <div class="rounded-2xl border border-line bg-surface p-10 text-center">
        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-full bg-canvas text-accent">
          <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
            <path d="M5 2h14v20l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
          </svg>
        </div>
        <h2 class="mt-3 font-display text-base font-bold">
          <?= $adaFilter ? 'Nota tidak ditemukan' : 'Belum ada nota digital' ?>
        </h2>
        <p class="mt-1 text-xs text-muted">
          <?= $adaFilter ? 'Coba ubah filter atau kata kunci pencarian Anda.' : 'Nota akan otomatis tersedia di sini setelah servis selesai.' ?>
        </p>
      </div>
    <?php else: ?>
      <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <?php foreach ($notaList as $r): ?>
          <?php $items = $invoiceItems[(int) $r['id']] ?? []; ?>
          <article class="flex flex-col rounded-2xl border border-line bg-surface overflow-hidden hover:border-accent/60 transition-colors">
            <div class="bg-ink text-white px-5 py-4 flex items-start justify-between gap-2">
              <div>
                <p class="text-[10px] font-semibold tracking-wider text-zinc-400">NOTA DIGITAL</p>
                <h2 class="font-display text-base font-bold text-white"><?= e($r['kode_nota']) ?></h2>
                <p class="text-[11px] text-zinc-400 mt-0.5"><?= date('d-m-Y', strtotime($r['tanggal_bayar'])) ?></p>
              </div>
              <span class="rounded-full px-2.5 py-0.5 text-[10px] font-semibold <?= $r['status_bayar'] === 'Lunas' ? 'bg-emerald-500/20 text-emerald-300 border border-emerald-500/40' : 'bg-amber-500/20 text-amber-300 border border-amber-500/40' ?>">
                <?= e($r['status_bayar']) ?>
              </span>
            </div>

            <div class="p-5 flex-1 flex flex-col">
              <p class="text-xs font-semibold text-ink"><?= e($r['merk'] . ' ' . $r['tipe']) ?> <span class="text-muted font-normal">&bull; <?= e($r['plat_nomor']) ?></span></p>
              <p class="mt-1 text-xs text-muted line-clamp-2"><?= e($r['ringkasan_layanan']) ?></p>

              <div class="sobek mt-4 pt-3 flex-1 space-y-1.5 text-xs">
                <?php if (!empty($items)): ?>
                  <?php foreach (array_slice($items, 0, 2) as $it): ?>
                    <div class="flex justify-between gap-2 text-muted">
                      <span class="truncate"><?= e($it['nama_item']) ?></span>
                      <span class="shrink-0 font-medium text-ink"><?= rupiah((int) $it['harga']) ?></span>
                    </div>
                  <?php endforeach; ?>
                  <?php if (count($items) > 2): ?>
                    <p class="text-[11px] text-muted">+ <?= count($items) - 2 ?> item lainnya</p>
                  <?php endif; ?>
                <?php endif; ?>
              </div>

              <div class="mt-4 pt-3 border-t border-line flex items-center justify-between gap-3">
                <div>
                  <p class="text-[10px] text-muted">Total biaya</p>
                  <p class="font-display text-lg font-bold text-accent"><?= rupiah((int) $r['total_biaya']) ?></p>
                </div>
                <button type="button" data-nota="<?= e($r['kode_nota']) ?>"
                  class="flex items-center gap-1.5 rounded-lg bg-ink px-3.5 py-2 text-xs font-semibold text-white hover:bg-accent transition-colors">
                  <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7Z" />
                  </svg>
                  Cetak / PDF
                </button>
              </div>
            </div>
          </article>

          <!-- Modal Detail & Cetak Nota -->
          <dialog id="<?= e($r['kode_nota']) ?>" class="rounded-2xl border border-line bg-surface p-6 text-ink shadow-2xl">
            <div class="flex items-start justify-between gap-3 border-b border-line pb-4">
              <div class="flex items-center gap-2.5">
                <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-accent font-display text-sm font-bold text-white">M</span>
                <div>
                  <h3 class="font-display text-lg font-bold leading-tight">Nota <?= e($r['kode_nota']) ?></h3>
                  <p class="text-[11px] text-muted">Mekanika &bull; <?= date('d-m-Y', strtotime($r['tanggal_bayar'])) ?></p>
                </div>
              </div>
              <span class="rounded-full px-2.5 py-1 text-[10px] font-semibold <?= $r['status_bayar'] === 'Lunas' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                <?= e($r['status_bayar']) ?>
              </span>
            </div>

            <div class="mt-4 grid grid-cols-2 gap-2 text-xs">
              <div>
                <p class="text-[10px] text-muted">Pelanggan</p>
                <p class="font-semibold"><?= e($namaUser) ?></p>
              </div>
              <div>
                <p class="text-[10px] text-muted">Motor</p>
                <p class="font-semibold"><?= e($r['merk'] . ' ' . $r['tipe']) ?> (<?= e($r['plat_nomor']) ?>)</p>
              </div>
              <?php if (!empty($r['kode_booking'])): ?>
                <div>
                  <p class="text-[10px] text-muted">Kode Booking</p>
                  <p class="font-semibold"><?= e($r['kode_booking']) ?></p>
                </div>
              <?php endif; ?>
              <?php if (!empty($r['nama_mekanik'])): ?>
                <div>
                  <p class="text-[10px] text-muted">Mekanik</p>
                  <p class="font-semibold"><?= e($r['nama_mekanik']) ?></p>
                </div>
              <?php endif; ?>
            </div>

            <dl class="mt-4 text-xs border-t border-line pt-2">
              <?php if (!empty($items)): ?>
                <?php foreach ($items as $item): ?>
                  <div class="flex justify-between border-b border-line py-2">
                    <dt><?= e($item['nama_item']) ?></dt>
                    <dd class="font-medium"><?= rupiah((int) $item['harga']) ?></dd>
                  </div>
                <?php endforeach; ?>
              <?php else: ?>
                <div class="flex justify-between border-b border-line py-2">
                  <dt><?= e($r['ringkasan_layanan']) ?></dt>
                  <dd class="font-medium"><?= rupiah((int) $r['total_biaya']) ?></dd>
                </div>
              <?php endif; ?>
              <div class="flex justify-between pt-3 text-sm font-bold">
                <dt>Total Pembayaran</dt>
                <dd class="text-accent"><?= rupiah((int) $r['total_biaya']) ?></dd>
              </div>
            </dl>

            <?php if (!empty($r['catatan_mekanik'])): ?>
              <p class="mt-4 rounded-lg bg-canvas p-3 text-[11px] text-muted">
                <strong class="text-ink">Catatan mekanik:</strong> <?= e($r['catatan_mekanik']) ?>
              </p>
            <?php endif; ?>

            <p class="mt-4 text-center text-[10px] text-muted">Terima kasih telah mempercayakan perawatan motor Anda di Mekanika.</p>

            <div class="tanpa-cetak mt-5 flex gap-2 text-xs font-semibold">
              <button type="button" onclick="window.print()" class="flex-1 rounded-md bg-accent px-4 py-2.5 text-white hover:bg-accent-hover">
                Cetak / simpan PDF
              </button>
              <button type="button" onclick="this.closest('dialog').close()" class="rounded-md border border-line px-4 py-2.5 hover:border-ink">
                Tutup
              </button>
            </div>
          </dialog>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </main>

  <script>
    document.querySelectorAll('[data-nota]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = document.getElementById(btn.dataset.nota);
        if (dlg) dlg.showModal();
      });
    });

    document.querySelectorAll('dialog').forEach(dlg => {
      dlg.addEventListener('click', e => {
        const rect = dlg.getBoundingClientRect();
        const diDalam = e.clientX >= rect.left && e.clientX <= rect.right &&
          e.clientY >= rect.top && e.clientY <= rect.bottom;
        if (!diDalam) dlg.close();
      });
    });
  </script>
</body>

</html>