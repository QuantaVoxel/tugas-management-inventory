<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;

/**
 * Form Transaksi Barang Keluar Multi-Item dengan Validasi Stok Real-Time (M8).
 *
 * @var string $defaultTanggal
 * @var list<Barang> $barangOptions
 * @var string|null $selectedBarangId
 * @var string $formAction
 * @var string $formMethod
 */

$barangList = is_array($barangOptions ?? null) ? $barangOptions : [];
$resolvedAction = (string) ($formAction ?? route('barang_keluar.store'));
$resolvedMethod = strtoupper((string) ($formMethod ?? 'POST'));
$preselectId = trim((string) ($selectedBarangId ?? ''));

$tanggalValue = old('tanggal_keluar', (string) ($defaultTanggal ?? date('Y-m-d')));
$penerimaValue = old('penerima', '');
$catatanValue = old('catatan', '');

$tanggalError = field_error('tanggal_keluar');
$penerimaError = field_error('penerima');
$itemsGeneralError = field_error('items');

$previewTanggalToken = preg_match('/^\d{4}-\d{2}-\d{2}$/', html_entity_decode($tanggalValue, ENT_QUOTES, 'UTF-8')) === 1
    ? str_replace('-', '', html_entity_decode($tanggalValue, ENT_QUOTES, 'UTF-8'))
    : date('Ymd');

$rawOldItems = old_raw('items', []);
$initialRows = [];
if (is_array($rawOldItems) && $rawOldItems !== []) {
    foreach ($rawOldItems as $key => $row) {
        if (!is_array($row)) {
            continue;
        }
        $initialRows[] = [
            'key' => (string) $key,
            'barang_id' => trim((string) ($row['barang_id'] ?? '')),
            'jumlah' => trim((string) ($row['jumlah'] ?? '1')),
            'keterangan' => trim((string) ($row['keterangan'] ?? '')),
        ];
    }
}

if ($initialRows === []) {
    $validPreselect = '';
    if ($preselectId !== '') {
        foreach ($barangList as $brg) {
            if ((string) $brg->id === $preselectId && $brg->stok > 0) {
                $validPreselect = $preselectId;
                break;
            }
        }
    }

    $initialRows[] = [
        'key' => '0',
        'barang_id' => $validPreselect,
        'jumlah' => '1',
        'keterangan' => '',
    ];
}

$barangById = [];
$hasSelectableBarang = false;
foreach ($barangList as $brg) {
    $barangById[(string) $brg->id] = $brg;
    if ($brg->stok > 0) {
        $hasSelectableBarang = true;
    }
}

$renderBarangOptions = static function (string $selectedId) use ($barangList): string {
    $html = '<option value="">— Pilih Barang —</option>';
    foreach ($barangList as $brg) {
        $idStr = (string) $brg->id;
        $isSelected = $selectedId === $idStr;
        $isZeroStock = $brg->stok <= 0;
        $disabledAttr = ($isZeroStock && !$isSelected) ? ' disabled' : '';
        $selectedAttr = $isSelected ? ' selected' : '';
        $label = $isZeroStock
            ? sprintf('%s — %s (Stok Habis)', $brg->kodeBarang, $brg->namaBarang)
            : sprintf('%s — %s (Stok: %d %s)', $brg->kodeBarang, $brg->namaBarang, $brg->stok, $brg->satuan);

        $html .= sprintf(
            '<option value="%s" data-kode="%s" data-nama="%s" data-satuan="%s" data-stok="%d" data-stok-min="%d" data-stock-zero="%s"%s%s>%s</option>',
            e($idStr),
            e($brg->kodeBarang),
            e($brg->namaBarang),
            e($brg->satuan),
            $brg->stok,
            $brg->stokMinimum,
            $isZeroStock ? '1' : '0',
            $disabledAttr,
            $selectedAttr,
            e($label)
        );
    }

    return $html;
};
?>
<div class="page-toolbar">
    <a href="<?= e(route('barang_keluar.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Barang Keluar</span>
    </a>
</div>

<form
    method="POST"
    action="<?= e($resolvedAction) ?>"
    class="tx-form-stack"
    data-tx-form
    data-tx-mode="keluar"
    novalidate
>
    <?= csrf_field() ?>
    <?php if ($resolvedMethod !== 'POST'): ?>
        <?= method_field($resolvedMethod) ?>
    <?php endif; ?>

    <section class="card" aria-labelledby="bk-header-heading">
        <div class="card-header">
            <div class="tx-card-title-row">
                <span class="tx-step-badge" aria-hidden="true">1</span>
                <div>
                    <h2 id="bk-header-heading" class="card-title">Informasi Dokumen Pengeluaran</h2>
                    <p class="card-subtitle">
                        Tentukan tanggal pengeluaran, unit/penerima tujuan, dan keperluan pengeluaran barang.
                    </p>
                </div>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label for="bk-kode-preview" class="form-label">Nomor Transaksi (Otomatis)</label>
                <input
                    id="bk-kode-preview"
                    type="text"
                    value="BK-<?= e($previewTanggalToken) ?>-XXXX (Otomatis)"
                    class="form-control font-mono tabular-nums"
                    readonly
                    disabled
                >
                <span class="form-hint">Nomor transaksi unik dibangkitkan otomatis saat disimpan.</span>
            </div>

            <div class="form-group">
                <label for="bk-tanggal" class="form-label">
                    Tanggal Keluar<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="bk-tanggal"
                    type="date"
                    name="tanggal_keluar"
                    value="<?= $tanggalValue ?>"
                    required
                    class="form-control tabular-nums<?= $tanggalError !== null ? ' is-invalid' : '' ?>"
                    <?= $tanggalError !== null ? 'aria-invalid="true" aria-describedby="bk-tanggal-error"' : '' ?>
                >
                <?php if ($tanggalError !== null): ?>
                    <p id="bk-tanggal-error" class="field-error"><?= e($tanggalError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="bk-penerima" class="form-label">
                    Penerima / Unit Tujuan<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="bk-penerima"
                    type="text"
                    name="penerima"
                    value="<?= $penerimaValue ?>"
                    maxlength="150"
                    required
                    placeholder="Contoh: Divisi Operasional Lt. 2 / Budi Santoso (IT)"
                    class="form-control<?= $penerimaError !== null ? ' is-invalid' : '' ?>"
                    <?= $penerimaError !== null ? 'aria-invalid="true" aria-describedby="bk-penerima-error"' : '' ?>
                >
                <?php if ($penerimaError !== null): ?>
                    <p id="bk-penerima-error" class="field-error"><?= e($penerimaError) ?></p>
                <?php else: ?>
                    <span class="form-hint">Wajib diisi, maksimal 150 karakter.</span>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="bk-catatan" class="form-label">Catatan / Keperluan</label>
                <textarea
                    id="bk-catatan"
                    name="catatan"
                    rows="2"
                    placeholder="Keperluan pengambilan barang atau keterangan serah terima (opsional)..."
                    class="form-control"
                ><?= $catatanValue ?></textarea>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="bk-items-heading">
        <div class="card-header">
            <div class="tx-card-title-row">
                <span class="tx-step-badge" aria-hidden="true">2</span>
                <div>
                    <h2 id="bk-items-heading" class="card-title">Daftar Barang yang Dikeluarkan (Multi-Item)</h2>
                    <p class="card-subtitle">
                        Jumlah keluar divalidasi langsung terhadap stok tersedia. Item yang sama tidak dapat dipilih ganda.
                    </p>
                </div>
            </div>
        </div>

        <?php if ($itemsGeneralError !== null): ?>
            <div class="tx-live-banner" role="alert">
                <?= icon('alert-triangle', 18) ?>
                <span><?= e($itemsGeneralError) ?></span>
            </div>
        <?php endif; ?>

        <div class="tx-live-banner" role="status" aria-live="polite" data-tx-live-region hidden>
            <?= icon('alert-triangle', 18) ?>
            <span data-tx-live-message></span>
        </div>

        <div class="table-wrap">
            <table class="tx-items-table item-rows-responsive">
                <thead>
                    <tr>
                        <th scope="col" class="tx-col-num">#</th>
                        <th scope="col" class="tx-col-barang">Barang (Aktif)<span class="required-mark" aria-hidden="true">*</span></th>
                        <th scope="col" class="tx-col-stock">Stok Tersedia</th>
                        <th scope="col" class="tx-col-qty">Jumlah Keluar<span class="required-mark" aria-hidden="true">*</span></th>
                        <th scope="col" class="tx-col-stock">Estimasi Sisa Stok</th>
                        <th scope="col" class="tx-col-note">Catatan Baris</th>
                        <th scope="col" class="tx-col-action text-right">Hapus</th>
                    </tr>
                </thead>
                <tbody data-tx-rows>
                    <?php foreach ($initialRows as $idx => $row): ?>
                        <?php
                        $rowKey = $row['key'];
                        $selectedBrg = $barangById[$row['barang_id']] ?? null;
                        $barangErr = field_error("items.{$rowKey}.barang_id");
                        $qtyErr = field_error("items.{$rowKey}.jumlah");

                        $qtyNumeric = is_numeric($row['jumlah']) ? (int) $row['jumlah'] : 0;
                        $isOverflow = $selectedBrg !== null && $qtyNumeric > $selectedBrg->stok;
                        $rowInvalid = $barangErr !== null || $qtyErr !== null || $isOverflow;

                        $satuanText = $selectedBrg !== null ? $selectedBrg->satuan : 'unit';
                        $stokText = $selectedBrg !== null ? ($selectedBrg->stok . ' ' . $selectedBrg->satuan) : '—';

                        if ($selectedBrg === null) {
                            $remainingClass = 'badge--neutral';
                            $remainingText = '—';
                        } elseif ($isOverflow) {
                            $remainingClass = 'badge--danger';
                            $remainingText = 'Melebihi stok! Maks: ' . $selectedBrg->stok;
                        } elseif ($qtyNumeric >= 1) {
                            $sisa = $selectedBrg->stok - $qtyNumeric;
                            if ($sisa <= $selectedBrg->stokMinimum) {
                                $remainingClass = 'badge--warning';
                                $remainingText = $sisa === 0
                                    ? '0 ' . $selectedBrg->satuan . ' (Habis)'
                                    : $sisa . ' ' . $selectedBrg->satuan . ' (Menipis)';
                            } else {
                                $remainingClass = 'badge--positive';
                                $remainingText = $sisa . ' ' . $selectedBrg->satuan;
                            }
                        } else {
                            $remainingClass = 'badge--neutral';
                            $remainingText = $stokText;
                        }
                        ?>
                        <tr class="tx-item-row<?= $rowInvalid ? ' is-row-invalid' : '' ?>" data-tx-row data-row-index="<?= e($rowKey) ?>">
                            <td class="tx-col-num" data-label="Baris">
                                <span class="tx-row-num tabular-nums" data-tx-row-num><?= e((string) ($idx + 1)) ?></span>
                            </td>
                            <td class="tx-col-barang" data-label="Barang">
                                <label for="bk-item-barang-<?= e($rowKey) ?>" class="sr-only">Pilih Barang Baris <?= e((string) ($idx + 1)) ?></label>
                                <select
                                    id="bk-item-barang-<?= e($rowKey) ?>"
                                    name="items[<?= e($rowKey) ?>][barang_id]"
                                    required
                                    class="form-control<?= $barangErr !== null ? ' is-invalid' : '' ?>"
                                    data-tx-barang-select
                                    <?= $barangErr !== null ? 'aria-invalid="true"' : '' ?>
                                >
                                    <?= $renderBarangOptions($row['barang_id']) ?>
                                </select>
                                <p class="tx-item-meta tabular-nums" data-tx-item-meta<?= $selectedBrg === null ? ' hidden' : '' ?>>
                                    <?php if ($selectedBrg !== null): ?>
                                        Batas minimum: <?= e((string) $selectedBrg->stokMinimum . ' ' . $selectedBrg->satuan) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($barangErr !== null): ?>
                                    <p class="field-error" data-tx-server-error="barang_id"><?= e($barangErr) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="tx-col-stock" data-label="Stok Tersedia">
                                <span class="tx-stock-display tabular-nums" data-tx-stock-display><?= e($stokText) ?></span>
                            </td>
                            <td class="tx-col-qty" data-label="Jumlah Keluar">
                                <label for="bk-item-qty-<?= e($rowKey) ?>" class="sr-only">Jumlah Keluar Baris <?= e((string) ($idx + 1)) ?></label>
                                <div class="tx-qty-group">
                                    <input
                                        id="bk-item-qty-<?= e($rowKey) ?>"
                                        type="number"
                                        name="items[<?= e($rowKey) ?>][jumlah]"
                                        value="<?= e($row['jumlah']) ?>"
                                        min="1"
                                        step="1"
                                        required
                                        class="form-control tabular-nums tx-qty-input<?= ($qtyErr !== null || $isOverflow) ? ' is-invalid' : '' ?>"
                                        data-tx-qty-input
                                        <?= ($qtyErr !== null || $isOverflow) ? 'aria-invalid="true"' : '' ?>
                                    >
                                    <span class="tx-unit-tag" data-tx-unit-tag><?= e($satuanText) ?></span>
                                </div>
                                <?php if ($qtyErr !== null): ?>
                                    <p class="field-error" data-tx-server-error="jumlah"><?= e($qtyErr) ?></p>
                                <?php endif; ?>
                                <p class="field-error" data-tx-client-error hidden></p>
                            </td>
                            <td class="tx-col-stock" data-label="Estimasi Sisa Stok">
                                <span class="badge <?= e($remainingClass) ?> tabular-nums" data-tx-remaining-badge>
                                    <?= e($remainingText) ?>
                                </span>
                            </td>
                            <td class="tx-col-note" data-label="Catatan Baris">
                                <label for="bk-item-note-<?= e($rowKey) ?>" class="sr-only">Catatan Baris <?= e((string) ($idx + 1)) ?></label>
                                <input
                                    id="bk-item-note-<?= e($rowKey) ?>"
                                    type="text"
                                    name="items[<?= e($rowKey) ?>][keterangan]"
                                    value="<?= e($row['keterangan']) ?>"
                                    placeholder="Opsional..."
                                    class="form-control"
                                >
                            </td>
                            <td class="tx-col-action" data-label="Aksi">
                                <button
                                    type="button"
                                    class="btn-icon btn-icon--danger"
                                    data-tx-remove-row
                                    <?= count($initialRows) <= 1 ? 'disabled aria-disabled="true"' : '' ?>
                                    aria-label="Hapus baris item <?= e((string) ($idx + 1)) ?>"
                                    title="Hapus baris item"
                                >
                                    <?= icon('trash', 16) ?>
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>

        <template data-tx-row-template>
            <tr class="tx-item-row" data-tx-row data-row-index="__INDEX__">
                <td class="tx-col-num" data-label="Baris">
                    <span class="tx-row-num tabular-nums" data-tx-row-num>1</span>
                </td>
                <td class="tx-col-barang" data-label="Barang">
                    <label for="bk-item-barang-__INDEX__" class="sr-only">Pilih Barang</label>
                    <select
                        id="bk-item-barang-__INDEX__"
                        name="items[__INDEX__][barang_id]"
                        required
                        class="form-control"
                        data-tx-barang-select
                    >
                        <?= $renderBarangOptions('') ?>
                    </select>
                    <p class="tx-item-meta tabular-nums" data-tx-item-meta hidden></p>
                </td>
                <td class="tx-col-stock" data-label="Stok Tersedia">
                    <span class="tx-stock-display tabular-nums" data-tx-stock-display>—</span>
                </td>
                <td class="tx-col-qty" data-label="Jumlah Keluar">
                    <label for="bk-item-qty-__INDEX__" class="sr-only">Jumlah Keluar</label>
                    <div class="tx-qty-group">
                        <input
                            id="bk-item-qty-__INDEX__"
                            type="number"
                            name="items[__INDEX__][jumlah]"
                            value="1"
                            min="1"
                            step="1"
                            required
                            class="form-control tabular-nums tx-qty-input"
                            data-tx-qty-input
                        >
                        <span class="tx-unit-tag" data-tx-unit-tag>unit</span>
                    </div>
                    <p class="field-error" data-tx-client-error hidden></p>
                </td>
                <td class="tx-col-stock" data-label="Estimasi Sisa Stok">
                    <span class="badge badge--neutral tabular-nums" data-tx-remaining-badge>—</span>
                </td>
                <td class="tx-col-note" data-label="Catatan Baris">
                    <label for="bk-item-note-__INDEX__" class="sr-only">Catatan Baris</label>
                    <input
                        id="bk-item-note-__INDEX__"
                        type="text"
                        name="items[__INDEX__][keterangan]"
                        value=""
                        placeholder="Opsional..."
                        class="form-control"
                    >
                </td>
                <td class="tx-col-action" data-label="Aksi">
                    <button
                        type="button"
                        class="btn-icon btn-icon--danger"
                        data-tx-remove-row
                        aria-label="Hapus baris item"
                        title="Hapus baris item"
                    >
                        <?= icon('trash', 16) ?>
                    </button>
                </td>
            </tr>
        </template>

        <div class="tx-items-toolbar">
            <button type="button" class="btn btn--outline" data-tx-add-row>
                <?= icon('plus', 16) ?>
                <span>Tambah Baris Item</span>
            </button>
            <?php if (!$hasSelectableBarang): ?>
                <span class="form-hint text-danger">Tidak ada barang aktif yang memiliki stok tersedia (&gt; 0).</span>
            <?php else: ?>
                <span class="form-hint">Stok akan dikunci secara atomik saat transaksi disimpan.</span>
            <?php endif; ?>
        </div>
    </section>

    <section class="card" aria-labelledby="bk-summary-heading">
        <h2 id="bk-summary-heading" class="sr-only">Ringkasan dan Konfirmasi Simpan</h2>
        <div class="tx-summary-bar">
            <div class="tx-summary-stats">
                <div class="tx-summary-stat">
                    <span class="tx-summary-label">Total Jenis Item</span>
                    <span class="tx-summary-value tabular-nums" data-tx-total-items>0 item</span>
                </div>
                <div class="tx-summary-stat">
                    <span class="tx-summary-label">Total Kuantitas Keluar</span>
                    <span class="tx-summary-value tabular-nums" data-tx-total-units>0 unit</span>
                </div>
            </div>

            <div class="tx-summary-actions">
                <a href="<?= e(route('barang_keluar.index')) ?>" class="btn btn--outline">Batal</a>
                <button
                    type="submit"
                    class="btn btn--dark"
                    data-loading-text="Menyimpan..."
                    <?= !$hasSelectableBarang ? 'disabled' : '' ?>
                >
                    <?= icon('check', 16) ?>
                    <span>Simpan Transaksi</span>
                </button>
            </div>
        </div>
    </section>
</form>
