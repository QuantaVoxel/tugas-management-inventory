<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\BarangKeluar;

/**
 * Halaman Cetak Bukti Pengeluaran / Serah Terima Barang (M8 — menggunakan layouts/print.php).
 *
 * @var BarangKeluar $transaksi
 */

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
?>
<?php if ($isVoided): ?>
    <div class="print-void-notice" role="note">
        <strong>PERHATIAN — DOKUMEN DIBATALKAN (VOID):</strong>
        Transaksi ini dibatalkan oleh
        <strong><?= e($transaksi->dibatalkanOlehNama ?? ('Admin #' . (string) ($transaksi->dibatalkanOleh ?? ''))) ?></strong>
        pada <span class="tabular-nums"><?= e($formatDate($transaksi->dibatalkanPada, 'd M Y, H:i')) ?></span>.
        Alasan: <?= e($transaksi->alasanBatal ?? '—') ?>
    </div>
<?php endif; ?>

<section class="print-doc-meta-grid" aria-label="Informasi Dokumen Pengeluaran">
    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Kode Transaksi</span>
        <span class="print-doc-meta-value font-mono"><?= e($transaksi->kodeTransaksi) ?></span>
    </div>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Tanggal Pengeluaran</span>
        <span class="print-doc-meta-value tabular-nums"><?= e($formatDate($transaksi->tanggalKeluar)) ?></span>
    </div>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Penerima / Unit Tujuan</span>
        <span class="print-doc-meta-value"><?= e($transaksi->penerima) ?></span>
    </div>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Petugas Gudang</span>
        <span class="print-doc-meta-value"><?= e($transaksi->petugasNama) ?></span>
    </div>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Waktu Pencatatan</span>
        <span class="print-doc-meta-value tabular-nums"><?= e($formatDate($transaksi->createdAt, 'd M Y, H:i')) ?></span>
    </div>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Status Dokumen</span>
        <span class="print-doc-meta-value">
            <?= $isVoided ? '✕ Dibatalkan (Void)' : '✓ Selesai' ?>
        </span>
    </div>
</section>

<table class="data-table">
    <thead>
        <tr>
            <th scope="col">No</th>
            <th scope="col">SKU</th>
            <th scope="col">Nama Barang</th>
            <th scope="col">Lokasi</th>
            <th scope="col" class="text-right">Jumlah Keluar</th>
            <th scope="col">Catatan</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($transaksi->details as $index => $detail): ?>
            <tr>
                <td class="tabular-nums"><?= e((string) ($index + 1)) ?></td>
                <td class="font-mono"><?= e($detail->kodeBarang) ?></td>
                <td><?= e($detail->namaBarang) ?></td>
                <td><?= $detail->namaLokasi !== '' ? e($detail->namaLokasi) : '—' ?></td>
                <td class="text-right tabular-nums">
                    <?= e((string) $detail->jumlah) ?> <?= e($detail->satuan) ?>
                </td>
                <td><?= $detail->keterangan !== null ? e($detail->keterangan) : '—' ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
    <tfoot>
        <tr class="tx-table-tfoot">
            <td colspan="4">Total (<?= e((string) $transaksi->totalItems) ?> jenis barang)</td>
            <td class="text-right tabular-nums"><?= e((string) $transaksi->totalUnit) ?> unit</td>
            <td></td>
        </tr>
    </tfoot>
</table>

<?php if ($transaksi->catatan !== null): ?>
    <div class="print-note-box">
        <strong>Catatan / Keperluan:</strong> <?= e($transaksi->catatan) ?>
    </div>
<?php endif; ?>
