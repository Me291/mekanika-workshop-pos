<?php
// backend/config/buat_admin.php
// Jalankan SEKALI untuk membuat akun admin pertama, lalu HAPUS file ini.
require_once __DIR__ . '/database.php';

$nama     = 'Admin Mekanika';
$username = 'admin';
$email    = 'admin@mekanika.local';
$password = 'Mekanika#2026'; // Ganti sebelum dijalankan
$role     = 'superadmin';

try {
    $cek = $pdo->prepare('SELECT id FROM admin WHERE username = ? OR email = ? LIMIT 1');
    $cek->execute([$username, $email]);

    if ($cek->fetchColumn()) {
        exit("Akun admin '$username' sudah ada. Silakan hapus file ini.\n");
    }

    $hash = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare('
        INSERT INTO admin (nama, username, email, password, role, aktif)
        VALUES (?, ?, ?, ?, ?, 1)
    ');
    $stmt->execute([$nama, $username, $email, $hash, $role]);

    echo "Akun admin berhasil dibuat!\n";
    echo "Username : $username\n";
    echo "Email    : $email\n";
    echo "Password : $password\n";
    echo "PENTING  : Segera hapus file backend/config/buat_admin.php.\n";
} catch (PDOException $ex) {
    http_response_code(500);
    echo 'Gagal membuat akun admin: ' . $ex->getMessage();
}