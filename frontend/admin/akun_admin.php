<?php
// frontend/admin/akun_admin.php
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
if ($adminRoleCek !== 'superadmin') {
    $_SESSION['notif_android'] = [
        'tipe'  => 'error',
        'pesan' => 'Halaman Akun & Hak Akses hanya dapat diakses oleh Super Admin.',
    ];
    header('Location: dashboard.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

require_once __DIR__ . '/../../backend/config/database.php';

function aa_e(mixed $val): string
{
    return htmlspecialchars((string) ($val ?? ''), ENT_QUOTES, 'UTF-8');
}

function aa_cari_tabel(PDO $pdo, array $kandidat): ?string
{
    foreach ($kandidat as $t) {
        try {
            $cek = $pdo->prepare(
                'SELECT TABLE_NAME FROM information_schema.tables
                 WHERE TABLE_SCHEMA = DATABASE() AND LOWER(TABLE_NAME) = LOWER(?) LIMIT 1'
            );
            $cek->execute([$t]);
            $nama = $cek->fetchColumn();
            if ($nama) {
                return (string) $nama;
            }
        } catch (PDOException) {
            // lanjut ke kandidat berikutnya
        }
    }
    return null;
}

function aa_kolom_tabel(PDO $pdo, string $tabel): array
{
    try {
        $rows = $pdo->query('SHOW COLUMNS FROM `' . str_replace('`', '``', $tabel) . '`')
            ->fetchAll(PDO::FETCH_ASSOC);
        return array_column($rows, 'Field');
    } catch (PDOException) {
        return [];
    }
}

function aa_pilih_kolom(array $cols, array $kandidat): ?string
{
    foreach ($kandidat as $k) {
        if (in_array($k, $cols, true)) {
            return $k;
        }
    }
    return null;
}

function aa_flash_set(string $tipe, string $pesan): void
{
    $_SESSION['notif_akun_admin'] = ['tipe' => $tipe, 'pesan' => $pesan];
}

function aa_normal_role(string $role): string
{
    $r = preg_replace('/[\s_-]+/', '', strtolower(trim($role)));
    return match ($r) {
        'superadmin', 'owner' => 'superadmin',
        'kasir', 'cashier'    => 'kasir',
        default               => 'admin',
    };
}

// ===== DETEKSI SKEMA TABEL =====
$tabelAdmin  = aa_cari_tabel($pdo, ['admin', 'admins', 'users_admin', 'staff']);
$admCols     = $tabelAdmin !== null ? aa_kolom_tabel($pdo, $tabelAdmin) : [];
$errorDb     = ($tabelAdmin === null || empty($admCols));
$errorDetail = '';

$admS = [
    'nama'       => aa_pilih_kolom($admCols, ['nama', 'nama_lengkap', 'name', 'fullname']),
    'username'   => aa_pilih_kolom($admCols, ['username', 'user_name', 'login']),
    'email'      => aa_pilih_kolom($admCols, ['email', 'surel']),
    'password'   => aa_pilih_kolom($admCols, ['password', 'password_hash', 'pass_hash']),
    'role'       => aa_pilih_kolom($admCols, ['role', 'level', 'jabatan', 'hak_akses']),
    'aktif'      => aa_pilih_kolom($admCols, ['is_active', 'aktif', 'status_aktif']),
    'status'     => aa_pilih_kolom($admCols, ['status']),
    'login_at'   => aa_pilih_kolom($admCols, ['last_login', 'login_terakhir', 'last_login_at']),
    'created_at' => aa_pilih_kolom($admCols, ['created_at', 'tgl_daftar']),
];

$opsiRole = [
    'superadmin' => 'Super Admin',
    'admin'      => 'Admin',
    'kasir'      => 'Kasir',
];

$adminAktifId = (int) $_SESSION['admin_id'];

// ===== HANDLE POST =====
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !$errorDb) {
    $csrf = (string) ($_POST['csrf'] ?? '');
    if (!hash_equals($_SESSION['csrf'], $csrf)) {
        aa_flash_set('error', 'Token keamanan tidak valid. Silakan muat ulang halaman.');
        header('Location: akun_admin.php');
        exit;
    }

    $aksi = (string) ($_POST['aksi'] ?? '');
    $tblQ = '`' . str_replace('`', '``', $tabelAdmin) . '`';

    try {
        if ($aksi === 'tambah' || $aksi === 'update') {
            $id       = (int) ($_POST['id'] ?? 0);
            $nama     = trim((string) ($_POST['nama'] ?? ''));
            $username = trim((string) ($_POST['username'] ?? ''));
            $email    = trim((string) ($_POST['email'] ?? ''));
            $password = (string) ($_POST['password'] ?? '');
            $role     = aa_normal_role((string) ($_POST['role'] ?? 'admin'));
            $aktif    = isset($_POST['aktif']) ? 1 : 0;

            if ($nama === '' || ($admS['username'] !== null && $username === '')) {
                aa_flash_set('error', 'Nama lengkap dan username wajib diisi.');
                header('Location: akun_admin.php');
                exit;
            }
            if ($aksi === 'tambah' && $admS['password'] !== null && strlen($password) < 6) {
                aa_flash_set('error', 'Password akun baru minimal 6 karakter.');
                header('Location: akun_admin.php');
                exit;
            }
            if ($aksi === 'update' && $id === $adminAktifId && $role !== 'superadmin') {
                aa_flash_set('error', 'Anda tidak dapat menurunkan peran akun Super Admin yang sedang dipakai.');
                header('Location: akun_admin.php');
                exit;
            }

            if ($aksi === 'tambah') {
                if ($admS['username'] !== null) {
                    $cekU = $pdo->prepare("SELECT COUNT(*) FROM $tblQ WHERE LOWER(`{$admS['username']}`) = LOWER(?)");
                    $cekU->execute([$username]);
                    if ((int) $cekU->fetchColumn() > 0) {
                        aa_flash_set('error', 'Username sudah digunakan oleh akun lain.');
                        header('Location: akun_admin.php');
                        exit;
                    }
                }

                $kol = [];
                $ph  = [];
                $val = [];

                if ($admS['nama'] !== null)     { $kol[] = "`{$admS['nama']}`";     $ph[] = '?'; $val[] = $nama; }
                if ($admS['username'] !== null) { $kol[] = "`{$admS['username']}`"; $ph[] = '?'; $val[] = $username; }
                if ($admS['email'] !== null)    { $kol[] = "`{$admS['email']}`";    $ph[] = '?'; $val[] = $email !== '' ? $email : null; }
                if ($admS['password'] !== null) {
                    $kol[] = "`{$admS['password']}`";
                    $ph[]  = '?';
                    $val[] = password_hash($password, PASSWORD_DEFAULT);
                }
                if ($admS['role'] !== null)   { $kol[] = "`{$admS['role']}`";   $ph[] = '?'; $val[] = $role; }
                if ($admS['aktif'] !== null)  { $kol[] = "`{$admS['aktif']}`";  $ph[] = '?'; $val[] = $aktif; }
                if ($admS['status'] !== null) { $kol[] = "`{$admS['status']}`"; $ph[] = '?'; $val[] = $aktif ? 'aktif' : 'nonaktif'; }

                $pdo->prepare("INSERT INTO $tblQ (" . implode(', ', $kol) . ') VALUES (' . implode(', ', $ph) . ')')
                    ->execute($val);
                aa_flash_set('ok', 'Akun admin/staf baru berhasil dibuat.');
            } else {
                if ($id <= 0) {
                    aa_flash_set('error', 'ID akun tidak valid.');
                    header('Location: akun_admin.php');
                    exit;
                }
                if ($admS['username'] !== null) {
                    $cekU = $pdo->prepare("SELECT COUNT(*) FROM $tblQ WHERE LOWER(`{$admS['username']}`) = LOWER(?) AND id <> ?");
                    $cekU->execute([$username, $id]);
                    if ((int) $cekU->fetchColumn() > 0) {
                        aa_flash_set('error', 'Username sudah digunakan oleh akun lain.');
                        header('Location: akun_admin.php');
                        exit;
                    }
                }

                $set = [];
                $val = [];
                if ($admS['nama'] !== null)     { $set[] = "`{$admS['nama']}` = ?";     $val[] = $nama; }
                if ($admS['username'] !== null) { $set[] = "`{$admS['username']}` = ?"; $val[] = $username; }
                if ($admS['email'] !== null)    { $set[] = "`{$admS['email']}` = ?";    $val[] = $email !== '' ? $email : null; }
                if ($admS['password'] !== null && $password !== '') {
                    if (strlen($password) < 6) {
                        aa_flash_set('error', 'Password baru minimal 6 karakter.');
                        header('Location: akun_admin.php');
                        exit;
                    }
                    $set[] = "`{$admS['password']}` = ?";
                    $val[] = password_hash($password, PASSWORD_DEFAULT);
                }
                if ($admS['role'] !== null)   { $set[] = "`{$admS['role']}` = ?";   $val[] = $role; }
                if ($admS['aktif'] !== null)  { $set[] = "`{$admS['aktif']}` = ?";  $val[] = $aktif; }
                if ($admS['status'] !== null) { $set[] = "`{$admS['status']}` = ?"; $val[] = $aktif ? 'aktif' : 'nonaktif'; }
                $val[] = $id;

                $pdo->prepare("UPDATE $tblQ SET " . implode(', ', $set) . ' WHERE id = ?')->execute($val);
                aa_flash_set('ok', 'Data akun & hak akses berhasil diperbarui.');
            }
        } elseif ($aksi === 'toggle') {
            $id    = (int) ($_POST['id'] ?? 0);
            $keAkt = (int) ($_POST['aktif'] ?? 1) === 1 ? 1 : 0;
            if ($id === $adminAktifId && $keAkt === 0) {
                aa_flash_set('error', 'Anda tidak dapat menonaktifkan akun sendiri.');
                header('Location: akun_admin.php');
                exit;
            }
            if ($id > 0) {
                if ($admS['aktif'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$admS['aktif']}` = ? WHERE id = ?")->execute([$keAkt, $id]);
                } elseif ($admS['status'] !== null) {
                    $pdo->prepare("UPDATE $tblQ SET `{$admS['status']}` = ? WHERE id = ?")
                        ->execute([$keAkt ? 'aktif' : 'nonaktif', $id]);
                }
                aa_flash_set('ok', $keAkt ? 'Akun diaktifkan kembali.' : 'Akun dinonaktifkan.');
            }
        } elseif ($aksi === 'hapus') {
            $id = (int) ($_POST['id'] ?? 0);
            if ($id === $adminAktifId) {
                aa_flash_set('error', 'Anda tidak dapat menghapus akun yang sedang login.');
                header('Location: akun_admin.php');
                exit;
            }
            if ($id > 0) {
                $pdo->prepare("DELETE FROM $tblQ WHERE id = ?")->execute([$id]);
                aa_flash_set('ok', 'Akun berhasil dihapus.');
            }
        }
    } catch (PDOException $ex) {
        aa_flash_set('error', 'Operasi gagal: ' . $ex->getMessage());
    }

    header('Location: akun_admin.php');
    exit;
}

// ===== AMBIL DATA AKUN & KPI =====
$kataCari   = trim((string) ($_GET['q'] ?? ''));
$roleFilter = trim((string) ($_GET['role'] ?? ''));

$kpi = ['total' => 0, 'superadmin' => 0, 'admin' => 0, 'kasir' => 0];
$daftarAkun = [];

if (!$errorDb) {
    try {
        $tblQ    = '`' . str_replace('`', '``', $tabelAdmin) . '`';
        $rowsAll = $pdo->query("SELECT * FROM $tblQ ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($rowsAll as $r) {
            $roleRaw = $admS['role'] !== null ? (string) ($r[$admS['role']] ?? 'admin') : 'admin';
            $roleNorm = aa_normal_role($roleRaw);

            $kpi['total']++;
            if (isset($kpi[$roleNorm])) {
                $kpi[$roleNorm]++;
            }

            $isAktif = true;
            if ($admS['aktif'] !== null) {
                $isAktif = (int) ($r[$admS['aktif']] ?? 1) === 1;
            } elseif ($admS['status'] !== null) {
                $st = strtolower(trim((string) ($r[$admS['status']] ?? 'aktif')));
                $isAktif = !in_array($st, ['nonaktif', 'inactive', 'blokir', 'suspended'], true);
            }

            $nama     = $admS['nama'] !== null ? (string) ($r[$admS['nama']] ?? '-') : '-';
            $username = $admS['username'] !== null ? (string) ($r[$admS['username']] ?? '-') : '-';
            $email    = $admS['email'] !== null ? (string) ($r[$admS['email']] ?? '') : '';

            if ($roleFilter !== '' && $roleNorm !== $roleFilter) {
                continue;
            }
            if ($kataCari !== '') {
                $hay = strtolower($nama . ' ' . $username . ' ' . $email . ' ' . $roleNorm);
                if (!str_contains($hay, strtolower($kataCari))) {
                    continue;
                }
            }

            $daftarAkun[] = [
                'id'       => (int) $r['id'],
                'nama'     => $nama,
                'username' => $username,
                'email'    => $email,
                'role'     => $roleNorm,
                'aktif'    => $isAktif ? 1 : 0,
                'login_at' => $admS['login_at'] !== null ? (string) ($r[$admS['login_at']] ?? '') : '',
            ];
        }
    } catch (PDOException $ex) {
        $errorDb     = true;
        $errorDetail = $ex->getMessage();
    }
}

$flash = $_SESSION['notif_akun_admin'] ?? null;
unset($_SESSION['notif_akun_admin']);

$activeMenu   = 'akun_admin';
$pageTitle    = 'Akun & Hak Akses';
$pageSubtitle = 'Kelola akun Super Admin, Admin, dan Kasir beserta matriks izin modul.';
$pageActions  = '<button type="button" id="btn-tambah-aa" class="inline-flex items-center justify-center rounded-md bg-[var(--accent)] px-3.5 py-2 text-[13px] font-semibold text-white transition-colors duration-150 hover:bg-[var(--accent-hover)]">+ Tambah Akun</button>';

require_once __DIR__ . '/partials/sidebar.php';
?>

<style>
  dialog.aa-modal {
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
  dialog.aa-modal::backdrop {
    background-color: rgba(24, 24, 27, 0.54);
  }
  body:has(dialog.aa-modal[open]) {
    overflow: hidden;
  }
</style>

<?php if ($flash): ?>
  <?php $isOk = ($flash['tipe'] ?? '') === 'ok'; ?>
  <div class="mb-5 rounded-xl border px-4 py-3 text-[13px] font-medium <?= $isOk ? 'border-emerald-200 bg-[var(--ok-bg)] text-[var(--ok-text)]' : 'border-red-200 bg-[var(--danger-bg)] text-[var(--danger-text)]' ?>">
    <?= aa_e($flash['pesan'] ?? '') ?>
  </div>
<?php endif; ?>

<?php if ($errorDb): ?>
  <div class="mb-6 rounded-xl border border-amber-200 bg-[var(--warn-bg)] px-4 py-3.5 text-[13.5px] text-[var(--warn-text)]">
    <p class="font-semibold">Tabel akun admin (<code>admin</code> / <code>admins</code>) belum ditemukan.</p>
    <?php if ($errorDetail !== ''): ?>
      <pre class="mt-2 overflow-x-auto rounded bg-black/5 p-2 text-[11.5px]"><?= aa_e($errorDetail) ?></pre>
    <?php endif; ?>
  </div>
<?php else: ?>
  <!-- ===== KPI ===== -->
  <section aria-label="Ringkasan akun" class="mb-7 grid grid-cols-2 overflow-hidden rounded-xl border border-line bg-surface lg:grid-cols-4">
    <div class="border-b border-r border-line p-4 sm:p-5 lg:border-b-0">
      <p class="text-[12px] font-medium text-muted">Total akun</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['total'] ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Staf terdaftar</p>
    </div>
    <div class="border-b border-line p-4 sm:p-5 lg:border-b-0 lg:border-r">
      <p class="text-[12px] font-medium text-muted">Super Admin</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-accent"><?= $kpi['superadmin'] ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Akses penuh sistem</p>
    </div>
    <div class="border-r border-line p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Admin</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-ink"><?= $kpi['admin'] ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Operasional &amp; katalog</p>
    </div>
    <div class="p-4 sm:p-5">
      <p class="text-[12px] font-medium text-muted">Kasir</p>
      <p class="num mt-1.5 text-[28px] font-bold leading-none text-[var(--ok-text)]"><?= $kpi['kasir'] ?></p>
      <p class="mt-1.5 text-[11.5px] text-muted">Transaksi &amp; nota</p>
    </div>
  </section>

  <!-- ===== FILTER ===== -->
  <form method="get" action="akun_admin.php" class="mb-5 flex flex-col gap-2.5 sm:flex-row sm:items-center">
    <input
      type="search"
      name="q"
      value="<?= aa_e($kataCari) ?>"
      placeholder="Cari nama, username, atau email staf"
      class="flex-1 rounded-md border border-line bg-surface px-3.5 py-2 text-[13px] text-ink focus:border-accent focus:outline-none"
    >
    <select name="role" aria-label="Filter peran" class="rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
      <option value="">Semua peran</option>
      <?php foreach ($opsiRole as $rk => $rl): ?>
        <option value="<?= aa_e($rk) ?>" <?= $roleFilter === $rk ? 'selected' : '' ?>><?= aa_e($rl) ?></option>
      <?php endforeach; ?>
    </select>
    <button type="submit" class="rounded-md bg-ink px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--ink-soft)]">Terapkan</button>
    <?php if ($kataCari !== '' || $roleFilter !== ''): ?>
      <a href="akun_admin.php" class="px-2 text-[12.5px] font-semibold text-accent hover:text-[var(--accent-hover)]">Reset</a>
    <?php endif; ?>
  </form>

  <!-- ===== TABEL AKUN ===== -->
  <section class="mb-7 overflow-hidden rounded-xl border border-line bg-surface">
    <div class="overflow-x-auto">
      <table class="w-full min-w-[780px] text-left text-[13px]">
        <thead class="border-b border-line bg-subtle text-[12px] font-semibold text-muted">
          <tr>
            <th scope="col" class="px-4 py-3">Nama &amp; Username</th>
            <th scope="col" class="px-4 py-3">Email</th>
            <th scope="col" class="px-4 py-3">Peran</th>
            <th scope="col" class="px-4 py-3">Status</th>
            <th scope="col" class="px-4 py-3 text-right">Aksi</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php foreach ($daftarAkun as $ak): ?>
            <?php
              $jsonAk = json_encode($ak, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
              $roleCls = match ($ak['role']) {
                  'superadmin' => 'bg-[var(--accent-soft)] text-[var(--accent-text)]',
                  'kasir'      => 'bg-[var(--ok-bg)] text-[var(--ok-text)]',
                  default      => 'bg-subtle text-ink',
              };
              $isSelf = ($ak['id'] === $adminAktifId);
            ?>
            <tr class="align-top transition-colors duration-150 hover:bg-[#FAF9F6]">
              <td class="px-4 py-3.5">
                <span class="font-semibold text-ink"><?= aa_e($ak['nama']) ?></span>
                <?php if ($isSelf): ?>
                  <span class="ml-1.5 rounded bg-subtle px-1.5 py-0.5 text-[10.5px] font-semibold text-muted">Anda</span>
                <?php endif; ?>
                <span class="num block text-[12px] text-muted">@<?= aa_e($ak['username']) ?></span>
              </td>
              <td class="px-4 py-3.5 text-muted"><?= $ak['email'] !== '' ? aa_e($ak['email']) : '-' ?></td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <span class="inline-flex rounded-full px-2.5 py-1 text-[11.5px] font-semibold <?= $roleCls ?>">
                  <?= aa_e($opsiRole[$ak['role']] ?? ucfirst($ak['role'])) ?>
                </span>
              </td>
              <td class="px-4 py-3.5 whitespace-nowrap">
                <?php if ($ak['aktif'] === 1): ?>
                  <span class="inline-flex rounded-full bg-[var(--ok-bg)] px-2.5 py-1 text-[11.5px] font-semibold text-[var(--ok-text)]">Aktif</span>
                <?php else: ?>
                  <span class="inline-flex rounded-full bg-subtle px-2.5 py-1 text-[11.5px] font-semibold text-muted">Nonaktif</span>
                <?php endif; ?>
              </td>
              <td class="px-4 py-3.5 text-right whitespace-nowrap">
                <div class="inline-flex items-center justify-end gap-1.5">
                  <button
                    type="button"
                    data-edit-aa
                    data-ak="<?= aa_e((string) $jsonAk) ?>"
                    class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-ink hover:border-ink"
                  >Edit</button>
                  <?php if (!$isSelf && ($admS['aktif'] !== null || $admS['status'] !== null)): ?>
                    <form method="post" action="akun_admin.php" class="inline">
                      <input type="hidden" name="csrf" value="<?= aa_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="toggle">
                      <input type="hidden" name="id" value="<?= $ak['id'] ?>">
                      <input type="hidden" name="aktif" value="<?= $ak['aktif'] === 1 ? 0 : 1 ?>">
                      <button type="submit" class="rounded-md border border-line bg-surface px-2.5 py-1.5 text-[12px] font-semibold text-muted hover:text-ink">
                        <?= $ak['aktif'] === 1 ? 'Nonaktifkan' : 'Aktifkan' ?>
                      </button>
                    </form>
                  <?php endif; ?>
                  <?php if (!$isSelf): ?>
                    <form method="post" action="akun_admin.php" class="inline" onsubmit="return confirm('Hapus akun staf ini?');">
                      <input type="hidden" name="csrf" value="<?= aa_e($_SESSION['csrf']) ?>">
                      <input type="hidden" name="aksi" value="hapus">
                      <input type="hidden" name="id" value="<?= $ak['id'] ?>">
                      <button type="submit" class="rounded-md px-2 py-1.5 text-[12px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-bg)]">Hapus</button>
                    </form>
                  <?php endif; ?>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- ===== MATRIKS HAK AKSES ===== -->
  <section class="overflow-hidden rounded-xl border border-line bg-surface">
    <div class="border-b border-line px-5 py-3.5">
      <h2 class="font-display text-[15px] font-bold text-ink">Matriks Hak Akses Peran</h2>
      <p class="text-[12px] text-muted">Ringkasan modul yang dapat diakses oleh masing-masing role</p>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full min-w-[640px] text-left text-[12.5px]">
        <thead class="border-b border-line bg-subtle text-[11.5px] font-semibold text-muted">
          <tr>
            <th scope="col" class="px-4 py-2.5">Modul / Halaman</th>
            <th scope="col" class="px-4 py-2.5 text-center">Kasir</th>
            <th scope="col" class="px-4 py-2.5 text-center">Admin</th>
            <th scope="col" class="px-4 py-2.5 text-center">Super Admin</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-line">
          <?php
            $matriks = [
                ['Dashboard & Kasir / Pembayaran', true, true, true],
                ['Pengeluaran, Layanan, Mutasi Stok, Supplier', false, true, true],
                ['Pengingat Servis, Ulasan, Mekanik, Laporan', false, true, true],
                ['Akun & Hak Akses (akun_admin.php)', false, false, true],
            ];
          ?>
          <?php foreach ($matriks as [$modul, $k, $a, $s]): ?>
            <tr>
              <td class="px-4 py-2.5 font-medium text-ink"><?= aa_e($modul) ?></td>
              <td class="px-4 py-2.5 text-center"><?= $k ? '<span class="text-[var(--ok-text)] font-bold">Ya</span>' : '<span class="text-muted">-</span>' ?></td>
              <td class="px-4 py-2.5 text-center"><?= $a ? '<span class="text-[var(--ok-text)] font-bold">Ya</span>' : '<span class="text-muted">-</span>' ?></td>
              <td class="px-4 py-2.5 text-center"><?= $s ? '<span class="text-[var(--ok-text)] font-bold">Ya</span>' : '<span class="text-muted">-</span>' ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </section>

  <!-- MODAL FORM -->
  <dialog id="modal-akun" class="aa-modal" aria-labelledby="aa-judul">
    <form method="post" action="akun_admin.php">
      <input type="hidden" name="csrf" value="<?= aa_e($_SESSION['csrf']) ?>">
      <input type="hidden" name="aksi" id="aa-aksi" value="tambah">
      <input type="hidden" name="id" id="aa-id" value="">

      <div class="mb-4 flex items-start justify-between gap-3 border-b border-line pb-3">
        <h2 id="aa-judul" class="font-display text-[19px] font-bold text-ink">Tambah Akun Staf</h2>
        <button type="button" id="btn-tutup-aa" class="text-[12.5px] font-semibold text-muted hover:text-ink">Tutup</button>
      </div>

      <div class="space-y-3.5">
        <div>
          <label for="aa-nama" class="mb-1 block text-[12.5px] font-semibold text-ink">Nama lengkap</label>
          <input id="aa-nama" name="nama" type="text" required maxlength="120" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div class="grid grid-cols-2 gap-3">
          <div>
            <label for="aa-username" class="mb-1 block text-[12.5px] font-semibold text-ink">Username</label>
            <input id="aa-username" name="username" type="text" required maxlength="60" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
          </div>
          <div>
            <label for="aa-role" class="mb-1 block text-[12.5px] font-semibold text-ink">Hak akses / peran</label>
            <select id="aa-role" name="role" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
              <?php foreach ($opsiRole as $rk => $rl): ?>
                <option value="<?= aa_e($rk) ?>"><?= aa_e($rl) ?></option>
              <?php endforeach; ?>
            </select>
          </div>
        </div>

        <div>
          <label for="aa-email" class="mb-1 block text-[12.5px] font-semibold text-ink">Email (opsional)</label>
          <input id="aa-email" name="email" type="email" maxlength="120" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <div>
          <label id="aa-pass-label" for="aa-password" class="mb-1 block text-[12.5px] font-semibold text-ink">Password</label>
          <input id="aa-password" name="password" type="password" minlength="6" autocomplete="new-password" placeholder="Minimal 6 karakter" class="w-full rounded-md border border-line bg-surface px-3 py-2 text-[13px] text-ink focus:border-accent focus:outline-none">
        </div>

        <label class="inline-flex items-center gap-2 text-[13px] font-medium text-ink">
          <input id="aa-aktif" name="aktif" type="checkbox" value="1" checked class="h-4 w-4 rounded border-line accent-[var(--accent)]">
          <span>Akun aktif (dapat login)</span>
        </label>
      </div>

      <div class="mt-6 flex justify-end gap-2 border-t border-line pt-4">
        <button type="button" id="btn-batal-aa" class="rounded-md border border-line bg-surface px-4 py-2 text-[13px] font-semibold text-ink hover:border-ink">Batal</button>
        <button type="submit" class="rounded-md bg-[var(--accent)] px-4 py-2 text-[13px] font-semibold text-white hover:bg-[var(--accent-hover)]">Simpan Akun</button>
      </div>
    </form>
  </dialog>

  <script>
    (() => {
      const dlg = document.getElementById('modal-akun');
      const passInp = document.getElementById('aa-password');
      const passLbl = document.getElementById('aa-pass-label');

      document.getElementById('btn-tambah-aa')?.addEventListener('click', () => {
        document.getElementById('aa-judul').textContent = 'Tambah Akun Staf';
        document.getElementById('aa-aksi').value = 'tambah';
        document.getElementById('aa-id').value = '';
        document.getElementById('aa-nama').value = '';
        document.getElementById('aa-username').value = '';
        document.getElementById('aa-role').value = 'admin';
        document.getElementById('aa-email').value = '';
        passInp.value = '';
        passInp.required = true;
        passLbl.textContent = 'Password';
        document.getElementById('aa-aktif').checked = true;
        dlg.showModal();
      });

      document.getElementById('btn-tutup-aa')?.addEventListener('click', () => dlg.close());
      document.getElementById('btn-batal-aa')?.addEventListener('click', () => dlg.close());

      document.addEventListener('click', ev => {
        const btn = ev.target.closest('[data-edit-aa]');
        if (!btn) return;
        let d = null;
        try { d = JSON.parse(btn.dataset.ak); } catch { return; }
        document.getElementById('aa-judul').textContent = 'Edit Akun & Hak Akses';
        document.getElementById('aa-aksi').value = 'update';
        document.getElementById('aa-id').value = d.id;
        document.getElementById('aa-nama').value = d.nama || '';
        document.getElementById('aa-username').value = d.username || '';
        document.getElementById('aa-role').value = d.role || 'admin';
        document.getElementById('aa-email').value = d.email || '';
        passInp.value = '';
        passInp.required = false;
        passLbl.textContent = 'Password baru (kosongkan jika tidak diubah)';
        document.getElementById('aa-aktif').checked = Number(d.aktif) === 1;
        dlg.showModal();
      });

      dlg?.addEventListener('mousedown', ev => {
        if (ev.target !== dlg) return;
        const r = dlg.getBoundingClientRect();
        if (ev.clientX < r.left || ev.clientX > r.right || ev.clientY < r.top || ev.clientY > r.bottom) dlg.close();
      });
    })();
  </script>
<?php endif; ?>

<?php require_once __DIR__ . '/partials/footer.php'; ?>