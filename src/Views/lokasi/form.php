<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Form Tambah / Ubah Master Lokasi Penyimpanan (Khusus Admin).
 *
 * @var string $mode
 * @var Lokasi|null $lokasi
 * @var string $formAction
 * @var string $formMethod
 */

$isEdit = ($mode ?? 'create') === 'edit' && $lokasi !== null;
$resolvedMethod = strtoupper((string) ($formMethod ?? ($isEdit ? 'PUT' : 'POST')));

$kodeValue = old('kode_lokasi', $lokasi?->kodeLokasi ?? '');
$namaValue = old('nama_lokasi', $lokasi?->namaLokasi ?? '');
$keteranganValue = old('keterangan', $lokasi?->keterangan ?? '');
$rawIsActive = old_raw('is_active', $lokasi !== null ? ($lokasi->isActive ? '1' : '0') : '1');
$isActiveChecked = in_array(strtolower(trim((string) $rawIsActive)), ['1', 'true', 'yes', 'on', 'aktif'], true);

$kodeError = field_error('kode_lokasi');
$namaError = field_error('nama_lokasi');
$keteranganError = field_error('keterangan');
$isActiveError = field_error('is_active');
?>
<div class="page-toolbar">
    <a href="<?= e(route('lokasi.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Lokasi</span>
    </a>
</div>

<section class="card" aria-labelledby="lokasi-form-heading">
    <div class="card-header">
        <div>
            <h2 id="lokasi-form-heading" class="card-title">
                <?= e($isEdit ? 'Ubah Lokasi Penyimpanan' : 'Tambah Lokasi Penyimpanan Baru') ?>
            </h2>
            <p class="card-subtitle">
                <?php if ($isEdit): ?>
                    Perbarui rincian lokasi <strong class="font-mono"><?= e($lokasi->kodeLokasi) ?></strong>.
                <?php else: ?>
                    Tambahkan titik fisik penyimpanan seperti gudang, rak, lemari, atau ruangan.
                <?php endif; ?>
            </p>
        </div>
    </div>

    <form method="POST" action="<?= e($formAction) ?>" class="stack-form" novalidate>
        <?= csrf_field() ?>
        <?php if ($resolvedMethod !== 'POST'): ?>
            <?= method_field($resolvedMethod) ?>
        <?php endif; ?>

        <div class="form-grid">
            <div class="form-group">
                <label for="lokasi-kode" class="form-label">
                    Kode Lokasi<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="lokasi-kode"
                    type="text"
                    name="kode_lokasi"
                    value="<?= $kodeValue ?>"
                    maxlength="30"
                    required
                    autocomplete="off"
                    class="form-control font-mono input-uppercase<?= $kodeError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: GDG-A-R01"
                    <?= $kodeError !== null ? 'aria-invalid="true" aria-describedby="lokasi-kode-error"' : '' ?>
                >
                <span class="form-hint">
                    Gunakan HURUF KAPITAL, angka, titik, garis bawah, atau tanda hubung (maks. 30 karakter). Contoh: RAK-A01, R-IT-02.
                </span>
                <?php if ($kodeError !== null): ?>
                    <p id="lokasi-kode-error" class="field-error"><?= e($kodeError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="lokasi-nama" class="form-label">
                    Nama Lokasi<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="lokasi-nama"
                    type="text"
                    name="nama_lokasi"
                    value="<?= $namaValue ?>"
                    maxlength="120"
                    required
                    class="form-control<?= $namaError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: Gudang Utama - Rak A01"
                    <?= $namaError !== null ? 'aria-invalid="true" aria-describedby="lokasi-nama-error"' : '' ?>
                >
                <span class="form-hint">Nama lokasi penyimpanan yang jelas bagi petugas gudang (maks. 120 karakter).</span>
                <?php if ($namaError !== null): ?>
                    <p id="lokasi-nama-error" class="field-error"><?= e($namaError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="lokasi-keterangan" class="form-label">Keterangan Area</label>
                <textarea
                    id="lokasi-keterangan"
                    name="keterangan"
                    rows="3"
                    class="form-control<?= $keteranganError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: Gedung A Lantai 2, area penyimpanan perlengkapan IT & ATK (opsional)"
                    <?= $keteranganError !== null ? 'aria-invalid="true" aria-describedby="lokasi-keterangan-error"' : '' ?>
                ><?= $keteranganValue ?></textarea>
                <?php if ($keteranganError !== null): ?>
                    <p id="lokasi-keterangan-error" class="field-error"><?= e($keteranganError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <span class="form-label">Status Lokasi</span>
                <div class="status-radio-group">
                    <label class="status-radio-option">
                        <input
                            type="radio"
                            name="is_active"
                            value="1"
                            <?= $isActiveChecked ? 'checked' : '' ?>
                        >
                        <span>Aktif</span>
                    </label>
                    <label class="status-radio-option">
                        <input
                            type="radio"
                            name="is_active"
                            value="0"
                            <?= !$isActiveChecked ? 'checked' : '' ?>
                        >
                        <span>Nonaktif</span>
                    </label>
                </div>
                <span class="form-hint">Lokasi nonaktif tidak dapat dipilih untuk penempatan baru, namun riwayat barang tetap utuh.</span>
                <?php if ($isActiveError !== null): ?>
                    <p class="field-error"><?= e($isActiveError) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= e(route('lokasi.index')) ?>" class="btn btn--outline">Batal</a>
            <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                <?= icon('check', 16) ?>
                <span><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Lokasi') ?></span>
            </button>
        </div>
    </form>
</section>
