<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Middleware;

use Venom\AldoInventoryManagement\Core\CsrfTokenManager;
use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;
use Venom\AldoInventoryManagement\Exceptions\CsrfMismatchException;

/**
 * Mewajibkan token CSRF valid pada seluruh permintaan mutasi (POST, PUT, PATCH, DELETE).
 */
final class CsrfMiddleware implements MiddlewareInterface
{
    public function __construct(
        private readonly CsrfTokenManager $csrf,
    ) {
    }

    public function handle(Request $request, callable $next): Response
    {
        if (!$request->isMutatingMethod()) {
            return $next($request);
        }

        if (!$request->isCsrfVerified()) {
            $submittedToken = $request->header('X-CSRF-TOKEN') ?? $request->post('_token');
            if (!$this->csrf->verify(is_string($submittedToken) ? $submittedToken : null)) {
                throw new CsrfMismatchException();
            }

            $request->markCsrfVerified();
        }

        return $next($request);
    }
}
