<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Config;

use InvalidArgumentException;

/**
 * Konfigurasi sesi autentikasi, keamanan cookie, dan peta otorisasi RBAC 3 peran baku.
 */
final class AuthConfig
{
    public const ROLE_ADMIN = 'admin';
    public const ROLE_STAFF_GUDANG = 'staff_gudang';
    public const ROLE_PIMPINAN = 'pimpinan';

    /** @var list<string> */
    public const ROLES = [
        self::ROLE_ADMIN,
        self::ROLE_STAFF_GUDANG,
        self::ROLE_PIMPINAN,
    ];

    /** @var array<string, string> */
    public const ROLE_LABELS = [
        self::ROLE_ADMIN => 'Admin',
        self::ROLE_STAFF_GUDANG => 'Staff Gudang',
        self::ROLE_PIMPINAN => 'Pimpinan',
    ];

    /**
     * Peta izin kapabilitas per peran sesuai matriks RBAC PRD.md §3.2 & ARCHITECTURE.md §6.3.
     *
     * @var array<string, list<string>>
     */
    public const ROLE_PERMISSIONS = [
        self::ROLE_ADMIN => [
            'profile.view',
            'profile.password',
            'dashboard.view',
            'users.manage',
            'roles.view',
            'kategori.view',
            'kategori.manage',
            'lokasi.view',
            'lokasi.manage',
            'pemasok.view',
            'pemasok.manage',
            'barang.view',
            'barang.manage',
            'barang.operational_update',
            'barang_masuk.view',
            'barang_masuk.create',
            'barang_masuk.void',
            'barang_masuk.print',
            'barang_keluar.view',
            'barang_keluar.create',
            'barang_keluar.void',
            'barang_keluar.print',
            'laporan.operational',
            'laporan.managerial',
            'laporan.export',
        ],
        self::ROLE_STAFF_GUDANG => [
            'profile.view',
            'profile.password',
            'dashboard.view',
            'kategori.view',
            'lokasi.view',
            'pemasok.view',
            'barang.view',
            'barang.operational_update',
            'barang_masuk.view',
            'barang_masuk.create',
            'barang_masuk.print',
            'barang_keluar.view',
            'barang_keluar.create',
            'barang_keluar.print',
            'laporan.operational',
        ],
        self::ROLE_PIMPINAN => [
            'profile.view',
            'profile.password',
            'dashboard.view',
            'kategori.view',
            'lokasi.view',
            'pemasok.view',
            'barang.view',
            'barang_masuk.view',
            'barang_masuk.print',
            'barang_keluar.view',
            'barang_keluar.print',
            'laporan.operational',
            'laporan.managerial',
            'laporan.export',
        ],
    ];

    /** @var list<string> */
    private const ALLOWED_SAME_SITE = ['Lax', 'Strict', 'None'];

    public readonly string $sessionName;
    public readonly int $sessionLifetimeMinutes;
    public readonly bool $secureCookie;
    public readonly bool $httpOnlyCookie;
    public readonly string $sameSiteCookie;
    public readonly int $passwordMinLength;

    public function __construct(
        string $sessionName = 'aldo_inv_session',
        int $sessionLifetimeMinutes = 120,
        bool $secureCookie = false,
        bool $httpOnlyCookie = true,
        string $sameSiteCookie = 'Lax',
        int $passwordMinLength = 8,
    ) {
        $trimmedSessionName = trim($sessionName);
        if ($trimmedSessionName === '' || preg_match('/^[A-Za-z0-9_-]+$/', $trimmedSessionName) !== 1) {
            throw new InvalidArgumentException(
                sprintf("SESSION_NAME tidak valid: '%s'.", $sessionName)
            );
        }

        if ($sessionLifetimeMinutes < 1) {
            throw new InvalidArgumentException(
                sprintf(
                    'SESSION_LIFETIME_MINUTES harus minimal 1 menit, nilai diterima: %d.',
                    $sessionLifetimeMinutes
                )
            );
        }

        $normalizedSameSite = ucfirst(strtolower(trim($sameSiteCookie)));
        if (!in_array($normalizedSameSite, self::ALLOWED_SAME_SITE, true)) {
            throw new InvalidArgumentException(
                sprintf("SameSite cookie tidak valid: '%s'.", $sameSiteCookie)
            );
        }

        if ($passwordMinLength < 8) {
            throw new InvalidArgumentException(
                sprintf('Panjang kata sandi minimum harus >= 8 karakter, nilai diterima: %d.', $passwordMinLength)
            );
        }

        $this->sessionName = $trimmedSessionName;
        $this->sessionLifetimeMinutes = $sessionLifetimeMinutes;
        $this->secureCookie = $secureCookie;
        $this->httpOnlyCookie = $httpOnlyCookie;
        $this->sameSiteCookie = $normalizedSameSite;
        $this->passwordMinLength = $passwordMinLength;
    }

    /**
     * Membangun konfigurasi autentikasi dan sesi dari variabel lingkungan.
     *
     * @param array<string, mixed>|null $env
     */
    public static function fromEnv(?array $env = null): self
    {
        $appEnv = strtolower(EnvReader::nonEmpty('APP_ENV', $env, 'local') ?? 'local');
        $defaultSecure = $appEnv === 'production';

        return new self(
            sessionName: EnvReader::nonEmpty('SESSION_NAME', $env, 'aldo_inv_session') ?? 'aldo_inv_session',
            sessionLifetimeMinutes: EnvReader::int('SESSION_LIFETIME_MINUTES', $env, 120) ?? 120,
            secureCookie: EnvReader::bool('SESSION_SECURE_COOKIE', $env, $defaultSecure),
        );
    }

    /**
     * Batas waktu idle sesi dalam satuan detik.
     */
    public function idleTimeoutSeconds(): int
    {
        return $this->sessionLifetimeMinutes * 60;
    }

    public static function isValidRole(string $role): bool
    {
        return in_array($role, self::ROLES, true);
    }

    public static function roleLabel(string $role): string
    {
        return self::ROLE_LABELS[$role] ?? $role;
    }

    /**
     * Mengembalikan daftar izin untuk suatu peran.
     *
     * @return list<string>
     */
    public static function permissionsForRole(string $role): array
    {
        return self::ROLE_PERMISSIONS[$role] ?? [];
    }

    /**
     * Memeriksa apakah suatu peran memiliki izin tertentu.
     */
    public static function can(string $role, string $permission): bool
    {
        return in_array($permission, self::permissionsForRole($role), true);
    }

    /**
     * Memeriksa apakah peran pengguna termasuk dalam daftar peran yang diizinkan.
     *
     * @param list<string> $allowedRoles
     */
    public static function roleMatches(string $role, array $allowedRoles): bool
    {
        return in_array($role, $allowedRoles, true);
    }
}
