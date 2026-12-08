<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use Venom\AldoInventoryManagement\Config\AuthConfig;

/**
 * Representasi immutable pengguna terautentikasi pada siklus request aktif.
 */
final class AuthUser
{
    public function __construct(
        public readonly int $id,
        public readonly string $roleKode,
        public readonly string $roleNama,
        public readonly string $namaLengkap,
        public readonly string $username = '',
        public readonly string $email = '',
        public readonly bool $isActive = true,
    ) {
    }

    public function hasRole(string ...$roles): bool
    {
        return AuthConfig::roleMatches($this->roleKode, array_values($roles));
    }

    public function can(string $permission): bool
    {
        return AuthConfig::can($this->roleKode, $permission);
    }

    public function initials(): string
    {
        $parts = preg_split('/\s+/', trim($this->namaLengkap)) ?: [];
        $initials = '';

        foreach (array_slice($parts, 0, 2) as $part) {
            if ($part !== '') {
                $initials .= mb_strtoupper(mb_substr($part, 0, 1, 'UTF-8'), 'UTF-8');
            }
        }

        return $initials !== '' ? $initials : 'U';
    }
}
