<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

use Venom\AldoInventoryManagement\Config\AuthConfig;

/**
 * Pengelola sesi PHP yang aman (HttpOnly, SameSite=Lax, strict mode, idle timeout).
 */
final class SessionManager
{
    public const KEY_AUTH = '_auth';
    public const KEY_CSRF = '_csrf_token';
    public const KEY_FLASH = '_flash';

    private bool $started = false;

    /** @var array<string, mixed> */
    private array $memoryStore = [];

    public function __construct(
        private readonly AuthConfig $authConfig = new AuthConfig(),
        private readonly bool $useNativeSession = true,
    ) {
    }

    public function start(): void
    {
        if ($this->started) {
            return;
        }

        if (!$this->useNativeSession) {
            $this->started = true;
            return;
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            $this->started = true;
            return;
        }

        if (!headers_sent()) {
            ini_set('session.use_only_cookies', '1');
            ini_set('session.use_strict_mode', '1');
            ini_set('session.cookie_httponly', $this->authConfig->httpOnlyCookie ? '1' : '0');
            ini_set('session.cookie_secure', $this->authConfig->secureCookie ? '1' : '0');
            ini_set('session.cookie_samesite', $this->authConfig->sameSiteCookie);

            session_name($this->authConfig->sessionName);
            session_set_cookie_params([
                'lifetime' => 0,
                'path' => '/',
                'domain' => '',
                'secure' => $this->authConfig->secureCookie,
                'httponly' => $this->authConfig->httpOnlyCookie,
                'samesite' => $this->authConfig->sameSiteCookie,
            ]);
        }

        session_start();
        $this->started = true;
    }

    public function isStarted(): bool
    {
        return $this->started;
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $this->ensureStarted();

        if (!$this->useNativeSession) {
            return $this->memoryStore[$key] ?? $default;
        }

        return $_SESSION[$key] ?? $default;
    }

    public function set(string $key, mixed $value): void
    {
        $this->ensureStarted();

        if (!$this->useNativeSession) {
            $this->memoryStore[$key] = $value;
            return;
        }

        $_SESSION[$key] = $value;
    }

    public function has(string $key): bool
    {
        $this->ensureStarted();

        if (!$this->useNativeSession) {
            return array_key_exists($key, $this->memoryStore);
        }

        return array_key_exists($key, $_SESSION);
    }

    public function remove(string $key): void
    {
        $this->ensureStarted();

        if (!$this->useNativeSession) {
            unset($this->memoryStore[$key]);
            return;
        }

        unset($_SESSION[$key]);
    }

    public function regenerate(): void
    {
        $this->ensureStarted();

        if ($this->useNativeSession && session_status() === PHP_SESSION_ACTIVE && !headers_sent()) {
            session_regenerate_id(true);
        }
    }

    public function destroy(): void
    {
        if (!$this->useNativeSession) {
            $this->memoryStore = [];
            $this->started = false;
            return;
        }

        if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
            $this->start();
        }

        $_SESSION = [];

        if (ini_get('session.use_cookies') && !headers_sent()) {
            $params = session_get_cookie_params();
            setcookie(
                session_name() ?: $this->authConfig->sessionName,
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'] ?: '/',
                    'domain' => $params['domain'] ?: '',
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $this->authConfig->sameSiteCookie,
                ]
            );
        }

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }

        $this->started = false;
    }

    /**
     * @return array{
     *     user_id: int,
     *     role_kode: string,
     *     role_nama: string,
     *     nama_lengkap: string,
     *     username: string,
     *     last_activity_at: int,
     *     logged_in_at: int
     * }|null
     */
    public function getAuth(): ?array
    {
        $auth = $this->get(self::KEY_AUTH);
        if (!is_array($auth) || !isset($auth['user_id'])) {
            return null;
        }

        return [
            'user_id' => (int) $auth['user_id'],
            'role_kode' => (string) ($auth['role_kode'] ?? ''),
            'role_nama' => (string) ($auth['role_nama'] ?? ''),
            'nama_lengkap' => (string) ($auth['nama_lengkap'] ?? ''),
            'username' => (string) ($auth['username'] ?? ''),
            'last_activity_at' => (int) ($auth['last_activity_at'] ?? 0),
            'logged_in_at' => (int) ($auth['logged_in_at'] ?? 0),
        ];
    }

    /**
     * @param array{
     *     user_id: int,
     *     role_kode: string,
     *     role_nama?: string,
     *     nama_lengkap: string,
     *     username?: string,
     *     last_activity_at?: int,
     *     logged_in_at?: int
     * } $payload
     */
    public function setAuth(array $payload): void
    {
        $now = time();

        $this->set(self::KEY_AUTH, [
            'user_id' => (int) $payload['user_id'],
            'role_kode' => (string) $payload['role_kode'],
            'role_nama' => (string) ($payload['role_nama'] ?? AuthConfig::roleLabel((string) $payload['role_kode'])),
            'nama_lengkap' => (string) $payload['nama_lengkap'],
            'username' => (string) ($payload['username'] ?? ''),
            'last_activity_at' => (int) ($payload['last_activity_at'] ?? $now),
            'logged_in_at' => (int) ($payload['logged_in_at'] ?? $now),
        ]);
    }

    public function clearAuth(): void
    {
        $this->remove(self::KEY_AUTH);
    }

    public function isAuthenticated(): bool
    {
        $auth = $this->getAuth();

        return $auth !== null && $auth['user_id'] > 0;
    }

    public function isIdleExpired(?int $now = null): bool
    {
        $auth = $this->getAuth();
        if ($auth === null) {
            return true;
        }

        $currentTime = $now ?? time();
        $lastActivity = $auth['last_activity_at'];
        if ($lastActivity <= 0) {
            return true;
        }

        return ($currentTime - $lastActivity) > $this->authConfig->idleTimeoutSeconds();
    }

    public function touchActivity(?int $now = null): void
    {
        $auth = $this->getAuth();
        if ($auth === null) {
            return;
        }

        $auth['last_activity_at'] = $now ?? time();
        $this->set(self::KEY_AUTH, $auth);
    }

    public function idleTimeoutMinutes(): int
    {
        return $this->authConfig->sessionLifetimeMinutes;
    }

    private function ensureStarted(): void
    {
        if (!$this->started) {
            $this->start();
        }
    }
}
