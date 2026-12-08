<?php

declare(strict_types=1);

/**
 * Halaman Error 403 — Akses Ditolak (RBAC).
 *
 * @var string|null $message
 */

$description = is_string($message ?? null) && trim($message) !== ''
    ? $message
    : 'Anda tidak memiliki izin untuk membuka halaman atau melakukan aksi ini.';
?>
<section class="error-card" data-layout-mode="centered" aria-labelledby="error-heading-403">
    <div class="error-icon-wrap" aria-hidden="true">
        <?= icon('lock', 26) ?>
    </div>

    <span class="error-code">HTTP 403</span>
    <h1 id="error-heading-403" class="error-title">Akses Ditolak</h1>
    <p class="error-desc"><?= e($description) ?></p>

    <div class="error-actions">
        <a href="<?= e(route('dashboard.index')) ?>" class="btn btn--dark">
            <?= icon('home', 16) ?>
            <span>Kembali ke Dashboard</span>
        </a>
    </div>
</section>
