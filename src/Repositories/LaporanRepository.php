<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Repositories;

use DateTimeImmutable;
use PDO;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Models\BarangMasuk;

/**
 * Repository agregasi Dashboard (M2) dan Laporan 5 Tab (M9) lintas PostgreSQL & MySQL 8+.
 */
class LaporanRepository extends BaseRepository
{
    /** @var array<string, string> */
    private const MUTASI_SORTABLE = [
        'tanggal_transaksi' => 'm.tanggal_transaksi',
        'kode_transaksi' => 'm.kode_transaksi',
        'jenis_mutasi' => 'm.jenis_mutasi',
        'kode_barang' => 'm.kode_barang',
        'nama_barang' => 'm.nama_barang',
        'nama_lokasi' => 'm.nama_lokasi',
        'jumlah' => 'm.jumlah',
        'status' => 'm.status',
        'created_at' => 'm.created_at',
    ];

    /** @var array<string, string> */
    private const STOK_SORTABLE = [
        'kode_barang' => 'b.kode_barang',
        'nama_barang' => 'b.nama_barang',
        'nama_kategori' => 'k.nama_kategori',
        'nama_lokasi' => 'l.nama_lokasi',
        'jenis_barang' => 'b.jenis_barang',
        'stok' => 'b.stok',
        'stok_minimum' => 'b.stok_minimum',
        'harga_satuan' => 'b.harga_satuan',
        'kondisi' => 'b.kondisi',
    ];

    /** @var array<string, string> */
    private const MASUK_SORTABLE = [
        'tanggal_masuk' => 'bm.tanggal_masuk',
        'kode_transaksi' => 'bm.kode_transaksi',
        'nama_pemasok' => 'p.nama_pemasok',
        'kode_barang' => 'b.kode_barang',
        'nama_barang' => 'b.nama_barang',
        'nama_kategori' => 'k.nama_kategori',
        'jumlah' => 'dm.jumlah',
        'harga_satuan' => 'dm.harga_satuan',
        'status' => 'bm.status',
    ];

    /** @var array<string, string> */
    private const KELUAR_SORTABLE = [
        'tanggal_keluar' => 'bk.tanggal_keluar',
        'kode_transaksi' => 'bk.kode_transaksi',
        'penerima' => 'bk.penerima',
        'kode_barang' => 'b.kode_barang',
        'nama_barang' => 'b.nama_barang',
        'nama_kategori' => 'k.nama_kategori',
        'jumlah' => 'dk.jumlah',
        'status' => 'bk.status',
    ];

    /** @var array<string, string> */
    private const ASET_SORTABLE = [
        'kode_barang' => 'b.kode_barang',
        'nama_barang' => 'b.nama_barang',
        'nama_kategori' => 'k.nama_kategori',
        'nama_lokasi' => 'l.nama_lokasi',
        'stok' => 'b.stok',
        'kondisi' => 'b.kondisi',
        'harga_satuan' => 'b.harga_satuan',
        'updated_at' => 'b.updated_at',
    ];

    /**
     * Menghitung jumlah barang aktif yang stoknya menipis atau habis (untuk sidebar & bel topbar).
     */
    public function countCriticalStock(): int
    {
        $stmt = $this->pdo->prepare(
            'SELECT COUNT(*)
             FROM barang
             WHERE is_active = :is_active
               AND stok <= stok_minimum'
        );
        $this->bindBool($stmt, ':is_active', true);
        $stmt->execute();

        return (int) $stmt->fetchColumn();
    }

    /**
     * Mengambil metrik mentah untuk 4 kartu KPI Dashboard (hanya transaksi status 'selesai').
     *
     * @return array{
     *     total_sku: int,
     *     habis_pakai_count: int,
     *     aset_count: int,
     *     total_stok: int,
     *     lokasi_aktif_count: int,
     *     total_kritis: int,
     *     habis_count: int,
     *     menipis_count: int,
     *     aman_count: int,
     *     masuk_bulan_ini_unit: int,
     *     masuk_bulan_ini_transaksi: int,
     *     masuk_bulan_lalu_unit: int,
     *     masuk_bulan_lalu_transaksi: int,
     *     keluar_bulan_ini_unit: int,
     *     keluar_bulan_ini_transaksi: int,
     *     keluar_bulan_lalu_unit: int,
     *     keluar_bulan_lalu_transaksi: int
     * }
     */
    public function getDashboardKpiMetrics(DateTimeImmutable $referenceDate): array
    {
        $barangStmt = $this->pdo->prepare(
            'SELECT
                COUNT(*) AS total_sku,
                COALESCE(SUM(CASE WHEN jenis_barang = :jenis_hp THEN 1 ELSE 0 END), 0) AS habis_pakai_count,
                COALESCE(SUM(CASE WHEN jenis_barang = :jenis_aset THEN 1 ELSE 0 END), 0) AS aset_count,
                COALESCE(SUM(stok), 0) AS total_stok,
                COALESCE(SUM(CASE WHEN stok <= stok_minimum THEN 1 ELSE 0 END), 0) AS total_kritis,
                COALESCE(SUM(CASE WHEN stok = 0 THEN 1 ELSE 0 END), 0) AS habis_count,
                COALESCE(SUM(CASE WHEN stok > 0 AND stok <= stok_minimum THEN 1 ELSE 0 END), 0) AS menipis_count,
                COALESCE(SUM(CASE WHEN stok > stok_minimum THEN 1 ELSE 0 END), 0) AS aman_count
             FROM barang
             WHERE is_active = :is_active'
        );
        $barangStmt->bindValue(':jenis_hp', Barang::JENIS_HABIS_PAKAI, PDO::PARAM_STR);
        $barangStmt->bindValue(':jenis_aset', Barang::JENIS_ASET, PDO::PARAM_STR);
        $this->bindBool($barangStmt, ':is_active', true);
        $barangStmt->execute();
        $barangRow = $barangStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $lokasiStmt = $this->pdo->prepare(
            'SELECT COUNT(*) FROM lokasi WHERE is_active = :is_active'
        );
        $this->bindBool($lokasiStmt, ':is_active', true);
        $lokasiStmt->execute();
        $lokasiAktifCount = (int) $lokasiStmt->fetchColumn();

        $curStart = $referenceDate->modify('first day of this month')->format('Y-m-d');
        $curEnd = $referenceDate->modify('last day of this month')->format('Y-m-d');
        $prevRef = $referenceDate->modify('first day of this month')->modify('-1 month');
        $prevStart = $prevRef->format('Y-m-d');
        $prevEnd = $prevRef->modify('last day of this month')->format('Y-m-d');

        $masukCur = $this->sumMasukPeriod($curStart, $curEnd);
        $masukPrev = $this->sumMasukPeriod($prevStart, $prevEnd);
        $keluarCur = $this->sumKeluarPeriod($curStart, $curEnd);
        $keluarPrev = $this->sumKeluarPeriod($prevStart, $prevEnd);

        return [
            'total_sku' => (int) ($barangRow['total_sku'] ?? 0),
            'habis_pakai_count' => (int) ($barangRow['habis_pakai_count'] ?? 0),
            'aset_count' => (int) ($barangRow['aset_count'] ?? 0),
            'total_stok' => (int) ($barangRow['total_stok'] ?? 0),
            'lokasi_aktif_count' => $lokasiAktifCount,
            'total_kritis' => (int) ($barangRow['total_kritis'] ?? 0),
            'habis_count' => (int) ($barangRow['habis_count'] ?? 0),
            'menipis_count' => (int) ($barangRow['menipis_count'] ?? 0),
            'aman_count' => (int) ($barangRow['aman_count'] ?? 0),
            'masuk_bulan_ini_unit' => $masukCur['unit'],
            'masuk_bulan_ini_transaksi' => $masukCur['transaksi'],
            'masuk_bulan_lalu_unit' => $masukPrev['unit'],
            'masuk_bulan_lalu_transaksi' => $masukPrev['transaksi'],
            'keluar_bulan_ini_unit' => $keluarCur['unit'],
            'keluar_bulan_ini_transaksi' => $keluarCur['transaksi'],
            'keluar_bulan_lalu_unit' => $keluarPrev['unit'],
            'keluar_bulan_lalu_transaksi' => $keluarPrev['transaksi'],
        ];
    }

    /**
     * Agregasi tren barang masuk vs keluar menggunakan DatabaseDialectInterface::dateFormatPeriod().
     * Transaksi berstatus 'dibatalkan' tidak pernah dihitung.
     *
     * @return array{
     *     masuk: array<string, array{unit: int, transaksi: int}>,
     *     keluar: array<string, array{unit: int, transaksi: int}>
     * }
     */
    public function getTrendAggregates(
        string $granularity,
        string $startDate,
        string $endDate,
        ?int $kategoriId = null,
    ): array {
        $masukPeriodExpr = $this->dialect->dateFormatPeriod('bm.tanggal_masuk', $granularity);
        $keluarPeriodExpr = $this->dialect->dateFormatPeriod('bk.tanggal_keluar', $granularity);

        $masukParams = [
            ':status' => BarangMasuk::STATUS_SELESAI,
            ':start_date' => $startDate,
            ':end_date' => $endDate,
        ];
        $masukJoin = '';
        $masukKatFilter = '';
        if ($kategoriId !== null && $kategoriId > 0) {
            $masukJoin = ' INNER JOIN barang b ON b.id = dm.barang_id';
            $masukKatFilter = ' AND b.kategori_id = :kategori_id';
            $masukParams[':kategori_id'] = $kategoriId;
        }

        $masukSql = "SELECT {$masukPeriodExpr} AS periode,
                            COALESCE(SUM(dm.jumlah), 0) AS total_unit,
                            COUNT(DISTINCT bm.id) AS total_transaksi
                     FROM barang_masuk bm
                     INNER JOIN detail_barang_masuk dm ON dm.barang_masuk_id = bm.id
                     {$masukJoin}
                     WHERE bm.status = :status
                       AND bm.tanggal_masuk >= :start_date
                       AND bm.tanggal_masuk <= :end_date
                       {$masukKatFilter}
                     GROUP BY {$masukPeriodExpr}
                     ORDER BY {$masukPeriodExpr} ASC";

        $masukStmt = $this->pdo->prepare($masukSql);
        $this->bindTypedValues($masukStmt, $masukParams);
        $masukStmt->execute();

        $masukMap = [];
        foreach ($masukStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) ($row['periode'] ?? '');
            if ($key !== '') {
                $masukMap[$key] = [
                    'unit' => (int) ($row['total_unit'] ?? 0),
                    'transaksi' => (int) ($row['total_transaksi'] ?? 0),
                ];
            }
        }

        $keluarParams = [
            ':status' => BarangKeluar::STATUS_SELESAI,
            ':start_date' => $startDate,
            ':end_date' => $endDate,
        ];
        $keluarJoin = '';
        $keluarKatFilter = '';
        if ($kategoriId !== null && $kategoriId > 0) {
            $keluarJoin = ' INNER JOIN barang b ON b.id = dk.barang_id';
            $keluarKatFilter = ' AND b.kategori_id = :kategori_id';
            $keluarParams[':kategori_id'] = $kategoriId;
        }

        $keluarSql = "SELECT {$keluarPeriodExpr} AS periode,
                             COALESCE(SUM(dk.jumlah), 0) AS total_unit,
                             COUNT(DISTINCT bk.id) AS total_transaksi
                      FROM barang_keluar bk
                      INNER JOIN detail_barang_keluar dk ON dk.barang_keluar_id = bk.id
                      {$keluarJoin}
                      WHERE bk.status = :status
                        AND bk.tanggal_keluar >= :start_date
                        AND bk.tanggal_keluar <= :end_date
                        {$keluarKatFilter}
                      GROUP BY {$keluarPeriodExpr}
                      ORDER BY {$keluarPeriodExpr} ASC";

        $keluarStmt = $this->pdo->prepare($keluarSql);
        $this->bindTypedValues($keluarStmt, $keluarParams);
        $keluarStmt->execute();

        $keluarMap = [];
        foreach ($keluarStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $key = (string) ($row['periode'] ?? '');
            if ($key !== '') {
                $keluarMap[$key] = [
                    'unit' => (int) ($row['total_unit'] ?? 0),
                    'transaksi' => (int) ($row['total_transaksi'] ?? 0),
                ];
            }
        }

        return [
            'masuk' => $masukMap,
            'keluar' => $keluarMap,
        ];
    }

    /**
     * Mengambil daftar barang aktif stok kritis (stok <= stok_minimum),
     * terurut stok = 0 paling atas lalu rasio stok/stok_minimum terkecil.
     *
     * @return list<array{
     *     id: int,
     *     kode_barang: string,
     *     nama_barang: string,
     *     satuan: string,
     *     stok: int,
     *     stok_minimum: int,
     *     status_stok: string,
     *     status_stok_label: string,
     *     jenis_barang: string,
     *     kondisi: string,
     *     nama_kategori: string,
     *     kode_lokasi: string,
     *     nama_lokasi: string
     * }>
     */
    public function getCriticalStockItems(int $limit = 8): array
    {
        $safeLimit = max(1, min(100, $limit));

        $sql = "SELECT b.id, b.kode_barang, b.nama_barang, b.satuan, b.stok, b.stok_minimum,
                       b.jenis_barang, b.kondisi,
                       k.nama_kategori,
                       l.kode_lokasi, l.nama_lokasi
                FROM barang b
                INNER JOIN kategori_barang k ON k.id = b.kategori_id
                INNER JOIN lokasi l ON l.id = b.lokasi_id
                WHERE b.is_active = :is_active
                  AND b.stok <= b.stok_minimum
                ORDER BY
                    CASE WHEN b.stok = 0 THEN 0 ELSE 1 END ASC,
                    CASE WHEN b.stok_minimum > 0 THEN (b.stok * 1.0) / b.stok_minimum ELSE 1.0 END ASC,
                    b.stok ASC,
                    b.nama_barang ASC,
                    b.id ASC
                {$this->paginationClause()}";

        $stmt = $this->pdo->prepare($sql);
        $this->bindBool($stmt, ':is_active', true);
        $this->bindPagination($stmt, $safeLimit, 0);
        $stmt->execute();

        $items = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stok = (int) ($row['stok'] ?? 0);
            $stokMin = (int) ($row['stok_minimum'] ?? 0);
            $statusStok = Barang::computeStockStatus($stok, $stokMin);

            $items[] = [
                'id' => (int) $row['id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'satuan' => (string) $row['satuan'],
                'stok' => $stok,
                'stok_minimum' => $stokMin,
                'status_stok' => $statusStok,
                'status_stok_label' => Barang::stockStatusLabelFor($statusStok),
                'jenis_barang' => (string) $row['jenis_barang'],
                'kondisi' => (string) $row['kondisi'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'kode_lokasi' => (string) $row['kode_lokasi'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
            ];
        }

        return $items;
    }

    /**
     * Ringkasan sebaran inventaris per kategori & kondisi aset (GROUP BY lengkap PgSQL & MySQL).
     *
     * @return array{
     *     by_category: list<array{
     *         kategori_id: int,
     *         kode_kategori: string,
     *         nama_kategori: string,
     *         total_sku: int,
     *         total_stok: int
     *     }>,
     *     by_asset_condition: list<array{
     *         kondisi: string,
     *         kondisi_label: string,
     *         total_sku: int,
     *         total_unit: int
     *     }>
     * }
     */
    public function getInventoryDistribution(): array
    {
        $catStmt = $this->pdo->prepare(
            'SELECT k.id AS kategori_id,
                    k.kode_kategori,
                    k.nama_kategori,
                    COUNT(b.id) AS total_sku,
                    COALESCE(SUM(b.stok), 0) AS total_stok
             FROM kategori_barang k
             LEFT JOIN barang b ON b.kategori_id = k.id AND b.is_active = :barang_active
             WHERE k.is_active = :kat_active
             GROUP BY k.id, k.kode_kategori, k.nama_kategori
             ORDER BY total_stok DESC, total_sku DESC, k.nama_kategori ASC'
        );
        $this->bindBool($catStmt, ':barang_active', true);
        $this->bindBool($catStmt, ':kat_active', true);
        $catStmt->execute();

        $byCategory = [];
        foreach ($catStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $byCategory[] = [
                'kategori_id' => (int) $row['kategori_id'],
                'kode_kategori' => (string) $row['kode_kategori'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'total_sku' => (int) ($row['total_sku'] ?? 0),
                'total_stok' => (int) ($row['total_stok'] ?? 0),
            ];
        }

        $asetStmt = $this->pdo->prepare(
            'SELECT b.kondisi,
                    COUNT(*) AS total_sku,
                    COALESCE(SUM(b.stok), 0) AS total_unit
             FROM barang b
             WHERE b.is_active = :is_active
               AND b.jenis_barang = :jenis_aset
             GROUP BY b.kondisi
             ORDER BY b.kondisi ASC'
        );
        $this->bindBool($asetStmt, ':is_active', true);
        $asetStmt->bindValue(':jenis_aset', Barang::JENIS_ASET, PDO::PARAM_STR);
        $asetStmt->execute();

        $rawKondisi = [];
        foreach ($asetStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rawKondisi[(string) $row['kondisi']] = [
                'total_sku' => (int) ($row['total_sku'] ?? 0),
                'total_unit' => (int) ($row['total_unit'] ?? 0),
            ];
        }

        $byCondition = [];
        foreach (Barang::KONDISI_OPTIONS as $kondisi) {
            $byCondition[] = [
                'kondisi' => $kondisi,
                'kondisi_label' => Barang::kondisiLabelFor($kondisi),
                'total_sku' => $rawKondisi[$kondisi]['total_sku'] ?? 0,
                'total_unit' => $rawKondisi[$kondisi]['total_unit'] ?? 0,
            ];
        }

        return [
            'by_category' => $byCategory,
            'by_asset_condition' => $byCondition,
        ];
    }

    /**
     * Mengambil 5-10 transaksi terbaru gabungan barang_masuk & barang_keluar (termasuk status selesai & dibatalkan).
     *
     * @return list<array{
     *     jenis_mutasi: string,
     *     transaksi_id: int,
     *     kode_transaksi: string,
     *     tanggal_transaksi: string,
     *     pihak_terkait: string,
     *     total_items: int,
     *     total_unit: int,
     *     petugas_nama: string,
     *     status: string,
     *     status_label: string,
     *     created_at: string
     * }>
     */
    public function getRecentTransactions(int $limit = 8, string $type = 'all'): array
    {
        $safeLimit = max(1, min(50, $limit));
        $normalizedType = strtolower(trim($type));

        $masukBranch = "SELECT 'masuk' AS jenis_mutasi,
                               bm.id AS transaksi_id,
                               bm.kode_transaksi,
                               bm.tanggal_masuk AS tanggal_transaksi,
                               p.nama_pemasok AS pihak_terkait,
                               COUNT(dm.id) AS total_items,
                               COALESCE(SUM(dm.jumlah), 0) AS total_unit,
                               u.nama_lengkap AS petugas_nama,
                               bm.status,
                               bm.created_at
                        FROM barang_masuk bm
                        INNER JOIN pemasok p ON p.id = bm.pemasok_id
                        INNER JOIN users u ON u.id = bm.user_id
                        LEFT JOIN detail_barang_masuk dm ON dm.barang_masuk_id = bm.id
                        GROUP BY bm.id, bm.kode_transaksi, bm.tanggal_masuk, p.nama_pemasok,
                                 u.nama_lengkap, bm.status, bm.created_at";

        $keluarBranch = "SELECT 'keluar' AS jenis_mutasi,
                                bk.id AS transaksi_id,
                                bk.kode_transaksi,
                                bk.tanggal_keluar AS tanggal_transaksi,
                                bk.penerima AS pihak_terkait,
                                COUNT(dk.id) AS total_items,
                                COALESCE(SUM(dk.jumlah), 0) AS total_unit,
                                u.nama_lengkap AS petugas_nama,
                                bk.status,
                                bk.created_at
                         FROM barang_keluar bk
                         INNER JOIN users u ON u.id = bk.user_id
                         LEFT JOIN detail_barang_keluar dk ON dk.barang_keluar_id = bk.id
                         GROUP BY bk.id, bk.kode_transaksi, bk.tanggal_keluar, bk.penerima,
                                  u.nama_lengkap, bk.status, bk.created_at";

        $sourceSql = match ($normalizedType) {
            'masuk' => $masukBranch,
            'keluar' => $keluarBranch,
            default => $masukBranch . ' UNION ALL ' . $keluarBranch,
        };

        $sql = "SELECT jenis_mutasi, transaksi_id, kode_transaksi, tanggal_transaksi,
                       pihak_terkait, total_items, total_unit, petugas_nama, status, created_at
                FROM ({$sourceSql}) recent_tx
                ORDER BY tanggal_transaksi DESC, created_at DESC, transaksi_id DESC
                {$this->paginationClause()}";

        $stmt = $this->pdo->prepare($sql);
        $this->bindPagination($stmt, $safeLimit, 0);
        $stmt->execute();

        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string) ($row['status'] ?? BarangMasuk::STATUS_SELESAI);
            $rows[] = [
                'jenis_mutasi' => (string) $row['jenis_mutasi'],
                'transaksi_id' => (int) $row['transaksi_id'],
                'kode_transaksi' => (string) $row['kode_transaksi'],
                'tanggal_transaksi' => (string) $row['tanggal_transaksi'],
                'pihak_terkait' => (string) $row['pihak_terkait'],
                'total_items' => (int) ($row['total_items'] ?? 0),
                'total_unit' => (int) ($row['total_unit'] ?? 0),
                'petugas_nama' => (string) $row['petugas_nama'],
                'status' => $status,
                'status_label' => BarangMasuk::statusLabelFor($status),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $rows;
    }

    /**
     * Laporan Tab 1: Riwayat Mutasi Terpadu (UNION ALL barang_masuk + barang_keluar).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     summary: array{total_baris: int, total_masuk_unit: int, total_keluar_unit: int, net_unit: int},
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getMutasiReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_transaksi',
        string $dir = 'DESC',
        bool $paginate = true,
    ): array {
        $jenisMutasi = strtolower(trim((string) ($filters['jenis_mutasi'] ?? '')));
        $includeMasuk = $jenisMutasi === '' || $jenisMutasi === 'semua' || $jenisMutasi === 'masuk';
        $includeKeluar = $jenisMutasi === '' || $jenisMutasi === 'semua' || $jenisMutasi === 'keluar';

        if (!$includeMasuk && !$includeKeluar) {
            $includeMasuk = true;
            $includeKeluar = true;
        }

        $branches = [];
        $params = [];

        if ($includeMasuk) {
            [$whereMasuk, $paramsMasuk] = $this->buildMutasiBranchFilter('m', 'bm', 'dm', 'p.nama_pemasok', $filters);
            $branches[] = "SELECT 'masuk' AS jenis_mutasi,
                                  bm.id AS transaksi_id,
                                  bm.kode_transaksi,
                                  bm.tanggal_masuk AS tanggal_transaksi,
                                  b.id AS barang_id,
                                  b.kode_barang,
                                  b.nama_barang,
                                  b.satuan,
                                  b.kategori_id,
                                  k.nama_kategori,
                                  b.lokasi_id,
                                  l.kode_lokasi,
                                  l.nama_lokasi,
                                  dm.jumlah,
                                  dm.harga_satuan,
                                  p.nama_pemasok AS pihak_terkait,
                                  u.nama_lengkap AS petugas_nama,
                                  bm.status,
                                  dm.keterangan,
                                  bm.created_at
                           FROM detail_barang_masuk dm
                           INNER JOIN barang_masuk bm ON bm.id = dm.barang_masuk_id
                           INNER JOIN barang b ON b.id = dm.barang_id
                           INNER JOIN kategori_barang k ON k.id = b.kategori_id
                           INNER JOIN lokasi l ON l.id = b.lokasi_id
                           INNER JOIN pemasok p ON p.id = bm.pemasok_id
                           INNER JOIN users u ON u.id = bm.user_id
                           {$whereMasuk}";
            $params = array_merge($params, $paramsMasuk);
        }

        if ($includeKeluar) {
            [$whereKeluar, $paramsKeluar] = $this->buildMutasiBranchFilter('k', 'bk', 'dk', 'bk.penerima', $filters);
            $branches[] = "SELECT 'keluar' AS jenis_mutasi,
                                  bk.id AS transaksi_id,
                                  bk.kode_transaksi,
                                  bk.tanggal_keluar AS tanggal_transaksi,
                                  b.id AS barang_id,
                                  b.kode_barang,
                                  b.nama_barang,
                                  b.satuan,
                                  b.kategori_id,
                                  k.nama_kategori,
                                  b.lokasi_id,
                                  l.kode_lokasi,
                                  l.nama_lokasi,
                                  dk.jumlah,
                                  NULL AS harga_satuan,
                                  bk.penerima AS pihak_terkait,
                                  u.nama_lengkap AS petugas_nama,
                                  bk.status,
                                  dk.keterangan,
                                  bk.created_at
                           FROM detail_barang_keluar dk
                           INNER JOIN barang_keluar bk ON bk.id = dk.barang_keluar_id
                           INNER JOIN barang b ON b.id = dk.barang_id
                           INNER JOIN kategori_barang k ON k.id = b.kategori_id
                           INNER JOIN lokasi l ON l.id = b.lokasi_id
                           INNER JOIN users u ON u.id = bk.user_id
                           {$whereKeluar}";
            $params = array_merge($params, $paramsKeluar);
        }

        $unionSql = implode(' UNION ALL ', $branches);

        $summarySql = "SELECT
                           COUNT(*) AS total_baris,
                           COALESCE(SUM(CASE WHEN status = :sum_status_m AND jenis_mutasi = 'masuk' THEN jumlah ELSE 0 END), 0) AS total_masuk_unit,
                           COALESCE(SUM(CASE WHEN status = :sum_status_k AND jenis_mutasi = 'keluar' THEN jumlah ELSE 0 END), 0) AS total_keluar_unit
                       FROM ({$unionSql}) m_sum";
        $summaryStmt = $this->pdo->prepare($summarySql);
        $summaryParams = array_merge($params, [
            ':sum_status_m' => BarangMasuk::STATUS_SELESAI,
            ':sum_status_k' => BarangKeluar::STATUS_SELESAI,
        ]);
        $this->bindTypedValues($summaryStmt, $summaryParams);
        $summaryStmt->execute();
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($summaryRow['total_baris'] ?? 0);
        $totalMasuk = (int) ($summaryRow['total_masuk_unit'] ?? 0);
        $totalKeluar = (int) ($summaryRow['total_keluar_unit'] ?? 0);

        $meta = $paginate
            ? $this->normalizePagination($page, $perPage, $total)
            : ['total' => $total, 'page' => 1, 'per_page' => max(1, $total), 'total_pages' => 1, 'offset' => 0];

        $orderBy = $this->resolveOrderBy($sort, $dir, self::MUTASI_SORTABLE, 'tanggal_transaksi', 'DESC');
        $limitSql = $paginate ? $this->paginationClause() : '';

        $dataSql = "SELECT m.jenis_mutasi, m.transaksi_id, m.kode_transaksi, m.tanggal_transaksi,
                           m.barang_id, m.kode_barang, m.nama_barang, m.satuan,
                           m.kategori_id, m.nama_kategori, m.lokasi_id, m.kode_lokasi, m.nama_lokasi,
                           m.jumlah, m.harga_satuan, m.pihak_terkait, m.petugas_nama,
                           m.status, m.keterangan, m.created_at
                    FROM ({$unionSql}) m
                    ORDER BY {$orderBy}, m.created_at DESC, m.transaksi_id DESC
                    {$limitSql}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        if ($paginate) {
            $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        }
        $dataStmt->execute();

        $items = [];
        foreach ($dataStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string) $row['status'];
            $items[] = [
                'jenis_mutasi' => (string) $row['jenis_mutasi'],
                'jenis_mutasi_label' => (string) $row['jenis_mutasi'] === 'masuk' ? 'Masuk' : 'Keluar',
                'transaksi_id' => (int) $row['transaksi_id'],
                'kode_transaksi' => (string) $row['kode_transaksi'],
                'tanggal_transaksi' => (string) $row['tanggal_transaksi'],
                'barang_id' => (int) $row['barang_id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'satuan' => (string) $row['satuan'],
                'kategori_id' => (int) $row['kategori_id'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'lokasi_id' => (int) $row['lokasi_id'],
                'kode_lokasi' => (string) $row['kode_lokasi'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
                'jumlah' => (int) $row['jumlah'],
                'harga_satuan' => $this->formatDecimal($row['harga_satuan'] ?? null),
                'pihak_terkait' => (string) $row['pihak_terkait'],
                'petugas_nama' => (string) $row['petugas_nama'],
                'status' => $status,
                'status_label' => BarangMasuk::statusLabelFor($status),
                'keterangan' => $this->nullableString($row['keterangan'] ?? null),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return [
            'items' => $items,
            'summary' => [
                'total_baris' => $total,
                'total_masuk_unit' => $totalMasuk,
                'total_keluar_unit' => $totalKeluar,
                'net_unit' => $totalMasuk - $totalKeluar,
            ],
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * Laporan Tab 2: Posisi Stok & Preset Hanya Stok Menipis/Habis + Estimasi Nilai Stok.
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     summary: array{
     *         total_sku: int,
     *         total_unit: int,
     *         total_kritis: int,
     *         total_habis: int,
     *         total_menipis: int,
     *         total_estimasi_nilai: string
     *     },
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getStokReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'nama_barang',
        string $dir = 'ASC',
        bool $paginate = true,
    ): array {
        [$whereClause, $params] = $this->buildStokConditions($filters);
        $baseJoin = 'FROM barang b
                     INNER JOIN kategori_barang k ON k.id = b.kategori_id
                     INNER JOIN lokasi l ON l.id = b.lokasi_id';

        $summarySql = "SELECT
                           COUNT(*) AS total_sku,
                           COALESCE(SUM(b.stok), 0) AS total_unit,
                           COALESCE(SUM(CASE WHEN b.stok <= b.stok_minimum THEN 1 ELSE 0 END), 0) AS total_kritis,
                           COALESCE(SUM(CASE WHEN b.stok = 0 THEN 1 ELSE 0 END), 0) AS total_habis,
                           COALESCE(SUM(CASE WHEN b.stok > 0 AND b.stok <= b.stok_minimum THEN 1 ELSE 0 END), 0) AS total_menipis,
                           COALESCE(SUM(CASE WHEN b.harga_satuan IS NOT NULL THEN b.stok * b.harga_satuan ELSE 0 END), 0) AS total_estimasi_nilai
                       {$baseJoin}
                       {$whereClause}";
        $summaryStmt = $this->pdo->prepare($summarySql);
        $this->bindTypedValues($summaryStmt, $params);
        $summaryStmt->execute();
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($summaryRow['total_sku'] ?? 0);
        $meta = $paginate
            ? $this->normalizePagination($page, $perPage, $total)
            : ['total' => $total, 'page' => 1, 'per_page' => max(1, $total), 'total_pages' => 1, 'offset' => 0];

        $orderBy = $this->resolveOrderBy($sort, $dir, self::STOK_SORTABLE, 'nama_barang', 'ASC');
        $limitSql = $paginate ? $this->paginationClause() : '';

        $dataSql = "SELECT b.id, b.kode_barang, b.nama_barang, b.jenis_barang, b.satuan,
                           b.stok, b.stok_minimum, b.kondisi, b.harga_satuan, b.is_active,
                           b.kategori_id, k.kode_kategori, k.nama_kategori,
                           b.lokasi_id, l.kode_lokasi, l.nama_lokasi,
                           CASE WHEN b.harga_satuan IS NOT NULL THEN b.stok * b.harga_satuan ELSE NULL END AS estimasi_nilai
                    {$baseJoin}
                    {$whereClause}
                    ORDER BY {$orderBy}, b.id ASC
                    {$limitSql}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        if ($paginate) {
            $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        }
        $dataStmt->execute();

        $items = [];
        foreach ($dataStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $stok = (int) ($row['stok'] ?? 0);
            $stokMin = (int) ($row['stok_minimum'] ?? 0);
            $statusStok = Barang::computeStockStatus($stok, $stokMin);
            $jenis = (string) $row['jenis_barang'];
            $kondisi = (string) $row['kondisi'];

            $items[] = [
                'id' => (int) $row['id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'jenis_barang' => $jenis,
                'jenis_label' => Barang::jenisLabelFor($jenis),
                'satuan' => (string) $row['satuan'],
                'stok' => $stok,
                'stok_minimum' => $stokMin,
                'status_stok' => $statusStok,
                'status_stok_label' => Barang::stockStatusLabelFor($statusStok),
                'kondisi' => $kondisi,
                'kondisi_label' => Barang::kondisiLabelFor($kondisi),
                'harga_satuan' => $this->formatDecimal($row['harga_satuan'] ?? null),
                'estimasi_nilai' => $this->formatDecimal($row['estimasi_nilai'] ?? null),
                'is_active' => $this->toBool($row['is_active'] ?? true),
                'kategori_id' => (int) $row['kategori_id'],
                'kode_kategori' => (string) $row['kode_kategori'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'lokasi_id' => (int) $row['lokasi_id'],
                'kode_lokasi' => (string) $row['kode_lokasi'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
            ];
        }

        return [
            'items' => $items,
            'summary' => [
                'total_sku' => $total,
                'total_unit' => (int) ($summaryRow['total_unit'] ?? 0),
                'total_kritis' => (int) ($summaryRow['total_kritis'] ?? 0),
                'total_habis' => (int) ($summaryRow['total_habis'] ?? 0),
                'total_menipis' => (int) ($summaryRow['total_menipis'] ?? 0),
                'total_estimasi_nilai' => $this->formatDecimal($summaryRow['total_estimasi_nilai'] ?? 0) ?? '0.00',
            ],
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * Laporan Tab 3: Rekapitulasi Barang Masuk (filter tanggal, pemasok, kategori, status).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     summary: array{total_transaksi: int, total_baris: int, total_qty: int, total_nilai: string},
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getMasukReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_masuk',
        string $dir = 'DESC',
        bool $paginate = true,
    ): array {
        [$whereClause, $params] = $this->buildMasukConditions($filters);
        $baseJoin = 'FROM detail_barang_masuk dm
                     INNER JOIN barang_masuk bm ON bm.id = dm.barang_masuk_id
                     INNER JOIN pemasok p ON p.id = bm.pemasok_id
                     INNER JOIN users u ON u.id = bm.user_id
                     INNER JOIN barang b ON b.id = dm.barang_id
                     INNER JOIN kategori_barang k ON k.id = b.kategori_id
                     INNER JOIN lokasi l ON l.id = b.lokasi_id';

        $summarySql = "SELECT
                           COUNT(*) AS total_baris,
                           COUNT(DISTINCT CASE WHEN bm.status = :sum_status_tx THEN bm.id ELSE NULL END) AS total_transaksi,
                           COALESCE(SUM(CASE WHEN bm.status = :sum_status_qty THEN dm.jumlah ELSE 0 END), 0) AS total_qty,
                           COALESCE(SUM(CASE WHEN bm.status = :sum_status_val AND dm.harga_satuan IS NOT NULL THEN dm.jumlah * dm.harga_satuan ELSE 0 END), 0) AS total_nilai
                       {$baseJoin}
                       {$whereClause}";
        $summaryStmt = $this->pdo->prepare($summarySql);
        $this->bindTypedValues($summaryStmt, array_merge($params, [
            ':sum_status_tx' => BarangMasuk::STATUS_SELESAI,
            ':sum_status_qty' => BarangMasuk::STATUS_SELESAI,
            ':sum_status_val' => BarangMasuk::STATUS_SELESAI,
        ]));
        $summaryStmt->execute();
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($summaryRow['total_baris'] ?? 0);
        $meta = $paginate
            ? $this->normalizePagination($page, $perPage, $total)
            : ['total' => $total, 'page' => 1, 'per_page' => max(1, $total), 'total_pages' => 1, 'offset' => 0];

        $orderBy = $this->resolveOrderBy($sort, $dir, self::MASUK_SORTABLE, 'tanggal_masuk', 'DESC');
        $limitSql = $paginate ? $this->paginationClause() : '';

        $dataSql = "SELECT bm.id AS transaksi_id, bm.kode_transaksi, bm.tanggal_masuk, bm.no_referensi,
                           bm.status, bm.created_at,
                           p.id AS pemasok_id, p.kode_pemasok, p.nama_pemasok,
                           u.nama_lengkap AS petugas_nama,
                           b.id AS barang_id, b.kode_barang, b.nama_barang, b.satuan,
                           k.nama_kategori, l.nama_lokasi,
                           dm.jumlah, dm.harga_satuan, dm.keterangan,
                           CASE WHEN dm.harga_satuan IS NOT NULL THEN dm.jumlah * dm.harga_satuan ELSE NULL END AS subtotal
                    {$baseJoin}
                    {$whereClause}
                    ORDER BY {$orderBy}, bm.created_at DESC, dm.id ASC
                    {$limitSql}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        if ($paginate) {
            $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        }
        $dataStmt->execute();

        $items = [];
        foreach ($dataStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string) $row['status'];
            $items[] = [
                'transaksi_id' => (int) $row['transaksi_id'],
                'kode_transaksi' => (string) $row['kode_transaksi'],
                'tanggal_masuk' => (string) $row['tanggal_masuk'],
                'no_referensi' => $this->nullableString($row['no_referensi'] ?? null),
                'status' => $status,
                'status_label' => BarangMasuk::statusLabelFor($status),
                'pemasok_id' => (int) $row['pemasok_id'],
                'kode_pemasok' => (string) $row['kode_pemasok'],
                'nama_pemasok' => (string) $row['nama_pemasok'],
                'petugas_nama' => (string) $row['petugas_nama'],
                'barang_id' => (int) $row['barang_id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'satuan' => (string) $row['satuan'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
                'jumlah' => (int) $row['jumlah'],
                'harga_satuan' => $this->formatDecimal($row['harga_satuan'] ?? null),
                'subtotal' => $this->formatDecimal($row['subtotal'] ?? null),
                'keterangan' => $this->nullableString($row['keterangan'] ?? null),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return [
            'items' => $items,
            'summary' => [
                'total_transaksi' => (int) ($summaryRow['total_transaksi'] ?? 0),
                'total_baris' => $total,
                'total_qty' => (int) ($summaryRow['total_qty'] ?? 0),
                'total_nilai' => $this->formatDecimal($summaryRow['total_nilai'] ?? 0) ?? '0.00',
            ],
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * Laporan Tab 4: Rekapitulasi Barang Keluar (filter tanggal, penerima/unit, kategori, status).
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     summary: array{total_transaksi: int, total_baris: int, total_qty: int},
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getKeluarReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'tanggal_keluar',
        string $dir = 'DESC',
        bool $paginate = true,
    ): array {
        [$whereClause, $params] = $this->buildKeluarConditions($filters);
        $baseJoin = 'FROM detail_barang_keluar dk
                     INNER JOIN barang_keluar bk ON bk.id = dk.barang_keluar_id
                     INNER JOIN users u ON u.id = bk.user_id
                     INNER JOIN barang b ON b.id = dk.barang_id
                     INNER JOIN kategori_barang k ON k.id = b.kategori_id
                     INNER JOIN lokasi l ON l.id = b.lokasi_id';

        $summarySql = "SELECT
                           COUNT(*) AS total_baris,
                           COUNT(DISTINCT CASE WHEN bk.status = :sum_status_tx THEN bk.id ELSE NULL END) AS total_transaksi,
                           COALESCE(SUM(CASE WHEN bk.status = :sum_status_qty THEN dk.jumlah ELSE 0 END), 0) AS total_qty
                       {$baseJoin}
                       {$whereClause}";
        $summaryStmt = $this->pdo->prepare($summarySql);
        $this->bindTypedValues($summaryStmt, array_merge($params, [
            ':sum_status_tx' => BarangKeluar::STATUS_SELESAI,
            ':sum_status_qty' => BarangKeluar::STATUS_SELESAI,
        ]));
        $summaryStmt->execute();
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($summaryRow['total_baris'] ?? 0);
        $meta = $paginate
            ? $this->normalizePagination($page, $perPage, $total)
            : ['total' => $total, 'page' => 1, 'per_page' => max(1, $total), 'total_pages' => 1, 'offset' => 0];

        $orderBy = $this->resolveOrderBy($sort, $dir, self::KELUAR_SORTABLE, 'tanggal_keluar', 'DESC');
        $limitSql = $paginate ? $this->paginationClause() : '';

        $dataSql = "SELECT bk.id AS transaksi_id, bk.kode_transaksi, bk.tanggal_keluar,
                           bk.penerima, bk.status, bk.catatan, bk.created_at,
                           u.nama_lengkap AS petugas_nama,
                           b.id AS barang_id, b.kode_barang, b.nama_barang, b.satuan,
                           k.nama_kategori, l.nama_lokasi,
                           dk.jumlah, dk.keterangan
                    {$baseJoin}
                    {$whereClause}
                    ORDER BY {$orderBy}, bk.created_at DESC, dk.id ASC
                    {$limitSql}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        if ($paginate) {
            $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        }
        $dataStmt->execute();

        $items = [];
        foreach ($dataStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $status = (string) $row['status'];
            $items[] = [
                'transaksi_id' => (int) $row['transaksi_id'],
                'kode_transaksi' => (string) $row['kode_transaksi'],
                'tanggal_keluar' => (string) $row['tanggal_keluar'],
                'penerima' => (string) $row['penerima'],
                'status' => $status,
                'status_label' => BarangKeluar::statusLabelFor($status),
                'catatan' => $this->nullableString($row['catatan'] ?? null),
                'petugas_nama' => (string) $row['petugas_nama'],
                'barang_id' => (int) $row['barang_id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'satuan' => (string) $row['satuan'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
                'jumlah' => (int) $row['jumlah'],
                'keterangan' => $this->nullableString($row['keterangan'] ?? null),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return [
            'items' => $items,
            'summary' => [
                'total_transaksi' => (int) ($summaryRow['total_transaksi'] ?? 0),
                'total_baris' => $total,
                'total_qty' => (int) ($summaryRow['total_qty'] ?? 0),
            ],
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * Laporan Tab 5: Daftar & Kondisi Aset (jenis_barang = 'aset').
     *
     * @param array<string, mixed> $filters
     * @return array{
     *     items: list<array<string, mixed>>,
     *     summary: array{
     *         total_aset_sku: int,
     *         total_aset_unit: int,
     *         total_nilai_aset: string,
     *         per_kondisi: array<string, array{label: string, sku: int, unit: int}>
     *     },
     *     total: int,
     *     page: int,
     *     per_page: int,
     *     total_pages: int
     * }
     */
    public function getAsetReport(
        array $filters = [],
        int $page = 1,
        int $perPage = 25,
        string $sort = 'nama_barang',
        string $dir = 'ASC',
        bool $paginate = true,
    ): array {
        [$whereClause, $params] = $this->buildAsetConditions($filters);
        $baseJoin = 'FROM barang b
                     INNER JOIN kategori_barang k ON k.id = b.kategori_id
                     INNER JOIN lokasi l ON l.id = b.lokasi_id';

        $summarySql = "SELECT
                           COUNT(*) AS total_aset_sku,
                           COALESCE(SUM(b.stok), 0) AS total_aset_unit,
                           COALESCE(SUM(CASE WHEN b.harga_satuan IS NOT NULL THEN b.stok * b.harga_satuan ELSE 0 END), 0) AS total_nilai_aset,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_baik_s THEN 1 ELSE 0 END), 0) AS baik_sku,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_baik_u THEN b.stok ELSE 0 END), 0) AS baik_unit,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_rr_s THEN 1 ELSE 0 END), 0) AS rusak_ringan_sku,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_rr_u THEN b.stok ELSE 0 END), 0) AS rusak_ringan_unit,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_dp_s THEN 1 ELSE 0 END), 0) AS dalam_perbaikan_sku,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_dp_u THEN b.stok ELSE 0 END), 0) AS dalam_perbaikan_unit,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_rb_s THEN 1 ELSE 0 END), 0) AS rusak_berat_sku,
                           COALESCE(SUM(CASE WHEN b.kondisi = :k_rb_u THEN b.stok ELSE 0 END), 0) AS rusak_berat_unit
                       {$baseJoin}
                       {$whereClause}";
        $summaryStmt = $this->pdo->prepare($summarySql);
        $this->bindTypedValues($summaryStmt, array_merge($params, [
            ':k_baik_s' => Barang::KONDISI_BAIK,
            ':k_baik_u' => Barang::KONDISI_BAIK,
            ':k_rr_s' => Barang::KONDISI_RUSAK_RINGAN,
            ':k_rr_u' => Barang::KONDISI_RUSAK_RINGAN,
            ':k_dp_s' => Barang::KONDISI_DALAM_PERBAIKAN,
            ':k_dp_u' => Barang::KONDISI_DALAM_PERBAIKAN,
            ':k_rb_s' => Barang::KONDISI_RUSAK_BERAT,
            ':k_rb_u' => Barang::KONDISI_RUSAK_BERAT,
        ]));
        $summaryStmt->execute();
        $summaryRow = $summaryStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $total = (int) ($summaryRow['total_aset_sku'] ?? 0);
        $meta = $paginate
            ? $this->normalizePagination($page, $perPage, $total)
            : ['total' => $total, 'page' => 1, 'per_page' => max(1, $total), 'total_pages' => 1, 'offset' => 0];

        $orderBy = $this->resolveOrderBy($sort, $dir, self::ASET_SORTABLE, 'nama_barang', 'ASC');
        $limitSql = $paginate ? $this->paginationClause() : '';

        $dataSql = "SELECT b.id, b.kode_barang, b.nama_barang, b.satuan, b.stok,
                           b.kondisi, b.harga_satuan, b.keterangan, b.is_active, b.updated_at,
                           b.kategori_id, k.kode_kategori, k.nama_kategori,
                           b.lokasi_id, l.kode_lokasi, l.nama_lokasi,
                           CASE WHEN b.harga_satuan IS NOT NULL THEN b.stok * b.harga_satuan ELSE NULL END AS estimasi_nilai
                    {$baseJoin}
                    {$whereClause}
                    ORDER BY {$orderBy}, b.id ASC
                    {$limitSql}";

        $dataStmt = $this->pdo->prepare($dataSql);
        $this->bindTypedValues($dataStmt, $params);
        if ($paginate) {
            $this->bindPagination($dataStmt, $meta['per_page'], $meta['offset']);
        }
        $dataStmt->execute();

        $items = [];
        foreach ($dataStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $kondisi = (string) $row['kondisi'];
            $items[] = [
                'id' => (int) $row['id'],
                'kode_barang' => (string) $row['kode_barang'],
                'nama_barang' => (string) $row['nama_barang'],
                'satuan' => (string) $row['satuan'],
                'stok' => (int) ($row['stok'] ?? 0),
                'kondisi' => $kondisi,
                'kondisi_label' => Barang::kondisiLabelFor($kondisi),
                'harga_satuan' => $this->formatDecimal($row['harga_satuan'] ?? null),
                'estimasi_nilai' => $this->formatDecimal($row['estimasi_nilai'] ?? null),
                'keterangan' => $this->nullableString($row['keterangan'] ?? null),
                'is_active' => $this->toBool($row['is_active'] ?? true),
                'updated_at' => (string) ($row['updated_at'] ?? ''),
                'kategori_id' => (int) $row['kategori_id'],
                'kode_kategori' => (string) $row['kode_kategori'],
                'nama_kategori' => (string) $row['nama_kategori'],
                'lokasi_id' => (int) $row['lokasi_id'],
                'kode_lokasi' => (string) $row['kode_lokasi'],
                'nama_lokasi' => (string) $row['nama_lokasi'],
            ];
        }

        return [
            'items' => $items,
            'summary' => [
                'total_aset_sku' => $total,
                'total_aset_unit' => (int) ($summaryRow['total_aset_unit'] ?? 0),
                'total_nilai_aset' => $this->formatDecimal($summaryRow['total_nilai_aset'] ?? 0) ?? '0.00',
                'per_kondisi' => [
                    Barang::KONDISI_BAIK => [
                        'label' => Barang::kondisiLabelFor(Barang::KONDISI_BAIK),
                        'sku' => (int) ($summaryRow['baik_sku'] ?? 0),
                        'unit' => (int) ($summaryRow['baik_unit'] ?? 0),
                    ],
                    Barang::KONDISI_RUSAK_RINGAN => [
                        'label' => Barang::kondisiLabelFor(Barang::KONDISI_RUSAK_RINGAN),
                        'sku' => (int) ($summaryRow['rusak_ringan_sku'] ?? 0),
                        'unit' => (int) ($summaryRow['rusak_ringan_unit'] ?? 0),
                    ],
                    Barang::KONDISI_DALAM_PERBAIKAN => [
                        'label' => Barang::kondisiLabelFor(Barang::KONDISI_DALAM_PERBAIKAN),
                        'sku' => (int) ($summaryRow['dalam_perbaikan_sku'] ?? 0),
                        'unit' => (int) ($summaryRow['dalam_perbaikan_unit'] ?? 0),
                    ],
                    Barang::KONDISI_RUSAK_BERAT => [
                        'label' => Barang::kondisiLabelFor(Barang::KONDISI_RUSAK_BERAT),
                        'sku' => (int) ($summaryRow['rusak_berat_sku'] ?? 0),
                        'unit' => (int) ($summaryRow['rusak_berat_unit'] ?? 0),
                    ],
                ],
            ],
            'total' => $meta['total'],
            'page' => $meta['page'],
            'per_page' => $meta['per_page'],
            'total_pages' => $meta['total_pages'],
        ];
    }

    /**
     * @return array{unit: int, transaksi: int}
     */
    private function sumMasukPeriod(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(dm.jumlah), 0) AS total_unit,
                    COUNT(DISTINCT bm.id) AS total_transaksi
             FROM barang_masuk bm
             INNER JOIN detail_barang_masuk dm ON dm.barang_masuk_id = bm.id
             WHERE bm.status = :status
               AND bm.tanggal_masuk >= :start_date
               AND bm.tanggal_masuk <= :end_date'
        );
        $stmt->bindValue(':status', BarangMasuk::STATUS_SELESAI, PDO::PARAM_STR);
        $stmt->bindValue(':start_date', $startDate, PDO::PARAM_STR);
        $stmt->bindValue(':end_date', $endDate, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'unit' => (int) ($row['total_unit'] ?? 0),
            'transaksi' => (int) ($row['total_transaksi'] ?? 0),
        ];
    }

    /**
     * @return array{unit: int, transaksi: int}
     */
    private function sumKeluarPeriod(string $startDate, string $endDate): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT COALESCE(SUM(dk.jumlah), 0) AS total_unit,
                    COUNT(DISTINCT bk.id) AS total_transaksi
             FROM barang_keluar bk
             INNER JOIN detail_barang_keluar dk ON dk.barang_keluar_id = bk.id
             WHERE bk.status = :status
               AND bk.tanggal_keluar >= :start_date
               AND bk.tanggal_keluar <= :end_date'
        );
        $stmt->bindValue(':status', BarangKeluar::STATUS_SELESAI, PDO::PARAM_STR);
        $stmt->bindValue(':start_date', $startDate, PDO::PARAM_STR);
        $stmt->bindValue(':end_date', $endDate, PDO::PARAM_STR);
        $stmt->execute();

        $row = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

        return [
            'unit' => (int) ($row['total_unit'] ?? 0),
            'transaksi' => (int) ($row['total_transaksi'] ?? 0),
        ];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildMutasiBranchFilter(
        string $prefix,
        string $headerAlias,
        string $detailAlias,
        string $partyColumn,
        array $filters,
    ): array {
        $conditions = [];
        $params = [];
        $dateCol = $headerAlias === 'bm' ? 'bm.tanggal_masuk' : 'bk.tanggal_keluar';

        $tanggalDari = trim((string) ($filters['tanggal_dari'] ?? ''));
        if ($this->isValidDate($tanggalDari)) {
            $conditions[] = "{$dateCol} >= :{$prefix}_tgl_dari";
            $params[":{$prefix}_tgl_dari"] = $tanggalDari;
        }

        $tanggalSampai = trim((string) ($filters['tanggal_sampai'] ?? ''));
        if ($this->isValidDate($tanggalSampai)) {
            $conditions[] = "{$dateCol} <= :{$prefix}_tgl_sampai";
            $params[":{$prefix}_tgl_sampai"] = $tanggalSampai;
        }

        $barangId = $filters['barang_id'] ?? null;
        if (is_numeric($barangId) && (int) $barangId > 0) {
            $conditions[] = "{$detailAlias}.barang_id = :{$prefix}_barang_id";
            $params[":{$prefix}_barang_id"] = (int) $barangId;
        }

        $kategoriId = $filters['kategori_id'] ?? null;
        if (is_numeric($kategoriId) && (int) $kategoriId > 0) {
            $conditions[] = "b.kategori_id = :{$prefix}_kategori_id";
            $params[":{$prefix}_kategori_id"] = (int) $kategoriId;
        }

        $lokasiId = $filters['lokasi_id'] ?? null;
        if (is_numeric($lokasiId) && (int) $lokasiId > 0) {
            $conditions[] = "b.lokasi_id = :{$prefix}_lokasi_id";
            $params[":{$prefix}_lokasi_id"] = (int) $lokasiId;
        }

        $status = strtolower(trim((string) ($filters['status'] ?? '')));
        if (in_array($status, BarangMasuk::STATUS_OPTIONS, true)) {
            $conditions[] = "{$headerAlias}.status = :{$prefix}_status";
            $params[":{$prefix}_status"] = $status;
        }

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr("{$headerAlias}.kode_transaksi", ":{$prefix}_s_kode"),
                $this->caseInsensitiveLikeExpr('b.kode_barang', ":{$prefix}_s_sku"),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ":{$prefix}_s_nama"),
                $this->caseInsensitiveLikeExpr($partyColumn, ":{$prefix}_s_pihak")
            );
            $params[":{$prefix}_s_kode"] = $pattern;
            $params[":{$prefix}_s_sku"] = $pattern;
            $params[":{$prefix}_s_nama"] = $pattern;
            $params[":{$prefix}_s_pihak"] = $pattern;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$whereClause, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildStokConditions(array $filters): array
    {
        $conditions = [];
        $params = [];

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s)',
                $this->caseInsensitiveLikeExpr('b.kode_barang', ':s_kode'),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ':s_nama')
            );
            $params[':s_kode'] = $pattern;
            $params[':s_nama'] = $pattern;
        }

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

        $onlyCritical = $this->isTruthyFlag($filters['hanya_kritis'] ?? null);
        $stockStatus = strtolower(trim((string) ($filters['status_stok'] ?? '')));
        if ($onlyCritical && $stockStatus === '') {
            $stockStatus = 'kritis';
        }

        match ($stockStatus) {
            'habis', 'out_of_stock' => $conditions[] = 'b.stok = 0',
            'menipis', 'low_stock' => $conditions[] = '(b.stok > 0 AND b.stok <= b.stok_minimum)',
            'tersedia', 'available' => $conditions[] = 'b.stok > b.stok_minimum',
            'kritis' => $conditions[] = 'b.stok <= b.stok_minimum',
            default => null,
        };

        $activeRaw = $filters['status'] ?? $filters['is_active'] ?? 'aktif';
        $activeFilter = $this->normalizeBooleanFilter($activeRaw);
        if ($activeFilter !== null) {
            $conditions[] = 'b.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$whereClause, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildMasukConditions(array $filters): array
    {
        $conditions = [];
        $params = [];

        $tanggalDari = trim((string) ($filters['tanggal_dari'] ?? ''));
        if ($this->isValidDate($tanggalDari)) {
            $conditions[] = 'bm.tanggal_masuk >= :tanggal_dari';
            $params[':tanggal_dari'] = $tanggalDari;
        }

        $tanggalSampai = trim((string) ($filters['tanggal_sampai'] ?? ''));
        if ($this->isValidDate($tanggalSampai)) {
            $conditions[] = 'bm.tanggal_masuk <= :tanggal_sampai';
            $params[':tanggal_sampai'] = $tanggalSampai;
        }

        $pemasokId = $filters['pemasok_id'] ?? null;
        if (is_numeric($pemasokId) && (int) $pemasokId > 0) {
            $conditions[] = 'bm.pemasok_id = :pemasok_id';
            $params[':pemasok_id'] = (int) $pemasokId;
        }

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

        $statusRaw = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($statusRaw === 'semua' || $statusRaw === 'all') {
            // Tampilkan semua status (selesai dan dibatalkan)
        } elseif (in_array($statusRaw, BarangMasuk::STATUS_OPTIONS, true)) {
            $conditions[] = 'bm.status = :status';
            $params[':status'] = $statusRaw;
        } else {
            $conditions[] = 'bm.status = :status';
            $params[':status'] = BarangMasuk::STATUS_SELESAI;
        }

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('bm.kode_transaksi', ':s_kode'),
                $this->caseInsensitiveLikeExpr('bm.no_referensi', ':s_ref'),
                $this->caseInsensitiveLikeExpr('p.nama_pemasok', ':s_pemasok'),
                $this->caseInsensitiveLikeExpr('b.kode_barang', ':s_sku'),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ':s_nama')
            );
            $params[':s_kode'] = $pattern;
            $params[':s_ref'] = $pattern;
            $params[':s_pemasok'] = $pattern;
            $params[':s_sku'] = $pattern;
            $params[':s_nama'] = $pattern;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$whereClause, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildKeluarConditions(array $filters): array
    {
        $conditions = [];
        $params = [];

        $tanggalDari = trim((string) ($filters['tanggal_dari'] ?? ''));
        if ($this->isValidDate($tanggalDari)) {
            $conditions[] = 'bk.tanggal_keluar >= :tanggal_dari';
            $params[':tanggal_dari'] = $tanggalDari;
        }

        $tanggalSampai = trim((string) ($filters['tanggal_sampai'] ?? ''));
        if ($this->isValidDate($tanggalSampai)) {
            $conditions[] = 'bk.tanggal_keluar <= :tanggal_sampai';
            $params[':tanggal_sampai'] = $tanggalSampai;
        }

        $penerima = trim((string) ($filters['penerima'] ?? ''));
        if ($penerima !== '') {
            $conditions[] = $this->caseInsensitiveLikeExpr('bk.penerima', ':filter_penerima');
            $params[':filter_penerima'] = $this->likePattern($penerima);
        }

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

        $statusRaw = strtolower(trim((string) ($filters['status'] ?? '')));
        if ($statusRaw === 'semua' || $statusRaw === 'all') {
            // Tampilkan semua status (selesai dan dibatalkan)
        } elseif (in_array($statusRaw, BarangKeluar::STATUS_OPTIONS, true)) {
            $conditions[] = 'bk.status = :status';
            $params[':status'] = $statusRaw;
        } else {
            $conditions[] = 'bk.status = :status';
            $params[':status'] = BarangKeluar::STATUS_SELESAI;
        }

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('bk.kode_transaksi', ':s_kode'),
                $this->caseInsensitiveLikeExpr('bk.penerima', ':s_penerima'),
                $this->caseInsensitiveLikeExpr('bk.catatan', ':s_catatan'),
                $this->caseInsensitiveLikeExpr('b.kode_barang', ':s_sku'),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ':s_nama')
            );
            $params[':s_kode'] = $pattern;
            $params[':s_penerima'] = $pattern;
            $params[':s_catatan'] = $pattern;
            $params[':s_sku'] = $pattern;
            $params[':s_nama'] = $pattern;
        }

        $whereClause = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$whereClause, $params];
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildAsetConditions(array $filters): array
    {
        $conditions = ['b.jenis_barang = :jenis_aset'];
        $params = [':jenis_aset' => Barang::JENIS_ASET];

        $search = trim((string) ($filters['search'] ?? $filters['q'] ?? ''));
        if ($search !== '') {
            $pattern = $this->likePattern($search);
            $conditions[] = sprintf(
                '(%s OR %s OR %s)',
                $this->caseInsensitiveLikeExpr('b.kode_barang', ':s_kode'),
                $this->caseInsensitiveLikeExpr('b.nama_barang', ':s_nama'),
                $this->caseInsensitiveLikeExpr('b.keterangan', ':s_ket')
            );
            $params[':s_kode'] = $pattern;
            $params[':s_nama'] = $pattern;
            $params[':s_ket'] = $pattern;
        }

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

        $kondisi = strtolower(trim((string) ($filters['kondisi'] ?? '')));
        if (in_array($kondisi, Barang::KONDISI_OPTIONS, true)) {
            $conditions[] = 'b.kondisi = :kondisi';
            $params[':kondisi'] = $kondisi;
        }

        $activeRaw = $filters['status'] ?? $filters['is_active'] ?? 'aktif';
        $activeFilter = $this->normalizeBooleanFilter($activeRaw);
        if ($activeFilter !== null) {
            $conditions[] = 'b.is_active = :is_active';
            $params[':is_active'] = $activeFilter;
        }

        return ['WHERE ' . implode(' AND ', $conditions), $params];
    }

    private function isValidDate(string $value): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return false;
        }

        $dt = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    private function isTruthyFlag(mixed $value): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value)) {
            return $value === 1;
        }

        if (is_string($value)) {
            return in_array(strtolower(trim($value)), ['1', 'true', 'yes', 'on'], true);
        }

        return false;
    }

    private function formatDecimal(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        if (is_numeric($value)) {
            return number_format((float) $value, 2, '.', '');
        }

        return (string) $value;
    }

    private function nullableString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }
}
