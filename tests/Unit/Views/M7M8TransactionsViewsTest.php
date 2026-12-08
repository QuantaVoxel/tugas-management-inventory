<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Views;

use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\Application;
use Venom\AldoInventoryManagement\Core\AuthUser;
use Venom\AldoInventoryManagement\Core\Container;
use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\Database\DatabaseDialectInterface;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Logger;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Models\DetailBarangKeluar;
use Venom\AldoInventoryManagement\Models\DetailBarangMasuk;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Pengujian unit tampilan Frontend M7-M8: Barang Masuk & Barang Keluar (index, create, show, print).
 */
final class M7M8TransactionsViewsTest extends TestCase
{
    private SessionManager $session;
    private CsrfTokenManager $csrf;
    private FlashMessage $flash;
    private Router $router;
    private View $view;

    protected function setUp(): void
    {
        $rootDir = dirname(__DIR__, 3);

        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $this->csrf = new CsrfTokenManager($this->session);
        $this->flash = new FlashMessage($this->session);

        $this->router = new Router(csrf: $this->csrf);
        $registrar = require $rootDir . '/src/Config/routes.php';
        $registrar($this->router);

        $this->view = new View(
            viewsPath: $rootDir . '/src/Views',
            csrf: $this->csrf,
            flash: $this->flash,
            router: $this->router,
            appConfig: new AppConfig(env: 'local', debug: false),
            databaseConfig: new DatabaseConfig(driver: 'pgsql'),
        );
    }

    protected function tearDown(): void
    {
        ViewHelpers::reset();
    }

    public function testBarangMasukIndexRendersRbacFiltersEmptyStatesAndEscaping(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $suppliers = [
            new Pemasok(1, 'SUP-01', 'PT Mitra <Abadi>', isActive: true),
        ];

        $transactions = [
            new BarangMasuk(
                id: 10,
                kodeTransaksi: 'BM-20261209-0001',
                tanggalMasuk: '2026-12-09',
                pemasokId: 1,
                userId: 2,
                noReferensi: 'SJ-001',
                status: BarangMasuk::STATUS_SELESAI,
                kodePemasok: 'SUP-01',
                namaPemasok: 'PT Mitra <Abadi>',
                petugasNama: 'Budi Staff',
                totalItems: 2,
                totalUnit: 15,
                totalNilai: '750000.00',
            ),
            new BarangMasuk(
                id: 11,
                kodeTransaksi: 'BM-20261208-0002',
                tanggalMasuk: '2026-12-08',
                pemasokId: 1,
                userId: 2,
                status: BarangMasuk::STATUS_DIBATALKAN,
                kodePemasok: 'SUP-01',
                namaPemasok: 'PT Mitra <Abadi>',
                petugasNama: 'Budi Staff',
                totalItems: 1,
                totalUnit: 5,
            ),
        ];

        $baseData = [
            'items' => $transactions,
            'pagination' => ['total' => 2, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => [
                'search' => '',
                'tanggal_dari' => '',
                'tanggal_sampai' => '',
                'pemasok_id' => '',
                'status' => '',
                'sort' => 'tanggal_masuk',
                'dir' => 'DESC',
            ],
            'pemasokOptions' => $suppliers,
            'statusOptions' => BarangMasuk::STATUS_LABELS,
        ];

        foreach ([$admin, $staff] as $writer) {
            $html = $this->view->render('barang_masuk/index', array_merge($baseData, ['authUser' => $writer]), 'layouts/app');
            self::assertStringContainsString('Catat Barang Masuk', $html);
            self::assertStringContainsString('href="/barang-masuk/create"', $html);
            self::assertStringContainsString('BM-20261209-0001', $html);
            self::assertStringContainsString('PT Mitra &lt;Abadi&gt;', $html);
            self::assertStringContainsString('Selesai', $html);
            self::assertStringContainsString('Dibatalkan', $html);
            self::assertStringContainsString('href="/barang-masuk/10/print"', $html);
            self::assertStrictCspSafe($html);
        }

        $pimpinanHtml = $this->view->render('barang_masuk/index', array_merge($baseData, ['authUser' => $pimpinan]), 'layouts/app');
        self::assertStringNotContainsString('Catat Barang Masuk', $pimpinanHtml);
        self::assertStringNotContainsString('/barang-masuk/create', $pimpinanHtml);
        self::assertStringContainsString('Detail', $pimpinanHtml);
        self::assertStringContainsString('Cetak', $pimpinanHtml);
        self::assertStrictCspSafe($pimpinanHtml);

        $emptyNoData = $this->view->render('barang_masuk/index', array_merge($baseData, [
            'authUser' => $staff,
            'items' => [],
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
        ]), null);
        self::assertStringContainsString('Belum ada transaksi barang masuk', $emptyNoData);
        self::assertStringContainsString('Catat Barang Masuk Pertama', $emptyNoData);

        $emptyFiltered = $this->view->render('barang_masuk/index', array_merge($baseData, [
            'authUser' => $pimpinan,
            'items' => [],
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => array_merge($baseData['filters'], ['search' => 'tidak-ada']),
        ]), null);
        self::assertStringContainsString('Tidak ada hasil yang cocok', $emptyFiltered);
        self::assertStringContainsString('Reset Semua Filter', $emptyFiltered);
    }

    public function testBarangMasukCreateRendersPreselectionOldItemsAndErrors(): void
    {
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $suppliers = [new Pemasok(1, 'SUP-01', 'PT Sumber Makmur', isActive: true)];
        $barang = [
            new Barang(1, 1, 1, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 20, 5, 'baik', '50000.00', isActive: true),
            new Barang(2, 1, 1, 'BRG-002', 'Toner 85A', 'habis_pakai', 'pcs', 2, 3, 'baik', '150000.00', isActive: true),
        ];

        $preselectHtml = $this->view->render('barang_masuk/create', [
            'authUser' => $staff,
            'defaultTanggal' => '2026-12-09',
            'pemasokOptions' => $suppliers,
            'barangOptions' => $barang,
            'selectedBarangId' => '2',
            'formAction' => '/barang-masuk',
            'formMethod' => 'POST',
            'extraScripts' => ['/assets/js/transaction-items.js'],
        ], 'layouts/app');

        self::assertStringContainsString('data-tx-form', $preselectHtml);
        self::assertStringContainsString('data-tx-mode="masuk"', $preselectHtml);
        self::assertStringContainsString('/assets/js/transaction-items.js', $preselectHtml);
        self::assertStringContainsString('data-loading-text="Menyimpan..."', $preselectHtml);
        self::assertStringContainsString('value="2" data-kode="BRG-002"', $preselectHtml);
        self::assertMatchesRegularExpression('/value="2"[^>]*selected/', $preselectHtml);
        self::assertStrictCspSafe($preselectHtml);

        $this->flash->resetRequestCache();
        $this->flash->withInput(
            [
                'tanggal_masuk' => '2026-12-09',
                'pemasok_id' => '1',
                'no_referensi' => 'SJ-ERR-99',
                'items' => [
                    0 => ['barang_id' => '1', 'jumlah' => '5', 'harga_satuan' => '50000', 'keterangan' => 'Rak A'],
                    2 => ['barang_id' => '2', 'jumlah' => '0', 'harga_satuan' => '-10', 'keterangan' => 'Cek ulang'],
                ],
            ],
            [
                'items.2.jumlah' => 'Jumlah masuk minimal bernilai 1.',
                'items.2.harga_satuan' => 'Harga satuan tidak boleh bernilai negatif.',
            ]
        );

        $recoveredHtml = $this->view->render('barang_masuk/create', [
            'authUser' => $staff,
            'defaultTanggal' => '2026-12-09',
            'pemasokOptions' => $suppliers,
            'barangOptions' => $barang,
            'formAction' => '/barang-masuk',
            'formMethod' => 'POST',
            'extraScripts' => ['/assets/js/transaction-items.js'],
        ], 'layouts/app');

        self::assertStringContainsString('value="SJ-ERR-99"', $recoveredHtml);
        self::assertStringContainsString('name="items[2][jumlah]"', $recoveredHtml);
        self::assertStringContainsString('Jumlah masuk minimal bernilai 1.', $recoveredHtml);
        self::assertStringContainsString('Harga satuan tidak boleh bernilai negatif.', $recoveredHtml);
        self::assertStringContainsString('is-row-invalid', $recoveredHtml);
        self::assertStrictCspSafe($recoveredHtml);
    }

    public function testBarangMasukShowVoidRbacBannerAndPrintLayout(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $details = [
            new DetailBarangMasuk(1, 5, 1, 10, '50000.00', 'Batch Des', '', 'BRG-001', 'Kertas A4', 'rim', 30, 'Gudang A'),
        ];
        $completed = (new BarangMasuk(
            id: 5,
            kodeTransaksi: 'BM-20261209-0005',
            tanggalMasuk: '2026-12-09',
            pemasokId: 1,
            userId: 2,
            noReferensi: 'SJ-05',
            status: BarangMasuk::STATUS_SELESAI,
            catatan: 'Pengiriman pagi',
            createdAt: '2026-12-09 08:00:00',
            kodePemasok: 'SUP-01',
            namaPemasok: 'PT Sumber Makmur',
            petugasNama: 'Budi Staff',
        ))->withDetails($details);

        $adminShow = $this->view->render('barang_masuk/show', [
            'authUser' => $admin,
            'transaksi' => $completed,
        ], 'layouts/app');
        self::assertStringContainsString('Batalkan Transaksi (Void)', $adminShow);
        self::assertStringContainsString('id="void-barang-masuk-dialog"', $adminShow);
        self::assertStringContainsString('action="/barang-masuk/5/void"', $adminShow);
        self::assertStringContainsString('name="alasan_batal"', $adminShow);
        self::assertStrictCspSafe($adminShow);

        foreach ([$staff, $pimpinan] as $nonAdmin) {
            $nonAdminShow = $this->view->render('barang_masuk/show', [
                'authUser' => $nonAdmin,
                'transaksi' => $completed,
            ], 'layouts/app');
            self::assertStringNotContainsString('Batalkan Transaksi (Void)', $nonAdminShow);
            self::assertStringNotContainsString('void-barang-masuk-dialog', $nonAdminShow);
            self::assertStringContainsString('Cetak Bukti', $nonAdminShow);
            self::assertStrictCspSafe($nonAdminShow);
        }

        $voided = (new BarangMasuk(
            id: 5,
            kodeTransaksi: 'BM-20261209-0005',
            tanggalMasuk: '2026-12-09',
            pemasokId: 1,
            userId: 2,
            status: BarangMasuk::STATUS_DIBATALKAN,
            dibatalkanOleh: 1,
            dibatalkanPada: '2026-12-09 09:30:00',
            alasanBatal: 'Dokumen input ganda',
            createdAt: '2026-12-09 08:00:00',
            kodePemasok: 'SUP-01',
            namaPemasok: 'PT Sumber Makmur',
            petugasNama: 'Budi Staff',
            dibatalkanOlehNama: 'Andi Admin',
        ))->withDetails($details);

        $voidedShow = $this->view->render('barang_masuk/show', [
            'authUser' => $admin,
            'transaksi' => $voided,
        ], 'layouts/app');
        self::assertStringContainsString('Transaksi Dibatalkan (Void)', $voidedShow);
        self::assertStringContainsString('Andi Admin', $voidedShow);
        self::assertStringContainsString('Dokumen input ganda', $voidedShow);
        self::assertStringNotContainsString('void-barang-masuk-dialog', $voidedShow);

        $printHtml = $this->view->render('barang_masuk/print', [
            'authUser' => $pimpinan,
            'printTitle' => 'Bukti Penerimaan Barang',
            'documentCode' => $completed->kodeTransaksi,
            'backUrl' => '/barang-masuk/5',
            'signatures' => [
                ['role' => 'Petugas Penerima Gudang', 'name' => 'Budi Staff'],
                ['role' => 'Pengirim / Perwakilan Pemasok', 'name' => 'PT Sumber Makmur'],
            ],
            'transaksi' => $completed,
        ], 'layouts/print');
        self::assertStringContainsString('Bukti Penerimaan Barang', $printHtml);
        self::assertStringContainsString('BM-20261209-0005', $printHtml);
        self::assertStringContainsString('Petugas Penerima Gudang', $printHtml);
        self::assertStringNotContainsString('id="app-sidebar"', $printHtml);
        self::assertStrictCspSafe($printHtml);
    }

    public function testBarangKeluarViewsRealTimeValidationRecoveryVoidAndPrint(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $keluarList = [
            new BarangKeluar(1, 'BK-20261209-0001', '2026-12-09', 2, 'Divisi Operasional', BarangKeluar::STATUS_SELESAI, petugasNama: 'Budi Staff', totalItems: 1, totalUnit: 4),
        ];

        $indexPimpinan = $this->view->render('barang_keluar/index', [
            'authUser' => $pimpinan,
            'items' => $keluarList,
            'pagination' => ['total' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'penerima' => '', 'tanggal_dari' => '', 'tanggal_sampai' => '', 'status' => '', 'sort' => 'tanggal_keluar', 'dir' => 'DESC'],
            'statusOptions' => BarangKeluar::STATUS_LABELS,
        ], 'layouts/app');
        self::assertStringNotContainsString('Catat Barang Keluar', $indexPimpinan);
        self::assertStringContainsString('BK-20261209-0001', $indexPimpinan);
        self::assertStrictCspSafe($indexPimpinan);

        $barang = [
            new Barang(1, 1, 1, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 3, 'baik', isActive: true),
            new Barang(2, 1, 1, 'BRG-002', 'Toner 85A', 'habis_pakai', 'pcs', 2, 1, 'baik', isActive: true),
            new Barang(3, 1, 1, 'BRG-003', 'Spidol Hitam', 'habis_pakai', 'pcs', 0, 2, 'baik', isActive: true),
        ];

        $this->flash->resetRequestCache();
        $this->flash->withInput(
            [
                'tanggal_keluar' => '2026-12-09',
                'penerima' => 'Unit IT',
                'items' => [
                    0 => ['barang_id' => '1', 'jumlah' => '3', 'keterangan' => 'Aman'],
                    1 => ['barang_id' => '2', 'jumlah' => '4', 'keterangan' => 'Kurang stok'],
                ],
            ],
            [
                'items' => ['Stok Toner 85A tidak mencukupi.'],
                'items.1.jumlah' => ['Stok Toner 85A tersedia 2, tidak cukup untuk diminta 4.'],
            ]
        );

        $createHtml = $this->view->render('barang_keluar/create', [
            'authUser' => $staff,
            'defaultTanggal' => '2026-12-09',
            'barangOptions' => $barang,
            'formAction' => '/barang-keluar',
            'formMethod' => 'POST',
            'extraScripts' => ['/assets/js/transaction-items.js'],
        ], 'layouts/app');

        self::assertStringContainsString('data-tx-mode="keluar"', $createHtml);
        self::assertStringContainsString('aria-live="polite"', $createHtml);
        self::assertStringContainsString('Spidol Hitam (Stok Habis)', $createHtml);
        self::assertStringContainsString('Melebihi stok! Maks: 2', $createHtml);
        self::assertStringContainsString('Stok Toner 85A tersedia 2, tidak cukup untuk diminta 4.', $createHtml);
        self::assertStringContainsString('is-row-invalid', $createHtml);
        self::assertStringContainsString('/assets/js/transaction-items.js', $createHtml);
        self::assertStrictCspSafe($createHtml);

        $details = [
            new DetailBarangKeluar(1, 9, 1, 4, 'Untuk cetak laporan', '', 'BRG-001', 'Kertas A4', 'rim', 6, 'Gudang A'),
        ];
        $keluarDetail = (new BarangKeluar(
            id: 9,
            kodeTransaksi: 'BK-20261209-0009',
            tanggalKeluar: '2026-12-09',
            userId: 2,
            penerima: 'Divisi Keuangan',
            status: BarangKeluar::STATUS_SELESAI,
            catatan: 'Kebutuhan bulanan',
            createdAt: '2026-12-09 10:00:00',
            petugasNama: 'Budi Staff',
        ))->withDetails($details);

        $adminShow = $this->view->render('barang_keluar/show', [
            'authUser' => $admin,
            'transaksi' => $keluarDetail,
        ], 'layouts/app');
        self::assertStringContainsString('Batalkan Transaksi (Void)', $adminShow);
        self::assertStringContainsString('id="void-barang-keluar-dialog"', $adminShow);
        self::assertStringContainsString('action="/barang-keluar/9/void"', $adminShow);
        self::assertStrictCspSafe($adminShow);

        $staffShow = $this->view->render('barang_keluar/show', [
            'authUser' => $staff,
            'transaksi' => $keluarDetail,
        ], 'layouts/app');
        self::assertStringNotContainsString('Batalkan Transaksi (Void)', $staffShow);
        self::assertStringNotContainsString('void-barang-keluar-dialog', $staffShow);

        $printHtml = $this->view->render('barang_keluar/print', [
            'authUser' => $staff,
            'printTitle' => 'Bukti Pengeluaran Barang',
            'documentCode' => $keluarDetail->kodeTransaksi,
            'backUrl' => '/barang-keluar/9',
            'signatures' => [
                ['role' => 'Petugas Gudang', 'name' => 'Budi Staff'],
                ['role' => 'Penerima / Unit Tujuan', 'name' => 'Divisi Keuangan'],
            ],
            'transaksi' => $keluarDetail,
        ], 'layouts/print');
        self::assertStringContainsString('Bukti Pengeluaran Barang', $printHtml);
        self::assertStringContainsString('BK-20261209-0009', $printHtml);
        self::assertStringContainsString('Divisi Keuangan', $printHtml);
        self::assertStringNotContainsString('id="app-sidebar"', $printHtml);
        self::assertStrictCspSafe($printHtml);
    }

    public function testHttpDispatchRendersPreselectionRbacAndPrintViews(): void
    {
        $pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

        $pdo->exec('CREATE TABLE roles (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_role TEXT NOT NULL UNIQUE, nama_role TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, role_id INTEGER NOT NULL, nama_lengkap TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT NOT NULL UNIQUE, password_hash TEXT NOT NULL, is_active INTEGER NOT NULL DEFAULT 1, last_login_at TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE kategori_barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_kategori TEXT NOT NULL UNIQUE, nama_kategori TEXT NOT NULL UNIQUE, deskripsi TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE lokasi (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_lokasi TEXT NOT NULL UNIQUE, nama_lokasi TEXT NOT NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE pemasok (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_pemasok TEXT NOT NULL UNIQUE, nama_pemasok TEXT NOT NULL, kontak_pic TEXT NULL, telepon TEXT NULL, email TEXT NULL, alamat TEXT NULL, catatan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE barang (id INTEGER PRIMARY KEY AUTOINCREMENT, kategori_id INTEGER NOT NULL, lokasi_id INTEGER NOT NULL, kode_barang TEXT NOT NULL UNIQUE, nama_barang TEXT NOT NULL, jenis_barang TEXT NOT NULL, satuan TEXT NOT NULL, stok INTEGER NOT NULL DEFAULT 0, stok_minimum INTEGER NOT NULL DEFAULT 0, kondisi TEXT NOT NULL DEFAULT "baik", harga_satuan NUMERIC NULL, keterangan TEXT NULL, is_active INTEGER NOT NULL DEFAULT 1, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_masuk TEXT NOT NULL, pemasok_id INTEGER NOT NULL, user_id INTEGER NOT NULL, no_referensi TEXT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE detail_barang_masuk (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_masuk_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL, harga_satuan NUMERIC NULL, keterangan TEXT NULL, created_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, kode_transaksi TEXT NOT NULL UNIQUE, tanggal_keluar TEXT NOT NULL, user_id INTEGER NOT NULL, penerima TEXT NOT NULL, status TEXT NOT NULL DEFAULT "selesai", catatan TEXT NULL, dibatalkan_oleh INTEGER NULL, dibatalkan_pada TEXT NULL, alasan_batal TEXT NULL, created_at TEXT NOT NULL, updated_at TEXT NOT NULL)');
        $pdo->exec('CREATE TABLE detail_barang_keluar (id INTEGER PRIMARY KEY AUTOINCREMENT, barang_keluar_id INTEGER NOT NULL, barang_id INTEGER NOT NULL, jumlah INTEGER NOT NULL, keterangan TEXT NULL, created_at TEXT NOT NULL)');

        $now = '2026-12-09 06:00:00';
        $hash = password_hash('Secret123', PASSWORD_DEFAULT);
        $pdo->exec("INSERT INTO roles (id, kode_role, nama_role, created_at, updated_at) VALUES (1, 'admin', 'Admin', '{$now}', '{$now}'), (2, 'staff_gudang', 'Staff Gudang', '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO users (id, role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at) VALUES (1, 1, 'Andi Admin', 'admin', 'admin@local', '{$hash}', 1, '{$now}', '{$now}'), (2, 2, 'Budi Staff', 'staff', 'staff@local', '{$hash}', 1, '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO kategori_barang (id, kode_kategori, nama_kategori, is_active, created_at, updated_at) VALUES (1, 'KAT-ATK', 'ATK', 1, '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO lokasi (id, kode_lokasi, nama_lokasi, is_active, created_at, updated_at) VALUES (1, 'GDG-01', 'Gudang A', 1, '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO pemasok (id, kode_pemasok, nama_pemasok, is_active, created_at, updated_at) VALUES (1, 'SUP-01', 'PT Pemasok', 1, '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO barang (id, kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang, satuan, stok, stok_minimum, kondisi, is_active, created_at, updated_at) VALUES (1, 1, 1, 'BRG-001', 'Kertas A4', 'habis_pakai', 'rim', 10, 3, 'baik', 1, '{$now}', '{$now}'), (2, 1, 1, 'BRG-002', 'Toner 85A', 'habis_pakai', 'pcs', 5, 2, 'baik', 1, '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO barang_masuk (id, kode_transaksi, tanggal_masuk, pemasok_id, user_id, status, created_at, updated_at) VALUES (1, 'BM-20261209-0001', '2026-12-09', 1, 2, 'selesai', '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO detail_barang_masuk (barang_masuk_id, barang_id, jumlah, harga_satuan, created_at) VALUES (1, 1, 10, 50000, '{$now}')");
        $pdo->exec("INSERT INTO barang_keluar (id, kode_transaksi, tanggal_keluar, user_id, penerima, status, created_at, updated_at) VALUES (1, 'BK-20261209-0001', '2026-12-09', 2, 'Divisi Keuangan', 'selesai', '{$now}', '{$now}')");
        $pdo->exec("INSERT INTO detail_barang_keluar (barang_keluar_id, barang_id, jumlah, created_at) VALUES (1, 1, 4, '{$now}')");

        $rootDir = dirname(__DIR__, 3);
        $container = Container::createDefault($rootDir);
        $container->instance(AppConfig::class, new AppConfig(env: 'testing', debug: false));
        $container->instance(SessionManager::class, $this->session);
        $container->instance(CsrfTokenManager::class, $this->csrf);
        $container->instance(FlashMessage::class, $this->flash);
        $container->instance(PDO::class, $pdo);
        $container->instance(DatabaseDialectInterface::class, new MysqlDialect());
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m7m8_views_test.log'));

        $app = Application::boot($rootDir, $container, registerErrorHandlers: false);

        // Staff mengakses /barang-masuk/create?barang_id=2 -> preselect barang_id=2 + load transaction-items.js
        $this->session->setAuth(['user_id' => 2, 'role_kode' => AuthConfig::ROLE_STAFF_GUDANG, 'nama_lengkap' => 'Budi Staff', 'username' => 'staff']);
        $masukCreate = $app->run(new Request(query: ['barang_id' => '2'], server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk/create']));
        self::assertSame(200, $masukCreate->statusCode());
        self::assertMatchesRegularExpression('/value="2"[^>]*selected/', $masukCreate->body());
        self::assertStringContainsString('/assets/js/transaction-items.js', $masukCreate->body());

        // Staff mengakses /barang-keluar/create?barang_id=2 -> preselect barang_id=2
        $keluarCreate = $app->run(new Request(query: ['barang_id' => '2'], server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-keluar/create']));
        self::assertSame(200, $keluarCreate->statusCode());
        self::assertMatchesRegularExpression('/value="2"[^>]*selected/', $keluarCreate->body());

        // Staff tidak melihat tombol Void pada /barang-masuk/1
        $staffShow = $app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk/1']));
        self::assertSame(200, $staffShow->statusCode());
        self::assertStringNotContainsString('Batalkan Transaksi (Void)', $staffShow->body());

        // Admin melihat tombol & dialog Void pada /barang-masuk/1 dan /barang-keluar/1
        $this->session->setAuth(['user_id' => 1, 'role_kode' => AuthConfig::ROLE_ADMIN, 'nama_lengkap' => 'Andi Admin', 'username' => 'admin']);
        $adminShowMasuk = $app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk/1']));
        self::assertSame(200, $adminShowMasuk->statusCode());
        self::assertStringContainsString('Batalkan Transaksi (Void)', $adminShowMasuk->body());
        self::assertStringContainsString('id="void-barang-masuk-dialog"', $adminShowMasuk->body());

        // Print routes merender judul dan tanda tangan spesifik transaksi
        $printMasuk = $app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-masuk/1/print']));
        self::assertSame(200, $printMasuk->statusCode());
        self::assertStringContainsString('Bukti Penerimaan Barang', $printMasuk->body());
        self::assertStringContainsString('BM-20261209-0001', $printMasuk->body());
        self::assertStringNotContainsString('id="app-sidebar"', $printMasuk->body());

        $printKeluar = $app->run(new Request(server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/barang-keluar/1/print']));
        self::assertSame(200, $printKeluar->statusCode());
        self::assertStringContainsString('Bukti Pengeluaran Barang', $printKeluar->body());
        self::assertStringContainsString('BK-20261209-0001', $printKeluar->body());
        self::assertStringContainsString('Divisi Keuangan', $printKeluar->body());
        self::assertStringNotContainsString('id="app-sidebar"', $printKeluar->body());
    }

    private function assertStrictCspSafe(string $html): void
    {
        foreach (['<script>', 'onclick=', 'onchange=', 'onsubmit=', 'style="'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }
}
