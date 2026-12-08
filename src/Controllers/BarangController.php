<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Controllers;

use Venom\AldoInventoryManagement\Core\FlashMessage;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\View;
use Venom\AldoInventoryManagement\Core\ViewHelpers;
use Venom\AldoInventoryManagement\Exceptions\NotFoundException;
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Models\Barang;
use Venom\AldoInventoryManagement\Services\BarangService;

/**
 * Controller Master Barang/Aset, Pemantauan Stok, Detail Mutasi, dan Update Operasional (M6).
 */
final class BarangController
{
    public function __construct(
        private readonly BarangService $barangService,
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
            'status_stok' => trim((string) $request->query('status_stok', '')),
            'kategori_id' => trim((string) $request->query('kategori_id', '')),
            'lokasi_id' => trim((string) $request->query('lokasi_id', '')),
            'jenis_barang' => trim((string) $request->query('jenis_barang', '')),
            'kondisi' => trim((string) $request->query('kondisi', '')),
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', 'nama_barang')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC',
        ];

        $result = $this->barangService->list(
            filters: [
                'search' => $filters['search'],
                'status_stok' => $filters['status_stok'],
                'kategori_id' => $filters['kategori_id'],
                'lokasi_id' => $filters['lokasi_id'],
                'jenis_barang' => $filters['jenis_barang'],
                'kondisi' => $filters['kondisi'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        $stockSummary = $this->barangService->stockStatusSummary();

        return $this->renderTemplate('barang/index', [
            'title' => 'Barang & Aset',
            'activeMenu' => 'barang',
            'items' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
            'searchQuery' => $filters['search'],
            'categories' => $this->barangService->listActiveCategories(),
            'locations' => $this->barangService->listActiveLocations(),
            'stockSummary' => $stockSummary,
            'criticalStockCount' => $stockSummary['kritis'],
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
        ], $request);
    }

    public function show(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $pagination = $request->validatedPagination(10, [10, 25, 50]);
        $detail = $this->barangService->getDetailWithMutations($id, $pagination['page'], $pagination['per_page']);
        $mutations = $detail['mutations'];

        return $this->renderTemplate('barang/show', [
            'title' => 'Detail Barang: ' . $detail['barang']->namaBarang,
            'activeMenu' => 'barang',
            'barang' => $detail['barang'],
            'mutations' => $mutations['items'],
            'pagination' => [
                'total' => $mutations['total'],
                'page' => $mutations['page'],
                'per_page' => $mutations['per_page'],
                'total_pages' => $mutations['total_pages'],
            ],
        ], $request);
    }

    public function create(Request $request): Response
    {
        return $this->renderTemplate('barang/form', [
            'title' => 'Tambah Barang / Aset',
            'activeMenu' => 'barang',
            'mode' => 'create',
            'barang' => null,
            'categories' => $this->barangService->listActiveCategories(),
            'locations' => $this->barangService->listActiveLocations(),
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => $this->routeOrFallback('barang.store', [], '/barang'),
            'formMethod' => 'POST',
        ], $request);
    }

    public function store(Request $request): Response
    {
        $payload = [
            'kode_barang' => (string) $request->post('kode_barang', ''),
            'nama_barang' => (string) $request->post('nama_barang', ''),
            'kategori_id' => $request->post('kategori_id', ''),
            'lokasi_id' => $request->post('lokasi_id', ''),
            'jenis_barang' => (string) $request->post('jenis_barang', Barang::JENIS_HABIS_PAKAI),
            'satuan' => (string) $request->post('satuan', ''),
            'stok' => $request->post('stok', 0),
            'stok_minimum' => $request->post('stok_minimum', 0),
            'kondisi' => (string) $request->post('kondisi', Barang::KONDISI_BAIK),
            'harga_satuan' => $request->post('harga_satuan'),
            'keterangan' => $request->post('keterangan'),
            'is_active' => $request->post('is_active', '1'),
        ];

        try {
            $newId = $this->barangService->create($payload);
            $this->flash->success('Barang/aset baru berhasil didaftarkan.');

            return Response::redirect($this->routeOrFallback('barang.show', ['id' => $newId], '/barang/' . $newId));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only([
                    'kode_barang',
                    'nama_barang',
                    'kategori_id',
                    'lokasi_id',
                    'jenis_barang',
                    'satuan',
                    'stok',
                    'stok_minimum',
                    'kondisi',
                    'harga_satuan',
                    'keterangan',
                    'is_active',
                ]),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('barang.create', [], '/barang/create'));
        }
    }

    public function edit(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $barang = $this->barangService->findOrFail($id);

        return $this->renderTemplate('barang/form', [
            'title' => 'Ubah Barang / Aset',
            'activeMenu' => 'barang',
            'mode' => 'edit',
            'barang' => $barang,
            'categories' => $this->barangService->listActiveCategories(),
            'locations' => $this->barangService->listActiveLocations(),
            'jenisOptions' => Barang::JENIS_LABELS,
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => $this->routeOrFallback('barang.update', ['id' => $barang->id], '/barang/' . $barang->id),
            'formMethod' => 'PUT',
        ], $request);
    }

    public function update(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $payload = [
            'kode_barang' => (string) $request->post('kode_barang', ''),
            'nama_barang' => (string) $request->post('nama_barang', ''),
            'kategori_id' => $request->post('kategori_id', ''),
            'lokasi_id' => $request->post('lokasi_id', ''),
            'jenis_barang' => (string) $request->post('jenis_barang', Barang::JENIS_HABIS_PAKAI),
            'satuan' => (string) $request->post('satuan', ''),
            'stok_minimum' => $request->post('stok_minimum', 0),
            'kondisi' => (string) $request->post('kondisi', Barang::KONDISI_BAIK),
            'harga_satuan' => $request->post('harga_satuan'),
            'keterangan' => $request->post('keterangan'),
        ];

        if ($request->post('is_active') !== null) {
            $payload['is_active'] = $request->post('is_active');
        }

        try {
            $this->barangService->update($id, $payload);
            $this->flash->success('Data barang/aset berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('barang.show', ['id' => $id], '/barang/' . $id));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only([
                    'kode_barang',
                    'nama_barang',
                    'kategori_id',
                    'lokasi_id',
                    'jenis_barang',
                    'satuan',
                    'stok_minimum',
                    'kondisi',
                    'harga_satuan',
                    'keterangan',
                    'is_active',
                ]),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('barang.edit', ['id' => $id], '/barang/' . $id . '/edit'));
        }
    }

    public function editOperational(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $barang = $this->barangService->findOrFail($id);

        return $this->renderTemplate('barang/operational', [
            'title' => 'Update Operasional Barang',
            'activeMenu' => 'barang',
            'barang' => $barang,
            'locations' => $this->barangService->listActiveLocations(),
            'kondisiOptions' => Barang::KONDISI_LABELS,
            'formAction' => $this->routeOrFallback(
                'barang.operational.update',
                ['id' => $barang->id],
                '/barang/' . $barang->id . '/operasional'
            ),
            'formMethod' => 'PATCH',
        ], $request);
    }

    public function updateOperational(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $payload = [
            'lokasi_id' => $request->post('lokasi_id', ''),
            'kondisi' => (string) $request->post('kondisi', ''),
            'keterangan' => $request->post('keterangan'),
        ];

        try {
            $this->barangService->updateOperationalInfo($id, $payload);
            $this->flash->success('Informasi operasional barang berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('barang.show', ['id' => $id], '/barang/' . $id));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['lokasi_id', 'kondisi', 'keterangan']),
                $exception->errors()
            );

            return Response::redirect(
                $this->routeOrFallback('barang.operational.edit', ['id' => $id], '/barang/' . $id . '/operasional')
            );
        }
    }

    public function toggle(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        $newState = $this->barangService->toggleActive($id);
        $this->flash->success(
            $newState
                ? 'Barang/aset berhasil diaktifkan.'
                : 'Barang/aset berhasil dinonaktifkan.'
        );

        return Response::redirect($this->routeOrFallback('barang.index', [], '/barang'));
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data barang/aset tidak ditemukan.');
        }

        try {
            $this->barangService->delete($id);
            $this->flash->success('Barang/aset berhasil dihapus permanen.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
        }

        return Response::redirect($this->routeOrFallback('barang.index', [], '/barang'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data, ?Request $request = null): Response
    {
        if ($request !== null && !array_key_exists('authUser', $data)) {
            $data['authUser'] = $request->user();
        }

        if ($this->view->exists($template)) {
            $layout = $this->view->exists('layouts/app') ? 'layouts/app' : null;

            return Response::html($this->view->render($template, $data, $layout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Barang & Aset');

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
