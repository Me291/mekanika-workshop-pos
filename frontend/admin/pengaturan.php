<?php
// frontend/admin/pengaturan.php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php?error=akses');
    exit;
}

$roleMentah   = $_SESSION['admin_role'] ?? $_SESSION['role'] ?? '';
$adminRoleCek = preg_replace('/[\s_-]+/', '', strtolower(trim((string) $roleMentah)));
if (!in_array($adminRoleCek, ['superadmin', 'admin'], true)) {
    $_SESSION['notif_android'] = [
        'tipe'  => 'error',
        'pesan' => 'Halaman Pengaturan hanya dapat diakses oleh Admin dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function pg_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function pg_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_pengaturan'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

$configDir  = __DIR__ . '/../../backend/config';
$configFile = $configDir . '/pengaturan_bengkel.json';

$defaultConfig = [
    'nama_bengkel'          => 'Mekanika Motor',
    'tagline'               => 'Servis Rutin, Injeksi & CVT Transparan',
    'telepon'               => '0812-0000-0000',
    'whatsapp_cs'           => '6281200000000',
    'email'                 => 'halo@mekanika.local',
    'alamat'                => 'Jl. Bengkel No. 1, Jakarta',
    'jam_buka'              => '08:00',
    'jam_tutup'             => '17:30',
    'kuota_harian'          => 25,
    'slot_durasi_menit'     => 45,
    'ppn_persen'            => 0,
    'biaya_admin_nota'      => 0,
    'catatan_nota'          => 'Terima kasih telah mempercayakan perawatan motor Anda di Mekanika.',
    'interval_servis_bulan' => 3,
    'interval_oli_km'       => 2500,
    'auto_notif_booking'    => 1,
    'wajib_konfirmasi_biaya'=> 1,
    'updated_at'            => null,
    'updated_by'            => null,
];

// Deteksi tabel pengaturan opsional di DB
$tabelPengaturan = null;
foreach (['pengaturan', 'settings', 'konfigurasi'] as $cand) {
    try {
        $cek = $pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.tables
             WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1'
        );
        $cek->execute([$cand]);
        $nama = $cek->fetchColumn();
        if ($nama) {
            $tabelPengaturan = (string) $nama;
            break;
        }
    } catch (PDOException) {
        // abaikan
    }
}

$cfg = $defaultConfig;
if (is_file($configFile)) {
    $raw = json_decode((string) file_get_contents($configFile), true);
    if (is_array($raw)) {
        $cfg = array_merge($defaultConfig, $raw);
    }
}

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        pg_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: pengaturan.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? 'simpan');
    if ($aksi === 'reset_default') {
        $cfgBaru = $defaultConfig;
    } else {
        $cfgBaru = [
            'nama_bengkel'          => trim((string) ($_POST['nama_bengkel'] ?? $defaultConfig['nama_bengkel'])) ?: $defaultConfig['nama_bengkel'],
            'tagline'               => trim((string) ($_POST['tagline'] ?? '')),
            'telepon'               => trim((string) ($_POST['telepon'] ?? '')),
            'whatsapp_cs'           => preg_replace('/\D+/', '', (string) ($_POST['whatsapp_cs'] ?? '')) ?? '',
            'email'                 => trim((string) ($_POST['email'] ?? '')),
            'alamat'                => trim((string) ($_POST['alamat'] ?? '')),
            'jam_buka'              => trim((string) ($_POST['jam_buka'] ?? '08:00')),
            'jam_tutup'             => trim((string) ($_POST['jam_tutup'] ?? '17:30')),
            'kuota_harian'          => max(1, min(500, (int) ($_POST['kuota_harian'] ?? 25))),
            'slot_durasi_menit'     => max(15, min(240, (int) ($_POST['slot_durasi_menit'] ?? 45))),
            'ppn_persen'            => max(0.0, min(50.0, (float) ($_POST['ppn_persen'] ?? 0))),
            'biaya_admin_nota'      => max(0, (int) ($_POST['biaya_admin_nota'] ?? 0)),
            'catatan_nota'          => trim((string) ($_POST['catatan_nota'] ?? '')),
            'interval_servis_bulan' => max(1, min(24, (int) ($_POST['interval_servis_bulan'] ?? 3))),
            'interval_oli_km'       => max(500, min(20000, (int) ($_POST['interval_oli_km'] ?? 2500))),
            'auto_notif_booking'    => isset($_POST['auto_notif_booking']) ? 1 : 0,
            'wajib_konfirmasi_biaya'=> isset($_POST['wajib_konfirmasi_biaya']) ? 1 : 0,
        ];
    }

    $cfgBaru['updated_at'] = date('Y-m-d H:i:s');
    $cfgBaru['updated_by'] = (string) ($_SESSION['admin_nama'] ?? $_SESSION['admin_username'] ?? ('Admin #' . $_SESSION['admin_id']));

    if (!is_dir($configDir)) {
        @mkdir($configDir, 0775, true);
    }

    $jsonEncoded = json_encode($cfgBaru, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
    $tersimpan   = ($jsonEncoded !== false) && (@file_put_contents($configFile, $jsonEncoded . PHP_EOL, LOCK_EX) !== false);

    // Sinkronisasi opsional ke tabel key-value jika tersedia
    if ($tabelPengaturan !== null) {
        try {
            $cols = array_column(
                $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabelPengaturan) . '`')->fetchAll(PDO::FETCH_ASSOC),
                'Field'
            );
            $kCol = in_array('kunci', $cols, true) ? 'kunci' : (in_array('key_name', $cols, true) ? 'key_name' : (in_array('nama_pengaturan', $cols, true) ? 'nama_pengaturan' : null));
            $vCol = in_array('nilai', $cols, true) ? 'nilai' : (in_array('value', $cols, true) ? 'value' : (in_array('isi', $cols, true) ? 'isi' : null));
            if ($kCol !== null && $vCol !== null) {
                $tblQ = '`' . str_replace('`', '``', $tabelPengaturan) . '`';
                $stmtUp = $pdo->prepare("UPDATE $tblQ SET `$vCol` = ? WHERE `$kCol` = ?");
                $stmtIn = $pdo->prepare("INSERT INTO $tblQ (`$kCol`, `$vCol`) VALUES (?, ?)");
                foreach ($cfgBaru as $k => $v) {
                    $valStr = (string) $v;
                    $stmtUp->execute([$valStr, $k]);
                    if ($stmtUp->rowCount() === 0) {
                        $stmtIn->execute([$k, $valStr]);
                    }
                }
            }
        } catch (PDOException) {
            // file JSON tetap menjadi sumber utama jika skema tabel berbeda
        }
    }

    if ($tersimpan) {
        pg_flash_set('ok', $aksi === 'reset_default' ? 'Pengaturan dikembalikan ke nilai bawaan.' : 'Pengaturan bengkel berhasil disimpan.');
    } else {
        pg_flash_set('error', 'Gagal menulis file pengaturan ke backend/config/pengaturan_bengkel.json. Periksa izin folder.');
    }

    header('Location: pengaturan.php');
    exit;
}

$flash = $_SESSION['notif_pengaturan'] ?? null;
unset($_SESSION['notif_pengaturan']);

$activeMenu   = 'pengaturan';
$pageTitle    = 'Pengaturan Bengkel';
$pageSubtitle = 'Konfigurasi profil Mekanika, jam operasional, kuota antrean, nota, dan pengingat servis.';
$pageActions  = '';

require_once __DIR__ . '/partials/sidebar.php';
?>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= pg_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<form method="post" action="pengaturan.php" class="space-y-6">
  <input type="hidden" name="csrf" value="<?= pg_e($_SESSION['csrf']) ?>">
  <input type="hidden" name="aksi" value="simpan">

  <!-- ===== PROFIL BENGKEL ===== -->
  <section class="rounded-xl border border-line bg-surface p-5 sm:p-6">
    <div class="mb-4 border-b border-line pb-3">
      <h2 class="font-display text-[17px] font-bold text-ink">Profil Bengkel</h2>
      <p class="text-[12.5px] text-muted">Identitas yang tampil pada halaman publik, nota digital, dan pesan WhatsApp.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
      <div>
        <label for="pg-nama" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama bengkel</label>
        <input id="pg-nama" name="nama_bengkel" type="text" required maxlength="120" value="<?= pg_e($cfg['nama_bengkel']) ?>" class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-tagline" class="mb-1 block text-[12.5px] font-semibold text-ink">Tagline</label>
        <input id="pg-tagline" name="tagline" type="text" maxlength="160" value="<?= pg_e($cfg['tagline']) ?>" class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-telepon" class="mb-1 block text-[12.5px] font-semibold text-ink">Telepon bengkel</label>
        <input id="pg-telepon" name="telepon" type="text" maxlength="32" value="<?= pg_e($cfg['telepon']) ?>" class="num w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-wa" class="mb-1 block text-[12.5px] font-semibold text-ink">WhatsApp CS (format 628xxx)</label>
        <input id="pg-wa" name="whatsapp_cs" type="text" maxlength="25" value="<?= pg_e($cfg['whatsapp_cs']) ?>" class="num w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-email" class="mb-1 block text-[12.5px] font-semibold text-ink">Email</label>
        <input id="pg-email" name="email" type="email" maxlength="120" value="<?= pg_e($cfg['email']) ?>" class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-alamat" class="mb-1 block text-[12.5px] font-semibold text-ink">Alamat lengkap</label>
        <input id="pg-alamat" name="alamat" type="text" maxlength="255" value="<?= pg_e($cfg['alamat']) ?>" class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
    </div>
  </section>

  <!-- ===== OPERASIONAL & ANTREAN ===== -->
  <section class="rounded-xl border border-line bg-surface p-5 sm:p-6">
    <div class="mb-4 border-b border-line pb-3">
      <h2 class="font-display text-[17px] font-bold text-ink">Jam Operasional &amp; Kuota Antrean</h2>
      <p class="text-[12.5px] text-muted">Mengatur batas slot booking harian dan estimasi durasi pengerjaan.</p>
    </div>

    <div class="grid grid-cols-2 gap-4 lg:grid-cols-4">
      <div>
        <label for="pg-buka" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam buka</label>
        <input id="pg-buka" name="jam_buka" type="time" required value="<?= pg_e($cfg['jam_buka']) ?>" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-tutup" class="mb-1 block text-[12.5px] font-semibold text-ink">Jam tutup</label>
        <input id="pg-tutup" name="jam_tutup" type="time" required value="<?= pg_e($cfg['jam_tutup']) ?>" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-kuota" class="mb-1 block text-[12.5px] font-semibold text-ink">Kuota / hari</label>
        <input id="pg-kuota" name="kuota_harian" type="number" min="1" max="500" required value="<?= (int) $cfg['kuota_harian'] ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-durasi" class="mb-1 block text-[12.5px] font-semibold text-ink">Durasi slot (menit)</label>
        <input id="pg-durasi" name="slot_durasi_menit" type="number" min="15" max="240" step="5" required value="<?= (int) $cfg['slot_durasi_menit'] ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
    </div>
  </section>

  <!-- ===== NOTA, PAJAK & PENGINGAT ===== -->
  <section class="rounded-xl border border-line bg-surface p-5 sm:p-6">
    <div class="mb-4 border-b border-line pb-3">
      <h2 class="font-display text-[17px] font-bold text-ink">Nota, Biaya &amp; Pengingat Servis</h2>
      <p class="text-[12.5px] text-muted">Parameter default invoice serta rekomendasi interval perawatan berkala.</p>
    </div>

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <div>
        <label for="pg-ppn" class="mb-1 block text-[12.5px] font-semibold text-ink">PPN / Pajak (%)</label>
        <input id="pg-ppn" name="ppn_persen" type="number" min="0" max="50" step="0.5" value="<?= pg_e($cfg['ppn_persen']) ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-admin-fee" class="mb-1 block text-[12.5px] font-semibold text-ink">Biaya admin nota (Rp)</label>
        <input id="pg-admin-fee" name="biaya_admin_nota" type="number" min="0" step="500" value="<?= (int) $cfg['biaya_admin_nota'] ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-interval-bln" class="mb-1 block text-[12.5px] font-semibold text-ink">Interval servis (bulan)</label>
        <input id="pg-interval-bln" name="interval_servis_bulan" type="number" min="1" max="24" value="<?= (int) $cfg['interval_servis_bulan'] ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
      <div>
        <label for="pg-interval-km" class="mb-1 block text-[12.5px] font-semibold text-ink">Interval ganti oli (KM)</label>
        <input id="pg-interval-km" name="interval_oli_km" type="number" min="500" max="20000" step="500" value="<?= (int) $cfg['interval_oli_km'] ?>" class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      </div>
    </div>

    <div class="mt-4">
      <label for="pg-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan kaki nota</label>
      <textarea id="pg-catatan" name="catatan_nota" rows="2" maxlength="300" class="w-full rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"><?= pg_e($cfg['catatan_nota']) ?></textarea>
    </div>

    <div class="mt-4 flex flex-col gap-2.5 sm:flex-row sm:gap-6">
      <label class="inline-flex items-center gap-2 text-[13px] text-ink">
        <input type="checkbox" name="auto_notif_booking" value="1" <?= (int) $cfg['auto_notif_booking'] === 1 ? 'checked' : '' ?> class="h-4 w-4 rounded border-line accent-[var(--accent)]">
        <span>Kirim notifikasi otomatis saat status booking berubah</span>
      </label>
      <label class="inline-flex items-center gap-2 text-[13px] text-ink">
        <input type="checkbox" name="wajib_konfirmasi_biaya" value="1" <?= (int) $cfg['wajib_konfirmasi_biaya'] === 1 ? 'checked' : '' ?> class="h-4 w-4 rounded border-line accent-[var(--accent)]">
        <span>Wajibkan konfirmasi biaya tambahan ke pelanggan</span>
      </label>
    </div>
  </section>

  <!-- ===== AKSI SIMPAN ===== -->
  <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-line bg-surface px-5 py-4">
    <div class="text-[12px] text-muted">
      Penyimpanan: <code>backend/config/pengaturan_bengkel.json</code>
      <?php if ($tabelPengaturan !== null): ?>
        · Sinkron ke <code><?= pg_e($tabelPengaturan) ?></code>
      <?php endif; ?>
      <?php if (!empty($cfg['updated_at'])): ?>
        <span class="num block sm:inline">· Terakhir diubah <?= pg_e($cfg['updated_at']) ?><?= !empty($cfg['updated_by']) ? ' oleh ' . pg_e($cfg['updated_by']) : '' ?></span>
      <?php endif; ?>
    </div>

    <div class="flex items-center gap-2">
      <button
        type="submit"
        name="aksi"
        value="reset_default"
        onclick="return confirm('Kembalikan semua pengaturan ke nilai bawaan?');"
        class="rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-muted hover:border-ink hover:text-ink"
      >Reset Default</button>
      <button
        type="submit"
        name="aksi"
        value="simpan"
        class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]"
      >Simpan Pengaturan</button>
    </div>
  </div>
</form>

<?php require_once __DIR__ . '/partials/footer.php'; ?>