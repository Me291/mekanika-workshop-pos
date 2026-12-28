<?php
// frontend/admin/dashboard.php
date_default_timezone_set('Asia/Jakarta');

$hariNama  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulanNama = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tsNow     = time();

$activeMenu   = 'dashboard';
$pageTitle    = 'Dashboard';
$pageSubtitle = $hariNama[(int) date('w', $tsNow)] . ', ' . date('d', $tsNow) . ' ' . $bulanNama[(int) date('n', $tsNow)] . ' ' . date('Y', $tsNow);
$pageActions  = '<a href="servis.php" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Kelola antrean</a>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== 1. KPI OPERASIONAL REAL-TIME DARI DATABASE =====
$kpi = [
    'booking_hari_ini' => 0,
    'antrean_aktif'    => 0,
    'omzet_bulan_ini'  => 0,
    'total_pelanggan'  => 0,
    'total_motor'      => 0,
    'voucher_aktif'    => 0,
];
$errorDb = [];

try {
    $kpi['booking_hari_ini'] = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE tanggal = CURDATE()")->fetchColumn();
    $kpi['antrean_aktif']    = (int) $pdo->query("SELECT COUNT(*) FROM bookings WHERE status IN ('Menunggu', 'Dikerjakan', 'Menunggu Sparepart')")->fetchColumn();
} catch (PDOException $ex) {
    $errorDb[] = 'bookings: ' . $ex->getMessage();
}

try {
    $kpi['omzet_bulan_ini'] = (int) $pdo->query("
        SELECT COALESCE(SUM(total_biaya), 0)
        FROM invoices
        WHERE tanggal_bayar IS NOT NULL
          AND YEAR(tanggal_bayar) = YEAR(CURDATE())
          AND MONTH(tanggal_bayar) = MONTH(CURDATE())
    ")->fetchColumn();
} catch (PDOException $ex) {
    $errorDb[] = 'invoices: ' . $ex->getMessage();
}

try {
    $kpi['total_pelanggan'] = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
    $kpi['total_motor']     = (int) $pdo->query("SELECT COUNT(*) FROM motors")->fetchColumn();
} catch (PDOException $ex) {
    $errorDb[] = 'users/motors: ' . $ex->getMessage();
}

// ===== 2. DAFTAR BOOKING & ANTREAN (FILTER VIA GET) =====
$filterValid = ['aktif', 'hari_ini', 'semua'];
$filter      = in_array($_GET['filter'] ?? '', $filterValid, true) ? $_GET['filter'] : 'aktif';
$antrean     = [];

try {
    $where = '';
    if ($filter === 'aktif') {
        $where = "WHERE b.status IN ('Menunggu', 'Dikerjakan', 'Menunggu Sparepart')";
    } elseif ($filter === 'hari_ini') {
        $where = "WHERE b.tanggal = CURDATE()";
    }

    $sqlAntrean = "
        SELECT
            b.id,
            b.kode_booking,
            b.layanan,
            b.tanggal,
            b.jam,
            b.status,
            b.nama_mekanik,
            u.nama AS nama_pelanggan,
            u.whatsapp,
            m.merk,
            m.tipe,
            m.plat_nomor,
            i.kode_nota,
            i.total_biaya
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN motors m ON m.id = b.motor_id
        LEFT JOIN invoices i ON i.booking_id = b.id
        $where
        ORDER BY
            CASE b.status
                WHEN 'Dikerjakan' THEN 1
                WHEN 'Menunggu' THEN 2
                WHEN 'Menunggu Sparepart' THEN 3
                WHEN 'Selesai' THEN 4
                ELSE 5
            END,
            b.tanggal DESC,
            b.jam ASC,
            b.id DESC
        LIMIT 10
    ";
    $antrean = $pdo->query($sqlAntrean)->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $errorDb[] = 'antrean: ' . $ex->getMessage();
}

// ===== 3. PENDAPATAN 6 BULAN TERAKHIR =====
$bulanPendek = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
$mapOmzet    = [];
try {
    $rowsOmzet = $pdo->query("
        SELECT DATE_FORMAT(tanggal_bayar, '%Y-%m') AS ym,
               COALESCE(SUM(total_biaya), 0) AS total
        FROM invoices
        WHERE tanggal_bayar IS NOT NULL
          AND tanggal_bayar >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
        GROUP BY DATE_FORMAT(tanggal_bayar, '%Y-%m')
        ORDER BY ym ASC
    ")->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rowsOmzet as $ro) {
        $mapOmzet[$ro['ym']] = (int) $ro['total'];
    }
} catch (PDOException $ex) {
    $errorDb[] = 'omzet_bulanan: ' . $ex->getMessage();
}

$seriesOmzet    = [];
$totalEnamBulan = 0;
$maxOmzet       = 0;

for ($i = 5; $i >= 0; $i--) {
    $ts    = strtotime("-$i months", strtotime(date('Y-m-01')));
    $ym    = date('Y-m', $ts);
    $label = $bulanPendek[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    $nilai = $mapOmzet[$ym] ?? 0;

    $seriesOmzet[] = ['label' => $label, 'total' => $nilai];
    $totalEnamBulan += $nilai;
    if ($nilai > $maxOmzet) {
        $maxOmzet = $nilai;
    }
}

// ===== 4. REKAP STATUS BOOKING =====
$distribusiStatus = [
    'Menunggu'           => 0,
    'Dikerjakan'         => 0,
    'Menunggu Sparepart' => 0,
    'Selesai'            => 0,
    'Dibatalkan'         => 0,
];
try {
    $rowsStatus = $pdo->query("SELECT status, COUNT(*) AS jml FROM bookings GROUP BY status")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsStatus as $rs) {
        $st = (string) ($rs['status'] ?? '');
        if (array_key_exists($st, $distribusiStatus)) {
            $distribusiStatus[$st] = (int) $rs['jml'];
        }
    }
} catch (PDOException $ex) {
    $errorDb[] = 'distribusi_status: ' . $ex->getMessage();
}
$totalBookingAll = array_sum($distribusiStatus);

// ===== 5. VOUCHER AKTIF =====
$voucherAktifList = [];
try {
    $voucherAktifList = $pdo->query("
        SELECT kode, judul, berlaku_sampai
        FROM vouchers
        WHERE aktif = 1
          AND (berlaku_sampai IS NULL OR berlaku_sampai >= CURDATE())
        ORDER BY id DESC
        LIMIT 3
    ")->fetchAll(PDO::FETCH_ASSOC);
    $kpi['voucher_aktif'] = (int) $pdo->query("
        SELECT COUNT(*)
        FROM vouchers
        WHERE aktif = 1
          AND (berlaku_sampai IS NULL OR berlaku_sampai >= CURDATE())
    ")->fetchColumn();
} catch (PDOException $ex) {
    $errorDb[] = 'vouchers: ' . $ex->getMessage();
}
?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data gagal dibaca dari database. Periksa kesesuaian nama kolom tabel pada <code>mekanika_db</code>.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<!-- KPI UTAMA (FLAT LEDGER, TANPA KARTU BERSARANG) -->
<section aria-label="Ringkasan operasional" class="mb-8 border-y border-line bg-surface">
  <dl class="grid grid-cols-2 divide-y divide-line md:grid-cols-4 md:divide-x md:divide-y-0">
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Booking hari ini</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['booking_hari_ini'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Jadwal masuk tanggal <?= date('d/m') ?></p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Antrean aktif</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= $kpi['antrean_aktif'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Menunggu atau dikerjakan</p>
    </div>

    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Omzet bulan ini</dt>
      <dd class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]"><?= admin_rupiah($kpi['omzet_bulan_ini']) ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Dari nota terbayar <?= $bulanNama[(int) date('n', $tsNow)] ?></p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Pelanggan terdaftar</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['total_pelanggan'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted"><span class="num font-medium text-ink"><?= $kpi['total_motor'] ?></span> unit motor tercatat</p>
    </div>
  </dl>
</section>

<!-- ANTREAN & BOOKING TERBARU -->
<section aria-labelledby="judul-antrean" class="mb-9">
  <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
    <div>
      <h2 id="judul-antrean" class="font-display text-[18px] font-bold text-ink">Antrean dan booking</h2>
      <p class="mt-0.5 text-[12.5px] text-muted">Maksimal 10 data teratas berdasarkan prioritas pengerjaan.</p>
    </div>

    <div class="no-print flex flex-wrap items-center gap-1.5" role="navigation" aria-label="Filter antrean">
      <?php
      $opsiFilter = [
          'aktif'    => 'Antrean aktif',
          'hari_ini' => 'Hari ini',
          'semua'    => 'Semua',
      ];
      ?>
      <?php foreach ($opsiFilter as $key => $label): ?>
        <?php $aktifTab = ($filter === $key); ?>
        <a
          href="dashboard.php?filter=<?= admin_e($key) ?>"
          class="rounded-full border px-3.5 py-1.5 text-[12px] font-semibold transition-colors duration-150 <?= $aktifTab ? 'border-ink bg-ink text-white' : 'border-line bg-surface text-muted hover:border-ink hover:text-ink' ?>"
        ><?= admin_e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$antrean): ?>
    <div class="border-y border-line bg-surface px-5 py-8 text-center">
      <p class="text-[13.5px] text-muted">
        <?php if ($filter === 'aktif'): ?>
          Tidak ada antrean servis yang sedang aktif saat ini.
        <?php elseif ($filter === 'hari_ini'): ?>
          Belum ada jadwal booking untuk hari ini.
        <?php else: ?>
          Belum ada data booking di database.
        <?php endif; ?>
      </p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[740px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">Kode</th>
            <th class="px-4 py-3">Pelanggan</th>
            <th class="px-4 py-3">Motor</th>
            <th class="px-4 py-3">Layanan</th>
            <th class="px-4 py-3">Jadwal</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Nota</th>
            <th class="no-print px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($antrean as $row): ?>
            <?php
            $motorLabel = !empty($row['merk']) ? trim($row['merk'] . ' ' . $row['tipe']) : 'Motor dihapus';
            $status     = (string) ($row['status'] ?? 'Menunggu');
            $jamTampil  = !empty($row['jam']) ? substr((string) $row['jam'], 0, 5) : '';
            ?>
            <tr class="transition-colors duration-150 hover:bg-canvas/60">
              <td class="num px-4 py-3.5 font-semibold text-ink whitespace-nowrap">
                <?= admin_e($row['kode_booking'] ?? ('#' . $row['id'])) ?>
              </td>
              <td class="px-4 py-3.5">
                <span class="block font-medium text-ink"><?= admin_e($row['nama_pelanggan'] ?? 'Pelanggan dihapus') ?></span>
                <?php if (!empty($row['whatsapp'])): ?>
                  <span class="num block text-[11.5px] text-muted"><?= admin_e($row['whatsapp']) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3.5">
                <span class="block font-medium text-ink"><?= admin_e($motorLabel) ?></span>
                <?php if (!empty($row['plat_nomor'])): ?>
                  <span class="num block text-[11.5px] text-muted"><?= admin_e($row['plat_nomor']) ?></span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3.5 max-w-[200px]">
                <span class="block truncate text-ink" title="<?= admin_e($row['layanan'] ?? '') ?>"><?= admin_e($row['layanan'] ?? '-') ?></span>
                <?php if (!empty($row['nama_mekanik'])): ?>
                  <span class="block text-[11.5px] text-muted">Mekanik: <?= admin_e($row['nama_mekanik']) ?></span>
                <?php endif; ?>
              </td>
              <td class="num px-4 py-3.5 whitespace-nowrap">
                <span class="block text-ink"><?= admin_tgl($row['tanggal'] ?? null) ?></span>
                <?php if ($jamTampil !== ''): ?>
                  <span class="block text-[11.5px] text-muted"><?= admin_e($jamTampil) ?> WIB</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <span class="inline-block rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= admin_status_kelas($status) ?>">
                  <?= admin_e($status) ?>
                </span>
              </td>
              <td class="num px-4 py-3.5 text-right whitespace-nowrap">
                <?php if ($row['total_biaya'] !== null): ?>
                  <span class="font-semibold text-ink"><?= admin_rupiah($row['total_biaya']) ?></span>
                <?php else: ?>
                  <span class="text-[12px] text-muted">Belum terbit</span>
                <?php endif; ?>
              </td>
              <td class="no-print px-4 py-3.5 text-right whitespace-nowrap">
                <a
                  href="servis.php?kode=<?= urlencode((string) ($row['kode_booking'] ?? $row['id'])) ?>"
                  class="text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                >Buka</a>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div class="no-print mt-3 flex justify-end">
      <a href="servis.php" class="text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Lihat seluruh riwayat booking &rarr;</a>
    </div>
  <?php endif; ?>
</section>

<!-- REKAP BAWAH: OMZET 6 BULAN & STATUS + VOUCHER -->
<div class="grid grid-cols-1 gap-8 lg:grid-cols-12">

  <!-- Pendapatan 6 bulan terakhir -->
  <section aria-labelledby="judul-omzet" class="lg:col-span-7">
    <div class="mb-4 flex items-baseline justify-between gap-3 border-b border-line pb-3">
      <h2 id="judul-omzet" class="font-display text-[17px] font-bold text-ink">Pendapatan 6 bulan terakhir</h2>
      <span class="num text-[12px] font-semibold text-muted">Total <?= admin_rupiah($totalEnamBulan) ?></span>
    </div>

    <?php if ($totalEnamBulan === 0): ?>
      <p class="py-6 text-[13px] text-muted">Belum ada transaksi nota terbayar dalam 6 bulan terakhir.</p>
    <?php else: ?>
      <ul class="space-y-4">
        <?php foreach ($seriesOmzet as $item): ?>
          <?php $lebar = $maxOmzet > 0 ? round(($item['total'] / $maxOmzet) * 100) : 0; ?>
          <li>
            <div class="mb-1.5 flex items-baseline justify-between gap-3 text-[13px]">
              <span class="font-medium text-ink"><?= admin_e($item['label']) ?></span>
              <span class="num font-semibold <?= $item['total'] > 0 ? 'text-ink' : 'text-muted' ?>"><?= admin_rupiah($item['total']) ?></span>
            </div>
            <div class="h-2 w-full overflow-hidden rounded-full bg-subtle">
              <div class="h-full rounded-full bg-accent" style="width: <?= $lebar ?>%"></div>
            </div>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <!-- Ringkasan status & voucher aktif -->
  <div class="space-y-8 lg:col-span-5">
    <section aria-labelledby="judul-status">
      <div class="mb-3 flex items-baseline justify-between gap-3 border-b border-line pb-3">
        <h2 id="judul-status" class="font-display text-[17px] font-bold text-ink">Status keseluruhan booking</h2>
        <span class="num text-[12px] font-semibold text-muted"><?= $totalBookingAll ?> data</span>
      </div>

      <dl class="divide-y divide-line">
        <?php foreach ($distribusiStatus as $namaStatus => $jumlah): ?>
          <div class="flex items-center justify-between gap-3 py-2.5">
            <dt>
              <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= admin_status_kelas($namaStatus) ?>">
                <?= admin_e($namaStatus) ?>
              </span>
            </dt>
            <dd class="num text-[14px] font-bold text-ink"><?= $jumlah ?></dd>
          </div>
        <?php endforeach; ?>
      </dl>
    </section>

    <section aria-labelledby="judul-voucher" class="no-print">
      <div class="mb-3 flex items-baseline justify-between gap-3 border-b border-line pb-3">
        <h2 id="judul-voucher" class="font-display text-[17px] font-bold text-ink">Voucher aktif (<?= $kpi['voucher_aktif'] ?>)</h2>
        <a href="voucher.php" class="text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]">Kelola</a>
      </div>

      <?php if (!$voucherAktifList): ?>
        <p class="py-2 text-[13px] text-muted">Belum ada voucher aktif saat ini.</p>
      <?php else: ?>
        <ul class="divide-y divide-line">
          <?php foreach ($voucherAktifList as $v): ?>
            <li class="flex items-center justify-between gap-3 py-2.5">
              <div class="min-w-0">
                <p class="truncate text-[13px] font-semibold text-ink"><?= admin_e($v['judul']) ?></p>
                <p class="text-[11.5px] text-muted">
                  <?= !empty($v['berlaku_sampai']) ? 'Berlaku s.d. ' . admin_tgl($v['berlaku_sampai']) : 'Tanpa batas waktu' ?>
                </p>
              </div>
              <code class="num shrink-0 rounded border border-line bg-surface px-2 py-0.5 text-[11.5px] font-bold text-ink">
                <?= admin_e($v['kode']) ?>
              </code>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>
  </div>

</div>

<?php require_once __DIR__ . '/partials/footer.php'; ?>