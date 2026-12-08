<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Views;

use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Config\DatabaseConfig;
use Venom\AldoInventoryManagement\Core\AuthUser;
use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;
use Venom\AldoInventoryManagement\Models\Lokasi;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Pengujian unit tampilan Frontend M3-M6: Kategori, Lokasi, Pemasok, dan Barang/Aset.
 */
final class M3M6MasterDataViewsTest extends TestCase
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

    public function testKategoriIndexAndFormRenderRbacEmptyStatesAndPrgValidation(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $categories = [
            new KategoriBarang(1, 'KAT-ATK', 'Alat <Tulis>', 'ATK harian', true, totalBarang: 12),
            new KategoriBarang(2, 'KAT-ARC', 'Arsip Lama', null, false, totalBarang: 0),
        ];

        // Admin melihat tombol tambah, edit, toggle dialog, dan tabular-nums
        $adminHtml = $this->view->render('kategori/index', [
            'authUser' => $admin,
            'title' => 'Kategori Barang',
            'activeMenu' => 'kategori',
            'categories' => $categories,
            'pagination' => ['total' => 2, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_kategori', 'dir' => 'ASC'],
        ], 'layouts/app');

        self::assertStringContainsString('Tambah Kategori', $adminHtml);
        self::assertStringContainsString('href="/kategori/create"', $adminHtml);
        self::assertStringContainsString('Alat &lt;Tulis&gt;', $adminHtml);
        self::assertStringContainsString('tabular-nums', $adminHtml);
        self::assertStringContainsString('12', $adminHtml);
        self::assertStringContainsString('id="kategori-toggle-dialog"', $adminHtml);
        self::assertStringContainsString('data-dialog-action="/kategori/1/toggle"', $adminHtml);
        self::assertStrictCspSafe($adminHtml);

        // Staff Gudang & Pimpinan tidak melihat tombol tulis maupun dialog
        foreach ([$staff, $pimpinan] as $reader) {
            $readerHtml = $this->view->render('kategori/index', [
                'authUser' => $reader,
                'title' => 'Kategori Barang',
                'activeMenu' => 'kategori',
                'categories' => $categories,
                'pagination' => ['total' => 2, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
                'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_kategori', 'dir' => 'ASC'],
            ], 'layouts/app');

            self::assertStringNotContainsString('Tambah Kategori', $readerHtml);
            self::assertStringNotContainsString('kategori-toggle-dialog', $readerHtml);
            self::assertStringNotContainsString('/kategori/1/edit', $readerHtml);
            self::assertStrictCspSafe($readerHtml);
        }

        // Empty state tanpa data & dengan filter
        $emptyNoData = $this->view->render('kategori/index', [
            'authUser' => $admin,
            'categories' => [],
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_kategori', 'dir' => 'ASC'],
        ], null);
        self::assertStringContainsString('Belum ada data kategori barang', $emptyNoData);
        self::assertStringContainsString('Tambah Kategori Pertama', $emptyNoData);

        $emptyFiltered = $this->view->render('kategori/index', [
            'authUser' => $pimpinan,
            'categories' => [],
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => 'xyz', 'status' => '', 'sort' => 'nama_kategori', 'dir' => 'ASC'],
        ], null);
        self::assertStringContainsString('Tidak ada hasil yang cocok', $emptyFiltered);
        self::assertStringContainsString('Reset Semua Filter', $emptyFiltered);

        // Form create & edit dengan old() & error
        $this->flash->resetRequestCache();
        $this->flash->withInput(
            ['kode_kategori' => 'kat-err', 'nama_kategori' => 'Kategori Uji'],
            ['kode_kategori' => 'Kode kategori sudah digunakan.']
        );
        $formHtml = $this->view->render('kategori/form', [
            'authUser' => $admin,
            'mode' => 'edit',
            'kategori' => $categories[0],
            'formAction' => '/kategori/1',
            'formMethod' => 'PUT',
        ], 'layouts/app');

        self::assertStringContainsString('action="/kategori/1"', $formHtml);
        self::assertStringContainsString('name="_method" value="PUT"', $formHtml);
        self::assertStringContainsString('name="_token"', $formHtml);
        self::assertStringContainsString('value="kat-err"', $formHtml);
        self::assertStringContainsString('Kode kategori sudah digunakan.', $formHtml);
        self::assertStringContainsString('HURUF KAPITAL', $formHtml);
        self::assertStrictCspSafe($formHtml);
    }

    public function testLokasiAndPemasokViewsRenderRbacAndValidation(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $locations = [
            new Lokasi(1, 'GDG-01', 'Gudang <Utama>', 'Rak A1-A5', true, totalBarang: 8),
        ];
        $suppliers = [
            new Pemasok(1, 'SUP-01', 'PT <Mitra> Abadi', 'Rina PIC', '021-5550101', 'rina@mitra.id', 'Jl. Industri No. 1', null, true, totalBarangMasuk: 4),
        ];

        $lokasiAdmin = $this->view->render('lokasi/index', [
            'authUser' => $admin,
            'locations' => $locations,
            'pagination' => ['total' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_lokasi', 'dir' => 'ASC'],
        ], 'layouts/app');
        self::assertStringContainsString('Tambah Lokasi', $lokasiAdmin);
        self::assertStringContainsString('Gudang &lt;Utama&gt;', $lokasiAdmin);
        self::assertStringContainsString('id="lokasi-toggle-dialog"', $lokasiAdmin);
        self::assertStrictCspSafe($lokasiAdmin);

        $lokasiPimpinan = $this->view->render('lokasi/index', [
            'authUser' => $pimpinan,
            'locations' => $locations,
            'pagination' => ['total' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_lokasi', 'dir' => 'ASC'],
        ], 'layouts/app');
        self::assertStringNotContainsString('Tambah Lokasi', $lokasiPimpinan);
        self::assertStringNotContainsString('lokasi-toggle-dialog', $lokasiPimpinan);
        self::assertStrictCspSafe($lokasiPimpinan);

        $pemasokAdmin = $this->view->render('pemasok/index', [
            'authUser' => $admin,
            'suppliers' => $suppliers,
            'pagination' => ['total' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_pemasok', 'dir' => 'ASC'],
        ], 'layouts/app');
        self::assertStringContainsString('Tambah Pemasok', $pemasokAdmin);
        self::assertStringContainsString('PT &lt;Mitra&gt; Abadi', $pemasokAdmin);
        self::assertStringContainsString('021-5550101', $pemasokAdmin);
        self::assertStringContainsString('rina@mitra.id', $pemasokAdmin);
        self::assertStringContainsString('id="pemasok-toggle-dialog"', $pemasokAdmin);
        self::assertStrictCspSafe($pemasokAdmin);

        $pemasokPimpinan = $this->view->render('pemasok/index', [
            'authUser' => $pimpinan,
            'suppliers' => $suppliers,
            'pagination' => ['total' => 1, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'status' => '', 'sort' => 'nama_pemasok', 'dir' => 'ASC'],
        ], 'layouts/app');
        self::assertStringNotContainsString('Tambah Pemasok', $pemasokPimpinan);
        self::assertStringNotContainsString('pemasok-toggle-dialog', $pemasokPimpinan);
        self::assertStrictCspSafe($pemasokPimpinan);

        $this->flash->resetRequestCache();
        $this->flash->withInput(
            ['kode_lokasi' => 'GDG-02', 'nama_lokasi' => 'Gudang Timur'],
            ['kode_lokasi' => 'Kode lokasi sudah digunakan.']
        );
        $lokasiForm = $this->view->render('lokasi/form', [
            'authUser' => $admin,
            'mode' => 'create',
            'lokasi' => null,
            'formAction' => '/lokasi',
            'formMethod' => 'POST',
        ], 'layouts/app');
        self::assertStringContainsString('Kode lokasi sudah digunakan.', $lokasiForm);
        self::assertStringContainsString('HURUF KAPITAL', $lokasiForm);
        self::assertStrictCspSafe($lokasiForm);

        $this->flash->resetRequestCache();
        $this->flash->withInput(
            ['kode_pemasok' => 'SUP-99', 'email' => 'salah-email'],
            ['email' => 'Format email pemasok tidak valid.']
        );
        $pemasokForm = $this->view->render('pemasok/form', [
            'authUser' => $admin,
            'mode' => 'edit',
            'pemasok' => $suppliers[0],
            'formAction' => '/pemasok/1',
            'formMethod' => 'PUT',
        ], 'layouts/app');
        self::assertStringContainsString('name="_method" value="PUT"', $pemasokForm);
        self::assertStringContainsString('Format email pemasok tidak valid.', $pemasokForm);
        self::assertStrictCspSafe($pemasokForm);
    }

    public function testBarangIndexRendersFilterChipsBadgesPaginationAndRoleActions(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $categories = [new KategoriBarang(1, 'KAT-ELK', 'Elektronik', null, true)];
        $locations = [new Lokasi(1, 'R-IT-01', 'Ruang IT', null, true)];
        $items = [
            new Barang(1, 1, 1, 'BRG-ELK-001', 'Laptop <Dell>', 'aset', 'unit', 12, 3, 'baik', '15000000.00', null, true, '', '', 'KAT-ELK', 'Elektronik', 'R-IT-01', 'Ruang IT'),
            new Barang(2, 1, 1, 'BRG-ATK-002', 'Toner HP', 'habis_pakai', 'pcs', 0, 5, 'rusak_ringan', null, null, true, '', '', 'KAT-ATK', 'ATK', 'GDG-01', 'Gudang'),
            new Barang(3, 1, 1, 'BRG-FRN-003', 'Kursi Kantor', 'aset', 'unit', 2, 5, 'dalam_perbaikan', null, null, false, '', '', 'KAT-FRN', 'Furnitur', 'GDG-01', 'Gudang'),
        ];

        $baseData = [
            'items' => $items,
            'pagination' => ['total' => 30, 'page' => 1, 'per_page' => 10, 'total_pages' => 3],
            'filters' => [
                'search' => 'laptop',
                'status_stok' => 'menipis',
                'kategori_id' => '1',
                'lokasi_id' => '',
                'jenis_barang' => 'aset',
                'kondisi' => '',
                'status' => '',
                'sort' => 'nama_barang',
                'dir' => 'ASC',
            ],
            'categories' => $categories,
            'locations' => $locations,
            'stockSummary' => ['semua' => 30, 'tersedia' => 20, 'menipis' => 7, 'habis' => 3, 'kritis' => 10],
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
        ];

        // 1. Admin: Detail + Edit + Nonaktifkan + Tambah Barang + chip aktif + preserve query pada pagination
        $adminHtml = $this->view->render('barang/index', array_merge($baseData, ['authUser' => $admin]), 'layouts/app');
        self::assertStringContainsString('Tambah Barang', $adminHtml);
        self::assertStringContainsString('class="chip is-active"', $adminHtml);
        self::assertStringContainsString('Laptop &lt;Dell&gt;', $adminHtml);
        self::assertStringContainsString('Tersedia', $adminHtml);
        self::assertStringContainsString('Menipis', $adminHtml);
        self::assertStringContainsString('Habis', $adminHtml);
        self::assertStringContainsString('Habis Pakai', $adminHtml);
        self::assertStringContainsString('Aset', $adminHtml);
        self::assertStringContainsString('Dalam Perbaikan', $adminHtml);
        self::assertStringContainsString('href="/barang/1"', $adminHtml);
        self::assertStringContainsString('href="/barang/1/edit"', $adminHtml);
        self::assertStringContainsString('data-dialog-action="/barang/1/toggle"', $adminHtml);
        self::assertStringContainsString('search=laptop', $adminHtml);
        self::assertStringContainsString('status_stok=menipis', $adminHtml);
        self::assertStringContainsString('kategori_id=1', $adminHtml);
        self::assertStringContainsString('jenis_barang=aset', $adminHtml);
        self::assertStrictCspSafe($adminHtml);

        // 2. Staff Gudang: Detail + Update Info, tanpa Tambah/Edit/Toggle
        $staffHtml = $this->view->render('barang/index', array_merge($baseData, ['authUser' => $staff]), 'layouts/app');
        self::assertStringContainsString('Detail', $staffHtml);
        self::assertStringContainsString('Update Info', $staffHtml);
        self::assertStringContainsString('href="/barang/1/operasional"', $staffHtml);
        self::assertStringNotContainsString('Tambah Barang', $staffHtml);
        self::assertStringNotContainsString('/barang/1/edit', $staffHtml);
        self::assertStringNotContainsString('barang-toggle-dialog', $staffHtml);
        self::assertStrictCspSafe($staffHtml);

        // 3. Pimpinan: Detail saja (Read-Only penuh)
        $pimpinanHtml = $this->view->render('barang/index', array_merge($baseData, ['authUser' => $pimpinan]), 'layouts/app');
        self::assertStringContainsString('Detail', $pimpinanHtml);
        self::assertStringNotContainsString('Tambah Barang', $pimpinanHtml);
        self::assertStringNotContainsString('Update Info', $pimpinanHtml);
        self::assertStringNotContainsString('/barang/1/edit', $pimpinanHtml);
        self::assertStringNotContainsString('barang-toggle-dialog', $pimpinanHtml);
        self::assertStrictCspSafe($pimpinanHtml);
    }

    public function testBarangFormRendersCreateEditAndStaffOperationalModes(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');

        $categories = [new KategoriBarang(1, 'KAT-ATK', 'ATK', null, true)];
        $locations = [new Lokasi(1, 'GDG-01', 'Gudang Utama', null, true)];
        $barang = new Barang(10, 99, 88, 'BRG-010', 'Printer Laser', 'aset', 'unit', 5, 2, 'baik', '2500000.00', 'Lantai 2', true, '', '', 'KAT-OLD', 'Kategori Arsip', 'GDG-OLD', 'Lokasi Arsip');

        // Create mode: stok awal editable
        $createHtml = $this->view->render('barang/form', [
            'authUser' => $admin,
            'mode' => 'create',
            'barang' => null,
            'categories' => $categories,
            'locations' => $locations,
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => '/barang',
            'formMethod' => 'POST',
        ], 'layouts/app');
        self::assertStringContainsString('name="stok"', $createHtml);
        self::assertStringContainsString('HURUF KAPITAL', $createHtml);
        self::assertStrictCspSafe($createHtml);

        // Edit mode: stok terkunci read-only & kategori/lokasi nonaktif saat ini tetap tampil
        $editHtml = $this->view->render('barang/form', [
            'authUser' => $admin,
            'mode' => 'edit',
            'barang' => $barang,
            'categories' => $categories,
            'locations' => $locations,
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => '/barang/10',
            'formMethod' => 'PUT',
        ], 'layouts/app');
        self::assertStringContainsString('name="_method" value="PUT"', $editHtml);
        self::assertStringNotContainsString('name="stok"', $editHtml);
        self::assertStringContainsString('Perubahan stok hanya melalui transaksi Barang Masuk / Barang Keluar', $editHtml);
        self::assertStringContainsString('Kategori Arsip (Nonaktif)', $editHtml);
        self::assertStringContainsString('Lokasi Arsip (Nonaktif)', $editHtml);
        self::assertStrictCspSafe($editHtml);

        // Operational mode via barang/operational.php (Staff Gudang)
        $opHtml = $this->view->render('barang/operational', [
            'authUser' => $staff,
            'title' => 'Update Operasional Barang',
            'barang' => $barang,
            'locations' => $locations,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => '/barang/10/operasional',
            'formMethod' => 'PATCH',
        ], 'layouts/app');
        self::assertStringContainsString('action="/barang/10/operasional"', $opHtml);
        self::assertStringContainsString('name="_method" value="PATCH"', $opHtml);
        self::assertStringContainsString('Perubahan stok hanya melalui Barang Masuk / Barang Keluar', $opHtml);
        self::assertStringContainsString('name="lokasi_id"', $opHtml);
        self::assertStringContainsString('name="kondisi"', $opHtml);
        self::assertStringContainsString('name="keterangan"', $opHtml);
        self::assertStringNotContainsString('name="stok"', $opHtml);
        self::assertStringNotContainsString('name="stok_minimum"', $opHtml);
        self::assertStringNotContainsString('name="kode_barang"', $opHtml);
        self::assertStrictCspSafe($opHtml);
    }

    public function testBarangShowRendersProfileValueCardMutationsAndRoleActions(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Staff', 'staff');
        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Pimpinan', 'pimpinan');

        $barang = new Barang(5, 1, 1, 'BRG-005', 'Kertas A4 <80gr>', 'habis_pakai', 'rim', 10, 3, 'baik', '50000.00', 'Rak Kertas', true, '2026-12-01 08:00:00', '2026-12-09 06:00:00', 'KAT-ATK', 'Alat Tulis', 'GDG-01', 'Gudang Utama');
        $mutations = [
            [
                'jenis_mutasi' => 'masuk',
                'transaksi_id' => 11,
                'kode_transaksi' => 'BM-20261209-01',
                'tanggal_transaksi' => '2026-12-09',
                'pihak_terkait' => 'PT Mitra',
                'jumlah' => 15,
                'harga_satuan' => '50000.00',
                'status' => 'selesai',
                'petugas' => 'Budi',
                'keterangan' => 'Restock Desember',
                'created_at' => '2026-12-09 05:00:00',
            ],
            [
                'jenis_mutasi' => 'keluar',
                'transaksi_id' => 22,
                'kode_transaksi' => 'BK-20261209-02',
                'tanggal_transaksi' => '2026-12-09',
                'pihak_terkait' => 'Divisi Umum',
                'jumlah' => 5,
                'harga_satuan' => null,
                'status' => 'dibatalkan',
                'petugas' => 'Budi',
                'keterangan' => null,
                'created_at' => '2026-12-09 05:30:00',
            ],
        ];

        $baseShowData = [
            'barang' => $barang,
            'mutations' => $mutations,
            'pagination' => ['total' => 2, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
        ];

        $adminHtml = $this->view->render('barang/show', array_merge($baseShowData, ['authUser' => $admin]), 'layouts/app');
        self::assertStringContainsString('Kertas A4 &lt;80gr&gt;', $adminHtml);
        self::assertStringContainsString('Rp 500.000', $adminHtml);
        self::assertStringContainsString('Kartu Riwayat Mutasi Item', $adminHtml);
        self::assertStringContainsString('BM-20261209-01', $adminHtml);
        self::assertStringContainsString('BK-20261209-02', $adminHtml);
        self::assertStringContainsString('+15 rim', $adminHtml);
        self::assertStringContainsString('-5 rim', $adminHtml);
        self::assertStringContainsString('Dibatalkan', $adminHtml);
        self::assertStringContainsString('Catat Barang Masuk', $adminHtml);
        self::assertStringContainsString('Catat Barang Keluar', $adminHtml);
        self::assertStringContainsString('Edit Barang', $adminHtml);
        self::assertStringContainsString('id="barang-show-toggle-dialog"', $adminHtml);
        self::assertStrictCspSafe($adminHtml);

        $staffHtml = $this->view->render('barang/show', array_merge($baseShowData, ['authUser' => $staff]), 'layouts/app');
        self::assertStringContainsString('Catat Barang Masuk', $staffHtml);
        self::assertStringContainsString('Catat Barang Keluar', $staffHtml);
        self::assertStringContainsString('Update Info', $staffHtml);
        self::assertStringNotContainsString('Edit Barang', $staffHtml);
        self::assertStringNotContainsString('barang-show-toggle-dialog', $staffHtml);
        self::assertStrictCspSafe($staffHtml);

        $pimpinanHtml = $this->view->render('barang/show', array_merge($baseShowData, ['authUser' => $pimpinan]), 'layouts/app');
        self::assertStringNotContainsString('Catat Barang Masuk', $pimpinanHtml);
        self::assertStringNotContainsString('Catat Barang Keluar', $pimpinanHtml);
        self::assertStringNotContainsString('Edit Barang', $pimpinanHtml);
        self::assertStringNotContainsString('Update Info', $pimpinanHtml);
        self::assertStringNotContainsString('barang-show-toggle-dialog', $pimpinanHtml);
        self::assertStrictCspSafe($pimpinanHtml);
    }

    private function assertStrictCspSafe(string $html): void
    {
        foreach (['<script>', 'onclick=', 'onchange=', 'onsubmit=', 'style="'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }
}
