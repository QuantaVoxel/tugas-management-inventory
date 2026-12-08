<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Halaman Daftar Master Pemasok (M5).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<Pemasok> $suppliers
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{search: string, status: string, sort: string, dir: string} $filters
 */

$canManage = can('admin');
$search = (string) ($filters['search'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_pemasok');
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

    return route('pemasok.index', [], array_filter([
        'search' => $search,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => (string) ($pagination['per_page'] ?? 10),
    ], static fn (string $value): bool => $value !== ''));
};
?>
<section class="card" aria-labelledby="pemasok-list-heading">
    <div class="card-header">
        <div>
            <h2 id="pemasok-list-heading" class="card-title">Daftar Pemasok / Vendor</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> pemasok sesuai filter aktif.
            </p>
        </div>

        <?php if ($canManage): ?>
            <a href="<?= e(route('pemasok.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Tambah Pemasok</span>
            </a>
        <?php endif; ?>
    </div>

    <form method="GET" action="<?= e(route('pemasok.index')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e((string) ($pagination['per_page'] ?? 10)) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="pemasok-filter-search" class="form-label">Pencarian</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="pemasok-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode, nama pemasok, PIC, telepon, email, atau alamat..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="pemasok-filter-status" class="form-label">Status</label>
                <select id="pemasok-filter-status" name="status" class="form-control">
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
                        <a href="<?= e(route('pemasok.index')) ?>" class="btn btn--outline">Reset Filter</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <?php if ($suppliers === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('search', 24) ?>
                </div>
                <h3 class="empty-state-title">Tidak ada hasil yang cocok</h3>
                <p class="empty-state-desc">
                    Tidak ditemukan pemasok yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau filter status yang dipilih.
                </p>
                <a href="<?= e(route('pemasok.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('truck', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada data pemasok</h3>
                <p class="empty-state-desc">
                    Tambahkan data vendor atau rekanan pengadaan sebagai referensi pencatatan transaksi barang masuk.
                </p>
                <?php if ($canManage): ?>
                    <a href="<?= e(route('pemasok.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Tambah Pemasok Pertama</span>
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
                            <a href="<?= e($buildSortUrl('kode_pemasok')) ?>" class="sort-link<?= $currentSort === 'kode_pemasok' ? ' is-sorted' : '' ?>">
                                <span>Kode</span>
                                <?php if ($currentSort === 'kode_pemasok'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_pemasok')) ?>" class="sort-link<?= $currentSort === 'nama_pemasok' ? ' is-sorted' : '' ?>">
                                <span>Nama Pemasok</span>
                                <?php if ($currentSort === 'nama_pemasok'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kontak_pic')) ?>" class="sort-link<?= $currentSort === 'kontak_pic' ? ' is-sorted' : '' ?>">
                                <span>Kontak PIC</span>
                                <?php if ($currentSort === 'kontak_pic'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">Telepon &amp; Email</th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('total_barang_masuk')) ?>" class="sort-link<?= $currentSort === 'total_barang_masuk' ? ' is-sorted' : '' ?>">
                                <span>Relasi Masuk</span>
                                <?php if ($currentSort === 'total_barang_masuk'): ?>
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
                    <?php foreach ($suppliers as $item): ?>
                        <tr>
                            <td class="font-mono text-strong"><?= e($item->kodePemasok) ?></td>
                            <td>
                                <span class="cell-primary"><?= e($item->namaPemasok) ?></span>
                                <?php if ($item->alamat !== null): ?>
                                    <span class="cell-sub"><?= e($item->alamat) ?></span>
                                <?php endif; ?>
                            </td>
                            <td><?= $item->kontakPic !== null ? e($item->kontakPic) : '—' ?></td>
                            <td>
                                <?php if ($item->telepon === null && $item->email === null): ?>
                                    <span class="text-muted">—</span>
                                <?php else: ?>
                                    <div class="contact-stack">
                                        <?php if ($item->telepon !== null): ?>
                                            <span class="tabular-nums"><?= e($item->telepon) ?></span>
                                        <?php endif; ?>
                                        <?php if ($item->email !== null): ?>
                                            <span class="cell-sub"><?= e($item->email) ?></span>
                                        <?php endif; ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular-nums">
                                <strong><?= e((string) $item->totalBarangMasuk) ?></strong> transaksi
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
                                            href="<?= e(route('pemasok.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Edit</span>
                                        </a>

                                        <button
                                            type="button"
                                            class="btn <?= $item->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                                            data-dialog-open="pemasok-toggle-dialog"
                                            data-dialog-title="<?= e($item->isActive ? 'Nonaktifkan Pemasok' : 'Aktifkan Pemasok') ?>"
                                            data-dialog-message="<?= e($item->isActive
                                                ? sprintf('Pemasok %s (%s) memiliki %d transaksi masuk dan akan dinonaktifkan sehingga tidak tampil pada form barang masuk baru.', $item->namaPemasok, $item->kodePemasok, $item->totalBarangMasuk)
                                                : sprintf('Pemasok %s (%s) akan diaktifkan kembali dan dapat dipilih pada transaksi barang masuk baru.', $item->namaPemasok, $item->kodePemasok)) ?>"
                                            data-dialog-action="<?= e(route('pemasok.toggle', ['id' => $item->id])) ?>"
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
            'routeName' => 'pemasok.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'pemasok',
        ]) ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
    <dialog
        id="pemasok-toggle-dialog"
        class="modal-dialog"
        aria-labelledby="pemasok-toggle-dialog-title"
        aria-describedby="pemasok-toggle-dialog-message"
    >
        <div class="modal-header">
            <h3 id="pemasok-toggle-dialog-title" class="modal-title" data-dialog-title-target>
                Konfirmasi Status Pemasok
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
                    <p id="pemasok-toggle-dialog-message" class="modal-message" data-dialog-message-target>
                        Apakah Anda yakin ingin mengubah status aktif pemasok ini?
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
