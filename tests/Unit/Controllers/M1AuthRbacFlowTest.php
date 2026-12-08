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
 * Pengujian alur HTTP lengkap Modul M1: login, logout, profil/password, RBAC /users/*, dan AuthMiddleware re-verify.
 */
final class M1AuthRbacFlowTest extends TestCase
{
    private PDO $pdo;
    private SessionManager $session;
    private CsrfTokenManager $csrf;
    private FlashMessage $flash;
    private Application $app;
    private int $adminId;
    private int $staffId;
    private int $pimpinanId;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_STRINGIFY_FETCHES => false,
        ]);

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
                updated_at TEXT NOT NULL
            )'
        );

        $now = '2026-12-09 06:00:00';
        $this->pdo->exec(
            "INSERT INTO roles (id, kode_role, nama_role, deskripsi, created_at, updated_at) VALUES
             (1, 'admin', 'Admin', 'Admin penuh', '{$now}', '{$now}'),
             (2, 'staff_gudang', 'Staff Gudang', 'Operasional', '{$now}', '{$now}'),
             (3, 'pimpinan', 'Pimpinan', 'Viewer', '{$now}', '{$now}')"
        );

        $insertUser = $this->pdo->prepare(
            'INSERT INTO users (role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );

        $insertUser->execute([1, 'Admin Utama', 'admin', 'admin@inventaris.local', password_hash('Admin1234', PASSWORD_DEFAULT), 1, $now, $now]);
        $this->adminId = (int) $this->pdo->lastInsertId();

        $insertUser->execute([2, 'Budi Staff', 'staff', 'staff@inventaris.local', password_hash('Staff1234', PASSWORD_DEFAULT), 1, $now, $now]);
        $this->staffId = (int) $this->pdo->lastInsertId();

        $insertUser->execute([3, 'Siti Pimpinan', 'pimpinan', 'pimpinan@inventaris.local', password_hash('Pimpinan1', PASSWORD_DEFAULT), 1, $now, $now]);
        $this->pimpinanId = (int) $this->pdo->lastInsertId();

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
        $container->instance(Logger::class, new Logger(sys_get_temp_dir() . '/aldo_inv_m1_test.log'));

        $this->app = Application::boot($rootDir, $container, registerErrorHandlers: false);
    }

    public function testLoginSuccessRedirectsToDashboardAndLogoutDestroysSession(): void
    {
        $token = $this->csrf->token();
        $loginRes = $this->app->run(new Request(
            post: [
                '_token' => $token,
                'identifier' => 'ADMIN',
                'password' => 'Admin1234',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/login']
        ));

        self::assertSame(302, $loginRes->statusCode());
        self::assertSame('/dashboard', $loginRes->header('Location'));
        self::assertTrue($this->session->isAuthenticated());
        self::assertSame($this->adminId, $this->session->getAuth()['user_id'] ?? null);

        // Logout memerlukan POST + CSRF dan menghancurkan sesi
        $logoutToken = $this->csrf->token();
        $logoutRes = $this->app->run(new Request(
            post: ['_token' => $logoutToken],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/logout']
        ));

        self::assertSame(302, $logoutRes->statusCode());
        self::assertSame('/login', $logoutRes->header('Location'));
        self::assertFalse($this->session->isAuthenticated());
    }

    public function testStaffGudangAndPimpinanReceive403OnUsersRoutes(): void
    {
        foreach ([$this->staffId => 'staff_gudang', $this->pimpinanId => 'pimpinan'] as $uid => $roleKode) {
            $this->session->setAuth([
                'user_id' => $uid,
                'role_kode' => $roleKode,
                'nama_lengkap' => 'Test ' . $roleKode,
                'username' => $roleKode,
            ]);

            $getRes = $this->app->run(new Request(
                server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users']
            ));
            self::assertSame(403, $getRes->statusCode());

            $postRes = $this->app->run(new Request(
                post: [
                    '_token' => $this->csrf->token(),
                    'nama_lengkap' => 'Hacker',
                ],
                server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/users']
            ));
            self::assertSame(403, $postRes->statusCode());
        }
    }

    public function testAdminDeactivatingOrChangingUserRoleTakesEffectOnNextRequest(): void
    {
        // Simulasikan staff sedang login
        $this->session->setAuth([
            'user_id' => $this->staffId,
            'role_kode' => AuthConfig::ROLE_STAFF_GUDANG,
            'nama_lengkap' => 'Budi Staff',
            'username' => 'staff',
        ]);

        // Admin menaikkan peran Budi menjadi admin di DB -> request berikutnya langsung melihat role admin
        $this->pdo->exec("UPDATE users SET role_id = 1 WHERE id = {$this->staffId}");
        $promotedRes = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users']
        ));
        self::assertSame(200, $promotedRes->statusCode());
        self::assertSame('admin', $this->session->getAuth()['role_kode'] ?? null);

        // Admin menonaktifkan akun Budi di DB -> request berikutnya langsung memutus sesi ke /login
        $this->pdo->exec("UPDATE users SET is_active = 0 WHERE id = {$this->staffId}");
        $revokedRes = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/profil']
        ));
        self::assertSame(302, $revokedRes->statusCode());
        self::assertSame('/login', $revokedRes->header('Location'));
        self::assertFalse($this->session->isAuthenticated());
    }

    public function testAdminCanCreateEditAndToggleUserViaHttpAndCannotSelfLockout(): void
    {
        $this->session->setAuth([
            'user_id' => $this->adminId,
            'role_kode' => AuthConfig::ROLE_ADMIN,
            'nama_lengkap' => 'Admin Utama',
            'username' => 'admin',
        ]);

        // Create user baru via POST /users
        $createRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'nama_lengkap' => 'Rina Gudang',
                'username' => 'rina',
                'email' => 'rina@inventaris.local',
                'role_id' => '2',
                'password' => 'RinaPass123',
                'password_confirmation' => 'RinaPass123',
                'is_active' => '1',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/users']
        ));
        self::assertSame(302, $createRes->statusCode());
        self::assertSame('/users', $createRes->header('Location'));

        $rinaRow = $this->pdo->query("SELECT id, is_active FROM users WHERE username = 'rina'")->fetch();
        self::assertIsArray($rinaRow);
        $rinaId = (int) $rinaRow['id'];
        self::assertSame(1, (int) $rinaRow['is_active']);

        // Toggle nonaktifkan Rina via PATCH /users/{id}/toggle
        $toggleRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PATCH',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/users/{$rinaId}/toggle"]
        ));
        self::assertSame(302, $toggleRes->statusCode());
        self::assertSame('/users', $toggleRes->header('Location'));

        $rinaActive = (int) $this->pdo->query("SELECT is_active FROM users WHERE id = {$rinaId}")->fetchColumn();
        self::assertSame(0, $rinaActive);

        // Self-lockout toggle Admin sendiri ditolak; status Admin tetap aktif
        $selfToggleRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PATCH',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => "/users/{$this->adminId}/toggle"]
        ));
        self::assertSame(302, $selfToggleRes->statusCode());
        self::assertSame(1, (int) $this->pdo->query("SELECT is_active FROM users WHERE id = {$this->adminId}")->fetchColumn());
    }

    public function testProfileAndOwnPasswordUpdateFlow(): void
    {
        $this->session->setAuth([
            'user_id' => $this->staffId,
            'role_kode' => AuthConfig::ROLE_STAFF_GUDANG,
            'nama_lengkap' => 'Budi Staff',
            'username' => 'staff',
        ]);

        $profileRes = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/profil']
        ));
        self::assertSame(200, $profileRes->statusCode());

        $updatePassRes = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                '_method' => 'PUT',
                'current_password' => 'Staff1234',
                'new_password' => 'StaffBaru99',
                'new_password_confirmation' => 'StaffBaru99',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/profil/password']
        ));
        self::assertSame(302, $updatePassRes->statusCode());
        self::assertSame('/profil', $updatePassRes->header('Location'));

        $newHash = (string) $this->pdo->query("SELECT password_hash FROM users WHERE id = {$this->staffId}")->fetchColumn();
        self::assertTrue(password_verify('StaffBaru99', $newHash));
    }

    public function testFrontendM1ViewsRenderEndToEndWithPrgAndSelfLockoutProtection(): void
    {
        // 1. GET /login menampilkan panel login 2 kolom + CSRF
        $loginPage = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login']
        ));
        self::assertSame(200, $loginPage->statusCode());
        self::assertStringContainsString('Masuk ke Sistem', $loginPage->body());
        self::assertStringContainsString('data-password-toggle', $loginPage->body());

        // 2. Login gagal -> PRG ke /login mempertahankan identifier tanpa password
        $failedLogin = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'identifier' => 'admin',
                'password' => 'SalahBanget',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/login']
        ));
        self::assertSame(302, $failedLogin->statusCode());
        self::assertSame('/login', $failedLogin->header('Location'));

        $this->flash->resetRequestCache();
        $loginAfterFail = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/login']
        ));
        self::assertSame(200, $loginAfterFail->statusCode());
        self::assertStringContainsString('value="admin"', $loginAfterFail->body());
        self::assertStringNotContainsString('SalahBanget', $loginAfterFail->body());
        self::assertStringContainsString('role="alert"', $loginAfterFail->body());

        // 3. Login berhasil sebagai Admin
        $okLogin = $this->app->run(new Request(
            post: [
                '_token' => $this->csrf->token(),
                'identifier' => 'admin',
                'password' => 'Admin1234',
            ],
            server: ['REQUEST_METHOD' => 'POST', 'REQUEST_URI' => '/login']
        ));
        self::assertSame(302, $okLogin->statusCode());
        self::assertSame('/dashboard', $okLogin->header('Location'));

        // 4. GET /profil menampilkan flash selamat datang, info akun + form PUT /profil/password
        $this->flash->resetRequestCache();
        $profilePage = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/profil']
        ));
        self::assertSame(200, $profilePage->statusCode());
        self::assertStringContainsString('Selamat datang kembali, Admin Utama.', $profilePage->body());
        self::assertStringContainsString('Admin Utama', $profilePage->body());
        self::assertStringContainsString('action="/profil/password"', $profilePage->body());
        self::assertStringContainsString('name="_method" value="PUT"', $profilePage->body());

        // 5. GET /users menampilkan 3 kartu peran, tabel pengguna, dialog toggle, dan tombol Nonaktifkan diri sendiri disabled
        $usersPage = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users']
        ));
        self::assertSame(200, $usersPage->statusCode());
        self::assertStringContainsString('Staff Gudang', $usersPage->body());
        self::assertStringContainsString('Pimpinan', $usersPage->body());
        self::assertStringContainsString('Anda tidak dapat menonaktifkan akun sendiri', $usersPage->body());
        self::assertStringContainsString('id="user-toggle-dialog"', $usersPage->body());

        // 6. GET /users/create & GET /users/{id}/edit merender form lengkap
        $createPage = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => '/users/create']
        ));
        self::assertSame(200, $createPage->statusCode());
        self::assertStringContainsString('Tambah Pengguna Baru', $createPage->body());

        $editPage = $this->app->run(new Request(
            server: ['REQUEST_METHOD' => 'GET', 'REQUEST_URI' => "/users/{$this->staffId}/edit"]
        ));
        self::assertSame(200, $editPage->statusCode());
        self::assertStringContainsString('Ubah Data Pengguna', $editPage->body());
        self::assertStringContainsString('Kosongkan jika tidak mengubah kata sandi', $editPage->body());
        self::assertStringContainsString('name="_method" value="PUT"', $editPage->body());
    }
}
