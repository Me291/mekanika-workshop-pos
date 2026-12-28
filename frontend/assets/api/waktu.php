<?php
// API tanggal booking. Dipakai booking.php dan assets/js/booking.js.
date_default_timezone_set('Asia/Jakarta');

function jadwal_booking(): array {
    $libur = ['2026-12-25', '2027-01-01']; // sesuaikan dengan hari libur bengkel
    $hari = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    // Semua tanggal selama 14 hari ke depan. Hari tutup tetap tampil, tetapi tidak bisa dipilih.
    $d = new DateTime('today');
    $tanggal = [];
    for ($i = 0; $i < 14; $i++, $d->modify('+1 day')) {
        $nilai = $d->format('Y-m-d');
        $ket = '';
        if (in_array($nilai, $libur, true)) $ket = 'Libur';
        elseif ($d->format('w') === '0') $ket = 'Tutup';
        elseif ($nilai === date('Y-m-d') && date('H:i') >= '16:00') $ket = 'Lewat';
        $tanggal[] = ['nilai' => $nilai, 'hari' => $hari[$d->format('w')], 'tgl' => $d->format('j'), 'bulan' => $bulan[(int) $d->format('n')], 'ket' => $ket];
    }
    return ['sekarang' => date('c'), 'tanggal' => $tanggal];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    header('Content-Type: application/json');
    header('Cache-Control: no-store');
    echo json_encode(jadwal_booking());
}