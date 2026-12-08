<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use Throwable;

/**
 * Exception saat rute atau entitas tidak ditemukan (HTTP 404 Not Found).
 */
final class NotFoundException extends AppException
{
    public function __construct(
        string $message = 'Halaman atau data yang diminta tidak ditemukan.',
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, 404, [], 0, $previous);
    }
}
