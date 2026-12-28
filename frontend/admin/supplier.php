<?php
// frontend/admin/supplier.php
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
        'pesan' => 'Halaman Supplier hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function sp_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function sp_cari_tabel(PDO $pdo, array $kandidat): ?string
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

function sp_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function sp_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function sp_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_supplier'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function sp_url(array $params): string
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
    return 'supplier.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$tabelSupplier = sp_cari_tabel($pdo, ['suppliers', 'supplier', 'pemasok', 'vendors']);
$spCols        = $tabelSupplier !== null ? sp_kolom_tabel($pdo, $tabelSupplier) : [];
$errorDb       = ($tabelSupplier === null || empty($spCols));
$errorDetail   = '';

$spS = [
    'kode'     => sp_pilih_kolom($spCols, ['kode_supplier', 'kode_pemasok', 'kode']),
    'nama'     => sp_pilih_kolom($spCols, ['nama_supplier', 'nama_pemasok', 'nama', 'perusahaan']),
    'kontak'   => sp_pilih_kolom($spCols, ['kontak', 'pic', 'nama_kontak', 'narahubung']),
    'telepon'  => sp_pilih_kolom($spCols, ['telepon', 'no_hp', 'whatsapp', 'no_telpon', 'hp']),
    'email'    => sp_pilih_kolom($spCols, ['email', 'surel']),
    'alamat'   => sp_pilih_kolom($spCols, ['alamat', 'lokasi']),
    'kategori' => sp_pilih_kolom($spCols, ['kategori', 'spesialisasi', 'jenis_barang']),
    'catatan'  => sp_pilih_kolom($spCols, ['catatan', 'keterangan', 'notes']),
    'aktif'    => sp_pilih_kolom($spCols, ['is_active', 'aktif', 'status_aktif']),
    'status'   => sp_pilih_kolom($spCols, ['status']),
];

$kategoriOpsi = [
    'Sparepart & Oli',
    'Ban & Velg',
    'Aki & Kelistrikan',
    'Peralatan Bengkel',
    'Umum',
];

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        sp_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: supplier.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    $tblQ = '`' . str_replace('`', '``', $tabelSupplier) . '`';

    try {
        if ($aksi === 'simpan' || $aksi === 'update') {
            $id       = (int) ($_POST['id'] ?? 0);
            $nama     = trim((string) ($_POST['nama'] ?? ''));
            $kontak   = trim((string) ($_POST['kontak'] ?? ''));
            $telepon  = trim((string) ($_POST['telepon'] ?? ''));
            $email    = trim((string) ($_POST['email'] ?? ''));
            $alamat   = trim((string) ($_POST['alamat'] ?? ''));
            $kategori = trim((string) ($_POST['kategori'] ?? 'Sparepart & Oli'));
            $catatan  = trim((string) ($_POST['catatan'] ?? ''));
            $aktif    = isset($_POST['aktif']) ? 1 : 0;

            if ($nama === '') {
                sp_flash_set('error', 'Nama supplier wajib diisi.');
                header('Location: supplier.php');
                exit;
            }

            if ($aksi === 'simpan') {
                $kol = [];
                $ph  = [];
                $val = [];

                if ($spS['kode'] !== null) {
                    $kol[] = "`{$spS['kode']}`";
                    $ph[]  = '?';
                    $val[] = 'SUP-' . date('ymdHis') . rand(10, 99);
                }
                if ($spS['nama'] !== null)     { $kol[] = "`{$spS['nama']}`";     $ph[] = '?'; $val[] = $nama; }
                if ($spS['kontak'] !== null)   { $kol[] = "`{$spS['kontak']}`";   $ph[] = '?'; $val[] = $kontak; }
                if ($spS['telepon'] !== null)  { $kol[] = "`{$spS['telepon']}`";  $ph[] = '?'; $val[] = $telepon; }
                if ($spS['email'] !== null)    { $kol[] = "`{$spS['email']}`";    $ph[] = '?'; $val[] = $email; }
                if ($spS['alamat'] !== null)   { $kol[] = "`{$spS['alamat']}`";   $ph[] = '?'; $val[] = $alamat; }
                if ($spS['kategori'] !== null) { $kol[] = "`{$spS['kategori']}`"; $ph[] = '?'; $val[] = $kategori; }
                if ($spS['catatan'] !== null)  { $kol[] = "`{$spS['catatan']}`";  $ph[] = '?'; $val[] = $catatan; }
                if ($spS['aktif'] !== null)    { $kol[] = "`{$spS['aktif']}`";    $ph[] = '?'; $val[] = $aktif; }
                if ($spS['status'] !== null)   { $kol[] = "`{$spS['status']}`";   $ph[] = '?'; $val[] = $aktif ? 'Aktif' : 'Nonaktif'; }

                $pdo->prepare("INSERT INTO $tblQ (" . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')')
                    ->execute($val);
                sp_flash_set('ok', 'Supplier baru berhasil ditambahkan.');
            } else {
                if ($id <= 0) {
                    sp_flash_set('error', 'ID supplier tidak valid.');
                    header('Location: supplier.php');
                    exit;
                }
                $set = [];
                $val = [];
                if ($spS['nama'] !== null)     { $set[] = "`{$spS['nama']}` = ?";     $val[] = $nama; }
                if ($spS['kontak'] !== null)   { $set[] = "`{$spS['kontak']}` = ?";   $val[] = $kontak; }
                if ($spS['telepon'] !== null)  { $set[] = "`{$spS['telepon']}` = ?";  $val[] = $telepon; }
                if ($spS['email'] !== null)    { $set[] = "`{$spS['email']}` = ?";    $val[] = $email; }
                if ($spS['alamat'] !== null)   { $set[] = "`{$spS['alamat']}` = ?";   $val[] = $alamat; }
                if ($spS['kategori'] !== null) { $set[] = "`{$spS['kategori']}` = ?"; $val[] = $kategori; }
                if ($spS['catatan'] !== null)  { $set[] = "`{$spS['catatan']}` = ?";  $val[] = $catatan; }
                if ($spS['aktif'] !== null)    { $set[] = "`{$spS['aktif']}` = ?";    $val[] = $aktif; }
                if ($spS['status'] !== null)   { $set[] = "`{$spS['status']}` = ?";   $val[] = $aktif ? 'Aktif' : 'Nonaktif'; }
                $val[] = $id;

                $pdo->prepare("UPDATE $tblQ SET " . implode(', ', $set) . ' WHERE id = ?')->execute($val);
                sp_flash_set('ok', 'Data supplier berhasil diperbarui.');
            }
        } elseif ($aksi === 'toggle') {
            $id    = (int) ($_POST['id'] ?? 0);
            $keAkt = (int) ($_POST['aktif'] ?? 1) === 1 ? 1 : 0;
            if ($id > 0) {
                if ($spS['aktif'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$spS['aktif']}` = ? WHERE id = ?")->execute([$keAkt, $id]);
                } elseif ($spS['status'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$spS['status']}` = ? WHERE id = ?")
                        ->execute([$keAkt ? 'Aktif' : 'Nonaktif', $id]);
                }
                sp_flash_set('ok', $keAkt ? 'Supplier diaktifkan kembali.' : 'Supplier dinonaktifkan.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("DELETE FROM $tblQ WHERE id = ?")->execute([$id]);
                sp_flash_set('ok', 'Data supplier berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        sp_flash_set('error', 'Operasi gagal: ' . $ex->getMessage());
    }

    header('Location: supplier.php');
    exit;
}

// ===== FILTER & DATA =====
$kataCari       = trim((string) ($_GET['q'] ?? ''));
$kategoriFilter = trim((string) ($_GET['kategori'] ?? ''));
$statusFilter   = trim((string) ($_GET['status'] ?? ''));
$perHalaman     = 15;
$halaman        = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok     = 0;
$totalHalaman   = 1;

$kpi = [
    'total'      => 0,
    'aktif'      => 0,
    'nonaktif'   => 0,
    'punya_kontak' => 0,
];
$daftarSupplier = [];

if (!$errorDb) {
    try {
        $tblQ    = '`' . str_replace('`', '``', $tabelSupplier) . '`';
        $rowsAll = $pdo->query("SELECT * FROM $tblQ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rowsAll as $r) {
            $kpi['total']++;
            $isAktif = true;
            if ($spS['aktif'] !== null) {
                $isAktif = (int) ($r[$spS['aktif']] ?? 1) === 1;
            } elseif ($spS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$spS['status']] ?? 'aktif')));
                $isAktif = !in_array($st, ['nonaktif', 'inactive', 'non-aktif', 'arsip'], true);
            }
            if ($isAktif) {
                $kpi['aktif']++;
            } else {
                $kpi['nonaktif']++;
            }

            $telp = $spS['telepon'] !== null ? trim((string) ($r[$spS['telepon']] ?? '')) : '';
            $eml  = $spS['email'] !== null ? trim((string) ($r[$spS['email']] ?? '')) : '';
            if ($telp !== '' || $eml !== '') {
                $kpi['punya_kontak']++;
            }
        }

        $where  = [];
        $params = [];

        if ($kategoriFilter !== '' && $spS['kategori'] !== null) {
            $where[]  = "`{$spS['kategori']}` = ?";
            $params[] = $kategoriFilter;
        }
        if ($statusFilter === 'aktif') {
            if ($spS['aktif'] !== null) {
                $where[] = "`{$spS['aktif']}` = 1";
            } elseif ($spS['status'] !== null) {
                $where[] = "LOWER(`{$spS['status']}`) IN ('aktif','active')";
            }
        } elseif ($statusFilter === 'nonaktif') {
            if ($spS['aktif'] !== null) {
                $where[] = "`{$spS['aktif']}` = 0";
            } elseif ($spS['status'] !== null) {
                $where[] = "LOWER(`{$spS['status']}`) IN ('nonaktif','inactive','non-aktif')";
            }
        }
        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($spS['kode'] !== null)    { $lp[] = "`{$spS['kode']}` LIKE ?";    $params[] = $lk; }
            if ($spS['nama'] !== null)    { $lp[] = "`{$spS['nama']}` LIKE ?";    $params[] = $lk; }
            if ($spS['kontak'] !== null)  { $lp[] = "`{$spS['kontak']}` LIKE ?";  $params[] = $lk; }
            if ($spS['telepon'] !== null) { $lp[] = "`{$spS['telepon']}` LIKE ?"; $params[] = $lk; }
            if ($spS['alamat'] !== null)  { $lp[] = "`{$spS['alamat']}` LIKE ?";  $params[] = $lk; }
            if ($lp) {
                $where[] = '(' . implode(' OR ', $lp) . ')';
            }
        }

        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
        $stmtCnt  = $pdo->prepare("SELECT COUNT(*) FROM $tblQ $whereSql");
        $stmtCnt->execute($params);
        $totalCocok   = (int) $stmtCnt->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
        if ($halaman > $totalHalaman) {
            $halaman = $totalHalaman;
        }
        $offset = ($halaman - 1) * $perHalaman;

        $stmt = $pdo->prepare("SELECT * FROM $tblQ $whereSql ORDER BY id DESC LIMIT $perHalaman OFFSET $offset");
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $isAktif = true;
            if ($spS['aktif'] !== null) {
                $isAktif = (int) ($r[$spS['aktif']] ?? 1) === 1;
            } elseif ($spS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$spS['status']] ?? 'aktif')));
                $isAktif = !in_array($st, ['nonaktif', 'inactive', 'non-aktif', 'arsip'], true);
            }

            $daftarSupplier[] = [
                'id'       => (int) $r['id'],
                'kode'     => $spS['kode'] !== null ? (string) ($r[$spS['kode']] ?? ('SUP-' . $r['id'])) : ('SUP-' . $r['id']),
                'nama'     => $spS['nama'] !== null ? (string) ($r[$spS['nama']] ?? '-') : '-',
                'kontak'   => $spS['kontak'] !== null ? (string) ($r[$spS['kontak']] ?? '') : '',
                'telepon'  => $spS['telepon'] !== null ? (string) ($r[$spS['telepon']] ?? '') : '',
                'email'    => $spS['email'] !== null ? (string) ($r[$spS['email']] ?? '') : '',
                'alamat'   => $spS['alamat'] !== null ? (string) ($r[$spS['alamat']] ?? '') : '',
                'kategori' => $spS['kategori'] !== null ? (string) ($r[$spS['kategori']] ?? 'Sparepart & Oli') : 'Sparepart & Oli',
                'catatan'  => $spS['catatan'] !== null ? (string) ($r[$spS['catatan']] ?? '') : '',
                'aktif'    => $isAktif ? 1 : 0,
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_supplier'] ?? null;
unset($_SESSION['notif_supplier']);

$activeMenu   = 'supplier';
$pageTitle    = 'Supplier & Pemasok';
$pageSubtitle = 'Kelola data pemasok sparepart, oli, kontak sales, dan status kerja sama.';
$pageActions  = '<button type="button" id="btn-tambah-sp" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Tambah Supplier</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.sp-modal {
    margin: auto;
    width: min(520px, calc(100% - 28px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.22);
  }
  dialog.sp-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.sp-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= sp_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel supplier (<code>suppliers</code> / <code>supplier</code>) belum ditemukan.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= sp_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan supplier" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Total supplier</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Pemasok terdaftar</p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Aktif</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]"><?= number_format($kpi['aktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Siap order kulakan</p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Nonaktif</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-muted"><?= number_format($kpi['nonaktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Diarsipkan sementara</p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Kontak lengkap</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['punya_kontak'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Punya telepon / email</p>
    </div>
  </section>

  <!-- ===== FILTER ===== -->
  <form method="get" action="supplier.php" class="mb-5 flex flex-col gap-2.5 lg:flex-row lg:items-center">
    <div class="relative flex-1">
      <label for="cari-supplier" class="sr-only">Cari supplier</label>
      <input
        id="cari-supplier"
        type="search"
        name="q"
        value="<?= sp_e($kataCari) ?>"
        placeholder="Cari kode, nama supplier, PIC, telepon, atau alamat"
        class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <select name="kategori" aria-label="Filter kategori" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua kategori</option>
        <?php foreach ($kategoriOpsi as $katO): ?>
          <option value="<?= sp_e($katO) ?>" <?= $kategoriFilter === $katO ? 'selected' : '' ?>><?= sp_e($katO) ?></option>
        <?php endforeach; ?>
      </select>

      <select name="status" aria-label="Filter status" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua status</option>
        <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>

      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <?php if ($kataCari !== '' || $kategoriFilter !== '' || $statusFilter !== ''): ?>
        <a href="supplier.php" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <!-- ===== TABEL ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarSupplier): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada data supplier</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Klik <strong>+ Tambah Supplier</strong> untuk mendaftarkan pemasok sparepart bengkel.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Kode &amp; Supplier</th>
              <th scope="col" class="px-4 py-3">Kategori</th>
              <th scope="col" class="px-4 py-3">Kontak</th>
              <th scope="col" class="px-4 py-3">Alamat</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarSupplier as $sp): ?>
              <?php $jsonSp = json_encode($sp, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5">
                  <span class="num block text-[11.5px] text-muted"><?= sp_e($sp['kode']) ?></span>
                  <span class="block font-semibold text-ink"><?= sp_e($sp['nama']) ?></span>
                  <?php if ($sp['catatan'] !== ''): ?>
                    <span class="block text-[12px] text-muted"><?= sp_e($sp['catatan']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-ink"><?= sp_e($sp['kategori']) ?></span>
                </td>
                <td class="px-4 py-3.5">
                  <?php if ($sp['kontak'] !== ''): ?>
                    <span class="block font-medium text-ink"><?= sp_e($sp['kontak']) ?></span>
                  <?php endif; ?>
                  <?php if ($sp['telepon'] !== ''): ?>
                    <span class="num block text-[12px] text-muted"><?= sp_e($sp['telepon']) ?></span>
                  <?php endif; ?>
                  <?php if ($sp['email'] !== ''): ?>
                    <span class="block text-[12px] text-muted"><?= sp_e($sp['email']) ?></span>
                  <?php endif; ?>
                  <?php if ($sp['kontak'] === '' && $sp['telepon'] === '' && $sp['email'] === ''): ?>
                    <span class="text-muted">-</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-muted">
                  <?= $sp['alamat'] !== '' ? sp_e($sp['alamat']) : '-' ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <?php if ($sp['aktif'] === 1): ?>
                    <span class="inline-flex rounded-full bg-[var(--ok-bg)] px-2.5 py-1 text-[11.5px] font-semibold text-[var(--ok-text)]">Aktif</span>
                  <?php else: ?>
                    <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-muted">Nonaktif</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      data-edit-sp
                      data-sp="<?= sp_e((string) $jsonSp) ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                    >Edit</button>
                    <form method="post" action="supplier.php" class="inline">
                      <input type="hidden" name="csrf" value="<?= sp_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="toggle">
                      <input type="hidden" name="id" value="<?= $sp['id'] ?>">
                      <input type="hidden" name="aktif" value="<?= $sp['aktif'] === 1 ? 0 : 1 ?>">
                      <button type="submit" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-muted hover:text-ink">
                        <?= $sp['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                      </button>
                    </form>
                    <form method="post" action="supplier.php" class="inline" onsubmit="return confirm('Hapus supplier ini?');">
                      <input type="hidden" name="csrf" value="<?= sp_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $sp['id'] ?>">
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
            <a href="<?= sp_e(sp_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'status' => $statusFilter, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= sp_e(sp_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'status' => $statusFilter, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL FORM -->
  <dialog id="modal-supplier" class="sp-modal" aria-labelledby="sp-judul-modal">
    <form method="post" action="supplier.php">
      <input type="hidden" name="csrf" value="<?= sp_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" id="sp-aksi" value="simpan">
      <input type="hidden" name="id" id="sp-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="sp-judul-modal" class="font-display text-[19px] font-bold text-ink">Tambah Supplier</h2>
        <button type="button" id="btn-tutup-sp" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div>
          <label for="sp-nama" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama supplier / distributor</label>
          <input id="sp-nama" name="nama" type="text" required maxlength="150" placeholder="Contoh: PT Mitra Suku Cadang" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="sp-kategori" class="mb-1 block text-[12.5px] font-semibold text-ink">Kategori</label>
            <select id="sp-kategori" name="kategori" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($kategoriOpsi as $katO): ?>
                <option value="<?= sp_e($katO) ?>"><?= sp_e($katO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="sp-kontak" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama PIC / Sales</label>
            <input id="sp-kontak" name="kontak" type="text" maxlength="100" placeholder="Contoh: Pak Rudi" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="sp-telepon" class="mb-1 block text-[12.5px] font-semibold text-ink">No. HP / WhatsApp</label>
            <input id="sp-telepon" name="telepon" type="text" maxlength="30" placeholder="0812xxxxxxxx" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="sp-email" class="mb-1 block text-[12.5px] font-semibold text-ink">Email (opsional)</label>
            <input id="sp-email" name="email" type="email" maxlength="120" placeholder="sales@supplier.co.id" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="sp-alamat" class="mb-1 block text-[12.5px] font-semibold text-ink">Alamat</label>
          <textarea id="sp-alamat" name="alamat" rows="2" maxlength="255" placeholder="Alamat gudang atau cabang" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>

        <div>
          <label for="sp-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan (opsional)</label>
          <input id="sp-catatan" name="catatan" type="text" maxlength="255" placeholder="Termin pembayaran, jadwal kirim, dll." class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <label class="inline-flex items-center gap-2 text-[13px] font-medium text-ink">
          <input id="sp-aktif" name="aktif" type="checkbox" value="1" checked class="h-4 w-4 rounded border-line accent-[var(--accent)]">
          <span>Supplier aktif</span>
        </label>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-sp" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-supplier');
      const btnTambah = document.getElementById('btn-tambah-sp');
      const btnTutup = document.getElementById('btn-tutup-sp');
      const btnBatal = document.getElementById('btn-batal-sp');

      btnTambah?.addEventListener('click', () => {
        document.getElementById('sp-judul-modal').textContent = 'Tambah Supplier';
        document.getElementById('sp-aksi').value = 'simpan';
        document.getElementById('sp-id').value = '';
        document.getElementById('sp-nama').value = '';
        document.getElementById('sp-kategori').value = 'Sparepart & Oli';
        document.getElementById('sp-kontak').value = '';
        document.getElementById('sp-telepon').value = '';
        document.getElementById('sp-email').value = '';
        document.getElementById('sp-alamat').value = '';
        document.getElementById('sp-catatan').value = '';
        document.getElementById('sp-aktif').checked = true;
        dlg.showModal();
      });

      btnTutup?.addEventListener('click', () => dlg.close());
      btnBatal?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-edit-sp]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.sp); } catch { return; }
        document.getElementById('sp-judul-modal').textContent = 'Edit Supplier';
        document.getElementById('sp-aksi').value = 'update';
        document.getElementById('sp-id').value = d.id;
        document.getElementById('sp-nama').value = d.nama || '';
        document.getElementById('sp-kategori').value = d.kategori || 'Sparepart & Oli';
        document.getElementById('sp-kontak').value = d.kontak || '';
        document.getElementById('sp-telepon').value = d.telepon || '';
        document.getElementById('sp-email').value = d.email || '';
        document.getElementById('sp-alamat').value = d.alamat || '';
        document.getElementById('sp-catatan').value = d.catatan || '';
        document.getElementById('sp-aktif').checked = Number(d.aktif) === 1;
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