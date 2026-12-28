<?php
// frontend/admin/booking.php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php?error=akses');
    exit;
}

$adminRoleCek = (string) ($_SESSION['admin_role'] ?? 'admin');
if (!in_array($adminRoleCek, ['superadmin', 'admin'], true)) {
    $_SESSION['notif_android'] = [
        'tipe'  => 'error',
        'pesan' => 'Halaman Booking Masuk hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function bk_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function bk_tabel_kolom(PDO $pdo, string $tabel): array
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$tabel]);
        if (!$stmt->fetchColumn()) {
            return [];
        }
        return $pdo->query("SHOW COLUMNS FROM `$tabel`")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        return [];
    }
}

function bk_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function bk_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function bk_tgl(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($tgl, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return bk_e($tgl);
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function bk_tgl_jam(?string $ts): string
{
    if (empty($ts)) {
        return '-';
    }
    $t = strtotime($ts);
    if (!$t) {
        return '-';
    }
    return bk_tgl(date('Y-m-d', $t)) . ', ' . date('H:i', $t);
}

function bk_rupiah(int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function bk_wa_url(string $hp, string $pesan): string
{
    $digit = preg_replace('/\D+/', '', $hp) ?? '';
    if (strlen($digit) < 9) {
        return '';
    }
    if (str_starts_with($digit, '0')) {
        $digit = '62' . substr($digit, 1);
    } elseif (str_starts_with($digit, '8')) {
        $digit = '62' . $digit;
    }
    return 'https://wa.me/' . $digit . '?text=' . rawurlencode($pesan);
}

function bk_status_kelas(string $status): string
{
    $low = strtolower(trim($status));
    if (str_contains($low, 'selesai')) {
        return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
    }
    if (str_contains($low, 'menunggu sparepart') || str_contains($low, 'menunggu')) {
        return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
    }
    if (str_contains($low, 'dikonfirmasi') || str_contains($low, 'dikerjakan')) {
        return 'bg-[var(--accent-soft)] text-[var(--accent-text)]';
    }
    if (str_contains($low, 'batal') || str_contains($low, 'tolak')) {
        return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
    }
    return 'bg-subtle text-muted';
}

function bk_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'tab' && $v === 'menunggu') {
            continue;
        }
        if ($k === 'sort' && $v === 'terbaru') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'booking.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI ENUM STATUS & KOLOM TABEL RELASI =====
$hariIni = date('Y-m-d');

$metaBookings = bk_tabel_kolom($pdo, 'bookings');
$statusOpsi   = ['Menunggu', 'Dikerjakan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan'];
foreach ($metaBookings as $r) {
    if (($r['Field'] ?? '') === 'status') {
        $parsed = bk_parse_enum((string) ($r['Type'] ?? ''));
        if ($parsed) {
            $statusOpsi = $parsed;
        }
    }
}

$statusTerimaDefault = 'Dikerjakan';
foreach ($statusOpsi as $o) {
    if (strcasecmp($o, 'Dikonfirmasi') === 0) {
        $statusTerimaDefault = $o;
        break;
    }
}

// Deteksi kolom tabel users
$uCols    = array_column(bk_tabel_kolom($pdo, 'users'), 'Field');
$uNamaCol = bk_pilih_kolom($uCols, ['nama', 'nama_lengkap', 'name']);
$uWaCol   = bk_pilih_kolom($uCols, ['whatsapp', 'no_hp', 'no_telpon', 'telepon', 'hp']);
$bisaJoinUser = ($uNamaCol !== null);

// Deteksi kolom tabel motors
$mCols    = array_column(bk_tabel_kolom($pdo, 'motors'), 'Field');
$mUserCol = bk_pilih_kolom($mCols, ['user_id', 'pelanggan_id', 'id_user']);
$mMerkCol = bk_pilih_kolom($mCols, ['merk', 'merek']);
$mTipeCol = bk_pilih_kolom($mCols, ['tipe', 'model', 'nama_motor', 'jenis_motor']);
$mPlatCol = bk_pilih_kolom($mCols, ['plat_nomor', 'no_polisi', 'nopol', 'plat']);
$bisaJoinMotor = !empty($mCols);

// ===== TAB, FILTER, URUTAN & PAGINASI =====
$tabOpsi = [
    'menunggu'    => 'Menunggu',
    'hari_ini'    => 'Hari ini',
    'akan_datang' => 'Akan datang',
    'diproses'    => 'Dikerjakan',
    'dibatalkan'  => 'Dibatalkan',
    'semua'       => 'Semua',
];

$tabAktif = array_key_exists($_GET['tab'] ?? 'menunggu', $tabOpsi)
    ? (string) ($_GET['tab'] ?? 'menunggu')
    : 'menunggu';
$kataCari  = trim((string) ($_GET['q'] ?? ''));
$tglFilter = trim((string) ($_GET['tanggal'] ?? ''));
if ($tglFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglFilter)) {
    $tglFilter = '';
}

$sortOpsi = [
    'terbaru'         => 'Terbaru masuk',
    'jadwal_terdekat' => 'Jadwal terdekat',
    'kode'            => 'Kode booking',
];
$sortAktif = array_key_exists($_GET['sort'] ?? 'terbaru', $sortOpsi)
    ? (string) ($_GET['sort'] ?? 'terbaru')
    : 'terbaru';

$perHalaman = 12;
$halaman    = max(1, (int) ($_GET['page'] ?? 1));

$kpi = [
    'menunggu'    => 0,
    'hari_ini'    => 0,
    'akan_datang' => 0,
    'slot_bentrok' => 0,
];
$tabCount        = array_fill_keys(array_keys($tabOpsi), 0);
$slotMap         = [];
$barisData       = [];
$totalCocok      = 0;
$totalHalaman    = 1;
$daftarMekanik   = [];
$daftarPelanggan = [];
$daftarMotor     = [];
$errorDb         = false;

try {
    // KPI & hitungan tab dalam satu query ringan
    $stmtKpi = $pdo->prepare("
        SELECT
            COUNT(*) AS jml_semua,
            SUM(status = 'Menunggu') AS jml_menunggu,
            SUM(tanggal = ? AND status <> 'Dibatalkan') AS jml_hari_ini,
            SUM(tanggal > ? AND status <> 'Dibatalkan') AS jml_akan_datang,
            SUM(status IN ('Dikonfirmasi', 'Dikerjakan', 'Menunggu Sparepart')) AS jml_diproses,
            SUM(status = 'Dibatalkan') AS jml_batal
        FROM bookings
    ");
    $stmtKpi->execute([$hariIni, $hariIni]);
    $rk = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: [];

    $kpi['menunggu']         = (int) ($rk['jml_menunggu'] ?? 0);
    $kpi['hari_ini']         = (int) ($rk['jml_hari_ini'] ?? 0);
    $kpi['akan_datang']      = (int) ($rk['jml_akan_datang'] ?? 0);
    $tabCount['menunggu']    = $kpi['menunggu'];
    $tabCount['hari_ini']    = $kpi['hari_ini'];
    $tabCount['akan_datang'] = $kpi['akan_datang'];
    $tabCount['diproses']    = (int) ($rk['jml_diproses'] ?? 0);
    $tabCount['dibatalkan']  = (int) ($rk['jml_batal'] ?? 0);
    $tabCount['semua']       = (int) ($rk['jml_semua'] ?? 0);

    // Peta kepadatan slot tanggal + jam (untuk deteksi bentrok di booking aktif)
    $stmtSlot = $pdo->query("
        SELECT tanggal, jam, COUNT(*) AS jml
        FROM bookings
        WHERE status IN ('Menunggu', 'Dikerjakan', 'Menunggu Sparepart')
        GROUP BY tanggal, jam
    ");
    foreach ($stmtSlot->fetchAll(PDO::FETCH_ASSOC) as $sr) {
        $keySlot           = $sr['tanggal'] . '|' . $sr['jam'];
        $jmlSlot           = (int) $sr['jml'];
        $slotMap[$keySlot] = $jmlSlot;
        if ($jmlSlot >= 2) {
            $kpi['slot_bentrok']++;
        }
    }

    // SELECT + JOIN aman
    $selectParts = ['b.*'];
    $joinParts   = [];

    if ($bisaJoinUser) {
        $selectParts[] = "u.`$uNamaCol` AS _u_nama";
        if ($uWaCol !== null) {
            $selectParts[] = "u.`$uWaCol` AS _u_wa";
        }
        $joinParts[] = 'LEFT JOIN users u ON b.user_id = u.id';
    }

    if ($bisaJoinMotor) {
        if ($mMerkCol !== null) {
            $selectParts[] = "m.`$mMerkCol` AS _m_merk";
        }
        if ($mTipeCol !== null) {
            $selectParts[] = "m.`$mTipeCol` AS _m_tipe";
        }
        if ($mPlatCol !== null) {
            $selectParts[] = "m.`$mPlatCol` AS _m_plat";
        }
        $joinParts[] = 'LEFT JOIN motors m ON b.motor_id = m.id';
    }

    $where  = [];
    $params = [];

    if ($tabAktif === 'menunggu') {
        $where[] = "b.status = 'Menunggu'";
    } elseif ($tabAktif === 'hari_ini') {
        $where[]  = "b.tanggal = ? AND b.status <> 'Dibatalkan'";
        $params[] = $hariIni;
    } elseif ($tabAktif === 'akan_datang') {
        $where[]  = "b.tanggal > ? AND b.status <> 'Dibatalkan'";
        $params[] = $hariIni;
    } elseif ($tabAktif === 'diproses') {
        $where[] = "b.status IN ('Dikonfirmasi', 'Dikerjakan', 'Menunggu Sparepart')";
    } elseif ($tabAktif === 'dibatalkan') {
        $where[] = "b.status = 'Dibatalkan'";
    }

    if ($tglFilter !== '') {
        $where[]  = 'b.tanggal = ?';
        $params[] = $tglFilter;
    }

    if ($kataCari !== '') {
        $likeVal   = '%' . $kataCari . '%';
        $likeParts = [
            'b.kode_booking LIKE ?',
            'b.layanan LIKE ?',
            'b.keluhan LIKE ?',
            'b.nama_mekanik LIKE ?',
        ];
        array_push($params, $likeVal, $likeVal, $likeVal, $likeVal);

        if ($bisaJoinUser) {
            $likeParts[] = "u.`$uNamaCol` LIKE ?";
            $params[]    = $likeVal;
            if ($uWaCol !== null) {
                $likeParts[] = "u.`$uWaCol` LIKE ?";
                $params[]    = $likeVal;
            }
        }
        if ($bisaJoinMotor) {
            if ($mPlatCol !== null) {
                $likeParts[] = "m.`$mPlatCol` LIKE ?";
                $params[]    = $likeVal;
            }
            if ($mTipeCol !== null) {
                $likeParts[] = "m.`$mTipeCol` LIKE ?";
                $params[]    = $likeVal;
            }
            if ($mMerkCol !== null) {
                $likeParts[] = "m.`$mMerkCol` LIKE ?";
                $params[]    = $likeVal;
            }
        }
        $where[] = '(' . implode(' OR ', $likeParts) . ')';
    }

    $fromSql  = 'FROM bookings b ' . implode(' ', $joinParts);
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

    $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
    $stmtCnt->execute($params);
    $totalCocok   = (int) $stmtCnt->fetchColumn();
    $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
    if ($halaman > $totalHalaman) {
        $halaman = $totalHalaman;
    }
    $offset = ($halaman - 1) * $perHalaman;

    if ($sortAktif === 'jadwal_terdekat') {
        $orderSql = 'b.tanggal ASC, b.jam ASC, b.id ASC';
    } elseif ($sortAktif === 'kode') {
        $orderSql = 'b.kode_booking ASC, b.id DESC';
    } else {
        $orderSql = 'b.created_at DESC, b.id DESC';
    }

    $selectSql = implode(', ', $selectParts);
    $stmtData  = $pdo->prepare("SELECT $selectSql $fromSql $whereSql ORDER BY $orderSql LIMIT $perHalaman OFFSET $offset");
    $stmtData->execute($params);

    foreach ($stmtData->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $id       = (int) $r['id'];
        $kode     = (string) $r['kode_booking'];
        $nama     = trim((string) ($r['_u_nama'] ?? ('User #' . $r['user_id'])));
        $wa       = trim((string) ($r['_u_wa'] ?? ''));
        $motorStr = trim(((string) ($r['_m_merk'] ?? '')) . ' ' . ((string) ($r['_m_tipe'] ?? '')));
        $plat     = strtoupper(trim((string) ($r['_m_plat'] ?? '')));
        $tglRaw   = (string) $r['tanggal'];
        $jamRaw   = substr(trim((string) $r['jam']), 0, 5);
        $status   = (string) $r['status'];
        $est      = (int) ($r['estimasi_harga'] ?? 0);
        $tam      = (int) ($r['biaya_tambahan'] ?? 0);
        $total    = $est + $tam;
        $aktifSlot = in_array($status, ['Menunggu', 'Dikerjakan', 'Menunggu Sparepart'], true);
        $slotJml   = $aktifSlot ? ($slotMap[$tglRaw . '|' . $jamRaw] ?? 1) : 0;

        $waPesan = "Halo $nama, terkait booking servis $kode di Bengkel Mekanika jadwal "
            . bk_tgl($tglRaw) . " pukul $jamRaw (status: $status).";

        $barisData[] = [
            'id'              => $id,
            'kode'            => $kode,
            'nama'            => $nama,
            'wa'              => $wa,
            'wa_url'          => bk_wa_url($wa, $waPesan),
            'motor'           => $motorStr !== '' ? $motorStr : ('Motor #' . $r['motor_id']),
            'plat'            => $plat,
            'layanan'         => trim((string) $r['layanan']),
            'keluhan'         => trim((string) ($r['keluhan'] ?? '')),
            'tanggal_raw'     => $tglRaw,
            'tanggal_teks'    => bk_tgl($tglRaw),
            'jam'             => $jamRaw,
            'slot_jml'        => $slotJml,
            'bentrok'         => $slotJml >= 2,
            'nama_mekanik'    => trim((string) ($r['nama_mekanik'] ?? '')),
            'catatan_mekanik' => trim((string) ($r['catatan_mekanik'] ?? '')),
            'estimasi_harga'  => $est,
            'biaya_tambahan'  => $tam,
            'total_estimasi'  => $total,
            'estimasi_teks'   => bk_rupiah($est),
            'tambahan_teks'   => bk_rupiah($tam),
            'total_teks'      => bk_rupiah($total),
            'status'          => $status,
            'is_menunggu'     => strcasecmp($status, 'Menunggu') === 0,
            'is_diproses'     => in_array($status, ['Dikonfirmasi', 'Dikerjakan', 'Menunggu Sparepart'], true),
            'is_selesai'      => strcasecmp($status, 'Selesai') === 0,
            'is_batal'        => strcasecmp($status, 'Dibatalkan') === 0,
            'dibuat_teks'     => bk_tgl_jam($r['created_at'] ?? null),
        ];
    }

    // Saran nama mekanik dari tabel admin + riwayat bookings
    $aCols    = array_column(bk_tabel_kolom($pdo, 'admin'), 'Field');
    $aNamaCol = bk_pilih_kolom($aCols, ['nama', 'nama_lengkap']);
    if ($aNamaCol !== null) {
        if (in_array('role', $aCols, true)) {
            $stmtM = $pdo->query("SELECT `$aNamaCol` FROM admin WHERE LOWER(role) = 'mekanik' ORDER BY `$aNamaCol` ASC");
            $daftarMekanik = array_merge($daftarMekanik, $stmtM->fetchAll(PDO::FETCH_COLUMN));
        } elseif (in_array('bagian', $aCols, true)) {
            $stmtM = $pdo->query("SELECT `$aNamaCol` FROM admin WHERE LOWER(bagian) LIKE '%mekanik%' ORDER BY `$aNamaCol` ASC");
            $daftarMekanik = array_merge($daftarMekanik, $stmtM->fetchAll(PDO::FETCH_COLUMN));
        }
    }
    $stmtMb = $pdo->query("SELECT DISTINCT nama_mekanik FROM bookings WHERE nama_mekanik IS NOT NULL AND nama_mekanik <> '' ORDER BY nama_mekanik ASC");
    $daftarMekanik = array_values(array_unique(array_filter(array_map('trim', array_merge($daftarMekanik, $stmtMb->fetchAll(PDO::FETCH_COLUMN))))));

    // Data pelanggan & motor untuk modal Tambah Booking Manual
    if ($bisaJoinUser) {
        $selU = "id, `$uNamaCol` AS nama" . ($uWaCol !== null ? ", `$uWaCol` AS wa" : '');
        $daftarPelanggan = $pdo->query("SELECT $selU FROM users ORDER BY `$uNamaCol` ASC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
    }
    if ($bisaJoinMotor && $mUserCol !== null) {
        $selM = "id, `$mUserCol` AS user_id"
            . ($mMerkCol !== null ? ", `$mMerkCol` AS merk" : ", '' AS merk")
            . ($mTipeCol !== null ? ", `$mTipeCol` AS tipe" : ", '' AS tipe")
            . ($mPlatCol !== null ? ", `$mPlatCol` AS plat" : ", '' AS plat");
        foreach ($pdo->query("SELECT $selM FROM motors ORDER BY id DESC LIMIT 600")->fetchAll(PDO::FETCH_ASSOC) as $mt) {
            $labelM = trim(((string) $mt['merk']) . ' ' . ((string) $mt['tipe']));
            if ($labelM === '') {
                $labelM = 'Motor #' . $mt['id'];
            }
            if (!empty($mt['plat'])) {
                $labelM .= ' - ' . strtoupper((string) $mt['plat']);
            }
            $daftarMotor[] = [
                'id'      => (int) $mt['id'],
                'user_id' => (int) $mt['user_id'],
                'label'   => $labelM,
            ];
        }
    }
} catch (PDOException $ex) {
    $errorDb = true;
}

$adaFilter = ($kataCari !== '' || $tglFilter !== '' || $sortAktif !== 'terbaru');
$slotWaktuSaran = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];

// ===== KONFIGURASI SIDEBAR =====
$activeMenu   = 'booking';
$pageTitle    = 'Booking Masuk';
$pageSubtitle = 'Terima permintaan masuk, cek bentrok slot jadwal, atur ulang jam, atau catat booking manual.';
$pageActions  = '<a href="servis.php" class="inline-flex items-center justify-center rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Buka Antrean &amp; Servis</a>';
if (!$errorDb) {
    $pageActions .= '<button type="button" data-buka-tambah class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Tambah Booking</button>';
}

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.bk-modal {
    margin: auto;
    width: min(560px, calc(100% - 28px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.22);
  }

  dialog.bk-modal[open] {
    animation: bkModalIn 190ms var(--ease);
  }

  dialog.bk-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }

  body:has(dialog.bk-modal[open]) {
    overflow: hidden;
  }

  @keyframes bkModalIn {
    from {
      opacity: 0;
      transform: translateY(8px) scale(0.985);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }
</style>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    Data booking belum dapat dimuat. Pastikan koneksi database <code>mekanika_db</code> berjalan dan tabel <code>bookings</code> tersedia.
  </div>
<?php else: ?>

  <!-- RINGKASAN KPI -->
  <section aria-label="Ringkasan jadwal booking" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Perlu konfirmasi</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none <?= $kpi['menunggu'] > 0 ? 'text-accent' : 'text-ink' ?>">
        <?= number_format($kpi['menunggu'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Status menunggu</p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Jadwal hari ini</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink">
        <?= number_format($kpi['hari_ini'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted"><?= bk_e(bk_tgl($hariIni)) ?></p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Akan datang</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink">
        <?= number_format($kpi['akan_datang'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Setelah hari ini</p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Slot bentrok</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none <?= $kpi['slot_bentrok'] > 0 ? 'text-[var(--warn-text)]' : 'text-ink' ?>">
        <?= number_format($kpi['slot_bentrok'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Jam dengan 2+ booking</p>
    </div>
  </section>

  <!-- TAB STATUS & FILTER -->
  <section class="mb-5 space-y-4">
    <nav aria-label="Filter booking" class="overflow-x-auto border-b border-line">
      <ul class="flex min-w-max items-center gap-5">
        <?php foreach ($tabOpsi as $key => $label): ?>
          <?php
          $aktif = ($tabAktif === $key);
          $href  = bk_url(['tab' => $key, 'q' => $kataCari, 'tanggal' => $tglFilter, 'sort' => $sortAktif]);
          ?>
          <li>
            <a
              href="<?= bk_e($href) ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-2.5 text-[13px] font-semibold transition-colors duration-150 <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
            >
              <span><?= bk_e($label) ?></span>
              <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktif ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
                <?= $tabCount[$key] ?? 0 ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <form method="get" action="booking.php" class="flex flex-col gap-2.5 lg:flex-row lg:items-center">
      <?php if ($tabAktif !== 'menunggu'): ?>
        <input type="hidden" name="tab" value="<?= bk_e($tabAktif) ?>">
      <?php endif; ?>

      <div class="relative flex-1">
        <label for="cari-booking" class="sr-only">Cari booking</label>
        <svg aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-3 my-auto h-4 w-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
        </svg>
        <input
          id="cari-booking"
          type="search"
          name="q"
          value="<?= bk_e($kataCari) ?>"
          placeholder="Cari kode booking, pelanggan, plat nomor, atau layanan"
          class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
        >
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <label for="filter-tgl" class="sr-only">Filter tanggal</label>
        <input
          id="filter-tgl"
          type="date"
          name="tanggal"
          value="<?= bk_e($tglFilter) ?>"
          class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
        >

        <label for="filter-sort" class="sr-only">Urutkan</label>
        <select
          id="filter-sort"
          name="sort"
          class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
        >
          <?php foreach ($sortOpsi as $skKey => $skLabel): ?>
            <option value="<?= bk_e($skKey) ?>" <?= $sortAktif === $skKey ? 'selected' : '' ?>><?= bk_e($skLabel) ?></option>
          <?php endforeach; ?>
        </select>

        <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]">
          Terapkan
        </button>

        <?php if ($adaFilter): ?>
          <a href="<?= bk_e(bk_url(['tab' => $tabAktif])) ?>" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <!-- TABEL DATA BOOKING -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$barisData): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">
          <?= $adaFilter ? 'Tidak ada booking yang cocok' : ($tabAktif === 'menunggu' ? 'Tidak ada booking baru menunggu' : 'Belum ada data di tab ini') ?>
        </p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">
          <?= $adaFilter
              ? 'Ubah kata kunci pencarian, hapus filter tanggal, atau reset filter.'
              : ($tabAktif === 'menunggu'
                  ? 'Semua permintaan masuk sudah diproses. Cek Antrean & Servis untuk memantau pengerjaan aktif.'
                  : 'Booking yang sesuai kriteria akan tampil otomatis di sini.') ?>
        </p>
        <div class="mt-4 flex flex-wrap justify-center gap-3 text-[13px] font-semibold">
          <?php if ($adaFilter): ?>
            <a href="<?= bk_e(bk_url(['tab' => $tabAktif])) ?>" class="text-accent hover:text-[var(--accent-hover)]">Reset filter</a>
          <?php else: ?>
            <a href="<?= bk_e(bk_url(['tab' => 'semua'])) ?>" class="text-accent hover:text-[var(--accent-hover)]">Lihat semua booking</a>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[880px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Kode &amp; Slot Jadwal</th>
              <th scope="col" class="px-4 py-3">Pelanggan &amp; Motor</th>
              <th scope="col" class="px-4 py-3">Layanan &amp; Estimasi</th>
              <th scope="col" class="px-4 py-3">Mekanik</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($barisData as $b): ?>
              <?php
              $jsonRow = json_encode($b, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
              ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="num block font-semibold text-ink"><?= bk_e($b['kode']) ?></span>
                  <span class="num mt-0.5 block text-[12px] text-muted"><?= bk_e($b['tanggal_teks']) ?></span>
                  <span class="num block text-[12px] font-medium text-ink-soft">Pukul <?= bk_e($b['jam']) ?></span>
                  <?php if ($b['bentrok']): ?>
                    <span class="num mt-1 inline-flex rounded bg-[var(--warn-bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--warn-text)]">
                      Slot bentrok (<?= $b['slot_jml'] ?>)
                    </span>
                  <?php endif; ?>
                </td>

                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= bk_e($b['nama']) ?></span>
                  <?php if ($b['wa'] !== ''): ?>
                    <span class="num block text-[12px] text-muted"><?= bk_e($b['wa']) ?></span>
                  <?php endif; ?>
                  <span class="mt-1 block text-[12px] text-ink-soft"><?= bk_e($b['motor']) ?></span>
                  <?php if ($b['plat'] !== ''): ?>
                    <span class="num mt-0.5 inline-block rounded bg-subtle px-1.5 py-0.5 text-[11px] font-semibold text-ink"><?= bk_e($b['plat']) ?></span>
                  <?php endif; ?>
                </td>

                <td class="max-w-[260px] px-4 py-3.5">
                  <span class="block font-medium text-ink"><?= bk_e($b['layanan']) ?></span>
                  <?php if ($b['keluhan'] !== ''): ?>
                    <span class="mt-0.5 line-clamp-2 block text-[12px] text-muted"><?= bk_e($b['keluhan']) ?></span>
                  <?php endif; ?>
                  <span class="num mt-1 block text-[12px] font-semibold text-ink-soft">
                    <?= bk_e($b['total_teks']) ?>
                    <?php if ($b['biaya_tambahan'] > 0): ?>
                      <span class="font-normal text-muted">(+<?= bk_e($b['tambahan_teks']) ?>)</span>
                    <?php endif; ?>
                  </span>
                </td>

                <td class="max-w-[180px] px-4 py-3.5">
                  <?php if ($b['nama_mekanik'] !== ''): ?>
                    <span class="block font-medium text-ink"><?= bk_e($b['nama_mekanik']) ?></span>
                  <?php else: ?>
                    <span class="block text-[12px] text-muted">Belum ditugaskan</span>
                  <?php endif; ?>
                  <?php if ($b['catatan_mekanik'] !== ''): ?>
                    <span class="mt-0.5 line-clamp-2 block text-[11.5px] text-muted"><?= bk_e($b['catatan_mekanik']) ?></span>
                  <?php endif; ?>
                </td>

                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= bk_e(bk_status_kelas($b['status'])) ?>">
                    <?= bk_e($b['status']) ?>
                  </span>
                </td>

                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex flex-wrap items-center justify-end gap-1.5">
                    <?php if ($b['is_menunggu']): ?>
                      <button
                        type="button"
                        data-aksi-terima
                        data-row="<?= bk_e((string) $jsonRow) ?>"
                        class="rounded-md bg-[var(--accent)] px-2.5 py-1.5 text-[12px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]"
                      >Terima</button>
                      <button
                        type="button"
                        data-aksi-jadwal
                        data-row="<?= bk_e((string) $jsonRow) ?>"
                        class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                      >Jadwal</button>
                    <?php elseif ($b['is_diproses']): ?>
                      <a
                        href="servis.php"
                        class="rounded-md bg-ink px-2.5 py-1.5 text-[12px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
                      >Antrean</a>
                    <?php elseif ($b['is_selesai']): ?>
                      <a
                        href="nota.php?booking_id=<?= $b['id'] ?>"
                        class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-accent transition-colors duration-150 hover:border-accent"
                      >Nota</a>
                    <?php endif; ?>

                    <button
                      type="button"
                      data-aksi-detail
                      data-row="<?= bk_e((string) $jsonRow) ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                    >Detail</button>

                    <?php if ($b['is_menunggu']): ?>
                      <button
                        type="button"
                        data-aksi-batal
                        data-row="<?= bk_e((string) $jsonRow) ?>"
                        class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
                      >Batal</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>

      <?php if ($totalHalaman > 1): ?>
        <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-[12.5px]">
          <p class="num text-muted">
            Menampilkan <?= count($barisData) ?> dari <?= number_format($totalCocok, 0, ',', '.') ?> booking (halaman <?= $halaman ?> dari <?= $totalHalaman ?>)
          </p>
          <div class="flex items-center gap-1.5">
            <?php if ($halaman > 1): ?>
              <a
                href="<?= bk_e(bk_url(['tab' => $tabAktif, 'q' => $kataCari, 'tanggal' => $tglFilter, 'sort' => $sortAktif, 'page' => $halaman - 1])) ?>"
                class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink"
              >Sebelumnya</a>
            <?php endif; ?>
            <?php if ($halaman < $totalHalaman): ?>
              <a
                href="<?= bk_e(bk_url(['tab' => $tabAktif, 'q' => $kataCari, 'tanggal' => $tglFilter, 'sort' => $sortAktif, 'page' => $halaman + 1])) ?>"
                class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink"
              >Berikutnya</a>
            <?php endif; ?>
          </div>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>

  <!-- ===== MODAL DETAIL BOOKING ===== -->
  <dialog id="modal-detail" class="bk-modal" aria-labelledby="dt-judul">
    <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
      <div>
        <h2 id="dt-judul" class="font-display text-[19px] font-bold text-ink">Detail Booking</h2>
        <p id="dt-kode" class="num mt-0.5 text-[13px] font-semibold text-accent"></p>
      </div>
      <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
    </div>

    <div class="space-y-4 text-[13px]">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div class="flex flex-wrap items-center gap-2">
          <span id="dt-status" class="inline-flex rounded-full px-2.5 py-1 text-[12px] font-semibold"></span>
          <span id="dt-bentrok" hidden class="num inline-flex rounded bg-[var(--warn-bg)] px-2 py-0.5 text-[11.5px] font-semibold text-[var(--warn-text)]"></span>
        </div>
        <a id="dt-wa" href="#" target="_blank" rel="noopener" hidden class="inline-flex items-center rounded-md border border-line bg-surface px-3 py-1.5 text-[12px] font-semibold text-ink hover:border-ink">
          Hubungi via WhatsApp
        </a>
      </div>

      <dl class="grid grid-cols-1 gap-3 border-y border-line py-3.5 sm:grid-cols-2">
        <div>
          <dt class="text-[11.5px] text-muted">Pelanggan</dt>
          <dd id="dt-nama" class="mt-0.5 font-semibold text-ink"></dd>
          <dd id="dt-hp" class="num text-[12px] text-muted"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Unit motor</dt>
          <dd id="dt-motor" class="mt-0.5 font-semibold text-ink"></dd>
          <dd id="dt-plat" class="num text-[12px] text-muted"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Jadwal servis</dt>
          <dd id="dt-jadwal" class="num mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Mekanik</dt>
          <dd id="dt-mekanik" class="mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div class="sm:col-span-2">
          <dt class="text-[11.5px] text-muted">Layanan</dt>
          <dd id="dt-layanan" class="mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Estimasi harga</dt>
          <dd id="dt-estimasi" class="num mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Biaya tambahan</dt>
          <dd id="dt-tambahan" class="num mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Total estimasi</dt>
          <dd id="dt-total" class="num mt-0.5 text-[14px] font-bold text-accent"></dd>
        </div>
        <div>
          <dt class="text-[11.5px] text-muted">Masuk pada</dt>
          <dd id="dt-dibuat" class="num mt-0.5 text-[12.5px] text-ink"></dd>
        </div>
      </dl>

      <div id="dt-wrap-keluhan" hidden>
        <p class="text-[11.5px] font-semibold text-muted">Keluhan pelanggan</p>
        <p id="dt-keluhan" class="mt-1 whitespace-pre-line leading-relaxed text-ink"></p>
      </div>

      <div id="dt-wrap-catatan" hidden>
        <p class="text-[11.5px] font-semibold text-muted">Catatan mekanik / admin</p>
        <p id="dt-catatan" class="mt-1 whitespace-pre-line leading-relaxed text-ink"></p>
      </div>
    </div>

    <div class="mt-6 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">
      <button type="button" id="dt-btn-hapus" class="text-[12.5px] font-semibold text-[var(--danger-text)] hover:underline">
        Hapus data
      </button>
      <div class="flex flex-wrap items-center gap-2">
        <button type="button" id="dt-btn-jadwal" class="rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink">
          Jadwal Ulang
        </button>
        <button type="button" id="dt-btn-batal" class="rounded-md border border-red-200 bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-bg)]">
          Batalkan
        </button>
        <button type="button" id="dt-btn-terima" class="rounded-md bg-[var(--accent)] px-3.5 py-1.5 text-[12.5px] font-semibold text-white hover:bg-[var(--accent-hover)]">
          Terima / Ubah
        </button>
      </div>
    </div>
  </dialog>

  <!-- ===== MODAL TERIMA / UBAH STATUS, MEKANIK & BIAYA ===== -->
  <dialog id="modal-konfirmasi" class="bk-modal" aria-labelledby="kf-judul">
    <form method="post" action="../../backend/config/booking_admin.php">
      <input type="hidden" name="csrf" value="<?= bk_e($_SESSION['csrf'] ?? '') ?>">
      <input type="hidden" name="aksi" id="kf-aksi" value="terima_booking">
      <input type="hidden" name="booking_id" id="kf-id" value="">
      <input type="hidden" name="return_tab" value="<?= bk_e($tabAktif) ?>">
      <input type="hidden" name="return_q" value="<?= bk_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= bk_e($tglFilter) ?>">
      <input type="hidden" name="return_sort" value="<?= bk_e($sortAktif) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="kf-judul" class="font-display text-[19px] font-bold text-ink">Terima Booking</h2>
          <p id="kf-sub" class="num mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-4">
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="kf-status" class="mb-1 block text-[12.5px] font-semibold text-ink">Status pengerjaan</label>
            <select id="kf-status" name="status_baru" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($statusOpsi as $stO): ?>
                <option value="<?= bk_e($stO) ?>"><?= bk_e($stO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>

          <div>
            <label for="kf-mekanik" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama mekanik</label>
            <input id="kf-mekanik" name="nama_mekanik" list="opsi-mekanik" maxlength="80" placeholder="Pilih atau ketik" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="kf-estimasi" class="mb-1 block text-[12.5px] font-semibold text-ink">Estimasi harga (Rp)</label>
            <input id="kf-estimasi" name="estimasi_harga" type="number" min="0" step="1000" value="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="kf-tambahan" class="mb-1 block text-[12.5px] font-semibold text-ink">Biaya tambahan (Rp)</label>
            <input id="kf-tambahan" name="biaya_tambahan" type="number" min="0" step="1000" value="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div class="flex items-center justify-between rounded-md bg-canvas px-3.5 py-2.5 text-[12.5px]">
          <span class="text-muted">Total estimasi (harga + tambahan)</span>
          <strong id="kf-total-preview" class="num text-[14px] text-ink">Rp0</strong>
        </div>

        <div>
          <label for="kf-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan mekanik / admin (opsional)</label>
          <textarea id="kf-catatan" name="catatan_mekanik" rows="3" maxlength="2000" placeholder="Konfirmasi estimasi waktu, suku cadang, atau pesan untuk mekanik" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" id="kf-submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan</button>
      </div>
    </form>
  </dialog>

  <!-- ===== MODAL JADWAL ULANG ===== -->
  <dialog id="modal-jadwal" class="bk-modal" aria-labelledby="jw-judul">
    <form method="post" action="../../backend/config/booking_admin.php">
      <input type="hidden" name="csrf" value="<?= bk_e($_SESSION['csrf'] ?? '') ?>">
      <input type="hidden" name="aksi" value="jadwal_ulang">
      <input type="hidden" name="booking_id" id="jw-id" value="">
      <input type="hidden" name="return_tab" value="<?= bk_e($tabAktif) ?>">
      <input type="hidden" name="return_q" value="<?= bk_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= bk_e($tglFilter) ?>">
      <input type="hidden" name="return_sort" value="<?= bk_e($sortAktif) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="jw-judul" class="font-display text-[19px] font-bold text-ink">Jadwal Ulang Booking</h2>
          <p id="jw-sub" class="num mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <div>
          <label for="jw-tanggal" class="mb-1 block text-[12.5px] font-semibold text-ink">Tanggal baru</label>
          <input id="jw-tanggal" name="tanggal_baru" type="date" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
        <div>
          <label for="jw-jam" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam baru (HH:MM)</label>
          <input id="jw-jam" name="jam_baru" type="time" required list="opsi-jam" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
      </div>

      <p id="jw-slot-info" hidden class="mt-3 rounded-md bg-[var(--warn-bg)] px-3 py-2 text-[12px] font-medium text-[var(--warn-text)]"></p>

      <div class="mt-4">
        <label for="jw-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Alasan jadwal ulang (opsional)</label>
        <textarea id="jw-catatan" name="catatan_mekanik" rows="2" maxlength="500" placeholder="Contoh: Slot pagi penuh, dipindah ke pukul 13:00" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Simpan Jadwal</button>
      </div>
    </form>
  </dialog>

  <!-- ===== MODAL BATALKAN BOOKING ===== -->
  <dialog id="modal-batal" class="bk-modal" aria-labelledby="bt-judul">
    <form method="post" action="../../backend/config/booking_admin.php">
      <input type="hidden" name="csrf" value="<?= bk_e($_SESSION['csrf'] ?? '') ?>">
      <input type="hidden" name="aksi" value="batalkan_booking">
      <input type="hidden" name="booking_id" id="bt-id" value="">
      <input type="hidden" name="return_tab" value="<?= bk_e($tabAktif) ?>">
      <input type="hidden" name="return_q" value="<?= bk_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= bk_e($tglFilter) ?>">
      <input type="hidden" name="return_sort" value="<?= bk_e($sortAktif) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="bt-judul" class="font-display text-[19px] font-bold text-ink">Batalkan Booking</h2>
          <p id="bt-sub" class="num mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <p class="mb-4 text-[13px] text-muted">
        Status booking diubah menjadi <strong>Dibatalkan</strong> dan alasan pembatalan ditambahkan ke kolom catatan.
      </p>

      <div>
        <label for="bt-alasan" class="mb-1 block text-[12.5px] font-semibold text-ink">Alasan pembatalan (opsional)</label>
        <textarea id="bt-alasan" name="alasan_batal" rows="3" maxlength="500" placeholder="Contoh: Pelanggan berhalangan hadir atau stok sparepart kosong" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Kembali</button>
        <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-[13px] font-semibold text-white hover:bg-red-800">Ya, Batalkan</button>
      </div>
    </form>
  </dialog>

  <!-- ===== MODAL HAPUS BOOKING ===== -->
  <dialog id="modal-hapus" class="bk-modal" aria-labelledby="hp-judul">
    <form method="post" action="../../backend/config/booking_admin.php">
      <input type="hidden" name="csrf" value="<?= bk_e($_SESSION['csrf'] ?? '') ?>">
      <input type="hidden" name="aksi" value="hapus_booking">
      <input type="hidden" name="booking_id" id="hp-id" value="">
      <input type="hidden" name="return_tab" value="<?= bk_e($tabAktif) ?>">
      <input type="hidden" name="return_q" value="<?= bk_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= bk_e($tglFilter) ?>">
      <input type="hidden" name="return_sort" value="<?= bk_e($sortAktif) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <h2 id="hp-judul" class="font-display text-[19px] font-bold text-ink">Hapus Booking Permanen?</h2>
      <p class="mt-2 text-[13px] text-muted">
        Data booking <strong id="hp-kode" class="num text-ink"></strong> akan dihapus permanen dari <code>mekanika_db</code>. Gunakan <strong>Batalkan</strong> jika riwayat masih perlu disimpan.
      </p>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-[13px] font-semibold text-white hover:bg-red-800">Hapus Permanen</button>
      </div>
    </form>
  </dialog>

  <!-- ===== MODAL TAMBAH BOOKING MANUAL ===== -->
  <dialog id="modal-tambah" class="bk-modal" aria-labelledby="tb-judul">
    <form method="post" action="../../backend/config/booking_admin.php">
      <input type="hidden" name="csrf" value="<?= bk_e($_SESSION['csrf'] ?? '') ?>">
      <input type="hidden" name="aksi" value="tambah_booking">
      <input type="hidden" name="return_tab" value="<?= bk_e($tabAktif) ?>">
      <input type="hidden" name="return_q" value="<?= bk_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= bk_e($tglFilter) ?>">
      <input type="hidden" name="return_sort" value="<?= bk_e($sortAktif) ?>">
      <input type="hidden" name="return_page" value="1">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="tb-judul" class="font-display text-[19px] font-bold text-ink">Tambah Booking Manual</h2>
          <p class="mt-0.5 text-[12.5px] text-muted">Wajib memilih pelanggan dan unit motor terdaftar.</p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <?php if (!$daftarPelanggan || !$daftarMotor): ?>
        <div class="mb-4 rounded-lg border border-amber-200 bg-[var(--warn-bg)] px-3.5 py-3 text-[12.5px] text-[var(--warn-text)]">
          Belum ada data pelanggan atau motor terdaftar. Tambahkan terlebih dahulu di halaman <a href="pelanggan.php" class="font-semibold underline">Pelanggan &amp; Motor</a>.
        </div>
      <?php endif; ?>

      <div class="space-y-4">
        <div>
          <label for="tb-user" class="mb-1 block text-[12.5px] font-semibold text-ink">Pelanggan <span class="text-accent">*</span></label>
          <select id="tb-user" name="user_id" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
            <option value="">-- Pilih pelanggan --</option>
            <?php foreach ($daftarPelanggan as $pl): ?>
              <option value="<?= (int) $pl['id'] ?>">
                <?= bk_e($pl['nama']) ?><?= !empty($pl['wa']) ? ' (' . bk_e($pl['wa']) . ')' : '' ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div>
          <label for="tb-motor" class="mb-1 block text-[12.5px] font-semibold text-ink">Unit motor <span class="text-accent">*</span></label>
          <select id="tb-motor" name="motor_id" required disabled class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink disabled:bg-subtle disabled:text-muted focus:border-accent focus:outline-none">
            <option value="">-- Pilih pelanggan terlebih dahulu --</option>
          </select>
          <p id="tb-motor-kosong" hidden class="mt-1 text-[12px] text-[var(--warn-text)]">
            Pelanggan ini belum punya unit motor. Daftarkan dulu di <a href="pelanggan.php" class="font-semibold underline">Pelanggan &amp; Motor</a>.
          </p>
        </div>

        <div>
          <label for="tb-layanan" class="mb-1 block text-[12.5px] font-semibold text-ink">Jenis layanan <span class="text-accent">*</span></label>
          <input id="tb-layanan" name="layanan" required placeholder="Contoh: Servis Rutin + Ganti Oli" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="tb-tgl" class="mb-1 block text-[12.5px] font-semibold text-ink">Tanggal <span class="text-accent">*</span></label>
            <input id="tb-tgl" name="tanggal" type="date" value="<?= bk_e($hariIni) ?>" required class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="tb-jam" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam (HH:MM) <span class="text-accent">*</span></label>
            <input id="tb-jam" name="jam" type="time" value="09:00" required list="opsi-jam" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <p id="tb-slot-info" hidden class="rounded-md bg-[var(--warn-bg)] px-3 py-2 text-[12px] font-medium text-[var(--warn-text)]"></p>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="tb-estimasi" class="mb-1 block text-[12.5px] font-semibold text-ink">Estimasi harga (Rp)</label>
            <input id="tb-estimasi" name="estimasi_harga" type="number" min="0" step="1000" value="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="tb-tambahan" class="mb-1 block text-[12.5px] font-semibold text-ink">Biaya tambahan (Rp)</label>
            <input id="tb-tambahan" name="biaya_tambahan" type="number" min="0" step="1000" value="0" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
        </div>

        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label for="tb-mekanik" class="mb-1 block text-[12.5px] font-semibold text-ink">Mekanik (opsional)</label>
            <input id="tb-mekanik" name="nama_mekanik" list="opsi-mekanik" maxlength="80" placeholder="Pilih mekanik" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="tb-status" class="mb-1 block text-[12.5px] font-semibold text-ink">Status awal</label>
            <select id="tb-status" name="status" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($statusOpsi as $stO): ?>
                <?php if (strcasecmp($stO, 'Dibatalkan') === 0 || strcasecmp($stO, 'Selesai') === 0) continue; ?>
                <option value="<?= bk_e($stO) ?>"><?= bk_e($stO) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label for="tb-keluhan" class="mb-1 block text-[12.5px] font-semibold text-ink">Keluhan (opsional)</label>
          <textarea id="tb-keluhan" name="keluhan" rows="2" maxlength="500" placeholder="Tarikan awal gredek, rem belakang bunyi, dsb." class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>

        <div>
          <label for="tb-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan mekanik / admin (opsional)</label>
          <textarea id="tb-catatan" name="catatan_mekanik" rows="2" maxlength="2000" placeholder="Booking masuk via WhatsApp / telepon" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" id="tb-submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan Booking</button>
      </div>
    </form>
  </dialog>

  <datalist id="opsi-mekanik">
    <?php foreach ($daftarMekanik as $mk): ?>
      <option value="<?= bk_e($mk) ?>"></option>
    <?php endforeach; ?>
  </datalist>

  <datalist id="opsi-jam">
    <?php foreach ($slotWaktuSaran as $sj): ?>
      <option value="<?= bk_e($sj) ?>"></option>
    <?php endforeach; ?>
  </datalist>

  <script>
    (() => {
      const STATUS_TERIMA_DEFAULT = <?= json_encode($statusTerimaDefault) ?>;
      const DATA_MOTOR            = <?= json_encode($daftarMotor, JSON_UNESCAPED_UNICODE) ?>;
      const SLOT_MAP              = <?= json_encode($slotMap, JSON_UNESCAPED_UNICODE) ?>;

      const modalDetail     = document.getElementById('modal-detail');
      const modalKonfirmasi = document.getElementById('modal-konfirmasi');
      const modalJadwal     = document.getElementById('modal-jadwal');
      const modalBatal      = document.getElementById('modal-batal');
      const modalHapus      = document.getElementById('modal-hapus');
      const modalTambah     = document.getElementById('modal-tambah');

      let rowAktif = null;

      const formatRupiah = n => 'Rp' + Math.max(0, Number(n) || 0).toLocaleString('id-ID');

      const badgeKelasStatus = status => {
        const s = (status || '').toLowerCase();
        if (s.includes('selesai')) return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
        if (s.includes('menunggu')) return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
        if (s.includes('dikonfirmasi') || s.includes('dikerjakan')) return 'bg-[var(--accent-soft)] text-[var(--accent-text)]';
        if (s.includes('batal') || s.includes('tolak')) return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
        return 'bg-subtle text-muted';
      };

      const cekInfoSlot = (tgl, jam, elInfo, kurangiSatu = false) => {
        if (!elInfo) return;
        const j = (jam || '').slice(0, 5);
        if (!tgl || !j) {
          elInfo.hidden = true;
          return;
        }
        let jml = Number(SLOT_MAP[`${tgl}|${j}`] || 0);
        if (kurangiSatu && rowAktif && rowAktif.tanggal_raw === tgl && rowAktif.jam === j && jml > 0) {
          jml -= 1;
        }
        if (jml > 0) {
          elInfo.textContent = `Slot ${tgl} pukul ${j} sudah berisi ${jml} booking aktif. Pertimbangkan jam lain bila mekanik terbatas.`;
          elInfo.hidden = false;
        } else {
          elInfo.hidden = true;
        }
      };

      const updateTotalPreview = () => {
        const est = Number(document.getElementById('kf-estimasi')?.value || 0);
        const tam = Number(document.getElementById('kf-tambahan')?.value || 0);
        const out = document.getElementById('kf-total-preview');
        if (out) out.textContent = formatRupiah(est + tam);
      };

      document.getElementById('kf-estimasi')?.addEventListener('input', updateTotalPreview);
      document.getElementById('kf-tambahan')?.addEventListener('input', updateTotalPreview);

      const bukaDetail = d => {
        rowAktif = d;
        document.getElementById('dt-kode').textContent = d.kode;
        const elSt = document.getElementById('dt-status');
        elSt.textContent = d.status;
        elSt.className = 'inline-flex rounded-full px-2.5 py-1 text-[12px] font-semibold ' + badgeKelasStatus(d.status);

        const elBen = document.getElementById('dt-bentrok');
        if (d.bentrok) {
          elBen.textContent = `Slot bentrok (${d.slot_jml} booking)`;
          elBen.hidden = false;
        } else {
          elBen.hidden = true;
        }

        const elWa = document.getElementById('dt-wa');
        if (d.wa_url) {
          elWa.href = d.wa_url;
          elWa.hidden = false;
        } else {
          elWa.hidden = true;
        }

        document.getElementById('dt-nama').textContent = d.nama;
        document.getElementById('dt-hp').textContent = d.wa || '';
        document.getElementById('dt-motor').textContent = d.motor;
        document.getElementById('dt-plat').textContent = d.plat || '';
        document.getElementById('dt-jadwal').textContent = `${d.tanggal_teks}, pukul ${d.jam}`;
        document.getElementById('dt-mekanik').textContent = d.nama_mekanik || 'Belum ditugaskan';
        document.getElementById('dt-layanan').textContent = d.layanan;
        document.getElementById('dt-estimasi').textContent = d.estimasi_teks;
        document.getElementById('dt-tambahan').textContent = d.tambahan_teks;
        document.getElementById('dt-total').textContent = d.total_teks;
        document.getElementById('dt-dibuat').textContent = d.dibuat_teks;

        const wrapK = document.getElementById('dt-wrap-keluhan');
        if (d.keluhan) {
          document.getElementById('dt-keluhan').textContent = d.keluhan;
          wrapK.hidden = false;
        } else {
          wrapK.hidden = true;
        }

        const wrapC = document.getElementById('dt-wrap-catatan');
        if (d.catatan_mekanik) {
          document.getElementById('dt-catatan').textContent = d.catatan_mekanik;
          wrapC.hidden = false;
        } else {
          wrapC.hidden = true;
        }

        modalDetail.showModal();
      };

      const bukaKonfirmasi = (d, modeUpdate = false) => {
        rowAktif = d;
        document.getElementById('kf-aksi').value = modeUpdate ? 'ubah_status' : 'terima_booking';
        document.getElementById('kf-id').value = d.id;
        document.getElementById('kf-judul').textContent = modeUpdate ? 'Ubah Status & Biaya' : 'Terima Booking ke Antrean';
        document.getElementById('kf-sub').textContent = `${d.kode} — ${d.nama} (${d.motor})`;
        document.getElementById('kf-submit').textContent = modeUpdate ? 'Simpan Perubahan' : 'Terima & Proses';

        const selSt = document.getElementById('kf-status');
        const target = modeUpdate ? d.status : STATUS_TERIMA_DEFAULT;
        if ([...selSt.options].some(o => o.value === target)) {
          selSt.value = target;
        }

        document.getElementById('kf-mekanik').value = d.nama_mekanik || '';
        document.getElementById('kf-estimasi').value = d.estimasi_harga || 0;
        document.getElementById('kf-tambahan').value = d.biaya_tambahan || 0;
        document.getElementById('kf-catatan').value = d.catatan_mekanik || '';
        updateTotalPreview();

        modalKonfirmasi.showModal();
      };

      const bukaJadwal = d => {
        rowAktif = d;
        document.getElementById('jw-id').value = d.id;
        document.getElementById('jw-sub').textContent = `${d.kode} — ${d.nama}`;
        document.getElementById('jw-tanggal').value = d.tanggal_raw;
        document.getElementById('jw-jam').value = d.jam;
        document.getElementById('jw-catatan').value = '';
        cekInfoSlot(d.tanggal_raw, d.jam, document.getElementById('jw-slot-info'), true);
        modalJadwal.showModal();
      };

      const bukaBatal = d => {
        rowAktif = d;
        document.getElementById('bt-id').value = d.id;
        document.getElementById('bt-sub').textContent = `${d.kode} — ${d.nama}`;
        document.getElementById('bt-alasan').value = '';
        modalBatal.showModal();
      };

      const bukaHapus = d => {
        rowAktif = d;
        document.getElementById('hp-id').value = d.id;
        document.getElementById('hp-kode').textContent = d.kode;
        modalHapus.showModal();
      };

      // Listener info bentrok slot real-time pada modal Jadwal Ulang & Tambah Booking
      const jwTgl = document.getElementById('jw-tanggal');
      const jwJam = document.getElementById('jw-jam');
      const jwInf = document.getElementById('jw-slot-info');
      jwTgl?.addEventListener('change', () => cekInfoSlot(jwTgl.value, jwJam.value, jwInf, true));
      jwJam?.addEventListener('input', () => cekInfoSlot(jwTgl.value, jwJam.value, jwInf, true));

      const tbTgl = document.getElementById('tb-tgl');
      const tbJam = document.getElementById('tb-jam');
      const tbInf = document.getElementById('tb-slot-info');
      tbTgl?.addEventListener('change', () => cekInfoSlot(tbTgl.value, tbJam.value, tbInf, false));
      tbJam?.addEventListener('input', () => cekInfoSlot(tbTgl.value, tbJam.value, tbInf, false));

      // Event delegation untuk semua tombol aksi & tutup modal
      document.addEventListener('click', ev => {
        const btn = ev.target.closest('button');
        if (!btn) return;

        if (btn.hasAttribute('data-tutup-modal')) {
          btn.closest('dialog')?.close();
          return;
        }
        if (btn.hasAttribute('data-buka-tambah')) {
          cekInfoSlot(tbTgl?.value || '', tbJam?.value || '', tbInf, false);
          modalTambah.showModal();
          return;
        }
        if (!btn.dataset.row) return;

        let parsed = null;
        try {
          parsed = JSON.parse(btn.dataset.row);
        } catch (err) {
          return;
        }
        if (btn.hasAttribute('data-aksi-detail')) {
          bukaDetail(parsed);
        } else if (btn.hasAttribute('data-aksi-terima')) {
          bukaKonfirmasi(parsed, false);
        } else if (btn.hasAttribute('data-aksi-jadwal')) {
          bukaJadwal(parsed);
        } else if (btn.hasAttribute('data-aksi-batal')) {
          bukaBatal(parsed);
        }
      });

      // Aksi lanjutan dari dalam modal Detail
      document.getElementById('dt-btn-terima')?.addEventListener('click', () => {
        if (!rowAktif) return;
        modalDetail.close();
        bukaKonfirmasi(rowAktif, !rowAktif.is_menunggu);
      });
      document.getElementById('dt-btn-jadwal')?.addEventListener('click', () => {
        if (!rowAktif) return;
        modalDetail.close();
        bukaJadwal(rowAktif);
      });
      document.getElementById('dt-btn-batal')?.addEventListener('click', () => {
        if (!rowAktif) return;
        modalDetail.close();
        bukaBatal(rowAktif);
      });
      document.getElementById('dt-btn-hapus')?.addEventListener('click', () => {
        if (!rowAktif) return;
        modalDetail.close();
        bukaHapus(rowAktif);
      });

      // Klik di luar dialog untuk menutup
      document.querySelectorAll('dialog.bk-modal').forEach(dlg => {
        dlg.addEventListener('mousedown', ev => {
          if (ev.target !== dlg) return;
          const r = dlg.getBoundingClientRect();
          const luar = ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom;
          if (luar) dlg.close();
        });
      });

      // Muat ulang dropdown motor sesuai pelanggan terpilih (lintas browser)
      const selUser    = document.getElementById('tb-user');
      const selMotor   = document.getElementById('tb-motor');
      const msgKosong  = document.getElementById('tb-motor-kosong');

      selUser?.addEventListener('change', () => {
        const uid = Number(selUser.value || 0);
        selMotor.innerHTML = '';

        if (!uid) {
          selMotor.disabled = true;
          selMotor.innerHTML = '<option value="">-- Pilih pelanggan terlebih dahulu --</option>';
          msgKosong.hidden = true;
          return;
        }

        const milikUser = DATA_MOTOR.filter(m => Number(m.user_id) === uid);
        if (!milikUser.length) {
          selMotor.disabled = true;
          selMotor.innerHTML = '<option value="">-- Belum ada unit motor --</option>';
          msgKosong.hidden = false;
          return;
        }

        msgKosong.hidden = true;
        selMotor.disabled = false;
        const optAwal = document.createElement('option');
        optAwal.value = '';
        optAwal.textContent = '-- Pilih unit motor --';
        selMotor.appendChild(optAwal);

        milikUser.forEach(m => {
          const opt = document.createElement('option');
          opt.value = String(m.id);
          opt.textContent = m.label;
          selMotor.appendChild(opt);
        });

        if (milikUser.length === 1) {
          selMotor.value = String(milikUser[0].id);
        }
      });
    })();
  </script>

<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>