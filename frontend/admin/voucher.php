<?php
// frontend/admin/voucher.php
date_default_timezone_set('Asia/Jakarta');

$activeMenu   = 'voucher';
$pageTitle    = 'Voucher & Promo';
$pageSubtitle = 'Kelola kode diskon bengkel, masa berlaku, syarat transaksi, dan kuota pemakaian.';
$pageActions  = '<button type="button" id="btn-buka-tambah" class="inline-flex items-center gap-2 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)] disabled:cursor-not-allowed disabled:opacity-50">Tambah voucher</button>';

require_once __DIR__ . '/partials/sidebar.php';

// ===== HELPER LOKAL HALAMAN VOUCHER =====
function vch_ikon(string $nama, string $kelas = 'w-4 h-4 shrink-0'): string
{
    $paths = [
        'cari'     => 'M11 4a7 7 0 1 0 0 14 7 7 0 0 0 0-14ZM20 20l-3.5-3.5',
        'tambah'   => 'M12 5v14M5 12h14',
        'edit'     => 'M12 20h9M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z',
        'hapus'    => 'M3 6h18M8 6V4h8v2M19 6l-1 14H6L5 6M10 11v6M14 11v6',
        'salin'    => 'M9 9h10v10H9ZM5 15H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v1',
        'duplikat' => 'M8 8h11v11H8ZM5 16H4a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h11a1 1 0 0 1 1 1v1',
        'kiri'     => 'm15 18-6-6 6-6',
        'kanan'    => 'm9 18 6-6-6-6',
    ];
    return '<svg aria-hidden="true" class="' . admin_e($kelas) . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="' . ($paths[$nama] ?? '') . '"/></svg>';
}

function vch_url(array $params): string
{
    $bersih = [];
    foreach ($params as $k => $v) {
        if (
            $v !== ''
            && $v !== null
            && !($k === 'tab' && $v === 'semua')
            && !($k === 'sort' && $v === 'terbaru')
            && !($k === 'page' && (int) $v <= 1)
            && !($k === 'id' && (int) $v <= 0)
        ) {
            $bersih[$k] = $v;
        }
    }
    return 'voucher.php' . ($bersih ? '?' . http_build_query($bersih) : '');
}

function vch_parse_enum(string $tipeSql): array
{
    if (!preg_match('/^enum\((.*)\)$/i', trim($tipeSql), $m)) {
        return [];
    }
    preg_match_all("/'((?:\\\\'|[^'])*)'/", $m[1], $opsi);
    return array_map(static fn($v) => str_replace("\\'", "'", $v), $opsi[1] ?? []);
}

function vch_deteksi_skema(PDO $pdo): array
{
    $skema = [
        'kode'            => null,
        'kode_max'        => 30,
        'judul'           => null,
        'judul_max'       => 100,
        'syarat'          => null,
        'syarat_max'      => 150,
        'deskripsi'       => null,
        'tipe_diskon'     => null,
        'tipe_nominal'    => 'Nominal',
        'tipe_persen'     => 'Persen',
        'diskon'          => null,
        'min_tx'          => null,
        'kuota'           => null,
        'terpakai'        => null,
        'expired'         => null,
        'status'          => null,
        'status_mode'     => null,
        'status_aktif'    => 1,
        'status_nonaktif' => 0,
        'created_at'      => null,
    ];

    $meta = [];
    foreach ($pdo->query('SHOW COLUMNS FROM vouchers')->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $field = (string) ($row['Field'] ?? '');
        if ($field !== '') {
            $meta[$field] = $row;
        }
    }

    $pilih = static function (array $kandidat) use ($meta): ?string {
        foreach ($kandidat as $nama) {
            if (isset($meta[$nama])) {
                return $nama;
            }
        }
        return null;
    };

    $maxLen = static function (?string $col, int $default) use ($meta): int {
        if ($col === null || !isset($meta[$col]['Type'])) {
            return $default;
        }
        if (preg_match('/varchar\((\d+)\)/i', (string) $meta[$col]['Type'], $m)) {
            return max(10, (int) $m[1]);
        }
        return $default;
    };

    $skema['kode']       = $pilih(['kode', 'kode_voucher']);
    $skema['kode_max']   = $maxLen($skema['kode'], 30);
    $skema['judul']      = $pilih(['judul', 'nama', 'nama_voucher']);
    $skema['judul_max']  = $maxLen($skema['judul'], 100);
    $skema['syarat']     = $pilih(['syarat', 'ketentuan']);
    $skema['syarat_max'] = $maxLen($skema['syarat'], 150);
    $skema['deskripsi']  = $pilih(['deskripsi', 'keterangan']);
    $skema['diskon']     = $pilih(['potongan_promo', 'diskon', 'nominal_diskon', 'nilai_diskon']);
    $skema['min_tx']     = $pilih(['minimal_transaksi', 'min_transaksi', 'min_belanja']);
    $skema['kuota']      = $pilih(['kuota', 'batas_kuota']);
    $skema['terpakai']   = $pilih(['terpakai', 'jumlah_terpakai', 'used_count']);
    $skema['expired']    = $pilih(['berlaku_sampai', 'expired', 'tanggal_expired', 'tgl_expired']);
    $skema['created_at'] = $pilih(['created_at']);

    $tipeCol = $pilih(['tipe_diskon', 'jenis_diskon']);
    if ($tipeCol !== null) {
        $skema['tipe_diskon'] = $tipeCol;
        foreach (vch_parse_enum((string) ($meta[$tipeCol]['Type'] ?? '')) as $o) {
            $low = strtolower($o);
            if (str_contains($low, 'persen') || str_contains($low, 'percent')) {
                $skema['tipe_persen'] = $o;
            } elseif (str_contains($low, 'nominal') || str_contains($low, 'tetap') || str_contains($low, 'fixed')) {
                $skema['tipe_nominal'] = $o;
            }
        }
    }

    if (isset($meta['aktif'])) {
        $skema['status']          = 'aktif';
        $skema['status_mode']     = 'bool';
        $skema['status_aktif']    = 1;
        $skema['status_nonaktif'] = 0;
    } elseif (isset($meta['status'])) {
        $skema['status']          = 'status';
        $skema['status_mode']     = 'enum';
        $skema['status_aktif']    = 'Aktif';
        $skema['status_nonaktif'] = 'Nonaktif';
        foreach (vch_parse_enum((string) ($meta['status']['Type'] ?? '')) as $o) {
            $low = strtolower($o);
            if ($low === 'aktif' || $low === 'active') {
                $skema['status_aktif'] = $o;
            } elseif ($low === 'nonaktif' || $low === 'inactive' || $low === 'tidak aktif') {
                $skema['status_nonaktif'] = $o;
            }
        }
    }

    return $skema;
}

function vch_tgl(?string $dateStr): string
{
    if (!$dateStr) {
        return 'Tanpa batas';
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($dateStr, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return admin_e($dateStr);
    }
    $bulan = [
        1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun',
        7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des',
    ];
    return $dt->format('j') . ' ' . ($bulan[(int) $dt->format('n')] ?? $dt->format('M')) . ' ' . $dt->format('Y');
}

function vch_sisa_hari(?string $dateStr, DateTimeImmutable $hariIni): ?int
{
    if (!$dateStr) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('!Y-m-d', substr($dateStr, 0, 10), new DateTimeZone('Asia/Jakarta'));
    if (!$dt) {
        return null;
    }
    return (int) $hariIni->diff($dt)->format('%r%a');
}

function vch_is_aktif(array $row, array $skema): bool
{
    if ($skema['status'] === null) {
        return true;
    }
    $val = $row[$skema['status']] ?? null;
    if ($skema['status_mode'] === 'bool') {
        return (int) $val === 1;
    }
    return strtolower((string) $val) === strtolower((string) $skema['status_aktif']);
}

function vch_is_persen(array $row, array $skema): bool
{
    if ($skema['tipe_diskon'] === null) {
        return false;
    }
    $val = strtolower((string) ($row[$skema['tipe_diskon']] ?? ''));
    return $val === strtolower($skema['tipe_persen']) || str_contains($val, 'persen');
}

function vch_format_diskon(array $row, array $skema): string
{
    if ($skema['diskon'] === null) {
        return '-';
    }
    $nilai = (int) ($row[$skema['diskon']] ?? 0);
    if (vch_is_persen($row, $skema)) {
        return $nilai . '%';
    }
    return admin_rupiah($nilai);
}

function vch_status_info(array $row, array $skema, DateTimeImmutable $hariIni): array
{
    $aktifRaw = vch_is_aktif($row, $skema);
    $sisaHari = $skema['expired'] !== null ? vch_sisa_hari($row[$skema['expired']] ?? null, $hariIni) : null;
    $habis    = false;

    if ($skema['kuota'] !== null) {
        $kuota = (int) ($row[$skema['kuota']] ?? 0);
        if ($skema['terpakai'] !== null) {
            $terpakai = (int) ($row[$skema['terpakai']] ?? 0);
            $habis    = ($kuota > 0 && $terpakai >= $kuota);
        } else {
            $habis = ($kuota <= 0);
        }
    }

    if (!$aktifRaw) {
        return ['label' => 'Nonaktif', 'kelas' => 'bg-subtle text-muted', 'sisa_hari' => $sisaHari, 'habis' => $habis, 'aktif_raw' => false];
    }
    if ($sisaHari !== null && $sisaHari < 0) {
        return ['label' => 'Kedaluwarsa', 'kelas' => 'bg-[var(--danger-bg)] text-[var(--danger-text)]', 'sisa_hari' => $sisaHari, 'habis' => $habis, 'aktif_raw' => true];
    }
    if ($habis) {
        return ['label' => 'Kuota habis', 'kelas' => 'bg-[var(--danger-bg)] text-[var(--danger-text)]', 'sisa_hari' => $sisaHari, 'habis' => true, 'aktif_raw' => true];
    }
    if ($sisaHari !== null && $sisaHari <= 7) {
        return ['label' => 'Segera berakhir', 'kelas' => 'bg-[var(--warn-bg)] text-[var(--warn-text)]', 'sisa_hari' => $sisaHari, 'habis' => false, 'aktif_raw' => true];
    }
    return ['label' => 'Aktif', 'kelas' => 'bg-[var(--ok-bg)] text-[var(--ok-text)]', 'sisa_hari' => $sisaHari, 'habis' => false, 'aktif_raw' => true];
}

// ===== DETEKSI TABEL & SKEMA =====
$tabelVoucherAda = false;
$skema           = [];
$errorDb         = [];

$hariIniObj  = new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta'));
$hariIniSql  = $hariIniObj->format('Y-m-d');
$batasSegera = $hariIniObj->modify('+7 days')->format('Y-m-d');

try {
    $tabelVoucherAda = (bool) $pdo->query("SHOW TABLES LIKE 'vouchers'")->fetchColumn();
    if ($tabelVoucherAda) {
        $skema = vch_deteksi_skema($pdo);
        if ($skema['kode'] === null) {
            $errorDb[] = 'Kolom kode/kode_voucher tidak ditemukan pada tabel vouchers.';
            $tabelVoucherAda = false;
        }
    }
} catch (PDOException $ex) {
    $errorDb[]       = 'deteksi_skema: ' . $ex->getMessage();
    $tabelVoucherAda = false;
}

// ===== KONDISI SQL DINAMIS (BERDASARKAN WHITELIST SKEMA) =====
$tabAllowed = ['semua', 'aktif', 'kedaluwarsa', 'nonaktif'];
if ($tabelVoucherAda && $skema['kuota'] !== null) {
    $tabAllowed[] = 'habis';
}

$tabFilter = in_array($_GET['tab'] ?? 'semua', $tabAllowed, true) ? (string) ($_GET['tab'] ?? 'semua') : 'semua';

$sortAllowed = ['terbaru', 'kode'];
if ($tabelVoucherAda && $skema['expired'] !== null) {
    $sortAllowed[] = 'segera_berakhir';
}
if ($tabelVoucherAda && $skema['diskon'] !== null) {
    $sortAllowed[] = 'diskon_besar';
}
if ($tabelVoucherAda && $skema['min_tx'] !== null) {
    $sortAllowed[] = 'min_rendah';
}
$sortFilter = in_array($_GET['sort'] ?? 'terbaru', $sortAllowed, true) ? (string) ($_GET['sort'] ?? 'terbaru') : 'terbaru';

$kataCari   = trim((string) ($_GET['q'] ?? ''));
$detailId   = (int) ($_GET['id'] ?? 0);
$page       = max(1, (int) ($_GET['page'] ?? 1));
$perHalaman = 20;

$kpi = [
    'semua'          => 0,
    'aktif'          => 0,
    'nonaktif'       => 0,
    'kedaluwarsa'    => 0,
    'habis'          => 0,
    'segera_berakhir'=> 0,
    'total_terpakai' => 0,
];

$daftarVoucher   = [];
$detailVoucher   = null;
$detailPemakaian = [];
$totalCocok      = 0;
$totalHalaman    = 1;

if ($tabelVoucherAda) {
    $kodeCol     = $skema['kode'];
    $stCol       = $skema['status'];
    $expCol      = $skema['expired'];
    $kuotaCol    = $skema['kuota'];
    $terpakaiCol = $skema['terpakai'];
    $diskonCol   = $skema['diskon'];
    $minTxCol    = $skema['min_tx'];

    // Kondisi aman tanpa nilai input user (semua parameter tanggal di-bind)
    $aktifValSql = ($skema['status_mode'] === 'bool') ? '1' : "'" . str_replace("'", "''", (string) $skema['status_aktif']) . "'";
    $nonaktifSql = ($skema['status_mode'] === 'bool') ? '0' : "'" . str_replace("'", "''", (string) $skema['status_nonaktif']) . "'";

    $condAktifRaw = $stCol !== null ? "`$stCol` = $aktifValSql" : '1 = 1';
    $condNonaktif = $stCol !== null ? "`$stCol` = $nonaktifSql" : '1 = 0';
    $condExpired  = $expCol !== null ? "(`$expCol` IS NOT NULL AND `$expCol` < :tgl_exp)" : '1 = 0';
    $condNotExp   = $expCol !== null ? "(`$expCol` IS NULL OR `$expCol` >= :tgl_aktif)" : '1 = 1';

    if ($kuotaCol !== null && $terpakaiCol !== null) {
        $condHabis    = "(`$kuotaCol` > 0 AND `$terpakaiCol` >= `$kuotaCol`)";
        $condTersedia = "(`$kuotaCol` <= 0 OR `$terpakaiCol` < `$kuotaCol`)";
    } elseif ($kuotaCol !== null) {
        $condHabis    = "(`$kuotaCol` <= 0)";
        $condTersedia = "(`$kuotaCol` > 0)";
    } else {
        $condHabis    = '1 = 0';
        $condTersedia = '1 = 1';
    }

    // ===== 1. KPI & HITUNGAN TAB =====
    try {
        $exprSegera = $expCol !== null
            ? "SUM(CASE WHEN $condAktifRaw AND `$expCol` IS NOT NULL AND `$expCol` >= :tgl_seg1 AND `$expCol` <= :tgl_seg2 AND $condTersedia THEN 1 ELSE 0 END)"
            : '0';
        $exprPakai  = $terpakaiCol !== null ? "COALESCE(SUM(`$terpakaiCol`), 0)" : '0';

        $stmtKpi = $pdo->prepare("
            SELECT
                COUNT(*) AS semua,
                SUM(CASE WHEN $condAktifRaw AND $condNotExp AND $condTersedia THEN 1 ELSE 0 END) AS aktif,
                SUM(CASE WHEN $condNonaktif THEN 1 ELSE 0 END) AS nonaktif,
                SUM(CASE WHEN $condExpired THEN 1 ELSE 0 END) AS kedaluwarsa,
                SUM(CASE WHEN $condHabis THEN 1 ELSE 0 END) AS habis,
                $exprSegera AS segera_berakhir,
                $exprPakai AS total_terpakai
            FROM vouchers
        ");

        $kpiBind = [];
        if ($expCol !== null) {
            $kpiBind[':tgl_aktif'] = $hariIniSql;
            $kpiBind[':tgl_exp']   = $hariIniSql;
            $kpiBind[':tgl_seg1']  = $hariIniSql;
            $kpiBind[':tgl_seg2']  = $batasSegera;
        }
        $stmtKpi->execute($kpiBind);
        $rKpi = $stmtKpi->fetch(PDO::FETCH_ASSOC) ?: [];

        foreach ($kpi as $k => $v) {
            $kpi[$k] = (int) ($rKpi[$k] ?? 0);
        }
    } catch (PDOException $ex) {
        $errorDb[] = 'kpi_voucher: ' . $ex->getMessage();
    }

    // ===== 2. DETAIL VOUCHER (?id=...) =====
    if ($detailId > 0) {
        try {
            $stmtDet = $pdo->prepare('SELECT * FROM vouchers WHERE id = ? LIMIT 1');
            $stmtDet->execute([$detailId]);
            $detailVoucher = $stmtDet->fetch(PDO::FETCH_ASSOC) ?: null;

            // Cek relasi opsional pada tabel invoices bila ada kolom voucher_id / kode_voucher
            if ($detailVoucher) {
                $adaInv = (bool) $pdo->query("SHOW TABLES LIKE 'invoices'")->fetchColumn();
                if ($adaInv) {
                    $invCols = [];
                    foreach ($pdo->query('SHOW COLUMNS FROM invoices')->fetchAll(PDO::FETCH_ASSOC) as $ic) {
                        $invCols[(string) $ic['Field']] = true;
                    }
                    $relasiCol = isset($invCols['voucher_id'])
                        ? 'voucher_id'
                        : (isset($invCols['kode_voucher']) ? 'kode_voucher' : (isset($invCols['voucher_kode']) ? 'voucher_kode' : null));

                    if ($relasiCol !== null && isset($invCols['kode_nota'])) {
                        $invSelect = ['kode_nota'];
                        $invSelect[] = isset($invCols['tanggal_bayar']) ? 'tanggal_bayar' : 'NULL AS tanggal_bayar';
                        $invSelect[] = isset($invCols['status_bayar']) ? 'status_bayar' : 'NULL AS status_bayar';
                        $colTotal = isset($invCols['total_akhir']) ? 'total_akhir' : (isset($invCols['total_harga']) ? 'total_harga' : (isset($invCols['total']) ? 'total' : null));
                        $invSelect[] = $colTotal !== null ? "`$colTotal` AS total_tampil" : 'NULL AS total_tampil';

                        $nilaiRelasi = ($relasiCol === 'voucher_id')
                            ? (int) $detailVoucher['id']
                            : (string) ($detailVoucher[$kodeCol] ?? '');

                        $stmtPakai = $pdo->prepare('SELECT ' . implode(', ', $invSelect) . " FROM invoices WHERE `$relasiCol` = ? ORDER BY id DESC LIMIT 10");
                        $stmtPakai->execute([$nilaiRelasi]);
                        $detailPemakaian = $stmtPakai->fetchAll(PDO::FETCH_ASSOC);
                    }
                }
            }
        } catch (PDOException $ex) {
            $detailPemakaian = [];
        }
    }

    // ===== 3. DAFTAR VOUCHER & PAGINATION =====
    $whereClauses = [];
    $bindParams   = [];

    if ($tabFilter === 'aktif') {
        $whereClauses[] = $condAktifRaw;
        $whereClauses[] = $condTersedia;
        if ($expCol !== null) {
            $whereClauses[]           = "(`$expCol` IS NULL OR `$expCol` >= :f_tgl_aktif)";
            $bindParams[':f_tgl_aktif'] = $hariIniSql;
        }
    } elseif ($tabFilter === 'kedaluwarsa' && $expCol !== null) {
        $whereClauses[]           = "(`$expCol` IS NOT NULL AND `$expCol` < :f_tgl_exp)";
        $bindParams[':f_tgl_exp'] = $hariIniSql;
    } elseif ($tabFilter === 'habis' && $kuotaCol !== null) {
        $whereClauses[] = $condHabis;
    } elseif ($tabFilter === 'nonaktif') {
        $whereClauses[] = $condNonaktif;
    }

    if ($kataCari !== '') {
        $likeParts = ["`$kodeCol` LIKE :q_kode"];
        $bindParams[':q_kode'] = '%' . $kataCari . '%';

        if ($skema['judul'] !== null) {
            $likeParts[]            = '`' . $skema['judul'] . '` LIKE :q_judul';
            $bindParams[':q_judul'] = '%' . $kataCari . '%';
        }
        if ($skema['syarat'] !== null) {
            $likeParts[]             = '`' . $skema['syarat'] . '` LIKE :q_syarat';
            $bindParams[':q_syarat'] = '%' . $kataCari . '%';
        }
        if ($skema['deskripsi'] !== null) {
            $likeParts[]           = '`' . $skema['deskripsi'] . '` LIKE :q_desk';
            $bindParams[':q_desk'] = '%' . $kataCari . '%';
        }
        $whereClauses[] = '(' . implode(' OR ', $likeParts) . ')';
    }

    switch ($sortFilter) {
        case 'kode':
            $orderSql = "`$kodeCol` ASC, id DESC";
            break;
        case 'segera_berakhir':
            $orderSql = $expCol !== null
                ? "CASE WHEN `$expCol` IS NULL THEN 1 ELSE 0 END ASC, `$expCol` ASC, id DESC"
                : 'id DESC';
            break;
        case 'diskon_besar':
            $orderSql = $diskonCol !== null ? "`$diskonCol` DESC, id DESC" : 'id DESC';
            break;
        case 'min_rendah':
            $orderSql = $minTxCol !== null ? "`$minTxCol` ASC, id DESC" : 'id DESC';
            break;
        default:
            $orderSql = $skema['created_at'] !== null ? '`' . $skema['created_at'] . '` DESC, id DESC' : 'id DESC';
            break;
    }

    $whereSql = $whereClauses ? 'WHERE ' . implode(' AND ', $whereClauses) : '';

    try {
        $stmtCount = $pdo->prepare("SELECT COUNT(*) FROM vouchers $whereSql");
        $stmtCount->execute($bindParams);
        $totalCocok   = (int) $stmtCount->fetchColumn();
        $totalHalaman = max(1, (int) ceil($totalCocok / $perHalaman));

        if ($page > $totalHalaman) {
            $page = $totalHalaman;
        }

        $limit = (int) $perHalaman;
        $off   = (int) (($page - 1) * $perHalaman);

        $stmtData = $pdo->prepare("
            SELECT *
            FROM vouchers
            $whereSql
            ORDER BY $orderSql
            LIMIT $limit OFFSET $off
        ");
        $stmtData->execute($bindParams);
        $daftarVoucher = $stmtData->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $ex) {
        $errorDb[] = 'daftar_voucher: ' . $ex->getMessage();
    }
}

$adaFilterAktif = ($tabFilter !== 'semua' || $kataCari !== '' || $sortFilter !== 'terbaru');
$baseQueryState = [
    'tab'  => $tabFilter,
    'q'    => $kataCari,
    'sort' => $sortFilter,
    'page' => $page,
];
$tutupDetailUrl = vch_url($baseQueryState);
$perluTinjau    = $kpi['kedaluwarsa'] + $kpi['habis'];
?>

<style>
  dialog.vch-modal {
    margin: auto;
    width: min(560px, calc(100% - 32px));
    max-height: calc(100dvh - 32px);
    overflow-y: auto;
    border: 1px solid var(--line);
    border-radius: 14px;
    padding: 24px;
    background-color: var(--surface);
    color: var(--ink);
    box-shadow: 0 24px 60px rgba(24, 24, 27, 0.25);
  }

  dialog.vch-modal.sm {
    width: min(440px, calc(100% - 32px));
  }

  dialog.vch-modal[open] {
    animation: vchModalIn 200ms var(--ease);
  }

  @keyframes vchModalIn {
    from {
      opacity: 0;
      transform: translateY(10px) scale(0.985);
    }
    to {
      opacity: 1;
      transform: translateY(0) scale(1);
    }
  }

  dialog.vch-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.55);
  }

  body:has(dialog.vch-modal[open]) {
    overflow: hidden;
  }

  @media (prefers-reduced-motion: reduce) {
    dialog.vch-modal[open] {
      animation: none;
    }
  }
</style>

<?php if (!$tabelVoucherAda): ?>
  <div class="mb-6 rounded-lg border border-amber-200 bg-[var(--warn-bg)] px-5 py-4 text-[13.5px] leading-relaxed text-[var(--warn-text)]">
    <p class="font-semibold">Tabel <code>vouchers</code> belum siap pada database <code>mekanika_db</code>.</p>
    <p class="mt-1">Pastikan tabel <code>vouchers</code> beserta kolom <code>kode</code> atau <code>kode_voucher</code> sudah dibuat di phpMyAdmin, lalu muat ulang halaman ini.</p>
  </div>
<?php elseif ($errorDb): ?>
  <div class="mb-6 rounded-lg border border-red-200 bg-[var(--danger-bg)] px-4 py-3 text-[13px] text-[var(--danger-text)]">
    Sebagian data voucher gagal dimuat dari database. Periksa struktur tabel <code>vouchers</code> pada <code>mekanika_db</code>.
    <!-- Detail DB: <?= admin_e(implode(' | ', $errorDb)) ?> -->
  </div>
<?php endif; ?>

<?php if ($detailVoucher): ?>
  <?php
  $dId       = (int) $detailVoucher['id'];
  $dKode     = (string) ($detailVoucher[$skema['kode']] ?? '');
  $dJudul    = $skema['judul'] !== null ? (string) ($detailVoucher[$skema['judul']] ?? '') : '';
  $dSyarat   = $skema['syarat'] !== null ? (string) ($detailVoucher[$skema['syarat']] ?? '') : '';
  $dDesk     = $skema['deskripsi'] !== null ? (string) ($detailVoucher[$skema['deskripsi']] ?? '') : '';
  $dTipe     = vch_is_persen($detailVoucher, $skema) ? 'Persen' : 'Nominal';
  $dDiskon   = $skema['diskon'] !== null ? (int) ($detailVoucher[$skema['diskon']] ?? 0) : 0;
  $dMinTx    = $skema['min_tx'] !== null ? (int) ($detailVoucher[$skema['min_tx']] ?? 0) : 0;
  $dKuota    = $skema['kuota'] !== null ? (int) ($detailVoucher[$skema['kuota']] ?? 0) : 0;
  $dTerpakai = $skema['terpakai'] !== null ? (int) ($detailVoucher[$skema['terpakai']] ?? 0) : 0;
  $dExpRaw   = $skema['expired'] !== null ? ($detailVoucher[$skema['expired']] ?? null) : null;
  $dStInfo   = vch_status_info($detailVoucher, $skema, $hariIniObj);
  $dNextSt   = $dStInfo['aktif_raw'] ? 'Nonaktif' : 'Aktif';
  $dPersen   = ($skema['kuota'] !== null && $skema['terpakai'] !== null && $dKuota > 0)
      ? min(100, (int) round(($dTerpakai / $dKuota) * 100))
      : 0;
  ?>
  <!-- PANEL DETAIL VOUCHER -->
  <section aria-labelledby="judul-detail-voucher" class="mb-8 border-y-2 border-ink bg-surface px-4 py-6 sm:px-6">
    <div class="flex flex-wrap items-start justify-between gap-4 border-b border-line pb-4">
      <div class="min-w-0">
        <div class="flex flex-wrap items-center gap-2.5">
          <h2 id="judul-detail-voucher" class="num font-display text-[20px] font-bold leading-tight text-ink">
            <?= admin_e($dKode) ?>
          </h2>
          <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= $dStInfo['kelas'] ?>">
            <?= admin_e($dStInfo['label']) ?>
          </span>
        </div>
        <?php if ($dJudul !== ''): ?>
          <p class="mt-1 text-[13.5px] font-medium text-ink"><?= admin_e($dJudul) ?></p>
        <?php endif; ?>
        <?php if ($skema['created_at'] !== null && !empty($detailVoucher[$skema['created_at']])): ?>
          <p class="mt-0.5 text-[12px] text-muted">Dibuat <?= admin_tgl($detailVoucher[$skema['created_at']]) ?></p>
        <?php endif; ?>
      </div>

      <div class="flex flex-wrap items-center gap-2">
        <button
          type="button"
          data-salin-kode="<?= admin_e($dKode) ?>"
          class="inline-flex items-center gap-1.5 rounded-md bg-ink px-3 py-1.5 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
        >
          <?= vch_ikon('salin', 'w-3.5 h-3.5') ?>
          <span>Salin kode</span>
        </button>

        <button
          type="button"
          data-edit-voucher
          data-id="<?= $dId ?>"
          data-kode="<?= admin_e($dKode) ?>"
          data-judul="<?= admin_e($dJudul) ?>"
          data-syarat="<?= admin_e($dSyarat) ?>"
          data-deskripsi="<?= admin_e($dDesk) ?>"
          data-tipe="<?= admin_e($dTipe) ?>"
          data-diskon="<?= $dDiskon ?>"
          data-min-tx="<?= $dMinTx ?>"
          data-kuota="<?= $dKuota ?>"
          data-expired="<?= admin_e($dExpRaw ? substr((string) $dExpRaw, 0, 10) : '') ?>"
          data-status="<?= $dStInfo['aktif_raw'] ? 'Aktif' : 'Nonaktif' ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
        >
          <?= vch_ikon('edit', 'w-3.5 h-3.5') ?>
          <span>Edit</span>
        </button>

        <button
          type="button"
          data-duplikat-voucher
          data-kode="<?= admin_e($dKode) ?>"
          data-judul="<?= admin_e($dJudul) ?>"
          data-syarat="<?= admin_e($dSyarat) ?>"
          data-deskripsi="<?= admin_e($dDesk) ?>"
          data-tipe="<?= admin_e($dTipe) ?>"
          data-diskon="<?= $dDiskon ?>"
          data-min-tx="<?= $dMinTx ?>"
          data-kuota="<?= $dKuota ?>"
          data-expired="<?= admin_e($dExpRaw ? substr((string) $dExpRaw, 0, 10) : '') ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
        >
          <?= vch_ikon('duplikat', 'w-3.5 h-3.5') ?>
          <span>Duplikat</span>
        </button>

        <?php if ($skema['status'] !== null): ?>
          <form method="post" action="../../backend/config/voucher.php" class="inline">
            <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
            <input type="hidden" name="aksi" value="toggle_status">
            <input type="hidden" name="voucher_id" value="<?= $dId ?>">
            <input type="hidden" name="status_baru" value="<?= admin_e($dNextSt) ?>">
            <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
            <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
            <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
            <input type="hidden" name="return_page" value="<?= $page ?>">
            <input type="hidden" name="return_id" value="<?= $dId ?>">
            <button
              type="submit"
              class="rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
            ><?= $dNextSt === 'Nonaktif' ? 'Nonaktifkan' : 'Aktifkan' ?></button>
          </form>
        <?php endif; ?>

        <button
          type="button"
          data-hapus-voucher
          data-id="<?= $dId ?>"
          data-kode="<?= admin_e($dKode) ?>"
          class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
        >
          <?= vch_ikon('hapus', 'w-3.5 h-3.5') ?>
          <span>Hapus</span>
        </button>

        <a href="<?= admin_e($tutupDetailUrl) ?>" class="px-2 py-1.5 text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</a>
      </div>
    </div>

    <dl class="grid grid-cols-2 gap-x-6 gap-y-4 border-b border-line py-4 text-[13px] lg:grid-cols-4">
      <?php if ($skema['diskon'] !== null): ?>
        <div>
          <dt class="text-[11.5px] text-muted">Nilai potongan</dt>
          <dd class="num mt-0.5 text-[18px] font-bold text-ink">
            <?= vch_format_diskon($detailVoucher, $skema) ?>
          </dd>
          <?php if ($skema['tipe_diskon'] !== null): ?>
            <p class="mt-0.5 text-[11.5px] text-muted">Tipe <?= admin_e(strtolower($dTipe)) ?></p>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($skema['min_tx'] !== null): ?>
        <div>
          <dt class="text-[11.5px] text-muted">Minimal transaksi</dt>
          <dd class="num mt-0.5 font-semibold text-ink">
            <?= $dMinTx > 0 ? admin_rupiah($dMinTx) : 'Tanpa minimum' ?>
          </dd>
        </div>
      <?php endif; ?>

      <?php if ($skema['kuota'] !== null): ?>
        <div>
          <dt class="text-[11.5px] text-muted">
            <?= $skema['terpakai'] !== null ? 'Pemakaian kuota' : 'Sisa kuota' ?>
          </dt>
          <?php if ($skema['terpakai'] !== null): ?>
            <dd class="num mt-0.5 font-semibold text-ink">
              <?= number_format($dTerpakai, 0, ',', '.') ?> / <?= $dKuota > 0 ? number_format($dKuota, 0, ',', '.') : 'Tanpa batas' ?>
            </dd>
            <?php if ($dKuota > 0): ?>
              <div class="mt-2 h-1.5 w-full overflow-hidden rounded-full bg-subtle" role="progressbar" aria-valuenow="<?= $dPersen ?>" aria-valuemin="0" aria-valuemax="100">
                <div class="h-full <?= $dPersen >= 100 ? 'bg-[var(--danger-text)]' : ($dPersen >= 80 ? 'bg-accent' : 'bg-ink') ?>" style="width: <?= $dPersen ?>%"></div>
              </div>
            <?php endif; ?>
          <?php else: ?>
            <dd class="num mt-0.5 font-semibold text-ink"><?= number_format($dKuota, 0, ',', '.') ?></dd>
          <?php endif; ?>
        </div>
      <?php endif; ?>

      <?php if ($skema['expired'] !== null): ?>
        <div>
          <dt class="text-[11.5px] text-muted">Masa berlaku</dt>
          <dd class="num mt-0.5 font-semibold text-ink"><?= vch_tgl($dExpRaw ? (string) $dExpRaw : null) ?></dd>
          <?php if ($dStInfo['sisa_hari'] !== null): ?>
            <p class="mt-0.5 text-[11.5px] <?= $dStInfo['sisa_hari'] < 0 ? 'text-[var(--danger-text)]' : ($dStInfo['sisa_hari'] <= 7 ? 'text-[var(--warn-text)]' : 'text-muted') ?>">
              <?php if ($dStInfo['sisa_hari'] < 0): ?>
                Berakhir <?= abs($dStInfo['sisa_hari']) ?> hari lalu
              <?php elseif ($dStInfo['sisa_hari'] === 0): ?>
                Berakhir hari ini
              <?php else: ?>
                Sisa <?= $dStInfo['sisa_hari'] ?> hari
              <?php endif; ?>
            </p>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </dl>

    <?php if ($dSyarat !== '' || $dDesk !== ''): ?>
      <div class="grid grid-cols-1 gap-4 py-4 text-[13px] md:grid-cols-2">
        <?php if ($dSyarat !== ''): ?>
          <div>
            <h3 class="text-[11.5px] font-semibold text-muted">Syarat singkat</h3>
            <p class="mt-1 leading-relaxed text-ink"><?= admin_e($dSyarat) ?></p>
          </div>
        <?php endif; ?>
        <?php if ($dDesk !== ''): ?>
          <div>
            <h3 class="text-[11.5px] font-semibold text-muted">Deskripsi promo</h3>
            <p class="mt-1 whitespace-pre-line leading-relaxed text-ink"><?= admin_e($dDesk) ?></p>
          </div>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($detailPemakaian): ?>
      <div class="border-t border-line pt-4">
        <h3 class="mb-3 font-display text-[15px] font-bold text-ink">Dipakai pada nota terakhir</h3>
        <div class="overflow-x-auto border-y border-line">
          <table class="w-full min-w-[500px] border-collapse text-left text-[13px]">
            <thead>
              <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
                <th class="py-2.5 pr-4">Kode nota</th>
                <th class="py-2.5 pr-4">Tanggal</th>
                <th class="py-2.5 pr-4">Status</th>
                <th class="py-2.5 text-right">Total nota</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-line">
              <?php foreach ($detailPemakaian as $pk): ?>
                <tr>
                  <td class="num py-2.5 pr-4">
                    <a href="nota.php?kode=<?= urlencode((string) $pk['kode_nota']) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]">
                      <?= admin_e($pk['kode_nota']) ?>
                    </a>
                  </td>
                  <td class="num py-2.5 pr-4 text-muted"><?= !empty($pk['tanggal_bayar']) ? admin_tgl($pk['tanggal_bayar']) : '-' ?></td>
                  <td class="py-2.5 pr-4 text-ink"><?= !empty($pk['status_bayar']) ? admin_e($pk['status_bayar']) : '-' ?></td>
                  <td class="num py-2.5 text-right font-medium text-ink"><?= $pk['total_tampil'] !== null ? admin_rupiah($pk['total_tampil']) : '-' ?></td>
                </tr>
              <?php endforeach; ?>
            </tbody>
          </table>
        </div>
      </div>
    <?php endif; ?>
  </section>
<?php elseif ($tabelVoucherAda && $detailId > 0): ?>
  <p class="mb-6 rounded-md bg-[var(--warn-bg)] px-4 py-2.5 text-[13px] text-[var(--warn-text)]">
    Data voucher dengan ID <?= $detailId ?> tidak ditemukan atau telah dihapus.
  </p>
<?php endif; ?>

<!-- KPI VOUCHER (FLAT LEDGER) -->
<section aria-label="Ringkasan voucher" class="mb-8 border-y border-line bg-surface">
  <dl class="grid grid-cols-2 divide-y divide-line md:grid-cols-4 md:divide-x md:divide-y-0">
    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Voucher aktif</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['aktif'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">Siap dipakai pelanggan</p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Total kode voucher</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['semua'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($tabelVoucherAda && $skema['terpakai'] !== null): ?>
          <?= number_format($kpi['total_terpakai'], 0, ',', '.') ?> kali dipakai
        <?php else: ?>
          <?= $kpi['nonaktif'] > 0 ? $kpi['nonaktif'] . ' dinonaktifkan' : 'Tidak ada voucher nonaktif' ?>
        <?php endif; ?>
      </p>
    </div>

    <div class="px-5 py-5">
      <dt class="text-[12px] font-medium text-muted">Segera berakhir</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= $kpi['segera_berakhir'] ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($tabelVoucherAda && $skema['expired'] !== null): ?>
          Dalam 7 hari ke depan
        <?php else: ?>
          Kolom tanggal berlaku belum ada
        <?php endif; ?>
      </p>
    </div>

    <div class="border-l border-line px-5 py-5 md:border-l-0">
      <dt class="text-[12px] font-medium text-muted">Perlu ditinjau</dt>
      <dd class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $perluTinjau ?></dd>
      <p class="mt-2 text-[11.5px] text-muted">
        <?php if ($kpi['kedaluwarsa'] > 0 && $kpi['habis'] > 0): ?>
          <a href="<?= admin_e(vch_url(['tab' => 'kedaluwarsa'])) ?>" class="font-semibold text-[var(--danger-text)] hover:underline"><?= $kpi['kedaluwarsa'] ?> kedaluwarsa</a>, <?= $kpi['habis'] ?> habis
        <?php elseif ($kpi['kedaluwarsa'] > 0): ?>
          <a href="<?= admin_e(vch_url(['tab' => 'kedaluwarsa'])) ?>" class="font-semibold text-[var(--danger-text)] hover:underline"><?= $kpi['kedaluwarsa'] ?> kedaluwarsa</a>
        <?php elseif ($kpi['habis'] > 0): ?>
          <a href="<?= admin_e(vch_url(['tab' => 'habis'])) ?>" class="font-semibold text-accent hover:text-[var(--accent-hover)]"><?= $kpi['habis'] ?> kuota habis</a>
        <?php else: ?>
          Tidak ada voucher kedaluwarsa
        <?php endif; ?>
      </p>
    </div>
  </dl>
</section>

<!-- TAB FILTER STATUS -->
<nav aria-label="Filter status voucher" class="mb-5 overflow-x-auto border-b border-line">
  <ul class="flex min-w-max items-center gap-5">
    <?php
    $tabLabels = [
        'semua'       => 'Semua',
        'aktif'       => 'Aktif',
        'kedaluwarsa' => 'Kedaluwarsa',
        'habis'       => 'Habis',
        'nonaktif'    => 'Nonaktif',
    ];
    foreach ($tabAllowed as $key):
        $aktifTab = ($tabFilter === $key);
        $urlTab   = vch_url(['tab' => $key, 'q' => $kataCari, 'sort' => $sortFilter]);
    ?>
      <li>
        <a
          href="<?= admin_e($urlTab) ?>"
          <?= $aktifTab ? 'aria-current="page"' : '' ?>
          class="inline-flex items-center gap-2 whitespace-nowrap border-b-2 px-0.5 py-3 text-[13px] font-semibold transition-colors duration-150 <?= $aktifTab ? 'border-accent text-ink' : 'border-transparent text-muted hover:border-line hover:text-ink' ?>"
        >
          <span><?= admin_e($tabLabels[$key] ?? $key) ?></span>
          <span class="num rounded-full px-2 py-0.5 text-[11px] font-semibold <?= $aktifTab ? 'bg-[var(--accent-soft)] text-[var(--accent-text)]' : 'bg-subtle text-muted' ?>">
            <?= $kpi[$key] ?? 0 ?>
          </span>
        </a>
      </li>
    <?php endforeach; ?>
  </ul>
</nav>

<!-- BAR PENCARIAN & PENGURUTAN -->
<section class="mb-6">
  <form method="get" action="voucher.php" class="grid grid-cols-1 gap-3 sm:grid-cols-12 sm:items-end">
    <?php if ($tabFilter !== 'semua'): ?>
      <input type="hidden" name="tab" value="<?= admin_e($tabFilter) ?>">
    <?php endif; ?>

    <div class="sm:col-span-6">
      <label for="cari-voucher" class="mb-1 block text-[12px] font-medium text-muted">Cari kode voucher, judul, atau syarat promo</label>
      <div class="relative">
        <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">
          <?= vch_ikon('cari', 'w-4 h-4') ?>
        </span>
        <input
          id="cari-voucher"
          name="q"
          type="search"
          value="<?= admin_e($kataCari) ?>"
          placeholder="Misal: SERVIS20, ganti oli, atau akhir tahun"
          class="w-full rounded-md border border-line bg-surface py-2 pl-9 pr-3 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
        >
      </div>
    </div>

    <div class="sm:col-span-3">
      <label for="sort-voucher" class="mb-1 block text-[12px] font-medium text-muted">Urutkan</label>
      <select
        id="sort-voucher"
        name="sort"
        class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13.5px] text-ink transition-colors duration-150 focus:border-accent focus:outline-none"
      >
        <option value="terbaru" <?= $sortFilter === 'terbaru' ? 'selected' : '' ?>>Terbaru</option>
        <?php if (in_array('segera_berakhir', $sortAllowed, true)): ?>
          <option value="segera_berakhir" <?= $sortFilter === 'segera_berakhir' ? 'selected' : '' ?>>Segera berakhir</option>
        <?php endif; ?>
        <option value="kode" <?= $sortFilter === 'kode' ? 'selected' : '' ?>>Kode A–Z</option>
        <?php if (in_array('diskon_besar', $sortAllowed, true)): ?>
          <option value="diskon_besar" <?= $sortFilter === 'diskon_besar' ? 'selected' : '' ?>>Potongan terbesar</option>
        <?php endif; ?>
        <?php if (in_array('min_rendah', $sortAllowed, true)): ?>
          <option value="min_rendah" <?= $sortFilter === 'min_rendah' ? 'selected' : '' ?>>Minimal transaksi terendah</option>
        <?php endif; ?>
      </select>
    </div>

    <div class="flex items-center gap-2 sm:col-span-3 sm:justify-end">
      <button
        type="submit"
        class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--ink-soft)]"
      >Terapkan</button>
      <?php if ($adaFilterAktif): ?>
        <a href="voucher.php" class="whitespace-nowrap px-2 py-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
      <?php endif; ?>
    </div>
  </form>
</section>

<!-- TABEL DAFTAR VOUCHER -->
<section aria-label="Daftar voucher">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2 text-[12.5px] text-muted">
    <span>
      Menampilkan <strong class="num text-ink"><?= count($daftarVoucher) ?></strong> dari <strong class="num text-ink"><?= $totalCocok ?></strong> voucher
    </span>
    <?php if ($totalHalaman > 1): ?>
      <span class="num">Halaman <?= $page ?> dari <?= $totalHalaman ?></span>
    <?php endif; ?>
  </div>

  <?php if (!$daftarVoucher): ?>
    <div class="border-y border-line bg-surface px-5 py-10 text-center">
      <p class="text-[13.5px] text-muted">
        <?php if (!$tabelVoucherAda): ?>
          Menunggu tabel <code>vouchers</code> tersedia pada database.
        <?php elseif ($adaFilterAktif): ?>
          Tidak ada voucher yang sesuai dengan filter pencarian.
        <?php else: ?>
          Belum ada voucher promo yang dibuat.
        <?php endif; ?>
      </p>
      <?php if ($tabelVoucherAda && !$adaFilterAktif): ?>
        <button type="button" data-trigger-tambah class="mt-3 inline-flex items-center gap-1.5 rounded-md bg-[var(--accent)] px-4 py-2 text-[12.5px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">
          <?= vch_ikon('tambah', 'w-4 h-4') ?>
          <span>Tambah voucher pertama</span>
        </button>
      <?php elseif ($adaFilterAktif): ?>
        <a href="voucher.php" class="mt-3 inline-block text-[13px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset filter</a>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto border-y border-line bg-surface">
      <table class="w-full min-w-[820px] border-collapse text-left text-[13px]">
        <thead>
          <tr class="border-b border-line text-[11.5px] font-semibold text-muted">
            <th class="px-4 py-3">Kode & Promo</th>
            <?php if ($skema['diskon'] !== null): ?>
              <th class="px-4 py-3 text-right">Potongan</th>
            <?php endif; ?>
            <?php if ($skema['kuota'] !== null): ?>
              <th class="px-4 py-3">Kuota</th>
            <?php endif; ?>
            <?php if ($skema['expired'] !== null): ?>
              <th class="px-4 py-3">Berlaku sampai</th>
            <?php endif; ?>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarVoucher as $row): ?>
            <?php
            $vid        = (int) $row['id'];
            $vKode      = (string) ($row[$skema['kode']] ?? '');
            $vJudul     = $skema['judul'] !== null ? (string) ($row[$skema['judul']] ?? '') : '';
            $vSyarat    = $skema['syarat'] !== null ? (string) ($row[$skema['syarat']] ?? '') : '';
            $vDesk      = $skema['deskripsi'] !== null ? (string) ($row[$skema['deskripsi']] ?? '') : '';
            $vTipe      = vch_is_persen($row, $skema) ? 'Persen' : 'Nominal';
            $vDiskon    = $skema['diskon'] !== null ? (int) ($row[$skema['diskon']] ?? 0) : 0;
            $vMinTx     = $skema['min_tx'] !== null ? (int) ($row[$skema['min_tx']] ?? 0) : 0;
            $vKuota     = $skema['kuota'] !== null ? (int) ($row[$skema['kuota']] ?? 0) : 0;
            $vTerpakai  = $skema['terpakai'] !== null ? (int) ($row[$skema['terpakai']] ?? 0) : 0;
            $vExpRaw    = $skema['expired'] !== null ? ($row[$skema['expired']] ?? null) : null;
            $stInfo     = vch_status_info($row, $skema, $hariIniObj);
            $isAktifRow = ($detailVoucher && (int) $detailVoucher['id'] === $vid);
            $urlDetail  = vch_url(array_merge($baseQueryState, ['id' => $vid]));
            $persenPakai = ($skema['kuota'] !== null && $skema['terpakai'] !== null && $vKuota > 0)
                ? min(100, (int) round(($vTerpakai / $vKuota) * 100))
                : 0;
            ?>
            <tr class="transition-colors duration-150 <?= $isAktifRow ? 'bg-[var(--accent-soft)]/35' : 'hover:bg-canvas/60' ?>">
              <td class="px-4 py-3.5 <?= $isAktifRow ? 'border-l-2 border-l-accent' : '' ?>">
                <div class="flex flex-wrap items-center gap-2">
                  <a href="<?= admin_e($urlDetail) ?>" class="num font-semibold text-ink hover:text-accent">
                    <?= admin_e($vKode) ?>
                  </a>
                  <button
                    type="button"
                    data-salin-kode="<?= admin_e($vKode) ?>"
                    class="rounded border border-line px-1.5 py-0.5 text-[11px] font-medium text-muted transition-colors duration-150 hover:border-ink hover:text-ink"
                    aria-label="Salin kode <?= admin_e($vKode) ?>"
                  >Salin</button>
                </div>
                <?php if ($vJudul !== ''): ?>
                  <span class="mt-0.5 block text-[12.5px] font-medium text-ink"><?= admin_e($vJudul) ?></span>
                <?php endif; ?>
                <?php if ($vSyarat !== ''): ?>
                  <span class="mt-0.5 block max-w-[300px] truncate text-[11.5px] text-muted"><?= admin_e($vSyarat) ?></span>
                <?php endif; ?>
              </td>

              <?php if ($skema['diskon'] !== null): ?>
                <td class="num whitespace-nowrap px-4 py-3.5 text-right">
                  <span class="block font-bold text-ink"><?= vch_format_diskon($row, $skema) ?></span>
                  <?php if ($skema['min_tx'] !== null): ?>
                    <span class="block text-[11px] text-muted">
                      <?= $vMinTx > 0 ? 'Min. ' . admin_rupiah($vMinTx) : 'Tanpa min.' ?>
                    </span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>

              <?php if ($skema['kuota'] !== null): ?>
                <td class="whitespace-nowrap px-4 py-3.5">
                  <?php if ($skema['terpakai'] !== null): ?>
                    <span class="num block text-[12.5px] font-semibold text-ink">
                      <?= $vKuota > 0 ? number_format($vTerpakai, 0, ',', '.') . ' / ' . number_format($vKuota, 0, ',', '.') : number_format($vTerpakai, 0, ',', '.') . ' dipakai' ?>
                    </span>
                    <?php if ($vKuota > 0): ?>
                      <div class="mt-1.5 h-1.5 w-24 overflow-hidden rounded-full bg-subtle">
                        <div class="h-full <?= $persenPakai >= 100 ? 'bg-[var(--danger-text)]' : ($persenPakai >= 80 ? 'bg-accent' : 'bg-ink') ?>" style="width: <?= $persenPakai ?>%"></div>
                      </div>
                    <?php else: ?>
                      <span class="block text-[11px] text-muted">Tanpa batas</span>
                    <?php endif; ?>
                  <?php else: ?>
                    <span class="num font-semibold text-ink"><?= number_format($vKuota, 0, ',', '.') ?></span>
                    <span class="block text-[11px] text-muted">Sisa kuota</span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>

              <?php if ($skema['expired'] !== null): ?>
                <td class="num whitespace-nowrap px-4 py-3.5">
                  <span class="block font-medium text-ink"><?= vch_tgl($vExpRaw ? (string) $vExpRaw : null) ?></span>
                  <?php if ($stInfo['sisa_hari'] !== null): ?>
                    <span class="block text-[11px] <?= $stInfo['sisa_hari'] < 0 ? 'text-[var(--danger-text)]' : ($stInfo['sisa_hari'] <= 7 ? 'text-[var(--warn-text)]' : 'text-muted') ?>">
                      <?php if ($stInfo['sisa_hari'] < 0): ?>
                        <?= abs($stInfo['sisa_hari']) ?> hari lalu
                      <?php elseif ($stInfo['sisa_hari'] === 0): ?>
                        Hari ini
                      <?php else: ?>
                        <?= $stInfo['sisa_hari'] ?> hari lagi
                      <?php endif; ?>
                    </span>
                  <?php endif; ?>
                </td>
              <?php endif; ?>

              <td class="whitespace-nowrap px-4 py-3.5">
                <span class="inline-block rounded-full px-2.5 py-0.5 text-[11.5px] font-semibold <?= $stInfo['kelas'] ?>">
                  <?= admin_e($stInfo['label']) ?>
                </span>
              </td>

              <td class="whitespace-nowrap px-4 py-3.5 text-right">
                <div class="inline-flex items-center justify-end gap-2">
                  <a
                    href="<?= admin_e($urlDetail) ?>"
                    class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink transition-colors duration-150 hover:border-ink"
                  >Detail</a>
                  <button
                    type="button"
                    data-edit-voucher
                    data-id="<?= $vid ?>"
                    data-kode="<?= admin_e($vKode) ?>"
                    data-judul="<?= admin_e($vJudul) ?>"
                    data-syarat="<?= admin_e($vSyarat) ?>"
                    data-deskripsi="<?= admin_e($vDesk) ?>"
                    data-tipe="<?= admin_e($vTipe) ?>"
                    data-diskon="<?= $vDiskon ?>"
                    data-min-tx="<?= $vMinTx ?>"
                    data-kuota="<?= $vKuota ?>"
                    data-expired="<?= admin_e($vExpRaw ? substr((string) $vExpRaw, 0, 10) : '') ?>"
                    data-status="<?= $stInfo['aktif_raw'] ? 'Aktif' : 'Nonaktif' ?>"
                    class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-accent hover:text-[var(--accent-hover)]"
                  >Edit</button>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <?php if ($totalHalaman > 1): ?>
      <nav aria-label="Navigasi halaman voucher" class="mt-5 flex items-center justify-between gap-3">
        <?php if ($page > 1): ?>
          <a
            href="<?= admin_e(vch_url(array_merge($baseQueryState, ['page' => $page - 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <?= vch_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <?= vch_ikon('kiri', 'w-4 h-4') ?>
            <span>Sebelumnya</span>
          </span>
        <?php endif; ?>

        <span class="num text-[12.5px] text-muted">Halaman <?= $page ?> / <?= $totalHalaman ?></span>

        <?php if ($page < $totalHalaman): ?>
          <a
            href="<?= admin_e(vch_url(array_merge($baseQueryState, ['page' => $page + 1]))) ?>"
            class="inline-flex items-center gap-1.5 rounded-md border border-line bg-surface px-3 py-1.5 text-[12.5px] font-semibold text-ink hover:border-ink"
          >
            <span>Berikutnya</span>
            <?= vch_ikon('kanan', 'w-4 h-4') ?>
          </a>
        <?php else: ?>
          <span class="inline-flex items-center gap-1.5 rounded-md border border-line px-3 py-1.5 text-[12.5px] text-muted opacity-60">
            <span>Berikutnya</span>
            <?= vch_ikon('kanan', 'w-4 h-4') ?>
          </span>
        <?php endif; ?>
      </nav>
    <?php endif; ?>
  <?php endif; ?>
</section>

<!-- MODAL: TAMBAH VOUCHER -->
<dialog id="modal-tambah-voucher" class="vch-modal" aria-labelledby="judul-modal-tambah">
  <div class="mb-4 flex items-center justify-between gap-3 border-b border-line pb-3">
    <h2 id="judul-modal-tambah" class="font-display text-[18px] font-bold text-ink">Tambah voucher baru</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form id="form-tambah-voucher" method="post" action="../../backend/config/voucher.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="tambah_voucher">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">

    <div class="grid grid-cols-1 gap-4 sm:grid-cols-12 sm:items-end">
      <label class="block sm:col-span-8">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Kode voucher</span>
        <input id="tmb-kode" name="kode" type="text" minlength="3" maxlength="<?= (int) ($skema['kode_max'] ?? 30) ?>" required placeholder="SERVIS20" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
      <div class="sm:col-span-4">
        <button type="button" data-acak-kode="tmb-kode" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[12.5px] font-semibold text-ink transition-colors duration-150 hover:border-ink">Acak kode</button>
      </div>
    </div>

    <?php if ($tabelVoucherAda && $skema['judul'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Judul promo</span>
        <input id="tmb-judul" name="judul" type="text" maxlength="<?= (int) $skema['judul_max'] ?>" required placeholder="Diskon Servis Berkala Akhir Tahun" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['diskon'] !== null || $skema['tipe_diskon'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['tipe_diskon'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Tipe diskon</span>
            <select id="tmb-tipe" name="tipe_diskon" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
              <option value="Nominal">Nominal (Rp)</option>
              <option value="Persen">Persen (%)</option>
            </select>
          </label>
        <?php endif; ?>

        <?php if ($skema['diskon'] !== null): ?>
          <label class="block <?= $skema['tipe_diskon'] === null ? 'sm:col-span-2' : '' ?>">
            <span id="tmb-diskon-label" class="mb-1 block text-[12px] font-semibold text-muted">Nilai potongan (Rp)</span>
            <input id="tmb-diskon" name="diskon" type="number" min="0" max="99999999" value="0" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
            <span id="tmb-diskon-hint" class="num mt-1 block text-[11px] text-muted">Rp 0</span>
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['min_tx'] !== null || $skema['kuota'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['min_tx'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Minimal transaksi (Rp)</span>
            <input id="tmb-min-tx" name="minimal_transaksi" type="number" min="0" max="999999999" value="0" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>

        <?php if ($skema['kuota'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">
              <?= $skema['terpakai'] !== null ? 'Kuota total (0 = tanpa batas)' : 'Sisa kuota' ?>
            </span>
            <input id="tmb-kuota" name="kuota" type="number" min="0" max="999999" value="<?= $skema['terpakai'] !== null ? '0' : '50' ?>" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['expired'] !== null || $skema['status'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['expired'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Berlaku sampai (kosong = selamanya)</span>
            <input id="tmb-expired" name="berlaku_sampai" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>

        <?php if ($skema['status'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Status awal</span>
            <select id="tmb-status" name="status" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
              <option value="Aktif">Aktif</option>
              <option value="Nonaktif">Nonaktif</option>
            </select>
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && $skema['syarat'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Syarat singkat</span>
        <input id="tmb-syarat" name="syarat" type="text" maxlength="<?= (int) $skema['syarat_max'] ?>" placeholder="Khusus servis rutin dan ganti oli" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && $skema['deskripsi'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Deskripsi lengkap (opsional)</span>
        <textarea id="tmb-deskripsi" name="deskripsi" rows="2" maxlength="1000" placeholder="Catatan promo yang tampil di halaman pelanggan" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none"></textarea>
      </label>
    <?php endif; ?>

    <div class="flex justify-end gap-2 border-t border-line pt-4">
      <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
      <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan voucher</button>
    </div>
  </form>
</dialog>

<!-- MODAL: EDIT VOUCHER -->
<dialog id="modal-edit-voucher" class="vch-modal" aria-labelledby="judul-modal-edit">
  <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
    <div>
      <h2 id="judul-modal-edit" class="font-display text-[18px] font-bold text-ink">Edit voucher</h2>
      <p id="edit-kode-label" class="num mt-0.5 text-[12.5px] font-semibold text-accent"></p>
    </div>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>

  <form method="post" action="../../backend/config/voucher.php" class="space-y-4">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="edit_voucher">
    <input type="hidden" name="voucher_id" id="edit-voucher-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <label class="block">
      <span class="mb-1 block text-[12px] font-semibold text-muted">Kode voucher</span>
      <input id="edit-kode" name="kode" type="text" minlength="3" maxlength="<?= (int) ($skema['kode_max'] ?? 30) ?>" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] uppercase text-ink focus:border-accent focus:bg-surface focus:outline-none">
    </label>

    <?php if ($tabelVoucherAda && $skema['judul'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Judul promo</span>
        <input id="edit-judul" name="judul" type="text" maxlength="<?= (int) $skema['judul_max'] ?>" required class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['diskon'] !== null || $skema['tipe_diskon'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['tipe_diskon'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Tipe diskon</span>
            <select id="edit-tipe" name="tipe_diskon" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
              <option value="Nominal">Nominal (Rp)</option>
              <option value="Persen">Persen (%)</option>
            </select>
          </label>
        <?php endif; ?>

        <?php if ($skema['diskon'] !== null): ?>
          <label class="block <?= $skema['tipe_diskon'] === null ? 'sm:col-span-2' : '' ?>">
            <span id="edit-diskon-label" class="mb-1 block text-[12px] font-semibold text-muted">Nilai potongan (Rp)</span>
            <input id="edit-diskon" name="diskon" type="number" min="0" max="99999999" required class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
            <span id="edit-diskon-hint" class="num mt-1 block text-[11px] text-muted">Rp 0</span>
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['min_tx'] !== null || $skema['kuota'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['min_tx'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Minimal transaksi (Rp)</span>
            <input id="edit-min-tx" name="minimal_transaksi" type="number" min="0" max="999999999" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>

        <?php if ($skema['kuota'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">
              <?= $skema['terpakai'] !== null ? 'Kuota total (0 = tanpa batas)' : 'Sisa kuota' ?>
            </span>
            <input id="edit-kuota" name="kuota" type="number" min="0" max="999999" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && ($skema['expired'] !== null || $skema['status'] !== null)): ?>
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
        <?php if ($skema['expired'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Berlaku sampai</span>
            <input id="edit-expired" name="berlaku_sampai" type="date" class="num w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
          </label>
        <?php endif; ?>

        <?php if ($skema['status'] !== null): ?>
          <label class="block">
            <span class="mb-1 block text-[12px] font-semibold text-muted">Status</span>
            <select id="edit-status" name="status" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
              <option value="Aktif">Aktif</option>
              <option value="Nonaktif">Nonaktif</option>
            </select>
          </label>
        <?php endif; ?>
      </div>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && $skema['syarat'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Syarat singkat</span>
        <input id="edit-syarat" name="syarat" type="text" maxlength="<?= (int) $skema['syarat_max'] ?>" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none">
      </label>
    <?php endif; ?>

    <?php if ($tabelVoucherAda && $skema['deskripsi'] !== null): ?>
      <label class="block">
        <span class="mb-1 block text-[12px] font-semibold text-muted">Deskripsi lengkap (opsional)</span>
        <textarea id="edit-deskripsi" name="deskripsi" rows="2" maxlength="1000" class="w-full rounded-md border border-line bg-canvas px-3 py-2 text-[13.5px] text-ink focus:border-accent focus:bg-surface focus:outline-none"></textarea>
      </label>
    <?php endif; ?>

    <div class="flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
      <button
        type="button"
        id="btn-edit-ke-hapus"
        class="inline-flex items-center gap-1.5 rounded-md border border-red-200 bg-surface px-3 py-2 text-[12.5px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-[var(--danger-bg)]"
      >
        <?= vch_ikon('hapus', 'w-3.5 h-3.5') ?>
        <span>Hapus voucher</span>
      </button>

      <div class="flex items-center gap-2">
        <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">Simpan perubahan</button>
      </div>
    </div>
  </form>
</dialog>

<!-- MODAL: KONFIRMASI HAPUS VOUCHER -->
<dialog id="modal-hapus-voucher" class="vch-modal sm" aria-labelledby="judul-hapus-voucher">
  <div class="mb-3 flex items-center justify-between gap-3">
    <h2 id="judul-hapus-voucher" class="font-display text-[17px] font-bold text-ink">Hapus voucher</h2>
    <button type="button" data-tutup-modal class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
  </div>
  <p class="text-[13.5px] leading-relaxed text-muted">
    Hapus voucher <strong class="num text-ink" id="hps-kode-teks"></strong> secara permanen? Jika hanya ingin menghentikan promo sementara, ubah statusnya menjadi <strong>Nonaktif</strong>.
  </p>
  <form method="post" action="../../backend/config/voucher.php" class="mt-5 flex justify-end gap-2">
    <input type="hidden" name="csrf" value="<?= admin_e($_SESSION['csrf']) ?>">
    <input type="hidden" name="aksi" value="hapus_voucher">
    <input type="hidden" name="voucher_id" id="hps-voucher-id" value="">
    <input type="hidden" name="return_tab" value="<?= admin_e($tabFilter) ?>">
    <input type="hidden" name="return_q" value="<?= admin_e($kataCari) ?>">
    <input type="hidden" name="return_sort" value="<?= admin_e($sortFilter) ?>">
    <input type="hidden" name="return_page" value="<?= $page ?>">
    <input type="hidden" name="return_id" value="<?= $detailId ?>">

    <button type="button" data-tutup-modal class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
    <button type="submit" class="rounded-md border border-red-300 bg-[var(--danger-bg)] px-4 py-2 text-[13px] font-semibold text-[var(--danger-text)] transition-colors duration-150 hover:bg-red-200">Ya, hapus</button>
  </form>
</dialog>

<script>
  (() => {
    const tabelAda   = <?= $tabelVoucherAda ? 'true' : 'false' ?>;
    const modalTmb   = document.getElementById('modal-tambah-voucher');
    const modalEdit  = document.getElementById('modal-edit-voucher');
    const modalHapus = document.getElementById('modal-hapus-voucher');
    const formTmb    = document.getElementById('form-tambah-voucher');

    const btnHeaderTambah = document.getElementById('btn-buka-tambah');
    if (!tabelAda && btnHeaderTambah) {
      btnHeaderTambah.disabled = true;
    }

    function setVal(id, value) {
      const el = document.getElementById(id);
      if (el) el.value = value;
    }

    function tutupSemuaDialog() {
      document.querySelectorAll('dialog.vch-modal[open]').forEach(d => d.close());
    }

    document.querySelectorAll('[data-tutup-modal]').forEach(btn => {
      btn.addEventListener('click', () => {
        const dlg = btn.closest('dialog');
        if (dlg) dlg.close();
      });
    });

    document.querySelectorAll('dialog.vch-modal').forEach(dlg => {
      dlg.addEventListener('mousedown', ev => {
        if (ev.target === dlg) {
          const rect = dlg.getBoundingClientRect();
          const luar = ev.clientX < rect.left || ev.clientX > rect.right || ev.clientY < rect.top || ev.clientY > rect.bottom;
          if (luar) dlg.close();
        }
      });
    });

    // Helper format hint diskon
    function pasangHintDiskon(prefix) {
      const selTipe = document.getElementById(`${prefix}-tipe`);
      const input   = document.getElementById(`${prefix}-diskon`);
      const label   = document.getElementById(`${prefix}-diskon-label`);
      const hint    = document.getElementById(`${prefix}-diskon-hint`);
      if (!input || !hint) return () => {};

      const perbarui = () => {
        const persen = selTipe ? selTipe.value === 'Persen' : false;
        const angka  = parseInt(input.value || '0', 10) || 0;

        if (label) {
          label.textContent = persen ? 'Nilai potongan (%)' : 'Nilai potongan (Rp)';
        }
        input.min = persen ? '1' : '0';
        input.max = persen ? '100' : '99999999';

        if (persen) {
          hint.textContent = angka > 0 ? `${angka}% dari subtotal` : 'Masukkan 1 sampai 100';
        } else {
          hint.textContent = 'Rp ' + angka.toLocaleString('id-ID');
        }
      };

      if (selTipe) selTipe.addEventListener('change', perbarui);
      input.addEventListener('input', perbarui);
      perbarui();
      return perbarui;
    }

    const refreshTmbHint  = pasangHintDiskon('tmb');
    const refreshEditHint = pasangHintDiskon('edit');

    // Acak kode voucher (aman tanpa karakter ambigu)
    function buatKodeAcak() {
      const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
      let acak = '';
      if (window.crypto && window.crypto.getRandomValues) {
        const buf = new Uint8Array(4);
        window.crypto.getRandomValues(buf);
        for (let i = 0; i < buf.length; i++) {
          acak += chars[buf[i] % chars.length];
        }
      } else {
        for (let i = 0; i < 4; i++) {
          acak += chars[Math.floor(Math.random() * chars.length)];
        }
      }
      return `MKN-${acak}`;
    }

    document.querySelectorAll('[data-acak-kode]').forEach(btn => {
      btn.addEventListener('click', () => {
        const target = document.getElementById(btn.dataset.acakKode || '');
        if (target) {
          target.value = buatKodeAcak();
          target.focus();
        }
      });
    });

    // Salin kode ke clipboard (dengan fallback HTTP lokal Laragon)
    function salinTeks(teks) {
      if (navigator.clipboard && window.isSecureContext) {
        return navigator.clipboard.writeText(teks);
      }
      return new Promise((resolve, reject) => {
        const ta = document.createElement('textarea');
        ta.value = teks;
        ta.style.position = 'fixed';
        ta.style.opacity  = '0';
        document.body.appendChild(ta);
        ta.select();
        try {
          document.execCommand('copy') ? resolve() : reject(new Error('copy failed'));
        } catch (err) {
          reject(err);
        } finally {
          document.body.removeChild(ta);
        }
      });
    }

    document.querySelectorAll('[data-salin-kode]').forEach(btn => {
      btn.addEventListener('click', () => {
        const kode = btn.dataset.salinKode || '';
        if (!kode) return;
        const labelEl = btn.querySelector('span') || btn;
        const teksAwal = labelEl.textContent;
        salinTeks(kode).then(() => {
          labelEl.textContent = 'Disalin';
          btn.disabled = true;
          setTimeout(() => {
            labelEl.textContent = teksAwal;
            btn.disabled = false;
          }, 1500);
        }).catch(() => {
          labelEl.textContent = 'Gagal';
          setTimeout(() => {
            labelEl.textContent = teksAwal;
          }, 1500);
        });
      });
    });

    // Buka Modal Tambah (bersih)
    const bukaTambah = () => {
      if (!tabelAda || !modalTmb) return;
      if (formTmb) formTmb.reset();
      refreshTmbHint();
      modalTmb.showModal();
    };
    if (btnHeaderTambah) btnHeaderTambah.addEventListener('click', bukaTambah);
    document.querySelectorAll('[data-trigger-tambah]').forEach(btn => btn.addEventListener('click', bukaTambah));

    // Duplikat ke Modal Tambah
    document.querySelectorAll('[data-duplikat-voucher]').forEach(btn => {
      btn.addEventListener('click', () => {
        if (!tabelAda || !modalTmb) return;
        if (formTmb) formTmb.reset();
        setVal('tmb-kode', `${btn.dataset.kode || 'MKN'}-SALIN`);
        setVal('tmb-judul', btn.dataset.judul || '');
        setVal('tmb-tipe', btn.dataset.tipe || 'Nominal');
        setVal('tmb-diskon', btn.dataset.diskon || '0');
        setVal('tmb-min-tx', btn.dataset.minTx || '0');
        setVal('tmb-kuota', btn.dataset.kuota || '0');
        setVal('tmb-expired', btn.dataset.expired || '');
        setVal('tmb-syarat', btn.dataset.syarat || '');
        setVal('tmb-deskripsi', btn.dataset.deskripsi || '');
        refreshTmbHint();
        modalTmb.showModal();
      });
    });

    // Modal Edit
    let editId   = '';
    let editKode = '';

    document.querySelectorAll('[data-edit-voucher]').forEach(btn => {
      btn.addEventListener('click', () => {
        editId   = btn.dataset.id || '';
        editKode = btn.dataset.kode || '';

        setVal('edit-voucher-id', editId);
        const kodeLbl = document.getElementById('edit-kode-label');
        if (kodeLbl) kodeLbl.textContent = editKode;

        setVal('edit-kode', editKode);
        setVal('edit-judul', btn.dataset.judul || '');
        setVal('edit-tipe', btn.dataset.tipe || 'Nominal');
        setVal('edit-diskon', btn.dataset.diskon || '0');
        setVal('edit-min-tx', btn.dataset.minTx || '0');
        setVal('edit-kuota', btn.dataset.kuota || '0');
        setVal('edit-expired', btn.dataset.expired || '');
        setVal('edit-status', btn.dataset.status || 'Aktif');
        setVal('edit-syarat', btn.dataset.syarat || '');
        setVal('edit-deskripsi', btn.dataset.deskripsi || '');

        refreshEditHint();
        modalEdit.showModal();
      });
    });

    // Modal Hapus
    function bukaHapus(id, kode) {
      setVal('hps-voucher-id', id);
      const kodeTeks = document.getElementById('hps-kode-teks');
      if (kodeTeks) kodeTeks.textContent = kode;
      tutupSemuaDialog();
      modalHapus.showModal();
    }

    document.querySelectorAll('[data-hapus-voucher]').forEach(btn => {
      btn.addEventListener('click', () => {
        bukaHapus(btn.dataset.id || '', btn.dataset.kode || '');
      });
    });

    const btnEditKeHapus = document.getElementById('btn-edit-ke-hapus');
    if (btnEditKeHapus) {
      btnEditKeHapus.addEventListener('click', () => {
        if (!editId) return;
        bukaHapus(editId, editKode);
      });
    }
  })();
</script>

<?php require_once __DIR__ . '/partials/footer.php'; ?>