<?php
// index.php (Murni Frontend / UI Shell)
date_default_timezone_set('Asia/Jakarta');

function e(?string $str): string
{
    return htmlspecialchars((string) $str, ENT_QUOTES, 'UTF-8');
}

// Nilai awal sebelum data dari API termuat
$isBuka          = true;
$labelBuka       = 'Memuat...';
$antreMenunggu   = 0;
$antreDikerjakan = 0;
$antreEstimasi   = 0;
$q               = isset($_GET['q']) ? trim((string) $_GET['q']) : '';
$hasilCek        = null;
$pesanCek        = '';

if ($q !== '' && mb_strlen($q) < 3) {
    $pesanCek = 'Masukkan minimal 3 karakter untuk kode booking atau plat nomor.';
}

function statusBadgeClass(string $status): string
{
    return match ($status) {
        'Selesai'            => 'badge-success',
        'Dikerjakan'         => 'badge-primary',
        'Menunggu Sparepart' => 'badge-purple',
        'Dibatalkan'         => 'badge-danger',
        default              => 'badge-warning',
    };
}

function renderStars(int $count): string
{
    $out = '<span class="inline-flex items-center gap-1" role="img" aria-label="Rating ' . $count . ' dari 5">';
    for ($i = 1; $i <= 5; $i++) {
        $filled = $i <= $count;
        $fill   = $filled ? 'var(--warning)' : 'none';
        $stroke = $filled ? 'var(--warning)' : 'var(--border-strong)';
        $out .= '<svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="' . $fill . '" stroke="' . $stroke . '" stroke-width="1.75" stroke-linejoin="round"><path d="M12 2.5 14.9 8.4l6.5.9-4.7 4.6 1.1 6.5L12 17.3l-5.8 3.1 1.1-6.5-4.7-4.6 6.5-.9L12 2.5Z"/></svg>';
    }
    return $out . '</span>';
}

function renderServiceIcon(string $key, string $class = 'h-5 w-5'): string
{
    return match ($key) {
        'oli'    => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 2.5S5 10 5 15a7 7 0 0 0 14 0c0-5-7-12.5-7-12.5Z"/></svg>',
        'cvt'    => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="7" cy="12" r="4"/><circle cx="18" cy="12" r="3"/><path d="M7 8l11 1M7 16l11-1"/></svg>',
        'rem'    => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="4"/></svg>',
        'bolt'   => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M13 2 4 14h7l-1 8 9-12h-7l1-8Z"/></svg>',
        'wheel'  => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="3"/><path d="M12 3v6M12 15v6M3 12h6M15 12h6"/></svg>',
        'aki'    => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="7" width="18" height="13" rx="2"/><path d="M7 7V4h3v3M14 7V4h3v3M7 13h4M15 11v4M13 13h4"/></svg>',
        'chain'  => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg>',
        'check'  => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="m5 12 4 4L19 6"/></svg>',
        'warn'   => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3 2 21h20L12 3ZM12 10v5M12 18h.01"/></svg>',
        'rain'   => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M7 15a4 4 0 0 1 .5-8 5 5 0 0 1 9.5 1.5A3.5 3.5 0 0 1 16.5 15H7ZM8 18l-1 3M13 18l-1 3M18 18l-1 3"/></svg>',
        'doc'    => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M5 3h10l4 4v14H5V3ZM9 12h6M9 16h6"/></svg>',
        'ticket' => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M3 7h18v3a2 2 0 0 0 0 4v3H3v-3a2 2 0 0 0 0-4V7ZM14 7v10"/></svg>',
        'lock'   => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V8a4 4 0 0 1 8 0v3"/></svg>',
        'user'   => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 21a8 8 0 0 1 16 0"/></svg>',
        'clock'  => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>',
        default  => '<svg aria-hidden="true" class="' . $class . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-3-3 2.5-2.5Z"/></svg>',
    };
}
?>
<!DOCTYPE html>
<html lang="id" class="scroll-smooth">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mekanika: Portal Sistem Bengkel Motor</title>
    <meta name="description" content="Informasi servis motor, cek status tanpa login, antrean langsung, dan portal pelanggan Mekanika.">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=JetBrains+Mono:wght@400;500;600;700&display=swap" rel="stylesheet">
    <script>
        (() => {
            try {
                const saved = localStorage.getItem('mekanika-theme');
                const prefersDark = matchMedia('(prefers-color-scheme: dark)').matches;
                const theme = saved === 'dark' || saved === 'light' ? saved : (prefersDark ? 'dark' : 'light');
                document.documentElement.setAttribute('data-theme', theme);
            } catch {
                document.documentElement.setAttribute('data-theme', 'light');
            }
            document.documentElement.classList.add('js');
        })();
    </script>
    <script src="https://cdn.tailwindcss.com"></script>
    <script>
        tailwind.config = {
            theme: {
                screens: {
                    sm: '640px',
                    md: '768px',
                    lg: '1024px',
                    xl: '1280px',
                },
                extend: {
                    colors: {
                        primary: 'var(--primary)',
                        'primary-hover': 'var(--primary-hover)',
                        secondary: 'var(--secondary)',
                        success: 'var(--success)',
                        purple: 'var(--purple)',
                        warning: 'var(--warning)',
                        danger: 'var(--danger)',
                        canvas: 'var(--surface-base)',
                        surface: 'var(--surface-card)',
                        subtle: 'var(--surface-subtle)',
                        ink: 'var(--text-primary)',
                        'ink-secondary': 'var(--text-secondary)',
                        muted: 'var(--text-muted)',
                        line: 'var(--border-subtle)',
                        'line-strong': 'var(--border-strong)',
                    },
                    fontFamily: {
                        sans: ['-apple-system', 'BlinkMacSystemFont', 'Segoe UI', 'system-ui', 'sans-serif'],
                        mono: ['JetBrains Mono', 'ui-monospace', 'SFMono-Regular', 'monospace'],
                    },
                    borderRadius: {
                        sm: '4px',
                        md: '8px',
                        lg: '12px',
                    },
                    boxShadow: {
                        card: 'var(--shadow-card)',
                        hover: 'var(--shadow-hover)',
                    },
                }
            }
        };
    </script>
    <link rel="stylesheet" href="frontend/assets/css/portal.css">
    <noscript>
        <style>
            .reveal {
                opacity: 1 !important;
                transform: none !important;
                will-change: auto !important;
            }
        </style>
    </noscript>
</head>

<body class="min-h-[100dvh] bg-canvas text-ink antialiased selection:bg-primary selection:text-white">

    <!-- Scroll Progress Indicator -->
    <div id="progres" class="fixed inset-x-0 top-0 h-[2px] origin-left scale-x-0" style="z-index: calc(var(--z-nav) + 1); background: linear-gradient(90deg, var(--primary), var(--secondary));" aria-hidden="true"></div>

    <!-- STICKY LIQUID GLASS NAVBAR -->
    <header id="nav" class="acrylic-nav fixed inset-x-0 top-0" style="z-index: var(--z-nav);">
        <nav class="container-fluent flex h-16 items-center justify-between gap-4" aria-label="Navigasi utama">
            <a href="#" class="flex items-center gap-2.5 shrink-0">
                <span class="flex h-8 w-8 items-center justify-center rounded-sm bg-primary text-white">
                    <?= renderServiceIcon('wrench', 'h-4 w-4') ?>
                </span>
                <span class="text-base font-bold tracking-tight text-ink">Mekanika</span>
            </a>

            <div class="hidden items-center gap-7 md:flex">
                <a href="#cek-status" class="nav-link" data-section="cek-status">Cek Status</a>
                <a href="#fitur" class="nav-link" data-section="fitur">Jenis Servis</a>
                <a href="#katalog" class="nav-link" data-section="katalog">Harga</a>
                <a href="#alur" class="nav-link" data-section="alur">Alur Servis</a>
                <a href="#info" class="nav-link" data-section="info">Tanya Jawab</a>
            </div>

            <div class="flex items-center gap-2">
                <button id="theme-toggle" type="button" aria-label="Ganti tema tampilan" title="Ganti tema terang atau gelap" class="inline-flex h-9 w-9 items-center justify-center rounded-sm border border-line bg-surface text-ink-secondary transition-colors hover:border-line-strong hover:bg-subtle hover:text-ink">
                    <svg aria-hidden="true" class="icon-moon h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21 12.79A9 9 0 1 1 11.21 3 7 7 0 0 0 21 12.79Z" />
                    </svg>
                    <svg aria-hidden="true" class="icon-sun h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="12" cy="12" r="4" />
                        <path d="M12 2v2M12 20v2M4.93 4.93l1.41 1.41M17.66 17.66l1.41 1.41M2 12h2M20 12h2M6.34 17.66l-1.41 1.41M19.07 4.93l-1.41 1.41" />
                    </svg>
                </button>

                <details id="menu" class="relative">
                    <summary class="inline-flex h-9 cursor-pointer list-none items-center gap-1.5 rounded-sm border border-line bg-surface px-3 text-sm font-medium text-ink transition-colors hover:border-line-strong hover:bg-subtle [&::-webkit-details-marker]:hidden">
                        <span>Menu</span>
                        <svg aria-hidden="true" class="h-3.5 w-3.5 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="m6 9 6 6 6-6" />
                        </svg>
                    </summary>
                    <div class="acrylic-card absolute right-0 mt-2 flex w-56 flex-col rounded-md py-1.5 text-sm text-ink" style="z-index: var(--z-overlay); background-color: var(--surface-acrylic-strong);">
                        <a href="#cek-status" class="px-4 py-2 transition-colors hover:bg-subtle">Cek Status Servis</a>
                        <a href="#antrean" class="px-4 py-2 transition-colors hover:bg-subtle">Antrean Hari Ini</a>
                        <a href="#katalog" class="px-4 py-2 transition-colors hover:bg-subtle">Harga Layanan</a>
                        <a href="#tips" class="px-4 py-2 transition-colors hover:bg-subtle">Tips Perawatan</a>
                        <a href="#rawat" class="px-4 py-2 transition-colors hover:bg-subtle">Jadwal Pengecekan</a>
                        <a href="#ulasan" class="px-4 py-2 transition-colors hover:bg-subtle">Ulasan Pelanggan</a>
                        <a href="#alur" class="px-4 py-2 transition-colors hover:bg-subtle md:hidden">Alur Servis</a>
                        <a href="#fitur" class="px-4 py-2 transition-colors hover:bg-subtle md:hidden">Jenis Servis</a>
                        <a href="#info" class="px-4 py-2 transition-colors hover:bg-subtle md:hidden">Tanya Jawab</a>
                        <div class="my-1 border-t border-line"></div>
                        <a href="frontend/user/login.php" class="px-4 py-2 font-medium transition-colors hover:bg-subtle" style="color: var(--primary-text);">Masuk Pelanggan</a>
                        <a href="frontend/admin/login.php" class="px-4 py-2 text-muted transition-colors hover:bg-subtle hover:text-ink">Masuk Admin</a>
                    </div>
                </details>

                <a href="frontend/user/daftar.php" class="btn-primary hidden sm:inline-flex">Daftar</a>
            </div>
        </nav>
    </header>

    <main style="z-index: var(--z-base);">
        <!-- HERO -->
        <section class="hero-ambient relative flex min-h-[100dvh] items-center border-b border-line pt-24 pb-16">
            <div class="liquid-blob liquid-blob-1" aria-hidden="true"></div>
            <div class="liquid-blob liquid-blob-2" aria-hidden="true"></div>

            <div class="container-fluent grid items-center gap-12 md:grid-cols-12 lg:gap-16">
                <div class="md:col-span-6 lg:col-span-7">
                    <div class="reveal mb-5 flex flex-wrap items-center gap-3">
                        <span class="inline-flex items-center gap-2 rounded-sm border border-line bg-surface px-3 py-1 text-xs font-medium text-ink shadow-card">
                            <span id="titik-buka" class="h-2 w-2 rounded-full <?= $isBuka ? 'animate-status-pulse' : '' ?>" style="background-color: <?= $isBuka ? 'var(--success)' : 'var(--danger)' ?>;"></span>
                            <span id="teks-buka"><?= e($labelBuka) ?></span>
                        </span>
                        <span class="font-mono text-xs text-muted">Sen–Sab &middot; 08.00–17.00 WIB</span>
                    </div>

                    <h1 class="reveal hero-title text-ink" style="--d:80ms">
                        Kelola servis motor dari antrean sampai nota.
                    </h1>

                    <p class="reveal prose-limit mt-5 text-base text-ink-secondary" style="--d:160ms">
                        Booking servis, pantau pengerjaan motor, dan lihat nota digital dalam satu akun. Tanpa menebak antrean atau kehilangan rincian biaya.
                    </p>

                    <div class="reveal mt-8 flex flex-wrap items-center gap-3" style="--d:240ms">
                        <a href="frontend/user/login.php" class="btn-primary">
                            <span>Login pelanggan</span>
                            <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                <path d="M5 12h14M13 6l6 6-6 6" />
                            </svg>
                        </a>
                        <a href="#fitur" class="btn-ghost">Lihat jenis servis</a>
                    </div>

                    <p class="reveal mt-5 text-sm text-muted" style="--d:320ms">
                        Booking, riwayat, dan nota tersedia setelah login.
                        <a href="#cek-status" class="font-medium underline underline-offset-4 transition-colors hover:text-ink" style="color: var(--primary-text);">Cek status servis</a>
                        bisa tanpa login.
                    </p>
                </div>

                <div class="reveal md:col-span-6 lg:col-span-5" style="--d:200ms">
                    <div class="relative mx-auto max-w-md">
                        <div class="absolute -inset-3 -rotate-2 rounded-lg border border-line bg-subtle/60 opacity-70" aria-hidden="true"></div>
                        <div class="acrylic-card relative rounded-md p-6">
                            <div class="flex items-start justify-between gap-4 border-b border-line pb-4">
                                <div>
                                    <p class="text-xs font-medium tracking-wide text-muted uppercase">Contoh tampilan progres</p>
                                    <p class="mt-1 font-mono text-lg font-semibold tracking-tight text-ink">B 1234 XYZ</p>
                                    <p class="mt-0.5 text-xs text-muted">Servis berkala &middot; Kode <span class="font-mono font-medium text-ink-secondary">MK-001</span></p>
                                </div>
                                <span class="badge badge-primary shrink-0">Dikerjakan</span>
                            </div>

                            <div class="mt-5">
                                <div class="mb-2 flex items-center justify-between text-xs">
                                    <span class="font-medium text-ink-secondary">Progres pengerjaan</span>
                                    <span class="font-mono font-medium" style="color: var(--primary-text);">Tahap 3 / 4</span>
                                </div>
                                <div class="h-1.5 overflow-hidden rounded-sm bg-subtle">
                                    <div class="animate-progress-sweep h-full w-full rounded-sm bg-primary"></div>
                                </div>
                            </div>

                            <ul class="mt-5 space-y-3 text-sm">
                                <li class="flex items-center gap-3 text-ink-secondary">
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);">
                                        <?= renderServiceIcon('check', 'h-3.5 w-3.5') ?>
                                    </span>
                                    <span>Booking diterima</span>
                                    <span class="ml-auto font-mono text-xs text-muted">08:40</span>
                                </li>
                                <li class="flex items-center gap-3 text-ink-secondary">
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);">
                                        <?= renderServiceIcon('check', 'h-3.5 w-3.5') ?>
                                    </span>
                                    <span>Mekanik ditugaskan</span>
                                    <span class="ml-auto font-mono text-xs text-muted">08:52</span>
                                </li>
                                <li class="flex items-center gap-3 font-medium text-ink">
                                    <span class="flex h-5 w-5 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);">
                                        <?= renderServiceIcon('wrench', 'h-3.5 w-3.5') ?>
                                    </span>
                                    <span>Servis berlangsung</span>
                                    <span class="ml-auto font-mono text-xs" style="color: var(--primary-text);">Aktif</span>
                                </li>
                                <li class="flex items-center gap-3 text-muted">
                                    <span class="h-5 w-5 shrink-0 rounded-sm border border-line-strong bg-surface"></span>
                                    <span>Pembayaran &amp; nota digital</span>
                                </li>
                            </ul>

                            <div class="mt-5 flex items-center justify-between rounded-sm border border-line bg-subtle/80 px-3.5 py-2.5 text-xs">
                                <span class="flex items-center gap-2 text-ink-secondary">
                                    <span style="color: var(--secondary-text);"><?= renderServiceIcon('clock', 'h-4 w-4') ?></span>
                                    Estimasi selesai
                                </span>
                                <span class="font-mono font-semibold text-ink">~20 menit</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- Service Strip -->
        <div class="overflow-hidden border-b border-line bg-surface py-3.5" aria-hidden="true">
            <div class="animate-marquee flex w-max items-center text-xs font-medium tracking-wide text-muted uppercase">
                <?php for ($r = 0; $r < 4; $r++): ?>
                    <span class="flex items-center whitespace-nowrap">
                        <span class="px-6">Servis berkala</span><span class="h-1 w-1 rounded-full bg-primary"></span>
                        <span class="px-6">Ganti oli</span><span class="h-1 w-1 rounded-full bg-secondary"></span>
                        <span class="px-6">Kelistrikan</span><span class="h-1 w-1 rounded-full bg-purple"></span>
                        <span class="px-6">Servis rem</span><span class="h-1 w-1 rounded-full bg-warning"></span>
                        <span class="px-6">CVT atau rantai</span><span class="h-1 w-1 rounded-full bg-success"></span>
                        <span class="px-6">Ban dan roda</span><span class="h-1 w-1 rounded-full bg-primary"></span>
                    </span>
                <?php endfor; ?>
            </div>
        </div>

        <!-- CEK STATUS & ANTREAN -->
        <section id="cek-status" class="section-space border-b border-line bg-canvas">
            <div class="container-fluent grid gap-10 md:grid-cols-12 lg:gap-12">
                <div class="reveal md:col-span-6">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Lacak Cepat</p>
                    <h2 class="h2-fluent mt-2 text-ink">Cek status servis</h2>
                    <p class="mt-2 text-sm text-muted">Tanpa login. Coba masukkan contoh seperti <span class="font-mono text-ink-secondary">B 1234 XYZ</span> atau <span class="font-mono text-ink-secondary">MK-001</span>.</p>

                    <form method="get" action="#cek-status" class="fluent-card mt-6 p-6">
                        <label for="q" class="block text-sm font-medium text-ink">Kode booking atau plat nomor</label>
                        <div class="mt-2 flex flex-col gap-2.5 sm:flex-row">
                            <input id="q" name="q" required minlength="3" maxlength="30" value="<?= e($q) ?>" placeholder="Contoh: B 1234 XYZ" class="fluent-input font-mono text-sm">
                            <button type="submit" class="btn-primary shrink-0 px-6">
                                <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                                    <circle cx="11" cy="11" r="7" />
                                    <path d="m20 20-3.5-3.5" />
                                </svg>
                                <span>Cek</span>
                            </button>
                        </div>
                        <?php if ($pesanCek !== ''): ?>
                            <p role="alert" class="mt-2.5 text-sm font-medium" style="color: var(--danger-text);"><?= e($pesanCek) ?></p>
                        <?php endif; ?>
                    </form>

                    <div role="status" class="mt-4">
                        <?php if ($hasilCek): ?>
                            <?php
                            $tglObj = !empty($hasilCek['tanggal']) ? DateTimeImmutable::createFromFormat('Y-m-d', (string) $hasilCek['tanggal']) : false;
                            $tglFmt = $tglObj ? $tglObj->format('d-m-Y') : e((string) ($hasilCek['tanggal'] ?? '-'));
                            $jamFmt = !empty($hasilCek['jam']) ? e(substr((string) $hasilCek['jam'], 0, 5)) : '-';
                            ?>
                            <div class="fluent-card border-l-4 p-5 text-sm" style="border-left-color: var(--primary);">
                                <div class="flex flex-wrap items-center justify-between gap-2 border-b border-line pb-3">
                                    <p class="font-mono font-semibold text-ink"><?= e($hasilCek['kode_booking']) ?> &middot; <?= e($hasilCek['plat_nomor']) ?></p>
                                    <span class="badge <?= statusBadgeClass((string) $hasilCek['status']) ?>"><?= e($hasilCek['status']) ?></span>
                                </div>
                                <dl class="mt-3 space-y-1.5 text-ink-secondary">
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Motor</dt>
                                        <dd class="font-medium text-right text-ink"><?= e($hasilCek['merk'] . ' ' . $hasilCek['tipe']) ?></dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Layanan</dt>
                                        <dd class="font-medium text-right text-ink"><?= e($hasilCek['layanan']) ?></dd>
                                    </div>
                                    <div class="flex justify-between gap-4">
                                        <dt class="text-muted">Jadwal</dt>
                                        <dd class="font-mono text-right text-ink"><?= $tglFmt ?> &middot; <?= $jamFmt ?> WIB</dd>
                                    </div>
                                    <?php if (!empty($hasilCek['nama_mekanik'])): ?>
                                        <div class="flex justify-between gap-4">
                                            <dt class="text-muted">Mekanik</dt>
                                            <dd class="font-medium text-right text-ink"><?= e($hasilCek['nama_mekanik']) ?></dd>
                                        </div>
                                    <?php endif; ?>
                                </dl>
                                <?php if (!empty($hasilCek['catatan_mekanik'])): ?>
                                    <p class="mt-3 rounded-sm border border-line bg-subtle p-3 text-xs text-ink-secondary">
                                        <strong class="font-semibold text-ink">Catatan mekanik:</strong> <?= e($hasilCek['catatan_mekanik']) ?>
                                    </p>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <div id="antrean" class="reveal scroll-mt-20 md:col-span-6" style="--d:80ms">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--secondary-text);">Pantauan Langsung</p>
                    <h2 class="h2-fluent mt-2 text-ink">Antrean hari ini</h2>
                    <p class="mt-2 text-sm text-muted">Data langsung dari sistem. Waktu tunggu merupakan perkiraan.</p>

                    <div class="mt-6 grid grid-cols-2 gap-4">
                        <div class="fluent-card col-span-2 flex items-center justify-between gap-6 border-l-4 p-6" style="border-left-color: var(--secondary);">
                            <div>
                                <p class="text-xs font-medium tracking-wide text-muted uppercase">Estimasi tunggu</p>
                                <div class="mt-1 flex items-baseline gap-2">
                                    <p id="antre-estimasi" class="font-mono text-4xl font-bold tabular-nums text-ink"><?= $antreEstimasi ?></p>
                                    <span class="text-sm font-medium text-muted">menit</span>
                                </div>
                                <p class="mt-1 text-xs text-muted">Diperbarui otomatis setiap 30 detik</p>
                            </div>
                            <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-md" style="background-color: var(--secondary-soft); color: var(--secondary-text);">
                                <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                                    <path d="M6 3h12M6 21h12M7 3c0 5 5 6 5 9s-5 4-5 9M17 3c0 5-5 6-5 9s5 4 5 9" />
                                </svg>
                            </span>
                        </div>

                        <div class="fluent-card border-t-2 p-5" style="border-top-color: var(--warning);">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-medium text-muted uppercase">Menunggu</p>
                                <span style="color: var(--warning-text);"><?= renderServiceIcon('clock', 'h-5 w-5') ?></span>
                            </div>
                            <p id="antre-menunggu" class="mt-3 font-mono text-3xl font-bold tabular-nums text-ink"><?= $antreMenunggu ?></p>
                            <p class="mt-1 text-xs text-muted">Unit dalam antrean</p>
                        </div>

                        <div class="fluent-card border-t-2 p-5" style="border-top-color: var(--primary);">
                            <div class="flex items-center justify-between">
                                <p class="text-xs font-medium text-muted uppercase">Dikerjakan</p>
                                <span style="color: var(--primary-text);"><?= renderServiceIcon('wrench', 'h-5 w-5') ?></span>
                            </div>
                            <p id="antre-dikerjakan" class="mt-3 font-mono text-3xl font-bold tabular-nums text-ink"><?= $antreDikerjakan ?></p>
                            <p class="mt-1 text-xs text-muted">Unit di ruang servis</p>
                        </div>
                    </div>

                    <p id="antre-galat" class="mt-3 rounded-sm border px-3.5 py-2.5 text-sm font-medium" style="background-color: var(--danger-soft); border-color: var(--danger); color: var(--danger-text);" hidden>
                        Data antrean belum tersedia saat ini. Menampilkan angka terakhir.
                    </p>
                </div>
            </div>
        </section>

        <!-- JENIS SERVIS -->
        <section id="fitur" class="section-space border-b border-line bg-surface">
            <div class="container-fluent">
                <div class="reveal max-w-2xl">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Layanan Bengkel</p>
                    <h2 class="h2-fluent mt-2 text-ink">Mengenal jenis servis motor</h2>
                    <p class="mt-2 text-sm text-muted">Penjelasan umum. Tanyakan ketersediaan dan biaya langsung ke bengkel sebelum pengerjaan dimulai.</p>
                </div>

                <div class="mt-12 space-y-16 lg:space-y-20">
                    <div class="reveal grid items-center gap-10 md:grid-cols-12">
                        <div class="space-y-6 md:col-span-6">
                            <div class="flex gap-4 border-b border-line pb-6">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);">
                                    <?= renderServiceIcon('wrench') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">Servis berkala</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Pemeriksaan menyeluruh, pembersihan, dan penyetelan komponen utama.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--primary-text);">Cocok bila: sudah waktunya menurut buku servis.</p>
                                </div>
                            </div>
                            <div class="flex gap-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);">
                                    <?= renderServiceIcon('oli') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">Ganti oli</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Oli lama dikuras dan diganti sesuai spesifikasi motor. Motor matik juga punya oli gardan.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--secondary-text);">Cocok bila: oli sudah pekat atau lewat jadwal.</p>
                                </div>
                            </div>
                        </div>
                        <div class="md:col-span-6">
                            <div class="fluent-card bg-subtle p-6">
                                <svg viewBox="0 0 420 220" class="h-auto w-full" role="img" aria-label="Ilustrasi pemeriksaan berkala dan penggantian oli mesin">
                                    <rect x="12" y="12" width="396" height="196" rx="6" fill="var(--surface-card)" stroke="var(--border-subtle)" />
                                    <rect x="28" y="28" width="120" height="12" rx="3" fill="var(--primary)" opacity="0.9" />
                                    <rect x="28" y="48" width="84" height="8" rx="2" fill="var(--border-strong)" />
                                    <rect x="308" y="28" width="84" height="24" rx="4" fill="var(--success-soft)" />
                                    <text x="350" y="44" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10" font-weight="600" fill="var(--success-text)">SIAP CEK</text>
                                    <line x1="28" y1="68" x2="392" y2="68" stroke="var(--border-subtle)" />
                                    <rect x="28" y="84" width="364" height="32" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <circle cx="48" cy="100" r="8" fill="var(--primary-soft)" />
                                    <path d="M44.5 100l2.5 2.5 4.5-5" fill="none" stroke="var(--primary-text)" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" />
                                    <text x="66" y="104" font-family="Segoe UI, sans-serif" font-size="11.5" font-weight="600" fill="var(--text-primary)">Inspeksi Filter &amp; Mesin</text>
                                    <text x="378" y="104" text-anchor="end" font-family="JetBrains Mono, monospace" font-size="10.5" fill="var(--text-muted)">~60 mnt</text>
                                    <rect x="28" y="126" width="364" height="32" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <circle cx="48" cy="142" r="8" fill="var(--secondary-soft)" />
                                    <path d="M48 137s-3.5 4.2-3.5 6.5a3.5 3.5 0 0 0 7 0c0-2.3-3.5-6.5-3.5-6.5Z" fill="var(--secondary-text)" />
                                    <text x="66" y="146" font-family="Segoe UI, sans-serif" font-size="11.5" font-weight="600" fill="var(--text-primary)">Volume &amp; Spesifikasi Oli</text>
                                    <text x="378" y="146" text-anchor="end" font-family="JetBrains Mono, monospace" font-size="10.5" fill="var(--secondary-text)">10W-30</text>
                                    <rect x="28" y="172" width="248" height="8" rx="4" fill="var(--border-subtle)" />
                                    <rect x="28" y="172" width="196" height="8" rx="4" fill="var(--primary)" />
                                    <text x="392" y="180" text-anchor="end" font-family="JetBrains Mono, monospace" font-size="10.5" font-weight="600" fill="var(--text-secondary)">CHECK 80%</text>
                                </svg>
                            </div>
                        </div>
                    </div>

                    <div class="reveal grid items-center gap-10 md:grid-cols-12">
                        <div class="order-2 md:order-1 md:col-span-6">
                            <div class="fluent-card bg-subtle p-6">
                                <svg viewBox="0 0 420 220" class="h-auto w-full" role="img" aria-label="Ilustrasi pemeriksaan kelistrikan aki dan sistem rem">
                                    <rect x="12" y="12" width="396" height="196" rx="6" fill="var(--surface-card)" stroke="var(--border-subtle)" />
                                    <rect x="28" y="28" width="174" height="164" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <text x="44" y="52" font-family="Segoe UI, sans-serif" font-size="11" font-weight="600" fill="var(--text-muted)">KELISTRIKAN</text>
                                    <text x="44" y="88" font-family="JetBrains Mono, monospace" font-size="24" font-weight="700" fill="var(--purple-text)">12.6V</text>
                                    <path d="M44 128 L72 128 L84 108 L98 144 L112 118 L126 128 L184 128" fill="none" stroke="var(--purple-text)" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" />
                                    <rect x="44" y="156" width="80" height="20" rx="4" fill="var(--purple-soft)" />
                                    <text x="84" y="170" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="9.5" font-weight="600" fill="var(--purple-text)">NORMAL</text>
                                    <rect x="218" y="28" width="174" height="164" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <text x="234" y="52" font-family="Segoe UI, sans-serif" font-size="11" font-weight="600" fill="var(--text-muted)">SISTEM REM</text>
                                    <circle cx="305" cy="112" r="36" fill="none" stroke="var(--border-strong)" stroke-width="5" />
                                    <circle cx="305" cy="112" r="14" fill="none" stroke="var(--warning)" stroke-width="3" />
                                    <path d="M305 76 A36 36 0 0 1 341 112" fill="none" stroke="var(--warning)" stroke-width="5" stroke-linecap="round" />
                                    <text x="305" y="174" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10.5" font-weight="600" fill="var(--warning-text)">KAMPAS &amp; MINYAK</text>
                                </svg>
                            </div>
                        </div>
                        <div class="order-1 space-y-6 md:order-2 md:col-span-6">
                            <div class="flex gap-4 border-b border-line pb-6">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--purple-soft); color: var(--purple-text);">
                                    <?= renderServiceIcon('bolt') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">Kelistrikan</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Pemeriksaan aki, busi, lampu, klakson, dan sistem pengisian.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--purple-text);">Cocok bila: starter lemah atau lampu redup.</p>
                                </div>
                            </div>
                            <div class="flex gap-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--warning-soft); color: var(--warning-text);">
                                    <?= renderServiceIcon('rem') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">Servis rem</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Pemeriksaan kampas, cakram atau tromol, serta minyak rem.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--warning-text);">Cocok bila: rem berdecit atau kurang pakem.</p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="reveal grid items-center gap-10 md:grid-cols-12">
                        <div class="space-y-6 md:col-span-6">
                            <div class="flex gap-4 border-b border-line pb-6">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--success-soft); color: var(--success-text);">
                                    <?= renderServiceIcon('cvt') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">CVT atau rantai</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Pembersihan CVT pada matik, atau penyetelan dan pelumasan rantai.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--success-text);">Cocok bila: tarikan bergetar atau bunyi kasar.</p>
                                </div>
                            </div>
                            <div class="flex gap-4">
                                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);">
                                    <?= renderServiceIcon('wheel') ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink">Ban dan roda</h3>
                                    <p class="mt-1 text-sm text-ink-secondary">Pemeriksaan tekanan, tapak, pelek, dan bearing roda.</p>
                                    <p class="mt-2 text-xs font-medium" style="color: var(--primary-text);">Cocok bila: setir terasa goyang atau ban menipis.</p>
                                </div>
                            </div>
                        </div>
                        <div class="md:col-span-6">
                            <div class="fluent-card bg-subtle p-6">
                                <svg viewBox="0 0 420 220" class="h-auto w-full" role="img" aria-label="Ilustrasi pemeriksaan transmisi CVT rantai dan tekanan ban">
                                    <rect x="12" y="12" width="396" height="196" rx="6" fill="var(--surface-card)" stroke="var(--border-subtle)" />
                                    <circle cx="110" cy="108" r="40" fill="none" stroke="var(--primary)" stroke-width="4" />
                                    <circle cx="110" cy="108" r="14" fill="var(--primary-soft)" stroke="var(--primary)" stroke-width="2.5" />
                                    <circle cx="246" cy="108" r="24" fill="none" stroke="var(--success)" stroke-width="4" />
                                    <circle cx="246" cy="108" r="8" fill="var(--success-soft)" stroke="var(--success)" stroke-width="2" />
                                    <line x1="110" y1="68" x2="246" y2="84" stroke="var(--border-strong)" stroke-width="3" stroke-dasharray="6 4" />
                                    <line x1="110" y1="148" x2="246" y2="132" stroke="var(--border-strong)" stroke-width="3" stroke-dasharray="6 4" />
                                    <rect x="292" y="42" width="96" height="62" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <text x="306" y="64" font-family="Segoe UI, sans-serif" font-size="10" font-weight="600" fill="var(--text-muted)">DEPAN</text>
                                    <text x="306" y="88" font-family="JetBrains Mono, monospace" font-size="17" font-weight="700" fill="var(--text-primary)">29 PSI</text>
                                    <rect x="292" y="116" width="96" height="62" rx="4" fill="var(--surface-base)" stroke="var(--border-subtle)" />
                                    <text x="306" y="138" font-family="Segoe UI, sans-serif" font-size="10" font-weight="600" fill="var(--text-muted)">BELAKANG</text>
                                    <text x="306" y="162" font-family="JetBrains Mono, monospace" font-size="17" font-weight="700" fill="var(--text-primary)">33 PSI</text>
                                    <text x="110" y="180" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10" fill="var(--text-muted)">CVT / RANTAI</text>
                                    <text x="246" y="180" text-anchor="middle" font-family="JetBrains Mono, monospace" font-size="10" fill="var(--text-muted)">BEARING</text>
                                </svg>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- KATALOG HARGA -->
        <section id="katalog" class="section-space border-b border-line bg-canvas">
            <div class="container-fluent">
                <div class="reveal flex flex-col justify-between gap-6 md:flex-row md:items-end">
                    <div class="max-w-xl">
                        <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Transparansi Biaya</p>
                        <h2 class="h2-fluent mt-2 text-ink">Harga dan durasi layanan</h2>
                        <p class="mt-2 text-sm text-muted">Harga contoh. Biaya dan durasi berupa estimasi dan dapat berubah setelah motor diperiksa.</p>
                    </div>
                    <div class="w-full md:w-80">
                        <label for="cari-layanan" class="block text-sm font-medium text-ink">Cari layanan</label>
                        <input id="cari-layanan" type="search" placeholder="Ketik: oli, CVT, rem" class="fluent-input mt-1.5 text-sm">
                    </div>
                </div>

                <div id="katalog-grid" class="mt-8 grid gap-5 md:grid-cols-2">
                    <?php
                    $layananList = [
                        ['Ganti oli mesin', 'Kuras dan isi oli sesuai spesifikasi motor.', 'Sekitar 20 menit', 'Rp65.000', 'secondary', 'oli'],
                        ['Servis berkala', 'Pemeriksaan, pembersihan, dan penyetelan komponen utama.', 'Sekitar 60 menit', 'Rp85.000', 'primary', 'wrench'],
                        ['Servis CVT', 'Pembersihan CVT serta cek sabuk dan roller.', 'Sekitar 45 menit', 'Rp75.000', 'success', 'cvt'],
                        ['Servis rem', 'Cek kampas, cakram atau tromol, dan minyak rem.', 'Sekitar 30 menit', 'Rp45.000', 'warning', 'rem'],
                        ['Kelistrikan', 'Cek aki, busi, lampu, dan sistem pengisian.', 'Sekitar 30 menit', 'Rp50.000', 'purple', 'bolt'],
                        ['Ban dan roda', 'Cek tekanan, tapak, pelek, dan bearing.', 'Sekitar 25 menit', 'Rp35.000', 'primary', 'wheel'],
                    ];
                    foreach ($layananList as [$judul, $desk, $durasi, $harga, $tone, $icon]):
                    ?>
                        <article class="kartu-layanan fluent-card fluent-card-interactive flex flex-col justify-between gap-5 p-6 sm:flex-row sm:items-center" data-cari="<?= e($judul . ' ' . $desk) ?>">
                            <div class="flex gap-4">
                                <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-sm" style="background-color: var(--<?= $tone ?>-soft); color: var(--<?= $tone ?>-text);">
                                    <?= renderServiceIcon($icon) ?>
                                </span>
                                <div>
                                    <h3 class="text-base font-semibold text-ink"><?= e($judul) ?></h3>
                                    <p class="mt-1 text-sm text-muted"><?= e($desk) ?></p>
                                    <p class="mt-2 inline-flex items-center gap-1.5 font-mono text-xs text-muted">
                                        <?= renderServiceIcon('clock', 'h-3.5 w-3.5') ?>
                                        <?= e($durasi) ?>
                                    </p>
                                </div>
                            </div>
                            <div class="flex shrink-0 items-center justify-between gap-4 border-t border-line pt-4 sm:flex-col sm:items-end sm:border-t-0 sm:pt-0">
                                <p class="font-mono text-lg font-bold tabular-nums text-ink"><?= e($harga) ?></p>
                                <a href="frontend/user/booking.php" class="btn-primary whitespace-nowrap px-4 py-2 text-xs">Booking layanan</a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <div id="layanan-kosong" class="fluent-card mt-6 p-10 text-center" hidden>
                    <span class="mx-auto flex h-12 w-12 items-center justify-center rounded-md bg-subtle text-muted">
                        <svg aria-hidden="true" class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <circle cx="11" cy="11" r="7" />
                            <path d="m20 20-3.5-3.5" />
                        </svg>
                    </span>
                    <h3 class="mt-4 text-base font-semibold text-ink">Tidak ada layanan yang cocok</h3>
                    <p class="mt-1 text-sm text-muted">Coba kata kunci lain seperti oli, rem, CVT, atau kelistrikan.</p>
                    <button id="reset-cari" type="button" class="btn-ghost mt-5">Reset pencarian</button>
                </div>
            </div>
        </section>

        <!-- TIPS -->
        <section id="tips" class="section-space border-b border-line bg-surface">
            <div class="container-fluent">
                <div class="reveal max-w-2xl">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--secondary-text);">Panduan Harian</p>
                    <h2 class="h2-fluent mt-2 text-ink">Tips merawat motor</h2>
                </div>

                <div class="mt-12 space-y-12">
                    <div class="reveal grid items-center gap-8 md:grid-cols-12">
                        <div class="md:col-span-7">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-sm" style="background-color: var(--primary-soft); color: var(--primary-text);">
                                    <?= renderServiceIcon('wrench') ?>
                                </span>
                                <h3 class="text-lg font-semibold text-ink">Cek harian sebelum berkendara</h3>
                            </div>
                            <ul class="mt-4 space-y-2.5 text-sm text-ink-secondary">
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--success-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Tekanan dan kondisi ban.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--success-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Rem depan dan belakang berfungsi.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--success-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Lampu utama, sein, dan lampu rem menyala.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--success-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Tidak ada tetesan oli di bawah motor.</span></li>
                            </ul>
                        </div>
                        <div class="md:col-span-5">
                            <div class="fluent-card border-l-4 bg-subtle p-5" style="border-left-color: var(--primary);">
                                <p class="font-mono text-xs font-semibold text-muted uppercase">Daftar singkat &middot; 2 menit</p>
                                <p class="mt-2 text-sm text-ink">Pemeriksaan 2 menit setiap pagi membantu mencegah gangguan mendadak di jalan dan menjaga usia pakai komponen.</p>
                            </div>
                        </div>
                    </div>

                    <div class="reveal grid items-center gap-8 md:grid-cols-12">
                        <div class="order-2 md:order-1 md:col-span-5">
                            <div class="fluent-card border-l-4 bg-subtle p-5" style="border-left-color: var(--secondary);">
                                <p class="font-mono text-xs font-semibold text-muted uppercase">Perawatan cuaca basah</p>
                                <p class="mt-2 text-sm text-ink">Air hujan mengandung zat asam dan kotoran jalan yang mempercepat korosi pada rantai, cakram, dan baut bodi bawah.</p>
                            </div>
                        </div>
                        <div class="order-1 md:order-2 md:col-span-7">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-sm" style="background-color: var(--secondary-soft); color: var(--secondary-text);">
                                    <?= renderServiceIcon('rain') ?>
                                </span>
                                <h3 class="text-lg font-semibold text-ink">Saat musim hujan</h3>
                            </div>
                            <ul class="mt-4 space-y-2.5 text-sm text-ink-secondary">
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--secondary-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Pastikan tapak ban masih dalam.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--secondary-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Cuci motor setelah menerjang genangan agar tidak berkarat.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--secondary-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Jaga jarak lebih jauh karena rem butuh waktu lebih lama.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--secondary-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Lumasi rantai kembali setelah terkena air.</span></li>
                            </ul>
                        </div>
                    </div>

                    <div class="reveal grid items-center gap-8 md:grid-cols-12">
                        <div class="md:col-span-7">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 items-center justify-center rounded-sm" style="background-color: var(--warning-soft); color: var(--warning-text);">
                                    <?= renderServiceIcon('warn') ?>
                                </span>
                                <h3 class="text-lg font-semibold text-ink">Jika motor terendam banjir</h3>
                            </div>
                            <ul class="mt-4 space-y-2.5 text-sm text-ink-secondary">
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--warning-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Jangan menyalakan mesin.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--warning-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Dorong motor ke tempat yang kering.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--warning-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Catat setinggi apa air merendam motor.</span></li>
                                <li class="flex items-start gap-2.5"><span class="mt-1" style="color: var(--warning-text);"><?= renderServiceIcon('check', 'h-4 w-4') ?></span><span>Bawa ke bengkel untuk cek oli, busi, filter, dan kelistrikan.</span></li>
                            </ul>
                        </div>
                        <div class="md:col-span-5">
                            <div class="fluent-card border-l-4 bg-subtle p-5" style="border-left-color: var(--warning);">
                                <p class="font-mono text-xs font-semibold uppercase" style="color: var(--warning-text);">Peringatan penting</p>
                                <p class="mt-2 text-sm text-ink">Menyalakan mesin saat air masih berada di ruang bakar atau knalpot berisiko menyebabkan kerusakan berat (water hammer).</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <!-- PERAWATAN -->
        <section id="rawat" class="section-space border-b border-line bg-canvas">
            <div class="container-fluent">
                <div class="reveal max-w-2xl">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Referensi Komponen</p>
                    <h2 class="h2-fluent mt-2 text-ink">Kapan motor perlu dicek?</h2>
                    <p class="mt-2 text-sm text-muted">Panduan umum. Untuk jadwal pastinya, ikuti buku servis motor Anda.</p>
                </div>

                <dl class="mt-8 grid gap-5 md:grid-cols-2">
                    <?php
                    $rawatList = [
                        ['Oli mesin', 'warna pekat, mesin terasa kasar.', 'volume, kondisi, dan kebocoran.', 'oli', 'var(--secondary-text)'],
                        ['Rem', 'berdecit atau tuas terasa dalam.', 'kampas, cakram atau tromol, minyak rem.', 'rem', 'var(--warning-text)'],
                        ['Ban', 'alur menipis, retak, atau sering kempis.', 'tekanan angin, tapak, dan pentil.', 'wheel', 'var(--primary-text)'],
                        ['Aki', 'starter lemah, lampu redup.', 'tegangan, terminal, dan pengisian.', 'aki', 'var(--purple-text)'],
                        ['Busi', 'susah hidup atau mesin tersendat.', 'kondisi elektroda dan celah.', 'bolt', 'var(--primary-text)'],
                        ['Rantai atau CVT', 'bunyi kasar, tarikan bergetar.', 'kekencangan, pelumasan, sabuk, dan roller.', 'chain', 'var(--success-text)'],
                    ];
                    foreach ($rawatList as [$komp, $tanda, $cek, $icon, $color]):
                    ?>
                        <div class="reveal fluent-card flex gap-4 p-6">
                            <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-sm bg-subtle" style="color: <?= $color ?>;">
                                <?= renderServiceIcon($icon) ?>
                            </span>
                            <div>
                                <dt class="text-base font-semibold text-ink"><?= e($komp) ?></dt>
                                <dd class="mt-2 space-y-1 text-sm text-ink-secondary">
                                    <p><strong class="font-medium text-ink">Tandanya:</strong> <?= e($tanda) ?></p>
                                    <p><strong class="font-medium text-ink">Yang dicek:</strong> <?= e($cek) ?></p>
                                </dd>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </dl>
            </div>
        </section>

        <!-- ALUR SERVIS -->
        <section id="alur" class="dark-band-ambient section-space text-[#F2F2F2]">
            <div class="container-fluent">
                <div class="reveal max-w-2xl">
                    <p class="text-xs font-medium tracking-wider text-[#5AAFF2] uppercase">Proses Kerja</p>
                    <h2 class="h2-fluent mt-2 text-[#FFFFFF]">Alur servis dalam 4 langkah</h2>
                    <p class="mt-2 text-sm text-[#CCCCCC]">Setiap tahap tercatat rapi dan bisa Anda pantau dari awal hingga nota terbit.</p>
                </div>

                <div class="relative mt-12">
                    <div class="absolute left-6 right-6 top-6 hidden h-px bg-white/15 md:block" aria-hidden="true">
                        <div class="animate-progress-sweep h-full w-full" style="background: linear-gradient(90deg, var(--primary), var(--secondary));"></div>
                    </div>
                    <ol class="relative grid gap-8 md:grid-cols-4">
                        <li class="reveal"><span class="flex h-12 w-12 items-center justify-center rounded-sm border border-white/20 bg-[#252525] font-mono text-sm font-bold text-[#5AAFF2]">01</span>
                            <h3 class="mt-5 text-base font-semibold text-[#FFFFFF]">Booking</h3>
                            <p class="mt-1.5 text-sm text-[#CCCCCC]">Login, pilih jadwal, dan tulis keluhan motor.</p>
                        </li>
                        <li class="reveal" style="--d:80ms"><span class="flex h-12 w-12 items-center justify-center rounded-sm border border-white/20 bg-[#252525] font-mono text-sm font-bold text-[#5AAFF2]">02</span>
                            <h3 class="mt-5 text-base font-semibold text-[#FFFFFF]">Antrean</h3>
                            <p class="mt-1.5 text-sm text-[#CCCCCC]">Motor Anda mendapat giliran dan mekanik.</p>
                        </li>
                        <li class="reveal" style="--d:160ms"><span class="flex h-12 w-12 items-center justify-center rounded-sm border border-white/20 bg-[#252525] font-mono text-sm font-bold text-[#4DC4C4]">03</span>
                            <h3 class="mt-5 text-base font-semibold text-[#FFFFFF]">Pengerjaan</h3>
                            <p class="mt-1.5 text-sm text-[#CCCCCC]">Pantau progres pengerjaan dari akun Anda.</p>
                        </li>
                        <li class="reveal" style="--d:240ms"><span class="flex h-12 w-12 items-center justify-center rounded-sm border border-white/20 bg-[#252525] font-mono text-sm font-bold text-[#62C462]">04</span>
                            <h3 class="mt-5 text-base font-semibold text-[#FFFFFF]">Nota digital</h3>
                            <p class="mt-1.5 text-sm text-[#CCCCCC]">Rincian jasa dan sparepart bisa dicek kapan saja.</p>
                        </li>
                    </ol>
                </div>
            </div>
        </section>

        <!-- INFO: GEJALA, PERSIAPAN & FAQ -->
        <section id="info" class="section-space border-b border-line bg-surface">
            <div class="container-fluent grid gap-12 md:grid-cols-12">
                <div class="reveal md:col-span-6">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--warning-text);">Gejala Umum</p>
                    <h2 class="h2-fluent mt-2 text-ink">Kenali gejala motor Anda</h2>
                    <div class="mt-6 border-t border-line">
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3"><span style="color: var(--warning-text);"><?= renderServiceIcon('warn', 'h-4 w-4') ?></span>Motor susah dinyalakan</span>
                                <span class="accordion-icon">+</span>
                            </summary>
                            <p class="pb-4 pl-7 text-sm text-ink-secondary">Yang biasanya diperiksa: aki, busi, dan aliran bahan bakar.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3"><span style="color: var(--warning-text);"><?= renderServiceIcon('warn', 'h-4 w-4') ?></span>Tarikan terasa berat</span>
                                <span class="accordion-icon">+</span>
                            </summary>
                            <p class="pb-4 pl-7 text-sm text-ink-secondary">Bisa terkait filter udara, busi, atau komponen CVT dan rantai.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3"><span style="color: var(--warning-text);"><?= renderServiceIcon('warn', 'h-4 w-4') ?></span>Rem kurang pakem atau berdecit</span>
                                <span class="accordion-icon">+</span>
                            </summary>
                            <p class="pb-4 pl-7 text-sm text-ink-secondary">Kampas, cakram atau tromol, dan minyak rem perlu dicek.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between gap-4 py-4 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden">
                                <span class="flex items-center gap-3"><span style="color: var(--warning-text);"><?= renderServiceIcon('warn', 'h-4 w-4') ?></span>Mesin cepat panas</span>
                                <span class="accordion-icon">+</span>
                            </summary>
                            <p class="pb-4 pl-7 text-sm text-ink-secondary">Periksa volume dan kondisi oli serta cairan pendingin.</p>
                        </details>
                    </div>
                </div>

                <div class="reveal md:col-span-6" style="--d:80ms">
                    <div class="fluent-card bg-subtle p-6">
                        <h2 class="text-lg font-semibold text-ink">Sebelum datang</h2>
                        <ul class="mt-4 space-y-3 text-sm text-ink-secondary">
                            <li class="flex items-start gap-3"><span class="mt-0.5" style="color: var(--primary-text);"><?= renderServiceIcon('doc', 'h-4 w-4') ?></span><span>Siapkan plat nomor dan tulis keluhan sejelas mungkin.</span></li>
                            <li class="flex items-start gap-3"><span class="mt-0.5" style="color: var(--primary-text);"><?= renderServiceIcon('ticket', 'h-4 w-4') ?></span><span>Bawa STNK dan buku servis bila ada.</span></li>
                            <li class="flex items-start gap-3"><span class="mt-0.5" style="color: var(--primary-text);"><?= renderServiceIcon('lock', 'h-4 w-4') ?></span><span>Keluarkan barang berharga dari bagasi motor.</span></li>
                        </ul>
                    </div>

                    <h2 class="mt-10 text-lg font-semibold text-ink">Pertanyaan umum</h2>
                    <div class="mt-4 border-t border-line">
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Apakah pelanggan harus login?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Untuk booking, riwayat, dan nota digital, ya. Cek status bisa tanpa login.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Bagaimana cara melacak motor saya?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Masukkan kode booking atau plat nomor di bagian Cek status servis.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Kapan bengkel buka?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Senin sampai Sabtu, pukul 08.00 sampai 17.00 WIB.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Kapan sebaiknya motor diservis?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Ikuti jadwal jarak atau waktu di buku servis.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Apa bedanya servis berkala dan ganti oli?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Ganti oli hanya mengganti pelumas; servis berkala memeriksa dan menyetel komponen lain.</p>
                        </details>
                        <details class="border-b border-line">
                            <summary class="flex cursor-pointer list-none items-center justify-between py-3.5 text-sm font-semibold text-ink [&::-webkit-details-marker]:hidden"><span>Apa yang perlu ditanyakan sebelum dikerjakan?</span><span class="accordion-icon">+</span></summary>
                            <p class="pb-4 text-sm text-ink-secondary">Tanyakan perkiraan biaya, lama pengerjaan, dan sparepart yang akan diganti.</p>
                        </details>
                    </div>
                </div>
            </div>
        </section>

        <!-- ULASAN -->
        <section id="ulasan" class="section-space bg-canvas">
            <div class="container-fluent">
                <div class="reveal max-w-2xl">
                    <p class="text-xs font-medium tracking-wider uppercase" style="color: var(--primary-text);">Testimoni</p>
                    <h2 class="h2-fluent mt-2 text-ink">Ulasan pelanggan terbaru</h2>
                    <p class="mt-2 text-sm text-muted">Ulasan di bawah hanya contoh tampilan, bukan ulasan asli pelanggan.</p>
                </div>

                <div class="mt-8 grid gap-5 md:grid-cols-12">
                    <figure class="reveal fluent-card fluent-card-interactive flex flex-col justify-between border-l-4 p-8 md:col-span-7" style="border-left-color: var(--primary);">
                        <div>
                            <?= renderStars(5) ?>
                            <blockquote class="mt-5 text-lg font-medium leading-relaxed text-ink">&ldquo;Contoh ulasan: pengerjaan rapi, progres bisa dipantau dari ponsel, dan rincian biaya sesuai perkiraan awal.&rdquo;</blockquote>
                        </div>
                        <figcaption class="mt-8 flex items-center gap-3 border-t border-line pt-4 text-sm text-muted">
                            <span class="flex h-8 w-8 items-center justify-center rounded-sm bg-subtle text-ink-secondary"><?= renderServiceIcon('user', 'h-4 w-4') ?></span>
                            <span class="font-medium text-ink">Servis berkala</span>
                            <span class="ml-auto font-mono text-xs">25-12-2026</span>
                        </figcaption>
                    </figure>

                    <div class="flex flex-col gap-5 md:col-span-5">
                        <figure class="reveal fluent-card fluent-card-interactive p-6" style="--d:80ms">
                            <?= renderStars(4) ?>
                            <blockquote class="mt-3 text-sm leading-relaxed text-ink-secondary">&ldquo;Contoh ulasan: antrean jelas, rem sudah pakem lagi.&rdquo;</blockquote>
                            <figcaption class="mt-4 flex items-center justify-between text-xs text-muted"><span class="font-medium text-ink">Servis rem</span><span class="font-mono">25-12-2026</span></figcaption>
                        </figure>
                        <figure class="reveal fluent-card fluent-card-interactive p-6" style="--d:160ms">
                            <?= renderStars(5) ?>
                            <blockquote class="mt-3 text-sm leading-relaxed text-ink-secondary">&ldquo;Contoh ulasan: tarikan motor terasa halus kembali.&rdquo;</blockquote>
                            <figcaption class="mt-4 flex items-center justify-between text-xs text-muted"><span class="font-medium text-ink">Servis CVT</span><span class="font-mono">25-12-2026</span></figcaption>
                        </figure>
                    </div>
                </div>
            </div>
        </section>

        <!-- AKSES & JAM OPERASIONAL -->
        <section id="jam" class="pb-16 pt-4">
            <div class="container-fluent">
                <div class="reveal dark-band-ambient grid gap-10 rounded-lg border border-white/10 p-8 text-[#F2F2F2] md:grid-cols-12 md:p-12">
                    <div class="md:col-span-7">
                        <h2 class="h2-fluent text-[#FFFFFF]">Siap servis motor Anda?</h2>
                        <p class="mt-3 max-w-md text-sm text-[#CCCCCC]">Login untuk booking jadwal servis, memantau progres pengerjaan, dan mengakses nota digital dari akun Anda.</p>
                        <div class="mt-7 flex flex-wrap gap-3">
                            <a href="frontend/user/login.php" class="btn-primary">Login untuk booking</a>
                            <a href="frontend/user/daftar.php" class="btn-ghost-dark"><?= renderServiceIcon('user', 'h-4 w-4') ?><span>Daftar pelanggan</span></a>
                            <a href="frontend/admin/login.php" class="btn-ghost-dark"><?= renderServiceIcon('lock', 'h-4 w-4') ?><span>Masuk admin</span></a>
                        </div>
                    </div>

                    <div class="flex flex-col justify-center md:col-span-5">
                        <h3 class="flex items-center gap-2 text-sm font-semibold text-[#FFFFFF]"><span class="text-[#5AAFF2]"><?= renderServiceIcon('clock', 'h-4 w-4') ?></span>Jam operasional</h3>
                        <dl class="mt-4 divide-y divide-white/15 text-sm">
                            <div class="flex justify-between gap-4 py-3">
                                <dt class="text-[#E0E0E0]">Senin sampai Sabtu</dt>
                                <dd class="font-mono text-[#FFFFFF]">08.00–17.00 WIB</dd>
                            </div>
                            <div class="flex justify-between gap-4 py-3">
                                <dt class="text-[#B8B8B8]">Minggu</dt>
                                <dd class="font-mono text-[#B8B8B8]">Tutup</dd>
                            </div>
                        </dl>
                    </div>
                </div>
            </div>
        </section>
    </main>

    <footer class="border-t border-line bg-surface py-8 text-xs text-muted">
        <div class="container-fluent flex flex-col items-start justify-between gap-4 sm:flex-row sm:items-center">
            <p>&copy; <?= date('Y') ?> <span class="font-semibold text-ink">Mekanika</span> &middot; Portal Sistem Bengkel Motor</p>
            <div class="flex flex-wrap items-center gap-5">
                <a href="#cek-status" class="hover:text-ink">Cek Status</a>
                <a href="#katalog" class="hover:text-ink">Harga</a>
                <a href="#info" class="hover:text-ink">Tanya Jawab</a>
                <a href="frontend/user/login.php" class="hover:text-ink">Portal Pelanggan</a>
            </div>
        </div>
    </footer>

    <div id="toast" role="status" aria-live="polite" class="fluent-card flex items-center gap-2.5 px-4 py-2.5 text-sm text-ink shadow-hover">
        <span class="h-2 w-2 rounded-full bg-primary"></span>
        <span id="toast-text"></span>
    </div>

    <script src="frontend/assets/js/portal.js" defer></script>
</body>

</html>