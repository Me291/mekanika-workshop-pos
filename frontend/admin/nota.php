<?php
// frontend/admin/nota.php
$activeMenu   = 'nota';
$pageTitle    = 'Nota Digital';
$pageSubtitle = 'Terbitkan nota servis, kelola status pembayaran, dan cetak struk transaksi.';
$pageActions  = '<button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-md border border-line bg-surface px-3.5 py-2 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Cetak halaman</button>'
  . '<button type="button" id="btn-buka-buat-nota" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Buat nota</button>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== HELPER LOKAL HALAMAN NOTA =====
function nota_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
{
  $paths = [
    'cari'   => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14ZM20 20l-3.5-3.5',
    'tambah' => 'M12 5v14M5 12h14',
    'edit'   => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
    'hapus'  => 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6',
    'cetak'  => 'M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7Z',
    'cek'    => 'm5 12 4 4L19 6',
    'pesan'  => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z',
    'mata'   => 'M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7-10-7-10-7Zm10-3a3 3 0 1 0 0 6 3 3 0 0 0 0-6Z',
    'kiri'   => 'm15 18-6-6 6-6',
    'kanan'  => 'm9 18 6-6-6-6',
    'x'      => 'M18 6 6 18M6 6l12 12',
  ];
  return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . ($paths[$nama] ?? '') . '"/></svg>';
}

function nota_status_kelas(string $status): string
{
  if ($status === 'Lunas') {
    return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
  }
  return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
}

function nota_metode_label(?string $metode): string
{
  return match ((string) $metode) {
    'qris'          => 'QRIS',
    'transfer_bank' => 'Transfer Bank',
    default         => 'Bayar di Bengkel',
  };
}

function nota_bukti_url(?string $rawPath): ?string
{
  $p = trim((string) $rawPath);
  if ($p === '') {
    return null;
  }
  $p = ltrim(str_replace('\\', '/', $p), '/');
  if (str_contains($p, '..') || !str_starts_with($p, 'uploads/bukti_bayar/')) {
    return null;
  }
  $abs  = realpath(__DIR__ . '/../../' . $p);
  $base = realpath(__DIR__ . '/../../uploads/bukti_bayar');
  if ($abs === false || $base === false || !str_starts_with($abs, $base . DIRECTORY_SEPARATOR) || !is_file($abs)) {
    return null;
  }
  return '../../' . $p;
}

function nota_url(array $params): string
{
  $bersih = [];
  foreach ($params as $k => $v) {
    if ($v !== '' && $v !== null && !($k === 'status' && $v === 'semua') && !($k === 'page' && (int) $v <= 1)) {
      $bersih[$k] = $v;
    }
  }
  return 'nota.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

function nota_wa_url(?string $hp, string $pesan): string
{
  $nomor = preg_replace('/[^0-9]/', '', (string) $hp);
  if ($nomor === '' || $nomor === null) {
    return '';
  }
  if (substr($nomor, 0, 1) === '0') {
    $nomor = '62' . substr($nomor, 1);
  } elseif (substr($nomor, 0, 1) === '8') {
    $nomor = '62' . $nomor;
  }
  return 'https://wa.me/' . $nomor . '?text=' . rawurlencode($pesan);
}

function json_aman($data): string
{
  $hasil = json_encode($data, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_UNICODE);
  return $hasil !== false ? $hasil : '{}';
}

function nota_cols(PDO $pdo, string $table): array
{
  try {
    return array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
  } catch (PDOException) {
    return [];
  }
}

function nota_table_exists(PDO $pdo, string $table): bool
{
  try {
    $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
  } catch (PDOException) {
    return false;
  }
}

// ===== DETEKSI KOLOM OPSIONAL `invoices`, `bookings`, & TABEL SPAREPART =====
$colsInvoices     = nota_cols($pdo, 'invoices');
$hasBuktiBayar    = in_array('bukti_pembayaran', $colsInvoices, true);
$hasMetodeBjr     = in_array('metode_pembayaran', $colsInvoices, true);
$selBukti         = $hasBuktiBayar ? 'i.bukti_pembayaran' : 'NULL AS bukti_pembayaran';
$selMetode        = $hasMetodeBjr  ? 'i.metode_pembayaran' : 'NULL AS metode_pembayaran';

$colsBookings     = nota_cols($pdo, 'bookings');
$bookingSpareCols = array_values(array_intersect(
  ['sparepart', 'spareparts', 'catatan_sparepart', 'item_sparepart', 'daftar_sparepart'],
  $colsBookings
));
$selBookingSpare  = $bookingSpareCols !== []
  ? 'COALESCE(' . implode(', ', array_map(fn($c) => "b.`{$c}`", $bookingSpareCols)) . ') AS sparepart_booking'
  : 'NULL AS sparepart_booking';

$hasInvoiceItems  = nota_table_exists($pdo, 'invoice_items');
$hasBookingItems  = nota_table_exists($pdo, 'booking_items');

// ===== PARAMETER URL =====
$statusAllowed = ['semua', 'Lunas', 'Belum Lunas'];
$statusFilter  = in_array($_GET['status'] ?? 'semua', $statusAllowed, true) ? (string) ($_GET['status'] ?? 'semua') : 'semua';
$kataCari      = trim((string) ($_GET['q'] ?? ''));
$kodeDetail    = trim((string) ($_GET['kode'] ?? ''));
$bookingParam  = (int) ($_GET['booking_id'] ?? 0);
$bulanRaw      = trim((string) ($_GET['bulan'] ?? ''));
$bulanFilter   = preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulanRaw) ? $bulanRaw : '';

$page       = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 20;
$errorDb    = [];

// ===== 1. KPI NOTA & STATUS PEMBAYARAN =====
$kpi = [
  'total_nota'       => 0,
  'omzet_bulan_ini'  => 0,
  'belum_lunas_jml'  => 0,
  'belum_lunas_rp'   => 0,
  'selesai_non_nota' => 0,
];

$hitungStatus = [
  'semua'       => 0,
  'Lunas'       => 0,
  'Belum Lunas' => 0,
];

try {
  $rowsCount = $pdo->query('SELECT status_bayar, COUNT(*) AS jml, COALESCE(SUM(total_biaya), 0) AS total FROM invoices GROUP BY status_bayar')->fetchAll(PDO::FETCH_ASSOC);
  foreach ($rowsCount as $rc) {
    $st  = (string) ($rc['status_bayar'] ?? '');
    $jml = (int) ($rc['jml'] ?? 0);
    $tot = (int) ($rc['total'] ?? 0);

    $kpi['total_nota']    += $jml;
    $hitungStatus['semua'] += $jml;

    if ($st === 'Lunas') {
      $hitungStatus['Lunas'] = $jml;
    } elseif ($st === 'Belum Lunas') {
      $hitungStatus['Belum Lunas'] = $jml;
      $kpi['belum_lunas_jml']      = $jml;
      $kpi['belum_lunas_rp']       = $tot;
    }
  }

  $kpi['omzet_bulan_ini'] = (int) $pdo->query("
        SELECT COALESCE(SUM(total_biaya), 0)
        FROM invoices
        WHERE status_bayar = 'Lunas'
          AND tanggal_bayar IS NOT NULL
          AND YEAR(tanggal_bayar) = YEAR(CURDATE())
          AND MONTH(tanggal_bayar) = MONTH(CURDATE())
    ")->fetchColumn();
} catch (PDOException $ex) {
  $errorDb[] = 'kpi_invoices: ' . $ex->getMessage();
}

// ===== 2. BOOKING YANG BELUM MEMILIKI NOTA =====
$bookingBelumNota = [];
$bookingItemsMap  = [];
try {
  $rowsBelum = $pdo->query("
        SELECT
            b.id,
            b.kode_booking,
            b.layanan,
            b.estimasi_harga,
            b.tanggal,
            b.status,
            b.nama_mekanik,
            b.biaya_tambahan,
            {$selBookingSpare},
            u.nama AS nama_pelanggan,
            m.merk,
            m.tipe,
            m.plat_nomor
        FROM bookings b
        LEFT JOIN invoices i ON i.booking_id = b.id
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN motors m ON m.id = b.motor_id
        WHERE i.id IS NULL
          AND b.status <> 'Dibatalkan'
        ORDER BY
            CASE b.status
                WHEN 'Selesai' THEN 1
                WHEN 'Dikerjakan' THEN 2
                WHEN 'Menunggu Sparepart' THEN 3
                ELSE 4
            END,
            b.tanggal DESC,
            b.id DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);

  foreach ($rowsBelum as $rb) {
    if (($rb['status'] ?? '') === 'Selesai') {
      $kpi['selesai_non_nota']++;
    }
    $bookingBelumNota[] = $rb;
  }

  if ($hasBookingItems && $bookingBelumNota !== []) {
    $bIds   = array_column($bookingBelumNota, 'id');
    $ph     = implode(',', array_fill(0, count($bIds), '?'));
    $stmtBI = $pdo->prepare("SELECT * FROM booking_items WHERE booking_id IN ($ph) ORDER BY id ASC");
    $stmtBI->execute($bIds);
    foreach ($stmtBI->fetchAll(PDO::FETCH_ASSOC) as $bi) {
      $bookingItemsMap[(int) $bi['booking_id']][] = $bi;
    }
  }
} catch (PDOException $ex) {
  $errorDb[] = 'booking_belum_nota: ' . $ex->getMessage();
}

// ===== 3. PRATINJAU NOTA DETAIL =====
$notaDetail     = null;
$infoBookingAda = false;
$detailItems    = [];

try {
  if ($kodeDetail !== '') {
    $stmtDet = $pdo->prepare("
            SELECT
                i.id,
                i.kode_nota,
                i.booking_id,
                i.user_id,
                i.motor_id,
                i.ringkasan_layanan,
                i.total_biaya,
                i.tanggal_bayar,
                i.status_bayar,
                {$selMetode},
                {$selBukti},
                b.kode_booking,
                b.layanan AS layanan_booking,
                b.tanggal AS tanggal_booking,
                b.nama_mekanik,
                b.catatan_mekanik,
                b.status AS status_booking,
                {$selBookingSpare},
                u.nama AS nama_pelanggan,
                u.whatsapp,
                u.alamat,
                m.merk,
                m.tipe,
                m.plat_nomor,
                m.odometer
            FROM invoices i
            LEFT JOIN bookings b ON b.id = i.booking_id
            LEFT JOIN users u ON u.id = i.user_id
            LEFT JOIN motors m ON m.id = COALESCE(i.motor_id, b.motor_id)
            WHERE i.kode_nota = ?
            LIMIT 1
        ");
    $stmtDet->execute([$kodeDetail]);
    $notaDetail = $stmtDet->fetch(PDO::FETCH_ASSOC) ?: null;
  } elseif ($bookingParam > 0) {
    $stmtDetB = $pdo->prepare("
            SELECT
                i.id,
                i.kode_nota,
                i.booking_id,
                i.user_id,
                i.motor_id,
                i.ringkasan_layanan,
                i.total_biaya,
                i.tanggal_bayar,
                i.status_bayar,
                {$selMetode},
                {$selBukti},
                b.kode_booking,
                b.layanan AS layanan_booking,
                b.tanggal AS tanggal_booking,
                b.nama_mekanik,
                b.catatan_mekanik,
                b.status AS status_booking,
                {$selBookingSpare},
                u.nama AS nama_pelanggan,
                u.whatsapp,
                u.alamat,
                m.merk,
                m.tipe,
                m.plat_nomor,
                m.odometer
            FROM invoices i
            LEFT JOIN bookings b ON b.id = i.booking_id
            LEFT JOIN users u ON u.id = i.user_id
            LEFT JOIN motors m ON m.id = COALESCE(i.motor_id, b.motor_id)
            WHERE i.booking_id = ?
            LIMIT 1
        ");
    $stmtDetB->execute([$bookingParam]);
    $notaDetail = $stmtDetB->fetch(PDO::FETCH_ASSOC) ?: null;
    if ($notaDetail) {
      $infoBookingAda = true;
    }
  }

  if ($notaDetail) {
    $invDetId = (int) $notaDetail['id'];
    $bkDetId  = (int) ($notaDetail['booking_id'] ?? 0);

    if ($hasInvoiceItems) {
      $stmtII = $pdo->prepare('SELECT * FROM invoice_items WHERE invoice_id = ? ORDER BY id ASC');
      $stmtII->execute([$invDetId]);
      $detailItems = $stmtII->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($detailItems === [] && $hasBookingItems && $bkDetId > 0) {
      $stmtBI = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY id ASC');
      $stmtBI->execute([$bkDetId]);
      $detailItems = $stmtBI->fetchAll(PDO::FETCH_ASSOC);
    }

    if ($detailItems === [] && !empty($notaDetail['sparepart_booking'])) {
      $rawSp   = trim((string) $notaDetail['sparepart_booking']);
      $decoded = json_decode($rawSp, true);
      if (is_array($decoded)) {
        foreach ($decoded as $sp) {
          if (is_array($sp)) {
            $detailItems[] = [
              'nama_item' => (string) ($sp['nama_item'] ?? $sp['nama'] ?? 'Sparepart'),
              'qty'       => max(1, (int) ($sp['qty'] ?? $sp['jumlah'] ?? 1)),
              'harga'     => (int) ($sp['harga'] ?? 0),
              'subtotal'  => (int) ($sp['subtotal'] ?? 0),
            ];
          } else {
            $detailItems[] = ['nama_item' => (string) $sp, 'qty' => 1, 'harga' => 0, 'subtotal' => 0];
          }
        }
      } else {
        foreach (preg_split('/[\r\n,;]+/', $rawSp, -1, PREG_SPLIT_NO_EMPTY) as $part) {
          $detailItems[] = ['nama_item' => trim((string) $part), 'qty' => 1, 'harga' => 0, 'subtotal' => 0];
        }
      }
    }
  }
} catch (PDOException $ex) {
  $errorDb[] = 'detail_nota: ' . $ex->getMessage();
}

// ===== 4. DAFTAR NOTA & PAGINATION =====
$whereClauses = [];
$bindParams   = [];

if ($statusFilter !== 'semua') {
  $whereClauses[] = 'i.status_bayar = ?';
  $bindParams[]   = $statusFilter;
}

if ($bulanFilter !== '') {
  $whereClauses[] = "DATE_FORMAT(COALESCE(i.tanggal_bayar, b.tanggal), '%Y-%m') = ?";
  $bindParams[]   = $bulanFilter;
}

if ($kataCari !== '') {
  $like           = '%' . $kataCari . '%';
  $whereClauses[] = '(
        i.kode_nota LIKE ?
        OR b.kode_booking LIKE ?
        OR u.nama LIKE ?
        OR u.whatsapp LIKE ?
        OR m.plat_nomor LIKE ?
        OR m.merk LIKE ?
        OR m.tipe LIKE ?
        OR i.ringkasan_layanan LIKE ?
    )';
  for ($k = 0; $k < 8; $k++) {
    $bindParams[] = $like;
  }
}

$whereSql     = $whereClauses ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';
$daftarNota   = [];
$totalCocok   = 0;
$totalHalaman = 1;

try {
  $sqlCount = "
        SELECT COUNT(*)
        FROM invoices i
        LEFT JOIN bookings b ON b.id = i.booking_id
        LEFT JOIN users u ON u.id = i.user_id
        LEFT JOIN motors m ON m.id = COALESCE(i.motor_id, b.motor_id)
        $whereSql
    ";
  $stmtCount = $pdo->prepare($sqlCount);
  $stmtCount->execute($bindParams);
  $totalCocok   = (int) $stmtCount->fetchColumn();
  $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));

  if ($page > $totalHalaman) {
    $page = $totalHalaman;
  }

  $limit = (int) $perHalaman;
  $off   = (int) (($page - 1) * $perHalaman);

  $sqlData = "
        SELECT
            i.id,
            i.kode_nota,
            i.booking_id,
            i.user_id,
            i.motor_id,
            i.ringkasan_layanan,
            i.total_biaya,
            i.tanggal_bayar,
            i.status_bayar,
            {$selMetode},
            {$selBukti},
            b.kode_booking,
            b.tanggal AS tanggal_booking,
            u.nama AS nama_pelanggan,
            u.whatsapp,
            m.merk,
            m.tipe,
            m.plat_nomor
        FROM invoices i
        LEFT JOIN bookings b ON b.id = i.booking_id
        LEFT JOIN users u ON u.id = i.user_id
        LEFT JOIN motors m ON m.id = COALESCE(i.motor_id, b.motor_id)
        $whereSql
        ORDER BY
            CASE i.status_bayar
                WHEN 'Belum Lunas' THEN 1
                ELSE 2
            END,
            COALESCE(i.tanggal_bayar, b.tanggal) DESC,
            i.id DESC
        LIMIT $limit OFFSET $off
    ";
  $stmtData = $pdo->prepare($sqlData);
  $stmtData->execute($bindParams);
  $daftarNota = $stmtData->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
  $errorDb[] = 'daftar_nota: ' . $ex->getMessage();
}

$bookingPresetsJs = [];
$autoBookingValid = false;
foreach ($bookingBelumNota as $rb) {
  $bid = (int) $rb['id'];
  if ($bookingParam > 0 && $bid === $bookingParam) {
    $autoBookingValid = true;
  }
  $estimasi = (int) ($rb['estimasi_harga'] ?? 0);
  $tambahan = (int) ($rb['biaya_tambahan'] ?? 0);

  $spareLabels = [];
  $spareTotal  = 0;
  foreach ($bookingItemsMap[$bid] ?? [] as $bi) {
    $qty  = max(1, (int) ($bi['qty'] ?? 1));
    $hrg  = (int) ($bi['harga'] ?? 0);
    $sub  = !empty($bi['subtotal']) ? (int) $bi['subtotal'] : ($qty * $hrg);
    $nama = trim((string) ($bi['nama_item'] ?? 'Sparepart'));
    if ($nama !== '') {
      $spareLabels[] = $qty > 1 ? "{$nama} (x{$qty})" : $nama;
    }
    $spareTotal += $sub;
  }
  if ($spareLabels === [] && !empty($rb['sparepart_booking'])) {
    $spareLabels[] = trim((string) $rb['sparepart_booking']);
  }

  $layananAsli     = (string) ($rb['layanan'] ?? '');
  $ringkasanPreset = $layananAsli;
  if ($spareLabels !== []) {
    $gabungSpare     = implode(', ', $spareLabels);
    $ringkasanPreset = $layananAsli !== '' ? ($layananAsli . ' + ' . $gabungSpare) : $gabungSpare;
  }

  $totalAwal = max(0, $estimasi + $tambahan);
  if ($spareTotal > 0 && $estimasi === 0) {
    $totalAwal = max(0, $spareTotal + $tambahan);
  }

  $bookingPresetsJs[$bid] = [
    'kode'           => !empty($rb['kode_booking']) ? (string) $rb['kode_booking'] : ('#' . $bid),
    'layanan'        => $ringkasanPreset,
    'sparepart'      => implode(', ', $spareLabels),
    'estimasi_harga' => $estimasi,
    'biaya_tambahan' => $tambahan,
    'sparepart_rp'   => $spareTotal,
    'total_awal'     => $totalAwal,
    'status'         => (string) ($rb['status'] ?? ''),
    'pelanggan'      => (string) ($rb['nama_pelanggan'] ?? 'Pelanggan dihapus'),
    'motor'          => !empty($rb['merk']) ? trim($rb['merk'] . ' ' . $rb['tipe']) : 'Motor dihapus',
    'plat'           => (string) ($rb['plat_nomor'] ?? ''),
  ];
}

$adaFilterAktif = ($statusFilter !== 'semua' || $kataCari !== '' || $bulanFilter !== '');
$baseQueryState = [
  'status' => $statusFilter,
  'q'      => $kataCari,
  'bulan'  => $bulanFilter,
  'page'   => $page,
];
$tutupDetailUrl = nota_url($baseQueryState);
$bulanLabelMap  = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$namaBulanNow   = $bulanLabelMap[(int) date('n')];
?>

<style>
  dialog.nota-modal {
    margin: auto;
    width: min(560px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.25);
  }

  dialog.nota-modal.sm {
    width: min(420px, calc(100% - 32px));
  }

  dialog.nota-modal[open] {
    animation: notaModalIn 240ms var(--ease);
  }

  @keyframes notaModalIn {
    from {
      opacity: 0;
      transform: translateY(10px) scale(0.98);
    }

    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  dialog.nota-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.55);
  }

  body:has(dialog.nota-modal[open]) {
    overflow: hidden;
  }

  @media print {
    dialog.nota-modal {
      display: none !important;
    }

    body.cetak-struk .admin-main> :not(#area-cetak-nota) {
      display: none !important;
    }

    body.cetak-struk #area-cetak-nota {
      display: block !important;
      margin: 0 !important;
      border: 1px solid #18181B !important;
      padding: 24px !important;
      background-color: #FFFFFF !important;
    }
  }
</style>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data nota gagal dimuat dari database. Periksa kesesuaian nama kolom tabel pada <code>mekanika_db</code>.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<?php if ($notaDetail): ?>
  <?php
  $detId       = (int) $notaDetail['id'];
  $detMotor    = !empty($notaDetail['merk']) ? trim($notaDetail['merk'] . ' ' . $notaDetail['tipe']) : 'Motor dihapus';
  $detStatus   = (string) ($notaDetail['status_bayar'] ?? 'Belum Lunas');
  $detTotal    = (int) ($notaDetail['total_biaya'] ?? 0);
  $detTglBayar = !empty($notaDetail['tanggal_bayar']) ? admin_tgl($notaDetail['tanggal_bayar']) : 'Belum dibayar';
  $detMetode   = nota_metode_label($notaDetail['metode_pembayaran'] ?? null);
  $detBuktiUrl = nota_bukti_url($notaDetail['bukti_pembayaran'] ?? null);

  $waItemsLines = [];
  foreach ($detailItems as $di) {
    $nm  = (string) ($di['nama_item'] ?? 'Sparepart');
    $qty = max(1, (int) ($di['qty'] ?? 1));
    $sub = !empty($di['subtotal']) ? (int) $di['subtotal'] : ($qty * (int) ($di['harga'] ?? 0));
    $waItemsLines[] = '- ' . $nm . ' x' . $qty . ($sub > 0 ? ' (' . admin_rupiah($sub) . ')' : '');
  }

  $waPesan     = 'Halo ' . ($notaDetail['nama_pelanggan'] ?? 'Pelanggan')
    . ', berikut nota digital servis motor Anda di Mekanika.'
    . "\nKode Nota: " . ($notaDetail['kode_nota'] ?? '-')
    . "\nKendaraan: " . $detMotor . (!empty($notaDetail['plat_nomor']) ? ' (' . $notaDetail['plat_nomor'] . ')' : '')
    . "\nLayanan: " . ($notaDetail['ringkasan_layanan'] ?? '-')
    . ($waItemsLines ? "\nSparepart/Item:\n" . implode("\n", $waItemsLines) : '')
    . "\nMetode: " . $detMetode
    . "\nTotal: " . admin_rupiah($detTotal)
    . "\nStatus: " . $detStatus;
  $detWaUrl    = nota_wa_url($notaDetail['whatsapp'] ?? '', $waPesan);
  ?>
  <section id="area-cetak-nota" aria-labelledby="judul-struk-nota" class="mb-8 border-2 border-ink bg-surface p-5 sm:p-7">
    <?php if ($infoBookingAda): ?>
      <p class="no-print mb-4 rounded-md bg-[var(--accent-soft)] px-3.5 py-2 text-[12.5px] font-medium text-[var(--accent-text)]">
        Booking tersebut sudah memiliki nota <strong class="num"><?= admin_e($notaDetail['kode_nota']) ?></strong>. Menampilkan nota yang sudah terbit.
      </p>
    <?php endif; ?>

    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-ink pb-4">
      <div class="flex items-center gap-3">
        <span class="flex h-10 w-10 items-center justify-center rounded-md bg-ink font-display text-base font-bold text-white">M</span>
        <div>
          <h2 id="judul-struk-nota" class="font-display text-[19px] font-bold leading-tight text-ink">Mekanika Bengkel Motor</h2>
          <p class="text-[12px] text-muted">Nota Digital Servis Kendaraan</p>
        </div>
      </div>

      <div class="text-left sm:text-right">
        <p class="num font-display text-[18px] font-bold text-ink"><?= admin_e($notaDetail['kode_nota']) ?></p>
        <span class="mt-1 inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= nota_status_kelas($detStatus) ?>"><?= admin_e($detStatus) ?></span>
      </div>
    </div>

    <dl class="grid grid-cols-1 gap-4 border-b border-line py-4 text-[13px] sm:grid-cols-2 lg:grid-cols-5">
      <div>
        <dt class="text-[11.5px] text-muted">Pelanggan</dt>
        <dd class="mt-0.5 font-semibold text-ink"><?= admin_e($notaDetail['nama_pelanggan'] ?? 'Pelanggan dihapus') ?></dd>
        <?php if (!empty($notaDetail['whatsapp'])): ?>
          <dd class="num text-[12px] text-muted"><?= admin_e($notaDetail['whatsapp']) ?></dd>
        <?php endif; ?>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Kendaraan</dt>
        <dd class="mt-0.5 font-semibold text-ink"><?= admin_e($detMotor) ?></dd>
        <dd class="num text-[12px] text-muted"><?= !empty($notaDetail['plat_nomor']) ? admin_e($notaDetail['plat_nomor']) : '-' ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Referensi booking</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= admin_e($notaDetail['kode_booking'] ?? ('#' . ($notaDetail['booking_id'] ?? '-'))) ?></dd>
        <dd class="text-[12px] text-muted">Mekanik: <?= !empty($notaDetail['nama_mekanik']) ? admin_e($notaDetail['nama_mekanik']) : '-' ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Metode bayar</dt>
        <dd class="mt-0.5 font-semibold text-ink"><?= admin_e($detMetode) ?></dd>
        <dd class="text-[12px] text-muted">
          <?php if ($detBuktiUrl !== null): ?>
            <button type="button" data-lihat-bukti="<?= admin_e($detBuktiUrl) ?>" data-kode="<?= admin_e($notaDetail['kode_nota']) ?>" class="font-semibold text-accent underline">Lihat foto bukti</button>
          <?php else: ?>
            <span>Tanpa bukti upload</span>
          <?php endif; ?>
        </dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Tanggal bayar</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= admin_e($detTglBayar) ?></dd>
        <dd class="num text-[12px] text-muted">Booking: <?= admin_tgl($notaDetail['tanggal_booking'] ?? null) ?></dd>
      </div>
    </dl>

    <div class="border-b border-line py-3 text-[13px]">
      <p><span class="font-semibold text-muted">Ringkasan layanan:</span> <span class="font-medium text-ink"><?= admin_e($notaDetail['ringkasan_layanan'] ?? '-') ?></span></p>
      <?php if (!empty($notaDetail['catatan_mekanik'])): ?>
        <p class="mt-1"><span class="font-semibold text-muted">Catatan mekanik:</span> <span class="text-ink"><?= admin_e($notaDetail['catatan_mekanik']) ?></span></p>
      <?php endif; ?>

      <?php if ($detailItems !== []): ?>
        <div class="mt-3 overflow-hidden rounded-lg border border-line bg-canvas">
          <table class="w-full border-collapse text-left text-[12.5px]">
            <thead>
              <tr class="border-b border-line text-[11px] font-semibold text-muted">
                <th class="px-3 py-2">Sparepart / Item</th>
                <th class="px-3 py-2 text-center">Qty</th>
                <th class="px-3 py-2 text-right">Harga</th>
                <th class="px-3 py-2 text-right">Subtotal</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailItems as $di): ?>
                <?php
                $qty = max(1, (int) ($di['qty'] ?? 1));
                $hrg = (int) ($di['harga'] ?? 0);
                $sub = !empty($di['subtotal']) ? (int) $di['subtotal'] : ($qty * $hrg);
                ?>
                <tr>
                  <td class="px-3 py-2 font-medium text-ink"><?= admin_e((string) ($di['nama_item'] ?? 'Sparepart')) ?></td>
                  <td class="num px-3 py-2 text-center text-muted"><?= $qty ?></td>
                  <td class="num px-3 py-2 text-right text-muted"><?= $hrg > 0 ? admin_rupiah($hrg) : '-' ?></td>
                  <td class="num px-3 py-2 text-right font-semibold text-ink"><?= $sub > 0 ? admin_rupiah($sub) : 'Termasuk' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($detBuktiUrl !== null): ?>
      <div class="no-print border-b border-line py-4">
        <p class="mb-2 text-[12px] font-semibold text-muted">Bukti pembayaran <?= admin_e($detMetode) ?> pelanggan</p>
        <div class="flex flex-wrap items-center gap-4">
          <button type="button" data-lihat-bukti="<?= admin_e($detBuktiUrl) ?>" data-kode="<?= admin_e($notaDetail['kode_nota']) ?>" class="group block overflow-hidden rounded-lg border border-line bg-canvas">
            <img src="<?= admin_e($detBuktiUrl) ?>" alt="Bukti pembayaran <?= admin_e($notaDetail['kode_nota']) ?>" class="h-32 w-48 object-cover transition group-hover:scale-[1.02]">
          </button>
          <div class="text-[12.5px] text-muted">
            <p class="font-medium text-ink">Klik gambar untuk memperbesar</p>
            <p class="mt-0.5">Pastikan nominal &amp; waktu transaksi sesuai sebelum menekan <strong>Tandai lunas</strong>.</p>
          </div>
        </div>
      </div>
    <?php endif; ?>

    <div class="flex items-baseline justify-between gap-4 border-b-2 border-ink py-4">
      <span class="font-display text-[15px] font-bold text-ink">Total biaya</span>
      <strong class="num font-display text-[20px] font-bold text-ink"><?= admin_rupiah($detTotal) ?></strong>
    </div>

    <p class="mt-3 text-[12px] text-muted">Terima kasih telah mempercayakan perawatan motor Anda di Mekanika. Simpan kode nota sebagai bukti transaksi resmi.</p>

    <div class="no-print mt-5 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" onclick="window.print()" class="inline-flex items-center gap-1.5 rounded-md bg-ink px-3.5 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]">
          <?= nota_ikon('cetak', 'w-4 h-4') ?><span>Cetak nota</span>
        </button>
        <?php if ($detWaUrl !== ''): ?>
          <a href="<?= admin_e($detWaUrl) ?>" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3.5 py-2 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink">
            <?= nota_ikon('pesan', 'w-4 h-4') ?><span>Kirim WhatsApp</span>
          </a>
        <?php endif; ?>
        <?php if ($detStatus !== 'Lunas'): ?>
          <form method="post" action="../../backend/config/nota.php" class="inline">
            <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
            <input type="hidden" name="aksi" value="tandai_lunas">
            <input type="hidden" name="invoice_id" value="<?= $detId ?>">
            <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
            <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
            <input type="hidden" name="return_bulan" value="<?= admin_e($bulanFilter) ?>">
            <input type="hidden" name="return_page" value="<?= $page ?>">
            <input type="hidden" name="return_kode" value="<?= admin_e($notaDetail['kode_nota']) ?>">
            <button type="submit" class="inline-flex items-center gap-1.5 rounded-md bg-[var(--accent)] px-3.5 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">
              <?= nota_ikon('cek', 'w-4 h-4') ?><span>Tandai lunas</span>
            </button>
          </form>
        <?php endif; ?>
        <button type="button" data-edit-nota data-id="<?= $detId ?>" data-kode="<?= admin_e($notaDetail['kode_nota']) ?>" data-ringkasan="<?= admin_e($notaDetail['ringkasan_layanan'] ?? '') ?>" data-total="<?= $detTotal ?>" data-status="<?= admin_e($detStatus) ?>" data-tanggal="<?= admin_e($notaDetail['tanggal_bayar'] ?? '') ?>" class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3.5 py-2 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink">
          <?= nota_ikon('edit', 'w-3.5 h-3.5') ?><span>Edit</span>
        </button>
        <button type="button" data-hapus-nota data-id="<?= $detId ?>" data-kode="<?= admin_e($notaDetail['kode_nota']) ?>" class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3.5 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]">
          <?= nota_ikon('hapus', 'w-3.5 h-3.5') ?><span>Hapus</span>
        </button>
      </div>
      <a href="<?= admin_e($tutupDetailUrl) ?>" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup pratinjau</a>
    </div>
  </section>
<?php endif; ?>

<!-- KPI NOTA -->
<section aria-label="Ringkasan nota digital" class="no-print mb-8 border-y border-line bg-surface">
  <dl class="grid grid-cols-2 divide-y divide-line md:grid-cols-4 md:divide-x md:divide-y-0">
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Total nota terbit</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['total_nota'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Seluruh transaksi tercatat</p>
    </div>
    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Omzet lunas <?= admin_e($namaBulanNow) ?></dt>
      <dd class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]"><?= admin_rupiah($kpi['omzet_bulan_ini']) ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Hanya nota berstatus Lunas</p>
    </div>
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Belum lunas</dt>
      <dd class="num mt-1.5 text-[22px] font-bold leading-tight text-accent sm:text-[26px]"><?= admin_rupiah($kpi['belum_lunas_rp']) ?></dd>
      <p class="mt-2 text-[11.5px] text-muted"><span class="num font-semibold text-ink"><?= $kpi['belum_lunas_jml'] ?></span> nota menunggu bayar</p>
    </div>
    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Selesai belum bernota</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['selesai_non_nota'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($kpi['selesai_non_nota'] > 0): ?>
          <button type="button" data-trigger-buat class="font-semibold text-accent hover:text-[var(--accent-hover)]">Terbitkan sekarang</button>
        <?php else: ?>
          Semua booking selesai sudah bernota
        <?php endif; ?>
      </p>
    </div>
  </dl>
</section>

<!-- TAB STATUS -->
<nav aria-label="Filter status pembayaran" class="no-print mb-5 overflow-x-auto border-b border-line">
  <ul class="flex min-w-max items-center gap-5">
    <?php foreach (['semua' => 'Semua', 'Lunas' => 'Lunas', 'Belum Lunas' => 'Belum Lunas'] as $key => $label): ?>
      <?php $aktifTab = ($statusFilter === $key);
      $urlTab = nota_url(['status' => $key, 'q' => $kataCari, 'bulan' => $bulanFilter]); ?>
      <li>
        <a href="<?= admin_e($urlTab) ?>" <?= $aktifTab ? 'aria-current="page"' : '' ?> class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-3 text-[13px] font-semibold transition-colors duration-150 <?= $aktifTab ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>">
          <span><?= admin_e($label) ?></span>
          <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktifTab ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>"><?= $hitungStatus[$key] ?? 0 ?></span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>

<!-- BAR PENCARIAN -->
<section class="no-print mb-6">
  <form method="get" action="nota.php" class="flex flex-col gap-3 sm:flex-row sm:items-end">
    <?php if ($statusFilter !== 'semua'): ?><input type="hidden" name="status" value="<?= admin_e($statusFilter) ?>"><?php endif; ?>
    <div class="min-w-0 flex-1">
      <label for="cari-nota" class="mb-1 block text-[12px] font-medium text-muted">Cari kode nota, kode booking, pelanggan, plat, atau layanan</label>
      <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted"><?= nota_ikon('cari', 'w-4 h-4') ?></span>
        <input id="cari-nota" name="q" type="search" value="<?= admin_e($kataCari) ?>" placeholder="Misal: NT-2026 atau B 1234 XYZ" class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13.5px] text-ink focus:border-accent focus:outline-none">
      </div>
    </div>
    <div class="sm:w-[190px]">
      <label for="filter-bulan" class="mb-1 block text-[12px] font-medium text-muted">Bulan transaksi</label>
      <input id="filter-bulan" name="bulan" type="month" value="<?= admin_e($bulanFilter) ?>" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:outline-none">
    </div>
    <div class="flex items-center gap-2">
      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <a href="<?= admin_e(nota_url(['status' => $statusFilter, 'q' => $kataCari, 'bulan' => date('Y-m')])) ?>" class="whitespace-nowrap rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink hover:border-ink">Bulan ini</a>
      <?php if ($adaFilterAktif): ?><a href="nota.php" class="whitespace-nowrap px-2 py-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a><?php endif; ?>
    </div>
  </form>
</section>

<!-- TABEL DAFTAR NOTA -->
<section aria-label="Daftar nota digital">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-muted">
    <span>Menampilkan <strong class="num text-ink"><?= count($daftarNota) ?></strong> dari <strong class="num text-ink"><?= $totalCocok ?></strong> nota</span>
    <?php if ($totalHalaman > 1): ?><span class="num">Halaman <?= $page ?> dari <?= $totalHalaman ?></span><?php endif; ?>
  </div>

  <?php if (!$daftarNota): ?>
    <div class="border-y border-line bg-surface px-5 py-10 text-center">
      <p class="text-[13.5px] text-muted"><?= $adaFilterAktif ? 'Tidak ada nota yang sesuai dengan filter pencarian.' : 'Belum ada nota digital yang diterbitkan.' ?></p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[980px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">Kode nota</th>
            <th class="px-4 py-3">Pelanggan</th>
            <th class="px-4 py-3">Motor</th>
            <th class="px-4 py-3">Metode &amp; bukti</th>
            <th class="px-4 py-3">Tgl bayar</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Total</th>
            <th class="no-print px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarNota as $row): ?>
            <?php
            $invId      = (int) $row['id'];
            $motorLabel = !empty($row['merk']) ? trim($row['merk'] . ' ' . $row['tipe']) : 'Motor dihapus';
            $statusRow  = (string) ($row['status_bayar'] ?? 'Belum Lunas');
            $totalRow   = (int) ($row['total_biaya'] ?? 0);
            $buktiUrl   = nota_bukti_url($row['bukti_pembayaran'] ?? null);
            $isAktifRow = ($notaDetail && (int) $notaDetail['id'] === $invId);
            $detailUrl  = nota_url(array_merge($baseQueryState, ['kode' => $row['kode_nota']]));
            ?>
            <tr class="transition-colors duration-150 <?= $isAktifRow ? 'bg-[var(--accent-soft)]/35' : 'hover:bg-canvas/60' ?>">
              <td class="num whitespace-nowrap px-4 py-3.5 <?= $isAktifRow ? 'border-l-2 border-l-accent' : '' ?>">
                <a href="<?= admin_e($detailUrl) ?>" class="block font-semibold text-ink hover:text-accent"><?= admin_e($row['kode_nota']) ?></a>
                <?php if (!empty($row['kode_booking'])): ?><span class="block text-[11px] text-muted"><?= admin_e($row['kode_booking']) ?></span><?php endif; ?>
              </td>
              <td class="px-4 py-3.5">
                <span class="block font-medium text-ink"><?= admin_e($row['nama_pelanggan'] ?? 'Pelanggan dihapus') ?></span>
                <?php if (!empty($row['whatsapp'])): ?><span class="num block text-[11.5px] text-muted"><?= admin_e($row['whatsapp']) ?></span><?php endif; ?>
              </td>
              <td class="px-4 py-3.5">
                <span class="block font-medium text-ink"><?= admin_e($motorLabel) ?></span>
                <?php if (!empty($row['plat_nomor'])): ?><span class="num block text-[11.5px] text-muted"><?= admin_e($row['plat_nomor']) ?></span><?php endif; ?>
              </td>
              <td class="whitespace-nowrap px-4 py-3.5">
                <span class="block text-[12px] font-medium text-ink"><?= admin_e(nota_metode_label($row['metode_pembayaran'] ?? null)) ?></span>
                <?php if ($buktiUrl !== null): ?>
                  <button type="button" data-lihat-bukti="<?= admin_e($buktiUrl) ?>" data-kode="<?= admin_e($row['kode_nota']) ?>" class="inline-flex items-center gap-1 text-[11.5px] font-semibold text-accent hover:underline">
                    <?= nota_ikon('mata', 'w-3.5 h-3.5') ?><span>Intip bukti</span>
                  </button>
                <?php else: ?>
                  <span class="text-[11px] text-muted">-</span>
                <?php endif; ?>
              </td>
              <td class="num whitespace-nowrap px-4 py-3.5">
                <?= !empty($row['tanggal_bayar']) ? '<span class="text-ink">' . admin_tgl($row['tanggal_bayar']) . '</span>' : '<span class="text-[12px] text-muted">Menunggu</span>' ?>
              </td>
              <td class="whitespace-nowrap px-4 py-3.5">
                <span class="inline-block rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= nota_status_kelas($statusRow) ?>"><?= admin_e($statusRow) ?></span>
              </td>
              <td class="num whitespace-nowrap px-4 py-3.5 text-right font-semibold text-ink"><?= admin_rupiah($totalRow) ?></td>
              <td class="no-print whitespace-nowrap px-4 py-3.5 text-right">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <a href="<?= admin_e($detailUrl) ?>" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink">Detail</a>
                  <?php if ($statusRow !== 'Lunas'): ?>
                    <form method="post" action="../../backend/config/nota.php" class="inline">
                      <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="tandai_lunas">
                      <input type="hidden" name="invoice_id" value="<?= $invId ?>">
                      <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
                      <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
                      <input type="hidden" name="return_bulan" value="<?= admin_e($bulanFilter) ?>">
                      <input type="hidden" name="return_page" value="<?= $page ?>">
                      <input type="hidden" name="return_kode" value="<?= admin_e($kodeDetail) ?>">
                      <button type="submit" class="rounded-md bg-[var(--accent)] px-2.5 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--accent-hover)]">Lunas</button>
                    </form>
                  <?php endif; ?>
                  <button type="button" data-edit-nota data-id="<?= $invId ?>" data-kode="<?= admin_e($row['kode_nota']) ?>" data-ringkasan="<?= admin_e($row['ringkasan_layanan'] ?? '') ?>" data-total="<?= $totalRow ?>" data-status="<?= admin_e($statusRow) ?>" data-tanggal="<?= admin_e($row['tanggal_bayar'] ?? '') ?>" class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]">Edit</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalHalaman > 1): ?>
      <nav aria-label="Paginasi nota" class="no-print mt-5 flex flex-wrap items-center justify-between gap-3 text-[12.5px]">
        <span class="num text-muted">Halaman <?= $page ?> dari <?= $totalHalaman ?></span>
        <div class="flex items-center gap-1.5">
          <?php if ($page > 1): ?>
            <a href="<?= admin_e(nota_url(array_merge($baseQueryState, ['page' => $page - 1, 'kode' => $kodeDetail]))) ?>" class="inline-flex items-center gap-1 rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">
              <?= nota_ikon('kiri', 'w-3.5 h-3.5') ?><span>Prev</span>
            </a>
          <?php endif; ?>
          <?php for ($p = max(1, $page - 2); $p <= min($totalHalaman, $page + 2); $p++): ?>
            <a href="<?= admin_e(nota_url(array_merge($baseQueryState, ['page' => $p, 'kode' => $kodeDetail]))) ?>" class="num rounded-md px-3 py-1.5 font-semibold <?= $p === $page ? 'bg-ink text-white' : 'border border-line bg-surface text-ink hover:border-ink' ?>"><?= $p ?></a>
          <?php endfor; ?>
          <?php if ($page < $totalHalaman): ?>
            <a href="<?= admin_e(nota_url(array_merge($baseQueryState, ['page' => $page + 1, 'kode' => $kodeDetail]))) ?>" class="inline-flex items-center gap-1 rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">
              <span>Next</span><?= nota_ikon('kanan', 'w-3.5 h-3.5') ?>
            </a>
          <?php endif; ?>
        </div>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- MODAL: INTIP BUKTI QRIS / TRANSFER -->
<dialog id="modal-bukti-bayar" class="nota-modal sm" aria-labelledby="judul-modal-bukti">
  <div class="mb-3 flex items-center justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-bukti" class="font-display text-[17px] font-bold text-ink">Bukti pembayaran</h2>
      <p id="bukti-kode-label" class="num text-[12px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <div class="overflow-hidden rounded-lg border border-line bg-canvas p-2">
    <img id="bukti-img-preview" src="" alt="Bukti pembayaran pelanggan" class="max-h-[60vh] w-full object-contain">
  </div>
  <div class="mt-4 flex items-center justify-between gap-2">
    <a id="bukti-link-baru" href="#" target="_blank" rel="noopener" class="text-[12.5px] font-semibold text-accent hover:underline">Buka tab baru</a>
    <button type="button" data-tutup-modal class="rounded-md bg-ink px-4 py-2 text-[12.5px] font-semibold text-white">Selesai</button>
  </div>
</dialog>

<!-- MODAL BUAT, EDIT, HAPUS -->
<dialog id="modal-buat-nota" class="nota-modal" aria-labelledby="judul-modal-buat">
  <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
    <h2 id="judul-modal-buat" class="font-display text-[18px] font-bold text-ink">Buat nota digital</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <?php if (!$bookingBelumNota): ?>
    <p class="py-4 text-[13.5px] text-muted">Semua booking sudah memiliki nota digital.</p>
  <?php else: ?>
    <form method="post" action="../../backend/config/nota.php" id="form-buat-nota" class="space-y-4">
      <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="buat_nota">
      <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
      <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
      <input type="hidden" name="return_bulan" value="<?= admin_e($bulanFilter) ?>">
      <input type="hidden" name="return_page" value="<?= $page ?>">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Pilih booking yang belum bernota</span>
        <select id="buat-booking-id" name="booking_id" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
          <option value="">-- Pilih booking --</option>
          <?php foreach ($bookingBelumNota as $rb): ?>
            <?php $bid = (int) $rb['id'];
            $kodeB = !empty($rb['kode_booking']) ? $rb['kode_booking'] : ('#' . $bid);
            $mtrB = !empty($rb['merk']) ? trim($rb['merk'] . ' ' . $rb['tipe']) : 'Motor'; ?>
            <option value="<?= $bid ?>" <?= ($autoBookingValid && $bid === $bookingParam) ? 'selected' : '' ?>><?= admin_e($kodeB . ' — ' . ($rb['nama_pelanggan'] ?? 'Pelanggan') . ' (' . $mtrB . ')') ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p id="buat-booking-info" class="rounded-md bg-subtle px-3 py-2 text-[12px] text-muted" hidden></p>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Ringkasan layanan</span>
        <input id="buat-ringkasan" name="ringkasan_layanan" type="text" maxlength="255" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
      </label>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Total biaya (Rp)</span>
        <input id="buat-total-biaya" name="total_biaya" type="number" min="0" max="99999999" step="500" required value="0" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
      </label>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Status pembayaran</span>
          <select id="buat-status-bayar" name="status_bayar" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
            <option value="Lunas">Lunas</option>
            <option value="Belum Lunas">Belum Lunas</option>
          </select>
        </label>
        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Tanggal pembayaran</span>
          <input id="buat-tgl-bayar" name="tanggal_bayar" type="date" value="<?= date('Y-m-d') ?>" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
        </label>
      </div>
      <label id="buat-tandai-selesai-wrap" class="flex items-center gap-2 text-[13px] text-ink">
        <input type="checkbox" name="tandai_selesai" id="buat-tandai-selesai" value="1" checked class="h-4 w-4 accent-[var(--accent)]">
        <span>Tandai status booking ini menjadi <strong>Selesai</strong></span>
      </label>
      <div class="flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white">Terbitkan nota</button>
      </div>
    </form>
  <?php endif; ?>
</dialog>

<dialog id="modal-edit-nota" class="nota-modal" aria-labelledby="judul-modal-edit">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-edit" class="font-display text-[18px] font-bold text-ink">Edit nota</h2>
      <p id="edit-kode-label" class="num mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <form method="post" action="../../backend/config/nota.php" id="form-edit-nota" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="edit_nota">
    <input type="hidden" name="invoice_id" id="edit-invoice-id" value="">
    <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_bulan" value="<?= admin_e($bulanFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_kode" value="<?= admin_e($kodeDetail) ?>">
    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Ringkasan layanan</span>
      <input id="edit-ringkasan" name="ringkasan_layanan" type="text" maxlength="255" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
    </label>
    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Total biaya (Rp)</span>
      <input id="edit-total-biaya" name="total_biaya" type="number" min="0" max="99999999" step="500" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
    </label>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Status pembayaran</span>
        <select id="edit-status-bayar" name="status_bayar" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
          <option value="Lunas">Lunas</option>
          <option value="Belum Lunas">Belum Lunas</option>
        </select>
      </label>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Tanggal pembayaran</span>
        <input id="edit-tgl-bayar" name="tanggal_bayar" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink">
      </label>
    </div>
    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button type="button" id="btn-edit-ke-hapus" class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)]">
        <?= nota_ikon('hapus', 'w-3.5 h-3.5') ?><span>Hapus nota</span>
      </button>
      <div class="flex items-center gap-2">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white">Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<dialog id="modal-hapus-nota" class="nota-modal sm" aria-labelledby="judul-hapus-nota">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-nota" class="font-display text-[17px] font-bold text-ink">Hapus nota</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">Anda yakin ingin menghapus nota <strong class="num text-ink" id="hapus-kode-teks"></strong>?</p>
  <form method="post" action="../../backend/config/nota.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_nota">
    <input type="hidden" name="invoice_id" id="hapus-invoice-id" value="">
    <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_bulan" value="<?= admin_e($bulanFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_kode" value="<?= admin_e($kodeDetail) ?>">
    <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink">Batal</button>
    <button type="submit" class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)]">Ya, hapus</button>
  </form>
</dialog>

<script id="data-booking-presets" type="application/json">
  <?= json_aman($bookingPresetsJs) ?>
</script>
<script>
  (() => {
    const bookingPresets = JSON.parse(document.getElementById('data-booking-presets').textContent || '{}');
    const todayIso = '<?= date('Y-m-d') ?>';
    const hasDetail = <?= $notaDetail ? 'true' : 'false' ?>;
    const autoOpenBuat = <?= ($autoBookingValid && !$notaDetail) ? 'true' : 'false' ?>;
    if (hasDetail) document.body.classList.add('cetak-struk');

    const modalBukti = document.getElementById('modal-bukti-bayar');
    const modalBuat = document.getElementById('modal-buat-nota');
    const modalEdit = document.getElementById('modal-edit-nota');
    const modalHapus = document.getElementById('modal-hapus-nota');

    function tutupSemuaDialog() {
      document.querySelectorAll('dialog.nota-modal[open]').forEach(d => d.close());
    }

    document.querySelectorAll('[data-tutup-modal]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = btn.closest('dialog');
        if (dlg) dlg.close();
      });
    });
    document.querySelectorAll('dialog.nota-modal').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target === dlg) dlg.close();
      });
    });

    document.addEventListener('click', ev => {
      const btn = ev.target.closest('[data-lihat-bukti]');
      if (!btn) return;
      const url = btn.dataset.lihatBukti || '';
      if (!url || !modalBukti) return;
      document.getElementById('bukti-kode-label').textContent = btn.dataset.kode || '';
      document.getElementById('bukti-img-preview').src = url;
      document.getElementById('bukti-link-baru').href = url;
      modalBukti.showModal();
    });

    function ikatStatusTanggal(selectId, dateId) {
      const sel = document.getElementById(selectId),
        tgl = document.getElementById(dateId);
      if (!sel || !tgl) return () => {};
      const sinkron = () => {
        const lunas = sel.value === 'Lunas';
        tgl.disabled = !lunas;
        tgl.required = lunas;
        if (lunas && !tgl.value) tgl.value = todayIso;
      };
      sel.addEventListener('change', sinkron);
      return sinkron;
    }
    const sinkronBuatTgl = ikatStatusTanggal('buat-status-bayar', 'buat-tgl-bayar');
    const sinkronEditTgl = ikatStatusTanggal('edit-status-bayar', 'edit-tgl-bayar');

    const selectBooking = document.getElementById('buat-booking-id');
    const infoBooking = document.getElementById('buat-booking-info');
    const inpRingkasan = document.getElementById('buat-ringkasan');
    const inpTotalBuat = document.getElementById('buat-total-biaya');
    const wrapSelesai = document.getElementById('buat-tandai-selesai-wrap');
    const cekSelesai = document.getElementById('buat-tandai-selesai');

    function terapkanPresetBooking() {
      if (!selectBooking) return;
      const preset = bookingPresets[selectBooking.value];
      if (!preset) {
        if (infoBooking) infoBooking.hidden = true;
        if (inpTotalBuat) inpTotalBuat.value = '0';
        return;
      }
      if (infoBooking) {
        infoBooking.hidden = false;
        const spInfo = preset.sparepart ? (' | Sparepart: ' + preset.sparepart) : '';
        infoBooking.textContent = preset.pelanggan + ' — ' + preset.motor + (preset.plat ? ' (' + preset.plat + ')' : '') + ' | Status: ' + preset.status + spInfo;
      }
      if (inpRingkasan) inpRingkasan.value = preset.layanan || '';
      if (inpTotalBuat) inpTotalBuat.value = String(preset.total_awal ?? 0);
      if (wrapSelesai && cekSelesai) {
        const sudah = preset.status === 'Selesai';
        wrapSelesai.hidden = sudah;
        cekSelesai.checked = !sudah;
      }
    }
    if (selectBooking) selectBooking.addEventListener('change', terapkanPresetBooking);

    function bukaBuatNota() {
      if (!modalBuat) return;
      terapkanPresetBooking();
      sinkronBuatTgl();
      modalBuat.showModal();
    }
    document.getElementById('btn-buka-buat-nota')?.addEventListener('click', bukaBuatNota);
    document.querySelectorAll('[data-trigger-buat]').forEach(btn => btn.addEventListener('click', bukaBuatNota));

    let editAktifId = '',
      editAktifKode = '';
    document.querySelectorAll('[data-edit-nota]').forEach(btn => {
      btn.addEventListener('click', () => {
        editAktifId = btn.dataset.id || '';
        editAktifKode = btn.dataset.kode || '';
        document.getElementById('edit-invoice-id').value = editAktifId;
        document.getElementById('edit-kode-label').textContent = editAktifKode;
        document.getElementById('edit-ringkasan').value = btn.dataset.ringkasan || '';
        document.getElementById('edit-total-biaya').value = btn.dataset.total || '0';
        document.getElementById('edit-status-bayar').value = btn.dataset.status || 'Belum Lunas';
        document.getElementById('edit-tgl-bayar').value = btn.dataset.tanggal || '';
        sinkronEditTgl();
        modalEdit.showModal();
      });
    });

    function bukaHapus(id, kode) {
      document.getElementById('hapus-invoice-id').value = id;
      document.getElementById('hapus-kode-teks').textContent = kode;
      tutupSemuaDialog();
      modalHapus.showModal();
    }
    document.querySelectorAll('[data-hapus-nota]').forEach(btn => btn.addEventListener('click', () => bukaHapus(btn.dataset.id || '', btn.dataset.kode || '')));
    document.getElementById('btn-edit-ke-hapus')?.addEventListener('click', () => {
      if (editAktifId) bukaHapus(editAktifId, editAktifKode);
    });
    if (autoOpenBuat) bukaBuatNota();
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>