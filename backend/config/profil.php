<?php
// backend/config/profil.php
session_start();
require_once __DIR__ . '/database.php';

$redirect = '../../frontend/user/profil.php';

function setNotif(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function validasiTanggal(?string $input): array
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

function normalisasiPlat(string $plat): string
{
    $bersih = preg_replace('/\s+/', ' ', trim($plat));
    return mb_strtoupper($bersih ?? '');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $redirect");
    exit;
}

if (empty($_SESSION['user_id'])) {
    header('Location: ../../frontend/user/login.php');
    exit;
}

if (empty($_POST['token']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['token'])) {
    setNotif('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

$userId = (int) $_SESSION['user_id'];
$aksi   = $_POST['aksi'] ?? '';

try {
    switch ($aksi) {
        // ===== UPDATE DATA PROFIL USER =====
        case 'profil':
            $nama    = trim((string) ($_POST['nama'] ?? ''));
            $telepon = trim((string) ($_POST['telepon'] ?? ''));
            $email   = trim((string) ($_POST['email'] ?? ''));
            $alamat  = trim((string) ($_POST['alamat'] ?? ''));

            if ($nama === '' || $telepon === '') {
                setNotif('error', 'Nama lengkap dan nomor WhatsApp wajib diisi.');
                break;
            }
            if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                setNotif('error', 'Format email tidak valid.');
                break;
            }

            $stmt = $pdo->prepare('
                UPDATE users
                SET nama = ?, whatsapp = ?, email = ?, alamat = ?
                WHERE id = ?
            ');
            $stmt->execute([
                $nama,
                $telepon,
                $email !== '' ? $email : null,
                $alamat !== '' ? $alamat : null,
                $userId,
            ]);
            setNotif('ok', 'Data profil berhasil diperbarui.');
            break;

        // ===== CREATE MOTOR =====
        case 'motor':
            $merk   = trim((string) ($_POST['merk'] ?? ''));
            $tipe   = trim((string) ($_POST['tipe'] ?? ''));
            $plat   = normalisasiPlat((string) ($_POST['plat'] ?? ''));
            $kmRaw  = $_POST['km'] ?? '';
            $cekTgl = validasiTanggal($_POST['servis_terakhir'] ?? '');

            if ($merk === '' || $tipe === '' || $plat === '') {
                setNotif('error', 'Merek, tipe, dan plat nomor wajib diisi.');
                break;
            }
            if (!is_numeric($kmRaw) || (int) $kmRaw < 0 || (int) $kmRaw > 999999) {
                setNotif('error', 'Odometer harus berupa angka 0 sampai 999.999 km.');
                break;
            }
            if (!$cekTgl['ok']) {
                setNotif('error', 'Format tanggal servis terakhir tidak valid.');
                break;
            }

            $stmt = $pdo->prepare('
                INSERT INTO motors (user_id, merk, tipe, plat_nomor, odometer, servis_terakhir)
                VALUES (?, ?, ?, ?, ?, ?)
            ');
            $stmt->execute([
                $userId,
                $merk,
                $tipe,
                $plat,
                (int) $kmRaw,
                $cekTgl['nilai'],
            ]);
            setNotif('ok', "Motor $merk $tipe ($plat) berhasil ditambahkan.");
            break;

        // ===== UPDATE MOTOR =====
        case 'edit_motor':
            $motorId = (int) ($_POST['motor_id'] ?? 0);
            $merk    = trim((string) ($_POST['merk'] ?? ''));
            $tipe    = trim((string) ($_POST['tipe'] ?? ''));
            $plat    = normalisasiPlat((string) ($_POST['plat'] ?? ''));
            $kmRaw   = $_POST['km'] ?? '';
            $cekTgl  = validasiTanggal($_POST['servis_terakhir'] ?? '');

            if ($motorId <= 0) {
                setNotif('error', 'ID motor tidak valid.');
                break;
            }
            if ($merk === '' || $tipe === '' || $plat === '') {
                setNotif('error', 'Merek, tipe, dan plat nomor wajib diisi.');
                break;
            }
            if (!is_numeric($kmRaw) || (int) $kmRaw < 0 || (int) $kmRaw > 999999) {
                setNotif('error', 'Odometer harus berupa angka 0 sampai 999.999 km.');
                break;
            }
            if (!$cekTgl['ok']) {
                setNotif('error', 'Format tanggal servis terakhir tidak valid.');
                break;
            }

            // Pastikan motor benar-benar milik user yang sedang login
            $cek = $pdo->prepare('SELECT id FROM motors WHERE id = ? AND user_id = ? LIMIT 1');
            $cek->execute([$motorId, $userId]);
            if (!$cek->fetchColumn()) {
                setNotif('error', 'Data motor tidak ditemukan pada akun Anda.');
                break;
            }

            $stmt = $pdo->prepare('
                UPDATE motors
                SET merk = ?, tipe = ?, plat_nomor = ?, odometer = ?, servis_terakhir = ?
                WHERE id = ? AND user_id = ?
            ');
            $stmt->execute([
                $merk,
                $tipe,
                $plat,
                (int) $kmRaw,
                $cekTgl['nilai'],
                $motorId,
                $userId,
            ]);
            setNotif('ok', "Perubahan pada motor $merk $tipe berhasil disimpan.");
            break;

        // ===== DELETE MOTOR =====
        case 'hapus_motor':
            $motorId = (int) ($_POST['motor_id'] ?? 0);
            if ($motorId <= 0) {
                setNotif('error', 'ID motor tidak valid.');
                break;
            }

            $stmt = $pdo->prepare('DELETE FROM motors WHERE id = ? AND user_id = ?');
            $stmt->execute([$motorId, $userId]);

            if ($stmt->rowCount() > 0) {
                setNotif('ok', 'Data motor berhasil dihapus.');
            } else {
                setNotif('error', 'Data motor tidak ditemukan pada akun Anda.');
            }
            break;

        default:
            setNotif('error', 'Aksi tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($ex->getCode() === '23000') {
        if ($aksi === 'hapus_motor') {
            setNotif('error', 'Motor tidak dapat dihapus karena masih terhubung dengan data booking atau nota.');
        } elseif ($aksi === 'profil') {
            setNotif('error', 'Nomor WhatsApp atau email sudah digunakan oleh akun lain.');
        } else {
            setNotif('error', 'Plat nomor atau data motor bentrok dengan catatan yang sudah ada.');
        }
    } else {
        setNotif('error', 'Terjadi kesalahan saat menyimpan ke database.');
    }
}

header("Location: $redirect");
exit;