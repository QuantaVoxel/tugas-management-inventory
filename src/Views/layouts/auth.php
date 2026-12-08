<?php

declare(strict_types=1);

/**
 * Layout Autentikasi (2 Panel Responsif di Latar Gelap #18181A) & Halaman Error Terpusat.
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var \Venom\AldoInventoryManagement\Config\AppConfig|null $appConfig
 * @var list<array{type: string, message: string}> $flashMessages
 * @var string|null $title
 * @var string|null $pageTitle
 * @var string|null $content
 * @var bool|null $showAuthBrandPanel
 */

$resolvedAppName = $appConfig?->name ?? 'Sistem Manajemen Inventaris Barang';
$resolvedPageTitle = $pageTitle ?? $title ?? 'Masuk ke Sistem';
$rawContent = (string) ($content ?? '');
$isCenteredMode = (($showAuthBrandPanel ?? true) === false)
    || str_contains($rawContent, 'data-layout-mode="centered"');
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

    <main id="main-content" class="auth-shell" tabindex="-1">
        <?php if ($isCenteredMode): ?>
            <?= $rawContent ?>
        <?php else: ?>
            <div class="auth-card">
                <section class="auth-brand-panel" aria-label="Identitas Sistem">
                    <div class="auth-brand-top">
                        <div class="auth-brand-logo">
                            <span class="brand-mark" aria-hidden="true">
                                <?= icon('package', 18) ?>
                            </span>
                            <div class="brand-text-wrap">
                                <span class="brand-name">AldoInv</span>
                                <span class="brand-sub">Inventaris &amp; Aset</span>
                            </div>
                        </div>

                        <div>
                            <h1 class="auth-brand-title"><?= e($resolvedAppName) ?></h1>
                            <p class="auth-brand-desc">
                                Pencatatan aset kantor, stok gudang, barang masuk, dan barang keluar teraudit secara real-time.
                            </p>
                        </div>

                        <ul class="auth-brand-list">
                            <li>
                                <span class="auth-brand-dot" aria-hidden="true"></span>
                                <span>Transaksi mutasi stok atomik &amp; anti-minus</span>
                            </li>
                            <li>
                                <span class="auth-brand-dot" aria-hidden="true"></span>
                                <span>Kontrol akses 3 peran: Admin, Staff Gudang, Pimpinan</span>
                            </li>
                            <li>
                                <span class="auth-brand-dot" aria-hidden="true"></span>
                                <span>Riwayat mutasi, status stok kritis, &amp; cetak bukti</span>
                            </li>
                        </ul>
                    </div>

                    <div class="auth-brand-foot">
                        Operasional Internal Gudang &amp; Aset Kantor
                    </div>
                </section>

                <section class="auth-form-panel">
                    <?= $view->partial('partials/flash', [
                        'flashMessages' => $flashMessages ?? [],
                    ]) ?>

                    <?= $rawContent ?>
                </section>
            </div>
        <?php endif; ?>
    </main>

    <script src="/assets/js/app.js" defer></script>
</body>
</html>
