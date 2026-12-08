<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

/**
 * Generator dan validator token CSRF per sesi menggunakan random_bytes dan hash_equals.
 */
final class CsrfTokenManager
{
    public const TOKEN_BYTES = 32;

    public function __construct(
        private readonly SessionManager $session,
    ) {
    }

    /**
     * Mengembalikan token CSRF aktif pada sesi, atau membuatnya jika belum tersedia.
     */
    public function token(): string
    {
        $existing = $this->session->get(SessionManager::KEY_CSRF);

        if (is_string($existing) && preg_match('/^[a-f0-9]{64}$/', $existing) === 1) {
            return $existing;
        }

        return $this->rotate();
    }

    /**
     * Memverifikasi token kiriman menggunakan perbandingan constant-time.
     */
    public function verify(?string $submittedToken): bool
    {
        if (!is_string($submittedToken) || $submittedToken === '') {
            return false;
        }

        $sessionToken = $this->session->get(SessionManager::KEY_CSRF);
        if (!is_string($sessionToken) || $sessionToken === '') {
            return false;
        }

        return hash_equals($sessionToken, $submittedToken);
    }

    /**
     * Menghasilkan token CSRF baru untuk sesi aktif.
     */
    public function rotate(): string
    {
        $token = bin2hex(random_bytes(self::TOKEN_BYTES));
        $this->session->set(SessionManager::KEY_CSRF, $token);

        return $token;
    }
}
