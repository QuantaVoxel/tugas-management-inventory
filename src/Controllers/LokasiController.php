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
use Venom\AldoInventoryManagement\Services\LokasiService;

/**
 * Controller Master Lokasi Penyimpanan (M4) dengan pola Post-Redirect-Get (PRG).
 */
final class LokasiController
{
    public function __construct(
        private readonly LokasiService $lokasiService,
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
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', 'nama_lokasi')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC',
        ];

        $result = $this->lokasiService->list(
            filters: [
                'search' => $filters['search'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderTemplate('lokasi/index', [
            'title' => 'Lokasi Penyimpanan',
            'activeMenu' => 'lokasi',
            'locations' => $result['items'],
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
        ], $request);
    }

    public function create(Request $request): Response
    {
        return $this->renderTemplate('lokasi/form', [
            'title' => 'Tambah Lokasi Penyimpanan',
            'activeMenu' => 'lokasi',
            'mode' => 'create',
            'lokasi' => null,
            'formAction' => $this->routeOrFallback('lokasi.store', [], '/lokasi'),
            'formMethod' => 'POST',
        ], $request);
    }

    public function store(Request $request): Response
    {
        $payload = [
            'kode_lokasi' => (string) $request->post('kode_lokasi', ''),
            'nama_lokasi' => (string) $request->post('nama_lokasi', ''),
            'keterangan' => $request->post('keterangan'),
            'is_active' => $request->post('is_active', '1'),
        ];

        try {
            $this->lokasiService->create($payload);
            $this->flash->success('Lokasi penyimpanan baru berhasil ditambahkan.');

            return Response::redirect($this->routeOrFallback('lokasi.index', [], '/lokasi'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_lokasi', 'nama_lokasi', 'keterangan', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('lokasi.create', [], '/lokasi/create'));
        }
    }

    public function edit(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Lokasi penyimpanan tidak ditemukan.');
        }

        $lokasi = $this->lokasiService->findOrFail($id);

        return $this->renderTemplate('lokasi/form', [
            'title' => 'Ubah Lokasi Penyimpanan',
            'activeMenu' => 'lokasi',
            'mode' => 'edit',
            'lokasi' => $lokasi,
            'formAction' => $this->routeOrFallback('lokasi.update', ['id' => $lokasi->id], '/lokasi/' . $lokasi->id),
            'formMethod' => 'PUT',
        ], $request);
    }

    public function update(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Lokasi penyimpanan tidak ditemukan.');
        }

        $payload = [
            'kode_lokasi' => (string) $request->post('kode_lokasi', ''),
            'nama_lokasi' => (string) $request->post('nama_lokasi', ''),
            'keterangan' => $request->post('keterangan'),
        ];

        if ($request->post('is_active') !== null) {
            $payload['is_active'] = $request->post('is_active');
        }

        try {
            $this->lokasiService->update($id, $payload);
            $this->flash->success('Data lokasi penyimpanan berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('lokasi.index', [], '/lokasi'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_lokasi', 'nama_lokasi', 'keterangan', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('lokasi.edit', ['id' => $id], '/lokasi/' . $id . '/edit'));
        }
    }

    public function toggle(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Lokasi penyimpanan tidak ditemukan.');
        }

        $newState = $this->lokasiService->toggleActive($id);
        $this->flash->success(
            $newState
                ? 'Lokasi penyimpanan berhasil diaktifkan.'
                : 'Lokasi penyimpanan berhasil dinonaktifkan.'
        );

        return Response::redirect($this->routeOrFallback('lokasi.index', [], '/lokasi'));
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Lokasi penyimpanan tidak ditemukan.');
        }

        try {
            $this->lokasiService->delete($id);
            $this->flash->success('Lokasi penyimpanan berhasil dihapus permanen.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
        }

        return Response::redirect($this->routeOrFallback('lokasi.index', [], '/lokasi'));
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

        $title = ViewHelpers::e($data['title'] ?? 'Lokasi Penyimpanan');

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
