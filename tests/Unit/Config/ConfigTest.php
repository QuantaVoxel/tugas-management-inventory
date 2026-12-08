<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Config;

use Dotenv\Dotenv;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;

/**
 * Pengujian unit untuk konfigurasi aplikasi, database PgSQL/MySQL, dan RBAC/sesi.
 */
final class ConfigTest extends TestCase
{
    public function testAppConfigFromEnvParsesValuesCorrectly(): void
    {
        $config = AppConfig::fromEnv([
            'APP_NAME' => 'Inventaris Gudang',
            'APP_ENV' => 'PRODUCTION',
            'APP_DEBUG' => 'false',
            'APP_URL' => 'https://inventaris.example.com/',
            'APP_TIMEZONE' => 'Asia/Jakarta',
        ]);

        self::assertSame('Inventaris Gudang', $config->name);
        self::assertSame('production', $config->env);
        self::assertFalse($config->debug);
        self::assertSame('https://inventaris.example.com', $config->url);
        self::assertSame('Asia/Jakarta', $config->timezone);
        self::assertTrue($config->isProduction());
        self::assertFalse($config->isLocal());
    }

    public function testAppConfigRejectsInvalidTimezone(): void
    {
        $this->expectException(InvalidArgumentException::class);

        AppConfig::fromEnv([
            'APP_TIMEZONE' => 'Mars/Olympus',
        ]);
    }

    public function testDatabaseConfigDefaultsToPgsqlWithPort5432(): void
    {
        $config = DatabaseConfig::fromEnv([]);

        self::assertSame('pgsql', $config->driver);
        self::assertTrue($config->isPgsql());
        self::assertFalse($config->isMysql());
        self::assertSame(5432, $config->port);
        self::assertSame('postgres', $config->username);
        self::assertSame('pgsql:host=127.0.0.1;port=5432;dbname=aldo_inventory', $config->dsn());
    }

    public function testDatabaseConfigSupportsMysqlAndAutoPort3306(): void
    {
        $config = DatabaseConfig::fromEnv([
            'DB_DRIVER' => 'mysql',
            'DB_HOST' => '127.0.0.1',
            'DB_PORT' => '',
            'DB_DATABASE' => 'aldo_inventory_test',
            'DB_USERNAME' => 'root',
            'DB_PASSWORD' => 'secret',
            'DB_CHARSET' => 'utf8mb4',
        ]);

        self::assertSame('mysql', $config->driver);
        self::assertTrue($config->isMysql());
        self::assertSame(3306, $config->port);
        self::assertSame('root', $config->username);
        self::assertSame('secret', $config->password);
        self::assertSame('mysql:host=127.0.0.1;port=3306;dbname=aldo_inventory_test;charset=utf8mb4', $config->dsn());
    }

    public function testDatabaseConfigSupportsDbConnectionFallback(): void
    {
        $config = DatabaseConfig::fromEnv([
            'DB_CONNECTION' => 'mysql',
            'DB_DATABASE' => 'fallback_db',
        ]);

        self::assertSame('mysql', $config->driver);
        self::assertSame(3306, $config->port);
        self::assertSame('fallback_db', $config->database);
    }

    public function testDatabaseConfigPrefersDbDriverOverDbConnection(): void
    {
        $config = DatabaseConfig::fromEnv([
            'DB_DRIVER' => 'pgsql',
            'DB_CONNECTION' => 'mysql',
        ]);

        self::assertSame('pgsql', $config->driver);
        self::assertSame(5432, $config->port);
    }

    public function testDatabaseConfigRejectsUnsupportedDriver(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DatabaseConfig::fromEnv([
            'DB_DRIVER' => 'sqlite',
        ]);
    }

    public function testDatabaseConfigRejectsUnsupportedDbConnectionFallback(): void
    {
        $this->expectException(InvalidArgumentException::class);

        DatabaseConfig::fromEnv([
            'DB_CONNECTION' => 'sqlsrv',
        ]);
    }

    public function testAuthConfigAndRbacRoleMatrix(): void
    {
        $config = AuthConfig::fromEnv([
            'APP_ENV' => 'local',
            'SESSION_NAME' => 'aldo_inv_session',
            'SESSION_LIFETIME_MINUTES' => '90',
            'SESSION_SECURE_COOKIE' => 'false',
        ]);

        self::assertSame('aldo_inv_session', $config->sessionName);
        self::assertSame(90, $config->sessionLifetimeMinutes);
        self::assertSame(5400, $config->idleTimeoutSeconds());
        self::assertFalse($config->secureCookie);
        self::assertTrue($config->httpOnlyCookie);
        self::assertSame('Lax', $config->sameSiteCookie);

        self::assertTrue(AuthConfig::isValidRole(AuthConfig::ROLE_ADMIN));
        self::assertTrue(AuthConfig::isValidRole(AuthConfig::ROLE_STAFF_GUDANG));
        self::assertTrue(AuthConfig::isValidRole(AuthConfig::ROLE_PIMPINAN));
        self::assertFalse(AuthConfig::isValidRole('superuser'));

        self::assertTrue(AuthConfig::can(AuthConfig::ROLE_ADMIN, 'users.manage'));
        self::assertTrue(AuthConfig::can(AuthConfig::ROLE_ADMIN, 'barang_keluar.void'));

        self::assertTrue(AuthConfig::can(AuthConfig::ROLE_STAFF_GUDANG, 'barang_keluar.create'));
        self::assertTrue(AuthConfig::can(AuthConfig::ROLE_STAFF_GUDANG, 'barang.operational_update'));
        self::assertFalse(AuthConfig::can(AuthConfig::ROLE_STAFF_GUDANG, 'barang_keluar.void'));
        self::assertFalse(AuthConfig::can(AuthConfig::ROLE_STAFF_GUDANG, 'laporan.export'));

        self::assertTrue(AuthConfig::can(AuthConfig::ROLE_PIMPINAN, 'laporan.export'));
        self::assertFalse(AuthConfig::can(AuthConfig::ROLE_PIMPINAN, 'barang_masuk.create'));
        self::assertFalse(AuthConfig::can(AuthConfig::ROLE_PIMPINAN, 'users.manage'));
    }

    public function testDotenvCanLoadRepositoryEnvFile(): void
    {
        $rootDir = dirname(__DIR__, 3);
        $vars = Dotenv::createArrayBacked($rootDir, '.env.example')->load();

        $app = AppConfig::fromEnv($vars);
        $db = DatabaseConfig::fromEnv($vars);
        $auth = AuthConfig::fromEnv($vars);

        self::assertSame('Sistem Manajemen Inventaris Barang', $app->name);
        self::assertSame('pgsql', $db->driver);
        self::assertSame(5432, $db->port);
        self::assertSame('aldo_inv_session', $auth->sessionName);
        self::assertSame(120, $auth->sessionLifetimeMinutes);
    }
}
