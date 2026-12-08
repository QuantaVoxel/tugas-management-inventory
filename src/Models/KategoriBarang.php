<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO kategori barang (habis pakai maupun aset).
 */
final class KategoriBarang
{
    public function __construct(
        public readonly int $id,
        public readonly string $kodeKategori,
        public readonly string $namaKategori,
        public readonly ?string $deskripsi = null,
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
            kodeKategori: (string) $row['kode_kategori'],
            namaKategori: (string) $row['nama_kategori'],
            deskripsi: isset($row['deskripsi']) && trim((string) $row['deskripsi']) !== ''
                ? (string) $row['deskripsi']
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
     *     kode_kategori: string,
     *     nama_kategori: string,
     *     deskripsi: ?string,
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
            'kode_kategori' => $this->kodeKategori,
            'nama_kategori' => $this->namaKategori,
            'deskripsi' => $this->deskripsi,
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
