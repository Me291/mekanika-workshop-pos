<?php
// backend/config/servis.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/servis.php';

function setNotifServis(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function buildServisRedirect(string $baseUrl, array $input): string
{
    $params = [];

    $statusAllowed = ['semua', 'Menunggu', 'Dikerjakan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan'];
    $status        = trim((string) ($input['return_status'] ?? ''));
    if ($status !== '' && $status !== 'semua' && in_array($status, $statusAllowed, true)) {
        $params['status'] = $status;
    }

    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }

    $tanggal = trim((string) ($input['return_tanggal'] ?? ''));
    if ($tanggal !== '') {
        $dt = DateTime::createFromFormat('Y-m-d', $tanggal);
        if ($dt && $dt->format('Y-m-d') === $tanggal) {
            $params['tanggal'] = $tanggal;
        }
    }

    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    if (!$params) {
        return $baseUrl;
    }

    return $baseUrl . '?' . http_build_query($params);
}

if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirect = buildServisRedirect($baseRedirect, $_POST);

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    setNotifServis('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

$aksi        = trim((string) ($_POST['aksi'] ?? ''));
$statusValid = ['Menunggu', 'Dikerjakan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan'];

try {
    switch ($aksi) {
        // ===== UPDATE STATUS, MEKANIK, CATATAN, DAN BIAYA TAMBAHAN =====
        case 'update_servis':
            $bookingId      = (int) ($_POST['booking_id'] ?? 0);
            $status         = trim((string) ($_POST['status'] ?? ''));
            $namaMekanik    = trim((string) ($_POST['nama_mekanik'] ?? ''));
            $catatanMekanik = trim((string) ($_POST['catatan_mekanik'] ?? ''));
            $biayaRaw       = trim((string) ($_POST['biaya_tambahan'] ?? '0'));

            if ($bookingId <= 0) {
                setNotifServis('error', 'ID booking tidak valid.');
                break;
            }
            if (!in_array($status, $statusValid, true)) {
                setNotifServis('error', 'Status pengerjaan tidak dikenali.');
                break;
            }
            if ($biayaRaw === '') {
                $biayaRaw = '0';
            }
            if (!is_numeric($biayaRaw) || (int) $biayaRaw < 0 || (int) $biayaRaw > 99999999) {
                setNotifServis('error', 'Biaya tambahan harus berupa angka 0 sampai 99.999.999.');
                break;
            }
            if (mb_strlen($namaMekanik) > 100) {
                setNotifServis('error', 'Nama mekanik maksimal 100 karakter.');
                break;
            }
            if (mb_strlen($catatanMekanik) > 1000) {
                setNotifServis('error', 'Catatan mekanik maksimal 1.000 karakter.');
                break;
            }

            $stmtCek = $pdo->prepare('
                SELECT id, kode_booking, motor_id, tanggal
                FROM bookings
                WHERE id = ?
                LIMIT 1
            ');
            $stmtCek->execute([$bookingId]);
            $booking = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$booking) {
                setNotifServis('error', 'Data booking tidak ditemukan.');
                break;
            }

            $biayaTambahan = (int) $biayaRaw;

            $pdo->beginTransaction();

            $stmtUpd = $pdo->prepare('
                UPDATE bookings
                SET status = ?, nama_mekanik = ?, catatan_mekanik = ?, biaya_tambahan = ?
                WHERE id = ?
            ');
            $stmtUpd->execute([
                $status,
                $namaMekanik !== '' ? $namaMekanik : null,
                $catatanMekanik !== '' ? $catatanMekanik : null,
                $biayaTambahan,
                $bookingId,
            ]);

            // Saat servis selesai, sinkronkan tanggal servis_terakhir pada tabel motors
            if ($status === 'Selesai' && !empty($booking['motor_id'])) {
                $tglServis = !empty($booking['tanggal']) ? (string) $booking['tanggal'] : date('Y-m-d');
                $stmtMotor = $pdo->prepare('
                    UPDATE motors
                    SET servis_terakhir = ?
                    WHERE id = ? AND (servis_terakhir IS NULL OR servis_terakhir < ?)
                ');
                $stmtMotor->execute([$tglServis, (int) $booking['motor_id'], $tglServis]);
            }

            $pdo->commit();

            $kodeLabel = !empty($booking['kode_booking']) ? $booking['kode_booking'] : ('#' . $bookingId);
            setNotifServis('ok', "Booking $kodeLabel diperbarui ke status $status.");
            break;

        // ===== HAPUS BOOKING (JIKA BELUM MEMILIKI NOTA) =====
        case 'hapus_servis':
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            if ($bookingId <= 0) {
                setNotifServis('error', 'ID booking tidak valid.');
                break;
            }

            $stmtNota = $pdo->prepare('SELECT kode_nota FROM invoices WHERE booking_id = ? LIMIT 1');
            $stmtNota->execute([$bookingId]);
            $kodeNota = $stmtNota->fetchColumn();

            if ($kodeNota) {
                setNotifServis('error', "Booking tidak dapat dihapus karena sudah terhubung dengan nota $kodeNota.");
                break;
            }

            $stmtHapus = $pdo->prepare('DELETE FROM bookings WHERE id = ?');
            $stmtHapus->execute([$bookingId]);

            if ($stmtHapus->rowCount() > 0) {
                setNotifServis('ok', 'Data booking berhasil dihapus.');
            } else {
                setNotifServis('error', 'Data booking tidak ditemukan.');
            }
            break;

        default:
            setNotifServis('error', 'Aksi tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $kodeSql  = (string) $ex->getCode();
    $pesanSql = $ex->getMessage();

    if ($kodeSql === '23000') {
        setNotifServis('error', 'Data tidak dapat diubah atau dihapus karena masih terhubung dengan tabel lain.');
    } elseif ($kodeSql === '01000' || stripos($pesanSql, 'Data truncated') !== false) {
        setNotifServis('error', 'Nilai status yang dipilih belum tersedia pada kolom ENUM status tabel bookings.');
    } else {
        setNotifServis('error', 'Terjadi kesalahan saat memperbarui data di database.');
    }
}

header("Location: $redirect");
exit;