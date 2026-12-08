<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO pemasok / vendor pengadaan barang.
 */
final class Pemasok
{
    public function __construct(
        public readonly int $id,
        public readonly string $kodePemasok,
        public readonly string $namaPemasok,
        public readonly ?string $kontakPic = null,
        public readonly ?string $telepon = null,
        public readonly ?string $email = null,
        public readonly ?string $alamat = null,
        public readonly ?string $catatan = null,
        public readonly bool $isActive = true,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly int $totalBarangMasuk = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            kodePemasok: (string) $row['kode_pemasok'],
            namaPemasok: (string) $row['nama_pemasok'],
            kontakPic: self::nullableString($row['kontak_pic'] ?? null),
            telepon: self::nullableString($row['telepon'] ?? null),
            email: self::nullableString($row['email'] ?? null),
            alamat: self::nullableString($row['alamat'] ?? null),
            catatan: self::nullableString($row['catatan'] ?? null),
            isActive: self::castBool($row['is_active'] ?? true),
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            totalBarangMasuk: (int) ($row['total_barang_masuk'] ?? 0),
        );
    }

    /**
     * @return array{
     *     id: int,
     *     kode_pemasok: string,
     *     nama_pemasok: string,
     *     kontak_pic: ?string,
     *     telepon: ?string,
     *     email: ?string,
     *     alamat: ?string,
     *     catatan: ?string,
     *     is_active: bool,
     *     created_at: string,
     *     updated_at: string,
     *     total_barang_masuk: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kode_pemasok' => $this->kodePemasok,
            'nama_pemasok' => $this->namaPemasok,
            'kontak_pic' => $this->kontakPic,
            'telepon' => $this->telepon,
            'email' => $this->email,
            'alamat' => $this->alamat,
            'catatan' => $this->catatan,
            'is_active' => $this->isActive,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'total_barang_masuk' => $this->totalBarangMasuk,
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
