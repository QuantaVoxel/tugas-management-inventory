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
use Venom\AldoInventoryManagement\Services\UserService;

/**
 * Controller manajemen pengguna & peran (khusus Admin) dengan pola Post-Redirect-Get (PRG).
 */
final class UserController
{
    public function __construct(
        private readonly UserService $userService,
        private readonly View $view,
        private readonly FlashMessage $flash,
        private readonly Router $router,
    ) {
    }

    public function index(Request $request): Response
    {
        $pagination = $request->validatedPagination(10, [10, 25, 50]);

        $filters = [
            'search' => trim((string) $request->query('search', '')),
            'role_id' => trim((string) $request->query('role_id', '')),
            'status' => trim((string) $request->query('status', '')),
            'sort' => trim((string) $request->query('sort', 'nama_lengkap')),
            'dir' => strtoupper(trim((string) $request->query('dir', 'ASC'))) === 'DESC' ? 'DESC' : 'ASC',
        ];

        $result = $this->userService->listUsers(
            filters: [
                'search' => $filters['search'],
                'role_id' => $filters['role_id'],
                'status' => $filters['status'],
            ],
            page: $pagination['page'],
            perPage: $pagination['per_page'],
            sort: $filters['sort'],
            dir: $filters['dir'],
        );

        $roles = $this->userService->listRolesWithCounts();

        return $this->renderTemplate('users/index', [
            'title' => 'Pengguna & Peran',
            'activeMenu' => 'users',
            'users' => $result['items'],
            'roles' => $roles,
            'pagination' => [
                'total' => $result['total'],
                'page' => $result['page'],
                'per_page' => $result['per_page'],
                'total_pages' => $result['total_pages'],
            ],
            'filters' => $filters,
            'currentUserId' => $request->user()?->id ?? 0,
        ]);
    }

    public function create(Request $request): Response
    {
        $roles = $this->userService->listRoles();

        return $this->renderTemplate('users/form', [
            'title' => 'Tambah Pengguna',
            'activeMenu' => 'users',
            'mode' => 'create',
            'user' => null,
            'roles' => $roles,
            'formAction' => $this->routeOrFallback('users.store', [], '/users'),
            'formMethod' => 'POST',
            'isSelf' => false,
        ]);
    }

    public function store(Request $request): Response
    {
        $payload = [
            'nama_lengkap' => (string) $request->post('nama_lengkap', ''),
            'username' => (string) $request->post('username', ''),
            'email' => (string) $request->post('email', ''),
            'role_id' => $request->post('role_id', ''),
            'password' => (string) $request->post('password', ''),
            'is_active' => $request->post('is_active', '1'),
        ];

        if ($request->post('password_confirmation') !== null) {
            $payload['password_confirmation'] = (string) $request->post('password_confirmation', '');
        }

        try {
            $this->userService->createUser($payload);
            $this->flash->success('Pengguna baru berhasil ditambahkan.');

            return Response::redirect($this->routeOrFallback('users.index', [], '/users'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['nama_lengkap', 'username', 'email', 'role_id', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('users.create', [], '/users/create'));
        }
    }

    public function edit(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        $user = $this->userService->findUserOrFail($id);
        $roles = $this->userService->listRoles();

        return $this->renderTemplate('users/form', [
            'title' => 'Ubah Pengguna',
            'activeMenu' => 'users',
            'mode' => 'edit',
            'user' => $user,
            'roles' => $roles,
            'formAction' => $this->routeOrFallback('users.update', ['id' => $user->id], '/users/' . $user->id),
            'formMethod' => 'PUT',
            'isSelf' => $user->id === ($request->user()?->id ?? 0),
        ]);
    }

    public function update(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        $actorId = $request->user()?->id ?? 0;

        $payload = [
            'nama_lengkap' => (string) $request->post('nama_lengkap', ''),
            'username' => (string) $request->post('username', ''),
            'email' => (string) $request->post('email', ''),
            'role_id' => $request->post('role_id', ''),
            'password' => (string) $request->post('password', ''),
        ];

        if ($request->post('password_confirmation') !== null) {
            $payload['password_confirmation'] = (string) $request->post('password_confirmation', '');
        }

        if ($request->post('is_active') !== null) {
            $payload['is_active'] = $request->post('is_active');
        }

        try {
            $this->userService->updateUser($id, $payload, $actorId);
            $this->flash->success('Data pengguna berhasil diperbarui.');

            return Response::redirect($this->routeOrFallback('users.index', [], '/users'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                $request->only(['nama_lengkap', 'username', 'email', 'role_id', 'is_active']),
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('users.edit', ['id' => $id], '/users/' . $id . '/edit'));
        }
    }

    public function toggle(Request $request, int $id): Response
    {
        if ($id <= 0) {
            throw new NotFoundException('Akun pengguna tidak ditemukan.');
        }

        $actorId = $request->user()?->id ?? 0;

        try {
            $newState = $this->userService->toggleActive($id, $actorId);
            $this->flash->success(
                $newState
                    ? 'Akun pengguna berhasil diaktifkan.'
                    : 'Akun pengguna berhasil dinonaktifkan.'
            );
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
        }

        return Response::redirect($this->routeOrFallback('users.index', [], '/users'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data): Response
    {
        if ($this->view->exists($template)) {
            $layout = $this->view->exists('layouts/app') ? 'layouts/app' : null;

            return Response::html($this->view->render($template, $data, $layout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Pengguna & Peran');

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
