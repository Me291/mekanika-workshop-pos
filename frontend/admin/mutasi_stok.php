<?php
// frontend/admin/mutasi_stok.php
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
        'pesan' => 'Halaman Mutasi Stok hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function ms_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ms_cari_tabel(PDO $pdo, array $kandidat): ?string
{
    foreach ($kandidat as $t) {
        try {
            $cek = $pdo->prepare(
                'SELECT TABLE_NAME FROM information_schema.tables
                 WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1'
            );
            $cek->execute([$t]);
            $nama = $cek->fetchColumn();
            if ($nama) {
                return (string) $nama;
            }
        } catch (PDOException) {
            // lanjut ke kandidat berikutnya
        }
    }
    return null;
}

function ms_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function ms_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ms_tgl(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($tgl, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return ms_e($tgl);
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function ms_tgl_jam(?string $ts): string
{
    if (empty($ts)) {
        return '-';
    }
    $t = strtotime($ts);
    if (!$t) {
        return '-';
    }
    return ms_tgl(date('Y-m-d', $t)) . ', ' . date('H:i', $t);
}

function ms_jenis_kat(string $jenis): string
{
    $j = strtolower(trim($jenis));
    if (str_contains($j, 'masuk') || str_contains($j, 'retur') || str_contains($j, 'in') || str_contains($j, 'beli')) {
        return 'masuk';
    }
    if (str_contains($j, 'keluar') || str_contains($j, 'out') || str_contains($j, 'pakai') || str_contains($j, 'jual')) {
        return 'keluar';
    }
    return 'opname';
}

function ms_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_mutasi_stok'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ms_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'mutasi_stok.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$hariIni     = date('Y-m-d');
$tabelLog    = ms_cari_tabel($pdo, ['sparepart_logs', 'mutasi_stok', 'stok_logs', 'stock_mutations']);
$tabelPart   = ms_cari_tabel($pdo, ['spareparts', 'sparepart', 'parts', 'barang']);
$logCols     = $tabelLog !== null ? ms_kolom_tabel($pdo, $tabelLog) : [];
$partCols    = $tabelPart !== null ? ms_kolom_tabel($pdo, $tabelPart) : [];
$errorDb     = ($tabelLog === null || empty($logCols));
$errorDetail = '';

$lgS = [
    'part_id'    => ms_pilih_kolom($logCols, ['sparepart_id', 'part_id', 'barang_id', 'item_id']),
    'jenis'      => ms_pilih_kolom($logCols, ['jenis', 'tipe', 'jenis_mutasi', 'type']),
    'jumlah'     => ms_pilih_kolom($logCols, ['jumlah', 'qty', 'perubahan', 'delta']),
    'stok_awal'  => ms_pilih_kolom($logCols, ['stok_sebelum', 'stok_awal', 'before_qty']),
    'stok_akhir' => ms_pilih_kolom($logCols, ['stok_sesudah', 'stok_akhir', 'after_qty']),
    'referensi'  => ms_pilih_kolom($logCols, ['referensi', 'kode_referensi', 'no_ref', 'sumber']),
    'catatan'    => ms_pilih_kolom($logCols, ['catatan', 'keterangan', 'alasan', 'notes']),
    'admin_id'   => ms_pilih_kolom($logCols, ['admin_id', 'created_by', 'user_id']),
    'created_at' => ms_pilih_kolom($logCols, ['created_at', 'tanggal', 'tgl_mutasi']),
];

$ptS = [
    'kode' => ms_pilih_kolom($partCols, ['kode_sparepart', 'kode_part', 'sku', 'kode']),
    'nama' => ms_pilih_kolom($partCols, ['nama_sparepart', 'nama_part', 'nama', 'nama_barang']),
    'stok' => ms_pilih_kolom($partCols, ['stok', 'jumlah_stok', 'qty', 'stock']),
];

// ===== HANDLE POST (CATAT MUTASI MANUAL) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        ms_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: mutasi_stok.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    if ($aksi === 'catat_mutasi') {
        $partId    = (int) ($_POST['sparepart_id'] ?? 0);
        $jenisMode = (string) ($_POST['jenis_mode'] ?? 'masuk');
        $qtyInput  = max(1, (int) ($_POST['jumlah'] ?? 0));
        $referensi = trim((string) ($_POST['referensi'] ?? ''));
        $catatan   = trim((string) ($_POST['catatan'] ?? ''));

        if ($tabelPart === null || $lgS['part_id'] === null || $ptS['stok'] === null) {
            ms_flash_set('error', 'Relasi tabel sparepart belum tersedia untuk pencatatan mutasi.');
            header('Location: mutasi_stok.php');
            exit;
        }
        if ($partId <= 0) {
            ms_flash_set('error', 'Pilih sparepart terlebih dahulu.');
            header('Location: mutasi_stok.php');
            exit;
        }

        $logQ  = '`' . str_replace('`', '``', $tabelLog) . '`';
        $partQ = '`' . str_replace('`', '``', $tabelPart) . '`';

        try {
            $pdo->beginTransaction();

            $stmtPt = $pdo->prepare("SELECT * FROM $partQ WHERE id = ? FOR UPDATE");
            $stmtPt->execute([$partId]);
            $partRow = $stmtPt->fetch(PDO::FETCH_ASSOC);
            if (!$partRow) {
                throw new RuntimeException('Data sparepart tidak ditemukan.');
            }

            $stokAwal = (int) ($partRow[$ptS['stok']] ?? 0);
            if ($jenisMode === 'keluar') {
                if ($qtyInput > $stokAwal) {
                    throw new RuntimeException("Stok tidak cukup (tersedia {$stokAwal}, diminta {$qtyInput}).");
                }
                $stokAkhir = $stokAwal - $qtyInput;
                $deltaQty  = -$qtyInput;
                $labelJns  = 'Keluar';
            } elseif ($jenisMode === 'opname') {
                $stokAkhir = max(0, (int) ($_POST['stok_fisik'] ?? $stokAwal));
                $deltaQty  = $stokAkhir - $stokAwal;
                $labelJns  = 'Opname';
            } else {
                $stokAkhir = $stokAwal + $qtyInput;
                $deltaQty  = $qtyInput;
                $labelJns  = 'Masuk';
            }

            $pdo->prepare("UPDATE $partQ SET `{$ptS['stok']}` = ? WHERE id = ?")
                ->execute([$stokAkhir, $partId]);

            $kol = [];
            $ph  = [];
            $val = [];

            $kol[] = "`{$lgS['part_id']}`"; $ph[] = '?'; $val[] = $partId;
            if ($lgS['jenis'] !== null)      { $kol[] = "`{$lgS['jenis']}`";      $ph[] = '?'; $val[] = $labelJns; }
            if ($lgS['jumlah'] !== null)     { $kol[] = "`{$lgS['jumlah']}`";     $ph[] = '?'; $val[] = $deltaQty; }
            if ($lgS['stok_awal'] !== null)  { $kol[] = "`{$lgS['stok_awal']}`";  $ph[] = '?'; $val[] = $stokAwal; }
            if ($lgS['stok_akhir'] !== null) { $kol[] = "`{$lgS['stok_akhir']}`"; $ph[] = '?'; $val[] = $stokAkhir; }
            if ($lgS['referensi'] !== null)  {
                $kol[] = "`{$lgS['referensi']}`";
                $ph[]  = '?';
                $val[] = $referensi !== '' ? $referensi : 'MANUAL-' . date('ymdHis');
            }
            if ($lgS['catatan'] !== null)    { $kol[] = "`{$lgS['catatan']}`";    $ph[] = '?'; $val[] = $catatan; }
            if ($lgS['admin_id'] !== null)   { $kol[] = "`{$lgS['admin_id']}`";   $ph[] = '?'; $val[] = (int) $_SESSION['admin_id']; }

            $pdo->prepare("INSERT INTO $logQ (" . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')')
                ->execute($val);

            $pdo->commit();
            ms_flash_set('ok', "Mutasi {$labelJns} berhasil dicatat. Stok {$stokAwal} → {$stokAkhir}.");
        } catch (Throwable $ex) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            ms_flash_set('error', 'Gagal mencatat mutasi: ' . $ex->getMessage());
        }
    }

    header('Location: mutasi_stok.php');
    exit;
}

// ===== DAFTAR SPAREPART UNTUK MODAL & FILTER =====
$daftarPart = [];
if ($tabelPart !== null && $ptS['nama'] !== null) {
    try {
        $partQ = '`' . str_replace('`', '``', $tabelPart) . '`';
        $orderP = $ptS['nama'];
        $rowsP = $pdo->query("SELECT * FROM $partQ ORDER BY `$orderP` ASC")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rowsP as $p) {
            $daftarPart[] = [
                'id'   => (int) $p['id'],
                'kode' => $ptS['kode'] !== null ? (string) ($p[$ptS['kode']] ?? '') : '',
                'nama' => (string) ($p[$ptS['nama']] ?? ('Part #' . $p['id'])),
                'stok' => $ptS['stok'] !== null ? (int) ($p[$ptS['stok']] ?? 0) : 0,
            ];
        }
    } catch (PDOException) {
        $daftarPart = [];
    }
}

// ===== FILTER & KPI =====
$kataCari   = trim((string) ($_GET['q'] ?? ''));
$jenisFilt  = trim((string) ($_GET['jenis'] ?? ''));
$partFilt   = (int) ($_GET['sparepart_id'] ?? 0);
$tglFilt    = trim((string) ($_GET['tanggal'] ?? ''));
if ($tglFilt !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglFilt)) {
    $tglFilt = '';
}
$perHalaman   = 20;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi = [
    'total_log'  => 0,
    'masuk_hari' => 0,
    'keluar_hr'  => 0,
    'opname_jml' => 0,
];
$daftarMutasi = [];

if (!$errorDb) {
    try {
        $logQ = '`' . str_replace('`', '``', $tabelLog) . '`';
        $sqlRingkas = 'SELECT '
            . ($lgS['jenis'] !== null ? "`{$lgS['jenis']}` AS jns" : "'Masuk' AS jns") . ', '
            . ($lgS['jumlah'] !== null ? "`{$lgS['jumlah']}` AS qty" : '0 AS qty') . ', '
            . ($lgS['created_at'] !== null ? "`{$lgS['created_at']}` AS tgl" : "'' AS tgl")
            . " FROM $logQ";

        foreach ($pdo->query($sqlRingkas)->fetchAll(PDO::FETCH_ASSOC) as $rl) {
            $kpi['total_log']++;
            $kat = ms_jenis_kat((string) ($rl['jns'] ?? ''));
            $qty = abs((int) ($rl['qty'] ?? 0));
            $tgl = substr((string) ($rl['tgl'] ?? ''), 0, 10);

            if ($kat === 'opname') {
                $kpi['opname_jml']++;
            } elseif ($tgl === $hariIni) {
                if ($kat === 'masuk') {
                    $kpi['masuk_hari'] += $qty;
                } else {
                    $kpi['keluar_hr'] += $qty;
                }
            }
        }

        $select = ['l.*'];
        $join   = [];
        if ($tabelPart !== null && $lgS['part_id'] !== null) {
            $partQ = '`' . str_replace('`', '``', $tabelPart) . '`';
            if ($ptS['nama'] !== null) { $select[] = "p.`{$ptS['nama']}` AS _part_nama"; }
            if ($ptS['kode'] !== null) { $select[] = "p.`{$ptS['kode']}` AS _part_kode"; }
            $join[] = "LEFT JOIN $partQ p ON l.`{$lgS['part_id']}` = p.id";
        }

        $where  = [];
        $params = [];

        if ($partFilt > 0 && $lgS['part_id'] !== null) {
            $where[]  = "l.`{$lgS['part_id']}` = ?";
            $params[] = $partFilt;
        }
        if ($tglFilt !== '' && $lgS['created_at'] !== null) {
            $where[]  = "DATE(l.`{$lgS['created_at']}`) = ?";
            $params[] = $tglFilt;
        }
        if ($jenisFilt !== '' && $lgS['jenis'] !== null) {
            $where[]  = "LOWER(l.`{$lgS['jenis']}`) LIKE ?";
            $params[] = '%' . strtolower($jenisFilt) . '%';
        }
        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($lgS['referensi'] !== null) { $lp[] = "l.`{$lgS['referensi']}` LIKE ?"; $params[] = $lk; }
            if ($lgS['catatan'] !== null)   { $lp[] = "l.`{$lgS['catatan']}` LIKE ?";   $params[] = $lk; }
            if ($tabelPart !== null && $lgS['part_id'] !== null) {
                if ($ptS['nama'] !== null) { $lp[] = "p.`{$ptS['nama']}` LIKE ?"; $params[] = $lk; }
                if ($ptS['kode'] !== null) { $lp[] = "p.`{$ptS['kode']}` LIKE ?"; $params[] = $lk; }
            }
            if ($lp) {
                $where[] = '(' . implode(' OR ', $lp) . ')';
            }
        }

        $fromSql  = "FROM $logQ l " . implode(' ', $join);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
        $stmtCnt->execute($params);
        $totalCocok   = (int) $stmtCnt->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
        if ($halaman > $totalHalaman) {
            $halaman = $totalHalaman;
        }
        $offset = ($halaman - 1) * $perHalaman;

        $stmt = $pdo->prepare('SELECT ' . implode(', ', $select) . " $fromSql $whereSql ORDER BY l.id DESC LIMIT $perHalaman OFFSET $offset");
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $jenisRaw = $lgS['jenis'] !== null ? (string) ($r[$lgS['jenis']] ?? 'Mutasi') : 'Mutasi';
            $kat      = ms_jenis_kat($jenisRaw);
            $qtyRaw   = $lgS['jumlah'] !== null ? (int) ($r[$lgS['jumlah']] ?? 0) : 0;

            $daftarMutasi[] = [
                'id'         => (int) $r['id'],
                'part_kode'  => trim((string) ($r['_part_kode'] ?? '')),
                'part_nama'  => trim((string) ($r['_part_nama'] ?? '')) ?: ('Part #' . ($r[$lgS['part_id']] ?? '-')),
                'jenis'      => $jenisRaw,
                'kat'        => $kat,
                'jumlah'     => $qtyRaw,
                'stok_awal'  => $lgS['stok_awal'] !== null && $r[$lgS['stok_awal']] !== null ? (int) $r[$lgS['stok_awal']] : null,
                'stok_akhir' => $lgS['stok_akhir'] !== null && $r[$lgS['stok_akhir']] !== null ? (int) $r[$lgS['stok_akhir']] : null,
                'referensi'  => $lgS['referensi'] !== null ? (string) ($r[$lgS['referensi']] ?? '-') : '-',
                'catatan'    => $lgS['catatan'] !== null ? (string) ($r[$lgS['catatan']] ?? '') : '',
                'waktu'      => $lgS['created_at'] !== null ? ms_tgl_jam($r[$lgS['created_at']] ?? null) : '-',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_mutasi_stok'] ?? null;
unset($_SESSION['notif_mutasi_stok']);

$activeMenu   = 'mutasi_stok';
$pageTitle    = 'Mutasi Stok Sparepart';
$pageSubtitle = 'Riwayat stok masuk, pemakaian kasir/retur, dan penyesuaian opname gudang.';
$pageActions  = '<button type="button" id="btn-catat-mutasi" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Catat Mutasi</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.ms-modal {
    margin: auto;
    width: min(500px, calc(100% - 28px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.22);
  }
  dialog.ms-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.ms-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= ms_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel mutasi stok (<code>sparepart_logs</code> / <code>mutasi_stok</code>) belum ditemukan.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= ms_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan mutasi stok" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Total catatan</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total_log'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh riwayat mutasi</p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Masuk hari ini</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]">+<?= number_format($kpi['masuk_hari'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted"><?= ms_e(ms_tgl($hariIni)) ?></p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Keluar hari ini</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--danger-text)]">-<?= number_format($kpi['keluar_hr'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted"><?= ms_e(ms_tgl($hariIni)) ?></p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Opname / koreksi</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['opname_jml'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Penyesuaian stok fisik</p>
    </div>
  </section>

  <!-- ===== FILTER ===== -->
  <form method="get" action="mutasi_stok.php" class="mb-5 flex flex-col gap-2.5 lg:flex-row lg:items-center">
    <div class="relative flex-1">
      <label for="cari-mutasi" class="sr-only">Cari mutasi</label>
      <input
        id="cari-mutasi"
        type="search"
        name="q"
        value="<?= ms_e($kataCari) ?>"
        placeholder="Cari nama/kode sparepart, referensi nota, atau catatan"
        class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <select name="sparepart_id" aria-label="Filter sparepart" class="max-w-[220px] rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua sparepart</option>
        <?php foreach ($daftarPart as $pt): ?>
          <option value="<?= $pt['id'] ?>" <?= $partFilt === $pt['id'] ? 'selected' : '' ?>>
            <?= ms_e(($pt['kode'] !== '' ? $pt['kode'] . ' · ' : '') . $pt['nama']) ?>
          </option>
        <?php endforeach; ?>
      </select>

      <select name="jenis" aria-label="Filter jenis mutasi" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua jenis</option>
        <option value="masuk" <?= $jenisFilt === 'masuk' ? 'selected' : '' ?>>Masuk / Retur</option>
        <option value="keluar" <?= $jenisFilt === 'keluar' ? 'selected' : '' ?>>Keluar / Pakai</option>
        <option value="opname" <?= $jenisFilt === 'opname' ? 'selected' : '' ?>>Opname</option>
      </select>

      <input type="date" name="tanggal" aria-label="Filter tanggal" value="<?= ms_e($tglFilt) ?>" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">

      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <?php if ($kataCari !== '' || $jenisFilt !== '' || $partFilt > 0 || $tglFilt !== ''): ?>
        <a href="mutasi_stok.php" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <!-- ===== TABEL ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarMutasi): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada riwayat mutasi stok</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Transaksi kasir, retur pembatalan nota, atau pencatatan manual akan muncul di sini.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Waktu &amp; Referensi</th>
              <th scope="col" class="px-4 py-3">Sparepart</th>
              <th scope="col" class="px-4 py-3">Jenis</th>
              <th scope="col" class="px-4 py-3 text-right">Perubahan</th>
              <th scope="col" class="px-4 py-3 text-right">Stok (Awal → Akhir)</th>
              <th scope="col" class="px-4 py-3">Catatan</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarMutasi as $m): ?>
              <?php
                $badgeCls = match ($m['kat']) {
                    'masuk'  => 'bg-[var(--ok-bg)] text-[var(--ok-text)]',
                    'keluar' => 'bg-[var(--danger-bg)] text-[var(--danger-text)]',
                    default  => 'bg-[var(--warn-bg)] text-[var(--warn-text)]',
                };
                $qtySign = $m['jumlah'] > 0 ? '+' . number_format($m['jumlah'], 0, ',', '.') : number_format($m['jumlah'], 0, ',', '.');
              ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="num block font-semibold text-ink"><?= ms_e($m['referensi']) ?></span>
                  <span class="num mt-0.5 block text-[12px] text-muted"><?= ms_e($m['waktu']) ?></span>
                </td>
                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= ms_e($m['part_nama']) ?></span>
                  <?php if ($m['part_kode'] !== ''): ?>
                    <span class="num block text-[11.5px] text-muted"><?= ms_e($m['part_kode']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= $badgeCls ?>">
                    <?= ms_e($m['jenis']) ?>
                  </span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap num font-semibold <?= $m['jumlah'] >= 0 ? 'text-[var(--ok-text)]' : 'text-[var(--danger-text)]' ?>">
                  <?= ms_e($qtySign) ?>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap num text-ink-soft">
                  <?php if ($m['stok_awal'] !== null && $m['stok_akhir'] !== null): ?>
                    <?= $m['stok_awal'] ?> → <strong class="text-ink"><?= $m['stok_akhir'] ?></strong>
                  <?php else: ?>
                    -
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-muted">
                  <?= $m['catatan'] !== '' ? ms_e($m['catatan']) : '-' ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($totalHalaman > 1): ?>
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-[12.5px]">
        <p class="num text-muted">Halaman <?= $halaman ?> dari <?= $totalHalaman ?> (<?= number_format($totalCocok, 0, ',', '.') ?> data)</p>
        <div class="flex items-center gap-1.5">
          <?php if ($halaman > 1): ?>
            <a href="<?= ms_e(ms_url(['q' => $kataCari, 'sparepart_id' => $partFilt ?: '', 'jenis' => $jenisFilt, 'tanggal' => $tglFilt, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= ms_e(ms_url(['q' => $kataCari, 'sparepart_id' => $partFilt ?: '', 'jenis' => $jenisFilt, 'tanggal' => $tglFilt, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL CATAT MUTASI -->
  <dialog id="modal-mutasi" class="ms-modal" aria-labelledby="ms-judul">
    <form method="post" action="mutasi_stok.php">
      <input type="hidden" name="csrf" value="<?= ms_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="catat_mutasi">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="ms-judul" class="font-display text-[19px] font-bold text-ink">Catat Mutasi Stok</h2>
        <button type="button" id="btn-tutup-ms" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div>
          <label for="ms-part" class="mb-1 block text-[12.5px] font-semibold text-ink">Sparepart</label>
          <select id="ms-part" name="sparepart_id" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
            <option value="">-- Pilih sparepart --</option>
            <?php foreach ($daftarPart as $pt): ?>
              <option value="<?= $pt['id'] ?>" data-stok="<?= $pt['stok'] ?>">
                <?= ms_e(($pt['kode'] !== '' ? $pt['kode'] . ' · ' : '') . $pt['nama'] . ' (Stok: ' . $pt['stok'] . ')') ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="ms-jenis" class="mb-1 block text-[12.5px] font-semibold text-ink">Jenis mutasi</label>
            <select id="ms-jenis" name="jenis_mode" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <option value="masuk">Masuk (kulakan / retur)</option>
              <option value="keluar">Keluar (pemakaian)</option>
              <option value="opname">Opname (set stok fisik)</option>
            </select>
          </div>

          <div id="wrap-jumlah">
            <label for="ms-jumlah" class="mb-1 block text-[12.5px] font-semibold text-ink">Jumlah (qty)</label>
            <input id="ms-jumlah" name="jumlah" type="number" min="1" value="1" required class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] font-semibold text-ink focus:border-accent focus:outline-none">
          </div>

          <div id="wrap-fisik" class="hidden">
            <label for="ms-fisik" class="mb-1 block text-[12.5px] font-semibold text-ink">Stok fisik terbaru</label>
            <input id="ms-fisik" name="stok_fisik" type="number" min="0" value="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] font-semibold text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="ms-ref" class="mb-1 block text-[12.5px] font-semibold text-ink">No. referensi (opsional)</label>
          <input id="ms-ref" name="referensi" type="text" maxlength="60" placeholder="Contoh: PO-2026-012 atau OPNAME-DES" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div>
          <label for="ms-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan (opsional)</label>
          <input id="ms-catatan" name="catatan" type="text" maxlength="255" placeholder="Keterangan supplier atau alasan koreksi" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-ms" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan Mutasi</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-mutasi');
      const btnOpen = document.getElementById('btn-catat-mutasi');
      const btnClose = document.getElementById('btn-tutup-ms');
      const btnCancel = document.getElementById('btn-batal-ms');
      const selJenis = document.getElementById('ms-jenis');
      const selPart = document.getElementById('ms-part');
      const wrapQty = document.getElementById('wrap-jumlah');
      const wrapFisik = document.getElementById('wrap-fisik');
      const inpFisik = document.getElementById('ms-fisik');

      const syncMode = () => {
        const isOpname = selJenis.value === 'opname';
        wrapQty.classList.toggle('hidden', isOpname);
        wrapFisik.classList.toggle('hidden', !isOpname);
        document.getElementById('ms-jumlah').required = !isOpname;
        inpFisik.required = isOpname;
        if (isOpname) {
          const opt = selPart.selectedOptions[0];
          inpFisik.value = opt?.dataset.stok ?? 0;
        }
      };

      btnOpen?.addEventListener('click', () => {
        selPart.value = '';
        selJenis.value = 'masuk';
        document.getElementById('ms-jumlah').value = 1;
        document.getElementById('ms-ref').value = '';
        document.getElementById('ms-catatan').value = '';
        syncMode();
        dlg.showModal();
      });

      selJenis?.addEventListener('change', syncMode);
      selPart?.addEventListener('change', syncMode);
      btnClose?.addEventListener('click', () => dlg.close());
      btnCancel?.addEventListener('click', () => dlg.close());

      dlg?.addEventListener('mousedown', ev => {
        if (ev.target !== dlg) return;
        const r = dlg.getBoundingClientRect();
        if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) {
          dlg.close();
        }
      });
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>