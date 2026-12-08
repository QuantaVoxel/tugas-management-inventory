<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Form Tambah / Ubah Master Pemasok (Khusus Admin).
 *
 * @var string $mode
 * @var Pemasok|null $pemasok
 * @var string $formAction
 * @var string $formMethod
 */

$isEdit = ($mode ?? 'create') === 'edit' && $pemasok !== null;
$resolvedMethod = strtoupper((string) ($formMethod ?? ($isEdit ? 'PUT' : 'POST')));

$kodeValue = old('kode_pemasok', $pemasok?->kodePemasok ?? '');
$namaValue = old('nama_pemasok', $pemasok?->namaPemasok ?? '');
$picValue = old('kontak_pic', $pemasok?->kontakPic ?? '');
$teleponValue = old('telepon', $pemasok?->telepon ?? '');
$emailValue = old('email', $pemasok?->email ?? '');
$alamatValue = old('alamat', $pemasok?->alamat ?? '');
$catatanValue = old('catatan', $pemasok?->catatan ?? '');
$rawIsActive = old_raw('is_active', $pemasok !== null ? ($pemasok->isActive ? '1' : '0') : '1');
$isActiveChecked = in_array(strtolower(trim((string) $rawIsActive)), ['1', 'true', 'yes', 'on', 'aktif'], true);

$kodeError = field_error('kode_pemasok');
$namaError = field_error('nama_pemasok');
$picError = field_error('kontak_pic');
$teleponError = field_error('telepon');
$emailError = field_error('email');
$alamatError = field_error('alamat');
$catatanError = field_error('catatan');
$isActiveError = field_error('is_active');
?>
<div class="page-toolbar">
    <a href="<?= e(route('pemasok.index')) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span>Kembali ke Daftar Pemasok</span>
    </a>
</div>

<section class="card" aria-labelledby="pemasok-form-heading">
    <div class="card-header">
        <div>
            <h2 id="pemasok-form-heading" class="card-title">
                <?= e($isEdit ? 'Ubah Data Pemasok' : 'Tambah Pemasok Baru') ?>
            </h2>
            <p class="card-subtitle">
                <?php if ($isEdit): ?>
                    Perbarui informasi kontak dan alamat untuk pemasok <strong class="font-mono"><?= e($pemasok->kodePemasok) ?></strong>.
                <?php else: ?>
                    Daftarkan vendor atau rekanan pengadaan resmi untuk referensi transaksi barang masuk.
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
                <label for="pemasok-kode" class="form-label">
                    Kode Pemasok<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="pemasok-kode"
                    type="text"
                    name="kode_pemasok"
                    value="<?= $kodeValue ?>"
                    maxlength="30"
                    required
                    autocomplete="off"
                    class="form-control font-mono input-uppercase<?= $kodeError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: SUP-001"
                    <?= $kodeError !== null ? 'aria-invalid="true" aria-describedby="pemasok-kode-error"' : '' ?>
                >
                <span class="form-hint">
                    Gunakan HURUF KAPITAL, angka, titik, garis bawah, atau tanda hubung (maks. 30 karakter). Contoh: SUP-001, VND-IT.
                </span>
                <?php if ($kodeError !== null): ?>
                    <p id="pemasok-kode-error" class="field-error"><?= e($kodeError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="pemasok-nama" class="form-label">
                    Nama Pemasok<span class="required-mark" aria-hidden="true">*</span>
                </label>
                <input
                    id="pemasok-nama"
                    type="text"
                    name="nama_pemasok"
                    value="<?= $namaValue ?>"
                    maxlength="150"
                    required
                    class="form-control<?= $namaError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: PT Mitra Abadi Nusantara"
                    <?= $namaError !== null ? 'aria-invalid="true" aria-describedby="pemasok-nama-error"' : '' ?>
                >
                <?php if ($namaError !== null): ?>
                    <p id="pemasok-nama-error" class="field-error"><?= e($namaError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="pemasok-pic" class="form-label">Kontak PIC</label>
                <input
                    id="pemasok-pic"
                    type="text"
                    name="kontak_pic"
                    value="<?= $picValue ?>"
                    maxlength="100"
                    class="form-control<?= $picError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: Ibu Rina Wijaya"
                    <?= $picError !== null ? 'aria-invalid="true" aria-describedby="pemasok-pic-error"' : '' ?>
                >
                <?php if ($picError !== null): ?>
                    <p id="pemasok-pic-error" class="field-error"><?= e($picError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group">
                <label for="pemasok-telepon" class="form-label">Nomor Telepon</label>
                <input
                    id="pemasok-telepon"
                    type="text"
                    name="telepon"
                    value="<?= $teleponValue ?>"
                    maxlength="30"
                    class="form-control tabular-nums<?= $teleponError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: 021-5550199"
                    <?= $teleponError !== null ? 'aria-invalid="true" aria-describedby="pemasok-telepon-error"' : '' ?>
                >
                <?php if ($teleponError !== null): ?>
                    <p id="pemasok-telepon-error" class="field-error"><?= e($teleponError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="pemasok-email" class="form-label">Alamat Email</label>
                <input
                    id="pemasok-email"
                    type="email"
                    name="email"
                    value="<?= $emailValue ?>"
                    maxlength="150"
                    class="form-control<?= $emailError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Contoh: pengadaan@mitraabadi.co.id"
                    <?= $emailError !== null ? 'aria-invalid="true" aria-describedby="pemasok-email-error"' : '' ?>
                >
                <span class="form-hint">Opsional. Jika diisi, format email akan divalidasi oleh sistem.</span>
                <?php if ($emailError !== null): ?>
                    <p id="pemasok-email-error" class="field-error"><?= e($emailError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="pemasok-alamat" class="form-label">Alamat Lengkap</label>
                <textarea
                    id="pemasok-alamat"
                    name="alamat"
                    rows="2"
                    class="form-control<?= $alamatError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Alamat kantor atau gudang pemasok (opsional)"
                    <?= $alamatError !== null ? 'aria-invalid="true" aria-describedby="pemasok-alamat-error"' : '' ?>
                ><?= $alamatValue ?></textarea>
                <?php if ($alamatError !== null): ?>
                    <p id="pemasok-alamat-error" class="field-error"><?= e($alamatError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <label for="pemasok-catatan" class="form-label">Catatan</label>
                <textarea
                    id="pemasok-catatan"
                    name="catatan"
                    rows="2"
                    class="form-control<?= $catatanError !== null ? ' is-invalid' : '' ?>"
                    placeholder="Catatan jadwal kirim, termin, atau spesifikasi layanan (opsional)"
                    <?= $catatanError !== null ? 'aria-invalid="true" aria-describedby="pemasok-catatan-error"' : '' ?>
                ><?= $catatanValue ?></textarea>
                <?php if ($catatanError !== null): ?>
                    <p id="pemasok-catatan-error" class="field-error"><?= e($catatanError) ?></p>
                <?php endif; ?>
            </div>

            <div class="form-group form-group--full">
                <span class="form-label">Status Pemasok</span>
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
                <span class="form-hint">Pemasok nonaktif tidak tampil pada transaksi barang masuk baru, tetapi riwayat pengadaan lama tetap valid.</span>
                <?php if ($isActiveError !== null): ?>
                    <p class="field-error"><?= e($isActiveError) ?></p>
                <?php endif; ?>
            </div>
        </div>

        <div class="form-actions">
            <a href="<?= e(route('pemasok.index')) ?>" class="btn btn--outline">Batal</a>
            <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                <?= icon('check', 16) ?>
                <span><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Pemasok') ?></span>
            </button>
        </div>
    </form>
</section>
