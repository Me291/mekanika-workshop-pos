<?php
// backend/auth.php
session_start();
require_once __DIR__ . '/../shared/database.php';

// Hanya terima POST untuk daftar & login (logout boleh GET/POST)
$aksi = $_POST['aksi'] ?? $_GET['aksi'] ?? '';

// --------------------------------------------------
// AKSI: LOGOUT
// --------------------------------------------------
if ($aksi === 'logout') {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();

    // Opsional: nyalakan session baru sebentar untuk pop-up Android di login.php
    session_start();
    $_SESSION['notif_android'] = [
        'pesan' => 'Anda telah berhasil keluar.'
    ];

    header('Location: ../../frontend/user/login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: ../../frontend/user/login.php');
    exit;
}

// Helper redirect sesuai halaman asal
$kembali = ($aksi === 'daftar') ? '../../frontend/user/daftar.php' : '../../frontend/user/login.php';

// 1. Validasi token CSRF (dipakai bersama oleh daftar & login)
$csrf = $_POST['csrf'] ?? '';
if (empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $csrf)) {
    header("Location: $kembali?error=gagal");
    exit;
}

// --------------------------------------------------
// AKSI: DAFTAR
// --------------------------------------------------
if ($aksi === 'daftar') {
    $nama       = trim($_POST['nama'] ?? '');
    $waRaw      = trim($_POST['whatsapp'] ?? '');
    $plat       = strtoupper(trim($_POST['plat'] ?? ''));
    $password   = $_POST['password'] ?? '';
    $konfirmasi = $_POST['konfirmasi'] ?? '';

    if ($nama === '' || $waRaw === '' || $password === '' || $konfirmasi === '') {
        header("Location: $kembali?error=lengkap");
        exit;
    }

    if (mb_strlen($nama) > 100 || mb_strlen($plat) > 12 || !preg_match('/^(\+62|62|0)8[0-9]{7,12}$/', $waRaw)) {
        header("Location: $kembali?error=gagal");
        exit;
    }

    if (strlen($password) < 8 || $password !== $konfirmasi) {
        header("Location: $kembali?error=gagal");
        exit;
    }

    $whatsapp = preg_replace('/^(\+62|62)/', '0', $waRaw);

    // Cek duplikasi WA
    $cek = $pdo->prepare('SELECT id FROM users WHERE whatsapp = ? LIMIT 1');
    $cek->execute([$whatsapp]);
    if ($cek->fetch()) {
        header("Location: $kembali?error=ada");
        exit;
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare(
        'INSERT INTO users (nama, whatsapp, plat_nomor, password_hash) VALUES (?, ?, ?, ?)'
    );
    $stmt->execute([$nama, $whatsapp, $plat !== '' ? $plat : null, $hash]);

    unset($_SESSION['csrf']);
    $_SESSION['notif_android'] = [
        'pesan' => 'Pendaftaran berhasil! Silakan masuk.'
    ];

    header('Location: ../../frontend/user/login.php');
    exit;
}

// --------------------------------------------------
// AKSI: LOGIN
// --------------------------------------------------
if ($aksi === 'login') {
    $waRaw    = trim($_POST['whatsapp'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($waRaw === '' || $password === '') {
        header("Location: $kembali?error=lengkap");
        exit;
    }

    $whatsapp = preg_replace('/^(\+62|62)/', '0', $waRaw);

    $stmt = $pdo->prepare('SELECT id, nama, whatsapp, password_hash FROM users WHERE whatsapp = ? LIMIT 1');
    $stmt->execute([$whatsapp]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        header("Location: $kembali?error=gagal");
        exit;
    }

    session_regenerate_id(true);
    unset($_SESSION['csrf']);

    $_SESSION['user_id']  = $user['id'];
    $_SESSION['nama']     = $user['nama'];
    $_SESSION['whatsapp'] = $user['whatsapp'];

    $_SESSION['notif_android'] = [
        'pesan' => 'Login berhasil! Selamat datang, ' . $user['nama'] . '.'
    ];

    header('Location: ../../frontend/user/dashboard.php');
    exit;
}

// Jika aksi tidak dikenali
header('Location: ../../frontend/user/login.php');
exit;