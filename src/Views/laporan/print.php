<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Models\Pemasok;
use Venom\AldoInventoryManagement\Services\LaporanService;

/**
 * Halaman Cetak Laporan Terfilter (M9 — menggunakan layouts/print.php).
 *
 * @var string $tab
 * @var list<array<string, mixed>> $items
 * @var array<string, mixed> $summary
 * @var int $total
 * @var array<string, string> $filters
 * @var list<KategoriBarang>|null $categories
 * @var list<Lokasi>|null $locations
 * @var list<Pemasok>|null $suppliers
 * @var list<Barang>|null $barangOptions
 * @var array<string, string>|null $jenisOptions
 * @var array<string, string>|null $kondisiOptions
 * @var array<string, string>|null $statusStokOptions
 */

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
$formatRupiah = static function (?string $amount): string {
    if ($amount === null || trim($amount) === '' || !is_numeric($amount)) {
        return '—';
    }
    $numeric = (float) $amount;
    $hasFraction = abs($numeric - floor($numeric)) >= 0.005;

    return 'Rp ' . number_format($numeric, $hasFraction ? 2 : 0, ',', '.');
};

$categoryMap = [];
foreach (($categories ?? []) as $cat) {
    $categoryMap[(string) $cat->id] = $cat->namaKategori;
}
$locationMap = [];
foreach (($locations ?? []) as $loc) {
    $locationMap[(string) $loc->id] = $loc->namaLokasi;
}
$supplierMap = [];
foreach (($suppliers ?? []) as $sup) {
    $supplierMap[(string) $sup->id] = $sup->namaPemasok;
}
$barangMap = [];
foreach (($barangOptions ?? []) as $brg) {
    $barangMap[(string) $brg->id] = $brg->kodeBarang . ' — ' . $brg->namaBarang;
}

$activeFilterBadges = [];
if (($filters['tanggal_dari'] ?? '') !== '' || ($filters['tanggal_sampai'] ?? '') !== '') {
    $dari = ($filters['tanggal_dari'] ?? '') !== '' ? $formatDate($filters['tanggal_dari']) : 'Awal';
    $sampai = ($filters['tanggal_sampai'] ?? '') !== '' ? $formatDate($filters['tanggal_sampai']) : 'Sekarang';
    $activeFilterBadges[] = ['label' => 'Periode Tanggal', 'value' => $dari . ' s.d. ' . $sampai];
}
if (($filters['search'] ?? '') !== '') {
    $activeFilterBadges[] = ['label' => 'Kata Kunci', 'value' => $filters['search']];
}
if (($filters['jenis_mutasi'] ?? '') !== '') {
    $activeFilterBadges[] = [
        'label' => 'Jenis Mutasi',
        'value' => $filters['jenis_mutasi'] === 'masuk' ? 'Barang Masuk (+)' : 'Barang Keluar (-)',
    ];
}
if (($filters['barang_id'] ?? '') !== '') {
    $bid = $filters['barang_id'];
    $activeFilterBadges[] = ['label' => 'Barang', 'value' => $barangMap[$bid] ?? ('ID #' . $bid)];
}
if (($filters['kategori_id'] ?? '') !== '') {
    $kid = $filters['kategori_id'];
    $activeFilterBadges[] = ['label' => 'Kategori', 'value' => $categoryMap[$kid] ?? ('ID #' . $kid)];
}
if (($filters['lokasi_id'] ?? '') !== '') {
    $lid = $filters['lokasi_id'];
    $activeFilterBadges[] = ['label' => 'Lokasi', 'value' => $locationMap[$lid] ?? ('ID #' . $lid)];
}
if (($filters['pemasok_id'] ?? '') !== '') {
    $sid = $filters['pemasok_id'];
    $activeFilterBadges[] = ['label' => 'Pemasok', 'value' => $supplierMap[$sid] ?? ('ID #' . $sid)];
}
if (($filters['penerima'] ?? '') !== '') {
    $activeFilterBadges[] = ['label' => 'Penerima / Unit', 'value' => $filters['penerima']];
}
if (($filters['jenis_barang'] ?? '') !== '') {
    $jb = $filters['jenis_barang'];
    $activeFilterBadges[] = ['label' => 'Jenis Barang', 'value' => ($jenisOptions[$jb] ?? Barang::jenisLabelFor($jb))];
}
if (($filters['status_stok'] ?? '') !== '') {
    $ss = $filters['status_stok'];
    $activeFilterBadges[] = ['label' => 'Status Stok', 'value' => ($statusStokOptions[$ss] ?? ucfirst($ss))];
}
if (in_array(strtolower((string) ($filters['hanya_kritis'] ?? '')), ['1', 'true', 'yes', 'on'], true)) {
    $activeFilterBadges[] = ['label' => 'Preset Stok', 'value' => 'Hanya Stok Menipis & Habis'];
}
if (($filters['kondisi'] ?? '') !== '') {
    $kd = $filters['kondisi'];
    $activeFilterBadges[] = ['label' => 'Kondisi Fisik', 'value' => ($kondisiOptions[$kd] ?? Barang::kondisiLabelFor($kd))];
}
if (($filters['status'] ?? '') !== '') {
    $activeFilterBadges[] = ['label' => 'Status', 'value' => ucfirst($filters['status'])];
}
?>

<section class="print-doc-meta-grid" aria-label="Ringkasan Filter Aktif Laporan">
    <?php if ($activeFilterBadges === []): ?>
        <div class="print-doc-meta-item">
            <span class="print-doc-meta-label">Cakupan Filter</span>
            <span class="print-doc-meta-value">Semua Data (Tanpa Filter Khusus)</span>
        </div>
    <?php else: ?>
        <?php foreach ($activeFilterBadges as $fb): ?>
            <div class="print-doc-meta-item">
                <span class="print-doc-meta-label"><?= e($fb['label']) ?></span>
                <span class="print-doc-meta-value"><?= e($fb['value']) ?></span>
            </div>
        <?php endforeach; ?>
    <?php endif; ?>

    <div class="print-doc-meta-item">
        <span class="print-doc-meta-label">Total Data Tercetak</span>
        <span class="print-doc-meta-value tabular-nums"><?= e($formatInt((int) $total)) ?> baris</span>
    </div>
</section>

<div class="print-summary-strip" aria-label="Ringkasan Hasil Laporan">
    <?php if ($tab === LaporanService::TAB_MUTASI): ?>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Baris</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_baris'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Masuk (Selesai)</span>
            <strong class="tabular-nums">+<?= e($formatInt((int) ($summary['total_masuk_unit'] ?? 0))) ?> Unit</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Keluar (Selesai)</span>
            <strong class="tabular-nums">-<?= e($formatInt((int) ($summary['total_keluar_unit'] ?? 0))) ?> Unit</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Selisih Bersih</span>
            <?php $net = (int) ($summary['net_unit'] ?? 0); ?>
            <strong class="tabular-nums"><?= e(($net > 0 ? '+' : '') . $formatInt($net)) ?> Unit</strong>
        </div>
    <?php elseif ($tab === LaporanService::TAB_STOK): ?>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total SKU</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_sku'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Unit</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_unit'] ?? 0))) ?> Unit</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Stok Kritis</span>
            <strong class="tabular-nums">
                <?= e($formatInt((int) ($summary['total_kritis'] ?? 0))) ?>
                (<?= e($formatInt((int) ($summary['total_habis'] ?? 0))) ?> habis, <?= e($formatInt((int) ($summary['total_menipis'] ?? 0))) ?> menipis)
            </strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Estimasi Nilai Stok</span>
            <strong class="tabular-nums"><?= e($formatRupiah((string) ($summary['total_estimasi_nilai'] ?? '0'))) ?></strong>
        </div>
    <?php elseif ($tab === LaporanService::TAB_MASUK): ?>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Dokumen Selesai</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_transaksi'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Baris</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_baris'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Qty Masuk</span>
            <strong class="tabular-nums">+<?= e($formatInt((int) ($summary['total_qty'] ?? 0))) ?> Unit</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Estimasi Nilai</span>
            <strong class="tabular-nums"><?= e($formatRupiah((string) ($summary['total_nilai'] ?? '0'))) ?></strong>
        </div>
    <?php elseif ($tab === LaporanService::TAB_KELUAR): ?>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Dokumen Selesai</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_transaksi'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Baris</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_baris'] ?? 0))) ?></strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Qty Keluar</span>
            <strong class="tabular-nums">-<?= e($formatInt((int) ($summary['total_qty'] ?? 0))) ?> Unit</strong>
        </div>
    <?php elseif ($tab === LaporanService::TAB_ASET): ?>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Jenis Aset</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_aset_sku'] ?? 0))) ?> SKU</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Total Unit Aset</span>
            <strong class="tabular-nums"><?= e($formatInt((int) ($summary['total_aset_unit'] ?? 0))) ?> Unit</strong>
        </div>
        <div class="print-summary-item">
            <span class="print-doc-meta-label">Estimasi Nilai Aset</span>
            <strong class="tabular-nums"><?= e($formatRupiah((string) ($summary['total_nilai_aset'] ?? '0'))) ?></strong>
        </div>
    <?php endif; ?>
</div>

<?php if ($items === []): ?>
    <div class="print-note-box">
        Tidak ada data laporan yang sesuai dengan filter aktif untuk dicetak.
    </div>
<?php elseif ($tab === LaporanService::TAB_MUTASI): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">No</th>
                <th scope="col">Tanggal</th>
                <th scope="col">Kode Transaksi</th>
                <th scope="col">Mutasi</th>
                <th scope="col">SKU</th>
                <th scope="col">Nama Barang</th>
                <th scope="col">Lokasi</th>
                <th scope="col" class="text-right">Jumlah</th>
                <th scope="col">Pemasok / Penerima</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $row): ?>
                <?php $isMasuk = ($row['jenis_mutasi'] ?? '') === 'masuk'; ?>
                <tr>
                    <td class="tabular-nums"><?= e((string) ($idx + 1)) ?></td>
                    <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_transaksi'] ?? ''))) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_transaksi'] ?? '')) ?></td>
                    <td><?= $isMasuk ? '+ Masuk' : '- Keluar' ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_lokasi'] ?? '')) ?></td>
                    <td class="text-right tabular-nums">
                        <?= e(($isMasuk ? '+' : '-') . $formatInt((int) ($row['jumlah'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                    </td>
                    <td><?= e((string) ($row['pihak_terkait'] ?? '')) ?></td>
                    <td><?= e((string) ($row['status_label'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php elseif ($tab === LaporanService::TAB_STOK): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">No</th>
                <th scope="col">SKU</th>
                <th scope="col">Nama Barang</th>
                <th scope="col">Kategori</th>
                <th scope="col">Lokasi</th>
                <th scope="col" class="text-right">Stok / Min</th>
                <th scope="col">Status Stok</th>
                <th scope="col">Kondisi</th>
                <th scope="col" class="text-right">Estimasi Nilai</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $row): ?>
                <tr>
                    <td class="tabular-nums"><?= e((string) ($idx + 1)) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_kategori'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_lokasi'] ?? '')) ?></td>
                    <td class="text-right tabular-nums">
                        <?= e($formatInt((int) ($row['stok'] ?? 0))) ?> / <?= e($formatInt((int) ($row['stok_minimum'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                    </td>
                    <td><?= e((string) ($row['status_stok_label'] ?? '')) ?></td>
                    <td><?= e((string) ($row['kondisi_label'] ?? '')) ?></td>
                    <td class="text-right tabular-nums"><?= e($formatRupiah($row['estimasi_nilai'] ?? null)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php elseif ($tab === LaporanService::TAB_MASUK): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">No</th>
                <th scope="col">Tanggal</th>
                <th scope="col">Kode Transaksi</th>
                <th scope="col">Pemasok</th>
                <th scope="col">SKU</th>
                <th scope="col">Nama Barang</th>
                <th scope="col" class="text-right">Jumlah</th>
                <th scope="col" class="text-right">Harga Satuan</th>
                <th scope="col" class="text-right">Subtotal</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $row): ?>
                <tr>
                    <td class="tabular-nums"><?= e((string) ($idx + 1)) ?></td>
                    <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_masuk'] ?? ''))) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_transaksi'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_pemasok'] ?? '')) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_barang'] ?? '')) ?></td>
                    <td class="text-right tabular-nums">
                        +<?= e($formatInt((int) ($row['jumlah'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                    </td>
                    <td class="text-right tabular-nums"><?= e($formatRupiah($row['harga_satuan'] ?? null)) ?></td>
                    <td class="text-right tabular-nums"><?= e($formatRupiah($row['subtotal'] ?? null)) ?></td>
                    <td><?= e((string) ($row['status_label'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php elseif ($tab === LaporanService::TAB_KELUAR): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">No</th>
                <th scope="col">Tanggal</th>
                <th scope="col">Kode Transaksi</th>
                <th scope="col">Penerima / Unit</th>
                <th scope="col">SKU</th>
                <th scope="col">Nama Barang</th>
                <th scope="col" class="text-right">Jumlah</th>
                <th scope="col">Petugas</th>
                <th scope="col">Status</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $row): ?>
                <tr>
                    <td class="tabular-nums"><?= e((string) ($idx + 1)) ?></td>
                    <td class="tabular-nums"><?= e($formatDate((string) ($row['tanggal_keluar'] ?? ''))) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_transaksi'] ?? '')) ?></td>
                    <td><?= e((string) ($row['penerima'] ?? '')) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_barang'] ?? '')) ?></td>
                    <td class="text-right tabular-nums">
                        -<?= e($formatInt((int) ($row['jumlah'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                    </td>
                    <td><?= e((string) ($row['petugas_nama'] ?? '')) ?></td>
                    <td><?= e((string) ($row['status_label'] ?? '')) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php elseif ($tab === LaporanService::TAB_ASET): ?>
    <table class="data-table">
        <thead>
            <tr>
                <th scope="col">No</th>
                <th scope="col">Kode Aset / SKU</th>
                <th scope="col">Nama Aset</th>
                <th scope="col">Kategori</th>
                <th scope="col">Lokasi</th>
                <th scope="col" class="text-right">Jumlah</th>
                <th scope="col">Kondisi Fisik</th>
                <th scope="col" class="text-right">Harga Referensi</th>
                <th scope="col" class="text-right">Estimasi Nilai</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($items as $idx => $row): ?>
                <tr>
                    <td class="tabular-nums"><?= e((string) ($idx + 1)) ?></td>
                    <td class="font-mono"><?= e((string) ($row['kode_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_barang'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_kategori'] ?? '')) ?></td>
                    <td><?= e((string) ($row['nama_lokasi'] ?? '')) ?></td>
                    <td class="text-right tabular-nums">
                        <?= e($formatInt((int) ($row['stok'] ?? 0))) ?> <?= e((string) ($row['satuan'] ?? '')) ?>
                    </td>
                    <td><?= e((string) ($row['kondisi_label'] ?? '')) ?></td>
                    <td class="text-right tabular-nums"><?= e($formatRupiah($row['harga_satuan'] ?? null)) ?></td>
                    <td class="text-right tabular-nums"><?= e($formatRupiah($row['estimasi_nilai'] ?? null)) ?></td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>
