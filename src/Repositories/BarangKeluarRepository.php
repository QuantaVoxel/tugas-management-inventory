<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use PDO;
use PDOStatement;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Models\DetailBarangKeluar;

/**
 * Repository akses data transaksi barang keluar & detail item lintas PostgreSQL dan MySQL 8+.
 */
class BarangKeluarRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const SORTABLE_COLUMNS = [
        'kode_transaksi' => 'bk.kode_transaksi',
        'tanggal_keluar' => 'bk.tanggal_keluar',
        'penerima' => 'bk.penerima',
        'status' => 'bk.status',
        'petugas_nama' => 'u.nama_lengkap',
        'created_at' => 'bk.created_at',
    ];

    public function findHeaderById(int $id): ?BarangKeluar
    {
        $stmt = $this->pdo->prepare(
            'SELECT bk.id, bk.kode_transaksi, bk.tanggal_keluar, bk.user_id, bk.penerima,
                    bk.status, bk.catatan, bk.dibatalkan_oleh, bk.dibatalkan_pada,
                    bk.alasan_batal, bk.created_at, bk.updated_at,
                    u.nama_lengkap AS petugas_nama,
                    ub.nama_lengkap AS dibatalkan_oleh_nama
             FROM barang_keluar bk
             INNER JOIN users u ON u.id = bk.user_id
             LEFT JOIN users ub ON ub.id = bk.dibatalkan_oleh
             WHERE bk.id = :id
             LIMIT 1'
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? BarangKeluar::fromArray($row) : null;
    }

    public function findByIdWithDetails(int $id): ?BarangKeluar
    {
        $header = $this->findHeaderById($id);
        if ($header === null) {
            return null;
        }

        return $header->withDetails($this->findDetailsByHeaderId($id));
    }

    /**
     * @return list<DetailBarangKeluar>
     */
    public function findDetailsByHeaderId(int $barangKeluarId): array
    {
        return $this->fetchDetails($barangKeluarId, 'dk.id ASC');
    }

    /**
     * Mengambil detail transaksi keluar terurut barang_id ASC untuk penguncian anti-deadlock saat void.
     *
     * @return list<DetailBarangKeluar>
     */
    public function findDetailsOrderedByBarangId(int $barangKeluarId): array
    {
        return $this->fetchDetails($barangKeluarId, 'dk.barang_id ASC, dk.id ASC');
    }

    /**
     * Mengambil daftar transaksi barang keluar terpaginasi + filter tanggal, pencarian, penerima, dan status.
     *
     * @param array{
     *     search?: string,
     *     penerima?: string,
     *     tanggal_dari?: string|null,
     *     tanggal_sampai?: string|null,
     *     status?: string|null
     * } $filters
     * @return array{
     *     items: list<BarangKeluar>,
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
        string $sort = 'tanggal_keluar',
        string $dir = 'DESC',
    ): array {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('bk.kode_transaksi', ':search_kode'),
                $this->caseInsensitiveLikeExpr('bk.penerima', ':search_penerima'),
                $this->caseInsensitiveLikeExpr('bk.catatan', ':search_catatan')
            );
            $params[':search_kode'] = $pattern;
            $params[':search_penerima'] = $pattern;
            $params[':search_catatan'] = $pattern;
        }

        $penerima = trim((string) ($filters['penerima'] ?? ''));
        if ($penerima !== '') {
            $conditions[] = $this->caseInsensitiveLikeExpr('bk.penerima', ':filter_penerima');
            $params[':filter_penerima'] = $this->likePattern($penerima);
        }

        $tanggalDari = trim((string) ($filters['tanggal_dari'] ?? ''));
        if ($this->isValidDateString($tanggalDari)) {
            $conditions[] = 'bk.tanggal_keluar >= :tanggal_dari';
            $params[':tanggal_dari'] = $tanggalDari;
        }

        $tanggalSampai = trim((string) ($filters['tanggal_sampai'] ?? ''));
        if ($this->isValidDateString($tanggalSampai)) {
            $conditions[] = 'bk.tanggal_keluar <= :tanggal_sampai';
            $params[':tanggal_sampai'] = $tanggalSampai;
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, BarangKeluar::STATUS_OPTIONS, true)) {
            $conditions[] = 'bk.status = :status';
            $params[':status'] = $status;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';
        $orderBy = $this->resolveOrderBy($sort, $dir, self::SORTABLE_COLUMNS, 'tanggal_keluar', 'DESC');

        $countSql = "SELECT COUNT(*)
                     FROM barang_keluar bk
                     {$whereClause}";
        $countStmt = $this->pdo->prepare($countSql);
        $this->bindTypedValues($countStmt, $params);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        $meta = $this->normalizePagination($page, $perPage, $total);

        $dataSql = "SELECT bk.id, bk.kode_transaksi, bk.tanggal_keluar, bk.user_id, bk.penerima,
                           bk.status, bk.catatan, bk.dibatalkan_oleh, bk.dibatalkan_pada,
                           bk.alasan_batal, bk.created_at, bk.updated_at,
                           u.nama_lengkap AS petugas_nama,
                           ub.nama_lengkap AS dibatalkan_oleh_nama,
                           COUNT(dk.id) AS total_items,
                           COALESCE(SUM(dk.jumlah), 0) AS total_unit
                    FROM barang_keluar bk
                    INNER JOIN users u ON u.id = bk.user_id
                    LEFT JOIN users ub ON ub.id = bk.dibatalkan_oleh
                    LEFT JOIN detail_barang_keluar dk ON dk.barang_keluar_id = bk.id
                    {$whereClause}
                    GROUP BY bk.id, bk.kode_transaksi, bk.tanggal_keluar, bk.user_id, bk.penerima,
                             bk.status, bk.catatan, bk.dibatalkan_oleh, bk.dibatalkan_pada,
                             bk.alasan_batal, bk.created_at, bk.updated_at,
                             u.nama_lengkap, ub.nama_lengkap
                    ORDER BY {$orderBy}, bk.created_at DESC, bk.id DESC
                    {$this->paginationClause()}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        $dataStmt->execute();

        $rows = $dataStmt->fetchAll(PDO::FETCH_ASSOC);
        $items = array_values(array_map(
            static fn (array $row): BarangKeluar => BarangKeluar::fromArray($row),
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
     * Menghasilkan nomor dokumen BK-YYYYMMDD-XXXX aman tabrakan.
     */
    public function generateKodeTransaksi(string $tanggalKeluar, int $sequenceOffset = 0): string
    {
        $datePart = str_replace('-', '', trim($tanggalKeluar));
        if (preg_match('/^\d{8}$/', $datePart) !== 1) {
            $datePart = date('Ymd');
        }

        $prefix = 'BK-' . $datePart . '-';
        $stmt = $this->pdo->prepare(
            'SELECT kode_transaksi
             FROM barang_keluar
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
     *     tanggal_keluar: string,
     *     user_id: int,
     *     penerima: string,
     *     status: string,
     *     catatan: ?string
     * } $data
     */
    public function insertHeader(array $data): int
    {
        $now = $this->now();

        $sql = 'INSERT INTO barang_keluar (
                    kode_transaksi, tanggal_keluar, user_id, penerima, status, catatan,
                    created_at, updated_at
                ) VALUES (
                    :kode_transaksi, :tanggal_keluar, :user_id, :penerima, :status, :catatan,
                    :created_at, :updated_at
                )';

        return $this->insertAndGetId($sql, [
            ':kode_transaksi' => strtoupper(trim((string) $data['kode_transaksi'])),
            ':tanggal_keluar' => trim((string) $data['tanggal_keluar']),
            ':user_id' => (int) $data['user_id'],
            ':penerima' => trim((string) $data['penerima']),
            ':status' => (string) $data['status'],
            ':catatan' => $this->normalizeOptional($data['catatan'] ?? null),
            ':created_at' => $now,
            ':updated_at' => $now,
        ], 'barang_keluar');
    }

    /**
     * Menyimpan baris detail transaksi barang keluar secara batch terparameterisasi.
     *
     * @param list<array{
     *     barang_id: int,
     *     jumlah: int,
     *     keterangan: ?string
     * }> $items
     */
    public function insertDetails(int $barangKeluarId, array $items): void
    {
        if ($items === []) {
            return;
        }

        $now = $this->now();
        $stmt = $this->pdo->prepare(
            'INSERT INTO detail_barang_keluar (
                barang_keluar_id, barang_id, jumlah, keterangan, created_at
             ) VALUES (
                :barang_keluar_id, :barang_id, :jumlah, :keterangan, :created_at
             )'
        );

        foreach ($items as $item) {
            $stmt->bindValue(':barang_keluar_id', $barangKeluarId, PDO::PARAM_INT);
            $stmt->bindValue(':barang_id', (int) $item['barang_id'], PDO::PARAM_INT);
            $stmt->bindValue(':jumlah', (int) $item['jumlah'], PDO::PARAM_INT);
            $this->bindNullableString($stmt, ':keterangan', $item['keterangan'] ?? null);
            $stmt->bindValue(':created_at', $now, PDO::PARAM_STR);
            $stmt->execute();
        }
    }

    /**
     * Mengunci header transaksi keluar dengan FOR UPDATE di dalam transaksi PDO untuk void aman.
     */
    public function lockHeaderForUpdate(int $id): ?BarangKeluar
    {
        $driverName = (string) $this->pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
        $lockClause = $driverName === 'sqlite' ? '' : ' ' . $this->dialect->forUpdateClause();

        $stmt = $this->pdo->prepare(
            "SELECT id, kode_transaksi, tanggal_keluar, user_id, penerima, status, catatan,
                    dibatalkan_oleh, dibatalkan_pada, alasan_batal, created_at, updated_at
             FROM barang_keluar
             WHERE id = :id{$lockClause}"
        );
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC);

        return is_array($row) ? BarangKeluar::fromArray($row) : null;
    }

    public function markVoided(int $id, int $adminId, string $alasan, ?string $voidedAt = null): bool
    {
        $timestamp = $voidedAt ?? $this->now();

        $stmt = $this->pdo->prepare(
            'UPDATE barang_keluar
             SET status = :status_void,
                 dibatalkan_oleh = :admin_id,
                 dibatalkan_pada = :dibatalkan_pada,
                 alasan_batal = :alasan_batal,
                 updated_at = :updated_at
             WHERE id = :id
               AND status = :status_selesai'
        );

        $stmt->bindValue(':status_void', BarangKeluar::STATUS_DIBATALKAN, PDO::PARAM_STR);
        $stmt->bindValue(':admin_id', $adminId, PDO::PARAM_INT);
        $stmt->bindValue(':dibatalkan_pada', $timestamp, PDO::PARAM_STR);
        $stmt->bindValue(':alasan_batal', trim($alasan), PDO::PARAM_STR);
        $stmt->bindValue(':updated_at', $timestamp, PDO::PARAM_STR);
        $stmt->bindValue(':id', $id, PDO::PARAM_INT);
        $stmt->bindValue(':status_selesai', BarangKeluar::STATUS_SELESAI, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->rowCount() === 1;
    }

    /**
     * @return list<DetailBarangKeluar>
     */
    private function fetchDetails(int $barangKeluarId, string $orderByClause): array
    {
        $stmt = $this->pdo->prepare(
            "SELECT dk.id, dk.barang_keluar_id, dk.barang_id, dk.jumlah,
                    dk.keterangan, dk.created_at,
                    b.kode_barang, b.nama_barang, b.satuan, b.stok AS stok_saat_ini,
                    l.nama_lokasi
             FROM detail_barang_keluar dk
             INNER JOIN barang b ON b.id = dk.barang_id
             INNER JOIN lokasi l ON l.id = b.lokasi_id
             WHERE dk.barang_keluar_id = :barang_keluar_id
             ORDER BY {$orderByClause}"
        );
        $stmt->bindValue(':barang_keluar_id', $barangKeluarId, PDO::PARAM_INT);
        $stmt->execute();

        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        return array_values(array_map(
            static fn (array $row): DetailBarangKeluar => DetailBarangKeluar::fromArray($row),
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
