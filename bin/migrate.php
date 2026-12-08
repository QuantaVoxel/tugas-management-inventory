#!/usr/bin/env php
<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Core\Database\Migrator;

require_once dirname(__DIR__) . '/vendor/autoload.php';

$rootDir = dirname(__DIR__);
Dotenv::createImmutable($rootDir)->safeLoad();

$args = array_slice($argv, 1);
$showHelp = in_array('--help', $args, true) || in_array('-h', $args, true);
$showStatus = in_array('--status', $args, true);
$isFresh = in_array('--fresh', $args, true);

if ($showHelp) {
    echo "Penggunaan: php bin/migrate.php [--status | --fresh]\n\n";
    echo "Opsi:\n";
    echo "  (tanpa opsi)  Menjalankan seluruh file migrasi yang belum tereksekusi.\n";
    echo "  --status      Menampilkan status eksekusi migrasi (SUDAH / BELUM).\n";
    echo "  --fresh       Menjatuhkan seluruh tabel lalu migrasi ulang (khusus APP_ENV=local/testing).\n";
    exit(0);
}

try {
    $appConfig = AppConfig::fromEnv();
    date_default_timezone_set($appConfig->timezone);

    $dbConfig = DatabaseConfig::fromEnv();
    $connection = new DatabaseConnection($dbConfig, $appConfig->timezone);
    $migrator = new Migrator($connection);

    echo sprintf(
        "[Migrator] Driver aktif: %s (%s:%d/%s)\n",
        $dbConfig->driver,
        $dbConfig->host,
        $dbConfig->port,
        $dbConfig->database
    );

    if ($showStatus) {
        $rows = $migrator->status();
        if ($rows === []) {
            echo "Tidak ada file migrasi di {$migrator->driverMigrationsDir()}.\n";
            exit(0);
        }

        foreach ($rows as $row) {
            $label = $row['executed'] ? 'SUDAH' : 'BELUM';
            $time = $row['executed_at'] !== null ? " ({$row['executed_at']})" : '';
            echo sprintf("  [%s] %s%s\n", $label, $row['migration'], $time);
        }

        exit(0);
    }

    if ($isFresh) {
        echo sprintf("[Migrator] Menjalankan --fresh pada environment '%s'...\n", $appConfig->env);
        $executed = $migrator->fresh($appConfig->env);
        foreach ($executed as $file) {
            echo "  [OK] {$file}\n";
        }
        echo sprintf("Selesai: %d file migrasi dijalankan ulang.\n", count($executed));
        exit(0);
    }

    $executed = $migrator->migrate();
    if ($executed === []) {
        echo "Tidak ada migrasi baru yang perlu dijalankan (semua sudah terbaru).\n";
        exit(0);
    }

    foreach ($executed as $file) {
        echo "  [OK] {$file}\n";
    }
    echo sprintf("Selesai: %d file migrasi berhasil dijalankan.\n", count($executed));
    exit(0);
} catch (Throwable $exception) {
    fwrite(STDERR, '[ERROR] ' . $exception->getMessage() . PHP_EOL);
    exit(1);
}
