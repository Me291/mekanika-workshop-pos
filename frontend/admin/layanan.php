<?php
// frontend/admin/layanan.php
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
        'pesan' => 'Halaman Layanan & Jasa hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function ly_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ly_cari_tabel(PDO $pdo, array $kandidat): ?string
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
            // lanjut kandidat berikutnya
        }
    }
    return null;
}

function ly_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function ly_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ly_rupiah(int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function ly_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_layanan'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ly_url(array $params): string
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
    return 'layanan.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$tabelLayanan = ly_cari_tabel($pdo, ['layanans', 'layanan', 'services', 'jasa']);
$lyCols       = $tabelLayanan !== null ? ly_kolom_tabel($pdo, $tabelLayanan) : [];
$errorDb      = ($tabelLayanan === null || empty($lyCols));
$errorDetail  = '';

$lyS = [
    'kode'      => ly_pilih_kolom($lyCols, ['kode_layanan', 'kode_jasa', 'kode']),
    'nama'      => ly_pilih_kolom($lyCols, ['nama_layanan', 'nama_jasa', 'nama', 'judul']),
    'kategori'  => ly_pilih_kolom($lyCols, ['kategori', 'jenis', 'category']),
    'harga'     => ly_pilih_kolom($lyCols, ['harga', 'tarif', 'biaya_jasa', 'harga_jasa', 'price']),
    'durasi'    => ly_pilih_kolom($lyCols, ['estimasi_menit', 'durasi_menit', 'durasi', 'estimasi']),
    'deskripsi' => ly_pilih_kolom($lyCols, ['deskripsi', 'keterangan', 'catatan']),
    'aktif'     => ly_pilih_kolom($lyCols, ['is_active', 'aktif', 'status_aktif']),
    'status'    => ly_pilih_kolom($lyCols, ['status']),
];

$kategoriOpsi = [
    'Servis Rutin',
    'Mesin & CVT',
    'Kelistrikan & Aki',
    'Rem & Kaki-Kaki',
    'Ganti Oli & Cairan',
    'Body & Detailing',
    'Lain-lain',
];

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        ly_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: layanan.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    $tblQ = '`' . str_replace('`', '``', $tabelLayanan) . '`';

    try {
        if ($aksi === 'simpan' || $aksi === 'update') {
            $id        = (int) ($_POST['id'] ?? 0);
            $nama      = trim((string) ($_POST['nama'] ?? ''));
            $kategori  = trim((string) ($_POST['kategori'] ?? 'Servis Rutin'));
            $harga     = max(0, (int) preg_replace('/[^\d]/', '', (string) ($_POST['harga'] ?? '0')));
            $durasi    = max(5, (int) ($_POST['durasi'] ?? 30));
            $deskripsi = trim((string) ($_POST['deskripsi'] ?? ''));
            $aktifBool = isset($_POST['aktif']) ? 1 : 0;

            if ($nama === '' || $harga <= 0) {
                ly_flash_set('error', 'Nama layanan/jasa dan tarif wajib diisi dengan benar.');
                header('Location: layanan.php');
                exit;
            }

            if ($aksi === 'simpan') {
                $kol = [];
                $ph  = [];
                $val = [];

                if ($lyS['kode'] !== null) {
                    $kol[] = "`{$lyS['kode']}`";
                    $ph[]  = '?';
                    $val[] = 'SRV-' . date('ymdHis') . rand(10, 99);
                }
                if ($lyS['nama'] !== null)      { $kol[] = "`{$lyS['nama']}`";      $ph[] = '?'; $val[] = $nama; }
                if ($lyS['kategori'] !== null)  { $kol[] = "`{$lyS['kategori']}`";  $ph[] = '?'; $val[] = $kategori; }
                if ($lyS['harga'] !== null)     { $kol[] = "`{$lyS['harga']}`";     $ph[] = '?'; $val[] = $harga; }
                if ($lyS['durasi'] !== null)    { $kol[] = "`{$lyS['durasi']}`";    $ph[] = '?'; $val[] = $durasi; }
                if ($lyS['deskripsi'] !== null) { $kol[] = "`{$lyS['deskripsi']}`"; $ph[] = '?'; $val[] = $deskripsi; }
                if ($lyS['aktif'] !== null)     { $kol[] = "`{$lyS['aktif']}`";     $ph[] = '?'; $val[] = $aktifBool; }
                if ($lyS['status'] !== null)    { $kol[] = "`{$lyS['status']}`";    $ph[] = '?'; $val[] = $aktifBool ? 'Aktif' : 'Nonaktif'; }

                $pdo->prepare("INSERT INTO $tblQ (" . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')')
                    ->execute($val);
                ly_flash_set('ok', 'Layanan/jasa baru berhasil ditambahkan.');
            } else {
                if ($id <= 0) {
                    ly_flash_set('error', 'ID layanan tidak valid.');
                    header('Location: layanan.php');
                    exit;
                }
                $set = [];
                $val = [];
                if ($lyS['nama'] !== null)      { $set[] = "`{$lyS['nama']}` = ?";      $val[] = $nama; }
                if ($lyS['kategori'] !== null)  { $set[] = "`{$lyS['kategori']}` = ?";  $val[] = $kategori; }
                if ($lyS['harga'] !== null)     { $set[] = "`{$lyS['harga']}` = ?";     $val[] = $harga; }
                if ($lyS['durasi'] !== null)    { $set[] = "`{$lyS['durasi']}` = ?";    $val[] = $durasi; }
                if ($lyS['deskripsi'] !== null) { $set[] = "`{$lyS['deskripsi']}` = ?"; $val[] = $deskripsi; }
                if ($lyS['aktif'] !== null)     { $set[] = "`{$lyS['aktif']}` = ?";     $val[] = $aktifBool; }
                if ($lyS['status'] !== null)    { $set[] = "`{$lyS['status']}` = ?";    $val[] = $aktifBool ? 'Aktif' : 'Nonaktif'; }
                $val[] = $id;

                $pdo->prepare("UPDATE $tblQ SET " . implode(', ', $set) . ' WHERE id = ?')->execute($val);
                ly_flash_set('ok', 'Data layanan/jasa berhasil diperbarui.');
            }
        } elseif ($aksi === 'toggle') {
            $id    = (int) ($_POST['id'] ?? 0);
            $keAkt = (int) ($_POST['aktif'] ?? 1) === 1 ? 1 : 0;
            if ($id > 0) {
                if ($lyS['aktif'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$lyS['aktif']}` = ? WHERE id = ?")->execute([$keAkt, $id]);
                } elseif ($lyS['status'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$lyS['status']}` = ? WHERE id = ?")
                        ->execute([$keAkt ? 'Aktif' : 'Nonaktif', $id]);
                }
                ly_flash_set('ok', $keAkt ? 'Layanan diaktifkan kembali.' : 'Layanan dinonaktifkan.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("DELETE FROM $tblQ WHERE id = ?")->execute([$id]);
                ly_flash_set('ok', 'Layanan/jasa berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        ly_flash_set('error', 'Operasi gagal: ' . $ex->getMessage());
    }

    header('Location: layanan.php');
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
    'rata_tarif' => 0,
];
$daftarLayanan = [];

if (!$errorDb) {
    try {
        $tblQ = '`' . str_replace('`', '``', $tabelLayanan) . '`';
        $rowsAll = $pdo->query("SELECT * FROM $tblQ")->fetchAll(PDO::FETCH_ASSOC);
        $sumHarga = 0;

        foreach ($rowsAll as $r) {
            $kpi['total']++;
            $h = $lyS['harga'] !== null ? (int) ($r[$lyS['harga']] ?? 0) : 0;
            $sumHarga += $h;

            $isAktif = true;
            if ($lyS['aktif'] !== null) {
                $isAktif = (int) ($r[$lyS['aktif']] ?? 1) === 1;
            } elseif ($lyS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$lyS['status']] ?? 'aktif')));
                $isAktif = !in_array($st, ['nonaktif', 'inactive', 'non-aktif', 'arsip'], true);
            }

            if ($isAktif) {
                $kpi['aktif']++;
            } else {
                $kpi['nonaktif']++;
            }
        }
        $kpi['rata_tarif'] = $kpi['total'] > 0 ? (int) round($sumHarga / $kpi['total']) : 0;

        $where  = [];
        $params = [];

        if ($kategoriFilter !== '' && $lyS['kategori'] !== null) {
            $where[]  = "`{$lyS['kategori']}` = ?";
            $params[] = $kategoriFilter;
        }
        if ($statusFilter === 'aktif') {
            if ($lyS['aktif'] !== null) {
                $where[] = "`{$lyS['aktif']}` = 1";
            } elseif ($lyS['status'] !== null) {
                $where[] = "LOWER(`{$lyS['status']}`) IN ('aktif','active')";
            }
        } elseif ($statusFilter === 'nonaktif') {
            if ($lyS['aktif'] !== null) {
                $where[] = "`{$lyS['aktif']}` = 0";
            } elseif ($lyS['status'] !== null) {
                $where[] = "LOWER(`{$lyS['status']}`) IN ('nonaktif','inactive','non-aktif')";
            }
        }
        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($lyS['kode'] !== null)      { $lp[] = "`{$lyS['kode']}` LIKE ?";      $params[] = $lk; }
            if ($lyS['nama'] !== null)      { $lp[] = "`{$lyS['nama']}` LIKE ?";      $params[] = $lk; }
            if ($lyS['deskripsi'] !== null) { $lp[] = "`{$lyS['deskripsi']}` LIKE ?"; $params[] = $lk; }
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
            if ($lyS['aktif'] !== null) {
                $isAktif = (int) ($r[$lyS['aktif']] ?? 1) === 1;
            } elseif ($lyS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$lyS['status']] ?? 'aktif')));
                $isAktif = !in_array($st, ['nonaktif', 'inactive', 'non-aktif', 'arsip'], true);
            }

            $daftarLayanan[] = [
                'id'        => (int) $r['id'],
                'kode'      => $lyS['kode'] !== null ? (string) ($r[$lyS['kode']] ?? ('SRV-' . $r['id'])) : ('SRV-' . $r['id']),
                'nama'      => $lyS['nama'] !== null ? (string) ($r[$lyS['nama']] ?? '-') : '-',
                'kategori'  => $lyS['kategori'] !== null ? (string) ($r[$lyS['kategori']] ?? 'Servis Rutin') : 'Servis Rutin',
                'harga'     => $lyS['harga'] !== null ? (int) ($r[$lyS['harga']] ?? 0) : 0,
                'durasi'    => $lyS['durasi'] !== null ? (int) ($r[$lyS['durasi']] ?? 30) : 30,
                'deskripsi' => $lyS['deskripsi'] !== null ? (string) ($r[$lyS['deskripsi']] ?? '') : '',
                'aktif'     => $isAktif ? 1 : 0,
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_layanan'] ?? null;
unset($_SESSION['notif_layanan']);

$activeMenu   = 'layanan';
$pageTitle    = 'Layanan & Jasa';
$pageSubtitle = 'Kelola paket servis, tarif jasa mekanik, estimasi durasi, dan status ketersediaan.';
$pageActions  = '<button type="button" id="btn-tambah-ly" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Tambah Layanan</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.ly-modal {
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
  dialog.ly-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.ly-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= ly_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel layanan/jasa (<code>layanans</code> / <code>services</code>) belum ditemukan.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= ly_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan layanan" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Total layanan</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Katalog servis &amp; jasa</p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Aktif</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]"><?= number_format($kpi['aktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Siap dipilih pelanggan</p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Nonaktif</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-muted"><?= number_format($kpi['nonaktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Disembunyikan dari booking</p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Rata-rata tarif</p>
      <p class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]"><?= ly_e(ly_rupiah($kpi['rata_tarif'])) ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Per paket jasa</p>
    </div>
  </section>

  <!-- ===== FILTER ===== -->
  <form method="get" action="layanan.php" class="mb-5 flex flex-col gap-2.5 lg:flex-row lg:items-center">
    <div class="relative flex-1">
      <label for="cari-layanan" class="sr-only">Cari layanan</label>
      <input
        id="cari-layanan"
        type="search"
        name="q"
        value="<?= ly_e($kataCari) ?>"
        placeholder="Cari kode, nama layanan, atau deskripsi jasa"
        class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
    </div>

    <div class="flex flex-wrap items-center gap-2">
      <select name="kategori" aria-label="Filter kategori" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua kategori</option>
        <?php foreach ($kategoriOpsi as $katO): ?>
          <option value="<?= ly_e($katO) ?>" <?= $kategoriFilter === $katO ? 'selected' : '' ?>><?= ly_e($katO) ?></option>
        <?php endforeach; ?>
      </select>

      <select name="status" aria-label="Filter status" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua status</option>
        <option value="aktif" <?= $statusFilter === 'aktif' ? 'selected' : '' ?>>Aktif</option>
        <option value="nonaktif" <?= $statusFilter === 'nonaktif' ? 'selected' : '' ?>>Nonaktif</option>
      </select>

      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <?php if ($kataCari !== '' || $kategoriFilter !== '' || $statusFilter !== ''): ?>
        <a href="layanan.php" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>

  <!-- ===== TABEL ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarLayanan): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada layanan/jasa yang cocok</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Klik <strong>+ Tambah Layanan</strong> untuk menambahkan paket servis bengkel.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[780px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Kode &amp; Layanan</th>
              <th scope="col" class="px-4 py-3">Kategori</th>
              <th scope="col" class="px-4 py-3">Estimasi</th>
              <th scope="col" class="px-4 py-3 text-right">Tarif Jasa</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarLayanan as $ly): ?>
              <?php $jsonLy = json_encode($ly, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5">
                  <span class="num block text-[11.5px] text-muted"><?= ly_e($ly['kode']) ?></span>
                  <span class="block font-semibold text-ink"><?= ly_e($ly['nama']) ?></span>
                  <?php if ($ly['deskripsi'] !== ''): ?>
                    <span class="block text-[12px] text-muted"><?= ly_e($ly['deskripsi']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-ink"><?= ly_e($ly['kategori']) ?></span>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap num text-ink-soft"><?= (int) $ly['durasi'] ?> menit</td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap num font-semibold text-ink"><?= ly_e(ly_rupiah($ly['harga'])) ?></td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <?php if ($ly['aktif'] === 1): ?>
                    <span class="inline-flex rounded-full bg-[var(--ok-bg)] px-2.5 py-1 text-[11.5px] font-semibold text-[var(--ok-text)]">Aktif</span>
                  <?php else: ?>
                    <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-muted">Nonaktif</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      data-edit-ly
                      data-ly="<?= ly_e((string) $jsonLy) ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                    >Edit</button>
                    <form method="post" action="layanan.php" class="inline">
                      <input type="hidden" name="csrf" value="<?= ly_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="toggle">
                      <input type="hidden" name="id" value="<?= $ly['id'] ?>">
                      <input type="hidden" name="aktif" value="<?= $ly['aktif'] === 1 ? 0 : 1 ?>">
                      <button type="submit" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-muted hover:text-ink">
                        <?= $ly['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                      </button>
                    </form>
                    <form method="post" action="layanan.php" class="inline" onsubmit="return confirm('Hapus layanan ini dari katalog?');">
                      <input type="hidden" name="csrf" value="<?= ly_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $ly['id'] ?>">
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
            <a href="<?= ly_e(ly_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'status' => $statusFilter, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= ly_e(ly_url(['q' => $kataCari, 'kategori' => $kategoriFilter, 'status' => $statusFilter, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL FORM -->
  <dialog id="modal-layanan" class="ly-modal" aria-labelledby="ly-judul-modal">
    <form method="post" action="layanan.php">
      <input type="hidden" name="csrf" value="<?= ly_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" id="ly-aksi" value="simpan">
      <input type="hidden" name="id" id="ly-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="ly-judul-modal" class="font-display text-[19px] font-bold text-ink">Tambah Layanan</h2>
        <button type="button" id="btn-tutup-ly" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div>
          <label for="ly-nama" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama layanan / jasa</label>
          <input id="ly-nama" name="nama" type="text" required maxlength="150" placeholder="Contoh: Servis Lengkap & Injeksi" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="ly-kategori" class="mb-1 block text-[12.5px] font-semibold text-ink">Kategori</label>
            <select id="ly-kategori" name="kategori" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($kategoriOpsi as $katO): ?>
                <option value="<?= ly_e($katO) ?>"><?= ly_e($katO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="ly-durasi" class="mb-1 block text-[12.5px] font-semibold text-ink">Estimasi (menit)</label>
            <input id="ly-durasi" name="durasi" type="number" min="5" max="600" value="45" required class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="ly-harga" class="mb-1 block text-[12.5px] font-semibold text-ink">Tarif jasa (Rp)</label>
          <input id="ly-harga" name="harga" type="number" min="1000" step="500" required class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] font-semibold text-ink focus:border-accent focus:outline-none">
        </div>

        <div>
          <label for="ly-deskripsi" class="mb-1 block text-[12.5px] font-semibold text-ink">Deskripsi singkat (opsional)</label>
          <textarea id="ly-deskripsi" name="deskripsi" rows="2" maxlength="300" placeholder="Rincian pengecekan atau paket yang termasuk" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>

        <label class="inline-flex items-center gap-2 text-[13px] font-medium text-ink">
          <input id="ly-aktif" name="aktif" type="checkbox" value="1" checked class="h-4 w-4 rounded border-line accent-[var(--accent)]">
          <span>Aktifkan layanan di katalog booking &amp; kasir</span>
        </label>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-ly" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-layanan');
      const btnTambah = document.getElementById('btn-tambah-ly');
      const btnTutup = document.getElementById('btn-tutup-ly');
      const btnBatal = document.getElementById('btn-batal-ly');

      btnTambah?.addEventListener('click', () => {
        document.getElementById('ly-judul-modal').textContent = 'Tambah Layanan';
        document.getElementById('ly-aksi').value = 'simpan';
        document.getElementById('ly-id').value = '';
        document.getElementById('ly-nama').value = '';
        document.getElementById('ly-kategori').value = 'Servis Rutin';
        document.getElementById('ly-durasi').value = 45;
        document.getElementById('ly-harga').value = '';
        document.getElementById('ly-deskripsi').value = '';
        document.getElementById('ly-aktif').checked = true;
        dlg.showModal();
      });

      btnTutup?.addEventListener('click', () => dlg.close());
      btnBatal?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-edit-ly]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.ly); } catch { return; }
        document.getElementById('ly-judul-modal').textContent = 'Edit Layanan';
        document.getElementById('ly-aksi').value = 'update';
        document.getElementById('ly-id').value = d.id;
        document.getElementById('ly-nama').value = d.nama || '';
        document.getElementById('ly-kategori').value = d.kategori || 'Servis Rutin';
        document.getElementById('ly-durasi').value = d.durasi || 30;
        document.getElementById('ly-harga').value = d.harga || '';
        document.getElementById('ly-deskripsi').value = d.deskripsi || '';
        document.getElementById('ly-aktif').checked = Number(d.aktif) === 1;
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