<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Middleware;

use Venom\AldoInventoryManagement\Core\Request;
use Venom\AldoInventoryManagement\Core\Response;

/**
 * Kontrak standar untuk setiap middleware dalam pipeline HTTP.
 */
interface MiddlewareInterface
{
    /**
     * @param callable(Request): Response $next
     */
    public function handle(Request $request, callable $next): Response;
}
