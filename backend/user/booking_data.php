<?php
// backend/user/booking_data.php
declare(strict_types=1);

if (ob_get_level() === 0) {
    ob_start();
}

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}
date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../shared/database.php';

function jadwal_booking(?PDO $pdo = null): array
{
    $tz    = new DateTimeZone('Asia/Jakarta');
    $hari  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

    $libur = ['2026-12-25', '2027-01-01'];
    if ($pdo instanceof PDO) {
        try {
            $rowsLibur = $pdo->query('SELECT tanggal FROM `hari_libur`')->fetchAll(PDO::FETCH_COLUMN);
            $parsed    = array_values(array_filter(array_map(
                static fn($t) => substr(trim((string) $t), 0, 10),
                $rowsLibur
            )));
            if ($parsed !== []) {
                $libur = $parsed;
            }
        } catch (PDOException) {
        }
    }

    $now     = new DateTimeImmutable('now', $tz);
    $hariIni = new DateTimeImmutable('today', $tz);
    $tanggal = [];

    for ($i = 0; $i < 14; $i++) {
        $d     = $hariIni->modify("+{$i} days");
        $nilai = $d->format('Y-m-d');
        $w     = (int) $d->format('w');
        $ket   = '';

        if (in_array($nilai, $libur, true)) {
            $ket = 'Libur';
        } elseif ($w === 0) {
            $ket = 'Tutup';
        } elseif ($nilai === $hariIni->format('Y-m-d') && $now->format('H:i') >= '16:00') {
            $ket = 'Lewat';
        }

        $tanggal[] = [
            'nilai' => $nilai,
            'hari'  => $hari[$w],
            'tgl'   => $d->format('j'),
            'bulan' => $bulan[(int) $d->format('n')],
            'ket'   => $ket,
        ];
    }

    return [
        'sekarang' => $now->format(DateTimeInterface::ATOM),
        'tanggal'  => $tanggal,
    ];
}

function booking_json(int $status, array $payload): never
{
    while (ob_get_level() > 0) {
        ob_end_clean();
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
}

$action            = (string) ($_GET['action'] ?? $_POST['action'] ?? '');
$isJadwalEndpoint  = ($action === 'jadwal');
$isVoucherEndpoint = ($action === 'cek_voucher');
$isCheckoutPost    = ($_SERVER['REQUEST_METHOD'] === 'POST' && ($action === 'checkout' || isset($_POST['motor'])));
$isJsonRequest     = $isJadwalEndpoint || $isVoucherEndpoint || $isCheckoutPost;

if ($isJadwalEndpoint) {
    booking_json(200, jadwal_booking($pdo));
}

if (empty($_SESSION['user_id'])) {
    if ($isJsonRequest) {
        booking_json(401, ['ok' => false, 'pesan' => 'Silakan login terlebih dahulu.']);
    }
    header('Location: login.php');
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

if (!function_exists('ambilDaftarVoucherAktif')) {
    function ambilDaftarVoucherAktif(PDO $pdo): array
    {
        try {
            $rows  = $pdo->query('SELECT * FROM `vouchers` ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
            $tz    = new DateTimeZone('Asia/Jakarta');
            $today = (new DateTimeImmutable('today', $tz))->format('Y-m-d');
            $hasil = [];

            foreach ($rows as $r) {
                $kode = strtoupper(trim((string) ($r['kode'] ?? '')));
                if ($kode === '' || (int) ($r['aktif'] ?? 1) !== 1) {
                    continue;
                }

                $expRaw = trim((string) ($r['berlaku_sampai'] ?? ''));
                $exp    = null;
                if ($expRaw !== '' && !str_starts_with($expRaw, '0000-00-00')) {
                    $tgl = substr($expRaw, 0, 10);
                    $dt  = DateTimeImmutable::createFromFormat('Y-m-d', $tgl, $tz);
                    if ($dt !== false && $dt->format('Y-m-d') === $tgl) {
                        if ($tgl < $today) {
                            continue;
                        }
                        $exp = $tgl;
                    }
                }

                $kuota     = max(0, (int) ($r['kuota'] ?? 0));
                $terpakai  = max(0, (int) ($r['terpakai'] ?? 0));
                $sisaKuota = ($kuota > 0) ? max(0, $kuota - $terpakai) : null;
                if ($sisaKuota !== null && $sisaKuota <= 0) {
                    continue;
                }

                $tipeRaw = strtolower(trim((string) ($r['tipe_diskon'] ?? 'nominal')));
                $tipe    = str_contains($tipeRaw, 'persen') ? 'persen' : 'nominal';
                $nilai   = max(0, (int) ($r['potongan_promo'] ?? 0));
                if ($tipe === 'persen') {
                    $nilai = min(100, $nilai);
                }

                $hasil[] = [
                    'kode'              => $kode,
                    'judul'             => trim((string) ($r['judul'] ?? '')) ?: "Voucher {$kode}",
                    'syarat'            => (string) ($r['syarat'] ?? ''),
                    'deskripsi'         => (string) ($r['deskripsi'] ?? ''),
                    'tipe_diskon'       => $tipe,
                    'nilai_diskon'      => $nilai,
                    'minimal_transaksi' => max(0, (int) ($r['minimal_transaksi'] ?? 0)),
                    'kuota'             => $kuota,
                    'terpakai'          => $terpakai,
                    'sisa_kuota'        => $sisaKuota,
                    'berlaku_sampai'    => $exp,
                ];
            }

            return $hasil;
        } catch (PDOException) {
            return [];
        }
    }
}

if (!function_exists('evaluasiVoucher')) {
    function evaluasiVoucher(array $vouchers, string $kodeInput, int $subtotal): array
    {
        $kode     = strtoupper(trim($kodeInput));
        $subtotal = max(0, $subtotal);

        if ($kode === '') {
            return ['valid' => false, 'diskon' => 0, 'kode' => null, 'pesan' => ''];
        }

        $found = null;
        foreach ($vouchers as $v) {
            if (strtoupper((string) ($v['kode'] ?? '')) === $kode) {
                $found = $v;
                break;
            }
        }

        if ($found === null) {
            return [
                'valid'  => false,
                'diskon' => 0,
                'kode'   => null,
                'pesan'  => "Kode voucher {$kode} tidak ditemukan, sudah habis kuota, atau tidak aktif.",
            ];
        }

        $min = max(0, (int) ($found['minimal_transaksi'] ?? 0));
        if ($subtotal < $min) {
            return [
                'valid'  => false,
                'diskon' => 0,
                'kode'   => null,
                'pesan'  => "Voucher {$kode} butuh minimal transaksi Rp" . number_format($min, 0, ',', '.') . '.',
            ];
        }

        $nilai  = max(0, (int) ($found['nilai_diskon'] ?? 0));
        $diskon = (($found['tipe_diskon'] ?? 'nominal') === 'persen')
            ? (int) round($subtotal * (min(100, $nilai) / 100))
            : min($subtotal, $nilai);
        $diskon = max(0, min($subtotal, $diskon));

        return [
            'valid'  => true,
            'diskon' => $diskon,
            'kode'   => $kode,
            'pesan'  => "Voucher {$kode} aktif: hemat Rp" . number_format($diskon, 0, ',', '.') . '.',
        ];
    }
}

$vouchers = ambilDaftarVoucherAktif($pdo);

if ($isVoucherEndpoint) {
    $kode     = (string) ($_GET['kode'] ?? $_POST['kode'] ?? '');
    $subtotal = max(0, (int) ($_GET['subtotal'] ?? $_POST['subtotal'] ?? 0));
    $hasil    = evaluasiVoucher($vouchers, $kode, $subtotal);

    booking_json(200, [
        'ok'     => $hasil['valid'],
        'kode'   => $hasil['kode'],
        'diskon' => $hasil['diskon'],
        'pesan'  => $hasil['pesan'],
    ]);
}

if ($isCheckoutPost) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (empty($_SESSION['csrf']) || !hash_equals((string) $_SESSION['csrf'], $csrf)) {
        booking_json(403, ['ok' => false, 'pesan' => 'Sesi tidak valid, silakan muat ulang halaman.']);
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

    $layananValid    = [];
    $subtotalLayanan = 0;
    foreach (array_unique(array_map('trim', array_map('strval', $layananRaw))) as $item) {
        if ($item !== '' && array_key_exists($item, $daftarHarga)) {
            $layananValid[]   = $item;
            $subtotalLayanan += $daftarHarga[$item];
        }
    }

    $sparepartValid    = [];
    $subtotalSparepart = 0;
    $colsSp            = booking_cols($pdo, 'spareparts');
    $kSpNama           = in_array('nama_part', $colsSp, true) ? 'nama_part' : (in_array('nama', $colsSp, true) ? 'nama' : (in_array('nama_sparepart', $colsSp, true) ? 'nama_sparepart' : null));
    $kSpStok           = in_array('stok', $colsSp, true) ? 'stok' : (in_array('jumlah_stok', $colsSp, true) ? 'jumlah_stok' : null);
    $kSpHarga          = in_array('harga_jual', $colsSp, true) ? 'harga_jual' : (in_array('harga', $colsSp, true) ? 'harga' : (in_array('harga_satuan', $colsSp, true) ? 'harga_satuan' : (in_array('tarif', $colsSp, true) ? 'tarif' : null)));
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
        $stmtSp      = $pdo->prepare("SELECT id, `$kSpNama` AS nama, `$kSpStok` AS stok{$selHargaSp} FROM `spareparts` WHERE id IN ($ph){$whereStatus}");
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
                booking_json(422, ['ok' => false, 'pesan' => "Stok sparepart {$namaSp} tersisa {$stokDb}."]);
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
        booking_json(422, ['ok' => false, 'pesan' => 'Lengkapi pilihan motor, layanan/sparepart, hari, dan jam.']);
    }

    $tz        = new DateTimeZone('Asia/Jakarta');
    $dtTanggal = DateTimeImmutable::createFromFormat('!Y-m-d', $tanggal, $tz);

    $slotValid = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
    try {
        $rowsSlot   = $pdo->query("SELECT TIME_FORMAT(jam_slot, '%H:%i') FROM `jadwal_slot` WHERE aktif = 1 ORDER BY jam_slot ASC")->fetchAll(PDO::FETCH_COLUMN);
        $parsedSlot = array_values(array_filter(array_map(static fn($j) => trim((string) $j), $rowsSlot)));
        if ($parsedSlot !== []) {
            $slotValid = $parsedSlot;
        }
    } catch (PDOException) {
    }

    $libur = [];
    try {
        $rowsLibur = $pdo->query('SELECT tanggal FROM `hari_libur`')->fetchAll(PDO::FETCH_COLUMN);
        $libur     = array_values(array_filter(array_map(static fn($t) => substr(trim((string) $t), 0, 10), $rowsLibur)));
    } catch (PDOException) {
        $libur = [];
    }

    if (!$dtTanggal || $dtTanggal->format('Y-m-d') !== $tanggal || !in_array($jam, $slotValid, true)) {
        booking_json(422, ['ok' => false, 'pesan' => 'Format tanggal atau jam tidak valid.']);
    }

    if ((int) $dtTanggal->format('w') === 0 || in_array($tanggal, $libur, true)) {
        booking_json(422, ['ok' => false, 'pesan' => 'Bengkel tutup pada tanggal yang dipilih.']);
    }

    $dtJadwal = DateTimeImmutable::createFromFormat('Y-m-d H:i', "{$tanggal} {$jam}", $tz);
    if (!$dtJadwal || $dtJadwal < new DateTimeImmutable('now', $tz)) {
        booking_json(422, ['ok' => false, 'pesan' => 'Jadwal jam yang dipilih sudah lewat.']);
    }

    $cekMotor = $pdo->prepare('SELECT id FROM motors WHERE id = ? AND user_id = ? LIMIT 1');
    $cekMotor->execute([$motorId, $userId]);
    if (!$cekMotor->fetch()) {
        booking_json(404, ['ok' => false, 'pesan' => 'Data motor tidak ditemukan.']);
    }

    $cekV = evaluasiVoucher($vouchers, $kodeVoucher, $subtotal);
    if ($kodeVoucher !== '' && !$cekV['valid']) {
        booking_json(422, ['ok' => false, 'pesan' => $cekV['pesan']]);
    }

    $diskon         = $cekV['diskon'];
    $voucherDipakai = $cekV['kode'];
    $totalHarga     = max(0, $subtotal - $diskon);

    $buktiPath = null;
    if (!empty($_FILES['bukti_bayar']['name'])) {
        $err = (int) ($_FILES['bukti_bayar']['error'] ?? UPLOAD_ERR_NO_FILE);
        if ($err !== UPLOAD_ERR_NO_FILE) {
            if ($err !== UPLOAD_ERR_OK || (int) $_FILES['bukti_bayar']['size'] > 2 * 1024 * 1024) {
                booking_json(422, ['ok' => false, 'pesan' => 'Bukti pembayaran harus berupa gambar maksimal 2MB.']);
            }
            $finfo  = new finfo(FILEINFO_MIME_TYPE);
            $mime   = $finfo->file($_FILES['bukti_bayar']['tmp_name']);
            $extMap = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
            if (!isset($extMap[$mime])) {
                booking_json(422, ['ok' => false, 'pesan' => 'Format bukti pembayaran harus JPG, PNG, atau WEBP.']);
            }
            $dirUpload = __DIR__ . '/../../uploads/bukti_bayar';
            if (!is_dir($dirUpload) && !mkdir($dirUpload, 0775, true) && !is_dir($dirUpload)) {
                booking_json(500, ['ok' => false, 'pesan' => 'Gagal menyiapkan folder upload bukti bayar.']);
            }
            $namaFile = 'pay_' . $userId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $extMap[$mime];
            if (!move_uploaded_file($_FILES['bukti_bayar']['tmp_name'], $dirUpload . '/' . $namaFile)) {
                booking_json(500, ['ok' => false, 'pesan' => 'Gagal menyimpan file bukti pembayaran.']);
            }
            $buktiPath = 'uploads/bukti_bayar/' . $namaFile;
        }
    }

    try {
        $pdo->beginTransaction();

        if ($sparepartValid !== [] && $kSpStok) {
            $stmtStok = $pdo->prepare("UPDATE `spareparts` SET `{$kSpStok}` = `{$kSpStok}` - ? WHERE id = ? AND `{$kSpStok}` >= ?");
            foreach ($sparepartValid as $sp) {
                $stmtStok->execute([$sp['qty'], $sp['id'], $sp['qty']]);
                if ($stmtStok->rowCount() === 0) {
                    $pdo->rollBack();
                    booking_json(409, ['ok' => false, 'pesan' => "Stok sparepart {$sp['nama']} tidak mencukupi."]);
                }
            }
        }

        $colsVoucher = booking_cols($pdo, 'vouchers');
        if ($voucherDipakai !== null && in_array('terpakai', $colsVoucher, true)) {
            $sqlUpdV  = in_array('kuota', $colsVoucher, true)
                ? 'UPDATE vouchers SET terpakai = terpakai + 1 WHERE kode = ? AND aktif = 1 AND (kuota IS NULL OR kuota = 0 OR terpakai < kuota)'
                : 'UPDATE vouchers SET terpakai = terpakai + 1 WHERE kode = ? AND aktif = 1';
            $stmtUpdV = $pdo->prepare($sqlUpdV);
            $stmtUpdV->execute([$voucherDipakai]);
            if ($stmtUpdV->rowCount() === 0) {
                $pdo->rollBack();
                booking_json(409, ['ok' => false, 'pesan' => "Kuota voucher {$voucherDipakai} sudah habis."]);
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
        $stmt = $pdo->prepare('INSERT INTO bookings (' . implode(', ', $fieldsB) . ") VALUES ({$placeholdersB})");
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
            $stmtInv = $pdo->prepare('INSERT INTO invoices (' . implode(', ', $fieldsI) . ") VALUES ({$placeholdersI})");
            $stmtInv->execute($valsI);
            $invoiceId = (int) $pdo->lastInsertId();
        }

        if ($sparepartValid !== []) {
            if ($invoiceId > 0 && booking_table_exists($pdo, 'invoice_items')) {
                $colsII     = booking_cols($pdo, 'invoice_items');
                $kolNamaII  = in_array('nama_item', $colsII, true) ? 'nama_item' : (in_array('nama_part', $colsII, true) ? 'nama_part' : null);
                $kolHargaII = in_array('harga', $colsII, true) ? 'harga' : (in_array('harga_satuan', $colsII, true) ? 'harga_satuan' : null);
                if (in_array('invoice_id', $colsII, true) && $kolNamaII && $kolHargaII && in_array('qty', $colsII, true) && in_array('subtotal', $colsII, true)) {
                    $hasSpIdII = in_array('sparepart_id', $colsII, true);
                    $sqlII = $hasSpIdII
                        ? "INSERT INTO invoice_items (invoice_id, sparepart_id, `{$kolNamaII}`, qty, `{$kolHargaII}`, subtotal) VALUES (?, ?, ?, ?, ?, ?)"
                        : "INSERT INTO invoice_items (invoice_id, `{$kolNamaII}`, qty, `{$kolHargaII}`, subtotal) VALUES (?, ?, ?, ?, ?)";
                    $stmtII = $pdo->prepare($sqlII);
                    foreach ($sparepartValid as $sp) {
                        $stmtII->execute($hasSpIdII
                            ? [$invoiceId, $sp['id'], $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']]
                            : [$invoiceId, $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']]);
                    }
                }
            }
            if (booking_table_exists($pdo, 'booking_items')) {
                $colsBI = booking_cols($pdo, 'booking_items');
                if (in_array('booking_id', $colsBI, true) && in_array('nama_item', $colsBI, true)) {
                    $stmtBI = $pdo->prepare('INSERT INTO booking_items (booking_id, nama_item, qty, harga, subtotal) VALUES (?, ?, ?, ?, ?)');
                    foreach ($sparepartValid as $sp) {
                        $stmtBI->execute([$bookingId, $sp['nama'], $sp['qty'], $sp['harga'], $sp['subtotal']]);
                    }
                }
            }
        }

        $pdo->commit();

        booking_json(200, [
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
        error_log('[Mekanika booking_data.php] ' . $e->getMessage());
        booking_json(500, ['ok' => false, 'pesan' => 'Gagal menyimpan booking ke database.']);
    }
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$userId        = (int) $_SESSION['user_id'];
$motorTerpilih = (int) ($_GET['motor'] ?? 0);
$layananAwal   = array_filter(array_map('trim', explode(',', (string) ($_GET['layanan'] ?? ''))));

function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $n): string
{
    return 'Rp' . number_format((float) $n, 0, ',', '.');
}

$cfgBengkel = [
    'nama_bengkel' => 'Mekanika',
    'jam_buka'     => '08:00',
    'jam_tutup'    => '17:00',
    'bank_nama'    => 'BCA',
    'bank_rek'     => '1234567890',
    'bank_an'      => 'Bengkel Mekanika',
    'qris_label'   => 'QRIS Mekanika Official',
    'qris_image'   => '../assets/img/qris-mekanika.png',
];
$fileCfg = __DIR__ . '/../config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
    $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
    if (is_array($rawCfg)) {
        $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
    }
}

$motors = [];
try {
    $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY id DESC');
    $stmtMotor->execute([$userId]);
    $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
    $motors = [];
}

$layanans = [];
try {
    $cols = booking_cols($pdo, 'layanans');
    $kNama  = in_array('nama_layanan', $cols, true) ? 'nama_layanan' : (in_array('nama', $cols, true) ? 'nama' : null);
    $kHarga = in_array('harga', $cols, true) ? 'harga' : (in_array('tarif', $cols, true) ? 'tarif' : null);
    $kDesc  = in_array('deskripsi', $cols, true) ? 'deskripsi' : null;
    if ($kNama && $kHarga) {
        $selDesc = $kDesc ? ", `$kDesc` AS deskripsi" : ", '' AS deskripsi";
        $rows = $pdo->query("SELECT `$kNama` AS nama, `$kHarga` AS harga{$selDesc} FROM `layanans` ORDER BY id ASC LIMIT 24")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $r) {
            $nama = trim((string) ($r['nama'] ?? ''));
            if ($nama === '') continue;
            $layanans[] = [
                'nama'      => $nama,
                'harga'     => max(0, (int) $r['harga']),
                'deskripsi' => (string) ($r['deskripsi'] ?? 'Layanan bengkel'),
            ];
        }
    }
} catch (PDOException) {
    $layanans = [];
}

$spareparts = [];
$stokByNama = [];
try {
    $colsSp    = booking_cols($pdo, 'spareparts');
    $kSpNama   = in_array('nama_part', $colsSp, true) ? 'nama_part' : (in_array('nama', $colsSp, true) ? 'nama' : (in_array('nama_sparepart', $colsSp, true) ? 'nama_sparepart' : null));
    $kSpStok   = in_array('stok', $colsSp, true) ? 'stok' : (in_array('jumlah_stok', $colsSp, true) ? 'jumlah_stok' : null);
    $kSpHarga  = in_array('harga_jual', $colsSp, true) ? 'harga_jual' : (in_array('harga', $colsSp, true) ? 'harga' : (in_array('harga_satuan', $colsSp, true) ? 'harga_satuan' : (in_array('tarif', $colsSp, true) ? 'tarif' : null)));
    $kSpSat    = in_array('satuan', $colsSp, true) ? 'satuan' : null;
    $hasKode   = in_array('kode_part', $colsSp, true);
    $hasStatus = in_array('status', $colsSp, true);

    if ($kSpNama && $kSpStok) {
        $selKode  = $hasKode ? ', `kode_part`' : ", '' AS kode_part";
        $selHarga = $kSpHarga ? ", `$kSpHarga` AS harga" : ', 0 AS harga';
        $selSat   = $kSpSat ? ", `$kSpSat` AS satuan" : ", 'Pcs' AS satuan";
        $whereSp  = $hasStatus ? "WHERE `status` = 'Aktif'" : '';
        $rowsSp   = $pdo->query("SELECT id{$selKode}, `$kSpNama` AS nama, `$kSpStok` AS stok{$selHarga}{$selSat} FROM `spareparts` {$whereSp} ORDER BY `$kSpNama` ASC")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rowsSp as $sp) {
            $nama = trim((string) ($sp['nama'] ?? ''));
            if ($nama === '') continue;
            $stok = max(0, (int) $sp['stok']);
            $spareparts[] = [
                'id'     => (int) $sp['id'],
                'kode'   => (string) ($sp['kode_part'] ?? ''),
                'nama'   => $nama,
                'stok'   => $stok,
                'harga'  => max(0, (int) ($sp['harga'] ?? 0)),
                'satuan' => trim((string) ($sp['satuan'] ?? 'Pcs')) ?: 'Pcs',
            ];
            $stokByNama[mb_strtolower($nama)] = $stok;
        }
    }
} catch (PDOException) {
    $spareparts = [];
    $stokByNama = [];
}

$mapSparepartLayanan = [
    'Ganti oli mesin' => 'Oli Mesin',
    'Kampas rem'      => 'Kampas Rem',
    'Servis rem'      => 'Kampas Rem',
];
$stokLayanan = [];
foreach ($mapSparepartLayanan as $namaLay => $namaSp) {
    $key = mb_strtolower($namaSp);
    if (array_key_exists($key, $stokByNama)) {
        $stokLayanan[$namaLay] = $stokByNama[$key];
    }
}

$jadwalAwal     = jadwal_booking($pdo);
$daftarTanggal  = $jadwalAwal['tanggal'];
$liburNasional  = [];
try {
    $rowsLibur     = $pdo->query('SELECT tanggal FROM `hari_libur`')->fetchAll(PDO::FETCH_COLUMN);
    $liburNasional = array_values(array_filter(array_map(static fn($t) => substr(trim((string) $t), 0, 10), $rowsLibur)));
} catch (PDOException) {
    $liburNasional = [];
}

$slotJam = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
try {
    $rowsSlot   = $pdo->query("SELECT TIME_FORMAT(jam_slot, '%H:%i') FROM `jadwal_slot` WHERE aktif = 1 ORDER BY jam_slot ASC")->fetchAll(PDO::FETCH_COLUMN);
    $parsedSlot = array_values(array_filter(array_map(static fn($j) => trim((string) $j), $rowsSlot)));
    if ($parsedSlot !== []) {
        $slotJam = $parsedSlot;
    }
} catch (PDOException) {
}
