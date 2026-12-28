<?php
// backend/config/kasir_admin.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

require_once __DIR__ . '/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/kasir.php';
$notaPage     = '../../frontend/admin/nota.php';

function ka_notif(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function ka_meta_tabel(PDO $pdo, string $tabel): array
{
    try {
        $stmt = $pdo->prepare(
            'SELECT 1 FROM INFORMATION_SCHEMA.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
        );
        $stmt->execute([$tabel]);
        if (!$stmt->fetchColumn()) {
            $dbAktif = (string) ($pdo->query('SELECT DATABASE()')->fetchColumn() ?: 'unknown');
            error_log("[Mekanika kasir_admin.php] Tabel `$tabel` tidak ditemukan pada DB aktif: $dbAktif");
            return [];
        }
        return $pdo->query("SHOW COLUMNS FROM `$tabel`")->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        error_log("[Mekanika kasir_admin.php] ka_meta_tabel($tabel): " . $ex->getMessage());
        return [];
    }
}

function ka_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function ka_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function ka_meta_kolom(array $metaRows, ?string $namaKolom): ?array
{
    if ($namaKolom === null) {
        return null;
    }
    foreach ($metaRows as $r) {
        if (($r['Field'] ?? '') === $namaKolom) {
            return $r;
        }
    }
    return null;
}

function ka_kolom_nullable(array $metaRows, ?string $namaKolom): bool
{
    $m = ka_meta_kolom($metaRows, $namaKolom);
    if (!$m) {
        return true;
    }
    return strtoupper((string) ($m['Null'] ?? 'YES')) === 'YES';
}

function ka_opsi_enum_kolom(array $metaRows, ?string $namaKolom): array
{
    $m = ka_meta_kolom($metaRows, $namaKolom);
    if (!$m) {
        return [];
    }
    return ka_parse_enum((string) ($m['Type'] ?? ''));
}

function ka_cocok_opsi(array $opsi, array $kandidat): ?string
{
    if (!$opsi) {
        return null;
    }
    foreach ($kandidat as $k) {
        foreach ($opsi as $o) {
            if (strcasecmp($o, $k) === 0) {
                return $o;
            }
        }
    }
    foreach ($kandidat as $k) {
        $kl = strtolower($k);
        foreach ($opsi as $o) {
            if (str_contains(strtolower($o), $kl)) {
                return $o;
            }
        }
    }
    return null;
}

function ka_status_masuk_kategori(string $status, string $kategori): bool
{
    $s = strtolower(trim($status));
    return match ($kategori) {
        'batal' => str_contains($s, 'batal') || str_contains($s, 'void') || str_contains($s, 'cancel'),
        'lunas' => ($s === 'lunas' || $s === 'paid' || str_contains($s, 'sudah bayar')) && !str_contains($s, 'belum'),
        'dp'    => $s === 'dp' || str_contains($s, 'sebagian') || str_contains($s, 'partial'),
        default => false,
    };
}

function ka_validasi_int(mixed $raw, string $label, int $min = 0, int $max = 999999999): array
{
    $str = trim((string) $raw);
    if ($str === '') {
        return ['ok' => true, 'nilai' => 0, 'error' => ''];
    }
    if (preg_match('/^\d{1,3}(\.\d{3})+$/', $str)) {
        $str = str_replace('.', '', $str);
    }
    if (!ctype_digit($str)) {
        return ['ok' => false, 'nilai' => 0, 'error' => "$label harus berupa angka bulat non-negatif."];
    }
    $val = (int) $str;
    if ($val < $min || $val > $max) {
        return ['ok' => false, 'nilai' => 0, 'error' => "$label di luar rentang yang diizinkan."];
    }
    return ['ok' => true, 'nilai' => $val, 'error' => ''];
}

function ka_schema(PDO $pdo): array
{
    $invMeta = ka_meta_tabel($pdo, 'invoices');
    $invCols = array_column($invMeta, 'Field');

    $itmMeta = ka_meta_tabel($pdo, 'invoice_items');
    $itmCols = array_column($itmMeta, 'Field');

    $spMeta = ka_meta_tabel($pdo, 'spareparts');
    $spCols = array_column($spMeta, 'Field');

    $lgMeta = ka_meta_tabel($pdo, 'sparepart_logs');
    $lgCols = array_column($lgMeta, 'Field');

    $vcMeta = ka_meta_tabel($pdo, 'vouchers');
    $vcCols = array_column($vcMeta, 'Field');

    $bkMeta = ka_meta_tabel($pdo, 'bookings');

    return [
        'inv' => [
            'meta'       => $invMeta,
            'cols'       => $invCols,
            'kode'       => ka_pilih_kolom($invCols, ['kode_nota', 'kode_invoice', 'nomor_invoice', 'no_invoice', 'no_nota', 'nomor_nota', 'invoice_number']),
            'booking_id' => ka_pilih_kolom($invCols, ['booking_id', 'id_booking']),
            'user_id'    => ka_pilih_kolom($invCols, ['user_id', 'pelanggan_id', 'id_user']),
            'motor_id'   => ka_pilih_kolom($invCols, ['motor_id', 'id_motor']),
            'nama_tamu'  => ka_pilih_kolom($invCols, ['nama_pelanggan', 'nama_customer', 'customer_name', 'nama_pembeli']),
            'voucher_id' => ka_pilih_kolom($invCols, ['voucher_id', 'id_voucher']),
            'voucher_kd' => ka_pilih_kolom($invCols, ['kode_voucher', 'voucher_code']),
            'subtotal'   => ka_pilih_kolom($invCols, ['subtotal', 'total_kotor', 'sub_total']),
            'diskon'     => ka_pilih_kolom($invCols, ['diskon_nominal', 'diskon', 'potongan', 'nominal_diskon', 'discount']),
            'total'      => ka_pilih_kolom($invCols, ['total_biaya', 'total', 'grand_total', 'total_bayar', 'total_akhir', 'jumlah_total']),
            'bayar'      => ka_pilih_kolom($invCols, ['uang_bayar', 'dibayar', 'jumlah_bayar', 'nominal_bayar', 'bayar', 'paid_amount']),
            'kembalian'  => ka_pilih_kolom($invCols, ['kembalian', 'uang_kembali', 'change_amount']),
            'metode'     => ka_pilih_kolom($invCols, ['metode_bayar', 'metode_pembayaran', 'payment_method', 'metode']),
            'metode_alt' => ka_pilih_kolom($invCols, ['metode_pembayaran']),
            'status'     => ka_pilih_kolom($invCols, ['status_bayar', 'status_pembayaran', 'payment_status', 'status']),
            'status_alt' => ka_pilih_kolom($invCols, ['status_pembayaran']),
            'ringkas'    => ka_pilih_kolom($invCols, ['ringkasan_layanan']),
            'catatan'    => ka_pilih_kolom($invCols, ['catatan', 'keterangan', 'notes']),
            'admin_id'   => ka_pilih_kolom($invCols, ['kasir_id', 'admin_id', 'dibuat_oleh', 'created_by']),
            'nama_kasir' => ka_pilih_kolom($invCols, ['nama_kasir', 'kasir']),
            'tgl_bayar'  => ka_pilih_kolom($invCols, ['tanggal_bayar', 'tgl_bayar', 'paid_at']),
            'tanggal'    => ka_pilih_kolom($invCols, ['tanggal', 'tgl_transaksi', 'tgl_invoice']),
        ],
        'itm' => [
            'meta'         => $itmMeta,
            'cols'         => $itmCols,
            'invoice_id'   => ka_pilih_kolom($itmCols, ['invoice_id', 'id_invoice', 'nota_id']),
            'tipe'         => ka_pilih_kolom($itmCols, ['tipe', 'jenis', 'item_type', 'kategori']),
            'sparepart_id' => ka_pilih_kolom($itmCols, ['sparepart_id', 'part_id', 'id_sparepart']),
            'nama'         => ka_pilih_kolom($itmCols, ['nama_item', 'nama', 'deskripsi', 'description', 'item_name']),
            'qty'          => ka_pilih_kolom($itmCols, ['qty', 'jumlah', 'quantity', 'kuantitas']),
            'harga'        => ka_pilih_kolom($itmCols, ['harga', 'harga_satuan', 'price', 'unit_price']),
            'subtotal'     => ka_pilih_kolom($itmCols, ['subtotal', 'total', 'line_total']),
        ],
        'sp' => [
            'meta'  => $spMeta,
            'cols'  => $spCols,
            'nama'  => ka_pilih_kolom($spCols, ['nama', 'nama_part', 'nama_sparepart', 'name']),
            'harga' => ka_pilih_kolom($spCols, ['harga_jual', 'harga', 'price']),
            'stok'  => ka_pilih_kolom($spCols, ['stok', 'stock', 'qty']),
        ],
        'lg' => [
            'meta'         => $lgMeta,
            'cols'         => $lgCols,
            'sparepart_id' => ka_pilih_kolom($lgCols, ['sparepart_id', 'part_id', 'id_sparepart']),
            'tipe'         => ka_pilih_kolom($lgCols, ['tipe', 'jenis', 'aksi', 'type']),
            'qty'          => ka_pilih_kolom($lgCols, ['qty', 'jumlah', 'perubahan', 'change_qty']),
            'sebelum'      => ka_pilih_kolom($lgCols, ['stok_sebelum', 'stock_before']),
            'sesudah'      => ka_pilih_kolom($lgCols, ['stok_sesudah', 'stock_after']),
            'ket'          => ka_pilih_kolom($lgCols, ['keterangan', 'catatan', 'note', 'alasan', 'referensi']),
            'admin_id'     => ka_pilih_kolom($lgCols, ['admin_id', 'user_id', 'created_by', 'dibuat_oleh']),
        ],
        'vc' => [
            'meta'     => $vcMeta,
            'cols'     => $vcCols,
            'kode'     => ka_pilih_kolom($vcCols, ['kode', 'kode_voucher', 'code']),
            'nama'     => ka_pilih_kolom($vcCols, ['nama', 'judul', 'nama_voucher', 'deskripsi']),
            'tipe'     => ka_pilih_kolom($vcCols, ['tipe', 'jenis', 'tipe_diskon', 'jenis_diskon', 'discount_type']),
            'nilai'    => ka_pilih_kolom($vcCols, ['nilai', 'nilai_diskon', 'diskon', 'besar_diskon', 'discount_value', 'value']),
            'min'      => ka_pilih_kolom($vcCols, ['min_transaksi', 'min_belanja', 'minimal_belanja', 'min_order']),
            'maks'     => ka_pilih_kolom($vcCols, ['maks_diskon', 'max_diskon', 'maksimal_diskon', 'max_discount']),
            'kuota'    => ka_pilih_kolom($vcCols, ['kuota', 'quota', 'stok', 'limit_pakai']),
            'terpakai' => ka_pilih_kolom($vcCols, ['terpakai', 'used', 'jumlah_pakai', 'used_count']),
            'mulai'    => ka_pilih_kolom($vcCols, ['berlaku_mulai', 'tgl_mulai', 'mulai', 'start_date', 'valid_from']),
            'sampai'   => ka_pilih_kolom($vcCols, ['berlaku_sampai', 'tgl_selesai', 'tgl_berakhir', 'expired_at', 'berakhir', 'end_date', 'valid_until']),
            'aktif'    => ka_pilih_kolom($vcCols, ['aktif', 'is_active', 'status']),
        ],
        'bk_status_opsi' => ka_opsi_enum_kolom($bkMeta, 'status'),
    ];
}

function ka_generate_kode(PDO $pdo, ?string $kolomKode): string
{
    $prefix = 'INV-' . date('ymd') . '-';
    if ($kolomKode === null) {
        return $prefix . strtoupper(bin2hex(random_bytes(2)));
    }
    $stmt = $pdo->prepare("SELECT id FROM invoices WHERE `$kolomKode` = ? LIMIT 1");
    for ($i = 0; $i < 6; $i++) {
        $kode = $prefix . strtoupper(bin2hex(random_bytes(2)));
        $stmt->execute([$kode]);
        if (!$stmt->fetchColumn()) {
            return $kode;
        }
    }
    return 'INV-' . substr((string) time(), -6) . '-' . strtoupper(bin2hex(random_bytes(2)));
}

function ka_map_tipe_item(array $itmSchema, string $rawTipe): string
{
    $raw  = strtolower(trim($rawTipe));
    $opsi = ka_opsi_enum_kolom($itmSchema['meta'], $itmSchema['tipe']);
    if (!$opsi) {
        return match ($raw) {
            'sparepart', 'part' => 'sparepart',
            'tambahan', 'biaya_tambahan', 'lainnya' => 'tambahan',
            default => 'jasa',
        };
    }
    $kandidat = match ($raw) {
        'sparepart', 'part' => ['sparepart', 'part', 'suku cadang', 'barang', 'produk'],
        'tambahan', 'biaya_tambahan', 'lainnya' => ['tambahan', 'lainnya', 'other', 'jasa', 'layanan'],
        default => ['jasa', 'layanan', 'service', 'servis'],
    };
    return ka_cocok_opsi($opsi, $kandidat) ?? $opsi[0];
}

function ka_insert_log_stok(PDO $pdo, array $lgSchema, int $sparepartId, string $arah, int $qty, int $sebelum, int $sesudah, string $ket, int $adminId): void
{
    if (!$lgSchema['cols'] || $lgSchema['sparepart_id'] === null || $lgSchema['qty'] === null) {
        return;
    }
    try {
        $data = [$lgSchema['sparepart_id'] => $sparepartId];
        $opsiTipe = ka_opsi_enum_kolom($lgSchema['meta'], $lgSchema['tipe']);
        if ($lgSchema['tipe'] !== null) {
            $kand = $arah === 'keluar'
                ? ['keluar', 'penjualan', 'out', 'kurang', 'pakai', 'servis']
                : ['masuk', 'retur', 'batal', 'in', 'tambah', 'penyesuaian'];
            $data[$lgSchema['tipe']] = $opsiTipe
                ? (ka_cocok_opsi($opsiTipe, $kand) ?? $opsiTipe[0])
                : $arah;
            $data[$lgSchema['qty']] = abs($qty);
        } else {
            $data[$lgSchema['qty']] = $arah === 'keluar' ? -abs($qty) : abs($qty);
        }
        if ($lgSchema['sebelum'] !== null) {
            $data[$lgSchema['sebelum']] = $sebelum;
        }
        if ($lgSchema['sesudah'] !== null) {
            $data[$lgSchema['sesudah']] = $sesudah;
        }
        if ($lgSchema['ket'] !== null) {
            $data[$lgSchema['ket']] = mb_substr($ket, 0, 250);
        }
        if ($lgSchema['admin_id'] !== null && $adminId > 0) {
            $data[$lgSchema['admin_id']] = $adminId;
        }

        $kolomSql = implode(', ', array_map(static fn($k) => "`$k`", array_keys($data)));
        $phSql    = implode(', ', array_fill(0, count($data), '?'));
        $pdo->prepare("INSERT INTO sparepart_logs ($kolomSql) VALUES ($phSql)")->execute(array_values($data));
    } catch (PDOException) {
        // Log mutasi stok tidak membatalkan transaksi kasir jika ada batasan kolom opsional
    }
}

function ka_kirim_notif(PDO $pdo, int $userId, int $bookingId, string $judul, string $pesan): void
{
    if ($userId <= 0) {
        return;
    }
    try {
        $cols = array_column(ka_meta_tabel($pdo, 'notifications'), 'Field');
        if (!$cols || !in_array('user_id', $cols, true)) {
            return;
        }
        $data = ['user_id' => $userId];
        if (($cJ = ka_pilih_kolom($cols, ['judul', 'title'])) !== null) {
            $data[$cJ] = $judul;
        }
        if (($cP = ka_pilih_kolom($cols, ['pesan', 'message', 'isi'])) !== null) {
            $data[$cP] = $pesan;
        }
        if (($cT = ka_pilih_kolom($cols, ['tipe', 'type'])) !== null) {
            $data[$cT] = 'invoice';
        }
        if ($bookingId > 0 && in_array('booking_id', $cols, true)) {
            $data['booking_id'] = $bookingId;
        }
        if (($cB = ka_pilih_kolom($cols, ['dibaca', 'is_read'])) !== null) {
            $data[$cB] = 0;
        }
        if (count($data) < 2) {
            return;
        }
        $kolomSql = implode(', ', array_map(static fn($k) => "`$k`", array_keys($data)));
        $phSql    = implode(', ', array_fill(0, count($data), '?'));
        $pdo->prepare("INSERT INTO notifications ($kolomSql) VALUES ($phSql)")->execute(array_values($data));
    } catch (PDOException) {
        // Kegagalan notifikasi tidak membatalkan transaksi kasir
    }
}

function ka_validasi_voucher(PDO $pdo, array $vcSchema, string $kodeRaw, int $subtotal): array
{
    $kode = strtoupper(trim($kodeRaw));
    if ($kode === '' || !$vcSchema['cols'] || $vcSchema['kode'] === null || $vcSchema['nilai'] === null) {
        return ['ok' => false, 'error' => 'Kode voucher tidak tersedia.'];
    }

    $stmt = $pdo->prepare("SELECT * FROM vouchers WHERE UPPER(`{$vcSchema['kode']}`) = ? LIMIT 1 FOR UPDATE");
    $stmt->execute([$kode]);
    $v = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$v) {
        return ['ok' => false, 'error' => "Voucher \"$kode\" tidak ditemukan."];
    }

    if ($vcSchema['aktif'] !== null) {
        $rawAktif = strtolower(trim((string) ($v[$vcSchema['aktif']] ?? '1')));
        if (in_array($rawAktif, ['0', 'false', 'nonaktif', 'tidak', 'inactive', 'mati'], true)) {
            return ['ok' => false, 'error' => "Voucher \"$kode\" sedang nonaktif."];
        }
    }

    $hariIni = date('Y-m-d');
    if ($vcSchema['mulai'] !== null && !empty($v[$vcSchema['mulai']])) {
        $tglMulai = substr((string) $v[$vcSchema['mulai']], 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglMulai) && $hariIni < $tglMulai) {
            return ['ok' => false, 'error' => "Voucher \"$kode\" baru berlaku mulai $tglMulai."];
        }
    }
    if ($vcSchema['sampai'] !== null && !empty($v[$vcSchema['sampai']])) {
        $tglSampai = substr((string) $v[$vcSchema['sampai']], 0, 10);
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tglSampai) && $hariIni > $tglSampai) {
            return ['ok' => false, 'error' => "Voucher \"$kode\" sudah kedaluwarsa ($tglSampai)."];
        }
    }

    if ($vcSchema['kuota'] !== null && $vcSchema['terpakai'] !== null && $v[$vcSchema['kuota']] !== null && (int) $v[$vcSchema['kuota']] > 0) {
        if ((int) ($v[$vcSchema['terpakai']] ?? 0) >= (int) $v[$vcSchema['kuota']]) {
            return ['ok' => false, 'error' => "Kuota voucher \"$kode\" sudah habis."];
        }
    }

    $minTrans = $vcSchema['min'] !== null ? (int) ($v[$vcSchema['min']] ?? 0) : 0;
    if ($minTrans > 0 && $subtotal < $minTrans) {
        return ['ok' => false, 'error' => "Minimal transaksi untuk voucher \"$kode\" adalah Rp" . number_format($minTrans, 0, ',', '.') . '.'];
    }

    $tipeRaw = $vcSchema['tipe'] !== null ? strtolower(trim((string) ($v[$vcSchema['tipe']] ?? 'nominal'))) : 'nominal';
    $nilai   = (float) ($v[$vcSchema['nilai']] ?? 0);
    if ($nilai <= 0) {
        return ['ok' => false, 'error' => "Nilai potongan voucher \"$kode\" tidak valid."];
    }

    $isPersen = str_contains($tipeRaw, 'persen') || str_contains($tipeRaw, 'percent') || $tipeRaw === '%';
    if ($isPersen) {
        $diskon = (int) round($subtotal * min(100.0, $nilai) / 100);
        $maks   = $vcSchema['maks'] !== null ? (int) ($v[$vcSchema['maks']] ?? 0) : 0;
        if ($maks > 0 && $diskon > $maks) {
            $diskon = $maks;
        }
    } else {
        $diskon = (int) round($nilai);
    }

    $diskon = max(0, min($subtotal, $diskon));

    return [
        'ok'     => true,
        'id'     => (int) $v['id'],
        'kode'   => (string) $v[$vcSchema['kode']],
        'diskon' => $diskon,
    ];
}

function ka_redirect_daftar(string $baseUrl, array $input): string
{
    $params = [];
    $tabAllowed = ['siap_bayar', 'belum_lunas', 'servis_aktif', 'lunas_hari_ini', 'riwayat'];
    $tab = trim((string) ($input['return_tab'] ?? 'siap_bayar'));
    if ($tab !== '' && $tab !== 'siap_bayar' && in_array($tab, $tabAllowed, true)) {
        $params['tab'] = $tab;
    }
    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }
    $tgl = trim((string) ($input['return_tanggal'] ?? ''));
    if ($tgl !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $tgl)) {
        $params['tanggal'] = $tgl;
    }
    $metode = trim((string) ($input['return_metode'] ?? ''));
    if ($metode !== '') {
        $params['metode'] = $metode;
    }
    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }
    return $baseUrl . ($params ? '?' . http_build_query($params) : '');
}

// ===== PROTEKSI AKSES =====
if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

$adminId   = (int) $_SESSION['admin_id'];
$adminRole = strtolower((string) ($_SESSION['admin_role'] ?? 'admin'));
$adminNama = trim((string) ($_SESSION['admin_nama'] ?? 'Admin'));

if (!in_array($adminRole, ['superadmin', 'admin', 'kasir'], true)) {
    ka_notif('error', 'Halaman Kasir hanya dapat diakses oleh Admin, Kasir, dan Super Admin.');
    header('Location: ../../frontend/admin/dashboard.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirectBack = ka_redirect_daftar($baseRedirect, $_POST);
$returnForm   = trim((string) ($_POST['return_form'] ?? ''));
if ($returnForm !== '' && preg_match('/^(booking_id=\d+|mode=baru)$/', $returnForm)) {
    $redirectForm = "$baseRedirect?$returnForm";
} else {
    $redirectForm = $redirectBack;
}

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    ka_notif('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirectForm");
    exit;
}

$schema = ka_schema($pdo);
$invS   = $schema['inv'];
$itmS   = $schema['itm'];
$spS    = $schema['sp'];
$lgS    = $schema['lg'];
$vcS    = $schema['vc'];

if (!$invS['cols']) {
    ka_notif('error', 'Tabel invoices belum ditemukan di mekanika_db.');
    header("Location: $redirectBack");
    exit;
}

$aksi = trim((string) ($_POST['aksi'] ?? ''));

try {
    switch ($aksi) {
        case 'simpan_invoice':
            $bookingId    = (int) ($_POST['booking_id'] ?? 0);
            $userId       = (int) ($_POST['user_id'] ?? 0);
            $motorId      = (int) ($_POST['motor_id'] ?? 0);
            $namaTamu     = trim((string) ($_POST['nama_pelanggan'] ?? ''));
            $kodeVoucher  = trim((string) ($_POST['kode_voucher'] ?? ''));
            $catatan      = trim((string) ($_POST['catatan'] ?? ''));
            $metodeInput  = trim((string) ($_POST['metode_bayar'] ?? 'Tunai'));
            $statusInput  = trim((string) ($_POST['status_bayar'] ?? 'Lunas'));
            $afterSave    = trim((string) ($_POST['after_save'] ?? 'nota'));
            $tandaiSls    = isset($_POST['tandai_selesai']) && (string) $_POST['tandai_selesai'] === '1';

            $cekDiskonMan = ka_validasi_int($_POST['diskon_manual'] ?? '0', 'Diskon manual');
            if (!$cekDiskonMan['ok']) {
                ka_notif('error', $cekDiskonMan['error']);
                header("Location: $redirectForm");
                exit;
            }
            $diskonManual = $cekDiskonMan['nilai'];

            $cekBayar = ka_validasi_int($_POST['uang_bayar'] ?? '0', 'Uang diterima');
            if (!$cekBayar['ok']) {
                ka_notif('error', $cekBayar['error']);
                header("Location: $redirectForm");
                exit;
            }
            $uangBayarInput = $cekBayar['nilai'];

            $itemsRaw = json_decode((string) ($_POST['items_json'] ?? '[]'), true);
            if (!is_array($itemsRaw) || count($itemsRaw) === 0) {
                ka_notif('error', 'Minimal harus ada 1 item jasa atau sparepart sebelum menyimpan transaksi.');
                header("Location: $redirectForm");
                exit;
            }

            if (mb_strlen($catatan) > 1000) {
                ka_notif('error', 'Catatan transaksi maksimal 1.000 karakter.');
                header("Location: $redirectForm");
                exit;
            }

            $itemsBersih = [];
            foreach ($itemsRaw as $idx => $it) {
                $no = $idx + 1;
                $namaItem = trim((string) ($it['nama_item'] ?? ''));
                if ($namaItem === '') {
                    ka_notif('error', "Nama item pada baris #$no tidak boleh kosong.");
                    header("Location: $redirectForm");
                    exit;
                }
                if (mb_strlen($namaItem) > 150) {
                    ka_notif('error', "Nama item pada baris #$no maksimal 150 karakter.");
                    header("Location: $redirectForm");
                    exit;
                }

                $qty = (int) ($it['qty'] ?? 0);
                if ($qty < 1 || $qty > 999) {
                    ka_notif('error', "Jumlah (qty) pada \"$namaItem\" harus di antara 1 sampai 999.");
                    header("Location: $redirectForm");
                    exit;
                }

                $cekHarga = ka_validasi_int($it['harga_satuan'] ?? '0', "Harga \"$namaItem\"");
                if (!$cekHarga['ok']) {
                    ka_notif('error', $cekHarga['error']);
                    header("Location: $redirectForm");
                    exit;
                }

                $spId = (int) ($it['sparepart_id'] ?? 0);
                $tipe = strtolower(trim((string) ($it['tipe'] ?? ($spId > 0 ? 'sparepart' : 'jasa'))));
                if (!in_array($tipe, ['jasa', 'sparepart', 'tambahan'], true)) {
                    $tipe = $spId > 0 ? 'sparepart' : 'jasa';
                }

                $itemsBersih[] = [
                    'tipe'         => $tipe,
                    'sparepart_id' => $spId > 0 ? $spId : 0,
                    'nama_item'    => $namaItem,
                    'qty'          => $qty,
                    'harga_satuan' => $cekHarga['nilai'],
                    'subtotal'     => $qty * $cekHarga['nilai'],
                ];
            }

            $pdo->beginTransaction();

            $bookingRow = null;
            if ($bookingId > 0) {
                $stmtBk = $pdo->prepare('SELECT * FROM bookings WHERE id = ? LIMIT 1 FOR UPDATE');
                $stmtBk->execute([$bookingId]);
                $bookingRow = $stmtBk->fetch(PDO::FETCH_ASSOC);
                if (!$bookingRow) {
                    $pdo->rollBack();
                    ka_notif('error', 'Data booking tidak ditemukan.');
                    header("Location: $redirectBack");
                    exit;
                }

                if ($invS['booking_id'] !== null) {
                    $stmtDup = $pdo->prepare(
                        'SELECT id'
                        . ($invS['status'] !== null ? ", `{$invS['status']}` AS st" : ", '' AS st")
                        . ($invS['kode'] !== null ? ", `{$invS['kode']}` AS kd" : ", '' AS kd")
                        . " FROM invoices WHERE `{$invS['booking_id']}` = ? ORDER BY id DESC"
                    );
                    $stmtDup->execute([$bookingId]);
                    foreach ($stmtDup->fetchAll(PDO::FETCH_ASSOC) as $dup) {
                        if (!ka_status_masuk_kategori((string) ($dup['st'] ?? ''), 'batal')) {
                            $pdo->rollBack();
                            $kdLabel = $dup['kd'] ?: ('#' . $dup['id']);
                            ka_notif('error', "Booking ini sudah memiliki transaksi aktif ($kdLabel). Selesaikan atau batalkan nota tersebut terlebih dahulu.");
                            header("Location: $redirectBack");
                            exit;
                        }
                    }
                }

                if ($userId <= 0) {
                    $userId = (int) ($bookingRow['user_id'] ?? 0);
                }
                if ($motorId <= 0) {
                    $motorId = (int) ($bookingRow['motor_id'] ?? 0);
                }
            }

            if ($bookingId <= 0 && $invS['booking_id'] !== null && !ka_kolom_nullable($invS['meta'], $invS['booking_id'])) {
                $pdo->rollBack();
                ka_notif('error', 'Kolom booking_id pada tabel invoices bersifat wajib (NOT NULL). Pilih transaksi dari antrean booking.');
                header("Location: $redirectBack");
                exit;
            }
            if ($userId <= 0 && $invS['user_id'] !== null && !ka_kolom_nullable($invS['meta'], $invS['user_id'])) {
                $pdo->rollBack();
                ka_notif('error', 'Pelanggan wajib dipilih untuk membuat invoice karena kolom user_id bersifat wajib (NOT NULL).');
                header("Location: $redirectForm");
                exit;
            }
            if ($motorId <= 0 && $invS['motor_id'] !== null && !ka_kolom_nullable($invS['meta'], $invS['motor_id'])) {
                $pdo->rollBack();
                ka_notif('error', 'Motor pelanggan wajib dipilih untuk membuat invoice karena kolom motor_id bersifat wajib (NOT NULL).');
                header("Location: $redirectForm");
                exit;
            }

            $kebutuhanSp = [];
            foreach ($itemsBersih as $it) {
                if ($it['sparepart_id'] > 0) {
                    $kebutuhanSp[$it['sparepart_id']] = ($kebutuhanSp[$it['sparepart_id']] ?? 0) + $it['qty'];
                }
            }

            $spCache = [];
            if ($kebutuhanSp && $spS['cols'] && $spS['stok'] !== null) {
                $stmtSp = $pdo->prepare('SELECT * FROM spareparts WHERE id = ? LIMIT 1 FOR UPDATE');
                foreach ($kebutuhanSp as $spId => $qtyTotal) {
                    $stmtSp->execute([$spId]);
                    $spRow = $stmtSp->fetch(PDO::FETCH_ASSOC);
                    if (!$spRow) {
                        $pdo->rollBack();
                        ka_notif('error', "Sparepart dengan ID #$spId tidak ditemukan.");
                        header("Location: $redirectForm");
                        exit;
                    }
                    $stokSk  = (int) ($spRow[$spS['stok']] ?? 0);
                    $nmSp    = $spS['nama'] !== null ? (string) $spRow[$spS['nama']] : ("Sparepart #$spId");
                    $hargaDb = $spS['harga'] !== null ? max(0, (int) ($spRow[$spS['harga']] ?? 0)) : 0;
                    if ($qtyTotal > $stokSk) {
                        $pdo->rollBack();
                        ka_notif('error', "Stok \"$nmSp\" tidak mencukupi (tersedia: $stokSk, diminta: $qtyTotal).");
                        header("Location: $redirectForm");
                        exit;
                    }
                    $spCache[$spId] = [
                        'nama'       => $nmSp,
                        'stok'       => $stokSk,
                        'harga_jual' => $hargaDb,
                    ];
                }
            }

            if ($spCache) {
                foreach ($itemsBersih as &$it) {
                    $spId = $it['sparepart_id'];
                    if ($spId > 0 && !empty($spCache[$spId]['harga_jual'])) {
                        $it['harga_satuan'] = (int) $spCache[$spId]['harga_jual'];
                        $it['subtotal']     = $it['qty'] * $it['harga_satuan'];
                    }
                }
                unset($it);
            }

            $subtotal = 0;
            foreach ($itemsBersih as $it) {
                $subtotal += $it['subtotal'];
            }

            $voucherId   = null;
            $voucherKode = null;
            $diskon      = 0;

            if ($kodeVoucher !== '') {
                $cekVc = ka_validasi_voucher($pdo, $vcS, $kodeVoucher, $subtotal);
                if (!$cekVc['ok']) {
                    $pdo->rollBack();
                    ka_notif('error', $cekVc['error']);
                    header("Location: $redirectForm");
                    exit;
                }
                $voucherId   = $cekVc['id'];
                $voucherKode = $cekVc['kode'];
                $diskon      = $cekVc['diskon'];
            } else {
                $diskon = min($subtotal, max(0, $diskonManual));
            }

            $total = max(0, $subtotal - $diskon);

            $opsiMetode  = ka_opsi_enum_kolom($invS['meta'], $invS['metode']);
            $metodeFinal = $opsiMetode
                ? (ka_cocok_opsi($opsiMetode, [$metodeInput]) ?? $opsiMetode[0])
                : ($metodeInput !== '' ? $metodeInput : 'Tunai');

            $opsiStatus   = ka_opsi_enum_kolom($invS['meta'], $invS['status']);
            $stLunas      = $opsiStatus ? (ka_cocok_opsi($opsiStatus, ['Lunas', 'Paid', 'Sudah Bayar']) ?? $opsiStatus[0]) : 'Lunas';
            $stBelumLunas = $opsiStatus ? (ka_cocok_opsi($opsiStatus, ['Belum Lunas', 'Unpaid', 'Pending', 'Menunggu']) ?? $opsiStatus[0]) : 'Belum Lunas';
            $stDp         = $opsiStatus ? ka_cocok_opsi($opsiStatus, ['DP', 'Sebagian', 'Partial']) : null;

            $modeReqLunas = ka_status_masuk_kategori($statusInput, 'lunas');
            $modeReqDp    = ka_status_masuk_kategori($statusInput, 'dp');

            if ($modeReqLunas) {
                $isNonTunai = !str_contains(strtolower($metodeFinal), 'tunai') && !str_contains(strtolower($metodeFinal), 'cash');
                $uangBayar  = ($uangBayarInput === 0 && ($isNonTunai || $total === 0)) ? $total : $uangBayarInput;
                if ($uangBayar < $total) {
                    $pdo->rollBack();
                    ka_notif('error', 'Untuk status Lunas, uang diterima tidak boleh kurang dari total tagihan (Rp' . number_format($total, 0, ',', '.') . ').');
                    header("Location: $redirectForm");
                    exit;
                }
                $kembalian   = max(0, $uangBayar - $total);
                $statusFinal = $stLunas;
            } elseif ($modeReqDp && $stDp !== null) {
                if ($uangBayarInput <= 0 || $uangBayarInput >= $total) {
                    $pdo->rollBack();
                    ka_notif('error', 'Untuk pembayaran DP / Sebagian, isi uang diterima lebih dari Rp0 dan kurang dari total tagihan.');
                    header("Location: $redirectForm");
                    exit;
                }
                $uangBayar   = $uangBayarInput;
                $kembalian   = 0;
                $statusFinal = $stDp;
            } else {
                if ($uangBayarInput > 0 && $uangBayarInput < $total && $stDp !== null) {
                    $statusFinal = $stDp;
                    $uangBayar   = $uangBayarInput;
                } else {
                    $statusFinal = $stBelumLunas;
                    $uangBayar   = min($uangBayarInput, max(0, $total - 1));
                }
                $kembalian = 0;
            }

            $kodeInvoice = ka_generate_kode($pdo, $invS['kode']);
            $ringkasan   = mb_substr(implode(', ', array_map(static fn($i) => $i['nama_item'], $itemsBersih)), 0, 255);

            $dataInv = [];
            if ($invS['kode'] !== null) {
                $dataInv[$invS['kode']] = $kodeInvoice;
            }
            if ($invS['booking_id'] !== null) {
                $dataInv[$invS['booking_id']] = $bookingId > 0 ? $bookingId : null;
            }
            if ($invS['user_id'] !== null) {
                $dataInv[$invS['user_id']] = $userId > 0 ? $userId : null;
            }
            if ($invS['motor_id'] !== null && $motorId > 0) {
                $dataInv[$invS['motor_id']] = $motorId;
            }
            if ($invS['nama_tamu'] !== null && $namaTamu !== '') {
                $dataInv[$invS['nama_tamu']] = mb_substr($namaTamu, 0, 120);
            }
            if ($invS['voucher_id'] !== null) {
                $dataInv[$invS['voucher_id']] = $voucherId;
            }
            if ($invS['voucher_kd'] !== null) {
                $dataInv[$invS['voucher_kd']] = $voucherKode;
            }
            if ($invS['subtotal'] !== null) {
                $dataInv[$invS['subtotal']] = $subtotal;
            }
            if ($invS['diskon'] !== null) {
                $dataInv[$invS['diskon']] = $diskon;
            }
            if ($invS['total'] !== null) {
                $dataInv[$invS['total']] = $total;
            }
            if ($invS['bayar'] !== null) {
                $dataInv[$invS['bayar']] = $uangBayar;
            }
            if ($invS['kembalian'] !== null) {
                $dataInv[$invS['kembalian']] = $kembalian;
            }
            if ($invS['metode'] !== null) {
                $dataInv[$invS['metode']] = $metodeFinal;
            }
            if ($invS['metode_alt'] !== null && $invS['metode_alt'] !== $invS['metode']) {
                $dataInv[$invS['metode_alt']] = $metodeFinal;
            }
            if ($invS['status'] !== null) {
                $dataInv[$invS['status']] = $statusFinal;
            }
            if ($invS['status_alt'] !== null && $invS['status_alt'] !== $invS['status']) {
                $dataInv[$invS['status_alt']] = ka_status_masuk_kategori($statusFinal, 'lunas') ? 'Lunas' : 'Menunggu Pembayaran';
            }
            if ($invS['ringkas'] !== null) {
                $dataInv[$invS['ringkas']] = $ringkasan !== '' ? $ringkasan : 'Servis / Transaksi Kasir';
            }
            if ($invS['catatan'] !== null && $catatan !== '') {
                $dataInv[$invS['catatan']] = $catatan;
            }
            if ($invS['admin_id'] !== null) {
                $dataInv[$invS['admin_id']] = $adminId;
            }
            if ($invS['nama_kasir'] !== null) {
                $dataInv[$invS['nama_kasir']] = $adminNama;
            }
            if ($invS['tanggal'] !== null) {
                $mTgl = ka_meta_kolom($invS['meta'], $invS['tanggal']);
                $isDateTime = $mTgl && str_contains(strtolower((string) $mTgl['Type']), 'time');
                $dataInv[$invS['tanggal']] = $isDateTime ? date('Y-m-d H:i:s') : date('Y-m-d');
            }
            if ($invS['tgl_bayar'] !== null) {
                $mTb = ka_meta_kolom($invS['meta'], $invS['tgl_bayar']);
                $isDt = $mTb && str_contains(strtolower((string) $mTb['Type']), 'time');
                $dataInv[$invS['tgl_bayar']] = $isDt ? date('Y-m-d H:i:s') : date('Y-m-d');
            }

            if (!$dataInv) {
                $pdo->rollBack();
                ka_notif('error', 'Struktur kolom tabel invoices tidak cocok untuk menyimpan transaksi.');
                header("Location: $redirectBack");
                exit;
            }

            $kolomInv = implode(', ', array_map(static fn($k) => "`$k`", array_keys($dataInv)));
            $phInv    = implode(', ', array_fill(0, count($dataInv), '?'));
            $pdo->prepare("INSERT INTO invoices ($kolomInv) VALUES ($phInv)")->execute(array_values($dataInv));
            $invoiceId = (int) $pdo->lastInsertId();

            if ($itmS['cols'] && $itmS['invoice_id'] !== null) {
                foreach ($itemsBersih as $it) {
                    $labelItem = $itmS['qty'] === null && $it['qty'] > 1
                        ? mb_substr($it['nama_item'] . ' x' . $it['qty'], 0, 120)
                        : mb_substr($it['nama_item'], 0, 120);

                    $dItem = [$itmS['invoice_id'] => $invoiceId];
                    if ($itmS['tipe'] !== null) {
                        $dItem[$itmS['tipe']] = ka_map_tipe_item($itmS, $it['tipe']);
                    }
                    if ($itmS['sparepart_id'] !== null) {
                        $dItem[$itmS['sparepart_id']] = $it['sparepart_id'] > 0 ? $it['sparepart_id'] : null;
                    }
                    if ($itmS['nama'] !== null) {
                        $dItem[$itmS['nama']] = $labelItem;
                    }
                    if ($itmS['qty'] !== null) {
                        $dItem[$itmS['qty']] = $it['qty'];
                    }
                    if ($itmS['harga'] !== null) {
                        $dItem[$itmS['harga']] = $itmS['subtotal'] === null ? $it['subtotal'] : $it['harga_satuan'];
                    }
                    if ($itmS['subtotal'] !== null) {
                        $dItem[$itmS['subtotal']] = $it['subtotal'];
                    }

                    $kolomIt = implode(', ', array_map(static fn($k) => "`$k`", array_keys($dItem)));
                    $phIt    = implode(', ', array_fill(0, count($dItem), '?'));
                    $pdo->prepare("INSERT INTO invoice_items ($kolomIt) VALUES ($phIt)")->execute(array_values($dItem));
                }
            }

            if ($spCache && $spS['stok'] !== null) {
                $stmtPot = $pdo->prepare("UPDATE spareparts SET `{$spS['stok']}` = ? WHERE id = ?");
                foreach ($kebutuhanSp as $spId => $qtyPotong) {
                    $sebelum = $spCache[$spId]['stok'];
                    $sesudah = max(0, $sebelum - $qtyPotong);
                    $stmtPot->execute([$sesudah, $spId]);
                    ka_insert_log_stok(
                        $pdo,
                        $lgS,
                        $spId,
                        'keluar',
                        $qtyPotong,
                        $sebelum,
                        $sesudah,
                        "Terjual pada nota $kodeInvoice",
                        $adminId
                    );
                }
            }

            if ($voucherId !== null && $vcS['terpakai'] !== null) {
                $pdo->prepare("UPDATE vouchers SET `{$vcS['terpakai']}` = COALESCE(`{$vcS['terpakai']}`, 0) + 1 WHERE id = ?")
                    ->execute([$voucherId]);
            }

            if ($bookingRow && $tandaiSls) {
                $stSelesai = ka_cocok_opsi($schema['bk_status_opsi'], ['Selesai']) ?? 'Selesai';
                if (strcasecmp((string) ($bookingRow['status'] ?? ''), $stSelesai) !== 0) {
                    $pdo->prepare('UPDATE bookings SET status = ? WHERE id = ?')->execute([$stSelesai, $bookingId]);
                }
            }

            $pdo->commit();

            if ($userId > 0) {
                $totalRp = 'Rp' . number_format($total, 0, ',', '.');
                ka_kirim_notif(
                    $pdo,
                    $userId,
                    $bookingId,
                    "Nota $kodeInvoice ($statusFinal)",
                    "Transaksi $kodeInvoice sebesar $totalRp telah dicatat dengan status $statusFinal ($metodeFinal)."
                );
            }

            ka_notif('ok', "Transaksi $kodeInvoice ($statusFinal) sebesar Rp" . number_format($total, 0, ',', '.') . ' berhasil disimpan.');
            if ($afterSave === 'nota') {
                header("Location: $notaPage?id=$invoiceId&baru=1");
            } else {
                header("Location: $baseRedirect?tab=" . (ka_status_masuk_kategori($statusFinal, 'lunas') ? 'lunas_hari_ini' : 'belum_lunas'));
            }
            exit;

        case 'lunasi_invoice':
            $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
            if ($invoiceId <= 0) {
                ka_notif('error', 'ID invoice tidak valid.');
                break;
            }
            if ($invS['total'] === null || $invS['status'] === null) {
                ka_notif('error', 'Kolom total atau status pada tabel invoices tidak ditemukan.');
                break;
            }

            $cekNom = ka_validasi_int($_POST['nominal_bayar'] ?? '0', 'Nominal pembayaran', 1);
            if (!$cekNom['ok']) {
                ka_notif('error', $cekNom['error']);
                break;
            }
            $nominalBaru = $cekNom['nilai'];
            $metodeBaru  = trim((string) ($_POST['metode_bayar'] ?? 'Tunai'));
            $catatanBaru = trim((string) ($_POST['catatan'] ?? ''));

            $pdo->beginTransaction();

            $stmtInv = $pdo->prepare('SELECT * FROM invoices WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmtInv->execute([$invoiceId]);
            $inv = $stmtInv->fetch(PDO::FETCH_ASSOC);
            if (!$inv) {
                $pdo->rollBack();
                ka_notif('error', 'Data invoice tidak ditemukan.');
                break;
            }

            $stLama = (string) ($inv[$invS['status']] ?? '');
            if (ka_status_masuk_kategori($stLama, 'batal')) {
                $pdo->rollBack();
                ka_notif('error', 'Invoice yang sudah dibatalkan tidak dapat dilunasi.');
                break;
            }
            if (ka_status_masuk_kategori($stLama, 'lunas')) {
                $pdo->rollBack();
                ka_notif('error', 'Invoice ini sudah berstatus Lunas.');
                break;
            }

            $totalInv   = (int) ($inv[$invS['total']] ?? 0);
            $bayarLama  = $invS['bayar'] !== null ? (int) ($inv[$invS['bayar']] ?? 0) : 0;
            $bayarTotal = $bayarLama + $nominalBaru;
            $kembalian  = max(0, $bayarTotal - $totalInv);

            $opsiStatus = ka_opsi_enum_kolom($invS['meta'], $invS['status']);
            $stLunas    = $opsiStatus ? (ka_cocok_opsi($opsiStatus, ['Lunas', 'Paid', 'Sudah Bayar']) ?? $opsiStatus[0]) : 'Lunas';
            $stDp       = $opsiStatus ? ka_cocok_opsi($opsiStatus, ['DP', 'Sebagian', 'Partial']) : null;

            $statusAkhir = $bayarTotal >= $totalInv ? $stLunas : ($stDp ?? $stLama);

            $opsiMetode  = ka_opsi_enum_kolom($invS['meta'], $invS['metode']);
            $metodeFinal = $opsiMetode
                ? (ka_cocok_opsi($opsiMetode, [$metodeBaru]) ?? $opsiMetode[0])
                : $metodeBaru;

            $sets = [];
            $vals = [];

            $sets[] = "`{$invS['status']}` = ?";
            $vals[] = $statusAkhir;

            if ($invS['status_alt'] !== null && $invS['status_alt'] !== $invS['status']) {
                $sets[] = "`{$invS['status_alt']}` = ?";
                $vals[] = ka_status_masuk_kategori($statusAkhir, 'lunas') ? 'Lunas' : 'Menunggu Pembayaran';
            }
            if ($invS['bayar'] !== null) {
                $sets[] = "`{$invS['bayar']}` = ?";
                $vals[] = $bayarTotal;
            }
            if ($invS['kembalian'] !== null) {
                $sets[] = "`{$invS['kembalian']}` = ?";
                $vals[] = $kembalian;
            }
            if ($invS['metode'] !== null) {
                $sets[] = "`{$invS['metode']}` = ?";
                $vals[] = $metodeFinal;
            }
            if ($invS['metode_alt'] !== null && $invS['metode_alt'] !== $invS['metode']) {
                $sets[] = "`{$invS['metode_alt']}` = ?";
                $vals[] = $metodeFinal;
            }
            if ($invS['tgl_bayar'] !== null && ka_status_masuk_kategori($statusAkhir, 'lunas')) {
                $mTb = ka_meta_kolom($invS['meta'], $invS['tgl_bayar']);
                $isDt = $mTb && str_contains(strtolower((string) $mTb['Type']), 'time');
                $sets[] = "`{$invS['tgl_bayar']}` = ?";
                $vals[] = $isDt ? date('Y-m-d H:i:s') : date('Y-m-d');
            }
            if ($invS['catatan'] !== null && $catatanBaru !== '') {
                $lamaCatatan = trim((string) ($inv[$invS['catatan']] ?? ''));
                $gabung = $lamaCatatan !== '' ? ($lamaCatatan . "\n[Bayar " . date('d/m') . "] $catatanBaru") : ("[Bayar " . date('d/m') . "] $catatanBaru");
                $sets[] = "`{$invS['catatan']}` = ?";
                $vals[] = mb_substr($gabung, 0, 1000);
            }

            $vals[] = $invoiceId;
            $pdo->prepare('UPDATE invoices SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);

            $pdo->commit();

            $kodeInv = $invS['kode'] !== null ? (string) ($inv[$invS['kode']] ?? "#$invoiceId") : "#$invoiceId";
            $uidInv  = $invS['user_id'] !== null ? (int) ($inv[$invS['user_id']] ?? 0) : 0;
            $bidInv  = $invS['booking_id'] !== null ? (int) ($inv[$invS['booking_id']] ?? 0) : 0;
            if ($uidInv > 0) {
                ka_kirim_notif(
                    $pdo,
                    $uidInv,
                    $bidInv,
                    "Pembayaran $kodeInv ($statusAkhir)",
                    "Pembayaran sebesar Rp" . number_format($nominalBaru, 0, ',', '.') . " untuk nota $kodeInv telah diterima. Status: $statusAkhir."
                );
            }

            $infoKembali = $kembalian > 0 ? ' Kembalian: Rp' . number_format($kembalian, 0, ',', '.') . '.' : '';
            ka_notif('ok', "Pembayaran $kodeInv berhasil dicatat ($statusAkhir).$infoKembali");
            break;

        case 'batalkan_invoice':
            $invoiceId = (int) ($_POST['invoice_id'] ?? 0);
            if ($invoiceId <= 0) {
                ka_notif('error', 'ID invoice tidak valid.');
                break;
            }
            if ($invS['status'] === null) {
                ka_notif('error', 'Kolom status pada tabel invoices tidak ditemukan.');
                break;
            }

            $alasan = trim((string) ($_POST['alasan_batal'] ?? ''));

            $opsiStatus  = ka_opsi_enum_kolom($invS['meta'], $invS['status']);
            $statusBatal = $opsiStatus
                ? ka_cocok_opsi($opsiStatus, ['Dibatalkan', 'Batal', 'Void', 'Canceled'])
                : 'Dibatalkan';
            if ($statusBatal === null) {
                ka_notif('error', 'Enum status pada tabel invoices belum memiliki nilai Dibatalkan/Batal.');
                break;
            }

            $pdo->beginTransaction();

            $stmtInv = $pdo->prepare('SELECT * FROM invoices WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmtInv->execute([$invoiceId]);
            $inv = $stmtInv->fetch(PDO::FETCH_ASSOC);
            if (!$inv) {
                $pdo->rollBack();
                ka_notif('error', 'Data invoice tidak ditemukan.');
                break;
            }

            $stLama = (string) ($inv[$invS['status']] ?? '');
            if (ka_status_masuk_kategori($stLama, 'batal')) {
                $pdo->rollBack();
                ka_notif('error', 'Invoice ini sudah berstatus dibatalkan.');
                break;
            }

            $kodeInv = $invS['kode'] !== null ? (string) ($inv[$invS['kode']] ?? "#$invoiceId") : "#$invoiceId";

            if ($itmS['cols'] && $itmS['invoice_id'] !== null && $itmS['sparepart_id'] !== null && $itmS['qty'] !== null && $spS['cols'] && $spS['stok'] !== null) {
                $stmtIt = $pdo->prepare("SELECT `{$itmS['sparepart_id']}` AS sp_id, `{$itmS['qty']}` AS qty FROM invoice_items WHERE `{$itmS['invoice_id']}` = ? AND `{$itmS['sparepart_id']}` IS NOT NULL");
                $stmtIt->execute([$invoiceId]);
                $stmtLockSp = $pdo->prepare("SELECT `{$spS['stok']}` FROM spareparts WHERE id = ? LIMIT 1 FOR UPDATE");
                $stmtBalik  = $pdo->prepare("UPDATE spareparts SET `{$spS['stok']}` = ? WHERE id = ?");

                foreach ($stmtIt->fetchAll(PDO::FETCH_ASSOC) as $ri) {
                    $spId  = (int) ($ri['sp_id'] ?? 0);
                    $qtyRt = (int) ($ri['qty'] ?? 0);
                    if ($spId <= 0 || $qtyRt <= 0) {
                        continue;
                    }
                    $stmtLockSp->execute([$spId]);
                    $stokSk = $stmtLockSp->fetchColumn();
                    if ($stokSk === false) {
                        continue;
                    }
                    $sebelum = (int) $stokSk;
                    $sesudah = $sebelum + $qtyRt;
                    $stmtBalik->execute([$sesudah, $spId]);
                    ka_insert_log_stok(
                        $pdo,
                        $lgS,
                        $spId,
                        'masuk',
                        $qtyRt,
                        $sebelum,
                        $sesudah,
                        "Retur pembatalan nota $kodeInv",
                        $adminId
                    );
                }
            }

            if ($vcS['cols'] && $vcS['terpakai'] !== null) {
                if ($invS['voucher_id'] !== null && !empty($inv[$invS['voucher_id']])) {
                    $pdo->prepare("UPDATE vouchers SET `{$vcS['terpakai']}` = GREATEST(0, COALESCE(`{$vcS['terpakai']}`, 0) - 1) WHERE id = ?")
                        ->execute([(int) $inv[$invS['voucher_id']]]);
                } elseif ($invS['voucher_kd'] !== null && !empty($inv[$invS['voucher_kd']]) && $vcS['kode'] !== null) {
                    $pdo->prepare("UPDATE vouchers SET `{$vcS['terpakai']}` = GREATEST(0, COALESCE(`{$vcS['terpakai']}`, 0) - 1) WHERE UPPER(`{$vcS['kode']}`) = UPPER(?)")
                        ->execute([(string) $inv[$invS['voucher_kd']]]);
                }
            }

            $sets = ["`{$invS['status']}` = ?"];
            $vals = [$statusBatal];
            if ($invS['status_alt'] !== null && $invS['status_alt'] !== $invS['status']) {
                $sets[] = "`{$invS['status_alt']}` = ?";
                $vals[] = 'Dibatalkan';
            }
            if ($invS['catatan'] !== null && $alasan !== '') {
                $lamaCatatan = trim((string) ($inv[$invS['catatan']] ?? ''));
                $gabung = $lamaCatatan !== '' ? ($lamaCatatan . "\n[Dibatalkan] $alasan") : "[Dibatalkan] $alasan";
                $sets[] = "`{$invS['catatan']}` = ?";
                $vals[] = mb_substr($gabung, 0, 1000);
            }
            $vals[] = $invoiceId;
            $pdo->prepare('UPDATE invoices SET ' . implode(', ', $sets) . ' WHERE id = ?')->execute($vals);

            $pdo->commit();
            ka_notif('ok', "Invoice $kodeInv dibatalkan. Stok sparepart dan kuota voucher terkait telah dikembalikan.");
            break;

        default:
            ka_notif('error', 'Aksi kasir tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('[Mekanika kasir_admin.php] ' . $ex->getMessage());
    if ((string) $ex->getCode() === '23000') {
        ka_notif('error', 'Transaksi gagal karena konflik relasi data atau nomor nota duplikat. Silakan ulangi kembali.');
    } else {
        ka_notif('error', 'Terjadi kesalahan saat memproses transaksi kasir di database.');
    }
}

header("Location: $redirectBack");
exit;