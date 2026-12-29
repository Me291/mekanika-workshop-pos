<?php
// backend/config/notifikasi.php
session_start();
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../shared/database.php';

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['status' => 'error', 'pesan' => 'Sesi berakhir. Silakan login ulang.']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['status' => 'error', 'pesan' => 'Metode tidak diizinkan.']);
    exit;
}

// Validasi CSRF
$csrf = $_POST['csrf'] ?? '';
if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
    http_response_code(403);
    echo json_encode(['status' => 'error', 'pesan' => 'Token keamanan tidak valid. Refresh halaman.']);
    exit;
}

$userId  = (int) $_SESSION['user_id'];
$notifId = (int) ($_POST['notif_id'] ?? 0);
$jawab   = $_POST['jawab'] ?? '';

if ($notifId <= 0 || !in_array($jawab, ['disetujui', 'ditolak'], true)) {
    http_response_code(400);
    echo json_encode(['status' => 'error', 'pesan' => 'Data konfirmasi tidak valid.']);
    exit;
}

try {
    $pdo->beginTransaction();

    // Ambil data notifikasi milik user yang sedang login
    $stmt = $pdo->prepare("
        SELECT id, booking_id, biaya_tambahan, status_konfirmasi
        FROM notifications
        WHERE id = ? AND user_id = ? AND tipe = 'konfirmasi_biaya'
        LIMIT 1
    ");
    $stmt->execute([$notifId, $userId]);
    $notif = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$notif) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['status' => 'error', 'pesan' => 'Notifikasi tidak ditemukan.']);
        exit;
    }

    if ($notif['status_konfirmasi'] !== null && $notif['status_konfirmasi'] !== 'pending') {
        $pdo->rollBack();
        echo json_encode([
            'status' => 'ok',
            'pesan'  => 'Biaya sudah pernah ' . $notif['status_konfirmasi'] . '.'
        ]);
        exit;
    }

    // Update status konfirmasi & tandai sudah dibaca
    $upd = $pdo->prepare("
        UPDATE notifications
        SET status_konfirmasi = ?, sudah_dibaca = 1
        WHERE id = ? AND user_id = ?
    ");
    $upd->execute([$jawab, $notifId, $userId]);

    // Jika disetujui dan terhubung ke booking, tambahkan ke bookings.biaya_tambahan
    if ($jawab === 'disetujui' && !empty($notif['booking_id']) && !empty($notif['biaya_tambahan'])) {
        $updBooking = $pdo->prepare("
            UPDATE bookings
            SET biaya_tambahan = biaya_tambahan + ?
            WHERE id = ? AND user_id = ?
        ");
        $updBooking->execute([(int) $notif['biaya_tambahan'], (int) $notif['booking_id'], $userId]);
    }

    $pdo->commit();

    echo json_encode([
        'status' => 'ok',
        'pesan'  => 'Biaya telah ' . $jawab . '.'
    ]);
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['status' => 'error', 'pesan' => 'Gagal menyimpan ke database: ' . $ex->getMessage()]);
}