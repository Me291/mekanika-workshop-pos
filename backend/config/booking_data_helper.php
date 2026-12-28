<?php
// backend/config/booking_data_helper.php

function ambilLayananDariDb(PDO $pdo): array
{
    try {
        $colsLay = array_column($pdo->query('SHOW COLUMNS FROM `layanans`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        if ($colsLay === []) {
            return [];
        }

        $kNama  = in_array('nama_layanan', $colsLay, true) ? 'nama_layanan' : (in_array('nama', $colsLay, true) ? 'nama' : null);
        $kHarga = in_array('harga', $colsLay, true) ? 'harga' : (in_array('tarif', $colsLay, true) ? 'tarif' : null);
        if (!$kNama || !$kHarga) {
            return [];
        }

        $kDesc   = in_array('deskripsi', $colsLay, true) ? 'l.deskripsi' : "''";
        $kAktif  = in_array('aktif', $colsLay, true) ? 'WHERE l.aktif = 1' : '';
        $hasSpId = in_array('sparepart_id', $colsLay, true);
        $hasQty  = in_array('qty_sparepart', $colsLay, true);

        $colsSp   = [];
        try {
            $colsSp = array_column($pdo->query('SHOW COLUMNS FROM `spareparts`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
        } catch (PDOException) {
            $colsSp = [];
        }

        $kSpNama = in_array('nama', $colsSp, true) ? 'nama' : (in_array('nama_sparepart', $colsSp, true) ? 'nama_sparepart' : null);
        $kSpStok = in_array('stok', $colsSp, true) ? 'stok' : (in_array('jumlah_stok', $colsSp, true) ? 'jumlah_stok' : null);

        $joinSql = '';
        $selSp   = 'NULL AS sparepart_id, NULL AS nama_sparepart, NULL AS stok_sparepart';
        if ($hasSpId && $colsSp !== [] && $kSpNama) {
            $joinSql = 'LEFT JOIN `spareparts` s ON s.id = l.sparepart_id';
            $stokExpr = $kSpStok ? "s.`{$kSpStok}`" : 'NULL';
            $selSp = "l.sparepart_id, s.`{$kSpNama}` AS nama_sparepart, {$stokExpr} AS stok_sparepart";
        }

        $qtyExpr = $hasQty ? 'COALESCE(l.qty_sparepart, 1)' : '1';
        $sql = "
            SELECT
                l.id,
                l.`{$kNama}` AS nama,
                l.`{$kHarga}` AS harga,
                {$kDesc} AS deskripsi,
                {$qtyExpr} AS qty_sparepart,
                {$selSp}
            FROM `layanans` l
            {$joinSql}
            {$kAktif}
            ORDER BY l.id ASC
        ";

        $rows = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
        $out  = [];
        foreach ($rows as $r) {
            $nama = trim((string) ($r['nama'] ?? ''));
            if ($nama === '') {
                continue;
            }
            $out[] = [
                'id'               => (int) ($r['id'] ?? 0),
                'nama'             => $nama,
                'harga'            => max(0, (int) ($r['harga'] ?? 0)),
                'deskripsi'        => (string) ($r['deskripsi'] ?? ''),
                'sparepart_id'     => isset($r['sparepart_id']) && $r['sparepart_id'] !== null ? (int) $r['sparepart_id'] : null,
                'nama_sparepart'   => $r['nama_sparepart'] ?? null,
                'qty_sparepart'    => max(1, (int) ($r['qty_sparepart'] ?? 1)),
                'stok_sparepart'   => isset($r['stok_sparepart']) && $r['stok_sparepart'] !== null ? (int) $r['stok_sparepart'] : null,
            ];
        }
        return $out;
    } catch (PDOException) {
        return [];
    }
}

function ambilHariLiburDb(PDO $pdo): array
{
    try {
        $rows = $pdo->query('SELECT tanggal FROM `hari_libur`')->fetchAll(PDO::FETCH_COLUMN);
        return array_values(array_filter(array_map(static fn($t) => substr(trim((string) $t), 0, 10), $rows)));
    } catch (PDOException) {
        return [];
    }
}

function ambilSlotJamDb(PDO $pdo): array
{
    try {
        $rows = $pdo->query("SELECT TIME_FORMAT(jam_slot, '%H:%i') FROM `jadwal_slot` WHERE aktif = 1 ORDER BY jam_slot ASC")->fetchAll(PDO::FETCH_COLUMN);
        $slots = array_values(array_filter(array_map(static fn($j) => trim((string) $j), $rows)));
        if ($slots !== []) {
            return $slots;
        }
    } catch (PDOException) {
        // Fallback ke rentang jam operasional bila tabel jadwal_slot belum ada
    }
    return ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
}