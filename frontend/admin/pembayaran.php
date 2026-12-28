<?php
// frontend/admin/pembayaran.php
date_default_timezone_set('Asia/Jakarta');

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION['admin_id'])) {
    header('Location: login.php?error=akses');
    exit;
}

$adminRoleCek = strtolower((string) ($_SESSION['admin_role'] ?? 'admin'));
if (!in_array($adminRoleCek, ['superadmin', 'admin', 'kasir'], true)) {
    $_SESSION['notif_android'] = [
        'tipe'  => 'error',
        'pesan' => 'Halaman Pembayaran hanya dapat diakses oleh Admin, Kasir, dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

// ===== HELPER LOKAL =====
function pb_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function pb_meta_tabel(PDO $pdo, string $tabel): array
{
    try {
        $cek = $pdo->prepare(
            'SELECT TABLE_NAME FROM information_schema.tables
             WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1'
        );
        $cek->execute([$tabel]);
        $namaAsli = $cek->fetchColumn();
        if (!$namaAsli) {
            return [];
        }
        return $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', (string) $namaAsli) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        return [];
    }
}

function pb_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function pb_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function pb_opsi_enum(array $metaRows, ?string $kolom): array
{
    if ($kolom === null) {
        return [];
    }
    foreach ($metaRows as $r) {
        if (($r['Field'] ?? '') === $kolom) {
            return pb_parse_enum((string) ($r['Type'] ?? ''));
        }
    }
    return [];
}

function pb_rupiah(int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function pb_tgl(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($tgl, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return pb_e($tgl);
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function pb_tgl_jam(?string $ts): string
{
    if (empty($ts)) {
        return '-';
    }
    $t = strtotime($ts);
    if (!$t) {
        return '-';
    }
    return pb_tgl(date('Y-m-d', $t)) . ', ' . date('H:i', $t);
}

function pb_is_status(string $status, string $kat): bool
{
    $s = strtolower(trim($status));
    return match ($kat) {
        'batal' => str_contains($s, 'batal') || str_contains($s, 'void') || str_contains($s, 'cancel'),
        'lunas' => ($s === 'lunas' || $s === 'paid' || str_contains($s, 'sudah bayar')) && !str_contains($s, 'belum'),
        'dp'    => $s === 'dp' || str_contains($s, 'sebagian') || str_contains($s, 'partial'),
        default => false,
    };
}

function pb_badge_invoice(string $status): string
{
    if (pb_is_status($status, 'lunas')) {
        return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
    }
    if (pb_is_status($status, 'batal')) {
        return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
    }
    return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
}

function pb_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'tab' && $v === 'semua') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'pembayaran.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

// ===== DETEKSI SKEMA TABEL =====
$hariIni = date('Y-m-d');

$invMeta = pb_meta_tabel($pdo, 'invoices');
$invCols = array_column($invMeta, 'Field');
$invS    = [
    'kode'       => pb_pilih_kolom($invCols, ['kode_invoice', 'nomor_invoice', 'no_invoice', 'kode_nota', 'no_nota', 'nomor_nota', 'invoice_number']),
    'booking_id' => pb_pilih_kolom($invCols, ['booking_id', 'id_booking']),
    'user_id'    => pb_pilih_kolom($invCols, ['user_id', 'pelanggan_id', 'id_user']),
    'nama_tamu'  => pb_pilih_kolom($invCols, ['nama_pelanggan', 'nama_customer', 'customer_name', 'nama_pembeli']),
    'voucher_kd' => pb_pilih_kolom($invCols, ['kode_voucher', 'voucher_code']),
    'subtotal'   => pb_pilih_kolom($invCols, ['subtotal', 'total_kotor', 'sub_total']),
    'diskon'     => pb_pilih_kolom($invCols, ['diskon', 'potongan', 'nominal_diskon', 'discount']),
    'total'      => pb_pilih_kolom($invCols, ['total', 'grand_total', 'total_bayar', 'total_akhir', 'jumlah_total']),
    'bayar'      => pb_pilih_kolom($invCols, ['uang_bayar', 'dibayar', 'jumlah_bayar', 'nominal_bayar', 'bayar', 'paid_amount']),
    'kembalian'  => pb_pilih_kolom($invCols, ['kembalian', 'uang_kembali', 'change_amount']),
    'metode'     => pb_pilih_kolom($invCols, ['metode_bayar', 'metode_pembayaran', 'payment_method', 'metode']),
    'status'     => pb_pilih_kolom($invCols, ['status_bayar', 'status_pembayaran', 'payment_status', 'status']),
    'catatan'    => pb_pilih_kolom($invCols, ['catatan', 'keterangan', 'notes']),
    'tgl_bayar'  => pb_pilih_kolom($invCols, ['tanggal_bayar', 'tgl_bayar', 'paid_at']),
    'tanggal'    => pb_pilih_kolom($invCols, ['tanggal', 'tgl_transaksi', 'tgl_invoice']),
    'created_at' => pb_pilih_kolom($invCols, ['created_at']),
];
$invDateCol = $invS['tgl_bayar'] ?? $invS['tanggal'] ?? $invS['created_at'];

$opsiMetode    = pb_opsi_enum($invMeta, $invS['metode']) ?: ['Tunai', 'QRIS', 'Transfer', 'Debit/E-Wallet'];
$opsiStatusInv = pb_opsi_enum($invMeta, $invS['status']) ?: ['Lunas', 'Belum Lunas'];
$bisaBatal     = empty(pb_opsi_enum($invMeta, $invS['status'])) || count(array_filter($opsiStatusInv, static fn($s) => pb_is_status($s, 'batal'))) > 0;

$uCols    = array_column(pb_meta_tabel($pdo, 'users'), 'Field');
$uNamaCol = pb_pilih_kolom($uCols, ['nama', 'nama_lengkap', 'name']);
$uWaCol   = pb_pilih_kolom($uCols, ['whatsapp', 'no_hp', 'no_telpon', 'telepon', 'hp']);

$hasInvoices = !empty($invCols);
$errorDb     = !$hasInvoices;
$errorDetail = '';
$dbNameAktif = '';

try {
    $dbNameAktif = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: '');
} catch (PDOException $ex) {
    $errorDb     = true;
    $errorDetail = $ex->getMessage();
}

// ===== TAB & FILTER =====
$tabOpsi = [
    'semua'       => 'Semua',
    'belum_lunas' => 'Belum lunas',
    'lunas'       => 'Lunas',
    'hari_ini'    => 'Hari ini',
    'batal'       => 'Dibatalkan',
];
$tabAktif = array_key_exists($_GET['tab'] ?? 'semua', $tabOpsi)
    ? (string) ($_GET['tab'] ?? 'semua')
    : 'semua';

$kataCari     = trim((string) ($_GET['q'] ?? ''));
$tglFilter    = trim((string) ($_GET['tanggal'] ?? ''));
$metodeFilter = trim((string) ($_GET['metode'] ?? ''));
if ($tglFilter !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglFilter)) {
    $tglFilter = '';
}
$perHalaman   = 15;
$halaman      = max(1, (int) ($_GET['page'] ?? 1));
$totalCocok   = 0;
$totalHalaman = 1;

$kpi = [
    'omzet_hari_ini'   => 0,
    'omzet_total'      => 0,
    'belum_lunas_jml'  => 0,
    'belum_lunas_rp'   => 0,
    'lunas_jml'        => 0,
];
$tabCount = array_fill_keys(array_keys($tabOpsi), 0);
$daftarInvoice = [];

if (!$errorDb) {
    try {
        // Hitung KPI & badge tab
        $sqlKpi = 'SELECT '
            . ($invS['status'] !== null ? "`{$invS['status']}` AS st" : "'Lunas' AS st") . ', '
            . ($invS['total'] !== null ? "`{$invS['total']}` AS tot" : '0 AS tot') . ', '
            . ($invS['bayar'] !== null ? "`{$invS['bayar']}` AS byr" : '0 AS byr') . ', '
            . ($invDateCol !== null ? "`$invDateCol` AS tgl" : "'' AS tgl")
            . ' FROM invoices';

        foreach ($pdo->query($sqlKpi)->fetchAll(PDO::FETCH_ASSOC) as $ri) {
            $tabCount['semua']++;
            $st  = (string) ($ri['st'] ?? '');
            $tot = (int) ($ri['tot'] ?? 0);
            $byr = (int) ($ri['byr'] ?? 0);
            $tgl = substr((string) ($ri['tgl'] ?? ''), 0, 10);

            if ($tgl === $hariIni) {
                $tabCount['hari_ini']++;
            }

            if (pb_is_status($st, 'batal')) {
                $tabCount['batal']++;
                continue;
            }
            if (pb_is_status($st, 'lunas')) {
                $tabCount['lunas']++;
                $kpi['lunas_jml']++;
                $kpi['omzet_total'] += $tot;
                if ($tgl === $hariIni) {
                    $kpi['omzet_hari_ini'] += $tot;
                }
            } else {
                $tabCount['belum_lunas']++;
                $kpi['belum_lunas_jml']++;
                $kpi['belum_lunas_rp'] += max(0, $tot - $byr);
            }
        }

        // Query daftar invoice sesuai tab & filter
        $selInv = ['i.*'];
        $jnInv  = [];
        if ($uNamaCol !== null && $invS['user_id'] !== null) {
            $selInv[] = "u.`$uNamaCol` AS _u_nama";
            if ($uWaCol !== null) {
                $selInv[] = "u.`$uWaCol` AS _u_wa";
            }
            $jnInv[] = "LEFT JOIN users u ON i.`{$invS['user_id']}` = u.id";
        }
        if ($invS['booking_id'] !== null) {
            $selInv[] = 'b.kode_booking AS _b_kode';
            $jnInv[]  = "LEFT JOIN bookings b ON i.`{$invS['booking_id']}` = b.id";
        }

        $where  = [];
        $params = [];

        if ($tabAktif === 'belum_lunas' && $invS['status'] !== null) {
            $stList = array_filter($opsiStatusInv, static fn($s) => !pb_is_status($s, 'lunas') && !pb_is_status($s, 'batal'));
            if ($stList) {
                $ph = implode(',', array_fill(0, count($stList), '?'));
                $where[] = "i.`{$invS['status']}` IN ($ph)";
                array_push($params, ...array_values($stList));
            }
        } elseif ($tabAktif === 'lunas' && $invS['status'] !== null) {
            $stLunasList = array_filter($opsiStatusInv, static fn($s) => pb_is_status($s, 'lunas'));
            if ($stLunasList) {
                $ph = implode(',', array_fill(0, count($stLunasList), '?'));
                $where[] = "i.`{$invS['status']}` IN ($ph)";
                array_push($params, ...array_values($stLunasList));
            }
        } elseif ($tabAktif === 'batal' && $invS['status'] !== null) {
            $stBatalList = array_filter($opsiStatusInv, static fn($s) => pb_is_status($s, 'batal'));
            if ($stBatalList) {
                $ph = implode(',', array_fill(0, count($stBatalList), '?'));
                $where[] = "i.`{$invS['status']}` IN ($ph)";
                array_push($params, ...array_values($stBatalList));
            }
        } elseif ($tabAktif === 'hari_ini' && $invDateCol !== null) {
            $where[]  = "DATE(i.`$invDateCol`) = ?";
            $params[] = $hariIni;
        }

        if ($tglFilter !== '' && $invDateCol !== null) {
            $where[]  = "DATE(i.`$invDateCol`) = ?";
            $params[] = $tglFilter;
        }
        if ($metodeFilter !== '' && $invS['metode'] !== null) {
            $where[]  = "i.`{$invS['metode']}` = ?";
            $params[] = $metodeFilter;
        }
        if ($kataCari !== '') {
            $lk = '%' . $kataCari . '%';
            $lp = [];
            if ($invS['kode'] !== null) { $lp[] = "i.`{$invS['kode']}` LIKE ?"; $params[] = $lk; }
            if ($invS['nama_tamu'] !== null) { $lp[] = "i.`{$invS['nama_tamu']}` LIKE ?"; $params[] = $lk; }
            if ($uNamaCol !== null && $invS['user_id'] !== null) { $lp[] = "u.`$uNamaCol` LIKE ?"; $params[] = $lk; }
            if ($invS['booking_id'] !== null) { $lp[] = 'b.kode_booking LIKE ?'; $params[] = $lk; }
            if ($lp) {
                $where[] = '(' . implode(' OR ', $lp) . ')';
            }
        }

        $fromSql  = 'FROM invoices i ' . implode(' ', $jnInv);
        $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

        $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
        $stmtCnt->execute($params);
        $totalCocok   = (int) $stmtCnt->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
        if ($halaman > $totalHalaman) {
            $halaman = $totalHalaman;
        }
        $offset = ($halaman - 1) * $perHalaman;

        $stmtI = $pdo->prepare('SELECT ' . implode(', ', $selInv) . " $fromSql $whereSql ORDER BY i.id DESC LIMIT $perHalaman OFFSET $offset");
        $stmtI->execute($params);

        foreach ($stmtI->fetchAll(PDO::FETCH_ASSOC) as $r) {
            $tot = $invS['total'] !== null ? (int) ($r[$invS['total']] ?? 0) : 0;
            $byr = $invS['bayar'] !== null ? (int) ($r[$invS['bayar']] ?? 0) : 0;
            $st  = $invS['status'] !== null ? (string) ($r[$invS['status']] ?? '') : 'Lunas';
            $namaPel = trim((string) ($r['_u_nama'] ?? ''));
            if ($namaPel === '' && $invS['nama_tamu'] !== null) {
                $namaPel = trim((string) ($r[$invS['nama_tamu']] ?? ''));
            }
            if ($namaPel === '') {
                $namaPel = 'Pelanggan Umum';
            }

            $daftarInvoice[] = [
                'id'           => (int) $r['id'],
                'kode'         => $invS['kode'] !== null ? (string) ($r[$invS['kode']] ?? ('#' . $r['id'])) : ('#' . $r['id']),
                'kode_booking' => trim((string) ($r['_b_kode'] ?? '')),
                'nama'         => $namaPel,
                'wa'           => trim((string) ($r['_u_wa'] ?? '')),
                'subtotal'     => $invS['subtotal'] !== null ? (int) ($r[$invS['subtotal']] ?? $tot) : $tot,
                'diskon'       => $invS['diskon'] !== null ? (int) ($r[$invS['diskon']] ?? 0) : 0,
                'voucher'      => $invS['voucher_kd'] !== null ? trim((string) ($r[$invS['voucher_kd']] ?? '')) : '',
                'total'        => $tot,
                'bayar'        => $byr,
                'sisa'         => max(0, $tot - $byr),
                'kembalian'    => $invS['kembalian'] !== null ? (int) ($r[$invS['kembalian']] ?? 0) : 0,
                'metode'       => $invS['metode'] !== null ? (string) ($r[$invS['metode']] ?? '-') : '-',
                'status'       => $st,
                'is_lunas'     => pb_is_status($st, 'lunas'),
                'is_batal'     => pb_is_status($st, 'batal'),
                'tgl_teks'     => $invDateCol !== null ? pb_tgl_jam($r[$invDateCol] ?? null) : '-',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$adaFilter = ($kataCari !== '' || $tglFilter !== '' || $metodeFilter !== '');

// ===== KONFIGURASI SIDEBAR (SAMA DENGAN KASIR.PHP) =====
$activeMenu   = 'pembayaran';
$pageTitle    = 'Pembayaran & Nota';
$pageSubtitle = 'Pantau seluruh transaksi, pelunasan piutang, dan cetak nota pelanggan.';
$pageActions  = '<a href="kasir.php" class="inline-flex items-center justify-center rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Buka Kasir</a>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.ks-modal {
    margin: auto;
    width: min(500px, calc(100% - 28px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.22);
  }
  dialog.ks-modal[open] {
    animation: ksModalIn 180ms var(--ease);
  }
  dialog.ks-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.ks-modal[open]) {
    overflow: hidden;
  }
  @keyframes ksModalIn {
    from { opacity: 0; transform: translateY(8px) scale(0.985); }
    to { opacity: 1; transform: translateY(0) scale(1); }
  }
  @media (prefers-reduced-motion: reduce) {
    dialog.ks-modal[open] { animation: none; }
  }
</style>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Data pembayaran belum dapat dimuat.</p>
    <p class="mt-1 text-[12.5px]">
      DB aktif: <code><?= pb_e($dbNameAktif ?: '-') ?></code> |
      <code>invoices</code>: <strong><?= $hasInvoices ? 'ada' : 'tidak ada' ?></strong>.
    </p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= pb_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI RINGKASAN ===== -->
  <section aria-label="Ringkasan pembayaran" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Omzet hari ini</p>
      <p class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]">
        <?= pb_e(pb_rupiah($kpi['omzet_hari_ini'])) ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted"><?= pb_e(pb_tgl($hariIni)) ?></p>
    </div>

    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Belum lunas</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none <?= $kpi['belum_lunas_jml'] > 0 ? 'text-[var(--warn-text)]' : 'text-ink' ?>">
        <?= number_format($kpi['belum_lunas_jml'], 0, ',', '.') ?>
      </p>
      <p class="num mt-1.5 text-[11.5px] text-muted">Sisa <?= pb_e(pb_rupiah($kpi['belum_lunas_rp'])) ?></p>
    </div>

    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Total lunas</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink">
        <?= number_format($kpi['lunas_jml'], 0, ',', '.') ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Seluruh nota lunas</p>
    </div>

    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Total pendapatan</p>
      <p class="num mt-1.5 text-[22px] font-bold leading-tight text-ink sm:text-[26px]">
        <?= pb_e(pb_rupiah($kpi['omzet_total'])) ?>
      </p>
      <p class="mt-1.5 text-[11.5px] text-muted">Akumulasi nota lunas</p>
    </div>
  </section>

  <!-- ===== TAB & FILTER ===== -->
  <section class="mb-5 space-y-4">
    <nav aria-label="Filter status pembayaran" class="overflow-x-auto border-b border-line">
      <ul class="flex min-w-max items-center gap-5">
        <?php foreach ($tabOpsi as $key => $label): ?>
          <?php $aktif = ($tabAktif === $key); ?>
          <li>
            <a
              href="<?= pb_e(pb_url(['tab' => $key])) ?>"
              <?= $aktif ? 'aria-current="page"' : '' ?>
              class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-2.5 text-[13px] font-semibold transition-colors duration-150 <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
            >
              <span><?= pb_e($label) ?></span>
              <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktif ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
                <?= $tabCount[$key] ?? 0 ?>
              </span>
            </a>
          </li>
        <?php endforeach; ?>
      </ul>
    </nav>

    <form method="get" action="pembayaran.php" class="flex flex-col gap-2.5 lg:flex-row lg:items-center">
      <?php if ($tabAktif !== 'semua'): ?>
        <input type="hidden" name="tab" value="<?= pb_e($tabAktif) ?>">
      <?php endif; ?>

      <div class="relative flex-1">
        <label for="cari-pembayaran" class="sr-only">Cari nota</label>
        <svg aria-hidden="true" class="pointer-events-none absolute inset-y-0 left-3 my-auto h-4 w-4 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
          <circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/>
        </svg>
        <input
          id="cari-pembayaran"
          type="search"
          name="q"
          value="<?= pb_e($kataCari) ?>"
          placeholder="Cari nomor nota, kode booking, atau nama pelanggan"
          class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13px] text-ink focus:border-accent focus:outline-none"
        >
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <select name="metode" aria-label="Filter metode bayar" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          <option value="">Semua metode</option>
          <?php foreach ($opsiMetode as $mtO): ?>
            <option value="<?= pb_e($mtO) ?>" <?= $metodeFilter === $mtO ? 'selected' : '' ?>><?= pb_e($mtO) ?></option>
          <?php endforeach; ?>
        </select>

        <?php if ($tabAktif !== 'hari_ini'): ?>
          <input type="date" name="tanggal" aria-label="Filter tanggal" value="<?= pb_e($tglFilter) ?>" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        <?php endif; ?>

        <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
        <?php if ($adaFilter): ?>
          <a href="<?= pb_e(pb_url(['tab' => $tabAktif])) ?>" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <!-- ===== TABEL INVOICE ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (!$daftarInvoice): ?>
      <div class="px-5 py-14 text-center">
        <p class="font-display text-[17px] font-bold text-ink">
          <?= $adaFilter ? 'Tidak ada nota yang cocok' : 'Belum ada data pembayaran di tab ini' ?>
        </p>
        <p class="mx-auto mt-1.5 max-w-md text-[13px] text-muted">Transaksi yang diproses melalui halaman Kasir akan tampil di sini.</p>
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full min-w-[820px] text-left text-[13px]">
          <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
            <tr>
              <th scope="col" class="px-4 py-3">Nota &amp; Tanggal</th>
              <th scope="col" class="px-4 py-3">Pelanggan</th>
              <th scope="col" class="px-4 py-3 text-right">Total &amp; Diskon</th>
              <th scope="col" class="px-4 py-3">Metode</th>
              <th scope="col" class="px-4 py-3">Status</th>
              <th scope="col" class="px-4 py-3 text-right">Aksi</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-line">
            <?php foreach ($daftarInvoice as $inv): ?>
              <?php $jsonInv = json_encode($inv, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE); ?>
              <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="num block font-semibold text-ink"><?= pb_e($inv['kode']) ?></span>
                  <span class="num mt-0.5 block text-[12px] text-muted"><?= pb_e($inv['tgl_teks']) ?></span>
                </td>
                <td class="px-4 py-3.5">
                  <span class="block font-semibold text-ink"><?= pb_e($inv['nama']) ?></span>
                  <?php if ($inv['kode_booking'] !== ''): ?>
                    <span class="num block text-[12px] text-muted">Booking <?= pb_e($inv['kode_booking']) ?></span>
                  <?php else: ?>
                    <span class="block text-[12px] text-muted">Transaksi langsung</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <span class="num block font-semibold text-ink"><?= pb_e(pb_rupiah($inv['total'])) ?></span>
                  <?php if ($inv['diskon'] > 0): ?>
                    <span class="num block text-[11.5px] text-[var(--ok-text)]">
                      Diskon -<?= pb_e(pb_rupiah($inv['diskon'])) ?><?= $inv['voucher'] !== '' ? ' (' . pb_e($inv['voucher']) . ')' : '' ?>
                    </span>
                  <?php endif; ?>
                  <?php if (!$inv['is_lunas'] && !$inv['is_batal'] && $inv['sisa'] > 0): ?>
                    <span class="num block text-[11.5px] font-semibold text-[var(--warn-text)]">Sisa <?= pb_e(pb_rupiah($inv['sisa'])) ?></span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3.5 whitespace-nowrap text-ink-soft"><?= pb_e($inv['metode']) ?></td>
                <td class="px-4 py-3.5 whitespace-nowrap">
                  <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= pb_e(pb_badge_invoice($inv['status'])) ?>">
                    <?= pb_e($inv['status']) ?>
                  </span>
                </td>
                <td class="px-4 py-3.5 text-right whitespace-nowrap">
                  <div class="inline-flex items-center justify-end gap-1.5">
                    <?php if (!$inv['is_lunas'] && !$inv['is_batal']): ?>
                      <button
                        type="button"
                        data-aksi-lunasi
                        data-inv="<?= pb_e((string) $jsonInv) ?>"
                        class="rounded-md bg-[var(--accent)] px-2.5 py-1.5 text-[12px] font-semibold text-white hover:bg-[var(--accent-hover)]"
                      >Lunasi</button>
                    <?php endif; ?>
                    <a
                      href="nota.php?id=<?= $inv['id'] ?>"
                      class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                    >Nota</a>
                    <?php if (!$inv['is_batal'] && $bisaBatal): ?>
                      <button
                        type="button"
                        data-aksi-batal-inv
                        data-inv="<?= pb_e((string) $jsonInv) ?>"
                        class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-bg)]"
                      >Batal</button>
                    <?php endif; ?>
                  </div>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>

    <?php if ($totalHalaman > 1): ?>
      <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line px-4 py-3 text-[12.5px]">
        <p class="num text-muted">
          Halaman <?= $halaman ?> dari <?= $totalHalaman ?> (total <?= number_format($totalCocok, 0, ',', '.') ?> data)
        </p>
        <div class="flex items-center gap-1.5">
          <?php if ($halaman > 1): ?>
            <a href="<?= pb_e(pb_url(['tab' => $tabAktif, 'q' => $kataCari, 'tanggal' => $tglFilter, 'metode' => $metodeFilter, 'page' => $halaman - 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Sebelumnya</a>
          <?php endif; ?>
          <?php if ($halaman < $totalHalaman): ?>
            <a href="<?= pb_e(pb_url(['tab' => $tabAktif, 'q' => $kataCari, 'tanggal' => $tglFilter, 'metode' => $metodeFilter, 'page' => $halaman + 1])) ?>" class="rounded-md border border-line bg-surface px-3 py-1.5 font-semibold text-ink hover:border-ink">Berikutnya</a>
          <?php endif; ?>
        </div>
      </div>
    <?php endif; ?>
  </section>

  <!-- MODAL PELUNASAN -->
  <dialog id="modal-lunasi" class="ks-modal" aria-labelledby="ln-judul">
    <form method="post" action="../../backend/config/kasir_admin.php">
      <input type="hidden" name="csrf" value="<?= pb_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="lunasi_invoice">
      <input type="hidden" name="invoice_id" id="ln-id" value="">
      <input type="hidden" name="return_tab" value="<?= pb_e($tabAktif === 'belum_lunas' ? 'belum_lunas' : 'riwayat') ?>">
      <input type="hidden" name="return_q" value="<?= pb_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= pb_e($tglFilter) ?>">
      <input type="hidden" name="return_metode" value="<?= pb_e($metodeFilter) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="ln-judul" class="font-display text-[19px] font-bold text-ink">Pelunasan Nota</h2>
          <p id="ln-sub" class="num mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <dl class="mb-4 grid grid-cols-3 gap-2 rounded-lg bg-canvas p-3 text-[12.5px]">
        <div>
          <dt class="text-muted">Total nota</dt>
          <dd id="ln-total" class="num mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-muted">Sudah dibayar</dt>
          <dd id="ln-bayar" class="num mt-0.5 font-semibold text-ink"></dd>
        </div>
        <div>
          <dt class="text-muted">Sisa tagihan</dt>
          <dd id="ln-sisa" class="num mt-0.5 font-bold text-accent"></dd>
        </div>
      </dl>

      <div class="space-y-3.5">
        <div>
          <label for="ln-metode" class="mb-1 block text-[12.5px] font-semibold text-ink">Metode pembayaran</label>
          <select id="ln-metode" name="metode_bayar" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
            <?php foreach ($opsiMetode as $mtO): ?>
              <option value="<?= pb_e($mtO) ?>"><?= pb_e($mtO) ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label for="ln-nominal" class="mb-1 block text-[12.5px] font-semibold text-ink">Nominal dibayarkan sekarang (Rp)</label>
          <input id="ln-nominal" name="nominal_bayar" type="number" min="1" required class="num w-full rounded-md border border-line bg-surface px-3 py-2 text-[14px] font-semibold text-ink focus:border-accent focus:outline-none">
        </div>
        <div>
          <label for="ln-catatan" class="mb-1 block text-[12.5px] font-semibold text-ink">Catatan (opsional)</label>
          <input id="ln-catatan" name="catatan" maxlength="300" placeholder="Contoh: Pelunasan via QRIS saat ambil motor" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan Pembayaran</button>
      </div>
    </form>
  </dialog>

  <!-- MODAL BATALKAN INVOICE -->
  <dialog id="modal-batal-inv" class="ks-modal" aria-labelledby="bi-judul">
    <form method="post" action="../../backend/config/kasir_admin.php">
      <input type="hidden" name="csrf" value="<?= pb_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="batalkan_invoice">
      <input type="hidden" name="invoice_id" id="bi-id" value="">
      <input type="hidden" name="return_tab" value="<?= pb_e($tabAktif === 'belum_lunas' ? 'belum_lunas' : 'riwayat') ?>">
      <input type="hidden" name="return_q" value="<?= pb_e($kataCari) ?>">
      <input type="hidden" name="return_tanggal" value="<?= pb_e($tglFilter) ?>">
      <input type="hidden" name="return_metode" value="<?= pb_e($metodeFilter) ?>">
      <input type="hidden" name="return_page" value="<?= $halaman ?>">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <div>
          <h2 id="bi-judul" class="font-display text-[19px] font-bold text-ink">Batalkan Nota?</h2>
          <p id="bi-sub" class="num mt-0.5 text-[12.5px] text-muted"></p>
        </div>
        <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <p class="mb-4 text-[13px] text-muted">
        Stok sparepart pada nota ini akan dikembalikan ke tabel <code>spareparts</code> (beserta mutasi retur di <code>sparepart_logs</code>) dan kuota voucher akan dikembalikan jika terpakai.
      </p>

      <div>
        <label for="bi-alasan" class="mb-1 block text-[12.5px] font-semibold text-ink">Alasan pembatalan (opsional)</label>
        <textarea id="bi-alasan" name="alasan_batal" rows="2" maxlength="400" placeholder="Contoh: Salah input item, nota dibuat ulang" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"></textarea>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Kembali</button>
        <button type="submit" class="rounded-md bg-red-700 px-4 py-2 text-[13px] font-semibold text-white hover:bg-red-800">Ya, Batalkan Nota</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const mLunasi = document.getElementById('modal-lunasi');
      const mBatal  = document.getElementById('modal-batal-inv');
      const formatRp = n => 'Rp' + Math.max(0, Number(n) || 0).toLocaleString('id-ID');

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('button');
        if (!btn) return;
        if (btn.hasAttribute('data-tutup-modal')) {
          btn.closest('dialog')?.close();
          return;
        }
        if (!btn.dataset.inv) return;

        let d = null;
        try {
          d = JSON.parse(btn.dataset.inv);
        } catch (err) {
          return;
        }

        if (btn.hasAttribute('data-aksi-lunasi')) {
          document.getElementById('ln-id').value = d.id;
          document.getElementById('ln-sub').textContent = `${d.kode}, ${d.nama}`;
          document.getElementById('ln-total').textContent = formatRp(d.total);
          document.getElementById('ln-bayar').textContent = formatRp(d.bayar);
          document.getElementById('ln-sisa').textContent = formatRp(d.sisa);
          document.getElementById('ln-nominal').value = d.sisa > 0 ? d.sisa : d.total;
          document.getElementById('ln-catatan').value = '';
          const selM = document.getElementById('ln-metode');
          if ([...selM.options].some(o => o.value === d.metode)) selM.value = d.metode;
          mLunasi.showModal();
        } else if (btn.hasAttribute('data-aksi-batal-inv')) {
          document.getElementById('bi-id').value = d.id;
          document.getElementById('bi-sub').textContent = `${d.kode}, ${d.nama}`;
          document.getElementById('bi-alasan').value = '';
          mBatal.showModal();
        }
      });

      document.querySelectorAll('dialog.ks-modal').forEach(dlg => {
        dlg.addEventListener('mousedown', ev => {
          if (ev.target !== dlg) return;
          const r = dlg.getBoundingClientRect();
          if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) {
            dlg.close();
          }
        });
      });
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>
