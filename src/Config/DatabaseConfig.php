<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Config;

use InvalidArgumentException;

/**
 * Konfigurasi koneksi database dinamis lintas driver PostgreSQL ('pgsql') dan MySQL ('mysql').
 */
final class DatabaseConfig
{
    public const DRIVER_PGSQL = 'pgsql';
    public const DRIVER_MYSQL = 'mysql';

    /** @var list<string> */
    public const SUPPORTED_DRIVERS = [
        self::DRIVER_PGSQL,
        self::DRIVER_MYSQL,
    ];

    public const DEFAULT_PORT_PGSQL = 5432;
    public const DEFAULT_PORT_MYSQL = 3306;
    public const DEFAULT_CHARSET = 'utf8mb4';

    public readonly string $driver;
    public readonly string $host;
    public readonly int $port;
    public readonly string $database;
    public readonly string $username;
    public readonly string $password;
    public readonly string $charset;

    public function __construct(
        string $driver = self::DRIVER_PGSQL,
        string $host = '127.0.0.1',
        ?int $port = null,
        string $database = 'aldo_inventory',
        string $username = 'postgres',
        string $password = '',
        string $charset = self::DEFAULT_CHARSET,
    ) {
        $normalizedDriver = strtolower(trim($driver));
        if (!in_array($normalizedDriver, self::SUPPORTED_DRIVERS, true)) {
            throw new InvalidArgumentException(
                sprintf(
                    "Driver database tidak didukung: '%s'. Hanya 'pgsql' atau 'mysql' yang diizinkan.",
                    $driver
                )
            );
        }

        $trimmedHost = trim($host);
        if ($trimmedHost === '') {
            throw new InvalidArgumentException('DB_HOST tidak boleh kosong.');
        }

        $resolvedPort = $port ?? self::defaultPortForDriver($normalizedDriver);
        if ($resolvedPort < 1 || $resolvedPort > 65535) {
            throw new InvalidArgumentException(
                sprintf('DB_PORT harus berada di rentang 1-65535, nilai diterima: %d.', $resolvedPort)
            );
        }

        $trimmedDatabase = trim($database);
        if ($trimmedDatabase === '') {
            throw new InvalidArgumentException('DB_DATABASE tidak boleh kosong.');
        }

        $trimmedUsername = trim($username);
        if ($trimmedUsername === '') {
            throw new InvalidArgumentException('DB_USERNAME tidak boleh kosong.');
        }

        $trimmedCharset = trim($charset);
        if ($trimmedCharset === '') {
            $trimmedCharset = self::DEFAULT_CHARSET;
        }

        $this->driver = $normalizedDriver;
        $this->host = $trimmedHost;
        $this->port = $resolvedPort;
        $this->database = $trimmedDatabase;
        $this->username = $trimmedUsername;
        $this->password = $password;
        $this->charset = $trimmedCharset;
    }

    /**
     * Membangun konfigurasi database dari variabel lingkungan dengan fallback DB_CONNECTION.
     *
     * @param array<string, mixed>|null $env
     */
    public static function fromEnv(?array $env = null): self
    {
        $driver = EnvReader::nonEmpty('DB_DRIVER', $env)
            ?? EnvReader::nonEmpty('DB_CONNECTION', $env)
            ?? self::DRIVER_PGSQL;

        $normalizedDriver = strtolower($driver);
        $defaultPort = in_array($normalizedDriver, self::SUPPORTED_DRIVERS, true)
            ? self::defaultPortForDriver($normalizedDriver)
            : self::DEFAULT_PORT_PGSQL;

        $defaultUsername = $normalizedDriver === self::DRIVER_MYSQL ? 'root' : 'postgres';

        return new self(
            driver: $driver,
            host: EnvReader::nonEmpty('DB_HOST', $env, '127.0.0.1') ?? '127.0.0.1',
            port: EnvReader::int('DB_PORT', $env, $defaultPort),
            database: EnvReader::nonEmpty('DB_DATABASE', $env, 'aldo_inventory') ?? 'aldo_inventory',
            username: EnvReader::nonEmpty('DB_USERNAME', $env, $defaultUsername) ?? $defaultUsername,
            password: EnvReader::raw('DB_PASSWORD', $env) ?? '',
            charset: EnvReader::nonEmpty('DB_CHARSET', $env, self::DEFAULT_CHARSET) ?? self::DEFAULT_CHARSET,
        );
    }

    public static function defaultPortForDriver(string $driver): int
    {
        return match (strtolower(trim($driver))) {
            self::DRIVER_PGSQL => self::DEFAULT_PORT_PGSQL,
            self::DRIVER_MYSQL => self::DEFAULT_PORT_MYSQL,
            default => throw new InvalidArgumentException(
                sprintf("Driver database tidak didukung: '%s'.", $driver)
            ),
        };
    }

    public function isPgsql(): bool
    {
        return $this->driver === self::DRIVER_PGSQL;
    }

    public function isMysql(): bool
    {
        return $this->driver === self::DRIVER_MYSQL;
    }

    /**
     * Membentuk string DSN PDO sesuai driver aktif.
     */
    public function dsn(): string
    {
        if ($this->isPgsql()) {
            return sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $this->host,
                $this->port,
                $this->database
            );
        }

        return sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $this->host,
            $this->port,
            $this->database,
            $this->charset
        );
    }
}
