<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use RuntimeException;
use Throwable;

/**
 * Exception dasar aplikasi yang membawa kode status HTTP dan konteks opsional.
 */
class AppException extends RuntimeException
{
    /**
     * @param array<string, mixed> $context
     */
    public function __construct(
        string $message = 'Terjadi kesalahan pada aplikasi.',
        protected readonly int $httpStatus = 500,
        protected readonly array $context = [],
        int $code = 0,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $code, $previous);
    }

    public function getHttpStatus(): int
    {
        return $this->httpStatus;
    }

    /**
     * @return array<string, mixed>
     */
    public function getContext(): array
    {
        return $this->context;
    }
}
