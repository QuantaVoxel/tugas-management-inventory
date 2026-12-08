<?php

declare(strict_types=1);

/**
 * Halaman Error 404 — Halaman atau Data Tidak Ditemukan.
 *
 * @var string|null $message
 */

$description = is_string($message ?? null) && trim($message) !== ''
    ? $message
    : 'Halaman atau data yang Anda cari tidak tersedia atau telah dipindahkan.';
?>
<section class="error-card" data-layout-mode="centered" aria-labelledby="error-heading-404">
    <div class="error-icon-wrap error-icon-wrap--info" aria-hidden="true">
        <?= icon('search', 26) ?>
    </div>

    <span class="error-code">HTTP 404</span>
    <h1 id="error-heading-404" class="error-title">Halaman Tidak Ditemukan</h1>
    <p class="error-desc"><?= e($description) ?></p>

    <div class="error-actions">
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn--dark">
            <?= icon('home', 16) ?>
            <span>Kembali ke Dashboard</span>
        </a>
    </div>
</section>
