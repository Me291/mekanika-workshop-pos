<?php
// backend/config/cek_voucher.php
session_start();
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/database.php';
require_once __DIR__ . '/voucher_helper.php';
date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'pesan' => 'Silakan login terlebih dahulu.']);
    exit;
}

$kode     = (string) ($_GET['kode'] ?? $_POST['kode'] ?? '');
$subtotal = max(0, (int) ($_GET['subtotal'] ?? $_POST['subtotal'] ?? 0));

$vouchers = ambilDaftarVoucherAktif($pdo);
$hasil    = evaluasiVoucher($vouchers, $kode, $subtotal);

echo json_encode([
    'ok'     => $hasil['valid'],
    'kode'   => $hasil['kode'],
    'diskon' => $hasil['diskon'],
    'pesan'  => $hasil['pesan'],
], JSON_UNESCAPED_UNICODE);