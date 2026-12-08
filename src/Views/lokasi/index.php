<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Halaman Daftar Master Lokasi Penyimpanan (M4).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<Lokasi> $locations
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{search: string, status: string, sort: string, dir: string} $filters
 */

$canManage = can('admin');
$search = (string) ($filters['search'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_lokasi');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

$hasActiveFilters = $search !== '' || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $value): bool => $value !== '');

$buildSortUrl = static function (string $column) use ($search, $statusFilter, $currentSort, $currentDir, $pagination): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('lokasi.index', [], array_filter([
        'search' => $search,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => (string) ($pagination['per_page'] ?? 10),
    ], static fn (string $value): bool => $value !== ''));
};
?>
<section class="card" aria-labelledby="lokasi-list-heading">
    <div class="card-header">
        <div>
            <h2 id="lokasi-list-heading" class="card-title">Daftar Lokasi Penyimpanan</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> lokasi sesuai filter aktif.
            </p>
        </div>

        <?php if ($canManage): ?>
            <a href="<?= e(route('lokasi.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Tambah Lokasi</span>
            </a>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(route('lokasi.index')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e((string) ($pagination['per_page'] ?? 10)) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="lokasi-filter-search" class="form-label">Pencarian</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="lokasi-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode lokasi, nama lokasi, atau keterangan area..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="lokasi-filter-status" class="form-label">Status</label>
                <select id="lokasi-filter-status" name="status" class="form-control">
                    <option value="">Semua Status</option>
                    <option value="aktif"<?= in_array(strtolower($statusFilter), ['aktif', 'active', '1', 'true'], true) ? ' selected' : '' ?>>
                        Aktif
                    </option>
                    <option value="nonaktif"<?= in_array(strtolower($statusFilter), ['nonaktif', 'inactive', '0', 'false'], true) ? ' selected' : '' ?>>
                        Nonaktif
                    </option>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('lokasi.index')) ?>" class="btn btn--outline">Reset Filter</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($locations === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('search', 24) ?>
                </div>
                <h3 class="empty-state-title">Tidak ada hasil yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan lokasi penyimpanan yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau filter status yang dipilih.
                </p>
                <a href="<?= e(route('lokasi.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('map-pin', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada data lokasi penyimpanan</h3>
                <p class="empty-state-desc">
                    Catat gudang, rak, lemari, atau ruangan penempatan barang/aset untuk memudahkan pelacakan fisik.
                </p>
                <?php if ($canManage): ?>
                    <a href="<?= e(route('lokasi.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Tambah Lokasi Pertama</span>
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
                            <a href="<?= e($buildSortUrl('kode_lokasi')) ?>" class="sort-link<?= $currentSort === 'kode_lokasi' ? ' is-sorted' : '' ?>">
                                <span>Kode Lokasi</span>
                                <?php if ($currentSort === 'kode_lokasi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_lokasi')) ?>" class="sort-link<?= $currentSort === 'nama_lokasi' ? ' is-sorted' : '' ?>">
                                <span>Nama Lokasi</span>
                                <?php if ($currentSort === 'nama_lokasi'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">Keterangan Area</th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('total_barang')) ?>" class="sort-link<?= $currentSort === 'total_barang' ? ' is-sorted' : '' ?>">
                                <span>Jumlah SKU</span>
                                <?php if ($currentSort === 'total_barang'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('is_active')) ?>" class="sort-link<?= $currentSort === 'is_active' ? ' is-sorted' : '' ?>">
                                <span>Status</span>
                                <?php if ($currentSort === 'is_active'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <?php if ($canManage): ?>
                            <th scope="col" class="text-right">Aksi</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($locations as $item): ?>
                        <tr>
                            <td class="font-mono text-strong"><?= e($item->kodeLokasi) ?></td>
                            <td>
                                <span class="cell-primary"><?= e($item->namaLokasi) ?></span>
                            </td>
                            <td class="text-muted">
                                <?= $item->keterangan !== null ? e($item->keterangan) : '—' ?>
                            </td>
                            <td class="text-right tabular-nums">
                                <strong><?= e((string) $item->totalBarang) ?></strong> SKU
                            </td>
                            <td>
                                <?php if ($item->isActive): ?>
                                    <span class="badge badge--positive">
                                        <span aria-hidden="true">●</span>
                                        <span>Aktif</span>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge--neutral">
                                        <span aria-hidden="true">✕</span>
                                        <span>Nonaktif</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <?php if ($canManage): ?>
                                <td class="text-right">
                                    <div class="table-actions">
                                        <a
                                            href="<?= e(route('lokasi.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Edit</span>
                                        </a>

                                        <button
                                            type="button"
                                            class="btn <?= $item->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                                            data-dialog-open="lokasi-toggle-dialog"
                                            data-dialog-title="<?= e($item->isActive ? 'Nonaktifkan Lokasi Penyimpanan' : 'Aktifkan Lokasi Penyimpanan') ?>"
                                            data-dialog-message="<?= e($item->isActive
                                                ? sprintf('Lokasi %s (%s) memiliki %d SKU terdaftar dan akan dinonaktifkan sehingga tidak dapat dipilih untuk item baru.', $item->namaLokasi, $item->kodeLokasi, $item->totalBarang)
                                                : sprintf('Lokasi %s (%s) akan diaktifkan kembali dan dapat dipilih pada form barang atau pemindahan operasional.', $item->namaLokasi, $item->kodeLokasi)) ?>"
                                            data-dialog-action="<?= e(route('lokasi.toggle', ['id' => $item->id])) ?>"
                                            data-dialog-method="PATCH"
                                            data-dialog-confirm-label="<?= e($item->isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan') ?>"
                                            data-dialog-confirm-variant="<?= e($item->isActive ? 'danger' : 'dark') ?>"
                                        >
                                            <span><?= e($item->isActive ? 'Nonaktifkan' : 'Aktifkan') ?></span>
                                        </button>
                                    </div>
                                </td>
                            <?php endif; ?>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'lokasi.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'lokasi',
        ]) ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
    <dialog
        id="lokasi-toggle-dialog"
        class="modal-dialog"
        aria-labelledby="lokasi-toggle-dialog-title"
        aria-describedby="lokasi-toggle-dialog-message"
    >
        <div class="modal-header">
            <h3 id="lokasi-toggle-dialog-title" class="modal-title" data-dialog-title-target>
                Konfirmasi Status Lokasi
            </h3>
            <button type="button" class="modal-close" data-dialog-close aria-label="Tutup dialog">
                <?= icon('x', 18) ?>
            </button>
        </div>

        <form method="POST" action="">
            <?= csrf_field() ?>
            <?= method_field('PATCH') ?>

            <div class="modal-body">
                <div class="modal-warning-box">
                    <?= icon('alert-triangle', 18) ?>
                    <p id="lokasi-toggle-dialog-message" class="modal-message" data-dialog-message-target>
                        Apakah Anda yakin ingin mengubah status aktif lokasi ini?
                    </p>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn--outline" data-dialog-close>Batal</button>
                <button type="submit" class="btn btn--danger" data-dialog-confirm-btn data-loading-text="Memproses...">
                    Ya, Lanjutkan
                </button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
