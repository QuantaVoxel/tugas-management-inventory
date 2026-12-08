<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Services\LaporanService;

/**
 * Partial Navigasi Sub-Tab Pill Laporan (Otomatis menyembunyikan tab manajerial untuk Staff Gudang).
 *
 * @var string $activeTab
 */

$canManagerial = can('laporan.managerial');

$tabs = [
    [
        'key' => LaporanService::TAB_MUTASI,
        'label' => 'Riwayat Mutasi',
        'route' => 'laporan.mutasi',
        'visible' => true,
    ],
    [
        'key' => LaporanService::TAB_STOK,
        'label' => 'Posisi Stok & Kritis',
        'route' => 'laporan.stok',
        'visible' => true,
    ],
    [
        'key' => LaporanService::TAB_MASUK,
        'label' => 'Rekap Barang Masuk',
        'route' => 'laporan.masuk',
        'visible' => $canManagerial,
    ],
    [
        'key' => LaporanService::TAB_KELUAR,
        'label' => 'Rekap Barang Keluar',
        'route' => 'laporan.keluar',
        'visible' => $canManagerial,
    ],
    [
        'key' => LaporanService::TAB_ASET,
        'label' => 'Daftar & Kondisi Aset',
        'route' => 'laporan.aset',
        'visible' => $canManagerial,
    ],
];
?>
<nav class="report-tabs-bar" aria-label="Kategori Laporan Inventaris">
    <div class="chip-group" role="tablist">
        <?php foreach ($tabs as $tab): ?>
            <?php if (!$tab['visible']) {
                continue;
            } ?>
            <?php $isActive = $activeTab === $tab['key']; ?>
            <a
                href="<?= e(route($tab['route'])) ?>"
                class="chip<?= $isActive ? ' is-active' : '' ?>"
                role="tab"
                aria-selected="<?= $isActive ? 'true' : 'false' ?>"
                <?= $isActive ? 'aria-current="page"' : '' ?>
            >
                <?= e($tab['label']) ?>
            </a>
        <?php endforeach; ?>
    </div>
</nav>
