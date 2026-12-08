<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Models\KategoriBarang;

/**
 * Halaman Dashboard Ringkasan Inventaris (M2).
 *
 * @var \Venom\AldoInventoryManagement\Core\View $view
 * @var array{
 *     total_barang: array{total_sku: int, habis_pakai: int, aset: int},
 *     total_stok: array{total_unit: int, lokasi_aktif: int},
 *     masuk_bulan_ini: array{
 *         total_unit: int,
 *         total_transaksi: int,
 *         bulan_lalu_unit: int,
 *         delta_unit: int,
 *         delta_percent: float|int,
 *         keluar_bulan_ini_unit: int,
 *         keluar_bulan_ini_transaksi: int
 *     },
 *     stok_kritis: array{total_kritis: int, habis: int, menipis: int, aman: int}
 * } $kpis
 * @var array{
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
 * } $trend
 * @var list<array<string, mixed>> $criticalItems
 * @var array{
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
 * } $distribution
 * @var list<array<string, mixed>> $recentTransactions
 * @var string $recentType
 * @var list<KategoriBarang> $categories
 * @var array<string, string> $periodOptions
 * @var array{period: string, kategori_id: string, recent_type: string} $filters
 */

$canCreateMasuk = can('barang_masuk.create');

$totalBarang = $kpis['total_barang'] ?? ['total_sku' => 0, 'habis_pakai' => 0, 'aset' => 0];
$totalStok = $kpis['total_stok'] ?? ['total_unit' => 0, 'lokasi_aktif' => 0];
$masukBulan = $kpis['masuk_bulan_ini'] ?? [
    'total_unit' => 0,
    'total_transaksi' => 0,
    'bulan_lalu_unit' => 0,
    'delta_unit' => 0,
    'delta_percent' => 0,
    'keluar_bulan_ini_unit' => 0,
    'keluar_bulan_ini_transaksi' => 0,
];
$stokKritis = $kpis['stok_kritis'] ?? ['total_kritis' => 0, 'habis' => 0, 'menipis' => 0, 'aman' => 0];

$currentPeriod = (string) ($filters['period'] ?? $trend['period'] ?? 'bulanan');
$currentKategoriId = (string) ($filters['kategori_id'] ?? '');
$currentRecentType = (string) ($filters['recent_type'] ?? $recentType ?? 'all');

$formatInt = static fn (int|float $val): string => number_format((float) $val, 0, ',', '.');

$formatDate = static function (?string $value, string $fmt = 'd M Y'): string {
    if ($value === null || trim($value) === '') {
        return '—';
    }

    try {
        return (new DateTimeImmutable($value))->format($fmt);
    } catch (Throwable) {
        return $value;
    }
};

$buildDashUrl = static function (array $overrides = []) use ($currentPeriod, $currentKategoriId, $currentRecentType): string {
    $params = array_merge([
        'period' => $currentPeriod,
        'kategori_id' => $currentKategoriId,
        'recent_type' => $currentRecentType,
    ], $overrides);

    return route('dashboard.index', [], array_filter($params, static fn (string $v): bool => $v !== ''));
};

$deltaUnit = (int) ($masukBulan['delta_unit'] ?? 0);
$deltaPercent = (float) ($masukBulan['delta_percent'] ?? 0);
$deltaBadgeClass = $deltaUnit > 0 ? 'badge--positive' : ($deltaUnit < 0 ? 'badge--danger' : 'badge--neutral');
$deltaPrefix = $deltaUnit > 0 ? '+' : '';
$deltaArrow = $deltaUnit > 0 ? '↑' : ($deltaUnit < 0 ? '↓' : '•');

$kritisIconCircleClass = (int) ($stokKritis['habis'] ?? 0) > 0
    ? 'kpi-icon-circle--danger'
    : ((int) ($stokKritis['menipis'] ?? 0) > 0 ? 'kpi-icon-circle--warning' : 'kpi-icon-circle--positive');

// Hitung geometri awal grafik SVG (juga dirender ulang interaktif oleh app.js)
$series = is_array($trend['series'] ?? null) ? $trend['series'] : [];
$svgW = 720;
$svgH = 260;
$padL = 48;
$padR = 22;
$padT = 18;
$padB = 36;
$plotW = $svgW - $padL - $padR;
$plotH = $svgH - $padT - $padB;

$maxVal = 10;
foreach ($series as $point) {
    $maxVal = max($maxVal, (int) ($point['masuk_unit'] ?? 0), (int) ($point['keluar_unit'] ?? 0));
}
$stepBase = max(1, (int) ceil($maxVal / 4));
$magnitude = (int) pow(10, max(0, (int) floor(log10((float) $stepBase))));
$niceStep = (int) (ceil($stepBase / $magnitude) * $magnitude);
$niceMax = max(4, $niceStep * 4);

$pointCount = count($series);
$xFor = static function (int $idx) use ($pointCount, $padL, $plotW): float {
    if ($pointCount <= 1) {
        return $padL + ($plotW / 2);
    }

    return $padL + (($idx / ($pointCount - 1)) * $plotW);
};
$yFor = static function (int $val) use ($niceMax, $padT, $plotH): float {
    $ratio = max(0.0, min(1.0, $val / $niceMax));

    return $padT + ((1.0 - $ratio) * $plotH);
};

$masukCoords = [];
$keluarCoords = [];
foreach ($series as $idx => $pt) {
    $x = $xFor($idx);
    $ym = $yFor((int) ($pt['masuk_unit'] ?? 0));
    $yk = $yFor((int) ($pt['keluar_unit'] ?? 0));
    $masukCoords[] = ['x' => $x, 'y' => $ym, 'pt' => $pt];
    $keluarCoords[] = ['x' => $x, 'y' => $yk, 'pt' => $pt];
}

$buildLinePath = static function (array $coords): string {
    if ($coords === []) {
        return '';
    }
    $parts = [];
    foreach ($coords as $i => $c) {
        $parts[] = ($i === 0 ? 'M ' : 'L ') . number_format($c['x'], 2, '.', '') . ' ' . number_format($c['y'], 2, '.', '');
    }

    return implode(' ', $parts);
};

$masukLinePath = $buildLinePath($masukCoords);
$keluarLinePath = $buildLinePath($keluarCoords);
$baseY = $padT + $plotH;
$masukAreaPath = $masukCoords !== []
    ? $masukLinePath
        . ' L ' . number_format($masukCoords[count($masukCoords) - 1]['x'], 2, '.', '') . ' ' . number_format((float) $baseY, 2, '.', '')
        . ' L ' . number_format($masukCoords[0]['x'], 2, '.', '') . ' ' . number_format((float) $baseY, 2, '.', '')
        . ' Z'
    : '';

$trendPayloadJson = json_encode($trend, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '{}';

$byCategory = $distribution['by_category'] ?? [];
$byAssetCondition = $distribution['by_asset_condition'] ?? [];
$maxCatStok = 1;
foreach ($byCategory as $catRow) {
    $maxCatStok = max($maxCatStok, (int) ($catRow['total_stok'] ?? 0));
}

$kondisiBadgeMeta = static function (string $kondisi): array {
    return match ($kondisi) {
        Barang::KONDISI_BAIK => ['badge--positive', '●', 'Baik'],
        Barang::KONDISI_RUSAK_RINGAN => ['badge--warning', '▲', 'Rusak Ringan'],
        Barang::KONDISI_DALAM_PERBAIKAN => ['badge--info', '◆', 'Dalam Perbaikan'],
        Barang::KONDISI_RUSAK_BERAT => ['badge--danger', '✕', 'Rusak Berat'],
        default => ['badge--neutral', '●', Barang::kondisiLabelFor($kondisi)],
    };
};

$recentChips = [
    ['key' => 'all', 'label' => 'Semua'],
    ['key' => 'masuk', 'label' => 'Masuk'],
    ['key' => 'keluar', 'label' => 'Keluar'],
];
?>

<!-- Baris 1: 4 Kartu KPI Utama (Tepat 1 Hero Dark Card di posisi pertama) -->
<section class="kpi-grid" aria-label="Ringkasan Indikator Inventaris">
    <!-- KPI 1: Hero Dark -->
    <article class="card card--dark kpi-card">
        <div class="kpi-header">
            <span class="kpi-icon-circle" aria-hidden="true">
                <?= icon('box', 20) ?>
            </span>
            <a
                href="<?= e(route('barang.index')) ?>"
                class="kpi-arrow-btn"
                aria-label="Lihat seluruh daftar barang dan aset"
                title="Lihat daftar barang & aset"
            >
                <?= icon('arrow-up-right', 16) ?>
            </a>
        </div>
        <h2 class="kpi-label">Total Jenis Barang / Aset</h2>
        <div class="kpi-value tabular-nums">
            <?= e($formatInt((int) $totalBarang['total_sku'])) ?> <span class="kpi-unit">SKU</span>
        </div>
        <div class="kpi-sub">
            <span class="kpi-chip kpi-chip--on-dark tabular-nums">
                <?= e($formatInt((int) $totalBarang['habis_pakai'])) ?> Habis Pakai · <?= e($formatInt((int) $totalBarang['aset'])) ?> Aset
            </span>
        </div>
    </article>

    <!-- KPI 2: Total Stok Tersedia -->
    <article class="card kpi-card">
        <div class="kpi-header">
            <span class="kpi-icon-circle kpi-icon-circle--info" aria-hidden="true">
                <?= icon('layers', 20) ?>
            </span>
            <a
                href="<?= e(route('laporan.stok')) ?>"
                class="kpi-arrow-btn"
                aria-label="Lihat laporan posisi stok tersedia"
                title="Lihat laporan posisi stok"
            >
                <?= icon('arrow-up-right', 16) ?>
            </a>
        </div>
        <h2 class="kpi-label">Total Stok Tersedia</h2>
        <div class="kpi-value tabular-nums">
            <?= e($formatInt((int) $totalStok['total_unit'])) ?> <span class="kpi-unit">Unit</span>
        </div>
        <div class="kpi-sub tabular-nums">
            <span>Aktif di <strong><?= e($formatInt((int) $totalStok['lokasi_aktif'])) ?></strong> lokasi penyimpanan</span>
        </div>
    </article>

    <!-- KPI 3: Barang Masuk Bulan Ini -->
    <article class="card kpi-card">
        <div class="kpi-header">
            <span class="kpi-icon-circle kpi-icon-circle--positive" aria-hidden="true">
                <?= icon('arrow-down-circle', 20) ?>
            </span>
            <a
                href="<?= e(route('barang_masuk.index')) ?>"
                class="kpi-arrow-btn"
                aria-label="Lihat riwayat transaksi barang masuk"
                title="Lihat daftar barang masuk"
            >
                <?= icon('arrow-up-right', 16) ?>
            </a>
        </div>
        <h2 class="kpi-label">Barang Masuk Bulan Ini</h2>
        <div class="kpi-value tabular-nums">
            <?= e($formatInt((int) $masukBulan['total_unit'])) ?> <span class="kpi-unit">Unit</span>
        </div>
        <div class="kpi-sub tabular-nums">
            <span class="badge <?= e($deltaBadgeClass) ?>">
                <span aria-hidden="true"><?= e($deltaArrow) ?></span>
                <span><?= e($deltaPrefix . number_format($deltaPercent, 1, ',', '.')) ?>%</span>
            </span>
            <span>
                vs bln lalu · <?= e($formatInt((int) $masukBulan['total_transaksi'])) ?> dok · Keluar <?= e($formatInt((int) $masukBulan['keluar_bulan_ini_unit'])) ?> unit
            </span>
        </div>
    </article>

    <!-- KPI 4: Stok Menipis / Habis -->
    <article class="card kpi-card">
        <div class="kpi-header">
            <span class="kpi-icon-circle <?= e($kritisIconCircleClass) ?>" aria-hidden="true">
                <?= icon('alert-triangle', 20) ?>
            </span>
            <a
                href="<?= e(route('barang.index', [], ['status_stok' => 'kritis'])) ?>"
                class="kpi-arrow-btn"
                aria-label="Lihat daftar barang dengan stok menipis atau habis"
                title="Lihat stok kritis"
            >
                <?= icon('arrow-up-right', 16) ?>
            </a>
        </div>
        <h2 class="kpi-label">Stok Menipis / Habis</h2>
        <div class="kpi-value tabular-nums">
            <?= e($formatInt((int) $stokKritis['total_kritis'])) ?> <span class="kpi-unit">Item</span>
        </div>
        <div class="kpi-sub tabular-nums">
            <?php if ((int) $stokKritis['total_kritis'] === 0): ?>
                <span class="badge badge--positive">
                    <span aria-hidden="true">●</span>
                    <span>Semua Stok Aman</span>
                </span>
            <?php else: ?>
                <span class="badge badge--danger">
                    <span aria-hidden="true">✕</span>
                    <span><?= e($formatInt((int) $stokKritis['habis'])) ?> Habis</span>
                </span>
                <span class="badge badge--warning">
                    <span aria-hidden="true">▲</span>
                    <span><?= e($formatInt((int) $stokKritis['menipis'])) ?> Menipis</span>
                </span>
            <?php endif; ?>
        </div>
    </article>
</section>

<!-- Baris 2: Grafik Tren Barang Masuk vs Keluar (7 col) & Daftar Stok Menipis (5 col) -->
<section class="dashboard-grid" aria-label="Tren Mutasi dan Peringatan Stok">
    <article
        class="card col-span-7"
        data-trend-widget
        data-trend-endpoint="<?= e(route('dashboard.index')) ?>"
        data-trend-payload="<?= e($trendPayloadJson) ?>"
        data-trend-recent-type="<?= e($currentRecentType) ?>"
        aria-labelledby="trend-chart-heading"
    >
        <div class="card-header">
            <div>
                <h2 id="trend-chart-heading" class="card-title">Tren Barang Masuk vs Barang Keluar</h2>
                <p class="card-subtitle tabular-nums" data-trend-subtitle>
                    Periode <?= e($formatDate((string) ($trend['start_date'] ?? ''), 'd M Y')) ?> – <?= e($formatDate((string) ($trend['end_date'] ?? ''), 'd M Y')) ?>
                    · Masuk: <strong>+<?= e($formatInt((int) ($trend['totals']['masuk_unit'] ?? 0))) ?></strong> unit
                    · Keluar: <strong>-<?= e($formatInt((int) ($trend['totals']['keluar_unit'] ?? 0))) ?></strong> unit
                </p>
            </div>

            <div class="trend-controls">
                <div class="chip-group" role="group" aria-label="Pilih periode grafik tren">
                    <?php foreach ($periodOptions as $pKey => $pLabel): ?>
                        <?php $isPeriodActive = $currentPeriod === $pKey; ?>
                        <a
                            href="<?= e($buildDashUrl(['period' => $pKey])) ?>"
                            class="chip<?= $isPeriodActive ? ' is-active' : '' ?>"
                            data-trend-period="<?= e($pKey) ?>"
                            <?= $isPeriodActive ? 'aria-current="true"' : '' ?>
                        >
                            <?= e($pLabel) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <form method="GET" action="<?= e(route('dashboard.index')) ?>" class="trend-category-form">
                    <input type="hidden" name="period" value="<?= e($currentPeriod) ?>" data-trend-hidden-period>
                    <?php if ($currentRecentType !== ''): ?>
                        <input type="hidden" name="recent_type" value="<?= e($currentRecentType) ?>">
                    <?php endif; ?>
                    <label for="dashboard-trend-kategori" class="sr-only">Filter kategori grafik tren</label>
                    <select
                        id="dashboard-trend-kategori"
                        name="kategori_id"
                        class="form-control trend-select"
                        data-trend-kategori
                    >
                        <option value="">Semua Kategori</option>
                        <?php foreach ($categories as $cat): ?>
                            <option
                                value="<?= e((string) $cat->id) ?>"
                                <?= $currentKategoriId === (string) $cat->id ? 'selected' : '' ?>
                            >
                                <?= e($cat->namaKategori) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <div class="trend-legend-row">
            <div class="trend-legend" aria-label="Legenda seri grafik">
                <span class="trend-legend-item">
                    <span class="legend-dot legend-dot--masuk" aria-hidden="true"></span>
                    <span>Barang Masuk (Unit)</span>
                </span>
                <span class="trend-legend-item">
                    <span class="legend-dot legend-dot--keluar" aria-hidden="true"></span>
                    <span>Barang Keluar (Unit)</span>
                </span>
            </div>
            <div class="trend-hover-readout tabular-nums" data-trend-readout aria-live="polite">
                Arahkan kursor atau fokus pada titik grafik untuk melihat rincian periode.
            </div>
        </div>

        <div class="trend-chart-wrap" data-trend-chart-wrap>
            <?php if ($series === []): ?>
                <div class="empty-state">
                    <p class="empty-state-desc">Belum ada data transaksi pada rentang periode yang dipilih.</p>
                </div>
            <?php else: ?>
                <svg
                    class="trend-svg"
                    viewBox="0 0 <?= e((string) $svgW) ?> <?= e((string) $svgH) ?>"
                    role="img"
                    aria-labelledby="trend-chart-heading"
                    data-trend-svg
                >
                    <defs>
                        <linearGradient id="trend-masuk-grad" x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stop-color="#F1F5DA" stop-opacity="0.95"/>
                            <stop offset="100%" stop-color="#FFFFFF" stop-opacity="0"/>
                        </linearGradient>
                    </defs>

                    <!-- Garis grid horizontal & label sumbu Y -->
                    <g data-trend-grid>
                        <?php for ($g = 0; $g <= 4; $g++): ?>
                            <?php
                            $tickVal = (int) round(($niceMax / 4) * $g);
                            $gy = number_format($yFor($tickVal), 2, '.', '');
                            ?>
                            <line
                                class="trend-grid-line"
                                x1="<?= e((string) $padL) ?>"
                                y1="<?= e($gy) ?>"
                                x2="<?= e((string) ($svgW - $padR)) ?>"
                                y2="<?= e($gy) ?>"
                            />
                            <text
                                class="trend-axis-label tabular-nums"
                                x="<?= e((string) ($padL - 8)) ?>"
                                y="<?= e(number_format((float) $gy + 4, 2, '.', '')) ?>"
                                text-anchor="end"
                            >
                                <?= e($formatInt($tickVal)) ?>
                            </text>
                        <?php endfor; ?>
                    </g>

                    <!-- Area & Kurva Barang Masuk / Keluar -->
                    <g data-trend-paths>
                        <?php if ($masukAreaPath !== ''): ?>
                            <path class="trend-area-masuk" d="<?= e($masukAreaPath) ?>" fill="url(#trend-masuk-grad)"/>
                        <?php endif; ?>
                        <?php if ($masukLinePath !== ''): ?>
                            <path class="trend-line-masuk" d="<?= e($masukLinePath) ?>" fill="none"/>
                        <?php endif; ?>
                        <?php if ($keluarLinePath !== ''): ?>
                            <path class="trend-line-keluar" d="<?= e($keluarLinePath) ?>" fill="none"/>
                        <?php endif; ?>
                    </g>

                    <!-- Label sumbu X & titik data interaktif -->
                    <g data-trend-points>
                        <?php foreach ($series as $idx => $pt): ?>
                            <?php
                            $cx = number_format($masukCoords[$idx]['x'], 2, '.', '');
                            $ym = number_format($masukCoords[$idx]['y'], 2, '.', '');
                            $yk = number_format($keluarCoords[$idx]['y'], 2, '.', '');
                            $lbl = (string) ($pt['label'] ?? '');
                            $mUnit = (int) ($pt['masuk_unit'] ?? 0);
                            $kUnit = (int) ($pt['keluar_unit'] ?? 0);
                            $mTrx = (int) ($pt['masuk_transaksi'] ?? 0);
                            $kTrx = (int) ($pt['keluar_transaksi'] ?? 0);
                            $ariaPoint = sprintf(
                                '%s: Barang Masuk %s unit (%s dokumen), Barang Keluar %s unit (%s dokumen)',
                                $lbl,
                                $formatInt($mUnit),
                                $formatInt($mTrx),
                                $formatInt($kUnit),
                                $formatInt($kTrx)
                            );
                            ?>
                            <text
                                class="trend-axis-label"
                                x="<?= e($cx) ?>"
                                y="<?= e((string) ($svgH - 10)) ?>"
                                text-anchor="middle"
                            >
                                <?= e($lbl) ?>
                            </text>
                            <g
                                class="trend-point-group"
                                tabindex="0"
                                role="button"
                                aria-label="<?= e($ariaPoint) ?>"
                                data-trend-idx="<?= e((string) $idx) ?>"
                            >
                                <line
                                    class="trend-guide-line"
                                    x1="<?= e($cx) ?>"
                                    y1="<?= e((string) $padT) ?>"
                                    x2="<?= e($cx) ?>"
                                    y2="<?= e((string) ($padT + $plotH)) ?>"
                                />
                                <circle class="trend-dot-keluar" cx="<?= e($cx) ?>" cy="<?= e($yk) ?>" r="4"/>
                                <circle class="trend-dot-masuk" cx="<?= e($cx) ?>" cy="<?= e($ym) ?>" r="4.5"/>
                                <rect
                                    class="trend-hit-area"
                                    x="<?= e(number_format($masukCoords[$idx]['x'] - 18, 2, '.', '')) ?>"
                                    y="<?= e((string) $padT) ?>"
                                    width="36"
                                    height="<?= e((string) $plotH) ?>"
                                />
                            </g>
                        <?php endforeach; ?>
                    </g>

                    <!-- Tooltip SVG Gelap (#28272C) tanpa inline style -->
                    <g class="trend-tooltip" data-trend-tooltip hidden>
                        <rect class="trend-tooltip-bg" x="0" y="0" width="176" height="66" rx="10"/>
                        <text class="trend-tooltip-title" x="12" y="20" data-tooltip-label></text>
                        <text class="trend-tooltip-masuk" x="12" y="39" data-tooltip-masuk></text>
                        <text class="trend-tooltip-keluar" x="12" y="55" data-tooltip-keluar></text>
                    </g>
                </svg>
            <?php endif; ?>
        </div>

        <!-- Alternatif Tabel HTML Aksesibel -->
        <details class="trend-table-details">
            <summary class="trend-table-summary">Tampilkan sebagai tabel</summary>
            <div class="table-wrap trend-table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Periode</th>
                            <th scope="col" class="text-right">Masuk (Unit)</th>
                            <th scope="col" class="text-right">Dok. Masuk</th>
                            <th scope="col" class="text-right">Keluar (Unit)</th>
                            <th scope="col" class="text-right">Dok. Keluar</th>
                            <th scope="col" class="text-right">Selisih</th>
                        </tr>
                    </thead>
                    <tbody data-trend-table-body>
                        <?php foreach ($series as $row): ?>
                            <?php
                            $mUnit = (int) ($row['masuk_unit'] ?? 0);
                            $kUnit = (int) ($row['keluar_unit'] ?? 0);
                            $net = $mUnit - $kUnit;
                            $netPrefix = $net > 0 ? '+' : '';
                            ?>
                            <tr>
                                <td class="text-strong"><?= e((string) ($row['label'] ?? '')) ?></td>
                                <td class="text-right tabular-nums text-positive">+<?= e($formatInt($mUnit)) ?></td>
                                <td class="text-right tabular-nums"><?= e($formatInt((int) ($row['masuk_transaksi'] ?? 0))) ?></td>
                                <td class="text-right tabular-nums text-danger">-<?= e($formatInt($kUnit)) ?></td>
                                <td class="text-right tabular-nums"><?= e($formatInt((int) ($row['keluar_transaksi'] ?? 0))) ?></td>
                                <td class="text-right tabular-nums text-strong"><?= e($netPrefix . $formatInt($net)) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </details>
    </article>

    <!-- Daftar Stok Menipis & Perlu Restock -->
    <article class="card col-span-5" aria-labelledby="critical-stock-heading">
        <div class="card-header">
            <div>
                <h2 id="critical-stock-heading" class="card-title">Stok Menipis &amp; Perlu Restock</h2>
                <p class="card-subtitle">Barang aktif dengan stok &le; stok minimum</p>
            </div>
            <a
                href="<?= e(route('barang.index', [], ['status_stok' => 'kritis'])) ?>"
                class="kpi-arrow-btn"
                aria-label="Lihat semua barang stok menipis atau habis"
                title="Lihat semua stok kritis"
            >
                <?= icon('arrow-up-right', 16) ?>
            </a>
        </div>

        <?php if ($criticalItems === []): ?>
            <div class="empty-state empty-state--compact">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('check-circle', 22) ?>
                </div>
                <h3 class="empty-state-title">Semua stok dalam batas aman</h3>
                <p class="empty-state-desc">
                    Tidak ada barang aktif yang berada pada atau di bawah ambang stok minimum.
                </p>
            </div>
        <?php else: ?>
            <ul class="critical-list">
                <?php foreach ($criticalItems as $item): ?>
                    <li class="critical-item">
                        <div class="critical-item-main">
                            <div class="critical-item-top">
                                <?= $view->partial('partials/stock_badge', [
                                    'statusStok' => (string) ($item['status_stok'] ?? ''),
                                    'stok' => (int) ($item['stok'] ?? 0),
                                    'stokMinimum' => (int) ($item['stok_minimum'] ?? 0),
                                ]) ?>
                                <a
                                    href="<?= e(route('barang.show', ['id' => (int) $item['id']])) ?>"
                                    class="cell-primary critical-item-name"
                                >
                                    <?= e((string) ($item['nama_barang'] ?? '')) ?>
                                </a>
                            </div>
                            <div class="critical-item-meta tabular-nums">
                                <span class="font-mono"><?= e((string) ($item['kode_barang'] ?? '')) ?></span>
                                <span aria-hidden="true">·</span>
                                <span><?= e((string) ($item['nama_lokasi'] ?? '')) ?></span>
                                <span aria-hidden="true">·</span>
                                <strong class="text-strong">
                                    <?= e($formatInt((int) ($item['stok'] ?? 0))) ?> / <?= e($formatInt((int) ($item['stok_minimum'] ?? 0))) ?>
                                    <?= e((string) ($item['satuan'] ?? '')) ?>
                                </strong>
                            </div>
                        </div>

                        <?php if ($canCreateMasuk): ?>
                            <a
                                href="<?= e(route('barang_masuk.create', [], ['barang_id' => (int) $item['id']])) ?>"
                                class="btn btn--outline btn--sm"
                                title="Catat barang masuk untuk <?= e((string) ($item['nama_barang'] ?? '')) ?>"
                            >
                                <?= icon('plus', 14) ?>
                                <span>Masuk</span>
                            </a>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </article>
</section>

<!-- Baris 3: Sebaran Inventaris (4 col) & Transaksi Terbaru (8 col) -->
<section class="dashboard-grid" aria-label="Sebaran Inventaris dan Transaksi Terbaru">
    <article class="card col-span-4" aria-labelledby="distribution-heading">
        <div class="card-header">
            <div>
                <h2 id="distribution-heading" class="card-title">Sebaran Kategori &amp; Kondisi Aset</h2>
                <p class="card-subtitle">Distribusi stok aktif dan status fisik aset tetap</p>
            </div>
        </div>

        <div class="dist-section">
            <h3 class="dist-subheading">Sebaran per Kategori</h3>
            <?php if ($byCategory === []): ?>
                <p class="text-muted">Belum ada kategori barang aktif.</p>
            <?php else: ?>
                <ul class="dist-list">
                    <?php foreach (array_slice($byCategory, 0, 5) as $catRow): ?>
                        <?php
                        $catStok = (int) ($catRow['total_stok'] ?? 0);
                        $catSku = (int) ($catRow['total_sku'] ?? 0);
                        ?>
                        <li class="dist-row">
                            <div class="dist-row-head">
                                <a
                                    href="<?= e(route('barang.index', [], ['kategori_id' => (int) $catRow['kategori_id']])) ?>"
                                    class="cell-primary"
                                >
                                    <?= e((string) $catRow['nama_kategori']) ?>
                                </a>
                                <span class="tabular-nums text-muted">
                                    <strong class="text-strong"><?= e($formatInt($catStok)) ?></strong> unit · <?= e($formatInt($catSku)) ?> SKU
                                </span>
                            </div>
                            <progress
                                class="dist-progress"
                                value="<?= e((string) $catStok) ?>"
                                max="<?= e((string) $maxCatStok) ?>"
                                aria-label="Proporsi stok kategori <?= e((string) $catRow['nama_kategori']) ?>"
                            ></progress>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>

        <div class="dist-section dist-section--bordered">
            <h3 class="dist-subheading">Kondisi Aset Tetap</h3>
            <div class="condition-grid">
                <?php foreach ($byAssetCondition as $condRow): ?>
                    <?php
                    $condKey = (string) ($condRow['kondisi'] ?? '');
                    [$badgeClass, $symbol, $condLabel] = $kondisiBadgeMeta($condKey);
                    ?>
                    <a
                        href="<?= e(route('barang.index', [], ['jenis_barang' => Barang::JENIS_ASET, 'kondisi' => $condKey])) ?>"
                        class="condition-tile"
                    >
                        <span class="badge <?= e($badgeClass) ?>">
                            <span aria-hidden="true"><?= e($symbol) ?></span>
                            <span><?= e($condLabel) ?></span>
                        </span>
                        <span class="condition-tile-nums tabular-nums">
                            <strong><?= e($formatInt((int) ($condRow['total_unit'] ?? 0))) ?></strong> unit
                            <span class="text-muted">(<?= e($formatInt((int) ($condRow['total_sku'] ?? 0))) ?> SKU)</span>
                        </span>
                    </a>
                <?php endforeach; ?>
            </div>
        </div>
    </article>

    <article class="card col-span-8" aria-labelledby="recent-tx-heading">
        <div class="card-header">
            <div>
                <h2 id="recent-tx-heading" class="card-title">Transaksi Terbaru (Masuk &amp; Keluar)</h2>
                <p class="card-subtitle">Jejak dokumen selesai dan dibatalkan (void) terkini</p>
            </div>

            <div class="recent-tx-controls">
                <div class="chip-group" role="group" aria-label="Filter tipe transaksi terbaru">
                    <?php foreach ($recentChips as $chip): ?>
                        <?php $isRecentActive = $currentRecentType === $chip['key']; ?>
                        <a
                            href="<?= e($buildDashUrl(['recent_type' => $chip['key']])) ?>"
                            class="chip<?= $isRecentActive ? ' is-active' : '' ?>"
                            <?= $isRecentActive ? 'aria-current="true"' : '' ?>
                        >
                            <?= e($chip['label']) ?>
                        </a>
                    <?php endforeach; ?>
                </div>

                <a href="<?= e(route('laporan.mutasi')) ?>" class="btn btn--outline btn--sm">
                    <span>Lihat Semua Mutasi</span>
                    <?= icon('arrow-up-right', 14) ?>
                </a>
            </div>
        </div>

        <?php if ($recentTransactions === []): ?>
            <div class="empty-state empty-state--compact">
                <div class="empty-state-icon" aria-hidden="true">
                    <?= icon('file-text', 22) ?>
                </div>
                <h3 class="empty-state-title">Belum ada transaksi mutasi</h3>
                <p class="empty-state-desc">
                    Transaksi barang masuk dan barang keluar yang dicatat akan langsung tampil di sini.
                </p>
            </div>
        <?php else: ?>
            <div class="table-wrap">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th scope="col">Kode Transaksi</th>
                            <th scope="col">Tanggal</th>
                            <th scope="col">Tipe</th>
                            <th scope="col">Pemasok / Penerima</th>
                            <th scope="col" class="text-right">Item &amp; Unit</th>
                            <th scope="col">Petugas</th>
                            <th scope="col">Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentTransactions as $tx): ?>
                            <?php
                            $isMasuk = ($tx['jenis_mutasi'] ?? '') === 'masuk';
                            $isVoid = ($tx['status'] ?? '') === 'dibatalkan';
                            $detailRoute = $isMasuk ? 'barang_masuk.show' : 'barang_keluar.show';
                            ?>
                            <tr>
                                <td>
                                    <a
                                        href="<?= e(route($detailRoute, ['id' => (int) ($tx['transaksi_id'] ?? 0)])) ?>"
                                        class="cell-primary font-mono"
                                    >
                                        <?= e((string) ($tx['kode_transaksi'] ?? '')) ?>
                                    </a>
                                </td>
                                <td class="tabular-nums"><?= e($formatDate((string) ($tx['tanggal_transaksi'] ?? ''))) ?></td>
                                <td>
                                    <?php if ($isMasuk): ?>
                                        <span class="badge badge--positive">
                                            <span aria-hidden="true">+</span>
                                            <span>Masuk</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge--warning">
                                            <span aria-hidden="true">-</span>
                                            <span>Keluar</span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                                <td><?= e((string) ($tx['pihak_terkait'] ?? '—')) ?></td>
                                <td class="text-right tabular-nums">
                                    <span class="<?= $isVoid ? 'mutation-qty--void' : 'text-strong' ?>">
                                        <?= e($formatInt((int) ($tx['total_items'] ?? 0))) ?> item ·
                                        <?= e(($isMasuk ? '+' : '-') . $formatInt((int) ($tx['total_unit'] ?? 0))) ?> unit
                                    </span>
                                </td>
                                <td><?= e((string) ($tx['petugas_nama'] ?? '—')) ?></td>
                                <td>
                                    <?php if ($isVoid): ?>
                                        <span class="badge badge--danger">
                                            <span aria-hidden="true">✕</span>
                                            <span>Dibatalkan</span>
                                        </span>
                                    <?php else: ?>
                                        <span class="badge badge--positive">
                                            <span aria-hidden="true">✓</span>
                                            <span>Selesai</span>
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </article>
</section>
