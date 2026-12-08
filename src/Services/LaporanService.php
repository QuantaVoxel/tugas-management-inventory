<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use DateTimeImmutable;
use DateTimeZone;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LaporanRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;

/**
 * Layanan bisnis Laporan & Riwayat Mutasi 5 Tab, Print Data, dan Penyusunan Ekspor CSV (M9).
 */
final class LaporanService
{
    public const TAB_MUTASI = 'mutasi';
    public const TAB_STOK = 'stok';
    public const TAB_MASUK = 'masuk';
    public const TAB_KELUAR = 'keluar';
    public const TAB_ASET = 'aset';

    /** @var list<string> */
    public const TABS = [
        self::TAB_MUTASI,
        self::TAB_STOK,
        self::TAB_MASUK,
        self::TAB_KELUAR,
        self::TAB_ASET,
    ];

    /** @var list<string> */
    public const OPERATIONAL_TABS = [
        self::TAB_MUTASI,
        self::TAB_STOK,
    ];

    /** @var list<string> */
    public const MANAGERIAL_TABS = [
        self::TAB_MASUK,
        self::TAB_KELUAR,
        self::TAB_ASET,
    ];

    /** @var array<string, string> */
    public const TAB_TITLES = [
        self::TAB_MUTASI => 'Riwayat Mutasi Terpadu',
        self::TAB_STOK => 'Laporan Posisi Stok & Kritis',
        self::TAB_MASUK => 'Laporan Rekapitulasi Barang Masuk',
        self::TAB_KELUAR => 'Laporan Rekapitulasi Barang Keluar',
        self::TAB_ASET => 'Laporan Daftar & Kondisi Aset',
    ];

    private readonly string $timezone;

    public function __construct(
        private readonly LaporanRepository $laporanRepo,
        private readonly KategoriBarangRepository $kategoriRepo,
        private readonly LokasiRepository $lokasiRepo,
        private readonly PemasokRepository $pemasokRepo,
        private readonly BarangRepository $barangRepo,
        ?AppConfig $appConfig = null,
    ) {
        $this->timezone = $appConfig?->timezone ?? AppConfig::DEFAULT_TIMEZONE;
    }

    public function getCriticalStockCount(): int
    {
        return $this->laporanRepo->countCriticalStock();
    }

    /**
     * @throws NotFoundException
     */
    public function normalizeTab(string $tab): string
    {
        $normalized = strtolower(trim($tab));
        if ($normalized === '') {
            return self::TAB_MUTASI;
        }

        if (!in_array($normalized, self::TABS, true)) {
            throw new NotFoundException('Jenis laporan tidak ditemukan.');
        }

        return $normalized;
    }

    public function isManagerialTab(string $tab): bool
    {
        return in_array(strtolower(trim($tab)), self::MANAGERIAL_TABS, true);
    }

    /**
     * Mengambil daftar referensi dropdown untuk panel filter laporan.
     *
     * @return array<string, mixed>
     */
    public function getFilterOptions(): array
    {
        return [
            'categories' => $this->kategoriRepo->allActive(),
            'locations' => $this->lokasiRepo->allActive(),
            'suppliers' => $this->pemasokRepo->allActive(),
            'items' => $this->barangRepo->allActive(),
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'statusStokOptions' => [
                'tersedia' => 'Tersedia',
                'menipis' => 'Menipis',
                'habis' => 'Habis',
                'kritis' => 'Stok Menipis & Habis',
            ],
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getMutasiReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_transaksi',
        string $dir = 'DESC',
    ): array {
        return $this->laporanRepo->getMutasiReport($filters, $page, $perPage, $sort, $dir, true);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getStokReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'nama_barang',
        string $dir = 'ASC',
    ): array {
        return $this->laporanRepo->getStokReport($filters, $page, $perPage, $sort, $dir, true);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getMasukReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_masuk',
        string $dir = 'DESC',
    ): array {
        return $this->laporanRepo->getMasukReport($filters, $page, $perPage, $sort, $dir, true);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getKeluarReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_keluar',
        string $dir = 'DESC',
    ): array {
        return $this->laporanRepo->getKeluarReport($filters, $page, $perPage, $sort, $dir, true);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function getAsetReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'nama_barang',
        string $dir = 'ASC',
    ): array {
        return $this->laporanRepo->getAsetReport($filters, $page, $perPage, $sort, $dir, true);
    }

    /**
     * Menyusun dataset penuh (tanpa paginasi) untuk halaman cetak laporan terfilter (/laporan/print).
     *
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     * @throws NotFoundException
     */
    public function getPrintData(string $tab, array $filters = []): array
    {
        $normalizedTab = $this->normalizeTab($tab);
        $report = $this->fetchFullReportByTab($normalizedTab, $filters);

        return [
            'tab' => $normalizedTab,
            'title' => self::TAB_TITLES[$normalizedTab] ?? 'Laporan Inventaris',
            'items' => $report['items'],
            'summary' => $report['summary'],
            'total' => $report['total'],
            'filters' => $filters,
            'printedAt' => (new DateTimeImmutable('now', new DateTimeZone($this->timezone)))->format('d/m/Y H:i'),
        ];
    }

    /**
     * Menyusun payload CSV terfilter (headers, rows, filename) untuk dialirkan via Response::csvDownload().
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     filename: string,
     *     headers: list<string>,
     *     rows: list<list<string|int>>
     * }
     * @throws NotFoundException
     */
    public function buildCsvExport(string $tab, array $filters = []): array
    {
        $normalizedTab = $this->normalizeTab($tab);
        $report = $this->fetchFullReportByTab($normalizedTab, $filters);
        $dateSuffix = (new DateTimeImmutable('now', new DateTimeZone($this->timezone)))->format('Ymd');

        return match ($normalizedTab) {
            self::TAB_MUTASI => $this->formatMutasiCsv($report['items'], $dateSuffix),
            self::TAB_STOK => $this->formatStokCsv($report['items'], $dateSuffix),
            self::TAB_MASUK => $this->formatMasukCsv($report['items'], $dateSuffix),
            self::TAB_KELUAR => $this->formatKeluarCsv($report['items'], $dateSuffix),
            self::TAB_ASET => $this->formatAsetCsv($report['items'], $dateSuffix),
        };
    }

    /**
     * Helper sanitasi formula injection CSV (konsisten dengan Response::sanitizeCsvCell).
     */
    public static function sanitizeCsvCell(mixed $value): string
    {
        return Response::sanitizeCsvCell($value);
    }

    /**
     * @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function fetchFullReportByTab(string $tab, array $filters): array
    {
        $sort = trim((string) ($filters['sort'] ?? ''));
        $dir = strtoupper(trim((string) ($filters['dir'] ?? '')));

        return match ($tab) {
            self::TAB_MUTASI => $this->laporanRepo->getMutasiReport(
                $filters,
                1,
                1,
                $sort !== '' ? $sort : 'tanggal_transaksi',
                $dir === 'ASC' ? 'ASC' : 'DESC',
                false
            ),
            self::TAB_STOK => $this->laporanRepo->getStokReport(
                $filters,
                1,
                1,
                $sort !== '' ? $sort : 'nama_barang',
                $dir === 'DESC' ? 'DESC' : 'ASC',
                false
            ),
            self::TAB_MASUK => $this->laporanRepo->getMasukReport(
                $filters,
                1,
                1,
                $sort !== '' ? $sort : 'tanggal_masuk',
                $dir === 'ASC' ? 'ASC' : 'DESC',
                false
            ),
            self::TAB_KELUAR => $this->laporanRepo->getKeluarReport(
                $filters,
                1,
                1,
                $sort !== '' ? $sort : 'tanggal_keluar',
                $dir === 'ASC' ? 'ASC' : 'DESC',
                false
            ),
            self::TAB_ASET => $this->laporanRepo->getAsetReport(
                $filters,
                1,
                1,
                $sort !== '' ? $sort : 'nama_barang',
                $dir === 'DESC' ? 'DESC' : 'ASC',
                false
            ),
            default => throw new NotFoundException('Jenis laporan tidak ditemukan.'),
        };
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    private function formatMutasiCsv(array $items, string $dateSuffix): array
    {
        $headers = [
            'Tanggal',
            'Kode Transaksi',
            'Jenis Mutasi',
            'Kode Barang / SKU',
            'Nama Barang',
            'Kategori',
            'Lokasi',
            'Jumlah',
            'Satuan',
            'Pemasok / Penerima',
            'Petugas Pencatat',
            'Status',
            'Keterangan',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                (string) ($item['tanggal_transaksi'] ?? ''),
                (string) ($item['kode_transaksi'] ?? ''),
                (string) ($item['jenis_mutasi_label'] ?? ''),
                (string) ($item['kode_barang'] ?? ''),
                (string) ($item['nama_barang'] ?? ''),
                (string) ($item['nama_kategori'] ?? ''),
                (string) ($item['nama_lokasi'] ?? ''),
                (int) ($item['jumlah'] ?? 0),
                (string) ($item['satuan'] ?? ''),
                (string) ($item['pihak_terkait'] ?? ''),
                (string) ($item['petugas_nama'] ?? ''),
                (string) ($item['status_label'] ?? ''),
                (string) ($item['keterangan'] ?? ''),
            ];
        }

        return [
            'filename' => "laporan-riwayat-mutasi-{$dateSuffix}.csv",
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    private function formatStokCsv(array $items, string $dateSuffix): array
    {
        $headers = [
            'Kode Barang / SKU',
            'Nama Barang',
            'Jenis',
            'Kategori',
            'Lokasi',
            'Stok Saat Ini',
            'Stok Minimum',
            'Satuan',
            'Status Stok',
            'Kondisi',
            'Harga Satuan Referensi',
            'Estimasi Nilai Stok',
            'Status Aktif',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                (string) ($item['kode_barang'] ?? ''),
                (string) ($item['nama_barang'] ?? ''),
                (string) ($item['jenis_label'] ?? ''),
                (string) ($item['nama_kategori'] ?? ''),
                (string) ($item['nama_lokasi'] ?? ''),
                (int) ($item['stok'] ?? 0),
                (int) ($item['stok_minimum'] ?? 0),
                (string) ($item['satuan'] ?? ''),
                (string) ($item['status_stok_label'] ?? ''),
                (string) ($item['kondisi_label'] ?? ''),
                (string) ($item['harga_satuan'] ?? ''),
                (string) ($item['estimasi_nilai'] ?? ''),
                ($item['is_active'] ?? true) ? 'Aktif' : 'Nonaktif',
            ];
        }

        return [
            'filename' => "laporan-posisi-stok-{$dateSuffix}.csv",
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    private function formatMasukCsv(array $items, string $dateSuffix): array
    {
        $headers = [
            'Tanggal Masuk',
            'Kode Transaksi',
            'No. Referensi',
            'Kode Pemasok',
            'Nama Pemasok',
            'Kode Barang / SKU',
            'Nama Barang',
            'Kategori',
            'Lokasi',
            'Jumlah',
            'Satuan',
            'Harga Satuan',
            'Subtotal',
            'Petugas Pencatat',
            'Status',
            'Keterangan Item',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                (string) ($item['tanggal_masuk'] ?? ''),
                (string) ($item['kode_transaksi'] ?? ''),
                (string) ($item['no_referensi'] ?? ''),
                (string) ($item['kode_pemasok'] ?? ''),
                (string) ($item['nama_pemasok'] ?? ''),
                (string) ($item['kode_barang'] ?? ''),
                (string) ($item['nama_barang'] ?? ''),
                (string) ($item['nama_kategori'] ?? ''),
                (string) ($item['nama_lokasi'] ?? ''),
                (int) ($item['jumlah'] ?? 0),
                (string) ($item['satuan'] ?? ''),
                (string) ($item['harga_satuan'] ?? ''),
                (string) ($item['subtotal'] ?? ''),
                (string) ($item['petugas_nama'] ?? ''),
                (string) ($item['status_label'] ?? ''),
                (string) ($item['keterangan'] ?? ''),
            ];
        }

        return [
            'filename' => "laporan-barang-masuk-{$dateSuffix}.csv",
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    private function formatKeluarCsv(array $items, string $dateSuffix): array
    {
        $headers = [
            'Tanggal Keluar',
            'Kode Transaksi',
            'Penerima / Unit Tujuan',
            'Kode Barang / SKU',
            'Nama Barang',
            'Kategori',
            'Lokasi',
            'Jumlah',
            'Satuan',
            'Petugas Pencatat',
            'Status',
            'Catatan / Keperluan',
            'Keterangan Item',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                (string) ($item['tanggal_keluar'] ?? ''),
                (string) ($item['kode_transaksi'] ?? ''),
                (string) ($item['penerima'] ?? ''),
                (string) ($item['kode_barang'] ?? ''),
                (string) ($item['nama_barang'] ?? ''),
                (string) ($item['nama_kategori'] ?? ''),
                (string) ($item['nama_lokasi'] ?? ''),
                (int) ($item['jumlah'] ?? 0),
                (string) ($item['satuan'] ?? ''),
                (string) ($item['petugas_nama'] ?? ''),
                (string) ($item['status_label'] ?? ''),
                (string) ($item['catatan'] ?? ''),
                (string) ($item['keterangan'] ?? ''),
            ];
        }

        return [
            'filename' => "laporan-barang-keluar-{$dateSuffix}.csv",
            'headers' => $headers,
            'rows' => $rows,
        ];
    }

    /**
     * @param list<array<string, mixed>> $items
     * @return array{filename: string, headers: list<string>, rows: list<list<string|int>>}
     */
    private function formatAsetCsv(array $items, string $dateSuffix): array
    {
        $headers = [
            'Kode Aset / SKU',
            'Nama Aset',
            'Kategori',
            'Lokasi Penempatan',
            'Jumlah',
            'Satuan',
            'Kondisi Fisik',
            'Harga Satuan Referensi',
            'Estimasi Nilai Aset',
            'Status Aktif',
            'Keterangan',
        ];

        $rows = [];
        foreach ($items as $item) {
            $rows[] = [
                (string) ($item['kode_barang'] ?? ''),
                (string) ($item['nama_barang'] ?? ''),
                (string) ($item['nama_kategori'] ?? ''),
                (string) ($item['nama_lokasi'] ?? ''),
                (int) ($item['stok'] ?? 0),
                (string) ($item['satuan'] ?? ''),
                (string) ($item['kondisi_label'] ?? ''),
                (string) ($item['harga_satuan'] ?? ''),
                (string) ($item['estimasi_nilai'] ?? ''),
                ($item['is_active'] ?? true) ? 'Aktif' : 'Nonaktif',
                (string) ($item['keterangan'] ?? ''),
            ];
        }

        return [
            'filename' => "laporan-daftar-aset-{$dateSuffix}.csv",
            'headers' => $headers,
            'rows' => $rows,
        ];
    }
}
