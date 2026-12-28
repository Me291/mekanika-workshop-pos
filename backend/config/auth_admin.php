<?php
// backend/config/auth_admin.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

$loginPage     = '../../frontend/admin/login.php';
$dashboardPage = '../../frontend/admin/dashboard.php';

function setNotifAdmin(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

$aksi = $_POST['aksi'] ?? ($_GET['aksi'] ?? '');

// ===== LOGOUT ADMIN =====
if ($aksi === 'logout') {
    unset(
        $_SESSION['admin_id'],
        $_SESSION['admin_nama'],
        $_SESSION['admin_username'],
        $_SESSION['admin_role']
    );
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
    setNotifAdmin('ok', 'Anda telah keluar dari panel admin.');
    header("Location: $loginPage");
    exit;
}

// ===== LOGIN ADMIN =====
if ($_SERVER['REQUEST_METHOD'] !== 'POST' || $aksi !== 'login_admin') {
    header("Location: $loginPage");
    exit;
}

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    header("Location: $loginPage?error=csrf");
    exit;
}

$identifier = trim((string) ($_POST['username'] ?? ''));
$password   = (string) ($_POST['password'] ?? '');

if ($identifier === '' || $password === '') {
    header("Location: $loginPage?error=lengkap");
    exit;
}

try {
    $stmt = $pdo->prepare('
        SELECT id, nama, username, email, password, role, aktif
        FROM admin
        WHERE username = ? OR email = ?
        LIMIT 1
    ');
    $stmt->execute([$identifier, $identifier]);
    $admin = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$admin || !password_verify($password, (string) $admin['password'])) {
        header("Location: $loginPage?error=gagal");
        exit;
    }

    if ((int) $admin['aktif'] !== 1) {
        header("Location: $loginPage?error=nonaktif");
        exit;
    }

    // Perbarui ID session untuk mencegah session fixation
    session_regenerate_id(true);

    $_SESSION['admin_id']       = (int) $admin['id'];
    $_SESSION['admin_nama']     = (string) $admin['nama'];
    $_SESSION['admin_username'] = (string) $admin['username'];
    $_SESSION['admin_role']     = (string) $admin['role'];
    $_SESSION['csrf']           = bin2hex(random_bytes(32));

    // Catat waktu login terakhir
    $upd = $pdo->prepare('UPDATE admin SET last_login = NOW() WHERE id = ?');
    $upd->execute([(int) $admin['id']]);

    setNotifAdmin('ok', 'Selamat datang, ' . $admin['nama'] . '.');
    header("Location: $dashboardPage");
    exit;
} catch (PDOException $ex) {
    header("Location: $loginPage?error=sistem");
    exit;
}