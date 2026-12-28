<?php
// api/antrean.php
header('Content-Type: application/json; charset=utf-8');
require_once __DIR__ . '/../backend/config/database.php';

date_default_timezone_set('Asia/Jakarta');

// Hitung jam operasional (Senin–Sabtu, 08:00–17:00 WIB)
$hari = (int) date('N'); // 1=Senin .. 7=Minggu
$jam  = (int) date('G');
$buka = ($hari >= 1 && $hari <= 6) && ($jam >= 8 && $jam < 17);

$label = $buka ? 'Sedang buka (08.00–17.00 WIB)' : ($hari === 7 ? 'Tutup (Minggu)' : 'Sedang tutup');

$antrean = null;
try {
    $stmt = $pdo->query("
        SELECT
            SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu,
            SUM(CASE WHEN status IN ('Dikerjakan','Menunggu Sparepart') THEN 1 ELSE 0 END) AS dikerjakan
        FROM bookings
        WHERE DATE(tanggal) = CURDATE()
           OR status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')
    ");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    $menunggu   = (int) ($row['menunggu'] ?? 0);
    $dikerjakan = (int) ($row['dikerjakan'] ?? 0);
    // Estimasi kasar: ~20 menit per motor yang menunggu
    $estimasi   = $menunggu > 0 ? ($menunggu * 20) : 0;

    $antrean = [
        'menunggu'   => $menunggu,
        'dikerjakan' => $dikerjakan,
        'estimasi'   => $estimasi,
    ];
} catch (PDOException $ex) {
    $antrean = null;
}

echo json_encode([
    'bengkel' => ['buka' => $buka, 'label' => $label],
    'antrean' => $antrean,
]);