<?php
// frontend/admin/pelanggan.php
$activeMenu   = 'pelanggan';
$pageTitle    = 'Pelanggan & Motor';
$pageSubtitle = 'Kelola direktori pelanggan, unit kendaraan terdaftar, dan jadwal pengingat servis.';
$pageActions  = '<button type="button" id="btn-buka-tambah" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Tambah pelanggan</button>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== HELPER LOKAL HALAMAN PELANGGAN =====
function pelanggan_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
{
    $paths = [
        'cari'   => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14ZM20 20l-3.5-3.5',
        'tambah' => 'M12 5v14M5 12h14',
        'edit'   => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
        'hapus'  => 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6',
        'pesan'  => 'M21 15a2 2 0 0 1-2 2H7l-4 4V5a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2Z',
        'motor'  => 'M5 17a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM19 17a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5ZM7.5 14.5h5l3-5.5h-4M15.5 9l1.5 3M11 9h2',
        'kiri'   => 'm15 18-6-6 6-6',
        'kanan'  => 'm9 18 6-6-6-6',
    ];
    return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . ($paths[$nama] ?? '') . '"/></svg>';
}

function pelanggan_url(array $params): string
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
    return 'pelanggan.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

function pelanggan_wa_url(?string $hp, string $pesan = ''): string
{
    $nomor = preg_replace('/\D+/', '', (string) $hp);
    if ($nomor === '' || $nomor === null) {
        return '';
    }
    if (substr($nomor, 0, 1) === '0') {
        $nomor = '62' . substr($nomor, 1);
    } elseif (substr($nomor, 0, 1) === '8') {
        $nomor = '62' . $nomor;
    }
    return 'https://wa.me/' . $nomor . ($pesan !== '' ? '?text=' . rawurlencode($pesan) : '');
}

function pelanggan_status_booking_kelas(string $status): string
{
    switch ($status) {
        case 'Selesai':
            return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
        case 'Dikerjakan':
        case 'Menunggu Sparepart':
            return 'bg-[var(--accent-soft)] text-[var(--accent-text)]';
        case 'Dibatalkan':
            return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
        default:
            return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
    }
}

function pelanggan_selisih_hari(?string $tgl): ?int
{
    if ($tgl === null || $tgl === '') {
        return null;
    }
    $dt = DateTime::createFromFormat('Y-m-d', substr($tgl, 0, 10));
    if (!$dt) {
        return null;
    }
    $dt->setTime(0, 0, 0);
    $hariIni = new DateTime('today');
    return (int) $dt->diff($hariIni)->format('%r%a');
}

// ===== DETEKSI KOLOM OPSIONAL `tahun` DI TABEL `motors` =====
$motorPunyaTahun = false;
try {
    $stmtCekKol      = $pdo->query("SHOW COLUMNS FROM motors LIKE 'tahun'");
    $motorPunyaTahun = (bool) $stmtCekKol->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $motorPunyaTahun = false;
}

// ===== PARAMETER URL =====
$tabAllowed  = ['semua', 'punya_motor', 'tanpa_motor', 'pengingat'];
$tabFilter   = in_array($_GET['tab'] ?? 'semua', $tabAllowed, true) ? (string) ($_GET['tab'] ?? 'semua') : 'semua';
$sortAllowed = ['terbaru', 'nama', 'booking', 'belanja'];
$sortFilter  = in_array($_GET['sort'] ?? 'terbaru', $sortAllowed, true) ? (string) ($_GET['sort'] ?? 'terbaru') : 'terbaru';
$kataCari    = trim((string) ($_GET['q'] ?? ''));
$detailId    = (int) ($_GET['id'] ?? 0);

$page       = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 20;
$errorDb    = [];

// ===== 1. KPI & HITUNGAN TAB =====
$kpi = [
    'total_pelanggan' => 0,
    'total_motor'     => 0,
    'baru_bulan_ini'  => 0,
    'motor_pengingat' => 0,
];

$hitungTab = [
    'semua'       => 0,
    'punya_motor' => 0,
    'tanpa_motor' => 0,
    'pengingat'   => 0,
];

try {
    $rowKpiUser = $pdo->query('
        SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN created_at IS NOT NULL AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) THEN 1 ELSE 0 END) AS baru_bulan
        FROM users
    ')->fetch(PDO::FETCH_ASSOC);

    $kpi['total_pelanggan'] = (int) ($rowKpiUser['total'] ?? 0);
    $kpi['baru_bulan_ini']  = (int) ($rowKpiUser['baru_bulan'] ?? 0);
    $hitungTab['semua']     = $kpi['total_pelanggan'];

    $rowKpiMotor = $pdo->query('
        SELECT
            COUNT(*) AS total_motor,
            SUM(CASE WHEN m.servis_terakhir IS NOT NULL AND m.servis_terakhir <= DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN 1 ELSE 0 END) AS due_motor
        FROM motors m
        INNER JOIN users u ON u.id = m.user_id
    ')->fetch(PDO::FETCH_ASSOC);

    $kpi['total_motor']     = (int) ($rowKpiMotor['total_motor'] ?? 0);
    $kpi['motor_pengingat'] = (int) ($rowKpiMotor['due_motor'] ?? 0);

    $rowTab = $pdo->query('
        SELECT
            SUM(CASE WHEN COALESCE(mc.jml_motor, 0) > 0 THEN 1 ELSE 0 END) AS punya_motor,
            SUM(CASE WHEN COALESCE(mc.jml_motor, 0) = 0 THEN 1 ELSE 0 END) AS tanpa_motor,
            SUM(CASE WHEN COALESCE(mc.jml_due, 0) > 0 THEN 1 ELSE 0 END) AS pengingat
        FROM users u
        LEFT JOIN (
            SELECT
                user_id,
                COUNT(*) AS jml_motor,
                SUM(CASE WHEN servis_terakhir IS NOT NULL AND servis_terakhir <= DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN 1 ELSE 0 END) AS jml_due
            FROM motors
            GROUP BY user_id
        ) mc ON mc.user_id = u.id
    ')->fetch(PDO::FETCH_ASSOC);

    $hitungTab['punya_motor'] = (int) ($rowTab['punya_motor'] ?? 0);
    $hitungTab['tanpa_motor'] = (int) ($rowTab['tanpa_motor'] ?? 0);
    $hitungTab['pengingat']   = (int) ($rowTab['pengingat'] ?? 0);
} catch (PDOException $ex) {
    $errorDb[] = 'kpi_pelanggan: ' . $ex->getMessage();
}

// ===== 2. DETAIL PELANGGAN (?id=...) =====
$detailUser    = null;
$detailMotors  = [];
$detailHistory = [];
$detailStat    = [
    'total_booking' => 0,
    'total_belanja' => 0,
    'belum_lunas'   => 0,
];

if ($detailId > 0) {
    try {
        $stmtDet = $pdo->prepare('
            SELECT id, nama, whatsapp, email, alamat, plat_nomor, created_at
            FROM users
            WHERE id = ?
            LIMIT 1
        ');
        $stmtDet->execute([$detailId]);
        $detailUser = $stmtDet->fetch(PDO::FETCH_ASSOC) ?: null;

        if ($detailUser) {
            $kolomTahunSql = $motorPunyaTahun ? 'm.tahun,' : 'NULL AS tahun,';
            $stmtDM        = $pdo->prepare("
                SELECT
                    m.id,
                    m.user_id,
                    m.merk,
                    m.tipe,
                    $kolomTahunSql
                    m.plat_nomor,
                    m.odometer,
                    m.servis_terakhir,
                    (SELECT COUNT(*) FROM bookings b WHERE b.motor_id = m.id) AS jml_booking
                FROM motors m
                WHERE m.user_id = ?
                ORDER BY m.id DESC
            ");
            $stmtDM->execute([$detailId]);
            $detailMotors = $stmtDM->fetchAll(PDO::FETCH_ASSOC);

            $stmtStatB = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE user_id = ?');
            $stmtStatB->execute([$detailId]);
            $detailStat['total_booking'] = (int) $stmtStatB->fetchColumn();

            $stmtStatI = $pdo->prepare("
                SELECT
                    COALESCE(SUM(CASE WHEN status_bayar = 'Lunas' THEN total_biaya ELSE 0 END), 0) AS belanja,
                    SUM(CASE WHEN status_bayar = 'Belum Lunas' THEN 1 ELSE 0 END) AS belum_lunas
                FROM invoices
                WHERE user_id = ?
            ");
            $stmtStatI->execute([$detailId]);
            $rowSI                       = $stmtStatI->fetch(PDO::FETCH_ASSOC);
            $detailStat['total_belanja'] = (int) ($rowSI['belanja'] ?? 0);
            $detailStat['belum_lunas']   = (int) ($rowSI['belum_lunas'] ?? 0);

            $stmtHist = $pdo->prepare('
                SELECT
                    b.id,
                    b.kode_booking,
                    b.tanggal,
                    b.layanan,
                    b.status,
                    m.merk,
                    m.tipe,
                    m.plat_nomor,
                    i.kode_nota,
                    i.total_biaya,
                    i.status_bayar
                FROM bookings b
                LEFT JOIN motors m ON m.id = b.motor_id
                LEFT JOIN invoices i ON i.booking_id = b.id
                WHERE b.user_id = ?
                ORDER BY b.tanggal DESC, b.id DESC
                LIMIT 10
            ');
            $stmtHist->execute([$detailId]);
            $detailHistory = $stmtHist->fetchAll(PDO::FETCH_ASSOC);
        }
    } catch (PDOException $ex) {
        $errorDb[] = 'detail_pelanggan: ' . $ex->getMessage();
    }
}

// ===== 3. DAFTAR PELANGGAN & PAGINATION =====
$whereClauses = [];
$bindParams   = [];

if ($tabFilter === 'punya_motor') {
    $whereClauses[] = 'COALESCE(mc.jml_motor, 0) > 0';
} elseif ($tabFilter === 'tanpa_motor') {
    $whereClauses[] = 'COALESCE(mc.jml_motor, 0) = 0';
} elseif ($tabFilter === 'pengingat') {
    $whereClauses[] = 'COALESCE(mc.jml_due, 0) > 0';
}

if ($kataCari !== '') {
    $like           = '%' . $kataCari . '%';
    $whereClauses[] = '(
        u.nama LIKE ?
        OR u.whatsapp LIKE ?
        OR u.email LIKE ?
        OR u.alamat LIKE ?
        OR u.plat_nomor LIKE ?
        OR EXISTS (
            SELECT 1 FROM motors ms
            WHERE ms.user_id = u.id
              AND (ms.plat_nomor LIKE ? OR ms.merk LIKE ? OR ms.tipe LIKE ?)
        )
    )';
    for ($k = 0; $k < 8; $k++) {
        $bindParams[] = $like;
    }
}

switch ($sortFilter) {
    case 'nama':
        $orderSql = 'u.nama ASC, u.id DESC';
        break;
    case 'booking':
        $orderSql = 'COALESCE(bc.jml_booking, 0) DESC, u.id DESC';
        break;
    case 'belanja':
        $orderSql = 'COALESCE(ic.total_belanja, 0) DESC, u.id DESC';
        break;
    default:
        $orderSql = 'u.created_at DESC, u.id DESC';
        break;
}

$whereSql     = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';
$daftarUser   = [];
$totalCocok   = 0;
$totalHalaman = 1;

$subMotorSql = "
    SELECT
        user_id,
        COUNT(*) AS jml_motor,
        MAX(servis_terakhir) AS servis_terakhir,
        SUM(CASE WHEN servis_terakhir IS NOT NULL AND servis_terakhir <= DATE_SUB(CURDATE(), INTERVAL 90 DAY) THEN 1 ELSE 0 END) AS jml_due,
        GROUP_CONCAT(CONCAT(merk, ' ', tipe, ' (', plat_nomor, ')') ORDER BY id ASC SEPARATOR '||') AS ringkas_motor
    FROM motors
    GROUP BY user_id
";

try {
    $sqlCount = "
        SELECT COUNT(*)
        FROM users u
        LEFT JOIN ($subMotorSql) mc ON mc.user_id = u.id
        $whereSql
    ";
    $stmtCount = $pdo->prepare($sqlCount);
    $stmtCount->execute($bindParams);
    $totalCocok   = (int) $stmtCount->fetchColumn();
    $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));

    if ($page > $totalHalaman) {
        $page = $totalHalaman;
    }

    $limit = (int) $perHalaman;
    $off   = (int) (($page - 1) * $perHalaman);

    $sqlData = "
        SELECT
            u.id,
            u.nama,
            u.whatsapp,
            u.email,
            u.alamat,
            u.plat_nomor,
            u.created_at,
            COALESCE(mc.jml_motor, 0) AS jml_motor,
            mc.servis_terakhir,
            COALESCE(mc.jml_due, 0) AS jml_due,
            mc.ringkas_motor,
            COALESCE(bc.jml_booking, 0) AS jml_booking,
            bc.booking_terakhir,
            COALESCE(ic.total_belanja, 0) AS total_belanja,
            COALESCE(ic.jml_belum_lunas, 0) AS jml_belum_lunas
        FROM users u
        LEFT JOIN ($subMotorSql) mc ON mc.user_id = u.id
        LEFT JOIN (
            SELECT user_id, COUNT(*) AS jml_booking, MAX(tanggal) AS booking_terakhir
            FROM bookings
            GROUP BY user_id
        ) bc ON bc.user_id = u.id
        LEFT JOIN (
            SELECT
                user_id,
                COALESCE(SUM(CASE WHEN status_bayar = 'Lunas' THEN total_biaya ELSE 0 END), 0) AS total_belanja,
                SUM(CASE WHEN status_bayar = 'Belum Lunas' THEN 1 ELSE 0 END) AS jml_belum_lunas
            FROM invoices
            GROUP BY user_id
        ) ic ON ic.user_id = u.id
        $whereSql
        ORDER BY $orderSql
        LIMIT $limit OFFSET $off
    ";
    $stmtData = $pdo->prepare($sqlData);
    $stmtData->execute($bindParams);
    $daftarUser = $stmtData->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $errorDb[] = 'daftar_pelanggan: ' . $ex->getMessage();
}

$adaFilterAktif = ($tabFilter !== 'semua' || $kataCari !== '' || $sortFilter !== 'terbaru');
$baseQueryState = [
    'tab'  => $tabFilter,
    'q'    => $kataCari,
    'sort' => $sortFilter,
    'page' => $page,
];
$tutupDetailUrl = pelanggan_url($baseQueryState);
$bulanLabelMap  = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$namaBulanNow   = $bulanLabelMap[(int) date('n')];
?>

<style>
  dialog.plg-modal {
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

  dialog.plg-modal.sm {
    width: min(420px, calc(100% - 32px));
  }

  dialog.plg-modal[open] {
    animation: plgModalIn 220ms var(--ease);
  }

  @keyframes plgModalIn {
    from {
      opacity: 0;
      transform: translateY(10px) scale(0.98);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  dialog.plg-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.55);
  }

  body:has(dialog.plg-modal[open]) {
    overflow: hidden;
  }

  @media (prefers-reduced-motion: reduce) {
    dialog.plg-modal[open] {
      animation: none;
    }
  }
</style>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data pelanggan gagal dimuat dari database. Pastikan struktur kolom tabel <code>users</code> dan <code>motors</code> pada <code>mekanika_db</code> sudah sesuai.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<?php if ($detailUser): ?>
  <?php
  $detId      = (int) $detailUser['id'];
  $detWaUrl   = pelanggan_wa_url($detailUser['whatsapp'] ?? '', 'Halo ' . ($detailUser['nama'] ?? 'Pelanggan') . ', kami dari bengkel Mekanika.');
  $detBisaHps = ($detailStat['total_booking'] === 0 && $detailStat['total_belanja'] === 0 && $detailStat['belum_lunas'] === 0);
  ?>
  <!-- PANEL DETAIL PELANGGAN & GARASI MOTOR -->
  <section aria-labelledby="judul-detail-pelanggan" class="mb-8 border-y-2 border-ink bg-surface px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
      <div class="min-w-0">
        <h2 id="judul-detail-pelanggan" class="font-display text-[20px] font-bold leading-tight text-ink">
          <?= admin_e($detailUser['nama']) ?>
        </h2>
        <p class="mt-1 text-[12.5px] text-muted">
          Terdaftar sejak <span class="num text-ink"><?= admin_tgl($detailUser['created_at'] ?? null) ?></span>
          <?php if (!empty($detailUser['alamat'])): ?>
            <span class="mx-1.5 text-line">/</span>
            <span><?= admin_e($detailUser['alamat']) ?></span>
          <?php endif; ?>
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <?php if ($detWaUrl !== ''): ?>
          <a
            href="<?= admin_e($detWaUrl) ?>"
            target="_blank"
            rel="noopener"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
          >
            <?= pelanggan_ikon('pesan', 'w-3.5 h-3.5') ?>
            <span>WhatsApp</span>
          </a>
        <?php endif; ?>

        <button
          type="button"
          data-edit-pelanggan
          data-id="<?= $detId ?>"
          data-nama="<?= admin_e($detailUser['nama']) ?>"
          data-whatsapp="<?= admin_e($detailUser['whatsapp'] ?? '') ?>"
          data-email="<?= admin_e($detailUser['email'] ?? '') ?>"
          data-alamat="<?= admin_e($detailUser['alamat'] ?? '') ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
        >
          <?= pelanggan_ikon('edit', 'w-3.5 h-3.5') ?>
          <span>Edit profil</span>
        </button>

        <?php if ($detBisaHps): ?>
          <button
            type="button"
            data-hapus-pelanggan
            data-id="<?= $detId ?>"
            data-nama="<?= admin_e($detailUser['nama']) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
          >
            <?= pelanggan_ikon('hapus', 'w-3.5 h-3.5') ?>
            <span>Hapus</span>
          </button>
        <?php endif; ?>

        <a href="<?= admin_e($tutupDetailUrl) ?>" class="px-2 py-1.5 text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</a>
      </div>
    </div>

    <!-- Metadata kontak & ringkasan akun -->
    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 border-b border-line py-4 text-[13px] lg:grid-cols-5">
      <div>
        <dt class="text-[11.5px] text-muted">WhatsApp</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= admin_e($detailUser['whatsapp'] ?? '-') ?></dd>
      </div>
      <div class="min-w-0">
        <dt class="text-[11.5px] text-muted">Email</dt>
        <dd class="mt-0.5 truncate font-medium text-ink" title="<?= admin_e($detailUser['email'] ?? '') ?>"><?= !empty($detailUser['email']) ? admin_e($detailUser['email']) : '-' ?></dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Unit motor</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= count($detailMotors) ?> unit</dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Total booking</dt>
        <dd class="num mt-0.5 font-semibold text-ink"><?= $detailStat['total_booking'] ?> kali</dd>
      </div>
      <div>
        <dt class="text-[11.5px] text-muted">Belanja lunas</dt>
        <dd class="num mt-0.5 font-semibold text-ink">
          <?= admin_rupiah($detailStat['total_belanja']) ?>
          <?php if ($detailStat['belum_lunas'] > 0): ?>
            <span class="block text-[11.5px] font-medium text-accent"><?= $detailStat['belum_lunas'] ?> nota belum lunas</span>
          <?php endif; ?>
        </dd>
      </div>
    </dl>

    <!-- Daftar Motor Pelanggan -->
    <div class="py-5">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <h3 class="font-display text-[15px] font-bold text-ink">Unit motor terdaftar</h3>
        <button
          type="button"
          data-tambah-motor
          data-user-id="<?= $detId ?>"
          data-user-nama="<?= admin_e($detailUser['nama']) ?>"
          class="inline-flex items-center gap-1.5 rounded-md bg-ink px-3 py-1.5 text-[12px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
        >
          <?= pelanggan_ikon('tambah', 'w-3.5 h-3.5') ?>
          <span>Tambah motor</span>
        </button>
      </div>

      <?php if (!$detailMotors): ?>
        <p class="border-y border-line py-4 text-[13px] text-muted">
          Belum ada motor yang terdaftar di garasi pelanggan ini<?php if (!empty($detailUser['plat_nomor'])): ?> (plat awal di profil: <span class="num font-semibold text-ink"><?= admin_e($detailUser['plat_nomor']) ?></span>)<?php endif; ?>.
        </p>
      <?php else: ?>
        <div class="overflow-x-auto border-y border-line">
          <table class="w-full min-w-[640px] border-collapse text-left text-[13px]">
            <thead>
              <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
                <th class="py-2.5 pr-4">Kendaraan</th>
                <th class="py-2.5 pr-4">Plat nomor</th>
                <?php if ($motorPunyaTahun): ?>
                  <th class="py-2.5 pr-4">Tahun</th>
                <?php endif; ?>
                <th class="py-2.5 pr-4 text-right">Odometer</th>
                <th class="py-2.5 pr-4">Servis terakhir</th>
                <th class="py-2.5 text-right">Aksi</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailMotors as $mtr): ?>
                <?php
                $mtrId   = (int) $mtr['id'];
                $hariAgo = pelanggan_selisih_hari($mtr['servis_terakhir'] ?? null);
                $dueSrv  = ($hariAgo !== null && $hariAgo >= 90);
                $msgSrv  = 'Halo ' . $detailUser['nama'] . ', motor ' . trim($mtr['merk'] . ' ' . $mtr['tipe']) . ' (' . $mtr['plat_nomor'] . ') terakhir servis pada ' . admin_tgl($mtr['servis_terakhir'] ?? null) . '. Sudah waktunya servis berkala di Mekanika.';
                ?>
                <tr>
                  <td class="py-3 pr-4 font-medium text-ink">
                    <?= admin_e(trim($mtr['merk'] . ' ' . $mtr['tipe'])) ?>
                  </td>
                  <td class="num py-3 pr-4 font-semibold text-ink"><?= admin_e($mtr['plat_nomor']) ?></td>
                  <?php if ($motorPunyaTahun): ?>
                    <td class="num py-3 pr-4 text-muted"><?= !empty($mtr['tahun']) ? admin_e($mtr['tahun']) : '-' ?></td>
                  <?php endif; ?>
                  <td class="num py-3 pr-4 text-right text-ink"><?= number_format((int) ($mtr['odometer'] ?? 0), 0, ',', '.') ?> km</td>
                  <td class="py-3 pr-4">
                    <?php if (!empty($mtr['servis_terakhir'])): ?>
                      <span class="num text-ink"><?= admin_tgl($mtr['servis_terakhir']) ?></span>
                      <?php if ($dueSrv): ?>
                        <span class="ml-2 inline-block rounded-full bg-[var(--warn-bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--warn-text)]">
                          <?= $hariAgo ?> hari lalu
                        </span>
                      <?php endif; ?>
                    <?php else: ?>
                      <span class="text-muted">Belum tercatat</span>
                    <?php endif; ?>
                  </td>
                  <td class="whitespace-nowrap py-3 text-right">
                    <div class="inline-flex items-center justify-end gap-2">
                      <?php if ($dueSrv && !empty($detailUser['whatsapp'])): ?>
                        <a
                          href="<?= admin_e(pelanggan_wa_url($detailUser['whatsapp'], $msgSrv)) ?>"
                          target="_blank"
                          rel="noopener"
                          class="rounded-md px-2 py-1 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                        >Ingatkan</a>
                      <?php endif; ?>
                      <button
                        type="button"
                        data-edit-motor
                        data-id="<?= $mtrId ?>"
                        data-user-id="<?= $detId ?>"
                        data-merk="<?= admin_e($mtr['merk']) ?>"
                        data-tipe="<?= admin_e($mtr['tipe']) ?>"
                        data-tahun="<?= admin_e($mtr['tahun'] ?? '') ?>"
                        data-plat="<?= admin_e($mtr['plat_nomor']) ?>"
                        data-odometer="<?= (int) ($mtr['odometer'] ?? 0) ?>"
                        data-servis="<?= admin_e($mtr['servis_terakhir'] ?? '') ?>"
                        data-bisa-hapus="<?= ((int) ($mtr['jml_booking'] ?? 0) === 0) ? '1' : '0' ?>"
                        class="rounded-md border border-line bg-surface px-2.5 py-1 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                      >Edit</button>
                    </div>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>

    <!-- Riwayat Booking & Nota Terbaru -->
    <div class="border-t border-line pt-5">
      <h3 class="mb-3 font-display text-[15px] font-bold text-ink">Riwayat booking terakhir</h3>

      <?php if (!$detailHistory): ?>
        <p class="text-[13px] text-muted">Pelanggan ini belum memiliki riwayat booking servis.</p>
      <?php else: ?>
        <div class="overflow-x-auto border-y border-line">
          <table class="w-full min-w-[680px] border-collapse text-left text-[13px]">
            <thead>
              <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
                <th class="py-2.5 pr-4">Kode</th>
                <th class="py-2.5 pr-4">Tanggal</th>
                <th class="py-2.5 pr-4">Kendaraan</th>
                <th class="py-2.5 pr-4">Layanan</th>
                <th class="py-2.5 pr-4">Status</th>
                <th class="py-2.5 text-right">Nota</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailHistory as $hist): ?>
                <?php
                $kodeB = !empty($hist['kode_booking']) ? (string) $hist['kode_booking'] : ('#' . $hist['id']);
                $mtrH  = !empty($hist['merk']) ? trim($hist['merk'] . ' ' . $hist['tipe']) : '-';
                ?>
                <tr>
                  <td class="num whitespace-nowrap py-2.5 pr-4">
                    <a href="servis.php?q=<?= urlencode($kodeB) ?>" class="font-semibold text-ink hover:text-accent"><?= admin_e($kodeB) ?></a>
                  </td>
                  <td class="num whitespace-nowrap py-2.5 pr-4 text-muted"><?= admin_tgl($hist['tanggal'] ?? null) ?></td>
                  <td class="py-2.5 pr-4">
                    <span class="text-ink"><?= admin_e($mtrH) ?></span>
                    <?php if (!empty($hist['plat_nomor'])): ?>
                      <span class="num block text-[11.5px] text-muted"><?= admin_e($hist['plat_nomor']) ?></span>
                    <?php endif; ?>
                  </td>
                  <td class="max-w-[220px] py-2.5 pr-4">
                    <span class="block truncate text-ink" title="<?= admin_e($hist['layanan'] ?? '') ?>"><?= admin_e($hist['layanan'] ?? '-') ?></span>
                  </td>
                  <td class="whitespace-nowrap py-2.5 pr-4">
                    <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= pelanggan_status_booking_kelas((string) ($hist['status'] ?? '')) ?>">
                      <?= admin_e($hist['status'] ?? '-') ?>
                    </span>
                  </td>
                  <td class="num whitespace-nowrap py-2.5 text-right">
                    <?php if (!empty($hist['kode_nota'])): ?>
                      <a href="nota.php?kode=<?= urlencode((string) $hist['kode_nota']) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]">
                        <?= admin_e($hist['kode_nota']) ?>
                      </a>
                      <span class="block text-[11px] text-muted"><?= admin_rupiah($hist['total_biaya'] ?? 0) ?></span>
                    <?php elseif (($hist['status'] ?? '') !== 'Dibatalkan'): ?>
                      <a href="nota.php?booking_id=<?= (int) $hist['id'] ?>" class="text-[12px] font-semibold text-muted hover:text-ink">Buat nota</a>
                    <?php else: ?>
                      <span class="text-[12px] text-muted">-</span>
                    <?php endif; ?>
                  </td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    </div>
  </section>
<?php elseif ($detailId > 0): ?>
  <p class="mb-6 rounded-md bg-[var(--warn-bg)] px-4 py-2.5 text-[13px] text-[var(--warn-text)]">
    Data pelanggan dengan ID <?= $detailId ?> tidak ditemukan atau telah dihapus.
  </p>
<?php endif; ?>

<!-- KPI PELANGGAN (FLAT LEDGER) -->
<section aria-label="Ringkasan data pelanggan" class="mb-8 border-y border-line bg-surface">
  <dl class="grid grid-cols-2 divide-y divide-line md:grid-cols-4 md:divide-x md:divide-y-0">
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Total pelanggan</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['total_pelanggan'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Akun pelanggan aktif</p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Motor terdaftar</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['total_motor'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Unit di garasi pelanggan</p>
    </div>

    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Baru <?= admin_e($namaBulanNow) ?></dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['baru_bulan_ini'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Pendaftar bulan ini</p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Perlu pengingat servis</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= $kpi['motor_pengingat'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($kpi['motor_pengingat'] > 0): ?>
          <a href="<?= admin_e(pelanggan_url(['tab' => 'pengingat'])) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]">Lihat pelanggan terkait</a>
        <?php else: ?>
          Belum ada servis lewat 90 hari
        <?php endif; ?>
      </p>
    </div>
  </dl>
</section>

<!-- TAB KATEGORI PELANGGAN -->
<nav aria-label="Filter kategori pelanggan" class="mb-5 overflow-x-auto border-b border-line">
  <ul class="flex min-w-max items-center gap-5">
    <?php foreach (['semua' => 'Semua', 'punya_motor' => 'Punya motor', 'tanpa_motor' => 'Tanpa motor', 'pengingat' => 'Perlu pengingat'] as $key => $label): ?>
      <?php
      $aktifTab = ($tabFilter === $key);
      $urlTab   = pelanggan_url(['tab' => $key, 'q' => $kataCari, 'sort' => $sortFilter]);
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

<!-- BAR PENCARIAN & PENGURUTAN -->
<section class="mb-6">
  <form method="get" action="pelanggan.php" class="flex flex-col gap-3 sm:flex-row sm:items-end">
    <?php if ($tabFilter !== 'semua'): ?>
      <input type="hidden" name="tab" value="<?= admin_e($tabFilter) ?>">
    <?php endif; ?>

    <div class="min-w-0 flex-1">
      <label for="cari-pelanggan" class="mb-1 block text-[12px] font-medium text-muted">Cari nama, WhatsApp, email, alamat, plat nomor, atau tipe motor</label>
      <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
          <?= pelanggan_ikon('cari', 'w-4 h-4') ?>
        </span>
        <input
          id="cari-pelanggan"
          name="q"
          type="search"
          value="<?= admin_e($kataCari) ?>"
          placeholder="Misal: Budi, 0812, atau B 1234 XYZ"
          class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
        >
      </div>
    </div>

    <div class="sm:w-[190px]">
      <label for="sort-pelanggan" class="mb-1 block text-[12px] font-medium text-muted">Urutkan</label>
      <select
        id="sort-pelanggan"
        name="sort"
        class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
      >
        <option value="terbaru" <?= $sortFilter === 'terbaru' ? 'selected' : '' ?>>Terbaru bergabung</option>
        <option value="nama" <?= $sortFilter === 'nama' ? 'selected' : '' ?>>Nama A–Z</option>
        <option value="booking" <?= $sortFilter === 'booking' ? 'selected' : '' ?>>Booking terbanyak</option>
        <option value="belanja" <?= $sortFilter === 'belanja' ? 'selected' : '' ?>>Belanja tertinggi</option>
      </select>
    </div>

    <div class="flex items-center gap-2">
      <button
        type="submit"
        class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
      >Terapkan</button>
      <?php if ($adaFilterAktif): ?>
        <a href="pelanggan.php" class="whitespace-nowrap px-2 py-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- TABEL DAFTAR PELANGGAN -->
<section aria-label="Daftar pelanggan">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-muted">
    <span>
      Menampilkan <strong class="num text-ink"><?= count($daftarUser) ?></strong> dari <strong class="num text-ink"><?= $totalCocok ?></strong> pelanggan
    </span>
    <?php if ($totalHalaman > 1): ?>
      <span class="num">Halaman <?= $page ?> dari <?= $totalHalaman ?></span>
    <?php endif; ?>
  </div>

  <?php if (!$daftarUser): ?>
    <div class="border-y border-line bg-surface px-5 py-10 text-center">
      <p class="text-[13.5px] text-muted">
        <?= $adaFilterAktif ? 'Tidak ada pelanggan yang sesuai dengan filter pencarian.' : 'Belum ada data pelanggan yang terdaftar.' ?>
      </p>
      <?php if (!$adaFilterAktif): ?>
        <button type="button" data-trigger-tambah class="mt-3 inline-flex items-center gap-1.5 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white hover:bg-[var(--accent-hover)]">
          <?= pelanggan_ikon('tambah', 'w-4 h-4') ?>
          <span>Tambah pelanggan pertama</span>
        </button>
      <?php else: ?>
        <a href="pelanggan.php" class="mt-3 inline-block text-[13px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset filter</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[920px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">Pelanggan</th>
            <th class="px-4 py-3">Kontak</th>
            <th class="px-4 py-3">Motor terdaftar</th>
            <th class="px-4 py-3">Servis terakhir</th>
            <th class="px-4 py-3 text-right">Booking</th>
            <th class="px-4 py-3 text-right">Belanja lunas</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarUser as $row): ?>
            <?php
            $uid        = (int) $row['id'];
            $isAktifRow = ($detailUser && (int) $detailUser['id'] === $uid);
            $urlDetail  = pelanggan_url(array_merge($baseQueryState, ['id' => $uid]));
            $motorArr   = !empty($row['ringkas_motor']) ? explode('||', (string) $row['ringkas_motor']) : [];
            $jmlMotor   = (int) ($row['jml_motor'] ?? 0);
            $jmlDue     = (int) ($row['jml_due'] ?? 0);
            $waLink     = pelanggan_wa_url($row['whatsapp'] ?? '');
            ?>
            <tr class="transition-colors duration-150 <?= $isAktifRow ? 'bg-[var(--accent-soft)]/35' : 'hover:bg-canvas/60' ?>">
              <td class="px-4 py-3.5 <?= $isAktifRow ? 'border-l-2 border-l-accent' : '' ?>">
                <a href="<?= admin_e($urlDetail) ?>" class="block font-semibold text-ink hover:text-accent">
                  <?= admin_e($row['nama']) ?>
                </a>
                <span class="num block text-[11.5px] text-muted">Gabung <?= admin_tgl($row['created_at'] ?? null) ?></span>
              </td>

              <td class="px-4 py-3.5">
                <?php if ($waLink !== ''): ?>
                  <a href="<?= admin_e($waLink) ?>" target="_blank" rel="noopener" class="num block font-medium text-ink hover:text-accent">
                    <?= admin_e($row['whatsapp']) ?>
                  </a>
                <?php else: ?>
                  <span class="num block text-muted">-</span>
                <?php endif; ?>
                <?php if (!empty($row['email'])): ?>
                  <span class="block max-w-[180px] truncate text-[11.5px] text-muted" title="<?= admin_e($row['email']) ?>"><?= admin_e($row['email']) ?></span>
                <?php endif; ?>
              </td>

              <td class="max-w-[240px] px-4 py-3.5">
                <?php if ($jmlMotor === 0): ?>
                  <?php if (!empty($row['plat_nomor'])): ?>
                    <span class="num block text-[12px] font-medium text-ink"><?= admin_e($row['plat_nomor']) ?></span>
                  <?php endif; ?>
                  <button
                    type="button"
                    data-tambah-motor
                    data-user-id="<?= $uid ?>"
                    data-user-nama="<?= admin_e($row['nama']) ?>"
                    class="text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                  >Tambah motor</button>
                <?php else: ?>
                  <span class="block truncate font-medium text-ink" title="<?= admin_e(implode(', ', $motorArr)) ?>">
                    <?= admin_e($motorArr[0] ?? '') ?>
                  </span>
                  <?php if ($jmlMotor > 1): ?>
                    <span class="num block text-[11.5px] text-muted">+<?= $jmlMotor - 1 ?> motor lainnya</span>
                  <?php endif; ?>
                <?php endif; ?>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5">
                <?php if (!empty($row['servis_terakhir'])): ?>
                  <span class="num block text-ink"><?= admin_tgl($row['servis_terakhir']) ?></span>
                  <?php if ($jmlDue > 0): ?>
                    <span class="mt-0.5 inline-block rounded-full bg-[var(--warn-bg)] px-2 py-0.5 text-[11px] font-semibold text-[var(--warn-text)]">
                      Perlu servis
                    </span>
                  <?php endif; ?>
                <?php else: ?>
                  <span class="text-[12px] text-muted">Belum ada</span>
                <?php endif; ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right font-medium text-ink">
                <?= (int) ($row['jml_booking'] ?? 0) ?>
                <?php if ((int) ($row['jml_belum_lunas'] ?? 0) > 0): ?>
                  <span class="block text-[11px] font-semibold text-accent"><?= (int) $row['jml_belum_lunas'] ?> blm lunas</span>
                <?php endif; ?>
              </td>

              <td class="num whitespace-nowrap px-4 py-3.5 text-right font-semibold text-ink">
                <?= admin_rupiah($row['total_belanja'] ?? 0) ?>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5 text-right">
                <div class="inline-flex items-center justify-end gap-2">
                  <a
                    href="<?= admin_e($urlDetail) ?>"
                    class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                  >Detail</a>
                  <button
                    type="button"
                    data-edit-pelanggan
                    data-id="<?= $uid ?>"
                    data-nama="<?= admin_e($row['nama']) ?>"
                    data-whatsapp="<?= admin_e($row['whatsapp'] ?? '') ?>"
                    data-email="<?= admin_e($row['email'] ?? '') ?>"
                    data-alamat="<?= admin_e($row['alamat'] ?? '') ?>"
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
      <nav aria-label="Navigasi halaman pelanggan" class="mt-5 flex items-center justify-between gap-3">
        <?php if ($page > 1): ?>
          <a
            href="<?= admin_e(pelanggan_url(array_merge($baseQueryState, ['page' => $page - 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <?= pelanggan_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <?= pelanggan_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </span>
        <?php endif; ?>

        <span class="num text-[12.5px] text-muted">Halaman <?= $page ?> / <?= $totalHalaman ?></span>

        <?php if ($page < $totalHalaman): ?>
          <a
            href="<?= admin_e(pelanggan_url(array_merge($baseQueryState, ['page' => $page + 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <span>Berikutnya</span>
            <?= pelanggan_ikon('kanan', 'w-4 h-4') ?>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <span>Berikutnya</span>
            <?= pelanggan_ikon('kanan', 'w-4 h-4') ?>
          </span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- MODAL: TAMBAH PELANGGAN -->
<dialog id="modal-tambah-pelanggan" class="plg-modal" aria-labelledby="judul-modal-tambah">
  <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
    <h2 id="judul-modal-tambah" class="font-display text-[18px] font-bold text-ink">Tambah pelanggan baru</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/pelanggan.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="tambah_pelanggan">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Nama lengkap</span>
        <input name="nama" type="text" maxlength="100" required placeholder="Misal: Budi Santoso" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Nomor WhatsApp</span>
        <input name="whatsapp" type="tel" maxlength="15" required placeholder="081234567890" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Email (opsional)</span>
        <input name="email" type="email" maxlength="120" placeholder="nama@email.com" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kata sandi awal (opsional)</span>
        <input id="tambah-pw" name="password" type="text" minlength="6" placeholder="Otomatis jika dikosongkan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Alamat (opsional)</span>
      <input name="alamat" type="text" maxlength="255" placeholder="Nama jalan, kelurahan, atau patokan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div class="border-t border-line pt-4">
      <label class="flex items-center gap-2 text-[13px] font-semibold text-ink">
        <input type="checkbox" id="input-ada-motor-awal" name="ada_motor_awal" value="1" class="h-4 w-4 accent-[var(--accent)]">
        <span>Sekaligus daftarkan 1 unit motor</span>
      </label>

      <div id="wrap-motor-awal" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-2" hidden>
        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Merk</span>
          <input name="motor_merk" type="text" maxlength="30" placeholder="Honda / Yamaha" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>

        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Tipe</span>
          <input name="motor_tipe" type="text" maxlength="40" placeholder="Vario 160 / NMAX" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>

        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Plat nomor</span>
          <input name="motor_plat_nomor" type="text" maxlength="12" placeholder="B 1234 XYZ" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>

        <?php if ($motorPunyaTahun): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Tahun (opsional)</span>
            <input name="motor_tahun" type="number" min="1980" max="<?= (int) date('Y') + 1 ?>" placeholder="2023" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>

        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Odometer (km)</span>
          <input name="motor_odometer" type="number" min="0" max="999999" value="0" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>

        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Servis terakhir (opsional)</span>
          <input name="motor_servis_terakhir" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>
      </div>
    </div>

    <div class="flex justify-end gap-2 border-t border-line pt-4">
      <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
      <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan pelanggan</button>
    </div>
  </form>
</dialog>

<!-- MODAL: EDIT PELANGGAN -->
<dialog id="modal-edit-pelanggan" class="plg-modal" aria-labelledby="judul-modal-edit">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-edit" class="font-display text-[18px] font-bold text-ink">Edit profil pelanggan</h2>
      <p id="edit-nama-label" class="mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/pelanggan.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="edit_pelanggan">
    <input type="hidden" name="user_id" id="edit-user-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Nama lengkap</span>
        <input id="edit-nama" name="nama" type="text" maxlength="100" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Nomor WhatsApp</span>
        <input id="edit-whatsapp" name="whatsapp" type="tel" maxlength="15" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Email (opsional)</span>
        <input id="edit-email" name="email" type="email" maxlength="120" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Reset kata sandi (opsional)</span>
        <input id="edit-password" name="password_baru" type="text" minlength="6" placeholder="Kosongkan jika tetap" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Alamat (opsional)</span>
      <input id="edit-alamat" name="alamat" type="text" maxlength="255" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button
        type="button"
        id="btn-edit-ke-hapus-pelanggan"
        class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
      >
        <?= pelanggan_ikon('hapus', 'w-3.5 h-3.5') ?>
        <span>Hapus akun</span>
      </button>

      <div class="flex items-center gap-2">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<!-- MODAL: KONFIRMASI HAPUS PELANGGAN -->
<dialog id="modal-hapus-pelanggan" class="plg-modal sm" aria-labelledby="judul-hapus-pelanggan">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-pelanggan" class="font-display text-[17px] font-bold text-ink">Hapus pelanggan</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">
    Hapus akun <strong class="text-ink" id="hapus-nama-teks"></strong> beserta data motornya? Penghapusan otomatis ditolak jika pelanggan masih memiliki riwayat booking atau nota transaksi.
  </p>
  <form method="post" action="../../backend/config/pelanggan.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_pelanggan">
    <input type="hidden" name="user_id" id="hapus-user-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
    <button type="submit" class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-red-200">Ya, hapus</button>
  </form>
</dialog>

<!-- MODAL: TAMBAH MOTOR -->
<dialog id="modal-tambah-motor" class="plg-modal" aria-labelledby="judul-tambah-motor">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-tambah-motor" class="font-display text-[18px] font-bold text-ink">Tambah unit motor</h2>
      <p id="tm-pemilik-label" class="mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/pelanggan.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="tambah_motor">
    <input type="hidden" name="user_id" id="tm-user-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" id="tm-return-id" value="<?= $detailId ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Merk</span>
        <input id="tm-merk" name="merk" type="text" maxlength="30" required placeholder="Honda / Yamaha" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Tipe</span>
        <input id="tm-tipe" name="tipe" type="text" maxlength="40" required placeholder="Beat Deluxe / Aerox" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Plat nomor</span>
        <input id="tm-plat" name="plat_nomor" type="text" maxlength="12" required placeholder="B 1234 XYZ" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <?php if ($motorPunyaTahun): ?>
        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Tahun (opsional)</span>
          <input id="tm-tahun" name="tahun" type="number" min="1980" max="<?= (int) date('Y') + 1 ?>" placeholder="2024" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>
      <?php endif; ?>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Odometer (km)</span>
        <input id="tm-odometer" name="odometer" type="number" min="0" max="999999" value="0" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block <?= $motorPunyaTahun ? '' : 'sm:col-span-2' ?>">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Servis terakhir (opsional)</span>
        <input id="tm-servis-terakhir" name="servis_terakhir" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="flex justify-end gap-2 border-t border-line pt-4">
      <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
      <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan motor</button>
    </div>
  </form>
</dialog>

<!-- MODAL: EDIT MOTOR -->
<dialog id="modal-edit-motor" class="plg-modal" aria-labelledby="judul-edit-motor">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-edit-motor" class="font-display text-[18px] font-bold text-ink">Edit data motor</h2>
      <p id="em-motor-label" class="num mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/pelanggan.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="edit_motor">
    <input type="hidden" name="motor_id" id="em-motor-id" value="">
    <input type="hidden" name="user_id" id="em-user-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" id="em-return-id" value="<?= $detailId ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Merk</span>
        <input id="em-merk" name="merk" type="text" maxlength="30" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Tipe</span>
        <input id="em-tipe" name="tipe" type="text" maxlength="40" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Plat nomor</span>
        <input id="em-plat" name="plat_nomor" type="text" maxlength="12" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <?php if ($motorPunyaTahun): ?>
        <label class="block">
          <span class="mb-1 block text-[12px] font-semibold text-muted">Tahun (opsional)</span>
          <input id="em-tahun" name="tahun" type="number" min="1980" max="<?= (int) date('Y') + 1 ?>" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
        </label>
      <?php endif; ?>

      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Odometer (km)</span>
        <input id="em-odometer" name="odometer" type="number" min="0" max="999999" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>

      <label class="block <?= $motorPunyaTahun ? '' : 'sm:col-span-2' ?>">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Servis terakhir (opsional)</span>
        <input id="em-servis-terakhir" name="servis_terakhir" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button
        type="button"
        id="btn-edit-ke-hapus-motor"
        class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)] disabled:cursor-not-allowed disabled:opacity-40"
      >
        <?= pelanggan_ikon('hapus', 'w-3.5 h-3.5') ?>
        <span>Hapus motor</span>
      </button>

      <div class="flex items-center gap-2">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<!-- MODAL: KONFIRMASI HAPUS MOTOR -->
<dialog id="modal-hapus-motor" class="plg-modal sm" aria-labelledby="judul-hapus-motor">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-motor" class="font-display text-[17px] font-bold text-ink">Hapus motor</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">
    Hapus unit motor <strong class="num text-ink" id="hm-motor-teks"></strong> dari akun pelanggan ini?
  </p>
  <form method="post" action="../../backend/config/pelanggan.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_motor">
    <input type="hidden" name="motor_id" id="hm-motor-id" value="">
    <input type="hidden" name="user_id" id="hm-user-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" id="hm-return-id" value="<?= $detailId ?>">

    <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
    <button type="submit" class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-red-200">Ya, hapus</button>
  </form>
</dialog>

<script>
  (() => {
    const modalTambah    = document.getElementById('modal-tambah-pelanggan');
    const modalEdit      = document.getElementById('modal-edit-pelanggan');
    const modalHapus     = document.getElementById('modal-hapus-pelanggan');
    const modalTmbMotor  = document.getElementById('modal-tambah-motor');
    const modalEditMotor = document.getElementById('modal-edit-motor');
    const modalHpsMotor  = document.getElementById('modal-hapus-motor');

    function tutupSemuaDialog() {
      document.querySelectorAll('dialog.plg-modal[open]').forEach(d => d.close());
    }

    document.querySelectorAll('[data-tutup-modal]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = btn.closest('dialog');
        if (dlg) dlg.close();
      });
    });

    document.querySelectorAll('dialog.plg-modal').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target === dlg) {
          const rect = dlg.getBoundingClientRect();
          const luar = ev.clientX < rect.left || ev.clientX > rect.right || ev.clientY < rect.top || ev.clientY > rect.bottom;
          if (luar) dlg.close();
        }
      });
    });

    // Buka Modal Tambah Pelanggan
    const bukaTambah = () => {
      if (modalTambah) modalTambah.showModal();
    };
    const btnHeaderTambah = document.getElementById('btn-buka-tambah');
    if (btnHeaderTambah) btnHeaderTambah.addEventListener('click', bukaTambah);
    document.querySelectorAll('[data-trigger-tambah]').forEach(btn => btn.addEventListener('click', bukaTambah));

    // Toggle input motor awal di modal tambah pelanggan
    const cekMotorAwal  = document.getElementById('input-ada-motor-awal');
    const wrapMotorAwal = document.getElementById('wrap-motor-awal');
    if (cekMotorAwal && wrapMotorAwal) {
      const wajibInput = wrapMotorAwal.querySelectorAll('input[name="motor_merk"], input[name="motor_tipe"], input[name="motor_plat_nomor"]');
      const sinkronMotorAwal = () => {
        const aktif = cekMotorAwal.checked;
        wrapMotorAwal.hidden = !aktif;
        wajibInput.forEach(inp => { inp.required = aktif; });
      };
      cekMotorAwal.addEventListener('change', sinkronMotorAwal);
      sinkronMotorAwal();
    }

    // Modal Edit Pelanggan
    let editUserId   = '';
    let editUserNama = '';

    document.querySelectorAll('[data-edit-pelanggan]').forEach(btn => {
      btn.addEventListener('click', () => {
        editUserId   = btn.dataset.id || '';
        editUserNama = btn.dataset.nama || '';

        document.getElementById('edit-user-id').value          = editUserId;
        document.getElementById('edit-nama-label').textContent = editUserNama;
        document.getElementById('edit-nama').value             = editUserNama;
        document.getElementById('edit-whatsapp').value         = btn.dataset.whatsapp || '';
        document.getElementById('edit-email').value            = btn.dataset.email || '';
        document.getElementById('edit-alamat').value           = btn.dataset.alamat || '';
        document.getElementById('edit-password').value         = '';

        modalEdit.showModal();
      });
    });

    // Modal Hapus Pelanggan
    function bukaHapusPelanggan(id, nama) {
      document.getElementById('hapus-user-id').value         = id;
      document.getElementById('hapus-nama-teks').textContent = nama;
      tutupSemuaDialog();
      modalHapus.showModal();
    }

    document.querySelectorAll('[data-hapus-pelanggan]').forEach(btn => {
      btn.addEventListener('click', () => bukaHapusPelanggan(btn.dataset.id || '', btn.dataset.nama || ''));
    });

    const btnEditKeHapusPlg = document.getElementById('btn-edit-ke-hapus-pelanggan');
    if (btnEditKeHapusPlg) {
      btnEditKeHapusPlg.addEventListener('click', () => {
        if (!editUserId) return;
        bukaHapusPelanggan(editUserId, editUserNama);
      });
    }

    // Modal Tambah Motor
    const tmTahun = document.getElementById('tm-tahun');
    document.querySelectorAll('[data-tambah-motor]').forEach(btn => {
      btn.addEventListener('click', () => {
        const uid  = btn.dataset.userId || '';
        const nama = btn.dataset.userNama || '';

        document.getElementById('tm-user-id').value             = uid;
        document.getElementById('tm-return-id').value           = uid;
        document.getElementById('tm-pemilik-label').textContent = nama;
        document.getElementById('tm-merk').value                = '';
        document.getElementById('tm-tipe').value                = '';
        document.getElementById('tm-plat').value                = '';
        if (tmTahun) tmTahun.value                              = '';
        document.getElementById('tm-odometer').value            = '0';
        document.getElementById('tm-servis-terakhir').value     = '';

        modalTmbMotor.showModal();
      });
    });

    // Modal Edit Motor
    let editMotorId   = '';
    let editMotorUid  = '';
    let editMotorPlat = '';

    const emTahun           = document.getElementById('em-tahun');
    const btnEditKeHapusMtr = document.getElementById('btn-edit-ke-hapus-motor');

    document.querySelectorAll('[data-edit-motor]').forEach(btn => {
      btn.addEventListener('click', () => {
        editMotorId   = btn.dataset.id || '';
        editMotorUid  = btn.dataset.userId || '';
        editMotorPlat = btn.dataset.plat || '';
        const bisaHps = btn.dataset.bisaHapus === '1';

        document.getElementById('em-motor-id').value          = editMotorId;
        document.getElementById('em-user-id').value           = editMotorUid;
        document.getElementById('em-return-id').value         = editMotorUid;
        document.getElementById('em-motor-label').textContent = editMotorPlat;
        document.getElementById('em-merk').value              = btn.dataset.merk || '';
        document.getElementById('em-tipe').value              = btn.dataset.tipe || '';
        if (emTahun) emTahun.value                            = btn.dataset.tahun || '';
        document.getElementById('em-plat').value              = editMotorPlat;
        document.getElementById('em-odometer').value          = btn.dataset.odometer || '0';
        document.getElementById('em-servis-terakhir').value   = btn.dataset.servis || '';

        if (btnEditKeHapusMtr) {
          btnEditKeHapusMtr.disabled = !bisaHps;
          btnEditKeHapusMtr.title    = bisaHps ? '' : 'Motor sudah terhubung ke riwayat booking';
        }

        modalEditMotor.showModal();
      });
    });

    if (btnEditKeHapusMtr) {
      btnEditKeHapusMtr.addEventListener('click', () => {
        if (!editMotorId || btnEditKeHapusMtr.disabled) return;
        document.getElementById('hm-motor-id').value         = editMotorId;
        document.getElementById('hm-user-id').value          = editMotorUid;
        document.getElementById('hm-return-id').value        = editMotorUid;
        document.getElementById('hm-motor-teks').textContent = editMotorPlat;
        tutupSemuaDialog();
        modalHpsMotor.showModal();
      });
    }
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>