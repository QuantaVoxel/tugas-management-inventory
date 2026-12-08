<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Database;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\Database\DatabaseConnection;
use Venom\AldoInventoryManagement\Database\Seeds\AdminUserSeeder;
use Venom\AldoInventoryManagement\Database\Seeds\DemoDataSeeder;
use Venom\AldoInventoryManagement\Database\Seeds\MasterDataSeeder;
use Venom\AldoInventoryManagement\Database\Seeds\RoleSeeder;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LaporanRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;
use Venom\AldoInventoryManagement\Services\DashboardService;
use Venom\AldoInventoryManagement\Services\LaporanService;

require_once dirname(__DIR__, 3) . '/database/seeds/RoleSeeder.php';
require_once dirname(__DIR__, 3) . '/database/seeds/AdminUserSeeder.php';
require_once dirname(__DIR__, 3) . '/database/seeds/MasterDataSeeder.php';
require_once dirname(__DIR__, 3) . '/database/seeds/DemoDataSeeder.php';

/**
 * Pengujian Seeder Demo Lengkap 10 Tabel: kelengkapan data, constraint CHECK/UNIQUE,
 * konsistensi matematis stok, integrasi Dashboard/Laporan, dan idempotensi 100%.
 */
final class DemoDataSeederTest extends TestCase
{
    private PDO $pdo;
    private DatabaseConnection $connection;
    private DateTimeImmutable $referenceDate;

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
        $this->pdo->exec('PRAGMA foreign_keys = ON');

        // Emulasikan MySQL DATE_FORMAT di SQLite agar DashboardService::buildTrendSeries dapat diuji in-memory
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

        $this->createTenTablesSchema();

        $dbConfig = new DatabaseConfig(
            driver: DatabaseConfig::DRIVER_MYSQL,
            host: '127.0.0.1',
            port: 3306,
            database: 'test_inventory',
            username: 'root',
            password: '',
            charset: 'utf8mb4',
        );

        $this->connection = new DatabaseConnection($dbConfig, 'Asia/Jakarta', $this->pdo);
        $this->referenceDate = new DateTimeImmutable('2026-12-09 10:00:00', new DateTimeZone('Asia/Jakarta'));
    }

    public function testDemoSeedChainPopulatesAllTenTablesConsistentlyAndIsIdempotent(): void
    {
        $env = [
            'SEED_ADMIN_PASSWORD' => 'AdminPass#2026',
            'SEED_DEMO_PASSWORD' => 'DemoPass#2026',
        ];

        // Run 1: jalankan rantai lengkap Role -> AdminUser -> MasterData -> DemoData
        $roleStats1 = (new RoleSeeder($this->connection))->run();
        $adminStats1 = (new AdminUserSeeder($this->connection, $env))->run();
        $masterStats1 = (new MasterDataSeeder($this->connection))->run();
        $demoStats1 = (new DemoDataSeeder($this->connection, $env))->run($this->referenceDate);

        self::assertSame(['inserted' => 3, 'skipped' => 0], $roleStats1);
        self::assertSame(['inserted' => 3, 'skipped' => 0], $adminStats1);
        self::assertSame(4, $masterStats1['kategori_barang']['inserted']);
        self::assertSame(4, $masterStats1['lokasi']['inserted']);
        self::assertSame(3, $masterStats1['pemasok']['inserted']);
        self::assertSame(6, $masterStats1['barang']['inserted']);

        self::assertSame(3, $demoStats1['users']['inserted']);
        self::assertSame(3, $demoStats1['kategori_barang']['inserted']);
        self::assertSame(3, $demoStats1['lokasi']['inserted']);
        self::assertSame(3, $demoStats1['pemasok']['inserted']);
        self::assertSame(12, $demoStats1['barang']['inserted']);
        self::assertSame(12, $demoStats1['barang_masuk']['inserted']);
        self::assertGreaterThanOrEqual(24, $demoStats1['detail_barang_masuk']['inserted']);
        self::assertSame(12, $demoStats1['barang_keluar']['inserted']);
        self::assertGreaterThanOrEqual(24, $demoStats1['detail_barang_keluar']['inserted']);

        // Pastikan seluruh 10 tabel inti terisi
        $expectedMinimumCounts = [
            'roles' => 3,
            'users' => 6,
            'kategori_barang' => 7,
            'lokasi' => 7,
            'pemasok' => 6,
            'barang' => 18,
            'barang_masuk' => 12,
            'detail_barang_masuk' => 30,
            'barang_keluar' => 12,
            'detail_barang_keluar' => 30,
        ];

        foreach ($expectedMinimumCounts as $table => $minCount) {
            $count = (int) $this->pdo->query("SELECT COUNT(*) FROM {$table}")->fetchColumn();
            self::assertGreaterThanOrEqual($minCount, $count, "Tabel {$table} kurang baris.");
        }

        // Cek password di-hash dengan benar & tidak ada plaintext
        $userRow = $this->pdo->query("SELECT password_hash, is_active FROM users WHERE username = 'staff_gudang2'")->fetch();
        self::assertIsArray($userRow);
        self::assertTrue(password_verify('DemoPass#2026', (string) $userRow['password_hash']));
        self::assertSame(1, (int) $userRow['is_active']);

        // Cek keberadaan entitas nonaktif di users & seluruh master
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM users WHERE is_active = 0')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM kategori_barang WHERE is_active = 0')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM lokasi WHERE is_active = 0')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM pemasok WHERE is_active = 0')->fetchColumn());
        self::assertSame(1, (int) $this->pdo->query('SELECT COUNT(*) FROM barang WHERE is_active = 0')->fetchColumn());

        // Cek cakupan jenis_barang & seluruh 4 kondisi barang
        $jenisList = $this->pdo->query('SELECT DISTINCT jenis_barang FROM barang ORDER BY jenis_barang')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame([Barang::JENIS_ASET, Barang::JENIS_HABIS_PAKAI], $jenisList);

        $kondisiList = $this->pdo->query('SELECT DISTINCT kondisi FROM barang ORDER BY kondisi')->fetchAll(PDO::FETCH_COLUMN);
        self::assertSame(
            [
                Barang::KONDISI_BAIK,
                Barang::KONDISI_DALAM_PERBAIKAN,
                Barang::KONDISI_RUSAK_BERAT,
                Barang::KONDISI_RUSAK_RINGAN,
            ],
            $kondisiList
        );

        // Cek transaksi dibatalkan memiliki audit metadata lengkap
        $voidMasuk = $this->pdo->query(
            "SELECT dibatalkan_oleh, dibatalkan_pada, alasan_batal FROM barang_masuk WHERE status = 'dibatalkan'"
        )->fetchAll();
        self::assertCount(1, $voidMasuk);
        self::assertNotNull($voidMasuk[0]['dibatalkan_oleh']);
        self::assertNotNull($voidMasuk[0]['dibatalkan_pada']);
        self::assertNotEmpty($voidMasuk[0]['alasan_batal']);

        $voidKeluar = $this->pdo->query(
            "SELECT dibatalkan_oleh, dibatalkan_pada, alasan_batal FROM barang_keluar WHERE status = 'dibatalkan'"
        )->fetchAll();
        self::assertCount(1, $voidKeluar);
        self::assertNotNull($voidKeluar[0]['dibatalkan_oleh']);
        self::assertNotNull($voidKeluar[0]['dibatalkan_pada']);
        self::assertNotEmpty($voidKeluar[0]['alasan_batal']);

        // Cek konsistensi matematis stok untuk seluruh item demo (stok === masuk_selesai - keluar_selesai && >= 0)
        $stockAuditRows = $this->pdo->query(
            "SELECT b.kode_barang, b.stok,
                    COALESCE(m.total_in, 0) AS masuk_selesai,
                    COALESCE(k.total_out, 0) AS keluar_selesai
             FROM barang b
             LEFT JOIN (
                 SELECT dm.barang_id, SUM(dm.jumlah) AS total_in
                 FROM detail_barang_masuk dm
                 INNER JOIN barang_masuk bm ON bm.id = dm.barang_masuk_id
                 WHERE bm.status = 'selesai'
                 GROUP BY dm.barang_id
             ) m ON m.barang_id = b.id
             LEFT JOIN (
                 SELECT dk.barang_id, SUM(dk.jumlah) AS total_out
                 FROM detail_barang_keluar dk
                 INNER JOIN barang_keluar bk ON bk.id = dk.barang_keluar_id
                 WHERE bk.status = 'selesai'
                 GROUP BY dk.barang_id
             ) k ON k.barang_id = b.id
             ORDER BY b.id ASC"
        )->fetchAll();

        $stockSnapshotBeforeRerun = [];
        foreach ($stockAuditRows as $row) {
            $kode = (string) $row['kode_barang'];
            $stok = (int) $row['stok'];
            $stockSnapshotBeforeRerun[$kode] = $stok;
            self::assertGreaterThanOrEqual(0, $stok, "Stok negatif ditemukan pada {$kode}");

            $masuk = (int) $row['masuk_selesai'];
            $keluar = (int) $row['keluar_selesai'];
            if ($masuk > 0 || $keluar > 0) {
                self::assertSame(
                    $masuk - $keluar,
                    $stok,
                    "Ketidakcocokan stok matematis pada item demo {$kode}"
                );
            }
        }

        // Run 2 (di hari yang sama maupun hari berikutnya): harus 100% idempoten (inserted=0)
        $roleStats2 = (new RoleSeeder($this->connection))->run();
        $adminStats2 = (new AdminUserSeeder($this->connection, []))->run();
        $masterStats2 = (new MasterDataSeeder($this->connection))->run();
        $demoStats2 = (new DemoDataSeeder($this->connection, []))->run($this->referenceDate->modify('+1 day'));

        self::assertSame(['inserted' => 0, 'skipped' => 3], $roleStats2);
        self::assertSame(['inserted' => 0, 'skipped' => 3], $adminStats2);

        foreach ($masterStats2 as $table => $stats) {
            self::assertSame(0, $stats['inserted'], "MasterDataSeeder:{$table} tidak idempoten.");
        }

        foreach ($demoStats2 as $table => $stats) {
            self::assertSame(0, $stats['inserted'], "DemoDataSeeder:{$table} tidak idempoten.");
        }

        // Pastikan stok tidak berubah ganda setelah Run 2
        $stockSnapshotAfterRerun = [];
        foreach ($this->pdo->query('SELECT kode_barang, stok FROM barang ORDER BY id ASC')->fetchAll() as $row) {
            $stockSnapshotAfterRerun[(string) $row['kode_barang']] = (int) $row['stok'];
        }
        self::assertSame($stockSnapshotBeforeRerun, $stockSnapshotAfterRerun);
    }

    public function testDemoDataFeedsDashboardKpisTrendsAndFiveReportTabs(): void
    {
        $env = [
            'SEED_ADMIN_PASSWORD' => 'AdminPass#2026',
            'SEED_DEMO_PASSWORD' => 'DemoPass#2026',
        ];

        (new RoleSeeder($this->connection))->run();
        (new AdminUserSeeder($this->connection, $env))->run();
        (new MasterDataSeeder($this->connection))->run();
        (new DemoDataSeeder($this->connection, $env))->run($this->referenceDate);

        $appConfig = new AppConfig(timezone: 'Asia/Jakarta');
        $dialect = $this->connection->dialect();
        $laporanRepo = new LaporanRepository($this->pdo, $dialect, $appConfig);
        $katRepo = new KategoriBarangRepository($this->pdo, $dialect, $appConfig);
        $lokRepo = new LokasiRepository($this->pdo, $dialect, $appConfig);
        $pemRepo = new PemasokRepository($this->pdo, $dialect, $appConfig);
        $barangRepo = new BarangRepository($this->pdo, $dialect, $appConfig);

        $dashboardService = new DashboardService($laporanRepo, $katRepo, $appConfig);
        $laporanService = new LaporanService($laporanRepo, $katRepo, $lokRepo, $pemRepo, $barangRepo, $appConfig);

        $bulanan = $dashboardService->getDashboardData(DashboardService::PERIOD_BULANAN, null, 'all', $this->referenceDate);
        self::assertSame(17, $bulanan['kpis']['total_barang']['total_sku']);
        self::assertGreaterThan(0, $bulanan['kpis']['total_stok']['total_unit']);
        self::assertGreaterThan(0, $bulanan['kpis']['masuk_bulan_ini']['total_unit']);
        self::assertGreaterThan(0, $bulanan['kpis']['masuk_bulan_ini']['bulan_lalu_unit']);
        self::assertGreaterThan(0, $bulanan['kpis']['stok_kritis']['habis']);
        self::assertGreaterThan(0, $bulanan['kpis']['stok_kritis']['menipis']);
        self::assertGreaterThan(0, $bulanan['trend']['totals']['masuk_unit']);
        self::assertGreaterThan(0, $bulanan['trend']['totals']['keluar_unit']);
        self::assertNotEmpty($bulanan['criticalItems']);
        self::assertNotEmpty($bulanan['recentTransactions']);

        $mingguan = $dashboardService->getDashboardData(DashboardService::PERIOD_MINGGUAN, null, 'all', $this->referenceDate);
        self::assertGreaterThan(0, $mingguan['trend']['totals']['masuk_unit']);
        self::assertGreaterThan(0, $mingguan['trend']['totals']['keluar_unit']);

        $tahunan = $dashboardService->getDashboardData(DashboardService::PERIOD_TAHUNAN, null, 'all', $this->referenceDate);
        self::assertGreaterThan(0, $tahunan['trend']['totals']['masuk_unit']);
        self::assertGreaterThan(0, $tahunan['trend']['totals']['keluar_unit']);

        // Pastikan seluruh 4 kondisi aset terwakili pada sebaran aset
        foreach ($bulanan['distribution']['by_asset_condition'] as $cond) {
            self::assertGreaterThan(0, $cond['total_sku'], "Kondisi aset {$cond['kondisi']} kosong.");
        }

        // Pastikan laporan 5 tab seluruhnya berisi data
        self::assertGreaterThan(0, $laporanService->getMutasiReport()['total']);
        self::assertSame(17, $laporanService->getStokReport(['status_aktif' => 'aktif'])['total']);
        self::assertGreaterThan(0, $laporanService->getMasukReport()['total']);
        self::assertGreaterThan(0, $laporanService->getKeluarReport()['total']);
        self::assertGreaterThan(0, $laporanService->getAsetReport()['total']);
    }

    public function testDemoSeederThrowsWhenPasswordMissingAndNotInteractiveTty(): void
    {
        (new RoleSeeder($this->connection))->run();
        (new AdminUserSeeder($this->connection, [
            'SEED_ADMIN_PASSWORD' => 'AdminPass#2026',
            'SEED_DEMO_PASSWORD' => 'DemoPass#2026',
        ]))->run();
        (new MasterDataSeeder($this->connection))->run();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('SEED_DEMO_PASSWORD');

        (new DemoDataSeeder($this->connection, ['SEED_DEMO_PASSWORD' => ''], false))->run($this->referenceDate);
    }

    private function createTenTablesSchema(): void
    {
        $this->pdo->exec(
            'CREATE TABLE roles (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_role TEXT NOT NULL UNIQUE,
                nama_role TEXT NOT NULL UNIQUE,
                deskripsi TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                role_id INTEGER NOT NULL,
                nama_lengkap TEXT NOT NULL,
                username TEXT NOT NULL UNIQUE,
                email TEXT NOT NULL UNIQUE,
                password_hash TEXT NOT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                last_login_at TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                FOREIGN KEY (role_id) REFERENCES roles(id) ON DELETE RESTRICT
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE kategori_barang (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_kategori TEXT NOT NULL UNIQUE,
                nama_kategori TEXT NOT NULL UNIQUE,
                deskripsi TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE lokasi (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_lokasi TEXT NOT NULL UNIQUE,
                nama_lokasi TEXT NOT NULL,
                keterangan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            'CREATE TABLE pemasok (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_pemasok TEXT NOT NULL UNIQUE,
                nama_pemasok TEXT NOT NULL,
                kontak_pic TEXT NULL,
                telepon TEXT NULL,
                email TEXT NULL,
                alamat TEXT NULL,
                catatan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
        $this->pdo->exec(
            "CREATE TABLE barang (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kategori_id INTEGER NOT NULL,
                lokasi_id INTEGER NOT NULL,
                kode_barang TEXT NOT NULL UNIQUE,
                nama_barang TEXT NOT NULL,
                jenis_barang TEXT NOT NULL CHECK (jenis_barang IN ('habis_pakai', 'aset')),
                satuan TEXT NOT NULL,
                stok INTEGER NOT NULL DEFAULT 0 CHECK (stok >= 0),
                stok_minimum INTEGER NOT NULL DEFAULT 0 CHECK (stok_minimum >= 0),
                kondisi TEXT NOT NULL DEFAULT 'baik' CHECK (kondisi IN ('baik', 'rusak_ringan', 'rusak_berat', 'dalam_perbaikan')),
                harga_satuan NUMERIC NULL CHECK (harga_satuan IS NULL OR harga_satuan >= 0),
                keterangan TEXT NULL,
                is_active INTEGER NOT NULL DEFAULT 1,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                FOREIGN KEY (kategori_id) REFERENCES kategori_barang(id) ON DELETE RESTRICT,
                FOREIGN KEY (lokasi_id) REFERENCES lokasi(id) ON DELETE RESTRICT
            )"
        );
        $this->pdo->exec(
            "CREATE TABLE barang_masuk (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_transaksi TEXT NOT NULL UNIQUE,
                tanggal_masuk TEXT NOT NULL,
                pemasok_id INTEGER NOT NULL,
                user_id INTEGER NOT NULL,
                no_referensi TEXT NULL,
                status TEXT NOT NULL DEFAULT 'selesai' CHECK (status IN ('selesai', 'dibatalkan')),
                catatan TEXT NULL,
                dibatalkan_oleh INTEGER NULL,
                dibatalkan_pada TEXT NULL,
                alasan_batal TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                CHECK (status = 'selesai' OR (dibatalkan_oleh IS NOT NULL AND dibatalkan_pada IS NOT NULL AND alasan_batal IS NOT NULL)),
                FOREIGN KEY (pemasok_id) REFERENCES pemasok(id) ON DELETE RESTRICT,
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id) ON DELETE RESTRICT
            )"
        );
        $this->pdo->exec(
            'CREATE TABLE detail_barang_masuk (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                barang_masuk_id INTEGER NOT NULL,
                barang_id INTEGER NOT NULL,
                jumlah INTEGER NOT NULL CHECK (jumlah >= 1),
                harga_satuan NUMERIC NULL CHECK (harga_satuan IS NULL OR harga_satuan >= 0),
                keterangan TEXT NULL,
                created_at TEXT NOT NULL,
                UNIQUE (barang_masuk_id, barang_id),
                FOREIGN KEY (barang_masuk_id) REFERENCES barang_masuk(id) ON DELETE RESTRICT,
                FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE RESTRICT
            )'
        );
        $this->pdo->exec(
            "CREATE TABLE barang_keluar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kode_transaksi TEXT NOT NULL UNIQUE,
                tanggal_keluar TEXT NOT NULL,
                user_id INTEGER NOT NULL,
                penerima TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT 'selesai' CHECK (status IN ('selesai', 'dibatalkan')),
                catatan TEXT NULL,
                dibatalkan_oleh INTEGER NULL,
                dibatalkan_pada TEXT NULL,
                alasan_batal TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL,
                CHECK (status = 'selesai' OR (dibatalkan_oleh IS NOT NULL AND dibatalkan_pada IS NOT NULL AND alasan_batal IS NOT NULL)),
                FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
                FOREIGN KEY (dibatalkan_oleh) REFERENCES users(id) ON DELETE RESTRICT
            )"
        );
        $this->pdo->exec(
            'CREATE TABLE detail_barang_keluar (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                barang_keluar_id INTEGER NOT NULL,
                barang_id INTEGER NOT NULL,
                jumlah INTEGER NOT NULL CHECK (jumlah >= 1),
                keterangan TEXT NULL,
                created_at TEXT NOT NULL,
                UNIQUE (barang_keluar_id, barang_id),
                FOREIGN KEY (barang_keluar_id) REFERENCES barang_keluar(id) ON DELETE RESTRICT,
                FOREIGN KEY (barang_id) REFERENCES barang(id) ON DELETE RESTRICT
            )'
        );
    }
}
