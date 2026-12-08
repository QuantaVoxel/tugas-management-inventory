<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Halaman Daftar Transaksi Barang Masuk (M7).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<BarangMasuk> $items
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{
 *     search: string,
 *     tanggal_dari: string,
 *     tanggal_sampai: string,
 *     pemasok_id: string,
 *     status: string,
 *     sort: string,
 *     dir: string
 * } $filters
 * @var list<Pemasok> $pemasokOptions
 * @var array<string, string> $statusOptions
 */

$canCreate = can('barang_masuk.create');
$supplierList = is_array($pemasokOptions ?? null) ? $pemasokOptions : [];
$statusList = is_array($statusOptions ?? null) ? $statusOptions : BarangMasuk::STATUS_LABELS;

$search = (string) ($filters['search'] ?? '');
$tanggalDari = (string) ($filters['tanggal_dari'] ?? '');
$tanggalSampai = (string) ($filters['tanggal_sampai'] ?? '');
$pemasokIdFilter = (string) ($filters['pemasok_id'] ?? '');
$statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
$currentSort = (string) ($filters['sort'] ?? 'tanggal_masuk');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$perPageValue = (string) ($pagination['per_page'] ?? 10);

$hasActiveFilters = $search !== ''
    || $tanggalDari !== ''
    || $tanggalSampai !== ''
    || $pemasokIdFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'tanggal_dari' => $tanggalDari,
    'tanggal_sampai' => $tanggalSampai,
    'pemasok_id' => $pemasokIdFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $value): bool => $value !== '');

$buildChipUrl = static function (string $statusKey) use (
    $search,
    $tanggalDari,
    $tanggalSampai,
    $pemasokIdFilter,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    return route('barang_masuk.index', [], array_filter([
        'search' => $search,
        'tanggal_dari' => $tanggalDari,
        'tanggal_sampai' => $tanggalSampai,
        'pemasok_id' => $pemasokIdFilter,
        'status' => $statusKey,
        'sort' => $currentSort,
        'dir' => $currentDir,
        'per_page' => $perPageValue,
    ], static fn (string $value): bool => $value !== ''));
};

$buildSortUrl = static function (string $column) use (
    $search,
    $tanggalDari,
    $tanggalSampai,
    $pemasokIdFilter,
    $statusFilter,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('barang_masuk.index', [], array_filter([
        'search' => $search,
        'tanggal_dari' => $tanggalDari,
        'tanggal_sampai' => $tanggalSampai,
        'pemasok_id' => $pemasokIdFilter,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => $perPageValue,
    ], static fn (string $value): bool => $value !== ''));
};

$formatDate = static function (?string $value): string {
    if ($value === null || trim($value) === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format('d M Y');
    } catch (Throwable) {
        return $value;
    }
};

$formatRupiah = static function (?string $amount): ?string {
    if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
        return null;
    }

    $numeric = (float) $amount;
    $hasFraction = abs($numeric - floor($numeric)) >= 0.005;

    return 'Rp ' . number_format($numeric, $hasFraction ? 2 : 0, ',', '.');
};

$statusChips = [
    ['key' => '', 'label' => 'Semua', 'active' => $statusFilter === ''],
    ['key' => BarangMasuk::STATUS_SELESAI, 'label' => $statusList[BarangMasuk::STATUS_SELESAI] ?? 'Selesai', 'active' => $statusFilter === BarangMasuk::STATUS_SELESAI],
    ['key' => BarangMasuk::STATUS_DIBATALKAN, 'label' => $statusList[BarangMasuk::STATUS_DIBATALKAN] ?? 'Dibatalkan', 'active' => $statusFilter === BarangMasuk::STATUS_DIBATALKAN],
];
?>
<section class="card" aria-labelledby="barang-masuk-list-heading">
    <div class="card-header">
        <div>
            <h2 id="barang-masuk-list-heading" class="card-title">Daftar Transaksi Barang Masuk</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> transaksi penerimaan sesuai filter aktif.
            </p>
        </div>

        <?php if ($canCreate): ?>
            <a href="<?= e(route('barang_masuk.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Catat Barang Masuk</span>
            </a>
        <?php endif; ?>
    </div>

    <div class="chip-bar" role="region" aria-label="Filter status transaksi barang masuk">
        <div class="chip-group">
            <span class="chip-bar-label">Status Dokumen:</span>
            <?php foreach ($statusChips as $chip): ?>
                <a
                    href="<?= e($buildChipUrl($chip['key'])) ?>"
                    class="chip<?= $chip['active'] ? ' is-active' : '' ?>"
                    <?= $chip['active'] ? 'aria-current="true"' : '' ?>
                >
                    <span><?= e($chip['label']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <form method="GET" action="<?= e(route('barang_masuk.index')) ?>" class="filter-toolbar" role="search">
        <?php if ($statusFilter !== ''): ?>
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <?php endif; ?>
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="bm-filter-search" class="form-label">Cari Kode / Referensi / Pemasok</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="bm-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari BM-..., surat jalan, atau nama pemasok..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="bm-filter-dari" class="form-label">Dari Tanggal</label>
                <input
                    id="bm-filter-dari"
                    type="date"
                    name="tanggal_dari"
                    value="<?= e($tanggalDari) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="bm-filter-sampai" class="form-label">Sampai Tanggal</label>
                <input
                    id="bm-filter-sampai"
                    type="date"
                    name="tanggal_sampai"
                    value="<?= e($tanggalSampai) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="bm-filter-pemasok" class="form-label">Pemasok</label>
                <select id="bm-filter-pemasok" name="pemasok_id" class="form-control">
                    <option value="">Semua Pemasok</option>
                    <?php foreach ($supplierList as $sup): ?>
                        <option
                            value="<?= e((string) $sup->id) ?>"
                            <?= $pemasokIdFilter === (string) $sup->id ? 'selected' : '' ?>
                        >
                            <?= e($sup->namaPemasok) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('barang_masuk.index')) ?>" class="btn btn--outline">Reset Filter</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('search', 24) ?>
                </div>
                <h3 class="empty-state-title">Tidak ada hasil yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan transaksi barang masuk yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau rentang tanggal dan filter yang dipilih.
                </p>
                <a href="<?= e(route('barang_masuk.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('arrow-down-circle', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada transaksi barang masuk</h3>
                <p class="empty-state-desc">
                    Catat penerimaan barang dari pemasok untuk menambah saldo stok persediaan gudang secara atomik.
                </p>
                <?php if ($canCreate): ?>
                    <a href="<?= e(route('barang_masuk.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Catat Barang Masuk Pertama</span>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kode_transaksi')) ?>" class="sort-link<?= $currentSort === 'kode_transaksi' ? ' is-sorted' : '' ?>">
                                <span>Kode Transaksi</span>
                                <?php if ($currentSort === 'kode_transaksi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('tanggal_masuk')) ?>" class="sort-link<?= $currentSort === 'tanggal_masuk' ? ' is-sorted' : '' ?>">
                                <span>Tanggal Masuk</span>
                                <?php if ($currentSort === 'tanggal_masuk'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_pemasok')) ?>" class="sort-link<?= $currentSort === 'nama_pemasok' ? ' is-sorted' : '' ?>">
                                <span>Pemasok</span>
                                <?php if ($currentSort === 'nama_pemasok'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">Item &amp; Total Unit</th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('petugas_nama')) ?>" class="sort-link<?= $currentSort === 'petugas_nama' ? ' is-sorted' : '' ?>">
                                <span>Petugas</span>
                                <?php if ($currentSort === 'petugas_nama'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('status')) ?>" class="sort-link<?= $currentSort === 'status' ? ' is-sorted' : '' ?>">
                                <span>Status</span>
                                <?php if ($currentSort === 'status'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $trx): ?>
                        <?php
                        $isVoid = $trx->isVoided();
                        $formattedTotalNilai = $formatRupiah($trx->totalNilai);
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(route('barang_masuk.show', ['id' => $trx->id])) ?>" class="cell-primary font-mono">
                                    <?= e($trx->kodeTransaksi) ?>
                                </a>
                                <?php if ($trx->noReferensi !== null): ?>
                                    <span class="cell-sub">Ref: <?= e($trx->noReferensi) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="tabular-nums"><?= e($formatDate($trx->tanggalMasuk)) ?></td>
                            <td>
                                <span class="text-strong"><?= e($trx->namaPemasok) ?></span>
                                <?php if ($trx->kodePemasok !== ''): ?>
                                    <span class="cell-sub font-mono"><?= e($trx->kodePemasok) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular-nums">
                                <span class="text-strong">
                                    <?= e((string) $trx->totalItems) ?> item · +<?= e((string) $trx->totalUnit) ?> unit
                                </span>
                                <?php if ($formattedTotalNilai !== null): ?>
                                    <span class="cell-sub"><?= e($formattedTotalNilai) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($trx->petugasNama) ?></td>
                            <td>
                                <?php if ($isVoid): ?>
                                    <span class="badge badge--danger">
                                        <span aria-hidden="true">✕</span>
                                        <span>Dibatalkan</span>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge--positive">
                                        <span aria-hidden="true">✓</span>
                                        <span>Selesai</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right">
                                <div class="table-actions">
                                    <a
                                        href="<?= e(route('barang_masuk.show', ['id' => $trx->id])) ?>"
                                        class="btn btn--outline btn--sm"
                                    >
                                        <?= icon('eye', 14) ?>
                                        <span>Detail</span>
                                    </a>
                                    <a
                                        href="<?= e(route('barang_masuk.print', ['id' => $trx->id])) ?>"
                                        class="btn btn--outline btn--sm"
                                    >
                                        <?= icon('printer', 14) ?>
                                        <span>Cetak</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'barang_masuk.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'transaksi masuk',
        ]) ?>
    <?php endif; ?>
</section>
