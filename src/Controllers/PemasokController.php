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
use Venom\AldoInventoryManagement\Services\PemasokService;

/**
 * Controller Master Pemasok (M5) dengan pola Post-Redirect-Get (PRG).
 */
final class PemasokController
{
    public function __construct(
        private readonly PemasokService $pemasokService,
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
            'sort' => trim((string) $request->query('sort', 'nama_pemasok')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC',
        ];

        $result = $this->pemasokService->list(
            filters: [
                'search' => $filters['search'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderTemplate('pemasok/index', [
            'title' => 'Master Pemasok',
            'activeMenu' => 'pemasok',
            'suppliers' => $result['items'],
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
        return $this->renderTemplate('pemasok/form', [
            'title' => 'Tambah Pemasok',
            'activeMenu' => 'pemasok',
            'mode' => 'create',
            'pemasok' => null,
            'formAction' => $this->routeOrFallback('pemasok.store', [], '/pemasok'),
            'formMethod' => 'POST',
        ], $request);
    }

    public function store(Request $request): Response
    {
        $payload = [
            'kode_pemasok' => (string) $request->post('kode_pemasok', ''),
            'nama_pemasok' => (string) $request->post('nama_pemasok', ''),
            'kontak_pic' => $request->post('kontak_pic'),
            'telepon' => $request->post('telepon'),
            'email' => $request->post('email'),
            'alamat' => $request->post('alamat'),
            'catatan' => $request->post('catatan'),
            'is_active' => $request->post('is_active', '1'),
        ];

        try {
            $this->pemasokService->create($payload);
            $this->flash->success('Data pemasok baru berhasil ditambahkan.');

            return Response::redirect($this->routeOrFallback('pemasok.index', [], '/pemasok'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_pemasok', 'nama_pemasok', 'kontak_pic', 'telepon', 'email', 'alamat', 'catatan', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('pemasok.create', [], '/pemasok/create'));
        }
    }

    public function edit(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data pemasok tidak ditemukan.');
        }

        $pemasok = $this->pemasokService->findOrFail($id);

        return $this->renderTemplate('pemasok/form', [
            'title' => 'Ubah Pemasok',
            'activeMenu' => 'pemasok',
            'mode' => 'edit',
            'pemasok' => $pemasok,
            'formAction' => $this->routeOrFallback('pemasok.update', ['id' => $pemasok->id], '/pemasok/' . $pemasok->id),
            'formMethod' => 'PUT',
        ], $request);
    }

    public function update(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data pemasok tidak ditemukan.');
        }

        $payload = [
            'kode_pemasok' => (string) $request->post('kode_pemasok', ''),
            'nama_pemasok' => (string) $request->post('nama_pemasok', ''),
            'kontak_pic' => $request->post('kontak_pic'),
            'telepon' => $request->post('telepon'),
            'email' => $request->post('email'),
            'alamat' => $request->post('alamat'),
            'catatan' => $request->post('catatan'),
        ];

        if ($request->post('is_active') !== null) {
            $payload['is_active'] = $request->post('is_active');
        }

        try {
            $this->pemasokService->update($id, $payload);
            $this->flash->success('Data pemasok berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('pemasok.index', [], '/pemasok'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_pemasok', 'nama_pemasok', 'kontak_pic', 'telepon', 'email', 'alamat', 'catatan', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('pemasok.edit', ['id' => $id], '/pemasok/' . $id . '/edit'));
        }
    }

    public function toggle(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data pemasok tidak ditemukan.');
        }

        $newState = $this->pemasokService->toggleActive($id);
        $this->flash->success(
            $newState
                ? 'Data pemasok berhasil diaktifkan.'
                : 'Data pemasok berhasil dinonaktifkan.'
        );

        return Response::redirect($this->routeOrFallback('pemasok.index', [], '/pemasok'));
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Data pemasok tidak ditemukan.');
        }

        try {
            $this->pemasokService->delete($id);
            $this->flash->success('Data pemasok berhasil dihapus permanen.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
        }

        return Response::redirect($this->routeOrFallback('pemasok.index', [], '/pemasok'));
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

        $title = ViewHelpers::e($data['title'] ?? 'Master Pemasok');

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
