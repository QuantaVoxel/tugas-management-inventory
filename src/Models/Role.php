<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

/**
 * Entitas/DTO peran pengguna (admin, staff_gudang, pimpinan).
 */
final class Role
{
    public function __construct(
        public readonly int $id,
        public readonly string $kodeRole,
        public readonly string $namaRole,
        public readonly ?string $deskripsi = null,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly int $totalUsers = 0,
        public readonly int $activeUsers = 0,
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        return new self(
            id: (int) $row['id'],
            kodeRole: (string) $row['kode_role'],
            namaRole: (string) $row['nama_role'],
            deskripsi: isset($row['deskripsi']) && $row['deskripsi'] !== ''
                ? (string) $row['deskripsi']
                : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            totalUsers: (int) ($row['total_users'] ?? 0),
            activeUsers: (int) ($row['active_users'] ?? 0),
        );
    }

    /**
     * @return array{
     *     id: int,
     *     kode_role: string,
     *     nama_role: string,
     *     deskripsi: ?string,
     *     created_at: string,
     *     updated_at: string,
     *     total_users: int,
     *     active_users: int
     * }
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'kode_role' => $this->kodeRole,
            'nama_role' => $this->namaRole,
            'deskripsi' => $this->deskripsi,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
            'total_users' => $this->totalUsers,
            'active_users' => $this->activeUsers,
        ];
    }
}
