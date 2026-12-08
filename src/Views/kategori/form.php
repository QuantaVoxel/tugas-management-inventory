<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\KategoriBarang;

/**
 * Form Tambah / Ubah Master Kategori Barang (Khusus Admin).
 *
 * @var string $mode
 * @var KategoriBarang|null $kategori
 * @var string $formAction
 * @var string $formMethod
 */

$isEdit = ($mode ?? 'create') === 'edit' && $kategori !== null;
$resolvedMethod = strtoupper((string) ($formMethod ?? ($isEdit ? 'PUT' : 'POST')));

$kodeValue = old('kode_kategori', $kategori?->kodeKategori ?? '');
$namaValue = old('nama_kategori', $kategori?->namaKategori ?? '');
$deskripsiValue = old('deskripsi', $kategori?->deskripsi ?? '');
$rawIsActive = old_raw('is_active', $kategori !== null ? ($kategori->isActive ? '1' : '0') : '1');
$isActiveChecked = in_array(strtolower(trim((string) $rawIsActive)), ['1', 'true', 'yes', 'on', 'aktif'], true);

$kodeError = field_error('kode_kategori');
$namaError = field_error('nama_kategori');
$deskripsiError = field_error('deskripsi');
$isActiveError = field_error('is_active');
?>
<div class="page-toolbar">
    <a href="<?= e(route('kategori.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Kategori</span>
    </a>
</div>

<section class="card" aria-labelledby="kategori-form-heading">
    <div class="card-header">
        <div>
            <h2 id="kategori-form-heading" class="card-title">
                <?= e($isEdit ? 'Ubah Kategori Barang' : 'Tambah Kategori Barang Baru') ?>
            </h2>
            <p class="card-subtitle">
                <?php if ($isEdit): ?>
                    Perbarui rincian kategori <strong class="font-mono"><?= e($kategori->kodeKategori) ?></strong>.
                <?php else: ?>
                    Daftarkan kategori baru untuk pengelompokan barang habis pakai atau aset kantor.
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
                <label for="kategori-kode" class="form-label">
                    Kode Kategori<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="kategori-kode"
                    type="text"
                    name="kode_kategori"
                    value="<?= $kodeValue ?>"
                    maxlength="30"
                    required
                    autocomplete="off"
                    class="form-control font-mono input-uppercase<?= $kodeError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: KAT-ATK"
                    <?= $kodeError !== null ? 'aria-invalid="true" aria-describedby="kategori-kode-error"' : '' ?>
                >
                <span class="form-hint">
                    Gunakan HURUF KAPITAL, angka, titik, garis bawah, atau tanda hubung (maks. 30 karakter). Contoh: KAT-ELK, KAT-ATK.
                </span>
                <?php if ($kodeError !== null): ?>
                    <p id="kategori-kode-error" class="field-error"><?= e($kodeError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="kategori-nama" class="form-label">
                    Nama Kategori<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="kategori-nama"
                    type="text"
                    name="nama_kategori"
                    value="<?= $namaValue ?>"
                    maxlength="100"
                    required
                    class="form-control<?= $namaError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: Alat Tulis Kantor"
                    <?= $namaError !== null ? 'aria-invalid="true" aria-describedby="kategori-nama-error"' : '' ?>
                >
                <span class="form-hint">Nama kategori harus unik dan mudah dikenali petugas (maks. 100 karakter).</span>
                <?php if ($namaError !== null): ?>
                    <p id="kategori-nama-error" class="field-error"><?= e($namaError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="kategori-deskripsi" class="form-label">Deskripsi</label>
                <textarea
                    id="kategori-deskripsi"
                    name="deskripsi"
                    rows="3"
                    class="form-control<?= $deskripsiError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Keterangan singkat jenis barang yang termasuk dalam kategori ini (opsional)"
                    <?= $deskripsiError !== null ? 'aria-invalid="true" aria-describedby="kategori-deskripsi-error"' : '' ?>
                ><?= $deskripsiValue ?></textarea>
                <?php if ($deskripsiError !== null): ?>
                    <p id="kategori-deskripsi-error" class="field-error"><?= e($deskripsiError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <span class="form-label">Status Kategori</span>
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
                <span class="form-hint">Kategori nonaktif tidak muncul di dropdown barang baru, tetapi data barang lama tetap terjaga.</span>
                <?php if ($isActiveError !== null): ?>
                    <p class="field-error"><?= e($isActiveError) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= e(route('kategori.index')) ?>" class="btn btn--outline">Batal</a>
            <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                <?= icon('check', 16) ?>
                <span><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Kategori') ?></span>
            </button>
        </div>
    </form>
</section>
