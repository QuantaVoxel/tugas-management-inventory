<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Tests\Unit\Repositories;

use PDO;
use PHPUnit\Framework\TestCase;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Database\MysqlDialect;
use Venom\AldoInventoryManagement\Core\Database\PgsqlDialect;
use Venom\AldoInventoryManagement\Repositories\BaseRepository;
use Venom\AldoInventoryManagement\Repositories\RoleRepository;
use Venom\AldoInventoryManagement\Repositories\UserRepository;

/**
 * Pengujian BaseRepository, RoleRepository, dan UserRepository (portabilitas PgSQL/MySQL & SQLite PDO).
 */
final class UserRoleRepositoryTest extends TestCase
{
    private PDO $pdo;
    private RoleRepository $roleRepo;
    private UserRepository $userRepo;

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
             (1, 'admin', 'Admin', 'Pengelola penuh', '{$now}', '{$now}'),
             (2, 'staff_gudang', 'Staff Gudang', 'Operasional gudang', '{$now}', '{$now}'),
             (3, 'pimpinan', 'Pimpinan', 'Viewer laporan', '{$now}', '{$now}')"
        );

        $dialect = new MysqlDialect();
        $this->roleRepo = new RoleRepository($this->pdo, $dialect);
        $this->userRepo = new UserRepository($this->pdo, $dialect);
    }

    public function testBaseRepositoryEscapesWildcardsAndWhitelistsOrderByForBothDialects(): void
    {
        $pgProbe = new class ($this->pdo, new PgsqlDialect()) extends BaseRepository {
            public function exposeEscape(string $v): string
            {
                return $this->escapeLike($v);
            }

            /** @param array<string, string>|list<string> $allowed */
            public function exposeOrder(string $sort, string $dir, array $allowed, string $def): string
            {
                return $this->resolveOrderBy($sort, $dir, $allowed, $def);
            }

            public function exposeLike(string $col, string $param): string
            {
                return $this->caseInsensitiveLikeExpr($col, $param);
            }
        };

        $myProbe = new class ($this->pdo, new MysqlDialect()) extends BaseRepository {
            /** @param array<string, string>|list<string> $allowed */
            public function exposeOrder(string $sort, string $dir, array $allowed, string $def): string
            {
                return $this->resolveOrderBy($sort, $dir, $allowed, $def);
            }

            public function exposeLike(string $col, string $param): string
            {
                return $this->caseInsensitiveLikeExpr($col, $param);
            }
        };

        self::assertSame('100\\%\\_test\\\\ok', $pgProbe->exposeEscape('100%_test\\ok'));
        self::assertSame('u.username ILIKE :kw', $pgProbe->exposeLike('u.username', ':kw'));
        self::assertSame('u.username LIKE :kw', $myProbe->exposeLike('u.username', ':kw'));

        $allowed = ['nama' => 'u.nama_lengkap', 'email' => 'u.email'];
        self::assertSame('"u"."email" DESC', $pgProbe->exposeOrder('email', 'desc', $allowed, 'nama'));
        self::assertSame('`u`.`email` DESC', $myProbe->exposeOrder('email', 'desc', $allowed, 'nama'));

        // Percobaan injeksi kolom/arah pada ORDER BY harus fallback ke whitelist
        self::assertSame('"u"."nama_lengkap" ASC', $pgProbe->exposeOrder('id; DROP TABLE users', 'ASC; --', $allowed, 'nama'));
    }

    public function testUserAndRoleRepositoriesCrudPaginationAndCounts(): void
    {
        $adminId = $this->userRepo->create([
            'role_id' => 1,
            'nama_lengkap' => 'Admin Utama',
            'username' => 'admin',
            'email' => 'admin@inventaris.local',
            'password_hash' => password_hash('AdminPass123', PASSWORD_DEFAULT),
            'is_active' => true,
        ]);

        $staffId = $this->userRepo->create([
            'role_id' => 2,
            'nama_lengkap' => 'Budi Santoso',
            'username' => 'budi_100%',
            'email' => 'budi@inventaris.local',
            'password_hash' => password_hash('StaffPass123', PASSWORD_DEFAULT),
            'is_active' => false,
        ]);

        self::assertGreaterThan(0, $adminId);
        self::assertGreaterThan($adminId, $staffId);

        // Role counts
        $roles = $this->roleRepo->allWithUserCounts();
        self::assertCount(3, $roles);
        self::assertSame(1, $roles[0]->totalUsers);
        self::assertSame(1, $roles[0]->activeUsers);
        self::assertSame(1, $roles[1]->totalUsers);
        self::assertSame(0, $roles[1]->activeUsers);
        self::assertSame(0, $roles[2]->totalUsers);

        // Lookup by username/email & auth status
        $found = $this->userRepo->findByUsernameOrEmail('ADMIN@INVENTARIS.LOCAL');
        self::assertNotNull($found);
        self::assertSame($adminId, $found->id);
        self::assertSame(AuthConfig::ROLE_ADMIN, $found->roleKode);

        $authStatus = $this->userRepo->findAuthStatusById($staffId);
        self::assertNotNull($authStatus);
        self::assertFalse($authStatus['is_active']);

        // Uniqueness checks with exclusion
        self::assertTrue($this->userRepo->existsByUsername('ADMIN'));
        self::assertFalse($this->userRepo->existsByUsername('ADMIN', $adminId));
        self::assertTrue($this->userRepo->existsByEmail('budi@inventaris.local'));
        self::assertFalse($this->userRepo->existsByEmail('budi@inventaris.local', $staffId));

        // Active admin count
        self::assertSame(1, $this->userRepo->countActiveAdmins());
        self::assertSame(0, $this->userRepo->countActiveAdmins($adminId));

        // Search substring across username/nama/email (note: SQLite LIKE without ESCAPE treats '\' literally,
        // whereas PgSQL/MySQL use '\' as default LIKE/ILIKE escape tested above via escapeLike)
        $searchResult = $this->userRepo->paginate(['search' => 'budi'], 1, 10);
        self::assertSame(1, $searchResult['total']);
        self::assertSame($staffId, $searchResult['items'][0]->id);

        // Filter active/inactive
        $inactiveResult = $this->userRepo->paginate(['status' => 'inactive'], 1, 10);
        self::assertSame(1, $inactiveResult['total']);
        self::assertSame($staffId, $inactiveResult['items'][0]->id);

        // Toggle active & update
        self::assertTrue($this->userRepo->setActive($staffId, true));
        self::assertTrue((bool) $this->userRepo->findById($staffId)?->isActive);

        self::assertTrue($this->userRepo->updateLastLoginAt($adminId, '2026-12-09 06:30:00'));
        self::assertSame('2026-12-09 06:30:00', $this->userRepo->findById($adminId)?->lastLoginAt);
    }
}
