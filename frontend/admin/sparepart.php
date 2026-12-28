<?php
// frontend/admin/sparepart.php
$activeMenu   = 'sparepart';
$pageTitle    = 'Sparepart & Stok';
$pageSubtitle = 'Pantau ketersediaan suku cadang, harga jual, lokasi rak, dan riwayat mutasi stok.';
$pageActions  = '<button type="button" id="btn-buka-tambah" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)] disabled:cursor-not-allowed disabled:opacity-50">Tambah sparepart</button>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== HELPER LOKAL HALAMAN SPAREPART =====
function spr_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
{
    $paths = [
        'cari'   => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14ZM20 20l-3.5-3.5',
        'tambah' => 'M12 5v14M5 12h14',
        'edit'   => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
        'hapus'  => 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6',
        'stok'   => 'M12 3v18M5 8l7-5 7 5M5 16l7 5 7-5',
        'kiri'   => 'm15 18-6-6 6-6',
        'kanan'  => 'm9 18 6-6-6-6',
    ];
    return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . ($paths[$nama] ?? '') . '"/></svg>';
}

function spr_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if (
            $v !== ''
            && $v !== null
            && !($k === 'tab' && $v === 'semua')
            && !($k === 'sort' && $v === 'terbaru')
            && !($k === 'page' && (int) $v <= 1)
            && !($k === 'id' && (int) $v <= 0)
        ) {
            $bersih[$k] = $v;
        }
    }
    return 'sparepart.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

function spr_status_badge(string $status, int $stok, int $min): array
{
    if ($status === 'Nonaktif') {
        return ['label' => 'Nonaktif', 'kelas' => 'bg-subtle text-muted'];
    }
    if ($stok <= 0) {
        return ['label' => 'Habis', 'kelas' => 'bg-[var(--danger-bg)] text-[var(--danger-text)]'];
    }
    if ($stok <= $min) {
        return ['label' => 'Menipis', 'kelas' => 'bg-[var(--warn-bg)] text-[var(--warn-text)]'];
    }
    return ['label' => 'Tersedia', 'kelas' => 'bg-[var(--ok-bg)] text-[var(--ok-text)]'];
}

function spr_log_badge(string $tipe): string
{
    switch ($tipe) {
        case 'Masuk':
            return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
        case 'Keluar':
            return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
        default:
            return 'bg-[var(--accent-soft)] text-[var(--accent-text)]';
    }
}

function spr_margin_info(int $beli, int $jual): array
{
    if ($beli <= 0) {
        return ['selisih' => $jual, 'persen' => null];
    }
    $selisih = $jual - $beli;
    $persen  = (int) round(($selisih / $beli) * 100);
    return ['selisih' => $selisih, 'persen' => $persen];
}

// ===== DETEKSI TABEL =====
$tabelSparepartAda = false;
$tabelLogAda       = false;
$tabelInvoiceAda   = false;

try {
    $tabelSparepartAda = (bool) $pdo->query("SHOW TABLES LIKE 'spareparts'")->fetchColumn();
    $tabelLogAda       = (bool) $pdo->query("SHOW TABLES LIKE 'sparepart_logs'")->fetchColumn();
    $tabelInvoiceAda   = (bool) $pdo->query("SHOW TABLES LIKE 'invoice_items'")->fetchColumn();
} catch (PDOException $ex) {
    $tabelSparepartAda = false;
}

// ===== KATEGORI STANDAR + PARAMETER URL =====
$kategoriDefault = [
    'Oli & Cairan',
    'Filter & Busi',
    'Mesin & CVT',
    'Rem & Kaki-Kaki',
    'Kelistrikan',
    'Ban & Velg',
    'Body & Aksesoris',
    'Lainnya',
];
$satuanList = ['Pcs', 'Botol', 'Set', 'Liter', 'Meter', 'Dus', 'Unit'];

$tabAllowed  = ['semua', 'menipis', 'habis', 'nonaktif'];
$tabFilter   = in_array($_GET['tab'] ?? 'semua', $tabAllowed, true) ? (string) ($_GET['tab'] ?? 'semua') : 'semua';
$sortAllowed = ['terbaru', 'nama', 'stok_sedikit', 'harga_tinggi', 'harga_rendah'];
$sortFilter  = in_array($_GET['sort'] ?? 'terbaru', $sortAllowed, true) ? (string) ($_GET['sort'] ?? 'terbaru') : 'terbaru';
$katFilter   = trim((string) ($_GET['kategori'] ?? ''));
$kataCari    = trim((string) ($_GET['q'] ?? ''));
$detailId    = (int) ($_GET['id'] ?? 0);

$page       = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 20;
$errorDb    = [];

$kpi = [
    'sku_aktif'    => 0,
    'sku_nonaktif' => 0,
    'total_unit'   => 0,
    'menipis'      => 0,
    'habis'        => 0,
    'nilai_aset'   => 0,
];

$hitungTab = [
    'semua'    => 0,
    'menipis'  => 0,
    'habis'    => 0,
    'nonaktif' => 0,
];

$kategoriOpsi    = $kategoriDefault;
$detailPart      = null;
$detailLogs      = [];
$detailPemakaian = [];
$daftarPart      = [];
$totalCocok      = 0;
$totalHalaman    = 1;

if ($tabelSparepartAda) {
    // ===== 1. KPI & DAFTAR KATEGORI =====
    try {
        $rowKpi = $pdo->query("
            SELECT
                COUNT(*) AS semua_sku,
                SUM(CASE WHEN status = 'Aktif' THEN 1 ELSE 0 END) AS sku_aktif,
                SUM(CASE WHEN status = 'Nonaktif' THEN 1 ELSE 0 END) AS sku_nonaktif,
                COALESCE(SUM(CASE WHEN status = 'Aktif' THEN stok ELSE 0 END), 0) AS total_unit,
                SUM(CASE WHEN status = 'Aktif' AND stok > 0 AND stok <= stok_minimum THEN 1 ELSE 0 END) AS menipis,
                SUM(CASE WHEN status = 'Aktif' AND stok <= 0 THEN 1 ELSE 0 END) AS habis,
                COALESCE(SUM(CASE WHEN status = 'Aktif' AND stok > 0 THEN stok * harga_beli ELSE 0 END), 0) AS nilai_aset
            FROM spareparts
        ")->fetch(PDO::FETCH_ASSOC);

        $kpi['sku_aktif']    = (int) ($rowKpi['sku_aktif'] ?? 0);
        $kpi['sku_nonaktif'] = (int) ($rowKpi['sku_nonaktif'] ?? 0);
        $kpi['total_unit']   = (int) ($rowKpi['total_unit'] ?? 0);
        $kpi['menipis']      = (int) ($rowKpi['menipis'] ?? 0);
        $kpi['habis']        = (int) ($rowKpi['habis'] ?? 0);
        $kpi['nilai_aset']   = (int) ($rowKpi['nilai_aset'] ?? 0);

        $hitungTab['semua']    = (int) ($rowKpi['semua_sku'] ?? 0);
        $hitungTab['menipis']  = $kpi['menipis'];
        $hitungTab['habis']    = $kpi['habis'];
        $hitungTab['nonaktif'] = $kpi['sku_nonaktif'];

        $katDb = $pdo->query('SELECT DISTINCT kategori FROM spareparts ORDER BY kategori ASC')->fetchAll(PDO::FETCH_COLUMN);
        foreach ($katDb as $kRow) {
            $kRow = trim((string) $kRow);
            if ($kRow !== '' && !in_array($kRow, $kategoriOpsi, true)) {
                $kategoriOpsi[] = $kRow;
            }
        }
    } catch (PDOException $ex) {
        $errorDb[] = 'kpi_sparepart: ' . $ex->getMessage();
    }

    // ===== 2. DETAIL SPAREPART (?id=...) =====
    if ($detailId > 0) {
        try {
            $stmtDet = $pdo->prepare('SELECT * FROM spareparts WHERE id = ? LIMIT 1');
            $stmtDet->execute([$detailId]);
            $detailPart = $stmtDet->fetch(PDO::FETCH_ASSOC) ?: null;

            if ($detailPart && $tabelLogAda) {
                $stmtLog = $pdo->prepare('
                    SELECT id, tipe, jumlah, stok_sebelum, stok_sesudah, harga_satuan, keterangan, created_at
                    FROM sparepart_logs
                    WHERE sparepart_id = ?
                    ORDER BY created_at DESC, id DESC
                    LIMIT 15
                ');
                $stmtLog->execute([$detailId]);
                $detailLogs = $stmtLog->fetchAll(PDO::FETCH_ASSOC);
            }

            if ($detailPart && $tabelInvoiceAda) {
                try {
                    $stmtPakai = $pdo->prepare('
                        SELECT
                            i.kode_nota,
                            i.tanggal_bayar,
                            i.status_bayar,
                            ii.nama_item,
                            ii.harga
                        FROM invoice_items ii
                        INNER JOIN invoices i ON i.id = ii.invoice_id
                        WHERE LOWER(ii.nama_item) = LOWER(?)
                        ORDER BY i.id DESC
                        LIMIT 5
                    ');
                    $stmtPakai->execute([(string) $detailPart['nama_part']]);
                    $detailPemakaian = $stmtPakai->fetchAll(PDO::FETCH_ASSOC);
                } catch (PDOException $ex) {
                    $detailPemakaian = [];
                }
            }
        } catch (PDOException $ex) {
            $errorDb[] = 'detail_sparepart: ' . $ex->getMessage();
        }
    }

    // ===== 3. DAFTAR SPAREPART & PAGINATION =====
    $whereClauses = [];
    $bindParams   = [];

    if ($tabFilter === 'menipis') {
        $whereClauses[] = "status = 'Aktif' AND stok > 0 AND stok <= stok_minimum";
    } elseif ($tabFilter === 'habis') {
        $whereClauses[] = "status = 'Aktif' AND stok <= 0";
    } elseif ($tabFilter === 'nonaktif') {
        $whereClauses[] = "status = 'Nonaktif'";
    }

    if ($katFilter !== '') {
        $whereClauses[] = 'kategori = ?';
        $bindParams[]   = $katFilter;
    }

    if ($kataCari !== '') {
        $like           = '%' . $kataCari . '%';
        $whereClauses[] = '(kode_part LIKE ? OR nama_part LIKE ? OR merk LIKE ? OR lokasi_rak LIKE ?)';
        $bindParams[]   = $like;
        $bindParams[]   = $like;
        $bindParams[]   = $like;
        $bindParams[]   = $like;
    }

    switch ($sortFilter) {
        case 'nama':
            $orderSql = 'nama_part ASC, id DESC';
            break;
        case 'stok_sedikit':
            $orderSql = "CASE WHEN status = 'Aktif' THEN 0 ELSE 1 END ASC, stok ASC, id DESC";
            break;
        case 'harga_tinggi':
            $orderSql = 'harga_jual DESC, id DESC';
            break;
        case 'harga_rendah':
            $orderSql = 'harga_jual ASC, id DESC';
            break;
        default:
            $orderSql = 'created_at DESC, id DESC';
            break;
    }

    $whereSql = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

    try {
        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM spareparts $whereSql");
        $stmtCount->execute($bindParams);
        $totalCocok   = (int) $stmtCount->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));

        if ($page > $totalHalaman) {
            $page = $totalHalaman;
        }

        $limit = (int) $perHalaman;
        $off   = (int) (($page - 1) * $perHalaman);

        $stmtData = $pdo->prepare("
            SELECT *
            FROM spareparts
            $whereSql
            ORDER BY $orderSql
            LIMIT $limit OFFSET $off
        ");
        $stmtData->execute($bindParams);
        $daftarPart = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        $errorDb[] = 'daftar_sparepart: ' . $ex->getMessage();
    }
}

$adaFilterAktif = ($tabFilter !== 'semua' || $katFilter !== '' || $kataCari !== '' || $sortFilter !== 'terbaru');
$baseQueryState = [
    'tab'      => $tabFilter,
    'kategori' => $katFilter,
    'q'        => $kataCari,
    'sort'     => $sortFilter,
    'page'     => $page,
];
$tutupDetailUrl   = spr_url($baseQueryState);
$totalPerluRestok = $kpi['menipis'] + $kpi['habis'];
?>

<style>
  dialog.spr-modal {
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

  dialog.spr-modal.sm {
    width: min(440px, calc(100% - 32px));
  }

  dialog.spr-modal[open] {
    animation: sprModalIn 220ms var(--ease);
  }

  @keyframes sprModalIn {
    from {
      opacity: 0;
      transform: translateY(10px) scale(0.98);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  dialog.spr-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.55);
  }

  body:has(dialog.spr-modal[open]) {
    overflow: hidden;
  }

  @media (prefers-reduced-motion: reduce) {
    dialog.spr-modal[open] {
      animation: none;
    }
  }
</style>

<?php if (!$tabelSparepartAda): ?>
  <div class="mb-6 rounded-lg border border-amber-200 bg-[var(--warn-bg)] px-5 py-4 text-[13.5px] leading-relaxed text-[var(--warn-text)]">
    <p class="font-semibold">Tabel <code>spareparts</code> belum ditemukan di database <code>mekanika_db</code>.</p>
    <p class="mt-1">Jalankan skrip <code>CREATE TABLE spareparts</code> (dan opsional <code>sparepart_logs</code>) di phpMyAdmin terlebih dahulu, lalu muat ulang halaman ini.</p>
  </div>
<?php elseif ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data sparepart gagal dimuat dari database. Periksa struktur tabel <code>spareparts</code> pada <code>mekanika_db</code>.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<?php if ($detailPart): ?>
  <?php
  $detId      = (int) $detailPart['id'];
  $detStok    = (int) $detailPart['stok'];
  $detMin     = (int) $detailPart['stok_minimum'];
  $detBeli    = (int) $detailPart['harga_beli'];
  $detJual    = (int) $detailPart['harga_jual'];
  $detBadge   = spr_status_badge((string) $detailPart['status'], $detStok, $detMin);
  $detMargin  = spr_margin_info($detBeli, $detJual);
  $detAset    = $detStok > 0 ? $detStok * $detBeli : 0;
  $detNextSt  = $detailPart['status'] === 'Aktif' ? 'Nonaktif' : 'Aktif';
  ?>
  <!-- PANEL DETAIL SPAREPART & RIWAYAT STOK -->
  <section aria-labelledby="judul-detail-sparepart" class="mb-8 border-y-2 border-ink bg-surface px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2.5">
          <h2 id="judul-detail-sparepart" class="font-display text-[20px] font-bold leading-tight text-ink">
            <?= admin_e($detailPart['nama_part']) ?>
          </h2>
          <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= $detBadge['kelas'] ?>">
            <?= admin_e($detBadge['label']) ?>
          </span>
        </div>
        <p class="mt-1 text-[12.5px] text-muted">
          SKU <span class="num font-semibold text-ink"><?= admin_e($detailPart['kode_part']) ?></span>
          <span class="mx-1.5 text-line">/</span>
          <span><?= admin_e($detailPart['kategori']) ?></span>
          <?php if (!empty($detailPart['merk'])): ?>
            <span class="mx-1.5 text-line">/</span>
            <span><?= admin_e($detailPart['merk']) ?></span>
          <?php endif; ?>
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          data-stok-part
          data-id="<?= $detId ?>"
          data-kode="<?= admin_e($detailPart['kode_part']) ?>"
          data-nama="<?= admin_e($detailPart['nama_part']) ?>"
          data-satuan="<?= admin_e($detailPart['satuan']) ?>"
          data-stok="<?= $detStok ?>"
          data-harga-beli="<?= $detBeli ?>"
          class="inline-flex items-center gap-1.5 rounded-md bg-ink px-3 py-1.5 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
        >
          <?= spr_ikon('stok', 'w-3.5 h-3.5') ?>
          <span>Sesuaikan stok</span>
        </button>

        <button
          type="button"
          data-edit-part
          data-id="<?= $detId ?>"
          data-kode="<?= admin_e($detailPart['kode_part']) ?>"
          data-nama="<?= admin_e($detailPart['nama_part']) ?>"
          data-kategori="<?= admin_e($detailPart['kategori']) ?>"
          data-merk="<?= admin_e($detailPart['merk'] ?? '') ?>"
          data-satuan="<?= admin_e($detailPart['satuan']) ?>"
          data-harga-beli="<?= $detBeli ?>"
          data-harga-jual="<?= $detJual ?>"
          data-stok-min="<?= $detMin ?>"
          data-lokasi="<?= admin_e($detailPart['lokasi_rak'] ?? '') ?>"
          data-status="<?= admin_e($detailPart['status']) ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
        >
          <?= spr_ikon('edit', 'w-3.5 h-3.5') ?>
          <span>Edit</span>
        </button>

        <form method="post" action="../../backend/config/sparepart.php" class="inline">
          <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
          <input type="hidden" name="aksi" value="toggle_status">
          <input type="hidden" name="sparepart_id" value="<?= $detId ?>">
          <input type="hidden" name="status_baru" value="<?= admin_e($detNextSt) ?>">
          <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
          <input type="hidden" name="return_kategori" value="<?= admin_e($katFilter) ?>">
          <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
          <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
          <input type="hidden" name="return_page" value="<?= $page ?>">
          <input type="hidden" name="return_id" value="<?= $detId ?>">
          <button
            type="submit"
            class="rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
          ><?= $detNextSt === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
        </form>

        <button
          type="button"
          data-hapus-part
          data-id="<?= $detId ?>"
          data-kode="<?= admin_e($detailPart['kode_part']) ?>"
          data-nama="<?= admin_e($detailPart['nama_part']) ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
        >
          <?= spr_ikon('hapus', 'w-3.5 h-3.5') ?>
          <span>Hapus</span>
        </button>

        <a href="<?= admin_e($tutupDetailUrl) ?>" class="px-2 py-1.5 text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</a>
      </div>
    </div>

    <!-- Metadata harga, stok & rak -->
    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 border-b border-line py-4 text-[13px] lg:grid-cols-6">
      <div>
        <dt class="text-[11.5px] text-muted">Stok saat ini</dt>
        <dd class="num mt-0.5 text-[16px] font-bold text-ink">
          <?= number_format($detStok, 0, ',', '.') ?> <span class="text-[12px] font-medium text-muted"><?= admin_e($detailPart['satuan']) ?></span>
        </dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Batas minimum</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= number_format($detMin, 0, ',', '.') ?> <?= admin_e($detailPart['satuan']) ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Harga beli</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= admin_rupiah($detBeli) ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Harga jual</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= admin_rupiah($detJual) ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Margin per unit</dt>
        <dd class="num mt-0.5 font-semibold <?= $detMargin['selisih'] < 0 ? 'text-[var(--danger-text)]' : 'text-ink' ?>">
          <?= admin_rupiah($detMargin['selisih']) ?>
          <?php if ($detMargin['persen'] !== null): ?>
            <span class="block text-[11px] font-medium text-muted"><?= $detMargin['persen'] ?>% dari modal</span>
          <?php endif; ?>
        </dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Lokasi & nilai aset</dt>
        <dd class="mt-0.5 font-semibold text-ink">
          <?= !empty($detailPart['lokasi_rak']) ? admin_e($detailPart['lokasi_rak']) : '-' ?>
          <span class="num block text-[11px] font-medium text-muted"><?= admin_rupiah($detAset) ?></span>
        </dd>
      </div>
    </dl>

    <!-- Riwayat mutasi stok -->
    <div class="py-5">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-display text-[15px] font-bold text-ink">Riwayat mutasi stok</h3>
        <span class="text-[12px] text-muted">15 perubahan terakhir</span>
      </div>

      <?php if (!$tabelLogAda): ?>
        <p class="border-y border-line py-4 text-[13px] text-muted">
          Tabel <code>sparepart_logs</code> belum dibuat, sehingga riwayat mutasi stok belum direkam otomatis.
        </p>
      <?php elseif (!$detailLogs): ?>
        <p class="border-y border-line py-4 text-[13px] text-muted">Belum ada catatan mutasi stok untuk sparepart ini.</p>
      <?php else: ?>
        <div class="overflow-x-auto border-y border-line">
          <table class="w-full min-w-[680px] border-collapse text-left text-[13px]">
            <thead>
              <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
                <th class="py-2.5 pr-4">Waktu</th>
                <th class="py-2.5 pr-4">Jenis</th>
                <th class="py-2.5 pr-4 text-right">Perubahan</th>
                <th class="py-2.5 pr-4 text-right">Stok akhir</th>
                <th class="py-2.5 pr-4 text-right">Harga satuan</th>
                <th class="py-2.5">Keterangan</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailLogs as $log): ?>
                <?php $mut = (int) $log['jumlah']; ?>
                <tr>
                  <td class="num whitespace-nowrap py-2.5 pr-4 text-muted"><?= admin_tgl($log['created_at'] ?? null) ?></td>
                  <td class="whitespace-nowrap py-2.5 pr-4">
                    <span class="inline-block rounded-full px-2.5 py-0.5 text-[11px] font-semibold <?= spr_log_badge((string) $log['tipe']) ?>">
                      <?= admin_e($log['tipe']) ?>
                    </span>
                  </td>
                  <td class="num whitespace-nowrap py-2.5 pr-4 text-right font-semibold <?= $mut < 0 ? 'text-[var(--danger-text)]' : 'text-[var(--ok-text)]' ?>">
                    <?= ($mut > 0 ? '+' : '') . number_format($mut, 0, ',', '.') ?>
                  </td>
                  <td class="num whitespace-nowrap py-2.5 pr-4 text-right text-ink">
                    <span class="text-muted"><?= (int) $log['stok_sebelum'] ?> →</span> <?= (int) $log['stok_sesudah'] ?>
                  </td>
                  <td class="num whitespace-nowrap py-2.5 pr-4 text-right text-muted">
                    <?= $log['harga_satuan'] !== null ? admin_rupiah((int) $log['harga_satuan']) : '-' ?>
                  </td>
                  <td class="py-2.5 text-ink"><?= admin_e($log['keterangan'] ?? '-') ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($detailPemakaian): ?>
      <div class="border-t border-line pt-5">
        <h3 class="mb-3 font-display text-[15px] font-bold text-ink">Tercatat pada nota terakhir</h3>
        <div class="overflow-x-auto border-y border-line">
          <table class="w-full min-w-[520px] border-collapse text-left text-[13px]">
            <thead>
              <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
                <th class="py-2.5 pr-4">Kode nota</th>
                <th class="py-2.5 pr-4">Tanggal</th>
                <th class="py-2.5 pr-4">Status</th>
                <th class="py-2.5 text-right">Harga di nota</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailPemakaian as $pk): ?>
                <tr>
                  <td class="num py-2.5 pr-4">
                    <a href="nota.php?kode=<?= urlencode((string) $pk['kode_nota']) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]">
                      <?= admin_e($pk['kode_nota']) ?>
                    </a>
                  </td>
                  <td class="num py-2.5 pr-4 text-muted"><?= admin_tgl($pk['tanggal_bayar'] ?? null) ?></td>
                  <td class="py-2.5 pr-4 text-ink"><?= admin_e($pk['status_bayar'] ?? '-') ?></td>
                  <td class="num py-2.5 text-right font-medium text-ink"><?= admin_rupiah($pk['harga'] ?? 0) ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($tabelSparepartAda && $detailId > 0): ?>
  <p class="mb-6 rounded-md bg-[var(--warn-bg)] px-4 py-2.5 text-[13px] text-[var(--warn-text)]">
    Data sparepart dengan ID <?= $detailId ?> tidak ditemukan atau telah dihapus.
  </p>
<?php endif; ?>

<!-- KPI SPAREPART (FLAT LEDGER) -->
<section aria-label="Ringkasan stok sparepart" class="mb-8 border-y border-line bg-surface">
  <dl class="grid grid-cols-2 divide-y divide-line md:grid-cols-4 md:divide-x md:divide-y-0">
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">SKU aktif</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['sku_aktif'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?= $kpi['sku_nonaktif'] > 0 ? $kpi['sku_nonaktif'] . ' SKU nonaktif' : 'Semua SKU aktif dijual' ?>
      </p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Total unit stok</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total_unit'], 0, ',', '.') ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Gabungan seluruh satuan aktif</p>
    </div>

    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Perlu restok</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= $totalPerluRestok ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($kpi['habis'] > 0): ?>
          <a href="<?= admin_e(spr_url(['tab' => 'habis'])) ?>" class="font-semibold text-[var(--danger-text)] hover:underline"><?= $kpi['habis'] ?> habis</a>, <?= $kpi['menipis'] ?> menipis
        <?php elseif ($kpi['menipis'] > 0): ?>
          <a href="<?= admin_e(spr_url(['tab' => 'menipis'])) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]">Lihat stok menipis</a>
        <?php else: ?>
          Semua stok di atas batas minimum
        <?php endif; ?>
      </p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Nilai aset stok</dt>
      <dd class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[24px]"><?= admin_rupiah($kpi['nilai_aset']) ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Berdasarkan harga beli SKU aktif</p>
    </div>
  </dl>
</section>

<!-- TAB STATUS STOK -->
<nav aria-label="Filter status stok" class="mb-5 overflow-x-auto border-b border-line">
  <ul class="flex min-w-max items-center gap-5">
    <?php foreach (['semua' => 'Semua', 'menipis' => 'Stok menipis', 'habis' => 'Habis', 'nonaktif' => 'Nonaktif'] as $key => $label): ?>
      <?php
      $aktifTab = ($tabFilter === $key);
      $urlTab   = spr_url(['tab' => $key, 'kategori' => $katFilter, 'q' => $kataCari, 'sort' => $sortFilter]);
      ?>
      <li>
        <a
          href="<?= admin_e($urlTab) ?>"
          <?= $aktifTab ? 'aria-current="page"' : '' ?>
          class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-3 text-[13px] font-semibold transition-colors duration-150 <?= $aktifTab ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
        >
          <span><?= admin_e($label) ?></span>
          <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktifTab ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
            <?= $hitungTab[$key] ?? 0 ?>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>

<!-- BAR PENCARIAN, KATEGORI & PENGURUTAN -->
<section class="mb-6">
  <form method="get" action="sparepart.php" class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-end">
    <?php if ($tabFilter !== 'semua'): ?>
      <input type="hidden" name="tab" value="<?= admin_e($tabFilter) ?>">
    <?php endif; ?>

    <div class="sm:col-span-5">
      <label for="cari-sparepart" class="mb-1 block text-[12px] font-medium text-muted">Cari SKU, nama barang, merk, atau lokasi rak</label>
      <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
          <?= spr_ikon('cari', 'w-4 h-4') ?>
        </span>
        <input
          id="cari-sparepart"
          name="q"
          type="search"
          value="<?= admin_e($kataCari) ?>"
          placeholder="Misal: OL-001, Oli, atau Rak A1"
          class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
        >
      </div>
    </div>

    <div class="sm:col-span-3">
      <label for="filter-kategori" class="mb-1 block text-[12px] font-medium text-muted">Kategori</label>
      <select
        id="filter-kategori"
        name="kategori"
        class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
      >
        <option value="">Semua kategori</option>
        <?php foreach ($kategoriOpsi as $kat): ?>
          <option value="<?= admin_e($kat) ?>" <?= $katFilter === $kat ? 'selected' : '' ?>><?= admin_e($kat) ?></option>
        <?php endforeach; ?>
      </select>
    </div>

    <div class="sm:col-span-2">
      <label for="sort-sparepart" class="mb-1 block text-[12px] font-medium text-muted">Urutkan</label>
      <select
        id="sort-sparepart"
        name="sort"
        class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
      >
        <option value="terbaru" <?= $sortFilter === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
        <option value="nama" <?= $sortFilter === 'nama' ? 'selected' : '' ?>>Nama A–Z</option>
        <option value="stok_sedikit" <?= $sortFilter === 'stok_sedikit' ? 'selected' : '' ?>>Stok paling sedikit</option>
        <option value="harga_tinggi" <?= $sortFilter === 'harga_tinggi' ? 'selected' : '' ?>>Harga tertinggi</option>
        <option value="harga_rendah" <?= $sortFilter === 'harga_rendah' ? 'selected' : '' ?>>Harga terendah</option>
      </select>
    </div>

    <div class="flex items-center gap-2 sm:col-span-2 sm:justify-end">
      <button
        type="submit"
        class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
      >Terapkan</button>
      <?php if ($adaFilterAktif): ?>
        <a href="sparepart.php" class="whitespace-nowrap px-2 py-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- TABEL DAFTAR SPAREPART -->
<section aria-label="Daftar sparepart">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-muted">
    <span>
      Menampilkan <strong class="num text-ink"><?= count($daftarPart) ?></strong> dari <strong class="num text-ink"><?= $totalCocok ?></strong> sparepart
    </span>
    <?php if ($totalHalaman > 1): ?>
      <span class="num">Halaman <?= $page ?> dari <?= $totalHalaman ?></span>
    <?php endif; ?>
  </div>

  <?php if (!$daftarPart): ?>
    <div class="border-y border-line bg-surface px-5 py-10 text-center">
      <p class="text-[13.5px] text-muted">
        <?php if (!$tabelSparepartAda): ?>
          Menunggu tabel <code>spareparts</code> dibuat pada database.
        <?php elseif ($adaFilterAktif): ?>
          Tidak ada sparepart yang sesuai dengan filter pencarian.
        <?php else: ?>
          Belum ada data sparepart yang ditambahkan.
        <?php endif; ?>
      </p>
      <?php if ($tabelSparepartAda && !$adaFilterAktif): ?>
        <button type="button" data-trigger-tambah class="mt-3 inline-flex items-center gap-1.5 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--accent-hover)]">
          <?= spr_ikon('tambah', 'w-4 h-4') ?>
          <span>Tambah sparepart pertama</span>
        </button>
      <?php elseif ($adaFilterAktif): ?>
        <a href="sparepart.php" class="mt-3 inline-block text-[13px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset filter</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[960px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">SKU & Nama</th>
            <th class="px-4 py-3">Kategori</th>
            <th class="px-4 py-3">Rak</th>
            <th class="px-4 py-3 text-right">Harga beli</th>
            <th class="px-4 py-3 text-right">Harga jual</th>
            <th class="px-4 py-3 text-right">Stok</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarPart as $row): ?>
            <?php
            $pid        = (int) $row['id'];
            $pStok      = (int) $row['stok'];
            $pMin       = (int) $row['stok_minimum'];
            $pBeli      = (int) $row['harga_beli'];
            $pJual      = (int) $row['harga_jual'];
            $badge      = spr_status_badge((string) $row['status'], $pStok, $pMin);
            $margin     = spr_margin_info($pBeli, $pJual);
            $isAktifRow = ($detailPart && (int) $detailPart['id'] === $pid);
            $urlDetail  = spr_url(array_merge($baseQueryState, ['id' => $pid]));
            ?>
            <tr class="transition-colors duration-150 <?= $isAktifRow ? 'bg-[var(--accent-soft)]/35' : 'hover:bg-canvas/60' ?>">
              <td class="px-4 py-3.5 <?= $isAktifRow ? 'border-l-2 border-l-accent' : '' ?>">
                <a href="<?= admin_e($urlDetail) ?>" class="block font-semibold text-ink hover:text-accent">
                  <?= admin_e($row['nama_part']) ?>
                </a>
                <span class="num block text-[11.5px] text-muted">
                  <?= admin_e($row['kode_part']) ?><?= !empty($row['merk']) ? ' · ' . admin_e($row['merk']) : '' ?>
                </span>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5 text-ink">
                <?= admin_e($row['kategori']) ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-muted">
                <?= !empty($row['lokasi_rak']) ? admin_e($row['lokasi_rak']) : '-' ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right text-muted">
                <?= admin_rupiah($pBeli) ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right">
                <span class="block font-semibold text-ink"><?= admin_rupiah($pJual) ?></span>
                <?php if ($margin['persen'] !== null): ?>
                  <span class="block text-[11px] <?= $margin['persen'] < 0 ? 'text-[var(--danger-text)]' : 'text-muted' ?>">
                    Margin <?= $margin['persen'] ?>%
                  </span>
                <?php endif; ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right">
                <span class="block font-bold text-ink"><?= number_format($pStok, 0, ',', '.') ?> <span class="font-normal text-muted"><?= admin_e($row['satuan']) ?></span></span>
                <span class="block text-[11px] text-muted">Min <?= $pMin ?></span>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5">
                <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= $badge['kelas'] ?>">
                  <?= admin_e($badge['label']) ?>
                </span>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5 text-right">
                <div class="inline-flex items-center justify-end gap-2">
                  <button
                    type="button"
                    data-stok-part
                    data-id="<?= $pid ?>"
                    data-kode="<?= admin_e($row['kode_part']) ?>"
                    data-nama="<?= admin_e($row['nama_part']) ?>"
                    data-satuan="<?= admin_e($row['satuan']) ?>"
                    data-stok="<?= $pStok ?>"
                    data-harga-beli="<?= $pBeli ?>"
                    class="rounded-md bg-ink px-2.5 py-1.5 text-[12px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
                  >Stok</button>
                  <a
                    href="<?= admin_e($urlDetail) ?>"
                    class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                  >Detail</a>
                  <button
                    type="button"
                    data-edit-part
                    data-id="<?= $pid ?>"
                    data-kode="<?= admin_e($row['kode_part']) ?>"
                    data-nama="<?= admin_e($row['nama_part']) ?>"
                    data-kategori="<?= admin_e($row['kategori']) ?>"
                    data-merk="<?= admin_e($row['merk'] ?? '') ?>"
                    data-satuan="<?= admin_e($row['satuan']) ?>"
                    data-harga-beli="<?= $pBeli ?>"
                    data-harga-jual="<?= $pJual ?>"
                    data-stok-min="<?= $pMin ?>"
                    data-lokasi="<?= admin_e($row['lokasi_rak'] ?? '') ?>"
                    data-status="<?= admin_e($row['status']) ?>"
                    class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                  >Edit</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalHalaman > 1): ?>
      <nav aria-label="Navigasi halaman sparepart" class="mt-5 flex items-center justify-between gap-3">
        <?php if ($page > 1): ?>
          <a
            href="<?= admin_e(spr_url(array_merge($baseQueryState, ['page' => $page - 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <?= spr_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <?= spr_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </span>
        <?php endif; ?>

        <span class="num text-[12.5px] text-muted">Halaman <?= $page ?> / <?= $totalHalaman ?></span>

        <?php if ($page < $totalHalaman): ?>
          <a
            href="<?= admin_e(spr_url(array_merge($baseQueryState, ['page' => $page + 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <span>Berikutnya</span>
            <?= spr_ikon('kanan', 'w-4 h-4') ?>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <span>Berikutnya</span>
            <?= spr_ikon('kanan', 'w-4 h-4') ?>
          </span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- DATALIST KATEGORI -->
<datalist id="daftar-kategori-spr">
  <?php foreach ($kategoriOpsi as $kat): ?>
    <option value="<?= admin_e($kat) ?>"></option>
  <?php endforeach; ?>
</datalist>

<!-- MODAL: TAMBAH SPAREPART -->
<dialog id="modal-tambah-sparepart" class="spr-modal" aria-labelledby="judul-modal-tambah">
  <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
    <h2 id="judul-modal-tambah" class="font-display text-[18px] font-bold text-ink">Tambah sparepart baru</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/sparepart.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="tambah_sparepart">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_kategori" value="<?= admin_e($katFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kode part (SKU)</span>
        <input name="kode_part" type="text" maxlength="30" required placeholder="OL-003" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kategori</span>
        <input name="kategori" list="daftar-kategori-spr" type="text" maxlength="40" required placeholder="Oli & Cairan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Nama sparepart</span>
      <input name="nama_part" type="text" maxlength="120" required placeholder="Misal: Oli Mesin Shell Advance AX7 0.8L" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <label class="block sm:col-span-2">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Merk (opsional)</span>
        <input name="merk" type="text" maxlength="50" placeholder="AHM / Yamalube / Shell" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Satuan</span>
        <select name="satuan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          <?php foreach ($satuanList as $sat): ?>
            <option value="<?= admin_e($sat) ?>"><?= admin_e($sat) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Harga beli (Rp)</span>
        <input name="harga_beli" type="number" min="0" max="99999999" value="0" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Harga jual (Rp)</span>
        <input name="harga_jual" type="number" min="0" max="99999999" value="0" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Stok awal</span>
        <input name="stok" type="number" min="0" max="999999" value="0" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Stok minimum</span>
        <input name="stok_minimum" type="number" min="0" max="99999" value="5" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Lokasi rak (opsional)</span>
        <input name="lokasi_rak" type="text" maxlength="30" placeholder="Rak A1" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Status</span>
      <select name="status" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        <option value="Aktif">Aktif</option>
        <option value="Nonaktif">Nonaktif</option>
      </select>
    </label>

    <div class="flex justify-end gap-2 border-t border-line pt-4">
      <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
      <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan sparepart</button>
    </div>
  </form>
</dialog>

<!-- MODAL: EDIT SPAREPART -->
<dialog id="modal-edit-sparepart" class="spr-modal" aria-labelledby="judul-modal-edit">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-edit" class="font-display text-[18px] font-bold text-ink">Edit data sparepart</h2>
      <p id="edit-sku-label" class="num mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/sparepart.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="edit_sparepart">
    <input type="hidden" name="sparepart_id" id="edit-sparepart-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_kategori" value="<?= admin_e($katFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kode part (SKU)</span>
        <input id="edit-kode" name="kode_part" type="text" maxlength="30" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kategori</span>
        <input id="edit-kategori" name="kategori" list="daftar-kategori-spr" type="text" maxlength="40" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Nama sparepart</span>
      <input id="edit-nama" name="nama_part" type="text" maxlength="120" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <label class="block sm:col-span-2">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Merk (opsional)</span>
        <input id="edit-merk" name="merk" type="text" maxlength="50" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Satuan</span>
        <select id="edit-satuan" name="satuan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          <?php foreach ($satuanList as $sat): ?>
            <option value="<?= admin_e($sat) ?>"><?= admin_e($sat) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Harga beli (Rp)</span>
        <input id="edit-harga-beli" name="harga_beli" type="number" min="0" max="99999999" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Harga jual (Rp)</span>
        <input id="edit-harga-jual" name="harga_jual" type="number" min="0" max="99999999" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Stok minimum</span>
        <input id="edit-stok-min" name="stok_minimum" type="number" min="0" max="99999" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Lokasi rak (opsional)</span>
        <input id="edit-lokasi" name="lokasi_rak" type="text" maxlength="30" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Status</span>
        <select id="edit-status" name="status" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          <option value="Aktif">Aktif</option>
          <option value="Nonaktif">Nonaktif</option>
        </select>
      </label>
    </div>

    <p class="text-[12px] text-muted">Untuk menambah atau mengurangi jumlah stok, gunakan tombol <strong>Stok</strong> agar tercatat di riwayat mutasi.</p>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button
        type="button"
        id="btn-edit-ke-hapus"
        class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
      >
        <?= spr_ikon('hapus', 'w-3.5 h-3.5') ?>
        <span>Hapus SKU</span>
      </button>

      <div class="flex items-center gap-2">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<!-- MODAL: SESUAIKAN STOK (MASUK / KELUAR / OPNAME) -->
<dialog id="modal-stok-sparepart" class="spr-modal sm" aria-labelledby="judul-modal-stok">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-stok" class="font-display text-[18px] font-bold text-ink">Sesuaikan stok</h2>
      <p id="stk-judul-part" class="mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/sparepart.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="sesuaikan_stok">
    <input type="hidden" name="sparepart_id" id="stk-sparepart-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_kategori" value="<?= admin_e($katFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <div class="border-y border-line py-3 text-[13px]">
      <div class="flex items-center justify-between">
        <span class="text-muted">Stok sistem saat ini</span>
        <strong id="stk-saat-ini-teks" class="num text-ink">0 Pcs</strong>
      </div>
      <div class="mt-1 flex items-center justify-between">
        <span class="text-muted">Perkiraan stok akhir</span>
        <strong id="stk-preview" class="num text-accent">-</strong>
      </div>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Jenis mutasi</span>
      <select id="stk-tipe" name="tipe" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        <option value="Masuk">Stok masuk (restok)</option>
        <option value="Keluar">Stok keluar (pemakaian / rusak)</option>
        <option value="Opname">Stok opname (atur hitung fisik)</option>
      </select>
    </label>

    <label class="block">
      <span id="stk-jumlah-label" class="mb-1 block text-[12px] font-semibold text-muted">Jumlah masuk</span>
      <input id="stk-jumlah" name="jumlah" type="number" min="1" max="999999" required placeholder="Masukkan angka" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div id="stk-wrap-harga" class="space-y-2.5">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Harga beli satuan (opsional)</span>
        <input id="stk-harga-satuan" name="harga_satuan" type="number" min="0" max="99999999" placeholder="Catat harga beli faktur" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
      <label class="flex items-center gap-2 text-[12.5px] text-ink">
        <input id="stk-update-harga" name="update_harga_beli" type="checkbox" value="1" class="h-4 w-4 accent-[var(--accent)]">
        <span>Perbarui harga beli master sesuai nilai di atas</span>
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Keterangan (opsional)</span>
      <input id="stk-keterangan" name="keterangan" type="text" maxlength="255" placeholder="Misal: Pembelian supplier / selisih cek rak" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div class="flex justify-end gap-2 border-t border-line pt-4">
      <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
      <button type="submit" id="stk-submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan mutasi</button>
    </div>
  </form>
</dialog>

<!-- MODAL: KONFIRMASI HAPUS SPAREPART -->
<dialog id="modal-hapus-sparepart" class="spr-modal sm" aria-labelledby="judul-hapus-sparepart">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-sparepart" class="font-display text-[17px] font-bold text-ink">Hapus sparepart</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">
    Hapus <strong class="text-ink" id="hps-nama-teks"></strong> (<span class="num font-semibold text-ink" id="hps-sku-teks"></span>) beserta riwayat mutasi stoknya? Untuk mempertahankan riwayat, Anda dapat mengubah statusnya menjadi <strong>Nonaktif</strong>.
  </p>
  <form method="post" action="../../backend/config/sparepart.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_sparepart">
    <input type="hidden" name="sparepart_id" id="hps-sparepart-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_kategori" value="<?= admin_e($katFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
    <button type="submit" class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-red-200">Ya, hapus</button>
  </form>
</dialog>

<script>
  (() => {
    const tabelAda   = <?= $tabelSparepartAda ? 'true' : 'false' ?>;
    const modalTmb   = document.getElementById('modal-tambah-sparepart');
    const modalEdit  = document.getElementById('modal-edit-sparepart');
    const modalStok  = document.getElementById('modal-stok-sparepart');
    const modalHapus = document.getElementById('modal-hapus-sparepart');

    const btnHeaderTambah = document.getElementById('btn-buka-tambah');
    if (!tabelAda && btnHeaderTambah) {
      btnHeaderTambah.disabled = true;
    }

    function tutupSemuaDialog() {
      document.querySelectorAll('dialog.spr-modal[open]').forEach(d => d.close());
    }

    document.querySelectorAll('[data-tutup-modal]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = btn.closest('dialog');
        if (dlg) dlg.close();
      });
    });

    document.querySelectorAll('dialog.spr-modal').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target === dlg) {
          const rect = dlg.getBoundingClientRect();
          const luar = ev.clientX < rect.left || ev.clientX > rect.right || ev.clientY < rect.top || ev.clientY > rect.bottom;
          if (luar) dlg.close();
        }
      });
    });

    // Buka Modal Tambah
    const bukaTambah = () => {
      if (tabelAda && modalTmb) modalTmb.showModal();
    };
    if (btnHeaderTambah) btnHeaderTambah.addEventListener('click', bukaTambah);
    document.querySelectorAll('[data-trigger-tambah]').forEach(btn => btn.addEventListener('click', bukaTambah));

    // Modal Edit
    let editId   = '';
    let editKode = '';
    let editNama = '';

    document.querySelectorAll('[data-edit-part]').forEach(btn => {
      btn.addEventListener('click', () => {
        editId   = btn.dataset.id || '';
        editKode = btn.dataset.kode || '';
        editNama = btn.dataset.nama || '';

        document.getElementById('edit-sparepart-id').value  = editId;
        document.getElementById('edit-sku-label').textContent = editKode;
        document.getElementById('edit-kode').value          = editKode;
        document.getElementById('edit-nama').value          = editNama;
        document.getElementById('edit-kategori').value      = btn.dataset.kategori || '';
        document.getElementById('edit-merk').value          = btn.dataset.merk || '';
        document.getElementById('edit-satuan').value        = btn.dataset.satuan || 'Pcs';
        document.getElementById('edit-harga-beli').value    = btn.dataset.hargaBeli || '0';
        document.getElementById('edit-harga-jual').value    = btn.dataset.hargaJual || '0';
        document.getElementById('edit-stok-min').value      = btn.dataset.stokMin || '5';
        document.getElementById('edit-lokasi').value        = btn.dataset.lokasi || '';
        document.getElementById('edit-status').value        = btn.dataset.status || 'Aktif';

        modalEdit.showModal();
      });
    });

    // Modal Hapus
    function bukaHapus(id, kode, nama) {
      document.getElementById('hps-sparepart-id').value  = id;
      document.getElementById('hps-sku-teks').textContent = kode;
      document.getElementById('hps-nama-teks').textContent = nama;
      tutupSemuaDialog();
      modalHapus.showModal();
    }

    document.querySelectorAll('[data-hapus-part]').forEach(btn => {
      btn.addEventListener('click', () => {
        bukaHapus(btn.dataset.id || '', btn.dataset.kode || '', btn.dataset.nama || '');
      });
    });

    const btnEditKeHapus = document.getElementById('btn-edit-ke-hapus');
    if (btnEditKeHapus) {
      btnEditKeHapus.addEventListener('click', () => {
        if (!editId) return;
        bukaHapus(editId, editKode, editNama);
      });
    }

    // Modal Sesuaikan Stok
    const stkTipe        = document.getElementById('stk-tipe');
    const stkJumlah      = document.getElementById('stk-jumlah');
    const stkJumlahLabel = document.getElementById('stk-jumlah-label');
    const stkWrapHarga   = document.getElementById('stk-wrap-harga');
    const stkHargaSatuan = document.getElementById('stk-harga-satuan');
    const stkUpdateHarga = document.getElementById('stk-update-harga');
    const stkPreview     = document.getElementById('stk-preview');
    const stkSubmit      = document.getElementById('stk-submit');

    let stokSekarang = 0;
    let satuanAktif  = 'Pcs';

    function updatePreviewStok() {
      if (!stkTipe || !stkJumlah || !stkPreview) return;
      const mode = stkTipe.value;

      if (mode === 'Masuk') {
        stkJumlahLabel.textContent = 'Jumlah masuk';
        stkJumlah.min = '1';
        stkWrapHarga.hidden = false;
      } else if (mode === 'Keluar') {
        stkJumlahLabel.textContent = 'Jumlah keluar';
        stkJumlah.min = '1';
        stkWrapHarga.hidden = true;
      } else {
        stkJumlahLabel.textContent = 'Stok fisik aktual';
        stkJumlah.min = '0';
        stkWrapHarga.hidden = true;
      }

      const raw = stkJumlah.value.trim();
      if (raw === '' || Number.isNaN(Number(raw))) {
        stkPreview.textContent = '-';
        stkPreview.className   = 'num text-muted';
        stkSubmit.disabled     = false;
        return;
      }

      const val = parseInt(raw, 10);
      let akhir = stokSekarang;

      if (mode === 'Masuk') {
        akhir = stokSekarang + val;
      } else if (mode === 'Keluar') {
        akhir = stokSekarang - val;
      } else {
        akhir = val;
      }

      if (akhir < 0) {
        stkPreview.textContent = `Tidak cukup (sisa ${stokSekarang} ${satuanAktif})`;
        stkPreview.className   = 'num text-[var(--danger-text)]';
        stkSubmit.disabled     = true;
      } else if (mode === 'Opname' && akhir === stokSekarang) {
        stkPreview.textContent = `Tidak berubah (${akhir} ${satuanAktif})`;
        stkPreview.className   = 'num text-muted';
        stkSubmit.disabled     = true;
      } else {
        stkPreview.textContent = `${stokSekarang} → ${akhir} ${satuanAktif}`;
        stkPreview.className   = 'num text-accent';
        stkSubmit.disabled     = false;
      }
    }

    document.querySelectorAll('[data-stok-part]').forEach(btn => {
      btn.addEventListener('click', () => {
        stokSekarang = parseInt(btn.dataset.stok || '0', 10) || 0;
        satuanAktif  = btn.dataset.satuan || 'Pcs';

        document.getElementById('stk-sparepart-id').value      = btn.dataset.id || '';
        document.getElementById('stk-judul-part').textContent  = `${btn.dataset.kode || ''} — ${btn.dataset.nama || ''}`;
        document.getElementById('stk-saat-ini-teks').textContent = `${stokSekarang} ${satuanAktif}`;
        document.getElementById('stk-keterangan').value        = '';

        stkTipe.value        = 'Masuk';
        stkJumlah.value      = '';
        stkHargaSatuan.value = btn.dataset.hargaBeli && btn.dataset.hargaBeli !== '0' ? btn.dataset.hargaBeli : '';
        stkUpdateHarga.checked = false;

        updatePreviewStok();
        modalStok.showModal();
      });
    });

    if (stkTipe) stkTipe.addEventListener('change', updatePreviewStok);
    if (stkJumlah) stkJumlah.addEventListener('input', updatePreviewStok);
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>