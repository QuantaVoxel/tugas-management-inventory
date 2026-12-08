<?php

declare(strict_types=1);

/**
 * Badge Status Stok Dinamis (Teks + Simbol Ikon untuk Aksesibilitas WCAG AA).
 *
 * @var int|null $stok
 * @var int|null $stokMinimum
 * @var string|null $statusStok
 */

$resolvedStatus = isset($statusStok) && is_string($statusStok)
    ? strtolower(trim($statusStok))
    : null;

if (!in_array($resolvedStatus, ['tersedia', 'menipis', 'habis'], true)) {
    $currentStock = (int) ($stok ?? 0);
    $minStock = (int) ($stokMinimum ?? 0);

    if ($currentStock <= 0) {
        $resolvedStatus = 'habis';
    } elseif ($currentStock <= $minStock) {
        $resolvedStatus = 'menipis';
    } else {
        $resolvedStatus = 'tersedia';
    }
}

[$badgeClass, $symbol, $label] = match ($resolvedStatus) {
    'habis' => ['badge--danger', '✕', 'Habis'],
    'menipis' => ['badge--warning', '▲', 'Menipis'],
    default => ['badge--positive', '●', 'Tersedia'],
};
?>
<span class="badge <?= e($badgeClass) ?>">
    <span aria-hidden="true"><?= e($symbol) ?></span>
    <span><?= e($label) ?></span>
</span>
