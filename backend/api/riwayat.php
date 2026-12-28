<?php
// backend/api/riwayat.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';

if (empty($_SESSION['user_id'])) {
    if (($_GET['format'] ?? '') === 'json') {
        http_response_code(401);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['status' => 'error', 'pesan' => 'Silakan login terlebih dahulu.']);
        exit;
    }
    header('Location: ../../frontend/user/login.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];

// Ambil parameter filter dari URL (GET)
$q        = trim($_GET['q'] ?? '');
$motorId  = (int) ($_GET['motor'] ?? 0);
$dari     = trim($_GET['dari'] ?? '');
$sampai   = trim($_GET['sampai'] ?? '');

// Ambil daftar motor milik user untuk dropdown filter
$motors = [];
try {
    $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY id DESC');
    $stmtMotor->execute([$userId]);
    $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $ex) {
    $motors = [];
}

// Bangun query riwayat secara dinamis dan aman (prepared statement)
$where  = ['i.user_id = ?'];
$params = [$userId];

if ($motorId > 0) {
    $where[]  = 'i.motor_id = ?';
    $params[] = $motorId;
}

if ($q !== '') {
    $where[]  = '(i.kode_nota LIKE ? OR i.ringkasan_layanan LIKE ? OR m.plat_nomor LIKE ? OR m.merk LIKE ? OR m.tipe LIKE ?)';
    $like     = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like, $like);
}

if ($dari !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $dari)) {
    $where[]  = 'i.tanggal_bayar >= ?';
    $params[] = $dari;
}

if ($sampai !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $sampai)) {
    $where[]  = 'i.tanggal_bayar <= ?';
    $params[] = $sampai;
}

$sqlWhere = implode(' AND ', $where);

$riwayatList  = [];
$invoiceItems = [];
$totalBiaya   = 0;
$totalServis  = 0;
$tglTerakhir  = null;
$errorDb      = null;

try {
    $sql = "
        SELECT
            i.*,
            m.merk,
            m.tipe,
            m.plat_nomor,
            m.odometer,
            b.kode_booking,
            b.nama_mekanik,
            b.catatan_mekanik
        FROM invoices i
        JOIN motors m ON m.id = i.motor_id
        LEFT JOIN bookings b ON b.id = i.booking_id
        WHERE {$sqlWhere}
        ORDER BY i.tanggal_bayar DESC, i.id DESC
    ";
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $riwayatList = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $totalServis = count($riwayatList);
    if ($totalServis > 0) {
        $tglTerakhir = $riwayatList[0]['tanggal_bayar'];

        // Ambil rincian item (invoice_items) untuk semua nota yang tampil
        $ids = array_column($riwayatList, 'id');
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmtItems = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
        $stmtItems->execute($ids);
        foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
            $invoiceItems[(int) $item['invoice_id']][] = $item;
        }

        foreach ($riwayatList as $row) {
            $totalBiaya += (int) $row['total_biaya'];
        }
    }
} catch (PDOException $ex) {
    $errorDb = 'Gagal memuat data riwayat servis. Pastikan tabel invoices dan invoice_items sudah tersedia.';
}

// Jika dipanggil sebagai JSON API (?format=json)
if (($_GET['format'] ?? '') === 'json') {
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode([
        'status'        => $errorDb ? 'error' : 'ok',
        'pesan'         => $errorDb,
        'ringkasan'     => [
            'total_servis'  => $totalServis,
            'total_biaya'   => $totalBiaya,
            'tgl_terakhir'  => $tglTerakhir,
        ],
        'riwayat'       => $riwayatList,
        'invoice_items' => $invoiceItems,
    ]);
    exit;
}