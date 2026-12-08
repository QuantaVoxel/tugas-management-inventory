<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Laporan Tab 4: Rekapitulasi Barang Keluar (M9 — Admin & Pimpinan).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var string $activeTab
 * @var list<array<string, mixed>> $items
 * @var array{total_transaksi: int, total_baris: int, total_qty: int} $summary
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array<string, string> $filters
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 */

$search = (string) ($filters['search'] ?? '');
$tanggalDari = (string) ($filters['tanggal_dari'] ?? '');
$tanggalSampai = (string) ($filters['tanggal_sampai'] ?? '');
$penerimaFilter = (string) ($filters['penerima'] ?? '');
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'tanggal_keluar');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$perPageValue = (string) ($pagination['per_page'] ?? 25);

$hasActiveFilters = $search !== ''
    || $tanggalDari !== ''
    || $tanggalSampai !== ''
    || $penerimaFilter !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'tanggal_dari' => $tanggalDari,
    'tanggal_sampai' => $tanggalSampai,
    'penerima' => $penerimaFilter,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $v): bool => $v !== '');

$buildSortUrl = static function (string $column) use ($activeQuery, $currentSort, $currentDir, $perPageValue): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('laporan.keluar', [], array_merge($activeQuery, [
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
?>

<?= $view->partial('laporan/_tabs', ['activeTab' => $activeTab]) ?>

<section class="card" aria-labelledby="laporan-keluar-heading">
    <div class="card-header">
        <div>
            <h2 id="laporan-keluar-heading" class="card-title">Laporan Rekapitulasi Barang Keluar</h2>
            <p class="card-subtitle">
                Rincian distribusi dan pemakaian barang berdasarkan penerima/unit tujuan dan kategori.
            </p>
        </div>
    </div>

    <form method="GET" action="<?= e(route('laporan.keluar')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="keluar-filter-search" class="form-label">Cari Kode / SKU / Barang / Catatan</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="keluar-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari BK-..., SKU, nama barang, atau keperluan..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="keluar-filter-dari" class="form-label">Dari Tanggal</label>
                <input
                    id="keluar-filter-dari"
                    type="date"
                    name="tanggal_dari"
                    value="<?= e($tanggalDari) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="keluar-filter-sampai" class="form-label">Sampai Tanggal</label>
                <input
                    id="keluar-filter-sampai"
                    type="date"
                    name="tanggal_sampai"
                    value="<?= e($tanggalSampai) ?>"
                    class="form-control tabular-nums"
                >
            </div>
        </div>

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="keluar-filter-penerima" class="form-label">Penerima / Unit Tujuan</label>
                <input
                    id="keluar-filter-penerima"
                    type="text"
                    name="penerima"
                    value="<?= e($penerimaFilter) ?>"
                    class="form-control"
                    placeholder="Contoh: Divisi Operasional, Ruang IT..."
                >
            </div>

            <div class="filter-field">
                <label for="keluar-filter-kategori" class="form-label">Kategori</label>
                <select id="keluar-filter-kategori" name="kategori_id" class="form-control">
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
                <label for="keluar-filter-lokasi" class="form-label">Lokasi Asal</label>
                <select id="keluar-filter-lokasi" name="lokasi_id" class="form-control">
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
                <label for="keluar-filter-status" class="form-label">Status Dokumen</label>
                <select id="keluar-filter-status" name="status" class="form-control">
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
                        <a href="<?= e(route('laporan.keluar')) ?>" class="btn btn--outline">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="report-summary-strip" role="region" aria-label="Ringkasan barang keluar">
        <div class="report-summary-item">
            <span class="report-summary-label">Dokumen Selesai</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_transaksi'] ?? 0))) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Baris Item</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt((int) ($summary['total_baris'] ?? 0))) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Qty Keluar (Selesai)</span>
            <span class="report-summary-value tabular-nums text-danger">
                -<?= e($formatInt((int) ($summary['total_qty'] ?? 0))) ?> Unit
            </span>
        </div>
    </div>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('search', 24) ?></div>
                <h3 class="empty-state-title">Tidak ada rekap barang keluar yang cocok</h3>
                <p class="empty-state-desc">
                    Coba ubah rentang tanggal, nama penerima/unit, atau filter kategori yang dipilih.
                </p>
                <a href="<?= e(route('laporan.keluar')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('arrow-up-circle', 24) ?></div>
                <h3 class="empty-state-title">Belum ada data barang keluar</h3>
                <p class="empty-state-desc">
                    Rekapitulasi distribusi barang ke unit kerja akan tampil setelah transaksi barang keluar dicatat.
                </p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('tanggal_keluar')) ?>" class="sort-link<?= $currentSort === 'tanggal_keluar' ? ' is-sorted' : '' ?>">
                                <span>Tanggal</span>
                                <?php if ($currentSort === 'tanggal_keluar'): ?>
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
                            <a href="<?= e($buildSortUrl('penerima')) ?>" class="sort-link<?= $currentSort === 'penerima' ? ' is-sorted' : '' ?>">
                                <span>Penerima / Unit Tujuan</span>
                                <?php if ($currentSort === 'penerima'): ?>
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
                        <th scope="col">Petugas</th>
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
                            <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_keluar'] ?? ''))) ?></td>
                            <td>
                                <a
                                    href="<?= e(route('barang_keluar.show', ['id' => (int) ($row['transaksi_id'] ?? 0)])) ?>"
                                    class="cell-primary font-mono"
                                >
                                    <?= e((string) ($row['kode_transaksi'] ?? '')) ?>
                                </a>
                            </td>
                            <td>
                                <span class="text-strong"><?= e((string) ($row['penerima'] ?? '')) ?></span>
                                <?php if (!empty($row['catatan'])): ?>
                                    <span class="cell-sub"><?= e((string) $row['catatan']) ?></span>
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
                                <span class="mutation-qty <?= $isVoid ? 'mutation-qty--void' : 'text-danger' ?>">
                                    -<?= e($formatInt((int) ($row['jumlah'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                                </span>
                            </td>
                            <td><?= e((string) ($row['petugas_nama'] ?? '—')) ?></td>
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
            'routeName' => 'laporan.keluar',
            'queryParams' => $activeQuery,
            'perPageOptions' => [10, 25, 50],
            'itemLabel' => 'baris barang keluar',
        ]) ?>
    <?php endif; ?>
</section>
