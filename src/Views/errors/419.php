<?php

declare(strict_types=1);

/**
 * Halaman Error 419 — Token Keamanan Formulir (CSRF) Kedaluwarsa.
 *
 * @var string|null $message
 */

$description = is_string($message ?? null) && trim($message) !== ''
    ? $message
    : 'Sesi formulir Anda telah kedaluwarsa atau token keamanan tidak valid. Silakan muat ulang halaman dan coba lagi.';
?>
<section class="error-card" data-layout-mode="centered" aria-labelledby="error-heading-419">
    <div class="error-icon-wrap error-icon-wrap--warning" aria-hidden="true">
        <?= icon('alert-triangle', 26) ?>
    </div>

    <span class="error-code">HTTP 419</span>
    <h1 id="error-heading-419" class="error-title">Sesi Formulir Kedaluwarsa</h1>
    <p class="error-desc"><?= e($description) ?></p>

    <div class="error-actions">
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn--dark">
            <?= icon('home', 16) ?>
            <span>Kembali ke Dashboard</span>
        </a>
        <a href="<?= e(route('auth.login')) ?>" class="btn btn--outline">
            <span>Halaman Masuk</span>
        </a>
    </div>
</section>
