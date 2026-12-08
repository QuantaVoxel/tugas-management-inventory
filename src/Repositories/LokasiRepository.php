<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use Venom\AldoInventoryManagement\Models\Lokasi;

/**
 * Repository akses data lokasi penyimpanan lintas PostgreSQL dan MySQL 8+.
 */
class LokasiRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_lokasi' => 'l.kode_lokasi',
        'nama_lokasi' => 'l.nama_lokasi',
        'is_active' => 'l.is_active',
        'created_at' => 'l.created_at',
        'total_barang' => 'total_barang',
    ];

    public function findById(int $id): ?Lokasi
    {
        $stmt = $this->pdo->prepare(
            'SELECT l.id, l.kode_lokasi, l.nama_lokasi, l.keterangan,
                    l.is_active, l.created_at, l.updated_at,
                    COUNT(b.id) AS total_barang
             FROM lokasi l
             LEFT JOIN barang b ON b.lokasi_id = l.id
             WHERE l.id = :id
             GROUP BY l.id, l.kode_lokasi, l.nama_lokasi, l.keterangan, l.is_active, l.created_at, l.updated_at
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Lokasi::fromArray($row) : null;
    }

    /**
     * Mengambil daftar lokasi aktif untuk dropdown form barang, update operasional, & filter.
     *
     * @return list<Lokasi>
     */
    public function allActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kode_lokasi, nama_lokasi, keterangan, is_active, created_at, updated_at, 0 AS total_barang
             FROM lokasi
             WHERE is_active = :is_active
             ORDER BY nama_lokasi ASC, id ASC'
        );
        $this->bindBool($stmt, ':is_active', true);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): Lokasi => Lokasi::fromArray($row),
            $rows
        ));
    }

    /**
     * Mengambil daftar lokasi terpaginasi dengan pencarian case-insensitive dan filter status.
     *
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Lokasi>,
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
        string $sort = 'nama_lokasi',
        string $dir = 'ASC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('l.kode_lokasi', ':search_kode'),
                $this->caseInsensitiveLikeExpr('l.nama_lokasi', ':search_nama'),
                $this->caseInsensitiveLikeExpr('l.keterangan', ':search_keterangan')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_nama'] = $pattern;
            $params[':search_keterangan'] = $pattern;
        }

        $activeFilter = $this->normalizeBooleanFilter($filters['status'] ?? $filters['is_active'] ?? null);
        if ($activeFilter !== null) {
            $conditions[] = 'l.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'nama_lokasi', 'ASC');

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM lokasi l {$whereClause}"
        );
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT l.id, l.kode_lokasi, l.nama_lokasi, l.keterangan,
                           l.is_active, l.created_at, l.updated_at,
                           COUNT(b.id) AS total_barang
                    FROM lokasi l
                    LEFT JOIN barang b ON b.lokasi_id = l.id
                    {$whereClause}
                    GROUP BY l.id, l.kode_lokasi, l.nama_lokasi, l.keterangan, l.is_active, l.created_at, l.updated_at
                    ORDER BY {$orderBy}, l.id ASC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): Lokasi => Lokasi::fromArray($row),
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

        $sql = 'SELECT 1 FROM lokasi WHERE UPPER(kode_lokasi) = :kode';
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

    public function countReferencedBarang(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM barang WHERE lokasi_id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *     kode_lokasi: string,
     *     nama_lokasi: string,
     *     keterangan: ?string,
     *     is_active: bool
     * } $data
     */
    public function create(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO lokasi (
                    kode_lokasi, nama_lokasi, keterangan, is_active, created_at, updated_at
                ) VALUES (
                    :kode_lokasi, :nama_lokasi, :keterangan, :is_active, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kode_lokasi' => strtoupper(trim((string) $data['kode_lokasi'])),
            ':nama_lokasi' => trim((string) $data['nama_lokasi']),
            ':keterangan' => $data['keterangan'] ?? null,
            ':is_active' => (bool) $data['is_active'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'lokasi');
    }

    /**
     * @param array{
     *     kode_lokasi: string,
     *     nama_lokasi: string,
     *     keterangan: ?string,
     *     is_active: bool
     * } $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE lokasi
             SET kode_lokasi = :kode_lokasi,
                 nama_lokasi = :nama_lokasi,
                 keterangan = :keterangan,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->bindValue(':kode_lokasi', strtoupper(trim((string) $data['kode_lokasi'])), PDO::PARAM_STR);
        $stmt->bindValue(':nama_lokasi', trim((string) $data['nama_lokasi']), PDO::PARAM_STR);
        if (($data['keterangan'] ?? null) === null) {
            $stmt->bindValue(':keterangan', null, PDO::PARAM_NULL);
        } else {
            $stmt->bindValue(':keterangan', (string) $data['keterangan'], PDO::PARAM_STR);
        }
        $this->bindBool($stmt, ':is_active', (bool) $data['is_active']);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE lokasi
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
        $stmt = $this->pdo->prepare('DELETE FROM lokasi WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }
}
