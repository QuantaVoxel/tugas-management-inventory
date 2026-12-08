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
use Venom\AldoInventoryManagement\Models\BarangMasuk;
use Venom\AldoInventoryManagement\Services\BarangMasukService;

/**
 * Controller transaksi Barang Masuk multi-item, detail, cetak bukti, dan void Admin (M7).
 */
final class BarangMasukController
{
    public function __construct(
        private readonly BarangMasukService $masukService,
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
            'tanggal_dari' => trim((string) $request->query('tanggal_dari', '')),
            'tanggal_sampai' => trim((string) $request->query('tanggal_sampai', '')),
            'pemasok_id' => trim((string) $request->query('pemasok_id', '')),
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', 'tanggal_masuk')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'DESC'))) === 'ASC' ? 'ASC' : 'DESC',
        ];

        $result = $this->masukService->list(
            filters: [
                'search' => $filters['search'],
                'tanggal_dari' => $filters['tanggal_dari'],
                'tanggal_sampai' => $filters['tanggal_sampai'],
                'pemasok_id' => $filters['pemasok_id'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderTemplate('barang_masuk/index', [
            'title' => 'Barang Masuk',
            'activeMenu' => 'barang_masuk',
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
            'pemasokOptions' => $this->masukService->listActivePemasok(),
            'statusOptions' => BarangMasuk::STATUS_LABELS,
        ], 'layouts/app', $request);
    }

    public function create(Request $request): Response
    {
        return $this->renderTemplate('barang_masuk/create', [
            'title' => 'Catat Barang Masuk',
            'activeMenu' => 'barang_masuk',
            'defaultTanggal' => $this->masukService->todayDate(),
            'pemasokOptions' => $this->masukService->listActivePemasok(),
            'barangOptions' => $this->masukService->listActiveBarang(),
            'selectedBarangId' => trim((string) $request->query('barang_id', '')),
            'formAction' => $this->routeOrFallback('barang_masuk.store', [], '/barang-masuk'),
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
            'tanggal_masuk' => (string) $request->post('tanggal_masuk', ''),
            'pemasok_id' => $request->post('pemasok_id', ''),
            'no_referensi' => $request->post('no_referensi'),
            'catatan' => $request->post('catatan'),
        ];

        $rawItems = $request->post('items', []);
        $items = is_array($rawItems) ? $rawItems : [];

        $oldInput = [
            'tanggal_masuk' => $header['tanggal_masuk'],
            'pemasok_id' => $header['pemasok_id'],
            'no_referensi' => $header['no_referensi'],
            'catatan' => $header['catatan'],
            'items' => $items,
        ];

        try {
            $newId = $this->masukService->create($header, $items, $authUser->id);
            $this->flash->success('Transaksi barang masuk berhasil dicatat dan stok telah diperbarui.');

            return Response::redirect(
                $this->routeOrFallback('barang_masuk.show', ['id' => $newId], '/barang-masuk/' . $newId)
            );
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput($oldInput, $exception->errors());

            return Response::redirect(
                $this->routeOrFallback('barang_masuk.create', [], '/barang-masuk/create')
            );
        }
    }

    public function show(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
        }

        $transaksi = $this->masukService->findOrFail($id);

        return $this->renderTemplate('barang_masuk/show', [
            'title' => 'Detail Barang Masuk: ' . $transaksi->kodeTransaksi,
            'activeMenu' => 'barang_masuk',
            'transaksi' => $transaksi,
        ], 'layouts/app', $request);
    }

    public function print(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
        }

        $transaksi = $this->masukService->findOrFail($id);

        return $this->renderTemplate('barang_masuk/print', [
            'title' => 'Bukti Penerimaan Barang — ' . $transaksi->kodeTransaksi,
            'printTitle' => 'Bukti Penerimaan Barang',
            'printSubtitle' => $transaksi->isVoided()
                ? 'Dokumen Transaksi Masuk (Status: Dibatalkan / VOID)'
                : 'Dokumen Transaksi Barang Masuk',
            'documentCode' => $transaksi->kodeTransaksi,
            'backUrl' => $this->routeOrFallback('barang_masuk.show', ['id' => $id], '/barang-masuk/' . $id),
            'signatures' => [
                ['role' => 'Petugas Penerima Gudang', 'name' => $transaksi->petugasNama],
                ['role' => 'Pengirim / Perwakilan Pemasok', 'name' => $transaksi->namaPemasok],
            ],
            'activeMenu' => 'barang_masuk',
            'transaksi' => $transaksi,
        ], 'layouts/print', $request);
    }

    public function void(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Transaksi barang masuk tidak ditemukan.');
        }

        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        $alasan = (string) $request->post('alasan_batal', $request->post('alasan', ''));

        try {
            $this->masukService->void($id, $authUser->id, $alasan);
            $this->flash->success('Transaksi barang masuk berhasil dibatalkan dan saldo stok telah disesuaikan.');
        } catch (InsufficientStockException $exception) {
            $detailMsg = implode(' ', $exception->messages());
            $this->flash->error($exception->getMessage() . ' ' . $detailMsg);
            $this->flash->withInput(
                ['alasan_batal' => $alasan],
                ['alasan_batal' => $exception->messages()]
            );
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(['alasan_batal' => $alasan], $exception->errors());
        }

        return Response::redirect(
            $this->routeOrFallback('barang_masuk.show', ['id' => $id], '/barang-masuk/' . $id)
        );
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

        $title = ViewHelpers::e($data['title'] ?? 'Barang Masuk');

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
