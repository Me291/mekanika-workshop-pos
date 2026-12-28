<?php
// backend/config/voucher_helper.php

function ambilDaftarVoucherAktif(PDO $pdo): array
{
    try {
        $rows  = $pdo->query('SELECT * FROM `vouchers` ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
        $today = (new DateTimeImmutable('today', new DateTimeZone('Asia/Jakarta')))->format('Y-m-d');
        $hasil = [];

        foreach ($rows as $r) {
            $kode = strtoupper(trim((string) ($r['kode'] ?? '')));
            if ($kode === '') {
                continue;
            }

            // Status aktif (tinyint(1))
            if ((int) ($r['aktif'] ?? 1) !== 1) {
                continue;
            }

            // Tanggal berlaku (date, nullable)
            $exp = trim((string) ($r['berlaku_sampai'] ?? ''));
            if ($exp !== '' && !str_starts_with($exp, '0000-00-00') && substr($exp, 0, 10) < $today) {
                continue;
            }

            // Kuota (0 = tak terbatas)
            $kuota    = max(0, (int) ($r['kuota'] ?? 0));
            $terpakai = max(0, (int) ($r['terpakai'] ?? 0));
            $sisaKuota = ($kuota > 0) ? max(0, $kuota - $terpakai) : null;
            if ($sisaKuota !== null && $sisaKuota <= 0) {
                continue;
            }

            $tipeRaw = strtolower(trim((string) ($r['tipe_diskon'] ?? 'Nominal')));
            $tipe    = str_contains($tipeRaw, 'persen') ? 'persen' : 'nominal';
            $nilai   = max(0, (int) ($r['potongan_promo'] ?? 0));
            $min     = max(0, (int) ($r['minimal_transaksi'] ?? 0));

            $judul = trim((string) ($r['judul'] ?? ''));
            if ($judul === '') {
                $judul = "Voucher {$kode}";
            }

            $hasil[] = [
                'kode'              => $kode,
                'judul'             => $judul,
                'syarat'            => (string) ($r['syarat'] ?? ''),
                'deskripsi'         => (string) ($r['deskripsi'] ?? ''),
                'tipe_diskon'       => $tipe,
                'nilai_diskon'      => $nilai,
                'minimal_transaksi' => $min,
                'kuota'             => $kuota,
                'terpakai'          => $terpakai,
                'sisa_kuota'        => $sisaKuota,
                'berlaku_sampai'    => ($exp !== '' && !str_starts_with($exp, '0000-00-00')) ? substr($exp, 0, 10) : null,
            ];
        }

        return $hasil;
    } catch (PDOException) {
        return [];
    }
}

function evaluasiVoucher(array $vouchers, string $kodeInput, int $subtotal): array
{
    $kode = strtoupper(trim($kodeInput));
    if ($kode === '') {
        return ['valid' => false, 'diskon' => 0, 'kode' => null, 'pesan' => ''];
    }

    $found = null;
    foreach ($vouchers as $v) {
        if (strtoupper((string) $v['kode']) === $kode) {
            $found = $v;
            break;
        }
    }

    if ($found === null) {
        return [
            'valid'  => false,
            'diskon' => 0,
            'kode'   => null,
            'pesan'  => "Kode voucher {$kode} tidak ditemukan, sudah habis kuota, atau tidak aktif.",
        ];
    }

    $min = (int) ($found['minimal_transaksi'] ?? 0);
    if ($subtotal < $min) {
        return [
            'valid'  => false,
            'diskon' => 0,
            'kode'   => null,
            'pesan'  => "Voucher {$kode} butuh minimal transaksi Rp" . number_format($min, 0, ',', '.') . '.',
        ];
    }

    $nilai = (int) ($found['nilai_diskon'] ?? 0);
    if ($found['tipe_diskon'] === 'persen') {
        $persen = min(100, max(0, $nilai));
        $diskon = (int) round($subtotal * ($persen / 100));
    } else {
        $diskon = min($subtotal, $nilai);
    }

    $diskon = max(0, $diskon);

    return [
        'valid'  => true,
        'diskon' => $diskon,
        'kode'   => $kode,
        'pesan'  => "Voucher {$kode} aktif: hemat Rp" . number_format($diskon, 0, ',', '.') . '.',
    ];
}