<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use DateTimeImmutable;
use DateTimeZone;
use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Repositories\BarangRepository;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LaporanRepository;
use Venom\AldoInventoryManagement\Repositories\LokasiRepository;
use Venom\AldoInventoryManagement\Repositories\PemasokRepository;
use Venom\AldoInventoryManagement\Services\DashboardService;
use Venom\AldoInventoryManagement\Services\LaporanService;

/**
 * Pengujian unit DashboardService, LaporanService, dan query agregasi LaporanRepository (M2 & M9).
 */
final class DashboardAndLaporanServiceTest extends TestCase
{
    private PDO $pdo;
    private DashboardService $dashboardService;
    private LaporanService $laporanService;

    private int $katAtkId;
    private int $katElId;
    private int $lokGudangId;
    private int $lokItId;
    private int $sup1Id;
    private int $sup2Id;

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

        // Emulasikan MySQL DATE_FORMAT di SQLite agar query MysqlDialect berjalan pada unit test in-memory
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

        $dialect = new MysqlDialect();
        $appConfig = new AppConfig(timezone: 'Asia/Jakarta');

        $laporanRepo = new LaporanRepository($this->pdo, $dialect, $appConfig);
        $kategoriRepo = new KategoriBarangRepository($this->pdo, $dialect, $appConfig);
        $lokasiRepo = new LokasiRepository($this->pdo, $dialect, $appConfig);
        $pemasokRepo = new PemasokRepository($this->pdo, $dialect, $appConfig);
        $barangRepo = new BarangRepository($this->pdo, $dialect, $appConfig);

        $this->dashboardService = new DashboardService($laporanRepo, $kategoriRepo, $appConfig);
        $this->laporanService = new LaporanService(
            $laporanRepo,
            $kategoriRepo,
            $lokasiRepo,
            $pemasokRepo,
            $barangRepo,
            $appConfig
        );
    }

    public function testDashboardKpisExcludeVoidedAndInactiveItems(): void
    {
        $refDate = new DateTimeImmutable('2026-12-09', new DateTimeZone('Asia/Jakarta'));
        $data = $this->dashboardService->getDashboardData('bulanan', null, 'all', $refDate);

        $kpis = $data['kpis'];

        // Barang aktif: 4 SKU (2 habis_pakai + 2 aset). Item nonaktif tidak dihitung.
        self::assertSame(4, $kpis['total_barang']['total_sku']);
        self::assertSame(2, $kpis['total_barang']['habis_pakai']);
        self::assertSame(2, $kpis['total_barang']['aset']);

        // Total stok aktif = 0 + 4 + 12 + 2 = 18; Lokasi aktif = 2 (1 lokasi nonaktif diabaikan)
        self::assertSame(18, $kpis['total_stok']['total_unit']);
        self::assertSame(2, $kpis['total_stok']['lokasi_aktif']);

        // Barang masuk bulan Dec 2026 (hanya status='selesai'): 15 + 10 = 25 unit (void 50 unit DIABAIKAN!)
        // Bulan lalu Nov 2026 (status='selesai'): 20 unit -> delta +5 (+25.0%)
        self::assertSame(25, $kpis['masuk_bulan_ini']['total_unit']);
        self::assertSame(2, $kpis['masuk_bulan_ini']['total_transaksi']);
        self::assertSame(20, $kpis['masuk_bulan_ini']['bulan_lalu_unit']);
        self::assertSame(5, $kpis['masuk_bulan_ini']['delta_unit']);
        self::assertSame(25.0, $kpis['masuk_bulan_ini']['delta_percent']);

        // Barang keluar bulan Dec 2026 (status='selesai'): 6 unit (void 10 unit DIABAIKAN!)
        self::assertSame(6, $kpis['masuk_bulan_ini']['keluar_bulan_ini_unit']);
        self::assertSame(1, $kpis['masuk_bulan_ini']['keluar_bulan_ini_transaksi']);

        // Stok kritis (aktif & stok <= stok_minimum):
        // Toner (0/5 -> habis), Kertas (4/10 -> menipis), Proyektor (2/2 -> menipis). Laptop (12/3 -> aman).
        self::assertSame(3, $kpis['stok_kritis']['total_kritis']);
        self::assertSame(1, $kpis['stok_kritis']['habis']);
        self::assertSame(2, $kpis['stok_kritis']['menipis']);
        self::assertSame(1, $kpis['stok_kritis']['aman']);
        self::assertSame(3, $data['criticalStockCount']);
    }

    public function testCriticalItemsOrderingAndRecentTransactionsIncludeAuditStatuses(): void
    {
        $refDate = new DateTimeImmutable('2026-12-09', new DateTimeZone('Asia/Jakarta'));
        $data = $this->dashboardService->getDashboardData('bulanan', null, 'all', $refDate);

        // Critical items: Toner (stok=0) paling atas, lalu Kertas (4/10 = 0.4), lalu Proyektor (2/2 = 1.0)
        $critical = $data['criticalItems'];
        self::assertCount(3, $critical);
        self::assertSame('BRG-ATK-002', $critical[0]['kode_barang']);
        self::assertSame('habis', $critical[0]['status_stok']);
        self::assertSame('BRG-ATK-001', $critical[1]['kode_barang']);
        self::assertSame('menipis', $critical[1]['status_stok']);
        self::assertSame('BRG-ELK-002', $critical[2]['kode_barang']);
        self::assertSame('menipis', $critical[2]['status_stok']);

        // Recent transactions menampilkan selesai DAN dibatalkan
        $recent = $data['recentTransactions'];
        self::assertCount(6, $recent);
        $statuses = array_column($recent, 'status');
        self::assertContains('selesai', $statuses);
        self::assertContains('dibatalkan', $statuses);

        // Distribusi kategori dan kondisi aset
        $byCat = $data['distribution']['by_category'];
        self::assertCount(2, $byCat);
        $byCond = $data['distribution']['by_asset_condition'];
        self::assertCount(4, $byCond);
    }

    public function testTrendSeriesSupportsPeriodsAndCategoryFilterWithoutVoidedData(): void
    {
        $refDate = new DateTimeImmutable('2026-12-09', new DateTimeZone('Asia/Jakarta'));

        // Bulanan semua kategori
        $monthly = $this->dashboardService->getDashboardData('bulanan', null, 'all', $refDate);
        self::assertSame('bulanan', $monthly['trend']['period']);
        self::assertCount(6, $monthly['trend']['series']);
        self::assertSame(45, $monthly['trend']['totals']['masuk_unit']); // 20 (Nov) + 25 (Dec)
        self::assertSame(6, $monthly['trend']['totals']['keluar_unit']);

        // Filter khusus kategori Elektronik: hanya masuk 10 unit (Dec), keluar 0
        $monthlyEl = $this->dashboardService->getDashboardData('bulanan', $this->katElId, 'all', $refDate);
        self::assertSame(10, $monthlyEl['trend']['totals']['masuk_unit']);
        self::assertSame(0, $monthlyEl['trend']['totals']['keluar_unit']);

        // Mingguan (8 minggu terakhir mencakup Nov 15 & Dec 08-09) & Tahunan juga menghasilkan seri yang valid
        $weekly = $this->dashboardService->getDashboardData('mingguan', null, 'all', $refDate);
        self::assertSame('week', $weekly['trend']['granularity']);
        self::assertCount(8, $weekly['trend']['series']);
        self::assertSame(45, $weekly['trend']['totals']['masuk_unit']);
        $lastWeek = $weekly['trend']['series'][7];
        self::assertSame(25, $lastWeek['masuk_unit']);
        self::assertSame(6, $lastWeek['keluar_unit']);

        $yearly = $this->dashboardService->getDashboardData('tahunan', null, 'all', $refDate);
        self::assertSame('year', $yearly['trend']['granularity']);
        self::assertCount(5, $yearly['trend']['series']);
        self::assertSame(45, $yearly['trend']['totals']['masuk_unit']);
    }

    public function testLaporanFiveTabsFiltersAndCsvFormulaSanitization(): void
    {
        // 1. Tab Mutasi dengan filter jenis_mutasi=masuk & tanggal
        $mutasi = $this->laporanService->getMutasiReport([
            'tanggal_dari' => '2026-12-01',
            'tanggal_sampai' => '2026-12-31',
            'jenis_mutasi' => 'masuk',
            'status' => 'selesai',
        ]);
        self::assertSame(2, $mutasi['total']);
        self::assertSame(25, $mutasi['summary']['total_masuk_unit']);
        self::assertSame(0, $mutasi['summary']['total_keluar_unit']);

        // 2. Tab Stok dengan preset hanya_kritis=1
        $stokKritis = $this->laporanService->getStokReport(['hanya_kritis' => '1']);
        self::assertSame(3, $stokKritis['total']);
        self::assertSame(6, $stokKritis['summary']['total_unit']); // 0 + 4 + 2

        // 3. Tab Masuk filter pemasok 2 (only Dec 2026 Electronics 10 x 5000000 = 50000000)
        $masukSup2 = $this->laporanService->getMasukReport(['pemasok_id' => (string) $this->sup2Id]);
        self::assertSame(1, $masukSup2['total']);
        self::assertSame(10, $masukSup2['summary']['total_qty']);
        self::assertSame('50000000.00', $masukSup2['summary']['total_nilai']);

        // 4. Tab Keluar filter penerima
        $keluar = $this->laporanService->getKeluarReport(['penerima' => 'keuangan']);
        self::assertSame(1, $keluar['total']);
        self::assertSame(6, $keluar['summary']['total_qty']);

        // 5. Tab Aset filter kondisi=rusak_ringan
        $asetRusak = $this->laporanService->getAsetReport(['kondisi' => 'rusak_ringan']);
        self::assertSame(1, $asetRusak['total']);
        self::assertSame('BRG-ELK-002', $asetRusak['items'][0]['kode_barang']);

        // 6. Ekspor CSV Tab Aset + verifikasi formula injection di kolom keterangan
        $csvData = $this->laporanService->buildCsvExport('aset', ['kondisi' => 'rusak_ringan']);
        $response = Response::csvDownload($csvData['filename'], $csvData['headers'], $csvData['rows']);

        self::assertStringStartsWith(Response::UTF8_BOM, $response->body());
        self::assertStringContainsString("'=CMD|' /C calc'!A0", $response->body());
        self::assertStringNotContainsString('Laptop Dell', $response->body());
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
        $this->pdo->exec("INSERT INTO roles (id, kode_role, nama_role, created_at, updated_at) VALUES (1, 'admin', 'Admin', '{$now}', '{$now}')");
        $this->pdo->exec("INSERT INTO users (id, role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (1, 1, 'Admin Utama', 'admin', 'admin@local', 'hash', 1, '{$now}', '{$now}')");

        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ATK', 'Alat Tulis Kantor', 1, '{$now}', '{$now}')");
        $this->katAtkId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO kategori_barang (kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES ('KAT-ELK', 'Elektronik', 1, '{$now}', '{$now}')");
        $this->katElId = (int) $this->pdo->lastInsertId();

        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-A', 'Gudang Utama', 1, '{$now}', '{$now}')");
        $this->lokGudangId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('R-IT', 'Ruang IT', 1, '{$now}', '{$now}')");
        $this->lokItId = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO lokasi (kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES ('GDG-OLD', 'Gudang Lama', 0, '{$now}', '{$now}')");

        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-01', 'PT Kertas Jaya', 1, '{$now}', '{$now}')");
        $this->sup1Id = (int) $this->pdo->lastInsertId();
        $this->pdo->exec("INSERT INTO pemasok (kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES ('SUP-02', 'CV Tech Mandiri', 1, '{$now}', '{$now}')");
        $this->sup2Id = (int) $this->pdo->lastInsertId();

        // 4 Barang aktif + 1 Barang nonaktif
        $this->pdo->exec("INSERT INTO barang (kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, harga_satuan, keterangan, is_active, created_at, updated_at) VALUES
            ({$this->katAtkId}, {$this->lokGudangId}, 'BRG-ATK-001', 'Kertas A4 80gr', 'habis_pakai', 'rim', 4, 10, 'baik', 55000, 'Stok menipis', 1, '{$now}', '{$now}'),
            ({$this->katAtkId}, {$this->lokGudangId}, 'BRG-ATK-002', 'Toner Printer HP 85A', 'habis_pakai', 'pcs', 0, 5, 'baik', 120000, 'Stok habis', 1, '{$now}', '{$now}'),
            ({$this->katElId}, {$this->lokItId}, 'BRG-ELK-001', 'Laptop Dell Latitude', 'aset', 'unit', 12, 3, 'baik', 15000000, 'Unit aman', 1, '{$now}', '{$now}'),
            ({$this->katElId}, {$this->lokItId}, 'BRG-ELK-002', 'Proyektor Epson', 'aset', 'unit', 2, 2, 'rusak_ringan', 7000000, '=CMD|'' /C calc''!A0', 1, '{$now}', '{$now}'),
            ({$this->katAtkId}, {$this->lokGudangId}, 'BRG-OLD-999', 'Barang Arsip', 'habis_pakai', 'pcs', 99, 10, 'baik', 1000, 'Nonaktif', 0, '{$now}', '{$now}')");

        // Transaksi Masuk:
        // 1. Nov 2026 selesai (+20 Kertas A4)
        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi, status, created_at, updated_at) VALUES (1, 'BM-20261115-0001', '2026-11-15', {$this->sup1Id}, 1, 'DO-NOV-1', 'selesai', '2026-11-15 10:00:00', '2026-11-15 10:00:00')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES (1, 1, 20, 50000, '2026-11-15 10:00:00')");

        // 2. Dec 2026 selesai (+15 Kertas A4)
        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi, status, created_at, updated_at) VALUES (2, 'BM-20261208-0001', '2026-12-08', {$this->sup1Id}, 1, 'DO-DEC-1', 'selesai', '2026-12-08 09:00:00', '2026-12-08 09:00:00')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES (2, 1, 15, 55000, '2026-12-08 09:00:00')");

        // 3. Dec 2026 selesai (+10 Laptop Dell)
        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi, status, created_at, updated_at) VALUES (3, 'BM-20261209-0001', '2026-12-09', {$this->sup2Id}, 1, 'DO-DEC-2', 'selesai', '2026-12-09 08:00:00', '2026-12-09 08:00:00')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES (3, 3, 10, 5000000, '2026-12-09 08:00:00')");

        // 4. Dec 2026 dibatalkan (+50 Toner -> tidak boleh masuk KPI atau tren!)
        $this->pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, status, dibatalkan_oleh, dibatalkan_pada, alasan_batal, created_at, updated_at) VALUES (4, 'BM-20261209-0002', '2026-12-09', {$this->sup1Id}, 1, 'dibatalkan', 1, '2026-12-09 08:30:00', 'Salah input', '2026-12-09 08:10:00', '2026-12-09 08:30:00')");
        $this->pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES (4, 2, 50, 120000, '2026-12-09 08:10:00')");

        // Transaksi Keluar:
        // 1. Dec 2026 selesai (-6 Kertas A4)
        $this->pdo->exec("INSERT INTO barang_keluar (id, kode_transaksi, tanggal_keluar, user_id, penerima, status, catatan, created_at, updated_at) VALUES (1, 'BK-20261209-0001', '2026-12-09', 1, 'Divisi Keuangan', 'selesai', 'Cetak laporan', '2026-12-09 09:00:00', '2026-12-09 09:00:00')");
        $this->pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, created_at) VALUES (1, 1, 6, '2026-12-09 09:00:00')");

        // 2. Dec 2026 dibatalkan (-10 Kertas A4 -> tidak boleh masuk KPI atau tren!)
        $this->pdo->exec("INSERT INTO barang_keluar (id, kode_transaksi, tanggal_keluar, user_id, penerima, status, dibatalkan_oleh, dibatalkan_pada, alasan_batal, created_at, updated_at) VALUES (2, 'BK-20261209-0002', '2026-12-09', 1, 'Divisi Umum', 'dibatalkan', 1, '2026-12-09 09:30:00', 'Batal kirim', '2026-12-09 09:15:00', '2026-12-09 09:30:00')");
        $this->pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, created_at) VALUES (2, 1, 10, '2026-12-09 09:15:00')");
    }
}
