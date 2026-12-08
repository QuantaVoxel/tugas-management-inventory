<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use InvalidArgumentException;
use PDO;
use PDOStatement;
use Venom\AldoInventoryManagement\Models\Barang;

/**
 * Repository akses data barang/aset dan operasi stok atomik lintas PostgreSQL dan MySQL 8+.
 */
class BarangRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_barang' => 'b.kode_barang',
        'nama_barang' => 'b.nama_barang',
        'nama_kategori' => 'k.nama_kategori',
        'nama_lokasi' => 'l.nama_lokasi',
        'jenis_barang' => 'b.jenis_barang',
        'stok' => 'b.stok',
        'stok_minimum' => 'b.stok_minimum',
        'kondisi' => 'b.kondisi',
        'harga_satuan' => 'b.harga_satuan',
        'is_active' => 'b.is_active',
        'created_at' => 'b.created_at',
        'updated_at' => 'b.updated_at',
    ];

    public function findById(int $id): ?Barang
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.kategori_id, b.lokasi_id, b.kode_barang, b.nama_barang,
                    b.jenis_barang, b.satuan, b.stok, b.stok_minimum, b.kondisi,
                    b.harga_satuan, b.keterangan, b.is_active, b.created_at, b.updated_at,
                    k.kode_kategori, k.nama_kategori,
                    l.kode_lokasi, l.nama_lokasi
             FROM barang b
             INNER JOIN kategori_barang k ON k.id = b.kategori_id
             INNER JOIN lokasi l ON l.id = b.lokasi_id
             WHERE b.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? Barang::fromArray($row) : null;
    }

    /**
     * Mengambil daftar barang aktif untuk dropdown transaksi masuk/keluar.
     *
     * @return list<Barang>
     */
    public function allActive(): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT b.id, b.kategori_id, b.lokasi_id, b.kode_barang, b.nama_barang,
                    b.jenis_barang, b.satuan, b.stok, b.stok_minimum, b.kondisi,
                    b.harga_satuan, b.keterangan, b.is_active, b.created_at, b.updated_at,
                    k.kode_kategori, k.nama_kategori,
                    l.kode_lokasi, l.nama_lokasi
             FROM barang b
             INNER JOIN kategori_barang k ON k.id = b.kategori_id
             INNER JOIN lokasi l ON l.id = b.lokasi_id
             WHERE b.is_active = :is_active
             ORDER BY b.nama_barang ASC, b.id ASC'
        );
        $this->bindBool($stmt, ':is_active', true);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): Barang => Barang::fromArray($row),
            $rows
        ));
    }

    /**
     * Mengambil daftar barang terpaginasi dengan pencarian SKU/nama dan filter multi-kriteria.
     *
     * @param array{
     *     search?: string,
     *     status_stok?: string|null,
     *     kategori_id?: int|string|null,
     *     lokasi_id?: int|string|null,
     *     jenis_barang?: string|null,
     *     kondisi?: string|null,
     *     status?: string|null,
     *     is_active?: bool|string|int|null
     * } $filters
     * @return array{
     *     items: list<Barang>,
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
        string $sort = 'nama_barang',
        string $dir = 'ASC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s)',
                $this->caseInsensitiveLikeExpr('b.kode_barang', ':search_kode'),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ':search_nama')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_nama'] = $pattern;
        }

        $stockStatus = strtolower(trim((string) ($filters['status_stok'] ?? '')));
        match ($stockStatus) {
            'habis', 'out_of_stock' => $conditions[] = 'b.stok = 0',
            'menipis', 'low_stock' => $conditions[] = '(b.stok > 0 AND b.stok <= b.stok_minimum)',
            'tersedia', 'available' => $conditions[] = 'b.stok > b.stok_minimum',
            'kritis' => $conditions[] = 'b.stok <= b.stok_minimum',
            default => null,
        };

        $kategoriId = $filters['kategori_id'] ?? null;
        if (is_numeric($kategoriId) && (int) $kategoriId > 0) {
            $conditions[] = 'b.kategori_id = :kategori_id';
            $params[':kategori_id'] = (int) $kategoriId;
        }

        $lokasiId = $filters['lokasi_id'] ?? null;
        if (is_numeric($lokasiId) && (int) $lokasiId > 0) {
            $conditions[] = 'b.lokasi_id = :lokasi_id';
            $params[':lokasi_id'] = (int) $lokasiId;
        }

        $jenisBarang = strtolower(trim((string) ($filters['jenis_barang'] ?? '')));
        if (in_array($jenisBarang, Barang::JENIS_OPTIONS, true)) {
            $conditions[] = 'b.jenis_barang = :jenis_barang';
            $params[':jenis_barang'] = $jenisBarang;
        }

        $kondisi = strtolower(trim((string) ($filters['kondisi'] ?? '')));
        if (in_array($kondisi, Barang::KONDISI_OPTIONS, true)) {
            $conditions[] = 'b.kondisi = :kondisi';
            $params[':kondisi'] = $kondisi;
        }

        $activeFilter = $this->normalizeBooleanFilter($filters['status'] ?? $filters['is_active'] ?? null);
        if ($activeFilter !== null) {
            $conditions[] = 'b.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'nama_barang', 'ASC');

        $baseJoin = 'FROM barang b
                     INNER JOIN kategori_barang k ON k.id = b.kategori_id
                     INNER JOIN lokasi l ON l.id = b.lokasi_id';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) {$baseJoin} {$whereClause}");
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT b.id, b.kategori_id, b.lokasi_id, b.kode_barang, b.nama_barang,
                           b.jenis_barang, b.satuan, b.stok, b.stok_minimum, b.kondisi,
                           b.harga_satuan, b.keterangan, b.is_active, b.created_at, b.updated_at,
                           k.kode_kategori, k.nama_kategori,
                           l.kode_lokasi, l.nama_lokasi
                    {$baseJoin}
                    {$whereClause}
                    ORDER BY {$orderBy}, b.id ASC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): Barang => Barang::fromArray($row),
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

    /**
     * Menghitung ringkasan jumlah barang berdasarkan status stok (untuk filter chip UI).
     *
     * @return array{semua: int, tersedia: int, menipis: int, habis: int, kritis: int}
     */
    public function countByStockStatus(?bool $onlyActive = null): array
    {
        $where = '';
        if ($onlyActive !== null) {
            $where = 'WHERE is_active = :is_active';
        }

        $sql = "SELECT
                    COUNT(*) AS semua,
                    COALESCE(SUM(CASE WHEN stok > stok_minimum THEN 1 ELSE 0 END), 0) AS tersedia,
                    COALESCE(SUM(CASE WHEN stok > 0 AND stok <= stok_minimum THEN 1 ELSE 0 END), 0) AS menipis,
                    COALESCE(SUM(CASE WHEN stok = 0 THEN 1 ELSE 0 END), 0) AS habis,
                    COALESCE(SUM(CASE WHEN stok <= stok_minimum THEN 1 ELSE 0 END), 0) AS kritis
                FROM barang
                {$where}";

        $stmt = $this->pdo->prepare($sql);
        if ($onlyActive !== null) {
            $this->bindBool($stmt, ':is_active', $onlyActive);
        }
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) {
            return ['semua' => 0, 'tersedia' => 0, 'menipis' => 0, 'habis' => 0, 'kritis' => 0];
        }

        return [
            'semua' => (int) ($row['semua'] ?? 0),
            'tersedia' => (int) ($row['tersedia'] ?? 0),
            'menipis' => (int) ($row['menipis'] ?? 0),
            'habis' => (int) ($row['habis'] ?? 0),
            'kritis' => (int) ($row['kritis'] ?? 0),
        ];
    }

    public function existsByKode(string $kode, ?int $excludeId = null): bool
    {
        $normalized = strtoupper(trim($kode));
        if ($normalized === '') {
            return false;
        }

        $sql = 'SELECT 1 FROM barang WHERE UPPER(kode_barang) = :kode';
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

    public function countTransactionReferences(int $id): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT
                (SELECT COUNT(*) FROM detail_barang_masuk WHERE barang_id = :id_masuk)
                + (SELECT COUNT(*) FROM detail_barang_keluar WHERE barang_id = :id_keluar) AS total_refs'
        );
        $stmt->bindValue(':id_masuk', $id, PDO::PARAM_INT);
        $stmt->bindValue(':id_keluar', $id, PDO::PARAM_INT);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Mengambil riwayat mutasi masuk & keluar untuk kartu mutasi pada detail barang.
     *
     * @return array{
     *     items: list<array{
     *         jenis_mutasi: string,
     *         transaksi_id: int,
     *         kode_transaksi: string,
     *         tanggal_transaksi: string,
     *         pihak_terkait: string,
     *         jumlah: int,
     *         harga_satuan: ?string,
     *         status: string,
     *         petugas: string,
     *         keterangan: ?string,
     *         created_at: string
     *     }>,
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getMutationHistory(int $barangId, int $page = 1, int $perPage = 10): array
    {
        $unionSql = 'SELECT \'masuk\' AS jenis_mutasi,
                            bm.id AS transaksi_id,
                            bm.kode_transaksi,
                            bm.tanggal_masuk AS tanggal_transaksi,
                            p.nama_pemasok AS pihak_terkait,
                            dm.jumlah,
                            dm.harga_satuan,
                            bm.status,
                            u.nama_lengkap AS petugas,
                            dm.keterangan,
                            bm.created_at
                     FROM detail_barang_masuk dm
                     INNER JOIN barang_masuk bm ON bm.id = dm.barang_masuk_id
                     INNER JOIN pemasok p ON p.id = bm.pemasok_id
                     INNER JOIN users u ON u.id = bm.user_id
                     WHERE dm.barang_id = :barang_id_masuk
                     UNION ALL
                     SELECT \'keluar\' AS jenis_mutasi,
                            bk.id AS transaksi_id,
                            bk.kode_transaksi,
                            bk.tanggal_keluar AS tanggal_transaksi,
                            bk.penerima AS pihak_terkait,
                            dk.jumlah,
                            NULL AS harga_satuan,
                            bk.status,
                            u.nama_lengkap AS petugas,
                            dk.keterangan,
                            bk.created_at
                     FROM detail_barang_keluar dk
                     INNER JOIN barang_keluar bk ON bk.id = dk.barang_keluar_id
                     INNER JOIN users u ON u.id = bk.user_id
                     WHERE dk.barang_id = :barang_id_keluar';

        $countStmt = $this->pdo->prepare("SELECT COUNT(*) FROM ({$unionSql}) mutasi_count");
        $countStmt->bindValue(':barang_id_masuk', $barangId, PDO::PARAM_INT);
        $countStmt->bindValue(':barang_id_keluar', $barangId, PDO::PARAM_INT);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataStmt = $this->pdo->prepare(
            "SELECT jenis_mutasi, transaksi_id, kode_transaksi, tanggal_transaksi,
                    pihak_terkait, jumlah, harga_satuan, status, petugas, keterangan, created_at
             FROM ({$unionSql}) mutasi
             ORDER BY tanggal_transaksi DESC, created_at DESC, transaksi_id DESC
             {$this->paginationClause()}"
        );
        $dataStmt->bindValue(':barang_id_masuk', $barangId, PDO::PARAM_INT);
        $dataStmt->bindValue(':barang_id_keluar', $barangId, PDO::PARAM_INT);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'jenis_mutasi' => (string) $row['jenis_mutasi'],
                'transaksi_id' => (int) $row['transaksi_id'],
                'kode_transaksi' => (string) $row['kode_transaksi'],
                'tanggal_transaksi' => (string) $row['tanggal_transaksi'],
                'pihak_terkait' => (string) $row['pihak_terkait'],
                'jumlah' => (int) $row['jumlah'],
                'harga_satuan' => $row['harga_satuan'] !== null && $row['harga_satuan'] !== ''
                    ? number_format((float) $row['harga_satuan'], 2, '.', '')
                    : null,
                'status' => (string) $row['status'],
                'petugas' => (string) $row['petugas'],
                'keterangan' => isset($row['keterangan']) && trim((string) $row['keterangan']) !== ''
                    ? (string) $row['keterangan']
                    : null,
                'created_at' => (string) $row['created_at'],
            ];
        }

        return [
            'items' => $items,
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * @param array{
     *     kategori_id: int,
     *     lokasi_id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     jenis_barang: string,
     *     satuan: string,
     *     stok: int,
     *     stok_minimum: int,
     *     kondisi: string,
     *     harga_satuan: ?string,
     *     keterangan: ?string,
     *     is_active: bool
     * } $data
     */
    public function create(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO barang (
                    kategori_id, lokasi_id, kode_barang, nama_barang, jenis_barang,
                    satuan, stok, stok_minimum, kondisi, harga_satuan, keterangan,
                    is_active, created_at, updated_at
                ) VALUES (
                    :kategori_id, :lokasi_id, :kode_barang, :nama_barang, :jenis_barang,
                    :satuan, :stok, :stok_minimum, :kondisi, :harga_satuan, :keterangan,
                    :is_active, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kategori_id' => (int) $data['kategori_id'],
            ':lokasi_id' => (int) $data['lokasi_id'],
            ':kode_barang' => strtoupper(trim((string) $data['kode_barang'])),
            ':nama_barang' => trim((string) $data['nama_barang']),
            ':jenis_barang' => (string) $data['jenis_barang'],
            ':satuan' => trim((string) $data['satuan']),
            ':stok' => (int) $data['stok'],
            ':stok_minimum' => (int) $data['stok_minimum'],
            ':kondisi' => (string) $data['kondisi'],
            ':harga_satuan' => $data['harga_satuan'],
            ':keterangan' => $data['keterangan'] ?? null,
            ':is_active' => (bool) $data['is_active'],
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'barang');
    }

    /**
     * Memperbarui profil master barang tanpa mengubah saldo stok secara langsung.
     *
     * @param array{
     *     kategori_id: int,
     *     lokasi_id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     jenis_barang: string,
     *     satuan: string,
     *     stok_minimum: int,
     *     kondisi: string,
     *     harga_satuan: ?string,
     *     keterangan: ?string,
     *     is_active: bool
     * } $data
     */
    public function update(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE barang
             SET kategori_id = :kategori_id,
                 lokasi_id = :lokasi_id,
                 kode_barang = :kode_barang,
                 nama_barang = :nama_barang,
                 jenis_barang = :jenis_barang,
                 satuan = :satuan,
                 stok_minimum = :stok_minimum,
                 kondisi = :kondisi,
                 harga_satuan = :harga_satuan,
                 keterangan = :keterangan,
                 is_active = :is_active,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->bindValue(':kategori_id', (int) $data['kategori_id'], PDO::PARAM_INT);
        $stmt->bindValue(':lokasi_id', (int) $data['lokasi_id'], PDO::PARAM_INT);
        $stmt->bindValue(':kode_barang', strtoupper(trim((string) $data['kode_barang'])), PDO::PARAM_STR);
        $stmt->bindValue(':nama_barang', trim((string) $data['nama_barang']), PDO::PARAM_STR);
        $stmt->bindValue(':jenis_barang', (string) $data['jenis_barang'], PDO::PARAM_STR);
        $stmt->bindValue(':satuan', trim((string) $data['satuan']), PDO::PARAM_STR);
        $stmt->bindValue(':stok_minimum', (int) $data['stok_minimum'], PDO::PARAM_INT);
        $stmt->bindValue(':kondisi', (string) $data['kondisi'], PDO::PARAM_STR);
        $this->bindNullableString($stmt, ':harga_satuan', $data['harga_satuan']);
        $this->bindNullableString($stmt, ':keterangan', $data['keterangan'] ?? null);
        $this->bindBool($stmt, ':is_active', (bool) $data['is_active']);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Pembaruan operasional harian (khusus Staff Gudang / Admin):
     * ketat hanya mengubah lokasi_id, kondisi, dan keterangan tanpa menyentuh stok.
     *
     * @param array{
     *     lokasi_id: int,
     *     kondisi: string,
     *     keterangan: ?string
     * } $data
     */
    public function updateOperationalInfo(int $id, array $data): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE barang
             SET lokasi_id = :lokasi_id,
                 kondisi = :kondisi,
                 keterangan = :keterangan,
                 updated_at = :updated_at
             WHERE id = :id'
        );

        $stmt->bindValue(':lokasi_id', (int) $data['lokasi_id'], PDO::PARAM_INT);
        $stmt->bindValue(':kondisi', (string) $data['kondisi'], PDO::PARAM_STR);
        $this->bindNullableString($stmt, ':keterangan', $data['keterangan'] ?? null);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    public function setActive(int $id, bool $isActive): bool
    {
        $stmt = $this->pdo->prepare(
            'UPDATE barang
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
        $stmt = $this->pdo->prepare('DELETE FROM barang WHERE id = :id');
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Mengunci baris barang secara deterministik (ORDER BY id ASC FOR UPDATE)
     * di dalam transaksi PDO untuk mencegah deadlock dan race condition stok.
     *
     * @param list<int>|array<int|string> $ids
     * @return array<int, Barang> Peta [barang_id => Barang]
     */
    public function lockByIdsForUpdate(array $ids): array
    {
        $uniqueIds = [];
        foreach ($ids as $id) {
            $intId = (int) $id;
            if ($intId > 0) {
                $uniqueIds[$intId] = $intId;
            }
        }

        if ($uniqueIds === []) {
            return [];
        }

        $sortedIds = array_values($uniqueIds);
        sort($sortedIds, SORT_NUMERIC);

        $placeholders = implode(', ', array_fill(0, count($sortedIds), '?'));
        $driverName = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lockClause = $driverName === 'sqlite' ? '' : ' ' . $this->dialect->forUpdateClause();

        $sql = "SELECT b.id, b.kategori_id, b.lokasi_id, b.kode_barang, b.nama_barang,
                       b.jenis_barang, b.satuan, b.stok, b.stok_minimum, b.kondisi,
                       b.harga_satuan, b.keterangan, b.is_active, b.created_at, b.updated_at,
                       k.kode_kategori, k.nama_kategori,
                       l.kode_lokasi, l.nama_lokasi
                FROM barang b
                INNER JOIN kategori_barang k ON k.id = b.kategori_id
                INNER JOIN lokasi l ON l.id = b.lokasi_id
                WHERE b.id IN ({$placeholders})
                ORDER BY b.id ASC{$lockClause}";

        $stmt = $this->pdo->prepare($sql);
        foreach ($sortedIds as $index => $barangId) {
            $stmt->bindValue($index + 1, $barangId, PDO::PARAM_INT);
        }
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        $locked = [];
        foreach ($rows as $row) {
            $barang = Barang::fromArray($row);
            $locked[$barang->id] = $barang;
        }

        return $locked;
    }

    /**
     * Menambah stok barang secara atomik (digunakan oleh BarangMasuk & Void BarangKeluar).
     */
    public function incrementStock(int $id, int $qty): bool
    {
        if ($qty <= 0) {
            throw new InvalidArgumentException('Jumlah penambahan stok harus lebih dari 0.');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE barang
             SET stok = stok + :qty,
                 updated_at = :updated_at
             WHERE id = :id'
        );
        $stmt->bindValue(':qty', $qty, PDO::PARAM_INT);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }

    /**
     * Mengurangi stok barang dengan guard kondisi WHERE stok >= :qty_guard (anti-stok negatif).
     */
    public function decrementStockGuarded(int $id, int $qty): bool
    {
        if ($qty <= 0) {
            throw new InvalidArgumentException('Jumlah pengurangan stok harus lebih dari 0.');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE barang
             SET stok = stok - :qty_sub,
                 updated_at = :updated_at
             WHERE id = :id
               AND stok >= :qty_guard'
        );
        $stmt->bindValue(':qty_sub', $qty, PDO::PARAM_INT);
        $stmt->bindValue(':updated_at', $this->now(), PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':qty_guard', $qty, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }

    private function bindNullableString(PDOStatement $stmt, string $param, ?string $value): void
    {
        if ($value === null || trim($value) === '') {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);

            return;
        }

        $stmt->bindValue($param, trim($value), PDO::PARAM_STR);
    }
}
