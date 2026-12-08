<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO lokasi penyimpanan fisik (gudang, rak, lemari, atau ruangan).
 */
final class Lokasi
{
    public function __construct(
        public readonly int $id,
        public readonly string $kodeLokasi,
        public readonly string $namaLokasi,
        public readonly ?string $keterangan = null,
        public readonly bool $isActive = true,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly int $totalBarang = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            kodeLokasi: (string) $row['kode_lokasi'],
            namaLokasi: (string) $row['nama_lokasi'],
            keterangan: isset($row['keterangan']) && trim((string) $row['keterangan']) !== ''
                ? (string) $row['keterangan']
                : null,
            isActive: self::castBool($row['is_active'] ?? true),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            totalBarang: (int) ($row['total_barang'] ?? 0),
        );
    }

    /**
     * @return array{
     *     id: int,
     *     kode_lokasi: string,
     *     nama_lokasi: string,
     *     keterangan: ?string,
     *     is_active: bool,
     *     created_at: string,
     *     updated_at: string,
     *     total_barang: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kode_lokasi' => $this->kodeLokasi,
            'nama_lokasi' => $this->namaLokasi,
            'keterangan' => $this->keterangan,
            'is_active' => $this->isActive,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'total_barang' => $this->totalBarang,
        ];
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
