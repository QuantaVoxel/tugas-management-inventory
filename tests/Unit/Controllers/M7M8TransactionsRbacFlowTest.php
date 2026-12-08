<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Controllers;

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
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Pengujian alur HTTP, PRG, CSRF, dan RBAC Modul M7-M8 (/barang-masuk, /barang-keluar, dan /void).
 */
final class M7M8TransactionsRbacFlowTest extends TestCase
{
    private PDO $pdo;
    private SessionManager $session;
    private CsrfTokenManager $csrf;
    private FlashMessage $flash;
    private Application $app;
    private int $adminId;
    private int $staffId;
    private int $pimpinanId;
    private int $pemasokId;
    private int $barang1Id;
    private int $barang2Id;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        $this->createSchemaAndSeed();

        $rootDir = dirname(__DIR__, 3);
        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $this->csrf = new CsrfTokenManager($this->session);
        $this->flash = new FlashMessage($this->session);

        $container = Container::createDefault($rootDir);
        $container->instance(AppConfig::class, new AppConfig(env: 'testing', debug: false));
        $container->instance(SessionManager::class, $this->session);
        $container->instance(CsrfTokenManager::class, $this->csrf);
        $container->instance(FlashMessage::class, $this->flash);
        $container->instance(PDO::class, $this->pdo);
        $container->instance(DatabaseDialectInterface::class, new MysqlDialect());
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m7m8_test.log'));

        $this->app = Application::boot($rootDir, $container, registerErrorHandlers: false);
    }

    public function testPimpinanReceives403OnCreateStoreAndVoidForBothModules(): void
    {
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN);

        $blocked = [
            ['GET', '/barang-masuk/create', []],
            ['POST', '/barang-masuk', ['tanggal_masuk' => '2026-12-09', 'pemasok_id' => (string) $this->pemasokId]],
            ['POST', '/barang-masuk/1/void', ['alasan_batal' => 'Test']],
            ['GET', '/barang-keluar/create', []],
            ['POST', '/barang-keluar', ['tanggal_keluar' => '2026-12-09', 'penerima' => 'Divisi IT']],
            ['POST', '/barang-keluar/1/void', ['alasan_batal' => 'Test']],
        ];

        foreach ($blocked as [$method, $uri, $post]) {
            if ($method === 'POST') {
                $post['_token'] = $this->csrf->token();
            }

            $res = $this->app->run(new Request(
                post: $post,
                server: ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri]
            ));
            self::assertSame(403, $res->statusCode(), "Pimpinan harus 403 pada {$method} {$uri}");
        }

        // Pimpinan diizinkan membaca index
        self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk']))->statusCode());
        self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-keluar']))->statusCode());
    }

    public function testStaffGudangCanCreateAndReadTransactionsButGets403OnVoid(): void
    {
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG);

        // Staff Gudang bisa membuka form & menyimpan Barang Masuk
        self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk/create']))->statusCode());

        $masukRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => (string) $this->pemasokId,
                'no_referensi' => 'DO-101',
                'items' => [
                    ['barang_id' => (string) $this->barang1Id, 'jumlah' => '5', 'harga_satuan' => '50000'],
                    ['barang_id' => (string) $this->barang2Id, 'jumlah' => '3'],
                ],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-masuk']
        ));
        self::assertSame(302, $masukRes->statusCode());
        $masukId = (int) $this->pdo->query('SELECT id FROM barang_masuk ORDER BY id DESC LIMIT 1')->fetchColumn();
        self::assertSame("/barang-masuk/{$masukId}", $masukRes->header('Location'));
        self::assertSame(15, $this->fetchStock($this->barang1Id));
        self::assertSame(8, $this->fetchStock($this->barang2Id));

        // Staff Gudang bisa membuka show & print
        self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/barang-masuk/{$masukId}"]))->statusCode());
        self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/barang-masuk/{$masukId}/print"]))->statusCode());

        // Staff Gudang bisa menyimpan Barang Keluar
        $keluarRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'tanggal_keluar' => '2026-12-09',
                'penerima' => 'Unit Operasional',
                'items' => [
                    ['barang_id' => (string) $this->barang1Id, 'jumlah' => '4'],
                ],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-keluar']
        ));
        self::assertSame(302, $keluarRes->statusCode());
        $keluarId = (int) $this->pdo->query('SELECT id FROM barang_keluar ORDER BY id DESC LIMIT 1')->fetchColumn();
        self::assertSame("/barang-keluar/{$keluarId}", $keluarRes->header('Location'));
        self::assertSame(11, $this->fetchStock($this->barang1Id));

        // Staff Gudang ditolak 403 pada void masuk & void keluar
        $voidMasuk = $this->app->run(new Request(
            post: ['_token' => $this->csrf->token(), 'alasan_batal' => 'Staff coba void'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang-masuk/{$masukId}/void"]
        ));
        self::assertSame(403, $voidMasuk->statusCode());

        $voidKeluar = $this->app->run(new Request(
            post: ['_token' => $this->csrf->token(), 'alasan_batal' => 'Staff coba void'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang-keluar/{$keluarId}/void"]
        ));
        self::assertSame(403, $voidKeluar->statusCode());
    }

    public function testBarangKeluarPrgPreservesOldItemsAndRowErrorsOnInsufficientStock(): void
    {
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG);

        $res = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'tanggal_keluar' => '2026-12-09',
                'penerima' => 'Divisi Pemasaran',
                'catatan' => 'Permintaan acara',
                'items' => [
                    ['barang_id' => (string) $this->barang1Id, 'jumlah' => '3', 'keterangan' => 'Aman'],
                    ['barang_id' => (string) $this->barang2Id, 'jumlah' => '99', 'keterangan' => 'Melebihi stok'],
                ],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-keluar']
        ));

        self::assertSame(302, $res->statusCode());
        self::assertSame('/barang-keluar/create', $res->header('Location'));

        $this->flash->resetRequestCache();
        $old = $this->flash->oldInput();
        $errors = $this->flash->errors();

        self::assertSame('Divisi Pemasaran', $old['penerima'] ?? null);
        self::assertIsArray($old['items'] ?? null);
        self::assertCount(2, $old['items']);
        self::assertSame('99', $old['items'][1]['jumlah'] ?? null);
        self::assertArrayHasKey('items.1.jumlah', $errors);
        self::assertArrayHasKey('items', $errors);

        // Pastikan tidak ada mutasi tersimpan
        self::assertSame(10, $this->fetchStock($this->barang1Id));
        self::assertSame(5, $this->fetchStock($this->barang2Id));
    }

    public function testAdminVoidFlowAndCsrfProtection(): void
    {
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN);

        // Request POST tanpa CSRF token ditolak 419
        $noCsrf = $this->app->run(new Request(
            post: [
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => (string) $this->pemasokId,
                'items' => [['barang_id' => (string) $this->barang1Id, 'jumlah' => '5']],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-masuk']
        ));
        self::assertSame(419, $noCsrf->statusCode());

        // Admin catat barang masuk +6 unit barang1 (10 -> 16)
        $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => (string) $this->pemasokId,
                'items' => [['barang_id' => (string) $this->barang1Id, 'jumlah' => '6']],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-masuk']
        ));
        $masukId = (int) $this->pdo->query('SELECT id FROM barang_masuk ORDER BY id DESC LIMIT 1')->fetchColumn();
        self::assertSame(16, $this->fetchStock($this->barang1Id));

        // Admin catat barang keluar -12 unit barang1 (16 -> 4)
        $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'tanggal_keluar' => '2026-12-09',
                'penerima' => 'Cabang Barat',
                'items' => [['barang_id' => (string) $this->barang1Id, 'jumlah' => '12']],
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang-keluar']
        ));
        $keluarId = (int) $this->pdo->query('SELECT id FROM barang_keluar ORDER BY id DESC LIMIT 1')->fetchColumn();
        self::assertSame(4, $this->fetchStock($this->barang1Id));

        // Admin mencoba void barang masuk (butuh tarik 6, stok hanya 4) -> gagal via PRG & stok tetap 4
        $voidMasukFail = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'alasan_batal' => 'Coba batal sebelum barang keluar dibatalkan',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang-masuk/{$masukId}/void"]
        ));
        self::assertSame(302, $voidMasukFail->statusCode());
        self::assertSame("/barang-masuk/{$masukId}", $voidMasukFail->header('Location'));
        self::assertSame(4, $this->fetchStock($this->barang1Id));
        self::assertSame('selesai', (string) $this->pdo->query("SELECT status FROM barang_masuk WHERE id = {$masukId}")->fetchColumn());

        // Admin membatalkan barang keluar terlebih dahulu (4 -> 16)
        $voidKeluarOk = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'alasan_batal' => 'Pengiriman dibatalkan',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang-keluar/{$keluarId}/void"]
        ));
        self::assertSame(302, $voidKeluarOk->statusCode());
        self::assertSame(16, $this->fetchStock($this->barang1Id));
        self::assertSame('dibatalkan', (string) $this->pdo->query("SELECT status FROM barang_keluar WHERE id = {$keluarId}")->fetchColumn());

        // Sekarang void barang masuk berhasil (16 -> 10)
        $voidMasukOk = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'alasan_batal' => 'Dokumen penerimaan duplikat',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang-masuk/{$masukId}/void"]
        ));
        self::assertSame(302, $voidMasukOk->statusCode());
        self::assertSame(10, $this->fetchStock($this->barang1Id));
        self::assertSame('dibatalkan', (string) $this->pdo->query("SELECT status FROM barang_masuk WHERE id = {$masukId}")->fetchColumn());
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

    private function fetchStock(int $barangId): int
    {
        return (int) $this->pdo->query("SELECT stok FROM barang WHERE id = {$barangId}")->fetchColumn();
    }

    private function createSchemaAndSeed(): void
    {
        $this->pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_role TEXT NOT NULL UNIQUE, nama_role TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER NOT NULL, nama_lengkap TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, last_login_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE kategori_barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_kategori TEXT NOT NULL UNIQUE, nama_kategori TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE lokasi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_lokasi TEXT NOT NULL UNIQUE, nama_lokasi TEXT NOT NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE pemasok (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_pemasok TEXT NOT NULL UNIQUE, nama_pemasok TEXT NOT NULL, kontak_pic TEXT NULL, telepon TEXT NULL, email TEXT NULL, alamat TEXT NULL, catatan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kategori_id INTEGER NOT NULL, lokasi_id INTEGER NOT NULL, kode_barang TEXT NOT NULL UNIQUE, nama_barang TEXT NOT NULL, jenis_barang TEXT NOT NULL, satuan TEXT NOT NULL, stok INTEGER NOT NULL DEFAULT 0 CHECK (stok >= 0), stok_minimum INTEGER NOT NULL DEFAULT 0, kondisi TEXT NOT NULL DEFAULT "baik", harga_satuan NUMERIC NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_masuk TEXT NOT NULL, pemasok_id INTEGER NOT NULL, user_id INTEGER NOT NULL, no_referensi TEXT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_masuk_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL CHECK (jumlah >= 1), harga_satuan NUMERIC NULL, keterangan TEXT NULL, created_at TEXT NOT NULL, UNIQUE (barang_masuk_id, barang_id))');
        $this->pdo->exec('CREATE TABLE barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_keluar TEXT NOT NULL, user_id INTEGER NOT NULL, penerima TEXT NOT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $this->pdo->exec('CREATE TABLE detail_barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_keluar_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL CHECK (jumlah >= 1), keterangan TEXT NULL, created_at TEXT NOT NULL, UNIQUE (barang_keluar_id, barang_id))');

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

        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Pemasok Utama', 1, '{$now}', '{$now}')");
        $this->pemasokId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 3, 'baik', 1, '{$now}', '{$now}')");
        $this->barang1Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$katId}, {$lokId}, 'BRG-002', 'Tinta Printer', 'habis_pakai', 'botol', 5, 2, 'baik', 1, '{$now}', '{$now}')");
        $this->barang2Id = (int) $this->pdo->lastInsertId();
    }
}
