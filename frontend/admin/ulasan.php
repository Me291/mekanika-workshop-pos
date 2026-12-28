<?php
// frontend/admin/ulasan.php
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
        'pesan' => 'Halaman Ulasan hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function ul_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ul_cari_tabel(PDO $pdo, array $kandidat): ?string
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

function ul_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function ul_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ul_tgl_jam(?string $ts): string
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

function ul_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_ulasan'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function ul_url(array $params): string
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
    return 'ulasan.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$tabelUlasan = ul_cari_tabel($pdo, ['ulasan', 'reviews', 'review', 'ratings', 'rating_ulasan']);
$tabelUsr    = ul_cari_tabel($pdo, ['users', 'pelanggan']);
$tabelBkg    = ul_cari_tabel($pdo, ['bookings', 'booking']);

$ulCols  = $tabelUlasan !== null ? ul_kolom_tabel($pdo, $tabelUlasan) : [];
$usrCols = $tabelUsr !== null ? ul_kolom_tabel($pdo, $tabelUsr) : [];
$bkgCols = $tabelBkg !== null ? ul_kolom_tabel($pdo, $tabelBkg) : [];

$errorDb     = ($tabelUlasan === null || empty($ulCols));
$errorDetail = '';

$ulS = [
    'user_id'    => ul_pilih_kolom($ulCols, ['user_id', 'pelanggan_id', 'id_user']),
    'booking_id' => ul_pilih_kolom($ulCols, ['booking_id', 'id_booking']),
    'nama_tamu'  => ul_pilih_kolom($ulCols, ['nama_pelanggan', 'nama_customer', 'nama']),
    'rating'     => ul_pilih_kolom($ulCols, ['rating', 'bintang', 'nilai', 'stars']),
    'komentar'   => ul_pilih_kolom($ulCols, ['komentar', 'ulasan', 'pesan', 'review', 'catatan']),
    'balasan'    => ul_pilih_kolom($ulCols, ['balasan_admin', 'balasan', 'reply', 'respon_admin']),
    'dibalas_at' => ul_pilih_kolom($ulCols, ['dibalas_at', 'replied_at', 'tgl_balasan']),
    'tampil'     => ul_pilih_kolom($ulCols, ['is_published', 'is_visible', 'tampil', 'aktif']),
    'status'     => ul_pilih_kolom($ulCols, ['status', 'status_ulasan']),
    'created_at' => ul_pilih_kolom($ulCols, ['created_at', 'tanggal', 'tgl_ulasan']),
];

$usrS = [
    'nama' => ul_pilih_kolom($usrCols, ['nama', 'nama_lengkap', 'name']),
];
$bkgKodeCol = ul_pilih_kolom($bkgCols, ['kode_booking', 'no_booking', 'kode']);

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        ul_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: ulasan.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    $tblQ = '`' . str_replace('`', '``', $tabelUlasan) . '`';

    try {
        if ($aksi === 'balas') {
            $id      = (int) ($_POST['id'] ?? 0);
            $balasan = trim((string) ($_POST['balasan'] ?? ''));

            if ($id <= 0 || $balasan === '') {
                ul_flash_set('error', 'Isi balasan ulasan tidak boleh kosong.');
                header('Location: ulasan.php');
                exit;
            }
            if ($ulS['balasan'] === null) {
                ul_flash_set('error', 'Kolom balasan belum tersedia di tabel ulasan.');
                header('Location: ulasan.php');
                exit;
            }

            $set = ["`{$ulS['balasan']}` = ?"];
            $val = [$balasan];
            if ($ulS['dibalas_at'] !== null) {
                $set[] = "`{$ulS['dibalas_at']}` = NOW()";
            }
            $val[] = $id;
            $pdo->prepare("UPDATE $tblQ SET " . implode(', ', $set) . ' WHERE id = ?')->execute($val);
            ul_flash_set('ok', 'Balasan ulasan berhasil disimpan.');
        } elseif ($aksi === 'toggle_tampil') {
            $id      = (int) ($_POST['id'] ?? 0);
            $keTampil = (int) ($_POST['tampil'] ?? 1) === 1 ? 1 : 0;

            if ($id > 0) {
                if ($ulS['tampil'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$ulS['tampil']}` = ? WHERE id = ?")->execute([$keTampil, $id]);
                } elseif ($ulS['status'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$ulS['status']}` = ? WHERE id = ?")
                        ->execute([$keTampil ? 'Published' : 'Hidden', $id]);
                }
                ul_flash_set('ok', $keTampil ? 'Ulasan ditampilkan ke publik.' : 'Ulasan disembunyikan dari publik.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id > 0) {
                $pdo->prepare("DELETE FROM $tblQ WHERE id = ?")->execute([$id]);
                ul_flash_set('ok', 'Ulasan berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        ul_flash_set('error', 'Operasi gagal: ' . $ex->getMessage());
    }

    header('Location: ulasan.php');
    exit;
}

// ===== TAB, FILTER & KPI =====
$tabOpsi = [
    'semua'       => 'Semua',
    'tampil'      => 'Dipublikasikan',
    'tersembunyi' => 'Tersembunyi',
    'rendah'      => 'Rating <= 3',
];
$tabAktif = array_key_exists($_GET['tab'] ?? 'semua', $tabOpsi)
    ? (string) ($_GET['tab'] ?? 'semua')
    : 'semua';

$kataCari    = trim((string) ($_GET['q'] ?? ''));
$ratingFilt  = (int) ($_GET['rating'] ?? 0);
if ($ratingFilt < 1 || $ratingFilt > 5) {
    $ratingFilt = 0;
}
$perHalaman   = 15;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi = [
    'total'       => 0,
    'rata_rating' => 0.0,
    'tampil'      => 0,
    'rendah'      => 0,
];
$tabCount     = array_fill_keys(array_keys($tabOpsi), 0);
$daftarUlasan = [];

if (!$errorDb) {
    try {
        $tblQ = '`' . str_replace('`', '``', $tabelUlasan) . '`';
        $rowsAll = $pdo->query("SELECT * FROM $tblQ")->fetchAll(PDO::FETCH_ASSOC);

        $sumRating = 0;
        $cntRating = 0;
        foreach ($rowsAll as $ra) {
            $kpi['total']++;
            $tabCount['semua']++;

            $rt = $ulS['rating'] !== null ? (int) ($ra[$ulS['rating']] ?? 0) : 0;
            if ($rt > 0) {
                $sumRating += $rt;
                $cntRating++;
                if ($rt <= 3) {
                    $kpi['rendah']++;
                    $tabCount['rendah']++;
                }
            }

            $isTampil = true;
            if ($ulS['tampil'] !== null) {
                $isTampil = (int) ($ra[$ulS['tampil']] ?? 1) === 1;
            } elseif ($ulS['status'] !== null) {
                $st = strtolower(trim((string) ($ra[$ulS['status']] ?? 'published')));
                $isTampil = !in_array($st, ['hidden', 'sembunyi', 'draft', 'arsip'], true);
            }

            if ($isTampil) {
                $kpi['tampil']++;
                $tabCount['tampil']++;
            } else {
                $tabCount['tersembunyi']++;
            }
        }
        $kpi['rata_rating'] = $cntRating > 0 ? round($sumRating / $cntRating, 1) : 0.0;

        $select = ['u_tbl.*'];
        $join   = [];
        if ($tabelUsr !== null && $ulS['user_id'] !== null && $usrS['nama'] !== null) {
            $uQ = '`' . str_replace('`', '``', $tabelUsr) . '`';
            $select[] = "usr.`{$usrS['nama']}` AS _u_nama";
            $join[]   = "LEFT JOIN $uQ usr ON u_tbl.`{$ulS['user_id']}` = usr.id";
        }
        if ($tabelBkg !== null && $ulS['booking_id'] !== null && $bkgKodeCol !== null) {
            $bQ = '`' . str_replace('`', '``', $tabelBkg) . '`';
            $select[] = "bkg.`$bkgKodeCol` AS _b_kode";
            $join[]   = "LEFT JOIN $bQ bkg ON u_tbl.`{$ulS['booking_id']}` = bkg.id";
        }

        $where  = [];
        $params = [];

        if ($tabAktif === 'tampil') {
            if ($ulS['tampil'] !== null) {
                $where[] = "u_tbl.`{$ulS['tampil']}` = 1";
            } elseif ($ulS['status'] !== null) {
                $where[] = "LOWER(u_tbl.`{$ulS['status']}`) NOT IN ('hidden','sembunyi','draft','arsip')";
            }
        } elseif ($tabAktif === 'tersembunyi') {
            if ($ulS['tampil'] !== null) {
                $where[] = "u_tbl.`{$ulS['tampil']}` = 0";
            } elseif ($ulS['status'] !== null) {
                $where[] = "LOWER(u_tbl.`{$ulS['status']}`) IN ('hidden','sembunyi','draft','arsip')";
            }
        } elseif ($tabAktif === 'rendah' && $ulS['rating'] !== null) {
            $where[] = "u_tbl.`{$ulS['rating']}` <= 3";
        }

        if ($ratingFilt > 0 && $ulS['rating'] !== null) {
            $where[]  = "u_tbl.`{$ulS['rating']}` = ?";
            $params[] = $ratingFilt;
        }

        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($ulS['komentar'] !== null)  { $lp[] = "u_tbl.`{$ulS['komentar']}` LIKE ?";  $params[] = $lk; }
            if ($ulS['nama_tamu'] !== null) { $lp[] = "u_tbl.`{$ulS['nama_tamu']}` LIKE ?"; $params[] = $lk; }
            if ($tabelUsr !== null && $ulS['user_id'] !== null && $usrS['nama'] !== null) {
                $lp[] = "usr.`{$usrS['nama']}` LIKE ?"; $params[] = $lk;
            }
            if ($tabelBkg !== null && $ulS['booking_id'] !== null && $bkgKodeCol !== null) {
                $lp[] = "bkg.`$bkgKodeCol` LIKE ?"; $params[] = $lk;
            }
            if ($lp) {
                $where[] = '(' . implode(' OR ', $lp) . ')';
            }
        }

        $fromSql  = "FROM $tblQ u_tbl " . implode(' ', $join);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
        $stmtCnt->execute($params);
        $totalCocok   = (int) $stmtCnt->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
        if ($halaman > $totalHalaman) {
            $halaman = $totalHalaman;
        }
        $offset = ($halaman - 1) * $perHalaman;

        $stmt = $pdo->prepare('SELECT ' . implode(', ', $select) . " $fromSql $whereSql ORDER BY u_tbl.id DESC LIMIT $perHalaman OFFSET $offset");
        $stmt->execute($params);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $nama = trim((string) ($r['_u_nama'] ?? ''));
            if ($nama === '' && $ulS['nama_tamu'] !== null) { $nama = trim((string) ($r[$ulS['nama_tamu']] ?? '')); }
            if ($nama === '') { $nama = 'Pelanggan Umum'; }

            $isTampil = true;
            if ($ulS['tampil'] !== null) {
                $isTampil = (int) ($r[$ulS['tampil']] ?? 1) === 1;
            } elseif ($ulS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$ulS['status']] ?? 'published')));
                $isTampil = !in_array($st, ['hidden', 'sembunyi', 'draft', 'arsip'], true);
            }

            $daftarUlasan[] = [
                'id'           => (int) $r['id'],
                'nama'         => $nama,
                'kode_booking' => trim((string) ($r['_b_kode'] ?? '')),
                'rating'       => $ulS['rating'] !== null ? max(0, min(5, (int) ($r[$ulS['rating']] ?? 0))) : 0,
                'komentar'     => $ulS['komentar'] !== null ? (string) ($r[$ulS['komentar']] ?? '') : '',
                'balasan'      => $ulS['balasan'] !== null ? (string) ($r[$ulS['balasan']] ?? '') : '',
                'tampil'       => $isTampil ? 1 : 0,
                'waktu'        => $ulS['created_at'] !== null ? ul_tgl_jam($r[$ulS['created_at']] ?? null) : '-',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_ulasan'] ?? null;
unset($_SESSION['notif_ulasan']);

$activeMenu   = 'ulasan';
$pageTitle    = 'Ulasan Pelanggan';
$pageSubtitle = 'Moderasi rating servis, publikasi testimoni, dan balasan admin bengkel.';
$pageActions  = '';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.ul-modal {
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
  dialog.ul-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.ul-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= ul_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel ulasan (<code>ulasan</code> / <code>reviews</code>) belum ditemukan.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= ul_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan ulasan" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Rating rata-rata</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['rata_rating'], 1, '.', ',') ?> <span class="text-[15px] font-semibold text-muted">/ 5.0</span></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Dari <?= number_format($kpi['total'], 0, ',', '.') ?> ulasan</p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Dipublikasikan</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]"><?= number_format($kpi['tampil'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Tampil di halaman utama</p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Rating rendah (&le; 3)</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--warn-text)]"><?= number_format($kpi['rendah'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Perlu evaluasi layanan</p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Total ulasan</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= number_format($kpi['total'], 0, ',', '.') ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh catatan masuk</p>
    </div>
  </section>

  <!-- ===== TAB & FILTER ===== -->
  <section class="mb-5 space-y-4">
    <nav aria-label="Filter status ulasan" class="overflow-x-auto border-b border-line">
      <ul class="flex min-w-max items-center gap-5">
        <?php foreach ($tabOpsi as $key => $label): ?>
          <?php $aktif = ($tabAktif === $key); ?>
          <li>
            <a
              href="<?= ul_e(ul_url(['tab' => $key, 'q' => $kataCari, 'rating' => $ratingFilt ?: ''])) ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-2.5 text-[13px] font-semibold transition-colors duration-150 <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
            >
              <span><?= ul_e($label) ?></span>
              <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktif ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
                <?= $tabCount[$key] ?? 0 ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <form method="get" action="ulasan.php" class="flex flex-col gap-2.5 sm:flex-row sm:items-center">
      <?php if ($tabAktif !== 'semua'): ?>
        <input type="hidden" name="tab" value="<?= ul_e($tabAktif) ?>">
      <?php endif; ?>
      <input
        type="search"
        name="q"
        value="<?= ul_e($kataCari) ?>"
        placeholder="Cari nama pelanggan, kode booking, atau isi komentar"
        class="flex-1 rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
      >
      <select name="rating" aria-label="Filter bintang" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <option value="">Semua bintang</option>
        <?php for ($b = 5; $b >= 1; $b--): ?>
          <option value="<?= $b ?>" <?= $ratingFilt === $b ? 'selected' : '' ?>><?= $b ?> Bintang</option>
        <?php endfor; ?>
      </select>
      <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
      <?php if ($kataCari !== '' || $ratingFilt > 0): ?>
        <a href="<?= ul_e(ul_url(['tab' => $tabAktif])) ?>" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </form>
  </section>

  <!-- ===== TABEL ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarUlasan): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">Belum ada ulasan di tab ini</p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Ulasan yang dikirim pelanggan setelah servis selesai akan tampil di sini.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Pelanggan &amp; Waktu</th>
              <th scope="col" class="px-4 py-3">Rating</th>
              <th scope="col" class="px-4 py-3">Ulasan &amp; Balasan</th>
              <th scope="col" class="px-4 py-3">Visibilitas</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarUlasan as $ul): ?>
              <?php $jsonUl = json_encode($ul, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="block font-semibold text-ink"><?= ul_e($ul['nama']) ?></span>
                  <span class="num block text-[11.5px] text-muted">
                    <?= $ul['kode_booking'] !== '' ? 'Booking ' . ul_e($ul['kode_booking']) . ' · ' : '' ?><?= ul_e($ul['waktu']) ?>
                  </span>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap num font-semibold <?= $ul['rating'] <= 3 && $ul['rating'] > 0 ? 'text-[var(--warn-text)]' : 'text-ink' ?>">
                  <?= $ul['rating'] > 0 ? str_repeat('★', $ul['rating']) . str_repeat('☆', 5 - $ul['rating']) . ' (' . $ul['rating'] . ')' : '-' ?>
                </td>
                <td class="px-4 py-3.5">
                  <p class="text-ink"><?= $ul['komentar'] !== '' ? ul_e($ul['komentar']) : '-' ?></p>
                  <?php if ($ul['balasan'] !== ''): ?>
                    <p class="mt-1.5 rounded-md bg-subtle px-2.5 py-1.5 text-[12px] text-ink-soft">
                      <strong class="text-ink">Balasan admin:</strong> <?= ul_e($ul['balasan']) ?>
                    </p>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <?php if ($ul['tampil'] === 1): ?>
                    <span class="inline-flex rounded-full bg-[var(--ok-bg)] px-2.5 py-1 text-[11.5px] font-semibold text-[var(--ok-text)]">Dipublikasikan</span>
                  <?php else: ?>
                    <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-muted">Tersembunyi</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <?php if ($ulS['balasan'] !== null): ?>
                      <button
                        type="button"
                        data-balas-ul
                        data-ul="<?= ul_e((string) $jsonUl) ?>"
                        class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                      ><?= $ul['balasan'] !== '' ? 'Edit Balasan' : 'Balas' ?></button>
                    <?php endif; ?>
                    <?php if ($ulS['tampil'] !== null || $ulS['status'] !== null): ?>
                      <form method="post" action="ulasan.php" class="inline">
                        <input type="hidden" name="csrf" value="<?= ul_e($_SESSION['csrf']) ?>">
                        <input type="hidden" name="aksi" value="toggle_tampil">
                        <input type="hidden" name="id" value="<?= $ul['id'] ?>">
                        <input type="hidden" name="tampil" value="<?= $ul['tampil'] === 1 ? 0 : 1 ?>">
                        <button type="submit" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-muted hover:text-ink">
                          <?= $ul['tampil'] === 1 ? 'Sembunyikan' : 'Publikasikan' ?>
                        </button>
                      </form>
                    <?php endif; ?>
                    <form method="post" action="ulasan.php" class="inline" onsubmit="return confirm('Hapus ulasan ini?');">
                      <input type="hidden" name="csrf" value="<?= ul_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $ul['id'] ?>">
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
            <a href="<?= ul_e(ul_url(['tab' => $tabAktif, 'q' => $kataCari, 'rating' => $ratingFilt ?: '', 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= ul_e(ul_url(['tab' => $tabAktif, 'q' => $kataCari, 'rating' => $ratingFilt ?: '', 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL BALAS ULASAN -->
  <dialog id="modal-balas-ul" class="ul-modal" aria-labelledby="ul-judul">
    <form method="post" action="ulasan.php">
      <input type="hidden" name="csrf" value="<?= ul_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="balas">
      <input type="hidden" name="id" id="ul-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="ul-judul" class="font-display text-[19px] font-bold text-ink">Balas Ulasan</h2>
          <p id="ul-sub" class="mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" id="btn-tutup-ul" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <p id="ul-komentar-preview" class="mb-4 rounded-lg bg-canvas p-3 text-[13px] text-ink-soft"></p>

      <div>
        <label for="ul-balasan" class="mb-1 block text-[12.5px] font-semibold text-ink">Balasan bengkel</label>
        <textarea id="ul-balasan" name="balasan" rows="3" required maxlength="500" placeholder="Terima kasih atas ulasannya, kami siap melayani kembali." class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-ul" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan Balasan</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-balas-ul');
      document.getElementById('btn-tutup-ul')?.addEventListener('click', () => dlg.close());
      document.getElementById('btn-batal-ul')?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-balas-ul]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.ul); } catch { return; }
        document.getElementById('ul-id').value = d.id;
        document.getElementById('ul-sub').textContent = `${d.nama} · Rating ${d.rating}/5`;
        document.getElementById('ul-komentar-preview').textContent = d.komentar || '(Tanpa komentar)';
        document.getElementById('ul-balasan').value = d.balasan || '';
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