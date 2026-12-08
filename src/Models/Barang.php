<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO master barang habis pakai & aset tetap beserta helper status stok murni.
 */
final class Barang
{
    public const JENIS_HABIS_PAKAI = 'habis_pakai';
    public const JENIS_ASET = 'aset';

    /** @var list<string> */
    public const JENIS_OPTIONS = [
        self::JENIS_HABIS_PAKAI,
        self::JENIS_ASET,
    ];

    /** @var array<string, string> */
    public const JENIS_LABELS = [
        self::JENIS_HABIS_PAKAI => 'Habis Pakai',
        self::JENIS_ASET => 'Aset',
    ];

    public const KONDISI_BAIK = 'baik';
    public const KONDISI_RUSAK_RINGAN = 'rusak_ringan';
    public const KONDISI_RUSAK_BERAT = 'rusak_berat';
    public const KONDISI_DALAM_PERBAIKAN = 'dalam_perbaikan';

    /** @var list<string> */
    public const KONDISI_OPTIONS = [
        self::KONDISI_BAIK,
        self::KONDISI_RUSAK_RINGAN,
        self::KONDISI_RUSAK_BERAT,
        self::KONDISI_DALAM_PERBAIKAN,
    ];

    /** @var array<string, string> */
    public const KONDISI_LABELS = [
        self::KONDISI_BAIK => 'Baik',
        self::KONDISI_RUSAK_RINGAN => 'Rusak Ringan',
        self::KONDISI_RUSAK_BERAT => 'Rusak Berat',
        self::KONDISI_DALAM_PERBAIKAN => 'Dalam Perbaikan',
    ];

    public const STATUS_STOK_HABIS = 'habis';
    public const STATUS_STOK_MENIPIS = 'menipis';
    public const STATUS_STOK_TERSEDIA = 'tersedia';

    /** @var array<string, string> */
    public const STATUS_STOK_LABELS = [
        self::STATUS_STOK_HABIS => 'Habis',
        self::STATUS_STOK_MENIPIS => 'Menipis',
        self::STATUS_STOK_TERSEDIA => 'Tersedia',
    ];

    public function __construct(
        public readonly int $id,
        public readonly int $kategoriId,
        public readonly int $lokasiId,
        public readonly string $kodeBarang,
        public readonly string $namaBarang,
        public readonly string $jenisBarang,
        public readonly string $satuan,
        public readonly int $stok,
        public readonly int $stokMinimum,
        public readonly string $kondisi,
        public readonly ?string $hargaSatuan = null,
        public readonly ?string $keterangan = null,
        public readonly bool $isActive = true,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly string $kodeKategori = '',
        public readonly string $namaKategori = '',
        public readonly string $kodeLokasi = '',
        public readonly string $namaLokasi = '',
    ) {
    }

    /**
     * Menghitung status stok murni berdasarkan aturan PRD §4.6:
     * - 'habis'    bila stok == 0
     * - 'menipis'  bila 0 < stok <= stok_minimum
     * - 'tersedia' bila stok > stok_minimum
     */
    public static function computeStockStatus(int $stok, int $stokMinimum): string
    {
        if ($stok <= 0) {
            return self::STATUS_STOK_HABIS;
        }

        if ($stok <= $stokMinimum) {
            return self::STATUS_STOK_MENIPIS;
        }

        return self::STATUS_STOK_TERSEDIA;
    }

    public static function stockStatusLabelFor(string $status): string
    {
        return self::STATUS_STOK_LABELS[$status] ?? 'Tersedia';
    }

    public static function jenisLabelFor(string $jenis): string
    {
        return self::JENIS_LABELS[$jenis] ?? $jenis;
    }

    public static function kondisiLabelFor(string $kondisi): string
    {
        return self::KONDISI_LABELS[$kondisi] ?? $kondisi;
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            kategoriId: (int) $row['kategori_id'],
            lokasiId: (int) $row['lokasi_id'],
            kodeBarang: (string) $row['kode_barang'],
            namaBarang: (string) $row['nama_barang'],
            jenisBarang: (string) ($row['jenis_barang'] ?? self::JENIS_HABIS_PAKAI),
            satuan: (string) ($row['satuan'] ?? 'pcs'),
            stok: (int) ($row['stok'] ?? 0),
            stokMinimum: (int) ($row['stok_minimum'] ?? 0),
            kondisi: (string) ($row['kondisi'] ?? self::KONDISI_BAIK),
            hargaSatuan: self::normalizeDecimal($row['harga_satuan'] ?? null),
            keterangan: self::nullableString($row['keterangan'] ?? null),
            isActive: self::castBool($row['is_active'] ?? true),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            kodeKategori: (string) ($row['kode_kategori'] ?? ''),
            namaKategori: (string) ($row['nama_kategori'] ?? ''),
            kodeLokasi: (string) ($row['kode_lokasi'] ?? ''),
            namaLokasi: (string) ($row['nama_lokasi'] ?? ''),
        );
    }

    public function stockStatus(): string
    {
        return self::computeStockStatus($this->stok, $this->stokMinimum);
    }

    public function stockStatusLabel(): string
    {
        return self::stockStatusLabelFor($this->stockStatus());
    }

    public function isCriticalStock(): bool
    {
        return $this->stok <= $this->stokMinimum;
    }

    public function jenisLabel(): string
    {
        return self::jenisLabelFor($this->jenisBarang);
    }

    public function kondisiLabel(): string
    {
        return self::kondisiLabelFor($this->kondisi);
    }

    /**
     * @return array{
     *     id: int,
     *     kategori_id: int,
     *     lokasi_id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     jenis_barang: string,
     *     jenis_label: string,
     *     satuan: string,
     *     stok: int,
     *     stok_minimum: int,
     *     status_stok: string,
     *     status_stok_label: string,
     *     kondisi: string,
     *     kondisi_label: string,
     *     harga_satuan: ?string,
     *     keterangan: ?string,
     *     is_active: bool,
     *     created_at: string,
     *     updated_at: string,
     *     kode_kategori: string,
     *     nama_kategori: string,
     *     kode_lokasi: string,
     *     nama_lokasi: string
     * }
     */
    public function toArray(): array
    {
        $stockStatus = $this->stockStatus();

        return [
            'id' => $this->id,
            'kategori_id' => $this->kategoriId,
            'lokasi_id' => $this->lokasiId,
            'kode_barang' => $this->kodeBarang,
            'nama_barang' => $this->namaBarang,
            'jenis_barang' => $this->jenisBarang,
            'jenis_label' => $this->jenisLabel(),
            'satuan' => $this->satuan,
            'stok' => $this->stok,
            'stok_minimum' => $this->stokMinimum,
            'status_stok' => $stockStatus,
            'status_stok_label' => self::stockStatusLabelFor($stockStatus),
            'kondisi' => $this->kondisi,
            'kondisi_label' => $this->kondisiLabel(),
            'harga_satuan' => $this->hargaSatuan,
            'keterangan' => $this->keterangan,
            'is_active' => $this->isActive,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'kode_kategori' => $this->kodeKategori,
            'nama_kategori' => $this->namaKategori,
            'kode_lokasi' => $this->kodeLokasi,
            'nama_lokasi' => $this->namaLokasi,
        ];
    }

    private static function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private static function normalizeDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return (string) $value;
    }

    private static function castBool(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 't', 'true', 'yes', 'on'], true);
        }

        return false;
    }
}
