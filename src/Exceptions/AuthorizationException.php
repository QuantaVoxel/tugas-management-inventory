<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use Throwable;

/**
 * Exception penolakan akses RBAC (HTTP 403 Forbidden).
 */
final class AuthorizationException extends AppException
{
    public function __construct(
        string $message = 'Anda tidak memiliki izin untuk mengakses halaman atau melakukan aksi ini.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 403, [], 0, $previous);
    }
}
