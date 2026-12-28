<?php
// frontend/user/booking.php
session_start();
require_once __DIR__ . '/../../backend/config/database.php';
require_once __DIR__ . '/../../backend/config/voucher_helper.php';
date_default_timezone_set('Asia/Jakarta');

if (empty($_SESSION['user_id'])) {
  header('Location: login.php');
  exit;
}

if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$userId        = (int) $_SESSION['user_id'];
$motorTerpilih = (int) ($_GET['motor'] ?? 0);
$layananAwal   = array_filter(array_map('trim', explode(',', (string) ($_GET['layanan'] ?? ''))));

function e(?string $str): string
{
  return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

function rupiah(int|float $n): string
{
  return 'Rp' . number_format((float) $n, 0, ',', '.');
}

$cfgBengkel = [
  'nama_bengkel' => 'Mekanika',
  'jam_buka'     => '08:00',
  'jam_tutup'    => '17:00',
  'bank_nama'    => 'BCA',
  'bank_rek'     => '1234567890',
  'bank_an'      => 'Bengkel Mekanika',
  'qris_label'   => 'QRIS Mekanika Official',
  'qris_image'   => '../assets/img/qris-mekanika.png',
];
$fileCfg = __DIR__ . '/../../backend/config/pengaturan_bengkel.json';
if (is_file($fileCfg)) {
  $rawCfg = json_decode((string) file_get_contents($fileCfg), true);
  if (is_array($rawCfg)) {
    $cfgBengkel = array_merge($cfgBengkel, $rawCfg);
  }
}

$motors = [];
try {
  $stmtMotor = $pdo->prepare('SELECT id, merk, tipe, plat_nomor FROM motors WHERE user_id = ? ORDER BY id DESC');
  $stmtMotor->execute([$userId]);
  $motors = $stmtMotor->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException) {
  $motors = [];
}

$layanans = [];
try {
  $cols = array_column($pdo->query('SHOW COLUMNS FROM `layanans`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  $kNama  = in_array('nama_layanan', $cols, true) ? 'nama_layanan' : (in_array('nama', $cols, true) ? 'nama' : null);
  $kHarga = in_array('harga', $cols, true) ? 'harga' : (in_array('tarif', $cols, true) ? 'tarif' : null);
  $kDesc  = in_array('deskripsi', $cols, true) ? 'deskripsi' : null;
  if ($kNama && $kHarga) {
    $selDesc = $kDesc ? ", `$kDesc` AS deskripsi" : ", '' AS deskripsi";
    $rows = $pdo->query("SELECT `$kNama` AS nama, `$kHarga` AS harga{$selDesc} FROM `layanans` ORDER BY id ASC LIMIT 24")->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as $r) {
      $nama = trim((string) ($r['nama'] ?? ''));
      if ($nama === '') {
        continue;
      }
      $layanans[] = [
        'nama'      => $nama,
        'harga'     => max(0, (int) $r['harga']),
        'deskripsi' => (string) ($r['deskripsi'] ?? 'Layanan bengkel'),
      ];
    }
  }
} catch (PDOException) {
  $layanans = [];
}

$spareparts = [];
$stokByNama = [];
try {
  $colsSp    = array_column($pdo->query('SHOW COLUMNS FROM `spareparts`')->fetchAll(PDO::FETCH_ASSOC), 'Field');
  $kSpNama   = in_array('nama_part', $colsSp, true) ? 'nama_part'
    : (in_array('nama', $colsSp, true) ? 'nama'
      : (in_array('nama_sparepart', $colsSp, true) ? 'nama_sparepart' : null));
  $kSpStok   = in_array('stok', $colsSp, true) ? 'stok'
    : (in_array('jumlah_stok', $colsSp, true) ? 'jumlah_stok' : null);
  $kSpHarga  = in_array('harga_jual', $colsSp, true) ? 'harga_jual'
    : (in_array('harga', $colsSp, true) ? 'harga'
      : (in_array('harga_satuan', $colsSp, true) ? 'harga_satuan'
        : (in_array('tarif', $colsSp, true) ? 'tarif' : null)));
  $kSpSat    = in_array('satuan', $colsSp, true) ? 'satuan' : null;
  $hasKode   = in_array('kode_part', $colsSp, true);
  $hasStatus = in_array('status', $colsSp, true);

  if ($kSpNama && $kSpStok) {
    $selKode   = $hasKode ? ', `kode_part`' : ", '' AS kode_part";
    $selHarga  = $kSpHarga ? ", `$kSpHarga` AS harga" : ', 0 AS harga';
    $selSat    = $kSpSat ? ", `$kSpSat` AS satuan" : ", 'Pcs' AS satuan";
    $whereSp   = $hasStatus ? "WHERE `status` = 'Aktif'" : '';
    $rowsSp    = $pdo->query(
      "SELECT id{$selKode}, `$kSpNama` AS nama, `$kSpStok` AS stok{$selHarga}{$selSat}
       FROM `spareparts`
       {$whereSp}
       ORDER BY `$kSpNama` ASC"
    )->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rowsSp as $sp) {
      $nama = trim((string) ($sp['nama'] ?? ''));
      if ($nama === '') {
        continue;
      }
      $stok = max(0, (int) $sp['stok']);
      $spareparts[] = [
        'id'     => (int) $sp['id'],
        'kode'   => (string) ($sp['kode_part'] ?? ''),
        'nama'   => $nama,
        'stok'   => $stok,
        'harga'  => max(0, (int) ($sp['harga'] ?? 0)),
        'satuan' => trim((string) ($sp['satuan'] ?? 'Pcs')) ?: 'Pcs',
      ];
      $stokByNama[mb_strtolower($nama)] = $stok;
    }
  }
} catch (PDOException) {
  $spareparts = [];
  $stokByNama = [];
}

$mapSparepartLayanan = [
  'Ganti oli mesin' => 'Oli Mesin',
  'Kampas rem'      => 'Kampas Rem',
  'Servis rem'      => 'Kampas Rem',
];
$stokLayanan = [];
foreach ($mapSparepartLayanan as $namaLay => $namaSp) {
  $key = mb_strtolower($namaSp);
  if (array_key_exists($key, $stokByNama)) {
    $stokLayanan[$namaLay] = $stokByNama[$key];
  }
}

$vouchers = ambilDaftarVoucherAktif($pdo);

$liburNasional = [];
try {
  $rowsLibur = $pdo->query('SELECT tanggal FROM `hari_libur`')->fetchAll(PDO::FETCH_COLUMN);
  $liburNasional = array_values(array_filter(array_map(static fn($t) => substr(trim((string) $t), 0, 10), $rowsLibur)));
} catch (PDOException) {
  $liburNasional = [];
}

$slotJam = ['08:00', '09:00', '10:00', '11:00', '13:00', '14:00', '15:00', '16:00'];
try {
  $rowsSlot = $pdo->query("SELECT TIME_FORMAT(jam_slot, '%H:%i') FROM `jadwal_slot` WHERE aktif = 1 ORDER BY jam_slot ASC")->fetchAll(PDO::FETCH_COLUMN);
  $parsedSlot = array_values(array_filter(array_map(static fn($j) => trim((string) $j), $rowsSlot)));
  if ($parsedSlot !== []) {
    $slotJam = $parsedSlot;
  }
} catch (PDOException) {
  // Pertahankan daftar slot jam bawaan jika tabel jadwal_slot belum ada
}

$tz        = new DateTimeZone('Asia/Jakarta');
$hariIni   = new DateTimeImmutable('today', $tz);
$namaHari  = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];
$namaBulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];

$daftarTanggal = [];
for ($i = 0; $i < 14; $i++) {
  $d   = $hariIni->modify("+{$i} days");
  $ymd = $d->format('Y-m-d');
  $w   = (int) $d->format('w');
  $ket = $w === 0 ? 'Tutup' : (in_array($ymd, $liburNasional, true) ? 'Libur' : '');
  $daftarTanggal[] = [
    'nilai' => $ymd,
    'hari'  => $namaHari[$w],
    'tgl'   => $d->format('j'),
    'bulan' => $namaBulan[(int) $d->format('n')],
    'ket'   => $ket,
  ];
}
?>
<!DOCTYPE html>
<html lang="id">

<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Booking &amp; Pembayaran — <?= e((string) $cfgBengkel['nama_bengkel']) ?></title>
  <script src="https://cdn.tailwindcss.com/3.4.17"></script>
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: Object.fromEntries(['canvas', 'surface', 'ink', 'muted', 'line', 'accent', 'accent-hover'].map(n => [n, `var(--${n})`])),
          fontFamily: {
            display: ['system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Arial', 'sans-serif'],
            sans: ['system-ui', '-apple-system', 'Segoe UI', 'Roboto', 'Arial', 'sans-serif']
          },
        }
      }
    };
  </script>
  <style>
    :root {
      --canvas: #F5F4F0;
      --surface: #FFFFFF;
      --ink: #18181B;
      --muted: #52525B;
      --line: #E4E4E0;
      --accent: #C2410C;
      --accent-hover: #9A3412;
    }

    .pilih:has(:checked) {
      background: var(--accent);
      border-color: var(--ink);
      color: var(--surface);
      box-shadow: 4px 4px 0 var(--ink);
    }

    .pilih:has(:checked) small {
      color: var(--surface);
    }

    .pilih:has(:focus-visible) {
      outline: 2px solid var(--accent);
      outline-offset: 3px;
    }

    .pilih:has(:disabled) {
      opacity: .35;
      pointer-events: none;
    }

    #form fieldset>legend {
      float: left;
      width: 100%;
    }

    #form fieldset>legend+* {
      clear: both;
    }

    #form fieldset,
    .kartu-blok {
      border-radius: 1.25rem;
      padding: clamp(1.25rem, 3vw, 2rem);
    }

    #k-motor {
      background: repeating-linear-gradient(135deg, rgb(255 255 255 / .04) 0 2px, transparent 2px 14px), var(--ink);
      color: #fff;
    }

    #k-servis {
      background: var(--surface);
      border-top: 4px solid var(--accent);
      box-shadow: 0 20px 40px -24px rgb(24 24 27 / .35);
    }

    #k-sparepart {
      background: var(--surface);
      border: 2px solid var(--line);
    }

    #k-hari {
      background: linear-gradient(135deg, var(--accent), var(--accent-hover));
      color: #fff;
    }

    #k-hari label {
      color: var(--ink);
    }

    #k-hari label:has(:checked) {
      background: var(--ink);
      border-color: #fff;
      color: #fff;
      box-shadow: 4px 4px 0 rgb(0 0 0 / .3);
    }

    #k-jam {
      background: radial-gradient(rgb(24 24 27 / .1) 1px, transparent 1px) 0 0 / 14px 14px, var(--surface);
      border: 2px solid var(--ink);
    }

    #k-bayar {
      background: var(--surface);
      border: 2px solid var(--ink);
    }

    .kartu-blok {
      background: var(--surface);
      border: 2px dashed var(--line);
    }

    dialog#tiket,
    dialog#modal-qris {
      margin: auto;
      width: min(28rem, 100%);
      max-height: 92vh;
      background: #fff;
      border: 2px solid var(--ink);
      border-radius: 1.5rem;
    }

    dialog#tiket::backdrop,
    dialog#modal-qris::backdrop {
      background: rgb(24 24 27 / .75);
      backdrop-filter: blur(3px);
    }

    @media (max-width: 639px) {
      dialog#tiket {
        margin: auto 0 0;
        max-width: 100%;
        width: 100%;
        border-radius: 1.5rem 1.5rem 0 0;
      }
    }


    /* ── Selaras dengan dashboard: warna solid per bagian ── */
    html { scroll-behavior: smooth; }
    :root { --canvas: #F3F5F8; }
    .ic { width: 18px; height: 18px; flex: none; fill: none; stroke: currentColor; stroke-width: 1.8; stroke-linecap: round; stroke-linejoin: round; }
    body header { background: #111C2E; }
    .lencana { display: grid; place-items: center; width: 34px; height: 34px; flex: none; border-radius: 8px; background: #FFB000; color: #111C2E; }
    #langkah { position: sticky; top: 0; z-index: 25; display: grid; grid-template-columns: repeat(5, 1fr); background: #FFFFFF; }
    #langkah a { display: flex; gap: 8px; align-items: center; justify-content: center; padding: 12px 4px; font-weight: 600; color: #52525B; transition: background-color .25s; }
    #langkah a:hover { background: #F3F5F8; }
    #langkah a.selesai { color: #0F5C4A; }
    #langkah-garis { position: absolute; left: 0; bottom: 0; height: 3px; width: 100%; background: #C2410C; transform: scaleX(0); transform-origin: left; transition: transform .5s cubic-bezier(.22,1,.36,1); }
    #form fieldset, #form .kartu-blok, #info { border: 0; border-radius: 0; margin: 0; box-shadow: none; padding: clamp(28px, 4vw, 52px) clamp(16px, 4vw, 40px); scroll-margin-top: 48px; }
    #form #k-motor { background: #1F242C; color: #fff; }
    #form #k-servis { background: #E4ECF7; }
    #form #k-sparepart { background: #DCEBE4; }
    #form #k-hari { background: #A93A0B; color: #fff; }
    #form #k-jam { background: #FFF3C4; }
    #form #k-bayar { background: #33235C; color: #fff; --muted: #DCD5F0; }
    #form .kartu-blok { background: #E4E1F2; }
    #k-bayar .pilih, #k-bayar #panel-instruksi-bayar, #k-bayar #input-voucher, #k-bayar #btn-cek-voucher { --muted: #52525B; color: #18181B; }
    #k-bayar #status-voucher { color: #FFB000; }
    #k-bayar > div > label > span { color: #DCD5F0; }
    body > .min-h-screen { padding-bottom: 0; }
    #form ~ #info { padding-bottom: 128px; }
    #form .pilih { border-color: #fff; background: #fff; color: #18181B; border-radius: 8px; transition: transform .2s, border-color .2s, background-color .2s; }
    #form .pilih:hover { transform: translateY(-4px); border-color: #C2410C; }
    #form .pilih:has(:checked) { background: #FFB000; border-color: #111C2E; color: #18181B; box-shadow: none; animation: pantul .4s; }
    #form .pilih:has(:checked) small { color: #18181B; }
    #k-sparepart .daftar > div { background: #fff; border-color: #fff; border-radius: 8px; transition: transform .2s, border-color .2s; }
    #k-sparepart .daftar > div:hover { transform: translateY(-4px); border-color: #C2410C; }
    #k-sparepart .daftar > div.dipakai { border-color: #111C2E; background: #FFF0C7; }
    .cari { margin-bottom: 14px; width: min(320px, 100%); border: 2px solid #fff; border-radius: 6px; background: #fff; color: #18181B; padding: 8px 12px; }
    .jumlah { display: flex; align-items: center; gap: 4px; flex: none; }
    .jumlah button { width: 30px; height: 30px; border-radius: 6px; background: #111C2E; color: #fff; font-weight: 700; }
    .jumlah button:disabled { opacity: .35; }
    .jumlah button:active { transform: scale(.9); }
    .chip-voucher { border: 1px dashed #FFB000; border-radius: 6px; padding: 5px 12px; font-weight: 700; color: #FFB000; }
    .chip-voucher:hover { background: #FFB000; color: #111C2E; }
    #info { background: #0F5C4A; color: #fff; }
    #info h2 { font-size: 20px; font-weight: 700; margin-bottom: 16px; }
    .kisi { display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 220px), 1fr)); gap: 14px; }
    .kisi article { display: grid; gap: 8px; align-content: start; padding: 18px; border-radius: 8px; background: #fff; color: #18181B; }
    .kisi h3 { font-weight: 700; }
    .ic.besar { width: 28px; height: 28px; color: #C2410C; }
    .faq { display: grid; gap: 8px; margin-top: 16px; }
    .faq details { background: #fff; color: #18181B; border-radius: 8px; padding: 12px 16px; }
    .faq summary { cursor: pointer; font-weight: 700; }
    .faq details[open] p { margin-top: 8px; animation: naik .35s; }
    .js #form fieldset > *:not(legend), .js #form fieldset > legend { transition: opacity .5s, transform .6s cubic-bezier(.22,1,.36,1); }
    .js .muncul:not(.tampil) > *:not(legend), .js .muncul:not(.tampil) > legend { opacity: 0; transform: translateY(24px); }
    #info .kisi article { transition: transform .25s; }
    #info .kisi article:hover { transform: translateY(-5px); }
    .lencana:hover .ic, .kisi article:hover .ic, #langkah a:hover .ic { animation: goyang .65s; }
    #bar-harga.denyut { animation: pantul .45s; transform-origin: left; }
    dialog[open] { animation: naik .3s; }
    @keyframes naik { from { opacity: 0; transform: translateY(14px); } }
    @keyframes pantul { 45% { transform: scale(1.05); } }
    @keyframes goyang { 30% { transform: rotate(-14deg) scale(1.15); } 65% { transform: rotate(9deg) scale(1.08); } }
    @media (max-width: 560px) { #langkah a { flex-direction: column; gap: 3px; font-size: 11px; } }

    @media (prefers-reduced-motion: reduce) {

      *,
      *::before,
      *::after {
        animation: none !important;
        transition: none !important;
      }
    }
  </style>
</head>

<body class="overflow-x-clip bg-canvas font-sans text-[13px] leading-relaxed text-ink antialiased">
    <svg style="display:none" aria-hidden="true">
    <symbol id="i-moto" viewBox="0 0 24 24"><circle cx="5.5" cy="16.5" r="3"/><circle cx="18.5" cy="16.5" r="3"/><path d="M5.5 16.5 9 11h6l3.5 5.5M9 11 7 9H4M15 11l-1.5-4H17"/></symbol>
    <symbol id="i-wrench" viewBox="0 0 24 24"><path d="M14.5 6.5a4 4 0 0 0-5.3 5L3 17.7 6.3 21l6.2-6.2a4 4 0 0 0 5-5.3l-2.7 2.7-3-.5-.5-3Z"/></symbol>
    <symbol id="i-box" viewBox="0 0 24 24"><path d="m3 7 9-4 9 4v10l-9 4-9-4ZM3 7l9 4 9-4M12 11v10"/></symbol>
    <symbol id="i-kal" viewBox="0 0 24 24"><path d="M4 5h16v16H4ZM16 3v4M8 3v4M4 10h16"/></symbol>
    <symbol id="i-jam" viewBox="0 0 24 24"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></symbol>
    <symbol id="i-dompet" viewBox="0 0 24 24"><path d="M3 7h18v13H3ZM3 7l13-4v4M15 13.5h6"/></symbol>
    <symbol id="i-cek" viewBox="0 0 24 24"><path d="m5 12 4.5 4.5L19 7"/></symbol>
    <symbol id="i-pesan" viewBox="0 0 24 24"><path d="M4 4h16v12H9l-5 4Z"/></symbol>
    <symbol id="i-hp" viewBox="0 0 24 24"><path d="M7 2h10v20H7ZM11 18h2"/></symbol>
    <symbol id="i-nota" viewBox="0 0 24 24"><path d="M5 3h14v18l-3-2-2 2-2-2-2 2-2-2-3 2ZM9 8h6M9 12h6"/></symbol>
  </svg>
  <div class="min-h-screen pb-36">
    <header class="bg-ink px-5 py-6 text-white sm:px-10">
      <nav class="flex items-center justify-between">
        <a href="dashboard.php" class="flex items-center gap-2 font-display text-sm font-bold">
          <span class="flex h-7 w-7 items-center justify-center rounded bg-accent text-sm">M</span><?= e((string) $cfgBengkel['nama_bengkel']) ?>
        </a>
        <div class="flex items-center gap-4">
          <a href="profil.php#riwayat" class="text-xs text-zinc-300 underline underline-offset-4">Riwayat &amp; Nota</a>
          <a href="dashboard.php" class="text-xs text-zinc-300 underline underline-offset-4">Dashboard</a>
        </div>
      </nav>
      <div class="mt-5">
        <h1 class="font-display text-2xl font-bold leading-tight">Booking servis &amp; pembayaran.</h1>
        <p class="mt-1 text-zinc-300">Jadwal <?= e((string) $cfgBengkel['jam_buka']) ?>–<?= e((string) $cfgBengkel['jam_tutup']) ?> WIB · Pilih layanan, sparepart, metode pembayaran &amp; voucher aktif.</p>
      </div>
    </header>

    <nav id="langkah" aria-label="Langkah booking">
      <a href="#k-motor" data-langkah="k-motor"><svg class="ic" aria-hidden="true"><use href="#i-moto"/></svg><span>Motor</span></a>
      <a href="#k-servis" data-langkah="k-servis"><svg class="ic" aria-hidden="true"><use href="#i-wrench"/></svg><span>Layanan</span></a>
      <a href="#k-hari" data-langkah="k-hari"><svg class="ic" aria-hidden="true"><use href="#i-kal"/></svg><span>Tanggal</span></a>
      <a href="#k-jam" data-langkah="k-jam"><svg class="ic" aria-hidden="true"><use href="#i-jam"/></svg><span>Jam</span></a>
      <a href="#k-bayar" data-langkah="k-bayar"><svg class="ic" aria-hidden="true"><use href="#i-dompet"/></svg><span>Bayar</span></a>
      <i id="langkah-garis" aria-hidden="true"></i>
    </nav>

    <main class="w-full">
      <form id="form" data-api="../assets/api/waktu.php" action="../../backend/config/booking.php" method="POST" enctype="multipart/form-data" class="min-w-0">
        <input type="hidden" name="csrf" value="<?= e($_SESSION['csrf']) ?>">
        <input type="hidden" name="total_layanan" id="input-total-layanan" value="0">
        <input type="hidden" name="total_sparepart" id="input-total-sparepart" value="0">
        <input type="hidden" name="total_estimasi" id="input-total-estimasi" value="0">

        <fieldset id="k-motor">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-moto"/></svg></span>Motor yang mana?
          </legend>
          <?php if ($motors === []): ?>
            <div class="rounded-xl border border-zinc-700 bg-zinc-900/60 p-4 text-zinc-300">
              Belum ada motor terdaftar. <a href="profil.php#motor-saya" class="font-semibold text-orange-400 underline">Tambah motor di Profil</a>.
            </div>
          <?php else: ?>
            <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <?php foreach ($motors as $i => $m): ?>
                <?php $checked = ($motorTerpilih === (int) $m['id']) || ($motorTerpilih === 0 && $i === 0); ?>
                <label class="pilih flex cursor-pointer items-center gap-4 rounded-xl border-2 border-line bg-surface p-4 text-ink transition hover:-translate-y-0.5">
                  <input type="radio" name="motor" value="<?= (int) $m['id'] ?>" data-teks="<?= e($m['plat_nomor'] . ' · ' . $m['merk'] . ' ' . $m['tipe']) ?>" required class="sr-only" <?= $checked ? 'checked' : '' ?>>
                  <span class="min-w-0">
                    <span class="block font-display text-[13px] font-bold"><?= e($m['merk'] . ' ' . $m['tipe']) ?></span>
                    <small class="block text-muted"><?= e($m['plat_nomor']) ?></small>
                  </span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>

        <fieldset id="k-servis">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-wrench"/></svg></span>Pilih layanan (boleh lebih dari satu)
          </legend>
          <?php if ($layanans === []): ?>
            <p class="text-muted">Belum ada katalog layanan aktif di database.</p>
          <?php else: ?>
            <input type="search" class="cari" data-cari="#k-servis" placeholder="Cari layanan..." aria-label="Cari layanan...">
            <div class="daftar grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
              <?php foreach ($layanans as $lay): ?>
                <?php
                $preChecked = in_array($lay['nama'], $layananAwal, true);
                $stokInfo   = $stokLayanan[$lay['nama']] ?? null;
                $habisStok  = ($stokInfo !== null && $stokInfo <= 0);
                ?>
                <label class="pilih flex cursor-pointer items-center justify-between gap-3 rounded-xl border-2 border-line bg-surface p-4 transition hover:-translate-y-0.5">
                  <span class="flex items-center gap-3 min-w-0">
                    <input type="checkbox" name="layanan[]" value="<?= e($lay['nama']) ?>" data-harga="<?= (int) $lay['harga'] ?>" class="sr-only" <?= ($preChecked && !$habisStok) ? 'checked' : '' ?> <?= $habisStok ? 'disabled' : '' ?>>
                    <span class="min-w-0">
                      <span class="block font-display text-[13px] font-bold"><?= e($lay['nama']) ?></span>
                      <small class="block text-muted">
                        <?= e($lay['deskripsi']) ?>
                        <?php if ($stokInfo !== null): ?>
                          · Stok: <?= (int) $stokInfo ?>
                        <?php endif; ?>
                      </small>
                    </span>
                  </span>
                  <span class="shrink-0 font-semibold"><?= e(rupiah($lay['harga'])) ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>

        <fieldset id="k-sparepart">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-box"/></svg></span>Sparepart tambahan (opsional)
          </legend>
          <?php if ($spareparts === []): ?>
            <p class="text-muted">Belum ada data sparepart aktif di database.</p>
          <?php else: ?>
            <input type="search" class="cari" data-cari="#k-sparepart" placeholder="Cari sparepart..." aria-label="Cari sparepart...">
            <div class="daftar grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
              <?php foreach ($spareparts as $sp): ?>
                <?php $habis = $sp['stok'] <= 0; ?>
                <div class="flex items-center justify-between gap-3 rounded-xl border-2 border-line bg-canvas p-3.5 <?= $habis ? 'opacity-50' : '' ?>">
                  <div class="min-w-0">
                    <p class="truncate font-display text-[13px] font-bold text-ink"><?= e($sp['nama']) ?></p>
                    <small class="block text-muted">
                      <?= $sp['kode'] !== '' ? e($sp['kode']) . ' · ' : '' ?><?= e(rupiah($sp['harga'])) ?> / <?= e($sp['satuan']) ?> · Stok: <?= (int) $sp['stok'] ?>
                    </small>
                  </div>
                  <input
                    type="number"
                    name="sparepart[<?= (int) $sp['id'] ?>]"
                    data-harga="<?= (int) $sp['harga'] ?>"
                    data-nama="<?= e($sp['nama']) ?>"
                    min="0"
                    max="<?= (int) $sp['stok'] ?>"
                    value="0"
                    <?= $habis ? 'disabled' : '' ?>
                    aria-label="Jumlah <?= e($sp['nama']) ?>"
                    class="w-16 rounded-lg border-2 border-line bg-surface px-2 py-1.5 text-center font-semibold text-ink focus:border-ink">
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </fieldset>

        <fieldset id="k-hari" class="min-w-0">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-kal"/></svg></span>Hari apa?
          </legend>
          <p id="info-waktu" class="mb-2 text-white/90" role="status">Memuat jadwal...</p>
          <div id="daftar-tanggal" class="grid grid-cols-4 gap-3 sm:grid-cols-7">
            <?php foreach ($daftarTanggal as $t): ?>
              <label class="pilih block cursor-pointer rounded-xl border-2 border-line bg-surface py-4 text-center text-ink transition hover:-translate-y-0.5">
                <input type="radio" name="tanggal" value="<?= e($t['nilai']) ?>" data-teks="<?= e($t['hari'] . ', ' . $t['tgl'] . ' ' . $t['bulan']) ?>" required class="sr-only" <?= $t['ket'] !== '' ? 'disabled' : '' ?>>
                <small class="t-hari block text-muted"><?= e($t['hari']) ?></small>
                <span class="t-tgl block font-display text-base font-bold"><?= e($t['tgl']) ?></span>
                <small class="t-bulan block text-muted"><?= e($t['ket'] !== '' ? $t['ket'] : $t['bulan']) ?></small>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <fieldset id="k-jam">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-jam"/></svg></span>Jam berapa?
          </legend>
          <div class="grid grid-cols-2 gap-3 text-center sm:grid-cols-4 lg:grid-cols-8">
            <?php foreach ($slotJam as $jam): ?>
              <label class="pilih block cursor-pointer rounded-xl border-2 border-line bg-surface py-4 font-semibold transition hover:-translate-y-0.5">
                <input type="radio" name="jam" value="<?= e($jam) ?>" required class="sr-only"><?= e($jam) ?>
              </label>
            <?php endforeach; ?>
          </div>
        </fieldset>

        <fieldset id="k-bayar">
          <legend class="mb-5 flex items-center gap-3 font-display text-sm font-bold">
            <span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-dompet"/></svg></span>Metode pembayaran &amp; voucher
          </legend>
          <div class="grid gap-3 sm:grid-cols-3">
            <label class="pilih flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-line bg-surface p-4">
              <input type="radio" name="metode_bayar" value="bayar_di_bengkel" checked class="sr-only">
              <span class="font-display text-[13px] font-bold">Bayar di Bengkel</span>
              <small class="text-muted">Tunai / EDC setelah servis selesai</small>
            </label>
            <label class="pilih flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-line bg-surface p-4">
              <input type="radio" name="metode_bayar" value="transfer_bank" class="sr-only">
              <span class="font-display text-[13px] font-bold">Transfer Bank</span>
              <small class="text-muted"><?= e((string) $cfgBengkel['bank_nama']) ?> · <?= e((string) $cfgBengkel['bank_rek']) ?></small>
            </label>
            <label class="pilih flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-line bg-surface p-4">
              <input type="radio" name="metode_bayar" value="qris" class="sr-only">
              <span class="font-display text-[13px] font-bold">QRIS</span>
              <small class="text-muted">Scan QR saat konfirmasi tiket</small>
            </label>
          </div>

          <div id="panel-instruksi-bayar" class="mt-4 hidden rounded-xl border border-line bg-canvas p-4">
            <p id="teks-instruksi-bayar" class="font-semibold text-ink"></p>

            <div id="panel-qris" class="mt-3 hidden rounded-xl border-2 border-dashed border-ink bg-surface p-4">
              <div class="flex flex-col items-start gap-4 sm:flex-row sm:items-center">
                <img id="img-qris" src="" alt="Kode QRIS Mekanika" class="h-40 w-40 shrink-0 rounded-lg border border-line bg-white object-contain p-2">
                <div class="min-w-0 space-y-1.5">
                  <p class="font-display text-sm font-bold text-ink">Scan QRIS Mekanika</p>
                  <p class="text-muted">Nominal: <strong id="qris-nominal" class="text-ink">Rp0</strong></p>
                  <div class="flex flex-wrap gap-2 pt-1">
                    <a id="link-unduh-qris" href="" download="qris-mekanika.png" class="inline-block rounded-full border border-ink px-3.5 py-1.5 font-semibold text-ink hover:bg-canvas">Unduh QR</a>
                    <button type="button" id="btn-zoom-qris" class="rounded-full bg-ink px-3.5 py-1.5 font-semibold text-white">Perbesar</button>
                  </div>
                </div>
              </div>
            </div>

            <label class="mt-3 block">
              <span class="block text-muted">Upload bukti pembayaran (JPG/PNG/WEBP, maks 2MB — opsional saat booking)</span>
              <input type="file" name="bukti_bayar" accept="image/jpeg,image/png,image/webp" class="mt-1 block w-full text-xs">
            </label>
          </div>

          <div class="mt-4 flex flex-col gap-3 sm:flex-row sm:items-end">
            <label class="flex-1">
              <span class="block font-semibold text-muted">Kode voucher (opsional)</span>
              <input id="input-voucher" name="kode_voucher" list="list-voucher" maxlength="32" placeholder="Contoh: SERVIS10" class="mt-1 w-full rounded-xl border-2 border-line bg-canvas px-3 py-2.5 uppercase">
              <datalist id="list-voucher">
                <?php foreach ($vouchers as $v): ?>
                  <option value="<?= e((string) $v['kode']) ?>"><?= e((string) $v['judul']) ?></option>
                <?php endforeach; ?>
              </datalist>
            </label>
            <button type="button" id="btn-cek-voucher" class="rounded-full border-2 border-ink bg-surface px-5 py-2.5 font-semibold hover:bg-canvas">Terapkan voucher</button>
          </div>
          <?php if ($vouchers !== []): ?>
            <div class="mt-3 flex flex-wrap gap-2" aria-label="Voucher tersedia">
              <?php foreach ($vouchers as $v): ?>
                <button type="button" class="chip-voucher" data-kode="<?= e((string) $v['kode']) ?>" title="<?= e((string) $v['judul']) ?>"><?= e((string) $v['kode']) ?></button>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
          <p id="status-voucher" class="mt-2 font-semibold text-accent" role="status"></p>
        </fieldset>

        <label class="kartu-blok block font-semibold">
          <span class="flex items-center gap-3"><span class="lencana"><svg class="ic" aria-hidden="true"><use href="#i-pesan"/></svg></span>Keluhan tambahan (boleh kosong)</span>
          <textarea name="keluhan" rows="3" maxlength="500" placeholder="Contoh: rem depan berdecit atau tarikan berat" class="mt-2 w-full rounded-xl border-2 border-line bg-canvas p-3 font-normal focus:border-ink"></textarea>
        </label>
      </form>

      <section id="info" class="muncul">
        <h2>Sebelum datang ke bengkel</h2>
        <div class="kisi">
          <article class="muncul"><svg class="ic besar" aria-hidden="true"><use href="#i-nota"/></svg><h3>Siapkan STNK</h3><p>Bawa STNK agar data kendaraan mudah dicocokkan.</p></article>
          <article class="muncul"><svg class="ic besar" aria-hidden="true"><use href="#i-pesan"/></svg><h3>Tulis keluhan jelas</h3><p>Sebutkan kapan gejala muncul, misalnya saat mengerem atau saat mesin dingin.</p></article>
          <article class="muncul"><svg class="ic besar" aria-hidden="true"><use href="#i-jam"/></svg><h3>Datang lebih awal</h3><p>Tiba sekitar 10 menit sebelum jam yang dipilih.</p></article>
          <article class="muncul"><svg class="ic besar" aria-hidden="true"><use href="#i-hp"/></svg><h3>Simpan bukti bayar</h3><p>Untuk transfer atau QRIS, simpan bukti pembayarannya.</p></article>
        </div>
        <div class="faq">
          <details><summary>Apakah bukti bayar wajib diunggah sekarang?</summary><p>Tidak. Unggah bukti bersifat opsional saat booking.</p></details>
          <details><summary>Apa yang dimaksud total estimasi?</summary><p>Jumlah layanan dan sparepart yang dipilih setelah diskon voucher. Ini tagihan awal.</p></details>
          <details><summary>Di mana melihat booking saya?</summary><p>Buka menu Riwayat &amp; Nota di bagian atas halaman.</p></details>
        </div>
      </section>
    </main>
  </div>

  <div class="fixed inset-x-0 bottom-0 z-30 border-t border-line bg-surface px-4 py-3 shadow-[0_-8px_24px_rgb(24_24_27/.12)] sm:px-10">
    <p id="bar-pesan" role="alert" class="mb-2 font-semibold text-accent" hidden></p>
    <div class="flex items-center justify-between gap-4">
      <div class="min-w-0">
        <p class="text-[11px] text-muted">Total estimasi (<span id="bar-diskon-info">tanpa diskon</span>)</p>
        <p id="bar-harga" class="font-display text-lg font-bold text-accent">Rp0</p>
      </div>
      <button type="button" id="buka" class="rounded-full bg-accent px-6 py-3 text-xs font-semibold text-white hover:bg-accent-hover">Lihat tiket &amp; bayar</button>
    </div>
  </div>

  <dialog id="tiket" aria-labelledby="judul-tiket" class="overflow-y-auto bg-surface text-ink shadow-2xl">
    <div class="relative bg-ink p-6 text-white">
      <button type="button" data-tutup aria-label="Tutup" class="absolute right-4 top-4 flex h-8 w-8 items-center justify-center rounded-full bg-white/10 text-base">&times;</button>
      <p id="judul-tiket" class="font-display text-base font-bold">Ringkasan booking &amp; pembayaran</p>
      <p id="r-motor" class="mt-1 text-zinc-400">Belum dipilih</p>
    </div>
    <dl class="space-y-3 p-6">
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Layanan &amp; sparepart</dt>
        <dd id="r-layanan" class="text-right font-semibold">-</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Jadwal</dt>
        <dd id="r-jadwal" class="font-semibold">-</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Metode bayar</dt>
        <dd id="r-metode" class="font-semibold">-</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Subtotal jasa</dt>
        <dd id="r-subtotal-layanan" class="font-semibold">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Subtotal sparepart</dt>
        <dd id="r-subtotal-sparepart" class="font-semibold">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Subtotal</dt>
        <dd id="r-subtotal" class="font-semibold">Rp0</dd>
      </div>
      <div class="flex justify-between gap-4">
        <dt class="text-muted">Diskon voucher</dt>
        <dd id="r-diskon" class="font-semibold text-emerald-700">-Rp0</dd>
      </div>
    </dl>
    <div class="border-t-2 border-dashed border-ink p-6">
      <p class="text-muted">Total tagihan awal</p>
      <p id="r-harga" class="font-display text-2xl font-bold text-accent">Rp0</p>
      <button form="form" id="kirim" class="mt-4 w-full rounded-full bg-accent py-3 text-xs font-semibold text-white hover:bg-accent-hover">Konfirmasi &amp; buat tiket</button>
      <p id="pesan" role="status" class="mt-3 text-center font-semibold"></p>
      <a id="link-riwayat" href="profil.php#riwayat" hidden class="mt-3 block w-full rounded-full border-2 border-ink py-2.5 text-center font-semibold">Lihat di Riwayat &amp; Nota</a>
      <button type="button" data-tutup class="mt-2 w-full py-2 font-semibold text-muted">Ubah pilihan</button>
    </div>
  </dialog>

  <dialog id="modal-qris" class="p-6 text-center text-ink shadow-2xl">
    <p class="font-display text-sm font-bold"><?= e((string) $cfgBengkel['qris_label']) ?></p>
    <p id="qris-modal-nominal" class="mt-1 font-display text-lg font-bold text-accent">Rp0</p>
    <img src="<?= e((string) $cfgBengkel['qris_image']) ?>" alt="QRIS Mekanika" class="mx-auto mt-3 h-64 w-64 rounded-xl border border-line bg-white object-contain p-2">
    <button type="button" id="tutup-qris" class="mt-4 w-full rounded-full bg-ink py-2.5 font-semibold text-white">Tutup</button>
  </dialog>

  <script>
    const VOUCHERS = <?= json_encode($vouchers, JSON_UNESCAPED_UNICODE) ?>;
    const QRIS_IMG = '<?= e((string) $cfgBengkel['qris_image']) ?>';
    const CFG_BAYAR = {
      transfer_bank: 'Transfer ke <?= e((string) $cfgBengkel['bank_nama']) ?> <?= e((string) $cfgBengkel['bank_rek']) ?> a.n. <?= e((string) $cfgBengkel['bank_an']) ?>.',
      qris: 'Pembayaran <?= e((string) $cfgBengkel['qris_label']) ?> — scan QR di bawah atau upload bukti transfer/scan.'
    };
    const LABEL_METODE = {
      bayar_di_bengkel: 'Bayar di Bengkel',
      transfer_bank: 'Transfer Bank',
      qris: 'QRIS'
    };

    const form = document.getElementById('form');
    const $ = id => document.getElementById(id);
    const pilihan = n => form.querySelector(`[name="${n}"]:checked`);
    let selisih = 0;
    let voucherAktif = null;

    function fmtRp(n) {
      return 'Rp' + Math.max(0, Math.round(n)).toLocaleString('id-ID');
    }

    function hitungDiskon(subtotal) {
      if (!voucherAktif) return 0;
      if (typeof voucherAktif.diskon_tetap === 'number') return Math.min(subtotal, Math.max(0, voucherAktif.diskon_tetap));
      if (subtotal < Number(voucherAktif.minimal_transaksi || 0)) return 0;
      const nilai = Number(voucherAktif.nilai_diskon || 0);
      return voucherAktif.tipe_diskon === 'persen' ? Math.round(subtotal * (nilai / 100)) : Math.min(subtotal, nilai);
    }

    function hitungSubtotal() {
      const layanan = [...form.querySelectorAll('[name="layanan[]"]:checked')];
      const sparepartDipakai = [...form.querySelectorAll('input[name^="sparepart["]')]
        .map(el => {
          const max = parseInt(el.max || '0', 10);
          let qty = parseInt(el.value || '0', 10);
          if (Number.isNaN(qty) || qty < 0) qty = 0;
          if (max > 0 && qty > max) {
            qty = max;
            el.value = String(max);
          }
          return {
            nama: el.dataset.nama || '',
            qty,
            harga: Number(el.dataset.harga || 0),
          };
        })
        .filter(x => x.qty > 0);

      const subtotalLayanan = layanan.reduce((acc, el) => acc + Number(el.dataset.harga || 0), 0);
      const subtotalSparepart = sparepartDipakai.reduce((acc, x) => acc + (x.qty * x.harga), 0);
      return {
        layanan,
        sparepartDipakai,
        subtotalLayanan,
        subtotalSparepart,
        subtotal: subtotalLayanan + subtotalSparepart,
      };
    }

    function perbarui() {
      const t = pilihan('tanggal');
      const now = new Date(Date.now() + selisih);
      form.querySelectorAll('[name="jam"]').forEach(j => {
        j.disabled = !!t && new Date(`${t.value}T${j.value}:00+07:00`) < now;
        if (j.disabled) j.checked = false;
      });

      const {
        layanan,
        sparepartDipakai,
        subtotalLayanan,
        subtotalSparepart,
        subtotal
      } = hitungSubtotal();
      const diskon = hitungDiskon(subtotal);
      const total = Math.max(0, subtotal - diskon);

      if ($('input-total-layanan')) $('input-total-layanan').value = String(subtotalLayanan);
      if ($('input-total-sparepart')) $('input-total-sparepart').value = String(subtotalSparepart);
      if ($('input-total-estimasi')) $('input-total-estimasi').value = String(total);

      const m = pilihan('motor');
      const j = pilihan('jam');
      const met = pilihan('metode_bayar')?.value || 'bayar_di_bengkel';

      const panel = $('panel-instruksi-bayar');
      const panelQris = $('panel-qris');
      if (met === 'bayar_di_bengkel') {
        panel.classList.add('hidden');
        panelQris.classList.add('hidden');
      } else {
        panel.classList.remove('hidden');
        $('teks-instruksi-bayar').textContent = CFG_BAYAR[met] || '';
        if (met === 'qris') {
          panelQris.classList.remove('hidden');
          $('img-qris').src = QRIS_IMG;
          $('link-unduh-qris').href = QRIS_IMG;
          $('qris-nominal').textContent = fmtRp(total);
        } else {
          panelQris.classList.add('hidden');
        }
      }

      if ($('qris-modal-nominal')) $('qris-modal-nominal').textContent = fmtRp(total);

      const itemRingkasan = [
        ...layanan.map(x => x.value),
        ...sparepartDipakai.map(x => `${x.nama} x${x.qty}`),
      ];

      $('r-motor').textContent = m ? m.dataset.teks : 'Belum dipilih';
      $('r-layanan').textContent = itemRingkasan.length ? itemRingkasan.join(', ') : 'Belum dipilih';
      $('r-jadwal').textContent = (t && j) ? `${t.dataset.teks} · ${j.value} WIB` : 'Belum lengkap';
      $('r-metode').textContent = LABEL_METODE[met] || met;
      $('r-subtotal-layanan').textContent = fmtRp(subtotalLayanan);
      $('r-subtotal-sparepart').textContent = fmtRp(subtotalSparepart);
      $('r-subtotal').textContent = fmtRp(subtotal);
      $('r-diskon').textContent = '-' + fmtRp(diskon);
      $('r-harga').textContent = fmtRp(total);
      $('bar-harga').textContent = fmtRp(total);
      $('bar-diskon-info').textContent = diskon > 0 ? `hemat ${fmtRp(diskon)}` : (LABEL_METODE[met] || 'tanpa diskon');
    }

    $('btn-zoom-qris')?.addEventListener('click', () => $('modal-qris').showModal());
    $('tutup-qris')?.addEventListener('click', () => $('modal-qris').close());

    $('btn-cek-voucher').addEventListener('click', async () => {
      const kode = $('input-voucher').value.trim().toUpperCase();
      const {
        subtotal
      } = hitungSubtotal();
      if (!kode) {
        voucherAktif = null;
        $('status-voucher').textContent = 'Voucher dikosongkan.';
        perbarui();
        return;
      }
      if (subtotal <= 0) {
        $('status-voucher').textContent = 'Pilih minimal satu layanan atau sparepart dulu sebelum menerapkan voucher.';
        return;
      }
      try {
        const res = await fetch(`../../backend/config/cek_voucher.php?kode=${encodeURIComponent(kode)}&subtotal=${subtotal}`, {
          cache: 'no-store'
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          voucherAktif = null;
          $('status-voucher').textContent = data.pesan || 'Voucher tidak dapat digunakan.';
          perbarui();
          return;
        }
        const found = VOUCHERS.find(v => String(v.kode).toUpperCase() === kode);
        voucherAktif = found || {
          kode: data.kode,
          judul: data.pesan,
          diskon_tetap: Number(data.diskon || 0)
        };
        $('status-voucher').textContent = data.pesan;
        perbarui();
      } catch {
        $('status-voucher').textContent = 'Gagal memvalidasi voucher ke server.';
      }
    });

    function kurang() {
      if (!pilihan('motor')) return ['k-motor', 'Pilih motor terlebih dahulu.'];
      const {
        layanan,
        sparepartDipakai
      } = hitungSubtotal();
      if (!layanan.length && !sparepartDipakai.length) return ['k-servis', 'Pilih minimal satu layanan atau sparepart.'];
      if (!pilihan('tanggal')) return ['k-hari', 'Pilih tanggal servis.'];
      if (!pilihan('jam')) return ['k-jam', 'Pilih jam servis.'];
      return null;
    }

    async function muatTanggal() {
      try {
        const res = await fetch(form.dataset.api, {
          cache: 'no-store'
        });
        if (!res.ok) throw new Error(res.status);
        const data = await res.json();
        selisih = Date.parse(data.sekarang) - Date.now();
        $('info-waktu').textContent = 'Jadwal realtime dari server (WIB)';
      } catch {
        $('info-waktu').textContent = 'Jadwal aktif berdasarkan tanggal server (WIB)';
      }
      perbarui();
    }

    form.addEventListener('change', () => {
      $('bar-pesan').hidden = true;
      perbarui();
    });
    form.addEventListener('input', ev => {
      if (ev.target.matches('input[name^="sparepart["]')) {
        $('bar-pesan').hidden = true;
        perbarui();
      }
    });

    $('buka').addEventListener('click', () => {
      perbarui();
      const k = kurang();
      if (k) {
        $('bar-pesan').textContent = k[1];
        $('bar-pesan').hidden = false;
        $(k[0]).scrollIntoView({
          behavior: 'smooth',
          block: 'center'
        });
        return;
      }
      $('bar-pesan').hidden = true;
      $('pesan').textContent = '';
      $('link-riwayat').hidden = true;
      $('kirim').hidden = false;
      $('kirim').disabled = false;
      $('kirim').textContent = 'Konfirmasi & buat tiket';
      $('tiket').showModal();
    });

    document.querySelectorAll('[data-tutup]').forEach(b => b.addEventListener('click', () => $('tiket').close()));
    $('tiket').addEventListener('click', ev => {
      if (ev.target === $('tiket')) $('tiket').close();
    });

    form.addEventListener('submit', async ev => {
      ev.preventDefault();
      if (!$('tiket').open) return $('buka').click();
      const k = kurang();
      if (k) {
        $('pesan').textContent = k[1];
        return;
      }
      const btn = $('kirim');
      btn.disabled = true;
      btn.textContent = 'Memproses...';
      $('pesan').textContent = '';
      try {
        const res = await fetch(form.action, {
          method: 'POST',
          body: new FormData(form)
        });
        const data = await res.json();
        if (!res.ok || !data.ok) {
          $('pesan').textContent = data.pesan || 'Gagal memproses booking.';
          btn.disabled = false;
          btn.textContent = 'Konfirmasi & buat tiket';
          return;
        }
        btn.hidden = true;
        $('pesan').textContent = data.pesan || 'Booking berhasil dibuat.';
        $('link-riwayat').hidden = false;
      } catch {
        $('pesan').textContent = 'Terjadi kesalahan koneksi ke server.';
        btn.disabled = false;
        btn.textContent = 'Konfirmasi & buat tiket';
      }
    });

    perbarui();
    muatTanggal();
  </script>
  <script>
    (() => {
      // tombol tambah dan kurang sparepart
      document.querySelectorAll('input[name^="sparepart["]').forEach(input => {
        const bungkus = document.createElement('div');
        bungkus.className = 'jumlah';
        input.replaceWith(bungkus);
        const tombol = (teks, arah) => {
          const b = document.createElement('button');
          b.type = 'button';
          b.textContent = teks;
          b.disabled = input.disabled;
          b.setAttribute('aria-label', (arah > 0 ? 'Tambah ' : 'Kurangi ') + input.dataset.nama);
          b.addEventListener('click', () => {
            input.value = Math.max(0, Math.min(Number(input.max), Number(input.value || 0) + arah));
            input.dispatchEvent(new Event('input', { bubbles: true }));
          });
          return b;
        };
        bungkus.append(tombol('−', -1), input, tombol('+', 1));
        input.addEventListener('input', () => bungkus.parentElement.classList.toggle('dipakai', Number(input.value) > 0));
      });

      // pencarian layanan dan sparepart
      document.querySelectorAll('.cari').forEach(c => {
        c.addEventListener('input', () => {
          const q = c.value.trim().toLowerCase();
          document.querySelectorAll(c.dataset.cari + ' .daftar > *').forEach(x => x.style.display = x.textContent.toLowerCase().includes(q) ? '' : 'none');
        });
        c.addEventListener('keydown', ev => { if (ev.key === 'Enter') ev.preventDefault(); });
      });

      document.querySelectorAll('.chip-voucher').forEach(b => b.addEventListener('click', () => {
        $('input-voucher').value = b.dataset.kode;
        $('btn-cek-voucher').click();
      }));

      // penanda langkah
      const tandai = () => {
        const sub = hitungSubtotal();
        const isi = {
          'k-motor': !!pilihan('motor'),
          'k-servis': sub.layanan.length + sub.sparepartDipakai.length > 0,
          'k-hari': !!pilihan('tanggal'),
          'k-jam': !!pilihan('jam'),
          'k-bayar': !!pilihan('metode_bayar')
        };
        document.querySelectorAll('[data-langkah]').forEach(a => {
          const ok = isi[a.dataset.langkah];
          a.classList.toggle('selesai', ok);
          a.querySelector('use').setAttribute('href', ok ? '#i-cek' : '#i-' + a.dataset.ikon);
        });
        $('langkah-garis').style.transform = `scaleX(${Object.values(isi).filter(Boolean).length / 5})`;
      };
      document.querySelectorAll('[data-langkah]').forEach(a => a.dataset.ikon = a.querySelector('use').getAttribute('href').slice(3));
      form.addEventListener('change', tandai);
      form.addEventListener('input', tandai);
      tandai();

      let lama = $('bar-harga').textContent;
      new MutationObserver(() => {
        const el = $('bar-harga');
        if (el.textContent === lama) return;
        lama = el.textContent;
        el.classList.remove('denyut');
        void el.offsetWidth;
        el.classList.add('denyut');
      }).observe($('bar-harga'), { childList: true });

      if ('IntersectionObserver' in window) {
        document.documentElement.classList.add('js');
        const io = new IntersectionObserver(es => es.forEach(x => {
          if (!x.isIntersecting) return;
          x.target.classList.add('tampil');
          io.unobserve(x.target);
        }), { threshold: 0.05 });
        document.querySelectorAll('#form fieldset, #info').forEach(el => { el.classList.add('muncul'); io.observe(el); });
        document.querySelectorAll('.kisi article').forEach(el => el.classList.remove('muncul'));
      }
    })();
  </script>
</body>

</html>