<?php
declare(strict_types=1);

date_default_timezone_set('Asia/Jakarta');
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');

require_once __DIR__ . '/../shared/database.php';

$hari   = (int) date('N');
$jam    = (int) date('G');
$isBuka = ($hari >= 1 && $hari <= 6) && ($jam >= 8 && $jam < 17);

$menunggu   = 0;
$dikerjakan = 0;

try {
    $stmt = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN status IN ('Dikerjakan','Menunggu Sparepart') THEN 1 ELSE 0 END) AS dikerjakan
        FROM bookings
        WHERE DATE(tanggal) = CURDATE()
           OR status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')
    ");
    $row        = $stmt->fetch(PDO::FETCH_ASSOC);
    $menunggu   = (int) ($row['menunggu'] ?? 0);
    $dikerjakan = (int) ($row['dikerjakan'] ?? 0);
} catch (PDOException $ex) {
    $menunggu   = 0;
    $dikerjakan = 0;
}

echo json_encode([
    'ok' => true,
    'jam_operasional' => [
        'is_buka' => $isBuka,
        'label'   => $isBuka ? 'Sedang buka' : 'Sedang tutup',
    ],
    'antrean' => [
        'menunggu'   => $menunggu,
        'dikerjakan' => $dikerjakan,
        'estimasi'   => $menunggu > 0 ? $menunggu * 20 : 0,
    ],
], JSON_UNESCAPED_UNICODE);