<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Form Master Barang & Aset (Mode Admin Create/Edit & Mode Operasional Staff Gudang).
 *
 * @var string $mode 'create'|'edit'|'operational'
 * @var Barang|null $barang
 * @var list<KategoriBarang>|null $categories
 * @var list<Lokasi> $locations
 * @var array<string, string>|null $jenisOptions
 * @var array<string, string> $kondisiOptions
 * @var string $formAction
 * @var string $formMethod
 */

$resolvedMode = (string) ($mode ?? 'create');
$isOperational = $resolvedMode === 'operational' && $barang !== null;
$isEdit = $resolvedMode === 'edit' && $barang !== null;
$defaultMethod = match (true) {
    $isOperational => 'PATCH',
    $isEdit => 'PUT',
    default => 'POST',
};
$resolvedMethod = strtoupper((string) ($formMethod ?? $defaultMethod));

$categoryList = is_array($categories ?? null) ? $categories : [];
$locationList = is_array($locations ?? null) ? $locations : [];
$jenisList = is_array($jenisOptions ?? null) ? $jenisOptions : Barang::JENIS_LABELS;
$kondisiList = is_array($kondisiOptions ?? null) ? $kondisiOptions : Barang::KONDISI_LABELS;

$kodeValue = old('kode_barang', $barang?->kodeBarang ?? '');
$namaValue = old('nama_barang', $barang?->namaBarang ?? '');
$selectedJenis = (string) old_raw('jenis_barang', $barang?->jenisBarang ?? Barang::JENIS_HABIS_PAKAI);
$selectedKategoriId = (string) old_raw('kategori_id', $barang !== null ? (string) $barang->kategoriId : '');
$selectedLokasiId = (string) old_raw('lokasi_id', $barang !== null ? (string) $barang->lokasiId : '');
$satuanValue = old('satuan', $barang?->satuan ?? '');
$stokValue = old('stok', $barang !== null ? (string) $barang->stok : '0');
$stokMinValue = old('stok_minimum', $barang !== null ? (string) $barang->stokMinimum : '0');
$selectedKondisi = (string) old_raw('kondisi', $barang?->kondisi ?? Barang::KONDISI_BAIK);
$hargaValue = old('harga_satuan', $barang?->hargaSatuan ?? '');
$keteranganValue = old('keterangan', $barang?->keterangan ?? '');
$rawIsActive = old_raw('is_active', $barang !== null ? ($barang->isActive ? '1' : '0') : '1');
$isActiveChecked = in_array(strtolower(trim((string) $rawIsActive)), ['1', 'true', 'yes', 'on', 'aktif'], true);

$kodeError = field_error('kode_barang');
$namaError = field_error('nama_barang');
$jenisError = field_error('jenis_barang');
$kategoriError = field_error('kategori_id');
$lokasiError = field_error('lokasi_id');
$satuanError = field_error('satuan');
$stokError = field_error('stok');
$stokMinError = field_error('stok_minimum');
$kondisiError = field_error('kondisi');
$hargaError = field_error('harga_satuan');
$keteranganError = field_error('keterangan');
$isActiveError = field_error('is_active');

// Sertakan kategori/lokasi saat ini jika sedang nonaktif agar data edit tetap utuh
$hasCurrentKategori = $barang === null;
foreach ($categoryList as $cat) {
    if ($barang !== null && $cat->id === $barang->kategoriId) {
        $hasCurrentKategori = true;
        break;
    }
}

$hasCurrentLokasi = $barang === null;
foreach ($locationList as $loc) {
    if ($barang !== null && $loc->id === $barang->lokasiId) {
        $hasCurrentLokasi = true;
        break;
    }
}

$backUrl = $isOperational && $barang !== null
    ? route('barang.show', ['id' => $barang->id])
    : route('barang.index');
$backLabel = $isOperational ? 'Kembali ke Detail Barang' : 'Kembali ke Daftar Barang';
?>
<div class="page-toolbar">
    <a href="<?= e($backUrl) ?>" class="btn btn--outline btn--sm">
        <?= icon('chevron-left', 16) ?>
        <span><?= e($backLabel) ?></span>
    </a>
</div>

<section class="card" aria-labelledby="barang-form-heading">
    <div class="card-header">
        <div>
            <h2 id="barang-form-heading" class="card-title">
                <?php if ($isOperational): ?>
                    Update Info Operasional Barang
                <?php elseif ($isEdit): ?>
                    Ubah Data Barang / Aset
                <?php else: ?>
                    Tambah Barang / Aset Baru
                <?php endif; ?>
            </h2>
            <p class="card-subtitle">
                <?php if ($isOperational): ?>
                    Perbarui lokasi penyimpanan, kondisi fisik, atau catatan operasional untuk SKU
                    <strong class="font-mono"><?= e($barang->kodeBarang) ?></strong>.
                <?php elseif ($isEdit): ?>
                    Perbarui atribut master barang/aset untuk SKU
                    <strong class="font-mono"><?= e($barang->kodeBarang) ?></strong>.
                <?php else: ?>
                    Daftarkan barang habis pakai atau aset tetap baru beserta stok awal dan ambang batas minimum.
                <?php endif; ?>
            </p>
        </div>
    </div>

    <?php if ($isOperational && $barang !== null): ?>
        <div class="lock-notice" role="note">
            <?= icon('lock', 18) ?>
            <div>
                <p class="lock-notice-title">Kolom Stok &amp; Identitas Barang Terkunci</p>
                <p class="lock-notice-desc">
                    Perubahan stok hanya melalui Barang Masuk / Barang Keluar. Staff Gudang hanya diperbolehkan mengubah
                    <strong>Lokasi Penyimpanan</strong>, <strong>Kondisi</strong>, dan <strong>Keterangan</strong>.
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
                    <label for="op-kode-barang" class="form-label">SKU / Kode Barang</label>
                    <input
                        id="op-kode-barang"
                        type="text"
                        value="<?= e($barang->kodeBarang) ?>"
                        class="form-control font-mono"
                        readonly
                        disabled
                    >
                </div>

                <div class="form-group">
                    <label for="op-nama-barang" class="form-label">Nama Barang / Aset</label>
                    <input
                        id="op-nama-barang"
                        type="text"
                        value="<?= e($barang->namaBarang) ?>"
                        class="form-control"
                        readonly
                        disabled
                    >
                </div>

                <div class="form-group">
                    <label for="op-stok" class="form-label">Stok Saat Ini</label>
                    <input
                        id="op-stok"
                        type="text"
                        value="<?= e((string) $barang->stok . ' ' . $barang->satuan) ?>"
                        class="form-control tabular-nums"
                        readonly
                        disabled
                    >
                    <span class="form-hint">Perubahan stok hanya melalui Barang Masuk / Barang Keluar.</span>
                </div>

                <div class="form-group">
                    <label for="op-stok-min" class="form-label">Stok Minimum</label>
                    <input
                        id="op-stok-min"
                        type="text"
                        value="<?= e((string) $barang->stokMinimum . ' ' . $barang->satuan) ?>"
                        class="form-control tabular-nums"
                        readonly
                        disabled
                    >
                    <span class="form-hint">Perubahan stok minimum hanya dapat dilakukan oleh Admin.</span>
                </div>

                <div class="form-group">
                    <label for="op-lokasi" class="form-label">
                        Lokasi Penyimpanan<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="op-lokasi"
                        name="lokasi_id"
                        required
                        class="form-control<?= $lokasiError !== null ? ' is-invalid' : '' ?>"
                        <?= $lokasiError !== null ? 'aria-invalid="true" aria-describedby="op-lokasi-error"' : '' ?>
                    >
                        <option value="">— Pilih Lokasi Penyimpanan —</option>
                        <?php if (!$hasCurrentLokasi): ?>
                            <option
                                value="<?= e((string) $barang->lokasiId) ?>"
                                <?= $selectedLokasiId === (string) $barang->lokasiId ? 'selected' : '' ?>
                            >
                                <?= e($barang->namaLokasi) ?> (Nonaktif)
                            </option>
                        <?php endif; ?>
                        <?php foreach ($locationList as $loc): ?>
                            <option
                                value="<?= e((string) $loc->id) ?>"
                                <?= $selectedLokasiId === (string) $loc->id ? 'selected' : '' ?>
                            >
                                <?= e($loc->namaLokasi) ?> (<?= e($loc->kodeLokasi) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($lokasiError !== null): ?>
                        <p id="op-lokasi-error" class="field-error"><?= e($lokasiError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="op-kondisi" class="form-label">
                        Kondisi Fisik<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="op-kondisi"
                        name="kondisi"
                        required
                        class="form-control<?= $kondisiError !== null ? ' is-invalid' : '' ?>"
                        <?= $kondisiError !== null ? 'aria-invalid="true" aria-describedby="op-kondisi-error"' : '' ?>
                    >
                        <?php foreach ($kondisiList as $val => $label): ?>
                            <option
                                value="<?= e($val) ?>"
                                <?= $selectedKondisi === $val ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($kondisiError !== null): ?>
                        <p id="op-kondisi-error" class="field-error"><?= e($kondisiError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group form-group--full">
                    <label for="op-keterangan" class="form-label">Keterangan Operasional</label>
                    <textarea
                        id="op-keterangan"
                        name="keterangan"
                        rows="3"
                        class="form-control<?= $keteranganError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Catatan pemindahan rak, hasil pengecekan fisik, atau detail perbaikan (opsional)"
                        <?= $keteranganError !== null ? 'aria-invalid="true" aria-describedby="op-keterangan-error"' : '' ?>
                    ><?= $keteranganValue ?></textarea>
                    <?php if ($keteranganError !== null): ?>
                        <p id="op-keterangan-error" class="field-error"><?= e($keteranganError) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(route('barang.show', ['id' => $barang->id])) ?>" class="btn btn--outline">Batal</a>
                <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                    <?= icon('check', 16) ?>
                    <span>Simpan Info Operasional</span>
                </button>
            </div>
        </form>
    <?php else: ?>
        <form method="POST" action="<?= e($formAction) ?>" class="stack-form" novalidate>
            <?= csrf_field() ?>
            <?php if ($resolvedMethod !== 'POST'): ?>
                <?= method_field($resolvedMethod) ?>
            <?php endif; ?>

            <div class="form-grid">
                <div class="form-group">
                    <label for="barang-kode" class="form-label">
                        Kode Barang / SKU<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="barang-kode"
                        type="text"
                        name="kode_barang"
                        value="<?= $kodeValue ?>"
                        maxlength="50"
                        required
                        autocomplete="off"
                        class="form-control font-mono input-uppercase<?= $kodeError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Contoh: BRG-ELK-001"
                        <?= $kodeError !== null ? 'aria-invalid="true" aria-describedby="barang-kode-error"' : '' ?>
                    >
                    <span class="form-hint">
                        Gunakan HURUF KAPITAL, angka, titik, garis bawah, atau tanda hubung (otomatis uppercase, maks. 50 karakter).
                    </span>
                    <?php if ($kodeError !== null): ?>
                        <p id="barang-kode-error" class="field-error"><?= e($kodeError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-nama" class="form-label">
                        Nama Barang / Aset<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="barang-nama"
                        type="text"
                        name="nama_barang"
                        value="<?= $namaValue ?>"
                        maxlength="180"
                        required
                        class="form-control<?= $namaError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Contoh: Laptop Dell Latitude 5430"
                        <?= $namaError !== null ? 'aria-invalid="true" aria-describedby="barang-nama-error"' : '' ?>
                    >
                    <?php if ($namaError !== null): ?>
                        <p id="barang-nama-error" class="field-error"><?= e($namaError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-jenis" class="form-label">
                        Jenis Inventaris<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="barang-jenis"
                        name="jenis_barang"
                        required
                        class="form-control<?= $jenisError !== null ? ' is-invalid' : '' ?>"
                        <?= $jenisError !== null ? 'aria-invalid="true" aria-describedby="barang-jenis-error"' : '' ?>
                    >
                        <?php foreach ($jenisList as $val => $label): ?>
                            <option
                                value="<?= e($val) ?>"
                                <?= $selectedJenis === $val ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <span class="form-hint">Habis Pakai untuk barang konsumsi; Aset untuk peralatan tetap.</span>
                    <?php if ($jenisError !== null): ?>
                        <p id="barang-jenis-error" class="field-error"><?= e($jenisError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-kategori" class="form-label">
                        Kategori Barang<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="barang-kategori"
                        name="kategori_id"
                        required
                        class="form-control<?= $kategoriError !== null ? ' is-invalid' : '' ?>"
                        <?= $kategoriError !== null ? 'aria-invalid="true" aria-describedby="barang-kategori-error"' : '' ?>
                    >
                        <option value="">— Pilih Kategori Aktif —</option>
                        <?php if ($isEdit && !$hasCurrentKategori): ?>
                            <option
                                value="<?= e((string) $barang->kategoriId) ?>"
                                <?= $selectedKategoriId === (string) $barang->kategoriId ? 'selected' : '' ?>
                            >
                                <?= e($barang->namaKategori) ?> (Nonaktif)
                            </option>
                        <?php endif; ?>
                        <?php foreach ($categoryList as $cat): ?>
                            <option
                                value="<?= e((string) $cat->id) ?>"
                                <?= $selectedKategoriId === (string) $cat->id ? 'selected' : '' ?>
                            >
                                <?= e($cat->namaKategori) ?> (<?= e($cat->kodeKategori) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($kategoriError !== null): ?>
                        <p id="barang-kategori-error" class="field-error"><?= e($kategoriError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-lokasi" class="form-label">
                        Lokasi Penyimpanan<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="barang-lokasi"
                        name="lokasi_id"
                        required
                        class="form-control<?= $lokasiError !== null ? ' is-invalid' : '' ?>"
                        <?= $lokasiError !== null ? 'aria-invalid="true" aria-describedby="barang-lokasi-error"' : '' ?>
                    >
                        <option value="">— Pilih Lokasi Aktif —</option>
                        <?php if ($isEdit && !$hasCurrentLokasi): ?>
                            <option
                                value="<?= e((string) $barang->lokasiId) ?>"
                                <?= $selectedLokasiId === (string) $barang->lokasiId ? 'selected' : '' ?>
                            >
                                <?= e($barang->namaLokasi) ?> (Nonaktif)
                            </option>
                        <?php endif; ?>
                        <?php foreach ($locationList as $loc): ?>
                            <option
                                value="<?= e((string) $loc->id) ?>"
                                <?= $selectedLokasiId === (string) $loc->id ? 'selected' : '' ?>
                            >
                                <?= e($loc->namaLokasi) ?> (<?= e($loc->kodeLokasi) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($lokasiError !== null): ?>
                        <p id="barang-lokasi-error" class="field-error"><?= e($lokasiError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-satuan" class="form-label">
                        Satuan<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="barang-satuan"
                        type="text"
                        name="satuan"
                        value="<?= $satuanValue ?>"
                        maxlength="30"
                        required
                        class="form-control<?= $satuanError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Contoh: pcs, unit, rim, box, set"
                        <?= $satuanError !== null ? 'aria-invalid="true" aria-describedby="barang-satuan-error"' : '' ?>
                    >
                    <?php if ($satuanError !== null): ?>
                        <p id="barang-satuan-error" class="field-error"><?= e($satuanError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-stok" class="form-label">
                        <?= e($isEdit ? 'Stok Saat Ini (Terkunci)' : 'Stok Awal') ?>
                        <?php if (!$isEdit): ?><span class="required-mark" aria-hidden="true">*</span><?php endif; ?>
                    </label>
                    <?php if ($isEdit): ?>
                        <input
                            id="barang-stok"
                            type="text"
                            value="<?= e((string) $barang->stok . ' ' . $barang->satuan) ?>"
                            class="form-control tabular-nums"
                            readonly
                            disabled
                        >
                        <span class="form-hint">
                            Saldo stok tidak dapat diubah di form edit. Perubahan stok hanya melalui transaksi Barang Masuk / Barang Keluar.
                        </span>
                    <?php else: ?>
                        <input
                            id="barang-stok"
                            type="number"
                            name="stok"
                            value="<?= $stokValue ?>"
                            min="0"
                            step="1"
                            required
                            class="form-control tabular-nums<?= $stokError !== null ? ' is-invalid' : '' ?>"
                            <?= $stokError !== null ? 'aria-invalid="true" aria-describedby="barang-stok-error"' : '' ?>
                        >
                        <span class="form-hint">Stok awal saat registrasi barang (bilangan bulat &gt;= 0).</span>
                        <?php if ($stokError !== null): ?>
                            <p id="barang-stok-error" class="field-error"><?= e($stokError) ?></p>
                        <?php endif; ?>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-stok-minimum" class="form-label">
                        Stok Minimum<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <input
                        id="barang-stok-minimum"
                        type="number"
                        name="stok_minimum"
                        value="<?= $stokMinValue ?>"
                        min="0"
                        step="1"
                        required
                        class="form-control tabular-nums<?= $stokMinError !== null ? ' is-invalid' : '' ?>"
                        <?= $stokMinError !== null ? 'aria-invalid="true" aria-describedby="barang-stok-min-error"' : '' ?>
                    >
                    <span class="form-hint">Ambang batas untuk memicu status peringatan Menipis (&lt;= stok minimum).</span>
                    <?php if ($stokMinError !== null): ?>
                        <p id="barang-stok-min-error" class="field-error"><?= e($stokMinError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-kondisi" class="form-label">
                        Kondisi Fisik<span class="required-mark" aria-hidden="true">*</span>
                    </label>
                    <select
                        id="barang-kondisi"
                        name="kondisi"
                        required
                        class="form-control<?= $kondisiError !== null ? ' is-invalid' : '' ?>"
                        <?= $kondisiError !== null ? 'aria-invalid="true" aria-describedby="barang-kondisi-error"' : '' ?>
                    >
                        <?php foreach ($kondisiList as $val => $label): ?>
                            <option
                                value="<?= e($val) ?>"
                                <?= $selectedKondisi === $val ? 'selected' : '' ?>
                            >
                                <?= e($label) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($kondisiError !== null): ?>
                        <p id="barang-kondisi-error" class="field-error"><?= e($kondisiError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group">
                    <label for="barang-harga" class="form-label">Harga Satuan Referensi (Rp)</label>
                    <input
                        id="barang-harga"
                        type="number"
                        name="harga_satuan"
                        value="<?= $hargaValue ?>"
                        min="0"
                        step="0.01"
                        class="form-control tabular-nums<?= $hargaError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Opsional, contoh: 125000"
                        <?= $hargaError !== null ? 'aria-invalid="true" aria-describedby="barang-harga-error"' : '' ?>
                    >
                    <span class="form-hint">Opsional, digunakan untuk estimasi nilai inventaris pada detail barang dan laporan.</span>
                    <?php if ($hargaError !== null): ?>
                        <p id="barang-harga-error" class="field-error"><?= e($hargaError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group form-group--full">
                    <label for="barang-keterangan" class="form-label">Keterangan</label>
                    <textarea
                        id="barang-keterangan"
                        name="keterangan"
                        rows="3"
                        class="form-control<?= $keteranganError !== null ? ' is-invalid' : '' ?>"
                        placeholder="Spesifikasi teknis, merek, nomor seri, atau catatan tambahan (opsional)"
                        <?= $keteranganError !== null ? 'aria-invalid="true" aria-describedby="barang-keterangan-error"' : '' ?>
                    ><?= $keteranganValue ?></textarea>
                    <?php if ($keteranganError !== null): ?>
                        <p id="barang-keterangan-error" class="field-error"><?= e($keteranganError) ?></p>
                    <?php endif; ?>
                </div>

                <div class="form-group form-group--full">
                    <span class="form-label">Status Item</span>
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
                    <span class="form-hint">Item nonaktif tidak dapat dipilih pada transaksi masuk/keluar baru, namun riwayat mutasi tetap utuh.</span>
                    <?php if ($isActiveError !== null): ?>
                        <p class="field-error"><?= e($isActiveError) ?></p>
                    <?php endif; ?>
                </div>
            </div>

            <div class="form-actions">
                <a href="<?= e(route('barang.index')) ?>" class="btn btn--outline">Batal</a>
                <button type="submit" class="btn btn--dark" data-loading-text="Menyimpan...">
                    <?= icon('check', 16) ?>
                    <span><?= e($isEdit ? 'Simpan Perubahan' : 'Simpan Barang') ?></span>
                </button>
            </div>
        </form>
    <?php endif; ?>
</section>
