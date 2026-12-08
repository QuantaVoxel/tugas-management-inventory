<?php

declare(strict_types=1);

use Venom\AldoInventoryManagement\Core\AuthUser;
use Venom\AldoInventoryManagement\Core\ViewHelpers;

if (!function_exists('e')) {
    function e(mixed $value): string
    {
        return ViewHelpers::e($value);
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return ViewHelpers::csrfField();
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): string
    {
        return ViewHelpers::methodField($method);
    }
}

if (!function_exists('old')) {
    function old(string $key, mixed $default = ''): string
    {
        return ViewHelpers::old($key, $default);
    }
}

if (!function_exists('old_raw')) {
    function old_raw(string $key, mixed $default = ''): mixed
    {
        return ViewHelpers::oldRaw($key, $default);
    }
}

if (!function_exists('field_error')) {
    function field_error(string $field): ?string
    {
        return ViewHelpers::fieldError($field);
    }
}

if (!function_exists('route')) {
    /**
     * @param array<string, scalar> $params
     * @param array<string, mixed> $query
     */
    function route(string $name, array $params = [], array $query = []): string
    {
        return ViewHelpers::route($name, $params, $query);
    }
}

if (!function_exists('can')) {
    function can(string ...$rolesOrPermissions): bool
    {
        return ViewHelpers::can(...$rolesOrPermissions);
    }
}

if (!function_exists('icon')) {
    function icon(string $name, int $size = 18, string $class = ''): string
    {
        return ViewHelpers::icon($name, $size, $class);
    }
}

if (!function_exists('auth_user')) {
    function auth_user(): ?AuthUser
    {
        return ViewHelpers::authUser();
    }
}
