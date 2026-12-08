<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use Throwable;

/**
 * Exception kegagalan verifikasi token CSRF pada permintaan mutasi (HTTP 419).
 */
final class CsrfMismatchException extends AppException
{
    public function __construct(
        string $message = 'Token keamanan CSRF tidak valid atau telah kedaluwarsa. Silakan muat ulang halaman dan coba lagi.',
        int $httpStatus = 419,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, [], 0, $previous);
    }
}
