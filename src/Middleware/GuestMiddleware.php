<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Middleware;

use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Core\Router;
use Venom\AldoInventoryManagement\Core\SessionManager;

/**
 * Mengarahkan pengguna yang sudah terautentikasi agar tidak membuka halaman tamu seperti /login.
 */
final class GuestMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly SessionManager $session,
        private readonly ?Router $router = null,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if ($this->session->isAuthenticated() && !$this->session->isIdleExpired()) {
            $target = ($this->router !== null && $this->router->hasNamedRoute('dashboard.index'))
                ? $this->router->route('dashboard.index')
                : '/dashboard';

            return Response::redirect($target);
        }

        return $next($request);
    }
}
