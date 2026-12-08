<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Laporan Tab 5: Daftar & Kondisi Aset Tetap (M9 — Admin & Pimpinan).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var string $activeTab
 * @var list<array<string, mixed>> $items
 * @var array{
 *     total_aset_sku: int,
 *     total_aset_unit: int,
 *     total_nilai_aset: string,
 *     per_kondisi: array<string, array{label: string, sku: int, unit: int}>
 * } $summary
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array<string, string> $filters
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 * @var array<string, string> $kondisiOptions
 */

$search = (string) ($filters['search'] ?? '');
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$kondisiFilter = (string) ($filters['kondisi'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_barang');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
$perPageValue = (string) ($pagination['per_page'] ?? 25);

$hasActiveFilters = $search !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $kondisiFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'kondisi' => $kondisiFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $v): bool => $v !== '');

$buildSortUrl = static function (string $column) use ($activeQuery, $currentSort, $currentDir, $perPageValue): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('laporan.aset', [], array_merge($activeQuery, [
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => $perPageValue,
    ]));
};

$formatInt = static fn (int|float $val): string => number_format((float) $val, 0, ',', '.');
$formatRupiah = static function (?string $amount): string {
    if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
        return '—';
    }
    $numeric = (float) $amount;
    $hasFraction = abs($numeric - floor($numeric)) >= 0.005;

    return 'Rp ' . number_format($numeric, $hasFraction ? 2 : 0, ',', '.');
};

$kondisiBadgeMeta = static function (string $kondisi): array {
    return match ($kondisi) {
        Barang::KONDISI_BAIK => ['badge--positive', '●', 'Baik'],
        Barang::KONDISI_RUSAK_RINGAN => ['badge--warning', '▲', 'Rusak Ringan'],
        Barang::KONDISI_DALAM_PERBAIKAN => ['badge--info', '◆', 'Dalam Perbaikan'],
        Barang::KONDISI_RUSAK_BERAT => ['badge--danger', '✕', 'Rusak Berat'],
        default => ['badge--neutral', '●', Barang::kondisiLabelFor($kondisi)],
    };
};

$perKondisi = is_array($summary['per_kondisi'] ?? null) ? $summary['per_kondisi'] : [];
?>

<?= $view->partial('laporan/_tabs', ['activeTab' => $activeTab]) ?>

<section class="card" aria-labelledby="laporan-aset-heading">
    <div class="card-header">
        <div>
            <h2 id="laporan-aset-heading" class="card-title">Laporan Daftar &amp; Kondisi Aset</h2>
            <p class="card-subtitle">
                Inventaris aset tetap beserta lokasi penempatan, kondisi fisik, dan estimasi nilai aset.
            </p>
        </div>
    </div>

    <form method="GET" action="<?= e(route('laporan.aset')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="aset-filter-search" class="form-label">Pencarian Kode Aset / Nama / Keterangan</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="aset-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode SKU aset, nama aset, atau spesifikasi..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="aset-filter-kategori" class="form-label">Kategori</label>
                <select id="aset-filter-kategori" name="kategori_id" class="form-control">
                    <option value="">Semua Kategori</option>
                    <?php foreach ($categories as $cat): ?>
                        <option
                            value="<?= e((string) $cat->id) ?>"
                            <?= $kategoriIdFilter === (string) $cat->id ? 'selected' : '' ?>
                        >
                            <?= e($cat->namaKategori) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="aset-filter-lokasi" class="form-label">Lokasi</label>
                <select id="aset-filter-lokasi" name="lokasi_id" class="form-control">
                    <option value="">Semua Lokasi</option>
                    <?php foreach ($locations as $loc): ?>
                        <option
                            value="<?= e((string) $loc->id) ?>"
                            <?= $lokasiIdFilter === (string) $loc->id ? 'selected' : '' ?>
                        >
                            <?= e($loc->namaLokasi) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="aset-filter-kondisi" class="form-label">Kondisi Fisik</label>
                <select id="aset-filter-kondisi" name="kondisi" class="form-control">
                    <option value="">Semua Kondisi</option>
                    <?php foreach ($kondisiOptions as $kVal => $kLabel): ?>
                        <option value="<?= e($kVal) ?>"<?= $kondisiFilter === $kVal ? ' selected' : '' ?>>
                            <?= e($kLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="aset-filter-status" class="form-label">Status Aktif</label>
                <select id="aset-filter-status" name="status" class="form-control">
                    <option value="">Semua Status</option>
                    <option value="aktif"<?= $statusFilter === 'aktif' ? ' selected' : '' ?>>Aktif</option>
                    <option value="nonaktif"<?= $statusFilter === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('laporan.aset')) ?>" class="btn btn--outline">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="report-summary-strip" role="region" aria-label="Ringkasan kondisi aset">
        <div class="report-summary-item">
            <span class="report-summary-label">Total Jenis Aset</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_aset_sku'] ?? 0))) ?> SKU</span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Unit Aset</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_aset_unit'] ?? 0))) ?> Unit</span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Estimasi Nilai Aset</span>
            <span class="report-summary-value tabular-nums">
                <?= e($formatRupiah((string) ($summary['total_nilai_aset'] ?? '0'))) ?>
            </span>
        </div>
        <div class="report-summary-item report-summary-item--wide">
            <span class="report-summary-label">Sebaran Kondisi Fisik</span>
            <div class="report-condition-pills tabular-nums">
                <?php foreach ($perKondisi as $condKey => $condData): ?>
                    <?php [$badgeClass, $symbol, $condLabel] = $kondisiBadgeMeta((string) $condKey); ?>
                    <span class="badge <?= e($badgeClass) ?>">
                        <span aria-hidden="true"><?= e($symbol) ?></span>
                        <span><?= e($condLabel) ?>: <?= e($formatInt((int) ($condData['unit'] ?? 0))) ?> unit</span>
                    </span>
                <?php endforeach; ?>
            </div>
        </div>
    </div>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('search', 24) ?></div>
                <h3 class="empty-state-title">Tidak ada aset yang cocok</h3>
                <p class="empty-state-desc">
                    Coba ubah lokasi penempatan, kategori, atau filter kondisi fisik aset.
                </p>
                <a href="<?= e(route('laporan.aset')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('layers', 24) ?></div>
                <h3 class="empty-state-title">Belum ada data aset tetap</h3>
                <p class="empty-state-desc">
                    Aset tetap yang didaftarkan dengan jenis “Aset” akan muncul pada laporan kondisi aset ini.
                </p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kode_barang')) ?>" class="sort-link<?= $currentSort === 'kode_barang' ? ' is-sorted' : '' ?>">
                                <span>Kode Aset / SKU</span>
                                <?php if ($currentSort === 'kode_barang'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_barang')) ?>" class="sort-link<?= $currentSort === 'nama_barang' ? ' is-sorted' : '' ?>">
                                <span>Nama Aset</span>
                                <?php if ($currentSort === 'nama_barang'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_kategori')) ?>" class="sort-link<?= $currentSort === 'nama_kategori' ? ' is-sorted' : '' ?>">
                                <span>Kategori</span>
                                <?php if ($currentSort === 'nama_kategori'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_lokasi')) ?>" class="sort-link<?= $currentSort === 'nama_lokasi' ? ' is-sorted' : '' ?>">
                                <span>Lokasi Penempatan</span>
                                <?php if ($currentSort === 'nama_lokasi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('stok')) ?>" class="sort-link<?= $currentSort === 'stok' ? ' is-sorted' : '' ?>">
                                <span>Jumlah</span>
                                <?php if ($currentSort === 'stok'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kondisi')) ?>" class="sort-link<?= $currentSort === 'kondisi' ? ' is-sorted' : '' ?>">
                                <span>Kondisi Fisik</span>
                                <?php if ($currentSort === 'kondisi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('harga_satuan')) ?>" class="sort-link<?= $currentSort === 'harga_satuan' ? ' is-sorted' : '' ?>">
                                <span>Harga Referensi</span>
                                <?php if ($currentSort === 'harga_satuan'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">Estimasi Nilai</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $row): ?>
                        <?php
                        [$kondisiClass, $kondisiSymbol, $kondisiLabel] = $kondisiBadgeMeta((string) ($row['kondisi'] ?? ''));
                        $isActive = (bool) ($row['is_active'] ?? true);
                        ?>
                        <tr>
                            <td>
                                <span class="font-mono text-strong"><?= e((string) ($row['kode_barang'] ?? '')) ?></span>
                                <?php if (!$isActive): ?>
                                    <div class="cell-badges">
                                        <span class="badge badge--neutral">
                                            <span aria-hidden="true">✕</span>
                                            <span>Nonaktif</span>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?= e(route('barang.show', ['id' => (int) ($row['id'] ?? 0)])) ?>" class="cell-primary">
                                    <?= e((string) ($row['nama_barang'] ?? '')) ?>
                                </a>
                                <?php if (!empty($row['keterangan'])): ?>
                                    <span class="cell-sub"><?= e((string) $row['keterangan']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e((string) ($row['nama_kategori'] ?? '')) ?></td>
                            <td>
                                <span><?= e((string) ($row['nama_lokasi'] ?? '')) ?></span>
                                <?php if (!empty($row['kode_lokasi'])): ?>
                                    <span class="cell-sub font-mono"><?= e((string) $row['kode_lokasi']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular-nums text-strong">
                                <?= e($formatInt((int) ($row['stok'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                            </td>
                            <td>
                                <span class="badge <?= e($kondisiClass) ?>">
                                    <span aria-hidden="true"><?= e($kondisiSymbol) ?></span>
                                    <span><?= e($kondisiLabel) ?></span>
                                </span>
                            </td>
                            <td class="text-right tabular-nums"><?= e($formatRupiah($row['harga_satuan'] ?? null)) ?></td>
                            <td class="text-right tabular-nums text-strong"><?= e($formatRupiah($row['estimasi_nilai'] ?? null)) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'laporan.aset',
            'queryParams' => $activeQuery,
            'perPageOptions' => [10, 25, 50],
            'itemLabel' => 'aset tetap',
        ]) ?>
    <?php endif; ?>
</section>
