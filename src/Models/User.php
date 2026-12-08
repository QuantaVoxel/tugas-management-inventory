<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Models;

use Venom\AldoInventoryManagement\Config\AuthConfig;

/**
 * Entitas/DTO akun pengguna internal beserta informasi peran tergabung.
 */
final class User
{
    public function __construct(
        public readonly int $id,
        public readonly int $roleId,
        public readonly string $namaLengkap,
        public readonly string $username,
        public readonly string $email,
        public readonly string $passwordHash,
        public readonly bool $isActive,
        public readonly ?string $lastLoginAt = null,
        public readonly string $createdAt = '',
        public readonly string $updatedAt = '',
        public readonly string $roleKode = '',
        public readonly string $roleNama = '',
    ) {
    }

    /**
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $roleKode = (string) ($row['role_kode'] ?? $row['kode_role'] ?? '');
        $roleNama = (string) ($row['role_nama'] ?? $row['nama_role'] ?? AuthConfig::roleLabel($roleKode));

        return new self(
            id: (int) $row['id'],
            roleId: (int) $row['role_id'],
            namaLengkap: (string) $row['nama_lengkap'],
            username: (string) $row['username'],
            email: (string) $row['email'],
            passwordHash: (string) ($row['password_hash'] ?? ''),
            isActive: self::castBool($row['is_active'] ?? false),
            lastLoginAt: isset($row['last_login_at']) && $row['last_login_at'] !== ''
                ? (string) $row['last_login_at']
                : null,
            createdAt: (string) ($row['created_at'] ?? ''),
            updatedAt: (string) ($row['updated_at'] ?? ''),
            roleKode: $roleKode,
            roleNama: $roleNama,
        );
    }

    public function isAdmin(): bool
    {
        return $this->roleKode === AuthConfig::ROLE_ADMIN;
    }

    /**
     * Mengembalikan data pengguna tanpa password_hash untuk View atau output publik.
     *
     * @return array{
     *     id: int,
     *     role_id: int,
     *     role_kode: string,
     *     role_nama: string,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     is_active: bool,
     *     last_login_at: ?string,
     *     created_at: string,
     *     updated_at: string
     * }
     */
    public function toPublicArray(): array
    {
        return [
            'id' => $this->id,
            'role_id' => $this->roleId,
            'role_kode' => $this->roleKode,
            'role_nama' => $this->roleNama,
            'nama_lengkap' => $this->namaLengkap,
            'username' => $this->username,
            'email' => $this->email,
            'is_active' => $this->isActive,
            'last_login_at' => $this->lastLoginAt,
            'created_at' => $this->createdAt,
            'updated_at' => $this->updatedAt,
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
