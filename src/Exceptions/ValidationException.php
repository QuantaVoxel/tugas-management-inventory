<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Exceptions;

use Throwable;

/**
 * Exception validasi input domain yang menyimpan daftar error per field atau baris item.
 */
final class ValidationException extends AppException
{
    /**
     * @param array<string, list<string>|string> $errors
     */
    public function __construct(
        private readonly array $errors,
        string $message = 'Data yang dikirim tidak valid. Periksa kembali isian formulir.',
        int $httpStatus = 422,
        ?Throwable $previous = null,
    ) {
        parent::__construct($message, $httpStatus, ['errors' => $errors], 0, $previous);
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $normalized = [];

        foreach ($this->errors as $field => $messages) {
            if (is_array($messages)) {
                $normalized[$field] = array_values(array_map('strval', $messages));
            } else {
                $normalized[$field] = [(string) $messages];
            }
        }

        return $normalized;
    }

    public function firstError(?string $field = null): ?string
    {
        $all = $this->errors();

        if ($field !== null) {
            return $all[$field][0] ?? null;
        }

        foreach ($all as $messages) {
            if ($messages !== []) {
                return $messages[0];
            }
        }

        return null;
    }
}
