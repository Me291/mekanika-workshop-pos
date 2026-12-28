<?php
// frontend/user/dashboard.php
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

$userId   = (int) $_SESSION['user_id'];
$namaUser = (string) ($_SESSION['nama'] ?? 'Pelanggan');
$inisial  = strtoupper(mb_substr(trim($namaUser), 0, 1)) ?: 'M';

$notif = $_SESSION['notif_android'] ?? null;
unset($_SESSION['notif_android']);

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $angka): string
{
  return 'Rp' . number_format((float) $angka, 0, ',', '.');
}

// 0. Pengaturan bengkel dari DB/JSON (sinkron dengan index.php & admin)
$cfgBengkel = [
  'nama_bengkel'          => 'Mekanika',
  'jam_buka'              => '08:00',
  'jam_tutup'             => '17:00',
  'interval_servis_bulan' => 3,
  'interval_oli_km'       => 2500,
];
$fileCfg = __DIR__ . '/../../backend/config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
  $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
  if (is_array($rawCfg)) {
    $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
  }
}
$jamBukaFmt  = str_replace(':', '.', substr((string) $cfgBengkel['jam_buka'], 0, 5));
$jamTutupFmt = str_replace(':', '.', substr((string) $cfgBengkel['jam_tutup'], 0, 5));
$intervalBln = max(1, (int) ($cfgBengkel['interval_servis_bulan'] ?? 3));
$intervalKm  = max(500, (int) ($cfgBengkel['interval_oli_km'] ?? 2500));

// 1. Statistik Hero & Servis Aktif
$totalMotor = 0;
try {
  $stmt = $pdo->prepare('SELECT COUNT(*) FROM motors WHERE user_id = ?');
  $stmt->execute([$userId]);
  $totalMotor = (int) $stmt->fetchColumn();
} catch (PDOException) {
  $totalMotor = 0;
}

$totalAktif  = 0;
$servisAktif = null;
try {
  $stmt = $pdo->prepare("
    SELECT COUNT(*) FROM bookings
    WHERE user_id = ? AND status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')
  ");
  $stmt->execute([$userId]);
  $totalAktif = (int) $stmt->fetchColumn();

  $stmtAktif = $pdo->prepare("
    SELECT b.*, m.merk, m.tipe, m.plat_nomor
    FROM bookings b
    JOIN motors m ON m.id = b.motor_id
    WHERE b.user_id = ? AND b.status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')
    ORDER BY b.created_at DESC
    LIMIT 1
  ");
  $stmtAktif->execute([$userId]);
  $servisAktif = $stmtAktif->fetch(PDO::FETCH_ASSOC) ?: null;
} catch (PDOException) {
  $totalAktif  = 0;
  $servisAktif = null;
}

// 2. Daftar Motor Saya
$motors = [];
try {
  $stmtMotor = $pdo->prepare('SELECT * FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $motors = [];
}

// 3. Riwayat Servis & Invoice + Rincian Item Pesanan
$totalRiwayat     = 0;
$totalPengeluaran = 0;
$riwayat          = [];
$invoiceItems     = [];
try {
  $stmt = $pdo->prepare('SELECT COUNT(*), COALESCE(SUM(total_biaya), 0) FROM invoices WHERE user_id = ?');
  $stmt->execute([$userId]);
  $rowInv = $stmt->fetch(PDO::FETCH_NUM);
  $totalRiwayat     = (int) ($rowInv[0] ?? 0);
  $totalPengeluaran = (float) ($rowInv[1] ?? 0);

  $stmtRiwayat = $pdo->prepare("
    SELECT i.*, m.merk, m.tipe, m.plat_nomor, b.kode_booking, b.layanan AS layanan_booking
    FROM invoices i
    JOIN motors m ON m.id = i.motor_id
    LEFT JOIN bookings b ON b.id = i.booking_id
    WHERE i.user_id = ?
    ORDER BY COALESCE(i.tanggal_bayar, i.created_at) DESC, i.id DESC
    LIMIT 6
  ");
  $stmtRiwayat->execute([$userId]);
  $riwayat = $stmtRiwayat->fetchAll(PDO::FETCH_ASSOC);

  if ($riwayat !== []) {
    $ids          = array_column($riwayat, 'id');
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtItems    = $pdo->prepare("SELECT * FROM invoice_items WHERE invoice_id IN ($placeholders) ORDER BY id ASC");
    $stmtItems->execute($ids);
    foreach ($stmtItems->fetchAll(PDO::FETCH_ASSOC) as $it) {
      $invoiceItems[(int) $it['invoice_id']][] = $it;
    }
  }
} catch (PDOException) {
  $totalRiwayat     = 0;
  $totalPengeluaran = 0;
  $riwayat          = [];
}

// 4. Notifikasi
$notifikasiList = [];
$jumlahNotif    = 0;
try {
  $stmtNotif = $pdo->prepare('SELECT * FROM notifications WHERE user_id = ? ORDER BY created_at DESC LIMIT 6');
  $stmtNotif->execute([$userId]);
  $notifikasiList = $stmtNotif->fetchAll(PDO::FETCH_ASSOC);

  $stmtUnread = $pdo->prepare('SELECT COUNT(*) FROM notifications WHERE user_id = ? AND sudah_dibaca = 0');
  $stmtUnread->execute([$userId]);
  $jumlahNotif = (int) $stmtUnread->fetchColumn();
} catch (PDOException) {
  $notifikasiList = [];
  $jumlahNotif    = 0;
}

$urutanStatus = [
  'Menunggu'           => ['step' => 1, 'persen' => 20],
  'Dikerjakan'         => ['step' => 2, 'persen' => 50],
  'Menunggu Sparepart' => ['step' => 3, 'persen' => 75],
  'Selesai'            => ['step' => 4, 'persen' => 100],
];
$stepAktif   = $servisAktif ? ($urutanStatus[$servisAktif['status']]['step'] ?? 1) : 0;
$persenAktif = $servisAktif ? ($urutanStatus[$servisAktif['status']]['persen'] ?? 20) : 0;
?>
<?php
// ── TAMBAHAN: data section landing (hanya membaca, logika sama dengan index.php) ──
function lp_tabel(PDO $pdo, array $kandidat): ?string
{
  foreach ($kandidat as $t) {
    try {
      $st = $pdo->prepare('SELECT TABLE_NAME FROM information_schema.tables WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1');
      $st->execute([$t]);
      if ($nama = $st->fetchColumn()) return (string) $nama;
    } catch (PDOException) {
    }
  }
  return null;
}
function lp_kolom(PDO $pdo, string $tabel): array
{
  try {
    return array_column($pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  } catch (PDOException) {
    return [];
  }
}
function lp_pilih(array $cols, array $kandidat): ?string
{
  foreach ($kandidat as $k) if (in_array($k, $cols, true)) return $k;
  return null;
}

$cfgBengkel += ['kuota_harian' => 25, 'whatsapp_cs' => '', 'alamat' => ''];
if ($t = lp_tabel($pdo, ['pengaturan_bengkel', 'pengaturan', 'settings', 'konfigurasi'])) {
  $c = lp_kolom($pdo, $t);
  $kk = lp_pilih($c, ['kunci', 'key_name', 'nama_pengaturan', 'config_key', 'key']);
  $kv = lp_pilih($c, ['nilai', 'value', 'isi', 'config_value']);
  if ($kk && $kv) {
    try {
      foreach ($pdo->query("SELECT `$kk` AS k, `$kv` AS v FROM `$t`")->fetchAll(PDO::FETCH_ASSOC) as $rc) {
        if (array_key_exists((string) $rc['k'], $cfgBengkel)) $cfgBengkel[(string) $rc['k']] = $rc['v'];
      }
    } catch (PDOException) {
    }
  }
  $jamBukaFmt  = str_replace(':', '.', substr((string) $cfgBengkel['jam_buka'], 0, 5));
  $jamTutupFmt = str_replace(':', '.', substr((string) $cfgBengkel['jam_tutup'], 0, 5));
  $intervalBln = max(1, (int) $cfgBengkel['interval_servis_bulan']);
  $intervalKm  = max(500, (int) $cfgBengkel['interval_oli_km']);
}

$antre = ['menunggu' => 0, 'dikerjakan' => 0];
try {
  $r = $pdo->query("SELECT SUM(CASE WHEN status = 'Menunggu' THEN 1 ELSE 0 END) AS menunggu, SUM(CASE WHEN status IN ('Dikerjakan','Menunggu Sparepart') THEN 1 ELSE 0 END) AS dikerjakan FROM bookings WHERE DATE(tanggal) = CURDATE() OR status IN ('Menunggu','Dikerjakan','Menunggu Sparepart')")->fetch(PDO::FETCH_ASSOC);
  $antre = ['menunggu' => (int) ($r['menunggu'] ?? 0), 'dikerjakan' => (int) ($r['dikerjakan'] ?? 0)];
} catch (PDOException) {
}

$daftarLayanan = [];
if ($t = lp_tabel($pdo, ['layanans', 'layanan', 'services'])) {
  $c = lp_kolom($pdo, $t);
  $kn = lp_pilih($c, ['nama_layanan', 'nama', 'judul', 'name']);
  $kh = lp_pilih($c, ['harga', 'tarif', 'biaya', 'price']);
  $kd = lp_pilih($c, ['estimasi_menit', 'durasi_menit', 'durasi', 'estimasi']);
  $ks = lp_pilih($c, ['deskripsi', 'keterangan', 'catatan']);
  $ka = lp_pilih($c, ['is_active', 'aktif', 'status_aktif']);
  if ($kn && $kh) {
    try {
      $sql = "SELECT `$kn` AS nama, `$kh` AS harga" . ($kd ? ", `$kd` AS durasi" : ', 30 AS durasi') . ($ks ? ", `$ks` AS deskripsi" : ", '' AS deskripsi") . " FROM `$t`" . ($ka ? " WHERE `$ka` = 1" : '') . ' ORDER BY id ASC LIMIT 24';
      $daftarLayanan = $pdo->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {
    }
  }
}

$daftarUlasan = [];
if ($t = lp_tabel($pdo, ['ulasan', 'reviews', 'testimoni'])) {
  try {
    $daftarUlasan = $pdo->query("SELECT nama_pelanggan, rating, komentar, balasan_admin, created_at FROM `$t` WHERE is_published = 1 ORDER BY id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
  } catch (PDOException) {
  }
}

$mekanikList = [];
if ($t = lp_tabel($pdo, ['mekanik', 'mekaniks', 'mechanics', 'teknisi'])) {
  $c = lp_kolom($pdo, $t);
  $kn = lp_pilih($c, ['nama', 'nama_mekanik', 'nama_lengkap']);
  $ks = lp_pilih($c, ['spesialisasi', 'keahlian']);
  $kt = lp_pilih($c, ['status', 'status_kerja']);
  if ($kn) {
    try {
      $mekanikList = $pdo->query("SELECT `$kn` AS nama" . ($ks ? ", `$ks` AS spesialisasi" : ", 'Umum' AS spesialisasi") . " FROM `$t`" . ($kt ? " WHERE LOWER(TRIM(`$kt`)) = 'aktif'" : '') . ' ORDER BY id ASC LIMIT 4')->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException) {
    }
  }
}

// Token yang sama dipakai handler ulasan di index.php
if (empty($_SESSION['csrf_index'])) {
  $_SESSION['csrf_index'] = bin2hex(random_bytes(32));
}
$waDigits = preg_replace('/\D+/', '', (string) $cfgBengkel['whatsapp_cs']) ?? '';

// ── Khusus tampilan: diturunkan dari data di atas, tanpa query tambahan ──
$jamKini   = date('H:i');
$sedangBuka = date('N') < 7 && $jamKini >= substr((string) $cfgBengkel['jam_buka'], 0, 5) && $jamKini < substr((string) $cfgBengkel['jam_tutup'], 0, 5);
$hari      = ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'];
$bulan     = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
$tanggalKini = $hari[(int) date('w')] . ', ' . date('j') . ' ' . $bulan[(int) date('n')] . ' ' . date('Y');

$jadwal = [];
foreach ($motors as $m) {
  $item = ['m' => $m, 'tempo' => null, 'sisa' => null, 'porsi' => 0.0];
  $awal = !empty($m['servis_terakhir']) ? strtotime((string) $m['servis_terakhir']) : false;
  if ($awal) {
    $akhir         = strtotime("+{$intervalBln} months", $awal);
    $item['tempo'] = $akhir;
    $item['sisa']  = (int) floor(($akhir - strtotime('today')) / 86400);
    $item['porsi'] = min(1, max(0, (time() - $awal) / max(1, $akhir - $awal)));
  }
  $jadwal[(int) $m['id']] = $item;
}
$urutJadwal = array_values($jadwal);
usort($urutJadwal, fn($a, $b) => ($a['sisa'] ?? PHP_INT_MIN) <=> ($b['sisa'] ?? PHP_INT_MIN));

$labelSisa = function (?int $sisa): string {
  if ($sisa === null) return 'Belum ada catatan servis';
  if ($sisa < 0) return 'Terlewat ' . abs($sisa) . ' hari';
  if ($sisa === 0) return 'Jatuh tempo hari ini';
  return $sisa . ' hari lagi';
};

$perluKonfirmasi = count(array_filter($notifikasiList, fn($n) => ($n['tipe'] ?? '') === 'konfirmasi_biaya' && (($n['status_konfirmasi'] ?? 'pending') === 'pending')));
$rataNota   = $totalRiwayat > 0 ? $totalPengeluaran / $totalRiwayat : 0;
$grafik     = array_reverse($riwayat);
$maksGrafik = max(1, ...array_merge([1], array_map(fn($r) => (int) $r['total_biaya'], $grafik)));
$statusKini = (string) ($servisAktif['status'] ?? '');
$kelasBay   = ['Menunggu' => 'bay-antre', 'Dikerjakan' => 'bay-kerja', 'Menunggu Sparepart' => 'bay-part'][$statusKini] ?? 'bay-kosong';
$pesanBay   = [
  'Menunggu'           => 'Motor Anda sudah masuk antrean.',
  'Dikerjakan'         => 'Mekanik sedang mengerjakan motor Anda.',
  'Menunggu Sparepart' => 'Pengerjaan menunggu sparepart datang.',
][$statusKini] ?? 'Lift servis kosong. Siap untuk jadwal Anda.';

function ikon(string $n, string $kelas = ''): string
{
  return '<svg class="ic ' . $kelas . '" aria-hidden="true"><use href="#i-' . $n . '"/></svg>';
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
  <title>Beranda | <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
  <style>
    /* Hallmark · redesign: full · shape: app screen · tema: interior bengkel, warna solid per section · permintaan user: font kecil, lebar penuh */
    :root {
      --lantai: #ECEBE6;
      --kertas: #FBFAF7;
      --baja: #1E2629;
      --baja-2: #2B3639;
      --baja-3: #3D4B4F;
      --tinta: #1B2224;
      --redup: #5A6568;
      --garis: #D9D7CF;
      --terang: #F4F3EE;
      --samar: #A9B5B7;
      --oranye: #C4470F;
      --oranye-tua: #9C370A;
      --kuning: #F2B821;
      --kuning-muda: #FBEBB8;
      --hijau: #1F7A55;
      --merah: #B3261E;
      --tirai: rgb(16 22 24 / .68);
      --f-judul: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
      --f-isi: system-ui, -apple-system, 'Segoe UI', Roboto, Arial, sans-serif;
      --ease: cubic-bezier(.22, 1, .36, 1);
      --r: 10px;
    }

    * {
      box-sizing: border-box;
      margin: 0;
      padding: 0
    }

    html,
    body {
      overflow-x: clip
    }

    html {
      scroll-behavior: smooth
    }

    body {
      background: var(--lantai);
      color: var(--tinta);
      font: 500 12.5px/1.55 var(--f-isi);
      font-variant-numeric: tabular-nums;
      -webkit-font-smoothing: antialiased
    }

    h1,
    h2,
    h3,
    .angka {
      font-family: var(--f-judul);
      font-weight: 700;
      line-height: 1.15;
      overflow-wrap: break-word;
      min-width: 0
    }

    h1 {
      font-size: 24px
    }

    h2 {
      font-size: 18px
    }

    h3 {
      font-size: 15px
    }

    a {
      color: inherit;
      text-decoration: none
    }

    ul,
    ol {
      list-style: none
    }

    :focus-visible {
      outline: 2px solid var(--oranye);
      outline-offset: 2px
    }

    .ic {
      width: 16px;
      height: 16px;
      flex: none;
      fill: none;
      stroke: currentColor;
      stroke-width: 1.8;
      stroke-linecap: round;
      stroke-linejoin: round
    }

    .redup {
      color: var(--redup)
    }

    .sr {
      position: absolute;
      width: 1px;
      height: 1px;
      overflow: hidden;
      clip-path: inset(50%)
    }

    /* Kerangka */
    .merek {
      display: flex;
      align-items: center;
      gap: 10px;
      font: 700 18px var(--f-judul);
      padding: 0 6px
    }

    .merek b {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      background: var(--oranye);
      display: grid;
      place-items: center;
      font-size: 15px
    }

    .menu {
      display: grid;
      gap: 3px
    }

    .menu a {
      display: flex;
      align-items: center;
      gap: 10px;
      padding: 9px 10px;
      border-radius: 8px;
      color: var(--samar);
      transition: background-color .2s, color .2s, transform .2s var(--ease)
    }

    .menu a:hover {
      background: var(--baja-2);
      color: var(--terang);
      transform: translateX(3px)
    }

    .menu a.aktif {
      background: var(--baja-3);
      color: var(--terang)
    }

    .menu em {
      margin-left: auto;
      font-style: normal;
      background: var(--oranye);
      color: var(--terang);
      border-radius: 99px;
      padding: 0 7px;
      font-size: 11px
    }

    .atas {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 12px;
      flex-wrap: wrap;
      padding: 16px 0
    }

    .aksi {
      display: flex;
      gap: 8px;
      flex-wrap: wrap
    }

    #progres {
      position: fixed;
      inset: 0 0 auto;
      height: 3px;
      background: var(--oranye);
      transform: scaleX(0);
      transform-origin: left;
      z-index: 40
    }

    .btn {
      display: inline-flex;
      align-items: center;
      justify-content: center;
      gap: 7px;
      min-height: 36px;
      padding: 0 13px;
      border-radius: 8px;
      border: 1px solid var(--garis);
      background: var(--kertas);
      color: var(--tinta);
      font: 700 12px var(--f-isi);
      cursor: pointer;
      white-space: nowrap;
      transition: transform .2s var(--ease), background-color .2s, border-color .2s
    }

    .btn:hover {
      transform: translateY(-2px);
      border-color: var(--tinta)
    }

    .btn:active {
      transform: translateY(0) scale(.97)
    }

    .btn-utama {
      background: var(--oranye);
      border-color: var(--oranye);
      color: var(--terang)
    }

    .btn-utama:hover {
      background: var(--oranye-tua);
      border-color: var(--oranye-tua)
    }

    .btn .ic {
      transition: transform .25s var(--ease)
    }

    .btn:hover .ic {
      transform: rotate(-10deg) scale(1.12)
    }

    .lonceng {
      position: relative;
      width: 38px;
      padding: 0
    }

    .lonceng em {
      position: absolute;
      text-align: center;
      padding: 0 4px;
      top: -6px;
      right: -6px;
      min-width: 17px;
      border-radius: 99px;
      background: var(--oranye);
      color: var(--terang);
      font: 700 10px/17px var(--f-isi);
      font-style: normal
    }

    .ada .ic {
      animation: dering 3.5s ease-in-out infinite;
      transform-origin: 50% 0
    }

    .panel {
      background: var(--kertas);
      border: 1px solid var(--garis);
      border-radius: var(--r);
      padding: 16px;
      min-width: 0
    }

    .kepala {
      display: flex;
      align-items: center;
      justify-content: space-between;
      gap: 10px;
      flex-wrap: wrap;
      margin-bottom: 12px
    }

    .kepala h2 {
      display: flex;
      align-items: center;
      gap: 8px
    }

    .kepala h2 .ic {
      color: var(--oranye);
      width: 18px;
      height: 18px
    }

    .dua {
      display: grid;
      grid-template-columns: minmax(0, 1.7fr) minmax(0, 1fr);
      gap: 14px;
      margin-bottom: 14px;
      scroll-margin-top: 12px
    }

    .cap {
      display: inline-flex;
      align-items: center;
      gap: 5px;
      padding: 3px 9px;
      border-radius: 6px;
      font: 700 11px var(--f-isi);
      background: var(--kuning-muda);
      color: var(--tinta)
    }

    .cap-hijau {
      background: var(--hijau);
      color: var(--terang)
    }

    .cap-merah {
      background: var(--merah);
      color: var(--terang)
    }

    /* Adegan interior bengkel */
    .adegan {
      position: relative;
      background: var(--baja);
      border-radius: var(--r);
      overflow: hidden;
      display: flex;
      flex-direction: column
    }

    .adegan svg.ruang {
      display: block;
      width: 100%;
      height: 100%;
      min-height: 260px;
      flex: 1
    }

    .adegan figcaption {
      display: flex;
      align-items: center;
      gap: 8px;
      color: var(--terang);
      padding: 10px 14px;
      background: var(--baja-2)
    }

    .d {
      fill: var(--baja)
    }

    .d2 {
      fill: var(--baja-2)
    }

    .d3 {
      fill: var(--baja-3)
    }

    .s {
      fill: var(--samar)
    }

    .t {
      fill: var(--terang)
    }

    .o {
      fill: var(--oranye)
    }

    .k {
      fill: var(--kuning)
    }

    .h {
      fill: var(--hijau)
    }

    .m {
      fill: var(--merah)
    }

    .gs {
      fill: none;
      stroke: var(--samar);
      stroke-width: 5;
      stroke-linecap: round;
      stroke-linejoin: round
    }

    .gt {
      fill: none;
      stroke: var(--terang);
      stroke-width: 6;
      stroke-linecap: round;
      stroke-linejoin: round
    }

    .go {
      fill: none;
      stroke: var(--oranye);
      stroke-width: 9;
      stroke-linecap: round;
      stroke-linejoin: round
    }

    .gk {
      fill: none;
      stroke: var(--kuning);
      stroke-width: 4;
      stroke-linecap: round
    }

    .ruang text {
      font: 700 17px var(--f-judul);
      fill: var(--terang)
    }

    .ruang text.gelap {
      fill: var(--tinta)
    }

    .lampu {
      transform-origin: top center;
      transform-box: fill-box;
      animation: ayun 5s ease-in-out infinite alternate
    }

    .kipas,
    .roda {
      transform-box: fill-box;
      transform-origin: center
    }

    .kipas {
      animation: putar 9s linear infinite
    }

    .bay-kerja .roda {
      animation: putar 1.6s linear infinite
    }

    .bay-kerja .motor {
      animation: getar .45s ease-in-out infinite alternate
    }

    .percik {
      opacity: 0
    }

    .bay-kerja .percik {
      animation: percik 1.1s ease-out infinite
    }

    .angkat {
      animation: angkat 1.2s var(--ease) both
    }

    .paket {
      animation: apung 2.2s ease-in-out infinite alternate
    }

    /* Tiket servis */
    .tiket {
      display: flex;
      flex-direction: column;
      gap: 10px
    }

    .plat {
      align-self: flex-start;
      background: var(--baja);
      color: var(--terang);
      border-radius: 7px;
      padding: 5px 14px;
      font: 700 20px var(--f-judul)
    }

    .rinci {
      display: grid;
      grid-template-columns: auto 1fr;
      gap: 7px 10px;
      align-items: start
    }

    .rinci .ic {
      color: var(--oranye);
      margin-top: 2px
    }

    .rel-progres {
      height: 8px;
      border-radius: 99px;
      background: var(--garis);
      overflow: hidden
    }

    .rel-progres i {
      display: block;
      height: 100%;
      background: var(--oranye);
      transform-origin: left;
      transform: scaleX(var(--p));
      animation: isi 1.3s var(--ease) .3s both
    }

    .dorong {
      margin-top: auto
    }

    .peringatan {
      display: flex;
      align-items: center;
      gap: 10px;
      background: var(--kuning-muda);
      border: 1px solid var(--kuning);
      border-radius: var(--r);
      padding: 10px 14px;
      margin-bottom: 14px
    }

    .peringatan .btn {
      margin-left: auto
    }

    .angka-baris {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      background: var(--kertas);
      border: 1px solid var(--garis);
      border-radius: var(--r);
      margin-bottom: 14px
    }

    .angka-baris div {
      display: grid;
      grid-template-columns: auto 1fr;
      column-gap: 12px;
      padding: 13px 16px;
      align-items: center
    }

    .angka-baris div+div {
      border-left: 1px solid var(--garis)
    }

    .angka-baris .ic {
      grid-row: span 3;
      width: 26px;
      height: 26px;
      color: var(--oranye)
    }

    .angka-baris .angka {
      font-size: 22px
    }

    .angka-baris small {
      font-size: 11px;
      color: var(--redup)
    }

    /* Tahapan */
    .tahap {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      margin-top: 16px;
      text-align: center
    }

    .tahap li {
      position: relative;
      display: grid;
      justify-items: center;
      gap: 6px;
      color: var(--redup)
    }

    .tahap li+li::before {
      content: '';
      position: absolute;
      top: 18px;
      right: calc(50% + 24px);
      width: calc(100% - 48px);
      height: 2px;
      background: var(--garis)
    }

    .tahap li.lewat::before {
      background: var(--tinta)
    }

    .tahap span {
      width: 38px;
      height: 38px;
      border-radius: 50%;
      display: grid;
      place-items: center;
      border: 1px solid var(--garis);
      background: var(--kertas);
      position: relative
    }

    .tahap .lewat {
      color: var(--tinta);
      font-weight: 700
    }

    .tahap .lewat span {
      background: var(--baja);
      border-color: var(--baja);
      color: var(--terang)
    }

    .tahap .kini span {
      background: var(--oranye);
      border-color: var(--oranye)
    }

    .tahap .kini span::after {
      content: '';
      position: absolute;
      inset: -5px;
      border: 2px solid var(--oranye);
      border-radius: 50%;
      animation: denyut 1.8s ease-out infinite
    }

    .catatan {
      margin-top: 16px;
      border-top: 1px solid var(--garis);
      padding-top: 12px;
      display: flex;
      gap: 9px
    }

    .baris>li {
      display: flex;
      gap: 11px;
      align-items: flex-start;
      padding: 11px 0;
      border-top: 1px solid var(--garis)
    }

    .baris>li:first-child {
      border-top: 0;
      padding-top: 0
    }

    .baris .tumbuh {
      flex: 1;
      min-width: 0
    }

    .ikon-kotak {
      width: 32px;
      height: 32px;
      border-radius: 8px;
      background: var(--lantai);
      display: grid;
      place-items: center;
      flex: none
    }

    .meter {
      height: 5px;
      border-radius: 9px;
      background: var(--garis);
      overflow: hidden;
      margin-top: 6px
    }

    .meter i {
      display: block;
      height: 100%;
      background: var(--hijau);
      transform-origin: left;
      transform: scaleX(var(--p))
    }

    .meter i.hampir {
      background: var(--kuning)
    }

    .meter i.lewat {
      background: var(--merah)
    }

    .js .reveal .meter i {
      transform: scaleX(0);
      transition: transform 1s var(--ease) .25s
    }

    .js .reveal.tampil .meter i {
      transform: scaleX(var(--p))
    }

    /* Garasi: dinding pegboard */
    .garasi {
      background: var(--baja);
      color: var(--terang);
      border-radius: var(--r);
      padding: 16px;
      margin-bottom: 14px;
      scroll-margin-top: 12px
    }

    .garasi input {
      min-height: 36px;
      border-radius: 8px;
      border: 1px solid var(--baja-3);
      background: var(--baja-2);
      color: var(--terang);
      padding: 0 11px;
      font: 500 12px var(--f-isi);
      width: 200px
    }

    .garasi input::placeholder {
      color: var(--samar)
    }

    .rak {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr));
      gap: 12px
    }

    .motor-card {
      background: var(--kertas);
      color: var(--tinta);
      border-radius: var(--r);
      padding: 14px;
      display: grid;
      gap: 9px;
      border-bottom: 5px solid var(--kuning)
    }

    .motor-card:hover .ikon-kotak .ic {
      animation: jalan .7s var(--ease)
    }

    .pasang {
      display: flex;
      justify-content: space-between;
      gap: 8px;
      align-items: center
    }

    .garasi .kosong {
      color: var(--samar)
    }

    /* Grafik & riwayat */
    .grafik {
      display: flex;
      gap: 10px;
      align-items: flex-end;
      height: 120px;
      margin-bottom: 16px;
      border-bottom: 2px solid var(--tinta)
    }

    .grafik li {
      flex: 1;
      height: 100%;
      display: flex;
      flex-direction: column;
      justify-content: flex-end;
      align-items: center;
      gap: 4px;
      font-size: 11px;
      min-width: 0
    }

    .grafik i {
      width: min(46px, 100%);
      height: calc(var(--p) * 88px);
      background: var(--baja-3);
      border-radius: 5px 5px 0 0;
      transform-origin: bottom;
      transition: transform .9s var(--ease), background-color .2s
    }

    .grafik li:last-child i {
      background: var(--oranye)
    }

    .grafik li:hover i {
      background: var(--kuning)
    }

    .js .reveal .grafik i {
      transform: scaleY(0)
    }

    .js .reveal.tampil .grafik i {
      transform: scaleY(1)
    }

    .nota {
      flex-wrap: wrap;
      align-items: center !important
    }

    .konfirmasi {
      display: flex;
      gap: 8px;
      margin-top: 9px
    }

    .baru {
      border-left: 3px solid var(--oranye);
      padding-left: 10px !important
    }

    /* Dialog & toast */
    dialog {
      margin: auto;
      width: min(33rem, calc(100% - 2rem));
      max-height: calc(100dvh - 2rem);
      overflow-y: auto;
      border: 0;
      border-top: 6px solid var(--oranye);
      border-radius: var(--r);
      background: var(--kertas);
      color: var(--tinta);
      padding: 20px;
      opacity: 0;
      transform: translateY(16px) scale(.97);
      transition: opacity .25s var(--ease), transform .3s var(--ease)
    }

    dialog[open] {
      opacity: 1;
      transform: none
    }

    @starting-style {
      dialog[open] {
        opacity: 0;
        transform: translateY(16px) scale(.97)
      }
    }

    dialog::backdrop {
      background: var(--tirai)
    }

    .total {
      display: flex;
      justify-content: space-between;
      border-top: 2px solid var(--tinta);
      padding-top: 10px;
      margin: 8px 0 14px;
      font-weight: 700
    }

    .total .angka {
      font-size: 19px;
      color: var(--oranye)
    }

    .android-toast {
      position: fixed;
      top: 14px;
      left: 50%;
      z-index: 99;
      display: flex;
      align-items: center;
      gap: 10px;
      width: max-content;
      max-width: calc(100% - 24px);
      padding: 9px 14px;
      border-radius: 99px;
      background: var(--baja);
      color: var(--terang);
      transform: translate(-50%, -160%);
      opacity: 0;
      transition: transform .35s var(--ease), opacity .25s
    }

    .android-toast.tampil {
      transform: translate(-50%, 0);
      opacity: 1
    }

    .android-toast button {
      background: none;
      border: 0;
      color: var(--kuning);
      font: 700 12px var(--f-isi);
      cursor: pointer;
      padding: 6px
    }

    /* Susunan landing page */
    .nav {
      position: sticky;
      top: 0;
      z-index: 30;
      display: flex;
      align-items: center;
      gap: 20px;
      padding: 10px clamp(16px, 4vw, 56px);
      background: var(--baja);
      color: var(--terang)
    }

    .nav .menu {
      display: flex;
      gap: 2px;
      margin: 0 auto
    }

    .nav .menu a:hover {
      transform: translateY(-2px)
    }

    .nav .aksi {
      margin-left: auto
    }

    .hero {
      display: grid;
      grid-template-columns: minmax(0, 5fr) minmax(0, 7fr);
      gap: clamp(20px, 3vw, 48px);
      align-items: center;
      min-height: calc(100svh - 58px);
      padding: 32px clamp(16px, 4vw, 56px);
      background: var(--baja);
      color: var(--terang)
    }

    .hero h1 {
      font-size: clamp(30px, 3.6vw, 54px);
      line-height: 1.05;
      margin: 14px 0 10px
    }

    .hero .sub {
      color: var(--samar);
      font-size: 14px;
      margin-bottom: 20px;
      max-width: 46ch
    }

    .hero .adegan {
      border: 1px solid var(--baja-3)
    }

    .hero .adegan svg.ruang {
      flex: none;
      height: auto;
      min-height: 0;
      aspect-ratio: 800/380
    }

    .blok {
      padding: clamp(40px, 5vw, 72px) clamp(16px, 4vw, 56px);
      scroll-margin-top: 56px
    }

    .putih {
      background: var(--kertas);
      border-block: 1px solid var(--garis)
    }

    .judul {
      margin-bottom: 20px
    }

    .judul h2 {
      font-size: 26px
    }

    .judul p {
      color: var(--redup)
    }

    .blok .dua,
    .blok.dua {
      margin-bottom: 0
    }

    .putih .panel {
      padding: 0;
      border: 0
    }

    .putih .kepala {
      display: none
    }

    .putih .baris {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(300px, 100%), 1fr));
      gap: 12px
    }

    .putih .baris>li {
      border: 1px solid var(--garis);
      border-radius: var(--r);
      padding: 14px;
      background: var(--lantai)
    }

    .putih .ikon-kotak {
      background: var(--kertas)
    }

    .peringatan {
      margin: 0;
      border-radius: 0;
      border-width: 0 0 1px;
      padding-inline: clamp(16px, 4vw, 56px)
    }

    .angka-baris {
      margin: 0;
      border-radius: 0;
      border-width: 0 0 1px;
      padding: 10px clamp(0px, 3vw, 40px)
    }

    .garasi {
      margin: 0;
      border-radius: 0;
      padding: clamp(40px, 5vw, 72px) clamp(16px, 4vw, 56px);
      scroll-margin-top: 56px
    }

    .garasi h2 {
      font-size: 26px
    }

    .ajakan {
      display: flex;
      justify-content: space-between;
      align-items: center;
      gap: 16px;
      flex-wrap: wrap;
      background: var(--kuning);
      padding: 40px clamp(16px, 4vw, 56px)
    }

    .ajakan h2 {
      font-size: 28px
    }

    .kaki {
      display: flex;
      flex-wrap: wrap;
      align-items: center;
      gap: 20px;
      padding: 24px clamp(16px, 4vw, 56px);
      background: var(--baja);
      color: var(--samar)
    }

    .kaki .merek {
      color: var(--terang);
      margin-right: auto;
      padding: 0
    }

    .kaki span {
      display: flex;
      align-items: center;
      gap: 6px
    }

    @media (max-width:1100px) {
      .nav .menu .ic {
        display: none
      }

      .hero {
        grid-template-columns: minmax(0, 1fr);
        min-height: 0
      }
    }

    @media (max-width:900px) {
      .nav .menu {
        display: none
      }

      body {
        padding-bottom: 64px
      }

      .teks {
        display: none
      }

      .blok,
      .garasi {
        scroll-margin-top: 56px
      }
    }

    /* Animasi */
    .masuk {
      animation: masuk .7s var(--ease) both;
      animation-delay: var(--d, 0ms)
    }

    .js .reveal {
      opacity: 0;
      transform: translateY(20px);
      transition: opacity .55s var(--ease), transform .6s var(--ease);
      transition-delay: var(--d, 0ms)
    }

    .js .reveal.tampil {
      opacity: 1;
      transform: none
    }

    @keyframes masuk {
      from {
        opacity: 0;
        transform: translateY(16px)
      }
    }

    @keyframes putar {
      to {
        transform: rotate(360deg)
      }
    }

    @keyframes ayun {
      from {
        transform: rotate(-3deg)
      }

      to {
        transform: rotate(3deg)
      }
    }

    @keyframes getar {
      to {
        transform: translateY(-2px)
      }
    }

    @keyframes percik {
      0% {
        opacity: 0;
        transform: translate(0, 0)
      }

      20% {
        opacity: 1
      }

      100% {
        opacity: 0;
        transform: translate(14px, -18px)
      }
    }

    @keyframes angkat {
      from {
        transform: translateY(34px)
      }
    }

    @keyframes apung {
      to {
        transform: translateY(-10px)
      }
    }

    @keyframes isi {
      from {
        transform: scaleX(0)
      }
    }

    @keyframes denyut {
      from {
        opacity: 1;
        transform: scale(.85)
      }

      to {
        opacity: 0;
        transform: scale(1.35)
      }
    }

    @keyframes dering {

      0%,
      75%,
      100% {
        transform: rotate(0)
      }

      80% {
        transform: rotate(14deg)
      }

      86% {
        transform: rotate(-12deg)
      }

      92% {
        transform: rotate(7deg)
      }
    }

    @keyframes jalan {
      40% {
        transform: translateX(5px) rotate(-7deg)
      }
    }

    /* Responsif */
    .bawah {
      display: none
    }

    @media (max-width:1100px) {
      .dua {
        grid-template-columns: minmax(0, 1fr)
      }

      .angka-baris {
        grid-template-columns: repeat(2, minmax(0, 1fr))
      }

      .angka-baris div+div {
        border-left: 0
      }

      .angka-baris div:nth-child(even) {
        border-left: 1px solid var(--garis)
      }

      .angka-baris div:nth-child(n+3) {
        border-top: 1px solid var(--garis)
      }
    }

    @media (max-width:900px) {
      .bawah {
        display: grid;
        grid-template-columns: repeat(5, 1fr);
        position: fixed;
        inset: auto 0 0;
        background: var(--baja);
        color: var(--samar);
        z-index: 30;
        padding: 6px 4px calc(6px + env(safe-area-inset-bottom))
      }

      .bawah a {
        display: grid;
        justify-items: center;
        gap: 2px;
        padding: 5px 0;
        font-size: 10.5px
      }

      .bawah a.aktif {
        color: var(--kuning)
      }
    }

    @media (max-width:560px) {
      h1 {
        font-size: 21px
      }

      input,
      select,
      textarea {
        font-size: 16px !important
      }

      .garasi input {
        width: 100%
      }

      .angka-baris div {
        padding: 11px;
        column-gap: 9px
      }

      .angka-baris .angka {
        font-size: 18px
      }

      .tahap {
        font-size: 11px
      }

      .adegan svg.ruang {
        min-height: 0;
        aspect-ratio: 800/380
      }
    }

    @media (prefers-reduced-motion:reduce) {
      html {
        scroll-behavior: auto
      }

      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important
      }

      .js .reveal {
        opacity: 1;
        transform: none
      }

      .js .reveal .meter i {
        transform: scaleX(var(--p))
      }

      .js .reveal .grafik i {
        transform: none
      }
    }

    /* ── Versi 3: kedalaman dan interaksi ── */
    .hero {
      grid-template-columns: minmax(0, 4fr) minmax(0, 8fr);
      position: relative;
      overflow: hidden
    }

    .hero h1 span {
      display: inline-block;
      animation: kata .8s var(--ease) both;
      animation-delay: calc(var(--i)*90ms);
      transform-origin: 50% 100%
    }

    .alur {
      background: var(--baja);
      color: var(--terang)
    }

    .alur .judul p {
      color: var(--samar)
    }

    .jalur {
      display: grid;
      grid-template-columns: repeat(5, minmax(0, 1fr));
      gap: 12px
    }

    .jalur li {
      background: var(--baja-2);
      border: 1px solid var(--baja-3);
      border-bottom: 5px solid var(--oranye);
      border-radius: var(--r);
      padding: 16px;
      display: grid;
      gap: 8px;
      align-content: start
    }

    .jalur li:nth-child(even) {
      border-bottom-color: var(--kuning)
    }

    .jalur li>span {
      width: 40px;
      height: 40px;
      border-radius: 10px;
      display: grid;
      place-items: center;
      background: var(--terang);
      color: var(--tinta);
    }

    .jalur p {
      color: var(--samar)
    }

    .alat {
      display: grid;
      grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
      gap: 14px
    }

    .alat .panel {
      display: grid;
      gap: 12px;
      align-content: start;
      justify-items: start;
    }

    .pilih {
      display: flex;
      gap: 8px;
      flex-wrap: wrap
    }

    .pilih .btn[aria-pressed="true"] {
      background: var(--baja);
      border-color: var(--baja);
      color: var(--terang)
    }

    .cek {
      display: grid;
      gap: 8px;
      width: 100%
    }

    .cek li {
      display: flex;
      gap: 9px;
      align-items: center;
      background: var(--lantai);
      border-radius: 8px;
      padding: 9px 12px;
      animation: geser .45s var(--ease) both
    }

    .cek li::before {
      content: '';
      width: 8px;
      height: 8px;
      background: var(--oranye);
      transform: rotate(45deg)
    }

    .oli input {
      width: 100%;
      accent-color: var(--oranye)
    }

    .drum {
      width: 100%;
      height: 96px;
      border: 3px solid var(--baja);
      border-radius: 12px;
      overflow: hidden;
      position: relative
    }

    .drum i {
      position: absolute;
      inset: 0;
      background: var(--hijau);
      transform-origin: bottom;
      transform: scaleY(.6);
      transition: transform .35s var(--ease), background-color .3s
    }

    .oli .angka {
      font-size: 26px
    }

    .tanya {
      display: grid;
      grid-template-columns: minmax(0, 4fr) minmax(0, 8fr);
      gap: 24px
    }

    .tanya details {
      border-bottom: 1px solid var(--garis);
      padding: 12px 0
    }

    .tanya summary {
      cursor: pointer;
      font-weight: 700;
      font-size: 13.5px
    }

    .tanya details p {
      padding-top: 8px;
      color: var(--redup)
    }

    .tanya details[open] p {
      animation: masuk .4s var(--ease)
    }

    @keyframes kata {
      from {
        opacity: 0;
        transform: perspective(600px) rotateX(-80deg) translateY(20px)
      }
    }

    @keyframes geser {
      from {
        opacity: 0;
        transform: translateX(-18px)
      }
    }

    @media (max-width:1100px) {
      .hero {
        grid-template-columns: minmax(0, 1fr)
      }

      .jalur {
        grid-template-columns: repeat(2, minmax(0, 1fr))
      }

      .jalur li:nth-child(even) {
        margin-top: 0
      }

      .alat,
      .tanya {
        grid-template-columns: minmax(0, 1fr)
      }
    }

    @media (max-width:560px) {
      .jalur {
        grid-template-columns: minmax(0, 1fr)
      }
    }

    @media (prefers-reduced-motion:reduce) {

      .js .reveal,
      .js .reveal.tampil {
        transform: none
      }

      .drum i {
        transform: scaleY(var(--isi, .6))
      }
    }

    /* ── Versi 4: section landing ── */
    @media (max-width:1500px) {
      .nav .menu .ic {
        display: none
      }
    }

    .jalan {
      overflow: hidden;
      background: var(--oranye);
      color: var(--terang);
      padding: 11px 0;
      font: 700 14px var(--f-judul)
    }

    .jalan div {
      display: flex;
      width: max-content;
      animation: jalanterus 30s linear infinite
    }

    .jalan:hover div {
      animation-play-state: paused
    }

    .jalan span {
      display: flex;
      align-items: center;
      gap: 8px;
      padding: 0 24px;
      white-space: nowrap
    }

    @keyframes jalanterus {
      to {
        transform: translateX(-50%)
      }
    }

    .antrean {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(420px, 100%), 1fr));
      gap: 24px;
      scroll-margin-top: 56px
    }

    .antrean h2,
    .estimasi h2 {
      font-size: 26px
    }

    .papan {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 8px;
      margin: 16px 0
    }

    .papan div {
      background: var(--baja);
      color: var(--samar);
      border-radius: var(--r);
      padding: 14px;
      border-bottom: 5px solid var(--kuning)
    }

    .papan dd {
      font-size: 34px;
      color: var(--terang)
    }

    .cari {
      display: grid;
      gap: 6px;
      font-weight: 700
    }

    .cari div {
      display: flex;
      gap: 8px
    }

    .cari input {
      flex: 1;
      min-width: 0
    }

    input:not([type=checkbox], [type=radio], [type=range], [type=hidden]),
    select,
    textarea {
      min-height: 36px;
      border: 1px solid var(--garis);
      border-radius: 8px;
      background: var(--kertas);
      color: var(--tinta);
      padding: 7px 11px;
      font: 500 12.5px var(--f-isi)
    }

    .kru {
      display: grid;
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 10px;
      align-content: center
    }

    .kru li {
      background: var(--kertas);
      border: 1px solid var(--garis);
      border-radius: var(--r);
      padding: 16px
    }

    .kru b {
      display: grid;
      place-items: center;
      width: 40px;
      height: 40px;
      border-radius: 50%;
      background: var(--baja);
      color: var(--kuning);
      font: 700 18px var(--f-judul);
      margin-bottom: 8px
    }

    .judul.kepala {
      align-items: flex-end;
      margin-bottom: 20px
    }

    .judul.kepala h2 .ic {
      display: none
    }

    .putih .judul.kepala {
      display: flex
    }

    .katalog {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(250px, 100%), 1fr));
      gap: 14px
    }

    .layanan {
      display: grid;
      gap: 9px;
      align-content: start;
      background: var(--lantai);
      border: 1px solid var(--garis);
      border-radius: var(--r);
      padding: 16px
    }

    .layanan .angka {
      font-size: 22px
    }

    .layanan.dipilih {
      border-color: var(--oranye)
    }

    .tambah[aria-pressed="true"] {
      background: var(--baja);
      border-color: var(--baja);
      color: var(--terang)
    }

    .estimasi {
      display: grid;
      grid-template-columns: minmax(0, 7fr) minmax(0, 5fr);
      gap: 24px;
      background: var(--baja);
      color: var(--terang);
      scroll-margin-top: 56px
    }

    .centang {
      display: grid;
      grid-template-columns: repeat(auto-fill, minmax(min(230px, 100%), 1fr));
      gap: 8px;
      margin-top: 16px
    }

    .centang label {
      display: flex;
      gap: 9px;
      align-items: center;
      background: var(--baja-2);
      border: 1px solid var(--baja-3);
      border-radius: 8px;
      padding: 11px 12px;
      cursor: pointer
    }

    .centang label:has(:checked) {
      border-color: var(--kuning);
      background: var(--baja-3)
    }

    .centang span {
      flex: 1
    }

    .centang em {
      font-style: normal;
      color: var(--samar)
    }

    .centang input {
      accent-color: var(--oranye)
    }

    .struk {
      background: var(--kertas);
      color: var(--tinta);
      border-radius: var(--r);
      padding: 18px;
      align-self: start;
      position: sticky;
      top: 72px;
      border-top: 8px solid var(--kuning)
    }

    .struk ul {
      margin: 10px 0
    }

    .struk li {
      display: flex;
      justify-content: space-between;
      gap: 10px;
      padding: 6px 0;
      border-bottom: 1px dashed var(--garis);
      animation: geser .35s var(--ease)
    }

    .struk .aksi {
      margin-top: 12px
    }

    .geser {
      display: grid;
      grid-auto-flow: column;
      grid-auto-columns: minmax(min(340px, 88%), 1fr);
      gap: 14px;
      overflow-x: auto;
      scroll-snap-type: x mandatory;
      padding-bottom: 10px;
      margin-bottom: 20px
    }

    .geser figure {
      scroll-snap-align: start;
      display: flex;
      flex-direction: column;
      gap: 10px
    }

    .geser blockquote {
      flex: 1;
      font-size: 13.5px
    }

    .bintang {
      color: var(--oranye);
      font-size: 17px
    }

    .bintang i {
      color: var(--garis);
      font-style: normal
    }

    .balas {
      background: var(--lantai);
      border-radius: 8px;
      padding: 8px 10px
    }

    .tulis {
      display: grid;
      grid-template-columns: repeat(3, minmax(0, 1fr));
      gap: 12px
    }

    .tulis h3,
    .tulis .lebar {
      grid-column: 1/-1
    }

    .tulis label {
      display: grid;
      gap: 4px;
      font-weight: 700
    }

    .tulis fieldset {
      border: 0
    }

    .tulis legend {
      font-weight: 700
    }

    .pilih-bintang {
      display: flex;
      flex-direction: row-reverse;
      justify-content: flex-end
    }

    .pilih-bintang input {
      position: absolute;
      opacity: 0
    }

    .pilih-bintang label {
      font-size: 26px;
      color: var(--garis);
      cursor: pointer;
      padding: 0 2px;
      transition: transform .2s var(--ease), color .2s
    }

    .pilih-bintang label:hover {
      transform: scale(1.25) rotate(-8deg)
    }

    .pilih-bintang input:checked~label,
    .pilih-bintang label:hover,
    .pilih-bintang label:hover~label {
      color: var(--oranye)
    }

    .pilih-bintang input:focus-visible+label {
      outline: 2px solid var(--oranye)
    }

    .jadwal {
      scroll-margin-top: 56px
    }

    .minggu {
      display: grid;
      grid-template-columns: repeat(7, minmax(0, 1fr));
      gap: 8px
    }

    .minggu li {
      background: var(--kertas);
      border: 1px solid var(--garis);
      border-radius: var(--r);
      padding: 14px 10px;
      display: grid;
      gap: 6px;
      text-align: center
    }

    .minggu .hari-ini {
      background: var(--kuning);
      border-color: var(--baja)
    }

    .minggu .tutup {
      color: var(--merah)
    }

    @media (max-width:900px) {

      .estimasi,
      .tulis {
        grid-template-columns: minmax(0, 1fr)
      }

      .struk {
        position: static
      }

      .minggu {
        grid-template-columns: repeat(2, minmax(0, 1fr))
      }

      .kru {
        grid-template-columns: repeat(2, minmax(0, 1fr))
      }
    }

    @media (max-width:560px) {
      .papan dd {
        font-size: 24px
      }

      .judul.kepala input {
        width: 100%
      }
    }

    /* ── Versi 5: warna solid per section ── */
    .hero {
      background: #12355B;
      grid-template-columns: minmax(0, 5fr) minmax(0, 7fr)
    }

    .hero .sub {
      color: #C9D8EA
    }

    .angka-baris {
      background: #FFFFFF
    }

    #antrean {
      background: #F2B821
    }

    #aktif {
      background: #D6E8FB
    }

    #unggul {
      background: #17684A;
      color: #fff
    }

    #perawatan {
      background: #FDE3D3
    }

    #motor {
      background: #1E2629
    }

    #layanan {
      background: #F4F3EE
    }

    #estimasi {
      background: #4A2C6D
    }

    #riwayat {
      background: #D4EFE0
    }

    #alur {
      background: #0E5A63
    }

    #bagian {
      background: #B8400C;
      color: #fff
    }

    #kilometer {
      background: #FFF3C4
    }

    #alat {
      background: #F8D5DE
    }

    #siap {
      background: #2438A6;
      color: #fff
    }

    #mitos {
      background: #7A1F3D;
      color: #fff
    }

    #ulasan {
      background: #E6DEF8
    }

    #tanya {
      background: #E2E8EB
    }

    #jam {
      background: #C9ECEE
    }

    .ajakan {
      background: #B3261E;
      color: #fff
    }

    .blok,
    .garasi,
    .ajakan {
      position: relative;
      isolation: isolate;
      border: 0;
      margin: 0;
      scroll-margin-top: 56px
    }

    .putih {
      border: 0
    }

    /* teks sekunder di atas latar terang dan gelap */
    #antrean,
    #aktif,
    #perawatan,
    #layanan,
    #riwayat,
    #kilometer,
    #alat,
    #ulasan,
    #tanya,
    #jam {
      --redup: #3F4A4D
    }

    #unggul,
    #estimasi,
    #alur,
    #bagian,
    #siap,
    #mitos,
    .ajakan {
      --redup: #EEF1F2
    }

    .panel,
    .motor-card,
    .layanan,
    .struk,
    .kru li,
    .minggu li,
    .kartu {
      color: var(--tinta);
      --redup: #5A6568
    }

    #perawatan .panel {
      background: transparent
    }

    #perawatan .baris>li,
    #layanan .layanan {
      background: #fff
    }

    .ajakan .btn-utama {
      background: #fff;
      border-color: #fff;
      color: #8E1D17
    }

    .alur .judul p {
      color: #EEF1F2
    }

    .jalur li {
      background: #fff;
      color: var(--tinta);
      border-color: #fff;
      --redup: #5A6568
    }

    .jalur p {
      color: var(--redup)
    }

    .jalur li>span {
      background: var(--baja);
      color: #fff
    }

    .layanan,
    .motor-card,
    .kartu,
    .jalur li {
      transition: transform .25s var(--ease), border-color .2s
    }

    .layanan:hover,
    .motor-card:hover,
    .kartu:hover,
    .jalur li:hover {
      transform: translateY(-4px)
    }

    .js .reveal.tampil.layanan:hover,
    .js .reveal.tampil.motor-card:hover,
    .js .reveal.tampil.kartu:hover,
    .js .reveal.tampil:is(.jalur li):hover {
      transform: translateY(-4px);
      transition-delay: 0ms
    }

    .nav .menu {
      flex-wrap: wrap;
      justify-content: center
    }

    .kisi {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(230px, 100%), 1fr));
      gap: 14px
    }

    .kartu {
      background: #fff;
      border-radius: var(--r);
      padding: 18px;
      display: grid;
      gap: 8px;
      align-content: start
    }

    .kartu>.ic {
      width: 30px;
      height: 30px;
      color: var(--oranye)
    }

    .tab {
      display: flex;
      flex-wrap: wrap;
      gap: 8px;
      margin-bottom: 14px
    }

    .tab .btn[aria-selected="true"],
    .tab .btn[aria-pressed="true"] {
      background: var(--kuning);
      border-color: var(--kuning);
      color: var(--tinta)
    }

    .isi-tab {
      background: #fff;
      color: var(--tinta);
      border-radius: var(--r);
      padding: 20px;
      display: grid;
      gap: 14px;
      grid-template-columns: repeat(3, minmax(0, 1fr))
    }

    .isi-tab[hidden] {
      display: none
    }

    .isi-tab h3 {
      grid-column: 1/-1;
      font-size: 20px
    }

    .isi-tab strong {
      display: block;
      color: var(--oranye-tua)
    }

    .isi-tab:not([hidden]) {
      animation: masuk .4s var(--ease)
    }

    .km-pilih .btn[aria-pressed="true"] {
      background: var(--baja);
      border-color: var(--baja);
      color: #fff
    }

    #km-daftar {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(250px, 100%), 1fr));
      gap: 10px
    }

    #km-daftar li {
      background: #fff;
      border-left: 6px solid var(--oranye);
      border-radius: 8px;
      padding: 12px 14px;
      animation: geser .4s var(--ease) both
    }

    .periksa {
      display: grid;
      grid-template-columns: repeat(auto-fit, minmax(min(270px, 100%), 1fr));
      gap: 10px;
      margin: 14px 0
    }

    .periksa label {
      display: flex;
      gap: 10px;
      align-items: center;
      background: #fff;
      color: var(--tinta);
      border: 3px solid #fff;
      border-radius: 8px;
      padding: 11px 12px;
      cursor: pointer
    }

    .periksa label:has(:checked) {
      border-color: var(--kuning);
      background: #FFF3C4
    }

    .periksa input {
      width: 17px;
      height: 17px;
      accent-color: #2438A6
    }

    .batang {
      height: 14px;
      border-radius: 99px;
      background: #fff;
      overflow: hidden
    }

    .batang i {
      display: block;
      height: 100%;
      background: var(--kuning);
      transform: scaleX(0);
      transform-origin: left;
      transition: transform .4s var(--ease)
    }

    .mitos {
      font: 500 12.5px/1.55 var(--f-isi);
      text-align: left;
      border: 0;
      cursor: pointer;
      min-height: 170px
    }

    .mitos .belakang,
    .mitos[aria-pressed="true"] .depan {
      display: none
    }

    .mitos[aria-pressed="true"] {
      background: #FFF3C4
    }

    .mitos[aria-pressed="true"] .belakang {
      display: grid;
      gap: 8px;
      animation: masuk .35s var(--ease)
    }

    .mitos .depan {
      display: grid;
      gap: 8px
    }

    @media (max-width:1100px) {
      .hero {
        grid-template-columns: minmax(0, 1fr)
      }
    }

    @media (max-width:700px) {
      .isi-tab {
        grid-template-columns: minmax(0, 1fr)
      }
    }

    @media (prefers-reduced-motion:reduce) {
      .jalan div {
        animation: none
      }
    }

    /* ── Versi 6: tipografi dan tampilan profesional ── */
    :root {
      --r: 6px;
      --oranye: #C2410C;
      --oranye-tua: #9A3412;
      --kuning: #FFB000;
      --kuning-muda: #FFF0C7;
      --baja: #111C2E;
      --baja-2: #1B2942;
      --baja-3: #304262;
      --samar: #B4C0D4
    }

    body {
      font-size: 13px
    }

    h1,
    h2,
    h3,
    .angka,
    .ph-besar,
    .ph-angka dd,
    .merek {
      font-family: var(--f-judul);
      font-stretch: 112%;
      letter-spacing: -.012em
    }

    h1,
    .blok h2,
    .garasi h2,
    .ajakan h2 {
      font-stretch: 120%;
      letter-spacing: -.022em
    }

    .blok h2,
    .garasi h2,
    .estimasi h2,
    .antrean h2 {
      font-size: clamp(22px, 2.4vw, 32px)
    }

    .hero {
      background: var(--baja)
    }

    .hero h1 {
      font-size: clamp(30px, 4vw, 58px);
      font-weight: 750
    }

    .hero h1 span {
      animation: none
    }

    .cap {
      border-radius: 3px
    }

    .btn {
      border-radius: 4px
    }

    .btn:hover {
      transform: none
    }

    .btn:hover .ic {
      transform: none
    }

    #antrean {
      background: #FFB000
    }

    #aktif {
      background: #E4ECF7
    }

    #unggul {
      background: #0F5C4A
    }

    #perawatan {
      background: #F6E7DA
    }

    #motor {
      background: #1F242C
    }

    #layanan {
      background: #FFFFFF
    }

    #estimasi {
      background: #33235C
    }

    #riwayat {
      background: #DCEBE4
    }

    #alur {
      background: #0B4A5C
    }

    #bagian {
      background: #A93A0B
    }

    #kilometer {
      background: #F1F3F6
    }

    #alat {
      background: #EADFE6
    }

    #siap {
      background: #1E3A9F
    }

    #mitos {
      background: #6B1832
    }

    #ulasan {
      background: #E4E1F2
    }

    #tanya {
      background: #FFFFFF
    }

    #jam {
      background: #D5E7EA
    }

    .ajakan {
      background: #9F1D1D
    }

    #layanan .layanan {
      background: #F3F5F8
    }

    .jalan {
      background: var(--baja-2);
      font-family: var(--f-judul);
      font-stretch: 112%;
      font-weight: 600
    }

    .kartu {
      border-top: 4px solid var(--baja)
    }

    .kartu>.ic {
      width: 24px;
      height: 24px
    }

    .layanan:hover,
    .motor-card:hover,
    .kartu:hover,
    .jalur li:hover,
    .js .reveal.tampil.layanan:hover,
    .js .reveal.tampil.motor-card:hover,
    .js .reveal.tampil.kartu:hover,
    .js .reveal.tampil:is(.jalur li):hover {
      transform: none;
      border-color: var(--oranye)
    }

    .motor-card:hover .ikon-kotak .ic {
      animation: none
    }

    .js .reveal {
      transform: translateY(8px)
    }

    .js .reveal.tampil {
      transform: none
    }

    .pilih-bintang label:hover {
      transform: none
    }

    .papan-hero {
      background: #fff;
      color: var(--tinta);
      border-radius: 10px;
      overflow: hidden;
      width: 100%;
      max-width: 640px;
      justify-self: end
    }

    .ph-tab {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      background: var(--baja-2)
    }

    .ph-tab button {
      border: 0;
      border-bottom: 3px solid transparent;
      background: none;
      color: var(--samar);
      font: 600 13px var(--f-isi);
      padding: 14px 8px;
      cursor: pointer
    }

    .ph-tab button:hover {
      color: #fff
    }

    .ph-tab button[aria-pressed="true"] {
      color: #fff;
      border-bottom-color: var(--kuning);
      background: var(--baja-3)
    }

    .ph-isi {
      display: grid;
      gap: 12px;
      justify-items: start;
      align-content: center;
      min-height: 290px;
      padding: clamp(20px, 3vw, 36px);
      animation: masuk .3s var(--ease)
    }

    .ph-isi[hidden] {
      display: none
    }

    .ph-kecil {
      color: #4B5563;
      font-weight: 600
    }

    .ph-besar {
      font-size: clamp(28px, 3.4vw, 46px);
      font-weight: 750;
      line-height: 1.05
    }

    .ph-tahap {
      display: grid;
      grid-template-columns: repeat(4, 1fr);
      gap: 5px;
      width: 100%
    }

    .ph-tahap li {
      border-top: 6px solid #D5DAE2;
      padding-top: 6px;
      font-size: 11.5px;
      color: #4B5563
    }

    .ph-tahap li.lewat {
      border-color: var(--oranye);
      color: var(--tinta);
      font-weight: 700
    }

    .ph-angka {
      display: grid;
      grid-template-columns: repeat(3, 1fr);
      width: 100%
    }

    .ph-angka div {
      padding: 0 12px;
      border-left: 1px solid #D5DAE2
    }

    .ph-angka div:first-child {
      border: 0;
      padding-left: 0
    }

    .ph-angka dd {
      font-size: clamp(24px, 3vw, 40px);
      font-weight: 750
    }

    @media (max-width:1100px) {
      .papan-hero {
        justify-self: stretch;
        max-width: none
      }
    }

    /* ── Versi 7: ukuran ringkas, ikon, animasi ── */
    h1,
    h2,
    h3,
    .angka,
    .ph-besar,
    .ph-angka dd,
    .merek {
      font-stretch: normal;
      letter-spacing: 0
    }

    body {
      font-size: 13px
    }

    .hero h1,
    h1 {
      font-size: clamp(24px, 2.5vw, 34px);
      font-weight: 700;
      line-height: 1.2;
      letter-spacing: 0
    }

    .blok h2,
    .garasi h2,
    .estimasi h2,
    .antrean h2,
    .ajakan h2,
    .judul h2 {
      font-size: clamp(18px, 1.6vw, 22px);
      font-weight: 700;
      letter-spacing: 0
    }

    h3,
    .isi-tab h3 {
      font-size: 14px
    }

    .merek {
      font-size: 16px
    }

    .hero {
      min-height: 0;
      padding-block: clamp(32px, 6vw, 72px)
    }

    .hero .sub {
      font-size: 13.5px
    }

    .ph-besar {
      font-size: clamp(20px, 2vw, 28px)
    }

    .ph-angka dd,
    .papan dd {
      font-size: clamp(20px, 2vw, 28px)
    }

    .ph-isi {
      min-height: 220px
    }

    .papan-hero {
      max-width: 560px
    }

    .layanan .angka,
    .oli .angka {
      font-size: 18px
    }

    .angka-baris .angka {
      font-size: 19px
    }

    .ic-besar {
      width: 24px;
      height: 24px
    }

    dt .ic-besar {
      display: block;
      margin-bottom: 6px
    }

    .motor-card .pasang .redup .ic {
      display: block
    }

    .ph-tab {
      position: relative
    }

    .ph-tab button {
      display: flex;
      gap: 7px;
      align-items: center;
      justify-content: center;
      border: 0;
      position: relative;
      transition: color .25s
    }

    .ph-tab button[aria-pressed="true"] {
      background: none
    }

    .ph-garis {
      position: absolute;
      left: 0;
      bottom: 0;
      width: 33.333%;
      height: 3px;
      background: var(--kuning);
      transition: transform .4s var(--ease);
      z-index: 1
    }

    .ph-tab:has([data-ph="antre"][aria-pressed="true"]) .ph-garis {
      transform: translateX(100%)
    }

    .ph-tab:has([data-ph="jam"][aria-pressed="true"]) .ph-garis {
      transform: translateX(200%)
    }

    .ph-isi:not([hidden])>* {
      animation: naik .45s var(--ease) both
    }

    .ph-isi>:nth-child(2) {
      animation-delay: 70ms
    }

    .ph-isi>:nth-child(3) {
      animation-delay: 140ms
    }

    .ph-isi>:nth-child(n+4) {
      animation-delay: 210ms
    }

    .tab-ikon .btn {
      flex-direction: column;
      min-width: 96px;
      padding: 12px 10px;
      gap: 6px
    }

    .isi-tab p>.ic {
      display: block;
      margin-bottom: 8px;
      color: var(--oranye)
    }

    .minggu li {
      justify-items: center
    }

    .btn {
      position: relative;
      overflow: hidden
    }

    .riak {
      position: absolute;
      border-radius: 50%;
      background: currentColor;
      opacity: .25;
      pointer-events: none;
      animation: riak .6s ease-out forwards
    }

    .btn:hover {
      transform: translateY(-2px)
    }

    .btn:active {
      transform: scale(.96)
    }

    .btn:hover .ic {
      animation: goyang .6s var(--ease)
    }

    .kartu:hover,
    .layanan:hover,
    .motor-card:hover,
    .jalur li:hover,
    .minggu li:hover,
    .js .reveal.tampil.kartu:hover,
    .js .reveal.tampil.layanan:hover,
    .js .reveal.tampil.motor-card:hover,
    .js .reveal.tampil:is(.jalur li, .minggu li):hover {
      transform: translateY(-6px);
      transition-delay: 0ms
    }

    .kartu:hover>.ic,
    .layanan:hover .ikon-kotak .ic,
    .motor-card:hover .ikon-kotak .ic,
    .jalur li:hover>span .ic,
    .minggu li:hover>.ic {
      animation: goyang .7s var(--ease)
    }

    .js .reveal {
      transform: translateY(32px) scale(.97)
    }

    .js .reveal.tampil {
      transform: none
    }

    .js .judul.reveal {
      transform: translateX(-36px)
    }

    .js .judul.reveal.tampil {
      transform: none
    }

    .judul h2::after {
      content: '';
      display: block;
      width: 44px;
      height: 3px;
      margin: 8px 0 6px;
      background: currentColor;
      transform-origin: left;
      transition: transform .7s var(--ease) .25s
    }

    .js .judul:not(.tampil) h2::after {
      transform: scaleX(0)
    }

    .js .tampil .ic,
    .js .tampil.kartu>.ic {
      stroke-dasharray: 80;
      animation: gambar 1.2s var(--ease) both
    }

    .js .tampil.kartu:hover>.ic {
      animation: goyang .7s var(--ease)
    }

    .angka-baris>div:hover .ic {
      animation: goyang .6s var(--ease)
    }

    .jalur li {
      cursor: pointer
    }

    .jalur li.aktif {
      background: var(--kuning);
      border-color: var(--kuning);
      --redup: var(--tinta)
    }

    .periksa label {
      transition: transform .2s var(--ease), background-color .25s, border-color .25s
    }

    .periksa label:hover {
      transform: translateX(4px)
    }

    .periksa input:checked+span {
      animation: geser .3s var(--ease)
    }

    .tanya summary {
      transition: padding .25s var(--ease), color .2s
    }

    .tanya summary:hover {
      padding-left: 8px;
      color: var(--oranye)
    }

    @keyframes naik {
      from {
        opacity: 0;
        transform: translateY(12px)
      }
    }

    @keyframes gambar {
      from {
        stroke-dashoffset: 80
      }

      to {
        stroke-dashoffset: 0
      }
    }

    @keyframes goyang {
      30% {
        transform: rotate(-14deg) scale(1.15)
      }

      65% {
        transform: rotate(9deg) scale(1.08)
      }
    }

    @keyframes riak {
      to {
        transform: scale(4);
        opacity: 0
      }
    }

    @media (max-width:560px) {
      .ph-tab button span {
        font-size: 11.5px
      }

      .ph-tab button {
        flex-direction: column;
        gap: 4px
      }

      .tab-ikon .btn {
        min-width: 0;
        flex: 1 1 28%
      }
    }

    @media (prefers-reduced-motion:reduce) {

      .js .reveal,
      .js .judul.reveal {
        transform: none
      }

      .js .judul:not(.tampil) h2::after {
        transform: none
      }
    }

    /* ── Tema gelap seragam (bukan mode gelap) ── */
    :root {
      --baja: #141C29;
      --baja-2: #232E3F;
      --baja-3: #3A475C;
      --samar: #B8C2D3;
      --oranye: #B45309;
      --oranye-tua: #92400E;
      --kuning: #F0A63A;
      --kuning-muda: #FCE7C3
    }

    body {
      background: #1C2533
    }

    .hero,
    .nav,
    .kaki {
      background: #141C29
    }

    #antrean,
    #unggul,
    #motor,
    #estimasi,
    #alur,
    #kilometer,
    #siap,
    #ulasan,
    #jam,
    .angka-baris {
      background: #1C2533
    }

    #aktif,
    #perawatan,
    #layanan,
    #riwayat,
    #bagian,
    #alat,
    #mitos,
    #tanya,
    .ajakan {
      background: #232E3F
    }

    #antrean,
    #aktif,
    #unggul,
    #perawatan,
    #motor,
    #layanan,
    #estimasi,
    #riwayat,
    #alur,
    #bagian,
    #kilometer,
    #alat,
    #siap,
    #mitos,
    #ulasan,
    #tanya,
    #jam {
      --redup: #B8C2D3
    }

    .blok,
    .garasi,
    .ajakan,
    .angka-baris {
      color: #EDF1F7;
      --redup: #B8C2D3;
      border-color: #3A475C
    }

    .angka-baris div,
    .angka-baris div+div {
      border-color: #3A475C
    }

    .angka-baris small,
    .angka-baris .redup {
      color: #B8C2D3
    }

    .angka-baris .ic,
    .blok .kepala h2 .ic {
      color: var(--kuning)
    }

    .panel,
    .motor-card,
    .layanan,
    .struk,
    .kru li,
    .minggu li,
    .kartu,
    .isi-tab,
    .jalur li,
    #km-daftar li,
    .tanya details {
      color: var(--tinta);
      --redup: #5A6568
    }

    #perawatan .panel {
      color: #EDF1F7;
      --redup: #B8C2D3
    }

    #perawatan .baris>li {
      color: var(--tinta);
      --redup: #5A6568
    }

    .tanya details {
      background: #fff;
      border: 0;
      border-radius: 8px;
      padding: 12px 16px;
      margin-bottom: 8px
    }

    .ajakan .btn-utama {
      background: var(--kuning);
      border-color: var(--kuning);
      color: #141C29
    }

    .papan div {
      background: #141C29
    }

    .jalan {
      background: #141C29;
      color: var(--kuning)
    }

    .jalur li.aktif,
    .minggu .hari-ini {
      background: var(--kuning-muda);
      border-color: var(--kuning)
    }

    @media print {
      body * {
        visibility: hidden
      }

      dialog[open],
      dialog[open] * {
        visibility: visible
      }

      dialog[open] {
        position: absolute;
        inset: 0;
        margin: 0 auto;
        border: 0;
        opacity: 1;
        transform: none;
        max-height: none
      }

      .tanpa-cetak {
        display: none !important
      }
    }
  </style>
  <script>
    document.documentElement.classList.add('js');
  </script>
</head>

<body>
  <svg style="display:none" aria-hidden="true">
    <symbol id="i-oli" viewBox="0 0 24 24">
      <path d="M12 3s6 7 6 11a6 6 0 0 1-12 0c0-4 6-11 6-11ZM9 14a3 3 0 0 0 3 3" />
    </symbol>
    <symbol id="i-rem" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <circle cx="12" cy="12" r="3" />
      <path d="M12 5v1M12 18v1M5 12h1M18 12h1" />
    </symbol>
    <symbol id="i-ban" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <circle cx="12" cy="12" r="5" />
      <path d="M12 3v4M12 17v4M3 12h4M17 12h4" />
    </symbol>
    <symbol id="i-gir" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="6" />
      <circle cx="12" cy="12" r="2" />
      <path d="M12 2v4M12 18v4M2 12h4M18 12h4M5 5l3 3M16 16l3 3M19 5l-3 3M8 16l-3 3" />
    </symbol>
    <symbol id="i-aki" viewBox="0 0 24 24">
      <path d="M3 8h18v12H3ZM6 8V5h3v3M15 8V5h3v3M7 14h4M15 12v4M13 14h4" />
    </symbol>
    <symbol id="i-lampu" viewBox="0 0 24 24">
      <path d="M9 18h6M10 21h4M8 14a6 6 0 1 1 8 0c-1 1-1 2-1 4H9c0-2 0-3-1-4Z" />
    </symbol>
    <symbol id="i-info" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 11v6M12 7h.01" />
    </symbol>
    <symbol id="i-awas" viewBox="0 0 24 24">
      <path d="M12 3 2 21h20ZM12 10v5M12 18h.01" />
    </symbol>
    <symbol id="i-putar" viewBox="0 0 24 24">
      <path d="M20 11a8 8 0 1 0-2 6M20 4v7h-7" />
    </symbol>
    <symbol id="i-naik" viewBox="0 0 24 24">
      <path d="M12 20V6M6 12l6-6 6 6M5 3h14" />
    </symbol>
    <symbol id="i-home" viewBox="0 0 24 24">
      <path d="M3 11 12 4l9 7M5 10v10h5v-6h4v6h5V10" />
    </symbol>
    <symbol id="i-wrench" viewBox="0 0 24 24">
      <path d="M14.5 6.5a4 4 0 0 0-5.3 5L3 17.7 6.3 21l6.2-6.2a4 4 0 0 0 5-5.3l-2.7 2.7-3-.5-.5-3Z" />
    </symbol>
    <symbol id="i-moto" viewBox="0 0 24 24">
      <circle cx="5.5" cy="16.5" r="3" />
      <circle cx="18.5" cy="16.5" r="3" />
      <path d="M5.5 16.5 9 11h6l3.500 5.5M9 11 7 9H4M15 11l-1.500-4H17" />
    </symbol>
    <symbol id="i-receipt" viewBox="0 0 24 24">
      <path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6" />
    </symbol>
    <symbol id="i-bell" viewBox="0 0 24 24">
      <path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9M10 21h4" />
    </symbol>
    <symbol id="i-calendar" viewBox="0 0 24 24">
      <path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16" />
    </symbol>
    <symbol id="i-user" viewBox="0 0 24 24">
      <circle cx="12" cy="8" r="4" />
      <path d="M4 21c1-5 4-7 8-7s7 2 8 7" />
    </symbol>
    <symbol id="i-logout" viewBox="0 0 24 24">
      <path d="M10 4H4v16h6M15 8l4 4-4 4M19 12H9" />
    </symbol>
    <symbol id="i-clock" viewBox="0 0 24 24">
      <circle cx="12" cy="12" r="9" />
      <path d="M12 7v5l3 2" />
    </symbol>
    <symbol id="i-check" viewBox="0 0 24 24">
      <path d="m5 12 4.500 4.500L19 7" />
    </symbol>
    <symbol id="i-plus" viewBox="0 0 24 24">
      <path d="M12 5v14M5 12h14" />
    </symbol>
    <symbol id="i-box" viewBox="0 0 24 24">
      <path d="m3 7 9-4 9 4v10l-9 4-9-4ZM3 7l9 4 9-4M12 11v10" />
    </symbol>
    <symbol id="i-wallet" viewBox="0 0 24 24">
      <path d="M3 7h16v13H3ZM3 7l12-4v4M15 13.500h6" />
    </symbol>
    <symbol id="i-gauge" viewBox="0 0 24 24">
      <path d="M4 18a9 9 0 1 1 16 0M12 14l4-4" />
    </symbol>
  </svg>

  <?php if ($notif): ?>
    <div id="androidToast" role="status" class="android-toast">
      <?= ikon('check') ?><span><?= e((string) ($notif['pesan'] ?? '')) ?></span>
      <button type="button" onclick="tutupToast()">OK</button>
    </div>
  <?php endif; ?>

  <div id="progres"></div>

  <header class="nav">
    <a href="../../index.php" class="merek"><b><?= e($inisial) ?></b><?= e((string) $cfgBengkel['nama_bengkel']) ?></a>
    <nav class="menu" aria-label="Menu utama">
      <a href="#beranda" class="aktif"><?= ikon('home') ?>Beranda</a>
      <a href="#aktif"><?= ikon('wrench') ?>Servis aktif</a>
      <a href="#motor"><?= ikon('moto') ?>Motor saya</a>
      <a href="#layanan"><?= ikon('box') ?>Layanan</a>
      <a href="#estimasi"><?= ikon('wallet') ?>Estimasi</a>
      <a href="#riwayat"><?= ikon('receipt') ?>Nota</a>
      <a href="#bagian"><?= ikon('wrench') ?>Panduan</a>
      <a href="#ulasan"><?= ikon('user') ?>Ulasan</a>
      <a href="booking.php"><?= ikon('calendar') ?>Booking</a>
      <a href="profil.php"><?= ikon('user') ?>Profil</a>
    </nav>
    <div class="aksi">
      <a href="#notifikasi" class="btn lonceng <?= $jumlahNotif > 0 ? 'ada' : '' ?>" aria-label="<?= $jumlahNotif ?> notifikasi belum dibaca"><?= ikon('bell') ?><?php if ($jumlahNotif > 0): ?><em id="badge-notif"><?= $jumlahNotif ?></em><?php endif; ?></a>
      <a href="../../backend/config/auth.php?aksi=logout" class="btn" aria-label="Keluar"><?= ikon('logout') ?><span class="teks">Keluar</span></a>
    </div>
  </header>

  <main id="beranda">
    <section class="hero">
      <div class="masuk">
        <p class="cap <?= $sedangBuka ? 'cap-hijau' : '' ?>"><?= ikon('clock') ?><?= $sedangBuka ? 'Jam operasional' : 'Di luar jam operasional' ?>, <?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</p>
        <h1><?php foreach (preg_split('/\s+/', 'Halo, ' . trim($namaUser) . '. Motor terawat, jalan tenang.') as $i => $kata): ?><span style="--i:<?= $i ?>"><?= e($kata) ?></span> <?php endforeach; ?></h1>
        <p class="sub">Pantau servis, setujui biaya tambahan, dan buka nota dalam satu halaman.</p>
        <div class="aksi">
          <a href="booking.php" class="btn btn-utama"><?= ikon('calendar') ?>Booking servis</a>
          <a href="profil.php#tambah-motor" class="btn"><?= ikon('plus') ?>Tambah motor</a>
          <a href="nota.php" class="btn"><?= ikon('receipt') ?>Semua nota</a>
        </div>
      </div>
      <div class="papan-hero masuk" style="--d:120ms">
        <div class="ph-tab" role="group" aria-label="Ringkasan"><i class="ph-garis" aria-hidden="true"></i>
          <button type="button" data-ph="motor" aria-pressed="true"><?= ikon('moto') ?><span>Motor Anda</span></button>
          <button type="button" data-ph="antre" aria-pressed="false"><?= ikon('clock') ?><span>Antrean</span></button>
          <button type="button" data-ph="jam" aria-pressed="false"><?= ikon('calendar') ?><span>Jam layanan</span></button>
        </div>

        <div class="ph-isi" id="ph-motor">
          <?php if ($servisAktif): ?>
            <p class="ph-kecil"><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?></p>
            <p class="ph-besar"><?= e((string) $servisAktif['plat_nomor']) ?></p>
            <p><?= e($pesanBay) ?></p>
            <ol class="ph-tahap" aria-label="Tahap <?= $stepAktif ?> dari 4">
              <?php foreach (['Menunggu', 'Dikerjakan', 'Sparepart', 'Selesai'] as $i => $lbl): ?><li class="<?= $stepAktif > $i ? 'lewat' : '' ?>"><?= $lbl ?></li><?php endforeach; ?>
            </ol>
            <a href="#aktif" class="btn">Lihat detail servis</a>
          <?php elseif ($urutJadwal !== []): $dekat = $urutJadwal[0]; ?>
            <p class="ph-kecil">Jadwal servis paling dekat</p>
            <p class="ph-besar"><?= e((string) ($dekat['m']['plat_nomor'] ?? '')) ?></p>
            <p><?= e($labelSisa($dekat['sisa'])) ?></p>
            <a href="booking.php?motor=<?= (int) $dekat['m']['id'] ?>" class="btn btn-utama">Booking motor ini</a>
          <?php else: ?>
            <p class="ph-besar">Belum ada motor</p>
            <p>Tambahkan motor agar jadwal servisnya bisa dihitung.</p>
            <a href="profil.php#tambah-motor" class="btn btn-utama">Tambah motor</a>
          <?php endif; ?>
        </div>

        <div class="ph-isi" id="ph-antre" hidden>
          <dl class="ph-angka">
            <div>
              <dt><?= ikon('clock', 'ic-besar') ?>Menunggu</dt>
              <dd data-antre="menunggu"><?= $antre['menunggu'] ?></dd>
            </div>
            <div>
              <dt><?= ikon('wrench', 'ic-besar') ?>Dikerjakan</dt>
              <dd data-antre="dikerjakan"><?= $antre['dikerjakan'] ?></dd>
            </div>
            <div>
              <dt><?= ikon('gauge', 'ic-besar') ?>Perkiraan tunggu</dt>
              <dd data-antre="estimasi"><?= $antre['menunggu'] * 20 ?> mnt</dd>
            </div>
          </dl>
          <a href="#antrean" class="btn">Cek kendaraan lain</a>
        </div>

        <div class="ph-isi" id="ph-jam" hidden>
          <p class="ph-kecil"><?= $sedangBuka ? 'Sedang buka' : 'Sedang tutup' ?></p>
          <p class="ph-besar"><?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?></p>
          <p>Senin sampai Sabtu (WIB). Minggu tutup.</p>
          <a href="booking.php" class="btn btn-utama">Booking servis</a>
        </div>
      </div>

    </section>

    <?php if ($perluKonfirmasi > 0): ?>
      <div class="peringatan masuk"><?= ikon('wallet') ?><strong><?= $perluKonfirmasi ?> biaya tambahan menunggu persetujuan Anda.</strong><a href="#notifikasi" class="btn">Tinjau</a></div>
    <?php endif; ?>

    <dl class="angka-baris masuk" style="--d:240ms">
      <div><?= ikon('moto') ?><dt>Motor terdaftar</dt>
        <dd class="angka" data-hitung="<?= $totalMotor ?>"><?= $totalMotor ?></dd><small>di akun Anda</small>
      </div>
      <div><?= ikon('wrench') ?><dt>Servis aktif</dt>
        <dd class="angka" data-hitung="<?= $totalAktif ?>"><?= $totalAktif ?></dd><small>antre atau dikerjakan</small>
      </div>
      <div><?= ikon('receipt') ?><dt>Total nota</dt>
        <dd class="angka" data-hitung="<?= $totalRiwayat ?>"><?= $totalRiwayat ?></dd><small>rata-rata <?= e(rupiah($rataNota)) ?></small>
      </div>
      <div><?= ikon('wallet') ?><dt>Akumulasi biaya</dt>
        <dd class="angka" data-hitung="<?= (int) $totalPengeluaran ?>" data-awalan="Rp"><?= e(rupiah($totalPengeluaran)) ?></dd><small>dari semua nota</small>
      </div>
    </dl>

    <?php if ($daftarLayanan !== []): ?>
      <div class="jalan" aria-hidden="true">
        <div>
          <?php for ($u = 0; $u < 2; $u++): foreach ($daftarLayanan as $l): ?><span><?= ikon('wrench') ?><?= e((string) $l['nama']) ?></span><?php endforeach;
                                                                                                                                          endfor; ?>
        </div>
      </div>
    <?php endif; ?>

    <section class="blok antrean" id="antrean">
      <div class="reveal">
        <h2>Antrean bengkel sekarang</h2>
        <p class="redup">Diperbarui otomatis tiap 30 detik. Kuota <?= (int) $cfgBengkel['kuota_harian'] ?> unit per hari.</p>
        <dl class="papan">
          <div>
            <dt><?= ikon('clock', 'ic-besar') ?>Menunggu</dt>
            <dd class="angka" id="antre-menunggu"><?= $antre['menunggu'] ?></dd>
          </div>
          <div>
            <dt><?= ikon('wrench', 'ic-besar') ?>Dikerjakan</dt>
            <dd class="angka" id="antre-dikerjakan"><?= $antre['dikerjakan'] ?></dd>
          </div>
          <div>
            <dt><?= ikon('gauge', 'ic-besar') ?>Perkiraan tunggu</dt>
            <dd class="angka" id="antre-estimasi"><?= $antre['menunggu'] * 20 ?> mnt</dd>
          </div>
        </dl>
        <form method="get" action="../../index.php#cek-status" class="cari">
          <label for="q">Cek status kendaraan lain</label>
          <div><input id="q" name="q" required minlength="3" maxlength="30" placeholder="Kode booking atau plat"><button class="btn btn-utama"><?= ikon('gauge') ?>Cek</button></div>
        </form>
      </div>
      <?php if ($mekanikList !== []): ?>
        <ul class="kru">
          <?php foreach ($mekanikList as $i => $mk): ?>
            <li class="reveal" style="--d:<?= $i * 80 ?>ms"><b><?= e(strtoupper(mb_substr((string) $mk['nama'], 0, 1))) ?></b>
              <h3><?= e((string) $mk['nama']) ?></h3>
              <p class="redup"><?= e((string) ($mk['spesialisasi'] ?? 'Umum')) ?></p>
            </li>
          <?php endforeach; ?>
        </ul>
      <?php endif; ?>
    </section>

    <section class="blok" id="aktif">
      <div class="judul reveal">
        <h2>Servis Anda saat ini</h2>
        <p>Tiket, tahapan, dan catatan mekanik.</p>
      </div>
      <div class="dua">
        <section class="panel tiket reveal" aria-label="Ringkasan servis">
          <?php if ($servisAktif): ?>
            <div class="pasang">
              <h2>Tiket servis</h2><span class="cap"><?= e($statusKini) ?></span>
            </div>
            <span class="plat"><?= e((string) $servisAktif['plat_nomor']) ?></span>
            <dl class="rinci">
              <?= ikon('moto') ?><dd><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?></dd>
              <?= ikon('receipt') ?><dd>Kode <?= e((string) $servisAktif['kode_booking']) ?></dd>
              <?= ikon('calendar') ?><dd><?= date('d-m-Y', strtotime((string) $servisAktif['tanggal'])) ?>, pukul <?= e(substr((string) $servisAktif['jam'], 0, 5)) ?> WIB</dd>
              <?= ikon('wrench') ?><dd><?= e((string) $servisAktif['layanan']) ?></dd>
              <?= ikon('user') ?><dd>Mekanik: <?= !empty($servisAktif['nama_mekanik']) ? e((string) $servisAktif['nama_mekanik']) : 'Menunggu penugasan' ?></dd>
            </dl>
            <div class="dorong pasang"><span class="redup">Progres</span><strong><?= $persenAktif ?>%</strong></div>
            <div class="rel-progres"><i style="--p:<?= $persenAktif / 100 ?>"></i></div>
            <a href="#aktif" class="btn"><?= ikon('gauge') ?>Detail progres</a>
          <?php else: ?>
            <h2>Tidak ada servis aktif</h2>
            <p class="redup">Jadwalkan servis rutin, ganti oli, atau cek keluhan motor Anda.</p>
            <dl class="rinci">
              <?= ikon('clock') ?><dd>Jam layanan <?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</dd>
              <?php if ($urutJadwal !== []): ?><?= ikon('calendar') ?><dd>Paling mendesak: <?= e((string) ($urutJadwal[0]['m']['plat_nomor'] ?? '')) ?>, <?= e($labelSisa($urutJadwal[0]['sisa'])) ?></dd><?php endif; ?>
            </dl>
            <a href="booking.php" class="btn btn-utama dorong"><?= ikon('calendar') ?>Buat booking baru</a>
          <?php endif; ?>
        </section>

        <section class="panel reveal">
          <div class="kepala">
            <h2><?= ikon('gauge') ?>Progres servis aktif</h2><?php if ($servisAktif): ?><span class="redup">Kode <?= e((string) $servisAktif['kode_booking']) ?></span><?php endif; ?>
          </div>
          <?php if ($servisAktif): ?>
            <h3><?= e((string) ($servisAktif['merk'] . ' ' . $servisAktif['tipe'])) ?>, <?= e((string) $servisAktif['plat_nomor']) ?></h3>
            <ol class="tahap" aria-label="Tahap <?= $stepAktif ?> dari 4">
              <?php foreach ([1 => ['Menunggu', 'clock'], 2 => ['Dikerjakan', 'wrench'], 3 => ['Sparepart', 'box'], 4 => ['Selesai', 'check']] as $idx => [$lbl, $ik]): ?>
                <li class="<?= $stepAktif >= $idx ? 'lewat' : '' ?> <?= $stepAktif === $idx ? 'kini' : '' ?>" <?= $stepAktif === $idx ? 'aria-current="step"' : '' ?>><span><?= ikon($ik) ?></span><?= $lbl ?></li>
              <?php endforeach; ?>
            </ol>
            <p class="catatan"><?= ikon('wrench') ?><span><strong>Catatan:</strong> <?= !empty($servisAktif['catatan_mekanik']) ? e((string) $servisAktif['catatan_mekanik']) : 'Layanan: ' . e((string) $servisAktif['layanan']) ?></span></p>
          <?php else: ?>
            <p class="redup">Belum ada servis aktif. <a href="booking.php"><u>Booking sekarang</u></a>.</p>
          <?php endif; ?>
        </section>

      </div>
    </section>

    <section class="blok" id="unggul">
      <div class="judul reveal">
        <h2>Kenapa servis rutin itu penting</h2>
        <p>Perawatan kecil yang teratur mencegah kerusakan besar.</p>
      </div>
      <div class="kisi">
        <?php foreach (
          [
            ['gauge', 'Bensin lebih hemat', 'Filter udara bersih, busi sehat, dan tekanan ban pas membantu konsumsi bahan bakar tetap wajar.'],
            ['check', 'Berkendara lebih aman', 'Rem, ban, dan lampu yang diperiksa berkala mengurangi risiko di jalan.'],
            ['wrench', 'Mesin lebih awet', 'Oli yang diganti tepat waktu mengurangi gesekan dan panas berlebih.'],
            ['wallet', 'Biaya lebih terkendali', 'Gejala yang ditangani sejak awal biasanya lebih murah daripada menunggu rusak.'],
          ] as $i => [$ik, $jd, $ket]
        ): ?>
          <article class="kartu reveal" style="--d:<?= $i * 80 ?>ms"><?= ikon($ik) ?><h3><?= $jd ?></h3>
            <p class="redup"><?= $ket ?></p>
          </article>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="blok putih" id="perawatan">
      <div class="judul reveal">
        <h2>Jadwal perawatan</h2>
        <p>Servis tiap <?= $intervalBln ?> bulan, ganti oli tiap <?= number_format($intervalKm, 0, ',', '.') ?> km.</p>
      </div>
      <section class="panel reveal">
        <div class="kepala">
          <h2><?= ikon('calendar') ?>Pengingat servis berikutnya</h2>
        </div>
        <?php if ($urutJadwal === []): ?>
          <p class="redup">Tambahkan motor untuk melihat estimasi jatuh tempo servis.</p>
        <?php else: ?>
          <ul class="baris">
            <?php foreach (array_slice($urutJadwal, 0, 3) as $j): $m = $j['m'];
              $kls = $j['sisa'] !== null && $j['sisa'] < 0 ? 'lewat' : ($j['porsi'] >= .8 ? 'hampir' : ''); ?>
              <li>
                <span class="ikon-kotak"><?= ikon('moto') ?></span>
                <div class="tumbuh">
                  <div class="pasang"><strong><?= e((string) ($m['merk'] . ' ' . $m['tipe'])) ?></strong><span class="cap <?= $kls === 'lewat' ? 'cap-merah' : '' ?>"><?= e($labelSisa($j['sisa'])) ?></span></div>
                  <p class="redup"><?= $j['tempo'] ? 'Estimasi ' . date('d-m-Y', $j['tempo']) : 'Segera dijadwalkan' ?>, odometer <?= number_format((int) ($m['odometer'] ?? 0), 0, ',', '.') ?> km</p>
                  <?php if ($j['tempo']): ?><div class="meter"><i class="<?= $kls ?>" style="--p:<?= round($j['porsi'], 3) ?>"></i></div><?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

    </section>

    <section id="motor" class="garasi">
      <div class="kepala">
        <h2><?= ikon('moto') ?>Motor saya</h2>
        <div class="aksi">
          <label for="filter-motor" class="sr">Cari motor</label>
          <input id="filter-motor" type="search" placeholder="Cari plat atau tipe...">
          <a href="profil.php#tambah-motor" class="btn btn-utama"><?= ikon('plus') ?>Tambah</a>
        </div>
      </div>
      <?php if ($motors === []): ?>
        <p class="kosong">Belum ada motor terdaftar. <a href="profil.php#tambah-motor"><u>Tambah motor sekarang</u></a>.</p>
      <?php else: ?>
        <div class="rak">
          <?php foreach ($motors as $idx => $m): $j = $jadwal[(int) $m['id']]; ?>
            <article class="reveal motor-card" style="--d:<?= ($idx % 4) * 65 ?>ms" data-motor="<?= e(strtolower(($m['merk'] ?? '') . ' ' . ($m['tipe'] ?? '') . ' ' . ($m['plat_nomor'] ?? ''))) ?>">
              <div class="pasang" style="justify-content:flex-start"><span class="ikon-kotak"><?= ikon('moto') ?></span>
                <div>
                  <h3><?= e((string) ($m['merk'] . ' ' . $m['tipe'])) ?></h3>
                  <p class="redup"><?= e((string) $m['plat_nomor']) ?></p>
                </div>
              </div>
              <div class="pasang" title="Odometer"><span class="redup"><?= ikon('gauge') ?><span class="sr">Odometer</span></span><strong><?= number_format((int) ($m['odometer'] ?? 0), 0, ',', '.') ?> km</strong></div>
              <div class="pasang" title="Servis terakhir"><span class="redup"><?= ikon('clock') ?><span class="sr">Servis terakhir</span></span><strong><?= !empty($m['servis_terakhir']) ? date('d-m-Y', strtotime((string) $m['servis_terakhir'])) : 'Belum ada' ?></strong></div>
              <div class="pasang" title="Berikutnya"><span class="redup"><?= ikon('calendar') ?><span class="sr">Berikutnya</span></span><strong><?= e($labelSisa($j['sisa'])) ?></strong></div>
              <a href="booking.php?motor=<?= (int) $m['id'] ?>" class="btn btn-utama"><?= ikon('calendar') ?>Booking motor ini</a>
            </article>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
    </section>

    <section class="blok putih" id="layanan">
      <div class="judul kepala reveal">
        <div>
          <h2>Layanan dan harga</h2>
          <p>Pilih layanan untuk menghitung estimasi.</p>
        </div>
        <div class="aksi"><label for="cari-layanan" class="sr">Cari layanan</label><input id="cari-layanan" type="search" placeholder="Cari layanan...">
          <button type="button" class="btn" id="urut-harga"><?= ikon('wallet') ?>Urutkan harga</button>
        </div>
      </div>
      <?php if ($daftarLayanan === []): ?>
        <p class="redup">Belum ada layanan aktif.</p>
      <?php else: ?>
        <div class="katalog">
          <?php foreach ($daftarLayanan as $i => $l): ?>
            <article class="reveal layanan" style="--d:<?= ($i % 4) * 70 ?>ms" data-i="<?= $i ?>" data-cari="<?= e(strtolower($l['nama'] . ' ' . $l['deskripsi'])) ?>" data-harga="<?= (float) $l['harga'] ?>">
              <div class="pasang"><span class="ikon-kotak"><?= ikon(['wrench', 'gauge', 'box'][$i % 3]) ?></span><?php if ((int) $l['durasi'] > 0): ?><span class="redup">± <?= (int) $l['durasi'] ?> menit</span><?php endif; ?></div>
              <h3><?= e((string) $l['nama']) ?></h3>
              <p class="redup"><?= e((string) $l['deskripsi']) ?></p>
              <strong class="angka"><?= e(rupiah((float) $l['harga'])) ?></strong>
              <div class="aksi"><button type="button" class="btn tambah" aria-pressed="false" data-i="<?= $i ?>"><?= ikon('plus') ?><span>Hitung</span></button><a class="btn btn-utama" href="booking.php?layanan=<?= rawurlencode((string) $l['nama']) ?>">Booking</a></div>
            </article>
          <?php endforeach; ?>
        </div>
        <p id="layanan-kosong" class="redup" hidden>Tidak ada layanan yang cocok.</p>
      <?php endif; ?>
    </section>

    <section class="blok estimasi" id="estimasi">
      <div class="reveal">
        <h2>Kalkulator estimasi</h2>
        <p>Centang layanan, total dan durasi langsung berubah.</p>
        <div class="centang">
          <?php foreach ($daftarLayanan as $i => $l): ?>
            <label><input type="checkbox" class="calc" data-i="<?= $i ?>" data-nama="<?= e((string) $l['nama']) ?>" data-harga="<?= (float) $l['harga'] ?>" data-durasi="<?= (int) $l['durasi'] ?>"><span><?= e((string) $l['nama']) ?></span><em><?= e(rupiah((float) $l['harga'])) ?></em></label>
          <?php endforeach; ?>
          <?php if ($daftarLayanan === []): ?><p>Belum ada layanan untuk dihitung.</p><?php endif; ?>
        </div>
      </div>
      <div class="struk reveal" style="--d:90ms" aria-live="polite">
        <h3>Perkiraan Anda</h3>
        <ul id="struk-isi">
          <li class="redup">Belum ada layanan dipilih.</li>
        </ul>
        <div class="total"><span>Total</span><span class="angka" id="calc-total">Rp0</span></div>
        <p class="redup" id="calc-durasi">Estimasi waktu: 0 menit</p>
        <div class="aksi"><a href="booking.php" class="btn btn-utama"><?= ikon('calendar') ?>Lanjut booking</a>
          <?php if ($waDigits !== ''): ?><a class="btn" target="_blank" rel="noopener noreferrer" href="<?= e('https://wa.me/' . $waDigits . '?text=' . rawurlencode('Halo ' . $cfgBengkel['nama_bengkel'] . ', saya ingin bertanya tentang servis motor.')) ?>">Tanya via WhatsApp</a><?php endif; ?></div>
      </div>
    </section>

    <div class="blok dua" id="riwayat">
      <section class="panel reveal">
        <div class="kepala">
          <h2><?= ikon('receipt') ?>Riwayat &amp; nota terakhir</h2><a href="riwayat.php" class="btn">Lihat semua</a>
        </div>
        <?php if ($riwayat === []): ?>
          <p class="redup">Belum ada riwayat servis atau nota digital.</p>
        <?php else: ?>
          <ul class="grafik" aria-label="Biaya <?= count($grafik) ?> nota terakhir">
            <?php foreach ($grafik as $r): ?>
              <li title="<?= e((string) $r['kode_nota']) ?>: <?= e(rupiah((int) $r['total_biaya'])) ?>"><span><?= number_format((int) $r['total_biaya'] / 1000, 0, ',', '.') ?> rb</span><i style="--p:<?= round((int) $r['total_biaya'] / $maksGrafik, 3) ?>"></i></li>
            <?php endforeach; ?>
          </ul>
          <ul class="baris">
            <?php foreach ($riwayat as $r): $jumlahItem = count($invoiceItems[(int) $r['id']] ?? []); ?>
              <li class="nota">
                <span class="ikon-kotak"><?= ikon('receipt') ?></span>
                <div class="tumbuh">
                  <p><strong><?= e((string) $r['ringkasan_layanan']) ?></strong></p>
                  <p class="redup"><?= e((string) ($r['merk'] . ' ' . $r['tipe'])) ?>, <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'menunggu bayar' ?><?= $jumlahItem > 0 ? ', ' . $jumlahItem . ' item' : '' ?></p>
                </div>
                <strong class="angka"><?= e(rupiah((int) $r['total_biaya'])) ?></strong>
                <button type="button" class="btn" data-nota="<?= e((string) $r['kode_nota']) ?>">Rincian nota</button>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>

      <section class="panel reveal" id="notifikasi" style="--d:90ms;scroll-margin-top:12px">
        <div class="kepala">
          <h2><?= ikon('bell') ?>Notifikasi</h2><?php if ($jumlahNotif > 0): ?><span class="cap"><?= $jumlahNotif ?> belum dibaca</span><?php endif; ?>
        </div>
        <?php if ($notifikasiList === []): ?>
          <p class="redup">Belum ada notifikasi baru.</p>
        <?php else: ?>
          <ul class="baris">
            <?php foreach ($notifikasiList as $n): $biaya = ($n['tipe'] ?? '') === 'konfirmasi_biaya'; ?>
              <li class="<?= empty($n['sudah_dibaca']) ? 'baru' : '' ?>">
                <span class="ikon-kotak"><?= ikon($biaya ? 'wallet' : 'bell') ?></span>
                <div class="tumbuh">
                  <p><strong><?= e((string) $n['judul']) ?></strong></p>
                  <p class="redup"><?= e((string) $n['pesan']) ?></p>
                  <?php if (!empty($n['created_at'])): ?><p class="redup"><small><?= date('d-m-Y H:i', strtotime((string) $n['created_at'])) ?></small></p><?php endif; ?>
                  <?php if ($biaya): ?>
                    <?php if (($n['status_konfirmasi'] ?? 'pending') === 'pending'): ?>
                      <div class="konfirmasi">
                        <button type="button" class="btn btn-utama" data-notif-id="<?= (int) $n['id'] ?>" data-jawab="disetujui"><?= ikon('check') ?>Setujui</button>
                        <button type="button" class="btn" data-notif-id="<?= (int) $n['id'] ?>" data-jawab="ditolak">Tolak</button>
                      </div>
                    <?php else: ?>
                      <p><strong>Biaya telah <?= e((string) $n['status_konfirmasi']) ?>.</strong></p>
                    <?php endif; ?>
                  <?php endif; ?>
                </div>
              </li>
            <?php endforeach; ?>
          </ul>
        <?php endif; ?>
      </section>
    </div>

    <section class="blok alur" id="alur">
      <div class="judul reveal">
        <h2>Dari booking sampai nota</h2>
        <p>Alur servis dari awal sampai selesai.</p>
      </div>
      <ol class="jalur">
        <?php foreach (
          [
            ['calendar', 'Booking', 'Pilih motor, layanan, tanggal, dan jam.'],
            ['clock', 'Menunggu', 'Booking tercatat dan menunggu giliran dikerjakan.'],
            ['wrench', 'Dikerjakan', 'Mekanik menangani motor. Catatannya tampil di halaman ini.'],
            ['box', 'Sparepart', 'Bila ada suku cadang yang ditunggu, statusnya berubah.'],
            ['receipt', 'Selesai', 'Rincian biaya tersimpan sebagai nota yang bisa dicetak.'],
          ] as $i => [$ik, $jd, $ket]
        ): ?>
          <li class="reveal" style="--d:<?= $i * 90 ?>ms" tabindex="0"><span><?= ikon($ik) ?></span>
            <h3><?= $jd ?></h3>
            <p><?= $ket ?></p>
          </li>
        <?php endforeach; ?>
      </ol>
    </section>

    <?php
    $bagianMotor = [
      'oli'   => ['Oli mesin', 'Melumasi, mendinginkan, dan membersihkan bagian dalam mesin.', 'Suara mesin kasar, oli hitam pekat, atau volumenya berkurang.', 'Cek volume lewat dipstick saat motor tegak. Ganti sesuai jarak acuan.'],
      'rem'   => ['Rem', 'Memperlambat dan menghentikan motor.', 'Berdecit, tuas terasa dalam, atau pengereman bergetar.', 'Periksa kampas tiap servis. Minyak rem umumnya diganti tiap 2 tahun.'],
      'ban'   => ['Ban', 'Satu-satunya bagian motor yang menyentuh jalan.', 'Retak, benjol, atau alur sudah rata dengan penanda keausan (TWI).', 'Cek tekanan angin saat ban dingin, minimal 2 minggu sekali.'],
      'cvt'   => ['CVT atau rantai', 'Menyalurkan tenaga mesin ke roda belakang.', 'Tarikan tersendat, bergetar saat mulai jalan, atau rantai berisik.', 'Bersihkan CVT berkala. Lumasi rantai tiap 500 sampai 1.000 km.'],
      'aki'   => ['Aki', 'Sumber listrik untuk starter, lampu, dan klakson.', 'Starter lemah, klakson sember, atau lampu redup.', 'Jaga terminal tetap bersih. Panaskan atau pakai motor secara teratur.'],
      'lampu' => ['Lampu', 'Membuat Anda melihat dan terlihat.', 'Lampu redup, berkedip tidak normal, atau sein mati.', 'Cek lampu depan, rem, dan sein sebelum berangkat.'],
    ];
    ?>
    <section class="blok" id="bagian">
      <div class="judul reveal">
        <h2>Kenali bagian motor Anda</h2>
        <p>Pilih bagian untuk melihat fungsi, tanda masalah, dan cara merawatnya.</p>
      </div>
      <div class="tab tab-ikon" role="group" aria-label="Bagian motor">
        <?php foreach ($bagianMotor as $k => $b): ?><button type="button" class="btn" data-bag="<?= $k ?>" aria-pressed="<?= $k === 'oli' ? 'true' : 'false' ?>"><?= ikon(['cvt' => 'gir'][$k] ?? $k, 'ic-besar') ?><span><?= $b[0] ?></span></button><?php endforeach; ?>
      </div>
      <?php foreach ($bagianMotor as $k => [$nm, $fungsi, $tanda, $rawat]): ?>
        <div class="isi-tab" id="bag-<?= $k ?>" <?= $k === 'oli' ? '' : 'hidden' ?>>
          <h3><?= $nm ?></h3>
          <p><?= ikon('info', 'ic-besar') ?><strong>Fungsi</strong><?= $fungsi ?></p>
          <p><?= ikon('awas', 'ic-besar') ?><strong>Tanda perlu diperiksa</strong><?= $tanda ?></p>
          <p><?= ikon('wrench', 'ic-besar') ?><strong>Perawatan</strong><?= $rawat ?></p>
        </div>
      <?php endforeach; ?>
    </section>

    <section class="blok" id="kilometer">
      <div class="judul reveal">
        <h2>Perawatan menurut jarak tempuh</h2>
        <p>Pilih jarak. Angka ini panduan umum, ikuti buku manual motor Anda.</p>
      </div>
      <div class="tab km-pilih" role="group" aria-label="Jarak tempuh">
        <?php foreach (['2.500', '8.000', '12.000', '24.000'] as $i => $kmv): ?><button type="button" class="btn" data-jarak="<?= $i ?>" aria-pressed="<?= $i === 0 ? 'true' : 'false' ?>">± <?= $kmv ?> km</button><?php endforeach; ?>
      </div>
      <ul id="km-daftar" aria-live="polite">
        <li>Ganti oli mesin</li>
        <li>Cek tekanan dan kondisi ban</li>
        <li>Cek rem dan lampu</li>
      </ul>
    </section>

    <section class="blok alat" id="alat">
      <div class="panel reveal">
        <h2>Cek gejala motor</h2>
        <p class="redup">Panduan umum, bukan diagnosis. Mekanik tetap perlu memeriksa langsung.</p>
        <div class="pilih" role="group" aria-label="Pilih gejala">
          <button type="button" class="btn" data-gejala="0" aria-pressed="true">Susah hidup</button>
          <button type="button" class="btn" data-gejala="1" aria-pressed="false">Rem berdecit</button>
          <button type="button" class="btn" data-gejala="2" aria-pressed="false">Tarikan berat</button>
          <button type="button" class="btn" data-gejala="3" aria-pressed="false">Motor bergetar</button>
          <button type="button" class="btn" data-gejala="4" aria-pressed="false">Mesin cepat panas</button>
        </div>
        <ul class="cek" id="hasil-gejala" aria-live="polite">
          <li>Aki dan sambungan kabelnya</li>
          <li>Busi</li>
          <li>Aliran bahan bakar</li>
        </ul>
        <a href="booking.php" class="btn btn-utama"><?= ikon('calendar') ?>Booking untuk diperiksa</a>
      </div>
      <div class="panel oli reveal" style="--d:90ms">
        <h2>Hitung sisa jarak oli</h2>
        <p class="redup">Acuan bengkel: ganti tiap <?= number_format($intervalKm, 0, ',', '.') ?> km.</p>
        <label for="km-oli">Jarak sejak ganti oli terakhir: <strong id="km-nilai">1.000 km</strong></label>
        <input type="range" id="km-oli" min="0" max="<?= (int) round($intervalKm * 1.5) ?>" step="50" value="1000" data-batas="<?= $intervalKm ?>">
        <div class="drum"><i id="drum-isi"></i></div>
        <p class="angka" id="km-sisa" aria-live="polite">Sisa <?= number_format(max(0, $intervalKm - 1000), 0, ',', '.') ?> km</p>
      </div>
    </section>

    <section class="blok" id="siap">
      <div class="judul reveal">
        <h2>Cek kesiapan sebelum perjalanan jauh</h2>
        <p>Centang yang sudah Anda periksa.</p>
      </div>
      <div class="batang" role="progressbar" aria-label="Kesiapan" aria-valuemin="0" aria-valuemax="100" aria-valuenow="0" id="siap-batang"><i></i></div>
      <div class="periksa">
        <?php foreach (['Oli mesin cukup dan belum lewat jadwal', 'Tekanan ban sesuai anjuran', 'Rem depan dan belakang pakem', 'Semua lampu dan klakson berfungsi', 'Rantai atau CVT terasa normal', 'Aki kuat untuk starter', 'STNK dan SIM dibawa', 'Helm dan jas hujan siap'] as $i => $c): ?>
          <label><input type="checkbox" class="siap-cek" data-i="<?= $i ?>"><span><?= $c ?></span></label>
        <?php endforeach; ?>
      </div>
      <div class="aksi"><strong id="siap-teks" role="status">0 dari 8 sudah diperiksa</strong><button type="button" class="btn" id="siap-ulang">Ulangi</button></div>
    </section>

    <section class="blok" id="mitos">
      <div class="judul reveal">
        <h2>Mitos atau fakta?</h2>
        <p>Ketuk kartu untuk melihat jawabannya.</p>
      </div>
      <div class="kisi">
        <?php foreach (
          [
            ['Motor harus dipanaskan lama setiap pagi.', 'Mitos', 'Untuk motor injeksi, sekitar 30 detik sampai 1 menit umumnya cukup, lalu jalan pelan.'],
            ['Tekanan ban perlu dicek saat ban dingin.', 'Fakta', 'Ban panas membuat angka tekanan terbaca lebih tinggi.'],
            ['Oli yang menghitam pasti sudah rusak.', 'Mitos', 'Warna gelap bisa berarti oli membersihkan mesin. Jadikan jarak dan waktu ganti sebagai acuan.'],
            ['Mencampur merek ban depan dan belakang selalu berbahaya.', 'Mitos', 'Yang utama adalah ukuran, jenis, dan spesifikasi sesuai anjuran pabrikan.'],
          ] as $i => [$tanya, $jwb, $ket]
        ): ?>
          <button type="button" class="kartu mitos reveal" aria-pressed="false" style="--d:<?= $i * 80 ?>ms"><span class="depan">
              <h3><?= $tanya ?></h3><span class="cap">Ketuk untuk jawaban</span>
            </span><span class="belakang"><span class="cap <?= $jwb === 'Fakta' ? 'cap-hijau' : 'cap-merah' ?>"><?= $jwb ?></span><span><?= $ket ?></span></span></button>
        <?php endforeach; ?>
      </div>
    </section>

    <section class="blok" id="ulasan">
      <div class="judul kepala reveal">
        <div>
          <h2>Ulasan pelanggan</h2>
          <p>Enam ulasan terbaru yang sudah dipublikasikan.</p>
        </div>
        <?php if ($daftarUlasan !== []): ?><div class="aksi"><button type="button" class="btn geser-ul" data-arah="-1" aria-label="Sebelumnya">‹</button><button type="button" class="btn geser-ul" data-arah="1" aria-label="Berikutnya">›</button></div><?php endif; ?>
      </div>
      <?php if ($daftarUlasan === []): ?>
        <p class="redup">Belum ada ulasan yang dipublikasikan.</p>
      <?php else: ?>
        <div class="geser" id="geser-ulasan" tabindex="0">
          <?php foreach ($daftarUlasan as $u): $rt = max(0, min(5, (int) ($u['rating'] ?? 5))); ?>
            <figure class="panel">
              <div class="bintang" role="img" aria-label="Rating <?= $rt ?> dari 5"><?= str_repeat('★', $rt) . '<i>' . str_repeat('★', 5 - $rt) . '</i>' ?></div>
              <blockquote><?= e((string) $u['komentar']) ?></blockquote>
              <?php if (!empty($u['balasan_admin'])): ?><p class="balas"><strong>Balasan bengkel:</strong> <?= e((string) $u['balasan_admin']) ?></p><?php endif; ?>
              <figcaption class="redup"><?= e((string) ($u['nama_pelanggan'] ?? 'Pelanggan')) ?><?= !empty($u['created_at']) ? ', ' . date('d-m-Y', strtotime((string) $u['created_at'])) : '' ?></figcaption>
            </figure>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      <form id="form-ulasan" class="panel tulis reveal" method="post" action="../../index.php#ulasan">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf_index']) ?>">
        <input type="hidden" name="aksi" value="kirim_ulasan">
        <h3>Tulis ulasan Anda</h3>
        <label>Nama<input name="nama_pelanggan" required minlength="2" maxlength="120" value="<?= e($namaUser) ?>"></label>
        <label>Layanan<select name="layanan">
            <option value="">Umum</option><?php foreach ($daftarLayanan as $l): ?><option value="<?= e((string) $l['nama']) ?>"><?= e((string) $l['nama']) ?></option><?php endforeach; ?>
          </select></label>
        <fieldset>
          <legend>Rating</legend>
          <div class="pilih-bintang"><?php for ($n = 5; $n >= 1; $n--): ?><input type="radio" name="rating" id="r<?= $n ?>" value="<?= $n ?>" <?= $n === 5 ? 'checked' : '' ?>><label for="r<?= $n ?>" aria-label="<?= $n ?> bintang">★</label><?php endfor; ?></div>
        </fieldset>
        <label class="lebar">Komentar<textarea name="komentar" rows="3" required minlength="8" maxlength="600"></textarea></label>
        <div class="lebar pasang">
          <p id="ul-status" role="status" class="redup">Ulasan tampil setelah disetujui admin.</p><button class="btn btn-utama">Kirim ulasan</button>
        </div>
      </form>
    </section>

    <section class="blok putih tanya" id="tanya">
      <div class="judul reveal">
        <h2>Pertanyaan umum</h2>
        <p>Cara memakai halaman ini.</p>
      </div>
      <div>
        <details class="reveal">
          <summary>Bagaimana cara menyetujui biaya tambahan?</summary>
          <p>Buka bagian Notifikasi, lalu pilih Setujui atau Tolak pada permintaan biaya.</p>
        </details>
        <details class="reveal">
          <summary>Di mana melihat rincian nota?</summary>
          <p>Pada Riwayat dan nota, pilih Rincian nota. Dari sana nota bisa dicetak atau disimpan sebagai PDF.</p>
        </details>
        <details class="reveal">
          <summary>Bagaimana tanggal servis berikutnya dihitung?</summary>
          <p>Dari tanggal servis terakhir motor ditambah <?= $intervalBln ?> bulan. Ini estimasi.</p>
        </details>
        <details class="reveal">
          <summary>Bagaimana menambah motor?</summary>
          <p>Pilih Tambah motor, lalu isi datanya di halaman Profil.</p>
        </details>
      </div>
    </section>

    <section class="blok jadwal" id="jam">
      <div class="judul reveal">
        <h2>Jam buka bengkel</h2>
        <p><?= $sedangBuka ? 'Sedang buka sekarang.' : 'Sedang tutup sekarang.' ?><?= !empty($cfgBengkel['alamat']) ? ' ' . e((string) $cfgBengkel['alamat']) : '' ?></p>
      </div>
      <ol class="minggu">
        <?php foreach (['Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu', 'Minggu'] as $i => $h): ?>
          <li class="reveal <?= (int) date('N') === $i + 1 ? 'hari-ini' : '' ?> <?= $i === 6 ? 'tutup' : '' ?>" style="--d:<?= $i * 60 ?>ms"><?= ikon($i === 6 ? 'awas' : ((int) date('N') === $i + 1 ? 'clock' : 'check'), 'ic-besar') ?><strong><?= $h ?></strong><span><?= $i === 6 ? 'Tutup' : e($jamBukaFmt . '–' . $jamTutupFmt) ?></span></li>
        <?php endforeach; ?>
      </ol>
    </section>

    <section class="ajakan reveal">
      <div>
        <h2>Ada keluhan di motor Anda?</h2>
        <p>Pilih jadwal, lalu pantau pengerjaannya dari halaman ini.</p>
      </div>
      <a href="booking.php" class="btn btn-utama"><?= ikon('calendar') ?>Buat booking</a>
    </section>
  </main>

  <footer class="kaki">
    <strong class="merek"><b><?= e($inisial) ?></b><?= e((string) $cfgBengkel['nama_bengkel']) ?></strong>
    <span><?= ikon('clock') ?><?= e($jamBukaFmt) ?>–<?= e($jamTutupFmt) ?> WIB</span>
    <a href="booking.php">Booking</a><a href="riwayat.php">Riwayat</a><a href="profil.php">Profil</a>
  </footer>

  <?php foreach ($riwayat as $r): $itemsNota = $invoiceItems[(int) $r['id']] ?? []; ?>
    <dialog id="<?= e((string) $r['kode_nota']) ?>">
      <div class="pasang">
        <h2>Nota <?= e((string) $r['kode_nota']) ?></h2><span class="cap"><?= e((string) ($r['status_bayar'] ?? 'Belum Lunas')) ?></span>
      </div>
      <p class="redup"><?= e((string) $cfgBengkel['nama_bengkel']) ?>, <?= !empty($r['tanggal_bayar']) ? date('d-m-Y', strtotime((string) $r['tanggal_bayar'])) : 'belum dibayar' ?></p>
      <p style="margin:10px 0">Pelanggan: <strong><?= e($namaUser) ?></strong><br>Motor: <strong><?= e((string) ($r['merk'] . ' ' . $r['tipe'])) ?> (<?= e((string) $r['plat_nomor']) ?>)</strong></p>
      <h3 style="margin-bottom:8px">Daftar yang dipesan</h3>
      <ul class="baris">
        <?php if (!empty($r['layanan_booking'])): ?>
          <li class="pasang">
            <div><strong>Layanan servis</strong>
              <p class="redup"><?= e((string) $r['layanan_booking']) ?></p>
            </div><span class="redup">Termasuk</span>
          </li>
        <?php endif; ?>
        <?php if ($itemsNota !== []): ?>
          <?php foreach ($itemsNota as $item):
            $qtyItem   = max(1, (int) ($item['qty'] ?? 1));
            $hargaItem = (int) ($item['harga'] ?? 0);
            $subItem   = !empty($item['subtotal']) ? (int) $item['subtotal'] : ($qtyItem * $hargaItem); ?>
            <li class="pasang">
              <div><strong><?= e((string) $item['nama_item']) ?></strong>
                <p class="redup"><?= $qtyItem ?> &times; <?= e(rupiah($hargaItem)) ?></p>
              </div><strong><?= e(rupiah($subItem)) ?></strong>
            </li>
          <?php endforeach; ?>
        <?php else: ?>
          <li class="pasang"><span><?= e((string) $r['ringkasan_layanan']) ?></span><strong><?= e(rupiah((int) $r['total_biaya'])) ?></strong></li>
        <?php endif; ?>
      </ul>
      <div class="total"><span>Total tagihan</span><span class="angka"><?= e(rupiah((int) $r['total_biaya'])) ?></span></div>
      <div class="tanpa-cetak aksi">
        <button type="button" class="btn btn-utama" onclick="window.print()">Cetak / PDF</button>
        <button type="button" class="btn" onclick="this.closest('dialog').close()">Tutup</button>
      </div>
    </dialog>
  <?php endforeach; ?>

  <nav class="bawah" aria-label="Menu bawah">
    <a href="#beranda" class="aktif"><?= ikon('home') ?>Beranda</a>
    <a href="#motor"><?= ikon('moto') ?>Motor</a>
    <a href="booking.php"><?= ikon('calendar') ?>Booking</a>
    <a href="#riwayat"><?= ikon('receipt') ?>Nota</a>
    <a href="profil.php"><?= ikon('user') ?>Profil</a>
  </nav>

  <script>
    const csrfToken = <?= json_encode($_SESSION['csrf']) ?>;
    const toast = document.getElementById('androidToast');

    function tutupToast() {
      toast?.classList.remove('tampil');
    }
    if (toast) {
      requestAnimationFrame(() => toast.classList.add('tampil'));
      setTimeout(tutupToast, 4000);
    }

    (() => {
      const tenang = matchMedia('(prefers-reduced-motion: reduce)').matches;
      const reveals = document.querySelectorAll('.reveal');
      if ('IntersectionObserver' in window) {
        const io = new IntersectionObserver(es => es.forEach(e => {
          if (!e.isIntersecting) return;
          e.target.classList.add('tampil');
          io.unobserve(e.target);
        }), {
          threshold: 0.05
        });
        reveals.forEach(el => io.observe(el));
      } else {
        reveals.forEach(el => el.classList.add('tampil'));
      }

      // Angka statistik menghitung naik
      if (!tenang) document.querySelectorAll('[data-hitung]').forEach(el => {
        const target = Number(el.dataset.hitung),
          awalan = el.dataset.awalan || '';
        let mulai;
        requestAnimationFrame(function langkah(t) {
          mulai ??= t;
          const p = Math.min(1, (t - mulai) / 1100);
          el.textContent = awalan + Math.round(target * (1 - Math.pow(1 - p, 3))).toLocaleString('id-ID');
          if (p < 1) requestAnimationFrame(langkah);
        });
      });

      const bar = document.getElementById('progres');
      const tautan = document.querySelectorAll('.menu a[href^="#"], .bawah a[href^="#"]');
      const onScroll = () => {
        const max = document.documentElement.scrollHeight - innerHeight;
        bar.style.transform = `scaleX(${max > 0 ? Math.min(1, scrollY / max) : 0})`;
        let kini = 'beranda';
        ['antrean', 'aktif', 'motor', 'layanan', 'estimasi', 'riwayat', 'bagian', 'ulasan', 'jam'].forEach(id => {
          if (document.getElementById(id).getBoundingClientRect().top < innerHeight * .4) kini = id;
        });
        tautan.forEach(a => a.classList.toggle('aktif', a.hash === '#' + kini));
      };
      addEventListener('scroll', onScroll, {
        passive: true
      });
      onScroll();

      document.getElementById('filter-motor')?.addEventListener('input', ev => {
        const q = ev.target.value.trim().toLowerCase();
        document.querySelectorAll('.motor-card').forEach(card => {
          card.style.display = (card.dataset.motor || '').includes(q) ? '' : 'none';
        });
      });

      document.querySelectorAll('[data-nota]').forEach(btn => {
        btn.addEventListener('click', () => document.getElementById(btn.dataset.nota)?.showModal());
      });

      document.querySelectorAll('dialog').forEach(dlg => {
        dlg.addEventListener('click', ev => {
          if (ev.target === dlg) dlg.close();
        });
      });

      document.querySelectorAll('[data-jawab]').forEach(btn => {
        btn.addEventListener('click', async () => {
          const wadah = btn.closest('.konfirmasi');
          const fd = new FormData();
          fd.append('csrf', csrfToken);
          fd.append('notif_id', btn.dataset.notifId);
          fd.append('jawab', btn.dataset.jawab);
          try {
            const res = await fetch('../../backend/config/notifikasi.php', {
              method: 'POST',
              body: fd
            });
            const data = await res.json();
            if (wadah) wadah.textContent = data.pesan || ('Biaya telah ' + btn.dataset.jawab + '.');
          } catch {
            if (wadah) wadah.textContent = 'Gagal mengirim konfirmasi. Coba lagi.';
          }
        });
      });
    })();
  </script>

  <script>
    (() => {
      const gejala = [
        ['Aki dan sambungan kabelnya', 'Busi', 'Aliran bahan bakar'],
        ['Ketebalan kampas rem', 'Permukaan cakram atau tromol', 'Kotoran pada kaliper'],
        ['Filter udara', 'CVT atau rantai', 'Busi dan oli mesin'],
        ['Tekanan dan keausan ban', 'Keseimbangan velg', 'Dudukan mesin'],
        ['Volume dan kondisi oli', 'Sistem pendingin', 'Kipas atau sirip pendingin']
      ];
      const tombol = document.querySelectorAll('[data-gejala]');
      tombol.forEach(b => b.addEventListener('click', () => {
        tombol.forEach(x => x.setAttribute('aria-pressed', x === b));
        document.getElementById('hasil-gejala').replaceChildren(...gejala[b.dataset.gejala].map((t, i) => {
          const li = document.createElement('li');
          li.textContent = t;
          li.style.animationDelay = i * 90 + 'ms';
          return li;
        }));
      }));
      const km = document.getElementById('km-oli');
      const hitung = () => {
        const batas = +km.dataset.batas,
          v = +km.value,
          sisa = batas - v,
          rasio = Math.max(0, sisa / batas);
        document.getElementById('km-nilai').textContent = v.toLocaleString('id-ID') + ' km';
        document.getElementById('km-sisa').textContent = sisa > 0 ? 'Sisa ' + sisa.toLocaleString('id-ID') + ' km' : 'Waktunya ganti oli';
        const d = document.getElementById('drum-isi');
        d.style.setProperty('--isi', Math.max(.04, rasio));
        d.style.transform = `scaleY(${Math.max(.04, rasio)})`;
        d.style.backgroundColor = `var(--${rasio > .35 ? 'hijau' : rasio > .1 ? 'kuning' : 'merah'})`;
      };
      km.addEventListener('input', hitung);
      hitung();
    })();
  </script>

  <script>
    (() => {
      const kotak = [...document.querySelectorAll('.calc')];
      const rp = n => 'Rp' + n.toLocaleString('id-ID');
      const hitung = () => {
        const dipilih = kotak.filter(c => c.checked);
        const baris = dipilih.map(c => {
          const li = document.createElement('li'),
            a = document.createElement('span'),
            b = document.createElement('strong');
          a.textContent = c.dataset.nama;
          b.textContent = rp(+c.dataset.harga);
          li.append(a, b);
          return li;
        });
        if (!baris.length) {
          const li = document.createElement('li');
          li.textContent = 'Belum ada layanan dipilih.';
          baris.push(li);
        }
        document.getElementById('struk-isi').replaceChildren(...baris);
        document.getElementById('calc-total').textContent = rp(dipilih.reduce((t, c) => t + +c.dataset.harga, 0));
        document.getElementById('calc-durasi').textContent = 'Estimasi waktu: ' + dipilih.reduce((t, c) => t + +c.dataset.durasi, 0) + ' menit';
        document.querySelectorAll('.tambah').forEach(b => {
          const on = kotak[b.dataset.i].checked;
          b.setAttribute('aria-pressed', on);
          b.querySelector('span').textContent = on ? 'Dipilih' : 'Hitung';
          b.closest('.layanan').classList.toggle('dipilih', on);
        });
      };
      kotak.forEach(c => c.addEventListener('change', hitung));
      document.querySelectorAll('.tambah').forEach(b => b.addEventListener('click', () => {
        kotak[b.dataset.i].checked = !kotak[b.dataset.i].checked;
        hitung();
      }));
      hitung();

      const cari = document.getElementById('cari-layanan'),
        kartu = [...document.querySelectorAll('.layanan')];
      cari?.addEventListener('input', () => {
        const q = cari.value.trim().toLowerCase();
        let ada = 0;
        kartu.forEach(k => {
          const ok = k.dataset.cari.includes(q);
          k.style.display = ok ? '' : 'none';
          if (ok) {
            ada++;
            k.classList.add('tampil');
          }
        });
        const kosong = document.getElementById('layanan-kosong');
        if (kosong) kosong.hidden = ada > 0;
      });
      let arah = 1;
      document.getElementById('urut-harga')?.addEventListener('click', () => {
        [...kartu].sort((a, b) => (a.dataset.harga - b.dataset.harga) * arah).forEach(k => {
          k.parentNode.append(k);
          k.classList.add('tampil');
        });
        arah *= -1;
      });

      const rel = document.getElementById('geser-ulasan');
      document.querySelectorAll('.geser-ul').forEach(b => b.addEventListener('click', () => rel.scrollBy({
        left: b.dataset.arah * rel.clientWidth * .8,
        behavior: 'smooth'
      })));

      const form = document.getElementById('form-ulasan');
      form.addEventListener('submit', async ev => {
        ev.preventDefault();
        const st = document.getElementById('ul-status');
        st.textContent = 'Mengirim ulasan...';
        try {
          const res = await fetch('../../index.php', {
            method: 'POST',
            headers: {
              'X-Requested-With': 'XMLHttpRequest'
            },
            body: new FormData(form)
          });
          const d = await res.json();
          st.textContent = d.message;
          if (d.ok) form.reset();
        } catch {
          st.textContent = 'Koneksi bermasalah saat mengirim ulasan.';
        }
      });

      const segarkan = async () => {
        try {
          const res = await fetch('../../api/antrean.php', {
            cache: 'no-store'
          });
          if (!res.ok) return;
          const a = (await res.json())?.antrean;
          if (!a) return;
          const m = Number(a.menunggu ?? 0);
          document.getElementById('antre-menunggu').textContent = m;
          document.getElementById('antre-dikerjakan').textContent = Number(a.dikerjakan ?? 0);
          document.getElementById('antre-estimasi').textContent = Number(a.estimasi ?? m * 20) + ' mnt';
          ['menunggu', 'dikerjakan', 'estimasi'].forEach(k => document.querySelector(`[data-antre="${k}"]`).textContent = document.getElementById('antre-' + k).textContent);
        } catch {}
      };
      segarkan();
      setInterval(segarkan, 30000);
    })();
  </script>

  <script>
    (() => {
      const bag = document.querySelectorAll('[data-bag]');
      bag.forEach(b => b.addEventListener('click', () => {
        bag.forEach(x => x.setAttribute('aria-pressed', x === b));
        document.querySelectorAll('.isi-tab').forEach(p => p.hidden = p.id !== 'bag-' + b.dataset.bag);
      }));

      const jadwalKm = [
        ['Ganti oli mesin', 'Cek tekanan dan kondisi ban', 'Cek rem dan lampu'],
        ['Ganti oli gardan (motor matik)', 'Bersihkan dan periksa CVT', 'Periksa atau ganti busi', 'Bersihkan throttle body bila perlu'],
        ['Periksa atau ganti filter udara', 'Periksa kampas rem', 'Periksa aki dan pengisian', 'Periksa cairan pendingin (bila ada)'],
        ['Periksa atau ganti V-belt dan roller (matik)', 'Periksa rantai dan gir (manual)', 'Periksa suspensi dan bearing roda']
      ];
      const jarak = document.querySelectorAll('[data-jarak]');
      jarak.forEach(b => b.addEventListener('click', () => {
        jarak.forEach(x => x.setAttribute('aria-pressed', x === b));
        document.getElementById('km-daftar').replaceChildren(...jadwalKm[b.dataset.jarak].map((t, i) => {
          const li = document.createElement('li');
          li.textContent = t;
          li.style.animationDelay = i * 80 + 'ms';
          return li;
        }));
      }));

      const cek = [...document.querySelectorAll('.siap-cek')];
      const perbarui = () => {
        const n = cek.filter(c => c.checked).length,
          p = n / cek.length;
        document.querySelector('#siap-batang i').style.transform = `scaleX(${p})`;
        document.getElementById('siap-batang').setAttribute('aria-valuenow', Math.round(p * 100));
        document.getElementById('siap-teks').textContent = n === cek.length ? 'Siap berangkat. Hati-hati di jalan.' : `${n} dari ${cek.length} sudah diperiksa`;
      };
      cek.forEach(c => c.addEventListener('change', perbarui));
      document.getElementById('siap-ulang').addEventListener('click', () => {
        cek.forEach(c => c.checked = false);
        perbarui();
      });
      perbarui();

      document.querySelectorAll('.mitos').forEach(k => k.addEventListener('click', () => k.setAttribute('aria-pressed', k.getAttribute('aria-pressed') !== 'true')));
    })();
  </script>
  <script>
    (() => {
      const t = document.querySelectorAll('[data-ph]');
      t.forEach(b => b.addEventListener('click', () => {
        t.forEach(x => x.setAttribute('aria-pressed', x === b));
        document.querySelectorAll('.ph-isi').forEach(p => p.hidden = p.id !== 'ph-' + b.dataset.ph);
      }));
    })();
  </script>
  <script>
    (() => {
      const tenang = matchMedia('(prefers-reduced-motion: reduce)').matches;
      // tahap alur: putar otomatis, berhenti saat dipilih
      const tahap = [...document.querySelectorAll('.jalur li')];
      let ke = 0,
        jeda = false;
      const pilih = i => {
        ke = i;
        tahap.forEach((t, n) => t.classList.toggle('aktif', n === i));
      };
      tahap.forEach((t, i) => ['click', 'pointerenter', 'focus'].forEach(ev => t.addEventListener(ev, () => {
        jeda = true;
        pilih(i);
      })));
      document.querySelector('.jalur')?.addEventListener('pointerleave', () => jeda = false);
      pilih(0);
      if (!tenang) setInterval(() => {
        if (!jeda) pilih((ke + 1) % tahap.length);
      }, 2500);
      // efek riak pada tombol
      if (!tenang) document.addEventListener('pointerdown', ev => {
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
    })();
  </script>
</body>

</html>