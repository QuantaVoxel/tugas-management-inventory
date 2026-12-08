<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\BarangKeluar;

/**
 * Halaman Daftar Transaksi Barang Keluar (M8).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<BarangKeluar> $items
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{
 *     search: string,
 *     penerima: string,
 *     tanggal_dari: string,
 *     tanggal_sampai: string,
 *     status: string,
 *     sort: string,
 *     dir: string
 * } $filters
 * @var array<string, string> $statusOptions
 */

$canCreate = can('barang_keluar.create');
$statusList = is_array($statusOptions ?? null) ? $statusOptions : BarangKeluar::STATUS_LABELS;

$search = (string) ($filters['search'] ?? '');
$penerimaFilter = (string) ($filters['penerima'] ?? '');
$tanggalDari = (string) ($filters['tanggal_dari'] ?? '');
$tanggalSampai = (string) ($filters['tanggal_sampai'] ?? '');
$statusFilter = strtolower(trim((string) ($filters['status'] ?? '')));
$currentSort = (string) ($filters['sort'] ?? 'tanggal_keluar');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$perPageValue = (string) ($pagination['per_page'] ?? 10);

$hasActiveFilters = $search !== ''
    || $penerimaFilter !== ''
    || $tanggalDari !== ''
    || $tanggalSampai !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'penerima' => $penerimaFilter,
    'tanggal_dari' => $tanggalDari,
    'tanggal_sampai' => $tanggalSampai,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $value): bool => $value !== '');

$buildChipUrl = static function (string $statusKey) use (
    $search,
    $penerimaFilter,
    $tanggalDari,
    $tanggalSampai,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    return route('barang_keluar.index', [], array_filter([
        'search' => $search,
        'penerima' => $penerimaFilter,
        'tanggal_dari' => $tanggalDari,
        'tanggal_sampai' => $tanggalSampai,
        'status' => $statusKey,
        'sort' => $currentSort,
        'dir' => $currentDir,
        'per_page' => $perPageValue,
    ], static fn (string $value): bool => $value !== ''));
};

$buildSortUrl = static function (string $column) use (
    $search,
    $penerimaFilter,
    $tanggalDari,
    $tanggalSampai,
    $statusFilter,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('barang_keluar.index', [], array_filter([
        'search' => $search,
        'penerima' => $penerimaFilter,
        'tanggal_dari' => $tanggalDari,
        'tanggal_sampai' => $tanggalSampai,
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

$statusChips = [
    ['key' => '', 'label' => 'Semua', 'active' => $statusFilter === ''],
    ['key' => BarangKeluar::STATUS_SELESAI, 'label' => $statusList[BarangKeluar::STATUS_SELESAI] ?? 'Selesai', 'active' => $statusFilter === BarangKeluar::STATUS_SELESAI],
    ['key' => BarangKeluar::STATUS_DIBATALKAN, 'label' => $statusList[BarangKeluar::STATUS_DIBATALKAN] ?? 'Dibatalkan', 'active' => $statusFilter === BarangKeluar::STATUS_DIBATALKAN],
];
?>
<section class="card" aria-labelledby="barang-keluar-list-heading">
    <div class="card-header">
        <div>
            <h2 id="barang-keluar-list-heading" class="card-title">Daftar Transaksi Barang Keluar</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> transaksi pengeluaran sesuai filter aktif.
            </p>
        </div>

        <?php if ($canCreate): ?>
            <a href="<?= e(route('barang_keluar.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Catat Barang Keluar</span>
            </a>
        <?php endif; ?>
    </div>

    <div class="chip-bar" role="region" aria-label="Filter status transaksi barang keluar">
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

    <form method="GET" action="<?= e(route('barang_keluar.index')) ?>" class="filter-toolbar" role="search">
        <?php if ($statusFilter !== ''): ?>
            <input type="hidden" name="status" value="<?= e($statusFilter) ?>">
        <?php endif; ?>
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="bk-filter-search" class="form-label">Cari Kode / Penerima / Catatan</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="bk-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari BK-..., unit penerima, atau catatan..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="bk-filter-penerima" class="form-label">Penerima / Unit</label>
                <input
                    id="bk-filter-penerima"
                    type="text"
                    name="penerima"
                    value="<?= e($penerimaFilter) ?>"
                    class="form-control"
                    placeholder="Filter unit tujuan..."
                >
            </div>

            <div class="filter-field">
                <label for="bk-filter-dari" class="form-label">Dari Tanggal</label>
                <input
                    id="bk-filter-dari"
                    type="date"
                    name="tanggal_dari"
                    value="<?= e($tanggalDari) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="bk-filter-sampai" class="form-label">Sampai Tanggal</label>
                <input
                    id="bk-filter-sampai"
                    type="date"
                    name="tanggal_sampai"
                    value="<?= e($tanggalSampai) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('barang_keluar.index')) ?>" class="btn btn--outline">Reset Filter</a>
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
                    Tidak ditemukan transaksi barang keluar yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau rentang tanggal dan filter yang dipilih.
                </p>
                <a href="<?= e(route('barang_keluar.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('arrow-up-circle', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada transaksi barang keluar</h3>
                <p class="empty-state-desc">
                    Catat pengeluaran atau distribusi barang ke unit tujuan dengan validasi stok otomatis.
                </p>
                <?php if ($canCreate): ?>
                    <a href="<?= e(route('barang_keluar.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Catat Barang Keluar Pertama</span>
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
                            <a href="<?= e($buildSortUrl('tanggal_keluar')) ?>" class="sort-link<?= $currentSort === 'tanggal_keluar' ? ' is-sorted' : '' ?>">
                                <span>Tanggal Keluar</span>
                                <?php if ($currentSort === 'tanggal_keluar'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('penerima')) ?>" class="sort-link<?= $currentSort === 'penerima' ? ' is-sorted' : '' ?>">
                                <span>Penerima / Unit Tujuan</span>
                                <?php if ($currentSort === 'penerima'): ?>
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
                        <?php $isVoid = $trx->isVoided(); ?>
                        <tr>
                            <td>
                                <a href="<?= e(route('barang_keluar.show', ['id' => $trx->id])) ?>" class="cell-primary font-mono">
                                    <?= e($trx->kodeTransaksi) ?>
                                </a>
                            </td>
                            <td class="tabular-nums"><?= e($formatDate($trx->tanggalKeluar)) ?></td>
                            <td>
                                <span class="text-strong"><?= e($trx->penerima) ?></span>
                                <?php if ($trx->catatan !== null): ?>
                                    <span class="cell-sub"><?= e($trx->catatan) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular-nums">
                                <span class="text-strong">
                                    <?= e((string) $trx->totalItems) ?> item · -<?= e((string) $trx->totalUnit) ?> unit
                                </span>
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
                                        href="<?= e(route('barang_keluar.show', ['id' => $trx->id])) ?>"
                                        class="btn btn--outline btn--sm"
                                    >
                                        <?= icon('eye', 14) ?>
                                        <span>Detail</span>
                                    </a>
                                    <a
                                        href="<?= e(route('barang_keluar.print', ['id' => $trx->id])) ?>"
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
            'routeName' => 'barang_keluar.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'transaksi keluar',
        ]) ?>
    <?php endif; ?>
</section>
