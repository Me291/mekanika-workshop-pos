<?php
// frontend/admin/pengingat_service.php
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
        'pesan' => 'Halaman Pengingat Servis hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function ps_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ps_tgl_jam(?string $ts): string
{
    if (empty($ts)) {
        return '-';
    }
    $t = strtotime($ts);
    if (!$t) {
        return '-';
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return date('j', $t) . ' ' . ($bulan[(int) date('n', $t)] ?? date('M', $t)) . ' ' . date('Y', $t) . ', ' . date('H:i', $t);
}

function ps_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_pengingat_service'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ps_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'tab' && $v === 'pengingat') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'pengingat.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

function ps_wa_link(string $noHp, string $pesan): string
{
    $digits = preg_replace('/\D+/', '', $noHp) ?? '';
    if ($digits === '') {
        return '';
    }
    if (str_starts_with($digits, '0')) {
        $digits = '62' . substr($digits, 1);
    }
    return 'https://wa.me/' . $digits . '?text=' . rawurlencode($pesan);
}

// Deteksi opsi enum tipe di notifications
$opsiTipe = ['pengingat', 'status', 'konfirmasi_biaya'];
try {
    $colTipe = $pdo->query("SHOW COLUMNS FROM `notifications` LIKE 'tipe'")->fetch(PDO::FETCH_ASSOC);
    if ($colTipe && preg_match('/^enum\((.*)\)$/i', (string) ($colTipe['Type'] ?? ''), $m)) {
        preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
        $parsed = array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
        if ($parsed) {
            $opsiTipe = $parsed;
        }
    }
} catch (PDOException) {
    // pakai default
}

// Deteksi kolom users & bookings secara aman
$uCols = [];
$bCols = [];
try {
    $uCols = array_column($pdo->query('SHOW COLUMNS FROM `users`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
} catch (PDOException) {}
try {
    $bCols = array_column($pdo->query('SHOW COLUMNS FROM `bookings`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
} catch (PDOException) {}

$uNamaCol = in_array('nama', $uCols, true) ? 'nama' : (in_array('nama_lengkap', $uCols, true) ? 'nama_lengkap' : (in_array('name', $uCols, true) ? 'name' : null));
$uWaCol   = in_array('whatsapp', $uCols, true) ? 'whatsapp' : (in_array('no_hp', $uCols, true) ? 'no_hp' : (in_array('telepon', $uCols, true) ? 'telepon' : null));
$bKodeCol = in_array('kode_booking', $bCols, true) ? 'kode_booking' : null;

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        ps_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: pengingat.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    try {
        if ($aksi === 'kirim_pengingat') {
            $userId    = (int) ($_POST['user_id'] ?? 0);
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            $tipe      = trim((string) ($_POST['tipe'] ?? 'pengingat'));
            $judul     = trim((string) ($_POST['judul'] ?? ''));
            $pesan     = trim((string) ($_POST['pesan'] ?? ''));
            $biayaRaw  = trim((string) ($_POST['biaya_tambahan'] ?? ''));
            $biaya     = $biayaRaw !== '' ? max(0, (int) $biayaRaw) : null;

            if ($userId <= 0 || $judul === '' || $pesan === '') {
                ps_flash_set('error', 'Pelanggan, judul, dan isi pesan wajib diisi.');
                header('Location: pengingat.php');
                exit;
            }

            $statusKonf = ($tipe === 'konfirmasi_biaya') ? 'pending' : null;
            $stmt = $pdo->prepare(
                'INSERT INTO `notifications` (`user_id`, `booking_id`, `tipe`, `judul`, `pesan`, `biaya_tambahan`, `status_konfirmasi`, `sudah_dibaca`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, 0)'
            );
            $stmt->execute([
                $userId,
                $bookingId > 0 ? $bookingId : null,
                $tipe,
                $judul,
                $pesan,
                $biaya,
                $statusKonf,
            ]);
            ps_flash_set('ok', 'Pengingat / notifikasi berhasil dikirim ke pelanggan.');
        } elseif ($aksi === 'tandai_dibaca') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('UPDATE `notifications` SET `sudah_dibaca` = 1 WHERE `id` = ?')->execute([$id]);
                ps_flash_set('ok', 'Notifikasi ditandai sudah dibaca.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare('DELETE FROM `notifications` WHERE `id` = ?')->execute([$id]);
                ps_flash_set('ok', 'Notifikasi berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        ps_flash_set('error', 'Gagal memproses notifikasi: ' . $ex->getMessage());
    }

    header('Location: pengingat.php');
    exit;
}

// ===== DATA DROPDOWN =====
$opsiUsers = [];
if ($uNamaCol !== null) {
    try {
        $sqlU = 'SELECT `id`, `' . $uNamaCol . '` AS nama' . ($uWaCol !== null ? ', `' . $uWaCol . '` AS wa' : ", '' AS wa") . ' FROM `users` ORDER BY nama ASC LIMIT 300';
        $opsiUsers = $pdo->query($sqlU)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {}
}

$opsiBookings = [];
if ($bKodeCol !== null) {
    try {
        $opsiBookings = $pdo->query('SELECT `id`, `' . $bKodeCol . '` AS kode FROM `bookings` ORDER BY `id` DESC LIMIT 150')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {}
}

// ===== FILTER & KPI =====
$tabOpsi = [
    'pengingat' => 'Pengingat servis',
    'belum'     => 'Belum dibaca',
    'semua'     => 'Semua notifikasi',
];
$tabAktif = array_key_exists($_GET['tab'] ?? 'pengingat', $tabOpsi)
    ? (string) ($_GET['tab'] ?? 'pengingat')
    : 'pengingat';

$kataCari     = trim((string) ($_GET['q'] ?? ''));
$perHalaman   = 15;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi      = ['total' => 0, 'pengingat' => 0, 'belum_dibaca' => 0, 'konfirmasi' => 0];
$tabCount = array_fill_keys(array_keys($tabOpsi), 0);
$daftarN  = [];
$errorDb  = false;
$errorDet = '';

try {
    foreach ($pdo->query('SELECT `tipe`, `sudah_dibaca`, `status_konfirmasi` FROM `notifications`')->fetchAll(PDO::FETCH_ASSOC) as $rn) {
        $kpi['total']++;
        $tabCount['semua']++;
        $tp = (string) ($rn['tipe'] ?? '');
        $db = (int) ($rn['sudah_dibaca'] ?? 0);
        if ($tp === 'pengingat') {
            $kpi['pengingat']++;
            $tabCount['pengingat']++;
        }
        if ($db === 0) {
            $kpi['belum_dibaca']++;
            $tabCount['belum']++;
        }
        if (($rn['status_konfirmasi'] ?? '') === 'pending') {
            $kpi['konfirmasi']++;
        }
    }

    $select = ['n.*'];
    $join   = [];
    if ($uNamaCol !== null) {
        $select[] = "u.`$uNamaCol` AS _u_nama";
        if ($uWaCol !== null) {
            $select[] = "u.`$uWaCol` AS _u_wa";
        }
        $join[] = 'LEFT JOIN `users` u ON n.`user_id` = u.`id`';
    }
    if ($bKodeCol !== null) {
        $select[] = "b.`$bKodeCol` AS _b_kode";
        $join[]   = 'LEFT JOIN `bookings` b ON n.`booking_id` = b.`id`';
    }

    $where  = [];
    $params = [];

    if ($tabAktif === 'pengingat') {
        $where[] = "n.`tipe` = 'pengingat'";
    } elseif ($tabAktif === 'belum') {
        $where[] = 'n.`sudah_dibaca` = 0';
    }

    if ($kataCari !== '') {
        $lk = '%' . $kataCari . '%';
        $lp = ['n.`judul` LIKE ?', 'n.`pesan` LIKE ?'];
        $params[] = $lk;
        $params[] = $lk;
        if ($uNamaCol !== null) { $lp[] = "u.`$uNamaCol` LIKE ?"; $params[] = $lk; }
        if ($bKodeCol !== null) { $lp[] = "b.`$bKodeCol` LIKE ?"; $params[] = $lk; }
        $where[] = '(' . implode(' OR ', $lp) . ')';
    }

    $fromSql  = 'FROM `notifications` n ' . implode(' ', $join);
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
    $stmtCnt->execute($params);
    $totalCocok   = (int) $stmtCnt->fetchColumn();
    $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
    if ($halaman > $totalHalaman) {
        $halaman = $totalHalaman;
    }
    $offset = ($halaman - 1) * $perHalaman;

    $stmt = $pdo->prepare('SELECT ' . implode(', ', $select) . " $fromSql $whereSql ORDER BY n.`id` DESC LIMIT $perHalaman OFFSET $offset");
    $stmt->execute($params);

    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $nama = trim((string) ($r['_u_nama'] ?? '')) ?: ('User #' . ($r['user_id'] ?? '-'));
        $wa   = trim((string) ($r['_u_wa'] ?? ''));
        $pesan = (string) ($r['pesan'] ?? '');
        $daftarN[] = [
            'id'                => (int) $r['id'],
            'user_id'           => (int) ($r['user_id'] ?? 0),
            'nama'              => $nama,
            'wa'                => $wa,
            'wa_link'           => ps_wa_link($wa, "Halo {$nama}, pengingat dari bengkel Mekanika: {$pesan}"),
            'kode_booking'      => trim((string) ($r['_b_kode'] ?? '')),
            'tipe'              => (string) ($r['tipe'] ?? 'info'),
            'judul'             => (string) ($r['judul'] ?? '-'),
            'pesan'             => $pesan,
            'biaya_tambahan'    => $r['biaya_tambahan'] !== null ? (int) $r['biaya_tambahan'] : null,
            'status_konfirmasi' => (string) ($r['status_konfirmasi'] ?? ''),
            'sudah_dibaca'      => (int) ($r['sudah_dibaca'] ?? 0),
            'created_at'        => ps_tgl_jam($r['created_at'] ?? null),
        ];
    }
} catch (PDOException $ex) {
    $errorDb  = true;
    $errorDet = $ex->getMessage();
}

$flash = $_SESSION['notif_pengingat_service'] ?? null;
unset($_SESSION['notif_pengingat_service']);

$activeMenu   = 'pengingat_service';
$pageTitle    = 'Pengingat Servis';
$pageSubtitle = 'Kelola notifikasi & pengingat servis berkala pelanggan dari tabel notifications.';
$pageActions  = '<button type="button" id="btn-kirim-ps" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Kirim Pengingat</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.ps-modal {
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
  dialog.ps-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.ps-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= ps_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Gagal memuat tabel <code>notifications</code>.</p>
    <?php if ($errorDet !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= ps_e($errorDet) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <section aria-label="Ringkasan notifikasi" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Pengingat servis</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['pengingat'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Tipe pengingat</p>
    </div>
    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Belum dibaca</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--warn-text)]"><?= number_format($kpi['belum_dibaca'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Menunggu respon user</p>
    </div>
    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Konfirmasi biaya</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= number_format($kpi['konfirmasi'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Status pending</p>
    </div>
    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Total notifikasi</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh riwayat</p>
    </div>
  </section>

  <section class="mb-5 space-y-4">
    <nav aria-label="Filter notifikasi" class="overflow-x-auto border-b border-line">
      <ul class="flex min-w-max items-center gap-5">
        <?php foreach ($tabOpsi as $key => $label): ?>
          <?php $aktif = ($tabAktif === $key); ?>
          <li>
            <a
              href="<?= ps_e(ps_url(['tab' => $key, 'q' => $kataCari])) ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-2.5 text-[13px] font-semibold transition-colors duration-150 <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
            >
              <span><?= ps_e($label) ?></span>
              <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktif ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
                <?= $tabCount[$key] ?? 0 ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <form method="get" action="pengingat.php" class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
      <?php if ($tabAktif !== 'pengingat'): ?>
        <input type="hidden" name="tab" value="<?= ps_e($tabAktif) ?>">
      <?php endif; ?>
      <input
        type="search"
        name="q"
        value="<?= ps_e($kataCari) ?>"
        placeholder="Cari pelanggan, kode booking, judul, atau isi pesan"
        class="flex-1 rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Cari</button>
      <?php if ($kataCari !== ''): ?>
        <a href="<?= ps_e(ps_url(['tab' => $tabAktif])) ?>" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </form>
  </section>

  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarN): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada data notifikasi di tab ini</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Klik <strong>+ Kirim Pengingat</strong> untuk mengirim pengingat servis ke pelanggan.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Pelanggan &amp; Booking</th>
              <th scope="col" class="px-4 py-3">Judul &amp; Pesan</th>
              <th scope="col" class="px-4 py-3">Tipe &amp; Status</th>
              <th scope="col" class="px-4 py-3">Waktu</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarN as $n): ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= ps_e($n['nama']) ?></span>
                  <span class="num block text-[12px] text-muted">
                    <?= $n['kode_booking'] !== '' ? 'Booking ' . ps_e($n['kode_booking']) : 'User #' . $n['user_id'] ?>
                    <?= $n['wa'] !== '' ? ' · ' . ps_e($n['wa']) : '' ?>
                  </span>
                </td>
                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= ps_e($n['judul']) ?></span>
                  <span class="block text-[12px] text-muted"><?= ps_e($n['pesan']) ?></span>
                  <?php if ($n['biaya_tambahan'] !== null && $n['biaya_tambahan'] > 0): ?>
                    <span class="num mt-0.5 inline-block text-[11.5px] font-semibold text-accent">
                      Biaya tambahan: Rp<?= number_format($n['biaya_tambahan'], 0, ',', '.') ?>
                      <?= $n['status_konfirmasi'] !== '' ? ' (' . ps_e($n['status_konfirmasi']) . ')' : '' ?>
                    </span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-ink"><?= ps_e($n['tipe']) ?></span>
                  <span class="ml-1 inline-flex rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $n['sudah_dibaca'] === 1 ? 'bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'bg-[var(--warn-bg)] text-[var(--warn-text)]' ?>">
                    <?= $n['sudah_dibaca'] === 1 ? 'Dibaca' : 'Baru' ?>
                  </span>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap num text-[12px] text-muted"><?= ps_e($n['created_at']) ?></td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <?php if ($n['wa_link'] !== ''): ?>
                      <a href="<?= ps_e($n['wa_link']) ?>" target="_blank" rel="noopener noreferrer" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink">WA</a>
                    <?php endif; ?>
                    <?php if ($n['sudah_dibaca'] === 0): ?>
                      <form method="post" action="pengingat.php" class="inline">
                        <input type="hidden" name="csrf" value="<?= ps_e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="aksi" value="tandai_dibaca">
                        <input type="hidden" name="id" value="<?= $n['id'] ?>">
                        <button type="submit" class="rounded-md bg-[var(--accent)] px-2.5 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--accent-hover)]">Tandai Dibaca</button>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="pengingat.php" class="inline" onsubmit="return confirm('Hapus notifikasi ini?');">
                      <input type="hidden" name="csrf" value="<?= ps_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $n['id'] ?>">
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
            <a href="<?= ps_e(ps_url(['tab' => $tabAktif, 'q' => $kataCari, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= ps_e(ps_url(['tab' => $tabAktif, 'q' => $kataCari, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <dialog id="modal-ps" class="ps-modal" aria-labelledby="ps-judul">
    <form method="post" action="pengingat.php">
      <input type="hidden" name="csrf" value="<?= ps_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="kirim_pengingat">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="ps-judul" class="font-display text-[19px] font-bold text-ink">Kirim Pengingat Servis</h2>
        <button type="button" id="btn-tutup-ps" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="ps-user" class="mb-1 block text-[12.5px] font-semibold text-ink">Pelanggan</label>
            <select id="ps-user" name="user_id" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <option value="">-- Pilih user --</option>
              <?php foreach ($opsiUsers as $ou): ?>
                <option value="<?= (int) $ou['id'] ?>"><?= ps_e((string) ($ou['nama'] ?? '')) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="ps-booking" class="mb-1 block text-[12.5px] font-semibold text-ink">Booking (opsional)</label>
            <select id="ps-booking" name="booking_id" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <option value="">-- Tanpa booking --</option>
              <?php foreach ($opsiBookings as $ob): ?>
                <option value="<?= (int) $ob['id'] ?>"><?= ps_e((string) ($ob['kode'] ?? ('#' . $ob['id']))) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="ps-tipe" class="mb-1 block text-[12.5px] font-semibold text-ink">Tipe notifikasi</label>
            <select id="ps-tipe" name="tipe" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($opsiTipe as $ot): ?>
                <option value="<?= ps_e($ot) ?>" <?= $ot === 'pengingat' ? 'selected' : '' ?>><?= ps_e($ot) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label for="ps-biaya" class="mb-1 block text-[12.5px] font-semibold text-ink">Biaya tambahan (opsional)</label>
            <input id="ps-biaya" name="biaya_tambahan" type="number" min="0" step="500" placeholder="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div>
          <label for="ps-judul-inp" class="mb-1 block text-[12.5px] font-semibold text-ink">Judul</label>
          <input id="ps-judul-inp" name="judul" type="text" required maxlength="120" value="Jadwal Ganti Oli & Servis Rutin" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div>
          <label for="ps-pesan" class="mb-1 block text-[12.5px] font-semibold text-ink">Pesan</label>
          <textarea id="ps-pesan" name="pesan" rows="3" required placeholder="Motor Anda sudah waktunya servis berkala. Silakan booking jadwal di aplikasi." class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-ps" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Kirim</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-ps');
      document.getElementById('btn-kirim-ps')?.addEventListener('click', () => dlg.showModal());
      document.getElementById('btn-tutup-ps')?.addEventListener('click', () => dlg.close());
      document.getElementById('btn-batal-ps')?.addEventListener('click', () => dlg.close());
      dlg?.addEventListener('mousedown', ev => {
        if (ev.target !== dlg) return;
        const r = dlg.getBoundingClientRect();
        if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) dlg.close();
      });
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>