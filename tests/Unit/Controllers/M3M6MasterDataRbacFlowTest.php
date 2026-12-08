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
use Venom\AldoInventoryManagement\Core\Logger;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Pengujian alur HTTP & RBAC Modul M3-M6 (/kategori, /lokasi, /pemasok, /barang, /barang/{id}/operasional).
 */
final class M3M6MasterDataRbacFlowTest extends TestCase
{
    private PDO $pdo;
    private SessionManager $session;
    private CsrfTokenManager $csrf;
    private Application $app;
    private int $adminId;
    private int $staffId;
    private int $pimpinanId;
    private int $kategoriId;
    private int $lokasiId;
    private int $lokasiLainId;
    private int $pemasokId;
    private int $barangId;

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

        $container = Container::createDefault($rootDir);
        $container->instance(AppConfig::class, new AppConfig(env: 'testing', debug: false));
        $container->instance(SessionManager::class, $this->session);
        $container->instance(CsrfTokenManager::class, $this->csrf);
        $container->instance(PDO::class, $this->pdo);
        $container->instance(DatabaseDialectInterface::class, new MysqlDialect());
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m3m6_test.log'));

        $this->app = Application::boot($rootDir, $container, registerErrorHandlers: false);
    }

    public function testAuthenticatedRolesCanReadMasterListsAndItemDetail(): void
    {
        foreach ([
            $this->adminId => AuthConfig::ROLE_ADMIN,
            $this->staffId => AuthConfig::ROLE_STAFF_GUDANG,
            $this->pimpinanId => AuthConfig::ROLE_PIMPINAN,
        ] as $uid => $roleKode) {
            $this->actAs($uid, $roleKode);

            self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/kategori']))->statusCode());
            self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/lokasi']))->statusCode());
            self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/pemasok']))->statusCode());
            self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang']))->statusCode());
            self::assertSame(200, $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang/' . $this->barangId]))->statusCode());
        }
    }

    public function testStaffGudangAndPimpinanReceive403ForAdminMasterMutations(): void
    {
        foreach ([
            $this->staffId => AuthConfig::ROLE_STAFF_GUDANG,
            $this->pimpinanId => AuthConfig::ROLE_PIMPINAN,
        ] as $uid => $roleKode) {
            $this->actAs($uid, $roleKode);

            $blockedEndpoints = [
                ['GET', '/kategori/create', []],
                ['POST', '/kategori', ['kode_kategori' => 'K1', 'nama_kategori' => 'N1']],
                ['POST', "/kategori/{$this->kategoriId}", ['_method' => 'PUT', 'kode_kategori' => 'K1', 'nama_kategori' => 'N1']],
                ['POST', "/kategori/{$this->kategoriId}/toggle", ['_method' => 'PATCH']],
                ['POST', "/kategori/{$this->kategoriId}", ['_method' => 'DELETE']],
                ['GET', '/lokasi/create', []],
                ['POST', '/lokasi', ['kode_lokasi' => 'L1', 'nama_lokasi' => 'Loc1']],
                ['POST', "/lokasi/{$this->lokasiId}", ['_method' => 'PUT', 'kode_lokasi' => 'L1', 'nama_lokasi' => 'Loc1']],
                ['POST', "/lokasi/{$this->lokasiId}", ['_method' => 'DELETE']],
                ['GET', '/pemasok/create', []],
                ['POST', '/pemasok', ['kode_pemasok' => 'P1', 'nama_pemasok' => 'Sup1']],
                ['POST', "/pemasok/{$this->pemasokId}", ['_method' => 'PUT', 'kode_pemasok' => 'P1', 'nama_pemasok' => 'Sup1']],
                ['POST', "/pemasok/{$this->pemasokId}", ['_method' => 'DELETE']],
                ['GET', '/barang/create', []],
                ['POST', '/barang', ['kode_barang' => 'B1', 'nama_barang' => 'Item1']],
                ['GET', "/barang/{$this->barangId}/edit", []],
                ['POST', "/barang/{$this->barangId}", ['_method' => 'PUT', 'kode_barang' => 'B1', 'nama_barang' => 'Item1']],
                ['POST', "/barang/{$this->barangId}/toggle", ['_method' => 'PATCH']],
                ['POST', "/barang/{$this->barangId}", ['_method' => 'DELETE']],
            ];

            foreach ($blockedEndpoints as [$method, $uri, $post]) {
                if ($method === 'POST') {
                    $post['_token'] = $this->csrf->token();
                }
                $res = $this->app->run(new Request(
                    post: $post,
                    server: ['REQUEST_METHOD' => $method, 'REQUEST_URI' => $uri]
                ));

                self::assertSame(403, $res->statusCode(), sprintf('Role %s seharusnya 403 pada %s %s', $roleKode, $method, $uri));
            }
        }
    }

    public function testStaffGudangCanUpdateOperationalInfoWithoutChangingStockWhilePimpinanGets403(): void
    {
        // Pimpinan ditolak 403 pada /barang/{id}/operasional
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN);
        $pimpinanGet = $this->app->run(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => "/barang/{$this->barangId}/operasional",
        ]));
        self::assertSame(403, $pimpinanGet->statusCode());

        $pimpinanPatch = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PATCH',
                'lokasi_id' => (string) $this->lokasiLainId,
                'kondisi' => 'rusak_ringan',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang/{$this->barangId}/operasional"]
        ));
        self::assertSame(403, $pimpinanPatch->statusCode());

        // Staff Gudang diizinkan update lokasi, kondisi, dan keterangan tanpa mengubah stok
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG);
        $staffGet = $this->app->run(new Request(server: [
            'REQUEST_METHOD' => 'GET',
            'REQUEST_URI' => "/barang/{$this->barangId}/operasional",
        ]));
        self::assertSame(200, $staffGet->statusCode());

        $staffPatch = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PATCH',
                'lokasi_id' => (string) $this->lokasiLainId,
                'kondisi' => 'rusak_ringan',
                'keterangan' => 'Dipindah ke rak cadangan',
                'stok' => '9999',
                'stok_minimum' => '999',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/barang/{$this->barangId}/operasional"]
        ));
        self::assertSame(302, $staffPatch->statusCode());
        self::assertSame("/barang/{$this->barangId}", $staffPatch->header('Location'));

        $row = $this->pdo->query("SELECT lokasi_id, kondisi, keterangan, stok, stok_minimum FROM barang WHERE id = {$this->barangId}")->fetch();
        self::assertIsArray($row);
        self::assertSame($this->lokasiLainId, (int) $row['lokasi_id']);
        self::assertSame('rusak_ringan', $row['kondisi']);
        self::assertSame('Dipindah ke rak cadangan', $row['keterangan']);
        self::assertSame(10, (int) $row['stok']);
        self::assertSame(3, (int) $row['stok_minimum']);
    }

    public function testAdminMasterCrudAndAntiHardDeleteViaHttp(): void
    {
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN);

        // Admin mencoba hapus kategori yang masih dipakai barang -> ditolak (redirect + data masih ada)
        $deleteReferenced = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'DELETE',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/kategori/{$this->kategoriId}"]
        ));
        self::assertSame(302, $deleteReferenced->statusCode());
        self::assertSame(1, (int) $this->pdo->query("SELECT COUNT(*) FROM kategori_barang WHERE id = {$this->kategoriId}")->fetchColumn());

        // Admin menonaktifkan kategori via toggle -> berhasil tanpa merusak data barang
        $toggleKat = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PATCH',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/kategori/{$this->kategoriId}/toggle"]
        ));
        self::assertSame(302, $toggleKat->statusCode());
        self::assertSame(0, (int) $this->pdo->query("SELECT is_active FROM kategori_barang WHERE id = {$this->kategoriId}")->fetchColumn());

        // Admin buat barang baru via POST /barang
        $createBarang = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'kode_barang' => 'brg-new-002',
                'nama_barang' => 'Mouse Wireless',
                'kategori_id' => (string) $this->kategoriId,
                'lokasi_id' => (string) $this->lokasiId,
                'jenis_barang' => 'aset',
                'satuan' => 'unit',
                'stok' => '5',
                'stok_minimum' => '2',
                'kondisi' => 'baik',
                'harga_satuan' => '250000',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang']
        ));
        // Kategori saat ini nonaktif -> ditolak dengan redirect ke /barang/create
        self::assertSame(302, $createBarang->statusCode());
        self::assertSame('/barang/create', $createBarang->header('Location'));

        // Aktifkan kembali kategori dan simpan ulang barang baru
        $this->app->run(new Request(
            post: ['_token' => $this->csrf->token(), '_method' => 'PATCH'],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/kategori/{$this->kategoriId}/toggle"]
        ));

        $createBarangOk = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'kode_barang' => 'brg-new-002',
                'nama_barang' => 'Mouse Wireless',
                'kategori_id' => (string) $this->kategoriId,
                'lokasi_id' => (string) $this->lokasiId,
                'jenis_barang' => 'aset',
                'satuan' => 'unit',
                'stok' => '5',
                'stok_minimum' => '2',
                'kondisi' => 'baik',
                'harga_satuan' => '250000',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/barang']
        ));
        self::assertSame(302, $createBarangOk->statusCode());
        $newKode = (string) $this->pdo->query("SELECT kode_barang FROM barang WHERE nama_barang = 'Mouse Wireless'")->fetchColumn();
        self::assertSame('BRG-NEW-002', $newKode);
    }

    public function testFrontendM3M6ViewsRenderRoleAwareUiEndToEnd(): void
    {
        // Admin melihat tombol tambah di /kategori, /lokasi, /pemasok, /barang serta Edit di /barang/{id}
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN);
        $katAdmin = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/kategori']));
        self::assertSame(200, $katAdmin->statusCode());
        self::assertStringContainsString('Tambah Kategori', $katAdmin->body());
        self::assertStringContainsString('Admin — Akses Penuh', $katAdmin->body());

        $brgAdmin = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang']));
        self::assertSame(200, $brgAdmin->statusCode());
        self::assertStringContainsString('Tambah Barang', $brgAdmin->body());
        self::assertStringContainsString('BRG-001', $brgAdmin->body());

        // Staff Gudang melihat Update Info pada /barang & /barang/{id}, tetapi tidak melihat Tambah/Edit master
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG);
        $katStaff = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/kategori']));
        self::assertSame(200, $katStaff->statusCode());
        self::assertStringNotContainsString('Tambah Kategori', $katStaff->body());

        $brgStaff = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang']));
        self::assertSame(200, $brgStaff->statusCode());
        self::assertStringContainsString('Update Info', $brgStaff->body());
        self::assertStringNotContainsString('Tambah Barang', $brgStaff->body());

        $opForm = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/barang/{$this->barangId}/operasional"]));
        self::assertSame(200, $opForm->statusCode());
        self::assertStringContainsString('Perubahan stok hanya melalui Barang Masuk / Barang Keluar', $opForm->body());

        // Pimpinan murni Read-Only pada seluruh layar master
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN);
        $brgPimpinan = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang']));
        self::assertSame(200, $brgPimpinan->statusCode());
        self::assertStringContainsString('Detail', $brgPimpinan->body());
        self::assertStringNotContainsString('Update Info', $brgPimpinan->body());
        self::assertStringNotContainsString('Tambah Barang', $brgPimpinan->body());

        $showPimpinan = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/barang/{$this->barangId}"]));
        self::assertSame(200, $showPimpinan->statusCode());
        self::assertStringNotContainsString('Catat Barang Masuk', $showPimpinan->body());
        self::assertStringNotContainsString('Edit Barang', $showPimpinan->body());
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
        $this->kategoriId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-01', 'Gudang Utama', 1, '{$now}', '{$now}')");
        $this->lokasiId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-02', 'Gudang Cadangan', 1, '{$now}', '{$now}')");
        $this->lokasiLainId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Pemasok Utama', 1, '{$now}', '{$now}')");
        $this->pemasokId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES ({$this->kategoriId}, {$this->lokasiId}, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 3, 'baik', 1, '{$now}', '{$now}')");
        $this->barangId = (int) $this->pdo->lastInsertId();
    }
}
