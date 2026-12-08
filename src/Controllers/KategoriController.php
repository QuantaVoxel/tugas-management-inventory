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
use Venom\AldoInventoryManagement\Services\KategoriBarangService;

/**
 * Controller Master Kategori Barang (M3) dengan pola Post-Redirect-Get (PRG).
 */
final class KategoriController
{
    public function __construct(
        private readonly KategoriBarangService $kategoriService,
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
            'sort' => trim((string) $request->query('sort', 'nama_kategori')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC',
        ];

        $result = $this->kategoriService->list(
            filters: [
                'search' => $filters['search'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        return $this->renderTemplate('kategori/index', [
            'title' => 'Kategori Barang',
            'activeMenu' => 'kategori',
            'categories' => $result['items'],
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
        return $this->renderTemplate('kategori/form', [
            'title' => 'Tambah Kategori Barang',
            'activeMenu' => 'kategori',
            'mode' => 'create',
            'kategori' => null,
            'formAction' => $this->routeOrFallback('kategori.store', [], '/kategori'),
            'formMethod' => 'POST',
        ], $request);
    }

    public function store(Request $request): Response
    {
        $payload = [
            'kode_kategori' => (string) $request->post('kode_kategori', ''),
            'nama_kategori' => (string) $request->post('nama_kategori', ''),
            'deskripsi' => $request->post('deskripsi'),
            'is_active' => $request->post('is_active', '1'),
        ];

        try {
            $this->kategoriService->create($payload);
            $this->flash->success('Kategori barang baru berhasil ditambahkan.');

            return Response::redirect($this->routeOrFallback('kategori.index', [], '/kategori'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_kategori', 'nama_kategori', 'deskripsi', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('kategori.create', [], '/kategori/create'));
        }
    }

    public function edit(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Kategori barang tidak ditemukan.');
        }

        $kategori = $this->kategoriService->findOrFail($id);

        return $this->renderTemplate('kategori/form', [
            'title' => 'Ubah Kategori Barang',
            'activeMenu' => 'kategori',
            'mode' => 'edit',
            'kategori' => $kategori,
            'formAction' => $this->routeOrFallback('kategori.update', ['id' => $kategori->id], '/kategori/' . $kategori->id),
            'formMethod' => 'PUT',
        ], $request);
    }

    public function update(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Kategori barang tidak ditemukan.');
        }

        $payload = [
            'kode_kategori' => (string) $request->post('kode_kategori', ''),
            'nama_kategori' => (string) $request->post('nama_kategori', ''),
            'deskripsi' => $request->post('deskripsi'),
        ];

        if ($request->post('is_active') !== null) {
            $payload['is_active'] = $request->post('is_active');
        }

        try {
            $this->kategoriService->update($id, $payload);
            $this->flash->success('Data kategori barang berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('kategori.index', [], '/kategori'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['kode_kategori', 'nama_kategori', 'deskripsi', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('kategori.edit', ['id' => $id], '/kategori/' . $id . '/edit'));
        }
    }

    public function toggle(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Kategori barang tidak ditemukan.');
        }

        $newState = $this->kategoriService->toggleActive($id);
        $this->flash->success(
            $newState
                ? 'Kategori barang berhasil diaktifkan.'
                : 'Kategori barang berhasil dinonaktifkan.'
        );

        return Response::redirect($this->routeOrFallback('kategori.index', [], '/kategori'));
    }

    public function destroy(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Kategori barang tidak ditemukan.');
        }

        try {
            $this->kategoriService->delete($id);
            $this->flash->success('Kategori barang berhasil dihapus permanen.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
        }

        return Response::redirect($this->routeOrFallback('kategori.index', [], '/kategori'));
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

        $title = ViewHelpers::e($data['title'] ?? 'Kategori Barang');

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
