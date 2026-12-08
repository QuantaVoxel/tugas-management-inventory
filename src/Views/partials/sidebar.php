<?php

declare(strict_types=1);

/**
 * Sidebar Navigasi Dinamis 3 Peran + Kartu Status Operasional + Footer Profil & Logout.
 *
 * @var \Venom\AldoInventoryManagement\Config\AppConfig|null $appConfig
 * @var \Venom\AldoInventoryManagement\Config\DatabaseConfig|null $databaseConfig
 * @var \Venom\AldoInventoryManagement\Core\AuthUser|null $authUser
 * @var string|null $currentPath
 * @var string|null $activeMenu
 * @var int|null $criticalStockCount
 */

$resolvedUser = $authUser ?? auth_user();
$resolvedActiveMenu = is_string($activeMenu ?? null) ? trim($activeMenu) : '';

$rawPath = is_string($currentPath ?? null) && $currentPath !== ''
    ? $currentPath
    : (parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH) ?: '/');
$normalizedPath = '/' . trim((string) $rawPath, '/');
if ($normalizedPath === '') {
    $normalizedPath = '/';
}

$isActive = static function (string $menuKey, string ...$prefixes) use ($normalizedPath, $resolvedActiveMenu): bool {
    if ($resolvedActiveMenu !== '') {
        return $resolvedActiveMenu === $menuKey;
    }

    foreach ($prefixes as $prefix) {
        if ($prefix === '/' && $normalizedPath === '/') {
            return true;
        }
        if ($prefix !== '/' && ($normalizedPath === $prefix || str_starts_with($normalizedPath, $prefix . '/'))) {
            return true;
        }
    }

    return false;
};

$roleSummaryLabel = match ($resolvedUser?->roleKode) {
    'admin' => 'Admin — Akses Penuh',
    'staff_gudang' => 'Staff Gudang — Operasional',
    'pimpinan' => 'Pimpinan — Mode Baca-Saja',
    default => $resolvedUser?->roleNama ?? 'Pengguna',
};

$driverLabel = ($databaseConfig?->isMysql() ?? false) ? 'MySQL' : 'PostgreSQL';
$envCode = strtoupper($appConfig?->env ?? 'local');
$isProduction = $appConfig?->isProduction() ?? false;
$criticalCount = is_int($criticalStockCount ?? null) ? max(0, $criticalStockCount) : null;

$mainNavItems = [
    [
        'label' => 'Dashboard',
        'route' => 'dashboard.index',
        'icon' => 'dashboard',
        'active' => $isActive('dashboard', '/', '/dashboard'),
        'visible' => $resolvedUser === null || can('dashboard.view'),
    ],
    [
        'label' => 'Barang & Aset',
        'route' => 'barang.index',
        'icon' => 'box',
        'active' => $isActive('barang', '/barang'),
        'visible' => $resolvedUser === null || can('barang.view'),
    ],
    [
        'label' => 'Kategori Barang',
        'route' => 'kategori.index',
        'icon' => 'grid',
        'active' => $isActive('kategori', '/kategori'),
        'visible' => $resolvedUser === null || can('kategori.view'),
    ],
    [
        'label' => 'Lokasi Penyimpanan',
        'route' => 'lokasi.index',
        'icon' => 'map-pin',
        'active' => $isActive('lokasi', '/lokasi'),
        'visible' => $resolvedUser === null || can('lokasi.view'),
    ],
    [
        'label' => 'Pemasok',
        'route' => 'pemasok.index',
        'icon' => 'truck',
        'active' => $isActive('pemasok', '/pemasok'),
        'visible' => $resolvedUser === null || can('pemasok.view'),
    ],
    [
        'label' => 'Barang Masuk',
        'route' => 'barang_masuk.index',
        'icon' => 'arrow-down-circle',
        'active' => $isActive('barang_masuk', '/barang-masuk'),
        'visible' => $resolvedUser === null || can('barang_masuk.view'),
    ],
    [
        'label' => 'Barang Keluar',
        'route' => 'barang_keluar.index',
        'icon' => 'arrow-up-circle',
        'active' => $isActive('barang_keluar', '/barang-keluar'),
        'visible' => $resolvedUser === null || can('barang_keluar.view'),
    ],
    [
        'label' => 'Laporan',
        'route' => 'laporan.mutasi',
        'icon' => 'bar-chart',
        'active' => $isActive('laporan', '/laporan'),
        'visible' => $resolvedUser === null || can('laporan.operational'),
    ],
];

$settingNavItems = [
    [
        'label' => 'Pengguna & Peran',
        'route' => 'users.index',
        'icon' => 'users',
        'active' => $isActive('users', '/users'),
        'visible' => $resolvedUser !== null && can('users.manage'),
    ],
    [
        'label' => 'Profil & Keluar',
        'route' => 'profile.show',
        'icon' => 'settings',
        'active' => $isActive('profile', '/profil'),
        'visible' => $resolvedUser === null || can('profile.view'),
    ],
];
?>
<aside id="app-sidebar" class="sidebar" aria-label="Navigasi Utama">
    <div class="sidebar-header">
        <a href="<?= e(route('dashboard.index')) ?>" class="brand-link" title="Dashboard AldoInv">
            <span class="brand-mark" aria-hidden="true">
                <?= icon('package', 18) ?>
            </span>
            <span class="brand-text-wrap">
                <span class="brand-name">AldoInv</span>
                <span class="brand-sub">Inventaris Barang</span>
            </span>
        </a>

        <button
            type="button"
            class="sidebar-toggle"
            data-sidebar-collapse
            aria-label="Ciutkan menu samping"
            aria-expanded="true"
            title="Ciutkan / bentangkan sidebar"
        >
            <?= icon('chevron-left', 16) ?>
        </button>

        <button
            type="button"
            class="sidebar-close-btn"
            data-sidebar-close
            aria-label="Tutup menu navigasi"
        >
            <?= icon('x', 18) ?>
        </button>
    </div>

    <nav class="sidebar-nav" aria-label="Menu Modul Inventaris">
        <div class="nav-group">
            <div class="nav-group-label">Menu Utama</div>
            <?php foreach ($mainNavItems as $item): ?>
                <?php if (!$item['visible']) {
                    continue;
                } ?>
                <a
                    href="<?= e(route($item['route'])) ?>"
                    class="nav-item<?= $item['active'] ? ' is-active' : '' ?>"
                    <?= $item['active'] ? 'aria-current="page"' : '' ?>
                    title="<?= e($item['label']) ?>"
                >
                    <span class="nav-icon"><?= icon($item['icon'], 18) ?></span>
                    <span class="nav-label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>

        <div class="nav-group">
            <div class="nav-group-label">Pengaturan</div>
            <?php foreach ($settingNavItems as $item): ?>
                <?php if (!$item['visible']) {
                    continue;
                } ?>
                <a
                    href="<?= e(route($item['route'])) ?>"
                    class="nav-item<?= $item['active'] ? ' is-active' : '' ?>"
                    <?= $item['active'] ? 'aria-current="page"' : '' ?>
                    title="<?= e($item['label']) ?>"
                >
                    <span class="nav-icon"><?= icon($item['icon'], 18) ?></span>
                    <span class="nav-label"><?= e($item['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </nav>

    <div class="sidebar-status-card" aria-label="Status Operasional Sistem">
        <div class="sidebar-status-row">
            <span class="role-pill-dark">
                <?= icon('shield', 12) ?>
                <span><?= e($roleSummaryLabel) ?></span>
            </span>
        </div>

        <div class="sidebar-status-meta">
            <span>DB: <strong><?= e($driverLabel) ?></strong></span>
            <?php if (!$isProduction): ?>
                <span class="env-pill-dark"><?= e($envCode) ?></span>
            <?php endif; ?>
        </div>

        <a
            href="<?= e(route('barang.index', [], ['status_stok' => 'kritis'])) ?>"
            class="sidebar-critical-link<?= ($criticalCount !== null && $criticalCount > 0) ? ' has-critical' : '' ?>"
        >
            <span class="sidebar-critical-left">
                <span class="sidebar-critical-icon" aria-hidden="true">
                    <?= icon('alert-triangle', 14) ?>
                </span>
                <?php if ($criticalCount === null): ?>
                    <span>Pantau Stok Kritis</span>
                <?php elseif ($criticalCount > 0): ?>
                    <span class="tabular-nums"><?= e((string) $criticalCount) ?> Item Stok Kritis</span>
                <?php else: ?>
                    <span>Semua Stok Aman</span>
                <?php endif; ?>
            </span>
            <?= icon('arrow-up-right', 14) ?>
        </a>
    </div>

    <div class="sidebar-footer">
        <a href="<?= e(route('profile.show')) ?>" class="user-mini" title="Lihat profil akun">
            <span class="user-avatar" aria-hidden="true">
                <?= e($resolvedUser?->initials() ?? 'U') ?>
            </span>
            <span class="user-meta">
                <span class="user-name"><?= e($resolvedUser?->namaLengkap ?? 'Pengguna') ?></span>
                <span class="user-role-text"><?= e($resolvedUser?->roleNama ?? 'Terautentikasi') ?></span>
            </span>
        </a>

        <form method="POST" action="<?= e(route('auth.logout')) ?>" class="logout-form" data-allow-resubmit="true">
            <?= csrf_field() ?>
            <button type="submit" class="btn-logout" title="Keluar" aria-label="Keluar dari sistem">
                <?= icon('log-out', 16) ?>
            </button>
        </form>
    </div>
</aside>
