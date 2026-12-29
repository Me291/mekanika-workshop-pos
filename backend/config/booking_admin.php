<?php
// backend/config/booking_admin.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/../shared/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/booking.php';

function setNotifBooking(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function ba_tabel_kolom(PDO $pdo, string $namaTabel): array
{
    try {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$namaTabel]);
        if (!$stmt->fetchColumn()) {
            return [];
        }
        return $pdo->query("SHOW COLUMNS FROM `$namaTabel`")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        return [];
    }
}

function ba_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function ba_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ba_status_opsi(PDO $pdo): array
{
    foreach (ba_tabel_kolom($pdo, 'bookings') as $row) {
        if (($row['Field'] ?? '') === 'status') {
            $opsi = ba_parse_enum((string) ($row['Type'] ?? ''));
            if ($opsi) {
                return $opsi;
            }
        }
    }
    return ['Menunggu', 'Dikerjakan', 'Menunggu Sparepart', 'Selesai', 'Dibatalkan'];
}

function ba_cocok_status(array $opsi, string $target, array $fallback = []): ?string
{
    foreach (array_merge([$target], $fallback) as $kandidat) {
        foreach ($opsi as $o) {
            if (strcasecmp($o, $kandidat) === 0) {
                return $o;
            }
        }
    }
    return null;
}

function ba_build_redirect(string $baseUrl, array $input): string
{
    $params = [];

    $tabAllowed = ['menunggu', 'hari_ini', 'akan_datang', 'diproses', 'dibatalkan', 'semua'];
    $tab        = trim((string) ($input['return_tab'] ?? 'menunggu'));
    if ($tab !== '' && $tab !== 'menunggu' && in_array($tab, $tabAllowed, true)) {
        $params['tab'] = $tab;
    }

    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }

    $tanggal = trim((string) ($input['return_tanggal'] ?? ''));
    if ($tanggal !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggal)) {
        $params['tanggal'] = $tanggal;
    }

    $sortAllowed = ['terbaru', 'jadwal_terdekat', 'kode'];
    $sort        = trim((string) ($input['return_sort'] ?? ''));
    if ($sort !== '' && $sort !== 'terbaru' && in_array($sort, $sortAllowed, true)) {
        $params['sort'] = $sort;
    }

    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    return $baseUrl . ($params ? '?' . http_build_query($params) : '');
}

function ba_validasi_tanggal(string $raw): array
{
    $tgl = trim($raw);
    if ($tgl === '') {
        return ['ok' => false, 'nilai' => '', 'error' => 'Tanggal booking wajib diisi.'];
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $tgl, new DateTimeZone('Asia/Jakarta'));
    if (!$dt || $dt->format('Y-m-d') !== $tgl) {
        return ['ok' => false, 'nilai' => '', 'error' => 'Format tanggal tidak valid (gunakan YYYY-MM-DD).'];
    }
    return ['ok' => true, 'nilai' => $tgl, 'error' => ''];
}

function ba_validasi_jam(string $raw): array
{
    $jam = trim($raw);
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(?::\d{2})?$/', $jam, $m)) {
        return ['ok' => false, 'nilai' => '', 'error' => 'Format jam wajib HH:MM (contoh 09:00 atau 13:30).'];
    }
    return ['ok' => true, 'nilai' => sprintf('%02d:%s', (int) $m[1], $m[2]), 'error' => ''];
}

function ba_validasi_rupiah(string $raw, string $label): array
{
    $val = trim($raw);
    if ($val === '') {
        return ['ok' => true, 'nilai' => 0, 'error' => ''];
    }
    if (!ctype_digit($val)) {
        return ['ok' => false, 'nilai' => 0, 'error' => "$label harus berupa angka bulat positif tanpa tanda minus atau titik."];
    }
    $angka = (int) $val;
    if ($angka > 999999999) {
        return ['ok' => false, 'nilai' => 0, 'error' => "$label terlalu besar."];
    }
    return ['ok' => true, 'nilai' => $angka, 'error' => ''];
}

function ba_hitung_bentrok(PDO $pdo, string $tanggal, string $jam, int $excludeId = 0): int
{
    $sql = "SELECT COUNT(*) FROM bookings WHERE tanggal = ? AND jam = ? AND status IN ('Menunggu', 'Dikerjakan', 'Menunggu Sparepart')";
    $par = [$tanggal, $jam];
    if ($excludeId > 0) {
        $sql  .= ' AND id <> ?';
        $par[] = $excludeId;
    }
    $stmt = $pdo->prepare($sql);
    $stmt->execute($par);
    return (int) $stmt->fetchColumn();
}

function ba_gabung_catatan(?string $lama, string $baru, string $prefix = ''): ?string
{
    $baru = trim($baru);
    $lama = trim((string) ($lama ?? ''));
    if ($baru === '') {
        return $lama !== '' ? $lama : null;
    }
    $baris = $prefix !== '' ? "$prefix $baru" : $baru;
    if ($lama === '') {
        return $baris;
    }
    if (str_contains($lama, $baris)) {
        return $lama;
    }
    return $lama . "\n" . $baris;
}

function ba_generate_kode(PDO $pdo, string $tanggal): string
{
    $tglPart = date('ymd', strtotime($tanggal) ?: time());
    $stmt    = $pdo->prepare('SELECT id FROM bookings WHERE kode_booking = ? LIMIT 1');
    for ($i = 0; $i < 6; $i++) {
        $kode = 'MKN-' . $tglPart . '-' . strtoupper(bin2hex(random_bytes(2))); // 15 karakter <= varchar(20)
        $stmt->execute([$kode]);
        if (!$stmt->fetchColumn()) {
            return $kode;
        }
    }
    return 'MKN-' . substr((string) time(), -6) . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function ba_kirim_notif(PDO $pdo, int $userId, int $bookingId, string $judul, string $pesan): void
{
    if ($userId <= 0) {
        return;
    }
    try {
        $cols = array_column(ba_tabel_kolom($pdo, 'notifications'), 'Field');
        if (!$cols || !in_array('user_id', $cols, true)) {
            return;
        }

        $data = ['user_id' => $userId];
        if (($cJudul = ba_pilih_kolom($cols, ['judul', 'title'])) !== null) {
            $data[$cJudul] = $judul;
        }
        if (($cPesan = ba_pilih_kolom($cols, ['pesan', 'message', 'isi'])) !== null) {
            $data[$cPesan] = $pesan;
        }
        if (($cTipe = ba_pilih_kolom($cols, ['tipe', 'type'])) !== null) {
            $data[$cTipe] = 'booking';
        }
        if (in_array('booking_id', $cols, true)) {
            $data['booking_id'] = $bookingId;
        }
        if (($cBaca = ba_pilih_kolom($cols, ['dibaca', 'is_read'])) !== null) {
            $data[$cBaca] = 0;
        }

        if (count($data) < 2) {
            return;
        }

        $kolomSql = implode(', ', array_map(static fn($k) => "`$k`", array_keys($data)));
        $phSql    = implode(', ', array_fill(0, count($data), '?'));
        $pdo->prepare("INSERT INTO notifications ($kolomSql) VALUES ($phSql)")->execute(array_values($data));
    } catch (PDOException $ex) {
        // Kegagalan notifikasi tidak membatalkan perubahan booking utama
    }
}

// ===== PROTEKSI AKSES =====
if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

$adminRole = (string) ($_SESSION['admin_role'] ?? 'admin');
if (!in_array($adminRole, ['superadmin', 'admin'], true)) {
    setNotifBooking('error', 'Halaman Booking Masuk hanya dapat diakses oleh Admin dan Super Admin.');
    header('Location: ../../frontend/admin/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirect = ba_build_redirect($baseRedirect, $_POST);

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    setNotifBooking('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

$statusOpsi = ba_status_opsi($pdo);
$aksi       = trim((string) ($_POST['aksi'] ?? ''));

try {
    switch ($aksi) {
        // ===== TERIMA BOOKING / UBAH STATUS, MEKANIK & BIAYA =====
        case 'terima_booking':
        case 'ubah_status':
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            if ($bookingId <= 0) {
                setNotifBooking('error', 'ID booking tidak valid.');
                break;
            }

            $stmtRow = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
            $stmtRow->execute([$bookingId]);
            $row = $stmtRow->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                setNotifBooking('error', 'Data booking tidak ditemukan.');
                break;
            }

            $rawStatus   = trim((string) ($_POST['status_baru'] ?? ''));
            $fallback    = $aksi === 'terima_booking' ? ['Dikonfirmasi', 'Dikerjakan'] : [];
            $statusFinal = ba_cocok_status($statusOpsi, $rawStatus, $fallback);
            if ($statusFinal === null) {
                setNotifBooking('error', 'Status pengerjaan tidak valid.');
                break;
            }

            $mekanik = trim((string) ($_POST['nama_mekanik'] ?? ''));
            if (mb_strlen($mekanik) > 80) {
                setNotifBooking('error', 'Nama mekanik maksimal 80 karakter.');
                break;
            }

            $cekEst = ba_validasi_rupiah((string) ($_POST['estimasi_harga'] ?? '0'), 'Estimasi harga');
            if (!$cekEst['ok']) {
                setNotifBooking('error', $cekEst['error']);
                break;
            }

            $cekTam = ba_validasi_rupiah((string) ($_POST['biaya_tambahan'] ?? '0'), 'Biaya tambahan');
            if (!$cekTam['ok']) {
                setNotifBooking('error', $cekTam['error']);
                break;
            }

            $catatan = trim((string) ($_POST['catatan_mekanik'] ?? ''));
            if (mb_strlen($catatan) > 2000) {
                setNotifBooking('error', 'Catatan maksimal 2.000 karakter.');
                break;
            }

            $stmtUpd = $pdo->prepare("
                UPDATE bookings
                SET status = ?,
                    nama_mekanik = ?,
                    estimasi_harga = ?,
                    biaya_tambahan = ?,
                    catatan_mekanik = ?
                WHERE id = ?
            ");
            $stmtUpd->execute([
                $statusFinal,
                $mekanik !== '' ? $mekanik : null,
                $cekEst['nilai'],
                $cekTam['nilai'],
                $catatan !== '' ? $catatan : null,
                $bookingId,
            ]);

            $kodeLabel = (string) $row['kode_booking'];
            $infoMek   = $mekanik !== '' ? " Mekanik: $mekanik." : '';
            ba_kirim_notif(
                $pdo,
                (int) $row['user_id'],
                $bookingId,
                "Update Booking $kodeLabel",
                "Status booking $kodeLabel diperbarui menjadi $statusFinal.$infoMek"
            );

            $pesan = $aksi === 'terima_booking'
                ? "Booking $kodeLabel diterima dan dipindah ke status $statusFinal (cek di Antrean & Servis)."
                : "Booking $kodeLabel diperbarui menjadi $statusFinal.";
            setNotifBooking('ok', $pesan);
            break;

        // ===== JADWAL ULANG TANGGAL & JAM =====
        case 'jadwal_ulang':
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            if ($bookingId <= 0) {
                setNotifBooking('error', 'ID booking tidak valid.');
                break;
            }

            $stmtRow = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
            $stmtRow->execute([$bookingId]);
            $row = $stmtRow->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                setNotifBooking('error', 'Data booking tidak ditemukan.');
                break;
            }

            $cekTgl = ba_validasi_tanggal((string) ($_POST['tanggal_baru'] ?? ''));
            if (!$cekTgl['ok']) {
                setNotifBooking('error', $cekTgl['error']);
                break;
            }

            $cekJam = ba_validasi_jam((string) ($_POST['jam_baru'] ?? ''));
            if (!$cekJam['ok']) {
                setNotifBooking('error', $cekJam['error']);
                break;
            }

            $catatanInput = trim((string) ($_POST['catatan_mekanik'] ?? ''));
            if (mb_strlen($catatanInput) > 500) {
                setNotifBooking('error', 'Alasan jadwal ulang maksimal 500 karakter.');
                break;
            }

            $prefix      = '[Jadwal ulang ' . date('d/m') . ']';
            $catatanBaru = $catatanInput !== ''
                ? ba_gabung_catatan($row['catatan_mekanik'] ?? null, $catatanInput, $prefix)
                : ($row['catatan_mekanik'] ?? null);

            $pdo->prepare('UPDATE bookings SET tanggal = ?, jam = ?, catatan_mekanik = ? WHERE id = ?')
                ->execute([$cekTgl['nilai'], $cekJam['nilai'], $catatanBaru, $bookingId]);

            $bentrok   = ba_hitung_bentrok($pdo, $cekTgl['nilai'], $cekJam['nilai'], $bookingId);
            $kodeLabel = (string) $row['kode_booking'];

            ba_kirim_notif(
                $pdo,
                (int) $row['user_id'],
                $bookingId,
                "Jadwal Ulang $kodeLabel",
                "Jadwal booking $kodeLabel dipindahkan ke {$cekTgl['nilai']} pukul {$cekJam['nilai']}."
            );

            $infoBentrok = $bentrok > 0 ? " Perhatian: ada $bentrok booking aktif lain pada slot tersebut." : '';
            setNotifBooking('ok', "Jadwal $kodeLabel dipindahkan ke {$cekTgl['nilai']} pukul {$cekJam['nilai']}.$infoBentrok");
            break;

        // ===== BATALKAN BOOKING =====
        case 'batalkan_booking':
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            if ($bookingId <= 0) {
                setNotifBooking('error', 'ID booking tidak valid.');
                break;
            }

            $stmtRow = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1');
            $stmtRow->execute([$bookingId]);
            $row = $stmtRow->fetch(PDO::FETCH_ASSOC);
            if (!$row) {
                setNotifBooking('error', 'Data booking tidak ditemukan.');
                break;
            }

            $statusBatal = ba_cocok_status($statusOpsi, 'Dibatalkan', ['Batal', 'Ditolak']);
            if ($statusBatal === null) {
                setNotifBooking('error', 'Status Dibatalkan tidak ditemukan pada enum tabel bookings.');
                break;
            }

            $alasan = trim((string) ($_POST['alasan_batal'] ?? ''));
            if (mb_strlen($alasan) > 500) {
                setNotifBooking('error', 'Alasan pembatalan maksimal 500 karakter.');
                break;
            }

            $catatanFinal = $alasan !== ''
                ? ba_gabung_catatan($row['catatan_mekanik'] ?? null, $alasan, '[Dibatalkan]')
                : ($row['catatan_mekanik'] ?? null);

            $pdo->prepare('UPDATE bookings SET status = ?, catatan_mekanik = ? WHERE id = ?')
                ->execute([$statusBatal, $catatanFinal, $bookingId]);

            $kodeLabel  = (string) $row['kode_booking'];
            $infoAlasan = $alasan !== '' ? " Alasan: $alasan" : '';
            ba_kirim_notif(
                $pdo,
                (int) $row['user_id'],
                $bookingId,
                "Booking $kodeLabel Dibatalkan",
                "Booking servis $kodeLabel telah dibatalkan oleh admin.$infoAlasan"
            );

            setNotifBooking('ok', "Booking $kodeLabel berhasil dibatalkan.");
            break;

        // ===== TAMBAH BOOKING MANUAL (TERHUBUNG KE USERS & MOTORS) =====
        case 'tambah_booking':
            $userId  = (int) ($_POST['user_id'] ?? 0);
            $motorId = (int) ($_POST['motor_id'] ?? 0);
            if ($userId <= 0 || $motorId <= 0) {
                setNotifBooking('error', 'Pelanggan dan unit motor wajib dipilih dari data terdaftar.');
                break;
            }

            $stmtU = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $stmtU->execute([$userId]);
            if (!$stmtU->fetchColumn()) {
                setNotifBooking('error', 'Pelanggan yang dipilih tidak ditemukan.');
                break;
            }

            $motorCols = array_column(ba_tabel_kolom($pdo, 'motors'), 'Field');
            $mUserCol  = ba_pilih_kolom($motorCols, ['user_id', 'pelanggan_id', 'id_user']);
            if ($mUserCol !== null) {
                $stmtM = $pdo->prepare("SELECT id FROM motors WHERE id = ? AND `$mUserCol` = ? LIMIT 1");
                $stmtM->execute([$motorId, $userId]);
            } else {
                $stmtM = $pdo->prepare('SELECT id FROM motors WHERE id = ? LIMIT 1');
                $stmtM->execute([$motorId]);
            }
            if (!$stmtM->fetchColumn()) {
                setNotifBooking('error', 'Unit motor tidak ditemukan atau bukan milik pelanggan tersebut.');
                break;
            }

            $layanan = trim((string) ($_POST['layanan'] ?? ''));
            if ($layanan === '') {
                setNotifBooking('error', 'Jenis layanan wajib diisi.');
                break;
            }

            $cekTgl = ba_validasi_tanggal((string) ($_POST['tanggal'] ?? ''));
            if (!$cekTgl['ok']) {
                setNotifBooking('error', $cekTgl['error']);
                break;
            }

            $cekJam = ba_validasi_jam((string) ($_POST['jam'] ?? ''));
            if (!$cekJam['ok']) {
                setNotifBooking('error', $cekJam['error']);
                break;
            }

            $cekEst = ba_validasi_rupiah((string) ($_POST['estimasi_harga'] ?? '0'), 'Estimasi harga');
            if (!$cekEst['ok']) {
                setNotifBooking('error', $cekEst['error']);
                break;
            }

            $cekTam = ba_validasi_rupiah((string) ($_POST['biaya_tambahan'] ?? '0'), 'Biaya tambahan');
            if (!$cekTam['ok']) {
                setNotifBooking('error', $cekTam['error']);
                break;
            }

            $keluhan = trim((string) ($_POST['keluhan'] ?? ''));
            if (mb_strlen($keluhan) > 500) {
                setNotifBooking('error', 'Keluhan maksimal 500 karakter.');
                break;
            }

            $mekanik = trim((string) ($_POST['nama_mekanik'] ?? ''));
            if (mb_strlen($mekanik) > 80) {
                setNotifBooking('error', 'Nama mekanik maksimal 80 karakter.');
                break;
            }

            $catatan = trim((string) ($_POST['catatan_mekanik'] ?? ''));
            if (mb_strlen($catatan) > 2000) {
                setNotifBooking('error', 'Catatan maksimal 2.000 karakter.');
                break;
            }

            $statusRaw   = trim((string) ($_POST['status'] ?? 'Menunggu'));
            $statusFinal = ba_cocok_status($statusOpsi, $statusRaw, ['Menunggu']);
            if ($statusFinal === null || strcasecmp($statusFinal, 'Dibatalkan') === 0 || strcasecmp($statusFinal, 'Selesai') === 0) {
                $statusFinal = ba_cocok_status($statusOpsi, 'Menunggu') ?? $statusOpsi[0];
            }

            $kodeBaru = ba_generate_kode($pdo, $cekTgl['nilai']);
            $bentrok  = ba_hitung_bentrok($pdo, $cekTgl['nilai'], $cekJam['nilai']);

            $stmtIns = $pdo->prepare("
                INSERT INTO bookings
                  (kode_booking, user_id, motor_id, layanan, estimasi_harga, biaya_tambahan, tanggal, jam, keluhan, status, nama_mekanik, catatan_mekanik)
                VALUES
                  (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");
            $stmtIns->execute([
                $kodeBaru,
                $userId,
                $motorId,
                $layanan,
                $cekEst['nilai'],
                $cekTam['nilai'],
                $cekTgl['nilai'],
                $cekJam['nilai'],
                $keluhan !== '' ? $keluhan : null,
                $statusFinal,
                $mekanik !== '' ? $mekanik : null,
                $catatan !== '' ? $catatan : null,
            ]);

            $infoBentrok = $bentrok > 0 ? " Perhatian: slot ini sekarang berisi " . ($bentrok + 1) . " booking aktif." : '';
            setNotifBooking('ok', "Booking manual $kodeBaru berhasil ditambahkan.$infoBentrok");
            break;

        // ===== HAPUS BOOKING =====
        case 'hapus_booking':
            $bookingId = (int) ($_POST['booking_id'] ?? 0);
            if ($bookingId <= 0) {
                setNotifBooking('error', 'ID booking tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT kode_booking FROM bookings WHERE id = ? LIMIT 1');
            $stmtCek->execute([$bookingId]);
            $kodeLabel = $stmtCek->fetchColumn();
            if (!$kodeLabel) {
                setNotifBooking('error', 'Data booking tidak ditemukan.');
                break;
            }

            $pdo->prepare('DELETE FROM bookings WHERE id = ?')->execute([$bookingId]);
            setNotifBooking('ok', "Booking $kodeLabel berhasil dihapus.");
            break;

        default:
            setNotifBooking('error', 'Aksi booking tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ((string) $ex->getCode() === '23000') {
        setNotifBooking('error', 'Gagal memproses data karena booking sudah terhubung dengan nota/invoice atau terjadi duplikasi kode. Batalkan booking sebagai alternatif.');
    } else {
        setNotifBooking('error', 'Terjadi kesalahan saat memperbarui data booking di database.');
    }
}

header("Location: $redirect");
exit;