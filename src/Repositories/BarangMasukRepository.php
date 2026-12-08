<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use PDOStatement;
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Models\DetailBarangMasuk;

/**
 * Repository akses data transaksi barang masuk & detail item lintas PostgreSQL dan MySQL 8+.
 */
class BarangMasukRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_transaksi' => 'bm.kode_transaksi',
        'tanggal_masuk' => 'bm.tanggal_masuk',
        'nama_pemasok' => 'p.nama_pemasok',
        'status' => 'bm.status',
        'petugas_nama' => 'u.nama_lengkap',
        'created_at' => 'bm.created_at',
    ];

    public function findHeaderById(int $id): ?BarangMasuk
    {
        $stmt = $this->pdo->prepare(
            'SELECT bm.id, bm.kode_transaksi, bm.tanggal_masuk, bm.pemasok_id, bm.user_id,
                    bm.no_referensi, bm.status, bm.catatan, bm.dibatalkan_oleh, bm.dibatalkan_pada,
                    bm.alasan_batal, bm.created_at, bm.updated_at,
                    p.kode_pemasok, p.nama_pemasok,
                    u.nama_lengkap AS petugas_nama,
                    ub.nama_lengkap AS dibatalkan_oleh_nama
             FROM barang_masuk bm
             INNER JOIN pemasok p ON p.id = bm.pemasok_id
             INNER JOIN users u ON u.id = bm.user_id
             LEFT JOIN users ub ON ub.id = bm.dibatalkan_oleh
             WHERE bm.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? BarangMasuk::fromArray($row) : null;
    }

    public function findByIdWithDetails(int $id): ?BarangMasuk
    {
        $header = $this->findHeaderById($id);
        if ($header === null) {
            return null;
        }

        return $header->withDetails($this->findDetailsByHeaderId($id));
    }

    /**
     * @return list<DetailBarangMasuk>
     */
    public function findDetailsByHeaderId(int $barangMasukId): array
    {
        return $this->fetchDetails($barangMasukId, 'dm.id ASC');
    }

    /**
     * Mengambil detail transaksi masuk terurut barang_id ASC untuk penguncian anti-deadlock saat void.
     *
     * @return list<DetailBarangMasuk>
     */
    public function findDetailsOrderedByBarangId(int $barangMasukId): array
    {
        return $this->fetchDetails($barangMasukId, 'dm.barang_id ASC, dm.id ASC');
    }

    /**
     * Mengambil daftar transaksi barang masuk terpaginasi + filter tanggal, pencarian, pemasok, dan status.
     *
     * @param array{
     *     search?: string,
     *     tanggal_dari?: string|null,
     *     tanggal_sampai?: string|null,
     *     pemasok_id?: int|string|null,
     *     status?: string|null
     * } $filters
     * @return array{
     *     items: list<BarangMasuk>,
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
        string $sort = 'tanggal_masuk',
        string $dir = 'DESC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('bm.kode_transaksi', ':search_kode'),
                $this->caseInsensitiveLikeExpr('bm.no_referensi', ':search_ref'),
                $this->caseInsensitiveLikeExpr('p.nama_pemasok', ':search_pemasok_nama'),
                $this->caseInsensitiveLikeExpr('p.kode_pemasok', ':search_pemasok_kode')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_ref'] = $pattern;
            $params[':search_pemasok_nama'] = $pattern;
            $params[':search_pemasok_kode'] = $pattern;
        }

        $tanggalDari = trim((string) ($filters['tanggal_dari'] ?? ''));
        if ($this->isValidDateString($tanggalDari)) {
            $conditions[] = 'bm.tanggal_masuk >= :tanggal_dari';
            $params[':tanggal_dari'] = $tanggalDari;
        }

        $tanggalSampai = trim((string) ($filters['tanggal_sampai'] ?? ''));
        if ($this->isValidDateString($tanggalSampai)) {
            $conditions[] = 'bm.tanggal_masuk <= :tanggal_sampai';
            $params[':tanggal_sampai'] = $tanggalSampai;
        }

        $pemasokId = $filters['pemasok_id'] ?? null;
        if (is_numeric($pemasokId) && (int) $pemasokId > 0) {
            $conditions[] = 'bm.pemasok_id = :pemasok_id';
            $params[':pemasok_id'] = (int) $pemasokId;
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, BarangMasuk::STATUS_OPTIONS, true)) {
            $conditions[] = 'bm.status = :status';
            $params[':status'] = $status;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'tanggal_masuk', 'DESC');

        $countSql = "SELECT COUNT(*)
                     FROM barang_masuk bm
                     INNER JOIN pemasok p ON p.id = bm.pemasok_id
                     {$whereClause}";
        $countStmt = $this->pdo->prepare($countSql);
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT bm.id, bm.kode_transaksi, bm.tanggal_masuk, bm.pemasok_id, bm.user_id,
                           bm.no_referensi, bm.status, bm.catatan, bm.dibatalkan_oleh, bm.dibatalkan_pada,
                           bm.alasan_batal, bm.created_at, bm.updated_at,
                           p.kode_pemasok, p.nama_pemasok,
                           u.nama_lengkap AS petugas_nama,
                           ub.nama_lengkap AS dibatalkan_oleh_nama,
                           COUNT(dm.id) AS total_items,
                           COALESCE(SUM(dm.jumlah), 0) AS total_unit,
                           SUM(CASE WHEN dm.harga_satuan IS NOT NULL THEN dm.jumlah * dm.harga_satuan ELSE NULL END) AS total_nilai
                    FROM barang_masuk bm
                    INNER JOIN pemasok p ON p.id = bm.pemasok_id
                    INNER JOIN users u ON u.id = bm.user_id
                    LEFT JOIN users ub ON ub.id = bm.dibatalkan_oleh
                    LEFT JOIN detail_barang_masuk dm ON dm.barang_masuk_id = bm.id
                    {$whereClause}
                    GROUP BY bm.id, bm.kode_transaksi, bm.tanggal_masuk, bm.pemasok_id, bm.user_id,
                             bm.no_referensi, bm.status, bm.catatan, bm.dibatalkan_oleh, bm.dibatalkan_pada,
                             bm.alasan_batal, bm.created_at, bm.updated_at,
                             p.kode_pemasok, p.nama_pemasok, u.nama_lengkap, ub.nama_lengkap
                    ORDER BY {$orderBy}, bm.created_at DESC, bm.id DESC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): BarangMasuk => BarangMasuk::fromArray($row),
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
     * Menghasilkan nomor dokumen BM-YYYYMMDD-XXXX aman tabrakan.
     */
    public function generateKodeTransaksi(string $tanggalMasuk, int $sequenceOffset = 0): string
    {
        $datePart = str_replace('-', '', trim($tanggalMasuk));
        if (preg_match('/^\d{8}$/', $datePart) !== 1) {
            $datePart = date('Ymd');
        }

        $prefix = 'BM-' . $datePart . '-';
        $stmt = $this->pdo->prepare(
            'SELECT kode_transaksi
             FROM barang_masuk
             WHERE kode_transaksi LIKE :prefix'
        );
        $stmt->bindValue(':prefix', $this->escapeLike($prefix) . '%', PDO::PARAM_STR);
        $stmt->execute();

        $maxSeq = 0;
        $codes = $stmt->fetchAll(PDO::FETCH_COLUMN);
        foreach ($codes as $code) {
            $codeStr = (string) $code;
            if (str_starts_with($codeStr, $prefix)) {
                $suffix = substr($codeStr, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $maxSeq = max($maxSeq, (int) $suffix);
                }
            }
        }

        $nextSeq = $maxSeq + 1 + max(0, $sequenceOffset);

        return sprintf('%s%04d', $prefix, $nextSeq);
    }

    /**
     * @param array{
     *     kode_transaksi: string,
     *     tanggal_masuk: string,
     *     pemasok_id: int,
     *     user_id: int,
     *     no_referensi: ?string,
     *     status: string,
     *     catatan: ?string
     * } $data
     */
    public function insertHeader(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO barang_masuk (
                    kode_transaksi, tanggal_masuk, pemasok_id, user_id, no_referensi,
                    status, catatan, created_at, updated_at
                ) VALUES (
                    :kode_transaksi, :tanggal_masuk, :pemasok_id, :user_id, :no_referensi,
                    :status, :catatan, :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kode_transaksi' => strtoupper(trim((string) $data['kode_transaksi'])),
            ':tanggal_masuk' => trim((string) $data['tanggal_masuk']),
            ':pemasok_id' => (int) $data['pemasok_id'],
            ':user_id' => (int) $data['user_id'],
            ':no_referensi' => $this->normalizeOptional($data['no_referensi'] ?? null),
            ':status' => (string) $data['status'],
            ':catatan' => $this->normalizeOptional($data['catatan'] ?? null),
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'barang_masuk');
    }

    /**
     * Menyimpan baris detail transaksi barang masuk secara batch terparameterisasi.
     *
     * @param list<array{
     *     barang_id: int,
     *     jumlah: int,
     *     harga_satuan: ?string,
     *     keterangan: ?string
     * }> $items
     */
    public function insertDetails(int $barangMasukId, array $items): void
    {
        if ($items === []) {
            return;
        }

        $now = $this->now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO detail_barang_masuk (
                barang_masuk_id, barang_id, jumlah, harga_satuan, keterangan, created_at
             ) VALUES (
                :barang_masuk_id, :barang_id, :jumlah, :harga_satuan, :keterangan, :created_at
             )'
        );

        foreach ($items as $item) {
            $stmt->bindValue(':barang_masuk_id', $barangMasukId, PDO::PARAM_INT);
            $stmt->bindValue(':barang_id', (int) $item['barang_id'], PDO::PARAM_INT);
            $stmt->bindValue(':jumlah', (int) $item['jumlah'], PDO::PARAM_INT);
            $this->bindNullableString($stmt, ':harga_satuan', $item['harga_satuan'] ?? null);
            $this->bindNullableString($stmt, ':keterangan', $item['keterangan'] ?? null);
            $stmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $stmt->execute();
        }
    }

    /**
     * Mengunci header transaksi masuk dengan FOR UPDATE di dalam transaksi PDO untuk void aman.
     */
    public function lockHeaderForUpdate(int $id): ?BarangMasuk
    {
        $driverName = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lockClause = $driverName === 'sqlite' ? '' : ' ' . $this->dialect->forUpdateClause();

        $stmt = $this->pdo->prepare(
            "SELECT id, kode_transaksi, tanggal_masuk, pemasok_id, user_id,
                    no_referensi, status, catatan, dibatalkan_oleh, dibatalkan_pada,
                    alasan_batal, created_at, updated_at
             FROM barang_masuk
             WHERE id = :id{$lockClause}"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? BarangMasuk::fromArray($row) : null;
    }

    public function markVoided(int $id, int $adminId, string $alasan, ?string $voidedAt = null): bool
    {
        $timestamp = $voidedAt ?? $this->now();

        $stmt = $this->pdo->prepare(
            'UPDATE barang_masuk
             SET status = :status_void,
                 dibatalkan_oleh = :admin_id,
                 dibatalkan_pada = :dibatalkan_pada,
                 alasan_batal = :alasan_batal,
                 updated_at = :updated_at
             WHERE id = :id
               AND status = :status_selesai'
        );

        $stmt->bindValue(':status_void', BarangMasuk::STATUS_DIBATALKAN, PDO::PARAM_STR);
        $stmt->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
        $stmt->bindValue(':dibatalkan_pada', $timestamp, PDO::PARAM_STR);
        $stmt->bindValue(':alasan_batal', trim($alasan), PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $timestamp, PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':status_selesai', BarangMasuk::STATUS_SELESAI, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }

    /**
     * @return list<DetailBarangMasuk>
     */
    private function fetchDetails(int $barangMasukId, string $orderByClause): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT dm.id, dm.barang_masuk_id, dm.barang_id, dm.jumlah, dm.harga_satuan,
                    dm.keterangan, dm.created_at,
                    b.kode_barang, b.nama_barang, b.satuan, b.stok AS stok_saat_ini,
                    l.nama_lokasi
             FROM detail_barang_masuk dm
             INNER JOIN barang b ON b.id = dm.barang_id
             INNER JOIN lokasi l ON l.id = b.lokasi_id
             WHERE dm.barang_masuk_id = :barang_masuk_id
             ORDER BY {$orderByClause}"
        );
        $stmt->bindValue(':barang_masuk_id', $barangMasukId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): DetailBarangMasuk => DetailBarangMasuk::fromArray($row),
            $rows
        ));
    }

    private function bindNullableString(PDOStatement $stmt, string $param, ?string $value): void
    {
        $normalized = $this->normalizeOptional($value);
        if ($normalized === null) {
            $stmt->bindValue($param, null, PDO::PARAM_NULL);

            return;
        }

        $stmt->bindValue($param, $normalized, PDO::PARAM_STR);
    }

    private function normalizeOptional(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function isValidDateString(string $value): bool
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) === 1;
    }
}
