<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use Venom\AldoInventoryManagement\Models\Role;

/**
 * Repository data peran (roles) beserta statistik jumlah pengguna per peran.
 */
class RoleRepository extends BaseRepository
{
    /**
     * @return list<Role>
     */
    public function all(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kode_role, nama_role, deskripsi, created_at, updated_at
             FROM roles
             ORDER BY id ASC'
        );
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): Role => Role::fromArray($row),
            $rows
        ));
    }

    /**
     * Mengambil daftar 3 peran baku beserta total dan jumlah pengguna aktif di masing-masing peran.
     *
     * @return list<Role>
     */
    public function allWithUserCounts(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                r.id,
                r.kode_role,
                r.nama_role,
                r.deskripsi,
                r.created_at,
                r.updated_at,
                COUNT(u.id) AS total_users,
                COUNT(CASE WHEN u.is_active = TRUE THEN 1 END) AS active_users
             FROM roles r
             LEFT JOIN users u ON u.role_id = r.id
             GROUP BY r.id, r.kode_role, r.nama_role, r.deskripsi, r.created_at, r.updated_at
             ORDER BY r.id ASC'
        );
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): Role => Role::fromArray($row),
            $rows
        ));
    }

    public function findById(int $id): ?Role
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kode_role, nama_role, deskripsi, created_at, updated_at
             FROM roles
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Role::fromArray($row) : null;
    }

    public function findByKode(string $kodeRole): ?Role
    {
        $normalized = strtolower(trim($kodeRole));
        if ($normalized === '') {
            return null;
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, kode_role, nama_role, deskripsi, created_at, updated_at
             FROM roles
             WHERE kode_role = :kode_role
             LIMIT 1'
        );
        $stmt->bindValue(':kode_role', $normalized, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Role::fromArray($row) : null;
    }
}
