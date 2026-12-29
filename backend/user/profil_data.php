<?php
// backend/user/profil_data.php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

$dbShared = __DIR__ . '/../shared/database.php';
$dbLegacy = __DIR__ . '/../config/database.php';
if (is_file($dbShared)) {
  require_once $dbShared;
} elseif (is_file($dbLegacy)) {
  require_once $dbLegacy;
} else {
  http_response_code(500);
  exit('File konfigurasi database tidak ditemukan.');
}

date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$userId = (int) $_SESSION['user_id'];

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $n): string
{
  return 'Rp' . number_format((float) $n, 0, ',', '.');
}

function tanggalIndo(?string $tgl): string
{
  if (empty($tgl)) {
    return 'Belum tercatat';
  }
  $ts = strtotime($tgl);
  if (!$ts) {
    return 'Belum tercatat';
  }
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function bulanTahunIndo(?string $tgl): string
{
  if (empty($tgl)) {
    return '-';
  }
  $ts = strtotime($tgl);
  if (!$ts) {
    return '-';
  }
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function kelasStatus(string $status): string
{
  return match ($status) {
    'Selesai'            => 'badge-success',
    'Dikerjakan'         => 'badge-primary',
    'Menunggu Sparepart' => 'badge-purple',
    'Dibatalkan'         => 'badge-danger',
    default              => 'badge-warning',
  };
}

// ===== 0. PENGATURAN BENGKEL =====
$cfgBengkel = [
  'nama_bengkel'          => 'Mekanika',
  'jam_buka'              => '08:00',
  'jam_tutup'             => '17:00',
  'interval_servis_bulan' => 2,
  'interval_oli_km'       => 2500,
];
$fileCfg = __DIR__ . '/../config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
  $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
  if (is_array($rawCfg)) {
    $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
  }
}
$siklusHari = max(30, (int) ($cfgBengkel['interval_servis_bulan'] ?? 2) * 30);

// ===== 1. DATA PROFIL USER =====
$stmtUser = $pdo->prepare('SELECT id, nama, whatsapp, email, alamat, plat_nomor FROM users WHERE id = ? LIMIT 1');
$stmtUser->execute([$userId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user) {
  $logoutUrl = is_file(__DIR__ . '/auth.php')
    ? '../../backend/user/auth.php?aksi=logout'
    : '../../backend/config/auth.php?aksi=logout';
  header('Location: ' . $logoutUrl);
  exit;
}

$kataNama = preg_split('/\s+/', trim((string) ($user['nama'] ?? 'U'))) ?: ['U'];
$inisial  = '';
foreach (array_slice($kataNama, 0, 2) as $k) {
  $inisial .= mb_strtoupper(mb_substr($k, 0, 1));
}
if ($inisial === '') {
  $inisial = 'U';
}

$fieldTerisi = 0;
foreach (['nama', 'whatsapp', 'email', 'alamat'] as $f) {
  if (!empty(trim((string) ($user[$f] ?? '')))) {
    $fieldTerisi++;
  }
}
$kelengkapan = (int) round(($fieldTerisi / 4) * 100);

$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);

// ===== 2. DATA MOTOR MILIK USER =====
$motors     = [];
$errorMotor = '';
try {
  $stmtMotor = $pdo->prepare('SELECT id, user_id, merk, tipe, plat_nomor, odometer, servis_terakhir FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $errorMotor = 'Gagal memuat daftar motor dari database.';
}

// ===== 3. RIWAYAT SERVIS =====
$riwayat        = [];
$itemsByInvoice = [];
$servisPerMotor = [];
$servisSelesai  = 0;
$errorRiwayat   = '';

try {
  $stmtRiwayat = $pdo->prepare("
    SELECT
      b.id AS booking_id,
      b.kode_booking,
      b.motor_id,
      b.layanan,
      b.keluhan,
      b.tanggal,
      b.jam,
      b.status,
      b.nama_mekanik,
      b.catatan_mekanik,
      b.biaya_tambahan,
      m.merk,
      m.tipe,
      m.plat_nomor,
      i.id AS invoice_id,
      i.kode_nota,
      i.ringkasan_layanan,
      i.total_biaya,
      i.tanggal_bayar
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    LEFT JOIN invoices i ON i.booking_id = b.id
    WHERE b.user_id = ?
    ORDER BY b.tanggal DESC, b.id DESC
  ");
  $stmtRiwayat->execute([$userId]);
  $riwayat = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

  foreach ($riwayat as $row) {
    if (($row['status'] ?? '') === 'Selesai') {
      $servisSelesai++;
      $mid = (int) ($row['motor_id'] ?? 0);
      if ($mid > 0) {
        $servisPerMotor[$mid] = ($servisPerMotor[$mid] ?? 0) + 1;
      }
    }
  }

  $invoiceIds = array_values(array_unique(array_filter(array_map('intval', array_column($riwayat, 'invoice_id')))));
  if ($invoiceIds !== []) {
    $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
    $stmtItems    = $pdo->prepare("SELECT invoice_id, nama_item, harga FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
    $stmtItems->execute($invoiceIds);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
      $itemsByInvoice[(int) $item['invoice_id']][] = $item;
    }
  }
} catch (PDOException) {
  $errorRiwayat = 'Gagal memuat riwayat servis dari database.';
}

// ===== 4. TOTAL BIAYA & POIN MEMBER =====
$totalBiaya = 0;
try {
  $stmtTotal = $pdo->prepare('SELECT COALESCE(SUM(total_biaya), 0) FROM invoices WHERE user_id = ?');
  $stmtTotal->execute([$userId]);
  $totalBiaya = (int) $stmtTotal->fetchColumn();
} catch (PDOException) {
  $totalBiaya = 0;
}

$poin       = intdiv($totalBiaya, 1000);
$targetPoin = 750;
$persenPoin = min(100, (int) round(($poin / $targetPoin) * 100));

// ===== 5. JADWAL SERVIS BERIKUTNYA =====
$jadwalTerdekat = null;
$hariIniTs      = strtotime('today');

foreach ($motors as $m) {
  if (empty($m['servis_terakhir'])) {
    continue;
  }
  $terakhirTs = strtotime((string) $m['servis_terakhir']);
  if (!$terakhirTs) {
    continue;
  }
  $jatuhTempoTs = strtotime("+{$siklusHari} days", $terakhirTs);
  $sisaHari     = (int) floor(($jatuhTempoTs - $hariIniTs) / 86400);

  if ($jadwalTerdekat === null || $sisaHari < $jadwalTerdekat['sisa_hari']) {
    $jadwalTerdekat = [
      'motor_id'    => (int) $m['id'],
      'nama_motor'  => trim((string) $m['merk'] . ' ' . (string) $m['tipe']),
      'plat_nomor'  => $m['plat_nomor'],
      'jatuh_tempo' => date('Y-m-d', $jatuhTempoTs),
      'sisa_hari'   => $sisaHari,
    ];
  }
}

// ===== 6. VOUCHER AKTIF =====
$voucher = [];
try {
  $stmtVoucher = $pdo->query("
    SELECT kode, judul, syarat, berlaku_sampai
    FROM vouchers
    WHERE aktif = 1
      AND (berlaku_sampai IS NULL OR berlaku_sampai = '0000-00-00' OR berlaku_sampai >= CURDATE())
    ORDER BY id DESC
  ");
  $voucher = $stmtVoucher->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $voucher = [];
}

// ===== 7. TARIF KALKULATOR DARI TABEL LAYANANS =====
$tarifAcuan = [];
try {
  $colsLay  = array_column($pdo->query('SHOW COLUMNS FROM `layanans`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  $kolNama  = in_array('nama_layanan', $colsLay, true) ? 'nama_layanan' : (in_array('nama', $colsLay, true) ? 'nama' : null);
  $kolHarga = in_array('harga', $colsLay, true) ? 'harga' : (in_array('tarif', $colsLay, true) ? 'tarif' : null);
  $hasAktif = in_array('aktif', $colsLay, true);
  if ($kolNama && $kolHarga) {
    $sqlLay = "SELECT `$kolNama` AS nama, `$kolHarga` AS harga FROM `layanans`";
    if ($hasAktif) {
      $sqlLay .= ' WHERE aktif = 1';
    }
    $sqlLay .= ' ORDER BY id ASC LIMIT 12';
    $rowsLay = $pdo->query($sqlLay)->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsLay as $rl) {
      $namaLay = trim((string) ($rl['nama'] ?? ''));
      if ($namaLay !== '') {
        $tarifAcuan[$namaLay] = max(0, (int) ($rl['harga'] ?? 0));
      }
    }
  }
} catch (PDOException) {
  $tarifAcuan = [];
}
if ($tarifAcuan === []) {
  $tarifAcuan = [
    'Ganti oli mesin' => 65000,
    'Servis ringan'   => 75000,
    'Tune up'         => 120000,
    'Servis CVT'      => 90000,
    'Kampas rem'      => 55000,
    'Cek kelistrikan' => 40000,
  ];
}