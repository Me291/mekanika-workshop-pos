<?php
// backend/config/pelanggan.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/pelanggan.php';

function setNotifPelanggan(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function motorPunyaKolomTahun(PDO $pdo): bool
{
    static $ada = null;
    if ($ada === null) {
        $stmt = $pdo->query("SHOW COLUMNS FROM motors LIKE 'tahun'");
        $ada  = (bool) $stmt->fetch(PDO::FETCH_ASSOC);
    }
    return $ada;
}

function buildPelangganRedirect(string $baseUrl, array $input): string
{
    $params = [];

    $tabAllowed = ['semua', 'punya_motor', 'tanpa_motor', 'pengingat'];
    $tab        = trim((string) ($input['return_tab'] ?? ''));
    if ($tab !== '' && $tab !== 'semua' && in_array($tab, $tabAllowed, true)) {
        $params['tab'] = $tab;
    }

    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }

    $sortAllowed = ['terbaru', 'nama', 'booking', 'belanja'];
    $sort        = trim((string) ($input['return_sort'] ?? ''));
    if ($sort !== '' && $sort !== 'terbaru' && in_array($sort, $sortAllowed, true)) {
        $params['sort'] = $sort;
    }

    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    $id = (int) ($input['return_id'] ?? 0);
    if ($id > 0) {
        $params['id'] = $id;
    }

    if (!$params) {
        return $baseUrl;
    }

    return $baseUrl . '?' . http_build_query($params);
}

function normalisasiWhatsapp(string $input): string
{
    $nomor = preg_replace('/\D+/', '', $input);
    if ($nomor === null) {
        return '';
    }
    if (substr($nomor, 0, 2) === '62') {
        $nomor = '0' . substr($nomor, 2);
    }
    return $nomor;
}

function normalisasiPlat(string $input): string
{
    $plat = strtoupper(trim($input));
    $plat = preg_replace('/\s+/', ' ', $plat);
    return $plat ?? '';
}

function validasiTanggalServis(?string $input): array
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

function validasiDataMotor(array $src, string $prefix = '', bool $pakaiTahun = false): array
{
    $merk     = trim((string) ($src[$prefix . 'merk'] ?? ''));
    $tipe     = trim((string) ($src[$prefix . 'tipe'] ?? ''));
    $tahunRaw = trim((string) ($src[$prefix . 'tahun'] ?? ''));
    $plat     = normalisasiPlat((string) ($src[$prefix . 'plat_nomor'] ?? ''));
    $odoRaw   = trim((string) ($src[$prefix . 'odometer'] ?? '0'));
    $cekTgl   = validasiTanggalServis($src[$prefix . 'servis_terakhir'] ?? '');

    if ($merk === '' || mb_strlen($merk) > 30) {
        return ['ok' => false, 'error' => 'Merk motor wajib diisi (maksimal 30 karakter).', 'data' => null];
    }
    if ($tipe === '' || mb_strlen($tipe) > 40) {
        return ['ok' => false, 'error' => 'Tipe motor wajib diisi (maksimal 40 karakter).', 'data' => null];
    }
    if ($plat === '' || mb_strlen($plat) > 12) {
        return ['ok' => false, 'error' => 'Plat nomor wajib diisi (maksimal 12 karakter).', 'data' => null];
    }

    $tahun = null;
    if ($pakaiTahun && $tahunRaw !== '') {
        $tahunMax = (int) date('Y') + 1;
        if (!ctype_digit($tahunRaw) || (int) $tahunRaw < 1980 || (int) $tahunRaw > $tahunMax) {
            return ['ok' => false, 'error' => "Tahun motor harus berupa angka antara 1980 sampai $tahunMax.", 'data' => null];
        }
        $tahun = (int) $tahunRaw;
    }

    if ($odoRaw === '') {
        $odoRaw = '0';
    }
    if (!ctype_digit($odoRaw) || (int) $odoRaw > 999999) {
        return ['ok' => false, 'error' => 'Odometer harus berupa angka bulat 0 sampai 999.999 km.', 'data' => null];
    }

    if (!$cekTgl['ok']) {
        return ['ok' => false, 'error' => 'Format tanggal servis terakhir tidak valid.', 'data' => null];
    }

    return [
        'ok'    => true,
        'error' => '',
        'data'  => [
            'merk'            => $merk,
            'tipe'            => $tipe,
            'tahun'           => $tahun,
            'plat_nomor'      => $plat,
            'odometer'        => (int) $odoRaw,
            'servis_terakhir' => $cekTgl['nilai'],
        ],
    ];
}

if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirect = buildPelangganRedirect($baseRedirect, $_POST);

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    setNotifPelanggan('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

$aksi = trim((string) ($_POST['aksi'] ?? ''));

try {
    $punyaTahun = motorPunyaKolomTahun($pdo);

    switch ($aksi) {
        // ===== TAMBAH PELANGGAN BARU (+ OPSIONAL 1 MOTOR) =====
        case 'tambah_pelanggan':
            $nama        = trim((string) ($_POST['nama'] ?? ''));
            $whatsapp    = normalisasiWhatsapp((string) ($_POST['whatsapp'] ?? ''));
            $email       = trim((string) ($_POST['email'] ?? ''));
            $alamat      = trim((string) ($_POST['alamat'] ?? ''));
            $passwordRaw = (string) ($_POST['password'] ?? '');
            $tambahMotor = !empty($_POST['ada_motor_awal']);

            if ($nama === '' || mb_strlen($nama) > 100) {
                setNotifPelanggan('error', 'Nama pelanggan wajib diisi (maksimal 100 karakter).');
                break;
            }
            if ($whatsapp === '' || strlen($whatsapp) < 9 || strlen($whatsapp) > 15) {
                setNotifPelanggan('error', 'Nomor WhatsApp harus berupa angka 9 sampai 15 digit.');
                break;
            }
            if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120)) {
                setNotifPelanggan('error', 'Format alamat email tidak valid atau melebihi 120 karakter.');
                break;
            }
            if (mb_strlen($alamat) > 255) {
                setNotifPelanggan('error', 'Alamat maksimal 255 karakter.');
                break;
            }
            if ($passwordRaw !== '' && strlen($passwordRaw) < 6) {
                setNotifPelanggan('error', 'Kata sandi awal minimal 6 karakter.');
                break;
            }

            $motorAwal = null;
            if ($tambahMotor) {
                $cekMotor = validasiDataMotor($_POST, 'motor_', $punyaTahun);
                if (!$cekMotor['ok']) {
                    setNotifPelanggan('error', $cekMotor['error']);
                    break;
                }
                $motorAwal = $cekMotor['data'];
            }

            // Pastikan WhatsApp belum terdaftar
            $stmtCekWa = $pdo->prepare('SELECT id FROM users WHERE whatsapp = ? LIMIT 1');
            $stmtCekWa->execute([$whatsapp]);
            if ($stmtCekWa->fetchColumn()) {
                setNotifPelanggan('error', "Nomor WhatsApp $whatsapp sudah terdaftar pada akun lain.");
                break;
            }

            $sandiSementara = '';
            if ($passwordRaw !== '') {
                $hash = password_hash($passwordRaw, PASSWORD_DEFAULT);
            } else {
                $sandiSementara = 'mk' . substr(bin2hex(random_bytes(4)), 0, 6);
                $hash           = password_hash($sandiSementara, PASSWORD_DEFAULT);
            }

            $pdo->beginTransaction();

            $stmtIns = $pdo->prepare('
                INSERT INTO users (nama, whatsapp, email, alamat, plat_nomor, password_hash)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmtIns->execute([
                $nama,
                $whatsapp,
                $email !== '' ? $email : null,
                $alamat !== '' ? $alamat : null,
                $motorAwal !== null ? $motorAwal['plat_nomor'] : null,
                $hash,
            ]);

            $userBaruId = (int) $pdo->lastInsertId();

            if ($motorAwal !== null) {
                if ($punyaTahun) {
                    $stmtM = $pdo->prepare('
                        INSERT INTO motors (user_id, merk, tipe, tahun, plat_nomor, odometer, servis_terakhir)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ');
                    $stmtM->execute([
                        $userBaruId,
                        $motorAwal['merk'],
                        $motorAwal['tipe'],
                        $motorAwal['tahun'],
                        $motorAwal['plat_nomor'],
                        $motorAwal['odometer'],
                        $motorAwal['servis_terakhir'],
                    ]);
                } else {
                    $stmtM = $pdo->prepare('
                        INSERT INTO motors (user_id, merk, tipe, plat_nomor, odometer, servis_terakhir)
                        VALUES (?, ?, ?, ?, ?, ?)
                    ');
                    $stmtM->execute([
                        $userBaruId,
                        $motorAwal['merk'],
                        $motorAwal['tipe'],
                        $motorAwal['plat_nomor'],
                        $motorAwal['odometer'],
                        $motorAwal['servis_terakhir'],
                    ]);
                }
            }

            $pdo->commit();

            $pesanOk = "Pelanggan $nama berhasil ditambahkan.";
            if ($sandiSementara !== '') {
                $pesanOk .= " Kata sandi sementara: $sandiSementara";
            }
            setNotifPelanggan('ok', $pesanOk);
            $redirect = buildPelangganRedirect($baseRedirect, array_merge($_POST, ['return_id' => $userBaruId]));
            break;

        // ===== EDIT DATA PELANGGAN =====
        case 'edit_pelanggan':
            $userId      = (int) ($_POST['user_id'] ?? 0);
            $nama        = trim((string) ($_POST['nama'] ?? ''));
            $whatsapp    = normalisasiWhatsapp((string) ($_POST['whatsapp'] ?? ''));
            $email       = trim((string) ($_POST['email'] ?? ''));
            $alamat      = trim((string) ($_POST['alamat'] ?? ''));
            $passwordNew = (string) ($_POST['password_baru'] ?? '');

            if ($userId <= 0) {
                setNotifPelanggan('error', 'ID pelanggan tidak valid.');
                break;
            }
            if ($nama === '' || mb_strlen($nama) > 100) {
                setNotifPelanggan('error', 'Nama pelanggan wajib diisi (maksimal 100 karakter).');
                break;
            }
            if ($whatsapp === '' || strlen($whatsapp) < 9 || strlen($whatsapp) > 15) {
                setNotifPelanggan('error', 'Nomor WhatsApp harus berupa angka 9 sampai 15 digit.');
                break;
            }
            if ($email !== '' && (!filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 120)) {
                setNotifPelanggan('error', 'Format alamat email tidak valid atau melebihi 120 karakter.');
                break;
            }
            if (mb_strlen($alamat) > 255) {
                setNotifPelanggan('error', 'Alamat maksimal 255 karakter.');
                break;
            }
            if ($passwordNew !== '' && strlen($passwordNew) < 6) {
                setNotifPelanggan('error', 'Kata sandi baru minimal 6 karakter.');
                break;
            }

            $stmtCekUser = $pdo->prepare('SELECT id FROM users WHERE id = ? LIMIT 1');
            $stmtCekUser->execute([$userId]);
            if (!$stmtCekUser->fetchColumn()) {
                setNotifPelanggan('error', 'Data pelanggan tidak ditemukan.');
                break;
            }

            $stmtDuplikat = $pdo->prepare('SELECT id FROM users WHERE whatsapp = ? AND id <> ? LIMIT 1');
            $stmtDuplikat->execute([$whatsapp, $userId]);
            if ($stmtDuplikat->fetchColumn()) {
                setNotifPelanggan('error', "Nomor WhatsApp $whatsapp sudah digunakan akun lain.");
                break;
            }

            if ($passwordNew !== '') {
                $hashNew = password_hash($passwordNew, PASSWORD_DEFAULT);
                $stmtUpd = $pdo->prepare('
                    UPDATE users
                    SET nama = ?, whatsapp = ?, email = ?, alamat = ?, password_hash = ?
                    WHERE id = ?
                ');
                $stmtUpd->execute([
                    $nama,
                    $whatsapp,
                    $email !== '' ? $email : null,
                    $alamat !== '' ? $alamat : null,
                    $hashNew,
                    $userId,
                ]);
            } else {
                $stmtUpd = $pdo->prepare('
                    UPDATE users
                    SET nama = ?, whatsapp = ?, email = ?, alamat = ?
                    WHERE id = ?
                ');
                $stmtUpd->execute([
                    $nama,
                    $whatsapp,
                    $email !== '' ? $email : null,
                    $alamat !== '' ? $alamat : null,
                    $userId,
                ]);
            }

            setNotifPelanggan('ok', "Data pelanggan $nama berhasil diperbarui.");
            break;

        // ===== HAPUS PELANGGAN (HANYA JIKA BELUM PUNYA BOOKING & NOTA) =====
        case 'hapus_pelanggan':
            $userId = (int) ($_POST['user_id'] ?? 0);
            if ($userId <= 0) {
                setNotifPelanggan('error', 'ID pelanggan tidak valid.');
                break;
            }

            $stmtCekUser = $pdo->prepare('SELECT id, nama FROM users WHERE id = ? LIMIT 1');
            $stmtCekUser->execute([$userId]);
            $pelanggan = $stmtCekUser->fetch(PDO::FETCH_ASSOC);

            if (!$pelanggan) {
                setNotifPelanggan('error', 'Data pelanggan tidak ditemukan.');
                break;
            }

            $stmtJmlB = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE user_id = ?');
            $stmtJmlB->execute([$userId]);
            $jmlB = (int) $stmtJmlB->fetchColumn();

            $stmtJmlI = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE user_id = ?');
            $stmtJmlI->execute([$userId]);
            $jmlI = (int) $stmtJmlI->fetchColumn();

            if ($jmlB > 0 || $jmlI > 0) {
                setNotifPelanggan('error', 'Akun pelanggan tidak dapat dihapus karena masih memiliki riwayat booking atau nota transaksi.');
                break;
            }

            $pdo->beginTransaction();

            $stmtDelMotor = $pdo->prepare('DELETE FROM motors WHERE user_id = ?');
            $stmtDelMotor->execute([$userId]);

            $stmtDelUser = $pdo->prepare('DELETE FROM users WHERE id = ?');
            $stmtDelUser->execute([$userId]);

            $pdo->commit();

            $redirectInput = $_POST;
            if ((int) ($redirectInput['return_id'] ?? 0) === $userId) {
                unset($redirectInput['return_id']);
            }
            $redirect = buildPelangganRedirect($baseRedirect, $redirectInput);

            setNotifPelanggan('ok', 'Akun pelanggan ' . $pelanggan['nama'] . ' berhasil dihapus.');
            break;

        // ===== TAMBAH MOTOR MILIK PELANGGAN =====
        case 'tambah_motor':
            $userId = (int) ($_POST['user_id'] ?? 0);
            if ($userId <= 0) {
                setNotifPelanggan('error', 'ID pelanggan tidak valid.');
                break;
            }

            $stmtCekUser = $pdo->prepare('SELECT id, nama FROM users WHERE id = ? LIMIT 1');
            $stmtCekUser->execute([$userId]);
            $pelanggan = $stmtCekUser->fetch(PDO::FETCH_ASSOC);

            if (!$pelanggan) {
                setNotifPelanggan('error', 'Pelanggan pemilik motor tidak ditemukan.');
                break;
            }

            $cekMotor = validasiDataMotor($_POST, '', $punyaTahun);
            if (!$cekMotor['ok']) {
                setNotifPelanggan('error', $cekMotor['error']);
                break;
            }

            $m = $cekMotor['data'];
            if ($punyaTahun) {
                $stmtInsM = $pdo->prepare('
                    INSERT INTO motors (user_id, merk, tipe, tahun, plat_nomor, odometer, servis_terakhir)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                ');
                $stmtInsM->execute([
                    $userId,
                    $m['merk'],
                    $m['tipe'],
                    $m['tahun'],
                    $m['plat_nomor'],
                    $m['odometer'],
                    $m['servis_terakhir'],
                ]);
            } else {
                $stmtInsM = $pdo->prepare('
                    INSERT INTO motors (user_id, merk, tipe, plat_nomor, odometer, servis_terakhir)
                    VALUES (?, ?, ?, ?, ?, ?)
                ');
                $stmtInsM->execute([
                    $userId,
                    $m['merk'],
                    $m['tipe'],
                    $m['plat_nomor'],
                    $m['odometer'],
                    $m['servis_terakhir'],
                ]);
            }

            setNotifPelanggan('ok', 'Motor ' . $m['merk'] . ' ' . $m['tipe'] . ' (' . $m['plat_nomor'] . ') ditambahkan ke akun ' . $pelanggan['nama'] . '.');
            $redirect = buildPelangganRedirect($baseRedirect, array_merge($_POST, ['return_id' => $userId]));
            break;

        // ===== EDIT DATA MOTOR =====
        case 'edit_motor':
            $motorId = (int) ($_POST['motor_id'] ?? 0);
            $userId  = (int) ($_POST['user_id'] ?? 0);

            if ($motorId <= 0 || $userId <= 0) {
                setNotifPelanggan('error', 'Identitas motor tidak valid.');
                break;
            }

            $stmtCekM = $pdo->prepare('SELECT id FROM motors WHERE id = ? AND user_id = ? LIMIT 1');
            $stmtCekM->execute([$motorId, $userId]);
            if (!$stmtCekM->fetchColumn()) {
                setNotifPelanggan('error', 'Data motor tidak ditemukan.');
                break;
            }

            $cekMotor = validasiDataMotor($_POST, '', $punyaTahun);
            if (!$cekMotor['ok']) {
                setNotifPelanggan('error', $cekMotor['error']);
                break;
            }

            $m = $cekMotor['data'];
            if ($punyaTahun) {
                $stmtUpdM = $pdo->prepare('
                    UPDATE motors
                    SET merk = ?, tipe = ?, tahun = ?, plat_nomor = ?, odometer = ?, servis_terakhir = ?
                    WHERE id = ? AND user_id = ?
                ');
                $stmtUpdM->execute([
                    $m['merk'],
                    $m['tipe'],
                    $m['tahun'],
                    $m['plat_nomor'],
                    $m['odometer'],
                    $m['servis_terakhir'],
                    $motorId,
                    $userId,
                ]);
            } else {
                $stmtUpdM = $pdo->prepare('
                    UPDATE motors
                    SET merk = ?, tipe = ?, plat_nomor = ?, odometer = ?, servis_terakhir = ?
                    WHERE id = ? AND user_id = ?
                ');
                $stmtUpdM->execute([
                    $m['merk'],
                    $m['tipe'],
                    $m['plat_nomor'],
                    $m['odometer'],
                    $m['servis_terakhir'],
                    $motorId,
                    $userId,
                ]);
            }

            setNotifPelanggan('ok', 'Data motor ' . $m['plat_nomor'] . ' berhasil diperbarui.');
            break;

        // ===== HAPUS MOTOR (JIKA BELUM DIPAKAI BOOKING/NOTA) =====
        case 'hapus_motor':
            $motorId = (int) ($_POST['motor_id'] ?? 0);
            $userId  = (int) ($_POST['user_id'] ?? 0);

            if ($motorId <= 0 || $userId <= 0) {
                setNotifPelanggan('error', 'Identitas motor tidak valid.');
                break;
            }

            $stmtCekM = $pdo->prepare('SELECT id, plat_nomor FROM motors WHERE id = ? AND user_id = ? LIMIT 1');
            $stmtCekM->execute([$motorId, $userId]);
            $motor = $stmtCekM->fetch(PDO::FETCH_ASSOC);

            if (!$motor) {
                setNotifPelanggan('error', 'Data motor tidak ditemukan.');
                break;
            }

            $stmtB = $pdo->prepare('SELECT COUNT(*) FROM bookings WHERE motor_id = ?');
            $stmtB->execute([$motorId]);
            $jmlB = (int) $stmtB->fetchColumn();

            $stmtI = $pdo->prepare('SELECT COUNT(*) FROM invoices WHERE motor_id = ?');
            $stmtI->execute([$motorId]);
            $jmlI = (int) $stmtI->fetchColumn();

            if ($jmlB > 0 || $jmlI > 0) {
                setNotifPelanggan('error', 'Motor ' . $motor['plat_nomor'] . ' tidak dapat dihapus karena sudah terhubung ke riwayat booking atau nota.');
                break;
            }

            $stmtDelM = $pdo->prepare('DELETE FROM motors WHERE id = ? AND user_id = ?');
            $stmtDelM->execute([$motorId, $userId]);

            setNotifPelanggan('ok', 'Motor ' . $motor['plat_nomor'] . ' berhasil dihapus.');
            break;

        default:
            setNotifPelanggan('error', 'Aksi tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    $kodeSql = (string) $ex->getCode();
    if ($kodeSql === '23000') {
        setNotifPelanggan('error', 'Gagal menyimpan karena nomor WhatsApp duplikat atau data masih terhubung dengan tabel lain.');
    } else {
        setNotifPelanggan('error', 'Terjadi kesalahan saat memperbarui data pelanggan di database.');
    }
}

header("Location: $redirect");
exit;