<?php
// backend/user/dashboard_data.php
declare(strict_types=1);

require_once __DIR__ . '/../shared/database.php';

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

if (empty($_SESSION['csrf_index'])) {
  $_SESSION['csrf_index'] = bin2hex(random_bytes(32));
}

$userId   = (int) $_SESSION['user_id'];
$namaUser = (string) ($_SESSION['nama'] ?? 'Pelanggan');
$inisial  = strtoupper(mb_substr(trim($namaUser), 0, 1)) ?: 'M';

$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $angka): string
{
  return 'Rp' . number_format((float) $angka, 0, ',', '.');
}

function renderStars(int $count): string
{
  $count = max(0, min(5, $count));
  $html = '<span class="inline-flex items-center gap-0.5" role="img" aria-label="Rating ' . $count . ' dari 5">';
  for ($i = 1; $i <= 5; $i++) {
    $fill   = $i <= $count ? 'var(--warning)' : 'none';
    $stroke = $i <= $count ? 'var(--warning)' : 'var(--border-strong)';
    $html .= '<svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="' . $fill . '" stroke="' . $stroke . '" stroke-width="1.75" stroke-linejoin="round"><path d="M12 2.5 14.9 8.4l6.5.9-4.7 4.6 1.1 6.5L12 17.3l-5.8 3.1 1.1-6.5-4.7-4.6 6.5-.9L12 2.5Z"/></svg>';
  }
  return $html . '</span>';
}

function statusBadge(string $status): string
{
  return match ($status) {
    'Selesai', 'Lunas'   => 'badge-success',
    'Dikerjakan'         => 'badge-primary',
    'Menunggu Sparepart' => 'badge-purple',
    'Dibatalkan'         => 'badge-danger',
    default              => 'badge-warning',
  };
}

function ikon(string $n, string $kelas = 'h-4 w-4'): string
{
  return '<svg class="shrink-0 ' . $kelas . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><use href="#i-' . $n . '"/></svg>';
}

function lp_tabel(PDO $pdo, array $kandidat): ?string
{
  foreach ($kandidat as $t) {
    try {
      $st = $pdo->prepare('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1');
      $st->execute([$t]);
      if ($nama = $st->fetchColumn()) return (string) $nama;
    } catch (PDOException) {
    }
  }
  return null;
}

function lp_kolom(PDO $pdo, string $tabel): array
{
  try {
    return array_column($pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  } catch (PDOException) {
    return [];
  }
}

function lp_pilih(array $cols, array $kandidat): ?string
{
  foreach ($kandidat as $k) if (in_array($k, $cols, true)) return $k;
  return null;
}

// 0. Pengaturan bengkel
$cfgBengkel = [
  'nama_bengkel'          => 'Mekanika',
  'jam_buka'              => '08:00',
  'jam_tutup'             => '17:00',
  'interval_servis_bulan' => 3,
  'interval_oli_km'       => 2500,
  'kuota_harian'          => 25,
  'whatsapp_cs'           => '',
  'alamat'                => '',
];
$fileCfg = __DIR__ . '/../config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
  $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
  if (is_array($rawCfg)) {
    $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
  }
}

if ($t = lp_tabel($pdo, ['pengaturan_bengkel', 'pengaturan', 'settings', 'konfigurasi'])) {
  $c = lp_kolom($pdo, $t);
  $kk = lp_pilih($c, ['kunci', 'key_name', 'nama_pengaturan', 'config_key', 'key']);
  $kv = lp_pilih($c, ['nilai', 'value', 'isi', 'config_value']);
  if ($kk && $kv) {
    try {
      foreach ($pdo->query("SELECT `$kk` AS k, `$kv` AS v FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $rc) {
        if (array_key_exists((string) $rc['k'], $cfgBengkel)) $cfgBengkel[(string) $rc['k']] = $rc['v'];
      }
    } catch (PDOException) {
    }
  }
}

$jamBukaFmt  = str_replace(':', '.', substr((string) $cfgBengkel['jam_buka'], 0, 5));
$jamTutupFmt = str_replace(':', '.', substr((string) $cfgBengkel['jam_tutup'], 0, 5));
$intervalBln = max(1, (int) ($cfgBengkel['interval_servis_bulan'] ?? 3));
$intervalKm  = max(500, (int) ($cfgBengkel['interval_oli_km'] ?? 2500));

// 1. Statistik Hero & Servis Aktif
$totalMotor  = 0;
$totalAktif  = 0;
$servisAktif = null;

try {
  $stmt = $pdo->prepare('SELECT COUNT(*) FROM motors WHERE user_id = ?');
  $stmt->execute([$userId]);
  $totalMotor = (int) $stmt->fetchColumn();
} catch (PDOException) {
  $totalMotor = 0;
}

try {
  $stmt = $pdo->prepare("SELECT COUNT(*) FROM bookings WHERE user_id = ? AND status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')");
  $stmt->execute([$userId]);
  $totalAktif = (int) $stmt->fetchColumn();

  $stmtAktif = $pdo->prepare("
    SELECT b.*, m.merk, m.tipe, m.plat_nomor
    FROM bookings b
    JOIN motors m ON m.id = b.motor_id
    WHERE b.user_id = ? AND b.status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')
    ORDER BY b.created_at DESC
    LIMIT 1
  ");
  $stmtAktif->execute([$userId]);
  $servisAktif = $stmtAktif->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (PDOException) {
  $totalAktif  = 0;
  $servisAktif = null;
}

// 2. Motor Saya
$motors = [];
try {
  $stmtMotor = $pdo->prepare('SELECT * FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $motors = [];
}

// 3. Riwayat Servis & Invoice
$totalRiwayat     = 0;
$totalPengeluaran = 0;
$riwayat          = [];
$invoiceItems     = [];
try {
  $stmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(total_biaya), 0) FROM invoices WHERE user_id = ?');
  $stmt->execute([$userId]);
  $rowInv = $stmt->fetch(PDO::FETCH_NUM);
  $totalRiwayat     = (int) ($rowInv[0] ?? 0);
  $totalPengeluaran = (float) ($rowInv[1] ?? 0);

  $stmtRiwayat = $pdo->prepare("
    SELECT i.*, m.merk, m.tipe, m.plat_nomor, b.kode_booking, b.layanan AS layanan_booking
    FROM invoices i
    JOIN motors m ON m.id = i.motor_id
    LEFT JOIN bookings b ON b.id = i.booking_id
    WHERE i.user_id = ?
    ORDER BY COALESCE(i.tanggal_bayar, i.created_at) DESC, i.id DESC
    LIMIT 6
  ");
  $stmtRiwayat->execute([$userId]);
  $riwayat = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

  if ($riwayat !== []) {
    $ids          = array_column($riwayat, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtItems    = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
    $stmtItems->execute($ids);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $it) {
      $invoiceItems[(int) $it['invoice_id']][] = $it;
    }
  }
} catch (PDOException) {
  $totalRiwayat     = 0;
  $totalPengeluaran = 0;
  $riwayat          = [];
}

// 4. Notifikasi
$notifikasiList = [];
$jumlahNotif    = 0;
try {
  $stmtNotif = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6');
  $stmtNotif->execute([$userId]);
  $notifikasiList = $stmtNotif->fetchAll(PDO::FETCH_ASSOC);

  $stmtUnread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND sudah_dibaca = 0');
  $stmtUnread->execute([$userId]);
  $jumlahNotif = (int) $stmtUnread->fetchColumn();
} catch (PDOException) {
  $notifikasiList = [];
  $jumlahNotif    = 0;
}

// 5. Antrean, Layanan, Ulasan, Mekanik
$antre = ['menunggu' => 0, 'dikerjakan' => 0];
try {
  $r = $pdo->query("SELECT SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu, SUM(CASE WHEN status IN ('Dikerjakan','Menunggu Sparepart') THEN 1 ELSE 0 END) AS dikerjakan FROM bookings WHERE DATE(tanggal) = CURDATE() OR status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')")->fetch(PDO::FETCH_ASSOC);
  $antre = ['menunggu' => (int) ($r['menunggu'] ?? 0), 'dikerjakan' => (int) ($r['dikerjakan'] ?? 0)];
} catch (PDOException) {
}

$daftarLayanan = [];
if ($t = lp_tabel($pdo, ['layanans', 'layanan', 'services'])) {
  $c = lp_kolom($pdo, $t);
  $kn = lp_pilih($c, ['nama_layanan', 'nama', 'judul', 'name']);
  $kh = lp_pilih($c, ['harga', 'tarif', 'biaya', 'price']);
  $kd = lp_pilih($c, ['estimasi_menit', 'durasi_menit', 'durasi', 'estimasi']);
  $ks = lp_pilih($c, ['deskripsi', 'keterangan', 'catatan']);
  $ka = lp_pilih($c, ['is_active', 'aktif', 'status_aktif']);
  if ($kn && $kh) {
    try {
      $sql = "SELECT `$kn` AS nama, `$kh` AS harga" . ($kd ? ", `$kd` AS durasi" : ', 30 AS durasi') . ($ks ? ", `$ks` AS deskripsi" : ", '' AS deskripsi") . " FROM `$t`" . ($ka ? " WHERE `$ka` = 1" : '') . ' ORDER BY id ASC LIMIT 24';
      $daftarLayanan = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {
    }
  }
}

$daftarUlasan = [];
if ($t = lp_tabel($pdo, ['ulasan', 'reviews', 'testimoni'])) {
  try {
    $daftarUlasan = $pdo->query("SELECT nama_pelanggan, rating, komentar, balasan_admin, created_at FROM `$t` WHERE is_published = 1 ORDER BY id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
  } catch (PDOException) {
  }
}

$mekanikList = [];
if ($t = lp_tabel($pdo, ['mekanik', 'mekaniks', 'mechanics', 'teknisi'])) {
  $c = lp_kolom($pdo, $t);
  $kn = lp_pilih($c, ['nama', 'nama_mekanik', 'nama_lengkap']);
  $ks = lp_pilih($c, ['spesialisasi', 'keahlian']);
  $kt = lp_pilih($c, ['status', 'status_kerja']);
  if ($kn) {
    try {
      $mekanikList = $pdo->query("SELECT `$kn` AS nama" . ($ks ? ", `$ks` AS spesialisasi" : ", 'Umum' AS spesialisasi") . " FROM `$t`" . ($kt ? " WHERE LOWER(TRIM(`$kt`)) = 'aktif'" : '') . ' ORDER BY id ASC LIMIT 4')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {
    }
  }
}

$urutanStatus = [
  'Menunggu'           => ['step' => 1, 'persen' => 20],
  'Dikerjakan'         => ['step' => 2, 'persen' => 50],
  'Menunggu Sparepart' => ['step' => 3, 'persen' => 75],
  'Selesai'            => ['step' => 4, 'persen' => 100],
];
$stepAktif   = $servisAktif ? ($urutanStatus[$servisAktif['status']]['step'] ?? 1) : 0;
$persenAktif = $servisAktif ? ($urutanStatus[$servisAktif['status']]['persen'] ?? 20) : 0;

$waDigits   = preg_replace('/\D+/', '', (string) $cfgBengkel['whatsapp_cs']) ?? '';
$jamKini    = date('H:i');
$sedangBuka = date('N') < 7 && $jamKini >= substr((string) $cfgBengkel['jam_buka'], 0, 5) && $jamKini < substr((string) $cfgBengkel['jam_tutup'], 0, 5);

$jadwal = [];
foreach ($motors as $m) {
  $item = ['m' => $m, 'tempo' => null, 'sisa' => null, 'porsi' => 0.0];
  $awal = !empty($m['servis_terakhir']) ? strtotime((string) $m['servis_terakhir']) : false;
  if ($awal) {
    $akhir         = strtotime("+{$intervalBln} months", $awal);
    $item['tempo'] = $akhir;
    $item['sisa']  = (int) floor(($akhir - strtotime('today')) / 86400);
    $item['porsi'] = min(1, max(0, (time() - $awal) / max(1, $akhir - $awal)));
  }
  $jadwal[(int) $m['id']] = $item;
}
$urutJadwal = array_values($jadwal);
usort($urutJadwal, fn($a, $b) => ($a['sisa'] ?? PHP_INT_MIN) <=> ($b['sisa'] ?? PHP_INT_MIN));

$labelSisa = function (?int $sisa): string {
  if ($sisa === null) return 'Belum ada catatan servis';
  if ($sisa < 0) return 'Terlewat ' . abs($sisa) . ' hari';
  if ($sisa === 0) return 'Jatuh tempo hari ini';
  return $sisa . ' hari lagi';
};

$perluKonfirmasi = count(array_filter($notifikasiList, fn($n) => ($n['tipe'] ?? '') === 'konfirmasi_biaya' && (($n['status_konfirmasi'] ?? 'pending') === 'pending')));
$rataNota   = $totalRiwayat > 0 ? $totalPengeluaran / $totalRiwayat : 0;
$grafik     = array_reverse($riwayat);
$maksGrafik = max(1, ...array_merge([1], array_map(fn($r) => (int) $r['total_biaya'], $grafik)));
$statusKini = (string) ($servisAktif['status'] ?? '');
$pesanBay   = [
  'Menunggu'           => 'Motor Anda sudah masuk antrean.',
  'Dikerjakan'         => 'Mekanik sedang mengerjakan motor Anda.',
  'Menunggu Sparepart' => 'Pengerjaan menunggu sparepart datang.',
][$statusKini] ?? 'Lift servis kosong. Siap untuk jadwal Anda.';