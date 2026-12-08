<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Controllers;

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Exceptions\AuthorizationException;
use Venom\AldoInventoryManagement\Services\LaporanService;

/**
 * Controller Laporan & Riwayat Mutasi 5 Tab, Cetak Laporan Terfilter, dan Ekspor CSV (M9).
 */
final class LaporanController
{
    public function __construct(
        private readonly LaporanService $laporanService,
        private readonly View $view,
        private readonly Router $router,
    ) {
    }

    public function mutasi(Request $request): Response
    {
        $pagination = $request->validatedPagination(25, [10, 25, 50]);
        $filters = $this->extractFilters($request, LaporanService::TAB_MUTASI, 'tanggal_transaksi', 'DESC');

        $result = $this->laporanService->getMutasiReport(
            filters: $filters,
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderReportTab(
            request: $request,
            tab: LaporanService::TAB_MUTASI,
            template: 'laporan/mutasi',
            title: 'Laporan & Riwayat Mutasi',
            result: $result,
            filters: $filters,
        );
    }

    public function stok(Request $request): Response
    {
        $pagination = $request->validatedPagination(25, [10, 25, 50]);
        $filters = $this->extractFilters($request, LaporanService::TAB_STOK, 'nama_barang', 'ASC');

        $result = $this->laporanService->getStokReport(
            filters: $filters,
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderReportTab(
            request: $request,
            tab: LaporanService::TAB_STOK,
            template: 'laporan/stok',
            title: 'Laporan Posisi Stok & Kritis',
            result: $result,
            filters: $filters,
        );
    }

    public function masuk(Request $request): Response
    {
        $this->assertCanAccessTab($request, LaporanService::TAB_MASUK);

        $pagination = $request->validatedPagination(25, [10, 25, 50]);
        $filters = $this->extractFilters($request, LaporanService::TAB_MASUK, 'tanggal_masuk', 'DESC');

        $result = $this->laporanService->getMasukReport(
            filters: $filters,
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderReportTab(
            request: $request,
            tab: LaporanService::TAB_MASUK,
            template: 'laporan/masuk',
            title: 'Laporan Rekapitulasi Barang Masuk',
            result: $result,
            filters: $filters,
        );
    }

    public function keluar(Request $request): Response
    {
        $this->assertCanAccessTab($request, LaporanService::TAB_KELUAR);

        $pagination = $request->validatedPagination(25, [10, 25, 50]);
        $filters = $this->extractFilters($request, LaporanService::TAB_KELUAR, 'tanggal_keluar', 'DESC');

        $result = $this->laporanService->getKeluarReport(
            filters: $filters,
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderReportTab(
            request: $request,
            tab: LaporanService::TAB_KELUAR,
            template: 'laporan/keluar',
            title: 'Laporan Rekapitulasi Barang Keluar',
            result: $result,
            filters: $filters,
        );
    }

    public function aset(Request $request): Response
    {
        $this->assertCanAccessTab($request, LaporanService::TAB_ASET);

        $pagination = $request->validatedPagination(25, [10, 25, 50]);
        $filters = $this->extractFilters($request, LaporanService::TAB_ASET, 'nama_barang', 'ASC');

        $result = $this->laporanService->getAsetReport(
            filters: $filters,
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderReportTab(
            request: $request,
            tab: LaporanService::TAB_ASET,
            template: 'laporan/aset',
            title: 'Laporan Daftar & Kondisi Aset',
            result: $result,
            filters: $filters,
        );
    }

    public function print(Request $request): Response
    {
        $tab = $this->laporanService->normalizeTab((string) $request->query('tab', LaporanService::TAB_MUTASI));
        $this->assertCanAccessTab($request, $tab);

        [$defaultSort, $defaultDir] = $this->defaultSortForTab($tab);
        $filters = $this->extractFilters($request, $tab, $defaultSort, $defaultDir);
        $printData = $this->laporanService->getPrintData($tab, $filters);

        $backRoute = 'laporan.' . $tab;
        $backQuery = $this->activeFilterQuery($filters);
        $backUrl = $this->router->hasNamedRoute($backRoute)
            ? $this->router->route($backRoute, [], $backQuery)
            : '/laporan/' . $tab;

        $filterOptions = $this->laporanService->getFilterOptions();
        $barangOptions = $filterOptions['items'] ?? [];
        unset($filterOptions['items']);

        return $this->renderTemplate('laporan/print', array_merge($filterOptions, [
            'title' => $printData['title'],
            'printTitle' => $printData['title'],
            'activeMenu' => 'laporan',
            'tab' => $tab,
            'items' => $printData['items'],
            'barangOptions' => $barangOptions,
            'summary' => $printData['summary'],
            'total' => $printData['total'],
            'filters' => $filters,
            'printedAt' => $printData['printedAt'],
            'backUrl' => $backUrl,
            'showSignatures' => false,
        ]), $request, 'layouts/print');
    }

    public function export(Request $request): Response
    {
        $authUser = $request->user();
        if ($authUser === null || !AuthConfig::can($authUser->roleKode, 'laporan.export')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengekspor laporan CSV.');
        }

        $tab = $this->laporanService->normalizeTab((string) $request->query('tab', LaporanService::TAB_MUTASI));
        [$defaultSort, $defaultDir] = $this->defaultSortForTab($tab);
        $filters = $this->extractFilters($request, $tab, $defaultSort, $defaultDir);

        $csv = $this->laporanService->buildCsvExport($tab, $filters);

        return Response::csvDownload($csv['filename'], $csv['headers'], $csv['rows']);
    }

    public function exportCsv(Request $request): Response
    {
        return $this->export($request);
    }

    /**
     * @param array<string, mixed> $result
     * @param array<string, string> $filters
     */
    private function renderReportTab(
        Request $request,
        string $tab,
        string $template,
        string $title,
        array $result,
        array $filters,
    ): Response {
        $filterQuery = $this->activeFilterQuery($filters);
        $printQuery = array_merge(['tab' => $tab], $filterQuery);

        $printUrl = $this->routeOrFallback('laporan.print', [], '/laporan/print', $printQuery);
        $exportUrl = $this->routeOrFallback('laporan.export', [], '/laporan/export', $printQuery);

        $topbarActions = [
            [
                'label' => 'Ekspor CSV',
                'url' => $exportUrl,
                'variant' => 'outline',
                'icon' => 'download',
                'permission' => 'laporan.export',
            ],
            [
                'label' => 'Cetak Laporan',
                'url' => $printUrl,
                'variant' => 'dark',
                'icon' => 'printer',
                'permission' => 'laporan.operational',
            ],
        ];

        $filterOptions = $this->laporanService->getFilterOptions();
        $barangOptions = $filterOptions['items'] ?? [];
        unset($filterOptions['items']);

        $data = array_merge($filterOptions, [
            'title' => $title,
            'activeMenu' => 'laporan',
            'activeTab' => $tab,
            'items' => $result['items'],
            'barangOptions' => $barangOptions,
            'summary' => $result['summary'],
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
            'printUrl' => $printUrl,
            'exportUrl' => $exportUrl,
            'criticalStockCount' => $this->laporanService->getCriticalStockCount(),
            'topbarActions' => $topbarActions,
        ]);

        return $this->renderTemplate($template, $data, $request);
    }

    private function assertCanAccessTab(Request $request, string $tab): void
    {
        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        if ($this->laporanService->isManagerialTab($tab) && !AuthConfig::can($authUser->roleKode, 'laporan.managerial')) {
            throw new AuthorizationException('Anda tidak memiliki izin untuk mengakses laporan manajerial ini.');
        }
    }

    /**
     * @return array<string, string>
     */
    private function extractFilters(
        Request $request,
        string $tab,
        string $defaultSort,
        string $defaultDir,
    ): array {
        $rawDir = strtoupper(trim((string) $request->query('dir', $defaultDir)));
        $dir = in_array($rawDir, ['ASC', 'DESC'], true) ? $rawDir : $defaultDir;

        return [
            'search' => trim((string) $request->query('search', $request->query('q', ''))),
            'tanggal_dari' => trim((string) $request->query('tanggal_dari', '')),
            'tanggal_sampai' => trim((string) $request->query('tanggal_sampai', '')),
            'kategori_id' => trim((string) $request->query('kategori_id', '')),
            'lokasi_id' => trim((string) $request->query('lokasi_id', '')),
            'barang_id' => trim((string) $request->query('barang_id', '')),
            'jenis_mutasi' => trim((string) $request->query('jenis_mutasi', '')),
            'jenis_barang' => trim((string) $request->query('jenis_barang', '')),
            'status_stok' => trim((string) $request->query('status_stok', '')),
            'hanya_kritis' => trim((string) $request->query('hanya_kritis', '')),
            'pemasok_id' => trim((string) $request->query('pemasok_id', '')),
            'penerima' => trim((string) $request->query('penerima', '')),
            'kondisi' => trim((string) $request->query('kondisi', '')),
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', $defaultSort)),
            'dir' => $dir,
            'tab' => $tab,
        ];
    }

    /**
     * @param array<string, string> $filters
     * @return array<string, string>
     */
    private function activeFilterQuery(array $filters): array
    {
        $excluded = ['tab'];
        $query = [];

        foreach ($filters as $key => $value) {
            if (in_array($key, $excluded, true) || $value === '') {
                continue;
            }
            $query[$key] = $value;
        }

        return $query;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function defaultSortForTab(string $tab): array
    {
        return match ($tab) {
            LaporanService::TAB_STOK, LaporanService::TAB_ASET => ['nama_barang', 'ASC'],
            LaporanService::TAB_MASUK => ['tanggal_masuk', 'DESC'],
            LaporanService::TAB_KELUAR => ['tanggal_keluar', 'DESC'],
            default => ['tanggal_transaksi', 'DESC'],
        };
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(
        string $template,
        array $data,
        Request $request,
        string $layout = 'layouts/app',
    ): Response {
        if (!array_key_exists('authUser', $data)) {
            $data['authUser'] = $request->user();
        }

        if ($this->view->exists($template)) {
            $resolvedLayout = $this->view->exists($layout) ? $layout : null;

            return Response::html($this->view->render($template, $data, $resolvedLayout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Laporan Inventaris');

        return Response::html(sprintf(
            '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>%s</title></head>'
            . '<body><main><h1>%s</h1></main></body></html>',
            $title,
            $title
        ));
    }

    /**
     * @param array<string, scalar> $params
     * @param array<string, mixed> $query
     */
    private function routeOrFallback(string $name, array $params, string $fallback, array $query = []): string
    {
        if ($this->router->hasNamedRoute($name)) {
            return $this->router->route($name, $params, $query);
        }

        if ($query === []) {
            return $fallback;
        }

        return $fallback . '?' . http_build_query($query);
    }
}
