#!/usr/bin/env php
<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Database\Seeds\AdminUserSeeder;
use Venom\AldoInventoryManagement\Database\Seeds\MasterDataSeeder;
use Venom\AldoInventoryManagement\Database\Seeds\RoleSeeder;

require_once dirname(__DIR__) . '/vendor/autoload.php';
require_once dirname(__DIR__) . '/database/seeds/RoleSeeder.php';
require_once dirname(__DIR__) . '/database/seeds/AdminUserSeeder.php';
require_once dirname(__DIR__) . '/database/seeds/MasterDataSeeder.php';

$rootDir = dirname(__DIR__);
Dotenv::createImmutable($rootDir)->safeLoad();

$args = array_slice($argv, 1);
$showHelp = in_array('--help', $args, true) || in_array('-h', $args, true);
$withSample = in_array('--with-sample', $args, true);

if ($showHelp) {
    echo "Penggunaan: php bin/seed.php [--with-sample]\n\n";
    echo "Opsi:\n";
    echo "  (tanpa opsi)   Menjalankan RoleSeeder (3 peran baku) dan AdminUserSeeder (3 akun awal).\n";
    echo "  --with-sample  Menambahkan MasterDataSeeder (kategori, lokasi, pemasok, dan barang contoh).\n";
    exit(0);
}

try {
    $appConfig = AppConfig::fromEnv();
    date_default_timezone_set($appConfig->timezone);

    $dbConfig = DatabaseConfig::fromEnv();
    $connection = new DatabaseConnection($dbConfig, $appConfig->timezone);

    echo sprintf(
        "[Seeder] Driver aktif: %s (%s:%d/%s)\n",
        $dbConfig->driver,
        $dbConfig->host,
        $dbConfig->port,
        $dbConfig->database
    );

    $roleResult = (new RoleSeeder($connection))->run();
    echo sprintf(
        "  [RoleSeeder] inserted=%d, skipped=%d\n",
        $roleResult['inserted'],
        $roleResult['skipped']
    );

    $userResult = (new AdminUserSeeder($connection))->run();
    echo sprintf(
        "  [AdminUserSeeder] inserted=%d, skipped=%d\n",
        $userResult['inserted'],
        $userResult['skipped']
    );

    if ($withSample) {
        $masterResult = (new MasterDataSeeder($connection))->run();
        foreach ($masterResult as $table => $stats) {
            echo sprintf(
                "  [MasterDataSeeder:%s] inserted=%d, skipped=%d\n",
                $table,
                $stats['inserted'],
                $stats['skipped']
            );
        }
    }

    echo "Selesai: proses seeding selesai dengan sukses.\n";
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
