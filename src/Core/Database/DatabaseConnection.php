<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core\Database;

use DateTimeImmutable;
use DateTimeZone;
use Exception;
use InvalidArgumentException;
use PDO;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;

/**
 * Factory dan singleton terkelola koneksi PDO portabel untuk PostgreSQL dan MySQL 8+.
 */
final class DatabaseConnection
{
    /** @var array<int, mixed> */
    public const REQUIRED_PDO_OPTIONS = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
        PDO::ATTR_STRINGIFY_FETCHES => false,
    ];

    public const MYSQL_STRICT_SQL_MODE = 'ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION';

    private static ?self $instance = null;

    private readonly DatabaseConfig $config;
    private readonly string $timezone;
    private readonly DatabaseDialectInterface $dialect;
    private ?PDO $pdo = null;

    public function __construct(
        ?DatabaseConfig $config = null,
        ?string $timezone = null,
        ?PDO $existingPdo = null,
    ) {
        $this->config = $config ?? DatabaseConfig::fromEnv();
        $resolvedTimezone = $timezone ?? AppConfig::fromEnv()->timezone;
        $this->assertValidTimezone($resolvedTimezone);

        $this->timezone = $resolvedTimezone;
        $this->dialect = self::createDialect($this->config->driver);
        $this->pdo = $existingPdo;
    }

    /**
     * Mengembalikan instans singleton terkelola untuk siklus request saat ini.
     */
    public static function instance(?DatabaseConfig $config = null, ?string $timezone = null): self
    {
        if (self::$instance === null) {
            self::$instance = new self($config, $timezone);
        }

        return self::$instance;
    }

    public static function setInstance(self $connection): void
    {
        self::$instance = $connection;
    }

    public static function resetInstance(): void
    {
        self::$instance = null;
    }

    /**
     * Membangun instans PDO baru lengkap dengan opsi keamanan dan inisialisasi sesi driver.
     */
    public static function connect(DatabaseConfig $config, ?string $timezone = null): PDO
    {
        $resolvedTimezone = $timezone ?? AppConfig::fromEnv()->timezone;
        $tzObject = self::parseTimezone($resolvedTimezone);

        $pdo = new PDO(
            $config->dsn(),
            $config->username,
            $config->password,
            self::REQUIRED_PDO_OPTIONS
        );

        if ($config->isPgsql()) {
            $pdo->exec("SET client_encoding = 'UTF8'");
            $pdo->exec('SET TIME ZONE ' . $pdo->quote($resolvedTimezone));

            return $pdo;
        }

        $offset = (new DateTimeImmutable('now', $tzObject))->format('P');
        $pdo->exec('SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci');
        $pdo->exec('SET time_zone = ' . $pdo->quote($offset));
        $pdo->exec('SET SESSION sql_mode = ' . $pdo->quote(self::MYSQL_STRICT_SQL_MODE));

        return $pdo;
    }

    public static function createDialect(string $driver): DatabaseDialectInterface
    {
        return match (strtolower(trim($driver))) {
            DatabaseConfig::DRIVER_PGSQL => new PgsqlDialect(),
            DatabaseConfig::DRIVER_MYSQL => new MysqlDialect(),
            default => throw new InvalidArgumentException(
                sprintf("Driver database tidak didukung: '%s'.", $driver)
            ),
        };
    }

    public function pdo(): PDO
    {
        if ($this->pdo === null) {
            $this->pdo = self::connect($this->config, $this->timezone);
        }

        return $this->pdo;
    }

    public function dialect(): DatabaseDialectInterface
    {
        return $this->dialect;
    }

    public function config(): DatabaseConfig
    {
        return $this->config;
    }

    public function timezone(): string
    {
        return $this->timezone;
    }

    private function assertValidTimezone(string $timezone): void
    {
        self::parseTimezone($timezone);
    }

    private static function parseTimezone(string $timezone): DateTimeZone
    {
        $trimmed = trim($timezone);
        try {
            return new DateTimeZone($trimmed);
        } catch (Exception $exception) {
            throw new InvalidArgumentException(
                sprintf("Zona waktu tidak valid: '%s'.", $timezone),
                0,
                $exception
            );
        }
    }
}
