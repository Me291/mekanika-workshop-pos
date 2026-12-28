<?php
// frontend/admin/partials/sidebar.php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Proteksi otomatis untuk semua halaman admin yang meng-include file ini
if (empty($_SESSION['admin_id'])) {
    header('Location: login.php?error=akses');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../../backend/config/database.php';

// ===== HELPER BERSAMA (TERSEDIA DI SEMUA HALAMAN ADMIN) =====
if (!function_exists('admin_e')) {
    function admin_e($val): string
    {
        return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('admin_rupiah')) {
    function admin_rupiah($angka): string
    {
        return 'Rp' . number_format((float) $angka, 0, ',', '.');
    }
}

if (!function_exists('admin_tgl')) {
    function admin_tgl($tgl): string
    {
        if (empty($tgl)) {
            return '-';
        }
        $ts = strtotime((string) $tgl);
        if (!$ts) {
            return '-';
        }
        $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
        return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}

if (!function_exists('admin_tgl_panjang')) {
    function admin_tgl_panjang($tgl): string
    {
        $ts = strtotime((string) $tgl);
        if (!$ts) {
            return '-';
        }
        $hari  = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
        $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
        return $hari[(int) date('w', $ts)] . ', ' . date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    }
}

if (!function_exists('admin_status_kelas')) {
    function admin_status_kelas(string $status): string
    {
        $peta = [
            'Selesai'            => 'bg-[var(--ok-bg)] text-[var(--ok-text)]',
            'Dikerjakan'         => 'bg-[var(--accent-soft)] text-[var(--accent-text)]',
            'Menunggu Sparepart' => 'bg-[var(--warn-bg)] text-[var(--warn-text)]',
            'Dibatalkan'         => 'bg-[var(--danger-bg)] text-[var(--danger-text)]',
        ];
        return $peta[$status] ?? 'bg-[var(--surface-subtle)] text-[var(--muted)]';
    }
}

if (!function_exists('admin_ikon')) {
    function admin_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
    {
        $paths = [
            'dashboard'   => 'M3 3h7v9H3ZM14 3h7v5h-7ZM14 12h7v9h-7ZM3 16h7v5H3Z',
            'booking'     => 'M8 2v4M16 2v4M5 4h14a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V6a2 2 0 0 1 2-2ZM3 10h18M8 15h3M14 15h2',
            'servis'      => 'M14.7 6.3a1 1 0 0 0 0 1.4l1.6 1.6a1 1 0 0 0 1.4 0l3.77-3.77a6 6 0 0 1-7.94 7.94l-6.91 6.91a2.12 2.12 0 0 1-3-3l6.91-6.91a6 6 0 0 1 7.94-7.94l-3.76 3.76Z',
            'kasir'       => 'M6 2h12a2 2 0 0 1 2 2v16a2 2 0 0 1-2 2H6a2 2 0 0 1-2-2V4a2 2 0 0 1 2-2ZM8 6h8v3H8ZM8 13h2M14 13h2M8 17h2M14 17h2',
            'nota'        => 'M4 2v20l2-1 2 1 2-1 2 1 2-1 2 1 2-1 2 1V2l-2 1-2-1-2 1-2-1-2 1-2-1-2 1ZM8 7h8M8 11h8M8 15h5',
            'pembayaran'  => 'M4 5h16a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V7a2 2 0 0 1 2-2ZM2 10h20M6 15h4',
            'pengeluaran' => 'M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2a1 1 0 0 0-1-1M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4',
            'layanan'     => 'M9 2h6a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1H9a1 1 0 0 1-1-1V3a1 1 0 0 1 1-1ZM8 4H6a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V6a2 2 0 0 0-2-2h-2M9 12h6M9 16h4',
            'sparepart'   => 'M21 8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16Z M3.3 7 12 12l8.7-5M12 22V12',
            'mutasi'      => 'M8 3 4 7l4 4M4 7h16M16 21l4-4-4-4M20 17H4',
            'supplier'    => 'M14 18V6a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2v11a1 1 0 0 0 1 1h2M15 18H9M19 18h2a1 1 0 0 0 1-1v-3.65a1 1 0 0 0-.22-.624l-3.48-4.35A1 1 0 0 0 17.52 8H14M7 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4ZM17 20a2 2 0 1 0 0-4 2 2 0 0 0 0 4Z',
            'pelanggan'   => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM22 21v-2a4 4 0 0 0-3-3.87M16 3.13a4 4 0 0 1 0 7.75',
            'voucher'     => 'M2 9a3 3 0 0 1 0 6v2a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2v-2a3 3 0 0 1 0-6V7a2 2 0 0 0-2-2H4a2 2 0 0 0-2 2ZM13 5v2M13 17v2M13 11v2',
            'pengingat'   => 'M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9M10.3 21a1.94 1.94 0 0 0 3.4 0',
            'ulasan'      => 'M12 2l3.09 6.26L22 9.27l-5 4.87 1.18 6.88L12 17.77l-6.18 3.25L7 14.14 2 9.27l6.91-1.01L12 2Z',
            'mekanik'     => 'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8ZM16 11l2 2 4-4',
            'laporan'     => 'M3 3v18h18M18 17V9M13 17V5M8 17v-3',
            'akun'        => 'M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1ZM9 12l2 2 4-4',
            'pengaturan'  => 'M21 4h-7M10 4H3M21 12h-9M8 12H3M21 20h-5M12 20H3M14 2v4M8 10v4M16 18v4',
            'keluar'      => 'M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9',
            'eksternal'   => 'M15 3h6v6M10 14 21 3M18 13v6a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h6',
            'menu'        => 'M4 6h16M4 12h16M4 18h16',
            'tutup'       => 'M18 6 6 18M6 6l12 12',
            'cek'         => 'm5 12 4 4L19 6',
        ];
        $d = $paths[$nama] ?? '';
        return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . $d . '"/></svg>';
    }
}

if (!function_exists('admin_tabel_kolom')) {
    function admin_tabel_kolom(PDO $pdo, string $tabel): array
    {
        try {
            $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
            $stmt->execute([$tabel]);
            if (!$stmt->fetchColumn()) {
                return [];
            }
            return array_column(
                $pdo->query("SHOW COLUMNS FROM `$tabel`")->fetchAll(PDO::FETCH_ASSOC),
                'Field'
            );
        } catch (PDOException $ex) {
            return [];
        }
    }
}

// ===== DATA IDENTITAS & VARIABEL HALAMAN =====
$pageTitle    = $pageTitle ?? 'Dashboard';
$pageSubtitle = $pageSubtitle ?? '';
$pageActions  = $pageActions ?? '';
$activeMenu   = $activeMenu ?? basename($_SERVER['PHP_SELF'], '.php');

$adminNama = (string) ($_SESSION['admin_nama'] ?? 'Admin');
$adminRole = (string) ($_SESSION['admin_role'] ?? 'admin');

$labelRole = [
    'superadmin' => 'Super Admin',
    'admin'      => 'Admin',
    'mekanik'    => 'Mekanik',
];
$adminRoleLabel = $labelRole[$adminRole] ?? 'Admin';

// Inisial admin (maks 2 huruf)
$kataNama     = preg_split('/\s+/', trim($adminNama));
$adminInisial = '';
foreach (array_slice($kataNama ?: ['A'], 0, 2) as $kata) {
    $adminInisial .= mb_strtoupper(mb_substr($kata, 0, 1));
}
if ($adminInisial === '') {
    $adminInisial = 'A';
}

// ===== BADGE INDIKATOR OTOMATIS DARI DATABASE =====
$badgeAntrean        = 0;
$badgeBookingMenunggu = 0;
$badgeBelumLunas     = 0;
$badgeStokTipis      = 0;

try {
    $stmtBadge = $pdo->query("
        SELECT
            SUM(status IN ('Menunggu', 'Dikerjakan', 'Menunggu Sparepart')) AS total_aktif,
            SUM(status = 'Menunggu') AS total_menunggu
        FROM bookings
    ");
    $rowBadge             = $stmtBadge->fetch(PDO::FETCH_ASSOC) ?: [];
    $badgeAntrean         = (int) ($rowBadge['total_aktif'] ?? 0);
    $badgeBookingMenunggu = (int) ($rowBadge['total_menunggu'] ?? 0);
} catch (PDOException $ex) {
    $badgeAntrean         = 0;
    $badgeBookingMenunggu = 0;
}

// Cek nota/invoice belum lunas (opsional sesuai struktur tabel invoices)
$kolomInv = admin_tabel_kolom($pdo, 'invoices');
if ($kolomInv) {
    $colStInv = null;
    foreach (['status_pembayaran', 'status_bayar', 'status'] as $kandidat) {
        if (in_array($kandidat, $kolomInv, true)) {
            $colStInv = $kandidat;
            break;
        }
    }
    if ($colStInv !== null) {
        try {
            $stmtInv = $pdo->query("
                SELECT COUNT(*)
                FROM invoices
                WHERE LOWER(`$colStInv`) IN ('belum lunas', 'pending', 'menunggu pembayaran', 'dp', 'unpaid')
            ");
            $badgeBelumLunas = (int) $stmtInv->fetchColumn();
        } catch (PDOException $ex) {
            $badgeBelumLunas = 0;
        }
    }
}

// Cek sparepart stok menipis (opsional sesuai struktur tabel spareparts)
$kolomSp = admin_tabel_kolom($pdo, 'spareparts');
if ($kolomSp) {
    $colStok = in_array('stok', $kolomSp, true) ? 'stok' : (in_array('stock', $kolomSp, true) ? 'stock' : null);
    $colMin  = null;
    foreach (['stok_minimum', 'min_stok', 'stok_min', 'batas_minimum'] as $kandidat) {
        if (in_array($kandidat, $kolomSp, true)) {
            $colMin = $kandidat;
            break;
        }
    }
    if ($colStok !== null) {
        try {
            $sqlSp = $colMin !== null
                ? "SELECT COUNT(*) FROM spareparts WHERE `$colStok` <= COALESCE(NULLIF(`$colMin`, 0), 5)"
                : "SELECT COUNT(*) FROM spareparts WHERE `$colStok` <= 5";
            $badgeStokTipis = (int) $pdo->query($sqlSp)->fetchColumn();
        } catch (PDOException $ex) {
            $badgeStokTipis = 0;
        }
    }
}

// Flash notifikasi sekali tampil
$notifAdmin = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);

// ===== DAFTAR SATU SUMBER MENU NAVIGASI ADMIN (BERGRUP) =====
// Catatan: 'roles' kosong/tidak diisi = tampil untuk semua role.
$menuGrupAdmin = [
    [
        'grup'  => 'Utama',
        'items' => [
            ['id' => 'dashboard', 'label' => 'Dashboard',          'href' => 'dashboard.php', 'ikon' => 'dashboard', 'badge' => 0],
            ['id' => 'booking',   'label' => 'Booking Masuk',      'href' => 'booking.php',   'ikon' => 'booking',   'badge' => $badgeBookingMenunggu, 'roles' => ['superadmin', 'admin']],
            ['id' => 'servis',    'label' => 'Antrean & Servis',   'href' => 'servis.php',    'ikon' => 'servis',    'badge' => $badgeAntrean],
        ],
    ],
    [
        'grup'  => 'Transaksi & Kasir',
        'items' => [
            ['id' => 'kasir',       'label' => 'Kasir (POS)',        'href' => 'kasir.php',       'ikon' => 'kasir',       'badge' => 0,                'roles' => ['superadmin', 'admin']],
            ['id' => 'nota',        'label' => 'Nota Digital',       'href' => 'nota.php',        'ikon' => 'nota',        'badge' => $badgeBelumLunas, 'badge_tipe' => 'warn', 'roles' => ['superadmin', 'admin']],
            ['id' => 'pembayaran',  'label' => 'Riwayat Pembayaran', 'href' => 'pembayaran.php',  'ikon' => 'pembayaran',  'badge' => 0,                'roles' => ['superadmin', 'admin']],
            ['id' => 'pengeluaran', 'label' => 'Pengeluaran',        'href' => 'pengeluaran.php', 'ikon' => 'pengeluaran', 'badge' => 0,                'roles' => ['superadmin', 'admin']],
        ],
    ],
    [
        'grup'  => 'Layanan & Inventaris',
        'items' => [
            ['id' => 'layanan',     'label' => 'Layanan & Jasa',    'href' => 'layanan.php',     'ikon' => 'layanan',   'badge' => 0],
            ['id' => 'sparepart',   'label' => 'Sparepart & Stok',  'href' => 'sparepart.php',   'ikon' => 'sparepart', 'badge' => $badgeStokTipis, 'badge_tipe' => 'danger'],
            ['id' => 'mutasi_stok', 'label' => 'Mutasi Stok',       'href' => 'mutasi_stok.php', 'ikon' => 'mutasi',    'badge' => 0, 'roles' => ['superadmin', 'admin']],
            ['id' => 'supplier',    'label' => 'Supplier & Restok', 'href' => 'supplier.php',    'ikon' => 'supplier',  'badge' => 0, 'roles' => ['superadmin', 'admin']],
        ],
    ],
    [
        'grup'  => 'Pelanggan & Promo',
        'items' => [
            ['id' => 'pelanggan', 'label' => 'Pelanggan & Motor', 'href' => 'pelanggan.php', 'ikon' => 'pelanggan', 'badge' => 0],
            ['id' => 'voucher',   'label' => 'Voucher & Promo',   'href' => 'voucher.php',   'ikon' => 'voucher',   'badge' => 0, 'roles' => ['superadmin', 'admin']],
            ['id' => 'pengingat', 'label' => 'Pengingat Servis',  'href' => 'pengingat.php', 'ikon' => 'pengingat', 'badge' => 0, 'roles' => ['superadmin', 'admin']],
            ['id' => 'ulasan',    'label' => 'Ulasan & Feedback', 'href' => 'ulasan.php',    'ikon' => 'ulasan',    'badge' => 0, 'roles' => ['superadmin', 'admin']],
        ],
    ],
    [
        'grup'  => 'Tim & Laporan',
        'items' => [
            ['id' => 'mekanik', 'label' => 'Mekanik & Jadwal', 'href' => 'mekanik.php', 'ikon' => 'mekanik', 'badge' => 0, 'roles' => ['superadmin', 'admin']],
            ['id' => 'laporan', 'label' => 'Laporan Keuangan', 'href' => 'laporan.php', 'ikon' => 'laporan', 'badge' => 0, 'roles' => ['superadmin', 'admin']],
        ],
    ],
    [
        'grup'  => 'Sistem',
        'items' => [
            ['id' => 'akun_admin', 'label' => 'Akun & Hak Akses',   'href' => 'akun_admin.php', 'ikon' => 'akun',       'badge' => 0, 'roles' => ['superadmin', 'admin']],
            ['id' => 'pengaturan', 'label' => 'Pengaturan Bengkel', 'href' => 'pengaturan.php', 'ikon' => 'pengaturan', 'badge' => 0, 'roles' => ['superadmin', 'admin']],
        ],
    ],
];

// Saring berdasarkan role admin & buat daftar datar $menuAdmin untuk kompatibilitas
$menuGrupTampil = [];
$menuAdmin      = [];
foreach ($menuGrupAdmin as $blok) {
    $itemsValid = [];
    foreach ($blok['items'] as $item) {
        if (!empty($item['roles']) && !in_array($adminRole, $item['roles'], true)) {
            continue;
        }
        $itemsValid[] = $item;
        $menuAdmin[]  = $item;
    }
    if ($itemsValid) {
        $menuGrupTampil[] = [
            'grup'  => $blok['grup'],
            'items' => $itemsValid,
        ];
    }
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= admin_e($pageTitle) ?> — Mekanika Admin</title>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&family=Space+Grotesk:wght@600;700&display=swap" rel="stylesheet">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            canvas: 'var(--canvas)',
            surface: 'var(--surface)',
            subtle: 'var(--surface-subtle)',
            ink: 'var(--ink)',
            'ink-soft': 'var(--ink-soft)',
            muted: 'var(--muted)',
            line: 'var(--line)',
            accent: 'var(--accent)',
            'accent-hover': 'var(--accent-hover)',
          },
          fontFamily: {
            display: ['var(--font-display)'],
            sans: ['var(--font-body)'],
          },
        },
      },
    };
  </script>
  <style>
    /* ===== DESIGN TOKENS ===== */
    :root {
      --canvas: #F5F4F0;
      --surface: #FFFFFF;
      --surface-subtle: #ECEAE4;
      --ink: #18181B;
      --ink-soft: #27272A;
      --ink-line: #323238;
      --muted: #52525B;
      --on-dark-muted: #A1A1AA;
      --line: #E0DDD6;
      --accent: #C2410C;
      --accent-hover: #9A3412;
      --accent-soft: #FFEDD5;
      --accent-text: #9A3412;
      --ok-bg: #DCFCE7;
      --ok-text: #166534;
      --warn-bg: #FEF3C7;
      --warn-text: #92400E;
      --danger-bg: #FEE2E2;
      --danger-text: #991B1B;

      --font-display: 'Space Grotesk', system-ui, -apple-system, sans-serif;
      --font-body: 'Inter', system-ui, -apple-system, sans-serif;

      --sidebar-w: 248px;
      --ease: cubic-bezier(0.22, 1, 0.36, 1);
      --dur: 240ms;
    }

    html,
    body {
      overflow-x: clip;
      background-color: var(--canvas);
      color: var(--ink);
      font-family: var(--font-body);
    }

    h1, h2, h3, .num {
      font-family: var(--font-display);
      letter-spacing: -0.02em;
    }

    .num {
      font-variant-numeric: tabular-nums;
    }

    :focus-visible {
      outline: 2px solid var(--accent);
      outline-offset: 2px;
    }

    /* ===== SIDEBAR & MOBILE DRAWER ===== */
    .admin-sidebar {
      width: var(--sidebar-w);
      background-color: var(--ink);
      color: #FFFFFF;
      border-right: 1px solid var(--ink-soft);
      transform: translateX(-100%);
      transition: transform var(--dur) var(--ease);
    }

    .admin-sidebar.terbuka {
      transform: translateX(0);
    }

    @media (min-width: 1024px) {
      .admin-sidebar {
        transform: none;
        transition: none;
      }
    }

    .sidebar-backdrop {
      opacity: 0;
      pointer-events: none;
      transition: opacity var(--dur) var(--ease);
    }

    .sidebar-backdrop.terbuka {
      opacity: 1;
      pointer-events: auto;
    }

    /* Scrollbar tipis gelap untuk daftar menu sidebar */
    .admin-nav-scroll {
      scrollbar-width: thin;
      scrollbar-color: var(--ink-line) transparent;
    }

    .admin-nav-scroll::-webkit-scrollbar {
      width: 5px;
    }

    .admin-nav-scroll::-webkit-scrollbar-track {
      background: transparent;
    }

    .admin-nav-scroll::-webkit-scrollbar-thumb {
      background-color: var(--ink-line);
      border-radius: 999px;
    }

    .admin-nav-scroll::-webkit-scrollbar-thumb:hover {
      background-color: #52525B;
    }

    /* ===== TOAST NOTIFIKASI ===== */
    .admin-toast {
      position: fixed;
      top: 16px;
      left: 50%;
      z-index: 9999;
      display: flex;
      align-items: center;
      gap: 12px;
      min-width: 260px;
      max-width: calc(100% - 32px);
      padding: 11px 16px;
      border-radius: 999px;
      background-color: var(--ink);
      color: #F4F4F5;
      border: 1px solid var(--ink-line);
      font-size: 13px;
      font-weight: 500;
      opacity: 0;
      transform: translate(-50%, -18px);
      transition: transform 280ms var(--ease), opacity 220ms var(--ease);
    }

    .admin-toast.tampil {
      opacity: 1;
      transform: translate(-50%, 0);
    }

    .admin-toast.error {
      background-color: #7F1D1D;
      border-color: #991B1B;
    }

    @media (prefers-reduced-motion: reduce) {
      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important;
      }
    }

    @media print {
      .admin-sidebar,
      .mobile-header,
      .sidebar-backdrop,
      .admin-toast,
      .no-print {
        display: none !important;
      }
      .admin-main {
        padding: 0 !important;
      }
      body {
        background-color: #FFFFFF;
      }
    }
  </style>
</head>

<body class="min-h-screen bg-canvas font-sans text-[13.5px] leading-relaxed text-ink antialiased">

  <?php if ($notifAdmin): ?>
    <?php $isErr = ($notifAdmin['tipe'] ?? 'ok') === 'error'; ?>
    <div id="adminToast" role="status" class="admin-toast <?= $isErr ? 'error' : '' ?>">
      <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-full <?= $isErr ? 'bg-red-500' : 'bg-emerald-500' ?> text-white">
        <?= admin_ikon($isErr ? 'tutup' : 'cek', 'w-3 h-3') ?>
      </span>
      <span class="flex-1"><?= admin_e($notifAdmin['pesan'] ?? '') ?></span>
      <button type="button" id="tutupAdminToast" class="text-[11px] font-semibold text-orange-300 hover:text-orange-200">OK</button>
    </div>
  <?php endif; ?>

  <!-- Backdrop drawer (khusus mobile/tablet) -->
  <div id="sidebarBackdrop" class="sidebar-backdrop fixed inset-0 z-40 bg-black/50 lg:hidden" aria-hidden="true"></div>

  <div class="flex min-h-screen">

    <!-- SIDEBAR TUNGGAL (DESKTOP STICKY + MOBILE DRAWER) -->
    <aside
      id="adminSidebar"
      class="admin-sidebar fixed inset-y-0 left-0 z-50 flex flex-col justify-between lg:sticky lg:top-0 lg:h-dvh lg:shrink-0"
      aria-label="Navigasi panel admin"
    >
      <div class="flex min-h-0 flex-1 flex-col">
        <!-- Brand -->
        <div class="flex items-center justify-between gap-3 border-b border-[var(--ink-soft)] px-5 py-4">
          <a href="dashboard.php" class="flex items-center gap-2.5">
            <span class="flex h-8 w-8 items-center justify-center rounded-md bg-accent font-display text-sm font-bold text-white">M</span>
            <div class="leading-tight">
              <span class="block font-display text-[15px] font-bold text-white">Mekanika</span>
              <span class="block text-[11px] text-[var(--on-dark-muted)]">Panel Admin</span>
            </div>
          </a>
          <button
            type="button"
            id="tutupSidebarBtn"
            class="rounded-md p-1.5 text-[var(--on-dark-muted)] hover:bg-[var(--ink-soft)] hover:text-white lg:hidden"
            aria-label="Tutup menu"
          >
            <?= admin_ikon('tutup', 'w-5 h-5') ?>
          </button>
        </div>

        <!-- Menu utama bergrup -->
        <nav class="admin-nav-scroll flex-1 overflow-y-auto px-3 py-4">
          <div class="space-y-5">
            <?php foreach ($menuGrupTampil as $blok): ?>
              <div>
                <p class="mb-1.5 px-3 text-[10.5px] font-semibold uppercase tracking-[0.08em] text-[var(--on-dark-muted)]">
                  <?= admin_e($blok['grup']) ?>
                </p>
                <ul class="space-y-0.5">
                  <?php foreach ($blok['items'] as $item): ?>
                    <?php
                    $aktif     = ($activeMenu === $item['id']);
                    $badgeVal  = (int) ($item['badge'] ?? 0);
                    $badgeTipe = (string) ($item['badge_tipe'] ?? 'default');
                    if ($aktif) {
                        $badgeKelas = 'bg-white/20 text-white';
                    } elseif ($badgeTipe === 'danger') {
                        $badgeKelas = 'bg-red-500/20 text-red-300';
                    } elseif ($badgeTipe === 'warn') {
                        $badgeKelas = 'bg-amber-500/20 text-amber-300';
                    } else {
                        $badgeKelas = 'bg-[var(--ink-soft)] text-orange-300';
                    }
                    ?>
                    <li>
                      <a
                        href="<?= admin_e($item['href']) ?>"
                        <?= $aktif ? 'aria-current="page"' : '' ?>
                        class="flex items-center justify-between gap-2.5 rounded-lg px-3 py-2.5 text-[13px] font-medium transition-colors duration-150 lg:py-2 <?= $aktif ? 'bg-accent text-white' : 'text-zinc-300 hover:bg-[var(--ink-soft)] hover:text-white' ?>"
                      >
                        <span class="flex min-w-0 items-center gap-3">
                          <?= admin_ikon($item['ikon'], 'w-4 h-4 shrink-0') ?>
                          <span class="truncate"><?= admin_e($item['label']) ?></span>
                        </span>
                        <?php if ($badgeVal > 0): ?>
                          <span class="num shrink-0 rounded-full px-2 py-0.5 text-[10.5px] font-semibold leading-none <?= $badgeKelas ?>">
                            <?= $badgeVal > 99 ? '99+' : $badgeVal ?>
                          </span>
                        <?php endif; ?>
                      </a>
                    </li>
                  <?php endforeach; ?>
                </ul>
              </div>
            <?php endforeach; ?>
          </div>

          <div class="mt-5 border-t border-[var(--ink-soft)] pt-4">
            <a
              href="../../index.php"
              target="_blank"
              rel="noopener"
              class="flex items-center gap-3 rounded-lg px-3 py-2 text-[12.5px] font-medium text-[var(--on-dark-muted)] transition-colors duration-150 hover:bg-[var(--ink-soft)] hover:text-white"
            >
              <?= admin_ikon('eksternal', 'w-4 h-4 shrink-0') ?>
              <span>Lihat situs pelanggan</span>
            </a>
          </div>
        </nav>
      </div>

      <!-- Akun admin & logout -->
      <div class="border-t border-[var(--ink-soft)] p-4">
        <div class="flex items-center gap-3">
          <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[var(--ink-soft)] font-display text-xs font-bold text-white">
            <?= admin_e($adminInisial) ?>
          </span>
          <div class="min-w-0 flex-1">
            <p class="truncate text-[13px] font-semibold text-white"><?= admin_e($adminNama) ?></p>
            <p class="truncate text-[11px] text-[var(--on-dark-muted)]"><?= admin_e($adminRoleLabel) ?></p>
          </div>
        </div>
        <a
          href="../../backend/config/auth_admin.php?aksi=logout"
          class="mt-3 flex w-full items-center justify-center gap-2 rounded-lg border border-[var(--ink-line)] px-3 py-2 text-[12.5px] font-medium text-zinc-200 transition-colors duration-150 hover:border-white hover:text-white"
        >
          <?= admin_ikon('keluar', 'w-4 h-4 shrink-0') ?>
          <span>Keluar</span>
        </a>
      </div>
    </aside>

    <!-- AREA KONTEN UTAMA -->
    <div class="flex min-w-0 flex-1 flex-col">

      <!-- Bar ringkas khusus mobile/tablet (tidak muncul di desktop) -->
      <header class="mobile-header sticky top-0 z-30 flex h-14 items-center justify-between gap-3 border-b border-line bg-surface px-4 lg:hidden">
        <div class="flex min-w-0 items-center gap-3">
          <button
            type="button"
            id="bukaSidebarBtn"
            class="rounded-md border border-line p-1.5 text-ink hover:border-ink"
            aria-label="Buka menu navigasi"
            aria-controls="adminSidebar"
            aria-expanded="false"
          >
            <?= admin_ikon('menu', 'w-5 h-5') ?>
          </button>
          <span class="truncate font-display text-[15px] font-bold text-ink"><?= admin_e($pageTitle) ?></span>
        </div>
        <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded bg-accent font-display text-xs font-bold text-white">M</span>
      </header>

      <main class="admin-main mx-auto w-full max-w-[1200px] flex-1 px-4 py-6 sm:px-6 lg:px-10 lg:py-8">

        <!-- Judul halaman (dibuat otomatis, tanpa navbar tambahan per page) -->
        <div class="mb-7 flex flex-wrap items-end justify-between gap-4 border-b border-line pb-5">
          <div class="min-w-0">
            <h1 class="font-display text-[22px] font-bold leading-tight text-ink sm:text-[26px]"><?= admin_e($pageTitle) ?></h1>
            <?php if ($pageSubtitle !== ''): ?>
              <p class="mt-1 text-[13px] text-muted"><?= admin_e($pageSubtitle) ?></p>
            <?php endif; ?>
          </div>
          <?php if ($pageActions !== ''): ?>
            <div class="no-print flex flex-wrap items-center gap-2">
              <?= $pageActions ?>
            </div>
          <?php endif; ?>
        </div>