<?php
// frontend/admin/mekanik.php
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
        'pesan' => 'Halaman Mekanik & Jadwal hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function mk_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function mk_cari_tabel(PDO $pdo, array $kandidat): ?string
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

function mk_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function mk_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function mk_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_mekanik'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function mk_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'tab' && $v === 'semua') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'mekanik.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$tabelMk     = mk_cari_tabel($pdo, ['mekanik', 'mekaniks', 'mechanics', 'teknisi']);
$mkCols      = $tabelMk !== null ? mk_kolom_tabel($pdo, $tabelMk) : [];
$errorDb     = ($tabelMk === null || empty($mkCols));
$errorDetail = '';

$mkS = [
    'kode'         => mk_pilih_kolom($mkCols, ['kode_mekanik', 'kode', 'nip']),
    'nama'         => mk_pilih_kolom($mkCols, ['nama', 'nama_mekanik', 'nama_lengkap', 'name']),
    'telepon'      => mk_pilih_kolom($mkCols, ['telepon', 'no_hp', 'whatsapp', 'hp']),
    'spesialisasi' => mk_pilih_kolom($mkCols, ['spesialisasi', 'keahlian', 'bidang']),
    'hari_kerja'   => mk_pilih_kolom($mkCols, ['hari_kerja', 'jadwal_hari', 'hari']),
    'jam_mulai'    => mk_pilih_kolom($mkCols, ['jam_mulai', 'shift_mulai']),
    'jam_selesai'  => mk_pilih_kolom($mkCols, ['jam_selesai', 'shift_selesai']),
    'status'       => mk_pilih_kolom($mkCols, ['status', 'status_kerja']),
    'catatan'      => mk_pilih_kolom($mkCols, ['catatan', 'keterangan', 'notes']),
    'aktif'        => mk_pilih_kolom($mkCols, ['is_active', 'aktif']),
];

$opsiSpesialisasi = [
    'Servis Rutin & Injeksi',
    'Mesin & CVT Matic',
    'Kelistrikan & Aki',
    'Rem & Kaki-Kaki',
    'Tune Up & Balap',
    'Umum',
];

$opsiStatus = ['Aktif', 'Cuti', 'Libur', 'Nonaktif'];
$opsiHari   = ['Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab', 'Min'];

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        mk_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: mekanik.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    $tblQ = '`' . str_replace('`', '``', $tabelMk) . '`';

    try {
        if ($aksi === 'simpan' || $aksi === 'update') {
            $id           = (int) ($_POST['id'] ?? 0);
            $nama         = trim((string) ($_POST['nama'] ?? ''));
            $telepon      = trim((string) ($_POST['telepon'] ?? ''));
            $spesialisasi = trim((string) ($_POST['spesialisasi'] ?? 'Umum'));
            $hariArr      = isset($_POST['hari_kerja']) && is_array($_POST['hari_kerja']) ? $_POST['hari_kerja'] : [];
            $hariBersih   = array_values(array_intersect($opsiHari, array_map('strval', $hariArr)));
            $hariStr      = implode(', ', $hariBersih);
            $jamMulai     = trim((string) ($_POST['jam_mulai'] ?? '08:00'));
            $jamSelesai   = trim((string) ($_POST['jam_selesai'] ?? '17:00'));
            $status       = trim((string) ($_POST['status'] ?? 'Aktif'));
            $catatan      = trim((string) ($_POST['catatan'] ?? ''));
            $isAktif      = strtolower($status) === 'aktif' ? 1 : 0;

            if ($nama === '') {
                mk_flash_set('error', 'Nama mekanik wajib diisi.');
                header('Location: mekanik.php');
                exit;
            }

            if ($aksi === 'simpan') {
                $kol = [];
                $ph  = [];
                $val = [];

                if ($mkS['kode'] !== null) {
                    $kol[] = "`{$mkS['kode']}`";
                    $ph[]  = '?';
                    $val[] = 'MEK-' . date('ymdHis') . rand(10, 99);
                }
                if ($mkS['nama'] !== null)         { $kol[] = "`{$mkS['nama']}`";         $ph[] = '?'; $val[] = $nama; }
                if ($mkS['telepon'] !== null)      { $kol[] = "`{$mkS['telepon']}`";      $ph[] = '?'; $val[] = $telepon; }
                if ($mkS['spesialisasi'] !== null) { $kol[] = "`{$mkS['spesialisasi']}`"; $ph[] = '?'; $val[] = $spesialisasi; }
                if ($mkS['hari_kerja'] !== null)   { $kol[] = "`{$mkS['hari_kerja']}`";   $ph[] = '?'; $val[] = $hariStr; }
                if ($mkS['jam_mulai'] !== null)    { $kol[] = "`{$mkS['jam_mulai']}`";    $ph[] = '?'; $val[] = $jamMulai; }
                if ($mkS['jam_selesai'] !== null)  { $kol[] = "`{$mkS['jam_selesai']}`";  $ph[] = '?'; $val[] = $jamSelesai; }
                if ($mkS['status'] !== null)       { $kol[] = "`{$mkS['status']}`";       $ph[] = '?'; $val[] = $status; }
                if ($mkS['catatan'] !== null)      { $kol[] = "`{$mkS['catatan']}`";      $ph[] = '?'; $val[] = $catatan; }
                if ($mkS['aktif'] !== null)        { $kol[] = "`{$mkS['aktif']}`";        $ph[] = '?'; $val[] = $isAktif; }

                $pdo->prepare("INSERT INTO $tblQ (" . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')')
                    ->execute($val);
                mk_flash_set('ok', 'Data mekanik & jadwal berhasil ditambahkan.');
            } else {
                if ($id <= 0) {
                    mk_flash_set('error', 'ID mekanik tidak valid.');
                    header('Location: mekanik.php');
                    exit;
                }
                $set = [];
                $val = [];
                if ($mkS['nama'] !== null)         { $set[] = "`{$mkS['nama']}` = ?";         $val[] = $nama; }
                if ($mkS['telepon'] !== null)      { $set[] = "`{$mkS['telepon']}` = ?";      $val[] = $telepon; }
                if ($mkS['spesialisasi'] !== null) { $set[] = "`{$mkS['spesialisasi']}` = ?"; $val[] = $spesialisasi; }
                if ($mkS['hari_kerja'] !== null)   { $set[] = "`{$mkS['hari_kerja']}` = ?";   $val[] = $hariStr; }
                if ($mkS['jam_mulai'] !== null)    { $set[] = "`{$mkS['jam_mulai']}` = ?";    $val[] = $jamMulai; }
                if ($mkS['jam_selesai'] !== null)  { $set[] = "`{$mkS['jam_selesai']}` = ?";  $val[] = $jamSelesai; }
                if ($mkS['status'] !== null)       { $set[] = "`{$mkS['status']}` = ?";       $val[] = $status; }
                if ($mkS['catatan'] !== null)      { $set[] = "`{$mkS['catatan']}` = ?";      $val[] = $catatan; }
                if ($mkS['aktif'] !== null)        { $set[] = "`{$mkS['aktif']}` = ?";        $val[] = $isAktif; }
                $val[] = $id;

                $pdo->prepare("UPDATE $tblQ SET " . implode(', ', $set) . ' WHERE id = ?')->execute($val);
                mk_flash_set('ok', 'Data mekanik & jadwal berhasil diperbarui.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("DELETE FROM $tblQ WHERE id = ?")->execute([$id]);
                mk_flash_set('ok', 'Data mekanik berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        mk_flash_set('error', 'Operasi gagal: ' . $ex->getMessage());
    }

    header('Location: mekanik.php');
    exit;
}

// ===== TAB, FILTER & KPI =====
$tabOpsi = [
    'semua'    => 'Semua',
    'aktif'    => 'Aktif',
    'cuti'     => 'Cuti / Libur',
    'nonaktif' => 'Nonaktif',
];
$tabAktif = array_key_exists($_GET['tab'] ?? 'semua', $tabOpsi)
    ? (string) ($_GET['tab'] ?? 'semua')
    : 'semua';

$kataCari     = trim((string) ($_GET['q'] ?? ''));
$perHalaman   = 15;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi      = ['total' => 0, 'aktif' => 0, 'cuti' => 0, 'nonaktif' => 0];
$tabCount = array_fill_keys(array_keys($tabOpsi), 0);
$daftarMk = [];

if (!$errorDb) {
    try {
        $tblQ    = '`' . str_replace('`', '``', $tabelMk) . '`';
        $rowsAll = $pdo->query("SELECT * FROM $tblQ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rowsAll as $ra) {
            $kpi['total']++;
            $tabCount['semua']++;

            $st = $mkS['status'] !== null ? strtolower(trim((string) ($ra[$mkS['status']] ?? 'aktif'))) : 'aktif';
            if ($st === 'aktif') {
                $kpi['aktif']++;
                $tabCount['aktif']++;
            } elseif ($st === 'cuti' || $st === 'libur') {
                $kpi['cuti']++;
                $tabCount['cuti']++;
            } else {
                $kpi['nonaktif']++;
                $tabCount['nonaktif']++;
            }
        }

        $where  = [];
        $params = [];

        if ($tabAktif === 'aktif' && $mkS['status'] !== null) {
            $where[] = "LOWER(`{$mkS['status']}`) = 'aktif'";
        } elseif ($tabAktif === 'cuti' && $mkS['status'] !== null) {
            $where[] = "LOWER(`{$mkS['status']}`) IN ('cuti','libur')";
        } elseif ($tabAktif === 'nonaktif' && $mkS['status'] !== null) {
            $where[] = "LOWER(`{$mkS['status']}`) NOT IN ('aktif','cuti','libur')";
        }

        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($mkS['kode'] !== null)         { $lp[] = "`{$mkS['kode']}` LIKE ?";         $params[] = $lk; }
            if ($mkS['nama'] !== null)         { $lp[] = "`{$mkS['nama']}` LIKE ?";         $params[] = $lk; }
            if ($mkS['spesialisasi'] !== null) { $lp[] = "`{$mkS['spesialisasi']}` LIKE ?"; $params[] = $lk; }
            if ($mkS['hari_kerja'] !== null)   { $lp[] = "`{$mkS['hari_kerja']}` LIKE ?";   $params[] = $lk; }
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
            $stRaw = $mkS['status'] !== null ? (string) ($r[$mkS['status']] ?? 'Aktif') : 'Aktif';
            $jm    = $mkS['jam_mulai'] !== null ? substr((string) ($r[$mkS['jam_mulai']] ?? '08:00'), 0, 5) : '08:00';
            $js    = $mkS['jam_selesai'] !== null ? substr((string) ($r[$mkS['jam_selesai']] ?? '17:00'), 0, 5) : '17:00';

            $daftarMk[] = [
                'id'           => (int) $r['id'],
                'kode'         => $mkS['kode'] !== null ? (string) ($r[$mkS['kode']] ?? ('MEK-' . $r['id'])) : ('MEK-' . $r['id']),
                'nama'         => $mkS['nama'] !== null ? (string) ($r[$mkS['nama']] ?? '-') : '-',
                'telepon'      => $mkS['telepon'] !== null ? (string) ($r[$mkS['telepon']] ?? '') : '',
                'spesialisasi' => $mkS['spesialisasi'] !== null ? (string) ($r[$mkS['spesialisasi']] ?? 'Umum') : 'Umum',
                'hari_kerja'   => $mkS['hari_kerja'] !== null ? (string) ($r[$mkS['hari_kerja']] ?? '') : '',
                'jam_mulai'    => $jm,
                'jam_selesai'  => $js,
                'status'       => $stRaw,
                'catatan'      => $mkS['catatan'] !== null ? (string) ($r[$mkS['catatan']] ?? '') : '',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_mekanik'] ?? null;
unset($_SESSION['notif_mekanik']);

$activeMenu   = 'mekanik';
$pageTitle    = 'Mekanik & Jadwal';
$pageSubtitle = 'Kelola tim mekanik, spesialisasi pengerjaan, dan jadwal shift harian bengkel.';
$pageActions  = '<button type="button" id="btn-tambah-mk" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Tambah Mekanik</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.mk-modal {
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
  dialog.mk-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.mk-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= mk_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel mekanik (<code>mekanik</code> / <code>mekaniks</code>) belum ditemukan di database.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= mk_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <section aria-label="Ringkasan mekanik" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Total mekanik</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh tim terdaftar</p>
    </div>
    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Aktif bertugas</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]"><?= number_format($kpi['aktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Siap terima antrean</p>
    </div>
    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Cuti / Libur</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--warn-text)]"><?= number_format($kpi['cuti'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Sedang tidak masuk</p>
    </div>
    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Nonaktif</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-muted"><?= number_format($kpi['nonaktif'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Tidak aktif sementara</p>
    </div>
  </section>

  <section class="mb-5 space-y-4">
    <nav aria-label="Filter status mekanik" class="overflow-x-auto border-b border-line">
      <ul class="flex min-w-max items-center gap-5">
        <?php foreach ($tabOpsi as $key => $label): ?>
          <?php $aktif = ($tabAktif === $key); ?>
          <li>
            <a
              href="<?= mk_e(mk_url(['tab' => $key, 'q' => $kataCari])) ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-2.5 text-[13px] font-semibold transition-colors duration-150 <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
            >
              <span><?= mk_e($label) ?></span>
              <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktif ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
                <?= $tabCount[$key] ?? 0 ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <form method="get" action="mekanik.php" class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
      <?php if ($tabAktif !== 'semua'): ?>
        <input type="hidden" name="tab" value="<?= mk_e($tabAktif) ?>">
      <?php endif; ?>
      <input
        type="search"
        name="q"
        value="<?= mk_e($kataCari) ?>"
        placeholder="Cari kode, nama mekanik, spesialisasi, atau hari kerja"
        class="flex-1 rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Cari</button>
      <?php if ($kataCari !== ''): ?>
        <a href="<?= mk_e(mk_url(['tab' => $tabAktif])) ?>" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </form>
  </section>

  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarMk): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada data mekanik di tab ini</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Klik <strong>+ Tambah Mekanik</strong> untuk menambahkan teknisi beserta jadwal shiftnya.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Kode &amp; Mekanik</th>
              <th scope="col" class="px-4 py-3">Spesialisasi</th>
              <th scope="col" class="px-4 py-3">Jadwal Hari</th>
              <th scope="col" class="px-4 py-3">Jam Shift</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarMk as $mk): ?>
              <?php
                $jsonMk = json_encode($mk, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
                $stLow  = strtolower(trim($mk['status']));
                $stCls  = $stLow === 'aktif'
                    ? 'bg-[var(--ok-bg)] text-[var(--ok-text)]'
                    : (in_array($stLow, ['cuti', 'libur'], true) ? 'bg-[var(--warn-bg)] text-[var(--warn-text)]' : 'bg-subtle text-muted');
              ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5">
                  <span class="num block text-[11.5px] text-muted"><?= mk_e($mk['kode']) ?></span>
                  <span class="block font-semibold text-ink"><?= mk_e($mk['nama']) ?></span>
                  <?php if ($mk['telepon'] !== ''): ?>
                    <span class="num block text-[12px] text-muted"><?= mk_e($mk['telepon']) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5">
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-ink"><?= mk_e($mk['spesialisasi']) ?></span>
                </td>
                <td class="px-4 py-3.5 text-ink-soft"><?= $mk['hari_kerja'] !== '' ? mk_e($mk['hari_kerja']) : '-' ?></td>
                <td class="px-4 py-3.5 whitespace-nowrap num text-ink"><?= mk_e($mk['jam_mulai']) ?> – <?= mk_e($mk['jam_selesai']) ?></td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= $stCls ?>"><?= mk_e($mk['status']) ?></span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <button
                      type="button"
                      data-edit-mk
                      data-mk="<?= mk_e((string) $jsonMk) ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                    >Edit Jadwal</button>
                    <form method="post" action="mekanik.php" class="inline" onsubmit="return confirm('Hapus data mekanik ini?');">
                      <input type="hidden" name="csrf" value="<?= mk_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $mk['id'] ?>">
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
            <a href="<?= mk_e(mk_url(['tab' => $tabAktif, 'q' => $kataCari, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= mk_e(mk_url(['tab' => $tabAktif, 'q' => $kataCari, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <dialog id="modal-mekanik" class="mk-modal" aria-labelledby="mk-judul-modal">
    <form method="post" action="mekanik.php">
      <input type="hidden" name="csrf" value="<?= mk_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" id="mk-aksi" value="simpan">
      <input type="hidden" name="id" id="mk-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="mk-judul-modal" class="font-display text-[19px] font-bold text-ink">Tambah Mekanik</h2>
        <button type="button" id="btn-tutup-mk" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="mk-nama" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama mekanik</label>
            <input id="mk-nama" name="nama" type="text" required maxlength="120" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="mk-telepon" class="mb-1 block text-[12.5px] font-semibold text-ink">No. HP / WA</label>
            <input id="mk-telepon" name="telepon" type="text" maxlength="30" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="mk-spesialisasi" class="mb-1 block text-[12.5px] font-semibold text-ink">Spesialisasi</label>
            <select id="mk-spesialisasi" name="spesialisasi" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($opsiSpesialisasi as $spO): ?>
                <option value="<?= mk_e($spO) ?>"><?= mk_e($spO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="mk-status" class="mb-1 block text-[12.5px] font-semibold text-ink">Status</label>
            <select id="mk-status" name="status" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($opsiStatus as $stO): ?>
                <option value="<?= mk_e($stO) ?>"><?= mk_e($stO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <span class="mb-1.5 block text-[12.5px] font-semibold text-ink">Hari kerja</span>
          <div class="flex flex-wrap gap-2">
            <?php foreach ($opsiHari as $hr): ?>
              <label class="inline-flex items-center gap-1.5 rounded-md border border-line bg-canvas px-2.5 py-1 text-[12.5px] text-ink">
                <input type="checkbox" name="hari_kerja[]" value="<?= mk_e($hr) ?>" class="mk-hari accent-[var(--accent)]">
                <span><?= mk_e($hr) ?></span>
              </label>
            <?php endforeach; ?>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="mk-jam-mulai" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam mulai</label>
            <input id="mk-jam-mulai" name="jam_mulai" type="time" value="08:00" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="mk-jam-selesai" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam selesai</label>
            <input id="mk-jam-selesai" name="jam_selesai" type="time" value="17:00" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="mk-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan (opsional)</label>
          <input id="mk-catatan" name="catatan" type="text" maxlength="255" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-mk" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-mekanik');
      const setHari = str => {
        const list = (str || '').split(',').map(s => s.trim().toLowerCase());
        document.querySelectorAll('.mk-hari').forEach(cb => {
          cb.checked = list.includes(cb.value.toLowerCase());
        });
      };

      document.getElementById('btn-tambah-mk')?.addEventListener('click', () => {
        document.getElementById('mk-judul-modal').textContent = 'Tambah Mekanik';
        document.getElementById('mk-aksi').value = 'simpan';
        document.getElementById('mk-id').value = '';
        document.getElementById('mk-nama').value = '';
        document.getElementById('mk-telepon').value = '';
        document.getElementById('mk-spesialisasi').value = 'Servis Rutin & Injeksi';
        document.getElementById('mk-status').value = 'Aktif';
        document.getElementById('mk-jam-mulai').value = '08:00';
        document.getElementById('mk-jam-selesai').value = '17:00';
        document.getElementById('mk-catatan').value = '';
        setHari('Sen, Sel, Rab, Kam, Jum, Sab');
        dlg.showModal();
      });

      document.getElementById('btn-tutup-mk')?.addEventListener('click', () => dlg.close());
      document.getElementById('btn-batal-mk')?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-edit-mk]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.mk); } catch { return; }
        document.getElementById('mk-judul-modal').textContent = 'Edit Mekanik & Jadwal';
        document.getElementById('mk-aksi').value = 'update';
        document.getElementById('mk-id').value = d.id;
        document.getElementById('mk-nama').value = d.nama || '';
        document.getElementById('mk-telepon').value = d.telepon || '';
        document.getElementById('mk-spesialisasi').value = d.spesialisasi || 'Umum';
        document.getElementById('mk-status').value = d.status || 'Aktif';
        document.getElementById('mk-jam-mulai').value = d.jam_mulai || '08:00';
        document.getElementById('mk-jam-selesai').value = d.jam_selesai || '17:00';
        document.getElementById('mk-catatan').value = d.catatan || '';
        setHari(d.hari_kerja || '');
        dlg.showModal();
      });

      dlg?.addEventListener('mousedown', ev => {
        if (ev.target !== dlg) return;
        const r = dlg.getBoundingClientRect();
        if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) dlg.close();
      });
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>