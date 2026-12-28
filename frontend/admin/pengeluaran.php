<?php
// frontend/admin/pengeluaran.php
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
        'pesan' => 'Halaman Pengeluaran hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function pg_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function pg_meta_tabel(PDO $pdo, string $tabel): array
{
    try {
        $cek = $pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.tables
             WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1'
        );
        $cek->execute([$tabel]);
        $namaAsli = $cek->fetchColumn();
        if (!$namaAsli) {
            return [];
        }
        return $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', (string) $namaAsli) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        return [];
    }
}

function pg_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function pg_rupiah(int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function pg_tgl(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($tgl, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return pg_e($tgl);
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function pg_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_pengeluaran'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function pg_url(array $params): string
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
    return 'pengeluaran.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$hariIni    = date('Y-m-d');
$bulanIni   = date('Y-m');
$pgMeta     = pg_meta_tabel($pdo, 'pengeluaran');
$pgCols     = array_column($pgMeta, 'Field');
$hasTable   = !empty($pgCols);
$errorDb    = !$hasTable;
$errorDetail = '';

$pgS = [
    'kode'       => pg_pilih_kolom($pgCols, ['kode_pengeluaran', 'no_bukti', 'kode']),
    'kategori'   => pg_pilih_kolom($pgCols, ['kategori', 'jenis', 'category']),
    'judul'      => pg_pilih_kolom($pgCols, ['judul', 'nama_pengeluaran', 'deskripsi', 'keterangan', 'uraian']),
    'nominal'    => pg_pilih_kolom($pgCols, ['nominal', 'jumlah', 'total', 'amount', 'biaya']),
    'metode'     => pg_pilih_kolom($pgCols, ['metode_bayar', 'metode', 'payment_method']),
    'tanggal'    => pg_pilih_kolom($pgCols, ['tanggal', 'tgl_pengeluaran', 'tgl_transaksi']),
    'catatan'    => pg_pilih_kolom($pgCols, ['catatan', 'notes', 'keterangan_tambahan']),
    'admin_id'   => pg_pilih_kolom($pgCols, ['admin_id', 'created_by', 'user_id']),
    'created_at' => pg_pilih_kolom($pgCols, ['created_at']),
];
$pgDateCol = $pgS['tanggal'] ?? $pgS['created_at'];

$kategoriOpsi = [
    'Listrik & Air',
    'Sewa & Kebersihan',
    'Gaji & Insentif',
    'Sparepart / Kulakan',
    'Peralatan Bengkel',
    'Lain-lain',
];

$metodeOpsi = ['Tunai', 'QRIS', 'Transfer', 'Debit/E-Wallet'];

// ===== HANDLE POST (TAMBAH / EDIT / HAPUS) =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        pg_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: pengeluaran.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    try {
        if ($aksi === 'simpan' || $aksi === 'update') {
            $id       = (int) ($_POST['id'] ?? 0);
            $kategori = trim((string) ($_POST['kategori'] ?? 'Lain-lain'));
            $judul    = trim((string) ($_POST['judul'] ?? ''));
            $nominal  = max(0, (int) preg_replace('/[^\d]/', '', (string) ($_POST['nominal'] ?? '0')));
            $metode   = trim((string) ($_POST['metode'] ?? 'Tunai'));
            $tanggal  = trim((string) ($_POST['tanggal'] ?? $hariIni));
            $catatan  = trim((string) ($_POST['catatan'] ?? ''));

            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
                $tanggal = $hariIni;
            }
            if ($judul === '' || $nominal <= 0) {
                pg_flash_set('error', 'Judul pengeluaran dan nominal wajib diisi dengan benar.');
                header('Location: pengeluaran.php');
                exit;
            }

            if ($aksi === 'simpan') {
                $kol = [];
                $ph  = [];
                $val = [];

                if ($pgS['kode'] !== null) {
                    $kol[] = "`{$pgS['kode']}`";
                    $ph[]  = '?';
                    $val[] = 'EXP-' . date('ymdHis') . rand(10, 99);
                }
                if ($pgS['kategori'] !== null) { $kol[] = "`{$pgS['kategori']}`"; $ph[] = '?'; $val[] = $kategori; }
                if ($pgS['judul'] !== null)    { $kol[] = "`{$pgS['judul']}`";    $ph[] = '?'; $val[] = $judul; }
                if ($pgS['nominal'] !== null)  { $kol[] = "`{$pgS['nominal']}`";  $ph[] = '?'; $val[] = $nominal; }
                if ($pgS['metode'] !== null)   { $kol[] = "`{$pgS['metode']}`";   $ph[] = '?'; $val[] = $metode; }
                if ($pgS['tanggal'] !== null)  { $kol[] = "`{$pgS['tanggal']}`";  $ph[] = '?'; $val[] = $tanggal; }
                if ($pgS['catatan'] !== null)  { $kol[] = "`{$pgS['catatan']}`";  $ph[] = '?'; $val[] = $catatan; }
                if ($pgS['admin_id'] !== null) { $kol[] = "`{$pgS['admin_id']}`"; $ph[] = '?'; $val[] = (int) $_SESSION['admin_id']; }

                $sql = 'INSERT INTO pengeluaran (' . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')';
                $pdo->prepare($sql)->execute($val);
                pg_flash_set('ok', 'Pengeluaran baru berhasil dicatat.');
            } else {
                if ($id <= 0) {
                    pg_flash_set('error', 'ID pengeluaran tidak ditemukan.');
                    header('Location: pengeluaran.php');
                    exit;
                }
                $set = [];
                $val = [];
                if ($pgS['kategori'] !== null) { $set[] = "`{$pgS['kategori']}` = ?"; $val[] = $kategori; }
                if ($pgS['judul'] !== null)    { $set[] = "`{$pgS['judul']}` = ?";    $val[] = $judul; }
                if ($pgS['nominal'] !== null)  { $set[] = "`{$pgS['nominal']}` = ?";  $val[] = $nominal; }
                if ($pgS['metode'] !== null)   { $set[] = "`{$pgS['metode']}` = ?";   $val[] = $metode; }
                if ($pgS['tanggal'] !== null)  { $set[] = "`{$pgS['tanggal']}` = ?";  $val[] = $tanggal; }
                if ($pgS['catatan'] !== null)  { $set[] = "`{$pgS['catatan']}` = ?";  $val[] = $catatan; }
                $val[] = $id;

                $pdo->prepare('UPDATE pengeluaran SET ' . implode(', ', $set) . ' WHERE id = ?')->execute($val);
                pg_flash_set('ok', 'Data pengeluaran berhasil diperbarui.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('DELETE FROM pengeluaran WHERE id = ?')->execute([$id]);
                pg_flash_set('ok', 'Data pengeluaran berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        pg_flash_set('error', 'Gagal menyimpan perubahan: ' . $ex->getMessage());
    }

    header('Location: pengeluaran.php');
    exit;
}

// ===== FILTER & PAGINATION =====
$kataCari       = trim((string) ($_GET['q'] ?? ''));
$kategoriFilter = trim((string) ($_GET['kategori'] ?? ''));
$bulanFilter    = trim((string) ($_GET['bulan'] ?? $bulanIni));
if ($bulanFilter !== '' && !preg_match('/^\d{4}-\d{2}$/', $bulanFilter)) {
    $bulanFilter = $bulanIni;
}
$perHalaman   = 15;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi = [
    'hari_ini'     => 0,
    'bulan_ini'    => 0,
    'jumlah_row'   => 0,
    'top_kategori' => '-',
    'top_nominal'  => 0,
];
$daftarPengeluaran = [];

if (!$errorDb) {
    try {
        $sqlAll = 'SELECT '
            . ($pgS['kategori'] !== null ? "`{$pgS['kategori']}` AS kat" : "'Lain-lain' AS kat") . ', '
            . ($pgS['nominal'] !== null ? "`{$pgS['nominal']}` AS nom" : '0 AS nom') . ', '
            . ($pgDateCol !== null ? "`$pgDateCol` AS tgl" : "'' AS tgl")
            . ' FROM pengeluaran';

        $katAkum = [];
        foreach ($pdo->query($sqlAll)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nom = (int) ($row['nom'] ?? 0);
            $kat = trim((string) ($row['kat'] ?? 'Lain-lain')) ?: 'Lain-lain';
            $tgl = substr((string) ($row['tgl'] ?? ''), 0, 10);

            $kpi['jumlah_row']++;
            if ($tgl === $hariIni) {
                $kpi['hari_ini'] += $nom;
            }
            if (str_starts_with($tgl, $bulanFilter)) {
                $kpi['bulan_ini'] += $nom;
                $katAkum[$kat] = ($katAkum[$kat] ?? 0) + $nom;
            }
        }

        if ($katAkum) {
            arsort($katAkum);
            $kpi['top_kategori'] = (string) array_key_first($katAkum);
            $kpi['top_nominal']  = (int) reset($katAkum);
        }

        $where  = [];
        $params = [];

        if ($bulanFilter !== '' && $pgDateCol !== null) {
            $where[]  = "DATE_FORMAT(`$pgDateCol`, '%Y-%m') = ?";
            $params[] = $bulanFilter;
        }
        if ($kategoriFilter !== '' && $pgS['kategori'] !== null) {
            $where[]  = "`{$pgS['kategori']}` = ?";
            $params[] = $kategoriFilter;
        }
        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($pgS['kode'] !== null)    { $lp[] = "`{$pgS['kode']}` LIKE ?";    $params[] = $lk; }
            if ($pgS['judul'] !== null)   { $lp[] = "`{$pgS['judul']}` LIKE ?";   $params[] = $lk; }
            if ($pgS['catatan'] !== null) { $lp[] = "`{$pgS['catatan']}` LIKE ?"; $params[] = $lk; }
            if ($lp) {
                $where[] = '(' . implode(' OR ', $lp) . ')';
            }
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmtCnt  = $pdo->prepare("SELECT COUNT(*) FROM pengeluaran $whereSql");
        $stmtCnt->execute($params);
        $totalCocok   = (int) $stmtCnt->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
        if ($halaman > $totalHalaman) {
            $halaman = $totalHalaman;
        }
        $offset = ($halaman - 1) * $perHalaman;

        $stmt = $pdo->prepare("SELECT * FROM pengeluaran $whereSql ORDER BY id DESC LIMIT $perHalaman OFFSET $offset");
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $daftarPengeluaran[] = [
                'id'       => (int) $r['id'],
                'kode'     => $pgS['kode'] !== null ? (string) ($r[$pgS['kode']] ?? ('EXP-' . $r['id'])) : ('EXP-' . $r['id']),
                'kategori' => $pgS['kategori'] !== null ? (string) ($r[$pgS['kategori']] ?? 'Lain-lain') : 'Lain-lain',
                'judul'    => $pgS['judul'] !== null ? (string) ($r[$pgS['judul']] ?? '-') : '-',
                'nominal'  => $pgS['nominal'] !== null ? (int) ($r[$pgS['nominal']] ?? 0) : 0,
                'metode'   => $pgS['metode'] !== null ? (string) ($r[$pgS['metode']] ?? 'Tunai') : 'Tunai',
                'tanggal'  => $pgDateCol !== null ? substr((string) ($r[$pgDateCol] ?? $hariIni), 0, 10) : $hariIni,
                'catatan'  => $pgS['catatan'] !== null ? (string) ($r[$pgS['catatan']] ?? '') : '',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_pengeluaran'] ?? null;
unset($_SESSION['notif_pengeluaran']);

$activeMenu   = 'pengeluaran';
$pageTitle    = 'Pengeluaran Bengkel';
$pageSubtitle = 'Catat biaya operasional, pembelian stok luar kasir, dan rekap bulanan.';
$pageActions  = '<button type="button" id="btn-tambah-pg" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Catat Pengeluaran</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.pg-modal {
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
  dialog.pg-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.pg-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= pg_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel <code>pengeluaran</code> belum ditemukan atau gagal dimuat.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= pg_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan pengeluaran" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Pengeluaran hari ini</p>
      <p class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]">
        <?= pg_e(pg_rupiah($kpi['hari_ini'])) ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted"><?= pg_e(pg_tgl($hariIni)) ?></p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Total bulan dipilih</p>
      <p class="num mt-1.5 text-[22px] font-bold leading-tight text-[var(--danger-text)] sm:text-[26px]">
        <?= pg_e(pg_rupiah($kpi['bulan_ini'])) ?>
      </p>
      <p class="num mt-1.5 text-[11.5px] text-muted">Periode <?= pg_e($bulanFilter) ?></p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Kategori terbesar</p>
      <p class="mt-1.5 truncate text-[18px] font-bold leading-tight text-ink">
        <?= pg_e($kpi['top_kategori']) ?>
      </p>
      <p class="num mt-1.5 text-[11.5px] text-muted"><?= pg_e(pg_rupiah($kpi['top_nominal'])) ?></p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Total catatan</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink">
        <?= number_format($kpi['jumlah_row'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh transaksi keluar</p>
    </div>
  </section>

  <!-- ===== FILTER ===== -->
  <form method="get" action="pengeluaran.php" class="mb-5 flex flex-col gap-2.5 lg:flex-row lg:items-center">
    <div class="relative flex-1">
      <label for="cari-pengeluaran" class="sr-only">Cari pengeluaran</label>
      <input
        id="cari-pengeluaran"
        type="search"
        name="q"
        value="<?= pg_e($kataCari) ?>"
        placeholder="Cari kode bukti, uraian biaya, atau catatan"
        class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <select name="kategori" aria-label="Filter kategori" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua kategori</option>
        <?php foreach ($kategoriOpsi as $katO): ?>
          <option value="<?= pg_e($katO) ?>" <?= $kategoriFilter === $katO ? 'selected' : '' ?>><?= pg_e($katO) ?></option>
        <?php endforeach; ?>
      </select>

      <input type="month" name="bulan" aria-label="Filter bulan" value="<?= pg_e($bulanFilter) ?>" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">

      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <?php if ($kataCari !== '' || $kategoriFilter !== '' || $bulanFilter !== $bulanIni): ?>
        <a href="pengeluaran.php" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <!-- ===== TABEL ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarPengeluaran): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada pengeluaran tercatat</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Klik tombol <strong>+ Catat Pengeluaran</strong> untuk menambahkan biaya operasional.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Bukti &amp; Tanggal</th>
              <th scope="col" class="px-4 py-3">Uraian Pengeluaran</th>
              <th scope="col" class="px-4 py-3">Kategori</th>
              <th scope="col" class="px-4 py-3">Metode</th>
              <th scope="col" class="px-4 py-3 text-right">Nominal</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarPengeluaran as $pg): ?>
              <?php $jsonPg = json_encode($pg, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="num block font-semibold text-ink"><?= pg_e($pg['kode']) ?></span>
                  <span class="num mt-0.5 block text-[12px] text-muted"><?= pg_e(pg_tgl($pg['tanggal'])) ?></span>
                </td>
                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= pg_e($pg['judul']) ?></span>
                  <?php if ($pg['catatan'] !== ''): ?>
                    <span class="block text-[12px] text-muted"><?= pg_e($pg['catatan']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-ink"><?= pg_e($pg['kategori']) ?></span>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap text-ink-soft"><?= pg_e($pg['metode']) ?></td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <span class="num font-semibold text-[var(--danger-text)]"><?= pg_e(pg_rupiah($pg['nominal'])) ?></span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      data-edit-pg
                      data-pg="<?= pg_e((string) $jsonPg) ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                    >Edit</button>
                    <form method="post" action="pengeluaran.php" class="inline" onsubmit="return confirm('Hapus catatan pengeluaran ini?');">
                      <input type="hidden" name="csrf" value="<?= pg_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $pg['id'] ?>">
                      <button type="submit" class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-bg)]">Hapus</button>
                    </form>
                  </div>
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
            <a href="<?= pg_e(pg_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'bulan' => $bulanFilter, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= pg_e(pg_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'bulan' => $bulanFilter, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL FORM -->
  <dialog id="modal-pengeluaran" class="pg-modal" aria-labelledby="pg-judul-modal">
    <form method="post" action="pengeluaran.php">
      <input type="hidden" name="csrf" value="<?= pg_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" id="pg-aksi" value="simpan">
      <input type="hidden" name="id" id="pg-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="pg-judul-modal" class="font-display text-[19px] font-bold text-ink">Catat Pengeluaran</h2>
        <button type="button" id="btn-tutup-pg" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div>
          <label for="pg-judul" class="mb-1 block text-[12.5px] font-semibold text-ink">Uraian pengeluaran</label>
          <input id="pg-judul" name="judul" type="text" required maxlength="160" placeholder="Contoh: Token listrik bengkel" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="pg-kategori" class="mb-1 block text-[12.5px] font-semibold text-ink">Kategori</label>
            <select id="pg-kategori" name="kategori" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($kategoriOpsi as $katO): ?>
                <option value="<?= pg_e($katO) ?>"><?= pg_e($katO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="pg-metode" class="mb-1 block text-[12.5px] font-semibold text-ink">Metode bayar</label>
            <select id="pg-metode" name="metode" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($metodeOpsi as $mtO): ?>
                <option value="<?= pg_e($mtO) ?>"><?= pg_e($mtO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="pg-nominal" class="mb-1 block text-[12.5px] font-semibold text-ink">Nominal (Rp)</label>
            <input id="pg-nominal" name="nominal" type="number" min="1" required class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] font-semibold text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="pg-tanggal" class="mb-1 block text-[12.5px] font-semibold text-ink">Tanggal</label>
            <input id="pg-tanggal" name="tanggal" type="date" value="<?= pg_e($hariIni) ?>" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="pg-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan (opsional)</label>
          <input id="pg-catatan" name="catatan" type="text" maxlength="255" placeholder="No. struk atau keterangan tambahan" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-pg" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-pengeluaran');
      const btnTambah = document.getElementById('btn-tambah-pg');
      const btnTutup = document.getElementById('btn-tutup-pg');
      const btnBatal = document.getElementById('btn-batal-pg');

      const bukaTambah = () => {
        document.getElementById('pg-judul-modal').textContent = 'Catat Pengeluaran';
        document.getElementById('pg-aksi').value = 'simpan';
        document.getElementById('pg-id').value = '';
        document.getElementById('pg-judul').value = '';
        document.getElementById('pg-kategori').value = 'Listrik & Air';
        document.getElementById('pg-metode').value = 'Tunai';
        document.getElementById('pg-nominal').value = '';
        document.getElementById('pg-tanggal').value = '<?= pg_e($hariIni) ?>';
        document.getElementById('pg-catatan').value = '';
        dlg.showModal();
      };

      btnTambah?.addEventListener('click', bukaTambah);
      btnTutup?.addEventListener('click', () => dlg.close());
      btnBatal?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-edit-pg]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.pg); } catch { return; }
        document.getElementById('pg-judul-modal').textContent = 'Edit Pengeluaran';
        document.getElementById('pg-aksi').value = 'update';
        document.getElementById('pg-id').value = d.id;
        document.getElementById('pg-judul').value = d.judul || '';
        document.getElementById('pg-kategori').value = d.kategori || 'Lain-lain';
        document.getElementById('pg-metode').value = d.metode || 'Tunai';
        document.getElementById('pg-nominal').value = d.nominal || '';
        document.getElementById('pg-tanggal').value = d.tanggal || '<?= pg_e($hariIni) ?>';
        document.getElementById('pg-catatan').value = d.catatan || '';
        dlg.showModal();
      });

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