<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;

/**
 * Halaman Detail Barang/Aset & Kartu Riwayat Mutasi Item (M6).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var Barang $barang
 * @var list<array{
 *     jenis_mutasi: string,
 *     transaksi_id: int,
 *     kode_transaksi: string,
 *     tanggal_transaksi: string,
 *     pihak_terkait: string,
 *     jumlah: int,
 *     harga_satuan: ?string,
 *     status: string,
 *     petugas: string,
 *     keterangan: ?string,
 *     created_at: string
 * }> $mutations
 * @var array{total: int, page: int, per_page: int, total_pages: int} $pagination
 */

$canManage = can('admin');
$canOperationalUpdate = !$canManage && can('barang.operational_update');
$canCreateMasuk = can('barang_masuk.create');
$canCreateKeluar = can('barang_keluar.create');

$formatRupiah = static function (?string $amount): string {
    if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
        return 'Belum ditetapkan';
    }

    $numeric = (float) $amount;
    $hasFraction = abs($numeric - floor($numeric)) >= 0.005;

    return 'Rp ' . number_format($numeric, $hasFraction ? 2 : 0, ',', '.');
};

$estimatedTotalValue = null;
if ($barang->hargaSatuan !== null && is_numeric($barang->hargaSatuan)) {
    $estimatedTotalValue = number_format($barang->stok * (float) $barang->hargaSatuan, 2, '.', '');
}

$formatDate = static function (?string $value, string $format = 'd M Y'): string {
    if ($value === null || trim($value) === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format($format);
    } catch (Throwable) {
        return $value;
    }
};

[$kondisiClass, $kondisiSymbol, $kondisiLabel] = match ($barang->kondisi) {
    Barang::KONDISI_BAIK => ['badge--positive', '●', 'Baik'],
    Barang::KONDISI_RUSAK_RINGAN => ['badge--warning', '▲', 'Rusak Ringan'],
    Barang::KONDISI_DALAM_PERBAIKAN => ['badge--info', '◆', 'Dalam Perbaikan'],
    Barang::KONDISI_RUSAK_BERAT => ['badge--danger', '✕', 'Rusak Berat'],
    default => ['badge--neutral', '●', $barang->kondisiLabel()],
};

$isAset = $barang->jenisBarang === Barang::JENIS_ASET;
?>
<div class="page-toolbar">
    <a href="<?= e(route('barang.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Barang</span>
    </a>

    <div class="topbar-actions">
        <?php if ($canCreateMasuk && $barang->isActive): ?>
            <a
                href="<?= e(route('barang_masuk.create', [], ['barang_id' => (string) $barang->id])) ?>"
                class="btn btn--outline btn--sm"
            >
                <?= icon('plus', 14) ?>
                <span>Catat Barang Masuk</span>
            </a>
        <?php endif; ?>

        <?php if ($canCreateKeluar && $barang->isActive && $barang->stok > 0): ?>
            <a
                href="<?= e(route('barang_keluar.create', [], ['barang_id' => (string) $barang->id])) ?>"
                class="btn btn--outline btn--sm"
            >
                <?= icon('plus', 14) ?>
                <span>Catat Barang Keluar</span>
            </a>
        <?php endif; ?>

        <?php if ($canManage): ?>
            <a
                href="<?= e(route('barang.edit', ['id' => $barang->id])) ?>"
                class="btn btn--dark btn--sm"
            >
                <?= icon('edit', 14) ?>
                <span>Edit Barang</span>
            </a>

            <button
                type="button"
                class="btn <?= $barang->isActive ? 'btn--danger-outline' : 'btn--outline' ?> btn--sm"
                data-dialog-open="barang-show-toggle-dialog"
                data-dialog-title="<?= e($barang->isActive ? 'Nonaktifkan Barang / Aset' : 'Aktifkan Barang / Aset') ?>"
                data-dialog-message="<?= e($barang->isActive
                    ? sprintf('Item %s (%s) akan dinonaktifkan dan tidak tampil pada form transaksi masuk/keluar baru.', $barang->namaBarang, $barang->kodeBarang)
                    : sprintf('Item %s (%s) akan diaktifkan kembali sehingga dapat dipakai pada transaksi masuk/keluar.', $barang->namaBarang, $barang->kodeBarang)) ?>"
                data-dialog-action="<?= e(route('barang.toggle', ['id' => $barang->id])) ?>"
                data-dialog-method="PATCH"
                data-dialog-confirm-label="<?= e($barang->isActive ? 'Ya, Nonaktifkan' : 'Ya, Aktifkan') ?>"
                data-dialog-confirm-variant="<?= e($barang->isActive ? 'danger' : 'dark') ?>"
            >
                <span><?= e($barang->isActive ? 'Nonaktifkan' : 'Aktifkan') ?></span>
            </button>
        <?php elseif ($canOperationalUpdate): ?>
            <a
                href="<?= e(route('barang.operational.edit', ['id' => $barang->id])) ?>"
                class="btn btn--dark btn--sm"
            >
                <?= icon('edit', 14) ?>
                <span>Update Info</span>
            </a>
        <?php endif; ?>
    </div>
</div>

<section aria-label="Ringkasan Status Stok Barang">
    <div class="grid-3">
        <article class="card card--dark kpi-card">
            <div class="kpi-header">
                <span class="kpi-icon-circle" aria-hidden="true">
                    <?= icon('box', 18) ?>
                </span>
                <?= $view->partial('partials/stock_badge', [
                    'stok' => $barang->stok,
                    'stokMinimum' => $barang->stokMinimum,
                ]) ?>
            </div>
            <div>
                <p class="kpi-label">Stok Saat Ini</p>
                <div class="kpi-value tabular-nums">
                    <?= e((string) $barang->stok) ?> <?= e($barang->satuan) ?>
                </div>
            </div>
            <div class="kpi-sub">
                <span>Saldo persediaan tercatat pada sistem</span>
            </div>
        </article>

        <article class="card kpi-card">
            <div class="kpi-header">
                <span class="kpi-icon-circle kpi-icon-circle--warning" aria-hidden="true">
                    <?= icon('alert-triangle', 18) ?>
                </span>
            </div>
            <div>
                <p class="kpi-label">Stok Minimum</p>
                <div class="kpi-value tabular-nums">
                    <?= e((string) $barang->stokMinimum) ?> <?= e($barang->satuan) ?>
                </div>
            </div>
            <div class="kpi-sub">
                <span>Batas ambang peringatan restock item</span>
            </div>
        </article>

        <article class="card kpi-card">
            <div class="kpi-header">
                <span class="kpi-icon-circle kpi-icon-circle--info" aria-hidden="true">
                    <?= icon('bar-chart', 18) ?>
                </span>
            </div>
            <div>
                <p class="kpi-label">Estimasi Nilai Persediaan</p>
                <div class="kpi-value tabular-nums">
                    <?= e($formatRupiah($estimatedTotalValue)) ?>
                </div>
            </div>
            <div class="kpi-sub tabular-nums">
                <?php if ($barang->hargaSatuan !== null): ?>
                    <span>Harga satuan referensi: <?= e($formatRupiah($barang->hargaSatuan)) ?></span>
                <?php else: ?>
                    <span>Harga satuan referensi belum diisi</span>
                <?php endif; ?>
            </div>
        </article>
    </div>
</section>

<section class="card" aria-labelledby="barang-profile-heading">
    <div class="item-hero-header">
        <div>
            <span class="item-sku-pill">SKU: <?= e($barang->kodeBarang) ?></span>
            <h2 id="barang-profile-heading" class="item-hero-title"><?= e($barang->namaBarang) ?></h2>
            <div class="item-hero-meta">
                <span class="badge <?= $isAset ? 'badge--info' : 'badge--neutral' ?>">
                    <?= icon($isAset ? 'layers' : 'box', 12) ?>
                    <span><?= e($barang->jenisLabel()) ?></span>
                </span>
                <span class="badge <?= e($kondisiClass) ?>">
                    <span aria-hidden="true"><?= e($kondisiSymbol) ?></span>
                    <span><?= e($kondisiLabel) ?></span>
                </span>
                <?php if ($barang->isActive): ?>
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
            </div>
        </div>
    </div>

    <dl class="detail-list">
        <div class="detail-row">
            <dt class="detail-label">Kategori Barang</dt>
            <dd class="detail-value">
                <?= e($barang->namaKategori) ?>
                <?php if ($barang->kodeKategori !== ''): ?>
                    <span class="text-muted font-mono">(<?= e($barang->kodeKategori) ?>)</span>
                <?php endif; ?>
            </dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Lokasi Penyimpanan</dt>
            <dd class="detail-value">
                <?= e($barang->namaLokasi) ?>
                <?php if ($barang->kodeLokasi !== ''): ?>
                    <span class="text-muted font-mono">(<?= e($barang->kodeLokasi) ?>)</span>
                <?php endif; ?>
            </dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Satuan Pengukuran</dt>
            <dd class="detail-value"><?= e($barang->satuan) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Harga Satuan Referensi</dt>
            <dd class="detail-value tabular-nums"><?= e($formatRupiah($barang->hargaSatuan)) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Keterangan / Spesifikasi</dt>
            <dd class="detail-value"><?= $barang->keterangan !== null ? e($barang->keterangan) : '—' ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Terdaftar Sejak</dt>
            <dd class="detail-value tabular-nums"><?= e($formatDate($barang->createdAt, 'd M Y, H:i')) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Terakhir Diperbarui</dt>
            <dd class="detail-value tabular-nums"><?= e($formatDate($barang->updatedAt, 'd M Y, H:i')) ?></dd>
        </div>
    </dl>
</section>

<section class="card" aria-labelledby="barang-mutations-heading">
    <div class="card-header">
        <div>
            <h2 id="barang-mutations-heading" class="card-title">Kartu Riwayat Mutasi Item</h2>
            <p class="card-subtitle tabular-nums">
                Total <?= e((string) ($pagination['total'] ?? 0)) ?> riwayat transaksi masuk &amp; keluar untuk SKU
                <span class="font-mono"><?= e($barang->kodeBarang) ?></span>.
            </p>
        </div>
    </div>

    <?php if ($mutations === []): ?>
        <div class="empty-state">
            <div class="empty-state-icon" aria-hidden="true">
                <?= icon('file-text', 24) ?>
            </div>
            <h3 class="empty-state-title">Belum ada riwayat mutasi</h3>
            <p class="empty-state-desc">
                Barang ini belum tercatat dalam transaksi barang masuk maupun barang keluar.
            </p>
            <?php if ($canCreateMasuk && $barang->isActive): ?>
                <a
                    href="<?= e(route('barang_masuk.create', [], ['barang_id' => (string) $barang->id])) ?>"
                    class="btn btn--dark"
                >
                    <?= icon('plus', 16) ?>
                    <span>Catat Barang Masuk Pertama</span>
                </a>
            <?php endif; ?>
        </div>
    <?php else: ?>
        <div class="table-wrap">
            <table class="data-table">
                <thead>
                    <tr>
                        <th scope="col">Tanggal</th>
                        <th scope="col">Kode Transaksi</th>
                        <th scope="col">Mutasi</th>
                        <th scope="col">Pemasok / Penerima</th>
                        <th scope="col" class="text-right">Jumlah</th>
                        <th scope="col" class="text-right">Harga Satuan</th>
                        <th scope="col">Petugas</th>
                        <th scope="col">Status</th>
                        <th scope="col">Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($mutations as $mut): ?>
                        <?php
                        $isMasuk = $mut['jenis_mutasi'] === 'masuk';
                        $isVoid = $mut['status'] === 'dibatalkan';
                        $txRoute = $isMasuk
                            ? route('barang_masuk.show', ['id' => $mut['transaksi_id']])
                            : route('barang_keluar.show', ['id' => $mut['transaksi_id']]);
                        ?>
                        <tr>
                            <td class="tabular-nums"><?= e($formatDate($mut['tanggal_transaksi'], 'd M Y')) ?></td>
                            <td>
                                <a href="<?= e($txRoute) ?>" class="cell-primary font-mono">
                                    <?= e($mut['kode_transaksi']) ?>
                                </a>
                            </td>
                            <td>
                                <?php if ($isMasuk): ?>
                                    <span class="badge badge--positive">
                                        <span aria-hidden="true">+</span>
                                        <span>Masuk</span>
                                    </span>
                                <?php else: ?>
                                    <span class="badge badge--danger">
                                        <span aria-hidden="true">-</span>
                                        <span>Keluar</span>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td><?= e($mut['pihak_terkait']) ?></td>
                            <td class="text-right tabular-nums">
                                <span class="mutation-qty<?= $isVoid ? ' mutation-qty--void' : ($isMasuk ? ' text-positive' : ' text-danger') ?>">
                                    <?= e(($isMasuk ? '+' : '-') . (string) $mut['jumlah']) ?> <?= e($barang->satuan) ?>
                                </span>
                            </td>
                            <td class="text-right tabular-nums text-muted">
                                <?= $mut['harga_satuan'] !== null ? e($formatRupiah($mut['harga_satuan'])) : '—' ?>
                            </td>
                            <td><?= e($mut['petugas']) ?></td>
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
                            <td class="text-muted">
                                <?= $mut['keterangan'] !== null ? e($mut['keterangan']) : '—' ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <?= $view->partial('partials/pagination', [
            'pagination' => $pagination,
            'routeName' => 'barang.show',
            'routeParams' => ['id' => $barang->id],
            'itemLabel' => 'mutasi',
        ]) ?>
    <?php endif; ?>
</section>

<?php if ($canManage): ?>
    <dialog
        id="barang-show-toggle-dialog"
        class="modal-dialog"
        aria-labelledby="barang-show-toggle-dialog-title"
        aria-describedby="barang-show-toggle-dialog-message"
    >
        <div class="modal-header">
            <h3 id="barang-show-toggle-dialog-title" class="modal-title" data-dialog-title-target>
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
                    <p id="barang-show-toggle-dialog-message" class="modal-message" data-dialog-message-target>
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
