<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\KategoriBarang;

/**
 * Halaman Daftar Master Kategori Barang (M3).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<KategoriBarang> $categories
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{search: string, status: string, sort: string, dir: string} $filters
 */

$canManage = can('admin');
$search = (string) ($filters['search'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_kategori');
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

    return route('kategori.index', [], array_filter([
        'search' => $search,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => (string) ($pagination['per_page'] ?? 10),
    ], static fn (string $value): bool => $value !== ''));
};
?>
<section class="card" aria-labelledby="kategori-list-heading">
    <div class="card-header">
        <div>
            <h2 id="kategori-list-heading" class="card-title">Daftar Kategori Barang</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> kategori sesuai filter aktif.
            </p>
        </div>

        <?php if ($canManage): ?>
            <a href="<?= e(route('kategori.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Tambah Kategori</span>
            </a>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(route('kategori.index')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e((string) ($pagination['per_page'] ?? 10)) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="kategori-filter-search" class="form-label">Pencarian</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="kategori-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode, nama kategori, atau deskripsi..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="kategori-filter-status" class="form-label">Status</label>
                <select id="kategori-filter-status" name="status" class="form-control">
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
                        <a href="<?= e(route('kategori.index')) ?>" class="btn btn--outline">Reset Filter</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($categories === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('search', 24) ?>
                </div>
                <h3 class="empty-state-title">Tidak ada hasil yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan kategori barang yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau filter status yang dipilih.
                </p>
                <a href="<?= e(route('kategori.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('grid', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada data kategori barang</h3>
                <p class="empty-state-desc">
                    Kelompokkan barang habis pakai dan aset kantor ke dalam kategori agar pencarian dan pelaporan lebih rapi.
                </p>
                <?php if ($canManage): ?>
                    <a href="<?= e(route('kategori.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Tambah Kategori Pertama</span>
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
                            <a href="<?= e($buildSortUrl('kode_kategori')) ?>" class="sort-link<?= $currentSort === 'kode_kategori' ? ' is-sorted' : '' ?>">
                                <span>Kode Kategori</span>
                                <?php if ($currentSort === 'kode_kategori'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_kategori')) ?>" class="sort-link<?= $currentSort === 'nama_kategori' ? ' is-sorted' : '' ?>">
                                <span>Nama Kategori</span>
                                <?php if ($currentSort === 'nama_kategori'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">Deskripsi</th>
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
                    <?php foreach ($categories as $item): ?>
                        <tr>
                            <td class="font-mono text-strong"><?= e($item->kodeKategori) ?></td>
                            <td>
                                <span class="cell-primary"><?= e($item->namaKategori) ?></span>
                            </td>
                            <td class="text-muted">
                                <?= $item->deskripsi !== null ? e($item->deskripsi) : '—' ?>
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
                                            href="<?= e(route('kategori.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Edit</span>
                                        </a>

                                        <button
                                            type="button"
                                            class="btn <?= $item->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                                            data-dialog-open="kategori-toggle-dialog"
                                            data-dialog-title="<?= e($item->isActive ? 'Nonaktifkan Kategori Barang' : 'Aktifkan Kategori Barang') ?>"
                                            data-dialog-message="<?= e($item->isActive
                                                ? sprintf('Kategori %s (%s) memiliki %d SKU terdaftar dan akan dinonaktifkan sehingga tidak tampil pada pilihan barang baru.', $item->namaKategori, $item->kodeKategori, $item->totalBarang)
                                                : sprintf('Kategori %s (%s) akan diaktifkan kembali dan dapat dipilih saat menambah barang baru.', $item->namaKategori, $item->kodeKategori)) ?>"
                                            data-dialog-action="<?= e(route('kategori.toggle', ['id' => $item->id])) ?>"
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
            'routeName' => 'kategori.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'kategori',
        ]) ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
    <dialog
        id="kategori-toggle-dialog"
        class="modal-dialog"
        aria-labelledby="kategori-toggle-dialog-title"
        aria-describedby="kategori-toggle-dialog-message"
    >
        <div class="modal-header">
            <h3 id="kategori-toggle-dialog-title" class="modal-title" data-dialog-title-target>
                Konfirmasi Status Kategori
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
                    <p id="kategori-toggle-dialog-message" class="modal-message" data-dialog-message-target>
                        Apakah Anda yakin ingin mengubah status aktif kategori ini?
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
