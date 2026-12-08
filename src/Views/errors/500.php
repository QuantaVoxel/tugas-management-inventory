<?php

declare(strict_types=1);

/**
 * Halaman Error 500 — Kesalahan Server Internal.
 *
 * @var string|null $message
 * @var string|null $referenceCode
 */

$description = is_string($message ?? null) && trim($message) !== ''
    ? $message
    : 'Terjadi kesalahan sistem yang tidak terduga. Silakan coba beberapa saat lagi atau hubungi administrator.';
?>
<section class="error-card" data-layout-mode="centered" aria-labelledby="error-heading-500">
    <div class="error-icon-wrap" aria-hidden="true">
        <?= icon('alert-triangle', 26) ?>
    </div>

    <span class="error-code">HTTP 500</span>
    <h1 id="error-heading-500" class="error-title">Terjadi Kesalahan Sistem</h1>
    <p class="error-desc"><?= e($description) ?></p>

    <?php if (is_string($referenceCode ?? null) && trim($referenceCode) !== ''): ?>
        <div class="error-ref">
            Kode Referensi Log: <strong class="font-mono tabular-nums"><?= e($referenceCode) ?></strong>
        </div>
    <?php endif; ?>

    <div class="error-actions">
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn--dark">
            <?= icon('home', 16) ?>
            <span>Kembali ke Dashboard</span>
        </a>
    </div>
</section>
