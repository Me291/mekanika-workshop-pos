<?php
// backend/config/sparepart.php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/database.php';

$loginPage    = '../../frontend/admin/login.php';
$baseRedirect = '../../frontend/admin/sparepart.php';

function setNotifSparepart(string $tipe, string $pesan): void
{
    $_SESSION['notif_android'] = [
        'tipe'  => $tipe,
        'pesan' => $pesan,
    ];
}

function sparepartTabelAda(PDO $pdo, string $namaTabel): bool
{
    static $cache = [];
    if (!array_key_exists($namaTabel, $cache)) {
        $stmt = $pdo->prepare('SHOW TABLES LIKE ?');
        $stmt->execute([$namaTabel]);
        $cache[$namaTabel] = (bool) $stmt->fetchColumn();
    }
    return $cache[$namaTabel];
}

function buildSparepartRedirect(string $baseUrl, array $input): string
{
    $params = [];

    $tabAllowed = ['semua', 'menipis', 'habis', 'nonaktif'];
    $tab        = trim((string) ($input['return_tab'] ?? ''));
    if ($tab !== '' && $tab !== 'semua' && in_array($tab, $tabAllowed, true)) {
        $params['tab'] = $tab;
    }

    $kategori = trim((string) ($input['return_kategori'] ?? ''));
    if ($kategori !== '') {
        $params['kategori'] = $kategori;
    }

    $q = trim((string) ($input['return_q'] ?? ''));
    if ($q !== '') {
        $params['q'] = $q;
    }

    $sortAllowed = ['terbaru', 'nama', 'stok_sedikit', 'harga_tinggi', 'harga_rendah'];
    $sort        = trim((string) ($input['return_sort'] ?? ''));
    if ($sort !== '' && $sort !== 'terbaru' && in_array($sort, $sortAllowed, true)) {
        $params['sort'] = $sort;
    }

    $page = (int) ($input['return_page'] ?? 1);
    if ($page > 1) {
        $params['page'] = $page;
    }

    $id = (int) ($input['return_id'] ?? 0);
    if ($id > 0) {
        $params['id'] = $id;
    }

    if (!$params) {
        return $baseUrl;
    }

    return $baseUrl . '?' . http_build_query($params);
}

function normalisasiKodePart(string $input): string
{
    $kode = strtoupper(trim($input));
    $kode = preg_replace('/\s+/', '-', $kode) ?? '';
    $kode = preg_replace('/[^A-Z0-9._-]/', '', $kode) ?? '';
    return $kode;
}

function validasiAngkaBulat(string $raw, string $label, int $min = 0, int $max = 999999999): array
{
    $nilai = trim($raw);
    if ($nilai === '') {
        $nilai = '0';
    }
    if (!ctype_digit($nilai)) {
        return ['ok' => false, 'error' => "$label harus berupa angka bulat tanpa tanda minus atau titik.", 'nilai' => 0];
    }
    $angka = (int) $nilai;
    if ($angka < $min || $angka > $max) {
        return ['ok' => false, 'error' => "$label harus bernilai antara $min sampai $max.", 'nilai' => 0];
    }
    return ['ok' => true, 'error' => '', 'nilai' => $angka];
}

function catatLogStok(
    PDO $pdo,
    int $sparepartId,
    string $tipe,
    int $jumlahMutasi,
    int $stokSebelum,
    int $stokSesudah,
    ?int $hargaSatuan,
    ?string $keterangan
): void {
    if (!sparepartTabelAda($pdo, 'sparepart_logs')) {
        return;
    }

    $adminId = (isset($_SESSION['admin_id']) && ctype_digit((string) $_SESSION['admin_id']))
        ? (int) $_SESSION['admin_id']
        : null;

    $stmtLog = $pdo->prepare('
        INSERT INTO sparepart_logs
            (sparepart_id, tipe, jumlah, stok_sebelum, stok_sesudah, harga_satuan, keterangan, admin_id)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
    ');
    $stmtLog->execute([
        $sparepartId,
        $tipe,
        $jumlahMutasi,
        $stokSebelum,
        $stokSesudah,
        $hargaSatuan,
        $keterangan !== '' ? $keterangan : null,
        $adminId,
    ]);
}

if (empty($_SESSION['admin_id'])) {
    header("Location: $loginPage?error=akses");
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header("Location: $baseRedirect");
    exit;
}

$redirect = buildSparepartRedirect($baseRedirect, $_POST);

if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'] ?? '', (string) $_POST['csrf'])) {
    setNotifSparepart('error', 'Sesi formulir tidak valid. Muat ulang halaman lalu coba lagi.');
    header("Location: $redirect");
    exit;
}

if (!sparepartTabelAda($pdo, 'spareparts')) {
    setNotifSparepart('error', 'Tabel spareparts belum dibuat di database mekanika_db.');
    header("Location: $redirect");
    exit;
}

$aksi          = trim((string) ($_POST['aksi'] ?? ''));
$statusAllowed = ['Aktif', 'Nonaktif'];
$satuanAllowed = ['Pcs', 'Botol', 'Set', 'Liter', 'Meter', 'Dus', 'Unit'];

try {
    switch ($aksi) {
        // ===== TAMBAH SPAREPART BARU =====
        case 'tambah_sparepart':
            $kodePart = normalisasiKodePart((string) ($_POST['kode_part'] ?? ''));
            $namaPart = trim((string) ($_POST['nama_part'] ?? ''));
            $kategori = trim((string) ($_POST['kategori'] ?? ''));
            $merk     = trim((string) ($_POST['merk'] ?? ''));
            $satuan   = trim((string) ($_POST['satuan'] ?? 'Pcs'));
            $lokasi   = trim((string) ($_POST['lokasi_rak'] ?? ''));
            $status   = in_array($_POST['status'] ?? 'Aktif', $statusAllowed, true)
                ? (string) $_POST['status']
                : 'Aktif';

            if (!in_array($satuan, $satuanAllowed, true)) {
                $satuan = 'Pcs';
            }

            if ($kodePart === '' || strlen($kodePart) > 30) {
                setNotifSparepart('error', 'Kode part (SKU) wajib diisi, maksimal 30 karakter (huruf, angka, strip, titik, atau garis bawah).');
                break;
            }
            if ($namaPart === '' || mb_strlen($namaPart) > 120) {
                setNotifSparepart('error', 'Nama sparepart wajib diisi (maksimal 120 karakter).');
                break;
            }
            if ($kategori === '' || mb_strlen($kategori) > 40) {
                setNotifSparepart('error', 'Kategori wajib diisi (maksimal 40 karakter).');
                break;
            }
            if (mb_strlen($merk) > 50) {
                setNotifSparepart('error', 'Merk maksimal 50 karakter.');
                break;
            }
            if (mb_strlen($lokasi) > 30) {
                setNotifSparepart('error', 'Lokasi rak maksimal 30 karakter.');
                break;
            }

            $cekBeli = validasiAngkaBulat((string) ($_POST['harga_beli'] ?? '0'), 'Harga beli', 0, 99999999);
            if (!$cekBeli['ok']) {
                setNotifSparepart('error', $cekBeli['error']);
                break;
            }
            $cekJual = validasiAngkaBulat((string) ($_POST['harga_jual'] ?? '0'), 'Harga jual', 0, 99999999);
            if (!$cekJual['ok']) {
                setNotifSparepart('error', $cekJual['error']);
                break;
            }
            $cekStok = validasiAngkaBulat((string) ($_POST['stok'] ?? '0'), 'Stok awal', 0, 999999);
            if (!$cekStok['ok']) {
                setNotifSparepart('error', $cekStok['error']);
                break;
            }
            $cekMin = validasiAngkaBulat((string) ($_POST['stok_minimum'] ?? '5'), 'Stok minimum', 0, 99999);
            if (!$cekMin['ok']) {
                setNotifSparepart('error', $cekMin['error']);
                break;
            }

            $stmtCekSku = $pdo->prepare('SELECT id FROM spareparts WHERE kode_part = ? LIMIT 1');
            $stmtCekSku->execute([$kodePart]);
            if ($stmtCekSku->fetchColumn()) {
                setNotifSparepart('error', "Kode part $kodePart sudah terdaftar. Gunakan SKU lain.");
                break;
            }

            $pdo->beginTransaction();

            $stmtIns = $pdo->prepare('
                INSERT INTO spareparts
                    (kode_part, nama_part, kategori, merk, satuan, harga_beli, harga_jual, stok, stok_minimum, lokasi_rak, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ');
            $stmtIns->execute([
                $kodePart,
                $namaPart,
                $kategori,
                $merk !== '' ? $merk : null,
                $satuan,
                $cekBeli['nilai'],
                $cekJual['nilai'],
                $cekStok['nilai'],
                $cekMin['nilai'],
                $lokasi !== '' ? $lokasi : null,
                $status,
            ]);

            $partBaruId = (int) $pdo->lastInsertId();

            if ($cekStok['nilai'] > 0) {
                catatLogStok(
                    $pdo,
                    $partBaruId,
                    'Masuk',
                    $cekStok['nilai'],
                    0,
                    $cekStok['nilai'],
                    $cekBeli['nilai'] > 0 ? $cekBeli['nilai'] : null,
                    'Stok awal pendaftaran SKU'
                );
            }

            $pdo->commit();

            setNotifSparepart('ok', "Sparepart $namaPart ($kodePart) berhasil ditambahkan.");
            $redirect = buildSparepartRedirect($baseRedirect, array_merge($_POST, ['return_id' => $partBaruId]));
            break;

        // ===== EDIT DATA SPAREPART (STOK DIUBAH LEWAT MUTASI) =====
        case 'edit_sparepart':
            $partId   = (int) ($_POST['sparepart_id'] ?? 0);
            $kodePart = normalisasiKodePart((string) ($_POST['kode_part'] ?? ''));
            $namaPart = trim((string) ($_POST['nama_part'] ?? ''));
            $kategori = trim((string) ($_POST['kategori'] ?? ''));
            $merk     = trim((string) ($_POST['merk'] ?? ''));
            $satuan   = trim((string) ($_POST['satuan'] ?? 'Pcs'));
            $lokasi   = trim((string) ($_POST['lokasi_rak'] ?? ''));
            $status   = in_array($_POST['status'] ?? 'Aktif', $statusAllowed, true)
                ? (string) $_POST['status']
                : 'Aktif';

            if ($partId <= 0) {
                setNotifSparepart('error', 'ID sparepart tidak valid.');
                break;
            }
            if (!in_array($satuan, $satuanAllowed, true)) {
                $satuan = 'Pcs';
            }
            if ($kodePart === '' || strlen($kodePart) > 30) {
                setNotifSparepart('error', 'Kode part (SKU) wajib diisi (maksimal 30 karakter).');
                break;
            }
            if ($namaPart === '' || mb_strlen($namaPart) > 120) {
                setNotifSparepart('error', 'Nama sparepart wajib diisi (maksimal 120 karakter).');
                break;
            }
            if ($kategori === '' || mb_strlen($kategori) > 40) {
                setNotifSparepart('error', 'Kategori wajib diisi (maksimal 40 karakter).');
                break;
            }
            if (mb_strlen($merk) > 50) {
                setNotifSparepart('error', 'Merk maksimal 50 karakter.');
                break;
            }
            if (mb_strlen($lokasi) > 30) {
                setNotifSparepart('error', 'Lokasi rak maksimal 30 karakter.');
                break;
            }

            $cekBeli = validasiAngkaBulat((string) ($_POST['harga_beli'] ?? '0'), 'Harga beli', 0, 99999999);
            if (!$cekBeli['ok']) {
                setNotifSparepart('error', $cekBeli['error']);
                break;
            }
            $cekJual = validasiAngkaBulat((string) ($_POST['harga_jual'] ?? '0'), 'Harga jual', 0, 99999999);
            if (!$cekJual['ok']) {
                setNotifSparepart('error', $cekJual['error']);
                break;
            }
            $cekMin = validasiAngkaBulat((string) ($_POST['stok_minimum'] ?? '5'), 'Stok minimum', 0, 99999);
            if (!$cekMin['ok']) {
                setNotifSparepart('error', $cekMin['error']);
                break;
            }

            $stmtCekPart = $pdo->prepare('SELECT id FROM spareparts WHERE id = ? LIMIT 1');
            $stmtCekPart->execute([$partId]);
            if (!$stmtCekPart->fetchColumn()) {
                setNotifSparepart('error', 'Data sparepart tidak ditemukan.');
                break;
            }

            $stmtDup = $pdo->prepare('SELECT id FROM spareparts WHERE kode_part = ? AND id <> ? LIMIT 1');
            $stmtDup->execute([$kodePart, $partId]);
            if ($stmtDup->fetchColumn()) {
                setNotifSparepart('error', "Kode part $kodePart sudah digunakan item lain.");
                break;
            }

            $stmtUpd = $pdo->prepare('
                UPDATE spareparts
                SET kode_part = ?, nama_part = ?, kategori = ?, merk = ?, satuan = ?,
                    harga_beli = ?, harga_jual = ?, stok_minimum = ?, lokasi_rak = ?, status = ?
                WHERE id = ?
            ');
            $stmtUpd->execute([
                $kodePart,
                $namaPart,
                $kategori,
                $merk !== '' ? $merk : null,
                $satuan,
                $cekBeli['nilai'],
                $cekJual['nilai'],
                $cekMin['nilai'],
                $lokasi !== '' ? $lokasi : null,
                $status,
                $partId,
            ]);

            setNotifSparepart('ok', "Data sparepart $namaPart ($kodePart) berhasil diperbarui.");
            break;

        // ===== PENYESUAIAN STOK (MASUK / KELUAR / OPNAME) =====
        case 'sesuaikan_stok':
            $partId          = (int) ($_POST['sparepart_id'] ?? 0);
            $tipe            = trim((string) ($_POST['tipe'] ?? 'Masuk'));
            $keterangan      = trim((string) ($_POST['keterangan'] ?? ''));
            $updateHargaBeli = !empty($_POST['update_harga_beli']);
            $hargaRaw        = trim((string) ($_POST['harga_satuan'] ?? ''));

            if ($partId <= 0) {
                setNotifSparepart('error', 'ID sparepart tidak valid.');
                break;
            }
            if (!in_array($tipe, ['Masuk', 'Keluar', 'Opname'], true)) {
                setNotifSparepart('error', 'Jenis penyesuaian stok tidak valid.');
                break;
            }
            if (mb_strlen($keterangan) > 255) {
                setNotifSparepart('error', 'Keterangan maksimal 255 karakter.');
                break;
            }

            $minJumlah = ($tipe === 'Opname') ? 0 : 1;
            $cekJumlah = validasiAngkaBulat((string) ($_POST['jumlah'] ?? ''), 'Jumlah', $minJumlah, 999999);
            if (!$cekJumlah['ok']) {
                setNotifSparepart('error', $cekJumlah['error']);
                break;
            }

            $hargaSatuan = null;
            if ($tipe === 'Masuk' && $hargaRaw !== '') {
                $cekHarga = validasiAngkaBulat($hargaRaw, 'Harga beli satuan', 0, 99999999);
                if (!$cekHarga['ok']) {
                    setNotifSparepart('error', $cekHarga['error']);
                    break;
                }
                $hargaSatuan = $cekHarga['nilai'];
            }

            $pdo->beginTransaction();

            $stmtLock = $pdo->prepare('SELECT id, kode_part, nama_part, satuan, stok, harga_beli FROM spareparts WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmtLock->execute([$partId]);
            $part = $stmtLock->fetch(PDO::FETCH_ASSOC);

            if (!$part) {
                $pdo->rollBack();
                setNotifSparepart('error', 'Data sparepart tidak ditemukan.');
                break;
            }

            $stokSebelum  = (int) $part['stok'];
            $angkaInput   = $cekJumlah['nilai'];
            $stokSesudah  = $stokSebelum;
            $mutasiJumlah = 0;

            if ($tipe === 'Masuk') {
                $stokSesudah  = $stokSebelum + $angkaInput;
                $mutasiJumlah = $angkaInput;
            } elseif ($tipe === 'Keluar') {
                if ($angkaInput > $stokSebelum) {
                    $pdo->rollBack();
                    setNotifSparepart('error', 'Stok keluar (' . $angkaInput . ') melebihi stok tersedia (' . $stokSebelum . ' ' . $part['satuan'] . ').');
                    break;
                }
                $stokSesudah  = $stokSebelum - $angkaInput;
                $mutasiJumlah = -$angkaInput;
            } else {
                // Opname (hitung ulang fisik)
                if ($angkaInput === $stokSebelum) {
                    $pdo->rollBack();
                    setNotifSparepart('error', 'Stok fisik yang dimasukkan sama dengan stok sistem saat ini (' . $stokSebelum . ' ' . $part['satuan'] . ').');
                    break;
                }
                $stokSesudah  = $angkaInput;
                $mutasiJumlah = $angkaInput - $stokSebelum;
            }

            if ($stokSesudah > 9999999) {
                $pdo->rollBack();
                setNotifSparepart('error', 'Jumlah stok akhir melebihi batas maksimum.');
                break;
            }

            if ($tipe === 'Masuk' && $updateHargaBeli && $hargaSatuan !== null) {
                $stmtUpdS = $pdo->prepare('UPDATE spareparts SET stok = ?, harga_beli = ? WHERE id = ?');
                $stmtUpdS->execute([$stokSesudah, $hargaSatuan, $partId]);
            } else {
                $stmtUpdS = $pdo->prepare('UPDATE spareparts SET stok = ? WHERE id = ?');
                $stmtUpdS->execute([$stokSesudah, $partId]);
            }

            $ketDefault = $tipe === 'Masuk'
                ? 'Restok masuk'
                : ($tipe === 'Keluar' ? 'Pengeluaran barang' : 'Penyesuaian stok opname');

            catatLogStok(
                $pdo,
                $partId,
                $tipe,
                $mutasiJumlah,
                $stokSebelum,
                $stokSesudah,
                $hargaSatuan,
                $keterangan !== '' ? $keterangan : $ketDefault
            );

            $pdo->commit();

            $labelAksi = $tipe === 'Masuk' ? 'ditambahkan' : ($tipe === 'Keluar' ? 'dikurangi' : 'diperbarui (opname)');
            setNotifSparepart(
                'ok',
                'Stok ' . $part['kode_part'] . " berhasil $labelAksi: $stokSebelum → $stokSesudah " . $part['satuan'] . '.'
            );
            break;

        // ===== AKTIFKAN / NONAKTIFKAN SKU =====
        case 'toggle_status':
            $partId     = (int) ($_POST['sparepart_id'] ?? 0);
            $statusBaru = in_array($_POST['status_baru'] ?? '', $statusAllowed, true)
                ? (string) $_POST['status_baru']
                : '';

            if ($partId <= 0 || $statusBaru === '') {
                setNotifSparepart('error', 'Permintaan perubahan status tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT kode_part FROM spareparts WHERE id = ? LIMIT 1');
            $stmtCek->execute([$partId]);
            $kode = $stmtCek->fetchColumn();

            if (!$kode) {
                setNotifSparepart('error', 'Data sparepart tidak ditemukan.');
                break;
            }

            $stmtSt = $pdo->prepare('UPDATE spareparts SET status = ? WHERE id = ?');
            $stmtSt->execute([$statusBaru, $partId]);

            setNotifSparepart('ok', "Status sparepart $kode diubah menjadi $statusBaru.");
            break;

        // ===== HAPUS SPAREPART =====
        case 'hapus_sparepart':
            $partId = (int) ($_POST['sparepart_id'] ?? 0);
            if ($partId <= 0) {
                setNotifSparepart('error', 'ID sparepart tidak valid.');
                break;
            }

            $stmtCek = $pdo->prepare('SELECT id, kode_part, nama_part FROM spareparts WHERE id = ? LIMIT 1');
            $stmtCek->execute([$partId]);
            $part = $stmtCek->fetch(PDO::FETCH_ASSOC);

            if (!$part) {
                setNotifSparepart('error', 'Data sparepart tidak ditemukan.');
                break;
            }

            $stmtDel = $pdo->prepare('DELETE FROM spareparts WHERE id = ?');
            $stmtDel->execute([$partId]);

            $redirectInput = $_POST;
            if ((int) ($redirectInput['return_id'] ?? 0) === $partId) {
                unset($redirectInput['return_id']);
            }
            $redirect = buildSparepartRedirect($baseRedirect, $redirectInput);

            setNotifSparepart('ok', 'Sparepart ' . $part['nama_part'] . ' (' . $part['kode_part'] . ') berhasil dihapus.');
            break;

        default:
            setNotifSparepart('error', 'Aksi tidak dikenali.');
            break;
    }
} catch (PDOException $ex) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }

    if ((string) $ex->getCode() === '23000') {
        setNotifSparepart('error', 'Gagal menyimpan karena kode part (SKU) duplikat atau masih terhubung dengan tabel lain.');
    } else {
        setNotifSparepart('error', 'Terjadi kesalahan saat memperbarui data sparepart di database.');
    }
}

header("Location: $redirect");
exit;