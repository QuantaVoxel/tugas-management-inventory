<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Controllers;

use DateTimeImmutable;
use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Application;
use Venom\AldoInventoryManagement\Core\Container;
use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\Database\DatabaseDialectInterface;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Logger;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Pengujian alur HTTP & RBAC Modul M2 (Dashboard) dan M9 (Laporan 5 Tab, Print, & Ekspor CSV).
 */
final class M2M9DashboardLaporanRbacFlowTest extends TestCase
{
    private PDO $pdo;
    private SessionManager $session;
    private Application $app;
    private int $adminId;
    private int $staffId;
    private int $pimpinanId;

    protected function setUp(): void
    {
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ];
        $this->pdo = class_exists(\Pdo\Sqlite::class)
            ? PDO::connect('sqlite::memory:', null, null, $options)
            : new PDO('sqlite::memory:', null, null, $options);

        $dateFormatCallback = static function (?string $dateStr, string $format): ?string {
            if ($dateStr === null || $dateStr === '') {
                return null;
            }
            $dt = new DateTimeImmutable($dateStr);

            return match ($format) {
                '%Y-%m-%d' => $dt->format('Y-m-d'),
                '%x-W%v' => $dt->format('o-\WW'),
                '%Y-%m' => $dt->format('Y-m'),
                '%Y' => $dt->format('Y'),
                default => $dt->format('Y-m-d'),
            };
        };

        if ($this->pdo instanceof \Pdo\Sqlite) {
            $this->pdo->createFunction('DATE_FORMAT', $dateFormatCallback, 2);
        } else {
            $this->pdo->sqliteCreateFunction('DATE_FORMAT', $dateFormatCallback, 2);
        }

        $this->createSchemaAndSeed();

        $rootDir = dirname(__DIR__, 3);
        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $csrf = new CsrfTokenManager($this->session);
        $flash = new FlashMessage($this->session);

        $container = Container::createDefault($rootDir);
        $container->instance(AppConfig::class, new AppConfig(env: 'testing', debug: false, timezone: 'Asia/Jakarta'));
        $container->instance(SessionManager::class, $this->session);
        $container->instance(CsrfTokenManager::class, $csrf);
        $container->instance(FlashMessage::class, $flash);
        $container->instance(PDO::class, $this->pdo);
        $container->instance(DatabaseDialectInterface::class, new MysqlDialect());
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m2m9_test.log'));

        $this->app = Application::boot($rootDir, $container, registerErrorHandlers: false);
    }

    public function testGuestIsRedirectedToLoginForDashboardAndLaporan(): void
    {
        foreach (['/', '/dashboard', '/laporan/mutasi', '/laporan/export'] as $uri) {
            $res = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri]));
            self::assertSame(302, $res->statusCode());
            self::assertSame('/login', $res->header('Location'));
        }
    }

    public function testAllThreeRolesCanAccessDashboardAndOperationalReports(): void
    {
        $roles = [
            $this->adminId => AuthConfig::ROLE_ADMIN,
            $this->staffId => AuthConfig::ROLE_STAFF_GUDANG,
            $this->pimpinanId => AuthConfig::ROLE_PIMPINAN,
        ];

        foreach ($roles as $userId => $roleKode) {
            $this->actAs($userId, $roleKode);

            foreach (['/', '/dashboard', '/laporan/mutasi', '/laporan/stok', '/laporan/print?tab=mutasi', '/laporan/print?tab=stok'] as $uri) {
                $res = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri]));
                self::assertSame(200, $res->statusCode(), "{$roleKode} harus dapat mengakses {$uri}");
            }
        }
    }

    public function testDashboardAjaxReturnsJsonKpiAndTrendPayload(): void
    {
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN);

        $res = $this->app->run(new Request(
            query: ['period' => 'bulanan'],
            server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/dashboard?period=bulanan',
                'HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest',
            ]
        ));

        self::assertSame(200, $res->statusCode());
        self::assertSame('application/json; charset=UTF-8', $res->header('Content-Type'));

        $payload = json_decode($res->body(), true);
        self::assertIsArray($payload);
        self::assertArrayHasKey('kpis', $payload);
        self::assertArrayHasKey('trend', $payload);
        self::assertArrayHasKey('criticalItems', $payload);
        self::assertArrayHasKey('recentTransactions', $payload);
        self::assertSame(2, $payload['kpis']['total_barang']['total_sku']);
    }

    public function testStaffGudangReceives403OnManagerialReportsPrintManagerialAndCsvExport(): void
    {
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG);

        $forbiddenPaths = [
            '/laporan/masuk',
            '/laporan/keluar',
            '/laporan/aset',
            '/laporan/export',
            '/laporan/export?tab=mutasi',
            '/laporan/print?tab=masuk',
            '/laporan/print?tab=keluar',
            '/laporan/print?tab=aset',
        ];

        foreach ($forbiddenPaths as $uri) {
            $parsed = parse_url($uri);
            $query = [];
            if (isset($parsed['query'])) {
                parse_str($parsed['query'], $query);
            }

            $res = $this->app->run(new Request(
                query: $query,
                server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri]
            ));
            self::assertSame(403, $res->statusCode(), "Staff Gudang wajib ditolak 403 pada {$uri}");
        }
    }

    public function testAdminAndPimpinanCanAccessManagerialReportsAndDownloadSanitizedFilteredCsv(): void
    {
        foreach ([$this->adminId => AuthConfig::ROLE_ADMIN, $this->pimpinanId => AuthConfig::ROLE_PIMPINAN] as $uid => $roleKode) {
            $this->actAs($uid, $roleKode);

            foreach (['/laporan/masuk', '/laporan/keluar', '/laporan/aset', '/laporan/print?tab=aset'] as $uri) {
                $parsed = parse_url($uri);
                $query = [];
                if (isset($parsed['query'])) {
                    parse_str($parsed['query'], $query);
                }

                $res = $this->app->run(new Request(
                    query: $query,
                    server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => $uri]
                ));
                self::assertSame(200, $res->statusCode(), "{$roleKode} harus dapat mengakses {$uri}");
            }

            // Uji ekspor CSV terfilter pada tab mutasi (hanya jenis_mutasi=masuk)
            $csvRes = $this->app->run(new Request(
                query: ['tab' => 'mutasi', 'jenis_mutasi' => 'masuk'],
                server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/export?tab=mutasi&jenis_mutasi=masuk']
            ));

            self::assertSame(200, $csvRes->statusCode());
            self::assertSame('text/csv; charset=UTF-8', $csvRes->header('Content-Type'));
            self::assertStringStartsWith(Response::UTF8_BOM, $csvRes->body());
            self::assertStringContainsString('BM-20261209-0001', $csvRes->body());
            self::assertStringNotContainsString('BK-20261209-0001', $csvRes->body());
            // Formula injection pada catatan/nama pemasok harus diawali petik tunggal
            self::assertStringContainsString("'=SUM(1+1)", $csvRes->body());
        }
    }

    public function testInvalidReportTabReturns404(): void
    {
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN);

        $printRes = $this->app->run(new Request(
            query: ['tab' => 'tidak_ada'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/print?tab=tidak_ada']
        ));
        self::assertSame(404, $printRes->statusCode());

        $exportRes = $this->app->run(new Request(
            query: ['tab' => 'tidak_ada'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/export?tab=tidak_ada']
        ));
        self::assertSame(404, $exportRes->statusCode());
    }

    private function actAs(int $userId, string $roleKode): void
    {
        $this->session->setAuth([
            'user_id' => $userId,
            'role_kode' => $roleKode,
            'nama_lengkap' => 'Actor ' . $roleKode,
            'username' => $roleKode,
        ]);
    }

    private function createSchemaAndSeed(): void
    {
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_role TEXT NOT NULL UNIQUE, nama_role TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER NOT NULL, nama_lengkap TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, last_login_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE kategori_barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_kategori TEXT NOT NULL UNIQUE, nama_kategori TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE lokasi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_lokasi TEXT NOT NULL UNIQUE, nama_lokasi TEXT NOT NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE pemasok (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_pemasok TEXT NOT NULL UNIQUE, nama_pemasok TEXT NOT NULL, kontak_pic TEXT NULL, telepon TEXT NULL, email TEXT NULL, alamat TEXT NULL, catatan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kategori_id INTEGER NOT NULL, lokasi_id INTEGER NOT NULL, kode_barang TEXT NOT NULL UNIQUE, nama_barang TEXT NOT NULL, jenis_barang TEXT NOT NULL, satuan TEXT NOT NULL, stok INTEGER NOT NULL DEFAULT 0, stok_minimum INTEGER NOT NULL DEFAULT 0, kondisi TEXT NOT NULL DEFAULT "baik", harga_satuan NUMERIC NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_masuk TEXT NOT NULL, pemasok_id INTEGER NOT NULL, user_id INTEGER NOT NULL, no_referensi TEXT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_masuk_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL, harga_satuan NUMERIC NULL, keterangan TEXT NULL, created_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_keluar TEXT NOT NULL, user_id INTEGER NOT NULL, penerima TEXT NOT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_keluar_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL, keterangan TEXT NULL, created_at TEXT NOT NULL)');

        $now = '2026-12-09 06:00:00';
        $this->pdo->exec("INSERT INTO roles (id, kode_role, nama_role, created_at, updated_at) VALUES (1, 'admin', 'Admin', '{$now}', '{$now}'), (2, 'staff_gudang', 'Staff Gudang', '{$now}', '{$now}'), (3, 'pimpinan', 'Pimpinan', '{$now}', '{$now}')");

        $hash = password_hash('Secret123', PASSWORD_DEFAULT);
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (1, 'Admin', 'admin', 'admin@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->adminId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (2, 'Staff', 'staff', 'staff@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->staffId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (3, 'Pimpinan', 'pimpinan', 'pimpinan@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->pimpinanId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ATK', 'Alat Tulis', 1, '{$now}', '{$now}')");
        $katId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-01', 'Gudang Utama', 1, '{$now}', '{$now}')");
        $lokId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Pemasok', 1, '{$now}', '{$now}')");
        $supId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, harga_satuan, is_active, created_at, updated_at) VALUES
            ({$katId}, {$lokId}, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 3, 'baik', 50000, 1, '{$now}', '{$now}'),
            ({$katId}, {$lokId}, 'BRG-002', 'Laptop Kerja', 'aset', 'unit', 2, 2, 'baik', 12000000, 1, '{$now}', '{$now}')");

        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, status, created_at, updated_at) VALUES (1, 'BM-20261209-0001', '2026-12-09', {$supId}, {$this->adminId}, 'selesai', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, keterangan, created_at) VALUES (1, 1, 5, 50000, '=SUM(1+1)', '{$now}')");

        $this->pdo->exec("INSERT INTO barang_keluar (id, kode_transaksi, tanggal_keluar, user_id, penerima, status, created_at, updated_at) VALUES (1, 'BK-20261209-0001', '2026-12-09', {$this->staffId}, 'Divisi IT', 'selesai', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, created_at) VALUES (1, 2, 1, '{$now}')");
    }
}
