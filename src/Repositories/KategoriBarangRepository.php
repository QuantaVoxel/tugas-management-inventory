<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use Venom\AldoInventoryManagement\Models\KategoriBarang;

/**
 * Repository akses data kategori barang lintas PostgreSQL dan MySQL 8+.
 */
class KategoriBarangRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_kategori' => 'k.kode_kategori',
        'nama_kategori' => 'k.nama_kategori',
        'is_active' => 'k.is_active',
        'created_at' => 'k.created_at',
        'total_barang' => 'total_barang',
    ];

    public function findById(int $id): ?KategoriBarang
    {
        $stmt = $this->pdo->prepare(
            'SELECT k.id, k.kode_kategori, k.nama_kategori, k.deskripsi,
                    k.is_active, k.created_at, k.updated_at,
                    COUNT(b.id) AS total_barang
             FROM kategori_barang k
             LEFT JOIN barang b ON b.kategori_id = k.id
             WHERE k.id = :id
             GROUP BY k.id, k.kode_kategori, k.nama_kategori, k.deskripsi, k.is_active, k.created_at, k.updated_at
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? KategoriBarang::fromArray($row) : null;
    }

    /**
     * Mengambil daftar kategori aktif untuk dropdown form barang & filter.
     *
     * @return list<KategoriBarang>
     */
    public function allActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kode_kategori, nama_kategori, deskripsi, is_active, created_at, updated_at, 0 AS total_barang
             FROM kategori_barang
             WHERE is_active = :is_active
             ORDER BY nama_kategori ASC, id ASC'
        );
        $this->bindBool($stmt, ':is_active', true);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): KategoriBarang => KategoriBarang::fromArray($row),
            $rows
        ));
    }

    /**
     * Mengambil daftar kategori terpaginasi dengan pencarian case-insensitive dan filter status.
     *
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<KategoriBarang>,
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
        string $sort = 'nama_kategori',
        string $dir = 'ASC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('k.kode_kategori', ':search_kode'),
                $this->caseInsensitiveLikeExpr('k.nama_kategori', ':search_nama'),
                $this->caseInsensitiveLikeExpr('k.deskripsi', ':search_deskripsi')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_nama'] = $pattern;
            $params[':search_deskripsi'] = $pattern;
        }

        $activeFilter = $this->normalizeBooleanFilter($filters['status'] ?? $filters['is_active'] ?? null);
        if ($activeFilter !== null) {
            $conditions[] = 'k.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'nama_kategori', 'ASC');

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM kategori_barang k {$whereClause}"
        );
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT k.id, k.kode_kategori, k.nama_kategori, k.deskripsi,
                           k.is_active, k.created_at, k.updated_at,
                           COUNT(b.id) AS total_barang
                    FROM kategori_barang k
                    LEFT JOIN barang b ON b.kategori_id = k.id
                    {$whereClause}
                    GROUP BY k.id, k.kode_kategori, k.nama_kategori, k.deskripsi, k.is_active, k.created_at, k.updated_at
                    ORDER BY {$orderBy}, k.id ASC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): KategoriBarang => KategoriBarang::fromArray($row),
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

    public function existsByKode(string $kode, ?int $excludeId = null): bool
    {
        $normalized = strtoupper(trim($kode));
        if ($normalized === '') {
            return false;
        }

        $sql = 'SELECT 1 FROM kategori_barang WHERE UPPER(kode_kategori) = :kode';
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':kode', $normalized, PDO::PARAM_STR);
        if ($excludeId !== null) {
            $stmt->bindValue(':exclude_id', $excludeId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    public function existsByNama(string $nama, ?int $excludeId = null): bool
    {
        $normalized = strtolower(trim($nama));
        if ($normalized === '') {
            return false;
        }

        $sql = 'SELECT 1 FROM kategori_barang WHERE LOWER(nama_kategori) = :nama';
        if ($excludeId !== null) {
            $sql .= ' AND id <> :exclude_id';
        }
        $sql .= ' LIMIT 1';

        $stmt = $this->pdo->prepare($sql);
        $stmt->bindValue(':nama', $normalized, PDO::PARAM_STR);
        if ($excludeId !== null) {
            $stmt->bindValue(':exclude_id', $excludeId, PDO::PARAM_INT);
        }
        $stmt->execute();

        return $stmt->fetchColumn() !== false;
    }

    public function countReferencedBarang(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM barang WHERE kategori_id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *     kode_kategori: string,
     *     nama_kategori: string,
     *     deskripsi: ?string,
     *     is_active: bool
     * } $data
     */
    public function create(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO kategori_barang (
                    kode_kategori, nama_kategori, deskripsi, is_active, created_at, updated_at
                ) VALUES (
                    :kode_kategori, :nama_kategori, :deskripsi, :is_active, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kode_kategori' => strtoupper(trim((string) $data['kode_kategori'])),
            ':nama_kategori' => trim((string) $data['nama_kategori']),
            ':deskripsi' => $data['deskripsi'] ?? null,
            ':is_active' => (bool) $data['is_active'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'kategori_barang');
    }

    /**
     * @param array{
     *     kode_kategori: string,
     *     nama_kategori: string,
     *     deskripsi: ?string,
     *     is_active: bool
     * } $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE kategori_barang
             SET kode_kategori = :kode_kategori,
                 nama_kategori = :nama_kategori,
                 deskripsi = :deskripsi,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->bindValue(':kode_kategori', strtoupper(trim((string) $data['kode_kategori'])), PDO::PARAM_STR);
        $stmt->bindValue(':nama_kategori', trim((string) $data['nama_kategori']), PDO::PARAM_STR);
        if (($data['deskripsi'] ?? null) === null) {
            $stmt->bindValue(':deskripsi', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':deskripsi', (string) $data['deskripsi'], PDO::PARAM_STR);
        }
        $this->bindBool($stmt, ':is_active', (bool) $data['is_active']);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE kategori_barang
             SET is_active = :is_active, updated_at = :updated_at
             WHERE id = :id'
        );
        $this->bindBool($stmt, ':is_active', $isActive);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function delete(int $id): bool
    {
        $stmt = $this->pdo->prepare('DELETE FROM kategori_barang WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }
}
