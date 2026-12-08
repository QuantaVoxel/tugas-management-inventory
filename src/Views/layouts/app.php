<?php

declare(strict_types=1);

/**
 * Layout Aplikasi Utama (Dark Sidebar Frame + Light Workspace Canvas).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var \Venom\AldoInventoryManagement\Config\AppConfig|null $appConfig
 * @var \Venom\AldoInventoryManagement\Config\DatabaseConfig|null $databaseConfig
 * @var \Venom\AldoInventoryManagement\Core\AuthUser|null $authUser
 * @var list<array{type: string, message: string}> $flashMessages
 * @var string|null $title
 * @var string|null $pageTitle
 * @var string|null $content
 * @var list<string>|null $extraScripts
 */

$resolvedAppName = $appConfig?->name ?? 'Sistem Manajemen Inventaris Barang';
$resolvedPageTitle = $pageTitle ?? $title ?? 'Dashboard';
$resolvedScripts = is_array($extraScripts ?? null) ? $extraScripts : [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($resolvedPageTitle) ?> — <?= e($resolvedAppName) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body>
    <a href="#main-content" class="skip-link">Lewati ke konten utama</a>

    <div class="app-shell" data-app-shell>
        <?= $view->partial('partials/sidebar', [
            'appConfig' => $appConfig ?? null,
            'databaseConfig' => $databaseConfig ?? null,
            'authUser' => $authUser ?? null,
            'currentPath' => $currentPath ?? null,
            'activeMenu' => $activeMenu ?? null,
            'criticalStockCount' => $criticalStockCount ?? null,
        ]) ?>

        <div class="sidebar-backdrop" data-sidebar-backdrop hidden></div>

        <div class="workspace">
            <?= $view->partial('partials/topbar', [
                'pageTitle' => $resolvedPageTitle,
                'breadcrumbs' => $breadcrumbs ?? [],
                'showTopbarSearch' => $showTopbarSearch ?? true,
                'searchQuery' => $searchQuery ?? '',
                'criticalStockCount' => $criticalStockCount ?? null,
                'topbarActions' => $topbarActions ?? [],
                'authUser' => $authUser ?? null,
            ]) ?>

            <main id="main-content" class="main-content" tabindex="-1">
                <?= $view->partial('partials/flash', [
                    'flashMessages' => $flashMessages ?? [],
                ]) ?>

                <?= $content ?? '' ?>
            </main>
        </div>
    </div>

    <script src="/assets/js/app.js" defer></script>
    <?php foreach ($resolvedScripts as $scriptPath): ?>
        <?php if (is_string($scriptPath) && str_starts_with($scriptPath, '/assets/js/')): ?>
            <script src="<?= e($scriptPath) ?>" defer></script>
        <?php endif; ?>
    <?php endforeach; ?>
</body>
</html>
