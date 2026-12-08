<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Services;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Role;
use Venom\AldoInventoryManagement\Models\User;
use Venom\AldoInventoryManagement\Repositories\RoleRepository;
use Venom\AldoInventoryManagement\Repositories\UserRepository;
use Venom\AldoInventoryManagement\Services\UserService;

/**
 * Pengujian unit UserService: validasi unik, panjang password, dan pencegahan self-lockout Admin terakhir.
 */
final class UserServiceTest extends TestCase
{
    private UserRepository&MockObject $userRepo;
    private RoleRepository&MockObject $roleRepo;
    private UserService $service;

    protected function setUp(): void
    {
        $this->userRepo = $this->createMock(UserRepository::class);
        $this->roleRepo = $this->createMock(RoleRepository::class);
        $this->service = new UserService($this->userRepo, $this->roleRepo, new AuthConfig());
    }

    public function testCreateUserNormalizesIdentifiersHashesPasswordAndPersists(): void
    {
        $staffRole = new Role(id: 2, kodeRole: AuthConfig::ROLE_STAFF_GUDANG, namaRole: 'Staff Gudang');

        $this->userRepo->expects(self::once())
            ->method('existsByUsername')
            ->with('budi.gudang', null)
            ->willReturn(false);

        $this->userRepo->expects(self::once())
            ->method('existsByEmail')
            ->with('budi@inventaris.local', null)
            ->willReturn(false);

        $this->roleRepo->expects(self::once())
            ->method('findById')
            ->with(2)
            ->willReturn($staffRole);

        $this->userRepo->expects(self::once())
            ->method('create')
            ->with(self::callback(static function (array $payload): bool {
                self::assertSame(2, $payload['role_id']);
                self::assertSame('Budi Santoso', $payload['nama_lengkap']);
                self::assertSame('budi.gudang', $payload['username']);
                self::assertSame('budi@inventaris.local', $payload['email']);
                self::assertTrue($payload['is_active']);
                self::assertNotSame('Rahasia123', $payload['password_hash']);
                self::assertTrue(password_verify('Rahasia123', $payload['password_hash']));

                return true;
            }))
            ->willReturn(15);

        $id = $this->service->createUser([
            'nama_lengkap' => '  Budi Santoso  ',
            'username' => '  Budi.Gudang ',
            'email' => ' Budi@Inventaris.Local ',
            'role_id' => '2',
            'password' => 'Rahasia123',
            'password_confirmation' => 'Rahasia123',
            'is_active' => '1',
        ]);

        self::assertSame(15, $id);
    }

    public function testCreateUserRejectsDuplicateUsernameAndEmail(): void
    {
        $adminRole = new Role(id: 1, kodeRole: AuthConfig::ROLE_ADMIN, namaRole: 'Admin');

        $this->userRepo->method('existsByUsername')->with('admin', null)->willReturn(true);
        $this->userRepo->method('existsByEmail')->with('admin@inventaris.local', null)->willReturn(true);
        $this->roleRepo->method('findById')->with(1)->willReturn($adminRole);
        $this->userRepo->expects(self::never())->method('create');

        try {
            $this->service->createUser([
                'nama_lengkap' => 'Duplikat',
                'username' => 'ADMIN',
                'email' => 'ADMIN@INVENTARIS.LOCAL',
                'role_id' => 1,
                'password' => 'Password123',
                'password_confirmation' => 'Password123',
            ]);
            self::fail('Seharusnya melempar ValidationException.');
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            self::assertArrayHasKey('username', $errors);
            self::assertArrayHasKey('email', $errors);
        }
    }

    public function testCreateUserRejectsShortPasswordAndMismatchedConfirmation(): void
    {
        $role = new Role(id: 2, kodeRole: AuthConfig::ROLE_STAFF_GUDANG, namaRole: 'Staff Gudang');
        $this->userRepo->method('existsByUsername')->willReturn(false);
        $this->userRepo->method('existsByEmail')->willReturn(false);
        $this->roleRepo->method('findById')->with(2)->willReturn($role);
        $this->userRepo->expects(self::never())->method('create');

        try {
            $this->service->createUser([
                'nama_lengkap' => 'Uji Sandi',
                'username' => 'uji_sandi',
                'email' => 'uji@inventaris.local',
                'role_id' => 2,
                'password' => '1234567',
                'password_confirmation' => '1234567',
            ]);
            self::fail('Seharusnya menolak kata sandi di bawah 8 karakter.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('password', $exception->errors());
        }

        try {
            $this->service->createUser([
                'nama_lengkap' => 'Uji Konfirmasi',
                'username' => 'uji_konfirmasi',
                'email' => 'uji2@inventaris.local',
                'role_id' => 2,
                'password' => 'Rahasia123',
                'password_confirmation' => 'Beda12345',
            ]);
            self::fail('Seharusnya menolak konfirmasi kata sandi yang tidak cocok.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('password_confirmation', $exception->errors());
        }
    }

    public function testUpdateUserRejectsSelfDeactivationEvenIfOtherAdminsExist(): void
    {
        $adminUser = $this->makeUser(id: 1, roleId: 1, roleKode: AuthConfig::ROLE_ADMIN, isActive: true);
        $adminRole = new Role(id: 1, kodeRole: AuthConfig::ROLE_ADMIN, namaRole: 'Admin');

        $this->userRepo->method('findById')->with(1)->willReturn($adminUser);
        $this->userRepo->method('existsByUsername')->willReturn(false);
        $this->userRepo->method('existsByEmail')->willReturn(false);
        $this->roleRepo->method('findById')->with(1)->willReturn($adminRole);
        $this->userRepo->method('countActiveAdmins')->with(1)->willReturn(2);
        $this->userRepo->expects(self::never())->method('update');

        try {
            $this->service->updateUser(1, [
                'nama_lengkap' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin@inventaris.local',
                'role_id' => 1,
                'is_active' => '0',
            ], actorUserId: 1);
            self::fail('Seharusnya menolak penonaktifan akun sendiri.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('is_active', $exception->errors());
            self::assertStringContainsString('sendiri', (string) $exception->firstError('is_active'));
        }
    }

    public function testUpdateUserRejectsDemotingLastActiveAdmin(): void
    {
        $adminUser = $this->makeUser(id: 1, roleId: 1, roleKode: AuthConfig::ROLE_ADMIN, isActive: true);
        $staffRole = new Role(id: 2, kodeRole: AuthConfig::ROLE_STAFF_GUDANG, namaRole: 'Staff Gudang');

        $this->userRepo->method('findById')->with(1)->willReturn($adminUser);
        $this->userRepo->method('existsByUsername')->willReturn(false);
        $this->userRepo->method('existsByEmail')->willReturn(false);
        $this->roleRepo->method('findById')->with(2)->willReturn($staffRole);
        $this->userRepo->expects(self::once())->method('countActiveAdmins')->with(1)->willReturn(0);
        $this->userRepo->expects(self::never())->method('update');

        try {
            $this->service->updateUser(1, [
                'nama_lengkap' => 'Administrator',
                'username' => 'admin',
                'email' => 'admin@inventaris.local',
                'role_id' => 2,
                'is_active' => '1',
            ], actorUserId: 1);
            self::fail('Seharusnya menolak penurunan peran Admin aktif terakhir.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('role_id', $exception->errors());
        }
    }

    public function testUpdateUserAllowsDemotingAdminWhenAnotherActiveAdminExists(): void
    {
        $adminUser = $this->makeUser(id: 1, roleId: 1, roleKode: AuthConfig::ROLE_ADMIN, isActive: true);
        $staffRole = new Role(id: 2, kodeRole: AuthConfig::ROLE_STAFF_GUDANG, namaRole: 'Staff Gudang');

        $this->userRepo->method('findById')->with(1)->willReturn($adminUser);
        $this->userRepo->method('existsByUsername')->willReturn(false);
        $this->userRepo->method('existsByEmail')->willReturn(false);
        $this->roleRepo->method('findById')->with(2)->willReturn($staffRole);
        $this->userRepo->expects(self::once())->method('countActiveAdmins')->with(1)->willReturn(1);
        $this->userRepo->expects(self::once())
            ->method('update')
            ->with(1, self::callback(static function (array $payload): bool {
                self::assertSame(2, $payload['role_id']);
                self::assertArrayNotHasKey('password_hash', $payload);

                return true;
            }))
            ->willReturn(true);

        $this->service->updateUser(1, [
            'nama_lengkap' => 'Administrator',
            'username' => 'admin',
            'email' => 'admin@inventaris.local',
            'role_id' => 2,
            'password' => '',
            'is_active' => '1',
        ], actorUserId: 1);
    }

    public function testToggleActiveBlocksSelfLockoutAndLastActiveAdminDeactivation(): void
    {
        $adminUser = $this->makeUser(id: 1, roleId: 1, roleKode: AuthConfig::ROLE_ADMIN, isActive: true);
        $this->userRepo->method('findById')->with(1)->willReturn($adminUser);
        $this->userRepo->expects(self::never())->method('setActive');

        // Self-lockout oleh admin sendiri
        try {
            $this->service->toggleActive(1, actorUserId: 1);
            self::fail('Seharusnya menolak admin menonaktifkan diri sendiri.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('is_active', $exception->errors());
        }

        // Nonaktifkan Admin aktif terakhir oleh aktor lain
        $this->userRepo->expects(self::once())->method('countActiveAdmins')->with(1)->willReturn(0);
        try {
            $this->service->toggleActive(1, actorUserId: 99);
            self::fail('Seharusnya menolak menonaktifkan Admin aktif terakhir.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('is_active', $exception->errors());
        }
    }

    public function testToggleActiveTogglesOtherUserSuccessfully(): void
    {
        $staffUser = $this->makeUser(id: 5, roleId: 2, roleKode: AuthConfig::ROLE_STAFF_GUDANG, isActive: true);
        $this->userRepo->method('findById')->with(5)->willReturn($staffUser);
        $this->userRepo->expects(self::once())
            ->method('setActive')
            ->with(5, false)
            ->willReturn(true);

        $newState = $this->service->toggleActive(5, actorUserId: 1);
        self::assertFalse($newState);
    }

    public function testFindUserOrFailThrowsNotFoundWhenMissing(): void
    {
        $this->userRepo->method('findById')->with(999)->willReturn(null);

        $this->expectException(NotFoundException::class);
        $this->service->findUserOrFail(999);
    }

    private function makeUser(int $id, int $roleId, string $roleKode, bool $isActive): User
    {
        return new User(
            id: $id,
            roleId: $roleId,
            namaLengkap: 'User ' . $id,
            username: 'user' . $id,
            email: 'user' . $id . '@inventaris.local',
            passwordHash: password_hash('Password123', PASSWORD_DEFAULT),
            isActive: $isActive,
            roleKode: $roleKode,
            roleNama: AuthConfig::roleLabel($roleKode),
        );
    }
}
