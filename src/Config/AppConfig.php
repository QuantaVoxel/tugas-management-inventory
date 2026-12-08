<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Config;

use DateTimeZone;
use Exception;
use InvalidArgumentException;

/**
 * Konfigurasi umum aplikasi (nama, environment, debug, URL dasar, dan zona waktu).
 */
final class AppConfig
{
    public const DEFAULT_NAME = 'Sistem Manajemen Inventaris Barang';
    public const DEFAULT_ENV = 'local';
    public const DEFAULT_URL = 'http://localhost:8000';
    public const DEFAULT_TIMEZONE = 'Asia/Jakarta';

    public readonly string $name;
    public readonly string $env;
    public readonly bool $debug;
    public readonly string $url;
    public readonly string $timezone;

    public function __construct(
        string $name = self::DEFAULT_NAME,
        string $env = self::DEFAULT_ENV,
        bool $debug = false,
        string $url = self::DEFAULT_URL,
        string $timezone = self::DEFAULT_TIMEZONE,
    ) {
        $trimmedName = trim($name);
        if ($trimmedName === '') {
            throw new InvalidArgumentException('APP_NAME tidak boleh kosong.');
        }

        $normalizedEnv = strtolower(trim($env));
        if ($normalizedEnv === '') {
            throw new InvalidArgumentException('APP_ENV tidak boleh kosong.');
        }

        $normalizedUrl = rtrim(trim($url), '/');
        if ($normalizedUrl === '' || filter_var($normalizedUrl, FILTER_VALIDATE_URL) === false) {
            throw new InvalidArgumentException(sprintf("APP_URL tidak valid: '%s'.", $url));
        }

        $trimmedTimezone = trim($timezone);
        try {
            new DateTimeZone($trimmedTimezone);
        } catch (Exception $exception) {
            throw new InvalidArgumentException(
                sprintf("APP_TIMEZONE tidak valid: '%s'.", $timezone),
                0,
                $exception
            );
        }

        $this->name = $trimmedName;
        $this->env = $normalizedEnv;
        $this->debug = $debug;
        $this->url = $normalizedUrl;
        $this->timezone = $trimmedTimezone;
    }

    /**
     * Membangun konfigurasi aplikasi dari variabel lingkungan.
     *
     * @param array<string, mixed>|null $env
     */
    public static function fromEnv(?array $env = null): self
    {
        return new self(
            name: EnvReader::nonEmpty('APP_NAME', $env, self::DEFAULT_NAME) ?? self::DEFAULT_NAME,
            env: EnvReader::nonEmpty('APP_ENV', $env, self::DEFAULT_ENV) ?? self::DEFAULT_ENV,
            debug: EnvReader::bool('APP_DEBUG', $env, false),
            url: EnvReader::nonEmpty('APP_URL', $env, self::DEFAULT_URL) ?? self::DEFAULT_URL,
            timezone: EnvReader::nonEmpty('APP_TIMEZONE', $env, self::DEFAULT_TIMEZONE) ?? self::DEFAULT_TIMEZONE,
        );
    }

    public function isLocal(): bool
    {
        return $this->env === 'local';
    }

    public function isTesting(): bool
    {
        return $this->env === 'testing';
    }

    public function isProduction(): bool
    {
        return $this->env === 'production';
    }
}
