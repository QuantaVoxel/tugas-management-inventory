<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use Venom\AldoInventoryManagement\Models\Pemasok;

/**
 * Repository akses data pemasok lintas PostgreSQL dan MySQL 8+.
 */
class PemasokRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_pemasok' => 'p.kode_pemasok',
        'nama_pemasok' => 'p.nama_pemasok',
        'kontak_pic' => 'p.kontak_pic',
        'is_active' => 'p.is_active',
        'created_at' => 'p.created_at',
        'total_barang_masuk' => 'total_barang_masuk',
    ];

    public function findById(int $id): ?Pemasok
    {
        $stmt = $this->pdo->prepare(
            'SELECT p.id, p.kode_pemasok, p.nama_pemasok, p.kontak_pic, p.telepon,
                    p.email, p.alamat, p.catatan, p.is_active, p.created_at, p.updated_at,
                    COUNT(bm.id) AS total_barang_masuk
             FROM pemasok p
             LEFT JOIN barang_masuk bm ON bm.pemasok_id = p.id
             WHERE p.id = :id
             GROUP BY p.id, p.kode_pemasok, p.nama_pemasok, p.kontak_pic, p.telepon,
                      p.email, p.alamat, p.catatan, p.is_active, p.created_at, p.updated_at
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Pemasok::fromArray($row) : null;
    }

    /**
     * Mengambil daftar pemasok aktif untuk dropdown transaksi barang masuk.
     *
     * @return list<Pemasok>
     */
    public function allActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, kode_pemasok, nama_pemasok, kontak_pic, telepon, email, alamat, catatan,
                    is_active, created_at, updated_at, 0 AS total_barang_masuk
             FROM pemasok
             WHERE is_active = :is_active
             ORDER BY nama_pemasok ASC, id ASC'
        );
        $this->bindBool($stmt, ':is_active', true);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): Pemasok => Pemasok::fromArray($row),
            $rows
        ));
    }

    /**
     * Mengambil daftar pemasok terpaginasi dengan pencarian case-insensitive dan filter status.
     *
     * @param array{
     *     search?: string,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Pemasok>,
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
        string $sort = 'nama_pemasok',
        string $dir = 'ASC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s OR %s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('p.kode_pemasok', ':search_kode'),
                $this->caseInsensitiveLikeExpr('p.nama_pemasok', ':search_nama'),
                $this->caseInsensitiveLikeExpr('p.kontak_pic', ':search_pic'),
                $this->caseInsensitiveLikeExpr('p.telepon', ':search_telepon'),
                $this->caseInsensitiveLikeExpr('p.email', ':search_email'),
                $this->caseInsensitiveLikeExpr('p.alamat', ':search_alamat')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_nama'] = $pattern;
            $params[':search_pic'] = $pattern;
            $params[':search_telepon'] = $pattern;
            $params[':search_email'] = $pattern;
            $params[':search_alamat'] = $pattern;
        }

        $activeFilter = $this->normalizeBooleanFilter($filters['status'] ?? $filters['is_active'] ?? null);
        if ($activeFilter !== null) {
            $conditions[] = 'p.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'nama_pemasok', 'ASC');

        $countStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM pemasok p {$whereClause}"
        );
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT p.id, p.kode_pemasok, p.nama_pemasok, p.kontak_pic, p.telepon,
                           p.email, p.alamat, p.catatan, p.is_active, p.created_at, p.updated_at,
                           COUNT(bm.id) AS total_barang_masuk
                    FROM pemasok p
                    LEFT JOIN barang_masuk bm ON bm.pemasok_id = p.id
                    {$whereClause}
                    GROUP BY p.id, p.kode_pemasok, p.nama_pemasok, p.kontak_pic, p.telepon,
                             p.email, p.alamat, p.catatan, p.is_active, p.created_at, p.updated_at
                    ORDER BY {$orderBy}, p.id ASC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): Pemasok => Pemasok::fromArray($row),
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

        $sql = 'SELECT 1 FROM pemasok WHERE UPPER(kode_pemasok) = :kode';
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

    public function countReferencedBarangMasuk(int $id): int
    {
        $stmt = $this->pdo->prepare('SELECT COUNT(*) FROM barang_masuk WHERE pemasok_id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * @param array{
     *     kode_pemasok: string,
     *     nama_pemasok: string,
     *     kontak_pic: ?string,
     *     telepon: ?string,
     *     email: ?string,
     *     alamat: ?string,
     *     catatan: ?string,
     *     is_active: bool
     * } $data
     */
    public function create(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO pemasok (
                    kode_pemasok, nama_pemasok, kontak_pic, telepon, email, alamat, catatan,
                    is_active, created_at, updated_at
                ) VALUES (
                    :kode_pemasok, :nama_pemasok, :kontak_pic, :telepon, :email, :alamat, :catatan,
                    :is_active, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kode_pemasok' => strtoupper(trim((string) $data['kode_pemasok'])),
            ':nama_pemasok' => trim((string) $data['nama_pemasok']),
            ':kontak_pic' => $data['kontak_pic'] ?? null,
            ':telepon' => $data['telepon'] ?? null,
            ':email' => $data['email'] !== null ? strtolower(trim($data['email'])) : null,
            ':alamat' => $data['alamat'] ?? null,
            ':catatan' => $data['catatan'] ?? null,
            ':is_active' => (bool) $data['is_active'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'pemasok');
    }

    /**
     * @param array{
     *     kode_pemasok: string,
     *     nama_pemasok: string,
     *     kontak_pic: ?string,
     *     telepon: ?string,
     *     email: ?string,
     *     alamat: ?string,
     *     catatan: ?string,
     *     is_active: bool
     * } $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE pemasok
             SET kode_pemasok = :kode_pemasok,
                 nama_pemasok = :nama_pemasok,
                 kontak_pic = :kontak_pic,
                 telepon = :telepon,
                 email = :email,
                 alamat = :alamat,
                 catatan = :catatan,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->bindValue(':kode_pemasok', strtoupper(trim((string) $data['kode_pemasok'])), PDO::PARAM_STR);
        $stmt->bindValue(':nama_pemasok', trim((string) $data['nama_pemasok']), PDO::PARAM_STR);
        $this->bindNullableString($stmt, ':kontak_pic', $data['kontak_pic'] ?? null);
        $this->bindNullableString($stmt, ':telepon', $data['telepon'] ?? null);
        $emailVal = ($data['email'] ?? null) !== null ? strtolower(trim((string) $data['email'])) : null;
        $this->bindNullableString($stmt, ':email', $emailVal);
        $this->bindNullableString($stmt, ':alamat', $data['alamat'] ?? null);
        $this->bindNullableString($stmt, ':catatan', $data['catatan'] ?? null);
        $this->bindBool($stmt, ':is_active', (bool) $data['is_active']);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE pemasok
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
        $stmt = $this->pdo->prepare('DELETE FROM pemasok WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    private function bindNullableString(\PDOStatement $stmt, string $param, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);

            return;
        }

        $stmt->bindValue($param, trim($value), PDO::PARAM_STR);
    }
}
