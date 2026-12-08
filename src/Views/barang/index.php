<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Halaman Daftar Master Barang/Aset & Pemantauan Stok (M6).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var list<Barang> $items
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array{
 *     search: string,
 *     status_stok: string,
 *     kategori_id: string,
 *     lokasi_id: string,
 *     jenis_barang: string,
 *     kondisi: string,
 *     status: string,
 *     sort: string,
 *     dir: string
 * } $filters
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 * @var array{semua: int, tersedia: int, menipis: int, habis: int, kritis: int} $stockSummary
 * @var array<string, string> $jenisOptions
 * @var array<string, string> $kondisiOptions
 */

$canManage = can('admin');
$canOperationalUpdate = !$canManage && can('barang.operational_update');

$search = (string) ($filters['search'] ?? '');
$statusStokFilter = strtolower(trim((string) ($filters['status_stok'] ?? '')));
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$jenisFilter = (string) ($filters['jenis_barang'] ?? '');
$kondisiFilter = (string) ($filters['kondisi'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'nama_barang');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'ASC')) === 'DESC' ? 'DESC' : 'ASC';

$hasActiveFilters = $search !== ''
    || $statusStokFilter !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $jenisFilter !== ''
    || $kondisiFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'status_stok' => $statusStokFilter,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'jenis_barang' => $jenisFilter,
    'kondisi' => $kondisiFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $value): bool => $value !== '');

$perPageValue = (string) ($pagination['per_page'] ?? 10);

$buildChipUrl = static function (string $stockStatus) use (
    $search,
    $kategoriIdFilter,
    $lokasiIdFilter,
    $jenisFilter,
    $kondisiFilter,
    $statusFilter,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    return route('barang.index', [], array_filter([
        'search' => $search,
        'status_stok' => $stockStatus,
        'kategori_id' => $kategoriIdFilter,
        'lokasi_id' => $lokasiIdFilter,
        'jenis_barang' => $jenisFilter,
        'kondisi' => $kondisiFilter,
        'status' => $statusFilter,
        'sort' => $currentSort,
        'dir' => $currentDir,
        'per_page' => $perPageValue,
    ], static fn (string $value): bool => $value !== ''));
};

$buildSortUrl = static function (string $column) use (
    $search,
    $statusStokFilter,
    $kategoriIdFilter,
    $lokasiIdFilter,
    $jenisFilter,
    $kondisiFilter,
    $statusFilter,
    $currentSort,
    $currentDir,
    $perPageValue
): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('barang.index', [], array_filter([
        'search' => $search,
        'status_stok' => $statusStokFilter,
        'kategori_id' => $kategoriIdFilter,
        'lokasi_id' => $lokasiIdFilter,
        'jenis_barang' => $jenisFilter,
        'kondisi' => $kondisiFilter,
        'status' => $statusFilter,
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => $perPageValue,
    ], static fn (string $value): bool => $value !== ''));
};

$stockChips = [
    [
        'key' => '',
        'label' => 'Semua',
        'count' => (int) ($stockSummary['semua'] ?? 0),
        'active' => $statusStokFilter === '',
    ],
    [
        'key' => 'tersedia',
        'label' => 'Tersedia',
        'count' => (int) ($stockSummary['tersedia'] ?? 0),
        'active' => in_array($statusStokFilter, ['tersedia', 'available'], true),
    ],
    [
        'key' => 'menipis',
        'label' => 'Menipis',
        'count' => (int) ($stockSummary['menipis'] ?? 0),
        'active' => in_array($statusStokFilter, ['menipis', 'low_stock'], true),
    ],
    [
        'key' => 'habis',
        'label' => 'Habis',
        'count' => (int) ($stockSummary['habis'] ?? 0),
        'active' => in_array($statusStokFilter, ['habis', 'out_of_stock'], true),
    ],
];

if ($statusStokFilter === 'kritis') {
    $stockChips[] = [
        'key' => 'kritis',
        'label' => 'Menipis & Habis',
        'count' => (int) ($stockSummary['kritis'] ?? 0),
        'active' => true,
    ];
}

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
<section class="card" aria-labelledby="barang-list-heading">
    <div class="card-header">
        <div>
            <h2 id="barang-list-heading" class="card-title">Daftar Barang &amp; Aset</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> item sesuai filter aktif.
            </p>
        </div>

        <?php if ($canManage): ?>
            <a href="<?= e(route('barang.create')) ?>" class="btn btn--dark">
                <?= icon('plus', 16) ?>
                <span>Tambah Barang</span>
            </a>
        <?php endif; ?>
    </div>

    <div class="chip-bar" role="region" aria-label="Filter status stok">
        <div class="chip-group">
            <span class="chip-bar-label">Status Stok:</span>
            <?php foreach ($stockChips as $chip): ?>
                <a
                    href="<?= e($buildChipUrl($chip['key'])) ?>"
                    class="chip<?= $chip['active'] ? ' is-active' : '' ?>"
                    <?= $chip['active'] ? 'aria-current="true"' : '' ?>
                >
                    <span><?= e($chip['label']) ?></span>
                    <span class="chip-count tabular-nums"><?= e((string) $chip['count']) ?></span>
                </a>
            <?php endforeach; ?>
        </div>
    </div>

    <form method="GET" action="<?= e(route('barang.index')) ?>" class="filter-toolbar" role="search">
        <?php if ($statusStokFilter !== ''): ?>
            <input type="hidden" name="status_stok" value="<?= e($statusStokFilter) ?>">
        <?php endif; ?>
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="barang-filter-search" class="form-label">Pencarian SKU / Nama</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="barang-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari kode SKU atau nama barang/aset..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="barang-filter-kategori" class="form-label">Kategori</label>
                <select id="barang-filter-kategori" name="kategori_id" class="form-control">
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
                <label for="barang-filter-lokasi" class="form-label">Lokasi</label>
                <select id="barang-filter-lokasi" name="lokasi_id" class="form-control">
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
                <label for="barang-filter-jenis" class="form-label">Jenis</label>
                <select id="barang-filter-jenis" name="jenis_barang" class="form-control">
                    <option value="">Semua Jenis</option>
                    <?php foreach ($jenisOptions as $val => $label): ?>
                        <option
                            value="<?= e($val) ?>"
                            <?= $jenisFilter === $val ? 'selected' : '' ?>
                        >
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="barang-filter-kondisi" class="form-label">Kondisi</label>
                <select id="barang-filter-kondisi" name="kondisi" class="form-control">
                    <option value="">Semua Kondisi</option>
                    <?php foreach ($kondisiOptions as $val => $label): ?>
                        <option
                            value="<?= e($val) ?>"
                            <?= $kondisiFilter === $val ? 'selected' : '' ?>
                        >
                            <?= e($label) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="barang-filter-status" class="form-label">Status Aktif</label>
                <select id="barang-filter-status" name="status" class="form-control">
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
                        <a href="<?= e(route('barang.index')) ?>" class="btn btn--outline">Reset Filter</a>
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
                    Tidak ditemukan barang atau aset yang sesuai dengan kata kunci
                    <?php if ($search !== ''): ?>
                        <strong>“<?= e($search) ?>”</strong>
                    <?php endif; ?>
                    atau kombinasi filter yang dipilih.
                </p>
                <a href="<?= e(route('barang.index')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('box', 24) ?>
                </div>
                <h3 class="empty-state-title">Belum ada data barang</h3>
                <p class="empty-state-desc">
                    Daftarkan barang habis pakai maupun aset tetap beserta stok minimum dan lokasi penyimpanannya.
                </p>
                <?php if ($canManage): ?>
                    <a href="<?= e(route('barang.create')) ?>" class="btn btn--dark">
                        <?= icon('plus', 16) ?>
                        <span>Tambah Barang Pertama</span>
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
                                <span>Stok / Stok Min</span>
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
                        <th scope="col" class="text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $item): ?>
                        <?php
                        [$kondisiClass, $kondisiSymbol, $kondisiLabel] = $kondisiBadgeMeta($item->kondisi);
                        $isAset = $item->jenisBarang === Barang::JENIS_ASET;
                        ?>
                        <tr>
                            <td>
                                <span class="font-mono text-strong"><?= e($item->kodeBarang) ?></span>
                                <?php if (!$item->isActive): ?>
                                    <div class="cell-badges">
                                        <span class="badge badge--neutral">
                                            <span aria-hidden="true">✕</span>
                                            <span>Nonaktif</span>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a href="<?= e(route('barang.show', ['id' => $item->id])) ?>" class="cell-primary">
                                    <?= e($item->namaBarang) ?>
                                </a>
                                <div class="cell-badges">
                                    <span class="text-muted"><?= e($item->satuan) ?></span>
                                    <span class="badge <?= $isAset ? 'badge--info' : 'badge--neutral' ?>">
                                        <?= icon($isAset ? 'layers' : 'box', 12) ?>
                                        <span><?= e($item->jenisLabel()) ?></span>
                                    </span>
                                </div>
                            </td>
                            <td>
                                <span><?= e($item->namaKategori) ?></span>
                                <?php if ($item->kodeKategori !== ''): ?>
                                    <span class="cell-sub font-mono"><?= e($item->kodeKategori) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span><?= e($item->namaLokasi) ?></span>
                                <?php if ($item->kodeLokasi !== ''): ?>
                                    <span class="cell-sub font-mono"><?= e($item->kodeLokasi) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="stock-cell">
                                    <span class="stock-ratio tabular-nums">
                                        <strong><?= e((string) $item->stok) ?></strong> / <?= e((string) $item->stokMinimum) ?> <?= e($item->satuan) ?>
                                    </span>
                                    <?= $view->partial('partials/stock_badge', [
                                        'stok' => $item->stok,
                                        'stokMinimum' => $item->stokMinimum,
                                    ]) ?>
                                </div>
                            </td>
                            <td>
                                <span class="badge <?= e($kondisiClass) ?>">
                                    <span aria-hidden="true"><?= e($kondisiSymbol) ?></span>
                                    <span><?= e($kondisiLabel) ?></span>
                                </span>
                            </td>
                            <td class="text-right">
                                <div class="table-actions">
                                    <a
                                        href="<?= e(route('barang.show', ['id' => $item->id])) ?>"
                                        class="btn btn--outline btn--sm"
                                        title="Lihat detail dan kartu mutasi"
                                    >
                                        <?= icon('eye', 14) ?>
                                        <span>Detail</span>
                                    </a>

                                    <?php if ($canManage): ?>
                                        <a
                                            href="<?= e(route('barang.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Edit</span>
                                        </a>

                                        <button
                                            type="button"
                                            class="btn <?= $item->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                                            data-dialog-open="barang-toggle-dialog"
                                            data-dialog-title="<?= e($item->isActive ? 'Nonaktifkan Barang / Aset' : 'Aktifkan Barang / Aset') ?>"
                                            data-dialog-message="<?= e($item->isActive
                                                ? sprintf('Item %s (%s) akan dinonaktifkan dan tidak tampil di form transaksi masuk/keluar baru, sementara riwayat mutasi tetap tersimpan.', $item->namaBarang, $item->kodeBarang)
                                                : sprintf('Item %s (%s) akan diaktifkan kembali sehingga dapat dipilih pada transaksi masuk/keluar.', $item->namaBarang, $item->kodeBarang)) ?>"
                                            data-dialog-action="<?= e(route('barang.toggle', ['id' => $item->id])) ?>"
                                            data-dialog-method="PATCH"
                                            data-dialog-confirm-label="<?= e($item->isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan') ?>"
                                            data-dialog-confirm-variant="<?= e($item->isActive ? 'danger' : 'dark') ?>"
                                        >
                                            <span><?= e($item->isActive ? 'Nonaktifkan' : 'Aktifkan') ?></span>
                                        </button>
                                    <?php elseif ($canOperationalUpdate): ?>
                                        <a
                                            href="<?= e(route('barang.operational.edit', ['id' => $item->id])) ?>"
                                            class="btn btn--outline btn--sm"
                                        >
                                            <?= icon('edit', 14) ?>
                                            <span>Update Info</span>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'barang.index',
            'queryParams' => $activeQuery,
            'itemLabel' => 'barang',
        ]) ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
    <dialog
        id="barang-toggle-dialog"
        class="modal-dialog"
        aria-labelledby="barang-toggle-dialog-title"
        aria-describedby="barang-toggle-dialog-message"
    >
        <div class="modal-header">
            <h3 id="barang-toggle-dialog-title" class="modal-title" data-dialog-title-target>
                Konfirmasi Status Barang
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
                    <p id="barang-toggle-dialog-message" class="modal-message" data-dialog-message-target>
                        Apakah Anda yakin ingin mengubah status aktif barang ini?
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
