<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Form Transaksi Barang Masuk Multi-Item (M7).
 *
 * @var string $defaultTanggal
 * @var list<Pemasok> $pemasokOptions
 * @var list<Barang> $barangOptions
 * @var string|null $selectedBarangId
 * @var string $formAction
 * @var string $formMethod
 */

$supplierList = is_array($pemasokOptions ?? null) ? $pemasokOptions : [];
$barangList = is_array($barangOptions ?? null) ? $barangOptions : [];
$resolvedAction = (string) ($formAction ?? route('barang_masuk.store'));
$resolvedMethod = strtoupper((string) ($formMethod ?? 'POST'));
$preselectId = trim((string) ($selectedBarangId ?? ''));

$tanggalValue = old('tanggal_masuk', (string) ($defaultTanggal ?? date('Y-m-d')));
$selectedPemasokId = (string) old_raw('pemasok_id', '');
$noReferensiValue = old('no_referensi', '');
$catatanValue = old('catatan', '');

$tanggalError = field_error('tanggal_masuk');
$pemasokError = field_error('pemasok_id');
$noReferensiError = field_error('no_referensi');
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
            'harga_satuan' => trim((string) ($row['harga_satuan'] ?? '')),
            'keterangan' => trim((string) ($row['keterangan'] ?? '')),
        ];
    }
}

if ($initialRows === []) {
    $validPreselect = '';
    if ($preselectId !== '') {
        foreach ($barangList as $brg) {
            if ((string) $brg->id === $preselectId) {
                $validPreselect = $preselectId;
                break;
            }
        }
    }

    $initialRows[] = [
        'key' => '0',
        'barang_id' => $validPreselect,
        'jumlah' => '1',
        'harga_satuan' => '',
        'keterangan' => '',
    ];
}

$barangById = [];
foreach ($barangList as $brg) {
    $barangById[(string) $brg->id] = $brg;
}

$renderBarangOptions = static function (string $selectedId) use ($barangList): string {
    $html = '<option value="">— Pilih Barang —</option>';
    foreach ($barangList as $brg) {
        $idStr = (string) $brg->id;
        $isSelected = $selectedId === $idStr ? ' selected' : '';
        $hargaAttr = $brg->hargaSatuan !== null ? e($brg->hargaSatuan) : '';
        $label = sprintf(
            '%s — %s (Stok: %d %s)',
            $brg->kodeBarang,
            $brg->namaBarang,
            $brg->stok,
            $brg->satuan
        );

        $html .= sprintf(
            '<option value="%s" data-kode="%s" data-nama="%s" data-satuan="%s" data-stok="%d" data-stok-min="%d" data-harga="%s"%s>%s</option>',
            e($idStr),
            e($brg->kodeBarang),
            e($brg->namaBarang),
            e($brg->satuan),
            $brg->stok,
            $brg->stokMinimum,
            $hargaAttr,
            $isSelected,
            e($label)
        );
    }

    return $html;
};
?>
<div class="page-toolbar">
    <a href="<?= e(route('barang_masuk.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Barang Masuk</span>
    </a>
</div>

<form
    method="POST"
    action="<?= e($resolvedAction) ?>"
    class="tx-form-stack"
    data-tx-form
    data-tx-mode="masuk"
    novalidate
>
    <?= csrf_field() ?>
    <?php if ($resolvedMethod !== 'POST'): ?>
        <?= method_field($resolvedMethod) ?>
    <?php endif; ?>

    <section class="card" aria-labelledby="bm-header-heading">
        <div class="card-header">
            <div class="tx-card-title-row">
                <span class="tx-step-badge" aria-hidden="true">1</span>
                <div>
                    <h2 id="bm-header-heading" class="card-title">Informasi Dokumen Penerimaan</h2>
                    <p class="card-subtitle">
                        Lengkapi tanggal masuk, pemasok aktif, dan nomor surat jalan / referensi pengadaan.
                    </p>
                </div>
            </div>
        </div>

        <div class="form-grid">
            <div class="form-group">
                <label for="bm-kode-preview" class="form-label">Nomor Transaksi (Otomatis)</label>
                <input
                    id="bm-kode-preview"
                    type="text"
                    value="BM-<?= e($previewTanggalToken) ?>-XXXX (Otomatis)"
                    class="form-control font-mono tabular-nums"
                    readonly
                    disabled
                >
                <span class="form-hint">Nomor urut transaksi ditetapkan otomatis oleh sistem saat disimpan.</span>
            </div>

            <div class="form-group">
                <label for="bm-tanggal" class="form-label">
                    Tanggal Masuk<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="bm-tanggal"
                    type="date"
                    name="tanggal_masuk"
                    value="<?= $tanggalValue ?>"
                    required
                    class="form-control tabular-nums<?= $tanggalError !== null ? ' is-invalid' : '' ?>"
                    <?= $tanggalError !== null ? 'aria-invalid="true" aria-describedby="bm-tanggal-error"' : '' ?>
                >
                <?php if ($tanggalError !== null): ?>
                    <p id="bm-tanggal-error" class="field-error"><?= e($tanggalError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="bm-pemasok" class="form-label">
                    Pemasok<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <select
                    id="bm-pemasok"
                    name="pemasok_id"
                    required
                    class="form-control<?= $pemasokError !== null ? ' is-invalid' : '' ?>"
                    <?= $pemasokError !== null ? 'aria-invalid="true" aria-describedby="bm-pemasok-error"' : '' ?>
                >
                    <option value="">— Pilih Pemasok Aktif —</option>
                    <?php foreach ($supplierList as $sup): ?>
                        <option
                            value="<?= e((string) $sup->id) ?>"
                            <?= $selectedPemasokId === (string) $sup->id ? 'selected' : '' ?>
                        >
                            <?= e($sup->namaPemasok) ?> (<?= e($sup->kodePemasok) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
                <?php if ($pemasokError !== null): ?>
                    <p id="bm-pemasok-error" class="field-error"><?= e($pemasokError) ?></p>
                <?php elseif ($supplierList === []): ?>
                    <span class="form-hint text-danger">Belum ada pemasok aktif. Tambahkan pemasok terlebih dahulu.</span>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="bm-no-ref" class="form-label">No. Referensi / Surat Jalan</label>
                <input
                    id="bm-no-ref"
                    type="text"
                    name="no_referensi"
                    value="<?= $noReferensiValue ?>"
                    maxlength="100"
                    placeholder="Contoh: SJ-2026-1209 / INV-045"
                    class="form-control<?= $noReferensiError !== null ? ' is-invalid' : '' ?>"
                    <?= $noReferensiError !== null ? 'aria-invalid="true" aria-describedby="bm-no-ref-error"' : '' ?>
                >
                <?php if ($noReferensiError !== null): ?>
                    <p id="bm-no-ref-error" class="field-error"><?= e($noReferensiError) ?></p>
                <?php else: ?>
                    <span class="form-hint">Opsional, maksimal 100 karakter.</span>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="bm-catatan" class="form-label">Catatan Dokumen</label>
                <textarea
                    id="bm-catatan"
                    name="catatan"
                    rows="2"
                    placeholder="Catatan pengiriman atau kondisi penerimaan barang (opsional)..."
                    class="form-control"
                ><?= $catatanValue ?></textarea>
            </div>
        </div>
    </section>

    <section class="card" aria-labelledby="bm-items-heading">
        <div class="card-header">
            <div class="tx-card-title-row">
                <span class="tx-step-badge" aria-hidden="true">2</span>
                <div>
                    <h2 id="bm-items-heading" class="card-title">Daftar Barang Masuk (Multi-Item)</h2>
                    <p class="card-subtitle">
                        Pilih satu atau lebih barang aktif. Setiap barang hanya dapat dipilih satu kali dalam satu dokumen.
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
                        <th scope="col" class="tx-col-stock">Stok Saat Ini</th>
                        <th scope="col" class="tx-col-qty">Jumlah Masuk<span class="required-mark" aria-hidden="true">*</span></th>
                        <th scope="col" class="tx-col-price">Harga Satuan (Rp)</th>
                        <th scope="col" class="tx-col-subtotal text-right">Subtotal</th>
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
                        $priceErr = field_error("items.{$rowKey}.harga_satuan");
                        $rowInvalid = $barangErr !== null || $qtyErr !== null || $priceErr !== null;
                        $satuanText = $selectedBrg !== null ? $selectedBrg->satuan : 'unit';
                        $stokText = $selectedBrg !== null ? ($selectedBrg->stok . ' ' . $selectedBrg->satuan) : '—';
                        $qtyNumeric = is_numeric($row['jumlah']) ? (int) $row['jumlah'] : 0;
                        $subtotalText = ($qtyNumeric >= 1 && $row['harga_satuan'] !== '' && is_numeric($row['harga_satuan']))
                            ? 'Rp ' . number_format($qtyNumeric * (float) $row['harga_satuan'], 0, ',', '.')
                            : '—';
                        ?>
                        <tr class="tx-item-row<?= $rowInvalid ? ' is-row-invalid' : '' ?>" data-tx-row data-row-index="<?= e($rowKey) ?>">
                            <td class="tx-col-num" data-label="Baris">
                                <span class="tx-row-num tabular-nums" data-tx-row-num><?= e((string) ($idx + 1)) ?></span>
                            </td>
                            <td class="tx-col-barang" data-label="Barang">
                                <label for="bm-item-barang-<?= e($rowKey) ?>" class="sr-only">Pilih Barang Baris <?= e((string) ($idx + 1)) ?></label>
                                <select
                                    id="bm-item-barang-<?= e($rowKey) ?>"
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
                                        Stok saat ini: <?= e((string) $selectedBrg->stok . ' ' . $selectedBrg->satuan) ?>
                                    <?php endif; ?>
                                </p>
                                <?php if ($barangErr !== null): ?>
                                    <p class="field-error" data-tx-server-error="barang_id"><?= e($barangErr) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="tx-col-stock" data-label="Stok Saat Ini">
                                <span class="tx-stock-display tabular-nums" data-tx-stock-display><?= e($stokText) ?></span>
                            </td>
                            <td class="tx-col-qty" data-label="Jumlah Masuk">
                                <label for="bm-item-qty-<?= e($rowKey) ?>" class="sr-only">Jumlah Masuk Baris <?= e((string) ($idx + 1)) ?></label>
                                <div class="tx-qty-group">
                                    <input
                                        id="bm-item-qty-<?= e($rowKey) ?>"
                                        type="number"
                                        name="items[<?= e($rowKey) ?>][jumlah]"
                                        value="<?= e($row['jumlah']) ?>"
                                        min="1"
                                        step="1"
                                        required
                                        class="form-control tabular-nums tx-qty-input<?= $qtyErr !== null ? ' is-invalid' : '' ?>"
                                        data-tx-qty-input
                                        <?= $qtyErr !== null ? 'aria-invalid="true"' : '' ?>
                                    >
                                    <span class="tx-unit-tag" data-tx-unit-tag><?= e($satuanText) ?></span>
                                </div>
                                <?php if ($qtyErr !== null): ?>
                                    <p class="field-error" data-tx-server-error="jumlah"><?= e($qtyErr) ?></p>
                                <?php endif; ?>
                                <p class="field-error" data-tx-client-error hidden></p>
                            </td>
                            <td class="tx-col-price" data-label="Harga Satuan (Opsional)">
                                <label for="bm-item-price-<?= e($rowKey) ?>" class="sr-only">Harga Satuan Baris <?= e((string) ($idx + 1)) ?></label>
                                <input
                                    id="bm-item-price-<?= e($rowKey) ?>"
                                    type="number"
                                    name="items[<?= e($rowKey) ?>][harga_satuan]"
                                    value="<?= e($row['harga_satuan']) ?>"
                                    min="0"
                                    step="0.01"
                                    placeholder="Opsional"
                                    class="form-control tabular-nums<?= $priceErr !== null ? ' is-invalid' : '' ?>"
                                    data-tx-price-input
                                    <?= $priceErr !== null ? 'aria-invalid="true"' : '' ?>
                                >
                                <?php if ($priceErr !== null): ?>
                                    <p class="field-error" data-tx-server-error="harga_satuan"><?= e($priceErr) ?></p>
                                <?php endif; ?>
                            </td>
                            <td class="tx-col-subtotal text-right" data-label="Subtotal">
                                <span class="tx-subtotal-value tabular-nums" data-tx-subtotal><?= e($subtotalText) ?></span>
                            </td>
                            <td class="tx-col-note" data-label="Catatan Baris">
                                <label for="bm-item-note-<?= e($rowKey) ?>" class="sr-only">Catatan Baris <?= e((string) ($idx + 1)) ?></label>
                                <input
                                    id="bm-item-note-<?= e($rowKey) ?>"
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
                    <label for="bm-item-barang-__INDEX__" class="sr-only">Pilih Barang</label>
                    <select
                        id="bm-item-barang-__INDEX__"
                        name="items[__INDEX__][barang_id]"
                        required
                        class="form-control"
                        data-tx-barang-select
                    >
                        <?= $renderBarangOptions('') ?>
                    </select>
                    <p class="tx-item-meta tabular-nums" data-tx-item-meta hidden></p>
                </td>
                <td class="tx-col-stock" data-label="Stok Saat Ini">
                    <span class="tx-stock-display tabular-nums" data-tx-stock-display>—</span>
                </td>
                <td class="tx-col-qty" data-label="Jumlah Masuk">
                    <label for="bm-item-qty-__INDEX__" class="sr-only">Jumlah Masuk</label>
                    <div class="tx-qty-group">
                        <input
                            id="bm-item-qty-__INDEX__"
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
                <td class="tx-col-price" data-label="Harga Satuan (Opsional)">
                    <label for="bm-item-price-__INDEX__" class="sr-only">Harga Satuan</label>
                    <input
                        id="bm-item-price-__INDEX__"
                        type="number"
                        name="items[__INDEX__][harga_satuan]"
                        value=""
                        min="0"
                        step="0.01"
                        placeholder="Opsional"
                        class="form-control tabular-nums"
                        data-tx-price-input
                    >
                </td>
                <td class="tx-col-subtotal text-right" data-label="Subtotal">
                    <span class="tx-subtotal-value tabular-nums" data-tx-subtotal>—</span>
                </td>
                <td class="tx-col-note" data-label="Catatan Baris">
                    <label for="bm-item-note-__INDEX__" class="sr-only">Catatan Baris</label>
                    <input
                        id="bm-item-note-__INDEX__"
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
            <span class="form-hint">Minimal 1 baris item wajib diisi.</span>
        </div>
    </section>

    <section class="card" aria-labelledby="bm-summary-heading">
        <h2 id="bm-summary-heading" class="sr-only">Ringkasan dan Konfirmasi Simpan</h2>
        <div class="tx-summary-bar">
            <div class="tx-summary-stats">
                <div class="tx-summary-stat">
                    <span class="tx-summary-label">Total Jenis Item</span>
                    <span class="tx-summary-value tabular-nums" data-tx-total-items>0 item</span>
                </div>
                <div class="tx-summary-stat">
                    <span class="tx-summary-label">Total Kuantitas Masuk</span>
                    <span class="tx-summary-value tabular-nums" data-tx-total-units>0 unit</span>
                </div>
                <div class="tx-summary-stat">
                    <span class="tx-summary-label">Estimasi Total Nilai</span>
                    <span class="tx-summary-value tabular-nums" data-tx-total-value>—</span>
                </div>
            </div>

            <div class="tx-summary-actions">
                <a href="<?= e(route('barang_masuk.index')) ?>" class="btn btn--outline">Batal</a>
                <button
                    type="submit"
                    class="btn btn--dark"
                    data-loading-text="Menyimpan..."
                    <?= $barangList === [] || $supplierList === [] ? 'disabled' : '' ?>
                >
                    <?= icon('check', 16) ?>
                    <span>Simpan Transaksi</span>
                </button>
            </div>
        </div>
    </section>
</form>
