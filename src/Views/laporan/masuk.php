<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Laporan Tab 3: Rekapitulasi Barang Masuk (M9 — Admin & Pimpinan).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var string $activeTab
 * @var list<array<string, mixed>> $items
 * @var array{total_transaksi: int, total_baris: int, total_qty: int, total_nilai: string} $summary
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array<string, string> $filters
 * @var list<Pemasok> $suppliers
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 */

$search = (string) ($filters['search'] ?? '');
$tanggalDari = (string) ($filters['tanggal_dari'] ?? '');
$tanggalSampai = (string) ($filters['tanggal_sampai'] ?? '');
$pemasokIdFilter = (string) ($filters['pemasok_id'] ?? '');
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'tanggal_masuk');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$perPageValue = (string) ($pagination['per_page'] ?? 25);

$hasActiveFilters = $search !== ''
    || $tanggalDari !== ''
    || $tanggalSampai !== ''
    || $pemasokIdFilter !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'tanggal_dari' => $tanggalDari,
    'tanggal_sampai' => $tanggalSampai,
    'pemasok_id' => $pemasokIdFilter,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $v): bool => $v !== '');

$buildSortUrl = static function (string $column) use ($activeQuery, $currentSort, $currentDir, $perPageValue): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('laporan.masuk', [], array_merge($activeQuery, [
        'sort' => $column,
        'dir' => $nextDir,
        'per_page' => $perPageValue,
    ]));
};

$formatInt = static fn (int|float $val): string => number_format((float) $val, 0, ',', '.');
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
$formatRupiah = static function (?string $amount): string {
    if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
        return '—';
    }
    $numeric = (float) $amount;
    $hasFraction = abs($numeric - floor($numeric)) >= 0.005;

    return 'Rp ' . number_format($numeric, $hasFraction ? 2 : 0, ',', '.');
};
?>

<?= $view->partial('laporan/_tabs', ['activeTab' => $activeTab]) ?>

<section class="card" aria-labelledby="laporan-masuk-heading">
    <div class="card-header">
        <div>
            <h2 id="laporan-masuk-heading" class="card-title">Laporan Rekapitulasi Barang Masuk</h2>
            <p class="card-subtitle">
                Rincian penerimaan barang per pemasok, kategori, dan estimasi nilai pembelian.
            </p>
        </div>
    </div>

    <form method="GET" action="<?= e(route('laporan.masuk')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="masuk-filter-search" class="form-label">Cari Kode / Referensi / Pemasok / Barang</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="masuk-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari BM-..., surat jalan, pemasok, SKU, atau nama barang..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="masuk-filter-dari" class="form-label">Dari Tanggal</label>
                <input
                    id="masuk-filter-dari"
                    type="date"
                    name="tanggal_dari"
                    value="<?= e($tanggalDari) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="masuk-filter-sampai" class="form-label">Sampai Tanggal</label>
                <input
                    id="masuk-filter-sampai"
                    type="date"
                    name="tanggal_sampai"
                    value="<?= e($tanggalSampai) ?>"
                    class="form-control tabular-nums"
                >
            </div>
        </div>

        <div class="filter-row">
            <div class="filter-field">
                <label for="masuk-filter-pemasok" class="form-label">Pemasok</label>
                <select id="masuk-filter-pemasok" name="pemasok_id" class="form-control">
                    <option value="">Semua Pemasok</option>
                    <?php foreach ($suppliers as $sup): ?>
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
                <label for="masuk-filter-kategori" class="form-label">Kategori</label>
                <select id="masuk-filter-kategori" name="kategori_id" class="form-control">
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
                <label for="masuk-filter-lokasi" class="form-label">Lokasi Barang</label>
                <select id="masuk-filter-lokasi" name="lokasi_id" class="form-control">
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
                <label for="masuk-filter-status" class="form-label">Status Dokumen</label>
                <select id="masuk-filter-status" name="status" class="form-control">
                    <option value="">Selesai (Aktif)</option>
                    <option value="semua"<?= $statusFilter === 'semua' ? ' selected' : '' ?>>Semua Status</option>
                    <option value="dibatalkan"<?= $statusFilter === 'dibatalkan' ? ' selected' : '' ?>>Dibatalkan (Void)</option>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('laporan.masuk')) ?>" class="btn btn--outline">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="report-summary-strip" role="region" aria-label="Ringkasan barang masuk">
        <div class="report-summary-item">
            <span class="report-summary-label">Dokumen Selesai</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_transaksi'] ?? 0))) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Baris Item</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_baris'] ?? 0))) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Qty Masuk (Selesai)</span>
            <span class="report-summary-value tabular-nums text-positive">
                +<?= e($formatInt((int) ($summary['total_qty'] ?? 0))) ?> Unit
            </span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Estimasi Nilai Pembelian</span>
            <span class="report-summary-value tabular-nums">
                <?= e($formatRupiah((string) ($summary['total_nilai'] ?? '0'))) ?>
            </span>
        </div>
    </div>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('search', 24) ?></div>
                <h3 class="empty-state-title">Tidak ada rekap barang masuk yang cocok</h3>
                <p class="empty-state-desc">
                    Coba ubah rentang tanggal, pemasok, atau kategori yang dipilih.
                </p>
                <a href="<?= e(route('laporan.masuk')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('arrow-down-circle', 24) ?></div>
                <h3 class="empty-state-title">Belum ada data barang masuk</h3>
                <p class="empty-state-desc">
                    Rekapitulasi pembelian dan penerimaan barang dari pemasok akan tampil setelah transaksi masuk dicatat.
                </p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('tanggal_masuk')) ?>" class="sort-link<?= $currentSort === 'tanggal_masuk' ? ' is-sorted' : '' ?>">
                                <span>Tanggal</span>
                                <?php if ($currentSort === 'tanggal_masuk'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('kode_transaksi')) ?>" class="sort-link<?= $currentSort === 'kode_transaksi' ? ' is-sorted' : '' ?>">
                                <span>Kode Transaksi</span>
                                <?php if ($currentSort === 'kode_transaksi'): ?>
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
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_barang')) ?>" class="sort-link<?= $currentSort === 'nama_barang' ? ' is-sorted' : '' ?>">
                                <span>SKU &amp; Nama Barang</span>
                                <?php if ($currentSort === 'nama_barang'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('jumlah')) ?>" class="sort-link<?= $currentSort === 'jumlah' ? ' is-sorted' : '' ?>">
                                <span>Jumlah</span>
                                <?php if ($currentSort === 'jumlah'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">
                            <a href="<?= e($buildSortUrl('harga_satuan')) ?>" class="sort-link<?= $currentSort === 'harga_satuan' ? ' is-sorted' : '' ?>">
                                <span>Harga Satuan</span>
                                <?php if ($currentSort === 'harga_satuan'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                        <th scope="col" class="text-right">Subtotal</th>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('status')) ?>" class="sort-link<?= $currentSort === 'status' ? ' is-sorted' : '' ?>">
                                <span>Status</span>
                                <?php if ($currentSort === 'status'): ?>
                                    <span class="sort-indicator" aria-hidden="true"><?= $currentDir === 'ASC' ? '↑' : '↓' ?></span>
                                <?php endif; ?>
                            </a>
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($items as $row): ?>
                        <?php $isVoid = ($row['status'] ?? '') === 'dibatalkan'; ?>
                        <tr>
                            <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_masuk'] ?? ''))) ?></td>
                            <td>
                                <a
                                    href="<?= e(route('barang_masuk.show', ['id' => (int) ($row['transaksi_id'] ?? 0)])) ?>"
                                    class="cell-primary font-mono"
                                >
                                    <?= e((string) ($row['kode_transaksi'] ?? '')) ?>
                                </a>
                                <?php if (!empty($row['no_referensi'])): ?>
                                    <span class="cell-sub font-mono">Ref: <?= e((string) $row['no_referensi']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="text-strong"><?= e((string) ($row['nama_pemasok'] ?? '')) ?></span>
                                <?php if (!empty($row['kode_pemasok'])): ?>
                                    <span class="cell-sub font-mono"><?= e((string) $row['kode_pemasok']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a
                                    href="<?= e(route('barang.show', ['id' => (int) ($row['barang_id'] ?? 0)])) ?>"
                                    class="cell-primary"
                                >
                                    <?= e((string) ($row['nama_barang'] ?? '')) ?>
                                </a>
                                <span class="cell-sub">
                                    <span class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></span>
                                    · <?= e((string) ($row['nama_kategori'] ?? '')) ?>
                                    · <?= e((string) ($row['nama_lokasi'] ?? '')) ?>
                                </span>
                            </td>
                            <td class="text-right tabular-nums">
                                <span class="mutation-qty <?= $isVoid ? 'mutation-qty--void' : 'text-positive' ?>">
                                    +<?= e($formatInt((int) ($row['jumlah'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                                </span>
                            </td>
                            <td class="text-right tabular-nums"><?= e($formatRupiah($row['harga_satuan'] ?? null)) ?></td>
                            <td class="text-right tabular-nums text-strong"><?= e($formatRupiah($row['subtotal'] ?? null)) ?></td>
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
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'laporan.masuk',
            'queryParams' => $activeQuery,
            'perPageOptions' => [10, 25, 50],
            'itemLabel' => 'baris barang masuk',
        ]) ?>
    <?php endif; ?>
</section>
