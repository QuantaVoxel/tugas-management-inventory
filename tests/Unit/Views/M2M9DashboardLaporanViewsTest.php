<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Views;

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
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Core\ViewHelpers;

/**
 * Pengujian unit tampilan Frontend M2 & M9: Dashboard Ringkasan, Grafik SVG, Laporan 5 Tab, Print, & RBAC UI.
 */
final class M2M9DashboardLaporanViewsTest extends TestCase
{
    private PDO $pdo;
    private SessionManager $session;
    private Application $app;
    private int $adminId;
    private int $staffId;
    private int $pimpinanId;
    private int $katAtkId;
    private int $katElId;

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
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m2m9_views_test.log'));

        $this->app = Application::boot($rootDir, $container, registerErrorHandlers: false);
    }

    protected function tearDown(): void
    {
        ViewHelpers::reset();
    }

    public function testDashboardRendersSingleDarkHeroKpisSvgChartAccessibleTableAndRoleCtas(): void
    {
        // 1. Admin: melihat + Catat Masuk, + Catat Keluar, + Tambah Barang, dan tombol cepat + Masuk di stok kritis
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN, 'Andi Admin');
        $adminRes = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard']));
        self::assertSame(200, $adminRes->statusCode());
        $adminHtml = $adminRes->body();

        self::assertSame(1, substr_count($adminHtml, 'card--dark kpi-card'));
        self::assertStringContainsString('Total Jenis Barang / Aset', $adminHtml);
        self::assertStringContainsString('Total Stok Tersedia', $adminHtml);
        self::assertStringContainsString('Barang Masuk Bulan Ini', $adminHtml);
        self::assertStringContainsString('Stok Menipis / Habis', $adminHtml);

        // Topbar CTA Admin
        self::assertStringContainsString('+ Catat Masuk', $adminHtml);
        self::assertStringContainsString('+ Catat Keluar', $adminHtml);
        self::assertStringContainsString('+ Tambah Barang', $adminHtml);
        self::assertStringContainsString('href="/barang/create"', $adminHtml);

        // Grafik SVG + tooltip gelap + tabel alternatif aksesibel
        self::assertStringContainsString('data-trend-svg', $adminHtml);
        self::assertStringContainsString('data-trend-tooltip', $adminHtml);
        self::assertStringContainsString('Tampilkan sebagai tabel', $adminHtml);
        self::assertStringContainsString('Mingguan', $adminHtml);
        self::assertStringContainsString('Bulanan', $adminHtml);
        self::assertStringContainsString('Tahunan', $adminHtml);

        // Daftar stok kritis + tombol cepat + Masuk + sebaran + transaksi terbaru + escaping XSS
        self::assertStringContainsString('Toner &lt;85A&gt;', $adminHtml);
        self::assertStringContainsString('href="/barang-masuk/create?barang_id=2"', $adminHtml);
        self::assertStringContainsString('Sebaran Kategori &amp; Kondisi Aset', $adminHtml);
        self::assertStringContainsString('Transaksi Terbaru', $adminHtml);
        self::assertStringContainsString('BM-20261209-0001', $adminHtml);
        self::assertStringContainsString('BM-20261209-0002', $adminHtml);
        self::assertStringContainsString('Dibatalkan', $adminHtml);

        $this->assertCleanDesignAndCsp($adminHtml);

        // 2. Staff Gudang: melihat + Catat Masuk & + Catat Keluar, TIDAK melihat + Tambah Barang
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG, 'Budi Staff');
        $staffRes = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/']));
        self::assertSame(200, $staffRes->statusCode());
        $staffHtml = $staffRes->body();

        self::assertStringContainsString('+ Catat Masuk', $staffHtml);
        self::assertStringContainsString('+ Catat Keluar', $staffHtml);
        self::assertStringNotContainsString('+ Tambah Barang', $staffHtml);
        self::assertStringContainsString('href="/barang-masuk/create?barang_id=2"', $staffHtml);
        $this->assertCleanDesignAndCsp($staffHtml);

        // 3. Pimpinan (Read-Only): hanya Lihat Laporan, TANPA tombol tulis (+ Catat Masuk / Keluar / Tambah Barang / + Masuk)
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN, 'Citra Pimpinan');
        $pimpinanRes = $this->app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/dashboard']));
        self::assertSame(200, $pimpinanRes->statusCode());
        $pimpinanHtml = $pimpinanRes->body();

        self::assertStringContainsString('Lihat Laporan', $pimpinanHtml);
        self::assertStringNotContainsString('+ Catat Masuk', $pimpinanHtml);
        self::assertStringNotContainsString('+ Catat Keluar', $pimpinanHtml);
        self::assertStringNotContainsString('+ Tambah Barang', $pimpinanHtml);
        self::assertStringNotContainsString('/barang-masuk/create', $pimpinanHtml);
        self::assertStringNotContainsString('/barang-keluar/create', $pimpinanHtml);
        $this->assertCleanDesignAndCsp($pimpinanHtml);
    }

    public function testLaporanFiveTabsRenderDataPreserveFiltersAndEnforceRbacVisibility(): void
    {
        // Staff Gudang: hanya melihat 2 tab operasional + Cetak Laporan (tanpa tab manajerial & tanpa Ekspor CSV)
        $this->actAs($this->staffId, AuthConfig::ROLE_STAFF_GUDANG, 'Budi Staff');
        $staffMutasi = $this->app->run(new Request(
            query: ['jenis_mutasi' => 'masuk', 'kategori_id' => (string) $this->katAtkId],
            server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/laporan/mutasi?jenis_mutasi=masuk&kategori_id=' . $this->katAtkId,
            ]
        ));
        self::assertSame(200, $staffMutasi->statusCode());
        $staffHtml = $staffMutasi->body();

        self::assertStringContainsString('Riwayat Mutasi', $staffHtml);
        self::assertStringContainsString('Posisi Stok &amp; Kritis', $staffHtml);
        self::assertStringNotContainsString('Rekap Barang Masuk', $staffHtml);
        self::assertStringNotContainsString('Rekap Barang Keluar', $staffHtml);
        self::assertStringNotContainsString('Daftar &amp; Kondisi Aset', $staffHtml);
        self::assertStringNotContainsString('Ekspor CSV', $staffHtml);
        self::assertStringContainsString('Cetak Laporan', $staffHtml);
        self::assertStringContainsString('BM-20261209-0001', $staffHtml);
        self::assertStringNotContainsString('BK-20261209-0001', $staffHtml);
        // Pastikan parameter filter terbawa ke URL Cetak Laporan
        self::assertStringContainsString('jenis_mutasi=masuk', $staffHtml);
        self::assertStringContainsString('kategori_id=' . $this->katAtkId, $staffHtml);
        $this->assertCleanDesignAndCsp($staffHtml);

        // Pimpinan: melihat seluruh 5 tab + Ekspor CSV + Cetak Laporan
        $this->actAs($this->pimpinanId, AuthConfig::ROLE_PIMPINAN, 'Citra Pimpinan');

        // Tab 2: Posisi Stok dengan preset hanya_kritis=1
        $stokRes = $this->app->run(new Request(
            query: ['hanya_kritis' => '1', 'kategori_id' => (string) $this->katAtkId],
            server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/laporan/stok?hanya_kritis=1&kategori_id=' . $this->katAtkId,
            ]
        ));
        self::assertSame(200, $stokRes->statusCode());
        $stokHtml = $stokRes->body();
        self::assertStringContainsString('Rekap Barang Masuk', $stokHtml);
        self::assertStringContainsString('Rekap Barang Keluar', $stokHtml);
        self::assertStringContainsString('Daftar &amp; Kondisi Aset', $stokHtml);
        self::assertStringContainsString('Ekspor CSV', $stokHtml);
        self::assertStringContainsString('Cetak Laporan', $stokHtml);
        self::assertStringContainsString('Hanya Stok Menipis &amp; Habis', $stokHtml);
        self::assertStringContainsString('Toner &lt;85A&gt;', $stokHtml);
        self::assertStringNotContainsString('Laptop Dell Latitude', $stokHtml);
        self::assertStringContainsString('/laporan/export?tab=stok&amp;kategori_id=' . $this->katAtkId . '&amp;hanya_kritis=1', $stokHtml);
        self::assertStringContainsString('/laporan/print?tab=stok&amp;kategori_id=' . $this->katAtkId . '&amp;hanya_kritis=1', $stokHtml);
        $this->assertCleanDesignAndCsp($stokHtml);

        // Tab 3: Rekap Barang Masuk
        $masukRes = $this->app->run(new Request(
            query: ['kategori_id' => (string) $this->katElId],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/masuk?kategori_id=' . $this->katElId]
        ));
        self::assertSame(200, $masukRes->statusCode());
        $masukHtml = $masukRes->body();
        self::assertStringContainsString('Laporan Rekapitulasi Barang Masuk', $masukHtml);
        self::assertStringContainsString('Laptop Dell Latitude', $masukHtml);
        self::assertStringNotContainsString('Kertas A4 80gr', $masukHtml);
        $this->assertCleanDesignAndCsp($masukHtml);

        // Tab 4: Rekap Barang Keluar
        $keluarRes = $this->app->run(new Request(
            query: ['penerima' => 'keuangan'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/keluar?penerima=keuangan']
        ));
        self::assertSame(200, $keluarRes->statusCode());
        $keluarHtml = $keluarRes->body();
        self::assertStringContainsString('Laporan Rekapitulasi Barang Keluar', $keluarHtml);
        self::assertStringContainsString('Divisi Keuangan', $keluarHtml);
        self::assertStringContainsString('BK-20261209-0001', $keluarHtml);
        $this->assertCleanDesignAndCsp($keluarHtml);

        // Tab 5: Daftar & Kondisi Aset
        $asetRes = $this->app->run(new Request(
            query: ['kondisi' => 'rusak_ringan'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/aset?kondisi=rusak_ringan']
        ));
        self::assertSame(200, $asetRes->statusCode());
        $asetHtml = $asetRes->body();
        self::assertStringContainsString('Laporan Daftar &amp; Kondisi Aset', $asetHtml);
        self::assertStringContainsString('Proyektor Epson', $asetHtml);
        self::assertStringNotContainsString('Laptop Dell Latitude', $asetHtml);
        $this->assertCleanDesignAndCsp($asetHtml);
    }

    public function testLaporanPrintRendersCleanLayoutWithActiveFiltersAndEmptyState(): void
    {
        $this->actAs($this->adminId, AuthConfig::ROLE_ADMIN, 'Andi Admin');

        $printRes = $this->app->run(new Request(
            query: ['tab' => 'stok', 'hanya_kritis' => '1', 'kategori_id' => (string) $this->katAtkId],
            server: [
                'REQUEST_METHOD' => 'GET',
                'REQUEST_URI' => '/laporan/print?tab=stok&hanya_kritis=1&kategori_id=' . $this->katAtkId,
            ]
        ));
        self::assertSame(200, $printRes->statusCode());
        $printHtml = $printRes->body();

        self::assertStringNotContainsString('id="app-sidebar"', $printHtml);
        self::assertStringContainsString('Laporan Posisi Stok &amp; Kritis', $printHtml);
        self::assertStringContainsString('Andi Admin', $printHtml);
        self::assertStringContainsString('Alat Tulis Kantor', $printHtml);
        self::assertStringContainsString('Hanya Stok Menipis &amp; Habis', $printHtml);
        self::assertStringContainsString('Toner &lt;85A&gt;', $printHtml);
        self::assertStringContainsString('href="/laporan/stok?', $printHtml);
        $this->assertCleanDesignAndCsp($printHtml);

        // Empty state filter tidak cocok pada laporan mutasi
        $emptyRes = $this->app->run(new Request(
            query: ['search' => 'SKU-TIDAK-ADA-999'],
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/laporan/mutasi?search=SKU-TIDAK-ADA-999']
        ));
        self::assertSame(200, $emptyRes->statusCode());
        self::assertStringContainsString('Tidak ada mutasi yang cocok', $emptyRes->body());
        self::assertStringContainsString('Reset Semua Filter', $emptyRes->body());
    }

    private function assertCleanDesignAndCsp(string $html): void
    {
        foreach (['Vault', 'Look For Pro', 'AI Restock', 'Shipment', 'Customers', 'Store', '<script>', 'onclick=', 'onchange=', 'onsubmit=', 'style="'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }

    private function actAs(int $userId, string $roleKode, string $nama): void
    {
        $this->session->setAuth([
            'user_id' => $userId,
            'role_kode' => $roleKode,
            'nama_lengkap' => $nama,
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
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (1, 'Andi Admin', 'admin', 'admin@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->adminId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (2, 'Budi Staff', 'staff', 'staff@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->staffId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (3, 'Citra Pimpinan', 'pimpinan', 'pimpinan@local', '{$hash}', 1, '{$now}', '{$now}')");
        $this->pimpinanId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ATK', 'Alat Tulis Kantor', 1, '{$now}', '{$now}')");
        $this->katAtkId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ELK', 'Elektronik', 1, '{$now}', '{$now}')");
        $this->katElId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-01', 'Gudang Utama', 1, '{$now}', '{$now}')");
        $lokId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Mitra Abadi', 1, '{$now}', '{$now}')");
        $supId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO barang (id, kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, harga_satuan, is_active, created_at, updated_at) VALUES
            (1, {$this->katAtkId}, {$lokId}, 'BRG-ATK-001', 'Kertas A4 80gr', 'habis_pakai', 'rim', 4, 10, 'baik', 55000, 1, '{$now}', '{$now}'),
            (2, {$this->katAtkId}, {$lokId}, 'BRG-ATK-002', 'Toner <85A>', 'habis_pakai', 'pcs', 0, 5, 'baik', 120000, 1, '{$now}', '{$now}'),
            (3, {$this->katElId}, {$lokId}, 'BRG-ELK-001', 'Laptop Dell Latitude', 'aset', 'unit', 12, 3, 'baik', 15000000, 1, '{$now}', '{$now}'),
            (4, {$this->katElId}, {$lokId}, 'BRG-ELK-002', 'Proyektor Epson', 'aset', 'unit', 2, 2, 'rusak_ringan', 7000000, 1, '{$now}', '{$now}')");

        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi, status, created_at, updated_at) VALUES
            (1, 'BM-20261209-0001', '2026-12-09', {$supId}, {$this->adminId}, 'SJ-01', 'selesai', '{$now}', '{$now}'),
            (2, 'BM-20261209-0002', '2026-12-09', {$supId}, {$this->adminId}, 'SJ-02', 'dibatalkan', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES
            (1, 1, 10, 55000, '{$now}'),
            (1, 3, 5, 15000000, '{$now}'),
            (2, 2, 50, 120000, '{$now}')");

        $this->pdo->exec("INSERT INTO barang_keluar (id, kode_transaksi, tanggal_keluar, user_id, penerima, status, created_at, updated_at) VALUES
            (1, 'BK-20261209-0001', '2026-12-09', {$this->staffId}, 'Divisi Keuangan', 'selesai', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, created_at) VALUES
            (1, 1, 6, '{$now}')");
    }
}
