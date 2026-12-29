<?php
// backend/user/nota_data.php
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

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

date_default_timezone_set('Asia/Jakarta');

$userId   = (int) $_SESSION['user_id'];
$namaUser = (string) ($_SESSION['nama'] ?? 'Pelanggan');

$q       = trim((string) ($_GET['q'] ?? ''));
$status  = trim((string) ($_GET['status'] ?? ''));
$motorId = (int) ($_GET['motor'] ?? 0);

$motors       = [];
$notaList     = [];
$invoiceItems = [];
$totalNota    = 0;
$totalLunas   = 0;
$totalBiaya   = 0;
$errorDb      = '';

try {
  $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);

  $where  = ['i.user_id = ?'];
  $params = [$userId];

  if ($motorId > 0) {
    $where[]  = 'i.motor_id = ?';
    $params[] = $motorId;
  }

  if ($status === 'Lunas' || $status === 'Belum Lunas') {
    $where[]  = 'i.status_bayar = ?';
    $params[] = $status;
  }

  if ($q !== '') {
    $where[] = '(i.kode_nota LIKE ? OR i.ringkasan_layanan LIKE ? OR m.plat_nomor LIKE ?)';
    $like    = '%' . $q . '%';
    array_push($params, $like, $like, $like);
  }

  $sqlWhere = implode(' AND ', $where);

  $stmt = $pdo->prepare("
    SELECT
      i.*,
      m.merk,
      m.tipe,
      m.plat_nomor,
      b.kode_booking,
      b.nama_mekanik,
      b.catatan_mekanik
    FROM invoices i
    LEFT JOIN motors m ON m.id = i.motor_id
    LEFT JOIN bookings b ON b.id = i.booking_id
    WHERE {$sqlWhere}
    ORDER BY i.tanggal_bayar DESC, i.id DESC
  ");
  $stmt->execute($params);
  $notaList = $stmt->fetchAll(PDO::FETCH_ASSOC);

  $totalNota = count($notaList);
  if ($totalNota > 0) {
    $ids = array_values(array_unique(array_filter(array_map('intval', array_column($notaList, 'id')))));
    if ($ids !== []) {
      $placeholders = implode(',', array_fill(0, count($ids), '?'));
      $stmtItems    = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
      $stmtItems->execute($ids);
      foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
        $invoiceItems[(int) $item['invoice_id']][] = $item;
      }
    }

    foreach ($notaList as $row) {
      $totalBiaya += (int) ($row['total_biaya'] ?? 0);
      if (($row['status_bayar'] ?? '') === 'Lunas') {
        $totalLunas++;
      }
    }
  }
} catch (PDOException) {
  $notaList = [];
  $errorDb  = 'Gagal memuat data nota dari database.';
}

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int $angka): string
{
  return 'Rp' . number_format($angka, 0, ',', '.');
}

$adaFilter = ($q !== '' || $status !== '' || $motorId > 0);
$logoutUrl = is_file(__DIR__ . '/auth.php')
  ? '../../backend/user/auth.php?aksi=logout'
  : '../../backend/config/auth.php?aksi=logout';