<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Services;

use DateTimeImmutable;
use DateTimeZone;
use Venom\AldoInventoryManagement\Config\AppConfig;
use Venom\AldoInventoryManagement\Repositories\KategoriBarangRepository;
use Venom\AldoInventoryManagement\Repositories\LaporanRepository;

/**
 * Layanan bisnis Dashboard Ringkasan Inventaris (M2).
 */
final class DashboardService
{
    public const PERIOD_HARIAN = 'harian';
    public const PERIOD_MINGGUAN = 'mingguan';
    public const PERIOD_BULANAN = 'bulanan';
    public const PERIOD_TAHUNAN = 'tahunan';

    /** @var list<string> */
    public const ALLOWED_PERIODS = [
        self::PERIOD_HARIAN,
        self::PERIOD_MINGGUAN,
        self::PERIOD_BULANAN,
        self::PERIOD_TAHUNAN,
    ];

    /** @var array<string, string> */
    public const PERIOD_LABELS = [
        self::PERIOD_MINGGUAN => 'Mingguan',
        self::PERIOD_BULANAN => 'Bulanan',
        self::PERIOD_TAHUNAN => 'Tahunan',
    ];

    /** @var array<int, string> */
    private const BULAN_SINGKAT = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'Mei',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Agu',
        9 => 'Sep',
        10 => 'Okt',
        11 => 'Nov',
        12 => 'Des',
    ];

    private readonly string $timezone;

    public function __construct(
        private readonly LaporanRepository $laporanRepo,
        private readonly KategoriBarangRepository $kategoriRepo,
        ?AppConfig $appConfig = null,
    ) {
        $this->timezone = $appConfig?->timezone ?? AppConfig::DEFAULT_TIMEZONE;
    }

    public function getCriticalStockCount(): int
    {
        return $this->laporanRepo->countCriticalStock();
    }

    /**
     * Menyusun payload lengkap Dashboard: 4 KPI, tren masuk vs keluar, stok kritis, sebaran, & transaksi terbaru.
     *
     * @return array<string, mixed>
     */
    public function getDashboardData(
        string $period = self::PERIOD_BULANAN,
        ?int $kategoriId = null,
        string $recentType = 'all',
        ?DateTimeImmutable $referenceDate = null,
    ): array {
        $ref = $referenceDate ?? new DateTimeImmutable('now', new DateTimeZone($this->timezone));
        $normalizedPeriod = $this->normalizePeriod($period);
        $safeKategoriId = ($kategoriId !== null && $kategoriId > 0) ? $kategoriId : null;
        $normalizedRecentType = in_array(strtolower(trim($recentType)), ['all', 'masuk', 'keluar'], true)
            ? strtolower(trim($recentType))
            : 'all';

        $rawKpis = $this->laporanRepo->getDashboardKpiMetrics($ref);
        $kpis = $this->formatKpiCards($rawKpis);

        $trend = $this->buildTrendSeries($normalizedPeriod, $safeKategoriId, $ref);
        $criticalItems = $this->laporanRepo->getCriticalStockItems(8);
        $distribution = $this->laporanRepo->getInventoryDistribution();
        $recentTransactions = $this->laporanRepo->getRecentTransactions(8, $normalizedRecentType);

        return [
            'kpis' => $kpis,
            'trend' => $trend,
            'criticalItems' => $criticalItems,
            'distribution' => $distribution,
            'recentTransactions' => $recentTransactions,
            'recentType' => $normalizedRecentType,
            'categories' => $this->kategoriRepo->allActive(),
            'periodOptions' => self::PERIOD_LABELS,
            'criticalStockCount' => $rawKpis['total_kritis'],
        ];
    }

    private function normalizePeriod(string $period): string
    {
        $normalized = strtolower(trim($period));

        return in_array($normalized, self::ALLOWED_PERIODS, true)
            ? $normalized
            : self::PERIOD_BULANAN;
    }

    /**
     * Menyusun struktur 4 kartu KPI sesuai urutan DESIGN.md §6.3:
     * 1. Total Jenis Barang/Aset (Hero Dark)
     * 2. Total Stok Tersedia
     * 3. Barang Masuk Bulan Ini
     * 4. Stok Menipis / Habis
     *
     * @param array<string, int> $raw
     * @return array<string, array<string, int|float>>
     */
    private function formatKpiCards(array $raw): array
    {
        $masukIni = (int) ($raw['masuk_bulan_ini_unit'] ?? 0);
        $masukLalu = (int) ($raw['masuk_bulan_lalu_unit'] ?? 0);
        $deltaUnit = $masukIni - $masukLalu;

        if ($masukLalu > 0) {
            $deltaPercent = round(($deltaUnit / $masukLalu) * 100, 1);
        } elseif ($masukIni > 0) {
            $deltaPercent = 100.0;
        } else {
            $deltaPercent = 0.0;
        }

        return [
            'total_barang' => [
                'total_sku' => (int) ($raw['total_sku'] ?? 0),
                'habis_pakai' => (int) ($raw['habis_pakai_count'] ?? 0),
                'aset' => (int) ($raw['aset_count'] ?? 0),
            ],
            'total_stok' => [
                'total_unit' => (int) ($raw['total_stok'] ?? 0),
                'lokasi_aktif' => (int) ($raw['lokasi_aktif_count'] ?? 0),
            ],
            'masuk_bulan_ini' => [
                'total_unit' => $masukIni,
                'total_transaksi' => (int) ($raw['masuk_bulan_ini_transaksi'] ?? 0),
                'bulan_lalu_unit' => $masukLalu,
                'delta_unit' => $deltaUnit,
                'delta_percent' => $deltaPercent,
                'keluar_bulan_ini_unit' => (int) ($raw['keluar_bulan_ini_unit'] ?? 0),
                'keluar_bulan_ini_transaksi' => (int) ($raw['keluar_bulan_ini_transaksi'] ?? 0),
            ],
            'stok_kritis' => [
                'total_kritis' => (int) ($raw['total_kritis'] ?? 0),
                'habis' => (int) ($raw['habis_count'] ?? 0),
                'menipis' => (int) ($raw['menipis_count'] ?? 0),
                'aman' => (int) ($raw['aman_count'] ?? 0),
            ],
        ];
    }

    /**
     * @return array{
     *     period: string,
     *     granularity: string,
     *     kategori_id: ?int,
     *     start_date: string,
     *     end_date: string,
     *     labels: list<string>,
     *     series: list<array{
     *         key: string,
     *         label: string,
     *         masuk_unit: int,
     *         keluar_unit: int,
     *         masuk_transaksi: int,
     *         keluar_transaksi: int
     *     }>,
     *     totals: array{masuk_unit: int, keluar_unit: int}
     * }
     */
    private function buildTrendSeries(string $period, ?int $kategoriId, DateTimeImmutable $ref): array
    {
        [$granularity, $start, $end, $buckets] = $this->createBuckets($period, $ref);

        $aggregates = $this->laporanRepo->getTrendAggregates(
            $granularity,
            $start->format('Y-m-d'),
            $end->format('Y-m-d'),
            $kategoriId
        );

        $series = [];
        $labels = [];
        $totalMasuk = 0;
        $totalKeluar = 0;

        foreach ($buckets as $bucket) {
            $key = $bucket['key'];
            $masuk = $aggregates['masuk'][$key] ?? ['unit' => 0, 'transaksi' => 0];
            $keluar = $aggregates['keluar'][$key] ?? ['unit' => 0, 'transaksi' => 0];

            $labels[] = $bucket['label'];
            $totalMasuk += $masuk['unit'];
            $totalKeluar += $keluar['unit'];

            $series[] = [
                'key' => $key,
                'label' => $bucket['label'],
                'masuk_unit' => $masuk['unit'],
                'keluar_unit' => $keluar['unit'],
                'masuk_transaksi' => $masuk['transaksi'],
                'keluar_transaksi' => $keluar['transaksi'],
            ];
        }

        return [
            'period' => $period,
            'granularity' => $granularity,
            'kategori_id' => $kategoriId,
            'start_date' => $start->format('Y-m-d'),
            'end_date' => $end->format('Y-m-d'),
            'labels' => $labels,
            'series' => $series,
            'totals' => [
                'masuk_unit' => $totalMasuk,
                'keluar_unit' => $totalKeluar,
            ],
        ];
    }

    /**
     * @return array{0: string, 1: DateTimeImmutable, 2: DateTimeImmutable, 3: list<array{key: string, label: string}>}
     */
    private function createBuckets(string $period, DateTimeImmutable $ref): array
    {
        if ($period === self::PERIOD_HARIAN) {
            $start = $ref->modify('-13 days');
            $end = $ref;
            $buckets = [];

            for ($i = 0; $i < 14; $i++) {
                $cursor = $start->modify("+{$i} days");
                $monthIdx = (int) $cursor->format('n');
                $buckets[] = [
                    'key' => $cursor->format('Y-m-d'),
                    'label' => $cursor->format('d') . ' ' . (self::BULAN_SINGKAT[$monthIdx] ?? $cursor->format('M')),
                ];
            }

            return ['day', $start, $end, $buckets];
        }

        if ($period === self::PERIOD_MINGGUAN) {
            $isoDay = (int) $ref->format('N');
            $mondayThisWeek = $ref->modify('-' . ($isoDay - 1) . ' days');
            $start = $mondayThisWeek->modify('-7 weeks');
            $end = $mondayThisWeek->modify('+6 days');
            $buckets = [];

            for ($i = 0; $i < 8; $i++) {
                $cursor = $start->modify("+{$i} weeks");
                $monthIdx = (int) $cursor->format('n');
                $buckets[] = [
                    'key' => $cursor->format('o-\WW'),
                    'label' => sprintf(
                        'W%s (%s %s)',
                        $cursor->format('W'),
                        $cursor->format('d'),
                        self::BULAN_SINGKAT[$monthIdx] ?? $cursor->format('M')
                    ),
                ];
            }

            return ['week', $start, $end, $buckets];
        }

        if ($period === self::PERIOD_TAHUNAN) {
            $currentYear = (int) $ref->format('Y');
            $startYear = $currentYear - 4;
            $start = new DateTimeImmutable(sprintf('%04d-01-01', $startYear), $ref->getTimezone());
            $end = new DateTimeImmutable(sprintf('%04d-12-31', $currentYear), $ref->getTimezone());
            $buckets = [];

            for ($y = $startYear; $y <= $currentYear; $y++) {
                $buckets[] = [
                    'key' => (string) $y,
                    'label' => (string) $y,
                ];
            }

            return ['year', $start, $end, $buckets];
        }

        // Default: Bulanan (6 bulan terakhir termasuk bulan berjalan)
        $firstOfThisMonth = $ref->modify('first day of this month');
        $start = $firstOfThisMonth->modify('-5 months');
        $end = $firstOfThisMonth->modify('last day of this month');
        $buckets = [];

        for ($i = 0; $i < 6; $i++) {
            $cursor = $start->modify("+{$i} months");
            $monthIdx = (int) $cursor->format('n');
            $buckets[] = [
                'key' => $cursor->format('Y-m'),
                'label' => (self::BULAN_SINGKAT[$monthIdx] ?? $cursor->format('M')) . ' ' . $cursor->format('Y'),
            ];
        }

        return ['month', $start, $end, $buckets];
    }
}
