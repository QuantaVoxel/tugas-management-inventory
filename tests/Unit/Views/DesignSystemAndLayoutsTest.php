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

/**
 * Pengujian unit untuk layout, partials, halaman error, RBAC sidebar, escaping XSS, dan kepatuhan CSP.
 */
final class DesignSystemAndLayoutsTest extends TestCase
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

    public function testAppLayoutAndSidebarRenderRoleSpecificMenusWithoutLegacyDemoItems(): void
    {
        $admin = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Saputra', 'andi');
        $this->flash->success('Data barang disimpan.');
        $this->flash->error('Gagal mengurangi stok <script>alert(1)</script>');

        $html = $this->view->render('partials/stock_badge', [
            'authUser' => $admin,
            'pageTitle' => 'Barang & <script>Test</script>',
            'currentPath' => '/barang',
            'criticalStockCount' => 6,
            'stok' => 0,
            'stokMinimum' => 5,
            'topbarActions' => [
                ['label' => 'Tambah Barang', 'url' => '/barang/create', 'variant' => 'dark', 'icon' => 'plus', 'permission' => 'barang.manage'],
            ],
        ], 'layouts/app');

        self::assertStringContainsString('href="#main-content" class="skip-link"', $html);
        self::assertStringContainsString('/assets/css/app.css', $html);
        self::assertStringContainsString('/assets/js/app.js', $html);
        self::assertStringContainsString('Barang &amp; &lt;script&gt;Test&lt;/script&gt;', $html);
        self::assertStringContainsString('Pengguna &amp; Peran', $html);
        self::assertStringContainsString('Admin — Akses Penuh', $html);
        self::assertStringContainsString('PostgreSQL', $html);
        self::assertStringContainsString('6 Item Stok Kritis', $html);
        self::assertStringContainsString('action="/logout"', $html);
        self::assertStringContainsString('name="_token"', $html);

        // Flash ARIA & escaping
        self::assertStringContainsString('role="status"', $html);
        self::assertStringContainsString('data-flash-autodismiss="6000"', $html);
        self::assertStringContainsString('role="alert"', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);

        // Larangan elemen demo lama & pelanggaran CSP
        foreach (['Vault', 'Look For Pro', 'AI Restock', 'Shipment', 'Customers', 'Store', '<script>', 'onclick=', 'onchange=', 'style="'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }

    public function testSidebarHidesAdminMenuForStaffGudangAndPimpinan(): void
    {
        $staff = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Santoso', 'budi');
        $staffHtml = $this->view->render('partials/sidebar', [
            'authUser' => $staff,
            'databaseConfig' => new DatabaseConfig(driver: 'mysql'),
            'appConfig' => new AppConfig(env: 'production'),
            'criticalStockCount' => 0,
        ], null);

        self::assertStringNotContainsString('Pengguna &amp; Peran', $staffHtml);
        self::assertStringContainsString('Staff Gudang — Operasional', $staffHtml);
        self::assertStringContainsString('MySQL', $staffHtml);
        self::assertStringContainsString('Semua Stok Aman', $staffHtml);

        $pimpinan = new AuthUser(3, AuthConfig::ROLE_PIMPINAN, 'Pimpinan', 'Citra Dewi', 'citra');
        $pimpinanHtml = $this->view->render('partials/sidebar', [
            'authUser' => $pimpinan,
        ], null);

        self::assertStringNotContainsString('Pengguna &amp; Peran', $pimpinanHtml);
        self::assertStringContainsString('Pimpinan — Mode Baca-Saja', $pimpinanHtml);
    }

    public function testAuthLayoutRendersTwoPanelCardAndCenteredErrorPages(): void
    {
        $loginHtml = $this->view->render('errors/403', [
            'title' => 'Akses Ditolak (403)',
            'message' => 'Hanya Admin yang boleh membuka halaman ini.',
        ], 'layouts/auth');

        self::assertStringContainsString('HTTP 403', $loginHtml);
        self::assertStringContainsString('Akses Ditolak', $loginHtml);
        self::assertStringContainsString('Kembali ke Dashboard', $loginHtml);
        self::assertStringNotContainsString('auth-brand-panel', $loginHtml);

        // Simulasi konten halaman login standar memakai layouts/auth -> harus tampil 2 panel
        $twoPanelHtml = $this->view->render('partials/flash', [
            'flashMessages' => [['type' => 'info', 'message' => 'Silakan masuk.']],
        ], 'layouts/auth');

        self::assertStringContainsString('auth-card', $twoPanelHtml);
        self::assertStringContainsString('auth-brand-panel', $twoPanelHtml);
        self::assertStringContainsString('auth-form-panel', $twoPanelHtml);
        self::assertStringContainsString('Silakan masuk.', $twoPanelHtml);

        $err500 = $this->view->render('errors/500', [
            'referenceCode' => 'ABCD1234',
        ], 'layouts/auth');
        self::assertStringContainsString('HTTP 500', $err500);
        self::assertStringContainsString('ABCD1234', $err500);
    }

    public function testPrintLayoutRendersDocumentHeaderAndSignatures(): void
    {
        $user = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Saputra', 'andi');
        $html = $this->view->render('partials/stock_badge', [
            'authUser' => $user,
            'printTitle' => 'Bukti Transaksi Barang Masuk',
            'documentCode' => 'BM-20261209-01',
            'stok' => 10,
            'stokMinimum' => 3,
        ], 'layouts/print');

        self::assertStringContainsString('print-document', $html);
        self::assertStringContainsString('Bukti Transaksi Barang Masuk', $html);
        self::assertStringContainsString('BM-20261209-01', $html);
        self::assertStringContainsString('Andi Saputra', $html);
        self::assertStringContainsString('print-signatures', $html);
        self::assertStringContainsString('data-print-trigger', $html);
        self::assertStringNotContainsString('onclick=', $html);
    }

    public function testPaginationPreservesActiveQueryFiltersAndStockBadgeThresholds(): void
    {
        $paginationHtml = $this->view->render('partials/pagination', [
            'pagination' => [
                'page' => 2,
                'per_page' => 25,
                'total' => 75,
                'total_pages' => 3,
            ],
            'routeName' => 'barang.index',
            'queryParams' => [
                'q' => 'kertas',
                'status_stok' => 'menipis',
                'kategori_id' => '3',
            ],
            'itemLabel' => 'barang',
        ], null);

        self::assertStringContainsString('26–50', $paginationHtml);
        self::assertStringContainsString('75', $paginationHtml);
        self::assertStringContainsString('q=kertas', $paginationHtml);
        self::assertStringContainsString('status_stok=menipis', $paginationHtml);
        self::assertStringContainsString('kategori_id=3', $paginationHtml);
        self::assertStringContainsString('aria-current="page"', $paginationHtml);
        self::assertStringContainsString('data-auto-submit', $paginationHtml);
        self::assertStringNotContainsString('onchange=', $paginationHtml);

        $badgeTersedia = $this->view->partial('partials/stock_badge', ['stok' => 10, 'stokMinimum' => 5]);
        $badgeMenipis = $this->view->partial('partials/stock_badge', ['stok' => 5, 'stokMinimum' => 5]);
        $badgeHabis = $this->view->partial('partials/stock_badge', ['stok' => 0, 'stokMinimum' => 5]);

        self::assertStringContainsString('Tersedia', $badgeTersedia);
        self::assertStringContainsString('badge--positive', $badgeTersedia);
        self::assertStringContainsString('Menipis', $badgeMenipis);
        self::assertStringContainsString('badge--warning', $badgeMenipis);
        self::assertStringContainsString('Habis', $badgeHabis);
        self::assertStringContainsString('badge--danger', $badgeHabis);
    }
}
