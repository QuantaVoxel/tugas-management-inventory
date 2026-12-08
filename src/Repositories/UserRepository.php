<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Models\User;

/**
 * Repository akses data pengguna (users) lintas PostgreSQL dan MySQL 8+.
 */
class UserRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'nama_lengkap' => 'u.nama_lengkap',
        'username' => 'u.username',
        'email' => 'u.email',
        'role_nama' => 'r.nama_role',
        'is_active' => 'u.is_active',
        'last_login_at' => 'u.last_login_at',
        'created_at' => 'u.created_at',
    ];

    /**
     * Mengambil status aktif dan peran terkini pengguna untuk verifikasi AuthMiddleware per request.
     *
     * @return array{
     *     id: int,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     is_active: bool,
     *     role_kode: string,
     *     role_nama: string
     * }|null
     */
    public function findAuthStatusById(int $id): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.nama_lengkap, u.username, u.email, u.is_active,
                    r.kode_role AS role_kode, r.nama_role AS role_nama
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return null;
        }

        return [
            'id' => (int) $row['id'],
            'nama_lengkap' => (string) $row['nama_lengkap'],
            'username' => (string) $row['username'],
            'email' => (string) $row['email'],
            'is_active' => $this->toBool($row['is_active'] ?? false),
            'role_kode' => (string) $row['role_kode'],
            'role_nama' => (string) $row['role_nama'],
        ];
    }

    public function findByUsernameOrEmail(string $identifier): ?User
    {
        $normalized = strtolower(trim($identifier));
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.role_id, u.nama_lengkap, u.username, u.email, u.password_hash,
                    u.is_active, u.last_login_at, u.created_at, u.updated_at,
                    r.kode_role AS role_kode, r.nama_role AS role_nama
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE LOWER(u.username) = :username OR LOWER(u.email) = :email
             LIMIT 1'
        );
        $stmt->bindValue(':username', $normalized, PDO::PARAM_STR);
        $stmt->bindValue(':email', $normalized, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? User::fromArray($row) : null;
    }

    public function findById(int $id): ?User
    {
        $stmt = $this->pdo->prepare(
            'SELECT u.id, u.role_id, u.nama_lengkap, u.username, u.email, u.password_hash,
                    u.is_active, u.last_login_at, u.created_at, u.updated_at,
                    r.kode_role AS role_kode, r.nama_role AS role_nama
             FROM users u
             INNER JOIN roles r ON r.id = u.role_id
             WHERE u.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? User::fromArray($row) : null;
    }

    /**
     * Mengambil daftar pengguna terpaginasi dengan pencarian, filter peran/status, dan pengurutan aman.
     *
     * @param array{
     *     search?: string,
     *     role_id?: int|string|null,
     *     role_kode?: string|null,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<User>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function paginate(
        array $filters = [],
        int $page = 1,
        int $perPage = 10,
        string $sort = 'nama_lengkap',
        string $dir = 'ASC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('u.nama_lengkap', ':search_nama'),
                $this->caseInsensitiveLikeExpr('u.username', ':search_username'),
                $this->caseInsensitiveLikeExpr('u.email', ':search_email')
            );
            $params[':search_nama'] = $pattern;
            $params[':search_username'] = $pattern;
            $params[':search_email'] = $pattern;
        }

        $roleId = $filters['role_id'] ?? null;
        if (is_numeric($roleId) && (int) $roleId > 0) {
            $conditions[] = 'u.role_id = :role_id';
            $params[':role_id'] = (int) $roleId;
        }

        $roleKode = trim((string) ($filters['role_kode'] ?? ''));
        if ($roleKode !== '') {
            $conditions[] = 'r.kode_role = :role_kode';
            $params[':role_kode'] = strtolower($roleKode);
        }

        $activeFilter = $this->parseActiveFilter($filters['status'] ?? $filters['is_active'] ?? null);
        if ($activeFilter !== null) {
            $conditions[] = 'u.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'nama_lengkap', 'ASC');

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM users u INNER JOIN roles r ON r.id = u.role_id {$whereClause}"
        );
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT u.id, u.role_id, u.nama_lengkap, u.username, u.email, u.password_hash,
                           u.is_active, u.last_login_at, u.created_at, u.updated_at,
                           r.kode_role AS role_kode, r.nama_role AS role_nama
                    FROM users u
                    INNER JOIN roles r ON r.id = u.role_id
                    {$whereClause}
                    ORDER BY {$orderBy}, u.id ASC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): User => User::fromArray($row),
            $rows
        ));

        return [
            'items' => $items,
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    public function existsByUsername(string $username, ?int $excludeUserId = null): bool
    {
        $normalized = strtolower(trim($username));
        if ($normalized === '') {
            return false;
        }

        $sql = 'SELECT 1 FROM users WHERE LOWER(username) = :username';
        if ($excludeUserId !== null) {
            $sql .= ' AND id <> :exclude_id';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':username', $normalized, PDO::PARAM_STR);
        if ($excludeUserId !== null) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    public function existsByEmail(string $email, ?int $excludeUserId = null): bool
    {
        $normalized = strtolower(trim($email));
        if ($normalized === '') {
            return false;
        }

        $sql = 'SELECT 1 FROM users WHERE LOWER(email) = :email';
        if ($excludeUserId !== null) {
            $sql .= ' AND id <> :exclude_id';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':email', $normalized, PDO::PARAM_STR);
        if ($excludeUserId !== null) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    public function countActiveAdmins(?int $excludeUserId = null): int
    {
        $sql = 'SELECT COUNT(*)
                FROM users u
                INNER JOIN roles r ON r.id = u.role_id
                WHERE r.kode_role = :role_kode AND u.is_active = :is_active';

        if ($excludeUserId !== null) {
            $sql .= ' AND u.id <> :exclude_id';
        }

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':role_kode', AuthConfig::ROLE_ADMIN, PDO::PARAM_STR);
        $this->bindBool($stmt, ':is_active', true);
        if ($excludeUserId !== null) {
            $stmt->bindValue(':exclude_id', $excludeUserId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *     role_id: int,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     password_hash: string,
     *     is_active: bool
     * } $data
     */
    public function create(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO users (
                    role_id, nama_lengkap, username, email, password_hash, is_active, created_at, updated_at
                ) VALUES (
                    :role_id, :nama_lengkap, :username, :email, :password_hash, :is_active, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':role_id' => (int) $data['role_id'],
            ':nama_lengkap' => (string) $data['nama_lengkap'],
            ':username' => strtolower(trim((string) $data['username'])),
            ':email' => strtolower(trim((string) $data['email'])),
            ':password_hash' => (string) $data['password_hash'],
            ':is_active' => (bool) $data['is_active'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'users');
    }

    /**
     * @param array{
     *     role_id: int,
     *     nama_lengkap: string,
     *     username: string,
     *     email: string,
     *     is_active: bool,
     *     password_hash?: ?string
     * } $data
     */
    public function update(int $id, array $data): bool
    {
        $now = $this->now();
        $hasPassword = isset($data['password_hash']) && $data['password_hash'] !== '';

        $sql = 'UPDATE users
                SET role_id = :role_id,
                    nama_lengkap = :nama_lengkap,
                    username = :username,
                    email = :email,
                    is_active = :is_active,
                    updated_at = :updated_at'
            . ($hasPassword ? ', password_hash = :password_hash' : '')
            . ' WHERE id = :id';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':role_id', (int) $data['role_id'], PDO::PARAM_INT);
        $stmt->bindValue(':nama_lengkap', (string) $data['nama_lengkap'], PDO::PARAM_STR);
        $stmt->bindValue(':username', strtolower(trim((string) $data['username'])), PDO::PARAM_STR);
        $stmt->bindValue(':email', strtolower(trim((string) $data['email'])), PDO::PARAM_STR);
        $this->bindBool($stmt, ':is_active', (bool) $data['is_active']);
        $stmt->bindValue(':updated_at', $now, PDO::PARAM_STR);
        if ($hasPassword) {
            $stmt->bindValue(':password_hash', (string) $data['password_hash'], PDO::PARAM_STR);
        }
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET is_active = :is_active, updated_at = :updated_at
             WHERE id = :id'
        );
        $this->bindBool($stmt, ':is_active', $isActive);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function updatePasswordHash(int $id, string $passwordHash): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET password_hash = :password_hash, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->bindValue(':password_hash', $passwordHash, PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function updateLastLoginAt(int $id, ?string $timestamp = null): bool
    {
        $loginAt = $timestamp ?? $this->now();

        $stmt = $this->pdo->prepare(
            'UPDATE users
             SET last_login_at = :last_login_at, updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->bindValue(':last_login_at', $loginAt, PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $loginAt, PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    private function parseActiveFilter(mixed $raw): ?bool
    {
        if (is_bool($raw)) {
            return $raw;
        }

        if ($raw === null) {
            return null;
        }

        $normalized = strtolower(trim((string) $raw));
        if ($normalized === '' || $normalized === 'all' || $normalized === 'semua') {
            return null;
        }

        if (in_array($normalized, ['1', 'true', 'active', 'aktif'], true)) {
            return true;
        }

        if (in_array($normalized, ['0', 'false', 'inactive', 'nonaktif'], true)) {
            return false;
        }

        return null;
    }
}
