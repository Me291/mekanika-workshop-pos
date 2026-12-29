<?php
// backend/config/voucher.php
session_start();
require_once __DIR__ . '/../shared/database.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../frontend/admin/voucher.php');
    exit;
}

// Validasi CSRF sederhana
if (empty($_POST['token']) || !hash_equals($_SESSION['csrf'] ?? '', $_POST['token'])) {
    $_SESSION['flash_voucher'] = ['tipe' => 'error', 'pesan' => 'Sesi tidak valid, silakan muat ulang halaman.'];
    header('Location: ../../frontend/admin/voucher.php');
    exit;
}

$aksi = $_POST['aksi'] ?? '';

try {
    if ($aksi === 'tambah') {
        $kode    = strtoupper(preg_replace('/\s+/', '', trim($_POST['kode'] ?? '')));
        $judul   = trim($_POST['judul'] ?? '');
        $syarat  = trim($_POST['syarat'] ?? '');
        $berlaku = trim($_POST['berlaku_sampai'] ?? '') ?: null;

        if ($kode === '' || $judul === '' || $syarat === '') {
            $_SESSION['flash_voucher'] = ['tipe' => 'error', 'pesan' => 'Kode, judul, dan syarat voucher wajib diisi.'];
        } else {
            $stmt = $pdo->prepare('
                INSERT INTO vouchers (kode, judul, syarat, aktif, berlaku_sampai)
                VALUES (?, ?, ?, 1, ?)
            ');
            $stmt->execute([$kode, $judul, $syarat, $berlaku]);
            $_SESSION['flash_voucher'] = ['tipe' => 'ok', 'pesan' => "Voucher $kode berhasil ditambahkan."];
        }
    } elseif ($aksi === 'toggle') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('UPDATE vouchers SET aktif = IF(aktif = 1, 0, 1) WHERE id = ?')->execute([$id]);
            $_SESSION['flash_voucher'] = ['tipe' => 'ok', 'pesan' => 'Status voucher diperbarui.'];
        }
    } elseif ($aksi === 'hapus') {
        $id = (int) ($_POST['id'] ?? 0);
        if ($id > 0) {
            $pdo->prepare('DELETE FROM vouchers WHERE id = ?')->execute([$id]);
            $_SESSION['flash_voucher'] = ['tipe' => 'ok', 'pesan' => 'Voucher berhasil dihapus.'];
        }
    }
} catch (PDOException $e) {
    if ($e->getCode() === '23000') {
        $_SESSION['flash_voucher'] = ['tipe' => 'error', 'pesan' => 'Kode voucher sudah digunakan.'];
    } else {
        $_SESSION['flash_voucher'] = ['tipe' => 'error', 'pesan' => 'Terjadi kesalahan database.'];
    }
}

header('Location: ../../frontend/admin/voucher.php');
exit;