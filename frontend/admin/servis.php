<?php
// frontend/admin/servis.php
$activeMenu   = 'servis';
$pageTitle    = 'Antrean dan Servis';
$pageSubtitle = 'Pantau antrean masuk, tugaskan mekanik, dan perbarui progres pengerjaan.';
$pageActions  = '<button type="button" onclick="window.print()" class="inline-flex items-center gap-2 rounded-md border border-line bg-surface px-3.5 py-2 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Cetak daftar</button>'
              . '<a href="nota.php" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Kelola nota</a>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== HELPER LOKAL HALAMAN SERVIS =====
function servis_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
{
    $paths = [
        'cari'  => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14ZM20 20l-3.5-3.5',
        'edit'  => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
        'hapus' => 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6',
        'pesan' => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z',
        'kiri'  => 'm15 18-6-6 6-6',
        'kanan' => 'm9 18 6-6-6-6',
    ];
    return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . ($paths[$nama] ?? '') . '"/></svg>';
}

function servis_wa_url(?string $hp): string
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
    return 'https://wa.me/' . $nomor;
}

function servis_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v !== '' && $v !== null && !($k === 'status' && $v === 'semua') && !($k === 'page' && (int) $v <= 1)) {
            $bersih[$k] = $v;
        }
    }
    return 'servis.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== PARAMETER FILTER & PENCARIAN =====
$statusOpsi   = ['Menunggu', 'Dikerjakan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan'];
$statusAllowed = array_merge(['semua'], $statusOpsi);

$statusFilter = in_array($_GET['status'] ?? 'semua', $statusAllowed, true) ? (string) ($_GET['status'] ?? 'semua') : 'semua';
$kataCari     = trim((string) ($_GET['q'] ?? ''));
$kodeFokus    = trim((string) ($_GET['kode'] ?? ''));
$tanggalRaw   = trim((string) ($_GET['tanggal'] ?? ''));
$tanggalFilter = '';

if ($tanggalRaw !== '') {
    $dtCek = DateTime::createFromFormat('Y-m-d', $tanggalRaw);
    if ($dtCek && $dtCek->format('Y-m-d') === $tanggalRaw) {
        $tanggalFilter = $tanggalRaw;
    }
}

$page       = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 20;
$errorDb    = [];

// ===== 1. HITUNG JUMLAH PER STATUS (UNTUK TAB RINGKASAN) =====
$hitungStatus = [
    'semua'              => 0,
    'Menunggu'           => 0,
    'Dikerjakan'         => 0,
    'Menunggu Sparepart' => 0,
    'Selesai'            => 0,
    'Dibatalkan'         => 0,
];

try {
    $rowsCount = $pdo->query('SELECT status, COUNT(*) AS jml FROM bookings GROUP BY status')->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsCount as $rc) {
        $st  = (string) ($rc['status'] ?? '');
        $jml = (int) ($rc['jml'] ?? 0);
        $hitungStatus['semua'] += $jml;
        if (array_key_exists($st, $hitungStatus)) {
            $hitungStatus[$st] = $jml;
        }
    }
} catch (PDOException $ex) {
    $errorDb[] = 'rekap_status: ' . $ex->getMessage();
}

// ===== 2. BANGUN QUERY DATA SERVIS & PAGINATION =====
$whereClauses = [];
$bindParams   = [];

if ($kodeFokus !== '') {
    $whereClauses[] = '(b.kode_booking = ? OR CAST(b.id AS CHAR) = ?)';
    $bindParams[]   = $kodeFokus;
    $bindParams[]   = $kodeFokus;
} else {
    if ($statusFilter !== 'semua') {
        $whereClauses[] = 'b.status = ?';
        $bindParams[]   = $statusFilter;
    }

    if ($tanggalFilter !== '') {
        $whereClauses[] = 'b.tanggal = ?';
        $bindParams[]   = $tanggalFilter;
    }

    if ($kataCari !== '') {
        $like = '%' . $kataCari . '%';
        $whereClauses[] = '(
            b.kode_booking LIKE ?
            OR u.nama LIKE ?
            OR u.whatsapp LIKE ?
            OR m.plat_nomor LIKE ?
            OR m.merk LIKE ?
            OR m.tipe LIKE ?
            OR b.layanan LIKE ?
            OR b.nama_mekanik LIKE ?
        )';
        for ($i = 0; $i < 8; $i++) {
            $bindParams[] = $like;
        }
    }
}

$whereSql = $whereClauses ? ('WHERE ' . implode(' AND ', $whereClauses)) : '';

$daftarServis = [];
$totalCocok   = 0;
$totalHalaman = 1;

try {
    $sqlCount = "
        SELECT COUNT(*)
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN motors m ON m.id = b.motor_id
        $whereSql
    ";
    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($bindParams);
    $totalCocok   = (int) $stmtCount->fetchColumn();
    $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));

    if ($page > $totalHalaman) {
        $page = $totalHalaman;
    }

    $offset = ($page - 1) * $perHalaman;
    $limit  = (int) $perHalaman;
    $off    = (int) $offset;

    $sqlData = "
        SELECT
            b.id,
            b.kode_booking,
            b.user_id,
            b.motor_id,
            b.layanan,
            b.keluhan,
            b.tanggal,
            b.jam,
            b.status,
            b.nama_mekanik,
            b.catatan_mekanik,
            b.biaya_tambahan,
            u.nama AS nama_pelanggan,
            u.whatsapp,
            m.merk,
            m.tipe,
            m.plat_nomor,
            m.odometer,
            i.id AS invoice_id,
            i.kode_nota,
            i.total_biaya
        FROM bookings b
        LEFT JOIN users u ON u.id = b.user_id
        LEFT JOIN motors m ON m.id = b.motor_id
        LEFT JOIN invoices i ON i.booking_id = b.id
        $whereSql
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
        LIMIT $limit OFFSET $off
    ";
    $stmtData = $pdo->prepare($sqlData);
    $stmtData->execute($bindParams);
    $daftarServis = $stmtData->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $errorDb[] = 'daftar_servis: ' . $ex->getMessage();
}

// ===== 3. SARAN NAMA MEKANIK DARI TABEL admin & RIWAYAT bookings =====
$daftarMekanik = [];
try {
    $fromAdmin = $pdo->query("SELECT nama FROM admin WHERE role = 'mekanik' AND aktif = 1 ORDER BY nama ASC")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($fromAdmin as $nm) {
        $nm = trim((string) $nm);
        if ($nm !== '') {
            $daftarMekanik[$nm] = true;
        }
    }
} catch (PDOException $ex) {
    // Abaikan jika kolom role/aktif belum sesuai
}

try {
    $fromBooking = $pdo->query("SELECT DISTINCT nama_mekanik FROM bookings WHERE nama_mekanik IS NOT NULL AND nama_mekanik <> '' ORDER BY nama_mekanik ASC")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($fromBooking as $nm) {
        $nm = trim((string) $nm);
        if ($nm !== '') {
            $daftarMekanik[$nm] = true;
        }
    }
} catch (PDOException $ex) {
    // Abaikan jika query gagal
}
$listNamaMekanik = array_keys($daftarMekanik);

$adaFilterAktif = ($statusFilter !== 'semua' || $kataCari !== '' || $tanggalFilter !== '' || $kodeFokus !== '');
$baseQueryState = [
    'status'  => $statusFilter,
    'q'       => $kataCari,
    'tanggal' => $tanggalFilter,
    'page'    => $page,
];
?>

<style>
  dialog.servis-modal {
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

  dialog.servis-modal.sm {
    width: min(420px, calc(100% - 32px));
  }

  dialog.servis-modal[open] {
    animation: servisModalIn 240ms var(--ease);
  }

  @keyframes servisModalIn {
    from {
      opacity: 0;
      transform: translateY(10px) scale(0.98);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  dialog.servis-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.55);
  }

  body:has(dialog.servis-modal[open]) {
    overflow: hidden;
  }

  @media print {
    dialog.servis-modal {
      display: none !important;
    }
  }
</style>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data servis gagal dimuat dari database. Periksa kesesuaian nama kolom tabel pada <code>mekanika_db</code>.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<!-- TAB RINGKASAN STATUS (KLIK UNTUK FILTER) -->
<nav aria-label="Filter status booking" class="no-print mb-5 overflow-x-auto border-b border-line">
  <ul class="flex min-w-max items-center gap-5">
    <?php
    $tabs = [
        'semua'              => 'Semua',
        'Menunggu'           => 'Menunggu',
        'Dikerjakan'         => 'Dikerjakan',
        'Menunggu Sparepart' => 'Menunggu Sparepart',
        'Selesai'            => 'Selesai',
        'Dibatalkan'         => 'Dibatalkan',
    ];
    ?>
    <?php foreach ($tabs as $key => $label): ?>
      <?php
      $aktifTab = ($kodeFokus === '' && $statusFilter === $key);
      $urlTab   = servis_url(['status' => $key, 'q' => $kataCari, 'tanggal' => $tanggalFilter]);
      ?>
      <li>
        <a
          href="<?= admin_e($urlTab) ?>"
          <?= $aktifTab ? 'aria-current="page"' : '' ?>
          class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-3 text-[13px] font-semibold transition-colors duration-150 <?= $aktifTab ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
        >
          <span><?= admin_e($label) ?></span>
          <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktifTab ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
            <?= $hitungStatus[$key] ?? 0 ?>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>

<!-- BAR PENCARIAN & FILTER TANGGAL -->
<section class="no-print mb-6">
  <?php if ($kodeFokus !== ''): ?>
    <div class="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-line bg-surface px-4 py-3 text-[13px]">
      <span>
        Menampilkan booking fokus kode: <strong class="num text-ink"><?= admin_e($kodeFokus) ?></strong>
      </span>
      <a href="servis.php" class="text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Tampilkan semua booking</a>
    </div>
  <?php else: ?>
    <form method="get" action="servis.php" class="flex flex-col gap-3 sm:flex-row sm:items-end">
      <?php if ($statusFilter !== 'semua'): ?>
        <input type="hidden" name="status" value="<?= admin_e($statusFilter) ?>">
      <?php endif; ?>

      <div class="min-w-0 flex-1">
        <label for="cari-servis" class="mb-1 block text-[12px] font-medium text-muted">Cari kode, pelanggan, WhatsApp, plat, atau layanan</label>
        <div class="relative">
          <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
            <?= servis_ikon('cari', 'w-4 h-4') ?>
          </span>
          <input
            id="cari-servis"
            name="q"
            type="search"
            value="<?= admin_e($kataCari) ?>"
            placeholder="Misal: BK-2026 atau B 1234 XYZ"
            class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
          >
        </div>
      </div>

      <div class="sm:w-[190px]">
        <label for="filter-tanggal" class="mb-1 block text-[12px] font-medium text-muted">Tanggal booking</label>
        <input
          id="filter-tanggal"
          name="tanggal"
          type="date"
          value="<?= admin_e($tanggalFilter) ?>"
          class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
        >
      </div>

      <div class="flex items-center gap-2">
        <button
          type="submit"
          class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
        >Terapkan</button>
        <a
          href="<?= admin_e(servis_url(['status' => $statusFilter, 'q' => $kataCari, 'tanggal' => date('Y-m-d')])) ?>"
          class="whitespace-nowrap rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
        >Hari ini</a>
        <?php if ($adaFilterAktif): ?>
          <a
            href="servis.php"
            class="whitespace-nowrap px-2 py-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]"
          >Reset</a>
        <?php endif; ?>
      </div>
    </form>
  <?php endif; ?>
</section>

<!-- TABEL ANTREAN & SERVIS -->
<section aria-label="Daftar antrean dan servis">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-muted">
    <span>
      Menampilkan <strong class="num text-ink"><?= count($daftarServis) ?></strong> dari <strong class="num text-ink"><?= $totalCocok ?></strong> booking
      <?php if ($tanggalFilter !== ''): ?>
        pada tanggal <strong class="text-ink"><?= admin_tgl($tanggalFilter) ?></strong>
      <?php endif; ?>
    </span>
    <?php if ($totalHalaman > 1): ?>
      <span class="num">Halaman <?= $page ?> dari <?= $totalHalaman ?></span>
    <?php endif; ?>
  </div>

  <?php if (!$daftarServis): ?>
    <div class="border-y border-line bg-surface px-5 py-10 text-center">
      <p class="text-[13.5px] text-muted">Tidak ada data booking yang sesuai dengan filter saat ini.</p>
      <?php if ($adaFilterAktif): ?>
        <a href="servis.php" class="mt-3 inline-block text-[13px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset filter</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[900px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">Kode</th>
            <th class="px-4 py-3">Pelanggan</th>
            <th class="px-4 py-3">Motor</th>
            <th class="px-4 py-3">Layanan dan keluhan</th>
            <th class="px-4 py-3">Jadwal</th>
            <th class="px-4 py-3">Mekanik</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Biaya / Nota</th>
            <th class="no-print px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarServis as $idx => $row): ?>
            <?php
            $bookingId    = (int) $row['id'];
            $kodeLabel    = !empty($row['kode_booking']) ? (string) $row['kode_booking'] : ('#' . $bookingId);
            $motorLabel   = !empty($row['merk']) ? trim($row['merk'] . ' ' . $row['tipe']) : 'Motor dihapus';
            $statusRow    = (string) ($row['status'] ?? 'Menunggu');
            $jamTampil    = !empty($row['jam']) ? substr((string) $row['jam'], 0, 5) : '';
            $biayaTambah  = (int) ($row['biaya_tambahan'] ?? 0);
            $adaNota      = !empty($row['invoice_id']) && $row['total_biaya'] !== null;
            $isFokus      = ($kodeFokus !== '' && ((string) ($row['kode_booking'] ?? '') === $kodeFokus || (string) $bookingId === $kodeFokus));
            $autoOpen     = ($isFokus && $idx === 0);
            $waUrl        = servis_wa_url($row['whatsapp'] ?? '');
            ?>
            <tr class="transition-colors duration-150 <?= $isFokus ? 'bg-[var(--accent-soft)]/35' : 'hover:bg-canvas/60' ?>">
              <td class="num whitespace-nowrap px-4 py-3.5 font-semibold text-ink <?= $isFokus ? 'border-l-2 border-l-accent' : '' ?>">
                <?= admin_e($kodeLabel) ?>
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

              <td class="max-w-[230px] px-4 py-3.5">
                <span class="block font-medium text-ink"><?= admin_e($row['layanan'] ?? '-') ?></span>
                <?php if (!empty($row['keluhan'])): ?>
                  <span class="block truncate text-[11.5px] text-muted" title="<?= admin_e($row['keluhan']) ?>">Keluhan: <?= admin_e($row['keluhan']) ?></span>
                <?php endif; ?>
                <?php if (!empty($row['catatan_mekanik'])): ?>
                  <span class="block truncate text-[11.5px] text-[var(--accent-text)]" title="<?= admin_e($row['catatan_mekanik']) ?>">Catatan: <?= admin_e($row['catatan_mekanik']) ?></span>
                <?php endif; ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5">
                <span class="block text-ink"><?= admin_tgl($row['tanggal'] ?? null) ?></span>
                <?php if ($jamTampil !== ''): ?>
                  <span class="block text-[11.5px] text-muted"><?= admin_e($jamTampil) ?> WIB</span>
                <?php endif; ?>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5">
                <?php if (!empty($row['nama_mekanik'])): ?>
                  <span class="font-medium text-ink"><?= admin_e($row['nama_mekanik']) ?></span>
                <?php else: ?>
                  <span class="text-[12px] text-muted">Belum ditugaskan</span>
                <?php endif; ?>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5">
                <span class="inline-block rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= admin_status_kelas($statusRow) ?>">
                  <?= admin_e($statusRow) ?>
                </span>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right">
                <?php if ($adaNota): ?>
                  <span class="block font-semibold text-ink"><?= admin_rupiah($row['total_biaya']) ?></span>
                  <span class="block text-[11px] text-muted"><?= admin_e($row['kode_nota'] ?? 'Nota terbit') ?></span>
                <?php elseif ($biayaTambah > 0): ?>
                  <span class="block font-semibold text-ink">+<?= admin_rupiah($biayaTambah) ?></span>
                  <span class="block text-[11px] text-muted">Biaya tambahan</span>
                <?php else: ?>
                  <span class="text-[12px] text-muted">Belum ada nota</span>
                <?php endif; ?>
              </td>

              <td class="no-print whitespace-nowrap px-4 py-3.5 text-right">
                <div class="inline-flex items-center justify-end gap-2">
                  <button
                    type="button"
                    data-kelola-servis
                    <?= $autoOpen ? 'data-auto-open="1"' : '' ?>
                    data-id="<?= $bookingId ?>"
                    data-kode="<?= admin_e($kodeLabel) ?>"
                    data-pelanggan="<?= admin_e($row['nama_pelanggan'] ?? 'Pelanggan dihapus') ?>"
                    data-wa="<?= admin_e($row['whatsapp'] ?? '') ?>"
                    data-wa-url="<?= admin_e($waUrl) ?>"
                    data-motor="<?= admin_e($motorLabel . (!empty($row['plat_nomor']) ? ' (' . $row['plat_nomor'] . ')' : '')) ?>"
                    data-odometer="<?= isset($row['odometer']) && $row['odometer'] !== null ? number_format((int) $row['odometer'], 0, ',', '.') . ' km' : '-' ?>"
                    data-layanan="<?= admin_e($row['layanan'] ?? '-') ?>"
                    data-keluhan="<?= admin_e($row['keluhan'] ?? '') ?>"
                    data-jadwal="<?= admin_e(admin_tgl($row['tanggal'] ?? null) . ($jamTampil !== '' ? ' pukul ' . $jamTampil . ' WIB' : '')) ?>"
                    data-status="<?= admin_e($statusRow) ?>"
                    data-mekanik="<?= admin_e($row['nama_mekanik'] ?? '') ?>"
                    data-catatan="<?= admin_e($row['catatan_mekanik'] ?? '') ?>"
                    data-biaya="<?= $biayaTambah ?>"
                    data-nota-kode="<?= admin_e($row['kode_nota'] ?? '') ?>"
                    data-nota-total="<?= $adaNota ? admin_rupiah($row['total_biaya']) : '' ?>"
                    class="inline-flex items-center gap-1 rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                  >
                    <?= servis_ikon('edit', 'w-3.5 h-3.5') ?>
                    <span>Kelola</span>
                  </button>

                  <?php if ($adaNota): ?>
                    <a
                      href="nota.php?kode=<?= urlencode((string) ($row['kode_nota'] ?? '')) ?>"
                      class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                    >Nota</a>
                  <?php elseif ($statusRow === 'Selesai'): ?>
                    <a
                      href="nota.php?booking_id=<?= $bookingId ?>"
                      class="rounded-md bg-[var(--accent-soft)] px-2.5 py-1.5 text-[12px] font-semibold text-[var(--accent-text)] transition-colors duration-150 hover:bg-orange-200"
                    >Buat nota</a>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- PAGINATION -->
    <?php if ($totalHalaman > 1): ?>
      <nav aria-label="Navigasi halaman booking" class="no-print mt-5 flex items-center justify-between gap-3">
        <?php if ($page > 1): ?>
          <a
            href="<?= admin_e(servis_url(array_merge($baseQueryState, ['page' => $page - 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <?= servis_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <?= servis_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </span>
        <?php endif; ?>

        <span class="num text-[12.5px] text-muted">Halaman <?= $page ?> / <?= $totalHalaman ?></span>

        <?php if ($page < $totalHalaman): ?>
          <a
            href="<?= admin_e(servis_url(array_merge($baseQueryState, ['page' => $page + 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <span>Berikutnya</span>
            <?= servis_ikon('kanan', 'w-4 h-4') ?>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <span>Berikutnya</span>
            <?= servis_ikon('kanan', 'w-4 h-4') ?>
          </span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- DATALIST NAMA MEKANIK -->
<datalist id="daftar-mekanik">
  <?php foreach ($listNamaMekanik as $nm): ?>
    <option value="<?= admin_e($nm) ?>"></option>
  <?php endforeach; ?>
</datalist>

<!-- MODAL: KELOLA ANTREAN & PROGRES SERVIS -->
<dialog id="modal-kelola-servis" class="servis-modal" aria-labelledby="judul-modal-servis">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-servis" class="font-display text-[18px] font-bold text-ink">Kelola booking</h2>
      <p id="srv-kode-label" class="num mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <!-- Ringkasan data booking (read-only) -->
  <dl class="mb-5 grid grid-cols-1 gap-3 border-b border-line pb-4 text-[13px] sm:grid-cols-2">
    <div>
      <dt class="text-[11.5px] text-muted">Pelanggan</dt>
      <dd class="mt-0.5 font-semibold text-ink" id="srv-pelanggan"></dd>
      <dd class="mt-0.5" id="srv-wa-wrap">
        <a id="srv-wa-link" href="#" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]">
          <?= servis_ikon('pesan', 'w-3.5 h-3.5') ?>
          <span id="srv-wa-teks"></span>
        </a>
      </dd>
    </div>
    <div>
      <dt class="text-[11.5px] text-muted">Kendaraan</dt>
      <dd class="mt-0.5 font-semibold text-ink" id="srv-motor"></dd>
      <dd class="num text-[11.5px] text-muted">Odometer: <span id="srv-odometer"></span></dd>
    </div>
    <div>
      <dt class="text-[11.5px] text-muted">Layanan dipesan</dt>
      <dd class="mt-0.5 font-medium text-ink" id="srv-layanan"></dd>
    </div>
    <div>
      <dt class="text-[11.5px] text-muted">Jadwal kedatangan</dt>
      <dd class="num mt-0.5 font-medium text-ink" id="srv-jadwal"></dd>
    </div>
    <div id="srv-keluhan-wrap" class="sm:col-span-2">
      <dt class="text-[11.5px] text-muted">Keluhan pelanggan</dt>
      <dd class="mt-0.5 text-ink" id="srv-keluhan"></dd>
    </div>
    <div id="srv-nota-wrap" class="sm:col-span-2" hidden>
      <dt class="text-[11.5px] text-muted">Nota digital</dt>
      <dd class="num mt-0.5 font-semibold text-ink" id="srv-nota-info"></dd>
    </div>
  </dl>

  <form method="post" action="../../backend/config/servis.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="update_servis">
    <input type="hidden" name="booking_id" id="srv-booking-id" value="">
    <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_tanggal" value="<?= admin_e($tanggalFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Status pengerjaan</span>
        <select
          id="srv-status"
          name="status"
          required
          class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:bg-surface focus:outline-none"
        >
          <?php foreach ($statusOpsi as $st): ?>
            <option value="<?= admin_e($st) ?>"><?= admin_e($st) ?></option>
          <?php endforeach; ?>
        </select>
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Mekanik penanggung jawab</span>
        <input
          id="srv-mekanik"
          name="nama_mekanik"
          type="text"
          list="daftar-mekanik"
          maxlength="100"
          placeholder="Nama mekanik"
          class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:bg-surface focus:outline-none"
        >
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Biaya tambahan (Rp)</span>
      <input
        id="srv-biaya"
        name="biaya_tambahan"
        type="number"
        inputmode="numeric"
        min="0"
        max="99999999"
        step="500"
        value="0"
        class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:bg-surface focus:outline-none"
      >
      <span class="mt-1 block text-[11.5px] text-muted">Isi jika ada temuan sparepart atau pekerjaan tambahan di luar estimasi awal.</span>
    </label>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Catatan mekanik</span>
      <textarea
        id="srv-catatan"
        name="catatan_mekanik"
        rows="3"
        maxlength="1000"
        placeholder="Kondisi motor, hasil pengecekan, atau rekomendasi servis berikutnya"
        class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:bg-surface focus:outline-none"
      ></textarea>
    </label>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button
        type="button"
        id="btn-buka-hapus"
        class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)] disabled:cursor-not-allowed disabled:opacity-45"
      >
        <?= servis_ikon('hapus', 'w-3.5 h-3.5') ?>
        <span>Hapus booking</span>
      </button>

      <div class="flex items-center gap-2">
        <button
          type="button"
          data-tutup-modal
          class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink"
        >Batal</button>
        <button
          type="submit"
          class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]"
        >Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<!-- MODAL: KONFIRMASI HAPUS BOOKING -->
<dialog id="modal-hapus-servis" class="servis-modal sm" aria-labelledby="judul-hapus-servis">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-servis" class="font-display text-[17px] font-bold text-ink">Hapus booking</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">
    Anda yakin ingin menghapus booking <strong class="num text-ink" id="hapus-kode-teks"></strong>? Tindakan ini tidak dapat dibatalkan.
  </p>
  <form method="post" action="../../backend/config/servis.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_servis">
    <input type="hidden" name="booking_id" id="hapus-booking-id" value="">
    <input type="hidden" name="return_status" value="<?= admin_e($statusFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_tanggal" value="<?= admin_e($tanggalFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">

    <button
      type="button"
      data-tutup-modal
      class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink"
    >Batal</button>
    <button
      type="submit"
      class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-red-200"
    >Ya, hapus</button>
  </form>
</dialog>

<script>
  (() => {
    const modalKelola = document.getElementById('modal-kelola-servis');
    const modalHapus  = document.getElementById('modal-hapus-servis');
    const btnBukaHapus = document.getElementById('btn-buka-hapus');

    let bookingAktifId   = '';
    let bookingAktifKode = '';

    document.querySelectorAll('[data-tutup-modal]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = btn.closest('dialog');
        if (dlg) dlg.close();
      });
    });

    document.querySelectorAll('dialog.servis-modal').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target === dlg) {
          const rect = dlg.getBoundingClientRect();
          const luar = ev.clientX < rect.left || ev.clientX > rect.right || ev.clientY < rect.top || ev.clientY > rect.bottom;
          if (luar) dlg.close();
        }
      });
    });

    function bukaKelola(btn) {
      bookingAktifId   = btn.dataset.id || '';
      bookingAktifKode = btn.dataset.kode || '';

      document.getElementById('srv-booking-id').value     = bookingAktifId;
      document.getElementById('srv-kode-label').textContent = bookingAktifKode;
      document.getElementById('srv-pelanggan').textContent  = btn.dataset.pelanggan || '-';
      document.getElementById('srv-motor').textContent      = btn.dataset.motor || '-';
      document.getElementById('srv-odometer').textContent   = btn.dataset.odometer || '-';
      document.getElementById('srv-layanan').textContent    = btn.dataset.layanan || '-';
      document.getElementById('srv-jadwal').textContent     = btn.dataset.jadwal || '-';

      const waWrap = document.getElementById('srv-wa-wrap');
      const waLink = document.getElementById('srv-wa-link');
      const waTeks = document.getElementById('srv-wa-teks');
      if (btn.dataset.waUrl) {
        waWrap.hidden = false;
        waLink.href = btn.dataset.waUrl;
        waTeks.textContent = btn.dataset.wa || 'Hubungi WhatsApp';
      } else {
        waWrap.hidden = true;
      }

      const keluhanWrap = document.getElementById('srv-keluhan-wrap');
      const keluhanEl   = document.getElementById('srv-keluhan');
      if (btn.dataset.keluhan) {
        keluhanWrap.hidden = false;
        keluhanEl.textContent = btn.dataset.keluhan;
      } else {
        keluhanWrap.hidden = true;
      }

      const notaWrap = document.getElementById('srv-nota-wrap');
      const notaInfo = document.getElementById('srv-nota-info');
      const sudahAdaNota = Boolean(btn.dataset.notaTotal);
      if (sudahAdaNota) {
        notaWrap.hidden = false;
        notaInfo.textContent = (btn.dataset.notaKode ? btn.dataset.notaKode + ' — ' : '') + btn.dataset.notaTotal;
      } else {
        notaWrap.hidden = true;
      }

      document.getElementById('srv-status').value  = btn.dataset.status || 'Menunggu';
      document.getElementById('srv-mekanik').value = btn.dataset.mekanik || '';
      document.getElementById('srv-biaya').value   = btn.dataset.biaya || '0';
      document.getElementById('srv-catatan').value = btn.dataset.catatan || '';

      btnBukaHapus.disabled = sudahAdaNota;
      btnBukaHapus.title = sudahAdaNota ? 'Booking sudah memiliki nota digital' : 'Hapus data booking';

      modalKelola.showModal();
    }

    document.querySelectorAll('[data-kelola-servis]').forEach(btn => {
      btn.addEventListener('click', () => bukaKelola(btn));
    });

    if (btnBukaHapus) {
      btnBukaHapus.addEventListener('click', () => {
        if (!bookingAktifId || btnBukaHapus.disabled) return;
        document.getElementById('hapus-booking-id').value = bookingAktifId;
        document.getElementById('hapus-kode-teks').textContent = bookingAktifKode;
        modalKelola.close();
        modalHapus.showModal();
      });
    }

    // Jika dibuka dari dashboard.php?kode=..., buka modal booking tersebut otomatis
    const autoBtn = document.querySelector('[data-auto-open="1"]');
    if (autoBtn) {
      bukaKelola(autoBtn);
    }
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>