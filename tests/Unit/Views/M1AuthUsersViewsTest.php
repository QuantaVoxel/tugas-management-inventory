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
use Venom\AldoInventoryManagement\Models\Role;
use Venom\AldoInventoryManagement\Models\User;
use Venom\AldoInventoryManagement\Services\AuthService;

/**
 * Pengujian unit tampilan Frontend M1: Login, Profil, dan Manajemen Pengguna & Peran.
 */
final class M1AuthUsersViewsTest extends TestCase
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

    public function testLoginViewRendersTwoPanelFormWithCsrfOldIdentifierAndNeverRefillsPassword(): void
    {
        $this->flash->error(AuthService::GENERIC_LOGIN_ERROR);
        $this->flash->withInput(
            ['identifier' => 'andi.xss"<>', 'password' => 'SecretPass123'],
            ['identifier' => AuthService::GENERIC_LOGIN_ERROR]
        );

        $html = $this->view->render('auth/login', [
            'title' => 'Masuk ke Sistem',
        ], 'layouts/auth');

        self::assertStringContainsString('auth-card', $html);
        self::assertStringContainsString('auth-brand-panel', $html);
        self::assertStringContainsString('auth-form-panel', $html);
        self::assertStringContainsString('action="/login"', $html);
        self::assertStringContainsString('name="_token"', $html);
        self::assertStringContainsString('autocomplete="username"', $html);
        self::assertStringContainsString('autofocus', $html);
        self::assertStringContainsString('value="andi.xss&quot;&lt;&gt;"', $html);
        self::assertStringContainsString('data-password-toggle', $html);
        self::assertStringContainsString('aria-pressed="false"', $html);
        self::assertStringContainsString(AuthService::GENERIC_LOGIN_ERROR, $html);

        // Password tidak boleh pernah diisi ulang & tidak ada tautan daftar mandiri
        self::assertStringNotContainsString('SecretPass123', $html);
        self::assertStringNotContainsString('Daftar Sekarang', $html);
        self::assertStringNotContainsString('Register', $html);
        self::assertStrictCspSafe($html);
    }

    public function testProfileViewRendersReadOnlyAccountInfoAndPutPasswordForm(): void
    {
        $authUser = new AuthUser(2, AuthConfig::ROLE_STAFF_GUDANG, 'Staff Gudang', 'Budi Santoso', 'budi');
        $user = new User(
            id: 2,
            roleId: 2,
            namaLengkap: 'Budi <Santoso>',
            username: 'budi',
            email: 'budi@inventaris.local',
            passwordHash: '',
            isActive: true,
            lastLoginAt: '2026-12-09 06:30:00',
            roleKode: AuthConfig::ROLE_STAFF_GUDANG,
            roleNama: 'Staff Gudang',
        );

        $this->flash->withInput([], [
            'current_password' => 'Kata sandi lama tidak sesuai.',
            'new_password' => 'Kata sandi baru minimal 8 karakter.',
        ]);

        $html = $this->view->render('auth/profile', [
            'authUser' => $authUser,
            'title' => 'Profil Saya',
            'activeMenu' => 'profile',
            'user' => $user,
        ], 'layouts/app');

        self::assertStringContainsString('Informasi Akun Aktif', $html);
        self::assertStringContainsString('Budi &lt;Santoso&gt;', $html);
        self::assertStringContainsString('@budi', $html);
        self::assertStringContainsString('budi@inventaris.local', $html);
        self::assertStringContainsString('Staff Gudang', $html);
        self::assertStringContainsString('09 Dec 2026, 06:30', $html);

        self::assertStringContainsString('action="/profil/password"', $html);
        self::assertStringContainsString('name="_method" value="PUT"', $html);
        self::assertStringContainsString('name="current_password"', $html);
        self::assertStringContainsString('name="new_password"', $html);
        self::assertStringContainsString('name="new_password_confirmation"', $html);
        self::assertStringContainsString('Kata sandi lama tidak sesuai.', $html);
        self::assertStringContainsString('Kata sandi baru minimal 8 karakter.', $html);
        self::assertStrictCspSafe($html);
    }

    public function testUsersIndexRendersRoleCardsTableSelfLockoutProtectionAndToggleDialog(): void
    {
        $adminAuth = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $roles = [
            new Role(1, 'admin', 'Admin', 'Akses penuh sistem.', totalUsers: 1, activeUsers: 1),
            new Role(2, 'staff_gudang', 'Staff Gudang', 'Operasional masuk/keluar.', totalUsers: 2, activeUsers: 1),
            new Role(3, 'pimpinan', 'Pimpinan', 'Monitoring & laporan baca-saja.', totalUsers: 1, activeUsers: 1),
        ];
        $users = [
            new User(1, 1, 'Andi Admin', 'admin', 'admin@inventaris.local', '', true, '2026-12-09 06:00:00', '', '', 'admin', 'Admin'),
            new User(2, 2, 'Budi <Gudang>', 'budi', 'budi@inventaris.local', '', true, null, '', '', 'staff_gudang', 'Staff Gudang'),
            new User(3, 2, 'Citra Nonaktif', 'citra', 'citra@inventaris.local', '', false, null, '', '', 'staff_gudang', 'Staff Gudang'),
        ];

        $html = $this->view->render('users/index', [
            'authUser' => $adminAuth,
            'title' => 'Pengguna & Peran',
            'activeMenu' => 'users',
            'users' => $users,
            'roles' => $roles,
            'pagination' => ['total' => 3, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'role_id' => '', 'status' => '', 'sort' => 'nama_lengkap', 'dir' => 'ASC'],
            'currentUserId' => 1,
        ], 'layouts/app');

        self::assertStringContainsString('role-summary-card', $html);
        self::assertStringContainsString('Tambah Pengguna', $html);
        self::assertStringContainsString('href="/users/create"', $html);
        self::assertStringContainsString('Budi &lt;Gudang&gt;', $html);
        self::assertStringContainsString('Anda tidak dapat menonaktifkan akun sendiri', $html);
        self::assertStringContainsString('disabled', $html);
        self::assertStringContainsString('id="user-toggle-dialog"', $html);
        self::assertStringContainsString('name="_method" value="PATCH"', $html);
        self::assertStringContainsString('data-dialog-action="/users/2/toggle"', $html);
        self::assertStringContainsString('data-dialog-action="/users/3/toggle"', $html);
        self::assertStringContainsString('Aktifkan', $html);
        self::assertStrictCspSafe($html);
    }

    public function testUsersIndexRendersBothEmptyStateVariants(): void
    {
        $adminAuth = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $roles = [new Role(1, 'admin', 'Admin', null, totalUsers: 0, activeUsers: 0)];

        $emptyNoData = $this->view->render('users/index', [
            'authUser' => $adminAuth,
            'title' => 'Pengguna & Peran',
            'activeMenu' => 'users',
            'users' => [],
            'roles' => $roles,
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => '', 'role_id' => '', 'status' => '', 'sort' => 'nama_lengkap', 'dir' => 'ASC'],
            'currentUserId' => 1,
        ], null);

        self::assertStringContainsString('Belum ada data pengguna', $emptyNoData);
        self::assertStringContainsString('Tambah Pengguna Pertama', $emptyNoData);

        $emptyFiltered = $this->view->render('users/index', [
            'authUser' => $adminAuth,
            'title' => 'Pengguna & Peran',
            'activeMenu' => 'users',
            'users' => [],
            'roles' => $roles,
            'pagination' => ['total' => 0, 'page' => 1, 'per_page' => 10, 'total_pages' => 1],
            'filters' => ['search' => 'tidakada', 'role_id' => '', 'status' => '', 'sort' => 'nama_lengkap', 'dir' => 'ASC'],
            'currentUserId' => 1,
        ], null);

        self::assertStringContainsString('Tidak ada pengguna yang cocok', $emptyFiltered);
        self::assertStringContainsString('Reset Filter', $emptyFiltered);
    }

    public function testUsersFormRendersCreateAndEditModesWithOldInputAndErrors(): void
    {
        $adminAuth = new AuthUser(1, AuthConfig::ROLE_ADMIN, 'Admin', 'Andi Admin', 'admin');
        $roles = [
            new Role(1, 'admin', 'Admin'),
            new Role(2, 'staff_gudang', 'Staff Gudang'),
            new Role(3, 'pimpinan', 'Pimpinan'),
        ];

        $this->flash->withInput(
            ['nama_lengkap' => 'Rina & Co', 'username' => 'rina', 'email' => 'rina@inventaris.local', 'role_id' => '2', 'is_active' => '1'],
            ['username' => 'Username sudah digunakan oleh pengguna lain.']
        );

        $createHtml = $this->view->render('users/form', [
            'authUser' => $adminAuth,
            'title' => 'Tambah Pengguna',
            'activeMenu' => 'users',
            'mode' => 'create',
            'user' => null,
            'roles' => $roles,
            'formAction' => '/users',
            'formMethod' => 'POST',
            'isSelf' => false,
        ], 'layouts/app');

        self::assertStringContainsString('action="/users"', $createHtml);
        self::assertStringNotContainsString('name="_method" value="PUT"', $createHtml);
        self::assertStringContainsString('value="Rina &amp; Co"', $createHtml);
        self::assertStringContainsString('Username sudah digunakan oleh pengguna lain.', $createHtml);
        self::assertStringContainsString('Simpan Pengguna', $createHtml);
        self::assertStrictCspSafe($createHtml);

        $this->flash->resetRequestCache();
        $editUser = new User(1, 1, 'Andi Admin', 'admin', 'admin@inventaris.local', '', true);
        $editHtml = $this->view->render('users/form', [
            'authUser' => $adminAuth,
            'title' => 'Ubah Pengguna',
            'activeMenu' => 'users',
            'mode' => 'edit',
            'user' => $editUser,
            'roles' => $roles,
            'formAction' => '/users/1',
            'formMethod' => 'PUT',
            'isSelf' => true,
        ], 'layouts/app');

        self::assertStringContainsString('action="/users/1"', $editHtml);
        self::assertStringContainsString('name="_method" value="PUT"', $editHtml);
        self::assertStringContainsString('Kosongkan jika tidak mengubah kata sandi', $editHtml);
        self::assertStringContainsString('Anda tidak dapat menonaktifkan akun sendiri.', $editHtml);
        self::assertStringContainsString('Simpan Perubahan', $editHtml);
        self::assertStrictCspSafe($editHtml);
    }

    private function assertStrictCspSafe(string $html): void
    {
        foreach (['<script>', 'onclick=', 'onchange=', 'onsubmit=', 'style="'] as $forbidden) {
            self::assertStringNotContainsString($forbidden, $html);
        }
    }
}
