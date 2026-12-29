<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../shared/database.php';

$rawQ = $_GET['q'] ?? '';
$q    = is_string($rawQ) ? trim($rawQ) : '';

if ($q === '' || mb_strlen($q) < 3) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'message' => 'Masukkan minimal 3 karakter.']);
    exit;
}

$normQ = preg_replace('/\s+/', '', mb_strtolower($q));

try {
    $stmt = $pdo->prepare("
        SELECT b.kode_booking, b.layanan, b.tanggal, b.jam, b.status,
               b.nama_mekanik, b.catatan_mekanik,
               m.merk, m.tipe, m.plat_nomor
        FROM bookings b
        JOIN motors m ON m.id = b.motor_id
        WHERE LOWER(b.kode_booking) = LOWER(:exact)
           OR REPLACE(LOWER(m.plat_nomor), ' ', '') = :norm
           OR (CHAR_LENGTH(:norm_like) >= 5 AND REPLACE(LOWER(m.plat_nomor), ' ', '') LIKE :like_norm)
        ORDER BY
            CASE
                WHEN LOWER(b.kode_booking) = LOWER(:exact_ord) THEN 0
                WHEN REPLACE(LOWER(m.plat_nomor), ' ', '') = :norm_ord THEN 1
                ELSE 2
            END,
            b.tanggal DESC,
            b.id DESC
        LIMIT 1
    ");
    $stmt->execute([
        'exact'     => $q,
        'norm'      => $normQ,
        'norm_like' => $normQ,
        'like_norm' => '%' . $normQ . '%',
        'exact_ord' => $q,
        'norm_ord'  => $normQ,
    ]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        http_response_code(404);
        echo json_encode(['ok' => false, 'message' => 'Data servis untuk "' . $q . '" tidak ditemukan.']);
        exit;
    }

    echo json_encode(['ok' => true, 'data' => $row], JSON_UNESCAPED_UNICODE);
} catch (PDOException $ex) {
    http_response_code(500);
    echo json_encode(['ok' => false, 'message' => 'Gagal memeriksa status servis saat ini.']);
}