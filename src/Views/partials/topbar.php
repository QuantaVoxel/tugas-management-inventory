<?php

declare(strict_types=1);

/**
 * Topbar Workspace (Trigger Mobile Drawer, Breadcrumb, Judul Halaman, Pencarian Cepat, & CTA).
 *
 * @var string $pageTitle
 * @var list<array{label: string, url?: string}>|null $breadcrumbs
 * @var bool|null $showTopbarSearch
 * @var string|null $searchQuery
 * @var int|null $criticalStockCount
 * @var list<array{
 *     label: string,
 *     url: string,
 *     variant?: string,
 *     icon?: string,
 *     permission?: string|list<string>
 * }>|null $topbarActions
 */

$resolvedBreadcrumbs = is_array($breadcrumbs ?? null) ? $breadcrumbs : [];
$shouldShowSearch = ($showTopbarSearch ?? true) === true;
$resolvedSearchQuery = is_string($searchQuery ?? null) ? $searchQuery : '';
$criticalCount = is_int($criticalStockCount ?? null) ? max(0, $criticalStockCount) : 0;
$actions = is_array($topbarActions ?? null) ? $topbarActions : [];
?>
<header class="topbar">
    <div class="topbar-left">
        <button
            type="button"
            class="sidebar-mobile-trigger"
            data-sidebar-open
            aria-label="Buka menu navigasi"
            aria-controls="app-sidebar"
            aria-expanded="false"
        >
            <?= icon('menu', 18) ?>
        </button>

        <div class="topbar-heading">
            <?php if ($resolvedBreadcrumbs !== []): ?>
                <nav class="breadcrumb" aria-label="Jejak halaman">
                    <?php foreach ($resolvedBreadcrumbs as $index => $crumb): ?>
                        <?php if ($index > 0): ?>
                            <span aria-hidden="true">/</span>
                        <?php endif; ?>
                        <?php if (isset($crumb['url']) && is_string($crumb['url']) && $crumb['url'] !== ''): ?>
                            <a href="<?= e($crumb['url']) ?>"><?= e($crumb['label']) ?></a>
                        <?php else: ?>
                            <span><?= e($crumb['label']) ?></span>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </nav>
            <?php endif; ?>

            <h1 class="page-title"><?= e($pageTitle) ?></h1>
        </div>
    </div>

    <div class="topbar-right">
        <?php if ($shouldShowSearch): ?>
            <form method="GET" action="<?= e(route('barang.index')) ?>" class="topbar-search" role="search">
                <label for="topbar-quick-search" class="sr-only">Cari SKU atau nama barang</label>
                <span class="topbar-search-icon" aria-hidden="true">
                    <?= icon('search', 16) ?>
                </span>
                <input
                    id="topbar-quick-search"
                    type="search"
                    name="q"
                    value="<?= e($resolvedSearchQuery) ?>"
                    class="form-control form-control--search"
                    placeholder="Cari SKU atau nama barang..."
                >
            </form>
        <?php endif; ?>

        <a
            href="<?= e(route('barang.index', [], ['status_stok' => 'kritis'])) ?>"
            class="topbar-bell"
            title="<?= $criticalCount > 0 ? e((string) $criticalCount . ' barang stok kritis') : 'Lihat status stok kritis' ?>"
            aria-label="<?= $criticalCount > 0 ? e((string) $criticalCount . ' barang stok menipis atau habis') : 'Pantau stok kritis' ?>"
        >
            <?= icon('bell', 18) ?>
            <?php if ($criticalCount > 0): ?>
                <span class="bell-dot" aria-hidden="true"></span>
            <?php endif; ?>
        </a>

        <?php if ($actions !== []): ?>
            <div class="topbar-actions">
                <?php foreach ($actions as $action): ?>
                    <?php
                    $perm = $action['permission'] ?? null;
                    if (is_string($perm) && $perm !== '' && !can($perm)) {
                        continue;
                    }
                    if (is_array($perm) && $perm !== [] && !can(...$perm)) {
                        continue;
                    }
                    $variant = $action['variant'] ?? 'dark';
                    $btnClass = match ($variant) {
                        'outline' => 'btn btn--outline',
                        'danger' => 'btn btn--danger',
                        'danger-outline' => 'btn btn--danger-outline',
                        default => 'btn btn--dark',
                    };
                    $iconName = is_string($action['icon'] ?? null) ? $action['icon'] : '';
                    ?>
                    <a href="<?= e($action['url']) ?>" class="<?= e($btnClass) ?>">
                        <?php if ($iconName !== ''): ?>
                            <?= icon($iconName, 16) ?>
                        <?php endif; ?>
                        <span><?= e($action['label']) ?></span>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</header>
