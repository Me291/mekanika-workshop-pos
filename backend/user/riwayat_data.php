<?php
// backend/user/riwayat_data.php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
  session_start();
}

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

date_default_timezone_set('Asia/Jakarta');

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

$userId   = (int) $_SESSION['user_id'];
$namaUser = (string) ($_SESSION['nama'] ?? 'Pelanggan');

$q       = trim((string) ($_GET['q'] ?? ''));
$motorId = (int) ($_GET['motor'] ?? 0);
$dari    = trim((string) ($_GET['dari'] ?? ''));
$sampai  = trim((string) ($_GET['sampai'] ?? ''));

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int $angka): string
{
  return 'Rp' . number_format($angka, 0, ',', '.');
}

$motors       = [];
$riwayatList  = [];
$invoiceItems = [];
$totalBiaya   = 0;
$totalServis  = 0;
$tglTerakhir  = null;
$errorDb      = '';

try {
  $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY merk ASC, tipe ASC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);

  $where  = ['i.user_id = ?'];
  $params = [$userId];

  if ($motorId > 0) {
    $where[]  = 'i.motor_id = ?';
    $params[] = $motorId;
  }
  if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
    $where[]  = 'DATE(i.tanggal_bayar) >= ?';
    $params[] = $dari;
  }
  if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
    $where[]  = 'DATE(i.tanggal_bayar) <= ?';
    $params[] = $sampai;
  }
  if ($q !== '') {
    $like     = '%' . $q . '%';
    $where[]  = '(i.kode_nota LIKE ? OR i.ringkasan_layanan LIKE ? OR m.plat_nomor LIKE ? OR m.merk LIKE ? OR m.tipe LIKE ? OR b.kode_booking LIKE ?)';
    array_push($params, $like, $like, $like, $like, $like, $like);
  }

  $sql = "
    SELECT
      i.id,
      i.kode_nota,
      i.booking_id,
      i.motor_id,
      i.ringkasan_layanan,
      i.total_biaya,
      i.tanggal_bayar,
      i.status_bayar,
      b.kode_booking,
      b.nama_mekanik,
      b.catatan_mekanik,
      COALESCE(m.merk, '') AS merk,
      COALESCE(m.tipe, '') AS tipe,
      COALESCE(m.plat_nomor, '-') AS plat_nomor
    FROM invoices i
    LEFT JOIN bookings b ON b.id = i.booking_id
    LEFT JOIN motors m ON m.id = i.motor_id
    WHERE " . implode(' AND ', $where) . "
    ORDER BY i.tanggal_bayar DESC, i.id DESC
  ";
  $stmt = $pdo->prepare($sql);
  $stmt->execute($params);
  $riwayatList = $stmt->fetchAll(PDO::FETCH_ASSOC);

  $totalServis = count($riwayatList);
  foreach ($riwayatList as $r) {
    $totalBiaya += (int) ($r['total_biaya'] ?? 0);
    if ($tglTerakhir === null && !empty($r['tanggal_bayar'])) {
      $tglTerakhir = (string) $r['tanggal_bayar'];
    }
  }

  $invIds = array_values(array_unique(array_filter(array_map('intval', array_column($riwayatList, 'id')))));
  if ($invIds !== []) {
    $ph       = implode(',', array_fill(0, count($invIds), '?'));
    $stmtItem = $pdo->prepare("SELECT invoice_id, nama_item, harga FROM invoice_items WHERE invoice_id IN ($ph) ORDER BY id ASC");
    $stmtItem->execute($invIds);
    foreach ($stmtItem->fetchAll(PDO::FETCH_ASSOC) as $it) {
      $invoiceItems[(int) $it['invoice_id']][] = $it;
    }
  }
} catch (PDOException) {
  $errorDb = 'Gagal memuat riwayat servis dari database.';
}

$adaFilter = ($q !== '' || $motorId > 0 || $dari !== '' || $sampai !== '');
$logoutUrl = is_file(__DIR__ . '/auth.php')
  ? '../../backend/user/auth.php?aksi=logout'
  : '../../backend/config/auth.php?aksi=logout';