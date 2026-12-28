<?php
// frontend/user/profil.php
session_start();
require_once __DIR__ . '/../../backend/config/database.php';
date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$userId = (int) $_SESSION['user_id'];

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $n): string
{
  return 'Rp' . number_format((float) $n, 0, ',', '.');
}

function tanggalIndo(?string $tgl): string
{
  if (empty($tgl)) {
    return 'Belum tercatat';
  }
  $ts = strtotime($tgl);
  if (!$ts) {
    return 'Belum tercatat';
  }
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return date('d', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function bulanTahunIndo(?string $tgl): string
{
  if (empty($tgl)) {
    return '-';
  }
  $ts = strtotime($tgl);
  if (!$ts) {
    return '-';
  }
  $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
  return $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
}

function kelasStatus(string $status): string
{
  return match ($status) {
    'Selesai'            => 'badge-ok',
    'Dikerjakan'         => 'badge-accent',
    'Menunggu Sparepart' => 'badge-warn',
    'Dibatalkan'         => 'badge-danger',
    default              => 'badge-neutral',
  };
}

// ===== 0. PENGATURAN BENGKEL =====
$cfgBengkel = [
  'nama_bengkel'          => 'Mekanika',
  'jam_buka'              => '08:00',
  'jam_tutup'             => '17:00',
  'interval_servis_bulan' => 2,
  'interval_oli_km'       => 2500,
];
$fileCfg = __DIR__ . '/../../backend/config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
  $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
  if (is_array($rawCfg)) {
    $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
  }
}
$siklusHari = max(30, (int) ($cfgBengkel['interval_servis_bulan'] ?? 2) * 30);

// ===== 1. DATA PROFIL USER =====
$stmtUser = $pdo->prepare('SELECT id, nama, whatsapp, email, alamat, plat_nomor FROM users WHERE id = ? LIMIT 1');
$stmtUser->execute([$userId]);
$user = $stmtUser->fetch(PDO::FETCH_ASSOC);

if (!$user) {
  header('Location: ../../backend/config/auth.php?aksi=logout');
  exit;
}

$kataNama = preg_split('/\s+/', trim((string) ($user['nama'] ?? 'U')));
$inisial  = '';
foreach (array_slice($kataNama, 0, 2) as $k) {
  $inisial .= mb_strtoupper(mb_substr($k, 0, 1));
}
if ($inisial === '') {
  $inisial = 'U';
}

$fieldTerisi = 0;
foreach (['nama', 'whatsapp', 'email', 'alamat'] as $f) {
  if (!empty(trim((string) ($user[$f] ?? '')))) {
    $fieldTerisi++;
  }
}
$kelengkapan = (int) round(($fieldTerisi / 4) * 100);

$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);

// ===== 2. DATA MOTOR MILIK USER =====
$motors     = [];
$errorMotor = '';
try {
  $stmtMotor = $pdo->prepare('SELECT id, user_id, merk, tipe, plat_nomor, odometer, servis_terakhir FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $errorMotor = 'Gagal memuat daftar motor dari database.';
}

// ===== 3. RIWAYAT SERVIS =====
$riwayat        = [];
$itemsByInvoice = [];
$servisPerMotor = [];
$servisSelesai  = 0;
$errorRiwayat   = '';

try {
  $stmtRiwayat = $pdo->prepare("
    SELECT
      b.id AS booking_id,
      b.kode_booking,
      b.motor_id,
      b.layanan,
      b.keluhan,
      b.tanggal,
      b.jam,
      b.status,
      b.nama_mekanik,
      b.catatan_mekanik,
      b.biaya_tambahan,
      m.merk,
      m.tipe,
      m.plat_nomor,
      i.id AS invoice_id,
      i.kode_nota,
      i.ringkasan_layanan,
      i.total_biaya,
      i.tanggal_bayar
    FROM bookings b
    LEFT JOIN motors m ON m.id = b.motor_id
    LEFT JOIN invoices i ON i.booking_id = b.id
    WHERE b.user_id = ?
    ORDER BY b.tanggal DESC, b.id DESC
  ");
  $stmtRiwayat->execute([$userId]);
  $riwayat = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

  foreach ($riwayat as $row) {
    if (($row['status'] ?? '') === 'Selesai') {
      $servisSelesai++;
      $mid = (int) ($row['motor_id'] ?? 0);
      if ($mid > 0) {
        $servisPerMotor[$mid] = ($servisPerMotor[$mid] ?? 0) + 1;
      }
    }
  }

  $invoiceIds = array_values(array_unique(array_filter(array_map('intval', array_column($riwayat, 'invoice_id')))));
  if ($invoiceIds !== []) {
    $placeholders = implode(',', array_fill(0, count($invoiceIds), '?'));
    $stmtItems    = $pdo->prepare("SELECT invoice_id, nama_item, harga FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
    $stmtItems->execute($invoiceIds);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $item) {
      $itemsByInvoice[(int) $item['invoice_id']][] = $item;
    }
  }
} catch (PDOException) {
  $errorRiwayat = 'Gagal memuat riwayat servis dari database.';
}

// ===== 4. TOTAL BIAYA & POIN MEMBER =====
$totalBiaya = 0;
try {
  $stmtTotal = $pdo->prepare('SELECT COALESCE(SUM(total_biaya), 0) FROM invoices WHERE user_id = ?');
  $stmtTotal->execute([$userId]);
  $totalBiaya = (int) $stmtTotal->fetchColumn();
} catch (PDOException) {
  $totalBiaya = 0;
}

$poin       = intdiv($totalBiaya, 1000);
$targetPoin = 750;
$persenPoin = min(100, (int) round(($poin / $targetPoin) * 100));

// ===== 5. JADWAL SERVIS BERIKUTNYA =====
$jadwalTerdekat = null;
$hariIniTs      = strtotime('today');

foreach ($motors as $m) {
  if (empty($m['servis_terakhir'])) {
    continue;
  }
  $terakhirTs = strtotime((string) $m['servis_terakhir']);
  if (!$terakhirTs) {
    continue;
  }
  $jatuhTempoTs = strtotime("+{$siklusHari} days", $terakhirTs);
  $sisaHari     = (int) floor(($jatuhTempoTs - $hariIniTs) / 86400);

  if ($jadwalTerdekat === null || $sisaHari < $jadwalTerdekat['sisa_hari']) {
    $jadwalTerdekat = [
      'motor_id'    => (int) $m['id'],
      'nama_motor'  => trim($m['merk'] . ' ' . $m['tipe']),
      'plat_nomor'  => $m['plat_nomor'],
      'jatuh_tempo' => date('Y-m-d', $jatuhTempoTs),
      'sisa_hari'   => $sisaHari,
    ];
  }
}

// ===== 6. VOUCHER AKTIF =====
$voucher = [];
try {
  $stmtVoucher = $pdo->query("
    SELECT kode, judul, syarat, berlaku_sampai
    FROM vouchers
    WHERE aktif = 1
      AND (berlaku_sampai IS NULL OR berlaku_sampai >= CURDATE())
    ORDER BY id DESC
  ");
  $voucher = $stmtVoucher->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $voucher = [];
}

// ===== 7. TARIF KALKULATOR DARI TABEL LAYANANS (FALLBACK BILA BELUM ADA) =====
$tarifAcuan = [];
try {
  $colsLay  = array_column($pdo->query('SHOW COLUMNS FROM `layanans`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  $kolNama  = in_array('nama_layanan', $colsLay, true) ? 'nama_layanan' : (in_array('nama', $colsLay, true) ? 'nama' : null);
  $kolHarga = in_array('harga', $colsLay, true) ? 'harga' : (in_array('tarif', $colsLay, true) ? 'tarif' : null);
  if ($kolNama && $kolHarga) {
    $rowsLay = $pdo->query("SELECT `$kolNama` AS nama, `$kolHarga` AS harga FROM `layanans` ORDER BY id ASC LIMIT 12")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rowsLay as $rl) {
      $tarifAcuan[(string) $rl['nama']] = (int) $rl['harga'];
    }
  }
} catch (PDOException) {
  $tarifAcuan = [];
}
if ($tarifAcuan === []) {
  $tarifAcuan = [
    'Ganti oli mesin' => 65000,
    'Servis ringan'   => 75000,
    'Tune up'         => 120000,
    'Servis CVT'      => 90000,
    'Kampas rem'      => 55000,
    'Cek kelistrikan' => 40000,
  ];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Profil &amp; Garasi — <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
  <style>
    :root {
      --canvas: #F5F4F0;
      --surface: #FFFFFF;
      --surface-subtle: #ECEAE4;
      --ink: #18181B;
      --ink-soft: #27272A;
      --muted: #52525B;
      --on-dark-muted: #A1A1AA;
      --line: #E0DDD6;
      --line-dark: #3F3F46;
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

      --font-display: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
      --font-body: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;

      --space-2: 8px;
      --space-3: 12px;
      --space-4: 16px;
      --space-5: 24px;
      --space-6: 32px;
      --space-7: 48px;
      --pad: clamp(16px, 4vw, 56px);

      --radius-sm: 6px;
      --radius-md: 10px;
      --radius-lg: 14px;
      --radius-full: 999px;

      --ease: cubic-bezier(0.22, 1, 0.36, 1);
      --dur-fast: 160ms;
      --dur-base: 260ms;
    }

    *,
    *::before,
    *::after {
      box-sizing: border-box;
      margin: 0;
      padding: 0;
    }

    html {
      scroll-behavior: smooth;
    }

    body {
      overflow-x: clip;
      background-color: var(--canvas);
      color: var(--ink);
      font-family: var(--font-body);
      font-size: 13.5px;
      line-height: 1.55;
      -webkit-font-smoothing: antialiased;
    }

    h1,
    h2,
    h3,
    .num {
      font-family: var(--font-display);
      line-height: 1.18;
      letter-spacing: -0.02em;
    }

    .num {
      font-variant-numeric: tabular-nums;
    }

    a {
      color: inherit;
      text-decoration: none;
    }

    button,
    input,
    select {
      font: inherit;
      color: inherit;
    }

    button {
      cursor: pointer;
      background: none;
      border: 0;
    }

    :focus-visible {
      outline: 2px solid var(--accent);
      outline-offset: 2px;
    }

    .ico {
      width: 16px;
      height: 16px;
      flex-shrink: 0;
    }

    [hidden] {
      display: none !important;
    }

    .wrap {
      width: 100%;
      max-width: 1120px;
      margin-inline: auto;
      padding-inline: var(--pad);
    }

    .progres {
      position: fixed;
      inset: 0 auto auto 0;
      z-index: 60;
      height: 3px;
      width: 100%;
      background: var(--accent);
      transform-origin: left;
      transform: scaleX(0);
    }

    .topbar {
      position: sticky;
      top: 0;
      z-index: 40;
      background-color: var(--ink);
      color: #FFFFFF;
      border-bottom: 1px solid var(--ink-soft);
    }

    .topbar-inner {
      height: 58px;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-4);
    }

    .brand {
      display: inline-flex;
      align-items: center;
      gap: 10px;
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 16px;
    }

    .brand-mark {
      display: grid;
      place-items: center;
      width: 28px;
      height: 28px;
      border-radius: var(--radius-sm);
      background-color: var(--accent);
      color: #FFFFFF;
      font-size: 14px;
    }

    .subnav {
      position: sticky;
      top: 58px;
      z-index: 30;
      background-color: var(--canvas);
      border-bottom: 1px solid var(--line);
    }

    .subnav-inner {
      display: flex;
      gap: var(--space-5);
      overflow-x: auto;
      scrollbar-width: none;
    }

    .subnav-inner::-webkit-scrollbar {
      display: none;
    }

    .subnav a {
      display: inline-flex;
      align-items: center;
      gap: 7px;
      padding: 13px 0 11px;
      white-space: nowrap;
      font-size: 13px;
      font-weight: 600;
      color: var(--muted);
      border-bottom: 2px solid transparent;
      transition: color var(--dur-fast) var(--ease), border-color var(--dur-fast) var(--ease);
    }

    .subnav a:hover,
    .subnav a.aktif {
      color: var(--ink);
      border-bottom-color: var(--accent);
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      padding: 9px 16px;
      border-radius: var(--radius-full);
      font-size: 13px;
      font-weight: 600;
      line-height: 1.2;
      white-space: nowrap;
      transition: background-color var(--dur-fast) var(--ease), border-color var(--dur-fast) var(--ease), transform var(--dur-fast) var(--ease);
    }

    .btn:hover {
      transform: translate3d(0, -1px, 0);
    }

    .btn-primary {
      background-color: var(--accent);
      color: #FFFFFF;
    }

    .btn-primary:hover {
      background-color: var(--accent-hover);
    }

    .btn-dark {
      background-color: var(--ink);
      color: #FFFFFF;
    }

    .btn-dark:hover {
      background-color: var(--ink-soft);
    }

    .btn-ghost-dark {
      border: 1px solid var(--line-dark);
      color: #FFFFFF;
    }

    .btn-ghost-dark:hover {
      border-color: #FFFFFF;
    }

    .btn-outline {
      border: 1px solid var(--line);
      background-color: var(--surface);
      color: var(--ink);
    }

    .btn-outline:hover {
      border-color: var(--ink);
    }

    .btn-danger-outline {
      border: 1px solid #FECACA;
      background-color: var(--surface);
      color: var(--danger-text);
    }

    .btn-danger-outline:hover {
      background-color: var(--danger-bg);
    }

    .btn-light {
      background-color: #FFFFFF;
      color: var(--ink);
    }

    .btn-sm {
      padding: 7px 12px;
      font-size: 12px;
    }

    .link-action {
      display: inline-flex;
      align-items: center;
      gap: 6px;
      font-size: 13px;
      font-weight: 600;
      color: var(--accent);
    }

    .hero {
      position: relative;
      isolation: isolate;
      overflow: hidden;
      background: radial-gradient(circle at 82% 30%, rgb(194 65 12 / 0.35), transparent 45%), var(--ink);
      color: #FFFFFF;
      padding-block: var(--space-6);
    }

    .hero-top {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-5);
    }

    .identity {
      display: flex;
      align-items: center;
      gap: var(--space-4);
      min-width: 0;
    }

    .avatar-ring {
      --p: 0;
      width: 64px;
      height: 64px;
      flex-shrink: 0;
      border-radius: var(--radius-full);
      display: grid;
      place-items: center;
      background: conic-gradient(var(--accent) calc(var(--p) * 1%), var(--line-dark) 0);
    }

    .avatar-ring span {
      display: grid;
      place-items: center;
      width: 54px;
      height: 54px;
      border-radius: var(--radius-full);
      background-color: var(--ink);
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 19px;
    }

    .identity h1 {
      font-size: clamp(22px, 3vw, 28px);
      overflow-wrap: anywhere;
    }

    .identity p {
      margin-top: 4px;
      font-size: 13px;
      color: var(--on-dark-muted);
    }

    .hero-actions {
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-2);
    }

    .hero-stats {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: var(--space-4);
      margin-top: var(--space-5);
      padding-top: var(--space-5);
      border-top: 1px solid var(--line-dark);
    }

    .hero-stats dt {
      display: flex;
      align-items: center;
      gap: 6px;
      font-size: 12px;
      color: var(--on-dark-muted);
    }

    .hero-stats dt .ico {
      color: #FB923C;
    }

    .hero-stats dd {
      margin-top: 4px;
      font-family: var(--font-display);
      font-weight: 700;
      font-size: clamp(18px, 2.2vw, 24px);
    }

    .pita {
      overflow: hidden;
      background: var(--accent);
      color: #fff;
      padding-block: 10px;
    }

    .pita div {
      display: flex;
      width: max-content;
      animation: pita 28s linear infinite;
      will-change: transform;
    }

    .pita span {
      display: inline-flex;
      align-items: center;
      gap: 8px;
      padding-right: 44px;
      font: 600 12px var(--font-display);
      white-space: nowrap;
    }

    @keyframes pita {
      to {
        transform: translate3d(-50%, 0, 0);
      }
    }

    .section {
      padding-block: var(--space-7);
      border-bottom: 1px solid var(--line);
      scroll-margin-top: 112px;
    }

    .section:nth-of-type(even) {
      background: var(--surface);
    }

    .section:last-of-type {
      border-bottom: 0;
    }

    .section-head {
      display: flex;
      flex-wrap: wrap;
      align-items: flex-end;
      justify-content: space-between;
      gap: var(--space-3);
      margin-bottom: var(--space-5);
    }

    .section-head h2 {
      font-size: clamp(18px, 2.2vw, 22px);
    }

    .section-head p {
      margin-top: 4px;
      font-size: 13px;
      color: var(--muted);
    }

    .judul {
      display: flex;
      align-items: center;
      gap: 14px;
    }

    .bulat {
      display: grid;
      place-items: center;
      width: 42px;
      height: 42px;
      flex-shrink: 0;
      border-radius: 50%;
      background: var(--accent-soft);
      color: var(--accent);
    }

    .bulat.gelap {
      background: var(--ink);
      color: #FB923C;
    }

    .empty-state {
      padding: var(--space-5) 0;
      border-top: 1px solid var(--line);
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-4);
      color: var(--muted);
    }

    .alert-error {
      padding: var(--space-3) var(--space-4);
      border-radius: var(--radius-sm);
      background-color: var(--danger-bg);
      color: var(--danger-text);
      margin-bottom: var(--space-4);
    }

    .summary-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 300px), 1fr));
      gap: var(--space-6);
      align-items: start;
    }

    .countdown-row {
      display: flex;
      align-items: center;
      gap: var(--space-5);
    }

    .cincin {
      display: grid;
      place-items: center;
      width: 104px;
      height: 104px;
      flex-shrink: 0;
      border-radius: 50%;
      background: conic-gradient(var(--accent) calc(var(--p) * 1%), var(--line) 0);
    }

    .cincin strong {
      display: grid;
      place-items: center;
      width: 86px;
      height: 86px;
      border-radius: 50%;
      background: var(--canvas);
      font-size: 32px;
      color: var(--accent);
    }

    .cincin strong.overdue {
      color: var(--danger-text);
    }

    .countdown-meta p {
      margin-top: 6px;
      color: var(--muted);
    }

    .countdown-meta .btn {
      margin-top: var(--space-4);
    }

    .points-bar {
      height: 8px;
      width: 100%;
      margin-block: var(--space-3);
      border-radius: var(--radius-full);
      background-color: var(--line);
      overflow: hidden;
    }

    .points-bar i {
      display: block;
      height: 100%;
      background-color: var(--accent);
      border-radius: var(--radius-full);
    }

    .motor-toolbar {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: var(--space-2);
    }

    .motor-search {
      padding: 7px 12px;
      border: 1px solid var(--line);
      border-radius: var(--radius-full);
      background: var(--surface);
      font-size: 12.5px;
      min-width: 190px;
    }

    .motor-list {
      list-style: none;
      border-top: 1px solid var(--line);
    }

    .motor-item {
      display: grid;
      grid-template-columns: minmax(0, 1.2fr) minmax(0, 1.7fr) auto;
      gap: var(--space-4) var(--space-5);
      align-items: center;
      padding-block: var(--space-5);
      border-bottom: 1px solid var(--line);
    }

    .motor-title {
      display: flex;
      align-items: center;
      gap: 14px;
      min-width: 0;
    }

    .plat {
      display: inline-block;
      margin-top: 6px;
      padding: 2px 9px;
      border-radius: var(--radius-sm);
      background-color: var(--ink);
      color: #FFFFFF;
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 11.5px;
      letter-spacing: 0.08em;
    }

    .motor-specs {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: var(--space-3);
    }

    .motor-specs dt {
      display: flex;
      align-items: center;
      gap: 5px;
      font-size: 11.5px;
      color: var(--muted);
    }

    .motor-specs dt .ico {
      color: var(--accent);
    }

    .motor-specs dd {
      margin-top: 2px;
      font-weight: 600;
    }

    .motor-actions {
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-2);
      justify-content: flex-end;
    }

    .chips {
      display: flex;
      flex-wrap: wrap;
      gap: var(--space-2);
      margin-bottom: var(--space-4);
    }

    .chip {
      padding: 6px 14px;
      border-radius: var(--radius-full);
      border: 1px solid var(--line);
      font-size: 12.5px;
      font-weight: 600;
      color: var(--muted);
    }

    .chip[aria-pressed="true"] {
      background-color: var(--ink);
      border-color: var(--ink);
      color: #FFFFFF;
    }

    .history-list {
      list-style: none;
      border-top: 1px solid var(--line);
    }

    .history-item {
      border-bottom: 1px solid var(--line);
    }

    .history-item details summary {
      display: grid;
      grid-template-columns: 76px minmax(0, 1fr) auto auto 20px;
      gap: var(--space-4);
      align-items: center;
      padding-block: var(--space-4);
      cursor: pointer;
      list-style: none;
    }

    .history-item details summary::-webkit-details-marker {
      display: none;
    }

    .tgl-col {
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 18px;
      line-height: 1.05;
    }

    .tgl-col small {
      display: block;
      margin-top: 3px;
      font-family: var(--font-body);
      font-weight: 500;
      font-size: 11.5px;
      color: var(--muted);
    }

    .history-main strong {
      display: block;
      font-size: 14px;
      font-weight: 600;
    }

    .history-main span {
      display: block;
      margin-top: 2px;
      font-size: 12.5px;
      color: var(--muted);
    }

    .history-price {
      font-family: var(--font-display);
      font-weight: 700;
      font-size: 14px;
      white-space: nowrap;
    }

    .history-price.muted {
      font-family: var(--font-body);
      font-weight: 500;
      font-size: 12.5px;
      color: var(--muted);
    }

    .badge {
      display: inline-block;
      padding: 3px 10px;
      border-radius: var(--radius-full);
      font-size: 11.5px;
      font-weight: 600;
      white-space: nowrap;
    }

    .badge-ok {
      background-color: var(--ok-bg);
      color: var(--ok-text);
    }

    .badge-accent {
      background-color: var(--accent-soft);
      color: var(--accent-text);
    }

    .badge-warn {
      background-color: var(--warn-bg);
      color: var(--warn-text);
    }

    .badge-danger {
      background-color: var(--danger-bg);
      color: var(--danger-text);
    }

    .badge-neutral {
      background-color: var(--surface-subtle);
      color: var(--muted);
    }

    .chev {
      width: 16px;
      height: 16px;
      color: var(--muted);
      transition: transform var(--dur-fast) var(--ease);
    }

    details[open] .chev {
      transform: rotate(180deg);
    }

    .history-detail {
      padding: 0 0 var(--space-5) 92px;
      display: grid;
      gap: var(--space-4);
    }

    .detail-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
      gap: var(--space-3) var(--space-5);
    }

    .detail-grid dt {
      font-size: 11.5px;
      color: var(--muted);
    }

    .detail-grid dd {
      margin-top: 2px;
      font-weight: 500;
    }

    .invoice-table {
      width: 100%;
      max-width: 460px;
      border-collapse: collapse;
      font-size: 13px;
    }

    .invoice-table th,
    .invoice-table td {
      padding: 6px 0;
      border-bottom: 1px solid var(--line);
      text-align: left;
    }

    .invoice-table th:last-child,
    .invoice-table td:last-child {
      text-align: right;
      padding-left: var(--space-4);
    }

    .invoice-table tfoot td {
      border-bottom: 0;
      padding-top: var(--space-2);
      font-weight: 700;
      font-family: var(--font-display);
    }

    .estimator-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 240px), 1fr));
      gap: var(--space-2) var(--space-4);
      border-top: 1px solid var(--line);
      padding-top: var(--space-4);
    }

    .est-option {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      padding: 12px 18px;
      border: 1px solid var(--line);
      border-radius: var(--radius-full);
      background-color: var(--canvas);
      cursor: pointer;
    }

    .est-option:has(input:checked) {
      border-color: var(--accent);
      background-color: var(--accent-soft);
    }

    .est-option span {
      display: flex;
      align-items: center;
      gap: 10px;
      font-weight: 500;
    }

    .est-option input {
      width: 16px;
      height: 16px;
      accent-color: var(--accent);
    }

    .est-footer {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-4);
      margin-top: var(--space-5);
      padding-top: var(--space-4);
      border-top: 1px solid var(--line);
    }

    .est-footer b {
      display: block;
      margin-top: 2px;
      font-family: var(--font-display);
      font-size: clamp(22px, 3vw, 28px);
    }

    .voucher-grid {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 260px), 1fr));
      gap: var(--space-4);
    }

    .voucher-ticket {
      display: flex;
      flex-direction: column;
      justify-content: space-between;
      gap: var(--space-4);
      padding: var(--space-5);
      border-radius: var(--radius-md);
      background-color: var(--ink);
      color: #FFFFFF;
    }

    .voucher-ticket.alt {
      background-color: var(--accent);
    }

    .voucher-ticket p {
      margin-top: 6px;
      color: rgba(255, 255, 255, 0.85);
    }

    .voucher-bottom {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      padding-top: var(--space-3);
      border-top: 1px dashed rgba(255, 255, 255, 0.3);
    }

    .profile-data {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr));
      gap: var(--space-5);
      padding-top: var(--space-4);
      border-top: 1px solid var(--line);
    }

    .profile-data>div {
      display: flex;
      align-items: center;
      gap: 12px;
    }

    .profile-data dt {
      font-size: 12px;
      color: var(--muted);
    }

    .profile-data dd {
      margin-top: 4px;
      font-size: 14px;
      font-weight: 600;
      overflow-wrap: anywhere;
    }

    dialog {
      margin: auto;
      width: min(420px, calc(100% - 32px));
      max-height: calc(100dvh - 32px);
      overflow-y: auto;
      border: 1px solid var(--line);
      border-radius: var(--radius-lg);
      padding: var(--space-5);
      background-color: var(--surface);
      color: var(--ink);
      box-shadow: 0 24px 60px rgba(24, 24, 27, 0.25);
    }

    dialog::backdrop {
      background-color: rgba(24, 24, 27, 0.55);
      backdrop-filter: blur(4px);
    }

    body:has(dialog[open]) {
      overflow: hidden;
    }

    .modal-head {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-3);
      margin-bottom: var(--space-4);
    }

    .field {
      display: block;
      margin-top: var(--space-3);
    }

    .field span {
      display: block;
      margin-bottom: 5px;
      font-size: 12px;
      font-weight: 600;
      color: var(--muted);
    }

    .field input {
      width: 100%;
      padding: 10px 12px;
      border: 1px solid var(--line);
      border-radius: var(--radius-sm);
      background-color: var(--canvas);
      font-size: 14px;
    }

    .modal-actions {
      display: flex;
      justify-content: flex-end;
      gap: var(--space-2);
      margin-top: var(--space-5);
    }

    .toast {
      position: fixed;
      top: 16px;
      inset-inline: 16px;
      margin-inline: auto;
      z-index: 99;
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: var(--space-4);
      width: fit-content;
      max-width: min(460px, calc(100% - 32px));
      padding: 12px 18px;
      border-radius: var(--radius-full);
      background-color: var(--ink);
      color: #FFFFFF;
      font-size: 13px;
      font-weight: 500;
      opacity: 0;
      transform: translate3d(0, -24px, 0);
      transition: opacity var(--dur-base) var(--ease), transform var(--dur-base) var(--ease);
    }

    .toast.tampil {
      opacity: 1;
      transform: translate3d(0, 0, 0);
    }

    .toast.error {
      background-color: #991B1B;
    }

    .toast button {
      color: #FDBA74;
      font-weight: 700;
      font-size: 12px;
    }

    footer {
      padding-block: var(--space-6);
      font-size: 12.5px;
      color: var(--muted);
    }

    .js .reveal {
      opacity: 0;
      transform: translate3d(0, 20px, 0);
      transition: opacity 0.55s ease, transform 0.6s var(--ease);
    }

    .js .reveal.tampil {
      opacity: 1;
      transform: translate3d(0, 0, 0);
    }

    @media (max-width: 820px) {
      .motor-item {
        grid-template-columns: minmax(0, 1fr);
      }

      .motor-actions {
        justify-content: flex-start;
      }

      .history-item details summary {
        grid-template-columns: 60px minmax(0, 1fr) 16px;
        gap: var(--space-2) var(--space-3);
      }

      .history-price,
      .history-badge-wrap {
        grid-column: 2;
        justify-self: start;
      }

      .chev {
        grid-column: 3;
        grid-row: 1;
      }

      .history-detail {
        padding-left: 0;
      }
    }

    @media (max-width: 640px) {
      .hero-stats {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .hero-stats>div:last-child {
        grid-column: 1 / -1;
      }

      .motor-specs {
        grid-template-columns: repeat(2, minmax(0, 1fr));
      }

      .field input,
      .motor-search {
        font-size: 16px;
      }
    }

    @media (prefers-reduced-motion: reduce) {
      html {
        scroll-behavior: auto;
      }

      .pita div,
      .toast,
      .js .reveal {
        animation: none;
        transition: none;
        opacity: 1;
        transform: none;
      }
    }

    @media print {

      .topbar,
      .subnav,
      .hero-actions,
      .toast,
      .no-print,
      dialog,
      .progres,
      .pita {
        display: none !important;
      }

      body {
        background-color: #FFFFFF;
      }

      .hero {
        background: #FFFFFF;
        color: var(--ink);
        border-bottom: 2px solid var(--ink);
      }

      .avatar-ring span {
        background-color: #FFFFFF;
        color: var(--ink);
      }

      .js .reveal {
        opacity: 1;
        transform: none;
      }
    }

    /* ── Selaras dengan dashboard: warna solid, ikon, animasi ── */
    @property --q {
      syntax: '<number>';
      inherits: false;
      initial-value: 0;
    }

    body {
      font-size: 13px;
    }

    h1,
    h2,
    h3,
    .num {
      letter-spacing: 0;
    }

    .identity h1 {
      font-size: clamp(20px, 2.2vw, 28px);
    }

    .section-head h2 {
      font-size: clamp(18px, 1.6vw, 22px);
    }

    .sr {
      position: absolute;
      width: 1px;
      height: 1px;
      overflow: hidden;
      clip-path: inset(50%);
    }

    .wrap {
      max-width: none;
    }

    .topbar,
    footer {
      background: #111C2E;
    }

    .hero {
      background: #111C2E;
      padding-block: clamp(28px, 5vw, 56px);
    }

    .pita {
      background: #1B2942;
    }

    .subnav {
      background: #FFFFFF;
    }

    footer {
      max-width: none;
      color: #B4C0D4;
    }

    .btn {
      border-radius: 4px;
      position: relative;
      overflow: hidden;
    }

    .section,
    .section:nth-of-type(even) {
      padding: clamp(36px, 5vw, 64px) var(--pad);
      border: 0;
    }

    .section#ringkasan {
      background: #FFB000;
      --muted: #27272A;
      --line: #FFFFFF;
    }

    .section#motor-saya {
      background: #1F242C;
      color: #FFFFFF;
      --muted: #C3CBD8;
      --line: #3D4654;
    }

    .section#riwayat {
      background: #DCEBE4;
      --line: #B5CFC1;
      --muted: #3F4A4D;
    }

    .section#estimasi {
      background: #33235C;
      color: #FFFFFF;
      --muted: #DCD5F0;
      --line: #5A4A85;
    }

    .section#voucher {
      background: #A93A0B;
      color: #FFFFFF;
      --muted: #FFE4D5;
      --line: #D06A3C;
    }

    .section#data-diri {
      background: #E4ECF7;
      --line: #C3D2E8;
    }

    .section#panduan {
      background: #0F5C4A;
      color: #FFFFFF;
      --muted: #D5ECE4;
    }

    .cincin strong {
      background: #FFB000;
      color: #111C2E;
    }

    #motor-saya .btn-dark {
      background: #FFB000;
      color: #111C2E;
    }

    #motor-saya .empty-state,
    #voucher .empty-state {
      color: var(--muted);
    }

    #motor-saya .motor-list {
      display: grid;
      gap: 12px;
      border: 0;
    }

    .motor-item,
    .est-option,
    .tip,
    .profile-data>div,
    .faq details,
    .history-item {
      background: #FFFFFF;
      color: var(--ink);
      --muted: #52525B;
      --line: #E4E4E7;
      border: 2px solid #FFFFFF;
      border-radius: 8px;
    }

    .motor-item {
      padding: 18px;
    }

    .motor-search {
      color: var(--ink, #18181B);
      background: #FFFFFF;
    }

    .history-list {
      display: grid;
      gap: 10px;
      border: 0;
    }

    .history-item {
      padding-inline: 16px;
    }

    .history-detail {
      animation: naik .35s var(--ease);
    }

    .profile-data {
      border: 0;
    }

    .profile-data>div {
      padding: 16px;
    }

    .voucher-ticket {
      background: #111C2E;
    }

    .voucher-ticket.alt {
      background: #6B1832;
    }

    #estimasi .estimator-grid,
    #estimasi .est-footer {
      border-color: var(--line);
    }

    .est-option {
      border-radius: 8px;
    }

    .est-option:has(input:checked) {
      border-color: #FFB000;
      background: #FFF0C7;
    }

    .bulat {
      border-radius: 8px;
    }

    .bulat .ico {
      width: 22px;
      height: 22px;
    }

    .motor-specs dt .ico,
    .detail-grid dt .ico {
      width: 18px;
      height: 18px;
      color: var(--accent);
    }

    .detail-grid dt {
      display: flex;
      gap: 6px;
      align-items: center;
    }

    .hero-stats dt {
      flex-direction: column;
      align-items: flex-start;
    }

    .hero-stats dt .ico {
      width: 26px;
      height: 26px;
    }

    .hero-stats>div {
      transition: transform .25s var(--ease);
    }

    .tips {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr));
      gap: 14px;
    }

    .tip {
      padding: 18px;
      display: grid;
      gap: 8px;
      align-content: start;
    }

    .tip .besar {
      width: 28px;
      height: 28px;
      color: var(--accent);
    }

    .faq {
      display: grid;
      gap: 8px;
      margin-top: 18px;
    }

    .faq summary {
      display: flex;
      justify-content: space-between;
      gap: 12px;
      padding: 13px 16px;
      font-weight: 700;
      cursor: pointer;
      list-style: none;
    }

    .faq summary::-webkit-details-marker {
      display: none;
    }

    .faq details p {
      padding: 0 16px 14px;
      color: var(--muted);
      animation: naik .35s var(--ease);
    }

    /* gerak */
    .cincin {
      --q: var(--p);
      background: conic-gradient(var(--ink) calc(var(--q) * 1%), #FFFFFF 0);
    }

    .avatar-ring {
      --q: var(--p);
      background: conic-gradient(var(--accent) calc(var(--q) * 1%), var(--line-dark) 0);
      animation: cincin 1.3s var(--ease);
    }

    .tampil .cincin {
      animation: cincin 1.3s var(--ease);
    }

    .points-bar {
      background: #FFFFFF;
    }

    .points-bar i {
      background: #111C2E;
      transform-origin: left;
    }

    .tampil .points-bar i {
      animation: isi 1.2s var(--ease) .2s both;
    }

    .js .reveal {
      transform: translate3d(0, 32px, 0) scale(.97);
      transition-delay: var(--d, 0ms);
    }

    .js .section-head.reveal {
      transform: translate3d(-36px, 0, 0);
    }

    .js .reveal.tampil {
      transform: none;
    }

    .js .motor-item.tampil:hover,
    .js .tip.tampil:hover,
    .js .voucher-ticket.tampil:hover,
    .js .profile-data>div.tampil:hover,
    .js .est-option.tampil:hover {
      transform: translateY(-5px);
      transition-delay: 0ms;
    }

    .motor-item:hover,
    .tip:hover,
    .profile-data>div:hover,
    .est-option:hover,
    .history-item:hover {
      border-color: var(--accent);
    }

    .hero-stats>div:hover {
      transform: translateY(-4px);
    }

    .hero-stats>div:hover .ico,
    .motor-item:hover .bulat .ico,
    .tip:hover .besar,
    .profile-data>div:hover .ico,
    .section-head:hover .ico,
    .btn:hover .ico,
    .subnav a:hover .ico {
      animation: goyang .65s var(--ease);
    }

    .tampil .bulat .ico,
    .tampil .besar {
      stroke-dasharray: 80;
      animation: gambar 1.2s var(--ease) both;
    }

    .riak {
      position: absolute;
      border-radius: 50%;
      background: currentColor;
      opacity: .25;
      pointer-events: none;
      animation: riak .6s ease-out forwards;
    }

    .btn:active {
      transform: scale(.96);
    }

    #totalEstimasi.denyut {
      animation: denyut .45s var(--ease);
    }

    dialog[open] {
      animation: naik .3s var(--ease);
    }

    @keyframes cincin {
      from {
        --q: 0;
      }
    }

    @keyframes isi {
      from {
        transform: scaleX(0);
      }
    }

    @keyframes naik {
      from {
        opacity: 0;
        transform: translateY(12px);
      }
    }

    @keyframes gambar {
      from {
        stroke-dashoffset: 80;
      }

      to {
        stroke-dashoffset: 0;
      }
    }

    @keyframes goyang {
      30% {
        transform: rotate(-14deg) scale(1.15);
      }

      65% {
        transform: rotate(9deg) scale(1.08);
      }
    }

    @keyframes riak {
      to {
        transform: scale(4);
        opacity: 0;
      }
    }

    @keyframes denyut {
      40% {
        transform: scale(1.18);
      }
    }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important;
      }

      .js .reveal,
      .js .section-head.reveal {
        transform: none;
      }
    }

    @media print {

      .section#ringkasan,
      .section#motor-saya,
      .section#riwayat,
      .section#data-diri {
        background: #FFFFFF;
        color: #18181B;
        --muted: #52525B;
      }
    }
  </style>
  <script>
    document.documentElement.classList.add('js');
  </script>
  <noscript>
    <style>
      .js .reveal {
        opacity: 1;
        transform: none;
      }
    </style>
  </noscript>
</head>

<body>
  <!-- Sprite Ikon SVG -->
  <svg class="hidden" style="display:none" aria-hidden="true">
    <symbol id="ic-motor" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="5.5" cy="17" r="2.5" />
      <circle cx="18.5" cy="17" r="2.5" />
      <path d="M8 17h7l-2.5-6H8M13 11l2-4h3" />
    </symbol>
    <symbol id="ic-jam" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </symbol>
    <symbol id="ic-kalender" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="ic-hadiah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M4 11h16v10H4ZM3 7h18v4H3ZM12 7v14" />
    </symbol>
    <symbol id="ic-hitung" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M5 3h14v18H5ZM8 7h8v3H8Z" />
    </symbol>
    <symbol id="ic-user" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <circle cx="12" cy="8" r="4" />
      <path d="M5 21a7 7 0 0 1 14 0" />
    </symbol>
    <symbol id="ic-kunci" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M14 6a4 4 0 0 0 5 5l-9 9a2.8 2.8 0 0 1-4-4l9-9Z" />
    </symbol>
    <symbol id="ic-cetak" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M7 8V3h10v5M7 17H4V8h16v9h-3M7 14h10v7H7Z" />
    </symbol>
    <symbol id="ic-edit" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4ZM12 20h9" />
    </symbol>
    <symbol id="ic-hapus" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6" />
    </symbol>
    <symbol id="ic-tambah" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 5v14M5 12h14" />
    </symbol>
    <symbol id="ic-salin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M9 9h11v11H9ZM5 15H4V4h11v1" />
    </symbol>
    <symbol id="ic-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="m6 9 6 6 6-6" />
    </symbol>
    <symbol id="ic-speedo" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 18a9 9 0 1 1 18 0M12 18l4-6" />
    </symbol>
    <symbol id="ic-dompet" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 7h18v13H3ZM3 7l13-4v4" />
    </symbol>
    <symbol id="ic-cek" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
      <path d="m5 12 4.5 4.5L19 7" />
    </symbol>
    <symbol id="ic-telepon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M7 2h10v20H7ZM11 18h2" />
    </symbol>
    <symbol id="ic-surat" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M3 5h18v14H3ZM3 7l9 6 9-6" />
    </symbol>
    <symbol id="ic-pin" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M12 22s7-7 7-12a7 7 0 0 0-14 0c0 5 7 12 7 12Z" />
    </symbol>
    <symbol id="ic-petir" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
      <path d="M13 2 4 14h7l-1 8 9-12h-7Z" />
    </symbol>
  </svg>

  <?php if ($notif): ?>
    <div id="notifToast" role="status" class="toast <?= ($notif['tipe'] ?? 'ok') === 'error' ? 'error' : '' ?>">
      <span><?= e((string) ($notif['pesan'] ?? '')) ?></span>
      <button type="button" onclick="tutupToast()">Tutup</button>
    </div>
  <?php endif; ?>

  <header class="topbar">
    <div class="wrap topbar-inner">
      <a href="dashboard.php" class="brand">
        <span class="brand-mark">M</span>
        <span><?= e((string) $cfgBengkel['nama_bengkel']) ?></span>
      </a>
      <a href="dashboard.php" class="btn btn-ghost-dark btn-sm">&larr; Dashboard</a>
    </div>
  </header>

  <div class="progres no-print" aria-hidden="true"></div>

  <section class="hero">
    <div class="wrap">
      <div class="hero-top">
        <div class="identity">
          <div class="avatar-ring" style="--p:<?= $kelengkapan ?>">
            <span><?= e($inisial) ?></span>
          </div>
          <div>
            <h1><?= e((string) $user['nama']) ?></h1>
            <p>Profil <?= $kelengkapan ?>% lengkap</p>
          </div>
        </div>
        <div class="hero-actions no-print">
          <button type="button" class="btn btn-ghost-dark" data-buka="modal-tambah-motor"><svg class="ico" aria-hidden="true">
              <use href="#ic-tambah" />
            </svg>Tambah motor</button>
          <a href="booking.php<?= $jadwalTerdekat ? '?motor=' . $jadwalTerdekat['motor_id'] : '' ?>" class="btn btn-primary"><svg class="ico" aria-hidden="true">
              <use href="#ic-kalender" />
            </svg>Booking servis</a>
        </div>
      </div>

      <dl class="hero-stats">
        <div>
          <dt><svg class="ico" aria-hidden="true">
              <use href="#ic-motor" />
            </svg>Motor terdaftar</dt>
          <dd class="num" data-hitung="<?= count($motors) ?>"><?= count($motors) ?></dd>
        </div>
        <div>
          <dt><svg class="ico" aria-hidden="true">
              <use href="#ic-cek" />
            </svg>Servis selesai</dt>
          <dd class="num" data-hitung="<?= $servisSelesai ?>"><?= $servisSelesai ?></dd>
        </div>
        <div>
          <dt><svg class="ico" aria-hidden="true">
              <use href="#ic-dompet" />
            </svg>Total biaya tercatat</dt>
          <dd class="num" data-hitung="<?= $totalBiaya ?>" data-rp><?= e(rupiah($totalBiaya)) ?></dd>
        </div>
      </dl>
    </div>
  </section>

  <div class="pita no-print" aria-hidden="true">
    <div>
      <?php for ($u = 0; $u < 2; $u++): foreach (array_keys($tarifAcuan) as $nama): ?>
          <span><svg class="ico" aria-hidden="true">
              <use href="#ic-petir" />
            </svg><?= e($nama) ?></span>
      <?php endforeach;
      endfor; ?>
    </div>
  </div>

  <nav class="subnav no-print" aria-label="Navigasi profil">
    <div class="wrap subnav-inner">
      <a href="#ringkasan" class="aktif"><svg class="ico" aria-hidden="true">
          <use href="#ic-jam" />
        </svg>Ringkasan</a>
      <a href="#motor-saya"><svg class="ico" aria-hidden="true">
          <use href="#ic-motor" />
        </svg>Motor saya</a>
      <a href="#riwayat"><svg class="ico" aria-hidden="true">
          <use href="#ic-kunci" />
        </svg>Riwayat servis</a>
      <a href="#estimasi"><svg class="ico" aria-hidden="true">
          <use href="#ic-hitung" />
        </svg>Estimasi</a>
      <a href="#voucher"><svg class="ico" aria-hidden="true">
          <use href="#ic-hadiah" />
        </svg>Voucher</a>
      <a href="#data-diri"><svg class="ico" aria-hidden="true">
          <use href="#ic-user" />
        </svg>Data diri</a>
      <a href="#panduan"><svg class="ico " aria-hidden="true">
          <use href="#ic-cek" />
        </svg>Panduan</a>
    </div>
  </nav>

  <main>
    <!-- RINGKASAN -->
    <section id="ringkasan" class="section">
      <div class="summary-grid">
        <div class="countdown-row reveal">
          <?php if ($jadwalTerdekat !== null): ?>
            <?php
            $sisa      = $jadwalTerdekat['sisa_hari'];
            $terlewat  = $sisa < 0;
            $angkaHari = $sisa === 0 ? '0' : (string) abs($sisa);
            ?>
            <div class="cincin" style="--p:<?= max(0, min(100, (int) round($sisa / $siklusHari * 100))) ?>">
              <strong class="num <?= $terlewat ? 'overdue' : '' ?>"><?= $angkaHari ?></strong>
            </div>
            <div class="countdown-meta">
              <h2><?= $terlewat ? 'hari lewat jadwal servis' : ($sisa === 0 ? 'jadwal servis hari ini' : 'hari menuju servis rutin') ?></h2>
              <p><?= e($jadwalTerdekat['nama_motor']) ?> (<?= e((string) $jadwalTerdekat['plat_nomor']) ?>), target <?= e(tanggalIndo($jadwalTerdekat['jatuh_tempo'])) ?>.</p>
              <a class="btn btn-primary btn-sm no-print" href="booking.php?motor=<?= $jadwalTerdekat['motor_id'] ?>"><svg class="ico" aria-hidden="true">
                  <use href="#ic-kalender" />
                </svg>Jadwalkan servis</a>
            </div>
          <?php else: ?>
            <div class="countdown-meta">
              <h2>Belum ada pengingat servis</h2>
              <p>Isi tanggal servis terakhir pada data motor agar pengingat otomatis aktif.</p>
              <button type="button" class="btn btn-dark btn-sm no-print" data-buka="modal-tambah-motor"><svg class="ico" aria-hidden="true">
                  <use href="#ic-tambah" />
                </svg>Tambah atau lengkapi motor</button>
            </div>
          <?php endif; ?>
        </div>

        <div class="points-block reveal">
          <h2 class="judul"><span class="bulat gelap"><svg class="ico" aria-hidden="true">
                <use href="#ic-hadiah" />
              </svg></span><span><span class="num" data-hitung="<?= $poin ?>"><?= $poin ?></span> poin member</span></h2>
          <div class="points-bar" aria-label="Progres poin member"><i style="width:<?= $persenPoin ?>%"></i></div>
          <p>
            <?php if ($poin >= $targetPoin): ?>
              Level Gold tercapai berdasarkan total transaksi tercatat.
            <?php else: ?>
              <?= $targetPoin - $poin ?> poin lagi menuju level Gold (1 poin per Rp1.000 nota).
            <?php endif; ?>
          </p>
        </div>
      </div>
    </section>

    <!-- MOTOR SAYA -->
    <section id="motor-saya" class="section">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-motor" />
            </svg></span>
          <div>
            <h2>Motor saya (<span class="num"><?= count($motors) ?></span>)</h2>
            <p>Kelola data kendaraan, odometer, dan catatan servis terakhir.</p>
          </div>
        </div>
        <div class="motor-toolbar no-print">
          <?php if ($motors !== []): ?>
            <label for="cari-motor" class="sr-only" style="position:absolute;width:1px;height:1px;overflow:hidden">Cari motor</label>
            <input id="cari-motor" type="search" class="motor-search" placeholder="Cari merk, tipe, plat...">
          <?php endif; ?>
          <button type="button" class="btn btn-dark" data-buka="modal-tambah-motor"><svg class="ico" aria-hidden="true">
              <use href="#ic-tambah" />
            </svg>Tambah motor</button>
        </div>
      </div>

      <?php if ($errorMotor !== ''): ?>
        <div class="alert-error"><?= e($errorMotor) ?></div>
      <?php endif; ?>

      <?php if ($motors === []): ?>
        <div class="empty-state">
          <span>Belum ada motor terdaftar di akun Anda.</span>
          <button type="button" class="btn btn-primary btn-sm no-print" data-buka="modal-tambah-motor">Tambah motor pertama</button>
        </div>
      <?php else: ?>
        <ul class="motor-list">
          <?php foreach ($motors as $m): ?>
            <?php
            $namaMotor  = trim((string) $m['merk'] . ' ' . (string) $m['tipe']);
            $jmlSelesai = $servisPerMotor[(int) $m['id']] ?? 0;
            ?>
            <li class="motor-item reveal" data-cari-motor="<?= e(strtolower($namaMotor . ' ' . $m['plat_nomor'])) ?>">
              <div class="motor-title">
                <span class="bulat gelap"><svg class="ico" aria-hidden="true">
                    <use href="#ic-motor" />
                  </svg></span>
                <div>
                  <h3><?= e($namaMotor) ?></h3>
                  <span class="plat"><?= e((string) $m['plat_nomor']) ?></span>
                </div>
              </div>

              <dl class="motor-specs">
                <div>
                  <dt title="Odometer"><svg class="ico " aria-hidden="true">
                      <use href="#ic-speedo" />
                    </svg><span class="sr">Odometer</span></dt>
                  <dd class="num"><?= number_format((int) $m['odometer'], 0, ',', '.') ?> km</dd>
                </div>
                <div>
                  <dt title="Servis terakhir"><svg class="ico " aria-hidden="true">
                      <use href="#ic-kalender" />
                    </svg><span class="sr">Servis terakhir</span></dt>
                  <dd><?= e(tanggalIndo($m['servis_terakhir'] ?? null)) ?></dd>
                </div>
                <div>
                  <dt title="Servis selesai"><svg class="ico " aria-hidden="true">
                      <use href="#ic-cek" />
                    </svg><span class="sr">Servis selesai</span></dt>
                  <dd class="num"><?= $jmlSelesai ?> kali</dd>
                </div>
              </dl>

              <div class="motor-actions no-print">
                <a class="btn btn-primary btn-sm" href="booking.php?motor=<?= (int) $m['id'] ?>"><svg class="ico" aria-hidden="true">
                    <use href="#ic-kalender" />
                  </svg>Booking</a>
                <button type="button" class="btn btn-outline btn-sm" data-edit-motor data-id="<?= (int) $m['id'] ?>" data-merk="<?= e((string) $m['merk']) ?>" data-tipe="<?= e((string) $m['tipe']) ?>" data-plat="<?= e((string) $m['plat_nomor']) ?>" data-km="<?= (int) $m['odometer'] ?>" data-servis="<?= e((string) ($m['servis_terakhir'] ?? '')) ?>"><svg class="ico" aria-hidden="true">
                    <use href="#ic-edit" />
                  </svg>Edit</button>
                <button type="button" class="btn btn-danger-outline btn-sm" data-hapus-motor data-id="<?= (int) $m['id'] ?>" data-nama="<?= e($namaMotor . ' (' . $m['plat_nomor'] . ')') ?>"><svg class="ico" aria-hidden="true">
                    <use href="#ic-hapus" />
                  </svg>Hapus</button>
              </div>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <!-- RIWAYAT SERVIS -->
    <section id="riwayat" class="section">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-kunci" />
            </svg></span>
          <div>
            <h2>Riwayat servis (<span class="num"><?= count($riwayat) ?></span>)</h2>
            <p>Data diambil dari booking dan nota bengkel. Klik baris untuk melihat rincian.</p>
          </div>
        </div>
        <button type="button" class="link-action no-print" onclick="window.print()"><svg class="ico" aria-hidden="true">
            <use href="#ic-cetak" />
          </svg>Cetak halaman</button>
      </div>

      <?php if ($errorRiwayat !== ''): ?>
        <div class="alert-error"><?= e($errorRiwayat) ?></div>
      <?php endif; ?>

      <?php if ($riwayat === [] && $errorRiwayat === ''): ?>
        <div class="empty-state">
          <span>Belum ada riwayat booking atau servis pada akun ini.</span>
          <a href="booking.php" class="btn btn-primary btn-sm no-print">Buat booking pertama</a>
        </div>
      <?php elseif ($riwayat !== []): ?>
        <div class="chips no-print" role="group" aria-label="Filter riwayat berdasarkan motor">
          <button type="button" class="chip" data-filter="semua" aria-pressed="true">Semua motor</button>
          <?php foreach ($motors as $m): ?>
            <button type="button" class="chip" data-filter="<?= (int) $m['id'] ?>" aria-pressed="false"><?= e(trim((string) $m['merk'] . ' ' . (string) $m['tipe'])) ?></button>
          <?php endforeach; ?>
        </div>

        <ol class="history-list">
          <?php foreach ($riwayat as $r): ?>
            <?php
            $tsBooking  = !empty($r['tanggal']) ? strtotime((string) $r['tanggal']) : false;
            $labelMotor = !empty($r['merk']) ? trim((string) $r['merk'] . ' ' . (string) $r['tipe']) : 'Motor telah dihapus';
            $labelPlat  = !empty($r['plat_nomor']) ? ' (' . $r['plat_nomor'] . ')' : '';
            $invoiceId  = (int) ($r['invoice_id'] ?? 0);
            $items      = $invoiceId > 0 ? ($itemsByInvoice[$invoiceId] ?? []) : [];
            $adaNota    = $invoiceId > 0 && $r['total_biaya'] !== null;
            $judulRow   = !empty($r['ringkasan_layanan']) ? (string) $r['ringkasan_layanan'] : (string) ($r['layanan'] ?? 'Servis motor');
            $statusRow  = (string) ($r['status'] ?? 'Menunggu');
            ?>
            <li class="history-item reveal" data-motor="<?= (int) ($r['motor_id'] ?? 0) ?>">
              <details>
                <summary>
                  <span class="tgl-col"><?= $tsBooking ? date('d', $tsBooking) : '-' ?><small><?= e(bulanTahunIndo($r['tanggal'] ?? null)) ?></small></span>
                  <span class="history-main"><strong><?= e($judulRow) ?></strong><span><?= e($labelMotor . $labelPlat) ?></span></span>
                  <span class="history-badge-wrap"><span class="badge <?= kelasStatus($statusRow) ?>"><?= e($statusRow) ?></span></span>
                  <?php if ($adaNota): ?>
                    <strong class="history-price"><?= e(rupiah((int) $r['total_biaya'])) ?></strong>
                  <?php else: ?>
                    <span class="history-price muted">Belum ada nota</span>
                  <?php endif; ?>
                  <svg class="chev" aria-hidden="true">
                    <use href="#ic-chevron" />
                  </svg>
                </summary>
                <div class="history-detail">
                  <dl class="detail-grid">
                    <div>
                      <dt><svg class="ico " aria-hidden="true">
                          <use href="#ic-salin" />
                        </svg>Kode booking</dt>
                      <dd class="num"><?= e((string) ($r['kode_booking'] ?? '-')) ?></dd>
                    </div>
                    <div>
                      <dt><svg class="ico " aria-hidden="true">
                          <use href="#ic-cetak" />
                        </svg>Kode nota</dt>
                      <dd class="num"><?= e((string) ($r['kode_nota'] ?? 'Belum terbit')) ?></dd>
                    </div>
                    <div>
                      <dt><svg class="ico " aria-hidden="true">
                          <use href="#ic-user" />
                        </svg>Mekanik</dt>
                      <dd><?= !empty($r['nama_mekanik']) ? e((string) $r['nama_mekanik']) : 'Belum ditugaskan' ?></dd>
                    </div>
                    <div>
                      <dt><svg class="ico " aria-hidden="true">
                          <use href="#ic-jam" />
                        </svg>Jadwal</dt>
                      <dd class="num"><?= e(tanggalIndo($r['tanggal'] ?? null)) ?><?= !empty($r['jam']) ? ' · ' . e(substr((string) $r['jam'], 0, 5)) . ' WIB' : '' ?></dd>
                    </div>
                  </dl>
                  <?php if ($items !== []): ?>
                    <table class="invoice-table">
                      <thead>
                        <tr>
                          <th>Rincian item nota</th>
                          <th>Biaya</th>
                        </tr>
                      </thead>
                      <tbody>
                        <?php foreach ($items as $it): ?>
                          <tr>
                            <td><?= e((string) $it['nama_item']) ?></td>
                            <td><?= e(rupiah((int) $it['harga'])) ?></td>
                          </tr>
                        <?php endforeach; ?>
                      </tbody>
                      <tfoot>
                        <tr>
                          <td>Total nota</td>
                          <td><?= e(rupiah((int) $r['total_biaya'])) ?></td>
                        </tr>
                      </tfoot>
                    </table>
                  <?php endif; ?>
                </div>
              </details>
            </li>
          <?php endforeach; ?>
        </ol>
        <p id="riwayatKosong" class="empty-state" hidden>Belum ada riwayat servis untuk motor yang dipilih.</p>
      <?php endif; ?>
    </section>

    <!-- ESTIMASI BIAYA -->
    <section id="estimasi" class="section no-print">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-hitung" />
            </svg></span>
          <div>
            <h2>Estimasi biaya layanan</h2>
            <p>Pilih jenis pekerjaan untuk menghitung perkiraan biaya awal.</p>
          </div>
        </div>
      </div>
      <div class="estimator-grid">
        <?php foreach ($tarifAcuan as $nama => $harga): ?>
          <label class="est-option reveal">
            <span><input type="checkbox" class="layanan-check" data-nama="<?= e($nama) ?>" value="<?= (int) $harga ?>"><?= e($nama) ?></span>
            <strong class="num"><?= e(rupiah($harga)) ?></strong>
          </label>
        <?php endforeach; ?>
      </div>
      <div class="est-footer">
        <p>Perkiraan total awal<b id="totalEstimasi" class="num">Rp0</b></p>
        <a id="btnLanjutBooking" href="booking.php" class="btn btn-primary">Lanjut booking &rarr;</a>
      </div>
    </section>

    <!-- VOUCHER AKTIF -->
    <section id="voucher" class="section no-print">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-hadiah" />
            </svg></span>
          <div>
            <h2>Voucher aktif (<span class="num"><?= count($voucher) ?></span>)</h2>
            <p>Voucher yang diaktifkan admin dan masih berlaku hari ini.</p>
          </div>
        </div>
      </div>
      <?php if ($voucher === []): ?>
        <div class="empty-state"><span>Belum ada voucher aktif saat ini.</span></div>
      <?php else: ?>
        <div class="voucher-grid">
          <?php foreach ($voucher as $idx => $v): ?>
            <article class="voucher-ticket reveal <?= $idx % 2 === 1 ? 'alt' : '' ?>">
              <div>
                <h3><?= e((string) $v['judul']) ?></h3>
                <p><?= e((string) $v['syarat']) ?></p>
              </div>
              <div class="voucher-bottom">
                <small><?= !empty($v['berlaku_sampai']) ? 'Berlaku s.d. ' . e(tanggalIndo($v['berlaku_sampai'])) : 'Tanpa batas waktu' ?></small>
                <button type="button" class="btn btn-light btn-sm" data-salin="<?= e((string) $v['kode']) ?>"><svg class="ico" aria-hidden="true">
                    <use href="#ic-salin" />
                  </svg><?= e((string) $v['kode']) ?></button>
              </div>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <!-- DATA DIRI -->
    <section id="data-diri" class="section">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-user" />
            </svg></span>
          <div>
            <h2>Data diri</h2>
            <p>Informasi akun untuk konfirmasi antrean dan nota servis.</p>
          </div>
        </div>
        <button type="button" class="btn btn-outline btn-sm no-print" data-buka="modal-profil"><svg class="ico" aria-hidden="true">
            <use href="#ic-edit" />
          </svg>Ubah data diri</button>
      </div>
      <dl class="profile-data">
        <div class="reveal"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-user" />
            </svg></span>
          <div>
            <dt>Nama lengkap</dt>
            <dd><?= !empty($user['nama']) ? e((string) $user['nama']) : 'Belum diisi' ?></dd>
          </div>
        </div>
        <div class="reveal"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-telepon" />
            </svg></span>
          <div>
            <dt>Nomor WhatsApp</dt>
            <dd class="num"><?= !empty($user['whatsapp']) ? e((string) $user['whatsapp']) : 'Belum diisi' ?></dd>
          </div>
        </div>
        <div class="reveal"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-surat" />
            </svg></span>
          <div>
            <dt>Email</dt>
            <dd><?= !empty($user['email']) ? e((string) $user['email']) : 'Belum diisi' ?></dd>
          </div>
        </div>
        <div class="reveal"><span class="bulat"><svg class="ico" aria-hidden="true">
              <use href="#ic-pin" />
            </svg></span>
          <div>
            <dt>Alamat</dt>
            <dd><?= !empty($user['alamat']) ? e((string) $user['alamat']) : 'Belum diisi' ?></dd>
          </div>
        </div>
      </dl>
    </section>
    <!-- PANDUAN -->
    <section id="panduan" class="section no-print">
      <div class="section-head reveal">
        <div class="judul"><span class="bulat"><svg class="ico " aria-hidden="true">
              <use href="#ic-cek" />
            </svg></span>
          <div>
            <h2>Panduan akun dan garasi</h2>
            <p>Kebiasaan kecil agar data motor Anda bermanfaat.</p>
          </div>
        </div>
      </div>
      <div class="tips">
        <article class="tip reveal" style="--d:0ms"><svg class="ico besar" aria-hidden="true">
            <use href="#ic-speedo" />
          </svg>
          <h3>Perbarui odometer</h3>
          <p>Catat angka terbaru agar riwayat kendaraan Anda tetap akurat.</p>
        </article>
        <article class="tip reveal" style="--d:80ms"><svg class="ico besar" aria-hidden="true">
            <use href="#ic-telepon" />
          </svg>
          <h3>Nomor WhatsApp aktif</h3>
          <p>Pastikan nomornya benar supaya bengkel mudah menghubungi Anda.</p>
        </article>
        <article class="tip reveal" style="--d:160ms"><svg class="ico besar" aria-hidden="true">
            <use href="#ic-surat" />
          </svg>
          <h3>Simpan nota</h3>
          <p>Rincian nota membantu melacak pekerjaan yang sudah dilakukan.</p>
        </article>
        <article class="tip reveal" style="--d:240ms"><svg class="ico besar" aria-hidden="true">
            <use href="#ic-kunci" />
          </svg>
          <h3>Catat keluhan</h3>
          <p>Tulis kapan dan bagaimana keluhan muncul saat membuat booking.</p>
        </article>
      </div>
      <div class="faq">
        <details class="reveal">
          <summary>Bagaimana poin member dihitung?<svg class="ico chev" aria-hidden="true">
              <use href="#ic-chevron" />
            </svg></summary>
          <p>Setiap Rp1.000 pada nota tercatat sebagai 1 poin. Level Gold tercapai pada 750 poin.</p>
        </details>
        <details class="reveal">
          <summary>Kenapa pengingat servis belum muncul?<svg class="ico chev" aria-hidden="true">
              <use href="#ic-chevron" />
            </svg></summary>
          <p>Isi tanggal servis terakhir lewat tombol Edit pada data motor.</p>
        </details>
        <details class="reveal">
          <summary>Bagaimana memakai voucher?<svg class="ico chev" aria-hidden="true">
              <use href="#ic-chevron" />
            </svg></summary>
          <p>Salin kodenya, lalu tunjukkan atau sebutkan ke petugas bengkel. Periksa syarat dan masa berlakunya.</p>
        </details>
        <details class="reveal">
          <summary>Bisakah mendaftarkan lebih dari satu motor?<svg class="ico chev" aria-hidden="true">
              <use href="#ic-chevron" />
            </svg></summary>
          <p>Bisa. Gunakan tombol Tambah motor untuk setiap kendaraan.</p>
        </details>
      </div>
    </section>
  </main>

  <footer class="wrap"><?= e((string) $cfgBengkel['nama_bengkel']) ?> Bengkel Motor</footer>

  <!-- MODALS -->
  <dialog id="modal-profil" aria-labelledby="judul-modal-profil">
    <div class="modal-head">
      <h2 id="judul-modal-profil">Ubah data diri</h2><button type="button" class="link-action" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="profil">
      <label class="field"><span>Nama lengkap</span><input type="text" name="nama" value="<?= e((string) $user['nama']) ?>" required></label>
      <label class="field"><span>Nomor WhatsApp</span><input type="tel" name="telepon" value="<?= e((string) $user['whatsapp']) ?>" required></label>
      <label class="field"><span>Email</span><input type="email" name="email" value="<?= e((string) $user['email']) ?>"></label>
      <label class="field"><span>Alamat</span><input type="text" name="alamat" value="<?= e((string) $user['alamat']) ?>"></label>
      <div class="modal-actions"><button type="button" class="btn btn-outline" data-tutup>Batal</button><button type="submit" class="btn btn-primary">Simpan profil</button></div>
    </form>
  </dialog>

  <dialog id="modal-tambah-motor" aria-labelledby="judul-modal-tambah">
    <div class="modal-head">
      <h2 id="judul-modal-tambah">Tambah motor</h2><button type="button" class="link-action" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="motor">
      <label class="field"><span>Merek</span><input name="merk" list="daftar-merk" maxlength="30" required placeholder="Honda"></label>
      <datalist id="daftar-merk">
        <option value="Honda"></option>
        <option value="Yamaha"></option>
        <option value="Suzuki"></option>
        <option value="Kawasaki"></option>
      </datalist>
      <label class="field"><span>Tipe</span><input name="tipe" maxlength="40" required placeholder="Vario 160"></label>
      <label class="field"><span>Plat nomor</span><input name="plat" maxlength="15" required style="text-transform:uppercase" value="<?= count($motors) === 0 ? e((string) $user['plat_nomor']) : '' ?>" placeholder="B 1234 XYZ"></label>
      <label class="field"><span>Odometer (km)</span><input name="km" type="number" inputmode="numeric" min="0" max="999999" required placeholder="12000"></label>
      <label class="field"><span>Tanggal servis terakhir (opsional)</span><input name="servis_terakhir" type="date" max="<?= date('Y-m-d') ?>"></label>
      <div class="modal-actions"><button type="button" class="btn btn-outline" data-tutup>Batal</button><button type="submit" class="btn btn-primary">Simpan motor</button></div>
    </form>
  </dialog>

  <dialog id="modal-edit-motor" aria-labelledby="judul-modal-edit">
    <div class="modal-head">
      <h2 id="judul-modal-edit">Edit data motor</h2><button type="button" class="link-action" data-tutup>Tutup</button>
    </div>
    <form method="post" action="../../backend/config/profil.php">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="edit_motor">
      <input type="hidden" name="motor_id" id="edit-motor-id" value="">
      <label class="field"><span>Merek</span><input id="edit-merk" name="merk" list="daftar-merk" maxlength="30" required></label>
      <label class="field"><span>Tipe</span><input id="edit-tipe" name="tipe" maxlength="40" required></label>
      <label class="field"><span>Plat nomor</span><input id="edit-plat" name="plat" maxlength="15" required style="text-transform:uppercase"></label>
      <label class="field"><span>Odometer (km)</span><input id="edit-km" name="km" type="number" inputmode="numeric" min="0" max="999999" required></label>
      <label class="field"><span>Tanggal servis terakhir (opsional)</span><input id="edit-servis" name="servis_terakhir" type="date" max="<?= date('Y-m-d') ?>"></label>
      <div class="modal-actions"><button type="button" class="btn btn-outline" data-tutup>Batal</button><button type="submit" class="btn btn-primary">Simpan perubahan</button></div>
    </form>
  </dialog>

  <dialog id="modal-hapus-motor" aria-labelledby="judul-modal-hapus">
    <div class="modal-head">
      <h2 id="judul-modal-hapus">Hapus motor</h2><button type="button" class="link-action" data-tutup>Tutup</button>
    </div>
    <p class="confirm-copy">Anda yakin ingin menghapus data <strong id="hapus-motor-nama"></strong> dari garasi Anda?</p>
    <form method="post" action="../../backend/config/profil.php">
      <input type="hidden" name="token" value="<?= e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="hapus_motor">
      <input type="hidden" name="motor_id" id="hapus-motor-id" value="">
      <div class="modal-actions"><button type="button" class="btn btn-outline" data-tutup>Batal</button><button type="submit" class="btn btn-danger-outline">Ya, hapus motor</button></div>
    </form>
  </dialog>

  <script>
    const diam = matchMedia('(prefers-reduced-motion: reduce)').matches;
    const muncul = document.querySelectorAll('.reveal');
    if ('IntersectionObserver' in window) {
      const io = new IntersectionObserver(es => es.forEach(x => {
        if (!x.isIntersecting) return;
        x.target.classList.add('tampil');
        io.unobserve(x.target);
      }), {
        threshold: 0.05
      });
      muncul.forEach(el => io.observe(el));
    } else {
      muncul.forEach(el => el.classList.add('tampil'));
    }
    addEventListener('beforeprint', () => muncul.forEach(el => el.classList.add('tampil')));

    if (!diam) {
      document.querySelectorAll('[data-hitung]').forEach(el => {
        const target = Number(el.dataset.hitung),
          rp = el.hasAttribute('data-rp');
        let mulai;
        requestAnimationFrame(function langkah(t) {
          mulai ??= t;
          const p = Math.min((t - mulai) / 900, 1);
          const n = Math.round(target * (1 - Math.pow(1 - p, 3)));
          el.textContent = rp ? 'Rp' + n.toLocaleString('id-ID') : String(n);
          if (p < 1) requestAnimationFrame(langkah);
        });
      });
    }

    const garis = document.querySelector('.progres');
    addEventListener('scroll', () => {
      const maks = document.documentElement.scrollHeight - innerHeight;
      garis.style.transform = `scaleX(${maks > 0 ? Math.min(1, Math.max(0, scrollY / maks)) : 0})`;
    }, {
      passive: true
    });

    const notifToast = document.getElementById('notifToast');

    function tutupToast() {
      notifToast?.classList.remove('tampil');
    }
    if (notifToast) {
      requestAnimationFrame(() => notifToast.classList.add('tampil'));
      setTimeout(tutupToast, 4200);
    }

    function tampilToast(teks, error = false) {
      const el = document.createElement('div');
      el.className = 'toast' + (error ? ' error' : '');
      el.setAttribute('role', 'status');
      el.textContent = teks;
      document.body.appendChild(el);
      requestAnimationFrame(() => el.classList.add('tampil'));
      setTimeout(() => {
        el.classList.remove('tampil');
        setTimeout(() => el.remove(), 300);
      }, 2600);
    }

    document.querySelectorAll('[data-buka]').forEach(btn => btn.addEventListener('click', () => document.getElementById(btn.dataset.buka)?.showModal()));
    document.querySelectorAll('[data-tutup]').forEach(btn => btn.addEventListener('click', () => btn.closest('dialog')?.close()));
    document.querySelectorAll('dialog').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target !== dlg) return;
        const r = dlg.getBoundingClientRect();
        if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) dlg.close();
      });
    });

    const modalEdit = document.getElementById('modal-edit-motor');
    document.querySelectorAll('[data-edit-motor]').forEach(btn => {
      btn.addEventListener('click', () => {
        document.getElementById('edit-motor-id').value = btn.dataset.id || '';
        document.getElementById('edit-merk').value = btn.dataset.merk || '';
        document.getElementById('edit-tipe').value = btn.dataset.tipe || '';
        document.getElementById('edit-plat').value = btn.dataset.plat || '';
        document.getElementById('edit-km').value = btn.dataset.km || '0';
        document.getElementById('edit-servis').value = btn.dataset.servis || '';
        modalEdit?.showModal();
      });
    });

    const modalHapus = document.getElementById('modal-hapus-motor');
    document.querySelectorAll('[data-hapus-motor]').forEach(btn => {
      btn.addEventListener('click', () => {
        document.getElementById('hapus-motor-id').value = btn.dataset.id || '';
        document.getElementById('hapus-motor-nama').textContent = btn.dataset.nama || 'motor ini';
        modalHapus?.showModal();
      });
    });

    document.getElementById('cari-motor')?.addEventListener('input', ev => {
      const q = ev.target.value.trim().toLowerCase();
      document.querySelectorAll('[data-cari-motor]').forEach(li => {
        li.style.display = (li.dataset.cariMotor || '').includes(q) ? '' : 'none';
      });
    });

    const navLinks = document.querySelectorAll('.subnav a');
    if ('IntersectionObserver' in window) {
      const observer = new IntersectionObserver(entries => {
        entries.forEach(entry => {
          if (entry.isIntersecting) navLinks.forEach(a => a.classList.toggle('aktif', a.hash === '#' + entry.target.id));
        });
      }, {
        rootMargin: '-30% 0px -60% 0px'
      });
      document.querySelectorAll('main section[id]').forEach(sec => observer.observe(sec));
    }

    document.querySelectorAll('[data-filter]').forEach(btn => {
      btn.addEventListener('click', () => {
        document.querySelectorAll('[data-filter]').forEach(x => x.setAttribute('aria-pressed', x === btn ? 'true' : 'false'));
        let jumlah = 0;
        document.querySelectorAll('.history-item').forEach(li => {
          const cocok = btn.dataset.filter === 'semua' || li.dataset.motor === btn.dataset.filter;
          li.hidden = !cocok;
          if (cocok) jumlah++;
        });
        const kosong = document.getElementById('riwayatKosong');
        if (kosong) kosong.hidden = jumlah > 0;
      });
    });

    const cekLayanan = document.querySelectorAll('.layanan-check');
    const totalEl = document.getElementById('totalEstimasi');
    const bookingBtn = document.getElementById('btnLanjutBooking');
    cekLayanan.forEach(input => input.addEventListener('change', () => {
      const terpilih = [...cekLayanan].filter(x => x.checked);
      const total = terpilih.reduce((acc, x) => acc + Number(x.value), 0);
      if (totalEl) totalEl.textContent = 'Rp' + total.toLocaleString('id-ID');
      if (bookingBtn) bookingBtn.href = terpilih.length > 0 ? 'booking.php?layanan=' + encodeURIComponent(terpilih.map(x => x.dataset.nama).join(', ')) : 'booking.php';
    }));

    document.querySelectorAll('[data-salin]').forEach(btn => btn.addEventListener('click', async () => {
      const kode = btn.dataset.salin || '';
      try {
        await navigator.clipboard.writeText(kode);
        tampilToast('Kode ' + kode + ' berhasil disalin.');
      } catch {
        tampilToast('Salin manual kode: ' + kode);
      }
    }));

    if (!diam) {
      document.addEventListener('pointerdown', ev => {
        const b = ev.target.closest('.btn');
        if (!b) return;
        const r = b.getBoundingClientRect(),
          u = Math.max(r.width, r.height) / 2,
          i = document.createElement('i');
        i.className = 'riak';
        Object.assign(i.style, {
          width: u + 'px',
          height: u + 'px',
          left: ev.clientX - r.left - u / 2 + 'px',
          top: ev.clientY - r.top - u / 2 + 'px'
        });
        b.append(i);
        setTimeout(() => i.remove(), 650);
      });
      cekLayanan.forEach(x => x.addEventListener('change', () => {
        totalEl.classList.remove('denyut');
        void totalEl.offsetWidth;
        totalEl.classList.add('denyut');
      }));
    }
  </script>
</body>

</html>