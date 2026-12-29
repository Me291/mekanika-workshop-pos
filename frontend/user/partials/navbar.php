<?php
// frontend/user/partials/navbar.php
declare(strict_types=1);

$currentPage = basename((string) ($_SERVER['PHP_SELF'] ?? 'dashboard.php'));
$namaBengkel = (string) ($cfgBengkel['nama_bengkel'] ?? 'Mekanika');
$inisialBrand = (string) ($inisial ?? strtoupper(mb_substr($namaBengkel, 0, 1) ?: 'M'));
$jmlNotif = (int) ($jumlahNotif ?? 0);
$notifHref = $currentPage === 'dashboard.php' ? '#notifikasi' : 'dashboard.php#notifikasi';
$logoutHref = (string) ($logoutUrl ?? '../../backend/user/auth.php?aksi=logout');

$navItems = [
  'dashboard.php' => ['label' => 'Dashboard', 'icon' => 'home'],
  'booking.php'   => ['label' => 'Booking',   'icon' => 'calendar'],
  'riwayat.php'   => ['label' => 'Riwayat',   'icon' => 'receipt'],
  'nota.php'      => ['label' => 'Nota',      'icon' => 'wallet'],
  'profil.php'    => ['label' => 'Profil',    'icon' => 'user'],
];

if (!function_exists('navbar_e')) {
  function navbar_e(?string $value): string
  {
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
  }
}
?>
<!-- Scroll Progress Indicator -->
<div id="progres" class="tanpa-cetak fixed inset-x-0 top-0 h-[2px] origin-left scale-x-0" style="z-index: calc(var(--z-nav) + 1); background: linear-gradient(90deg, var(--primary), var(--secondary));" aria-hidden="true"></div>

<!-- STICKY ACRYLIC NAVBAR (z-index: 100) -->
<header class="acrylic-nav tanpa-cetak fixed inset-x-0 top-0" style="z-index: var(--z-nav);">
  <div class="container-fluent flex h-16 items-center justify-between gap-4">
    <a href="dashboard.php" class="flex shrink-0 items-center gap-2.5">
      <span class="flex h-8 w-8 items-center justify-center rounded-sm bg-primary text-sm font-bold text-white"><?= navbar_e($inisialBrand) ?></span>
      <span class="text-base font-bold tracking-tight text-ink"><?= navbar_e($namaBengkel) ?></span>
    </a>

    <nav class="hidden items-center gap-5 lg:flex" aria-label="Menu utama">
      <?php foreach ($navItems as $file => $meta): ?>
        <?php $isActive = $currentPage === $file; ?>
        <a href="<?= navbar_e($file) ?>" class="nav-link <?= $isActive ? 'aktif active' : '' ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
          <?= navbar_e($meta['label']) ?>
        </a>
      <?php endforeach; ?>
    </nav>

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

      <a href="<?= navbar_e($notifHref) ?>" class="relative inline-flex h-9 w-9 items-center justify-center rounded-sm border border-line bg-surface text-ink-secondary transition-colors hover:border-line-strong hover:bg-subtle hover:text-ink" aria-label="<?= $jmlNotif ?> notifikasi belum dibaca">
        <?php if (function_exists('ikon')): ?>
          <?= ikon('bell') ?>
        <?php else: ?>
          <svg aria-hidden="true" class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M6 9a6 6 0 0 1 12 0c0 7 3 7 3 9H3c0-2 3-2 3-9M10 21h4" />
          </svg>
        <?php endif; ?>
        <?php if ($jmlNotif > 0): ?>
          <span id="badge-notif" class="absolute -right-1.5 -top-1.5 inline-flex h-4 min-w-[16px] items-center justify-center rounded-full px-1 font-mono text-[10px] font-bold text-white" style="background-color: var(--danger);"><?= $jmlNotif ?></span>
        <?php endif; ?>
      </a>

      <a href="<?= navbar_e($logoutHref) ?>" class="btn-ghost px-3 py-1.5 text-xs" aria-label="Keluar">
        <?php if (function_exists('ikon')): ?>
          <?= ikon('logout', 'h-3.5 w-3.5') ?>
        <?php else: ?>
          <svg aria-hidden="true" class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
            <path d="M10 4H4v16h6M15 8l4 4-4 4M19 12H9" />
          </svg>
        <?php endif; ?>
        <span class="hidden sm:inline">Keluar</span>
      </a>
    </div>
  </div>
</header>

<!-- Mobile Bottom Navigation (Acrylic, z-index: 100) -->
<nav class="acrylic-nav tanpa-cetak fixed inset-x-0 bottom-0 grid grid-cols-5 border-b-0 border-t border-line py-2 lg:hidden" style="z-index: var(--z-nav); padding-bottom: calc(0.5rem + env(safe-area-inset-bottom));" aria-label="Menu bawah">
  <?php foreach ($navItems as $file => $meta): ?>
    <?php $isActive = $currentPage === $file; ?>
    <a href="<?= navbar_e($file) ?>" class="bottom-link <?= $isActive ? 'aktif active' : '' ?> flex flex-col items-center gap-0.5 text-[11px] <?= $isActive ? 'font-semibold text-primary' : 'text-muted' ?>" <?= $isActive ? 'aria-current="page"' : '' ?>>
      <?php if (function_exists('ikon')): ?>
        <?= ikon($meta['icon']) ?>
      <?php endif; ?>
      <span><?= navbar_e($meta['label']) ?></span>
    </a>
  <?php endforeach; ?>
</nav>