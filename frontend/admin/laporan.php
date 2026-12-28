<?php
// frontend/admin/laporan.php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php?error=akses');
    exit;
}

$roleMentah   = $_SESSION['admin_role'] ?? $_SESSION['role'] ?? '';
$adminRoleCek = preg_replace('/[\s_-]+/', '', strtolower(trim((string) $roleMentah)));
if (!in_array($adminRoleCek, ['superadmin', 'admin'], true)) {
    $_SESSION['notif_android'] = [
        'tipe'  => 'error',
        'pesan' => 'Halaman Laporan hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/../../backend/config/database.php';

function lp_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function lp_rp(float|int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function lp_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function lp_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

// ===== DETEKSI KOLOM TABEL =====
$invCols  = lp_kolom_tabel($pdo, 'invoices');
$expCols  = lp_kolom_tabel($pdo, 'pengeluaran');
$bkgCols  = lp_kolom_tabel($pdo, 'bookings');
$itemCols = lp_kolom_tabel($pdo, 'invoice_items');

$invS = [
    'total'  => lp_pilih_kolom($invCols, ['total_akhir', 'total_bayar', 'grand_total', 'total', 'jumlah']),
    'tgl'    => lp_pilih_kolom($invCols, ['tanggal', 'tgl_invoice', 'created_at']),
    'status' => lp_pilih_kolom($invCols, ['status_pembayaran', 'status']),
];

$expS = [
    'nominal'  => lp_pilih_kolom($expCols, ['nominal', 'jumlah', 'total', 'biaya']),
    'tgl'      => lp_pilih_kolom($expCols, ['tanggal', 'tgl_pengeluaran', 'created_at']),
    'kategori' => lp_pilih_kolom($expCols, ['kategori', 'jenis']),
];

$bkgS = [
    'tgl'    => lp_pilih_kolom($bkgCols, ['tanggal_booking', 'tanggal', 'tgl_booking', 'created_at']),
    'status' => lp_pilih_kolom($bkgCols, ['status', 'status_booking']),
];

$itemS = [
    'nama'     => lp_pilih_kolom($itemCols, ['nama_item', 'nama_layanan', 'nama', 'deskripsi']),
    'qty'      => lp_pilih_kolom($itemCols, ['qty', 'jumlah', 'kuantitas']),
    'subtotal' => lp_pilih_kolom($itemCols, ['subtotal', 'total', 'harga_total']),
];

// ===== FILTER PERIODE =====
$preset  = (string) ($_GET['preset'] ?? '30hari');
$hariIni = date('Y-m-d');

if ($preset === '7hari') {
    $tglMulai   = date('Y-m-d', strtotime('-6 days'));
    $tglSelesai = $hariIni;
} elseif ($preset === 'bulan_ini') {
    $tglMulai   = date('Y-m-01');
    $tglSelesai = date('Y-m-t');
} elseif ($preset === '6bulan') {
    $tglMulai   = date('Y-m-01', strtotime('-5 months'));
    $tglSelesai = $hariIni;
} elseif ($preset === 'kustom') {
    $tglMulai   = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['mulai'] ?? '')) ? (string) $_GET['mulai'] : date('Y-m-d', strtotime('-29 days'));
    $tglSelesai = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) ($_GET['selesai'] ?? '')) ? (string) $_GET['selesai'] : $hariIni;
    if ($tglMulai > $tglSelesai) {
        [$tglMulai, $tglSelesai] = [$tglSelesai, $tglMulai];
    }
} else {
    $preset     = '30hari';
    $tglMulai   = date('Y-m-d', strtotime('-29 days'));
    $tglSelesai = $hariIni;
}

$perBulan = (strtotime($tglSelesai) - strtotime($tglMulai)) > (65 * 86400);

// ===== KPI & DATA GRAFIK =====
$totalPendapatan  = 0.0;
$totalPengeluaran = 0.0;
$jumlahInvoice    = 0;
$jumlahBooking    = 0;

$seriesPendapatan  = [];
$seriesPengeluaran = [];
$statusBooking     = [];
$topItem           = [];
$transaksiTerbaru  = [];

// Siapkan bucket tanggal/bulan agar grafik tidak bolong
if ($perBulan) {
    $cur = new DateTimeImmutable(date('Y-m-01', strtotime($tglMulai)));
    $end = new DateTimeImmutable(date('Y-m-01', strtotime($tglSelesai)));
    while ($cur <= $end) {
        $k = $cur->format('Y-m');
        $seriesPendapatan[$k]  = 0.0;
        $seriesPengeluaran[$k] = 0.0;
        $cur = $cur->modify('+1 month');
    }
} else {
    $cur = new DateTimeImmutable($tglMulai);
    $end = new DateTimeImmutable($tglSelesai);
    while ($cur <= $end) {
        $k = $cur->format('Y-m-d');
        $seriesPendapatan[$k]  = 0.0;
        $seriesPengeluaran[$k] = 0.0;
        $cur = $cur->modify('+1 day');
    }
}

$errorDb = '';
try {
    // 1. Pendapatan dari invoices
    if ($invS['total'] !== null && $invS['tgl'] !== null) {
        $whereInv = "WHERE DATE(`{$invS['tgl']}`) BETWEEN ? AND ?";
        $sqlInv = "SELECT `id`, `{$invS['total']}` AS total, DATE(`{$invS['tgl']}`) AS tgl"
            . ($invS['status'] !== null ? ", `{$invS['status']}` AS status" : ", '' AS status")
            . " FROM `invoices` $whereInv ORDER BY `{$invS['tgl']}` DESC";
        $stmtInv = $pdo->prepare($sqlInv);
        $stmtInv->execute([$tglMulai, $tglSelesai]);

        foreach ($stmtInv->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $stLow = strtolower(trim((string) ($r['status'] ?? '')));
            if (in_array($stLow, ['batal', 'cancelled', 'void'], true)) {
                continue;
            }
            $nom = (float) ($r['total'] ?? 0);
            $totalPendapatan += $nom;
            $jumlahInvoice++;

            $key = $perBulan ? substr((string) $r['tgl'], 0, 7) : (string) $r['tgl'];
            if (array_key_exists($key, $seriesPendapatan)) {
                $seriesPendapatan[$key] += $nom;
            }

            if (count($transaksiTerbaru) < 10) {
                $transaksiTerbaru[] = [
                    'tgl'    => (string) $r['tgl'],
                    'label'  => 'Invoice #' . $r['id'],
                    'tipe'   => 'Masuk',
                    'nom'    => $nom,
                    'status' => $r['status'] !== '' ? (string) $r['status'] : 'Lunas',
                ];
            }
        }
    }

    // 2. Pengeluaran
    if ($expS['nominal'] !== null && $expS['tgl'] !== null) {
        $sqlExp = "SELECT `id`, `{$expS['nominal']}` AS nom, DATE(`{$expS['tgl']}`) AS tgl"
            . ($expS['kategori'] !== null ? ", `{$expS['kategori']}` AS kat" : ", 'Operasional' AS kat")
            . " FROM `pengeluaran` WHERE DATE(`{$expS['tgl']}`) BETWEEN ? AND ? ORDER BY `{$expS['tgl']}` DESC";
        $stmtExp = $pdo->prepare($sqlExp);
        $stmtExp->execute([$tglMulai, $tglSelesai]);

        foreach ($stmtExp->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $nom = (float) ($r['nom'] ?? 0);
            $totalPengeluaran += $nom;
            $key = $perBulan ? substr((string) $r['tgl'], 0, 7) : (string) $r['tgl'];
            if (array_key_exists($key, $seriesPengeluaran)) {
                $seriesPengeluaran[$key] += $nom;
            }
            if (count($transaksiTerbaru) < 14) {
                $transaksiTerbaru[] = [
                    'tgl'    => (string) $r['tgl'],
                    'label'  => (string) ($r['kat'] ?: 'Pengeluaran'),
                    'tipe'   => 'Keluar',
                    'nom'    => $nom,
                    'status' => 'Keluar',
                ];
            }
        }
    }

    // 3. Status bookings
    if ($bkgS['tgl'] !== null && $bkgS['status'] !== null) {
        $stmtBkg = $pdo->prepare(
            "SELECT COALESCE(NULLIF(TRIM(`{$bkgS['status']}`), ''), 'lainnya') AS st, COUNT(*) AS jml
             FROM `bookings`
             WHERE DATE(`{$bkgS['tgl']}`) BETWEEN ? AND ?
             GROUP BY st"
        );
        $stmtBkg->execute([$tglMulai, $tglSelesai]);
        foreach ($stmtBkg->fetchAll(PDO::FETCH_ASSOC) as $rb) {
            $labelSt = ucfirst(str_replace('_', ' ', strtolower((string) $rb['st'])));
            $jml     = (int) $rb['jml'];
            $statusBooking[$labelSt] = ($statusBooking[$labelSt] ?? 0) + $jml;
            $jumlahBooking += $jml;
        }
    }

    // 4. Top layanan / item dari invoice_items
    if ($itemS['nama'] !== null && $invS['tgl'] !== null) {
        $qtyExpr = $itemS['qty'] !== null ? "SUM(ii.`{$itemS['qty']}`)" : 'COUNT(*)';
        $subExpr = $itemS['subtotal'] !== null ? "SUM(ii.`{$itemS['subtotal']}`)" : '0';
        $stmtTop = $pdo->prepare(
            "SELECT ii.`{$itemS['nama']}` AS nama, $qtyExpr AS qty, $subExpr AS omzet
             FROM `invoice_items` ii
             INNER JOIN `invoices` inv ON ii.`invoice_id` = inv.`id`
             WHERE DATE(inv.`{$invS['tgl']}`) BETWEEN ? AND ?
             GROUP BY ii.`{$itemS['nama']}`
             ORDER BY qty DESC
             LIMIT 6"
        );
        $stmtTop->execute([$tglMulai, $tglSelesai]);
        $topItem = $stmtTop->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (PDOException $ex) {
    $errorDb = $ex->getMessage();
}

$labaBersih = $totalPendapatan - $totalPengeluaran;

// Format label grafik
$bulanPendek = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$chartLabels = [];
foreach (array_keys($seriesPendapatan) as $k) {
    if ($perBulan) {
        [$th, $bl] = explode('-', $k);
        $chartLabels[] = ($bulanPendek[(int) $bl] ?? $bl) . ' ' . $th;
    } else {
        $ts = strtotime($k);
        $chartLabels[] = date('j', $ts) . ' ' . ($bulanPendek[(int) date('n', $ts)] ?? date('M', $ts));
    }
}

usort($transaksiTerbaru, static fn($a, $b) => strcmp($b['tgl'], $a['tgl']));
$transaksiTerbaru = array_slice($transaksiTerbaru, 0, 10);

$activeMenu   = 'laporan';
$pageTitle    = 'Laporan & Grafik';
$pageSubtitle = 'Ringkasan pendapatan, pengeluaran, laba bersih, dan performa layanan bengkel.';
$pageActions  = '<button type="button" onclick="window.print()" class="print:hidden inline-flex items-center justify-center rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Cetak Laporan</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<?php if ($errorDb !== ''): ?>
  <div class="mb-5 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3 text-[13px] text-[var(--warn-text)]">
    Sebagian data laporan gagal dimuat: <code><?= lp_e($errorDb) ?></code>
  </div>
<?php endif; ?>

<!-- ===== FILTER PERIODE ===== -->
<form method="get" action="laporan.php" class="print:hidden mb-6 flex flex-col gap-3 rounded-xl border border-line bg-surface p-4 lg:flex-row lg:items-end">
  <div class="flex flex-wrap gap-1.5">
    <?php
      $presets = [
          '7hari'     => '7 Hari',
          '30hari'    => '30 Hari',
          'bulan_ini' => 'Bulan Ini',
          '6bulan'    => '6 Bulan',
      ];
    ?>
    <?php foreach ($presets as $pk => $pl): ?>
      <a
        href="laporan.php?preset=<?= lp_e($pk) ?>"
        class="rounded-md px-3 py-2 text-[12.5px] font-semibold transition-colors duration-150 <?= $preset === $pk ? 'bg-[var(--accent)] text-white' : 'border border-line bg-surface text-ink hover:border-ink' ?>"
      ><?= lp_e($pl) ?></a>
    <?php endforeach; ?>
  </div>

  <div class="flex flex-1 flex-wrap items-end gap-2 lg:justify-end">
    <input type="hidden" name="preset" value="kustom">
    <div>
      <label for="lp-mulai" class="mb-1 block text-[11.5px] font-semibold text-muted">Dari</label>
      <input id="lp-mulai" type="date" name="mulai" value="<?= lp_e($tglMulai) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 text-[13px] text-ink focus:border-accent focus:outline-none">
    </div>
    <div>
      <label for="lp-selesai" class="mb-1 block text-[11.5px] font-semibold text-muted">Sampai</label>
      <input id="lp-selesai" type="date" name="selesai" value="<?= lp_e($tglSelesai) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 text-[13px] text-ink focus:border-accent focus:outline-none">
    </div>
    <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
  </div>
</form>

<p class="mb-4 text-[12.5px] text-muted">
  Periode aktif: <strong class="num text-ink"><?= lp_e($tglMulai) ?></strong> s/d <strong class="num text-ink"><?= lp_e($tglSelesai) ?></strong>
</p>

<!-- ===== KPI ===== -->
<section aria-label="Ringkasan laporan" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
  <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
    <p class="text-[12px] font-medium text-muted">Total pendapatan</p>
    <p class="num mt-1.5 text-[22px] font-bold leading-none text-[var(--ok-text)] sm:text-[25px]"><?= lp_rp($totalPendapatan) ?></p>
    <p class="mt-1.5 text-[11.5px] text-muted"><?= number_format($jumlahInvoice, 0, ',', '.') ?> invoice aktif</p>
  </div>

  <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
    <p class="text-[12px] font-medium text-muted">Total pengeluaran</p>
    <p class="num mt-1.5 text-[22px] font-bold leading-none text-[var(--danger-text)] sm:text-[25px]"><?= lp_rp($totalPengeluaran) ?></p>
    <p class="mt-1.5 text-[11.5px] text-muted">Beban operasional</p>
  </div>

  <div class="border-r border-line p-4 sm:p-5">
    <p class="text-[12px] font-medium text-muted">Laba bersih</p>
    <p class="num mt-1.5 text-[22px] font-bold leading-none <?= $labaBersih >= 0 ? 'text-ink' : 'text-[var(--danger-text)]' ?> sm:text-[25px]"><?= lp_rp($labaBersih) ?></p>
    <p class="mt-1.5 text-[11.5px] text-muted">Pendapatan - pengeluaran</p>
  </div>

  <div class="p-4 sm:p-5">
    <p class="text-[12px] font-medium text-muted">Total booking</p>
    <p class="num mt-1.5 text-[22px] font-bold leading-none text-ink sm:text-[25px]"><?= number_format($jumlahBooking, 0, ',', '.') ?></p>
    <p class="mt-1.5 text-[11.5px] text-muted">Antrean periode ini</p>
  </div>
</section>

<!-- ===== GRAFIK UTAMA ===== -->
<section class="mb-7 grid grid-cols-1 gap-5 lg:grid-cols-3">
  <div class="rounded-xl border border-line bg-surface p-5 lg:col-span-2">
    <div class="mb-4 flex items-center justify-between gap-2">
      <div>
        <h2 class="font-display text-[16px] font-bold text-ink">Arus Kas: Pendapatan vs Pengeluaran</h2>
        <p class="text-[12px] text-muted">Dikelompokkan <?= $perBulan ? 'per bulan' : 'per hari' ?></p>
      </div>
    </div>
    <div class="relative h-[280px] w-full">
      <canvas id="chartKeuangan"></canvas>
    </div>
  </div>

  <div class="rounded-xl border border-line bg-surface p-5">
    <div class="mb-4">
      <h2 class="font-display text-[16px] font-bold text-ink">Status Booking</h2>
      <p class="text-[12px] text-muted">Proporsi antrean periode ini</p>
    </div>
    <?php if (empty($statusBooking)): ?>
      <div class="flex h-[240px] items-center justify-center text-center text-[13px] text-muted">
        Belum ada data booking di periode ini.
      </div>
    <?php else: ?>
      <div class="relative h-[240px] w-full">
        <canvas id="chartBooking"></canvas>
      </div>
    <?php endif; ?>
  </div>
</section>

<!-- ===== TOP LAYANAN & TRANSAKSI TERBARU ===== -->
<section class="grid grid-cols-1 gap-5 lg:grid-cols-2">
  <div class="rounded-xl border border-line bg-surface p-5">
    <div class="mb-4">
      <h2 class="font-display text-[16px] font-bold text-ink">Top Layanan &amp; Sparepart</h2>
      <p class="text-[12px] text-muted">Berdasarkan jumlah terjual di <code>invoice_items</code></p>
    </div>
    <?php if (empty($topItem)): ?>
      <div class="flex h-[220px] items-center justify-center text-center text-[13px] text-muted">
        Belum ada item terjual pada periode ini.
      </div>
    <?php else: ?>
      <div class="relative h-[240px] w-full">
        <canvas id="chartTopItem"></canvas>
      </div>
    <?php endif; ?>
  </div>

  <div class="overflow-hidden rounded-xl border border-line bg-surface">
    <div class="border-b border-line px-5 py-4">
      <h2 class="font-display text-[16px] font-bold text-ink">Mutasi Terbaru</h2>
      <p class="text-[12px] text-muted">Gabungan invoice masuk &amp; pengeluaran</p>
    </div>
    <?php if (empty($transaksiTerbaru)): ?>
      <div class="px-5 py-12 text-center text-[13px] text-muted">Belum ada transaksi di periode ini.</div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-2.5">Tanggal</th>
              <th scope="col" class="px-4 py-2.5">Keterangan</th>
              <th scope="col" class="px-4 py-2.5 text-right">Nominal</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($transaksiTerbaru as $tx): ?>
              <tr>
                <td class="num px-4 py-2.5 whitespace-nowrap text-[12px] text-muted"><?= lp_e($tx['tgl']) ?></td>
                <td class="px-4 py-2.5 font-medium text-ink"><?= lp_e($tx['label']) ?></td>
                <td class="num px-4 py-2.5 whitespace-nowrap text-right font-semibold <?= $tx['tipe'] === 'Masuk' ? 'text-[var(--ok-text)]' : 'text-[var(--danger-text)]' ?>">
                  <?= $tx['tipe'] === 'Masuk' ? '+' : '-' ?><?= lp_rp($tx['nom']) ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>
</section>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js"></script>
<script>
  (() => {
    const labels = <?= json_encode($chartLabels, JSON_UNESCAPED_UNICODE) ?>;
    const dataMasuk = <?= json_encode(array_values($seriesPendapatan)) ?>;
    const dataKeluar = <?= json_encode(array_values($seriesPengeluaran)) ?>;

    const elKeu = document.getElementById('chartKeuangan');
    if (elKeu) {
      new Chart(elKeu, {
        type: 'bar',
        data: {
          labels,
          datasets: [
            {
              label: 'Pendapatan',
              data: dataMasuk,
              backgroundColor: '#16A34A',
              borderRadius: 4,
              maxBarThickness: 28,
            },
            {
              label: 'Pengeluaran',
              data: dataKeluar,
              backgroundColor: '#DC2626',
              borderRadius: 4,
              maxBarThickness: 28,
            }
          ]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          interaction: { mode: 'index', intersect: false },
          plugins: {
            legend: { position: 'top', labels: { boxWidth: 12, font: { size: 12 } } },
            tooltip: {
              callbacks: {
                label: ctx => `${ctx.dataset.label}: Rp${Number(ctx.parsed.y || 0).toLocaleString('id-ID')}`
              }
            }
          },
          scales: {
            x: { grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true, maxTicksLimit: 10 } },
            y: {
              beginAtZero: true,
              ticks: {
                callback: v => 'Rp' + Number(v).toLocaleString('id-ID')
              }
            }
          }
        }
      });
    }

    const stLabels = <?= json_encode(array_keys($statusBooking), JSON_UNESCAPED_UNICODE) ?>;
    const stValues = <?= json_encode(array_values($statusBooking)) ?>;
    const elBkg = document.getElementById('chartBooking');
    if (elBkg && stLabels.length) {
      new Chart(elBkg, {
        type: 'doughnut',
        data: {
          labels: stLabels,
          datasets: [{
            data: stValues,
            backgroundColor: ['#16A34A', '#2563EB', '#F59E0B', '#DC2626', '#71717A', '#0D9488'],
            borderWidth: 1,
          }]
        },
        options: {
          responsive: true,
          maintainAspectRatio: false,
          cutout: '62%',
          plugins: {
            legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 12 } } }
          }
        }
      });
    }

    const topLabels = <?= json_encode(array_map(static fn($i) => (string) ($i['nama'] ?? '-'), $topItem), JSON_UNESCAPED_UNICODE) ?>;
    const topQty = <?= json_encode(array_map(static fn($i) => (int) ($i['qty'] ?? 0), $topItem)) ?>;
    const elTop = document.getElementById('chartTopItem');
    if (elTop && topLabels.length) {
      new Chart(elTop, {
        type: 'bar',
        data: {
          labels: topLabels,
          datasets: [{
            label: 'Qty Terjual',
            data: topQty,
            backgroundColor: '#2563EB',
            borderRadius: 4,
            maxBarThickness: 24,
          }]
        },
        options: {
          indexAxis: 'y',
          responsive: true,
          maintainAspectRatio: false,
          plugins: { legend: { display: false } },
          scales: {
            x: { beginAtZero: true, ticks: { precision: 0 } },
            y: { grid: { display: false } }
          }
        }
      });
    }
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>