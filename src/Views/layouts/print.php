<?php

declare(strict_types=1);

/**
 * Layout Cetak Bersih Putih Murni (Tanpa Sidebar/Topbar, dengan Kop Dokumen & Tanda Tangan).
 *
 * @var \Venom\AldoInventoryManagement\Config\AppConfig|null $appConfig
 * @var \Venom\AldoInventoryManagement\Core\AuthUser|null $authUser
 * @var string|null $title
 * @var string|null $printTitle
 * @var string|null $printSubtitle
 * @var string|null $documentCode
 * @var string|null $printedAt
 * @var string|null $backUrl
 * @var bool|null $showSignatures
 * @var list<array{role: string, name?: string}>|null $signatures
 * @var string|null $content
 */

$resolvedAppName = $appConfig?->name ?? 'Sistem Manajemen Inventaris Barang';
$resolvedTitle = $printTitle ?? $title ?? 'Dokumen Cetak Inventaris';
$resolvedSubtitle = $printSubtitle ?? null;
$resolvedBackUrl = $backUrl ?? route('dashboard.index');
$resolvedPrintedAt = $printedAt ?? date('d/m/Y H:i');
$printerName = $authUser?->namaLengkap ?? 'Pengguna Sistem';
$resolvedSignatures = is_array($signatures ?? null)
    ? $signatures
    : [
        ['role' => 'Petugas Gudang', 'name' => $printerName],
        ['role' => 'Mengetahui / Penerima', 'name' => ''],
    ];
$shouldShowSignatures = ($showSignatures ?? true) && $resolvedSignatures !== [];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($resolvedTitle) ?> — <?= e($resolvedAppName) ?></title>
    <link rel="stylesheet" href="/assets/css/app.css">
</head>
<body class="print-body">
    <a href="#main-content" class="skip-link no-print">Lewati ke konten dokumen</a>

    <div class="print-shell">
        <div class="print-toolbar no-print">
            <a href="<?= e($resolvedBackUrl) ?>" class="btn btn--outline">
                <?= icon('chevron-left', 16) ?>
                <span>Kembali</span>
            </a>

            <button type="button" class="btn btn--dark" data-print-trigger>
                <?= icon('printer', 16) ?>
                <span>Cetak / Simpan PDF</span>
            </button>
        </div>

        <main id="main-content" class="print-document" tabindex="-1">
            <header class="print-header">
                <div>
                    <p class="print-brand"><?= e($resolvedAppName) ?></p>
                    <h1 class="print-title"><?= e($resolvedTitle) ?></h1>
                    <?php if (is_string($resolvedSubtitle) && $resolvedSubtitle !== ''): ?>
                        <p class="print-subtitle"><?= e($resolvedSubtitle) ?></p>
                    <?php endif; ?>
                </div>

                <div class="print-meta">
                    <?php if (is_string($documentCode ?? null) && $documentCode !== ''): ?>
                        <span>No. Dokumen: <strong class="tabular-nums"><?= e($documentCode) ?></strong></span>
                    <?php endif; ?>
                    <span>Dicetak pada: <strong class="tabular-nums"><?= e($resolvedPrintedAt) ?></strong></span>
                    <span>Dicetak oleh: <strong><?= e($printerName) ?></strong></span>
                </div>
            </header>

            <div class="print-content">
                <?= $content ?? '' ?>
            </div>

            <?php if ($shouldShowSignatures): ?>
                <section class="print-signatures" aria-label="Area Tanda Tangan">
                    <?php foreach ($resolvedSignatures as $sign): ?>
                        <div class="sign-box">
                            <div><?= e($sign['role']) ?></div>
                            <div class="sign-space"></div>
                            <div class="sign-line"></div>
                            <div>
                                <?php if (isset($sign['name']) && trim((string) $sign['name']) !== ''): ?>
                                    <strong><?= e($sign['name']) ?></strong>
                                <?php else: ?>
                                    <span class="text-muted">(_________________________)</span>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>
        </main>
    </div>

    <script src="/assets/js/app.js" defer></script>
</body>
</html>
