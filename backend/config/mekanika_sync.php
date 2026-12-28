<?php
// backend/config/mekanika_sync.php
declare(strict_types=1);

function ms_cols(PDO $pdo, string $table): array
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);
        if (!$stmt->fetchColumn()) {
            return [];
        }
        return array_column(
            $pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC),
            'Field'
        );
    } catch (PDOException) {
        return [];
    }
}

function ms_pick(array $cols, array $candidates): ?string
{
    foreach ($candidates as $c) {
        if (in_array($c, $cols, true)) {
            return $c;
        }
    }
    return null;
}

function ms_norm_status(string $status): string
{
    $s = strtolower(trim($status));
    if (str_contains($s, 'batal') || str_contains($s, 'void') || str_contains($s, 'cancel')) {
        return 'batal';
    }
    if (($s === 'lunas' || $s === 'paid' || str_contains($s, 'sudah bayar')) && !str_contains($s, 'belum')) {
        return 'lunas';
    }
    if ($s === 'dp' || str_contains($s, 'sebagian') || str_contains($s, 'partial')) {
        return 'dp';
    }
    return 'belum_lunas';
}

function ms_invoice_map(PDO $pdo): array
{
    $cols = ms_cols($pdo, 'invoices');
    return [
        'cols'     => $cols,
        'kode'     => ms_pick($cols, ['kode_nota', 'kode_invoice', 'nomor_invoice', 'no_invoice']),
        'booking'  => ms_pick($cols, ['booking_id', 'id_booking']),
        'user'     => ms_pick($cols, ['user_id', 'pelanggan_id']),
        'motor'    => ms_pick($cols, ['motor_id']),
        'ringkas'  => ms_pick($cols, ['ringkasan_layanan', 'catatan', 'keterangan']),
        'subtotal' => ms_pick($cols, ['subtotal', 'total_kotor']),
        'diskon'   => ms_pick($cols, ['diskon', 'potongan']),
        'total'    => ms_pick($cols, ['total_biaya', 'total', 'grand_total', 'total_bayar']),
        'bayar'    => ms_pick($cols, ['uang_bayar', 'dibayar', 'bayar']),
        'kembali'  => ms_pick($cols, ['kembalian', 'uang_kembali']),
        'metode'   => ms_pick($cols, ['metode_bayar', 'metode_pembayaran']),
        'status'   => ms_pick($cols, ['status_bayar', 'status']),
        'tgl_bayar'=> ms_pick($cols, ['tanggal_bayar', 'tgl_bayar']),
    ];
}

function ms_items_map(PDO $pdo): array
{
    $cols = ms_cols($pdo, 'invoice_items');
    return [
        'cols'       => $cols,
        'invoice_id' => ms_pick($cols, ['invoice_id', 'id_invoice', 'nota_id']),
        'tipe'       => ms_pick($cols, ['tipe', 'jenis', 'item_type']),
        'sp_id'      => ms_pick($cols, ['sparepart_id', 'part_id']),
        'nama'       => ms_pick($cols, ['nama_item', 'nama', 'deskripsi']),
        'qty'        => ms_pick($cols, ['qty', 'jumlah']),
        'harga'      => ms_pick($cols, ['harga', 'harga_satuan']),
        'subtotal'   => ms_pick($cols, ['subtotal', 'total']),
    ];
}