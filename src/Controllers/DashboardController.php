<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Controllers;

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Services\DashboardService;

/**
 * Controller Dashboard Ringkasan Inventaris (M2).
 */
final class DashboardController
{
    public function __construct(
        private readonly DashboardService $dashboardService,
        private readonly View $view,
        private readonly Router $router,
    ) {
    }

    public function index(Request $request): Response
    {
        $period = trim((string) $request->query('period', $request->query('periode', DashboardService::PERIOD_BULANAN)));
        $rawKategoriId = $request->query('kategori_id', '');
        $kategoriId = (is_numeric($rawKategoriId) && (int) $rawKategoriId > 0) ? (int) $rawKategoriId : null;
        $recentType = trim((string) $request->query('recent_type', 'all'));

        $dashboardData = $this->dashboardService->getDashboardData(
            period: $period,
            kategoriId: $kategoriId,
            recentType: $recentType,
        );

        if ($request->isAjax()) {
            return Response::json([
                'kpis' => $dashboardData['kpis'],
                'trend' => $dashboardData['trend'],
                'criticalItems' => $dashboardData['criticalItems'],
                'distribution' => $dashboardData['distribution'],
                'recentTransactions' => $dashboardData['recentTransactions'],
                'criticalStockCount' => $dashboardData['criticalStockCount'],
            ]);
        }

        $topbarActions = [
            [
                'label' => '+ Catat Masuk',
                'url' => $this->routeOrFallback('barang_masuk.create', [], '/barang-masuk/create'),
                'variant' => 'dark',
                'icon' => 'arrow-down-circle',
                'permission' => 'barang_masuk.create',
            ],
            [
                'label' => '+ Catat Keluar',
                'url' => $this->routeOrFallback('barang_keluar.create', [], '/barang-keluar/create'),
                'variant' => 'outline',
                'icon' => 'arrow-up-circle',
                'permission' => 'barang_keluar.create',
            ],
            [
                'label' => '+ Tambah Barang',
                'url' => $this->routeOrFallback('barang.create', [], '/barang/create'),
                'variant' => 'outline',
                'icon' => 'box',
                'permission' => 'barang.manage',
            ],
        ];

        $authUser = $request->user();
        if ($authUser !== null && $authUser->hasRole(AuthConfig::ROLE_PIMPINAN)) {
            $topbarActions = [
                [
                    'label' => 'Lihat Laporan',
                    'url' => $this->routeOrFallback('laporan.mutasi', [], '/laporan/mutasi'),
                    'variant' => 'dark',
                    'icon' => 'bar-chart',
                    'permission' => 'laporan.operational',
                ],
            ];
        }

        return $this->renderTemplate('dashboard/index', [
            'title' => 'Dashboard Inventaris',
            'activeMenu' => 'dashboard',
            'kpis' => $dashboardData['kpis'],
            'trend' => $dashboardData['trend'],
            'criticalItems' => $dashboardData['criticalItems'],
            'distribution' => $dashboardData['distribution'],
            'recentTransactions' => $dashboardData['recentTransactions'],
            'recentType' => $dashboardData['recentType'],
            'categories' => $dashboardData['categories'],
            'periodOptions' => $dashboardData['periodOptions'],
            'criticalStockCount' => $dashboardData['criticalStockCount'],
            'topbarActions' => $topbarActions,
            'filters' => [
                'period' => $dashboardData['trend']['period'],
                'kategori_id' => $kategoriId !== null ? (string) $kategoriId : '',
                'recent_type' => $dashboardData['recentType'],
            ],
        ], $request);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data, Request $request): Response
    {
        if (!array_key_exists('authUser', $data)) {
            $data['authUser'] = $request->user();
        }

        if ($this->view->exists($template)) {
            $layout = $this->view->exists('layouts/app') ? 'layouts/app' : null;

            return Response::html($this->view->render($template, $data, $layout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Dashboard Inventaris');

        return Response::html(sprintf(
            '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>%s</title></head>'
            . '<body><main><h1>%s</h1></main></body></html>',
            $title,
            $title
        ));
    }

    /**
     * @param array<string, scalar> $params
     */
    private function routeOrFallback(string $name, array $params, string $fallback): string
    {
        return $this->router->hasNamedRoute($name)
            ? $this->router->route($name, $params)
            : $fallback;
    }
}
