<?php

declare(strict_types=1);

namespace Venom\AldoInventoryManagement\Config;

use InvalidArgumentException;

/**
 * Helper pembacaan variabel lingkungan dari array uji, $_ENV, $_SERVER, atau getenv().
 */
final class EnvReader
{
    /**
     * Membaca nilai mentah variabel lingkungan tanpa memotong spasi.
     *
     * @param array<string, mixed>|null $env
     */
    public static function raw(string $key, ?array $env = null): ?string
    {
        if ($env !== null) {
            if (!array_key_exists($key, $env) || $env[$key] === null) {
                return null;
            }

            return (string) $env[$key];
        }

        if (array_key_exists($key, $_ENV) && $_ENV[$key] !== null) {
            return (string) $_ENV[$key];
        }

        if (array_key_exists($key, $_SERVER) && $_SERVER[$key] !== null) {
            return (string) $_SERVER[$key];
        }

        $value = getenv($key);

        return $value !== false ? $value : null;
    }

    /**
     * Membaca nilai string non-kosong setelah trim, atau mengembalikan default jika kosong.
     *
     * @param array<string, mixed>|null $env
     */
    public static function nonEmpty(string $key, ?array $env = null, ?string $default = null): ?string
    {
        $raw = self::raw($key, $env);
        if ($raw === null) {
            return $default;
        }

        $trimmed = trim($raw);

        return $trimmed !== '' ? $trimmed : $default;
    }

    /**
     * Membaca nilai boolean dari variabel lingkungan.
     *
     * @param array<string, mixed>|null $env
     */
    public static function bool(string $key, ?array $env = null, bool $default = false): bool
    {
        $value = self::nonEmpty($key, $env);
        if ($value === null) {
            return $default;
        }

        $parsed = filter_var($value, FILTER_VALIDATE_BOOL, FILTER_NULL_ON_FAILURE);
        if ($parsed === null) {
            throw new InvalidArgumentException(
                sprintf("Nilai boolean tidak valid untuk variabel lingkungan '%s': '%s'.", $key, $value)
            );
        }

        return $parsed;
    }

    /**
     * Membaca nilai integer dari variabel lingkungan.
     *
     * @param array<string, mixed>|null $env
     */
    public static function int(string $key, ?array $env = null, ?int $default = null): ?int
    {
        $value = self::nonEmpty($key, $env);
        if ($value === null) {
            return $default;
        }

        if (preg_match('/^-?\d+$/', $value) !== 1) {
            throw new InvalidArgumentException(
                sprintf("Nilai integer tidak valid untuk variabel lingkungan '%s': '%s'.", $key, $value)
            );
        }

        return (int) $value;
    }
}
