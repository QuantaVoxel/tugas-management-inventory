<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\SessionManager;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\User;
use Venom\AldoInventoryManagement\Repositories\UserRepository;
use Venom\AldoInventoryManagement\Services\AuthService;

/**
 * Pengujian unit AuthService: login normalisasi identifier, akun nonaktif, rehash, logout, dan ganti password.
 */
final class AuthServiceTest extends TestCase
{
    private UserRepository&MockObject $userRepo;
    private SessionManager $session;
    private AuthService $authService;

    protected function setUp(): void
    {
        $this->userRepo = $this->createMock(UserRepository::class);
        $this->session = new SessionManager(new AuthConfig(), useNativeSession: false);
        $this->session->start();
        $this->authService = new AuthService($this->userRepo, $this->session, new AuthConfig());
    }

    public function testAttemptLoginNormalizesIdentifierUpdatesLastLoginAndSetsSession(): void
    {
        $hash = password_hash('SecretPass123', PASSWORD_DEFAULT);
        $user = new User(
            id: 1,
            roleId: 1,
            namaLengkap: 'Administrator Sistem',
            username: 'admin',
            email: 'admin@inventaris.local',
            passwordHash: $hash,
            isActive: true,
            roleKode: AuthConfig::ROLE_ADMIN,
            roleNama: 'Admin',
        );

        $this->userRepo->expects(self::once())
            ->method('findByUsernameOrEmail')
            ->with('admin@inventaris.local')
            ->willReturn($user);

        $this->userRepo->expects(self::once())
            ->method('updateLastLoginAt')
            ->with(1);

        $authenticated = $this->authService->attemptLogin('  ADMIN@INVENTARIS.LOCAL  ', 'SecretPass123');

        self::assertSame(1, $authenticated->id);
        self::assertTrue($this->session->isAuthenticated());
        $auth = $this->session->getAuth();
        self::assertNotNull($auth);
        self::assertSame(1, $auth['user_id']);
        self::assertSame('admin', $auth['role_kode']);
    }

    public function testAttemptLoginRejectsInactiveAccountWithGenericMessage(): void
    {
        $hash = password_hash('SecretPass123', PASSWORD_DEFAULT);
        $inactiveUser = new User(
            id: 2,
            roleId: 2,
            namaLengkap: 'Staff Nonaktif',
            username: 'staff_off',
            email: 'staff_off@inventaris.local',
            passwordHash: $hash,
            isActive: false,
            roleKode: AuthConfig::ROLE_STAFF_GUDANG,
            roleNama: 'Staff Gudang',
        );

        $this->userRepo->method('findByUsernameOrEmail')->with('staff_off')->willReturn($inactiveUser);
        $this->userRepo->expects(self::never())->method('updateLastLoginAt');

        try {
            $this->authService->attemptLogin('staff_off', 'SecretPass123');
            self::fail('Seharusnya menolak akun nonaktif.');
        } catch (ValidationException $exception) {
            self::assertSame(401, $exception->getHttpStatus());
            self::assertSame(AuthService::GENERIC_LOGIN_ERROR, $exception->getMessage());
            self::assertFalse($this->session->isAuthenticated());
        }
    }

    public function testAttemptLoginRejectsWrongPasswordWithGenericMessage(): void
    {
        $hash = password_hash('SecretPass123', PASSWORD_DEFAULT);
        $user = new User(
            id: 2,
            roleId: 2,
            namaLengkap: 'Budi Santoso',
            username: 'budi',
            email: 'budi@inventaris.local',
            passwordHash: $hash,
            isActive: true,
            roleKode: AuthConfig::ROLE_STAFF_GUDANG,
            roleNama: 'Staff Gudang',
        );

        $this->userRepo->method('findByUsernameOrEmail')->with('budi')->willReturn($user);
        $this->userRepo->expects(self::never())->method('updateLastLoginAt');

        try {
            $this->authService->attemptLogin('budi', 'SalahTotal');
            self::fail('Seharusnya menolak password salah.');
        } catch (ValidationException $exception) {
            self::assertSame(401, $exception->getHttpStatus());
            self::assertSame(AuthService::GENERIC_LOGIN_ERROR, $exception->getMessage());
            self::assertFalse($this->session->isAuthenticated());
        }
    }

    public function testChangeOwnPasswordValidatesCurrentPasswordLengthAndConfirmation(): void
    {
        $hash = password_hash('OldPassword123', PASSWORD_DEFAULT);
        $user = new User(
            id: 3,
            roleId: 3,
            namaLengkap: 'Pimpinan',
            username: 'pimpinan',
            email: 'pimpinan@inventaris.local',
            passwordHash: $hash,
            isActive: true,
            roleKode: AuthConfig::ROLE_PIMPINAN,
            roleNama: 'Pimpinan',
        );

        $this->userRepo->method('findById')->with(3)->willReturn($user);
        $this->userRepo->expects(self::once())
            ->method('updatePasswordHash')
            ->with(3, self::callback(static fn (string $newHash): bool => password_verify('NewPassword123', $newHash)));

        // Gagal jika password lama salah
        try {
            $this->authService->changeOwnPassword(3, 'WrongOld123', 'NewPassword123', 'NewPassword123');
            self::fail('Seharusnya menolak password lama yang salah.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('current_password', $e->errors());
        }

        // Gagal jika password baru < 8 karakter atau konfirmasi tidak cocok
        try {
            $this->authService->changeOwnPassword(3, 'OldPassword123', 'short', 'mismatch');
            self::fail('Seharusnya menolak password pendek dan konfirmasi tidak cocok.');
        } catch (ValidationException $e) {
            self::assertArrayHasKey('new_password', $e->errors());
            self::assertArrayHasKey('new_password_confirmation', $e->errors());
        }

        // Sukses jika valid
        $this->authService->changeOwnPassword(3, 'OldPassword123', 'NewPassword123', 'NewPassword123');
    }

    public function testLogoutDestroysSession(): void
    {
        $this->session->setAuth([
            'user_id' => 1,
            'role_kode' => AuthConfig::ROLE_ADMIN,
            'nama_lengkap' => 'Admin',
        ]);
        self::assertTrue($this->session->isAuthenticated());

        $this->authService->logout();
        self::assertFalse($this->session->isStarted());
        self::assertFalse($this->session->isAuthenticated());
    }
}
