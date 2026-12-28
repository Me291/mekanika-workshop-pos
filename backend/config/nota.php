<?php
// backend/config/nota.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');
require_once __DIR__ . '/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/nota.php';

function setNotifNota(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function buildNotaRedirect(string $baseUrl, array $input): string
{
    $params = [];

    $statusAllowed = ['semua', 'Lunas', 'Belum Lunas'];
    $status        = trim((string) ($input['return_status'] ?? ''));
    if ($status !== '' && $status !== 'semua' && in_array($status, $statusAllowed, true)) {
        $params['status'] = $status;
    }

    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }

    $bulan = trim((string) ($input['return_bulan'] ?? ''));
    if ($bulan !== '' && preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $bulan)) {
        $params['bulan'] = $bulan;
    }

    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    $kode = trim((string) ($input['return_kode'] ?? ''));
    if ($kode !== '') {
        $params['kode'] = $kode;
    }

    if (!$params) {
        return $baseUrl;
    }

    return $baseUrl . '?' . http_build_query($params);
}

function validasiTanggalNota(?string $input): array
{
    $tgl = trim((string) $input);
    if ($tgl === '') {
        return ['ok' => true, 'nilai' => null];
    }
    $dt = DateTime::createFromFormat('Y-m-d', $tgl);
    if ($dt && $dt->format('Y-m-d') === $tgl) {
        return ['ok' => true, 'nilai' => $tgl];
    }
    return ['ok' => false, 'nilai' => null];
}

function nota_cols(PDO $pdo, string $table): array
{
    try {
        return array_column($pdo->query("SHOW COLUMNS FROM `{$table}`")->fetchAll(PDO::FETCH_ASSOC), 'Field');
    } catch (PDOException) {
        return [];
    }
}

function nota_table_exists(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    } catch (PDOException) {
        return false;
    }
}

function parseNotaItems($namaArr, $hargaArr, $qtyArr = []): array
{
    if (!is_array($namaArr) || !is_array($hargaArr)) {
        return ['ok' => false, 'error' => 'Format rincian item nota tidak valid.', 'items' => [], 'total' => 0];
    }

    $items = [];
    $total = 0;
    $max   = max(count($namaArr), count($hargaArr));

    for ($i = 0; $i < $max; $i++) {
        $nama     = trim((string) ($namaArr[$i] ?? ''));
        $hargaRaw = trim((string) ($hargaArr[$i] ?? ''));
        $qtyRaw   = is_array($qtyArr) ? (int) ($qtyArr[$i] ?? 1) : 1;
        $qty      = max(1, min(999, $qtyRaw));

        if ($nama === '' && $hargaRaw === '') {
            continue;
        }
        if ($nama === '') {
            return ['ok' => false, 'error' => 'Nama item atau pekerjaan tidak boleh kosong.', 'items' => [], 'total' => 0];
        }
        if (mb_strlen($nama) > 150) {
            return ['ok' => false, 'error' => 'Nama item maksimal 150 karakter.', 'items' => [], 'total' => 0];
        }
        if ($hargaRaw === '' || !is_numeric($hargaRaw)) {
            return ['ok' => false, 'error' => 'Harga item harus berupa angka yang valid.', 'items' => [], 'total' => 0];
        }

        $harga = (int) $hargaRaw;
        if ($harga < 0 || $harga > 99999999) {
            return ['ok' => false, 'error' => 'Harga setiap item harus di antara Rp0 sampai Rp99.999.999.', 'items' => [], 'total' => 0];
        }

        $subtotal = $qty * $harga;
        $items[] = [
            'nama_item' => $nama,
            'qty'       => $qty,
            'harga'     => $harga,
            'subtotal'  => $subtotal,
        ];
        $total += $subtotal;
    }

    if (!$items) {
        return ['ok' => false, 'error' => 'Tambahkan minimal 1 item layanan atau sparepart pada nota.', 'items' => [], 'total' => 0];
    }

    return ['ok' => true, 'error' => '', 'items' => $items, 'total' => $total];
}

function insertInvoiceItemsAman(PDO $pdo, int $invoiceId, array $items): void
{
    if ($invoiceId <= 0 || $items === [] || !nota_table_exists($pdo, 'invoice_items')) {
        return;
    }
    $colsII = nota_cols($pdo, 'invoice_items');
    if (!in_array('invoice_id', $colsII, true)) {
        return;
    }

    $colNama = in_array('nama_item', $colsII, true) ? 'nama_item'
        : (in_array('nama_part', $colsII, true) ? 'nama_part' : null);
    if ($colNama === null) {
        return;
    }

    $hasQty      = in_array('qty', $colsII, true);
    $colHarga    = in_array('harga', $colsII, true) ? 'harga'
        : (in_array('harga_satuan', $colsII, true) ? 'harga_satuan' : null);
    $hasSubtotal = in_array('subtotal', $colsII, true);

    foreach ($items as $it) {
        $qty      = max(1, (int) ($it['qty'] ?? 1));
        $harga    = max(0, (int) ($it['harga'] ?? 0));
        $subtotal = isset($it['subtotal']) ? max(0, (int) $it['subtotal']) : ($qty * $harga);

        $fields = ['invoice_id', $colNama];
        $vals   = [$invoiceId, (string) $it['nama_item']];

        if ($hasQty) {
            $fields[] = 'qty';
            $vals[]   = $qty;
        }
        if ($colHarga !== null) {
            $fields[] = $colHarga;
            $vals[]   = $harga;
        }
        if ($hasSubtotal) {
            $fields[] = 'subtotal';
            $vals[]   = $subtotal;
        }

        $ph = implode(', ', array_fill(0, count($fields), '?'));
        $stmt = $pdo->prepare('INSERT INTO invoice_items (' . implode(', ', $fields) . ") VALUES ({$ph})");
        $stmt->execute($vals);
    }
}

function generateKodeNota(PDO $pdo, string $tanggalRef): string
{
    $ts     = $tanggalRef !== '' ? strtotime($tanggalRef) : false;
    $tglKey = $ts ? date('Ymd', $ts) : date('Ymd');
    $prefix = 'NT-' . $tglKey . '-';

    $stmt = $pdo->prepare("
        SELECT MAX(CAST(SUBSTRING_INDEX(kode_nota, '-', -1) AS UNSIGNED))
        FROM invoices
        WHERE kode_nota LIKE ?
    ");
    $stmt->execute([$prefix . '%']);
    $urut = ((int) $stmt->fetchColumn()) + 1;

    return $prefix . str_pad((string) $urut, 3, '0', STR_PAD_LEFT);
}

if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

$adminRole = strtolower((string) ($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRole, ['superadmin', 'admin', 'kasir'], true)) {
    setNotifNota('error', 'Akses ditolak untuk halaman nota.');
    header('Location: ../../frontend/admin/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirect = buildNotaRedirect($baseRedirect, $_POST);

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) ($_POST['csrf'] ?? ''))) {
    setNotifNota('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

$aksi             = trim((string) ($_POST['aksi'] ?? ''));
$statusBayarValid = ['Lunas', 'Belum Lunas'];

try {
    switch ($aksi) {
        // ===== BUAT NOTA BARU DARI BOOKING =====
        case 'buat_nota':
            $bookingId     = (int) ($_POST['booking_id'] ?? 0);
            $ringkasan     = trim((string) ($_POST['ringkasan_layanan'] ?? ''));
            $statusBayar   = trim((string) ($_POST['status_bayar'] ?? 'Lunas'));
            $tandaiSelesai = !empty($_POST['tandai_selesai']);
            $cekTgl        = validasiTanggalNota($_POST['tanggal_bayar'] ?? '');
            $totalInputRaw = trim((string) ($_POST['total_biaya'] ?? ''));

            if ($bookingId <= 0) {
                setNotifNota('error', 'Pilih data booking terlebih dahulu.');
                break;
            }
            if (!in_array($statusBayar, $statusBayarValid, true)) {
                setNotifNota('error', 'Status pembayaran tidak valid.');
                break;
            }
            if (!$cekTgl['ok']) {
                setNotifNota('error', 'Format tanggal pembayaran tidak valid.');
                break;
            }
            if (mb_strlen($ringkasan) > 255) {
                setNotifNota('error', 'Ringkasan layanan maksimal 255 karakter.');
                break;
            }

            $stmtBooking = $pdo->prepare('
                SELECT id, kode_booking, user_id, motor_id, layanan, estimasi_harga, tanggal, status
                FROM bookings
                WHERE id = ?
                LIMIT 1
            ');
            $stmtBooking->execute([$bookingId]);
            $booking = $stmtBooking->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                setNotifNota('error', 'Data booking tidak ditemukan.');
                break;
            }

            // Cegah nota ganda untuk booking yang sama
            $stmtAda = $pdo->prepare('SELECT kode_nota FROM invoices WHERE booking_id = ? LIMIT 1');
            $stmtAda->execute([$bookingId]);
            $kodeLama = $stmtAda->fetchColumn();

            if ($kodeLama) {
                setNotifNota('error', "Booking ini sudah memiliki nota $kodeLama.");
                $redirect = $baseRedirect . '?kode=' . urlencode((string) $kodeLama);
                break;
            }

            if ($ringkasan === '') {
                $ringkasan = trim((string) ($booking['layanan'] ?? 'Servis motor'));
            }

            $hasItemInput = isset($_POST['nama_item']) || isset($_POST['harga_item']);
            if ($hasItemInput) {
                $parsed = parseNotaItems($_POST['nama_item'] ?? [], $_POST['harga_item'] ?? [], $_POST['qty_item'] ?? []);
                if (!$parsed['ok']) {
                    setNotifNota('error', $parsed['error']);
                    break;
                }
                $itemsSimpan = $parsed['items'];
                $totalNota   = $parsed['total'];
            } else {
                if ($totalInputRaw !== '' && (!is_numeric($totalInputRaw) || (int) $totalInputRaw < 0 || (int) $totalInputRaw > 99999999)) {
                    setNotifNota('error', 'Total biaya harus berupa angka di antara Rp0 sampai Rp99.999.999.');
                    break;
                }
                $totalNota = $totalInputRaw !== '' ? (int) $totalInputRaw : max(0, (int) ($booking['estimasi_harga'] ?? 0));
                $itemsSimpan = [];

                if (nota_table_exists($pdo, 'booking_items')) {
                    $stmtBI = $pdo->prepare('SELECT * FROM booking_items WHERE booking_id = ? ORDER BY id ASC');
                    $stmtBI->execute([$bookingId]);
                    foreach ($stmtBI->fetchAll(PDO::FETCH_ASSOC) as $bi) {
                        $qty = max(1, (int) ($bi['qty'] ?? 1));
                        $hrg = max(0, (int) ($bi['harga'] ?? 0));
                        $sub = !empty($bi['subtotal']) ? max(0, (int) $bi['subtotal']) : ($qty * $hrg);
                        $itemsSimpan[] = [
                            'nama_item' => (string) ($bi['nama_item'] ?? 'Item'),
                            'qty'       => $qty,
                            'harga'     => $hrg,
                            'subtotal'  => $sub,
                        ];
                    }
                }

                if ($itemsSimpan === []) {
                    $itemsSimpan[] = [
                        'nama_item' => $ringkasan,
                        'qty'       => 1,
                        'harga'     => $totalNota,
                        'subtotal'  => $totalNota,
                    ];
                }
            }

            $tanggalBayar = $statusBayar === 'Lunas' ? ($cekTgl['nilai'] ?? date('Y-m-d')) : null;
            $tanggalRef   = $tanggalBayar ?? date('Y-m-d');

            $pdo->beginTransaction();

            $kodeNota = generateKodeNota($pdo, $tanggalRef);

            $stmtInv = $pdo->prepare('
                INSERT INTO invoices (
                    kode_nota,
                    booking_id,
                    user_id,
                    motor_id,
                    ringkasan_layanan,
                    total_biaya,
                    tanggal_bayar,
                    status_bayar
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmtInv->execute([
                $kodeNota,
                $bookingId,
                (int) $booking['user_id'],
                !empty($booking['motor_id']) ? (int) $booking['motor_id'] : null,
                $ringkasan,
                $totalNota,
                $tanggalBayar,
                $statusBayar,
            ]);

            $invoiceId = (int) $pdo->lastInsertId();
            insertInvoiceItemsAman($pdo, $invoiceId, $itemsSimpan);

            // Opsional: sinkronkan status booking ke Selesai dan perbarui servis_terakhir motor
            if ($tandaiSelesai && ($booking['status'] ?? '') !== 'Selesai' && ($booking['status'] ?? '') !== 'Dibatalkan') {
                $stmtB = $pdo->prepare("UPDATE bookings SET status = 'Selesai' WHERE id = ?");
                $stmtB->execute([$bookingId]);

                if (!empty($booking['motor_id'])) {
                    $colsMotor = nota_cols($pdo, 'motors');
                    if (in_array('servis_terakhir', $colsMotor, true)) {
                        $tglServis = !empty($booking['tanggal']) ? (string) $booking['tanggal'] : date('Y-m-d');
                        $stmtM = $pdo->prepare('
                            UPDATE motors
                            SET servis_terakhir = ?
                            WHERE id = ? AND (servis_terakhir IS NULL OR servis_terakhir < ?)
                        ');
                        $stmtM->execute([$tglServis, (int) $booking['motor_id'], $tglServis]);
                    }
                }
            }

            $pdo->commit();

            setNotifNota('ok', "Nota $kodeNota berhasil diterbitkan.");
            $redirect = $baseRedirect . '?kode=' . urlencode($kodeNota);
            break;

        // ===== EDIT NOTA DAN RINCIAN ITEM =====
        case 'edit_nota':
            $invoiceId     = (int) ($_POST['invoice_id'] ?? 0);
            $ringkasan     = trim((string) ($_POST['ringkasan_layanan'] ?? ''));
            $statusBayar   = trim((string) ($_POST['status_bayar'] ?? 'Lunas'));
            $cekTgl        = validasiTanggalNota($_POST['tanggal_bayar'] ?? '');
            $totalInputRaw = trim((string) ($_POST['total_biaya'] ?? ''));

            if ($invoiceId <= 0) {
                setNotifNota('error', 'ID nota tidak valid.');
                break;
            }
            if ($ringkasan === '') {
                setNotifNota('error', 'Ringkasan layanan wajib diisi.');
                break;
            }
            if (mb_strlen($ringkasan) > 255) {
                setNotifNota('error', 'Ringkasan layanan maksimal 255 karakter.');
                break;
            }
            if (!in_array($statusBayar, $statusBayarValid, true)) {
                setNotifNota('error', 'Status pembayaran tidak valid.');
                break;
            }
            if (!$cekTgl['ok']) {
                setNotifNota('error', 'Format tanggal pembayaran tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT id, kode_nota, total_biaya FROM invoices WHERE id = ? LIMIT 1');
            $stmtCek->execute([$invoiceId]);
            $nota = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$nota) {
                setNotifNota('error', 'Data nota tidak ditemukan.');
                break;
            }

            $hasItemInput = isset($_POST['nama_item']) || isset($_POST['harga_item']);
            if ($hasItemInput) {
                $parsed = parseNotaItems($_POST['nama_item'] ?? [], $_POST['harga_item'] ?? [], $_POST['qty_item'] ?? []);
                if (!$parsed['ok']) {
                    setNotifNota('error', $parsed['error']);
                    break;
                }
                $itemsSimpan = $parsed['items'];
                $totalNota   = $parsed['total'];
            } else {
                if ($totalInputRaw !== '' && (!is_numeric($totalInputRaw) || (int) $totalInputRaw < 0 || (int) $totalInputRaw > 99999999)) {
                    setNotifNota('error', 'Total biaya harus berupa angka di antara Rp0 sampai Rp99.999.999.');
                    break;
                }
                $totalNota   = $totalInputRaw !== '' ? (int) $totalInputRaw : (int) ($nota['total_biaya'] ?? 0);
                $itemsSimpan = null;
            }

            $tanggalBayar = $statusBayar === 'Lunas' ? ($cekTgl['nilai'] ?? date('Y-m-d')) : null;

            $pdo->beginTransaction();

            $stmtUpd = $pdo->prepare('
                UPDATE invoices
                SET ringkasan_layanan = ?, total_biaya = ?, tanggal_bayar = ?, status_bayar = ?
                WHERE id = ?
            ');
            $stmtUpd->execute([
                $ringkasan,
                $totalNota,
                $tanggalBayar,
                $statusBayar,
                $invoiceId,
            ]);

            if ($itemsSimpan !== null && nota_table_exists($pdo, 'invoice_items')) {
                $stmtDelItems = $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = ?');
                $stmtDelItems->execute([$invoiceId]);
                insertInvoiceItemsAman($pdo, $invoiceId, $itemsSimpan);
            }

            $pdo->commit();

            setNotifNota('ok', 'Nota ' . $nota['kode_nota'] . ' berhasil diperbarui.');
            break;

        // ===== AKSI CEPAT: TANDAI LUNAS =====
        case 'tandai_lunas':
            $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
            if ($invoiceId <= 0) {
                setNotifNota('error', 'ID nota tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT id, kode_nota, status_bayar FROM invoices WHERE id = ? LIMIT 1');
            $stmtCek->execute([$invoiceId]);
            $nota = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$nota) {
                setNotifNota('error', 'Data nota tidak ditemukan.');
                break;
            }

            $stmtLunas = $pdo->prepare("
                UPDATE invoices
                SET status_bayar = 'Lunas', tanggal_bayar = COALESCE(tanggal_bayar, CURDATE())
                WHERE id = ?
            ");
            $stmtLunas->execute([$invoiceId]);

            setNotifNota('ok', 'Nota ' . $nota['kode_nota'] . ' ditandai Lunas.');
            break;

        // ===== HAPUS NOTA BESERTA ITEMNYA =====
        case 'hapus_nota':
            $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
            if ($invoiceId <= 0) {
                setNotifNota('error', 'ID nota tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT id, kode_nota FROM invoices WHERE id = ? LIMIT 1');
            $stmtCek->execute([$invoiceId]);
            $nota = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$nota) {
                setNotifNota('error', 'Data nota tidak ditemukan.');
                break;
            }

            $pdo->beginTransaction();

            if (nota_table_exists($pdo, 'invoice_items')) {
                $stmtDelItems = $pdo->prepare('DELETE FROM invoice_items WHERE invoice_id = ?');
                $stmtDelItems->execute([$invoiceId]);
            }

            $stmtDelInv = $pdo->prepare('DELETE FROM invoices WHERE id = ?');
            $stmtDelInv->execute([$invoiceId]);

            $pdo->commit();

            $redirectInput = $_POST;
            if (($redirectInput['return_kode'] ?? '') === $nota['kode_nota']) {
                unset($redirectInput['return_kode']);
            }
            $redirect = buildNotaRedirect($baseRedirect, $redirectInput);

            setNotifNota('ok', 'Nota ' . $nota['kode_nota'] . ' berhasil dihapus.');
            break;

        default:
            setNotifNota('error', 'Aksi tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    error_log('[Mekanika nota.php] ' . $ex->getMessage());

    $kodeSql  = (string) $ex->getCode();
    $pesanSql = $ex->getMessage();

    if ($kodeSql === '23000') {
        setNotifNota('error', 'Gagal menyimpan karena konflik data unik atau relasi tabel pada database.');
    } elseif ($kodeSql === '01000' || stripos($pesanSql, 'Data truncated') !== false) {
        setNotifNota('error', 'Nilai status_bayar tidak sesuai dengan tipe ENUM pada tabel invoices.');
    } else {
        setNotifNota('error', 'Terjadi kesalahan saat menyimpan nota ke database.');
    }
}

header("Location: $redirect");
exit;