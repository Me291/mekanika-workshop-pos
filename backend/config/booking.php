<?php
// backend/config/booking.php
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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'pesan' => 'Metode tidak diizinkan.']);
    exit;
}

$csrf = (string) ($_POST['csrf'] ?? '');
if (empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $csrf)) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'pesan' => 'Sesi tidak valid, silakan muat ulang halaman.']);
    exit;
}

function booking_cols(PDO $pdo, string $table): array
{
    try {
        return array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    } catch (PDOException) {
        return [];
    }
}

function booking_table_exists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException) {
        return false;
    }
}

$userId       = (int) $_SESSION['user_id'];
$motorId      = (int) ($_POST['motor'] ?? 0);
$layananRaw   = $_POST['layanan'] ?? [];
$sparepartRaw = $_POST['sparepart'] ?? [];
$tanggal      = trim((string) ($_POST['tanggal'] ?? ''));
$jam          = trim((string) ($_POST['jam'] ?? ''));
$keluhan      = trim((string) ($_POST['keluhan'] ?? ''));
$metodeBayar  = (string) ($_POST['metode_bayar'] ?? 'bayar_di_bengkel');
$kodeVoucher  = strtoupper(trim((string) ($_POST['kode_voucher'] ?? '')));

if (!is_array($layananRaw)) {
    $layananRaw = [$layananRaw];
}
if (!is_array($sparepartRaw)) {
    $sparepartRaw = [];
}

$allowedMetode = ['bayar_di_bengkel', 'transfer_bank', 'qris'];
if (!in_array($metodeBayar, $allowedMetode, true)) {
    $metodeBayar = 'bayar_di_bengkel';
}

// 1. Ambil katalog harga resmi dari tabel `layanans`
$daftarHarga = [];
try {
    $cols     = booking_cols($pdo, 'layanans');
    $kolNama  = in_array('nama_layanan', $cols, true) ? 'nama_layanan' : (in_array('nama', $cols, true) ? 'nama' : null);
    $kolHarga = in_array('harga', $cols, true) ? 'harga' : (in_array('tarif', $cols, true) ? 'tarif' : null);
    $hasAktif = in_array('aktif', $cols, true);

    if ($kolNama && $kolHarga) {
        $sql = "SELECT `$kolNama` AS nama, `$kolHarga` AS harga FROM `layanans`";
        if ($hasAktif) {
            $sql .= ' WHERE aktif = 1';
        }
        foreach ($pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $nama = trim((string) $row['nama']);
            if ($nama !== '') {
                $daftarHarga[$nama] = max(0, (int) $row['harga']);
            }
        }
    }
} catch (PDOException) {
    $daftarHarga = [];
}

if ($daftarHarga === []) {
    $daftarHarga = [
        'Servis berkala'  => 75000,
        'Ganti oli mesin' => 65000,
        'Servis rem'      => 55000,
        'Kelistrikan'     => 40000,
        'Servis CVT'      => 90000,
        'Tune up'         => 120000,
    ];
}

// 2. Validasi layanan terpilih terhadap harga DB
$layananValid    = [];
$subtotalLayanan = 0;
foreach (array_unique(array_map('trim', array_map('strval', $layananRaw))) as $item) {
    if ($item !== '' && array_key_exists($item, $daftarHarga)) {
        $layananValid[]   = $item;
        $subtotalLayanan += $daftarHarga[$item];
    }
}

// 2b. Validasi sparepart terpilih terhadap DB `spareparts`
$sparepartValid    = [];
$subtotalSparepart = 0;
$colsSp            = booking_cols($pdo, 'spareparts');
$kSpNama           = in_array('nama_part', $colsSp, true) ? 'nama_part'
    : (in_array('nama', $colsSp, true) ? 'nama'
        : (in_array('nama_sparepart', $colsSp, true) ? 'nama_sparepart' : null));
$kSpStok           = in_array('stok', $colsSp, true) ? 'stok'
    : (in_array('jumlah_stok', $colsSp, true) ? 'jumlah_stok' : null);
$kSpHarga          = in_array('harga_jual', $colsSp, true) ? 'harga_jual'
    : (in_array('harga', $colsSp, true) ? 'harga'
        : (in_array('harga_satuan', $colsSp, true) ? 'harga_satuan'
            : (in_array('tarif', $colsSp, true) ? 'tarif' : null)));
$hasSpStatus       = in_array('status', $colsSp, true);

$qtyBySpId = [];
foreach ($sparepartRaw as $spIdRaw => $qtyRaw) {
    $spId = (int) $spIdRaw;
    $qty  = (int) $qtyRaw;
    if ($spId > 0 && $qty > 0) {
        $qtyBySpId[$spId] = $qty;
    }
}

if ($qtyBySpId !== [] && $kSpNama && $kSpStok) {
    $ids         = array_values(array_map('intval', array_keys($qtyBySpId)));
    $ph          = implode(',', array_fill(0, count($ids), '?'));
    $selHargaSp  = $kSpHarga ? ", `$kSpHarga` AS harga" : ', 0 AS harga';
    $whereStatus = $hasSpStatus ? " AND `status` = 'Aktif'" : '';
    $stmtSp      = $pdo->prepare(
        "SELECT id, `$kSpNama` AS nama, `$kSpStok` AS stok{$selHargaSp}
         FROM `spareparts`
         WHERE id IN ($ph){$whereStatus}"
    );
    $stmtSp->execute($ids);

    foreach ($stmtSp->fetchAll(PDO::FETCH_ASSOC) as $rowSp) {
        $spId     = (int) $rowSp['id'];
        $stokDb   = max(0, (int) $rowSp['stok']);
        $qtyMinta = $qtyBySpId[$spId] ?? 0;
        $namaSp   = trim((string) ($rowSp['nama'] ?? ''));
        $hargaSp  = max(0, (int) ($rowSp['harga'] ?? 0));

        if ($namaSp === '' || $qtyMinta <= 0) {
            continue;
        }
        if ($qtyMinta > $stokDb) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'pesan' => "Stok sparepart {$namaSp} tersisa {$stokDb}."]);
            exit;
        }

        $subtotalItem       = $qtyMinta * $hargaSp;
        $subtotalSparepart += $subtotalItem;
        $sparepartValid[]   = [
            'id'       => $spId,
            'nama'     => $namaSp,
            'qty'      => $qtyMinta,
            'harga'    => $hargaSp,
            'subtotal' => $subtotalItem,
        ];
    }
}

$subtotal = $subtotalLayanan + $subtotalSparepart;

if ($motorId <= 0 || ($layananValid === [] && $sparepartValid === []) || $tanggal === '' || $jam === '') {
    http_response_code(422);
    echo json_encode(['ok' => false, 'pesan' => 'Lengkapi pilihan motor, layanan/sparepart, hari, dan jam.']);
    exit;
}

$tz        = new DateTimeZone('Asia/Jakarta');
$dtTanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal, $tz);
$slotValid = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
$libur     = ['2026-12-25', '2027-01-01'];

if (!$dtTanggal || $dtTanggal->format('Y-m-d') !== $tanggal || !in_array($jam, $slotValid, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'pesan' => 'Format tanggal atau jam tidak valid.']);
    exit;
}

if ((int) $dtTanggal->format('w') === 0 || in_array($tanggal, $libur, true)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'pesan' => 'Bengkel tutup pada tanggal yang dipilih.']);
    exit;
}

$dtJadwal = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$tanggal} {$jam}", $tz);
if (!$dtJadwal || $dtJadwal < new DateTimeImmutable('now', $tz)) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'pesan' => 'Jadwal jam yang dipilih sudah lewat.']);
    exit;
}

// 3. Pastikan motor milik user yang sedang login
$cekMotor = $pdo->prepare('SELECT id FROM motors WHERE id = ? AND user_id = ? LIMIT 1');
$cekMotor->execute([$motorId, $userId]);
if (!$cekMotor->fetch()) {
    http_response_code(404);
    echo json_encode(['ok' => false, 'pesan' => 'Data motor tidak ditemukan.']);
    exit;
}

// 4. Validasi voucher aktif dari DB (dihitung dari subtotal layanan + sparepart)
$vouchers = ambilDaftarVoucherAktif($pdo);
$cekV     = evaluasiVoucher($vouchers, $kodeVoucher, $subtotal);

if ($kodeVoucher !== '' && !$cekV['valid']) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'pesan' => $cekV['pesan']]);
    exit;
}

$diskon         = $cekV['diskon'];
$voucherDipakai = $cekV['kode'];
$totalHarga     = max(0, $subtotal - $diskon);

// 5. Upload bukti pembayaran opsional (validasi error, ukuran, dan MIME)
$buktiPath = null;
if (!empty($_FILES['bukti_bayar']['name'])) {
    $err = (int) ($_FILES['bukti_bayar']['error'] ?? UPLOAD_ERR_NO_FILE);
    if ($err !== UPLOAD_ERR_NO_FILE) {
        if ($err !== UPLOAD_ERR_OK || (int) $_FILES['bukti_bayar']['size'] > 2 * 1024 * 1024) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'pesan' => 'Bukti pembayaran harus berupa gambar maksimal 2MB.']);
            exit;
        }
        $finfo  = new finfo(FILEINFO_MIME_TYPE);
        $mime   = $finfo->file($_FILES['bukti_bayar']['tmp_name']);
        $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($extMap[$mime])) {
            http_response_code(422);
            echo json_encode(['ok' => false, 'pesan' => 'Format bukti pembayaran harus JPG, PNG, atau WEBP.']);
            exit;
        }
        $dirUpload = __DIR__ . '/../../uploads/bukti_bayar';
        if (!is_dir($dirUpload) && !mkdir($dirUpload, 0775, true) && !is_dir($dirUpload)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'pesan' => 'Gagal menyiapkan folder upload bukti bayar.']);
            exit;
        }
        $namaFile = 'pay_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
        if (!move_uploaded_file($_FILES['bukti_bayar']['tmp_name'], $dirUpload . '/' . $namaFile)) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'pesan' => 'Gagal menyimpan file bukti pembayaran.']);
            exit;
        }
        $buktiPath = 'uploads/bukti_bayar/' . $namaFile;
    }
}

// 6. Simpan booking, kurangi stok sparepart, update kuota voucher, dan buat invoice dalam transaksi
try {
    $pdo->beginTransaction();

    if ($sparepartValid !== [] && $kSpStok) {
        $stmtStok = $pdo->prepare(
            "UPDATE `spareparts`
             SET `{$kSpStok}` = `{$kSpStok}` - ?
             WHERE id = ? AND `{$kSpStok}` >= ?"
        );
        foreach ($sparepartValid as $sp) {
            $stmtStok->execute([$sp['qty'], $sp['id'], $sp['qty']]);
            if ($stmtStok->rowCount() === 0) {
                $pdo->rollBack();
                http_response_code(409);
                echo json_encode(['ok' => false, 'pesan' => "Stok sparepart {$sp['nama']} tidak mencukupi."]);
                exit;
            }
        }
    }

    $colsVoucher = booking_cols($pdo, 'vouchers');
    if ($voucherDipakai !== null && in_array('terpakai', $colsVoucher, true)) {
        if (in_array('kuota', $colsVoucher, true)) {
            $stmtUpdV = $pdo->prepare(
                'UPDATE vouchers
                 SET terpakai = terpakai + 1
                 WHERE kode = ?
                   AND aktif = 1
                   AND (kuota IS NULL OR kuota = 0 OR terpakai < kuota)'
            );
        } else {
            $stmtUpdV = $pdo->prepare(
                'UPDATE vouchers
                 SET terpakai = terpakai + 1
                 WHERE kode = ?
                   AND aktif = 1'
            );
        }
        $stmtUpdV->execute([$voucherDipakai]);
        if ($stmtUpdV->rowCount() === 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['ok' => false, 'pesan' => "Kuota voucher {$voucherDipakai} sudah habis."]);
            exit;
        }
    }

    $kodeBooking   = 'MK-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
    $labelSpare    = array_map(static fn($sp) => "{$sp['nama']} x{$sp['qty']}", $sparepartValid);
    $ringkasan     = implode(', ', array_merge($layananValid, $labelSpare));
    $keluhanBersih = $keluhan !== '' ? mb_substr($keluhan, 0, 500) : null;

    $colsBooking = booking_cols($pdo, 'bookings');
    $mapBooking  = [
        'kode_booking'   => $kodeBooking,
        'user_id'        => $userId,
        'motor_id'       => $motorId,
        'layanan'        => $ringkasan,
        'estimasi_harga' => $totalHarga,
        'tanggal'        => $tanggal,
        'jam'            => $jam,
        'keluhan'        => $keluhanBersih,
        'status'         => 'Menunggu',
    ];
    if ($sparepartValid !== []) {
        $jsonSp = json_encode($sparepartValid, JSON_UNESCAPED_UNICODE);
        foreach (['sparepart', 'spareparts', 'catatan_sparepart', 'item_sparepart', 'daftar_sparepart'] as $colSp) {
            if (in_array($colSp, $colsBooking, true)) {
                $mapBooking[$colSp] = $jsonSp;
                break;
            }
        }
    }

    $fieldsB = [];
    $valsB   = [];
    foreach ($mapBooking as $col => $val) {
        if (in_array($col, $colsBooking, true)) {
            $fieldsB[] = $col;
            $valsB[]   = $val;
        }
    }
    $placeholdersB = implode(', ', array_fill(0, count($fieldsB), '?'));
    $stmt = $pdo->prepare(
        'INSERT INTO bookings (' . implode(', ', $fieldsB) . ") VALUES ({$placeholdersB})"
    );
    $stmt->execute($valsB);

    $bookingId     = (int) $pdo->lastInsertId();
    $kodeNota      = 'INV-' . date('ymd') . '-' . $bookingId;
    $statusBayarUi = ($metodeBayar === 'bayar_di_bengkel')
        ? 'Menunggu Pembayaran'
        : ($buktiPath ? 'Menunggu Verifikasi' : 'Menunggu Pembayaran');

    $ringkasanNota = $ringkasan
        . ($voucherDipakai ? " (Voucher {$voucherDipakai}, hemat Rp" . number_format($diskon, 0, ',', '.') . ')' : '')
        . ' [' . str_replace('_', ' ', $metodeBayar) . ']';

    $colsInv = booking_cols($pdo, 'invoices');
    $mapInv  = [
        'kode_nota'         => $kodeNota,
        'booking_id'        => $bookingId,
        'user_id'           => $userId,
        'motor_id'          => $motorId,
        'ringkasan_layanan' => mb_substr($ringkasanNota, 0, 255),
        'total_biaya'       => $totalHarga,
        'tanggal_bayar'     => $tanggal,
        'status_bayar'      => 'Belum Lunas',
        'metode_pembayaran' => $metodeBayar,
        'status_pembayaran' => $statusBayarUi,
        'kode_voucher'      => $voucherDipakai,
        'diskon_nominal'    => $diskon,
        'bukti_pembayaran'  => $buktiPath,
    ];

    $fieldsI = [];
    $valsI   = [];
    foreach ($mapInv as $col => $val) {
        if (in_array($col, $colsInv, true)) {
            $fieldsI[] = $col;
            $valsI[]   = $val;
        }
    }

    $invoiceId = 0;
    if ($fieldsI !== []) {
        $placeholdersI = implode(', ', array_fill(0, count($fieldsI), '?'));
        $stmtInv = $pdo->prepare(
            'INSERT INTO invoices (' . implode(', ', $fieldsI) . ") VALUES ({$placeholdersI})"
        );
        $stmtInv->execute($valsI);
        $invoiceId = (int) $pdo->lastInsertId();
    }

    if ($sparepartValid !== []) {
        if ($invoiceId > 0 && booking_table_exists($pdo, 'invoice_items')) {
            $colsII = booking_cols($pdo, 'invoice_items');
            $kolNamaII = in_array('nama_item', $colsII, true) ? 'nama_item'
                : (in_array('nama_part', $colsII, true) ? 'nama_part' : null);
            $kolHargaII = in_array('harga', $colsII, true) ? 'harga'
                : (in_array('harga_satuan', $colsII, true) ? 'harga_satuan' : null);

            if (in_array('invoice_id', $colsII, true) && $kolNamaII && $kolHargaII && in_array('qty', $colsII, true) && in_array('subtotal', $colsII, true)) {
                $hasSpIdII = in_array('sparepart_id', $colsII, true);
                $sqlII = $hasSpIdII
                    ? "INSERT INTO invoice_items (invoice_id, sparepart_id, `{$kolNamaII}`, qty, `{$kolHargaII}`, subtotal) VALUES (?, ?, ?, ?, ?, ?)"
                    : "INSERT INTO invoice_items (invoice_id, `{$kolNamaII}`, qty, `{$kolHargaII}`, subtotal) VALUES (?, ?, ?, ?, ?)";
                $stmtII = $pdo->prepare($sqlII);
                foreach ($sparepartValid as $sp) {
                    $paramsII = $hasSpIdII
                        ? [$invoiceId, $sp['id'], $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']]
                        : [$invoiceId, $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']];
                    $stmtII->execute($paramsII);
                }
            }
        }
        if (booking_table_exists($pdo, 'booking_items')) {
            $colsBI = booking_cols($pdo, 'booking_items');
            if (in_array('booking_id', $colsBI, true) && in_array('nama_item', $colsBI, true)) {
                $stmtBI = $pdo->prepare(
                    'INSERT INTO booking_items (booking_id, nama_item, qty, harga, subtotal) VALUES (?, ?, ?, ?, ?)'
                );
                foreach ($sparepartValid as $sp) {
                    $stmtBI->execute([$bookingId, $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']]);
                }
            }
        }
    }

    $pdo->commit();

    echo json_encode([
        'ok'                 => true,
        'kode_booking'       => $kodeBooking,
        'kode_nota'          => $kodeNota,
        'subtotal_layanan'   => $subtotalLayanan,
        'subtotal_sparepart' => $subtotalSparepart,
        'subtotal'           => $subtotal,
        'diskon'             => $diskon,
        'total_biaya'        => $totalHarga,
        'status_bayar'       => $statusBayarUi,
        'pesan'              => "Booking berhasil! Kode Anda: {$kodeBooking} · Total Rp" . number_format($totalHarga, 0, ',', '.'),
    ]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ($buktiPath !== null) {
        @unlink(__DIR__ . '/../../' . $buktiPath);
    }
    error_log('[Mekanika booking.php] ' . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'ok'    => false,
        'pesan' => 'Gagal menyimpan booking ke database.',
    ]);
}
