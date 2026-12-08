<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Laporan Tab 2: Posisi Stok, Preset Hanya Stok Menipis & Habis, dan Estimasi Nilai Stok (M9).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var string $activeTab
 * @var list<array<string, mixed>> $items
 * @var array{
 *     total_sku: int,
 *     total_unit: int,
 *     total_kritis: int,
 *     total_habis: int,
 *     total_menipis: int,
 *     total_estimasi_nilai: string
 * } $summary
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array<string, string> $filters
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 * @var array<string, string> $jenisOptions
 * @var array<string, string> $statusStokOptions
 */

$search = (string) ($filters['search'] ?? '');
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$jenisFilter = (string) ($filters['jenis_barang'] ?? '');
$statusStokFilter = (string) ($filters['status_stok'] ?? '');
$hanyaKritis = in_array(strtolower((string) ($filters['hanya_kritis'] ?? '')), ['1', 'true', 'yes', 'on'], true);
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_barang');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';
$perPageValue = (string) ($pagination['per_page'] ?? 25);

$hasActiveFilters = $search !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $jenisFilter !== ''
    || $statusStokFilter !== ''
    || $hanyaKritis
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'jenis_barang' => $jenisFilter,
    'status_stok' => $statusStokFilter,
    'hanya_kritis' => $hanyaKritis ? '1' : '',
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $v): bool => $v !== '');

$presetKritisQuery = $activeQuery;
if ($hanyaKritis || $statusStokFilter === 'kritis') {
    unset($presetKritisQuery['hanya_kritis'], $presetKritisQuery['status_stok']);
} else {
    $presetKritisQuery['hanya_kritis'] = '1';
}
$presetKritisUrl = route('laporan.stok', [], $presetKritisQuery);
$isKritisPresetActive = $hanyaKritis || $statusStokFilter === 'kritis';

$buildSortUrl = static function (string $column) use ($activeQuery, $currentSort, $currentDir, $perPageValue): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('laporan.stok', [], array_merge($activeQuery, [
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
?>

<?= $view->partial('laporan/_tabs', ['activeTab' => $activeTab]) ?>

<section class="card" aria-labelledby="laporan-stok-heading">
    <div class="card-header">
        <div>
            <h2 id="laporan-stok-heading" class="card-title">Laporan Posisi Stok &amp; Stok Kritis</h2>
            <p class="card-subtitle">
                Pemantauan saldo stok terkini, ambang minimum, serta estimasi nilai persediaan.
            </p>
        </div>

        <a
            href="<?= e($presetKritisUrl) ?>"
            class="chip<?= $isKritisPresetActive ? ' is-active' : '' ?>"
            <?= $isKritisPresetActive ? 'aria-pressed="true"' : 'aria-pressed="false"' ?>
        >
            <?= icon('alert-triangle', 14) ?>
            <span>Hanya Stok Menipis &amp; Habis</span>
            <span class="chip-count tabular-nums"><?= e($formatInt((int) ($summary['total_kritis'] ?? 0))) ?></span>
        </a>
    </div>

    <form method="GET" action="<?= e(route('laporan.stok')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="stok-filter-search" class="form-label">Pencarian SKU / Nama Barang</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="stok-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode SKU atau nama barang..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="stok-filter-kategori" class="form-label">Kategori</label>
                <select id="stok-filter-kategori" name="kategori_id" class="form-control">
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
                <label for="stok-filter-lokasi" class="form-label">Lokasi</label>
                <select id="stok-filter-lokasi" name="lokasi_id" class="form-control">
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
                <label for="stok-filter-jenis" class="form-label">Jenis</label>
                <select id="stok-filter-jenis" name="jenis_barang" class="form-control">
                    <option value="">Semua Jenis</option>
                    <?php foreach ($jenisOptions as $jVal => $jLabel): ?>
                        <option value="<?= e($jVal) ?>"<?= $jenisFilter === $jVal ? ' selected' : '' ?>>
                            <?= e($jLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>

        <div class="filter-row">
            <div class="filter-field">
                <label for="stok-filter-status-stok" class="form-label">Status Stok</label>
                <select id="stok-filter-status-stok" name="status_stok" class="form-control">
                    <option value="">Semua Status Stok</option>
                    <?php foreach ($statusStokOptions as $stVal => $stLabel): ?>
                        <option value="<?= e($stVal) ?>"<?= $statusStokFilter === $stVal ? ' selected' : '' ?>>
                            <?= e($stLabel) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="stok-filter-status" class="form-label">Status Aktif</label>
                <select id="stok-filter-status" name="status" class="form-control">
                    <option value="">Semua Status</option>
                    <option value="aktif"<?= $statusFilter === 'aktif' ? ' selected' : '' ?>>Aktif</option>
                    <option value="nonaktif"<?= $statusFilter === 'nonaktif' ? ' selected' : '' ?>>Nonaktif</option>
                </select>
            </div>

            <div class="filter-field filter-field--checkbox">
                <label class="checkbox-pill">
                    <input
                        type="checkbox"
                        name="hanya_kritis"
                        value="1"
                        <?= $hanyaKritis ? 'checked' : '' ?>
                    >
                    <span>Hanya tampilkan Stok Menipis &amp; Habis</span>
                </label>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('laporan.stok')) ?>" class="btn btn--outline">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="report-summary-strip" role="region" aria-label="Ringkasan posisi stok">
        <div class="report-summary-item">
            <span class="report-summary-label">Total SKU</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_sku'] ?? 0))) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Unit Stok</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_unit'] ?? 0))) ?> Unit</span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Stok Kritis (Habis / Menipis)</span>
            <span class="report-summary-value tabular-nums">
                <?= e($formatInt((int) ($summary['total_kritis'] ?? 0))) ?>
                <span class="report-summary-sub">
                    (<?= e($formatInt((int) ($summary['total_habis'] ?? 0))) ?> habis · <?= e($formatInt((int) ($summary['total_menipis'] ?? 0))) ?> menipis)
                </span>
            </span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Estimasi Nilai Stok</span>
            <span class="report-summary-value tabular-nums">
                <?= e($formatRupiah((string) ($summary['total_estimasi_nilai'] ?? '0'))) ?>
            </span>
        </div>
    </div>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('search', 24) ?></div>
                <h3 class="empty-state-title">Tidak ada barang yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan data posisi stok yang sesuai dengan filter atau preset stok kritis yang dipilih.
                </p>
                <a href="<?= e(route('laporan.stok')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('box', 24) ?></div>
                <h3 class="empty-state-title">Belum ada data barang</h3>
                <p class="empty-state-desc">
                    Data posisi stok akan tampil setelah barang atau aset didaftarkan pada master inventaris.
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
                                <span>SKU / Kode</span>
                                <?php if ($currentSort === 'kode_barang'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_barang')) ?>" class="sort-link<?= $currentSort === 'nama_barang' ? ' is-sorted' : '' ?>">
                                <span>Nama Barang &amp; Jenis</span>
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
                                <span>Lokasi</span>
                                <?php if ($currentSort === 'nama_lokasi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('stok')) ?>" class="sort-link<?= $currentSort === 'stok' ? ' is-sorted' : '' ?>">
                                <span>Stok / Min</span>
                                <?php if ($currentSort === 'stok'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kondisi')) ?>" class="sort-link<?= $currentSort === 'kondisi' ? ' is-sorted' : '' ?>">
                                <span>Kondisi</span>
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
                        $isAset = ($row['jenis_barang'] ?? '') === Barang::JENIS_ASET;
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
                                <div class="cell-badges">
                                    <span class="text-muted"><?= e((string) ($row['satuan'] ?? '')) ?></span>
                                    <span class="badge <?= $isAset ? 'badge--info' : 'badge--neutral' ?>">
                                        <span><?= e((string) ($row['jenis_label'] ?? '')) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td><?= e((string) ($row['nama_kategori'] ?? '')) ?></td>
                            <td>
                                <span><?= e((string) ($row['nama_lokasi'] ?? '')) ?></span>
                                <?php if (!empty($row['kode_lokasi'])): ?>
                                    <span class="cell-sub font-mono"><?= e((string) $row['kode_lokasi']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="stock-cell">
                                    <span class="stock-ratio tabular-nums">
                                        <strong><?= e($formatInt((int) ($row['stok'] ?? 0))) ?></strong>
                                        / <?= e($formatInt((int) ($row['stok_minimum'] ?? 0))) ?>
                                        <?= e((string) ($row['satuan'] ?? '')) ?>
                                    </span>
                                    <?= $view->partial('partials/stock_badge', [
                                        'statusStok' => (string) ($row['status_stok'] ?? ''),
                                        'stok' => (int) ($row['stok'] ?? 0),
                                        'stokMinimum' => (int) ($row['stok_minimum'] ?? 0),
                                    ]) ?>
                                </div>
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
            'routeName' => 'laporan.stok',
            'queryParams' => $activeQuery,
            'perPageOptions' => [10, 25, 50],
            'itemLabel' => 'item stok',
        ]) ?>
    <?php endif; ?>
</section>
