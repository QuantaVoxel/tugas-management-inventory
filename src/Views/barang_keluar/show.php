<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\BarangKeluar;

/**
 * Halaman Detail Transaksi Barang Keluar & Dialog Void Admin (M8).
 *
 * @var BarangKeluar $transaksi
 */

$canVoid = can('admin') && $transaksi->isCompleted();
$isVoided = $transaksi->isVoided();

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

$alasanValue = (string) old_raw('alasan_batal', '');
$alasanError = field_error('alasan_batal');
?>
<div class="page-toolbar">
    <a href="<?= e(route('barang_keluar.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Barang Keluar</span>
    </a>

    <div class="topbar-actions">
        <a href="<?= e(route('barang_keluar.print', ['id' => $transaksi->id])) ?>" class="btn btn--outline btn--sm">
            <?= icon('printer', 14) ?>
            <span>Cetak Bukti</span>
        </a>

        <?php if ($canVoid): ?>
            <button
                type="button"
                class="btn btn--danger-outline btn--sm"
                data-dialog-open="void-barang-keluar-dialog"
            >
                <?= icon('x-circle', 14) ?>
                <span>Batalkan Transaksi (Void)</span>
            </button>
        <?php endif; ?>
    </div>
</div>

<?php if ($isVoided): ?>
    <section class="void-audit-banner" role="region" aria-label="Audit Pembatalan Transaksi">
        <span class="void-audit-icon" aria-hidden="true">
            <?= icon('x-circle', 18) ?>
        </span>
        <div class="void-audit-content">
            <h2 class="void-audit-title">Transaksi Dibatalkan (Void)</h2>
            <p class="void-audit-meta">
                Dibatalkan oleh
                <strong><?= e($transaksi->dibatalkanOlehNama ?? ('Admin #' . (string) ($transaksi->dibatalkanOleh ?? ''))) ?></strong>
                pada <span class="tabular-nums"><?= e($formatDate($transaksi->dibatalkanPada, 'd M Y, H:i')) ?></span>.
                Seluruh kuantitas barang keluar telah dikembalikan ke stok persediaan.
            </p>
            <div class="void-audit-reason">
                <strong>Alasan Pembatalan:</strong> <?= e($transaksi->alasanBatal ?? '—') ?>
            </div>
        </div>
    </section>
<?php endif; ?>

<section class="card" aria-labelledby="bk-detail-heading">
    <div class="tx-doc-hero">
        <div class="tx-doc-title-group">
            <span class="item-sku-pill">DOKUMEN BARANG KELUAR</span>
            <h2 id="bk-detail-heading" class="tx-doc-code"><?= e($transaksi->kodeTransaksi) ?></h2>
            <div class="tx-doc-badges">
                <?php if ($isVoided): ?>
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
                <span class="text-muted">Dicatat oleh <strong><?= e($transaksi->petugasNama) ?></strong></span>
            </div>
        </div>

        <div class="tx-doc-metrics">
            <div class="tx-doc-metric">
                <span class="tx-summary-label">Jumlah Jenis Item</span>
                <span class="tx-summary-value tabular-nums"><?= e((string) $transaksi->totalItems) ?> item</span>
            </div>
            <div class="tx-doc-metric">
                <span class="tx-summary-label">Total Kuantitas Keluar</span>
                <span class="tx-summary-value tabular-nums">-<?= e((string) $transaksi->totalUnit) ?> unit</span>
            </div>
        </div>
    </div>

    <dl class="detail-list">
        <div class="detail-row">
            <dt class="detail-label">Tanggal Keluar</dt>
            <dd class="detail-value tabular-nums"><?= e($formatDate($transaksi->tanggalKeluar)) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Penerima / Unit Tujuan</dt>
            <dd class="detail-value"><?= e($transaksi->penerima) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Petugas Pencatat</dt>
            <dd class="detail-value"><?= e($transaksi->petugasNama) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Waktu Pencatatan</dt>
            <dd class="detail-value tabular-nums"><?= e($formatDate($transaksi->createdAt, 'd M Y, H:i')) ?></dd>
        </div>

        <div class="detail-row">
            <dt class="detail-label">Catatan / Keperluan</dt>
            <dd class="detail-value"><?= $transaksi->catatan !== null ? e($transaksi->catatan) : '—' ?></dd>
        </div>
    </dl>
</section>

<section class="card" aria-labelledby="bk-items-detail-heading">
    <div class="card-header">
        <div>
            <h2 id="bk-items-detail-heading" class="card-title">Rincian Item Barang Keluar</h2>
            <p class="card-subtitle tabular-nums">
                Menampilkan <?= e((string) count($transaksi->details)) ?> baris item pada dokumen <?= e($transaksi->kodeTransaksi) ?>.
            </p>
        </div>
    </div>

    <div class="table-wrap">
        <table class="data-table">
            <thead>
                <tr>
                    <th scope="col">#</th>
                    <th scope="col">SKU / Kode</th>
                    <th scope="col">Nama Barang</th>
                    <th scope="col">Lokasi</th>
                    <th scope="col" class="text-right">Jumlah Keluar</th>
                    <th scope="col">Catatan Baris</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($transaksi->details as $index => $detail): ?>
                    <tr>
                        <td class="tabular-nums"><?= e((string) ($index + 1)) ?></td>
                        <td>
                            <span class="font-mono text-strong"><?= e($detail->kodeBarang) ?></span>
                        </td>
                        <td>
                            <a href="<?= e(route('barang.show', ['id' => $detail->barangId])) ?>" class="cell-primary">
                                <?= e($detail->namaBarang) ?>
                            </a>
                        </td>
                        <td><?= $detail->namaLokasi !== '' ? e($detail->namaLokasi) : '—' ?></td>
                        <td class="text-right tabular-nums">
                            <span class="mutation-qty<?= $isVoided ? ' mutation-qty--void' : ' text-danger' ?>">
                                -<?= e((string) $detail->jumlah) ?> <?= e($detail->satuan) ?>
                            </span>
                        </td>
                        <td class="text-muted">
                            <?= $detail->keterangan !== null ? e($detail->keterangan) : '—' ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot>
                <tr class="tx-table-tfoot">
                    <td colspan="4">Total Keseluruhan (<?= e((string) $transaksi->totalItems) ?> jenis item)</td>
                    <td class="text-right tabular-nums">-<?= e((string) $transaksi->totalUnit) ?> unit</td>
                    <td></td>
                </tr>
            </tfoot>
        </table>
    </div>
</section>

<?php if ($canVoid): ?>
    <dialog
        id="void-barang-keluar-dialog"
        class="modal-dialog"
        aria-labelledby="void-bk-dialog-title"
        aria-describedby="void-bk-dialog-warning"
    >
        <div class="modal-header">
            <h3 id="void-bk-dialog-title" class="modal-title">Batalkan Transaksi Barang Keluar (Void)</h3>
            <button type="button" class="modal-close" data-dialog-close aria-label="Tutup dialog">
                <?= icon('x', 18) ?>
            </button>
        </div>

        <form method="POST" action="<?= e(route('barang_keluar.void', ['id' => $transaksi->id])) ?>">
            <?= csrf_field() ?>

            <div class="modal-body">
                <div id="void-bk-dialog-warning" class="modal-warning-box modal-warning-box--danger">
                    <?= icon('alert-triangle', 18) ?>
                    <div>
                        <p class="modal-message">
                            <strong>Peringatan Dampak Pengembalian Stok:</strong> Pembatalan dokumen
                            <span class="font-mono"><?= e($transaksi->kodeTransaksi) ?></span> akan
                            <strong>mengembalikan (menambah kembali) stok</strong> sebanyak
                            <strong class="tabular-nums"><?= e((string) $transaksi->totalUnit) ?> unit</strong>
                            ke saldo persediaan barang.
                        </p>
                    </div>
                </div>

                <div class="form-group">
                    <label for="void-bk-alasan" class="form-label">
                        Alasan Pembatalan<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <textarea
                        id="void-bk-alasan"
                        name="alasan_batal"
                        rows="3"
                        required
                        placeholder="Jelaskan alasan pembatalan transaksi (mis. permintaan dibatalkan unit tujuan)..."
                        class="form-control<?= $alasanError !== null ? ' is-invalid' : '' ?>"
                        <?= $alasanError !== null ? 'aria-invalid="true" aria-describedby="void-bk-alasan-error"' : '' ?>
                    ><?= e($alasanValue) ?></textarea>
                    <?php if ($alasanError !== null): ?>
                        <p id="void-bk-alasan-error" class="field-error"><?= e($alasanError) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn--outline" data-dialog-close>Batal</button>
                <button type="submit" class="btn btn--danger" data-loading-text="Membatalkan...">
                    Ya, Batalkan Transaksi
                </button>
            </div>
        </form>
    </dialog>
<?php endif; ?>
