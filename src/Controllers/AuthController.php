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
use Venom\AldoInventoryManagement\Exceptions\ValidationException;
use Venom\AldoInventoryManagement\Services\AuthService;

/**
 * Controller autentikasi (login, logout) dan manajemen profil/kata sandi sendiri.
 */
final class AuthController
{
    public function __construct(
        private readonly AuthService $authService,
        private readonly View $view,
        private readonly FlashMessage $flash,
        private readonly Router $router,
    ) {
    }

    public function showLogin(Request $request): Response
    {
        return $this->renderTemplate('auth/login', [
            'title' => 'Masuk ke Sistem',
        ], 'layouts/auth');
    }

    public function login(Request $request): Response
    {
        $identifier = (string) $request->post('identifier', '');
        $password = (string) $request->post('password', '');

        try {
            $user = $this->authService->attemptLogin($identifier, $password);
            $this->flash->success(sprintf('Selamat datang kembali, %s.', $user->namaLengkap));

            return Response::redirect($this->routeOrFallback('dashboard.index', '/dashboard'));
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput(
                ['identifier' => trim($identifier)],
                $exception->errors()
            );

            return Response::redirect($this->routeOrFallback('auth.login', '/login'));
        }
    }

    public function logout(Request $request): Response
    {
        $this->authService->logout();

        return Response::redirect($this->routeOrFallback('auth.login', '/login'));
    }

    public function profile(Request $request): Response
    {
        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        $user = $this->authService->getProfile($authUser->id);

        return $this->renderTemplate('auth/profile', [
            'title' => 'Profil Saya',
            'activeMenu' => 'profile',
            'user' => $user,
        ], 'layouts/app');
    }

    public function updatePassword(Request $request): Response
    {
        $authUser = $request->user();
        if ($authUser === null) {
            throw new AuthorizationException('Silakan masuk terlebih dahulu.');
        }

        $currentPassword = (string) $request->post('current_password', '');
        $newPassword = (string) $request->post('new_password', '');
        $newPasswordConfirmation = (string) $request->post('new_password_confirmation', '');

        try {
            $this->authService->changeOwnPassword(
                $authUser->id,
                $currentPassword,
                $newPassword,
                $newPasswordConfirmation
            );
            $this->flash->success('Kata sandi Anda berhasil diperbarui.');
        } catch (ValidationException $exception) {
            $this->flash->error($exception->firstError() ?? $exception->getMessage());
            $this->flash->withInput([], $exception->errors());
        }

        return Response::redirect($this->routeOrFallback('profile.show', '/profil'));
    }

    /**
     * @param array<string, mixed> $data
     */
    private function renderTemplate(string $template, array $data, string $layout): Response
    {
        if ($this->view->exists($template)) {
            $resolvedLayout = $this->view->exists($layout) ? $layout : null;

            return Response::html($this->view->render($template, $data, $resolvedLayout));
        }

        $title = ViewHelpers::e($data['title'] ?? 'Sistem Manajemen Inventaris Barang');

        return Response::html(sprintf(
            '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>%s</title></head>'
            . '<body><main><h1>%s</h1></main></body></html>',
            $title,
            $title
        ));
    }

    private function routeOrFallback(string $name, string $fallback): string
    {
        return $this->router->hasNamedRoute($name)
            ? $this->router->route($name)
            : $fallback;
    }
}
