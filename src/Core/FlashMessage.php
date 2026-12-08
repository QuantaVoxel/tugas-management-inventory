<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Core;

/**
 * Pengelola flash message satu kali pakai dan old input untuk pola Post-Redirect-Get (PRG).
 */
final class FlashMessage
{
    /** @var list<string> */
    private const ALLOWED_TYPES = ['success', 'error', 'warning', 'info'];

    /** @var list<string> */
    private const EXCLUDED_OLD_KEYS = [
        '_token',
        '_method',
        'password',
        'password_confirmation',
        'current_password',
        'new_password',
        'new_password_confirmation',
    ];

    /**
     * Cache hasil consume() selama satu siklus render agar partial flash & old() konsisten.
     *
     * @var array{
     *     messages: list<array{type: string, message: string}>,
     *     old: array<string, mixed>,
     *     errors: array<string, list<string>>
     * }|null
     */
    private ?array $consumedInRequest = null;

    public function __construct(
        private readonly SessionManager $session,
    ) {
    }

    public function set(string $type, string $message): void
    {
        $normalizedType = strtolower(trim($type));
        if (!in_array($normalizedType, self::ALLOWED_TYPES, true)) {
            $normalizedType = 'info';
        }

        $payload = $this->readRawPayload();
        $payload['messages'][] = [
            'type' => $normalizedType,
            'message' => $message,
        ];

        $this->session->set(SessionManager::KEY_FLASH, $payload);
    }

    public function success(string $message): void
    {
        $this->set('success', $message);
    }

    public function error(string $message): void
    {
        $this->set('error', $message);
    }

    public function warning(string $message): void
    {
        $this->set('warning', $message);
    }

    public function info(string $message): void
    {
        $this->set('info', $message);
    }

    /**
     * Menyimpan input lama (tanpa field sensitif) dan pesan validasi per field untuk 1 request berikutnya.
     *
     * @param array<string, mixed> $input
     * @param array<string, list<string>|string> $errors
     */
    public function withInput(array $input, array $errors = []): void
    {
        $payload = $this->readRawPayload();
        $payload['old'] = $this->sanitizeOldInput($input);

        $normalizedErrors = [];
        foreach ($errors as $field => $messages) {
            $normalizedErrors[(string) $field] = is_array($messages)
                ? array_values(array_map('strval', $messages))
                : [(string) $messages];
        }
        $payload['errors'] = $normalizedErrors;

        $this->session->set(SessionManager::KEY_FLASH, $payload);
    }

    /**
     * Membaca dan menghapus flash data dari sesi secara atomik (tepat sekali pakai).
     *
     * @return array{
     *     messages: list<array{type: string, message: string}>,
     *     old: array<string, mixed>,
     *     errors: array<string, list<string>>
     * }
     */
    public function consume(): array
    {
        if ($this->consumedInRequest !== null) {
            return $this->consumedInRequest;
        }

        $payload = $this->readRawPayload();
        $this->session->remove(SessionManager::KEY_FLASH);
        $this->consumedInRequest = $payload;

        return $payload;
    }

    /**
     * @return list<array{type: string, message: string}>
     */
    public function messages(): array
    {
        return $this->consume()['messages'];
    }

    /**
     * @return array<string, mixed>
     */
    public function oldInput(): array
    {
        return $this->consume()['old'];
    }

    public function old(string $key, mixed $default = ''): mixed
    {
        $old = $this->oldInput();

        return $old[$key] ?? $default;
    }

    /**
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        return $this->consume()['errors'];
    }

    public function resetRequestCache(): void
    {
        $this->consumedInRequest = null;
    }

    /**
     * @return array{
     *     messages: list<array{type: string, message: string}>,
     *     old: array<string, mixed>,
     *     errors: array<string, list<string>>
     * }
     */
    private function readRawPayload(): array
    {
        $raw = $this->session->get(SessionManager::KEY_FLASH);
        if (!is_array($raw)) {
            return [
                'messages' => [],
                'old' => [],
                'errors' => [],
            ];
        }

        return [
            'messages' => is_array($raw['messages'] ?? null) ? array_values($raw['messages']) : [],
            'old' => is_array($raw['old'] ?? null) ? $raw['old'] : [],
            'errors' => is_array($raw['errors'] ?? null) ? $raw['errors'] : [],
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @return array<string, mixed>
     */
    private function sanitizeOldInput(array $input): array
    {
        $filtered = [];

        foreach ($input as $key => $value) {
            $normalizedKey = strtolower((string) $key);
            if (in_array($normalizedKey, self::EXCLUDED_OLD_KEYS, true)) {
                continue;
            }

            if (is_array($value)) {
                $filtered[$key] = $this->sanitizeOldInput($value);
                continue;
            }

            $filtered[$key] = $value;
        }

        return $filtered;
    }
}
