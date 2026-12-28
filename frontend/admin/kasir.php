<?php
// frontend/admin/kasir.php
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
        'pesan' => 'Halaman Kasir hanya dapat diakses oleh Admin, Kasir, dan Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function ks_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function ks_meta_tabel(PDO $pdo, string $tabel): array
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

function ks_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ks_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function ks_opsi_enum(array $metaRows, ?string $kolom): array
{
    if ($kolom === null) {
        return [];
    }
    foreach ($metaRows as $r) {
        if (($r['Field'] ?? '') === $kolom) {
            return ks_parse_enum((string) ($r['Type'] ?? ''));
        }
    }
    return [];
}

function ks_kolom_nullable(array $metaRows, ?string $kolom): bool
{
    if ($kolom === null) {
        return true;
    }
    foreach ($metaRows as $r) {
        if (($r['Field'] ?? '') === $kolom) {
            return strtoupper((string) ($r['Null'] ?? 'YES')) === 'YES';
        }
    }
    return true;
}

function ks_rupiah(int $angka): string
{
    return 'Rp' . number_format($angka, 0, ',', '.');
}

function ks_tgl(?string $tgl): string
{
    if (empty($tgl)) {
        return '-';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($tgl, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return ks_e($tgl);
    }
    $bulan = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function ks_tgl_jam(?string $ts): string
{
    if (empty($ts)) {
        return '-';
    }
    $t = strtotime($ts);
    if (!$t) {
        return '-';
    }
    return ks_tgl(date('Y-m-d', $t)) . ', ' . date('H:i', $t);
}

function ks_is_status(string $status, string $kat): bool
{
    $s = strtolower(trim($status));
    return match ($kat) {
        'batal' => str_contains($s, 'batal') || str_contains($s, 'void') || str_contains($s, 'cancel'),
        'lunas' => ($s === 'lunas' || $s === 'paid' || str_contains($s, 'sudah bayar')) && !str_contains($s, 'belum'),
        'dp'    => $s === 'dp' || str_contains($s, 'sebagian') || str_contains($s, 'partial'),
        default => false,
    };
}

function ks_badge_invoice(string $status): string
{
    if (ks_is_status($status, 'lunas')) {
        return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
    }
    if (ks_is_status($status, 'batal')) {
        return 'bg-[var(--danger-bg)] text-[var(--danger-text)]';
    }
    return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
}

function ks_badge_booking(string $status): string
{
    $s = strtolower(trim($status));
    if (str_contains($s, 'selesai')) {
        return 'bg-[var(--ok-bg)] text-[var(--ok-text)]';
    }
    if (str_contains($s, 'dikerjakan')) {
        return 'bg-[var(--accent-soft)] text-[var(--accent-text)]';
    }
    return 'bg-[var(--warn-bg)] text-[var(--warn-text)]';
}

function ks_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if ($v === '' || $v === null) {
            continue;
        }
        if ($k === 'tab' && $v === 'siap_bayar') {
            continue;
        }
        if ($k === 'page' && (int) $v <= 1) {
            continue;
        }
        $bersih[$k] = $v;
    }
    return 'kasir.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

$hariIni = date('Y-m-d');

$bkMeta = ks_meta_tabel($pdo, 'bookings');
$bkCols = array_column($bkMeta, 'Field');

$invMeta = ks_meta_tabel($pdo, 'invoices');
$invCols = array_column($invMeta, 'Field');

$hasBookings = !empty($bkCols);
$hasInvoices = !empty($invCols);

$invS = [
    'kode'       => ks_pilih_kolom($invCols, ['kode_invoice', 'nomor_invoice', 'no_invoice', 'kode_nota', 'no_nota', 'nomor_nota', 'invoice_number']),
    'booking_id' => ks_pilih_kolom($invCols, ['booking_id', 'id_booking']),
    'user_id'    => ks_pilih_kolom($invCols, ['user_id', 'pelanggan_id', 'id_user']),
    'nama_tamu'  => ks_pilih_kolom($invCols, ['nama_pelanggan', 'nama_customer', 'customer_name', 'nama_pembeli']),
    'voucher_kd' => ks_pilih_kolom($invCols, ['kode_voucher', 'voucher_code']),
    'subtotal'   => ks_pilih_kolom($invCols, ['subtotal', 'total_kotor', 'sub_total']),
    'diskon'     => ks_pilih_kolom($invCols, ['diskon', 'potongan', 'nominal_diskon', 'discount']),
    'total'      => ks_pilih_kolom($invCols, ['total', 'grand_total', 'total_bayar', 'total_akhir', 'jumlah_total']),
    'bayar'      => ks_pilih_kolom($invCols, ['uang_bayar', 'dibayar', 'jumlah_bayar', 'nominal_bayar', 'bayar', 'paid_amount']),
    'kembalian'  => ks_pilih_kolom($invCols, ['kembalian', 'uang_kembali', 'change_amount']),
    'metode'     => ks_pilih_kolom($invCols, ['metode_bayar', 'metode_pembayaran', 'payment_method', 'metode']),
    'status'     => ks_pilih_kolom($invCols, ['status_bayar', 'status_pembayaran', 'payment_status', 'status']),
    'catatan'    => ks_pilih_kolom($invCols, ['catatan', 'keterangan', 'notes']),
    'tgl_bayar'  => ks_pilih_kolom($invCols, ['tanggal_bayar', 'tgl_bayar', 'paid_at']),
    'tanggal'    => ks_pilih_kolom($invCols, ['tanggal', 'tgl_transaksi', 'tgl_invoice']),
    'created_at' => ks_pilih_kolom($invCols, ['created_at']),
];
$invDateCol = $invS['tgl_bayar'] ?? $invS['tanggal'] ?? $invS['created_at'];

$opsiMetode = ks_opsi_enum($invMeta, $invS['metode']) ?: ['Tunai', 'QRIS', 'Transfer', 'Debit/E-Wallet'];
$opsiStatusInv = ks_opsi_enum($invMeta, $invS['status']) ?: ['Lunas', 'Belum Lunas'];
$opsiStatusForm = array_values(array_filter($opsiStatusInv, static fn($s) => !ks_is_status($s, 'batal'))) ?: ['Lunas', 'Belum Lunas'];

$bisaWalkIn = ($invS['booking_id'] === null) || ks_kolom_nullable($invMeta, $invS['booking_id']);
$userWajib  = ($invS['user_id'] !== null) && !ks_kolom_nullable($invMeta, $invS['user_id']);
$bisaBatal  = empty(ks_opsi_enum($invMeta, $invS['status'])) || count(array_filter($opsiStatusInv, static fn($s) => ks_is_status($s, 'batal'))) > 0;

$uCols    = array_column(ks_meta_tabel($pdo, 'users'), 'Field');
$uNamaCol = ks_pilih_kolom($uCols, ['nama', 'nama_lengkap', 'name']);
$uWaCol   = ks_pilih_kolom($uCols, ['whatsapp', 'no_hp', 'no_telpon', 'telepon', 'hp']);

$mCols    = array_column(ks_meta_tabel($pdo, 'motors'), 'Field');
$mMerkCol = ks_pilih_kolom($mCols, ['merk', 'merek']);
$mTipeCol = ks_pilih_kolom($mCols, ['tipe', 'model', 'nama_motor', 'jenis_motor']);
$mPlatCol = ks_pilih_kolom($mCols, ['plat_nomor', 'no_polisi', 'nopol', 'plat']);

$spCols = array_column(ks_meta_tabel($pdo, 'spareparts'), 'Field');
$spS    = [
    'kode'     => ks_pilih_kolom($spCols, ['kode', 'kode_part', 'sku', 'kode_sparepart']),
    'nama'     => ks_pilih_kolom($spCols, ['nama', 'nama_part', 'nama_sparepart', 'name']),
    'kategori' => ks_pilih_kolom($spCols, ['kategori', 'category']),
    'harga'    => ks_pilih_kolom($spCols, ['harga_jual', 'harga', 'price']),
    'stok'     => ks_pilih_kolom($spCols, ['stok', 'stock', 'qty']),
    'satuan'   => ks_pilih_kolom($spCols, ['satuan', 'unit']),
    'aktif'    => ks_pilih_kolom($spCols, ['aktif', 'is_active', 'status']),
];

$vcCols = array_column(ks_meta_tabel($pdo, 'vouchers'), 'Field');
$vcS    = [
    'kode'     => ks_pilih_kolom($vcCols, ['kode', 'kode_voucher', 'code']),
    'nama'     => ks_pilih_kolom($vcCols, ['nama', 'judul', 'nama_voucher', 'deskripsi']),
    'tipe'     => ks_pilih_kolom($vcCols, ['tipe', 'jenis', 'tipe_diskon', 'jenis_diskon', 'discount_type']),
    'nilai'    => ks_pilih_kolom($vcCols, ['nilai', 'nilai_diskon', 'diskon', 'besar_diskon', 'discount_value', 'value']),
    'min'      => ks_pilih_kolom($vcCols, ['min_transaksi', 'min_belanja', 'minimal_belanja', 'min_order']),
    'maks'     => ks_pilih_kolom($vcCols, ['maks_diskon', 'max_diskon', 'maksimal_diskon', 'max_discount']),
    'kuota'    => ks_pilih_kolom($vcCols, ['kuota', 'quota', 'stok', 'limit_pakai']),
    'terpakai' => ks_pilih_kolom($vcCols, ['terpakai', 'used', 'jumlah_pakai', 'used_count']),
    'mulai'    => ks_pilih_kolom($vcCols, ['berlaku_mulai', 'tgl_mulai', 'mulai', 'start_date', 'valid_from']),
    'sampai'   => ks_pilih_kolom($vcCols, ['berlaku_sampai', 'tgl_selesai', 'tgl_berakhir', 'expired_at', 'berakhir', 'end_date', 'valid_until']),
    'aktif'    => ks_pilih_kolom($vcCols, ['aktif', 'is_active', 'status']),
];

$reqBookingId = (int) ($_GET['booking_id'] ?? 0);
$reqModeBaru  = (($_GET['mode'] ?? '') === 'baru');
$isModeKasir  = ($reqBookingId > 0 || $reqModeBaru);

$errorDb     = (!$hasBookings || !$hasInvoices);
$errorDetail = '';
$dbNameAktif = '';

try {
    $dbNameAktif = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: '');
} catch (PDOException $ex) {
    $errorDb = true;
    $errorDetail = $ex->getMessage();
}

$tabOpsi = [
    'siap_bayar'     => 'Siap bayar',
    'belum_lunas'    => 'Belum lunas',
    'servis_aktif'   => 'Servis aktif',
    'lunas_hari_ini' => 'Lunas hari ini',
    'riwayat'        => 'Riwayat',
];
$tabAktif = array_key_exists($_GET['tab'] ?? 'siap_bayar', $tabOpsi) ? (string) ($_GET['tab'] ?? 'siap_bayar') : 'siap_bayar';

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
    'siap_bayar'      => 0,
    'belum_lunas_jml' => 0,
    'belum_lunas_rp'  => 0,
    'omzet_hari_ini'  => 0,
    'transaksi_hari'  => 0,
];
$tabCount = array_fill_keys(array_keys($tabOpsi), 0);

$daftarBooking   = [];
$daftarInvoice   = [];
$bookingPos      = null;
$invoiceSudahAda = null;
$itemAwalPos     = [];
$daftarSparepart = [];
$daftarVoucher   = [];
$daftarPelanggan = [];

if (!$errorDb) {
    try {
        $bookedInvoiceIds = [];
        if ($invS['booking_id'] !== null) {
            $sqlBinv = "SELECT `{$invS['booking_id']}` AS bid"
                . ($invS['status'] !== null ? ", `{$invS['status']}` AS st" : ", '' AS st")
                . " FROM invoices WHERE `{$invS['booking_id']}` IS NOT NULL";
            foreach ($pdo->query($sqlBinv)->fetchAll(PDO::FETCH_ASSOC) as $bi) {
                if (!ks_is_status((string) ($bi['st'] ?? ''), 'batal')) {
                    $bookedInvoiceIds[] = (int) $bi['bid'];
                }
            }
            $bookedInvoiceIds = array_values(array_unique(array_filter($bookedInvoiceIds)));
        }

        $notInClause = $bookedInvoiceIds ? ' AND b.id NOT IN (' . implode(',', $bookedInvoiceIds) . ')' : '';

        $kpi['siap_bayar'] = (int) $pdo->query("SELECT COUNT(*) FROM bookings b WHERE b.status = 'Selesai' $notInClause")->fetchColumn();
        $tabCount['siap_bayar'] = $kpi['siap_bayar'];
        $tabCount['servis_aktif'] = (int) $pdo->query("SELECT COUNT(*) FROM bookings b WHERE b.status IN ('Dikerjakan', 'Menunggu Sparepart') $notInClause")->fetchColumn();

        $sqlAllKpi = 'SELECT '
            . ($invS['status'] !== null ? "`{$invS['status']}` AS st" : "'Lunas' AS st") . ', '
            . ($invS['total'] !== null ? "`{$invS['total']}` AS tot" : '0 AS tot') . ', '
            . ($invS['bayar'] !== null ? "`{$invS['bayar']}` AS byr" : '0 AS byr') . ', '
            . ($invDateCol !== null ? "`$invDateCol` AS tgl" : "'' AS tgl")
            . ' FROM invoices';

        foreach ($pdo->query($sqlAllKpi)->fetchAll(PDO::FETCH_ASSOC) as $ri) {
            $tabCount['riwayat']++;
            $st  = (string) ($ri['st'] ?? '');
            $tot = (int) ($ri['tot'] ?? 0);
            $byr = (int) ($ri['byr'] ?? 0);
            $tgl = substr((string) ($ri['tgl'] ?? ''), 0, 10);

            if (ks_is_status($st, 'batal')) {
                continue;
            }
            if (ks_is_status($st, 'lunas')) {
                if ($tgl === $hariIni) {
                    $kpi['omzet_hari_ini'] += $tot;
                    $kpi['transaksi_hari']++;
                }
            } else {
                $kpi['belum_lunas_jml']++;
                $kpi['belum_lunas_rp'] += max(0, $tot - $byr);
            }
        }
        $tabCount['belum_lunas']    = $kpi['belum_lunas_jml'];
        $tabCount['lunas_hari_ini'] = $kpi['transaksi_hari'];

        if ($isModeKasir) {
            if ($reqBookingId > 0) {
                $selBk = ['b.*'];
                $jnBk  = [];
                if ($uNamaCol !== null) {
                    $selBk[] = "u.`$uNamaCol` AS _u_nama";
                    if ($uWaCol !== null) $selBk[] = "u.`$uWaCol` AS _u_wa";
                    $jnBk[] = 'LEFT JOIN users u ON b.user_id = u.id';
                }
                if ($mCols) {
                    if ($mMerkCol !== null) $selBk[] = "m.`$mMerkCol` AS _m_merk";
                    if ($mTipeCol !== null) $selBk[] = "m.`$mTipeCol` AS _m_tipe";
                    if ($mPlatCol !== null) $selBk[] = "m.`$mPlatCol` AS _m_plat";
                    $jnBk[] = 'LEFT JOIN motors m ON b.motor_id = m.id';
                }
                $stmtB = $pdo->prepare('SELECT ' . implode(', ', $selBk) . ' FROM bookings b ' . implode(' ', $jnBk) . ' WHERE b.id = ? LIMIT 1');
                $stmtB->execute([$reqBookingId]);
                $bkRaw = $stmtB->fetch(PDO::FETCH_ASSOC);

                if ($bkRaw) {
                    if ($invS['booking_id'] !== null) {
                        $stmtCek = $pdo->prepare(
                            'SELECT id'
                            . ($invS['kode'] !== null ? ", `{$invS['kode']}` AS kode" : ", '' AS kode")
                            . ($invS['status'] !== null ? ", `{$invS['status']}` AS st" : ", '' AS st")
                            . " FROM invoices WHERE `{$invS['booking_id']}` = ? ORDER BY id DESC"
                        );
                        $stmtCek->execute([$reqBookingId]);
                        foreach ($stmtCek->fetchAll(PDO::FETCH_ASSOC) as $ci) {
                            if (!ks_is_status((string) ($ci['st'] ?? ''), 'batal')) {
                                $invoiceSudahAda = [
                                    'id'     => (int) $ci['id'],
                                    'kode'   => (string) ($ci['kode'] ?: ('#' . $ci['id'])),
                                    'status' => (string) ($ci['st'] ?? ''),
                                ];
                                break;
                            }
                        }
                    }

                    $bookingPos = [
                        'id'              => (int) $bkRaw['id'],
                        'kode'            => (string) ($bkRaw['kode_booking'] ?? ('BK-' . $bkRaw['id'])),
                        'user_id'         => (int) ($bkRaw['user_id'] ?? 0),
                        'nama'            => trim((string) ($bkRaw['_u_nama'] ?? ('User #' . ($bkRaw['user_id'] ?? 0)))),
                        'wa'              => trim((string) ($bkRaw['_u_wa'] ?? '')),
                        'motor'           => trim(((string) ($bkRaw['_m_merk'] ?? '')) . ' ' . ((string) ($bkRaw['_m_tipe'] ?? ''))) ?: ('Motor #' . ($bkRaw['motor_id'] ?? 0)),
                        'plat'            => strtoupper(trim((string) ($bkRaw['_m_plat'] ?? ''))),
                        'layanan'         => trim((string) ($bkRaw['layanan'] ?? 'Servis')),
                        'keluhan'         => trim((string) ($bkRaw['keluhan'] ?? '')),
                        'tanggal_teks'    => ks_tgl((string) ($bkRaw['tanggal'] ?? '')),
                        'jam'             => substr((string) ($bkRaw['jam'] ?? '00:00'), 0, 5),
                        'status'          => (string) ($bkRaw['status'] ?? 'Menunggu'),
                        'nama_mekanik'    => trim((string) ($bkRaw['nama_mekanik'] ?? '')),
                        'catatan_mekanik' => trim((string) ($bkRaw['catatan_mekanik'] ?? '')),
                        'estimasi_harga'  => (int) ($bkRaw['estimasi_harga'] ?? 0),
                        'biaya_tambahan'  => (int) ($bkRaw['biaya_tambahan'] ?? 0),
                    ];

                    $itemAwalPos[] = [
                        'tipe'         => 'jasa',
                        'sparepart_id' => 0,
                        'nama_item'    => $bookingPos['layanan'] !== '' ? $bookingPos['layanan'] : 'Jasa Servis',
                        'qty'          => 1,
                        'harga_satuan' => $bookingPos['estimasi_harga'],
                        'max_stok'     => null,
                    ];
                    if ($bookingPos['biaya_tambahan'] > 0) {
                        $itemAwalPos[] = [
                            'tipe'         => 'tambahan',
                            'sparepart_id' => 0,
                            'nama_item'    => 'Biaya tambahan pengerjaan',
                            'qty'          => 1,
                            'harga_satuan' => $bookingPos['biaya_tambahan'],
                            'max_stok'     => null,
                        ];
                    }
                }
            }

            if ($spCols && $spS['nama'] !== null && $spS['harga'] !== null) {
                $selSp = 'id, `' . $spS['nama'] . '` AS nama, `' . $spS['harga'] . '` AS harga'
                    . ($spS['kode'] !== null ? ", `{$spS['kode']}` AS kode" : ", '' AS kode")
                    . ($spS['kategori'] !== null ? ", `{$spS['kategori']}` AS kategori" : ", '' AS kategori")
                    . ($spS['stok'] !== null ? ", `{$spS['stok']}` AS stok" : ', NULL AS stok')
                    . ($spS['satuan'] !== null ? ", `{$spS['satuan']}` AS satuan" : ", 'pcs' AS satuan")
                    . ($spS['aktif'] !== null ? ", `{$spS['aktif']}` AS aktif" : ', 1 AS aktif');

                foreach ($pdo->query("SELECT $selSp FROM spareparts ORDER BY `{$spS['nama']}` ASC")->fetchAll(PDO::FETCH_ASSOC) as $sp) {
                    $stAk = strtolower(trim((string) ($sp['aktif'] ?? '1')));
                    if (in_array($stAk, ['0', 'false', 'nonaktif', 'tidak', 'inactive'], true)) {
                        continue;
                    }
                    $daftarSparepart[] = [
                        'id'       => (int) $sp['id'],
                        'kode'     => (string) ($sp['kode'] ?? ''),
                        'nama'     => (string) $sp['nama'],
                        'kategori' => (string) ($sp['kategori'] ?? ''),
                        'harga'    => (int) $sp['harga'],
                        'stok'     => $sp['stok'] !== null ? (int) $sp['stok'] : null,
                        'satuan'   => trim((string) ($sp['satuan'] ?: 'pcs')),
                    ];
                }
            }

            if ($vcCols && $vcS['kode'] !== null && $vcS['nilai'] !== null) {
                foreach ($pdo->query('SELECT * FROM vouchers ORDER BY id DESC LIMIT 100')->fetchAll(PDO::FETCH_ASSOC) as $vc) {
                    if ($vcS['aktif'] !== null) {
                        $ak = strtolower(trim((string) ($vc[$vcS['aktif']] ?? '1')));
                        if (in_array($ak, ['0', 'false', 'nonaktif', 'tidak', 'inactive', 'mati'], true)) {
                            continue;
                        }
                    }
                    if ($vcS['mulai'] !== null && !empty($vc[$vcS['mulai']]) && $hariIni < substr((string) $vc[$vcS['mulai']], 0, 10)) {
                        continue;
                    }
                    if ($vcS['sampai'] !== null && !empty($vc[$vcS['sampai']]) && $hariIni > substr((string) $vc[$vcS['sampai']], 0, 10)) {
                        continue;
                    }
                    $kuota    = $vcS['kuota'] !== null ? (int) ($vc[$vcS['kuota']] ?? 0) : 0;
                    $terpakai = $vcS['terpakai'] !== null ? (int) ($vc[$vcS['terpakai']] ?? 0) : 0;
                    if ($kuota > 0 && $terpakai >= $kuota) {
                        continue;
                    }
                    $tipeRaw  = $vcS['tipe'] !== null ? strtolower(trim((string) ($vc[$vcS['tipe']] ?? 'nominal'))) : 'nominal';
                    $isPersen = str_contains($tipeRaw, 'persen') || str_contains($tipeRaw, 'percent') || $tipeRaw === '%';
                    $nilai    = (float) ($vc[$vcS['nilai']] ?? 0);
                    if ($nilai <= 0) {
                        continue;
                    }
                    $daftarVoucher[] = [
                        'kode'      => strtoupper((string) $vc[$vcS['kode']]),
                        'nama'      => $vcS['nama'] !== null ? (string) ($vc[$vcS['nama']] ?? '') : '',
                        'is_persen' => $isPersen,
                        'nilai'     => $nilai,
                        'min'       => $vcS['min'] !== null ? (int) ($vc[$vcS['min']] ?? 0) : 0,
                        'maks'      => $vcS['maks'] !== null ? (int) ($vc[$vcS['maks']] ?? 0) : 0,
                        'label_pot' => $isPersen ? (rtrim(rtrim(number_format($nilai, 1, '.', ''), '0'), '.') . '%') : ks_rupiah((int) round($nilai)),
                    ];
                }
            }

            if ($reqModeBaru && $uNamaCol !== null) {
                $selU = "id, `$uNamaCol` AS nama" . ($uWaCol !== null ? ", `$uWaCol` AS wa" : ", '' AS wa");
                $daftarPelanggan = $pdo->query("SELECT $selU FROM users ORDER BY `$uNamaCol` ASC LIMIT 300")->fetchAll(PDO::FETCH_ASSOC);
            }
        } else {
            if ($tabAktif === 'siap_bayar' || $tabAktif === 'servis_aktif') {
                $selBk = ['b.*'];
                $jnBk  = [];
                if ($uNamaCol !== null) {
                    $selBk[] = "u.`$uNamaCol` AS _u_nama";
                    if ($uWaCol !== null) $selBk[] = "u.`$uWaCol` AS _u_wa";
                    $jnBk[] = 'LEFT JOIN users u ON b.user_id = u.id';
                }
                if ($mCols) {
                    if ($mMerkCol !== null) $selBk[] = "m.`$mMerkCol` AS _m_merk";
                    if ($mTipeCol !== null) $selBk[] = "m.`$mTipeCol` AS _m_tipe";
                    if ($mPlatCol !== null) $selBk[] = "m.`$mPlatCol` AS _m_plat";
                    $jnBk[] = 'LEFT JOIN motors m ON b.motor_id = m.id';
                }

                $where = [$tabAktif === 'siap_bayar'
                    ? "b.status = 'Selesai' $notInClause"
                    : "b.status IN ('Dikerjakan', 'Menunggu Sparepart') $notInClause",
                ];
                $params = [];

                if ($tglFilter !== '') {
                    $where[]  = 'b.tanggal = ?';
                    $params[] = $tglFilter;
                }
                if ($kataCari !== '') {
                    $lk = '%' . $kataCari . '%';
                    $lp = ['b.kode_booking LIKE ?', 'b.layanan LIKE ?'];
                    array_push($params, $lk, $lk);
                    if (in_array('nama_mekanik', $bkCols, true)) {
                        $lp[] = 'b.nama_mekanik LIKE ?';
                        $params[] = $lk;
                    }
                    if ($uNamaCol !== null) {
                        $lp[] = "u.`$uNamaCol` LIKE ?";
                        $params[] = $lk;
                    }
                    if ($mPlatCol !== null) {
                        $lp[] = "m.`$mPlatCol` LIKE ?";
                        $params[] = $lk;
                    }
                    $where[] = '(' . implode(' OR ', $lp) . ')';
                }

                $fromSql  = 'FROM bookings b ' . implode(' ', $jnBk);
                $whereSql = 'WHERE ' . implode(' AND ', $where);

                $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
                $stmtCnt->execute($params);
                $totalCocok   = (int) $stmtCnt->fetchColumn();
                $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
                if ($halaman > $totalHalaman) $halaman = $totalHalaman;
                $offset = ($halaman - 1) * $perHalaman;

                $orderBk = in_array('updated_at', $bkCols, true) ? 'b.updated_at DESC, b.id DESC' : 'b.id DESC';
                $stmtD = $pdo->prepare('SELECT ' . implode(', ', $selBk) . " $fromSql $whereSql ORDER BY $orderBk LIMIT $perHalaman OFFSET $offset");
                $stmtD->execute($params);
                foreach ($stmtD->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $est = (int) ($r['estimasi_harga'] ?? 0);
                    $tam = (int) ($r['biaya_tambahan'] ?? 0);
                    $daftarBooking[] = [
                        'id'           => (int) $r['id'],
                        'kode'         => (string) ($r['kode_booking'] ?? ('BK-' . $r['id'])),
                        'nama'         => trim((string) ($r['_u_nama'] ?? ('User #' . ($r['user_id'] ?? 0)))),
                        'wa'           => trim((string) ($r['_u_wa'] ?? '')),
                        'motor'        => trim(((string) ($r['_m_merk'] ?? '')) . ' ' . ((string) ($r['_m_tipe'] ?? ''))) ?: ('Motor #' . ($r['motor_id'] ?? 0)),
                        'plat'         => strtoupper(trim((string) ($r['_m_plat'] ?? ''))),
                        'layanan'      => trim((string) ($r['layanan'] ?? 'Servis')),
                        'mekanik'      => trim((string) ($r['nama_mekanik'] ?? '')),
                        'tanggal_teks' => ks_tgl((string) ($r['tanggal'] ?? '')),
                        'jam'          => substr((string) ($r['jam'] ?? '00:00'), 0, 5),
                        'estimasi'     => $est,
                        'tambahan'     => $tam,
                        'total_est'    => $est + $tam,
                        'status'       => (string) ($r['status'] ?? 'Menunggu'),
                    ];
                }
            } else {
                $selInv = ['i.*'];
                $jnInv  = [];
                if ($uNamaCol !== null && $invS['user_id'] !== null) {
                    $selInv[] = "u.`$uNamaCol` AS _u_nama";
                    if ($uWaCol !== null) $selInv[] = "u.`$uWaCol` AS _u_wa";
                    $jnInv[] = "LEFT JOIN users u ON i.`{$invS['user_id']}` = u.id";
                }
                if ($invS['booking_id'] !== null) {
                    $selInv[] = 'b.kode_booking AS _b_kode';
                    $jnInv[]  = "LEFT JOIN bookings b ON i.`{$invS['booking_id']}` = b.id";
                }

                $where  = [];
                $params = [];

                if ($tabAktif === 'belum_lunas' && $invS['status'] !== null) {
                    $stList = array_filter($opsiStatusInv, static fn($s) => !ks_is_status($s, 'lunas') && !ks_is_status($s, 'batal'));
                    if ($stList) {
                        $ph = implode(',', array_fill(0, count($stList), '?'));
                        $where[] = "i.`{$invS['status']}` IN ($ph)";
                        array_push($params, ...array_values($stList));
                    } else {
                        $where[] = "LOWER(i.`{$invS['status']}`) NOT IN ('lunas', 'paid', 'dibatalkan', 'batal', 'void')";
                    }
                } elseif ($tabAktif === 'lunas_hari_ini') {
                    if ($invS['status'] !== null) {
                        $stLunasList = array_filter($opsiStatusInv, static fn($s) => ks_is_status($s, 'lunas'));
                        if ($stLunasList) {
                            $ph = implode(',', array_fill(0, count($stLunasList), '?'));
                            $where[] = "i.`{$invS['status']}` IN ($ph)";
                            array_push($params, ...array_values($stLunasList));
                        }
                    }
                    if ($invDateCol !== null) {
                        $where[]  = "DATE(i.`$invDateCol`) = ?";
                        $params[] = $hariIni;
                    }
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
                    if ($lp) $where[] = '(' . implode(' OR ', $lp) . ')';
                }

                $fromSql  = 'FROM invoices i ' . implode(' ', $jnInv);
                $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';

                $stmtCnt = $pdo->prepare("SELECT COUNT(*) $fromSql $whereSql");
                $stmtCnt->execute($params);
                $totalCocok   = (int) $stmtCnt->fetchColumn();
                $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));
                if ($halaman > $totalHalaman) $halaman = $totalHalaman;
                $offset = ($halaman - 1) * $perHalaman;

                $stmtI = $pdo->prepare('SELECT ' . implode(', ', $selInv) . " $fromSql $whereSql ORDER BY i.id DESC LIMIT $perHalaman OFFSET $offset");
                $stmtI->execute($params);

                foreach ($stmtI->fetchAll(PDO::FETCH_ASSOC) as $r) {
                    $tot = $invS['total'] !== null ? (int) ($r[$invS['total']] ?? 0) : 0;
                    $byr = $invS['bayar'] !== null ? (int) ($r[$invS['bayar']] ?? 0) : 0;
                    $st  = $invS['status'] !== null ? (string) ($r[$invS['status']] ?? '') : 'Lunas';
                    $namaPel = trim((string) ($r['_u_nama'] ?? ''));
                    if ($namaPel === '' && $invS['nama_tamu'] !== null) $namaPel = trim((string) ($r[$invS['nama_tamu']] ?? ''));
                    if ($namaPel === '') $namaPel = 'Pelanggan Umum';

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
                        'is_lunas'     => ks_is_status($st, 'lunas'),
                        'is_batal'     => ks_is_status($st, 'batal'),
                        'tgl_teks'     => $invDateCol !== null ? ks_tgl_jam($r[$invDateCol] ?? null) : '-',
                    ];
                }
            }
        }
    } catch (PDOException $ex) {
        $errorDb = true;
        $errorDetail = $ex->getMessage();
    }
}

$adaFilter = ($kataCari !== '' || $tglFilter !== '' || $metodeFilter !== '');

$activeMenu   = 'kasir';
$pageTitle    = $isModeKasir ? ($bookingPos ? 'Proses Pembayaran' : 'Transaksi Langsung') : 'Kasir & Pembayaran';
$pageSubtitle = $isModeKasir
    ? ($bookingPos ? "Terbitkan nota untuk {$bookingPos['kode']} dan hitung pembayaran." : 'Buat transaksi penjualan sparepart atau servis walk-in.')
    : 'Selesaikan pembayaran servis selesai, pantau piutang, dan kelola riwayat nota.';

if ($isModeKasir) {
    $pageActions = '<a href="kasir.php" class="inline-flex items-center justify-center rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Kembali ke Kasir</a>';
} else {
    $pageActions = '<a href="servis.php" class="inline-flex items-center justify-center rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Antrean Servis</a>';
    if (!$errorDb && $bisaWalkIn) {
        $pageActions .= '<a href="kasir.php?mode=baru" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Transaksi Baru</a>';
    }
}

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
  dialog.ks-modal[open] { animation: ksModalIn 180ms var(--ease); }
  dialog.ks-modal::backdrop { background-color: rgba(24, 24, 27, 0.54); }
  body:has(dialog.ks-modal[open]) { overflow: hidden; }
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
    <p class="font-semibold">Data kasir belum dapat dimuat.</p>
    <p class="mt-1 text-[12.5px]">
      DB aktif: <code><?= ks_e($dbNameAktif ?: '-') ?></code> |
      <code>bookings</code>: <strong><?= $hasBookings ? 'ada' : 'tidak ada' ?></strong> |
      <code>invoices</code>: <strong><?= $hasInvoices ? 'ada' : 'tidak ada' ?></strong>.
    </p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= ks_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php elseif ($isModeKasir): ?>
  <?php if ($reqBookingId > 0 && !$bookingPos): ?>
    <div class="rounded-xl border border-line bg-surface px-6 py-12 text-center">
      <p class="font-display text-[17px] font-bold text-ink">Booking tidak ditemukan</p>
      <a href="kasir.php" class="mt-4 inline-flex rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white">Kembali ke Kasir</a>
    </div>
  <?php elseif ($reqBookingId > 0 && $invoiceSudahAda): ?>
    <div class="rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-5 py-6">
      <h2 class="font-display text-[17px] font-bold text-[var(--warn-text)]">Booking ini sudah memiliki nota</h2>
      <p class="mt-1 text-[13px] text-[var(--warn-text)]">Nota <strong><?= ks_e($invoiceSudahAda['kode']) ?></strong> (<?= ks_e($invoiceSudahAda['status']) ?>).</p>
      <div class="mt-4 flex gap-2">
        <a href="nota.php?id=<?= $invoiceSudahAda['id'] ?>" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white">Buka Nota</a>
        <a href="kasir.php?tab=belum_lunas" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink">Belum Lunas</a>
      </div>
    </div>
  <?php elseif ($reqModeBaru && !$bisaWalkIn): ?>
    <div class="rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-5 py-6 text-[13px] text-[var(--warn-text)]">
      Kolom <code>booking_id</code> pada <code>invoices</code> masih <code>NOT NULL</code>. Ubah ke <code>NULL</code> bila ingin transaksi langsung tanpa booking.
    </div>
  <?php else: ?>
    <!-- Gunakan form POS 2 kolom dari respons pertama (sudah kompatibel dengan kasir_admin.php) -->
    <?php
    // Untuk keringkasan, jika kamu memakai file kasir.php dari respons pertama, cukup salin blok <form id="form-kasir"> dan <script> POS-nya.
    ?>
    <form id="form-kasir" method="post" action="../../backend/config/kasir_admin.php" class="grid min-w-0 grid-cols-1 items-start gap-6 lg:grid-cols-12">
      <input type="hidden" name="csrf" value="<?= ks_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" value="simpan_invoice">
      <input type="hidden" name="booking_id" value="<?= $bookingPos ? $bookingPos['id'] : 0 ?>">
      <input type="hidden" name="return_form" value="<?= $bookingPos ? ('booking_id=' . $bookingPos['id']) : 'mode=baru' ?>">
      <input type="hidden" name="items_json" id="ks-items-json" value="[]">
      <input type="hidden" name="after_save" id="ks-after-save" value="nota">

      <div class="min-w-0 space-y-6 lg:col-span-7 xl:col-span-8">
        <?php if ($bookingPos): ?>
          <input type="hidden" name="user_id" value="<?= $bookingPos['user_id'] ?>">
          <section class="rounded-xl border border-line bg-surface p-5">
            <div class="flex items-start justify-between border-b border-line pb-3.5">
              <div>
                <h2 class="font-display text-[17px] font-bold text-ink"><?= ks_e($bookingPos['nama']) ?></h2>
                <p class="num text-[12.5px] text-muted"><?= ks_e($bookingPos['kode']) ?><?= $bookingPos['wa'] !== '' ? ', ' . ks_e($bookingPos['wa']) : '' ?></p>
              </div>
              <span class="rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= ks_e(ks_badge_booking($bookingPos['status'])) ?>"><?= ks_e($bookingPos['status']) ?></span>
            </div>
            <p class="mt-3 text-[13px] text-ink"><?= ks_e($bookingPos['motor']) ?> <?= $bookingPos['plat'] !== '' ? '(' . ks_e($bookingPos['plat']) . ')' : '' ?> — <?= ks_e($bookingPos['layanan']) ?></p>
          </section>
        <?php else: ?>
          <section class="rounded-xl border border-line bg-surface p-5">
            <h2 class="font-display text-[16px] font-bold text-ink">Data Pelanggan</h2>
            <div class="mt-3 grid grid-cols-1 gap-4 sm:grid-cols-2">
              <select name="user_id" <?= $userWajib ? 'required' : '' ?> class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px]">
                <option value="0">-- <?= $userWajib ? 'Pilih pelanggan' : 'Umum' ?> --</option>
                <?php foreach ($daftarPelanggan as $pl): ?>
                  <option value="<?= (int) $pl['id'] ?>"><?= ks_e($pl['nama']) ?></option>
                <?php endforeach; ?>
              </select>
              <?php if ($invS['nama_tamu'] !== null): ?>
                <input name="nama_pelanggan" placeholder="Nama pembeli (opsional)" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px]">
              <?php endif; ?>
            </div>
          </section>
        <?php endif; ?>

        <section class="overflow-hidden rounded-xl border border-line bg-surface">
          <div class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="font-display text-[16px] font-bold text-ink">Rincian Item Tagihan</h2>
            <button type="button" id="ks-btn-tambah-jasa" class="rounded-md border border-line px-3 py-1.5 text-[12.5px] font-semibold">Tambah Jasa / Item</button>
          </div>
          <div id="ks-wrap-items" class="divide-y divide-line px-5"></div>
          <div id="ks-items-kosong" hidden class="px-5 py-8 text-center text-[13px] text-muted">Belum ada item.</div>
        </section>
      </div>

      <aside class="lg:sticky lg:top-6 lg:col-span-5 xl:col-span-4">
        <section class="rounded-xl border border-line bg-surface p-5 space-y-4">
          <h2 class="font-display text-[16px] font-bold text-ink">Ringkasan Pembayaran</h2>
          <div class="flex justify-between text-[13px]"><span class="text-muted">Subtotal</span><span id="ks-subtotal-teks" class="num font-semibold">Rp0</span></div>
          <input id="ks-diskon-manual" name="diskon_manual" type="number" min="0" value="0" class="num w-full rounded-md border border-line px-3 py-2 text-[13px]" placeholder="Diskon manual">
          <div class="flex justify-between border-t border-line pt-3"><span class="font-semibold">Total</span><strong id="ks-total-teks" class="num text-[22px]">Rp0</strong></div>
          <div class="grid grid-cols-2 gap-2">
            <select id="ks-status" name="status_bayar" class="rounded-md border border-line px-2.5 py-2 text-[13px]">
              <?php foreach ($opsiStatusForm as $stO): ?><option value="<?= ks_e($stO) ?>"><?= ks_e($stO) ?></option><?php endforeach; ?>
            </select>
            <select id="ks-metode" name="metode_bayar" class="rounded-md border border-line px-2.5 py-2 text-[13px]">
              <?php foreach ($opsiMetode as $mtO): ?><option value="<?= ks_e($mtO) ?>"><?= ks_e($mtO) ?></option><?php endforeach; ?>
            </select>
          </div>
          <input id="ks-uang-bayar" name="uang_bayar" type="number" min="0" value="0" class="num w-full rounded-md border border-line px-3 py-2 text-[14px] font-semibold" placeholder="Uang diterima">
          <div class="flex justify-between rounded bg-canvas px-3 py-2 text-[13px]"><span>Kembalian</span><strong id="ks-nilai-kembali" class="num">Rp0</strong></div>
          <button type="submit" class="w-full rounded-md bg-[var(--accent)] px-4 py-2.5 text-[13.5px] font-semibold text-white">Simpan &amp; Buka Nota</button>
        </section>
      </aside>
    </form>
    <script>
      (() => {
        let items = <?= json_encode($itemAwalPos, JSON_UNESCAPED_UNICODE) ?>;
        const wrap = document.getElementById('ks-wrap-items');
        const kosong = document.getElementById('ks-items-kosong');
        const inputJson = document.getElementById('ks-items-json');
        const elSub = document.getElementById('ks-subtotal-teks');
        const elTot = document.getElementById('ks-total-teks');
        const elDisk = document.getElementById('ks-diskon-manual');
        const elBayar = document.getElementById('ks-uang-bayar');
        const elKmb = document.getElementById('ks-nilai-kembali');
        const fmt = n => 'Rp' + Math.max(0, Math.round(Number(n) || 0)).toLocaleString('id-ID');
        const esc = s => String(s ?? '').replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
        const recalc = () => {
          const sub = items.reduce((a, b) => a + (Number(b.qty) || 0) * (Number(b.harga_satuan) || 0), 0);
          const tot = Math.max(0, sub - Math.max(0, Number(elDisk.value) || 0));
          elSub.textContent = fmt(sub);
          elTot.textContent = fmt(tot);
          if (Number(elBayar.value) === 0 && tot > 0) elBayar.value = tot;
          elKmb.textContent = fmt(Math.max(0, (Number(elBayar.value) || 0) - tot));
          inputJson.value = JSON.stringify(items);
        };
        const render = () => {
          kosong.hidden = items.length > 0;
          wrap.innerHTML = items.map((it, i) => `
            <div class="grid grid-cols-12 gap-2 py-3 items-center" data-i="${i}">
              <input class="col-span-6 rounded border border-line px-2 py-1.5 text-[13px]" data-f="nama_item" value="${esc(it.nama_item)}" placeholder="Nama item">
              <input type="number" min="1" class="num col-span-2 rounded border border-line px-2 py-1.5 text-[13px]" data-f="qty" value="${it.qty}">
              <input type="number" min="0" step="500" class="num col-span-3 rounded border border-line px-2 py-1.5 text-[13px]" data-f="harga_satuan" value="${it.harga_satuan}">
              <button type="button" data-del="${i}" class="col-span-1 text-[12px] font-semibold text-red-700">×</button>
            </div>`).join('');
          recalc();
        };
        wrap.addEventListener('input', e => {
          const row = e.target.closest('[data-i]'); if (!row) return;
          const i = Number(row.dataset.i), f = e.target.dataset.f;
          items[i][f] = f === 'nama_item' ? e.target.value : Math.max(0, Number(e.target.value) || 0);
          recalc();
        });
        wrap.addEventListener('click', e => {
          const b = e.target.closest('[data-del]'); if (!b) return;
          items.splice(Number(b.dataset.del), 1); render();
        });
        document.getElementById('ks-btn-tambah-jasa')?.addEventListener('click', () => {
          items.push({ tipe: 'jasa', sparepart_id: 0, nama_item: '', qty: 1, harga_satuan: 0, max_stok: null });
          render();
        });
        elDisk?.addEventListener('input', recalc);
        elBayar?.addEventListener('input', recalc);
        render();
      })();
    </script>
  <?php endif; ?>
<?php else: ?>
  <section class="mb-6 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 lg:border-b-0"><p class="text-[12px] text-muted">Siap bayar</p><p class="num mt-1 text-[26px] font-bold text-accent"><?= $kpi['siap_bayar'] ?></p></div>
    <div class="border-b border-line p-4 lg:border-b-0 lg:border-r"><p class="text-[12px] text-muted">Belum lunas</p><p class="num mt-1 text-[26px] font-bold"><?= $kpi['belum_lunas_jml'] ?></p><p class="num text-[11.5px] text-muted">Sisa <?= ks_e(ks_rupiah($kpi['belum_lunas_rp'])) ?></p></div>
    <div class="border-r border-line p-4"><p class="text-[12px] text-muted">Omzet hari ini</p><p class="num mt-1 text-[22px] font-bold"><?= ks_e(ks_rupiah($kpi['omzet_hari_ini'])) ?></p></div>
    <div class="p-4"><p class="text-[12px] text-muted">Nota lunas hari ini</p><p class="num mt-1 text-[26px] font-bold"><?= $kpi['transaksi_hari'] ?></p></div>
  </section>

  <nav class="mb-4 overflow-x-auto border-b border-line">
    <ul class="flex min-w-max gap-5">
      <?php foreach ($tabOpsi as $k => $lbl): $aktif = ($tabAktif === $k); ?>
        <li><a href="<?= ks_e(ks_url(['tab' => $k])) ?>" class="inline-flex items-center gap-2 border-b-2 py-2.5 text-[13px] font-semibold <?= $aktif ? 'border-accent text-ink' : 'border-transparent text-muted hover:text-ink' ?>"><?= ks_e($lbl) ?> <span class="num rounded-full bg-subtle px-2 py-0.5 text-[11px]"><?= $tabCount[$k] ?? 0 ?></span></a></li>
      <?php endforeach; ?>
    </ul>
  </nav>

  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <?php if (in_array($tabAktif, ['siap_bayar', 'servis_aktif'], true)): ?>
      <?php if (!$daftarBooking): ?>
        <div class="px-5 py-12 text-center text-[13px] text-muted">Tidak ada data servis pada tab ini.</div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[720px] text-left text-[13px]">
            <thead class="border-b border-line bg-subtle text-[12px] text-muted">
              <tr><th class="px-4 py-3">Booking</th><th class="px-4 py-3">Pelanggan &amp; Motor</th><th class="px-4 py-3">Layanan</th><th class="px-4 py-3 text-right">Estimasi</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($daftarBooking as $b): ?>
                <tr>
                  <td class="px-4 py-3 num font-semibold"><?= ks_e($b['kode']) ?><span class="block text-[11.5px] font-normal text-muted"><?= ks_e($b['tanggal_teks']) ?></span></td>
                  <td class="px-4 py-3"><span class="block font-semibold"><?= ks_e($b['nama']) ?></span><span class="text-[12px] text-muted"><?= ks_e($b['motor']) ?></span></td>
                  <td class="px-4 py-3"><?= ks_e($b['layanan']) ?></td>
                  <td class="px-4 py-3 text-right num font-semibold"><?= ks_e(ks_rupiah($b['total_est'])) ?></td>
                  <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= ks_e(ks_badge_booking($b['status'])) ?>"><?= ks_e($b['status']) ?></span></td>
                  <td class="px-4 py-3 text-right"><a href="kasir.php?booking_id=<?= $b['id'] ?>" class="rounded-md bg-[var(--accent)] px-3 py-1.5 text-[12px] font-semibold text-white">Proses Bayar</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php else: ?>
      <?php if (!$daftarInvoice): ?>
        <div class="px-5 py-12 text-center text-[13px] text-muted">Belum ada nota pada tab ini.</div>
      <?php else: ?>
        <div class="overflow-x-auto">
          <table class="w-full min-w-[760px] text-left text-[13px]">
            <thead class="border-b border-line bg-subtle text-[12px] text-muted">
              <tr><th class="px-4 py-3">Nota</th><th class="px-4 py-3">Pelanggan</th><th class="px-4 py-3 text-right">Total</th><th class="px-4 py-3">Metode</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Aksi</th></tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($daftarInvoice as $inv): ?>
                <tr>
                  <td class="px-4 py-3 num font-semibold"><?= ks_e($inv['kode']) ?><span class="block text-[11.5px] font-normal text-muted"><?= ks_e($inv['tgl_teks']) ?></span></td>
                  <td class="px-4 py-3 font-semibold"><?= ks_e($inv['nama']) ?></td>
                  <td class="px-4 py-3 text-right num font-semibold"><?= ks_e(ks_rupiah($inv['total'])) ?></td>
                  <td class="px-4 py-3"><?= ks_e($inv['metode']) ?></td>
                  <td class="px-4 py-3"><span class="rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= ks_e(ks_badge_invoice($inv['status'])) ?>"><?= ks_e($inv['status']) ?></span></td>
                  <td class="px-4 py-3 text-right"><a href="nota.php?id=<?= $inv['id'] ?>" class="rounded-md border border-line px-2.5 py-1.5 text-[12px] font-semibold">Nota</a></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      <?php endif; ?>
    <?php endif; ?>
  </section>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>