<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Controllers;

use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Exceptions\AuthorizationException;
use Venom\AldoInventoryManagement\Exceptions\InsufficientStockException;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\BarangKeluar;
use Venom\AldoInventoryManagement\Services\BarangKeluarService;

/**
 * Controller transaksi Barang Keluar multi-item, detail, cetak bukti, dan void Admin (M8).
 */
final class BarangKeluarController
{
    public function __construct(
        private readonly BarangKeluarService $keluarService,
        private readonly View $view,
        private readonly FlashMessage $flash,
        private readonly Router $router,
    ) {
    }

    public function index(Request $request): Response
    {
        $pagination = $request->validatedPagination(10, [10, 25, 50]);

        $filters = [
            'search' => trim((string) $request->query('search', $request->query('q', ''))),
            'penerima' => trim((string) $request->query('penerima', '')),
            'tanggal_dari' => trim((string) $request->query('tanggal_dari', '')),
            'tanggal_sampai' => trim((string) $request->query('tanggal_sampai', '')),
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', 'tanggal_keluar')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'DESC'))) === 'ASC' ? 'ASC' : 'DESC',
        ];

        $result = $this->keluarService->list(
            filters: [
                'search' => $filters['search'],
                'penerima' => $filters['penerima'],
                'tanggal_dari' => $filters['tanggal_dari'],
                'tanggal_sampai' => $filters['tanggal_sampai'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderTemplate('barang_keluar/index', [
            'title' => 'Barang Keluar',
            'activeMenu' => 'barang_keluar',
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
            'statusOptions' => BarangKeluar::STATUS_LABELS,
        ], 'layouts/app', $request);
    }

    public function create(Request $request): Response
    {
        return $this->renderTemplate('barang_keluar/create', [
            'title' => 'Catat Barang Keluar',
            'activeMenu' => 'barang_keluar',
            'defaultTanggal' => $this->keluarService->todayDate(),
            'barangOptions' => $this->keluarService->listActiveBarang(),
            'selectedBarangId' => trim((string) $request->query('barang_id', '')),
            'formAction' => $this->routeOrFallback('barang_keluar.store', [], '/barang-keluar'),
            'formMethod' => 'POST',
            'extraScripts' => ['/assets/js/transaction-items.js'],
        ], 'layouts/app', $request);
    }

    public function store(Request $request): Response
    {
        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        $header = [
            'tanggal_keluar' => (string) $request->post('tanggal_keluar', ''),
            'penerima' => (string) $request->post('penerima', ''),
            'catatan' => $request->post('catatan'),
        ];

        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? $rawItems : [];

        $oldInput = [
            'tanggal_keluar' => $header['tanggal_keluar'],
            'penerima' => $header['penerima'],
            'catatan' => $header['catatan'],
            'items' => $items,
        ];

        try {
            $newId = $this->keluarService->create($header, $items, $authUser->id);
            $this->flash->success('Transaksi barang keluar berhasil dicatat dan stok telah dikurangi.');

            return Response::redirect(
                $this->routeOrFallback('barang_keluar.show', ['id' => $newId], '/barang-keluar/' . $newId)
            );
        } catch (InsufficientStockException $exception) {
            $errors = $this->mapShortagesToRowErrors($items, $exception);
            $this->flash->error($exception->getMessage() . ' ' . implode(' ', $exception->messages()));
            $this->flash->withInput($oldInput, $errors);

            return Response::redirect(
                $this->routeOrFallback('barang_keluar.create', [], '/barang-keluar/create')
            );
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput($oldInput, $exception->errors());

            return Response::redirect(
                $this->routeOrFallback('barang_keluar.create', [], '/barang-keluar/create')
            );
        }
    }

    public function show(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
        }

        $transaksi = $this->keluarService->findOrFail($id);

        return $this->renderTemplate('barang_keluar/show', [
            'title' => 'Detail Barang Keluar: ' . $transaksi->kodeTransaksi,
            'activeMenu' => 'barang_keluar',
            'transaksi' => $transaksi,
        ], 'layouts/app', $request);
    }

    public function print(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
        }

        $transaksi = $this->keluarService->findOrFail($id);

        return $this->renderTemplate('barang_keluar/print', [
            'title' => 'Bukti Pengeluaran Barang — ' . $transaksi->kodeTransaksi,
            'printTitle' => 'Bukti Pengeluaran Barang',
            'printSubtitle' => $transaksi->isVoided()
                ? 'Dokumen Serah Terima Barang Keluar (Status: Dibatalkan / VOID)'
                : 'Dokumen Serah Terima Barang Keluar',
            'documentCode' => $transaksi->kodeTransaksi,
            'backUrl' => $this->routeOrFallback('barang_keluar.show', ['id' => $id], '/barang-keluar/' . $id),
            'signatures' => [
                ['role' => 'Petugas Gudang', 'name' => $transaksi->petugasNama],
                ['role' => 'Penerima / Unit Tujuan', 'name' => $transaksi->penerima],
            ],
            'activeMenu' => 'barang_keluar',
            'transaksi' => $transaksi,
        ], 'layouts/print', $request);
    }

    public function void(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang keluar tidak ditemukan.');
        }

        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        $alasan = (string) $request->post('alasan_batal', $request->post('alasan', ''));

        try {
            $this->keluarService->void($id, $authUser->id, $alasan);
            $this->flash->success('Transaksi barang keluar berhasil dibatalkan dan stok telah dikembalikan.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(['alasan_batal' => $alasan], $exception->errors());
        }

        return Response::redirect(
            $this->routeOrFallback('barang_keluar.show', ['id' => $id], '/barang-keluar/' . $id)
        );
    }

    /**
     * Memetakan daftar kekurangan stok ke error per baris item untuk ditandai di form multi-item.
     *
     * @param array<int|string, mixed> $items
     * @return array<string, list<string>>
     */
    private function mapShortagesToRowErrors(array $items, InsufficientStockException $exception): array
    {
        $rowIndexByBarangId = [];
        foreach ($items as $key => $rawItem) {
            if (is_array($rawItem) && is_numeric($rawItem['barang_id'] ?? null)) {
                $rowIndexByBarangId[(int) $rawItem['barang_id']] = (string) $key;
            }
        }

        $errors = [
            'items' => $exception->messages(),
        ];

        foreach ($exception->shortages() as $shortage) {
            $rowKey = $rowIndexByBarangId[$shortage['barang_id']] ?? null;
            if ($rowKey !== null) {
                $errors["items.{$rowKey}.jumlah"] = [
                    sprintf(
                        'Stok %s tersedia %d, tidak cukup untuk diminta %d.',
                        $shortage['nama_barang'],
                        $shortage['tersedia'],
                        $shortage['diminta']
                    ),
                ];
            }
        }

        return $errors;
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(
        string $template,
        array $data,
        string $layout = 'layouts/app',
        ?Request $request = null,
    ): Response {
        if ($request !== null && !array_key_exists('authUser', $data)) {
            $data['authUser'] = $request->user();
        }

        if ($this->view->exists($template)) {
            $resolvedLayout = $this->view->exists($layout) ? $layout : null;

            return Response::html($this->view->render($template, $data, $resolvedLayout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Barang Keluar');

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
