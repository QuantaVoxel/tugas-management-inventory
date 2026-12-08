<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Middleware;

use Venom\AldoInventoryManagement\Config\AuthConfig;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Exceptions\AuthorizationException;

/**
 * Menegakkan otorisasi RBAC 3 peran (admin, staff_gudang, pimpinan) di sisi server.
 */
final class RoleMiddleware implements MiddlewareInterface
{
    /**
     * @param list<string> $allowedRoles
     */
    public function __construct(
        private readonly array $allowedRoles,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        $user = $request->user();

        if ($user === null || !AuthConfig::roleMatches($user->roleKode, $this->allowedRoles)) {
            throw new AuthorizationException(
                'Anda tidak memiliki izin untuk mengakses halaman atau melakukan aksi ini.'
            );
        }

        return $next($request);
    }
}
