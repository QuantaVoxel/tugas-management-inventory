<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Laporan Tab 1: Riwayat Mutasi Terpadu / Kartu Stok (M9).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var string $activeTab
 * @var list<array<string, mixed>> $items
 * @var array{total_baris: int, total_masuk_unit: int, total_keluar_unit: int, net_unit: int} $summary
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 * @var array<string, string> $filters
 * @var list<KategoriBarang> $categories
 * @var list<Lokasi> $locations
 * @var list<Barang> $barangOptions
 * @var string $printUrl
 * @var string $exportUrl
 */

$search = (string) ($filters['search'] ?? '');
$tanggalDari = (string) ($filters['tanggal_dari'] ?? '');
$tanggalSampai = (string) ($filters['tanggal_sampai'] ?? '');
$jenisMutasi = (string) ($filters['jenis_mutasi'] ?? '');
$barangIdFilter = (string) ($filters['barang_id'] ?? '');
$kategoriIdFilter = (string) ($filters['kategori_id'] ?? '');
$lokasiIdFilter = (string) ($filters['lokasi_id'] ?? '');
$statusFilter = (string) ($filters['status'] ?? '');
$currentSort = (string) ($filters['sort'] ?? 'tanggal_transaksi');
$currentDir = strtoupper((string) ($filters['dir'] ?? 'DESC')) === 'ASC' ? 'ASC' : 'DESC';
$perPageValue = (string) ($pagination['per_page'] ?? 25);

$hasActiveFilters = $search !== ''
    || $tanggalDari !== ''
    || $tanggalSampai !== ''
    || $jenisMutasi !== ''
    || $barangIdFilter !== ''
    || $kategoriIdFilter !== ''
    || $lokasiIdFilter !== ''
    || $statusFilter !== '';

$activeQuery = array_filter([
    'search' => $search,
    'tanggal_dari' => $tanggalDari,
    'tanggal_sampai' => $tanggalSampai,
    'jenis_mutasi' => $jenisMutasi,
    'barang_id' => $barangIdFilter,
    'kategori_id' => $kategoriIdFilter,
    'lokasi_id' => $lokasiIdFilter,
    'status' => $statusFilter,
    'sort' => $currentSort,
    'dir' => $currentDir,
], static fn (string $v): bool => $v !== '');

$buildSortUrl = static function (string $column) use ($activeQuery, $currentSort, $currentDir, $perPageValue): string {
    $nextDir = ($currentSort === $column && $currentDir === 'ASC') ? 'DESC' : 'ASC';

    return route('laporan.mutasi', [], array_merge($activeQuery, [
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

$totalBaris = (int) ($summary['total_baris'] ?? 0);
$totalMasuk = (int) ($summary['total_masuk_unit'] ?? 0);
$totalKeluar = (int) ($summary['total_keluar_unit'] ?? 0);
$netUnit = (int) ($summary['net_unit'] ?? ($totalMasuk - $totalKeluar));
?>

<?= $view->partial('laporan/_tabs', ['activeTab' => $activeTab]) ?>

<section class="card" aria-labelledby="laporan-mutasi-heading">
    <div class="card-header">
        <div>
            <h2 id="laporan-mutasi-heading" class="card-title">Riwayat Mutasi Terpadu (Kartu Stok)</h2>
            <p class="card-subtitle">
                Kronologis pergerakan barang masuk dan keluar berdasarkan filter tanggal, barang, kategori, dan lokasi.
            </p>
        </div>
    </div>

    <form method="GET" action="<?= e(route('laporan.mutasi')) ?>" class="filter-toolbar" role="search">
        <input type="hidden" name="per_page" value="<?= e($perPageValue) ?>">
        <input type="hidden" name="sort" value="<?= e($currentSort) ?>">
        <input type="hidden" name="dir" value="<?= e($currentDir) ?>">

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="mutasi-filter-search" class="form-label">Cari Kode / SKU / Barang / Pihak</label>
                <div class="input-group">
                    <span class="topbar-search-icon" aria-hidden="true">
                        <?= icon('search', 16) ?>
                    </span>
                    <input
                        id="mutasi-filter-search"
                        type="search"
                        name="search"
                        value="<?= e($search) ?>"
                        class="form-control form-control--search"
                        placeholder="Cari BM-/BK-, SKU, nama barang, pemasok, atau penerima..."
                    >
                </div>
            </div>

            <div class="filter-field">
                <label for="mutasi-filter-dari" class="form-label">Dari Tanggal</label>
                <input
                    id="mutasi-filter-dari"
                    type="date"
                    name="tanggal_dari"
                    value="<?= e($tanggalDari) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="mutasi-filter-sampai" class="form-label">Sampai Tanggal</label>
                <input
                    id="mutasi-filter-sampai"
                    type="date"
                    name="tanggal_sampai"
                    value="<?= e($tanggalSampai) ?>"
                    class="form-control tabular-nums"
                >
            </div>

            <div class="filter-field">
                <label for="mutasi-filter-jenis" class="form-label">Jenis Mutasi</label>
                <select id="mutasi-filter-jenis" name="jenis_mutasi" class="form-control">
                    <option value="">Semua Mutasi</option>
                    <option value="masuk"<?= $jenisMutasi === 'masuk' ? ' selected' : '' ?>>Barang Masuk (+)</option>
                    <option value="keluar"<?= $jenisMutasi === 'keluar' ? ' selected' : '' ?>>Barang Keluar (-)</option>
                </select>
            </div>
        </div>

        <div class="filter-row">
            <div class="filter-field filter-field--grow">
                <label for="mutasi-filter-barang" class="form-label">Barang / SKU</label>
                <select id="mutasi-filter-barang" name="barang_id" class="form-control">
                    <option value="">Semua Barang</option>
                    <?php foreach ($barangOptions as $brg): ?>
                        <option
                            value="<?= e((string) $brg->id) ?>"
                            <?= $barangIdFilter === (string) $brg->id ? 'selected' : '' ?>
                        >
                            <?= e($brg->kodeBarang) ?> — <?= e($brg->namaBarang) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="filter-field">
                <label for="mutasi-filter-kategori" class="form-label">Kategori</label>
                <select id="mutasi-filter-kategori" name="kategori_id" class="form-control">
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
                <label for="mutasi-filter-lokasi" class="form-label">Lokasi</label>
                <select id="mutasi-filter-lokasi" name="lokasi_id" class="form-control">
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
                <label for="mutasi-filter-status" class="form-label">Status Dokumen</label>
                <select id="mutasi-filter-status" name="status" class="form-control">
                    <option value="">Semua Status</option>
                    <option value="selesai"<?= $statusFilter === 'selesai' ? ' selected' : '' ?>>Selesai</option>
                    <option value="dibatalkan"<?= $statusFilter === 'dibatalkan' ? ' selected' : '' ?>>Dibatalkan</option>
                </select>
            </div>

            <div class="filter-field">
                <span class="form-label sr-only">Aksi filter</span>
                <div class="topbar-actions">
                    <button type="submit" class="btn btn--dark">Terapkan</button>
                    <?php if ($hasActiveFilters): ?>
                        <a href="<?= e(route('laporan.mutasi')) ?>" class="btn btn--outline">Reset</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </form>

    <div class="report-summary-strip" role="region" aria-label="Ringkasan hasil filter mutasi">
        <div class="report-summary-item">
            <span class="report-summary-label">Total Baris Mutasi</span>
            <span class="report-summary-value tabular-nums"><?= e($formatInt($totalBaris)) ?></span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Masuk (Selesai)</span>
            <span class="report-summary-value tabular-nums text-positive">+<?= e($formatInt($totalMasuk)) ?> Unit</span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Total Keluar (Selesai)</span>
            <span class="report-summary-value tabular-nums text-danger">-<?= e($formatInt($totalKeluar)) ?> Unit</span>
        </div>
        <div class="report-summary-item">
            <span class="report-summary-label">Selisih Bersih</span>
            <span class="report-summary-value tabular-nums">
                <?= e(($netUnit > 0 ? '+' : '') . $formatInt($netUnit)) ?> Unit
            </span>
        </div>
    </div>

    <?php if ($items === []): ?>
        <?php if ($hasActiveFilters): ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('search', 24) ?></div>
                <h3 class="empty-state-title">Tidak ada mutasi yang cocok</h3>
                <p class="empty-state-desc">
                    Coba ubah rentang tanggal atau kombinasi filter untuk menampilkan riwayat mutasi stok.
                </p>
                <a href="<?= e(route('laporan.mutasi')) ?>" class="btn btn--outline">Reset Semua Filter</a>
            </div>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-state-icon" aria-hidden="true"><?= icon('bar-chart', 24) ?></div>
                <h3 class="empty-state-title">Belum ada riwayat mutasi</h3>
                <p class="empty-state-desc">
                    Riwayat mutasi masuk dan keluar akan tercatat otomatis di sini setelah transaksi disimpan.
                </p>
            </div>
        <?php endif; ?>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('tanggal_transaksi')) ?>" class="sort-link<?= $currentSort === 'tanggal_transaksi' ? ' is-sorted' : '' ?>">
                                <span>Tanggal</span>
                                <?php if ($currentSort === 'tanggal_transaksi'): ?>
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
                            <a href="<?= e($buildSortUrl('jenis_mutasi')) ?>" class="sort-link<?= $currentSort === 'jenis_mutasi' ? ' is-sorted' : '' ?>">
                                <span>Mutasi</span>
                                <?php if ($currentSort === 'jenis_mutasi'): ?>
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
                        <th scope="col">
                            <a href="<?= e($buildSortUrl('nama_lokasi')) ?>" class="sort-link<?= $currentSort === 'nama_lokasi' ? ' is-sorted' : '' ?>">
                                <span>Lokasi</span>
                                <?php if ($currentSort === 'nama_lokasi'): ?>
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
                        <th scope="col">Pemasok / Penerima</th>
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
                        <?php
                        $isMasuk = ($row['jenis_mutasi'] ?? '') === 'masuk';
                        $isVoid = ($row['status'] ?? '') === 'dibatalkan';
                        $trxRoute = $isMasuk ? 'barang_masuk.show' : 'barang_keluar.show';
                        ?>
                        <tr>
                            <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_transaksi'] ?? ''))) ?></td>
                            <td>
                                <a
                                    href="<?= e(route($trxRoute, ['id' => (int) ($row['transaksi_id'] ?? 0)])) ?>"
                                    class="cell-primary font-mono"
                                >
                                    <?= e((string) ($row['kode_transaksi'] ?? '')) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($isMasuk): ?>
                                    <span class="badge badge--positive">
                                        <span aria-hidden="true">+</span>
                                        <span>Masuk</span>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge--warning">
                                        <span aria-hidden="true">-</span>
                                        <span>Keluar</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <a
                                    href="<?= e(route('barang.show', ['id' => (int) ($row['barang_id'] ?? 0)])) ?>"
                                    class="cell-primary"
                                >
                                    <?= e((string) ($row['nama_barang'] ?? '')) ?>
                                </a>
                                <span class="cell-sub font-mono">
                                    <?= e((string) ($row['kode_barang'] ?? '')) ?> · <?= e((string) ($row['nama_kategori'] ?? '')) ?>
                                </span>
                            </td>
                            <td>
                                <span><?= e((string) ($row['nama_lokasi'] ?? '')) ?></span>
                                <?php if (!empty($row['kode_lokasi'])): ?>
                                    <span class="cell-sub font-mono"><?= e((string) $row['kode_lokasi']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="text-right tabular-nums">
                                <span class="mutation-qty <?= $isVoid ? 'mutation-qty--void' : ($isMasuk ? 'text-positive' : 'text-danger') ?>">
                                    <?= e(($isMasuk ? '+' : '-') . $formatInt((int) ($row['jumlah'] ?? 0))) ?>
                                    <?= e((string) ($row['satuan'] ?? '')) ?>
                                </span>
                            </td>
                            <td>
                                <span class="text-strong"><?= e((string) ($row['pihak_terkait'] ?? '—')) ?></span>
                                <span class="cell-sub">Petugas: <?= e((string) ($row['petugas_nama'] ?? '—')) ?></span>
                            </td>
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
            'routeName' => 'laporan.mutasi',
            'queryParams' => $activeQuery,
            'perPageOptions' => [10, 25, 50],
            'itemLabel' => 'baris mutasi',
        ]) ?>
    <?php endif; ?>
</section>
